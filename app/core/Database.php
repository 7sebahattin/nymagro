<?php
/**
 * Database Sınıfı
 * --------------------------------------------------------
 * PDO tabanlı, Singleton pattern'i ile tek bir bağlantı
 * üzerinden tüm veritabanı işlemlerini yönetir.
 *
 * SQL Injection Koruması:
 *  - Tüm sorgular prepared statement (bindValue) kullanır.
 *  - Doğrudan string interpolation KULLANILMAZ.
 *
 * Kullanım:
 *   $db = Database::getInstance();
 *   $rows = $db->select("SELECT * FROM cariler WHERE silindi_mi = :s", [':s' => 0]);
 *   $db->insert('cariler', ['unvan' => 'ABC Ltd', 'tip' => 'musteri']);
 */
final class Database
{
    /** @var Database|null */
    private static ?Database $instance = null;

    /** @var PDO */
    private PDO $pdo;

    /** @var PDOStatement|false */
    private $stmt = false;

    /**
     * İç içe begin()/commit() derinliği: 0 = işlem yok, 1 = gerçek transaction,
     * >1 = savepoint seviyeleri (bkz. begin()).
     */
    private int $transactionDepth = 0;

    // --------------------------------------------------------------
    // Yapıcı (private) — Singleton
    // --------------------------------------------------------------
    private function __construct()
    {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,   // Gerçek prepared statement
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_turkish_ci",
        ];

