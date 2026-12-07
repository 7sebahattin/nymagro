-- =====================================================================
--  NYMAGRO — İç içe transaction hatasından kalmış olabilecek YETİM kayıtlar
--
--  Arka plan (K2): Eskiden Database::rollBack() hangi seviyeden çağrılırsa
--  çağrılsın GERÇEK işlemi geri alıyordu; Urun::stokHareketiEkle() ise bir
--  hata yakalayınca rollBack() + "return false" yapıp hatayı yutuyordu.
--  Fatura::ekle()/guncelle() ve iptal/silme akışı bu dönüşü kontrol etmediği
--  için şu tablo oluşabiliyordu:
--    - fatura başlığı ve hatadan ÖNCEKİ kalemler/stok hareketleri geri alındı,
--    - hatadan SONRAKİ kalemler, stok hareketleri, depo/toplam stok
--      güncellemeleri ve cari bakiye güncellemesi autocommit ile KALICI oldu,
--    - kullanıcıya "Fatura kaydedildi" denildi.
--  Kod düzeltildi (savepoint tabanlı iç içe transaction + istisna yeniden
--  fırlatma). Bu betik, düzeltmeden ÖNCE oluşmuş olabilecek kalıntıları bulur.
--
--  Bu betik yalnızca RAPORLAR (yalnızca SELECT); hiçbir şeyi değiştirmez
--  veya silmez. Çıkan kayıtları düzeltmeden önce tek tek inceleyin; özellikle
--  stok miktarları yetim hareketlerle birlikte DEĞİŞMİŞ olabilir (4. sorgu).
--
--  ⚠️ Herhangi bir düzeltmeden önce yedek alın:
--      mysqldump -u KULLANICI -p VERITABANI > yedek_$(date +%F).sql
-- =====================================================================

-- ---------------------------------------------------------------------
-- 0) Özet — her kategoride kaç şüpheli kayıt var?
--    Hepsi 0 ise veri temiz görünüyor; aşağıdaki ayrıntı sorgularına
--    gerek yok.
-- ---------------------------------------------------------------------
SELECT 'fatura_kalemleri: faturası olmayan kalem' AS kategori,
       COUNT(*) AS adet
FROM fatura_kalemleri fk
LEFT JOIN faturalar f ON f.id = fk.fatura_id
WHERE f.id IS NULL
UNION ALL
SELECT 'fatura_kalemleri: faturası başka şirkette olan kalem',
       COUNT(*)
FROM fatura_kalemleri fk
INNER JOIN faturalar f ON f.id = fk.fatura_id
WHERE fk.company_id IS NOT NULL AND f.company_id IS NOT NULL
  AND fk.company_id <> f.company_id
UNION ALL
SELECT 'stok_hareketleri: ilgili faturası olmayan fatura hareketi',
       COUNT(*)
FROM (
    SELECT sh.id, sh.company_id,
           TRIM(REGEXP_REPLACE(
               SUBSTRING(sh.aciklama, LOCATE(' #', sh.aciklama) + 2),
               ' (düzenleme|iptal/silme — stok geri alma)$', ''
           )) AS fatura_no
    FROM stok_hareketleri sh
    WHERE sh.aciklama REGEXP '^(Satış Faturası|Alış Faturası|İrsaliye|İade Faturası|Perakende Satış|Numune Fişi) #'
) h
LEFT JOIN faturalar f ON f.fatura_no = h.fatura_no AND f.company_id <=> h.company_id
WHERE f.id IS NULL
UNION ALL
SELECT 'audit_logs: oluşturuldu denip faturası olmayan kayıt',
       COUNT(*)
FROM audit_logs a
LEFT JOIN faturalar f ON f.id = CAST(a.record_id AS UNSIGNED)
WHERE a.action = 'CREATE' AND a.module IN ('SATIS', 'ALIS')
  AND a.description LIKE 'Fatura oluşturuldu:%'
  AND f.id IS NULL;

