<?php
/**
 * KasaHesap Model
 * --------------------------------------------------------
 * kasa_banka tablosunu (hesap tanımları) ve
 * kasa_hareketleri tablosunu (hareketler) yönetir.
 *
 * kasa_banka sütunları:
 *   id, tip, hesap_adi, banka_adi, sube, hesap_no, iban,
 *   para_birimi, acilis_bakiyesi, guncel_bakiye, aciklama,
 *   olusturulma_tarihi, guncellenme_tarihi, silindi_mi
 *
 * kasa_hareketleri sütunları:
 *   id, kasa_id, cari_id, islem_tipi(giris|cikis),
 *   hareket_tipi, tutar, tarih, aciklama, para_birimi, silindi_mi
 */
class KasaHesap
{
    private Database $db;

    private array $fillable = [
        'tip', 'hesap_adi', 'banka_adi', 'sube', 'hesap_no', 'iban',
        'para_birimi', 'acilis_bakiyesi', 'guncel_bakiye', 'aciklama',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        // DDL örtük commit yapar — açık transaction içindeyken çalıştırma
        // (bkz. Fatura::__construct() üzerindeki açıklama).
        if (!$this->db->inTransaction()) {
            $this->ensureOdemeYontemiColumn();
            $this->ensurePerformansIndexleri();
        }
    }

    /** kasa_hareketleri.odeme_yontemi kolonu yoksa ekler (Nakit modeliyle aynı kolon/desen — güvenlik için buradan da garanti edilir). */
    private function ensureOdemeYontemiColumn(): void
    {
        try {
            $var = $this->db->selectOne(
                "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kasa_hareketleri' AND COLUMN_NAME = 'odeme_yontemi'"
            );
            if (!$var) {
                $this->db->query("ALTER TABLE kasa_hareketleri ADD COLUMN odeme_yontemi VARCHAR(30) NULL DEFAULT NULL AFTER hareket_tipi");
            }
        } catch (\Throwable $e) { /* sessizce geç */ }
    }

    /** kasa_hareketleri.cari_id/kasa_id index'leri (Nakit modeliyle aynı desen — buradan da garanti edilir, bkz. Nakit::ensurePerformansIndexleri()). */
    private function ensurePerformansIndexleri(): void
    {
        try {
            $var = $this->db->selectOne(
                "SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kasa_hareketleri' AND INDEX_NAME = 'idx_kh_cari'"
            );
            if (!$var) {
                $this->db->query("ALTER TABLE kasa_hareketleri ADD INDEX idx_kh_cari (cari_id, company_id, period_id)");
            }
            $var2 = $this->db->selectOne(
                "SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kasa_hareketleri' AND INDEX_NAME = 'idx_kh_kasa'"
            );
            if (!$var2) {
                $this->db->query("ALTER TABLE kasa_hareketleri ADD INDEX idx_kh_kasa (kasa_id, company_id, period_id)");
            }
        } catch (\Throwable $e) { /* sessizce geç */ }
    }

    private function normalizeHareketTipi(string $islemTipi, ?string $hareketTipi = null, bool $hasCari = false): string
    {
        $legacy = [
            'para_girisi' => 'gelir',
            'para_cikisi' => 'gider',
            'transfer' => $islemTipi === 'giris' ? 'virman_giris' : 'virman_cikis',
        ];
        if ($hareketTipi !== null && isset($legacy[$hareketTipi])) {
            return $legacy[$hareketTipi];
        }

        $allowed = ['tahsilat', 'odeme', 'virman_giris', 'virman_cikis', 'gelir', 'gider'];
        if ($hareketTipi !== null && in_array($hareketTipi, $allowed, true)) {
            return $hareketTipi;
        }

        if ($hasCari) {
            return $islemTipi === 'giris' ? 'tahsilat' : 'odeme';
        }

        return $islemTipi === 'giris' ? 'gelir' : 'gider';
    }

    // ──────────────────────────────────────────────────────
    // HESAP LİSTELEME
    // ──────────────────────────────────────────────────────