        try {
            $this->pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Geliştirme ortamında detay göster, canlıda logla
            if (defined('APP_ENV') && APP_ENV === 'development') {
                die('Veritabanı bağlantı hatası: ' . $e->getMessage());
            }
            error_log('DB Connection Error: ' . $e->getMessage());
            die('Sistem şu anda hizmet veremiyor. Lütfen daha sonra tekrar deneyin.');
        }
    }

    // Klonlama ve unserialize engellendi
    private function __clone() {}
    public function __wakeup() { throw new Exception('Singleton sınıf unserialize edilemez.'); }

    // --------------------------------------------------------------
    // Tek instance
    // --------------------------------------------------------------
    public static function getInstance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    // --------------------------------------------------------------
    // Ham PDO'ya erişim (ileri seviye ihtiyaçlar için)
    // --------------------------------------------------------------
    public function pdo(): PDO
    {
        return $this->pdo;
    }

    // --------------------------------------------------------------
    // Sorgu çalıştır (prepared statement)
    // --------------------------------------------------------------
    public function query(string $sql, array $params = []): PDOStatement
    {
        // Açık sayılan bir transaction sunucuda kaybolduysa (DDL örtük commit,
        // deadlock) bu sorgu autocommit ile kalıcı olurdu — çalıştırma.
        $this->assertTransactionAlive('query');

        [$sql, $params] = $this->expandRepeatedNamedParams($sql, $params);
        $this->stmt = $this->pdo->prepare($sql);

        foreach ($params as $key => $value) {
            // :anahtar veya 1-tabanlı sıralı parametre desteği
            $param = is_int($key) ? $key + 1 : $key;
            if (is_string($param) && strpos($sql, $param) === false) {
                continue;
            }
            $this->stmt->bindValue($param, $value, $this->pdoType($value));
        }

        $this->stmt->execute();
        return $this->stmt;
    }

    // --------------------------------------------------------------
    // SELECT — birden fazla satır
    // --------------------------------------------------------------
    public function select(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    // --------------------------------------------------------------
    // SELECT — tek satır
    // --------------------------------------------------------------
    public function selectOne(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row !== false ? $row : null;
    }

    // --------------------------------------------------------------
    // INSERT — data = ['kolon' => 'değer', ...]
    // --------------------------------------------------------------
    public function insert(string $table, array $data): int
    {
        if (class_exists('TenantContext')) {
            TenantContext::assertWritablePeriod($table);
            $data = TenantContext::tenantAwareInsert($table, $data);
        }

        $table   = $this->escapeIdentifier($table);
        $cols    = array_keys($data);
        $colsSql = implode(', ', array_map([$this, 'escapeIdentifier'], $cols));
        $phSql   = ':' . implode(', :', $cols);

        $params = [];
        foreach ($data as $k => $v) {
            $params[':' . $k] = $v;
        }

        $this->query("INSERT INTO {$table} ({$colsSql}) VALUES ({$phSql})", $params);
        return (int)$this->pdo->lastInsertId();
    }

    // --------------------------------------------------------------
    // UPDATE — data + where
    // --------------------------------------------------------------
    public function update(string $table, array $data, array $where): int
    {
        if (class_exists('TenantContext')) {
            TenantContext::assertWritablePeriod($table);
            $where = TenantContext::tenantAwareWhere($table, $where);
        }

        $table  = $this->escapeIdentifier($table);

        $setParts = [];
        $params   = [];
        foreach ($data as $col => $val) {
            $setParts[]      = $this->escapeIdentifier($col) . ' = :set_' . $col;
            $params[':set_' . $col] = $val;
        }

        $whereParts = [];
        foreach ($where as $col => $val) {
            $whereParts[]    = $this->escapeIdentifier($col) . ' = :w_' . $col;
            $params[':w_' . $col] = $val;
        }

        $sql = "UPDATE {$table} SET " . implode(', ', $setParts)
             . ' WHERE ' . implode(' AND ', $whereParts);

        return $this->query($sql, $params)->rowCount();
    }

    // --------------------------------------------------------------
    // Soft-Delete (silindi_mi = 1)
    // --------------------------------------------------------------
    public function softDelete(string $table, int $id): int
    {
        if (class_exists('TenantContext')) {
            TenantContext::assertWritablePeriod($table);
        }

        return $this->update($table, ['silindi_mi' => 1], ['id' => $id]);
    }

    // --------------------------------------------------------------
    // Transactions
    // --------------------------------------------------------------
    /**
     * İç içe begin()/commit()/rollBack() — SAVEPOINT tabanlı.
     *
     *  - En dıştaki begin() gerçek bir transaction başlatır (START TRANSACTION);
     *    en dıştaki commit()/rollBack() onu gerçekten bitirir.
     *  - İç seviyedeki begin() bir SAVEPOINT açar (nym_sp_<seviye>). İç
     *    commit() onu RELEASE eder; iç rollBack() YALNIZCA o savepoint'e geri
     *    döner (ROLLBACK TO SAVEPOINT). Dıştaki transaction AÇIK KALIR.
     *
     * Neden: eskiden iç seviyeden çağrılan rollBack() sayacı sıfırlayıp GERÇEK
     * transaction'ı geri alıyordu. Dış kod (örn. Fatura::ekle() içinden
     * Urun::stokHareketiEkle()) bundan habersiz devam edince sonraki yazmalar
     * autocommit ile kalıcı oluyor, dış commit() ise sessizce false dönüyordu:
     * fatura başlığı yok, kalemlerin bir kısmı yetim, kullanıcıya "kaydedildi".
     *
     * Değişmezler:
     *  - Hiçbir iç seviyedeki rollBack() dıştaki transaction'ı kapatmaz; dış
     *    kod asla autocommit'e düşüp yazmaya devam edemez.
     *  - Transaction sunucu tarafında kaybolmuşsa (DDL'nin örtük commit'i,
     *    deadlock'ta InnoDB'nin tüm işlemi geri alması) derinlik > 0 iken
     *    query(), begin() ve commit() İSTİSNA fırlatır (bkz. assertTransactionAlive()).
     *  - commit() başarısızlığı asla sessiz değildir: istisna fırlatır.
     *  - rollBack() catch bloklarında güvenle çağrılabilir: açık işlem yoksa
     *    false döner; asıl istisnayı maskelememek için kendisi istisna fırlatmaz.
     *  - Bir iç işlemin hatası dış işleme ancak İSTİSNA olarak ulaşır; iç
     *    metot hatayı yutup false dönerse dış işlem onsuz commit edilebilir.
     *    Bu yüzden iç içe çağrılan metotlar rollBack() sonrası istisnayı
     *    yeniden fırlatmalıdır (bkz. Urun::stokHareketiEkle()).
     */
    public function begin(): bool
    {
        if ($this->transactionDepth === 0) {
            $this->pdo->beginTransaction();
            $this->transactionDepth = 1;
            return true;
        }
        $this->assertTransactionAlive('begin');
        $this->pdo->exec('SAVEPOINT ' . $this->savepointName($this->transactionDepth));
        $this->transactionDepth++;
        return true;
    }

    /**
     * Şu an açık bir transaction var mı? DDL (ALTER TABLE/CREATE TABLE)
     * çalıştırmadan önce kontrol edilmeli — MySQL/MariaDB DDL'de örtük
     * commit yapar (CREATE TABLE IF NOT EXISTS dahil). Bu, dıştaki gerçek
     * transaction'ı ve tüm savepoint'leri sessizce kapatır; bu durumda
     * sonraki query()/begin()/commit() "işlem beklenmedik şekilde sonlanmış"
     * istisnası fırlatır.
     */
    public function inTransaction(): bool
    {
        return $this->transactionDepth > 0;
    }

    /**
     * İç seviyede savepoint'i serbest bırakır; en dış seviyede gerçek COMMIT.
     * Başarısızlık her zaman istisnadır (asla sessiz false dönmez).
     *
     * @throws LogicException   açık transaction yokken çağrılırsa
     * @throws RuntimeException transaction sunucu tarafında kaybolmuşsa
     * @throws PDOException     COMMIT/RELEASE SAVEPOINT başarısız olursa
     */
    public function commit(): bool
    {
        if ($this->transactionDepth <= 0) {
            throw new LogicException('commit(): açık bir veritabanı işlemi (transaction) yok.');
        }

        if ($this->transactionDepth > 1) {
            // İç seviye başarısız olursa derinlik DEĞİŞMEZ: çağıranın catch
            // bloğundaki rollBack() doğru seviyeyi (bu savepoint'i) kapatır.
            $this->assertTransactionAlive('commit');
            $this->pdo->exec('RELEASE SAVEPOINT ' . $this->savepointName($this->transactionDepth - 1));
            $this->transactionDepth--;
            return true;
        }

        // En dış seviye: başarısızlıkta işlem burada tamamen kapatılır
        // (dışında korunacak seviye yok); çağıranın sonraki rollBack()'i
        // zararsız şekilde false döner.
        try {
            $this->assertTransactionAlive('commit');
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->transactionDepth = 0;
            try {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } catch (Throwable $ignored) {
                // asıl hata $e — onu fırlat
            }
            throw $e;
        }
        $this->transactionDepth = 0;
        return true;
    }

    /**
     * İç seviyede YALNIZCA o seviyenin işini geri alır (ROLLBACK TO SAVEPOINT);
     * dıştaki transaction açık kalır. En dış seviyede gerçek ROLLBACK.
     * Açık işlem yoksa false döner (catch bloklarında güvenle çağrılabilir).
     */
    public function rollBack(): bool
    {
        if ($this->transactionDepth <= 0) {
            return false;
        }

        $seviye = $this->transactionDepth;
        $this->transactionDepth--;

        if (!$this->pdo->inTransaction()) {
            // Transaction sunucu tarafında zaten bitmiş (DDL örtük commit /
            // deadlock). Yalnızca bu seviye kapatılır; dış seviyeler açık
            // sayılmaya devam eder ki dış kod yazmaya devam etmeye kalkarsa
            // query()/commit() istisna fırlatsın (autocommit'e düşmesin).
            return false;
        }

        if ($seviye === 1) {
            return $this->pdo->rollBack();
        }

        try {
            $sp = $this->savepointName($seviye - 1);
            $this->pdo->exec('ROLLBACK TO SAVEPOINT ' . $sp);
            $this->pdo->exec('RELEASE SAVEPOINT ' . $sp);
            return true;
        } catch (Throwable $e) {
            // Savepoint'e dönülemedi: kısmi veri kalmasın diye TÜM işlem geri
            // alınır. Dış seviyeler açık sayılmaya devam eder; dış kodun
            // sonraki query()/commit() çağrısı istisna fırlatır.
            error_log('[NYMAGRO] ROLLBACK TO SAVEPOINT başarısız, tüm işlem geri alınıyor: ' . $e->getMessage());
            try {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } catch (Throwable $ignored) {
            }
            return false;
        }
    }

    private function savepointName(int $seviye): string
    {
        return 'nym_sp_' . $seviye;
    }

    /**
     * Derinlik sayacı açık bir işlem gösterirken sunucuda transaction yoksa
     * (DDL örtük commit'i, deadlock sonrası InnoDB'nin tam geri alması),
     * sonraki yazmalar autocommit ile kalıcı olur ve atomiklik bozulur. Bu
     * durumda sessizce devam etmek yerine istisna fırlatılır.
     */
    private function assertTransactionAlive(string $islem): void
    {
        if ($this->transactionDepth > 0 && !$this->pdo->inTransaction()) {
            throw new RuntimeException(
                'Veritabanı işlemi (transaction) beklenmedik şekilde sonlanmış (' . $islem . '): '
                . 'işlem sırasında örtük commit yapan bir DDL çalışmış ya da sunucu işlemi geri almış '
                . '(ör. deadlock). Atomiklik korunamadığı için işlem durduruldu.'
            );
        }
    }


    // --------------------------------------------------------------
    // Yardımcılar
    // --------------------------------------------------------------
    private function pdoType($value): int
    {
        if (is_int($value))  return PDO::PARAM_INT;
        if (is_bool($value)) return PDO::PARAM_BOOL;
        if (is_null($value)) return PDO::PARAM_NULL;
        return PDO::PARAM_STR;
    }

    private function expandRepeatedNamedParams(string $sql, array $params): array
    {
        $counts = [];
        $expanded = $params;

        $sql = preg_replace_callback('/:[A-Za-z_][A-Za-z0-9_]*/', function (array $match) use (&$counts, &$expanded, $params): string {
            $name = $match[0];
            if (!array_key_exists($name, $params)) {
                return $name;
            }

            $counts[$name] = ($counts[$name] ?? 0) + 1;
            if ($counts[$name] === 1) {
                return $name;
            }

            $newName = $name . '__' . $counts[$name];
            $expanded[$newName] = $params[$name];
            return $newName;
        }, $sql);

        return [$sql, $expanded];
    }

    /**
     * Tablo/kolon isimlerini backtick ile quote eder.
     * Sadece alfanumerik + underscore kabul edilir (SQL injection önleme).
     */
    private function escapeIdentifier(string $name): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException("Geçersiz tablo/kolon adı: {$name}");
        }
        return "`{$name}`";
    }
}