-- ---------------------------------------------------------------------
-- 1) Faturası OLMAYAN fatura kalemleri (asıl yetimler)
--    Başlık geri alınmış, sonraki kalemler kalıcı olmuş. fatura_id değeri
--    hiçbir faturaya karşılık gelmez (AUTO_INCREMENT geri alınmadığı için
--    bu id bir daha kullanılmamıştır).
-- ---------------------------------------------------------------------
SELECT
    fk.id            AS kalem_id,
    fk.fatura_id     AS yetim_fatura_id,
    fk.company_id,
    fk.period_id,
    fk.sira_no,
    fk.urun_id,
    fk.urun_adi,
    fk.miktar,
    fk.birim,
    fk.toplam,
    fk.silindi_mi
FROM fatura_kalemleri fk
LEFT JOIN faturalar f ON f.id = fk.fatura_id
WHERE f.id IS NULL
ORDER BY fk.fatura_id, fk.sira_no, fk.id;

-- ---------------------------------------------------------------------
-- 1b) Yetim kalemlerin fatura bazında özeti
-- ---------------------------------------------------------------------
SELECT
    fk.fatura_id                         AS yetim_fatura_id,
    fk.company_id,
    fk.period_id,
    COUNT(*)                             AS kalem_sayisi,
    MIN(fk.sira_no)                      AS ilk_sira_no,
    GROUP_CONCAT(fk.urun_adi ORDER BY fk.sira_no SEPARATOR ' | ') AS urunler,
    SUM(fk.toplam)                       AS yetim_toplam
FROM fatura_kalemleri fk
LEFT JOIN faturalar f ON f.id = fk.fatura_id
WHERE f.id IS NULL
GROUP BY fk.fatura_id, fk.company_id, fk.period_id
ORDER BY fk.fatura_id;

-- ---------------------------------------------------------------------
-- 2) Faturası başka şirkette görünen kalemler (tutarsız bağ)
-- ---------------------------------------------------------------------
SELECT
    fk.id          AS kalem_id,
    fk.fatura_id,
    fk.company_id  AS kalem_company_id,
    f.company_id   AS fatura_company_id,
    f.fatura_no,
    fk.urun_adi,
    fk.miktar
FROM fatura_kalemleri fk
INNER JOIN faturalar f ON f.id = fk.fatura_id
WHERE fk.company_id IS NOT NULL AND f.company_id IS NOT NULL
  AND fk.company_id <> f.company_id
ORDER BY fk.fatura_id, fk.id;

-- ---------------------------------------------------------------------
-- 3) İlgili faturası OLMAYAN, fatura açıklamalı stok hareketleri
--    Fatura akışı stok hareketine şu açıklamayı yazar (Fatura::stokAciklamaEtiketi):
--      "<Etiket> #<fatura_no>"                               (kayıt)
--      "<Etiket> #<fatura_no> düzenleme"                     (düzenleme)
--      "<Etiket> #<fatura_no> iptal/silme — stok geri alma"  (iptal/silme)
--    Aynı şirkette o numarada (silinmiş dahil) hiç fatura yoksa hareket
--    yetimdir: stok miktarını etkilemiştir ama dayanağı yoktur.
--    NOT: fatura numarası sonradan değiştirilmiş faturalar da burada
--    görünebilir — yanlış pozitifleri tarih/miktar ile ayıklayın.
-- ---------------------------------------------------------------------
SELECT
    h.id               AS stok_hareket_id,
    h.company_id,
    h.period_id,
    h.urun_id,
    u.ad               AS urun_adi,
    h.depo_id,
    h.islem_tipi,
    h.miktar,
    h.aciklama,
    h.fatura_no        AS aranan_fatura_no,
    h.olusturulma_tarihi
FROM (
    SELECT sh.*,
           TRIM(REGEXP_REPLACE(
               SUBSTRING(sh.aciklama, LOCATE(' #', sh.aciklama) + 2),
               ' (düzenleme|iptal/silme — stok geri alma)$', ''
           )) AS fatura_no
    FROM stok_hareketleri sh
    WHERE sh.aciklama REGEXP '^(Satış Faturası|Alış Faturası|İrsaliye|İade Faturası|Perakende Satış|Numune Fişi) #'
) h
LEFT JOIN faturalar f ON f.fatura_no = h.fatura_no AND f.company_id <=> h.company_id
LEFT JOIN urunler_hizmetler u ON u.id = h.urun_id
WHERE f.id IS NULL
ORDER BY h.company_id, h.fatura_no, h.id;

