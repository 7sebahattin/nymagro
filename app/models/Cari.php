<?php
/**
 * Cari Model
 * --------------------------------------------------------
 * Hem Müşteri hem Tedarikçi kayıtlarını yönetir.
 * `tip` sütunu: 'musteri' | 'tedarikci' | 'her_ikisi'
 *
 * Güncelleme (v2):
 *  - aktif_mi, eticaret_mi filtre desteği
 *  - sadeceBakiyeli filtresi (kalan_tutar > 0 olanlar)
 *  - acik_bakiye  → faturalar.kalan_tutar üzerinden anlık hesap
 *  - cek_senet_bakiye → cek_senet_portfoyu üzerinden hesap
 *
 * Tüm sorgular Database::query() (prepared statements) üzerinden çalışır.
 * Doğrudan string birleştirme / kullanıcı girdisi KULLANILMAZ.
 */
class Cari
{
    private Database $db;

    /** ekle() / guncelle() için izin verilen sütunlar */
    private array $fillable = [
        'tip', 'unvan', 'yetkili_kisi', 'vergi_dairesi', 'vergi_no',
        'tc_kimlik_no', 'telefon', 'cep_telefon', 'eposta',
        'adres', 'il', 'ilce', 'ulke', 'cari_kodu',
        'bakiye', 'para_birimi', 'notlar', 'company_id',
        'sinif_1', 'sinif_2', 'resim_yolu',
        'vergi_muaf', 'banka_bilgileri', 'vade_gun', 'diger_erisim_bilgileri',
        // 'aktif_mi', 'eticaret_mi',   // v2: tabloya eklenince aktif edilecek
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ensureSiniflandirmaColumns();
        $this->ensureResimYoluColumn();
        $this->ensureCekSenetTable();
        $this->ensureTedarikciAlanlariColumns();
    }

    /** cek_senet_portfoyu tablosu yoksa oluşturur (NakitModul ile aynı şema — portföy hiç açılmamış olabilir). */
    private function ensureCekSenetTable(): void
    {
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS cek_senet_portfoyu (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                company_id INT UNSIGNED NULL,
                period_id INT UNSIGNED NULL,
                tip ENUM('cek','senet') NOT NULL,
                belge_no VARCHAR(80) NOT NULL,
                cari_id INT UNSIGNED NULL,
                vade_tarihi DATE NOT NULL,
                tutar DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                durum ENUM('bekliyor','tahsil','odendi','ciro','iade','kapandi') NOT NULL DEFAULT 'bekliyor',
                aciklama TEXT NULL,
                silindi_mi TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_cek_senet_tenant (company_id, period_id),
                KEY idx_cek_senet_vade (vade_tarihi),
                KEY idx_cek_senet_tip (tip)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci");
        } catch (\Throwable $e) { /* sessizce geç */ }
    }

    /** cariler.sinif_1/sinif_2 yoksa ekler (müşteri/tedarikçi sınıflandırma). */
    private function ensureSiniflandirmaColumns(): void
    {
        try {
            foreach (['sinif_1', 'sinif_2'] as $col) {
                $var = $this->db->selectOne(
                    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cariler' AND COLUMN_NAME = :col",
                    [':col' => $col]
                );
                if (!$var) {
                    $this->db->query("ALTER TABLE cariler ADD COLUMN {$col} VARCHAR(100) NULL");
                }
            }
        } catch (\Throwable $e) { /* sessizce geç */ }
    }

    /** cariler.resim_yolu yoksa ekler (müşteri/tedarikçi fotoğrafı). */
    private function ensureResimYoluColumn(): void
    {
        try {
            $var = $this->db->selectOne(
                "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cariler' AND COLUMN_NAME = 'resim_yolu'"
            );
            if (!$var) {
                $this->db->query("ALTER TABLE cariler ADD COLUMN resim_yolu VARCHAR(255) NULL");
            }
        } catch (\Throwable $e) { /* sessizce geç */ }
    }