    /** Tüm aktif hesaplar (opsiyonel tip filtresi) */
    public function hepsini(string $tip = ''): array
    {
        $where  = 'silindi_mi = 0';
        $where .= ' AND company_id = :company_id';
        $params = [':company_id' => TenantContext::activeCompanyId()];
        if ($tip !== '') {
            $where .= ' AND tip = :tip';
            $params[':tip'] = $tip;
        }
        return $this->db->select(
            "SELECT * FROM kasa_banka WHERE {$where} ORDER BY tip, hesap_adi",
            $params
        );
    }

    /**
     * Hesapları tipe göre grupla.
     * @return array ['kasa' => [...], 'banka' => [...], ...]
     */
    public function grupla(): array
    {
        $all     = $this->hepsini();
        $grouped = [];
        foreach ($all as $item) {
            $grouped[$item['tip']][] = $item;
        }
        return $grouped;
    }

    /** Tekil hesap */
    public function getir(int $id): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM kasa_banka WHERE id = :id AND silindi_mi = 0 AND company_id = :company_id",
            [':id' => $id, ':company_id' => TenantContext::activeCompanyId()]
        );
    }

    // ──────────────────────────────────────────────────────
    // HESAP CRUD
    // ──────────────────────────────────────────────────────

    public function ekle(array $veri): int
    {
        $temiz = array_intersect_key($veri, array_flip($this->fillable));

        if (empty($temiz['hesap_adi'])) {
            throw new InvalidArgumentException('Hesap adı boş olamaz.');
        }

        $temiz['tip']           = $temiz['tip']         ?? 'kasa';
        $temiz['para_birimi']   = $temiz['para_birimi'] ?? 'TRY';
        $acilis                 = (float)($temiz['acilis_bakiyesi'] ?? 0);
        $temiz['acilis_bakiyesi'] = $acilis;
        $temiz['guncel_bakiye'] = $acilis; // Açılışta güncel = açılış

        $id = $this->db->insert('kasa_banka', $temiz);
        Audit::log('CREATE', 'HESAP', $id, null, $temiz, 'Hesap oluşturuldu: ' . ($temiz['hesap_adi'] ?? ''));
        return $id;
    }

    public function guncelle(int $id, array $veri): int
    {
        $temiz = array_intersect_key($veri, array_flip($this->fillable));
        if (empty($temiz)) {
            return 0;
        }
        $before = $this->getir($id);
        $sonuc = $this->db->update('kasa_banka', $temiz, ['id' => $id]);
        Audit::log('UPDATE', 'HESAP', $id, $before, $temiz, 'Hesap güncellendi: ' . ($temiz['hesap_adi'] ?? ''));
        return $sonuc;
    }

    public function sil(int $id): int
    {
        $before = $this->getir($id);
        $sonuc = $this->db->update('kasa_banka', ['silindi_mi' => 1], ['id' => $id]);
        Audit::log('DELETE', 'HESAP', $id, $before, null, 'Hesap silindi: ' . ($before['hesap_adi'] ?? ''));
        return $sonuc;
    }

    // ──────────────────────────────────────────────────────
    // HAREKET LİSTELEME
    // ──────────────────────────────────────────────────────

    public function hareketler(int $kasaId, int $limit = 100, int $offset = 0): array
    {
        return $this->db->select(
            "SELECT kh.*, c.unvan AS cari_adi
             FROM   kasa_hareketleri kh
             LEFT JOIN cariler c ON c.id = kh.cari_id
             WHERE  kh.kasa_id = :kid AND kh.silindi_mi = 0
               AND kh.company_id = :company_id AND kh.period_id = :period_id
             ORDER  BY kh.tarih DESC, kh.id DESC
             LIMIT  :lim OFFSET :off",
            [':kid' => $kasaId, ':lim' => $limit, ':off' => $offset, ':company_id' => TenantContext::activeCompanyId(), ':period_id' => TenantContext::activePeriodId()]
        );
    }

    public function hareketSay(int $kasaId): int
    {
        $row = $this->db->selectOne(
            "SELECT COUNT(*) AS c FROM kasa_hareketleri WHERE kasa_id = :kid AND silindi_mi = 0 AND company_id = :company_id AND period_id = :period_id",
            [':kid' => $kasaId, ':company_id' => TenantContext::activeCompanyId(), ':period_id' => TenantContext::activePeriodId()]
        );
        return (int)($row['c'] ?? 0);
    }

    // ──────────────────────────────────────────────────────
    // HAREKET EKLEME
    // ──────────────────────────────────────────────────────

    /**
     * Para girişi veya çıkışı ekler, hesap bakiyesini günceller.
     */
    public function hareketEkle(array $data): int
    {
        $kasaId = (int)($data['kasa_id'] ?? $data['kasa_banka_id'] ?? 0);
        $tutar  = (float)$data['tutar'];
        $islem  = $data['islem_tipi']; // 'giris' | 'cikis'
        $cariId = !empty($data['cari_id']) ? (int)$data['cari_id'] : null;
        $hareketTipi = $this->normalizeHareketTipi($islem, $data['hareket_tipi'] ?? null, $cariId !== null);

        if ($tutar <= 0) {
            throw new InvalidArgumentException('Tutar sıfırdan büyük olmalıdır.');
        }
        if (!in_array($islem, ['giris', 'cikis'], true)) {
            throw new InvalidArgumentException('Geçersiz işlem tipi.');
        }
        TenantContext::assertSirketKaydi('kasa_banka', $kasaId, 'Kasa/banka hesabı bulunamadı veya bu şirkete ait değil.');
        if ($cariId !== null) {
            TenantContext::assertSirketKaydi('cariler', $cariId, 'Cari bulunamadı veya bu şirkete ait değil.');
        }

        $this->db->begin();
        try {
            $id = $this->db->insert('kasa_hareketleri', [
                'kasa_id'       => $kasaId,
                'kasa_banka_id' => $kasaId,
                'cari_id'       => $cariId,
                'islem_tipi'    => $islem,
                'hareket_tipi'  => $hareketTipi,
                'odeme_yontemi' => $data['odeme_yontemi'] ?? null,
                'tutar'         => $tutar,
                'tarih'         => $data['tarih'] ?? date('Y-m-d H:i:s'),
                'aciklama'      => $data['aciklama'] ?? '',
                'para_birimi'   => $data['para_birimi'] ?? 'TRY',
                'company_id'    => TenantContext::activeCompanyId(),
                'period_id'     => TenantContext::activePeriodId(),
            ]);

            // Bakiyeyi güncelle
            $sign = ($islem === 'giris') ? '+' : '-';
            $this->db->query(
                "UPDATE kasa_banka SET guncel_bakiye = guncel_bakiye {$sign} :tutar WHERE id = :id AND company_id = :company_id",
                [':tutar' => $tutar, ':id' => $kasaId, ':company_id' => TenantContext::activeCompanyId()]
            );

            // Cari bakiyesini güncelle — Nakit::hareketEkle() ile AYNI kalıp
            // (bilinçli olarak burada TEKRARLANIYOR: Hesaplarım > [Hesap] >
            // "Para Girişi/Çıkışı Yap" akışı, Nakit modelini DEĞİL bu modeli
            // kullanıyor; önceden burada bu adım hiç yoktu — bir cariye bu
            // ekrandan tahsilat/ödeme girildiğinde ne faturalar.kalan_tutar
            // ne de cariler.bakiye güncelleniyordu). Tahsilat/ödemeyi
            // carinin açık faturalarına en eskiden yeniye (FIFO) dağıt,
            // sonra cari bakiyeyi yeniden hesapla.
            if ($cariId !== null) {
                require_once MODELS_PATH . '/Fatura.php';
                $faturaModel = new Fatura();
                $faturaModel->fifoOdemeDagit($cariId, $islem, $tutar, $id);
                $faturaModel->recomputeCariBalance($cariId);
            }

            Audit::log('CREATE', 'HESAP', $id, null, [
                'kasa_id' => $kasaId, 'islem_tipi' => $islem, 'hareket_tipi' => $hareketTipi, 'tutar' => $tutar,
            ], "Kasa hareketi eklendi ({$islem}): {$tutar}");

            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // ──────────────────────────────────────────────────────
    // HAREKET DÜZENLE (tutar/tarih/ödeme yöntemi/açıklama düzeltme)
    // ──────────────────────────────────────────────────────

    /**
     * Bir kasa hareketinin tutarını/tarihini/ödeme yöntemini/açıklamasını
     * düzeltir. Bilinçli olarak DAR kapsamlı: hangi hesaba/cariye ait
     * olduğu ve giriş/çıkış yönü değiştirilemez — bunlar "yanlış hesaba
     * girdim" gibi daha büyük bir düzeltme gerektirir ve buradan
     * yapılamaz (silinip doğru şekilde yeniden girilmelidir).
     */
    public function hareketGuncelle(int $id, array $veri): bool
    {
        $eski = $this->db->selectOne(
            "SELECT * FROM kasa_hareketleri WHERE id = :id AND silindi_mi = 0 AND company_id = :company_id",
            [':id' => $id, ':company_id' => TenantContext::activeCompanyId()]
        );
        TenantContext::assertKayitAktifDonemde($eski, 'Hareket bulunamadı.');

        $yeniTutar = (float)($veri['tutar'] ?? 0);
        if ($yeniTutar <= 0) {
            throw new InvalidArgumentException('Tutar sıfırdan büyük olmalıdır.');
        }

        $this->db->begin();
        try {
            // Eski tutarın kasa bakiyesindeki etkisini yeni tutara göre düzelt
            // (yön/kasa/cari DEĞİŞMİYOR — sadece tutar farkı uygulanır).
            $eskiTutar = (float)$eski['tutar'];
            $fark = round($yeniTutar - $eskiTutar, 2);
            if (abs($fark) > 0.004) {
                $sign = ($eski['islem_tipi'] === 'giris') ? '+' : '-';
                $this->db->query(
                    "UPDATE kasa_banka SET guncel_bakiye = guncel_bakiye {$sign} :fark WHERE id = :id AND company_id = :company_id",
                    [':fark' => $fark, ':id' => $eski['kasa_id'], ':company_id' => TenantContext::activeCompanyId()]
                );
            }

            // Virmansa karşı taraf da aynı tutar/tarihe çekilir (iki taraf
            // her zaman eşit kalmalı; aksi halde toplam nakit bozulur).
            $karsi = $this->virmanKarsiHareketi($eski);
            if ($karsi) {
                if (abs($fark) > 0.004) {
                    $karsiIsaret = ($karsi['islem_tipi'] === 'giris') ? '+' : '-';
                    $this->db->query(
                        "UPDATE kasa_banka SET guncel_bakiye = guncel_bakiye {$karsiIsaret} :fark WHERE id = :id AND company_id = :company_id",
                        [':fark' => $fark, ':id' => $karsi['kasa_id'], ':company_id' => TenantContext::activeCompanyId()]
                    );
                }
                $this->db->update('kasa_hareketleri', [
                    'tutar' => $yeniTutar,
                    'tarih' => $veri['tarih'] ?? $karsi['tarih'],
                ], ['id' => (int)$karsi['id']]);
            }

            $this->db->update('kasa_hareketleri', [
                'tutar'         => $yeniTutar,
                'tarih'         => $veri['tarih'] ?? $eski['tarih'],
                'odeme_yontemi' => $veri['odeme_yontemi'] ?? $eski['odeme_yontemi'],
                'aciklama'      => $veri['aciklama'] ?? $eski['aciklama'],
            ], ['id' => $id]);

            // Tutar değiştiyse, bu hareketin bağlı olduğu carinin fatura
            // bakiyelerini (ve cariler.bakiye'yi) baştan yeniden hesapla.
            if (!empty($eski['cari_id'])) {
                require_once MODELS_PATH . '/Fatura.php';
                (new Fatura())->fifoBakiyeleriYenidenHesapla((int)$eski['cari_id']);
            }

            Audit::log('UPDATE', 'HESAP', $id, $eski, $veri,
                "Kasa hareketi düzenlendi: {$eskiTutar} → {$yeniTutar}");

            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // ──────────────────────────────────────────────────────
    // TRANSFER
    // ──────────────────────────────────────────────────────

    public function transfer(int $fromId, int $toId, float $tutar, string $aciklama = '', string $tarih = ''): void
    {
        if ($fromId === $toId) {
            throw new InvalidArgumentException('Kaynak ve hedef hesap aynı olamaz.');
        }
        if ($tutar <= 0) {
            throw new InvalidArgumentException('Tutar sıfırdan büyük olmalıdır.');
        }

        $tarih    = $tarih ?: date('Y-m-d H:i:s');
        $aciklama = $aciklama ?: 'Hesaplar arası transfer';
        TenantContext::assertSirketKaydi('kasa_banka', $fromId, 'Kaynak hesap bulunamadı veya bu şirkete ait değil.');
        TenantContext::assertSirketKaydi('kasa_banka', $toId, 'Hedef hesap bulunamadı veya bu şirkete ait değil.');

        $this->db->begin();
        try {
            // Kaynaktan çıkış
            $this->db->insert('kasa_hareketleri', [
                'kasa_id'       => $fromId,
                'kasa_banka_id' => $fromId,
                'karsi_kasa_id' => $toId,
                'islem_tipi'    => 'cikis',
                'hareket_tipi'  => 'virman_cikis',
                'tutar'         => $tutar,
                'tarih'         => $tarih,
                'aciklama'      => $aciklama,
                'para_birimi'   => 'TRY',
                'company_id'    => TenantContext::activeCompanyId(),
                'period_id'     => TenantContext::activePeriodId(),
            ]);
            $this->db->query(
                "UPDATE kasa_banka SET guncel_bakiye = guncel_bakiye - :t WHERE id = :id AND company_id = :company_id",
                [':t' => $tutar, ':id' => $fromId, ':company_id' => TenantContext::activeCompanyId()]
            );

            // Hedefe giriş
            $this->db->insert('kasa_hareketleri', [
                'kasa_id'       => $toId,
                'kasa_banka_id' => $toId,
                'karsi_kasa_id' => $fromId,
                'islem_tipi'    => 'giris',
                'hareket_tipi'  => 'virman_giris',
                'tutar'         => $tutar,
                'tarih'         => $tarih,
                'aciklama'      => $aciklama,
                'para_birimi'   => 'TRY',
                'company_id'    => TenantContext::activeCompanyId(),
                'period_id'     => TenantContext::activePeriodId(),
            ]);
            $this->db->query(
                "UPDATE kasa_banka SET guncel_bakiye = guncel_bakiye + :t WHERE id = :id AND company_id = :company_id",
                [':t' => $tutar, ':id' => $toId, ':company_id' => TenantContext::activeCompanyId()]
            );

            Audit::log('UPDATE', 'HESAP', $fromId, null, ['transfer_to' => $toId, 'tutar' => $tutar], "Hesaplar arası transfer: {$fromId} → {$toId}, {$tutar}");

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Bir virman hareketinin karşı tarafını bulur (transfer() iki satırı aynı
     * tutar/tarih/açıklama ile, karsi_kasa_id'leri çapraz olarak yazar).
     * Birden çok aday varsa id'si en yakın olan seçilir (aynı transfer()
     * çağrısında ardışık eklenirler). Virman değilse null.
     */
    private function virmanKarsiHareketi(array $h): ?array
    {
        $tip = (string)($h['hareket_tipi'] ?? '');
        if (!in_array($tip, ['virman_cikis', 'virman_giris'], true) || empty($h['karsi_kasa_id'])) {
            return null;
        }
        $karsiTip = $tip === 'virman_cikis' ? 'virman_giris' : 'virman_cikis';
        return $this->db->selectOne(
            "SELECT * FROM kasa_hareketleri
             WHERE company_id = :company_id AND silindi_mi = 0
               AND hareket_tipi = :karsi_tip
               AND kasa_id = :karsi_kasa AND karsi_kasa_id = :kasa
               AND tutar = :tutar AND tarih = :tarih
               AND id <> :id
             ORDER BY ABS(CAST(id AS SIGNED) - :id2) ASC
             LIMIT 1",
            [
                ':company_id' => TenantContext::activeCompanyId(),
                ':karsi_tip'  => $karsiTip,
                ':karsi_kasa' => (int)$h['karsi_kasa_id'],
                ':kasa'       => (int)$h['kasa_id'],
                ':tutar'      => $h['tutar'],
                ':tarih'      => $h['tarih'],
                ':id'         => (int)$h['id'],
                ':id2'        => (int)$h['id'],
            ]
        ) ?: null;
    }

    // ──────────────────────────────────────────────────────
    // HAREKET SİL (soft + bakiye geri al)
    // ──────────────────────────────────────────────────────

    public function hareketSil(int $id): bool
    {
        $h = $this->db->selectOne(
            "SELECT * FROM kasa_hareketleri WHERE id = :id AND silindi_mi = 0 AND company_id = :company_id",
            [':id' => $id, ':company_id' => TenantContext::activeCompanyId()]
        );
        if (!$h) {
            return false;
        }
        TenantContext::assertKayitAktifDonemde($h, 'Hareket bulunamadı.');

        $this->db->begin();
        try {
            $this->db->update('kasa_hareketleri', ['silindi_mi' => 1], ['id' => $id]);

            // Bakiyeyi tersine çevir
            $sign = ($h['islem_tipi'] === 'giris') ? '-' : '+';
            $this->db->query(
                "UPDATE kasa_banka SET guncel_bakiye = guncel_bakiye {$sign} :tutar WHERE id = :id AND company_id = :company_id",
                [':tutar' => $h['tutar'], ':id' => $h['kasa_id'], ':company_id' => TenantContext::activeCompanyId()]
            );

            // Virman (hesaplar arası transfer) iki hareketten oluşur; biri
            // silinince karşı hesabın hareketi ve bakiyesi de geri alınmalı —
            // eskiden yalnızca tek taraf geri alınıyor, toplam nakit bozuluyordu.
            $karsi = $this->virmanKarsiHareketi($h);
            if ($karsi) {
                $this->db->update('kasa_hareketleri', ['silindi_mi' => 1], ['id' => (int)$karsi['id']]);
                $karsiIsaret = ($karsi['islem_tipi'] === 'giris') ? '-' : '+';
                $this->db->query(
                    "UPDATE kasa_banka SET guncel_bakiye = guncel_bakiye {$karsiIsaret} :tutar WHERE id = :id AND company_id = :company_id",
                    [':tutar' => $karsi['tutar'], ':id' => $karsi['kasa_id'], ':company_id' => TenantContext::activeCompanyId()]
                );
            }

            // Bu hareket bir cariye bağlıysa (tahsilat/ödeme), silinen tutarın
            // faturalara FIFO ile uyguladığı etkiyi de geri almak gerekir.
            // Hangi faturaya ne kadar gittiği ayrıca izlenmediği için en
            // güvenli yol: carinin TÜM geçmiş (artık bu hareket hariç) kasa
            // hareketlerinden faturalarını baştan yeniden hesaplamak —
            // fifoBakiyeleriYenidenHesapla() zaten silindi_mi=0 filtreler.
            if (!empty($h['cari_id'])) {
                require_once MODELS_PATH . '/Fatura.php';
                (new Fatura())->fifoBakiyeleriYenidenHesapla((int)$h['cari_id']);
            }

            Audit::log('DELETE', 'HESAP', $id, $h, null, 'Kasa hareketi silindi: ' . $h['tutar']);

            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
