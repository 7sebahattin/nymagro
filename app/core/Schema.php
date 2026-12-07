<?php
/**
 * Schema
 * --------------------------------------------------------
 * Çekirdek muhasebe tablolarının (cariler, faturalar, stok, kasa, masraf,
 * personel, varyant …) kurulumu + istek başına şema kontrollerinin
 * "şema sürümü" kapısı.
 *
 * NEDEN: Bu 16 tablo hiçbir kod yolunda oluşturulmuyordu (yalnızca canlıdaki
 * eski veritabanında elle kurulmuştu). Boş bir veritabanında uygulama
 * açıldığında panel sayfalarının yarısı "Table doesn't exist" ile çöküyordu.
 * Tanımlar burada TEK kaynak olarak tutulur; db/schema.sql bu sınıftan
 * üretilir (bkz. sqlDosyasi()) ve tests/regression/cekirdek_sema_invariants.php
 * ikisinin birebir aynı kaldığını denetler. Tanımlar PHP içinde durur çünkü
 * dağıtım akışı db/ klasörünü sunucuya göndermez.
 *
 * ŞEMA SÜRÜMÜ KAPISI (O3): AuthGuard/Rbac/TenantContext her istekte onlarca
 * INFORMATION_SCHEMA sorgusu ve idempotent DDL çalıştırıyordu (~150 sorgu).
 * bootstrap() tek bir sorguyla `schema_meta` tablosundaki imzayı okur:
 *   imza = SURUM + şema kodunu taşıyan dosyaların içerik özeti + tablo sayısı
 * İmza güncelse guncelMi() true döner ve ağır kontroller atlanır. Şunlardan
 * biri değişince kontroller BİR KEZ yeniden çalışır ve imza yenilenir:
 *   - SURUM sabiti artırılırsa,
 *   - AuthGuard.php / Rbac.php / TenantContext.php / Schema.php içeriği
 *     değişirse (ör. yeni bir ensure* kolonu ya da yeni bir izin kodu),
 *   - veritabanındaki tablo sayısı değişirse (bir model yeni bir tabloyu
 *     tembel oluşturduysa TenantContext ona company_id/period_id indeksini
 *     ekleyebilsin diye).
 *
 * GÜVENLİK/İDEMPOTENSİ: Yalnızca CREATE TABLE IF NOT EXISTS çalıştırılır —
 * mevcut (eski) bir şemadaki tabloya ASLA dokunulmaz. DDL örtük commit
 * yaptığı için açık bir transaction varken hiçbir şey çalıştırılmaz.
 */
final class Schema
{
    /** Şema kodu değiştiğinde (dosya özeti zaten yakalar) elle de artırılabilir. */
    public const SURUM = 1;

    private const META_TABLO = 'schema_meta';
    private const IMZA_ANAHTARI = 'sema_imzasi';

    /** null = bootstrap() henüz çalışmadı (CLI/test bağlamı) → güncel sayılmaz. */
    private static ?bool $guncel = null;

    /** bootstrap() sırasında okunan tablo sayısı (imza hesabı için). */
    private static int $tabloSayisi = 0;

    /** schema_meta içeriği (anahtar => değer), bootstrap() ile tek sorguda okunur. */
    private static array $meta = [];

    /**
     * Router'dan, AuthGuard/Rbac/TenantContext bootstrap'inden ÖNCE çağrılır.
     * İmza güncelse yalnızca 1 sorgu çalışır. Değilse çekirdek tabloları
     * (CREATE TABLE IF NOT EXISTS) kurar ve false döner; çağıran taraf diğer
     * bootstrap'ler başarıyla bittikten sonra isaretle()'yi çağırmalıdır.
     */
    public static function bootstrap(): bool
    {
        $db = Database::getInstance();
        self::$meta = [];
        try {
            $satirlar = $db->select(
                "SELECT meta_key, meta_value FROM " . self::META_TABLO . "
                 UNION ALL
                 SELECT '_tablo_sayisi', COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"
            );
            foreach ($satirlar as $s) {
                if ($s['meta_key'] === '_tablo_sayisi') {
                    self::$tabloSayisi = (int)$s['meta_value'];
                } else {
                    self::$meta[(string)$s['meta_key']] = (string)$s['meta_value'];
                }
            }
        } catch (PDOException $e) {
            // schema_meta yok (ilk kurulum / eski kurulum) → güncel değil.
            self::$meta = [];
        }
        $kayitli = self::$meta[self::IMZA_ANAHTARI] ?? null;

        if ($kayitli !== null && hash_equals(self::imza(self::$tabloSayisi), $kayitli)) {
            return self::$guncel = true;
        }

        self::uygula();
        return self::$guncel = false;
    }

