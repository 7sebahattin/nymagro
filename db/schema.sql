-- =====================================================================
--  NYMAGRO — Çekirdek veritabanı şeması
--
--  BU DOSYA ÜRETİLİR — elle düzenlemeyin. Kaynak: app/core/Schema.php
--  Yeniden üretmek için (depo kökünde):
--      php -r 'require "app/core/Schema.php"; echo Schema::sqlDosyasi();' > db/schema.sql
--
--  Uygulama boş bir veritabanında ilk açıldığında bu tabloları kendisi
--  kurar (Schema::bootstrap). Bu dosya, uygulamayı açmadan önce elle
--  kurmak ya da marka betiklerini (db/nymagro-*.sql) boş veritabanında
--  çalıştırabilmek içindir.
--
--  Tamamen idempotenttir: yalnızca CREATE TABLE IF NOT EXISTS içerir;
--  var olan (eski) bir tabloya dokunmaz, veri silmez/değiştirmez.
--      mysql -u KULLANICI -p VERITABANI < db/schema.sql
-- =====================================================================

SET NAMES utf8mb4;

-- schema_meta
CREATE TABLE IF NOT EXISTS schema_meta (
    meta_key   VARCHAR(80) NOT NULL,
    meta_value VARCHAR(255) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (meta_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- cariler
CREATE TABLE IF NOT EXISTS cariler (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- urunler_hizmetler
CREATE TABLE IF NOT EXISTS urunler_hizmetler (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- depolar
CREATE TABLE IF NOT EXISTS depolar (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- urun_stok_depo
CREATE TABLE IF NOT EXISTS urun_stok_depo (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- stok_hareketleri
CREATE TABLE IF NOT EXISTS stok_hareketleri (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- varyantlar
CREATE TABLE IF NOT EXISTS varyantlar (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    ad                 VARCHAR(120) NOT NULL,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_varyantlar_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- varyant_degerleri
CREATE TABLE IF NOT EXISTS varyant_degerleri (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    varyant_id         INT UNSIGNED NOT NULL,
    deger              VARCHAR(120) NOT NULL,
    olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_varyant_degerleri_company (company_id),
    KEY idx_vd_varyant (varyant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- urun_varyant_degerleri
CREATE TABLE IF NOT EXISTS urun_varyant_degerleri (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         INT UNSIGNED NULL,
    urun_id            INT UNSIGNED NOT NULL,
    varyant_deger_id   INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_uvd_urun (urun_id),
    KEY idx_urun_varyant_degerleri_company (company_id),
    KEY idx_uvd_deger (varyant_deger_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- kasa_banka
CREATE TABLE IF NOT EXISTS kasa_banka (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- kasa_hareketleri
CREATE TABLE IF NOT EXISTS kasa_hareketleri (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- faturalar
CREATE TABLE IF NOT EXISTS faturalar (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- fatura_kalemleri
CREATE TABLE IF NOT EXISTS fatura_kalemleri (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- masraf_kategoriler
CREATE TABLE IF NOT EXISTS masraf_kategoriler (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- masraflar
CREATE TABLE IF NOT EXISTS masraflar (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- personeller
CREATE TABLE IF NOT EXISTS personeller (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- personel_hareketleri
CREATE TABLE IF NOT EXISTS personel_hareketleri (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- users
CREATE TABLE IF NOT EXISTS users (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- site_settings
CREATE TABLE IF NOT EXISTS site_settings (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    setting_key   VARCHAR(80) NOT NULL,
    setting_value TEXT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_settings_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- site_urunler
CREATE TABLE IF NOT EXISTS site_urunler (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

-- site_galeri
CREATE TABLE IF NOT EXISTS site_galeri (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;
