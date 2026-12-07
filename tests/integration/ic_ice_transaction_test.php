<?php
/**
 * Entegrasyon testi: iç içe transaction'da sessiz kısmi kayıt (K2) — gerçek MariaDB.
 * --------------------------------------------------------------------------
 * Çalıştırma:
 *   NYM_TEST_DB=nym_test php tests/integration/ic_ice_transaction_test.php
 *
 * Ortam değişkenleri:
 *   NYM_TEST_DB       veritabanı adı (yoksa test SKIPPED, çıkış 0)
 *   NYM_TEST_DB_HOST  varsayılan 127.0.0.1
 *   NYM_TEST_DB_USER  varsayılan NYM_TEST_DB ile aynı
 *   NYM_TEST_DB_PASS  varsayılan 'nym'
 *
 * Çıkış kodu: 0 = PASSED/SKIPPED, 1 = FAILED.
 *
 * Gerçek verilere DOKUNMAZ: uygulamanın tablo adlarını (stok_hareketleri,
 * urun_stok_depo, urunler_hizmetler) kullanan senaryolar için aynı adla
 * TEMPORARY tablolar açılır; bunlar yalnızca bu bağlantıda görünür, gerçek
 * tabloları gölgeler ve bağlantı kapanınca kaybolur. Yalnızca DDL senaryosu
 * benzersiz adlı gerçek bir tablo açıp sonunda siler.
 *
 * Senaryolar:
 *   A) txdemo: dış begin → insert → iç begin → hata → iç rollBack → dış devam.
 *      İç rollBack dış işlemi KAPATMAMALI; dışın sonraki yazması da işlemin
 *      içinde kalmalı (dış rollBack hepsini silmeli → autocommit sızıntısı yok).
 *   B) Aynı akış dış commit ile: commit true döner (sessiz false yok), iç
 *      seviyenin işi geri alınmış, dışın tüm işi kalıcı.
 *   C) Gerçek Urun::stokHareketiEkle(): Fatura::ekle() taklidi; 2. kalemin
 *      stok hareketi kısıt hatasına düşer → istisna görünür olmalı, dış catch
 *      hepsini geri almalı: fatura/kalem/stok/depo/toplam stokta YARIM VERİ YOK.
 *      Ayrıca "stok takibi yok" kapısı true döner ve hiçbir şey yazmaz.
 *   D) İşlem sunucuda kaybolursa (DDL örtük commit) sonraki query() ve
 *      commit() istisna fırlatır; yazma autocommit'e DÜŞMEZ.
 *   E) Sınır durumları: açık işlem yokken commit() istisna, rollBack() false;
 *      3 seviyeli savepoint doğruluğu.
 */

declare(strict_types=1);

$dbAdi = getenv('NYM_TEST_DB');
if ($dbAdi === false || $dbAdi === '') {
    echo "SKIPPED - NYM_TEST_DB ayarlı değil (gerçek MariaDB gerektirir).\n";
    exit(0);
}

$kok = dirname(__DIR__, 2);

define('DB_HOST', getenv('NYM_TEST_DB_HOST') ?: '127.0.0.1');
define('DB_NAME', $dbAdi);
define('DB_USER', getenv('NYM_TEST_DB_USER') ?: $dbAdi);
define('DB_PASS', getenv('NYM_TEST_DB_PASS') !== false ? (string)getenv('NYM_TEST_DB_PASS') : 'nym');
define('DB_CHARSET', 'utf8mb4');

// ── Uygulama bağımlılıklarının asgari taklitleri (yalnızca bu test için) ──
// Database::insert() class_exists('TenantContext') ise onu kullanır;
// Urun::stokHareketiEkle() TenantContext ve Audit'e başvurur.
final class TenantContext
{
    public static function activeCompanyId(): ?int { return 1; }
    public static function activePeriodId(): ?int { return 1; }
    public static function assertWritablePeriod(string $table = ''): void {}
    public static function tenantAwareInsert(string $table, array $data): array { return $data; }
    public static function tenantAwareWhere(string $table, array $where): array { return $where; }
}
final class Audit
{
    public static array $kayitlar = [];
    public static function log(...$args): void { self::$kayitlar[] = $args; }
}