    /** Bu istekte ağır şema kontrolleri atlanabilir mi? */
    public static function guncelMi(): bool
    {
        return self::$guncel === true;
    }

    /**
     * Tüm bootstrap'ler hatasız bittikten sonra imzayı yazar. Tablo sayısı
     * bootstrap sırasında (ör. Rbac/TenantContext tablo kurduğunda) değişmiş
     * olabileceği için yeniden sayılır.
     */
    public static function isaretle(): void
    {
        $db = Database::getInstance();
        if ($db->inTransaction()) {
            return;
        }
        $row = $db->selectOne("SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()");
        $db->query(
            "INSERT INTO " . self::META_TABLO . " (meta_key, meta_value) VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value)",
            [':k' => self::IMZA_ANAHTARI, ':v' => self::imza((int)($row['n'] ?? 0))]
        );
        self::$guncel = true;
    }

    /**
     * Tek seferlik (kod sürümü başına bir kez) yapılması gereken bir veri işi
     * bu kod sürümü için yapıldı mı? Örn. TenantContext'in company_id/period_id
     * boş kalmış eski satırları doldurması: yalnızca giriş yapılmış bir istekte
     * yapılabildiği için şema imzasından ayrı bir bayrakla izlenir (aksi halde
     * imzayı anonim bir istek yazar ve doldurma hiç çalışmazdı). Tablo sayısına
     * bağlı DEĞİLDİR — tembel oluşturulan tablolar zaten company_id ile yazılır.
     */
    public static function bayrakGuncelMi(string $anahtar): bool
    {
        if (self::$guncel === null) {
            return false;
        }
        $kayitli = self::$meta['bayrak_' . $anahtar] ?? null;
        return $kayitli !== null && hash_equals(self::SURUM . ':' . self::kodOzeti(), $kayitli);
    }

    public static function bayrakIsaretle(string $anahtar): void
    {
        $db = Database::getInstance();
        if (self::$guncel === null || $db->inTransaction()) {
            return;
        }
        $deger = self::SURUM . ':' . self::kodOzeti();
        $db->query(
            "INSERT INTO " . self::META_TABLO . " (meta_key, meta_value) VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value)",
            [':k' => 'bayrak_' . $anahtar, ':v' => $deger]
        );
        self::$meta['bayrak_' . $anahtar] = $deger;
    }

    /**
     * Çekirdek tabloları kurar (CREATE TABLE IF NOT EXISTS — var olan tabloya
     * dokunmaz). Açık transaction varken DDL çalıştırılmaz.
     */
    public static function uygula(): void
    {
        $db = Database::getInstance();
        if ($db->inTransaction()) {
            return;
        }
        foreach (self::tablolar() as $sql) {
            $db->query($sql);
        }
    }

    /** imza = sürüm + şema kodu özeti + tablo sayısı */
    private static function imza(int $tabloSayisi): string
    {
        return self::SURUM . ':' . self::kodOzeti() . ':' . $tabloSayisi;
    }

    /** Şema kontrollerini taşıyan dosyaların içerik özeti (değişince kontroller bir kez yeniden çalışır). */
    private static function kodOzeti(): string
    {
        static $ozet = null;
        if ($ozet !== null) {
            return $ozet;
        }
        $parcalar = '';
        foreach (['AuthGuard.php', 'Rbac.php', 'TenantContext.php', 'Schema.php'] as $dosya) {
            $yol = __DIR__ . DIRECTORY_SEPARATOR . $dosya;
            $parcalar .= is_file($yol) ? (string)md5_file($yol) : 'yok';
        }
        return $ozet = substr(md5($parcalar), 0, 16);
    }

