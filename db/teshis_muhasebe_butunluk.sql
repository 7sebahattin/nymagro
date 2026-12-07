-- ============================================================================
-- Teşhis: 2. hata raporundaki hataların GEÇMİŞTE bıraktığı tutarsız veriler
-- ----------------------------------------------------------------------------
-- YALNIZCA SELECT içerir; hiçbir veriyi değiştirmez. Canlı veritabanında
-- yedek aldıktan sonra çalıştırın ve sonuçları gözden geçirin. Kod düzeltmeleri
-- yeni kayıtları korur, ancak eski hatalı kayıtları KENDİLİĞİNDEN düzeltmez.
--
-- Çalıştırma:  mysql -u KULLANICI -p VERITABANI < db/teshis_muhasebe_butunluk.sql
-- ============================================================================

-- 1) [K1, Y2] Saklanan cari bakiyesi, faturalar + kasa hareketlerinden
--    hesaplanan bakiyeden farklı olan cariler. Düzeltme: ilgili müşteri /
--    tedarikçi detayında "Fatura Bakiyelerini Yeniden Hesapla" (dönem açıkken).
SELECT c.company_id, c.id AS cari_id, c.unvan, c.bakiye AS saklanan_bakiye,
       ROUND(
         COALESCE((SELECT SUM(CASE
                    WHEN f.belge_tipi IN ('satis','perakende') THEN f.genel_toplam
                    WHEN f.belge_tipi = 'alis'       THEN -f.genel_toplam
                    WHEN f.belge_tipi = 'iade_satis' THEN -f.genel_toplam
                    WHEN f.belge_tipi = 'iade_alis'  THEN f.genel_toplam
                    ELSE 0 END)
                   FROM faturalar f
                   WHERE f.cari_id = c.id AND f.silindi_mi = 0 AND f.durum <> 'iptal'
                     AND f.company_id = c.company_id), 0)
         - COALESCE((SELECT SUM(k.tutar) FROM kasa_hareketleri k
                     WHERE k.cari_id = c.id AND k.islem_tipi = 'giris' AND k.silindi_mi = 0
                       AND k.company_id = c.company_id), 0)
         + COALESCE((SELECT SUM(k.tutar) FROM kasa_hareketleri k
                     WHERE k.cari_id = c.id AND k.islem_tipi = 'cikis' AND k.silindi_mi = 0
                       AND k.company_id = c.company_id), 0), 2) AS hesaplanan_bakiye
FROM cariler c
WHERE c.silindi_mi = 0
HAVING ABS(saklanan_bakiye - hesaplanan_bakiye) > 0.009
ORDER BY c.company_id, c.unvan;

-- 2) [K1] Silinmiş/iptal faturalara hâlâ bağlı ödeme uygulama kayıtları
--    (bu ödemeler carinin diğer açık faturalarına dağıtılmamış olabilir).
SELECT f.company_id, f.cari_id, f.id AS fatura_id, f.fatura_no, f.durum, f.silindi_mi,
       SUM(fou.tutar) AS uygulanmis_tutar
FROM fatura_odeme_uygulamalari fou
JOIN faturalar f ON f.id = fou.fatura_id
WHERE f.silindi_mi = 1 OR f.durum = 'iptal'
GROUP BY f.company_id, f.cari_id, f.id, f.fatura_no, f.durum, f.silindi_mi
ORDER BY f.company_id, f.cari_id;

-- 3) [K2] KDV'li ödenmiş masraflarda kasadan düşülen tutar masraf tutarından
--    (KDV dahil) FAZLA: eski kod kasaya tutar + kdv_tutari yazıyordu.
--    fazla_dusulen kadar kasa/banka bakiyesi düşük görünür.
SELECT m.company_id, m.period_id, m.id AS masraf_id, m.islem_tarihi, m.aciklama,
       m.tutar AS masraf_tutari_kdv_dahil, m.kdv_tutari,
       kh.id AS kasa_hareket_id, kh.kasa_id, kh.tutar AS kasadan_dusulen,
       ROUND(kh.tutar - m.tutar, 2) AS fazla_dusulen
FROM masraflar m
JOIN kasa_hareketleri kh
  ON kh.aciklama LIKE CONCAT('%[masraf#', m.id, ']%')
 AND kh.company_id = m.company_id AND kh.silindi_mi = 0
WHERE m.silindi_mi = 0 AND m.kdv_tutari > 0
  AND kh.tutar - m.tutar > 0.009
ORDER BY m.company_id, m.islem_tarihi;

-- 4) [Y3, Y4] Silinmiş ya da "ödendi" olmayan masrafa bağlı, hâlâ AKTİF kasa
--    hareketleri (eski kod silme/geri alma sırasında kasa hareketini bırakıyordu).
SELECT m.company_id, m.id AS masraf_id, m.silindi_mi AS masraf_silindi, m.odeme_durumu,
       kh.id AS kasa_hareket_id, kh.kasa_id, kh.tutar, kh.tarih
FROM masraflar m
JOIN kasa_hareketleri kh
  ON kh.aciklama LIKE CONCAT('%[masraf#', m.id, ']%')
 AND kh.company_id = m.company_id AND kh.silindi_mi = 0
WHERE m.silindi_mi = 1 OR m.odeme_durumu <> 'odendi'
ORDER BY m.company_id, kh.tarih;

-- 5) [Y5] Tek tarafı silinmiş virmanlar: bir taraf silinmiş, karşı taraf aktif.
SELECT a.company_id, a.id AS silinen_hareket, a.hareket_tipi, a.kasa_id, a.tutar, a.tarih,
       b.id AS aktif_karsi_hareket, b.kasa_id AS karsi_kasa
FROM kasa_hareketleri a
JOIN kasa_hareketleri b
  ON b.company_id = a.company_id
 AND b.kasa_id = a.karsi_kasa_id AND b.karsi_kasa_id = a.kasa_id
 AND b.tutar = a.tutar AND b.tarih = a.tarih
 AND b.hareket_tipi = CASE a.hareket_tipi WHEN 'virman_cikis' THEN 'virman_giris' ELSE 'virman_cikis' END
WHERE a.hareket_tipi IN ('virman_cikis', 'virman_giris')
  AND a.silindi_mi = 1 AND b.silindi_mi = 0
ORDER BY a.company_id, a.tarih;

-- 6) [Y1] Faturası/stok satırı kendi şirketine ait OLMAYAN (ya da hiç var
--    olmayan) bir depoya bağlı kayıtlar — sabit depo_id = 1 varsayımının izi.
SELECT 'faturalar' AS tablo, f.company_id, f.id, f.depo_id
FROM faturalar f
LEFT JOIN depolar d ON d.id = f.depo_id AND d.company_id = f.company_id
WHERE f.silindi_mi = 0 AND f.depo_id IS NOT NULL AND d.id IS NULL
UNION ALL
SELECT 'urun_stok_depo', usd.company_id, usd.urun_id, usd.depo_id
FROM urun_stok_depo usd
LEFT JOIN depolar d ON d.id = usd.depo_id AND d.company_id = usd.company_id
WHERE d.id IS NULL AND usd.miktar <> 0
ORDER BY 1, 2;