require_once $kok . '/app/core/Database.php';
require_once $kok . '/app/models/Urun.php';

/** @var array<int,array{ad:string,ok:bool,detay:string}> */
$sonuclar = [];
function kontrol(string $ad, bool $gecti, string $detay = ''): void
{
    global $sonuclar;
    $sonuclar[] = ['ad' => $ad, 'ok' => $gecti, 'detay' => $detay];
}

$db  = Database::getInstance();
$pdo = $db->pdo();

function say(string $tablo): int
{
    return (int)Database::getInstance()->pdo()->query("SELECT COUNT(*) FROM {$tablo}")->fetchColumn();
}

/** Önceki senaryodan kalmış açık seviye varsa kapat (bir senaryonun hatası diğerini bozmasın). */
function temizle(): void
{
    $db = Database::getInstance();
    while ($db->inTransaction()) {
        $db->rollBack();
    }
}

// Test tabloları — TEMPORARY + InnoDB (transaction/savepoint destekli).
$pdo->exec("CREATE TEMPORARY TABLE tx_fatura (id INT AUTO_INCREMENT PRIMARY KEY, fatura_no VARCHAR(30) NOT NULL) ENGINE=InnoDB");
$pdo->exec("CREATE TEMPORARY TABLE tx_kalem (id INT AUTO_INCREMENT PRIMARY KEY, fatura_id INT NOT NULL, ad VARCHAR(50) NOT NULL) ENGINE=InnoDB");
$pdo->exec("CREATE TEMPORARY TABLE tx_stok (id INT AUTO_INCREMENT PRIMARY KEY, aciklama VARCHAR(50) NOT NULL) ENGINE=InnoDB");

$dbTipi = (string)$pdo->query('SELECT VERSION()')->fetchColumn();

// ═════════════════════════════════════════════════════════════════════
// A) txdemo — iç rollBack dış işlemi kapatmaz, sızıntı yok
// ═════════════════════════════════════════════════════════════════════

/** Eski Urun::stokHareketiEkle() taklidi: kendi begin()'i, hata → rollBack() + false (yutar). */
function eskiTarzStokHareketi(Database $db): bool
{
    $db->begin();
    try {
        $db->insert('tx_stok', ['aciklama' => 'iç yazma (geri alınmalı)']);
        throw new Exception('stok yazılamadı (ör. kilit / kısıt hatası)');
    } catch (Exception $e) {
        $db->rollBack();
        return false;
    }
}

try {
    $db->begin();
    $fid = $db->insert('tx_fatura', ['fatura_no' => 'SAT-001']);
    $db->insert('tx_kalem', ['fatura_id' => $fid, 'ad' => 'kalem 1']);
    $sonuc = eskiTarzStokHareketi($db);
    kontrol('A: iç seviye hata sonrası false döndü (taklit)', $sonuc === false);
    kontrol('A: iç rollBack sonrası dış işlem HÂLÂ açık (Database derinliği)', $db->inTransaction());
    kontrol('A: iç rollBack sonrası sunucuda gerçek transaction HÂLÂ açık', $pdo->inTransaction());
    $db->insert('tx_kalem', ['fatura_id' => $fid, 'ad' => 'kalem 2']);
    kontrol('A: iç seviyenin yazması geri alındı (savepoint)', say('tx_stok') === 0);
    kontrol('A: dışın yazmaları işlem içinde görünüyor', say('tx_fatura') === 1 && say('tx_kalem') === 2);
    $rb = $db->rollBack();
    kontrol('A: dış rollBack true döndü', $rb === true);
    kontrol('A: dış rollBack sonrası HİÇBİR yarım veri kalıcı değil (kalem 2 autocommit\'e sızmadı)',
        say('tx_fatura') === 0 && say('tx_kalem') === 0 && say('tx_stok') === 0,
        'fatura=' . say('tx_fatura') . ' kalem=' . say('tx_kalem') . ' stok=' . say('tx_stok'));
    kontrol('A: derinlik 0', !$db->inTransaction() && !$pdo->inTransaction());
} catch (Throwable $e) {
    kontrol('A: beklenmeyen istisna yok', false, get_class($e) . ': ' . $e->getMessage());
}
temizle();