    /** db/schema.sql içeriği (bu sınıftaki tanımlardan üretilir). */
    public static function sqlDosyasi(): string
    {
        $cikti = "-- =====================================================================\n"
            . "--  NYMAGRO — Çekirdek veritabanı şeması\n"
            . "--\n"
            . "--  BU DOSYA ÜRETİLİR — elle düzenlemeyin. Kaynak: app/core/Schema.php\n"
            . "--  Yeniden üretmek için (depo kökünde):\n"
            . "--      php -r 'require \"app/core/Schema.php\"; echo Schema::sqlDosyasi();' > db/schema.sql\n"
            . "--\n"
            . "--  Uygulama boş bir veritabanında ilk açıldığında bu tabloları kendisi\n"
            . "--  kurar (Schema::bootstrap). Bu dosya, uygulamayı açmadan önce elle\n"
            . "--  kurmak ya da marka betiklerini (db/nymagro-*.sql) boş veritabanında\n"
            . "--  çalıştırabilmek içindir.\n"
            . "--\n"
            . "--  Tamamen idempotenttir: yalnızca CREATE TABLE IF NOT EXISTS içerir;\n"
            . "--  var olan (eski) bir tabloya dokunmaz, veri silmez/değiştirmez.\n"
            . "--      mysql -u KULLANICI -p VERITABANI < db/schema.sql\n"
            . "-- =====================================================================\n\n"
            . "SET NAMES utf8mb4;\n";
        foreach (self::tablolar() as $ad => $sql) {
            $cikti .= "\n-- " . $ad . "\n" . $sql . ";\n";
        }
        return $cikti;
    }