-- ---------------------------------------------------------------------
-- 4) Yetim stok hareketlerinin ürün/depo bazında net etkisi
--    Bu hareketler urunler_hizmetler.stok_miktari ve urun_stok_depo.miktar
--    değerlerine de yansımıştır. Düzeltme planlarken bu net etki kadar
--    ters hareket gerekebilir (KARAR VERMEDEN ÖNCE fiziki sayımla doğrulayın).
-- ---------------------------------------------------------------------
SELECT
    h.company_id,
    h.urun_id,
    u.ad AS urun_adi,
    h.depo_id,
    SUM(CASE WHEN h.islem_tipi = 'giris' THEN h.miktar ELSE -h.miktar END) AS yetim_net_etki,
    COUNT(*) AS hareket_sayisi
FROM (
    SELECT sh.*,
           TRIM(REGEXP_REPLACE(
               SUBSTRING(sh.aciklama, LOCATE(' #', sh.aciklama) + 2),
               ' (düzenleme|iptal/silme — stok geri alma)$', ''
           )) AS fatura_no
    FROM stok_hareketleri sh
    WHERE sh.aciklama REGEXP '^(Satış Faturası|Alış Faturası|İrsaliye|İade Faturası|Perakende Satış|Numune Fişi) #'
) h
LEFT JOIN faturalar f ON f.fatura_no = h.fatura_no AND f.company_id <=> h.company_id
LEFT JOIN urunler_hizmetler u ON u.id = h.urun_id
WHERE f.id IS NULL
GROUP BY h.company_id, h.urun_id, u.ad, h.depo_id
ORDER BY h.company_id, h.urun_id, h.depo_id;

-- ---------------------------------------------------------------------
-- 5) "Fatura oluşturuldu" diye denetim kaydı yazılmış ama faturası olmayan
--    kayıtlar. Audit::log, Fatura::ekle() içinde commit()'ten sonra
--    çağrılıyordu; eski hatada commit() sessizce false dönüp akış devam
--    ettiği için denetim kaydı yazıldı ama fatura yoktu. Kullanıcıya hangi
--    anda "kaydedildi" denildiğini bu sorgu gösterir.
-- ---------------------------------------------------------------------
SELECT
    a.id           AS audit_id,
    a.created_at,
    a.user_snapshot,
    a.company_id,
    a.period_id,
    a.module,
    a.record_id    AS yok_olan_fatura_id,
    a.description
FROM audit_logs a
LEFT JOIN faturalar f ON f.id = CAST(a.record_id AS UNSIGNED)
WHERE a.action = 'CREATE' AND a.module IN ('SATIS', 'ALIS')
  AND a.description LIKE 'Fatura oluşturuldu:%'
  AND f.id IS NULL
ORDER BY a.id;

-- ---------------------------------------------------------------------
-- 6) (Bilgi) Toplam stok ile stok defteri uyuşmazlığı
--    urunler_hizmetler.stok_miktari, ürünün stok_hareketleri toplamından
--    farklıysa defter dışı bir yazma (ör. yarım kalmış bir işlem) olmuş
--    olabilir. Bu sorgu YALNIZCA ipucudur: eski sürümlerde hareket yazmadan
--    stok değiştiren yollar da vardı, her fark bu hatadan kaynaklanmaz.
-- ---------------------------------------------------------------------
SELECT
    u.id          AS urun_id,
    u.company_id,
    u.ad          AS urun_adi,
    u.stok_miktari,
    COALESCE(d.defter_net, 0)                  AS defter_net,
    u.stok_miktari - COALESCE(d.defter_net, 0) AS fark
FROM urunler_hizmetler u
LEFT JOIN (
    SELECT urun_id, company_id,
           SUM(CASE WHEN islem_tipi = 'giris' THEN miktar ELSE -miktar END) AS defter_net
    FROM stok_hareketleri
    GROUP BY urun_id, company_id
) d ON d.urun_id = u.id AND d.company_id <=> u.company_id
WHERE u.silindi_mi = 0
  AND ABS(u.stok_miktari - COALESCE(d.defter_net, 0)) > 0.0001
ORDER BY u.company_id, u.id;