// ═════════════════════════════════════════════════════════════════════
// B) Aynı akış dış commit ile — commit sessizce false dönmez
// ═════════════════════════════════════════════════════════════════════
try {
    $db->begin();
    $fid = $db->insert('tx_fatura', ['fatura_no' => 'SAT-002']);
    $db->insert('tx_kalem', ['fatura_id' => $fid, 'ad' => 'kalem 1']);
    eskiTarzStokHareketi($db);
    $db->insert('tx_kalem', ['fatura_id' => $fid, 'ad' => 'kalem 2']);
    $c = $db->commit();
    kontrol('B: dış commit() true döndü (eskiden sessizce false)', $c === true);
    kontrol('B: dışın tüm işi kalıcı, iç seviyenin işi geri alınmış',
        say('tx_fatura') === 1 && say('tx_kalem') === 2 && say('tx_stok') === 0,
        'fatura=' . say('tx_fatura') . ' kalem=' . say('tx_kalem') . ' stok=' . say('tx_stok'));
    kontrol('B: derinlik 0', !$db->inTransaction() && !$pdo->inTransaction());
} catch (Throwable $e) {
    kontrol('B: beklenmeyen istisna yok', false, get_class($e) . ': ' . $e->getMessage());
}
temizle();
$pdo->exec('DELETE FROM tx_fatura');
$pdo->exec('DELETE FROM tx_kalem');