    /**
     * Tablo adı => CREATE TABLE IF NOT EXISTS ifadesi.
     *
     * Kolonlar koddan çıkarıldı: modellerin INSERT/UPDATE veri dizileri ve
     * $fillable listeleri, SELECT/JOIN/WHERE/ORDER kullanımları ve modellerin
     * çalışma anında eklediği (ensure*) kolon/indeksler. İndeks adları
     * TenantContext (idx_{tablo}_company / idx_{tablo}_period ve tekil
     * anahtarlar) ile modellerin ensure* metotlarındaki adlarla AYNIDIR —
     * böylece onlar bu tabloları "zaten tamam" görür ve ALTER atmaz.
     *
     * @return array<string,string>
     */
    public static function tablolar(): array
    {
        $son = ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci";

        return [
            'schema_meta' => "CREATE TABLE IF NOT EXISTS schema_meta (
    meta_key   VARCHAR(80) NOT NULL,
    meta_value VARCHAR(255) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (meta_key)
{$son}",

            'cariler' => "CREATE TABLE IF NOT EXISTS cariler (
    id                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id             INT UNSIGNED NULL,
    tip                    VARCHAR(20)  NOT NULL DEFAULT 'musteri',
    cari_kodu              VARCHAR(50)  NULL,
    unvan                  VARCHAR(255) NOT NULL,
    yetkili_kisi           VARCHAR(150) NULL,
    vergi_dairesi          VARCHAR(150) NULL,
    vergi_no               VARCHAR(20)  NULL,
    tc_kimlik_no           VARCHAR(11)  NULL,
    telefon                VARCHAR(40)  NULL,
    cep_telefon            VARCHAR(40)  NULL,
    eposta                 VARCHAR(150) NULL,
    adres                  TEXT NULL,
    il                     VARCHAR(100) NULL,
    ilce                   VARCHAR(100) NULL,
    ulke                   VARCHAR(80)  NULL DEFAULT 'Türkiye',
    bakiye                 DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    para_birimi            VARCHAR(5)   NOT NULL DEFAULT 'TRY',
    notlar                 TEXT NULL,
    sinif_1                VARCHAR(100) NULL,
    sinif_2                VARCHAR(100) NULL,
    resim_yolu             VARCHAR(255) NULL,
    vergi_muaf             TINYINT(1)   NOT NULL DEFAULT 0,
    banka_bilgileri        TEXT NULL,
    vade_gun               INT UNSIGNED NULL,
    diger_erisim_bilgileri TEXT NULL,
    silindi_mi             TINYINT(1)   NOT NULL DEFAULT 0,
    olusturulma_tarihi     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    guncellenme_tarihi     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cariler_company_kodu (company_id, cari_kodu),
    KEY idx_cariler_company (company_id),
    KEY idx_cariler_tip (tip, silindi_mi),
    KEY idx_cariler_unvan (unvan)
{$son}",

            'urunler_hizmetler' => "CREATE TABLE IF NOT EXISTS urunler_hizmetler (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    tip                VARCHAR(20)  NOT NULL DEFAULT 'urun',
    stok_kodu          VARCHAR(80)  NULL,
    barkod             VARCHAR(80)  NULL,
    ad                 VARCHAR(255) NOT NULL,
    birim              VARCHAR(30)  NOT NULL DEFAULT 'Adet',
    aciklama           TEXT NULL,
    satis_fiyati       DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    kdv_orani          DECIMAL(5,2)  NOT NULL DEFAULT 20.00,
    kdv_dahil          TINYINT(1)    NOT NULL DEFAULT 0,
    para_birimi        VARCHAR(5)    NOT NULL DEFAULT 'TRY',
    alis_fiyati        DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    alis_para_birimi   VARCHAR(5)    NOT NULL DEFAULT 'TRY',
    alis_kdv_orani     DECIMAL(5,2)  NOT NULL DEFAULT 20.00,
    alis_iskonto       DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
    stok_miktari       DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    kritik_stok        DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    koli_ici_adet      DECIMAL(18,3) NULL DEFAULT NULL,
    depo_id            INT UNSIGNED NULL,
    kategori           VARCHAR(120) NULL,
    marka              VARCHAR(120) NULL,
    resim_yolu         VARCHAR(255) NULL,
    eticaret           TINYINT(1)   NOT NULL DEFAULT 0,
    site_urun_id       INT UNSIGNED NULL,
    stok_takibi        VARCHAR(20)  NOT NULL DEFAULT 'normal',
    fatura_basligi     VARCHAR(255) NULL DEFAULT NULL,
    gtip               VARCHAR(20)  NULL DEFAULT NULL,
    silindi_mi         TINYINT(1)   NOT NULL DEFAULT 0,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    guncellenme_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_urun_company_stok_kodu (company_id, stok_kodu),
    UNIQUE KEY uq_urun_company_barkod (company_id, barkod),
    KEY idx_urunler_hizmetler_company (company_id),
    KEY idx_urun_tip (tip, silindi_mi),
    KEY idx_urun_site (site_urun_id)
{$son}",

            'depolar' => "CREATE TABLE IF NOT EXISTS depolar (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    ad                 VARCHAR(150) NOT NULL,
    adres              TEXT NULL,
    yetkili            VARCHAR(150) NULL,
    telefon            VARCHAR(40)  NULL,
    silindi_mi         TINYINT(1)   NOT NULL DEFAULT 0,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    guncellenme_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_depolar_company (company_id)
{$son}",

            // ON DUPLICATE KEY UPDATE (Urun::stokHareketiEkle) bu tekil anahtara dayanır.
            'urun_stok_depo' => "CREATE TABLE IF NOT EXISTS urun_stok_depo (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    urun_id            INT UNSIGNED NOT NULL,
    depo_id            INT UNSIGNED NOT NULL,
    miktar             DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    guncellenme_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_urun_stok_depo (urun_id, depo_id),
    KEY idx_urun_stok_depo_company (company_id),
    KEY idx_usd_depo (depo_id)
{$son}",

            'stok_hareketleri' => "CREATE TABLE IF NOT EXISTS stok_hareketleri (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    period_id          INT UNSIGNED NULL,
    urun_id            INT UNSIGNED NOT NULL,
    depo_id            INT UNSIGNED NULL,
    islem_tipi         VARCHAR(20)  NOT NULL DEFAULT 'giris',
    hareket_tipi       VARCHAR(30)  NULL,
    miktar             DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    aciklama           VARCHAR(500) NULL,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_stok_hareketleri_company (company_id),
    KEY idx_stok_hareketleri_period (period_id),
    KEY idx_sh_urun (urun_id, company_id, period_id),
    KEY idx_sh_depo (depo_id),
    KEY idx_sh_tarih (olusturulma_tarihi)
{$son}",

            'varyantlar' => "CREATE TABLE IF NOT EXISTS varyantlar (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    ad                 VARCHAR(120) NOT NULL,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_varyantlar_company (company_id)
{$son}",

            'varyant_degerleri' => "CREATE TABLE IF NOT EXISTS varyant_degerleri (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    varyant_id         INT UNSIGNED NOT NULL,
    deger              VARCHAR(120) NOT NULL,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_varyant_degerleri_company (company_id),
    KEY idx_vd_varyant (varyant_id)
{$son}",

            'urun_varyant_degerleri' => "CREATE TABLE IF NOT EXISTS urun_varyant_degerleri (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    urun_id            INT UNSIGNED NOT NULL,
    varyant_deger_id   INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_uvd_urun (urun_id),
    KEY idx_urun_varyant_degerleri_company (company_id),
    KEY idx_uvd_deger (varyant_deger_id)
{$son}",

            // tip: kasa | banka | kredi_karti | … (VARCHAR — kod yeni tip ekleyebilir)
            'kasa_banka' => "CREATE TABLE IF NOT EXISTS kasa_banka (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    tip                VARCHAR(20)  NOT NULL DEFAULT 'kasa',
    hesap_adi          VARCHAR(150) NOT NULL,
    banka_adi          VARCHAR(150) NULL,
    sube               VARCHAR(150) NULL,
    hesap_no           VARCHAR(60)  NULL,
    iban               VARCHAR(40)  NULL,
    para_birimi        VARCHAR(5)   NOT NULL DEFAULT 'TRY',
    acilis_bakiyesi    DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    guncel_bakiye      DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    aciklama           TEXT NULL,
    silindi_mi         TINYINT(1)   NOT NULL DEFAULT 0,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    guncellenme_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_kasa_banka_company (company_id),
    KEY idx_kasa_banka_tip (tip, silindi_mi)
{$son}",

            // islem_tipi: giris | cikis ; hareket_tipi: tahsilat, odeme, gelir, gider,
            // virman_giris, virman_cikis, kredi_odeme … (VARCHAR — serbest)
            'kasa_hareketleri' => "CREATE TABLE IF NOT EXISTS kasa_hareketleri (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    period_id          INT UNSIGNED NULL,
    kasa_id            INT UNSIGNED NULL,
    kasa_banka_id      INT UNSIGNED NULL,
    karsi_kasa_id      INT UNSIGNED NULL,
    cari_id            INT UNSIGNED NULL,
    fatura_id          INT UNSIGNED NULL,
    islem_tipi         VARCHAR(10)  NOT NULL DEFAULT 'giris',
    hareket_tipi       VARCHAR(30)  NULL,
    odeme_yontemi      VARCHAR(30)  NULL DEFAULT NULL,
    tutar              DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    para_birimi        VARCHAR(5)   NOT NULL DEFAULT 'TRY',
    kur                DECIMAL(18,6) NOT NULL DEFAULT 1.000000,
    tarih              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    belge_no           VARCHAR(80)  NULL,
    aciklama           VARCHAR(500) NULL,
    silindi_mi         TINYINT(1)   NOT NULL DEFAULT 0,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    guncellenme_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_kasa_hareketleri_company (company_id),
    KEY idx_kasa_hareketleri_period (period_id),
    KEY idx_kh_cari (cari_id, company_id, period_id),
    KEY idx_kh_kasa (kasa_id, company_id, period_id),
    KEY idx_kh_tarih (tarih),
    KEY idx_kh_fatura (fatura_id)
{$son}",

            // belge_tipi/durum bilinçli olarak VARCHAR (bkz. Fatura::ensureBelgeTipiVeDurumEsnek):
            // belge_tipi: satis, alis, iade_satis, iade_alis, perakende, numune, irsaliye, proforma, siparis
            // durum: taslak, onaylandi, odendi, kismi_odendi, iptal
            'faturalar' => "CREATE TABLE IF NOT EXISTS faturalar (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id           INT UNSIGNED NULL,
    period_id            INT UNSIGNED NULL,
    depo_id              INT NULL,
    sevk_turu            VARCHAR(20) NULL DEFAULT NULL,
    hedef_depo_id        INT NULL DEFAULT NULL,
    kaynak_irsaliye_id   INT NULL DEFAULT NULL,
    irsaliye_kullanildi  TINYINT(1) NOT NULL DEFAULT 0,
    kaynak_teklif_id     INT NULL DEFAULT NULL,
    teklif_kullanildi    TINYINT(1) NOT NULL DEFAULT 0,
    kaynak_ebelge_id     INT UNSIGNED NULL,
    belge_tipi           VARCHAR(20) NOT NULL,
    fatura_no            VARCHAR(80) NULL,
    cari_id              INT UNSIGNED NULL,
    fatura_tarihi        DATE NULL,
    vade_tarihi          DATE NULL,
    ara_toplam           DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    iskonto_tutari       DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    kdv_tutari           DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    genel_toplam         DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    ara_toplam_doviz     DECIMAL(18,2) NULL DEFAULT NULL,
    iskonto_tutari_doviz DECIMAL(18,2) NULL DEFAULT NULL,
    kdv_tutari_doviz     DECIMAL(18,2) NULL DEFAULT NULL,
    genel_toplam_doviz   DECIMAL(18,2) NULL DEFAULT NULL,
    odenen_tutar         DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    kalan_tutar          DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    para_birimi          VARCHAR(5)  NOT NULL DEFAULT 'TRY',
    kur                  DECIMAL(18,6) NOT NULL DEFAULT 1.000000,
    durum                VARCHAR(20) NOT NULL DEFAULT 'taslak',
    odeme_sekli          VARCHAR(30) NULL,
    aciklama             TEXT NULL,
    created_by           INT UNSIGNED NULL,
    silindi_mi           TINYINT(1)  NOT NULL DEFAULT 0,
    olusturulma_tarihi   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    guncellenme_tarihi   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fatura_no_aktif      VARCHAR(80) AS (IF(silindi_mi = 0, fatura_no, NULL)) VIRTUAL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fatura_company_period_no_tip (company_id, period_id, fatura_no, belge_tipi),
    UNIQUE KEY uq_faturalar_no_aktif (company_id, period_id, fatura_no_aktif),
    KEY idx_faturalar_company (company_id),
    KEY idx_faturalar_period (period_id),
    KEY idx_faturalar_cari (cari_id, company_id, period_id),
    KEY idx_faturalar_tip_tarih (belge_tipi, fatura_tarihi),
    KEY idx_faturalar_ebelge (kaynak_ebelge_id)
{$son}",

            'fatura_kalemleri' => "CREATE TABLE IF NOT EXISTS fatura_kalemleri (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    period_id          INT UNSIGNED NULL,
    fatura_id          INT UNSIGNED NOT NULL,
    urun_id            INT UNSIGNED NULL,
    urun_adi           VARCHAR(255) NOT NULL DEFAULT '',
    aciklama           TEXT NULL,
    miktar             DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
    birim              VARCHAR(30)  NOT NULL DEFAULT 'Adet',
    birim_fiyat        DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    iskonto_orani      DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
    iskonto_tutari     DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    kdv_orani          DECIMAL(5,2)  NOT NULL DEFAULT 20.00,
    kdv_tutari         DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    ara_toplam         DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    toplam             DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    sira_no            INT NOT NULL DEFAULT 1,
    silindi_mi         TINYINT(1)   NOT NULL DEFAULT 0,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fatura_kalemleri_company (company_id),
    KEY idx_fatura_kalemleri_period (period_id),
    KEY idx_fk_fatura (fatura_id, company_id, period_id),
    KEY idx_fk_urun (urun_id, company_id, period_id)
{$son}",

            'masraf_kategoriler' => "CREATE TABLE IF NOT EXISTS masraf_kategoriler (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    parent_id          INT UNSIGNED NULL,
    ad                 VARCHAR(150) NOT NULL,
    renk               VARCHAR(20)  NULL,
    sira               INT NOT NULL DEFAULT 0,
    silindi_mi         TINYINT(1)   NOT NULL DEFAULT 0,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_masraf_kategoriler_company (company_id),
    KEY idx_mk_parent (parent_id)
{$son}",

            // odeme_durumu: bekliyor | odendi | gecikti (VARCHAR)
            'masraflar' => "CREATE TABLE IF NOT EXISTS masraflar (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id          INT UNSIGNED NULL,
    period_id           INT UNSIGNED NULL,
    kategori_id         INT UNSIGNED NULL,
    kasa_id             INT UNSIGNED NULL,
    personel_id         INT UNSIGNED NULL,
    personel_hareket_id INT UNSIGNED NULL,
    islem_tarihi        DATE NULL,
    vade_tarihi         DATE NULL,
    belge_no            VARCHAR(80)  NULL,
    aciklama            VARCHAR(500) NULL,
    tutar               DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    kdv_orani           DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
    kdv_tutari          DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    para_birimi         VARCHAR(5)   NOT NULL DEFAULT 'TRY',
    odeme_durumu        VARCHAR(20)  NOT NULL DEFAULT 'bekliyor',
    odeme_tarihi        DATE NULL,
    tekrarlayan         TINYINT(1)   NOT NULL DEFAULT 0,
    tekrar_periyot      VARCHAR(20)  NULL,
    notlar              VARCHAR(255) NULL,
    silindi_mi          TINYINT(1)   NOT NULL DEFAULT 0,
    olusturulma_tarihi  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    guncelleme_tarihi   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_masraflar_company (company_id),
    KEY idx_masraflar_period (period_id),
    KEY idx_masraf_kategori (kategori_id),
    KEY idx_masraf_tarih (islem_tarihi),
    KEY idx_masraf_vade (vade_tarihi)
{$son}",

            'personeller' => "CREATE TABLE IF NOT EXISTS personeller (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    ad                 VARCHAR(150) NOT NULL,
    gorev              VARCHAR(120) NULL,
    departman          VARCHAR(120) NULL,
    maas               DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    aktif_mi           TINYINT(1)   NOT NULL DEFAULT 1,
    notlar             TEXT NULL,
    silindi_mi         TINYINT(1)   NOT NULL DEFAULT 0,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    guncellenme_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_personeller_company (company_id)
{$son}",

            // tip ENUM'u Personel/Masraf::ensure* ile AYNI olmalı: bu modeller kolon
            // tipinde 'sgk' göremezse her istekte MODIFY atar.
            'personel_hareketleri' => "CREATE TABLE IF NOT EXISTS personel_hareketleri (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    period_id          INT UNSIGNED NULL,
    personel_id        INT UNSIGNED NOT NULL,
    masraf_id          INT NULL,
    kasa_id            INT UNSIGNED NULL,
    tarih              DATE NULL,
    tip                ENUM('maas','sgk','sigorta','yemek','yol','prim','ek_odeme','avans','kesinti','odeme') NOT NULL,
    tutar              DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    aciklama           VARCHAR(500) NULL,
    odeme_durumu       VARCHAR(20)  NOT NULL DEFAULT 'bekliyor',
    belge_no           VARCHAR(80)  NULL,
    para_birimi        VARCHAR(5)   NOT NULL DEFAULT 'TRY',
    silindi_mi         TINYINT(1)   NOT NULL DEFAULT 0,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_personel_hareketleri_company (company_id),
    KEY idx_personel_hareketleri_period (period_id),
    KEY idx_ph_personel (personel_id),
    KEY idx_ph_masraf (masraf_id)
{$son}",

            // ── Marka betikleri (db/nymagro-*.sql) boş veritabanında da çalışsın diye ──
            // users: AuthGuard::ensureUsersTable + ensureUserProfileColumns + Rbac::ensureSchema
            // sonrası oluşan son yapı (AuthGuard/Rbac bu kolonları zaten var görür).
            'users' => "CREATE TABLE IF NOT EXISTS users (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username             VARCHAR(80)  NOT NULL,
    email                VARCHAR(150) NULL,
    phone                VARCHAR(50) NULL,
    password_hash        VARCHAR(255) NOT NULL,
    full_name            VARCHAR(150) NOT NULL,
    title                VARCHAR(120) NULL,
    bio                  TEXT NULL,
    avatar_path          VARCHAR(255) NULL,
    role                 VARCHAR(50) NOT NULL DEFAULT 'user',
    role_id              INT UNSIGNED NULL,
    status               ENUM('active','passive','locked') NOT NULL DEFAULT 'active',
    status_changed_at    DATETIME NULL,
    last_login_at        DATETIME NULL,
    failed_login_count   INT UNSIGNED NOT NULL DEFAULT 0,
    locked_until         DATETIME NULL,
    created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    KEY idx_users_status (status)
{$son}",

            // site_settings / site_urunler / site_galeri: SiteIcerik::ensureTables()
            // (+ ensureUrunlerColumns) sonrası oluşan yapıyla birebir aynı.
            'site_settings' => "CREATE TABLE IF NOT EXISTS site_settings (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    setting_key   VARCHAR(80) NOT NULL,
    setting_value TEXT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_settings_key (setting_key)
{$son}",

            'site_urunler' => "CREATE TABLE IF NOT EXISTS site_urunler (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sira          INT NOT NULL DEFAULT 0,
    kategori      VARCHAR(20) NOT NULL DEFAULT 'micro',
    ad_tr         VARCHAR(120) NOT NULL,
    ad_en         VARCHAR(120) NULL,
    ad_ru         VARCHAR(120) NULL,
    slug_tr       VARCHAR(140) NULL,
    slug_en       VARCHAR(140) NULL,
    slug_ru       VARCHAR(140) NULL,
    aciklama_tr   VARCHAR(500) NULL,
    aciklama_en   VARCHAR(500) NULL,
    aciklama_ru   VARCHAR(500) NULL,
    sezon_tr      VARCHAR(120) NULL,
    sezon_en      VARCHAR(120) NULL,
    sezon_ru      VARCHAR(120) NULL,
    paketleme_tr  VARCHAR(255) NULL,
    paketleme_en  VARCHAR(255) NULL,
    paketleme_ru  VARCHAR(255) NULL,
    pazarlar      VARCHAR(255) NULL,
    tescil_no     VARCHAR(30) NULL,
    ph_araligi    VARCHAR(20) NULL,
    icerik_tr     TEXT NULL,
    icerik_en     TEXT NULL,
    icerik_ru     TEXT NULL,
    doz_tr        TEXT NULL,
    doz_en        TEXT NULL,
    doz_ru        TEXT NULL,
    panel_urun_id INT UNSIGNED NULL,
    gorsel        VARCHAR(255) NOT NULL,
    etiket        VARCHAR(40)  NOT NULL DEFAULT 'FRESH',
    aktif_mi      TINYINT(1)   NOT NULL DEFAULT 1,
    silindi_mi    TINYINT(1)   NOT NULL DEFAULT 0,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_slug_tr (slug_tr),
    UNIQUE KEY uq_slug_en (slug_en),
    KEY idx_aktif (aktif_mi, silindi_mi)
{$son}",

            'site_galeri' => "CREATE TABLE IF NOT EXISTS site_galeri (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    sira        INT NOT NULL DEFAULT 0,
    gorsel      VARCHAR(255) NOT NULL,
    etiket_tr   VARCHAR(120) NULL,
    etiket_en   VARCHAR(120) NULL,
    etiket_ru   VARCHAR(120) NULL,
    aktif_mi    TINYINT(1) NOT NULL DEFAULT 1,
    silindi_mi  TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
{$son}",
        ];
    }
}