    /** Tedarikçi formundaki vergi muafiyeti/banka/vade/diğer erişim alanları yoksa ekler. */
    private function ensureTedarikciAlanlariColumns(): void
    {
        try {
            $kolonlar = [
                'vergi_muaf'             => "TINYINT(1) NOT NULL DEFAULT 0",
                'banka_bilgileri'        => "TEXT NULL",
                'vade_gun'               => "INT UNSIGNED NULL",
                'diger_erisim_bilgileri' => "TEXT NULL",
            ];
            foreach ($kolonlar as $col => $tanim) {
                $var = $this->db->selectOne(
                    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cariler' AND COLUMN_NAME = :col",
                    [':col' => $col]
                );
                if (!$var) {
                    $this->db->query("ALTER TABLE cariler ADD COLUMN {$col} {$tanim}");
                }
            }
        } catch (\Throwable $e) { /* sessizce geç */ }
    }

    // ──────────────────────────────────────────────────────
    // LİSTELEME
    // ──────────────────────────────────────────────────────

    /**
     * Sayfalanmış, filtrelenmiş cari listesi.
     * acik_bakiye  : faturalardaki kalan_tutar toplamından anlık hesaplanır.
     * cek_senet_bakiye : portföydeki bekleyen çek/senetlerin toplamı.
     *
     * @param string $tip            'musteri' | 'tedarikci' | 'her_ikisi'
     * @param string $arama          Unvan / vergi no / cari kodu araması
     * @param int    $limit          Sayfa başı kayıt sayısı
     * @param int    $offset         Atlanan kayıt sayısı
     * @param string $aktifMi        '' (hepsi) | '1' (aktif) | '0' (pasif)
     * @param string $eticaretMi     '' (hepsi) | '1' (e-ticaret)
     * @param bool   $sadeceBakiyeli true → yalnızca açık bakiyesi > 0 olanlar
     */
    public function listele(
        string $tip            = 'musteri',
        string $arama          = '',
        int    $limit          = 50,
        int    $offset         = 0,
        string $aktifMi        = '',
        string $eticaretMi     = '',
        bool   $sadeceBakiyeli = false
    ): array {
        [$where, $params] = $this->buildWhere($tip, $arama, $aktifMi, $eticaretMi, $sadeceBakiyeli);

        $params[':limit']  = $limit;
        $params[':offset'] = $offset;

        $balanceSql = $tip === 'tedarikci'
            ? "COALESCE((
                    SELECT SUM(CASE
                        WHEN f.belge_tipi = 'alis' THEN f.genel_toplam
                        WHEN f.belge_tipi = 'iade_alis' THEN -f.genel_toplam
                        ELSE 0 END)
                    FROM faturalar f
                    WHERE f.cari_id = c.id
                      AND f.silindi_mi = 0
                      AND f.company_id = :tenant_company_id
                      AND f.period_id = :tenant_period_id
                      AND f.durum NOT IN ('iptal', 'taslak')
               ), 0) - COALESCE((
                    SELECT SUM(CASE
                        WHEN kh.islem_tipi = 'cikis' THEN kh.tutar
                        WHEN kh.islem_tipi = 'giris' THEN -kh.tutar
                        ELSE 0 END)
                    FROM kasa_hareketleri kh
                    WHERE kh.cari_id = c.id AND kh.silindi_mi = 0
                      AND kh.company_id = :tenant_company_id
                      AND kh.period_id = :tenant_period_id
               ), 0)"
            : "COALESCE((
                    SELECT SUM(CASE
                        WHEN f.belge_tipi IN ('satis', 'perakende') THEN f.genel_toplam
                        WHEN f.belge_tipi = 'iade_satis' THEN -f.genel_toplam
                        ELSE 0 END)
                    FROM faturalar f
                    WHERE f.cari_id = c.id
                      AND f.silindi_mi = 0
                      AND f.company_id = :tenant_company_id
                      AND f.period_id = :tenant_period_id
                      AND f.durum NOT IN ('iptal', 'taslak')
               ), 0) - COALESCE((
                    SELECT SUM(CASE
                        WHEN kh.islem_tipi = 'giris' THEN kh.tutar
                        WHEN kh.islem_tipi = 'cikis' THEN -kh.tutar
                        ELSE 0 END)
                    FROM kasa_hareketleri kh
                    WHERE kh.cari_id = c.id AND kh.silindi_mi = 0
                      AND kh.company_id = :tenant_company_id
                      AND kh.period_id = :tenant_period_id
               ), 0)";

        $sql = "SELECT
                    c.id, c.unvan, c.telefon, c.cep_telefon,
                    c.bakiye, c.para_birimi, c.vergi_no, c.eposta,
                    c.olusturulma_tarihi, c.silindi_mi,
                    -- Anlık açık bakiye: (Satışlar + Ödemeler) - (Alışlar + Tahsilatlar)
                    -- Veya daha basit: (Borç İşlemleri - Alacak İşlemleri)
                    ({$balanceSql}) AS acik_bakiye,
                    -- Portföyde bekleyen (durum='bekliyor') çek+senet toplamı
                    COALESCE((
                        SELECT SUM(csp.tutar) FROM cek_senet_portfoyu csp
                        WHERE csp.cari_id = c.id AND csp.silindi_mi = 0
                          AND csp.durum = 'bekliyor'
                          AND csp.company_id = :tenant_company_id
                    ), 0) AS cek_senet_bakiye
                FROM cariler c
                WHERE {$where}
                ORDER BY c.unvan ASC
                LIMIT :limit OFFSET :offset";

        return $this->db->select($sql, $params);
    }

    /**
     * Filtreye göre toplam kayıt sayısı (pagination için).
     * Aynı WHERE koşullarını kullanır; sadece COUNT alır.
     */
    public function say(
        string $tip            = 'musteri',
        string $arama          = '',
        string $aktifMi        = '',
        string $eticaretMi     = '',
        bool   $sadeceBakiyeli = false
    ): int {
        [$where, $params] = $this->buildWhere($tip, $arama, $aktifMi, $eticaretMi, $sadeceBakiyeli);

        $row = $this->db->selectOne(
            "SELECT COUNT(*) AS toplam FROM cariler c WHERE {$where}",
            $params
        );
        return (int)($row['toplam'] ?? 0);
    }

    /** Liste sayfası özet kutuları için (toplam bakiye, müşteri sayısı vb.) */
    public function ozetler(string $tip = 'musteri'): array
    {
        $row = $this->db->selectOne(
            "SELECT
                 COUNT(*) AS toplam_kayit,
                 SUM(CASE WHEN silindi_mi = 0 THEN 1 ELSE 0 END) AS aktif_sayisi,
                 SUM(CASE WHEN bakiye > 0 THEN 1 ELSE 0 END) AS borclu_sayisi,
                 COALESCE(SUM(bakiye), 0) AS toplam_bakiye
             FROM cariler
             WHERE tip IN (:tip, 'her_ikisi') AND company_id = :cid",
            [':tip' => $tip, ':cid' => TenantContext::activeCompanyId()]
        );
        return $row ?? [];
    }

    // ──────────────────────────────────────────────────────
    // TEKİL KAYIT
    // ──────────────────────────────────────────────────────

    public function getir(int $id): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM cariler WHERE id = :id AND silindi_mi = 0 AND company_id = :cid",
            [':id' => $id, ':cid' => TenantContext::activeCompanyId()]
        );
    }

    /** Cari kartında ayrı gösterilecek bekleyen çek/senet bakiyeleri. */
    public function cekSenetBakiyeAyrik(int $cariId): array
    {
        $rows = $this->db->select(
            "SELECT tip, COALESCE(SUM(tutar), 0) AS toplam
             FROM cek_senet_portfoyu
             WHERE cari_id = :cid AND silindi_mi = 0 AND durum = 'bekliyor'
               AND company_id = :company_id
             GROUP BY tip",
            [':cid' => $cariId, ':company_id' => TenantContext::activeCompanyId()]
        );
        $sonuc = ['cek' => 0.0, 'senet' => 0.0];
        foreach ($rows as $row) {
            if (isset($sonuc[$row['tip']])) {
                $sonuc[$row['tip']] = (float)$row['toplam'];
            }
        }
        return $sonuc;
    }

    // ──────────────────────────────────────────────────────
    // KAYIT OLUŞTUR
    // ──────────────────────────────────────────────────────

    /**
     * Yeni cari kaydı ekler.
     * @return int Eklenen kaydın id'si
     */
    public function ekle(array $veri): int
    {
        $temiz = array_intersect_key($veri, array_flip($this->fillable));

        if (empty($temiz['unvan'])) {
            throw new InvalidArgumentException('Müşteri/tedarikçi unvanı boş olamaz.');
        }

        $temiz['tip']      = $temiz['tip']      ?? 'musteri';

        // Boş veya set edilmemiş cari_kodu → NULL (UNIQUE constraint çakışmasını önler)
        if (!isset($temiz['cari_kodu']) || trim((string)$temiz['cari_kodu']) === '') {
            $temiz['cari_kodu'] = null;
        }

        $id = $this->db->insert('cariler', $temiz);
        Audit::log('CREATE', $this->moduleForTip($temiz['tip']), $id, null, $temiz, "Cari oluşturuldu: {$temiz['unvan']}");
        return $id;
    }

    // ──────────────────────────────────────────────────────
    // GÜNCELLE
    // ──────────────────────────────────────────────────────

    public function guncelle(int $id, array $veri): int
    {
        $temiz = array_intersect_key($veri, array_flip($this->fillable));

        if (empty($temiz)) {
            return 0;
        }

        $before = $this->getir($id);
        $result = $this->db->update('cariler', $temiz, ['id' => $id]);
        $modul = $this->moduleForTip((string)($temiz['tip'] ?? $before['tip'] ?? 'musteri'));
        Audit::log('UPDATE', $modul, $id, $before, $temiz, 'Cari güncellendi: ' . ($before['unvan'] ?? $temiz['unvan'] ?? ''));
        return $result;
    }

    // ──────────────────────────────────────────────────────
    // SOFT DELETE
    // ──────────────────────────────────────────────────────

    /**
     * Cariyi siler. İlişkili AKTİF (silinmemiş) hiçbir kritik kayıt (fatura,
     * kasa hareketi, çek/senet, döküman) yoksa kalıcı olarak siler; herhangi
     * biri varsa geçmiş bozulmasın diye mevcut soft-delete davranışı korunur.
     * İlişkili kayıt daha sonra silinirse (silindi_mi=1 olursa) cari bir
     * sonraki silme denemesinde kalıcı olarak silinebilir hale gelir.
     */
    public function sil(int $id): int
    {
        // getir() sadece aktif (silindi_mi=0) kayıtları döndürür — burada
        // silindi_mi durumuna bakılmaksızın kaydı bulmamız gerekir, çünkü
        // zaten Pasif işaretli bir cari, ilişkili kayıtları da silindiğinde
        // kalıcı silmeye uygun hale gelebilir (bkz. yukarıdaki açıklama).
        $before = $this->db->selectOne(
            "SELECT * FROM cariler WHERE id = :id AND company_id = :cid",
            [':id' => $id, ':cid' => TenantContext::activeCompanyId()]
        );
        if (!$before) {
            return 0;
        }

        if (!$this->iliskiliKritikKayitVarMi($id)) {
            TenantContext::assertWritablePeriod('cariler');
            $this->db->query(
                "DELETE FROM cariler WHERE id = :id AND company_id = :cid",
                [':id' => $id, ':cid' => TenantContext::activeCompanyId()]
            );
            Audit::log('DELETE', $this->moduleForTip((string)($before['tip'] ?? 'musteri')), $id, $before, null,
                'Cari kalıcı olarak silindi (ilişkili kayıt yok): ' . ($before['unvan'] ?? ''));
            return 1;
        }

        $result = $this->db->softDelete('cariler', $id);
        Audit::log('DELETE', $this->moduleForTip((string)($before['tip'] ?? 'musteri')), $id, $before, null, 'Cari silindi: ' . ($before['unvan'] ?? ''));
        return $result;
    }

    /** cari_id referans eden herhangi bir tabloda AKTİF (silindi_mi=0) kayıt var mı? */
    private function iliskiliKritikKayitVarMi(int $id): bool
    {
        $tablolar = ['faturalar', 'kasa_hareketleri', 'cek_senet_portfoyu', 'cari_dokumanlar'];
        $parcalar = [];
        $params = [];
        foreach ($tablolar as $i => $tablo) {
            if (!TenantContext::tableExists($tablo)) {
                continue;
            }
            $parcalar[] = "SELECT 1 AS var FROM {$tablo} WHERE cari_id = :id{$i} AND silindi_mi = 0";
            $params[":id{$i}"] = $id;
        }
        if (empty($parcalar)) {
            return false;
        }
        $sql = implode(' UNION ALL ', $parcalar) . ' LIMIT 1';
        return $this->db->selectOne($sql, $params) !== null;
    }

    /** cariler.tip → Rbac modül kodu (musteri/tedarikci ayrımı; 'her_ikisi' MUSTERI'ye sayılır). */
    private function moduleForTip(string $tip): string
    {
        return $tip === 'tedarikci' ? 'TEDARIKCI' : 'MUSTERI';
    }

    // ──────────────────────────────────────────────────────
    // GEÇMİŞ / İLİŞKİLİ VERİLER
    // ──────────────────────────────────────────────────────

    /** Müşterinin satış geçmişi (faturalar + kalemleri) */
    public function satisGecmisi(int $cariId): array
    {
        // Yalnızca 'satis' değil — 'İrsaliye Kaydet'/'Perakende Satış Gir'/
        // 'Numune Kaydet' ile oluşturulan belgeler de bu cariye yapılmış bir
        // çıkıştır ve müşteri kartında görünmelidir (aksi halde ör. bir
        // müşteriye numune verilse bile "daha önceden kayıtlı satışı yok"
        // görünür — stok düşmüş olsa bile).
        // Faturalandırılmış (irsaliye_kullanildi=1) bir irsaliye, aynı zamanda
        // ayrı bir 'satis' kaydı olarak da bu listede belirir — o irsaliye
        // satırını burada TEKRAR göstermek toplamı (Cirosu) iki katına
        // çıkarır. Sadece henüz faturalandırılmamış irsaliyeler listelenir.
        $gecmis = $this->db->select(
            "SELECT f.* FROM faturalar f
             WHERE f.cari_id = :cid
               AND f.belge_tipi IN ('satis', 'perakende', 'irsaliye', 'numune')
               AND NOT (f.belge_tipi = 'irsaliye' AND f.irsaliye_kullanildi = 1)
               AND f.silindi_mi = 0
               AND f.company_id = :company_id AND f.period_id = :period_id
             ORDER BY f.fatura_tarihi DESC, f.id DESC LIMIT 50",
            [':cid' => $cariId, ':company_id' => TenantContext::activeCompanyId(), ':period_id' => TenantContext::activePeriodId()]
        );

        foreach ($gecmis as &$f) {
            $f['kalemler'] = $this->db->select(
                "SELECT * FROM fatura_kalemleri WHERE fatura_id = :fid AND silindi_mi = 0",
                [':fid' => $f['id']]
            );
        }
        return $gecmis;
    }

    /** Tedarikçinin alış geçmişi (faturalar + kalemleri) */
    public function alisGecmisi(int $cariId): array
    {
        $gecmis = $this->db->select(
            "SELECT f.* FROM faturalar f
             WHERE f.cari_id = :cid AND f.belge_tipi = 'alis' AND f.silindi_mi = 0
               AND f.company_id = :company_id AND f.period_id = :period_id
             ORDER BY f.fatura_tarihi DESC, f.id DESC LIMIT 50",
            [':cid' => $cariId, ':company_id' => TenantContext::activeCompanyId(), ':period_id' => TenantContext::activePeriodId()]
        );

        foreach ($gecmis as &$f) {
            $f['kalemler'] = $this->db->select(
                "SELECT * FROM fatura_kalemleri WHERE fatura_id = :fid AND silindi_mi = 0",
                [':fid' => $f['id']]
            );
        }
        return $gecmis;
    }

    /** Ödeme/tahsilat geçmişi */
    public function odemeGecmisi(int $cariId): array
    {
        return $this->db->select(
            "SELECT kh.*, kb.hesap_adi AS kasa_adi
             FROM kasa_hareketleri kh
             LEFT JOIN kasa_banka kb ON kb.id = kh.kasa_id
             WHERE kh.cari_id = :cid AND kh.silindi_mi = 0
               AND kh.company_id = :company_id AND kh.period_id = :period_id
             ORDER BY kh.tarih DESC, kh.id DESC LIMIT 50",
            [':cid' => $cariId, ':company_id' => TenantContext::activeCompanyId(), ':period_id' => TenantContext::activePeriodId()]
        );
    }

    public function getirTipli(int $id, string $tip): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM cariler
             WHERE id = :id
               AND tip IN (:tip, 'her_ikisi')
               AND silindi_mi = 0
               AND company_id = :cid",
            [':id' => $id, ':tip' => $tip, ':cid' => TenantContext::activeCompanyId()]
        );
    }

    public function ekstreHareketleri(int $cariId, string $tip, string $baslangic, string $bitis): array
    {
        $rows = $this->ekstreHareketleriHam($cariId, $baslangic, $bitis);
        return $this->normalizeEkstreRows($rows, $tip);
    }

    public function ekstreDevirBakiyesi(int $cariId, string $tip, string $baslangic): float
    {
        $previousDay = date('Y-m-d', strtotime($baslangic . ' -1 day'));
        $rows = $this->ekstreHareketleriHam($cariId, null, $previousDay);
        $balance = 0.0;
        foreach ($this->normalizeEkstreRows($rows, $tip) as $row) {
            $balance += (float)$row['borc'] - (float)$row['alacak'];
        }
        return $balance;
    }

    private function ekstreHareketleriHam(int $cariId, ?string $baslangic, ?string $bitis): array
    {
        $invoiceDateSql = '';
        $cashDateSql = '';
        $params = [
            ':cid1' => $cariId,
            ':cid2' => $cariId,
            ':company_id1' => TenantContext::activeCompanyId(),
            ':company_id2' => TenantContext::activeCompanyId(),
            ':period_id1' => TenantContext::activePeriodId(),
            ':period_id2' => TenantContext::activePeriodId(),
        ];

        if ($baslangic !== null && $baslangic !== '') {
            $invoiceDateSql .= ' AND f.fatura_tarihi >= :baslangic1';
            $cashDateSql .= ' AND DATE(kh.tarih) >= :baslangic2';
            $params[':baslangic1'] = $baslangic;
            $params[':baslangic2'] = $baslangic;
        }

        if ($bitis !== null && $bitis !== '') {
            $invoiceDateSql .= ' AND f.fatura_tarihi <= :bitis1';
            $cashDateSql .= ' AND DATE(kh.tarih) <= :bitis2';
            $params[':bitis1'] = $bitis;
            $params[':bitis2'] = $bitis;
        }

        return $this->db->select(
            "SELECT
                f.fatura_tarihi AS tarih,
                f.vade_tarihi AS vade,
                f.belge_tipi AS kaynak_tipi,
                f.fatura_no AS belge_no,
                f.aciklama,
                NULL AS miktar,
                NULL AS odeme,
                NULL AS fiyat,
                f.genel_toplam AS tutar,
                f.id AS kaynak_id
             FROM faturalar f
             WHERE f.cari_id = :cid1
               AND f.silindi_mi = 0
               AND f.durum <> 'iptal'
               AND f.company_id = :company_id1
               AND f.period_id = :period_id1
               {$invoiceDateSql}
             UNION ALL
             SELECT
                DATE(kh.tarih) AS tarih,
                DATE(kh.tarih) AS vade,
                CONCAT('nakit_', kh.islem_tipi) AS kaynak_tipi,
                '' AS belge_no,
                kh.aciklama,
                NULL AS miktar,
                COALESCE(kb.hesap_adi, CASE WHEN kh.islem_tipi = 'giris' THEN 'Tahsilat' ELSE 'Ödeme' END) AS odeme,
                NULL AS fiyat,
                kh.tutar AS tutar,
                kh.id AS kaynak_id
             FROM kasa_hareketleri kh
             LEFT JOIN kasa_banka kb ON kb.id = kh.kasa_id
             WHERE kh.cari_id = :cid2
               AND kh.silindi_mi = 0
               AND kh.company_id = :company_id2
               AND kh.period_id = :period_id2
               {$cashDateSql}
             ORDER BY tarih ASC, kaynak_id ASC",
            $params
        );
    }

    private function normalizeEkstreRows(array $rows, string $tip): array
    {
        $normalized = [];
        foreach ($rows as $row) {
            $movement = $this->ekstreMovement((string)($row['kaynak_tipi'] ?? ''), $tip, (float)($row['tutar'] ?? 0));
            $row['hareket'] = $movement['hareket'];
            $row['borc'] = $movement['borc'];
            $row['alacak'] = $movement['alacak'];
            $normalized[] = $row;
        }
        return $normalized;
    }

    private function ekstreMovement(string $kaynakTipi, string $tip, float $tutar): array
    {
        $isMusteri = $tip === 'musteri';
        $labels = [
            'satis' => 'Satış',
            'perakende' => 'Satış',
            'alis' => 'Alış',
            'iade_satis' => 'Satış İadesi',
            'iade_alis' => 'Alış İadesi',
            'nakit_giris' => 'Tahsilat',
            'nakit_cikis' => 'Ödeme',
        ];

        $borcTypes = $isMusteri
            ? ['satis', 'perakende', 'iade_alis', 'nakit_cikis']
            : ['alis', 'iade_satis', 'nakit_giris'];

        return [
            'hareket' => $labels[$kaynakTipi] ?? ucfirst(str_replace('_', ' ', $kaynakTipi)),
            'borc' => in_array($kaynakTipi, $borcTypes, true) ? $tutar : 0.0,
            'alacak' => in_array($kaynakTipi, $borcTypes, true) ? 0.0 : $tutar,
        ];
    }

    // ──────────────────────────────────────────────────────
    // YARDIMCILAR
    // ──────────────────────────────────────────────────────

    /** Unvan benzersizlik kontrolü */
    public function unvanMevcutMu(string $unvan, int $haricId = 0): bool
    {
        $row = $this->db->selectOne(
            "SELECT id FROM cariler WHERE unvan = :u AND silindi_mi = 0 AND id != :hid AND company_id = :cid LIMIT 1",
            [':u' => $unvan, ':hid' => $haricId, ':cid' => TenantContext::activeCompanyId()]
        );
        return $row !== null;
    }

    // ──────────────────────────────────────────────────────
    // PRIVATE — WHERE üretici
    // ──────────────────────────────────────────────────────

    /**
     * listele() ve say() için ortak WHERE koşulu üretir.
     * @return array [string $whereStr, array $params]
     */
    private function buildWhere(
        string $tip,
        string $arama,
        string $aktifMi,
        string $eticaretMi,
        bool   $sadeceBakiyeli
    ): array {
        $where  = [];
        $params = [];

        if ($aktifMi === '0') {
            $where[] = 'c.silindi_mi = 1';
        } elseif ($aktifMi === '1') {
            $where[] = 'c.silindi_mi = 0';
        } else {
            $where[] = 'c.silindi_mi IN (0, 1)';
        }
        $where[] = 'c.company_id = :tenant_company_id';
        $params[':tenant_company_id'] = TenantContext::activeCompanyId();
        $params[':tenant_period_id'] = TenantContext::activePeriodId();

        // Tip filtresi
        if ($tip === 'her_ikisi') {
            $where[] = "c.tip IN ('musteri','tedarikci','her_ikisi')";
        } else {
            $where[]       = "c.tip IN (:tip, 'her_ikisi')";
            $params[':tip'] = $tip;
        }

        // Arama (unvan / vergi no / cari kodu)
        if ($arama !== '') {
            $like = '%' . $arama . '%';
            $where[]           = "(c.unvan LIKE :arama1 OR c.vergi_no LIKE :arama2 OR c.cari_kodu LIKE :arama3)";
            $params[':arama1'] = $like;
            $params[':arama2'] = $like;
            $params[':arama3'] = $like;
        }

        // Not: aktif/pasif filtresi c.silindi_mi üzerinden yukarıda uygulanıyor.
        // eticaret_mi için karşılığı olan bir kolon/kavram yok, bu yüzden filtre uygulanmıyor.

        // Sadece bakiyesi olanlar (correlated subquery — index ile hızlı çalışır)
        if ($sadeceBakiyeli) {
            $belgeTipi = $tip === 'tedarikci' ? 'alis' : 'satis';
            $where[] = "(
                SELECT COALESCE(SUM(f.kalan_tutar), 0)
                FROM   faturalar f
                WHERE  f.cari_id    = c.id
                  AND  f.belge_tipi = '{$belgeTipi}'
                  AND  f.silindi_mi = 0
                  AND  f.company_id = :tenant_company_id
                  AND  f.period_id = :tenant_period_id
                  AND  f.durum NOT IN ('iptal', 'odendi')
            ) > 0";
        }

        return [implode(' AND ', $where), $params];
    }
}