// ═════════════════════════════════════════════════════════════════════
// C) Gerçek Urun::stokHareketiEkle() — Fatura::ekle() taklidi
// ═════════════════════════════════════════════════════════════════════
// Uygulama tablo adlarıyla TEMPORARY tablolar (gerçek tabloları gölgeler).
// urunler_hizmetler, Urun kurucusunun ensureSyncColumns() DDL'ine gerek
// kalmayacak şekilde tüm kolonlarla açılır.
$pdo->exec("CREATE TEMPORARY TABLE urunler_hizmetler (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NULL,
    tip VARCHAR(20) NOT NULL DEFAULT 'urun',
    ad VARCHAR(255) NOT NULL,
    birim VARCHAR(20) NOT NULL DEFAULT 'Adet',
    aciklama TEXT NULL,
    satis_fiyati DECIMAL(18,2) NOT NULL DEFAULT 0,
    alis_fiyati DECIMAL(18,2) NOT NULL DEFAULT 0,
    alis_para_birimi VARCHAR(5) NOT NULL DEFAULT 'TRY',
    alis_kdv_orani DECIMAL(5,2) NOT NULL DEFAULT 20,
    alis_iskonto DECIMAL(5,2) NOT NULL DEFAULT 0,
    kdv_orani DECIMAL(5,2) NOT NULL DEFAULT 20,
    kdv_dahil TINYINT(1) NOT NULL DEFAULT 0,
    para_birimi VARCHAR(5) NOT NULL DEFAULT 'TRY',
    stok_miktari DECIMAL(18,3) NOT NULL DEFAULT 0,
    kritik_stok DECIMAL(18,3) NOT NULL DEFAULT 0,
    koli_ici_adet DECIMAL(18,3) NULL,
    resim_yolu VARCHAR(255) NULL,
    eticaret TINYINT(1) NOT NULL DEFAULT 0,
    site_urun_id INT UNSIGNED NULL,
    stok_takibi VARCHAR(20) NOT NULL DEFAULT 'normal',
    fatura_basligi VARCHAR(255) NULL,
    gtip VARCHAR(20) NULL,
    silindi_mi TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB");
$pdo->exec("CREATE TEMPORARY TABLE stok_hareketleri (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    urun_id INT UNSIGNED NOT NULL,
    depo_id INT UNSIGNED NULL,
    islem_tipi VARCHAR(20) NOT NULL,
    hareket_tipi VARCHAR(20) NULL,
    miktar DECIMAL(18,3) NOT NULL,
    aciklama VARCHAR(255) NULL,
    company_id INT UNSIGNED NULL,
    period_id INT UNSIGNED NULL,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sh_urun (urun_id, company_id, period_id)
) ENGINE=InnoDB");
// Kısıt: depo 999 geçersiz → "kilit / kısıt hatası" benzetimi. Hata,
// stok_hareketleri satırı YAZILDIKTAN sonra gelir (savepoint gerçekten sınanır).
$pdo->exec("CREATE TEMPORARY TABLE urun_stok_depo (
    urun_id INT UNSIGNED NOT NULL,
    depo_id INT UNSIGNED NOT NULL,
    miktar DECIMAL(18,3) NOT NULL DEFAULT 0,
    company_id INT UNSIGNED NULL,
    PRIMARY KEY (urun_id, depo_id),
    CONSTRAINT chk_test_depo CHECK (depo_id <> 999)
) ENGINE=InnoDB");
$pdo->exec("INSERT INTO urunler_hizmetler (id, company_id, tip, ad, stok_takibi) VALUES
    (1, 1, 'urun', 'Test Ürünü A', 'normal'),
    (2, 1, 'urun', 'Test Ürünü B', 'normal'),
    (3, 1, 'hizmet', 'Nakliye Hizmeti', 'yok')");

$urun = new Urun(); // kurucu DDL'i transaction DIŞINDA (gerçek kodla aynı sıra)

$yakalanan = null;
try {
    // Fatura::ekle() taklidi: aynı try/catch biçimi (bkz. app/models/Fatura.php).
    $db->begin();
    try {
        $fid = $db->insert('tx_fatura', ['fatura_no' => 'SAT-003']);
        $db->insert('tx_kalem', ['fatura_id' => $fid, 'ad' => 'kalem 1']);
        $urun->stokHareketiEkle(1, 5, 'cikis', 'Satış Faturası #SAT-003', 1);   // başarılı
        $db->insert('tx_kalem', ['fatura_id' => $fid, 'ad' => 'kalem 2']);
        $urun->stokHareketiEkle(2, 3, 'cikis', 'Satış Faturası #SAT-003', 999); // kısıt hatası
        $db->insert('tx_kalem', ['fatura_id' => $fid, 'ad' => 'kalem 3']);     // ASLA çalışmamalı
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
} catch (Throwable $e) {
    $yakalanan = $e;
}
kontrol('C: stok hareketi hatası İSTİSNA olarak görünür (sessiz false değil)',
    $yakalanan instanceof PDOException,
    $yakalanan ? get_class($yakalanan) . ': ' . $yakalanan->getMessage() : 'istisna gelmedi');
kontrol('C: fatura başlığı/kalemler kalıcı DEĞİL (yetim kalem yok)',
    say('tx_fatura') === 0 && say('tx_kalem') === 0,
    'fatura=' . say('tx_fatura') . ' kalem=' . say('tx_kalem'));
kontrol('C: stok_hareketleri boş (1. kalemin başarılı hareketi de geri alındı)',
    say('stok_hareketleri') === 0, 'stok_hareketleri=' . say('stok_hareketleri'));
kontrol('C: urun_stok_depo boş',
    say('urun_stok_depo') === 0, 'urun_stok_depo=' . say('urun_stok_depo'));
$toplamlar = $pdo->query('SELECT id, stok_miktari FROM urunler_hizmetler ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
kontrol('C: urunler_hizmetler.stok_miktari değişmedi',
    (float)$toplamlar[1] === 0.0 && (float)$toplamlar[2] === 0.0, json_encode($toplamlar));
kontrol('C: derinlik 0 ve sunucuda açık işlem yok', !$db->inTransaction() && !$pdo->inTransaction());
kontrol('C: başarısız işlem için Audit "stok hareketi" kaydı yazılmadı (yalnızca commit edilen 1. hareket)',
    count(Audit::$kayitlar) === 1, 'audit=' . count(Audit::$kayitlar));
temizle();

// C2) Tek başına (dış işlem yokken) hata: istisna + hiçbir şey kalmaz
$yakalanan = null;
try {
    $urun->stokHareketiEkle(2, 1, 'giris', 'Stok Sayımı Farkı', 999);
} catch (Throwable $e) {
    $yakalanan = $e;
}
kontrol('C2: dış işlem yokken de hata istisna olarak gelir', $yakalanan !== null);
kontrol('C2: yarım stok hareketi kalmadı', say('stok_hareketleri') === 0 && say('urun_stok_depo') === 0);
kontrol('C2: derinlik 0', !$db->inTransaction() && !$pdo->inTransaction());
temizle();

// C3) Başarılı yol + stok takibi kapısı
try {
    $db->begin();
    $ok1 = $urun->stokHareketiEkle(1, 2, 'giris', 'Alış Faturası #ALS-1', 1);
    $ok2 = $urun->stokHareketiEkle(3, 7, 'giris', 'Alış Faturası #ALS-1', 1); // hizmet → atlanır
    $db->commit();
    kontrol('C3: başarılı hareket true döner', $ok1 === true);
    kontrol('C3: "stok takibi yok" kapısı true döner ve hiçbir şey yazmaz',
        $ok2 === true && (int)$pdo->query('SELECT COUNT(*) FROM stok_hareketleri WHERE urun_id = 3')->fetchColumn() === 0);
    kontrol('C3: başarılı hareket kalıcı (defter + depo + toplam)',
        say('stok_hareketleri') === 1 && say('urun_stok_depo') === 1
        && (float)$pdo->query('SELECT stok_miktari FROM urunler_hizmetler WHERE id = 1')->fetchColumn() === 2.0);
} catch (Throwable $e) {
    kontrol('C3: beklenmeyen istisna yok', false, get_class($e) . ': ' . $e->getMessage());
}
temizle();

// ═════════════════════════════════════════════════════════════════════
// D) İşlem sunucuda kaybolursa (DDL örtük commit) sessiz devam yok
// ═════════════════════════════════════════════════════════════════════
$ddlTablo = 'tx_ic_ice_ddl_probe_' . getmypid();
$pdo->exec('DELETE FROM tx_kalem');
try {
    $db->begin();
    $db->begin(); // iç seviye (savepoint)
    $db->insert('tx_kalem', ['fatura_id' => 1, 'ad' => 'DDL öncesi']);
    $db->query("CREATE TABLE IF NOT EXISTS {$ddlTablo} (id INT) ENGINE=InnoDB"); // örtük COMMIT
    kontrol('D: DDL sonrası sunucuda işlem kapanmış (ön koşul)', !$pdo->inTransaction());

    $hata = null;
    try {
        $db->insert('tx_kalem', ['fatura_id' => 1, 'ad' => 'DDL sonrası (yazılmamalı)']);
    } catch (RuntimeException $e) {
        $hata = $e;
    }
    kontrol('D: işlem kaybolduktan sonra query()/insert() istisna fırlatır', $hata !== null);
    kontrol('D: DDL sonrası yazma autocommit ile kalıcı OLMADI',
        (int)$pdo->query("SELECT COUNT(*) FROM tx_kalem WHERE ad LIKE 'DDL sonrası%'")->fetchColumn() === 0);

    $hata = null;
    try {
        $db->commit(); // iç seviye
    } catch (RuntimeException $e) {
        $hata = $e;
    }
    kontrol('D: kaybolmuş işlemde commit() istisna fırlatır (sessiz başarı yok)', $hata !== null);
    $r1 = $db->rollBack(); // iç
    $r2 = $db->rollBack(); // dış
    kontrol('D: rollBack() seviyeleri tek tek kapatır, istisna fırlatmaz (false döner)',
        $r1 === false && $r2 === false && !$db->inTransaction());
} catch (Throwable $e) {
    kontrol('D: beklenmeyen istisna yok', false, get_class($e) . ': ' . $e->getMessage());
} finally {
    temizle();
    $pdo->exec("DROP TABLE IF EXISTS {$ddlTablo}");
}

// ═════════════════════════════════════════════════════════════════════
// E) Sınır durumları
// ═════════════════════════════════════════════════════════════════════
$hata = null;
try {
    $db->commit();
} catch (LogicException $e) {
    $hata = $e;
}
kontrol('E: açık işlem yokken commit() LogicException fırlatır', $hata !== null);
kontrol('E: açık işlem yokken rollBack() false döner (catch bloklarında güvenli)', $db->rollBack() === false);

$pdo->exec('DELETE FROM tx_kalem');
try {
    $db->begin();                                              // 1: gerçek
    $db->insert('tx_kalem', ['fatura_id' => 1, 'ad' => 's1']);
    $db->begin();                                              // 2: sp
    $db->insert('tx_kalem', ['fatura_id' => 1, 'ad' => 's2']);
    $db->begin();                                              // 3: sp
    $db->insert('tx_kalem', ['fatura_id' => 1, 'ad' => 's3']);
    $db->rollBack();                                           // s3 geri
    $db->insert('tx_kalem', ['fatura_id' => 1, 'ad' => 's2b']);
    $db->commit();                                             // 2 release
    $db->begin();                                              // 2: sp (yeniden)
    $db->insert('tx_kalem', ['fatura_id' => 1, 'ad' => 's2c']);
    $db->rollBack();                                           // s2c geri
    $db->commit();                                             // 1 commit
    $adlar = $pdo->query('SELECT ad FROM tx_kalem ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    kontrol('E: 3 seviyeli savepoint: yalnızca geri alınan seviyelerin işi gitti',
        $adlar === ['s1', 's2', 's2b'], json_encode($adlar, JSON_UNESCAPED_UNICODE));
    kontrol('E: derinlik 0', !$db->inTransaction() && !$pdo->inTransaction());
} catch (Throwable $e) {
    kontrol('E: beklenmeyen istisna yok', false, get_class($e) . ': ' . $e->getMessage());
}
temizle();

// ═════════════════════════════════════════════════════════════════════
// Rapor
// ═════════════════════════════════════════════════════════════════════
$basarili = 0;
$basarisiz = [];
echo "=== İç içe transaction (K2) entegrasyon testi — {$dbTipi} / " . DB_NAME . " ===\n\n";
foreach ($sonuclar as $s) {
    echo ($s['ok'] ? '  [OK]   ' : '  [FAIL] ') . $s['ad'] . "\n";
    if (!$s['ok'] && $s['detay'] !== '') {
        echo "         {$s['detay']}\n";
    }
    if ($s['ok']) {
        $basarili++;
    } else {
        $basarisiz[] = $s;
    }
}
echo "\nToplam kontrol: " . count($sonuclar) . "\n";
echo "Başarılı:       {$basarili}\n";
echo "Başarısız:      " . count($basarisiz) . "\n\n";

if (empty($basarisiz)) {
    echo "PASSED - Tüm kontroller geçti.\n";
    exit(0);
}
echo "FAILED\n";
exit(1);
