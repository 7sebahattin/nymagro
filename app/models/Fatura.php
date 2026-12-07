<?php
/**
 * Model: Fatura
 * --------------------------------------------------------
 * faturalar + fatura_kalemleri tablolarını yönetir.
 * belge_tipi: 'satis' | 'alis' | 'iade_satis' | 'iade_alis' | 'perakende' | 'numune'
 * durum:      'taslak' | 'onaylandi' | 'odendi' | 'kismi_odendi' | 'iptal'
 */

class Fatura
{
    private Database $db;

    private array $fillable = [
        'belge_tipi', 'fatura_no', 'cari_id', 'fatura_tarihi', 'vade_tarihi',
        'ara_toplam', 'iskonto_tutari', 'kdv_tutari', 'genel_toplam',
        'odenen_tutar', 'kalan_tutar', 'para_birimi', 'kur',
        'ara_toplam_doviz', 'iskonto_tutari_doviz', 'kdv_tutari_doviz', 'genel_toplam_doviz',
        'durum', 'odeme_sekli', 'aciklama', 'company_id', 'period_id', 'depo_id',
        'created_by',
        // İrsaliye sevk türü ve irsaliye→fatura dönüştürme alanları (bkz. ensureIrsaliyeSevkColumns).
        'sevk_turu', 'hedef_depo_id', 'kaynak_irsaliye_id', 'irsaliye_kullanildi',
        // Teklif (proforma)→satış dönüştürme bağlantısı (bkz. ensureTeklifDonusumColumns).
        'kaynak_teklif_id', 'teklif_kullanildi',
        // e-Belge (XML) → alış faturası aktarımının kaynak bağlantısı. Kolon
        // EBelgeAktarim::ensureKaynakKolonu() tarafından idempotent eklenir;
        // kolon yoksa aktarım bu alanı HİÇ göndermez, bu yüzden burada durması
        // mevcut akışları etkilemez (array_intersect_key yalnızca gönderileni alır).
        'kaynak_ebelge_id',
    ];

    private array $kalemFillable = [
        'fatura_id', 'urun_id', 'urun_adi', 'aciklama', 'miktar', 'birim',
        'birim_fiyat', 'iskonto_orani', 'iskonto_tutari',
        'kdv_orani', 'kdv_tutari', 'ara_toplam', 'toplam', 'sira_no', 'company_id', 'period_id',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        // DDL (ALTER TABLE) MySQL/MariaDB'de örtük commit yapar — açık bir
        // transaction içindeyken çalıştırılırsa dış transaction'ı erken/
        // sessizce commit eder ve sonraki rollBack() tutarsız kalır (örn.
        // Nakit::hareketEkle() kendi transaction'ı içinde
        // recomputeCariBalance() için new Fatura() oluşturuyor). Bu yüzden
        // idempotent şema migrasyonları yalnızca hiçbir transaction açık
        // değilken çalıştırılır; aksi halde bir sonraki transaction-dışı
        // çağrıda tekrar denenir.
        if (!$this->db->inTransaction()) {
            $this->ensureDepoIdColumn();
            $this->ensureDovizColumns();
            $this->ensureCreatedByColumn();
            $this->ensureIrsaliyeSevkColumns();
            $this->ensureTeklifDonusumColumns();
            $this->ensurePerformansIndexleri();
            $this->ensureFaturaNoTekilligi();
            $this->ensureBelgeTipiVeDurumEsnek();
            $this->ensureOdemeUygulamalariTablosu();
        }
    }

    /**
     * Hangi tahsilat/ödeme (kasa_hareketleri satırı) hangi faturaya ne kadar
     * uygulandı — fifoOdemeDagit()'in dağıttığı payı KAYDEDER. Önceden bu
     * bilgi hiç tutulmuyordu: faturalar.kalan_tutar güncelleniyordu ama
     * "bu fatura hangi ödemelerle kapandı" sorusu cevaplanamıyordu. Otomatik
     * FIFO dağıtım DAVRANIŞI değişmiyor — bu tablo sadece onun bir kaydını
     * tutuyor (fatura detayında "Uygulanan Ödemeler" listesi için).
     */
    private function ensureOdemeUygulamalariTablosu(): void
    {
        try {
            $this->db->query(
                "CREATE TABLE IF NOT EXISTS fatura_odeme_uygulamalari (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    fatura_id INT NOT NULL,
                    kasa_hareket_id INT NOT NULL,
                    tutar DECIMAL(18,2) NOT NULL,
                    company_id INT NOT NULL,
                    period_id INT NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_fou_fatura (fatura_id, company_id, period_id),
                    INDEX idx_fou_hareket (kasa_hareket_id, company_id, period_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (\Throwable $e) {
            error_log('[NYMAGRO] fatura_odeme_uygulamalari tablosu kurulamadı: ' . $e->getMessage());
        }
    }

    /**
     * belge_tipi/durum sütunları ENUM olarak tanımlanmıştı ve zaman içinde
     * eklenen yeni belge tipleri ('irsaliye', 'numune', 'proforma', 'siparis')
     * bu ENUM listesine HİÇ EKLENMEMİŞTİ. Sonuç: MySQL, strict olmayan SQL
     * modunda ENUM'da tanımlı olmayan bir değeri INSERT ederken hata
     * FIRLATMAK yerine sessizce boş string'e çevirip yalnızca bir UYARI
     * verir — satır "başarıyla" yazılır (bu yüzden stok/tutar gibi diğer
     * sütunlar da doğru şekilde kalıcı olur ve kullanıcı bir hata görmez),
     * ama belge_tipi sütunu boş kaldığı için satır ARTIK HİÇBİR ZAMAN
     * "belge_tipi = 'numune'" (veya 'irsaliye'/'proforma'/'siparis')
     * filtresine uymaz. Sonuç: bu belgeler listede, raporlarda, cari
     * ekstresinde her yerde "yokmuş" gibi görünür — oysa satır gerçekten
     * veritabanındadır.
     *
     * Kalıcı çözüm: ENUM kısıtlamasını tamamen kaldırıp VARCHAR'a çevirmek.
     * Geçerli değer kontrolü zaten uygulama katmanında yapılıyor (bkz.
     * SatisController::kaydet() içindeki in_array() kontrolü), bu yüzden
     * VARCHAR'a geçiş herhangi bir doğrulamayı zayıflatmaz — sadece ileride
     * yeni bir belge tipi eklendiğinde bu sınıf hatanın BİR DAHA
     * yaşanmasını engeller.
     */
    private function ensureBelgeTipiVeDurumEsnek(): void
    {
        try {
            $mevcut = $this->db->selectOne(
                "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faturalar' AND COLUMN_NAME = 'belge_tipi'"
            );
            if ($mevcut && stripos((string)$mevcut['COLUMN_TYPE'], 'enum(') === 0) {
                $this->db->query("ALTER TABLE faturalar MODIFY COLUMN belge_tipi VARCHAR(20) NOT NULL");
                // Bu ENUM kısıtlaması yüzünden daha önce boş string'e düşmüş
                // satırları, belge numarasının serisinden (önekinden) geriye
                // dönük onar — yalnızca ALTER'ın GERÇEKTEN çalıştığı bu tek
                // seferde (bir daha gerekmez, bu yüzden burada, if'in içinde).
                $onekEslesme = [
                    'NUM-' => 'numune',
                    'IRS-' => 'irsaliye',
                    'PRO-' => 'proforma',
                    'SIP-' => 'siparis',
                ];
                foreach ($onekEslesme as $onek => $dogruTip) {
                    $this->db->query(
                        "UPDATE faturalar SET belge_tipi = :tip WHERE belge_tipi = '' AND fatura_no LIKE :onek",
                        [':tip' => $dogruTip, ':onek' => $onek . '%']
                    );
                }
            }
        } catch (\Throwable $e) {
            error_log('[NYMAGRO] belge_tipi ENUM -> VARCHAR dönüşümü/onarımı yapılamadı: ' . $e->getMessage());
        }

        try {
            $mevcutDurum = $this->db->selectOne(
                "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faturalar' AND COLUMN_NAME = 'durum'"
            );
            if ($mevcutDurum && stripos((string)$mevcutDurum['COLUMN_TYPE'], 'enum(') === 0) {
                $this->db->query("ALTER TABLE faturalar MODIFY COLUMN durum VARCHAR(20) NOT NULL DEFAULT 'taslak'");
            }
        } catch (\Throwable $e) {
            error_log('[NYMAGRO] durum ENUM -> VARCHAR dönüşümü yapılamadı: ' . $e->getMessage());
        }
    }

    /**
     * İrsaliyenin sevk türünü (müşteriye / depolar arası) ve irsaliye→fatura
     * dönüştürme bağlantısını saklamak için gerekli kolonlar (idempotent).
     * - sevk_turu / hedef_depo_id: yalnızca belge_tipi='irsaliye' satırlarında anlamlıdır.
     * - kaynak_irsaliye_id: bir irsaliyeden doldurularak oluşturulan 'satis' faturasında,
     *   kaynak irsaliyenin id'sini tutar — bu sayede mal irsaliye kesilirken zaten
     *   depodan düşürüldüğü için fatura anında stok İKİNCİ KEZ düşürülmez.
     * - irsaliye_kullanildi: bir irsaliyenin daha önce bir faturaya dönüştürülüp
     *   dönüştürülmediğini (aynı irsaliyenin iki kez faturalandırılmasını önlemek için) tutar.
     */
    private function ensureIrsaliyeSevkColumns(): void
    {
        $kolonlar = [
            'sevk_turu'           => "VARCHAR(20) NULL DEFAULT NULL AFTER depo_id",
            'hedef_depo_id'       => "INT NULL DEFAULT NULL AFTER sevk_turu",
            'kaynak_irsaliye_id'  => "INT NULL DEFAULT NULL AFTER hedef_depo_id",
            'irsaliye_kullanildi' => "TINYINT(1) NOT NULL DEFAULT 0 AFTER kaynak_irsaliye_id",
        ];
        try {
            foreach ($kolonlar as $ad => $tanim) {
                $var = $this->db->selectOne(
                    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faturalar' AND COLUMN_NAME = :ad",
                    [':ad' => $ad]
                );
                if (!$var) {
                    $this->db->query("ALTER TABLE faturalar ADD COLUMN {$ad} {$tanim}");
                }
            }
        } catch (\Throwable $e) {
            // Sessizce geç — tablo henüz yoksa veya yetki yoksa uygulamayı kilitleme.
        }
    }

    /**
     * Bir teklifin (proforma) hangi satış faturasına dönüştüğünü izlemek için
     * gerekli kolonlar (idempotent).
     * - kaynak_teklif_id: bir teklifden doldurularak oluşturulan 'satis' faturasında,
     *   kaynak teklifin id'sini tutar.
     * - teklif_kullanildi: bir teklifin daha önce bir satışa dönüştürülüp
     *   dönüştürülmediğini (aynı teklifin iki kez satışa dönüştürülmesini önlemek
     *   için) tutar; Teklifler Raporu'ndaki "Satışa dönüştü mü?" sütunu buradan okunur.
     */
    private function ensureTeklifDonusumColumns(): void
    {
        $kolonlar = [
            'kaynak_teklif_id' => "INT NULL DEFAULT NULL AFTER irsaliye_kullanildi",
            'teklif_kullanildi' => "TINYINT(1) NOT NULL DEFAULT 0 AFTER kaynak_teklif_id",
        ];
        try {
            foreach ($kolonlar as $ad => $tanim) {
                $var = $this->db->selectOne(
                    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faturalar' AND COLUMN_NAME = :ad",
                    [':ad' => $ad]
                );
                if (!$var) {
                    $this->db->query("ALTER TABLE faturalar ADD COLUMN {$ad} {$tanim}");
                }
            }
        } catch (\Throwable $e) {
            // Sessizce geç — tablo henüz yoksa veya yetki yoksa uygulamayı kilitleme.
        }
    }

    /**
     * fatura_kalemleri.fatura_id ve faturalar/fatura_kalemleri.cari_id/urun_id
     * hiç index'lenmemişti — her fatura görüntüleme/düzenleme/yazdırma ve her
     * recomputeCariBalance() çağrısı tam tablo taraması yapıyordu (EXPLAIN ile
     * doğrulandı). Idempotent: yalnızca eksikse ALTER atar.
     */
    private function ensurePerformansIndexleri(): void
    {
        $this->ensureIndex('fatura_kalemleri', 'idx_fk_fatura', '(fatura_id, company_id, period_id)');
        $this->ensureIndex('fatura_kalemleri', 'idx_fk_urun', '(urun_id, company_id, period_id)');
        $this->ensureIndex('faturalar', 'idx_faturalar_cari', '(cari_id, company_id, period_id)');
    }

    /**
     * Aynı şirket+dönem içinde iki belgenin aynı numarayı taşımasını VERİTABANI
     * seviyesinde imkânsız kılar. Uygulama tarafındaki numara üretimi doğru
     * çalışsa bile, eşzamanlı iki kayıt aynı numarayı alabilir; asıl güvence budur.
     *
     * NEDEN AYRI BİR İNDEKS: TenantContext::ensureTenantUniqueIndexes() zaten
     * uq_fatura_company_period_no_tip (company_id, period_id, fatura_no, belge_tipi)
     * indeksini kuruyor. Ancak anahtarda belge_tipi bulunduğu için, aynı numaranın
     * FARKLI belge tiplerinde tekrar etmesine izin veriyor — bir numunenin satış
     * faturası serisinden numara alması tam olarak bu boşluktan geçiyordu. Buradaki
     * indeks belge_tipi'ni anahtardan çıkararak numarayı şirket+dönem genelinde
     * tekil kılar; yani mevcut indeksin kapatamadığı çakışmayı kapatır.
     *
     * İki indeks bilinçli olarak birlikte durur: bu indeks eski MySQL sürümlerinde
     * (sanal kolon desteği yoksa) kurulamayabilir ve o durumda mevcut indeks tek
     * koruma olarak kalır. Bu yüzden eskisi kaldırılmaz.
     *
     * Kısıt yalnızca SİLİNMEMİŞ satırlara uygulanır: silindi_mi=1 iken NULL üreten
     * sanal bir kolon üzerinden UNIQUE kurulur (MySQL/MariaDB'de UNIQUE indeks
     * birden çok NULL'a izin verir). Böylece silinen bir faturanın numarası bu
     * indeksi kilitlemez. (Mevcut uq_fatura_company_period_no_tip indeksi silinmiş
     * satırları da kapsar — bu, buradaki değişiklikten ÖNCE de böyleydi.)
     *
     * Mevcut veride mükerrer numara varsa ALTER başarısız olur ve sessizce geçilir —
     * uygulama çalışmaya devam eder, ancak koruma DEVREYE GİRMEZ. Bu durumda önce
     * db/fatura_no_mukerrer_kontrol.sql çalıştırılıp mükerrerler temizlenmelidir.
     */
    private function ensureFaturaNoTekilligi(): void
    {
        try {
            $indexVar = $this->db->selectOne(
                "SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faturalar'
                   AND INDEX_NAME = 'uq_faturalar_no_aktif'"
            );
            if ($indexVar) {
                return;
            }
            $kolonVar = $this->db->selectOne(
                "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faturalar'
                   AND COLUMN_NAME = 'fatura_no_aktif'"
            );
            if (!$kolonVar) {
                $this->db->query(
                    "ALTER TABLE faturalar ADD COLUMN fatura_no_aktif VARCHAR(80)
                     AS (IF(silindi_mi = 0, fatura_no, NULL)) VIRTUAL"
                );
            }
            $this->db->query(
                "ALTER TABLE faturalar
                 ADD UNIQUE KEY uq_faturalar_no_aktif (company_id, period_id, fatura_no_aktif)"
            );
        } catch (\Throwable $e) {
            // Mükerrer kayıt, eski MySQL sürümü veya yetki eksikliği — uygulamayı kilitleme.
            error_log('[NYMAGRO] fatura_no tekillik indeksi kurulamadı: ' . $e->getMessage());
        }
    }

    /** Bir index yoksa idempotent olarak ekler (INFORMATION_SCHEMA.STATISTICS kontrolü). */
    private function ensureIndex(string $table, string $indexName, string $columnsSql): void
    {
        try {
            $var = $this->db->selectOne(
                "SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i",
                [':t' => $table, ':i' => $indexName]
            );
            if (!$var) {
                $this->db->query("ALTER TABLE {$table} ADD INDEX {$indexName} {$columnsSql}");
            }
        } catch (\Throwable $e) {
            // Sessizce geç — tablo henüz yoksa veya yetki yoksa uygulamayı kilitleme.
        }
    }

    /**
     * faturalar.created_by yoksa ekler (fatura listelerinde "Kullanıcı: Sistem"
     * her zaman sabit metin gösteriliyordu — gerçek oluşturan kullanıcı hiç
     * saklanmıyordu). Idempotent: yalnızca eksikse ALTER atar.
     */
    private function ensureCreatedByColumn(): void
    {
        try {
            $var = $this->db->selectOne(
                "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faturalar' AND COLUMN_NAME = 'created_by'"
            );
            if (!$var) {
                $this->db->query("ALTER TABLE faturalar ADD COLUMN created_by INT UNSIGNED NULL");
            }
        } catch (\Throwable $e) {
            // Sessizce geç — tablo henüz yoksa veya yetki yoksa uygulamayı kilitleme.
        }
    }

    /**
     * faturalar.depo_id yoksa ekler (iptal/silmede hangi depoya stok geri
     * yazılacağını bilebilmek için — eskiden depo bilgisi hiç saklanmıyordu).
     * Idempotent: INFORMATION_SCHEMA kontrolü ile yalnızca eksikse ALTER atar.
     */
    private function ensureDepoIdColumn(): void
    {
        try {
            $var = $this->db->selectOne(
                "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faturalar' AND COLUMN_NAME = 'depo_id'"
            );
            if (!$var) {
                $this->db->query("ALTER TABLE faturalar ADD COLUMN depo_id INT NULL AFTER period_id");
            }
        } catch (\Throwable $e) {
            // Sessizce geç — tablo henüz yoksa veya yetki yoksa uygulamayı kilitleme.
        }
    }

    /**
     * Döviz faturaları için TL karşılığının yanında orijinal döviz
     * toplamlarını da saklayabilmek için gerekli kolonlar (idempotent).
     * ara_toplam/kdv_tutari/genel_toplam vb. HER ZAMAN TL'dir (cari bakiye,
     * kasa hareketleri ve raporlar bunu varsayıyor) — bu 4 kolon sadece
     * para_birimi TRY değilken doldurulan, orijinal döviz tutarlarıdır.
     */
    private function ensureDovizColumns(): void
    {
        $kolonlar = [
            'ara_toplam_doviz'     => 'DECIMAL(18,2) NULL DEFAULT NULL AFTER genel_toplam',
            'iskonto_tutari_doviz' => 'DECIMAL(18,2) NULL DEFAULT NULL AFTER ara_toplam_doviz',
            'kdv_tutari_doviz'     => 'DECIMAL(18,2) NULL DEFAULT NULL AFTER iskonto_tutari_doviz',
            'genel_toplam_doviz'   => 'DECIMAL(18,2) NULL DEFAULT NULL AFTER kdv_tutari_doviz',
        ];
        try {
            foreach ($kolonlar as $ad => $tanim) {
                $var = $this->db->selectOne(
                    "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faturalar' AND COLUMN_NAME = :ad",
                    [':ad' => $ad]
                );
                if (!$var) {
                    $this->db->query("ALTER TABLE faturalar ADD COLUMN {$ad} {$tanim}");
                }
            }
        } catch (\Throwable $e) {
            // Sessizce geç — tablo henüz yoksa veya yetki yoksa uygulamayı kilitleme.
        }
    }

    // ─── Listeleme ──────────────────────────────────────────────────────

    public function listele(
        string $belge_tipi = 'satis',
        string $arama      = '',
        string $durum      = '',
        string $donem      = '1ay',
        bool   $iptalleri  = false,
        int    $limit      = 50,
        int    $offset     = 0
    ): array {
        [$where, $params] = $this->buildWhere($belge_tipi, $arama, $durum, $donem, $iptalleri);

        $sql = "SELECT f.*, c.unvan AS cari_unvan, u.full_name AS olusturan_adi
                FROM faturalar f
                LEFT JOIN cariler c ON c.id = f.cari_id
                LEFT JOIN users u ON u.id = f.created_by
                WHERE {$where}
                ORDER BY f.fatura_tarihi DESC, f.id DESC
                LIMIT :limit OFFSET :offset";

        $params[':limit']  = $limit;
        $params[':offset'] = $offset;

        return $this->db->select($sql, $params);
    }

    public function say(
        string $belge_tipi = 'satis',
        string $arama      = '',
        string $durum      = '',
        string $donem      = '1ay',
        bool   $iptalleri  = false
    ): int {
        [$where, $params] = $this->buildWhere($belge_tipi, $arama, $durum, $donem, $iptalleri);
        $row = $this->db->selectOne(
            "SELECT COUNT(*) AS n FROM faturalar f
             LEFT JOIN cariler c ON c.id = f.cari_id
             WHERE {$where}",
            $params
        );
        return (int)($row['n'] ?? 0);
    }

    /** Toplamlar (liste sayfasındaki özet kutuları için). */
    public function ozetToplamlar(string $belge_tipi = 'satis', string $donem = '1ay'): array
    {
        [$where, $params] = $this->buildWhere($belge_tipi, '', '', $donem, false);
        $row = $this->db->selectOne(
            "SELECT
               COUNT(*) AS adet,
               COALESCE(SUM(genel_toplam),0) AS toplam_tutar,
               COALESCE(SUM(kalan_tutar),0)  AS bekleyen_tutar,
               COALESCE(SUM(CASE WHEN durum='iptal' THEN 1 ELSE 0 END),0) AS iptal_adet,
               COALESCE(SUM(CASE WHEN COALESCE(sevk_turu,'musteri') <> 'depolar_arasi' AND irsaliye_kullanildi = 1 THEN 1 ELSE 0 END),0) AS faturalandirilan_adet,
               COALESCE(SUM(CASE WHEN COALESCE(sevk_turu,'musteri') <> 'depolar_arasi' AND durum <> 'iptal' AND irsaliye_kullanildi = 0 THEN 1 ELSE 0 END),0) AS faturalandirilmayan_adet
             FROM faturalar f
             LEFT JOIN cariler c ON c.id = f.cari_id
             WHERE {$where}",
            $params
        );
        return $row ?? [];
    }

    // ─── Tekil ──────────────────────────────────────────────────────────

    public function getir(int $id): ?array
    {
        return $this->db->selectOne(
            "SELECT f.*, c.unvan AS cari_unvan, c.telefon AS cari_tel,
                    c.eposta AS cari_eposta, c.adres AS cari_adres
             FROM faturalar f
             LEFT JOIN cariler c ON c.id = f.cari_id
             WHERE f.id = :id AND f.silindi_mi = 0 AND f.company_id = :cid",
            [':id' => $id, ':cid' => TenantContext::activeCompanyId()]
        );
    }

    public function kalemleriGetir(int $faturaId): array
    {
        return $this->db->select(
            "SELECT fk.*, u.koli_ici_adet
             FROM fatura_kalemleri fk
             LEFT JOIN urunler_hizmetler u ON u.id = fk.urun_id
             WHERE fk.fatura_id = :fid AND fk.silindi_mi = 0
               AND fk.company_id = :cid
             ORDER BY fk.sira_no, fk.id",
            [':fid' => $faturaId, ':cid' => TenantContext::activeCompanyId()]
        );
    }

    /**
     * Belgenin tam satırına göre ilgili Rbac/Audit modülünü döner. irsaliye her iki
     * taraftan da (Satışlar/Alışlar ekranı) aynı belge_tipi ile kaydedildiği için
     * yalnızca belge_tipi yetmez — sevk_turu='tedarikci' ise alış tarafı sayılır.
     */
    private function moduleForBelgeTipi(array $fatura): string
    {
        $belgeTipi = $fatura['belge_tipi'] ?? '';
        if (in_array($belgeTipi, ['alis', 'iade_alis'], true)) {
            return 'ALIS';
        }
        if ($belgeTipi === 'irsaliye' && ($fatura['sevk_turu'] ?? '') === 'tedarikci') {
            return 'ALIS';
        }
        return 'SATIS';
    }

    /**
     * Bir faturanın kalemleri kaydedilirken hangi depo(lar)da hangi yönde stok
     * hareketi yazılacağını belirler. Her eleman ['tip'=>'giris'|'cikis','depo_id'=>int].
     * Boş dizi → bu belge hiç stok hareketi yaratmaz.
     *
     * Kurallar (gerçek irsaliye/fatura pratiğine göre — bkz. Mikro/Logo'daki
     * "irsaliyeyi faturaya çağırma" akışı):
     *  - alış / satış iadesi          → giriş (mal işletmeye döner/girer)
     *  - satış / alış iadesi / perakende → çıkış (mal işletmeden çıkar)
     *  - irsaliye (müşteriye sevk)    → çıkış — mal fiilen depodan sevk edilir;
     *    cari borcu/gelir henüz oluşmaz, o faturada oluşur.
     *  - irsaliye (tedarikçiden alım)  → giriş — mal tedarikçiden fiilen teslim
     *    alınır; cari borcu/gider henüz oluşmaz, o alış faturasında oluşur.
     *  - irsaliye (depolar arası sevk) → kaynak depoda çıkış + hedef depoda giriş
     *    (toplam şirket stoğu değişmez, yalnızca depo dağılımı değişir).
     *  - numune                       → çıkış — mal fiilen depodan çıkar, ama
     *    satış değildir: cari borcu/gelir hiç oluşmaz (recomputeCariBalance()
     *    numune'yi saymaz), yalnızca stok ve maliyet açısından izlenir.
     *  - bir irsaliyeden doldurularak oluşturulan satış/alış faturası
     *    (kaynak_irsaliye_id dolu) → HİÇ stok hareketi yaratmaz; mal irsaliye
     *    kesilirken zaten depodan düşürülmüş/depoya girmişti, aksi halde aynı
     *    sevkiyat iki kez stok hareketi yaratır.
     *  - proforma / sipariş           → hiç etkilemez (henüz bağlayıcı belge değil).
     */
    private function stokHareketPlani(array $fatura, int $depoId): array
    {
        $belgeTipi = $fatura['belge_tipi'] ?? '';

        if (in_array($belgeTipi, ['satis', 'alis'], true) && !empty($fatura['kaynak_irsaliye_id'])) {
            return [];
        }

        if ($belgeTipi === 'irsaliye') {
            $sevkTuru = $fatura['sevk_turu'] ?? 'musteri';
            if ($sevkTuru === 'depolar_arasi') {
                $hedefDepoId = !empty($fatura['hedef_depo_id']) ? (int)$fatura['hedef_depo_id'] : null;
                // Geçersiz/eksik hedef depo (veya kaynakla aynı depo) durumunda hiç
                // hareket yazma — yalnızca "çıkış" yazıp "giriş"i atlamak, karşılığı
                // olmayan bir stok kaybı yaratır. Kontrolcü zaten bunu doğrular; bu,
                // ikinci bir güvenlik katmanıdır.
                if (!$hedefDepoId || $hedefDepoId === $depoId) {
                    return [];
                }
                return [
                    ['tip' => 'cikis', 'depo_id' => $depoId],
                    ['tip' => 'giris', 'depo_id' => $hedefDepoId],
                ];
            }
            if ($sevkTuru === 'tedarikci') {
                return [['tip' => 'giris', 'depo_id' => $depoId]];
            }
            return [['tip' => 'cikis', 'depo_id' => $depoId]];
        }

        if (in_array($belgeTipi, ['alis', 'iade_satis'], true)) {
            return [['tip' => 'giris', 'depo_id' => $depoId]];
        }
        if (in_array($belgeTipi, ['satis', 'iade_alis', 'perakende', 'numune'], true)) {
            return [['tip' => 'cikis', 'depo_id' => $depoId]];
        }

        return [];
    }

    /**
     * Kaydedilmek üzere olan bir kalemin değerlerini son kez doğrular.
     *
     * kalemNormalize() ham form/JSON girdisini normalize eder ve controller'lar
     * bunu kullanır. Bu metot ise DÖNÜŞTÜRMEZ, yalnızca sonuçları denetler:
     * modele programatik olarak (içe aktarma, betik, başka bir modül) verilen
     * kalemler controller'lardan geçmediği için son savunma hattıdır.
     *
     * @throws InvalidArgumentException
     */
    private static function assertKalemGecerli(array $k, int $sira): void
    {
        $etiket = trim((string)($k['urun_adi'] ?? '')) ?: ('#' . ($sira + 1) . '. kalem');
        $miktar = (float)($k['miktar'] ?? 0);
        if (!is_finite($miktar) || $miktar <= 0) {
            throw new InvalidArgumentException("«{$etiket}» kaleminde miktar 0'dan büyük olmalıdır.");
        }
        $fiyat = (float)($k['birim_fiyat'] ?? 0);
        if (!is_finite($fiyat) || $fiyat < 0) {
            throw new InvalidArgumentException("«{$etiket}» kaleminde birim fiyat negatif olamaz.");
        }
        $kdv = (float)($k['kdv_orani'] ?? 0);
        if (!is_finite($kdv) || $kdv < 0 || $kdv > self::KALEM_MAX_ORAN) {
            throw new InvalidArgumentException("«{$etiket}» kaleminde KDV oranı 0 ile 100 arasında olmalıdır.");
        }
        $iskonto = (float)($k['iskonto_orani'] ?? 0);
        if (!is_finite($iskonto) || $iskonto < 0 || $iskonto > self::KALEM_MAX_ORAN) {
            throw new InvalidArgumentException("«{$etiket}» kaleminde iskonto oranı 0 ile 100 arasında olmalıdır.");
        }
    }

    /**
     * Bu belge stoktan ÇIKIŞ yapıyor mu? (Yetersiz stok kontrolü yalnızca çıkışta anlamlıdır;
     * depolar arası sevkte kaynak depodan çıkış olduğu için o da kapsama girer.)
     */
    private function planCikisIceriyorMu(array $stokPlani): bool
    {
        foreach ($stokPlani as $hareket) {
            if (($hareket['tip'] ?? '') === 'cikis') {
                return true;
            }
        }
        return false;
    }

    /**
     * Stoğu aşan çıkışı engeller — şirket ayarı buna izin vermiyorsa.
     *
     * Varsayılan davranış İZİN VERMEKtir (allow_negative_stock = 1): mevcut
     * kurulumlarda stok halihazırda negatif olabilir ve ayarı zorla kapatmak
     * günlük işi durdurur. Ayar kapatıldığında bu kontrol devreye girer.
     *
     * Kapsam dışı: hizmet kalemleri (stoğu yoktur) ve stok takibi 'yok' olan
     * ürünler. Kontrol ürünün TOPLAM stoğu üzerinden yapılır; depo bazlı
     * kontrol, geçmiş veride depo kırılımı bulunmayan ürünlerde hatalı
     * engellemeye yol açacağı için tercih edilmemiştir.
     *
     * @throws RuntimeException Stok yetersizse
     */
    private function assertStokYeterli(int $urunId, float $miktar): void
    {
        if ($this->settingsCache === null) {
            $this->belgeOnEki('satis'); // settingsCache'i doldurur
        }
        // Kolon henüz eklenmemişse (eski şema) varsayılan: izin ver.
        if ((int)($this->settingsCache['allow_negative_stock'] ?? 1) === 1) {
            return;
        }

        $urun = $this->db->selectOne(
            "SELECT ad, tip, stok_takibi, stok_miktari FROM urunler_hizmetler
             WHERE id = :id AND company_id = :cid",
            [':id' => $urunId, ':cid' => TenantContext::activeCompanyId()]
        );
        if (!$urun) {
            return; // Ürün doğrulaması assertProductBelongsToCompany()'nin işi.
        }
        if (($urun['tip'] ?? '') === 'hizmet' || ($urun['stok_takibi'] ?? 'normal') === 'yok') {
            return;
        }

        $mevcut = (float)($urun['stok_miktari'] ?? 0);
        if ($miktar - $mevcut > 0.0001) {
            $ad = $urun['ad'] ?? ('#' . $urunId);
            throw new RuntimeException(sprintf(
                '«%s» için yeterli stok yok: elde %s, istenen %s. '
                . 'Stoğu aşan satışa izin vermek isterseniz Şirket Ayarları\'ndan '
                . '"Stoğu aşan satışa izin ver" seçeneğini işaretleyin.',
                $ad,
                rtrim(rtrim(number_format($mevcut, 3, ',', '.'), '0'), ','),
                rtrim(rtrim(number_format($miktar, 3, ',', '.'), '0'), ',')
            ));
        }
    }

    /** stokHareketPlani() açıklamasında kullanılacak kısa, insan-okunur belge etiketi. */
    private function stokAciklamaEtiketi(string $belgeTipi): string
    {
        return match ($belgeTipi) {
            'alis'      => 'Alış Faturası',
            'irsaliye'  => 'İrsaliye',
            'iade_satis', 'iade_alis' => 'İade Faturası',
            'perakende' => 'Perakende Satış',
            'numune'    => 'Numune Fişi',
            default     => 'Satış Faturası',
        };
    }

    /**
     * Bir kaynak belgeyi (irsaliye/teklif) "kullanıldı" bayrağıyla işaretler
     * (veya iptal/silme sırasında tersini yapar). Guard'lı UPDATE ile aynı
     * kaynağın iki kez kullanılması engellenir — işaretleme (kullanildi=true)
     * sırasında 0 satır etkilenirse (zaten kullanılmış/silinmiş/başka belgeye
     * bağlanmış) $hataMesaji ile exception fırlatılır; işareti geri alırken
     * (kullanildi=false) sessizce geçilir.
     */
    private function kaynakBelgeIsaretle(int $kaynakId, string $beklenenBelgeTipi, string $kolon, bool $kullanildi, string $hataMesaji = ''): void
    {
        $stmt = $this->db->query(
            "UPDATE faturalar SET {$kolon} = :yeni
             WHERE id = :kid AND company_id = :cid AND belge_tipi = :btip
               AND {$kolon} = :eski AND silindi_mi = 0",
            [
                ':yeni' => $kullanildi ? 1 : 0,
                ':kid'  => $kaynakId,
                ':cid'  => TenantContext::activeCompanyId(),
                ':btip' => $beklenenBelgeTipi,
                ':eski' => $kullanildi ? 0 : 1,
            ]
        );
        if ($kullanildi && $stmt->rowCount() === 0) {
            throw new RuntimeException($hataMesaji);
        }
    }

    // ─── Kayıt ──────────────────────────────────────────────────────────

    /**
     * Fatura + kalemlerini tek transaction içinde kaydeder.
     * @param  array  $fatura   — faturalar sütunları
     * @param  array  $kalemler — her eleman: [urun_id, urun_adi, miktar, birim_fiyat, kdv_orani, iskonto_orani, birim]
     * @return int    Eklenen fatura ID'si
     */
    public function ekle(array $fatura, array $kalemler, int $depoId = 0): int
    {
        TenantContext::assertWritablePeriod('faturalar');
        require_once MODELS_PATH . '/Urun.php';
        $uModel = new Urun();

        $this->db->begin();
        try {
            $depoId = $this->depoCoz($depoId, null, $fatura);
            $temizFatura = array_intersect_key($fatura, array_flip($this->fillable));
            $temizFatura['company_id'] = TenantContext::activeCompanyId();
            $temizFatura['period_id'] = TenantContext::activePeriodId();
            $temizFatura['depo_id'] = $depoId;
            $this->assertCariBelongsToCompany($temizFatura['cari_id'] ?? null);
            $faturaId    = $this->db->insert('faturalar', $temizFatura);

            // Bir irsaliyeden/teklifden doldurularak oluşturulan faturaysa, kaynak
            // belgeyi "kullanıldı" olarak işaretle — aynı kaynak iki kez
            // kullanılamaz (guarded UPDATE: satır zaten kullanılmışsa exception atar).
            if (!empty($temizFatura['kaynak_irsaliye_id'])) {
                $this->kaynakBelgeIsaretle((int)$temizFatura['kaynak_irsaliye_id'], 'irsaliye', 'irsaliye_kullanildi', true, 'Seçilen irsaliye bulunamadı veya zaten faturalandırılmış.');
            }
            if (!empty($temizFatura['kaynak_teklif_id'])) {
                $this->kaynakBelgeIsaretle((int)$temizFatura['kaynak_teklif_id'], 'proforma', 'teklif_kullanildi', true, 'Seçilen teklif bulunamadı veya zaten satışa dönüştürülmüş.');
            }

            $stokPlani = $this->stokHareketPlani($fatura, $depoId);
            $cikisVarMi = $this->planCikisIceriyorMu($stokPlani);

            foreach ($kalemler as $sira => $k) {
                // Son savunma hattı — controller'lardan geçmeyen programatik
                // çağrılar da geçersiz değer kaydedemez (bkz. assertKalemGecerli).
                self::assertKalemGecerli($k, (int)$sira);

                $miktar      = (float)($k['miktar']       ?? 1);
                $birimFiyat  = (float)($k['birim_fiyat']  ?? 0);
                $kdvOrani    = (float)($k['kdv_orani']    ?? 20);
                $iskontoOran = (float)($k['iskonto_orani'] ?? 0);

                $araToplam    = $miktar * $birimFiyat;
                $iskontoTutar = $araToplam * ($iskontoOran / 100);
                $kdvTabani    = $araToplam - $iskontoTutar;
                $kdvTutari    = $kdvTabani * ($kdvOrani / 100);
                $toplam       = $kdvTabani + $kdvTutari;

                $kalemVeri = [
                    'fatura_id'      => $faturaId,
                    'urun_id'        => !empty($k['urun_id']) ? (int)$k['urun_id'] : null,
                    'urun_adi'       => $k['urun_adi'] ?? '',
                    'aciklama'       => $k['aciklama'] ?? null,
                    'miktar'         => $miktar,
                    'birim'          => $k['birim'] ?? 'Adet',
                    'birim_fiyat'    => $birimFiyat,
                    'iskonto_orani'  => $iskontoOran,
                    'iskonto_tutari' => round($iskontoTutar, 2),
                    'kdv_orani'      => $kdvOrani,
                    'kdv_tutari'     => round($kdvTutari, 2),
                    'ara_toplam'     => round($araToplam, 2),
                    'toplam'         => round($toplam, 2),
                    'sira_no'        => $sira + 1,
                    'company_id'      => TenantContext::activeCompanyId(),
                    'period_id'       => TenantContext::activePeriodId(),
                ];
                $this->assertProductBelongsToCompany($kalemVeri['urun_id']);

                $this->db->insert('fatura_kalemleri', $kalemVeri);

                // Stok güncelleme (belge tipine ve — irsaliyede — sevk türüne göre; bkz. stokHareketPlani())
                if ($kalemVeri['urun_id']) {
                    // Kontrol, önceki kalemlerin etkisi uygulandıktan SONRA yapılır:
                    // aynı ürün birden çok satırda geçiyorsa toplam çıkış doğru görülür.
                    if ($cikisVarMi) {
                        $this->assertStokYeterli((int)$kalemVeri['urun_id'], $miktar);
                    }
                    $moveDescBase = $this->stokAciklamaEtiketi($fatura['belge_tipi']) . ' #' . $fatura['fatura_no'];
                    // Stok hareketi yazılamazsa stokHareketiEkle() kendi iç
                    // seviyesini geri alıp İSTİSNA fırlatır (eskiden sessiz false
                    // dönüp tüm işlemi kapatıyordu → fatura kısmi yazılıyordu).
                    // İstisna aşağıdaki catch'e ulaşır ve faturanın TAMAMI geri alınır.
                    foreach ($stokPlani as $hareket) {
                        $uModel->stokHareketiEkle($kalemVeri['urun_id'], $miktar, $hareket['tip'], $moveDescBase, $hareket['depo_id']);
                    }
                }
            }

            // Stok güncelleme bitti, şimdi CARİ BAKİYE güncelle
            if ((int)$fatura['cari_id'] > 0) {
                $this->recomputeCariBalance((int)$fatura['cari_id']);
            }

            $this->db->commit();
            Audit::log('CREATE', $this->moduleForBelgeTipi($temizFatura), $faturaId, null, $temizFatura, "Fatura oluşturuldu: " . ($temizFatura['fatura_no'] ?? ''));
            return $faturaId;
        } catch (\Throwable $e) {
            // Koşul Database derinlik sayacına bakar (pdo()->inTransaction()'a
            // değil): sunucu işlemi kendisi bitirmiş olsa bile (deadlock/DDL)
            // bu seviye kapatılmalı ki sayaç askıda kalmasın.
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Var olan bir faturayı ve kalemlerini günceller: eski stok/bakiye etkisini
     * geri alır, kalemleri değiştirir, yeni stok/bakiye etkisini uygular.
     * İptal edilmiş faturalar düzenlenemez.
     */
    public function guncelle(int $id, array $fatura, array $kalemler, int $depoId = 0): int
    {
        TenantContext::assertWritablePeriod('faturalar');
        require_once MODELS_PATH . '/Urun.php';
        $uModel = new Urun();

        $this->db->begin();
        try {
            $mevcut = $this->getir($id);
            if (!$mevcut) {
                throw new RuntimeException('Fatura bulunamadı.');
            }
            TenantContext::assertKayitAktifDonemde($mevcut, 'Fatura bulunamadı.');
            if ($mevcut['durum'] === 'iptal') {
                throw new RuntimeException('İptal edilmiş fatura düzenlenemez.');
            }
            $depoId = $this->depoCoz($depoId, !empty($mevcut['depo_id']) ? (int)$mevcut['depo_id'] : null, $fatura);

            // Eski kalemlerin stok/bakiye etkisini geri al
            $this->reverseStockAndBalance($mevcut);

            // Eski kalemleri kaldır
            $this->db->update('fatura_kalemleri', ['silindi_mi' => 1], ['fatura_id' => $id]);

            $temizFatura = array_intersect_key($fatura, array_flip($this->fillable));
            $temizFatura['depo_id'] = $depoId;
            $this->assertCariBelongsToCompany($temizFatura['cari_id'] ?? null);
            $this->db->update('faturalar', $temizFatura, ['id' => $id]);
            Audit::log('UPDATE', $this->moduleForBelgeTipi($mevcut), $id, $mevcut, $temizFatura, "Fatura güncellendi: " . ($temizFatura['fatura_no'] ?? $mevcut['fatura_no']));

            // reverseStockAndBalance() yukarıda kaynak belgeyi "kullanılmadı"
            // durumuna geri almıştı (iptal/silme senaryosu için) — bu fatura hâlâ
            // aynı kaynağa bağlıysa (düzenleme, bağlantı değişmedi) tekrar
            // "kullanıldı" olarak işaretle; guard sayesinde başka bir faturaya
            // bu arada bağlanmışsa hata fırlatır.
            if (!empty($temizFatura['kaynak_irsaliye_id'])) {
                $this->kaynakBelgeIsaretle((int)$temizFatura['kaynak_irsaliye_id'], 'irsaliye', 'irsaliye_kullanildi', true, 'Kaynak irsaliye bulunamadı veya bu arada başka bir faturaya bağlanmış.');
            }
            if (!empty($temizFatura['kaynak_teklif_id'])) {
                $this->kaynakBelgeIsaretle((int)$temizFatura['kaynak_teklif_id'], 'proforma', 'teklif_kullanildi', true, 'Kaynak teklif bulunamadı veya bu arada başka bir satışa bağlanmış.');
            }

            $stokPlani = $this->stokHareketPlani($fatura, $depoId);
            $cikisVarMi = $this->planCikisIceriyorMu($stokPlani);

            foreach ($kalemler as $sira => $k) {
                // Son savunma hattı — controller'lardan geçmeyen programatik
                // çağrılar da geçersiz değer kaydedemez (bkz. assertKalemGecerli).
                self::assertKalemGecerli($k, (int)$sira);

                $miktar      = (float)($k['miktar']       ?? 1);
                $birimFiyat  = (float)($k['birim_fiyat']  ?? 0);
                $kdvOrani    = (float)($k['kdv_orani']    ?? 20);
                $iskontoOran = (float)($k['iskonto_orani'] ?? 0);

                $araToplam    = $miktar * $birimFiyat;
                $iskontoTutar = $araToplam * ($iskontoOran / 100);
                $kdvTabani    = $araToplam - $iskontoTutar;
                $kdvTutari    = $kdvTabani * ($kdvOrani / 100);
                $toplam       = $kdvTabani + $kdvTutari;

                $kalemVeri = [
                    'fatura_id'      => $id,
                    'urun_id'        => !empty($k['urun_id']) ? (int)$k['urun_id'] : null,
                    'urun_adi'       => $k['urun_adi'] ?? '',
                    'aciklama'       => $k['aciklama'] ?? null,
                    'miktar'         => $miktar,
                    'birim'          => $k['birim'] ?? 'Adet',
                    'birim_fiyat'    => $birimFiyat,
                    'iskonto_orani'  => $iskontoOran,
                    'iskonto_tutari' => round($iskontoTutar, 2),
                    'kdv_orani'      => $kdvOrani,
                    'kdv_tutari'     => round($kdvTutari, 2),
                    'ara_toplam'     => round($araToplam, 2),
                    'toplam'         => round($toplam, 2),
                    'sira_no'        => $sira + 1,
                    'company_id'      => TenantContext::activeCompanyId(),
                    'period_id'       => TenantContext::activePeriodId(),
                ];
                $this->assertProductBelongsToCompany($kalemVeri['urun_id']);

                $this->db->insert('fatura_kalemleri', $kalemVeri);

                if ($kalemVeri['urun_id']) {
                    // Eski kalemlerin etkisi yukarıda geri alındı; kontrol bu yüzden
                    // güncel (geri alınmış) stok üzerinden doğru çalışır.
                    if ($cikisVarMi) {
                        $this->assertStokYeterli((int)$kalemVeri['urun_id'], $miktar);
                    }
                    $moveDesc = $this->stokAciklamaEtiketi($fatura['belge_tipi']) . ' #' . ($fatura['fatura_no'] ?? $mevcut['fatura_no']) . ' düzenleme';
                    // Hata → istisna → catch'te tüm düzenleme geri alınır (bkz. ekle()).
                    foreach ($stokPlani as $hareket) {
                        $uModel->stokHareketiEkle($kalemVeri['urun_id'], $miktar, $hareket['tip'], $moveDesc, $hareket['depo_id']);
                    }
                }
            }

            $eskiCariId = (int)($mevcut['cari_id'] ?? 0);
            $yeniCariId = (int)($temizFatura['cari_id'] ?? $eskiCariId);
            if ($eskiCariId > 0 && $eskiCariId !== $yeniCariId) {
                // Cari değişti: reverseStockAndBalance() eski cariyi fatura hâlâ
                // ona bağlıyken hesapladığı için eski cari bu faturayı taşımaya
                // devam ediyordu. Her iki cariyi de (FIFO ödeme dağılımıyla
                // birlikte) fatura artık yeni cariye bağlıyken yeniden hesapla.
                $this->fifoBakiyeleriYenidenHesapla($eskiCariId);
                if ($yeniCariId > 0) {
                    $this->fifoBakiyeleriYenidenHesapla($yeniCariId);
                }
            } elseif ($yeniCariId > 0) {
                $this->recomputeCariBalance($yeniCariId);
            }

            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cari bakiyesini faturalar VE kasa hareketleri (tahsilat/ödeme) üzerinden
     * yeniden hesaplar ve yazar. Tek doğruluk kaynağı — Nakit modeli de
     * (tahsilat/ödeme kaydından sonra) bunu çağırır, kendi kopya sorgusunu
     * tutmaz; aksi hâlde iki farklı yerde iki farklı bakiye formülü birbirini
     * geçersiz kılabilir.
     *
     * Satış/perakende (+), alış (-), iadeler karşıt yöndeki faturanın
     * işaretiyle (iade_satis -, iade_alis +) katkı yapar; tahsilat bakiyeyi
     * azaltır (-), ödeme artırır (+). irsaliye/proforma/numune bu CASE'de
     * yer almadığı için (ELSE 0) cari bakiyeye hiç katkı yapmaz — bunlar
     * henüz bağlayıcı bir tahsilat/borç doğurmayan ön/yardımcı belgelerdir.
     */
    public function recomputeCariBalance(int $cariId): void
    {
        $this->db->query("UPDATE cariler SET bakiye = (
            SELECT COALESCE(SUM(CASE
                WHEN belge_tipi IN ('satis', 'perakende') THEN genel_toplam
                WHEN belge_tipi = 'alis' THEN -genel_toplam
                WHEN belge_tipi = 'iade_satis' THEN -genel_toplam
                WHEN belge_tipi = 'iade_alis' THEN genel_toplam
                ELSE 0 END), 0)
            FROM faturalar
            WHERE cari_id = :cid AND silindi_mi = 0 AND durum <> 'iptal'
              AND company_id = :company_id
        ) - (
            SELECT COALESCE(SUM(tutar), 0) FROM kasa_hareketleri
            WHERE cari_id = :cid3 AND islem_tipi = 'giris' AND silindi_mi = 0 AND company_id = :company_id3
        ) + (
            SELECT COALESCE(SUM(tutar), 0) FROM kasa_hareketleri
            WHERE cari_id = :cid4 AND islem_tipi = 'cikis' AND silindi_mi = 0 AND company_id = :company_id4
        ) WHERE id = :cid2 AND company_id = :company_id2", [
            ':cid' => $cariId,
            ':cid2' => $cariId,
            ':cid3' => $cariId,
            ':cid4' => $cariId,
            ':company_id' => TenantContext::activeCompanyId(),
            ':company_id2' => TenantContext::activeCompanyId(),
            ':company_id3' => TenantContext::activeCompanyId(),
            ':company_id4' => TenantContext::activeCompanyId(),
        ]);
    }

    /**
     * Bir tahsilat/ödeme tutarını, carinin AÇIK (kalan_tutar > 0) faturalarına
     * en eskiden en yeniye (FIFO) dağıtıp odenen_tutar/kalan_tutar/durum
     * alanlarını günceller. Nakit::hareketEkle() tarafından, kasa hareketiyle
     * AYNI transaction içinde çağrılır.
     *
     * Neden gerekli: cariler.bakiye zaten recomputeCariBalance() ile doğru
     * hesaplanıyordu, ama fatura satırlarındaki kalan_tutar hiçbir akışta
     * güncellenmiyordu — bu yüzden Satışlar/Alışlar listesindeki "Kalan"
     * sütunu ve "BEKLEYEN TAHSİLAT" özet kartı, tahsilat/ödeme girildikten
     * sonra hep ilk tutarda donuk kalıyordu.
     *
     * $kasaHareketId verilirse (kasa_hareketleri'ne az önce yazılan satırın
     * id'si), bu dağıtımın kaydı fatura_odeme_uygulamalari'na da yazılır —
     * "bu fatura hangi ödemelerle kapandı" sorusunu cevaplamak için (bkz.
     * Fatura Detayı > Uygulanan Ödemeler). Verilmezse (ör. eski/tarihsel
     * bir toplu dağıtım) yalnızca fatura güncellenir, uygulama kaydı YAZILMAZ.
     */
    public function fifoOdemeDagit(int $cariId, string $islemTipi, float $tutar, ?int $kasaHareketId = null): void
    {
        $tutar = round($tutar, 2);
        if ($cariId <= 0 || $tutar <= 0.004) {
            return;
        }
        $belgeTipleri = $islemTipi === 'giris' ? ['satis', 'perakende'] : ['alis'];

        $params = [':cid' => $cariId, ':company_id' => TenantContext::activeCompanyId()];
        $ph = [];
        foreach ($belgeTipleri as $i => $bt) {
            $key = ':bt' . $i;
            $ph[] = $key;
            $params[$key] = $bt;
        }

        $rows = $this->db->select(
            "SELECT id, genel_toplam, odenen_tutar, kalan_tutar
             FROM faturalar
             WHERE cari_id = :cid AND belge_tipi IN (" . implode(',', $ph) . ")
               AND silindi_mi = 0 AND durum NOT IN ('iptal', 'taslak')
               AND company_id = :company_id
               AND kalan_tutar > 0.004
             ORDER BY fatura_tarihi ASC, id ASC
             FOR UPDATE",
            $params
        );

        foreach (self::fifoDagitimHesapla($rows, $tutar) as $guncelleme) {
            $this->db->update('faturalar', [
                'odenen_tutar' => $guncelleme['odenen_tutar'],
                'kalan_tutar'  => $guncelleme['kalan_tutar'],
                'durum'        => $guncelleme['durum'],
            ], ['id' => $guncelleme['id']]);

            if ($kasaHareketId !== null && $guncelleme['uygulanan'] > 0.004) {
                $this->db->insert('fatura_odeme_uygulamalari', [
                    'fatura_id'       => $guncelleme['id'],
                    'kasa_hareket_id' => $kasaHareketId,
                    'tutar'           => $guncelleme['uygulanan'],
                    'company_id'      => TenantContext::activeCompanyId(),
                    'period_id'       => TenantContext::activePeriodId(),
                ]);
            }
        }
    }

    /**
     * Tahsilat/ödeme girilirken kullanıcı belirli bir fatura seçtiyse tutarı
     * önce o faturaya uygular; artan tutar kalırsa kalan açık faturalara FIFO
     * sırasıyla dağıtır. Çağıranın açık transaction'ı içinde çalışır.
     */
    public function seciliFaturayaOdemeDagit(
        int $cariId,
        int $faturaId,
        string $islemTipi,
        float $tutar,
        ?int $kasaHareketId = null
    ): void {
        $tutar = round($tutar, 2);
        if ($cariId <= 0 || $tutar <= 0.004) {
            return;
        }
        if ($faturaId <= 0) {
            $this->fifoOdemeDagit($cariId, $islemTipi, $tutar, $kasaHareketId);
            return;
        }

        $belgeTipleri = $islemTipi === 'giris' ? ['satis', 'perakende'] : ['alis'];
        $params = [
            ':fid'        => $faturaId,
            ':cid'        => $cariId,
            ':company_id' => TenantContext::activeCompanyId(),
        ];
        $ph = [];
        foreach ($belgeTipleri as $i => $bt) {
            $key = ':bt' . $i;
            $ph[] = $key;
            $params[$key] = $bt;
        }

        $secili = $this->db->selectOne(
            "SELECT id, genel_toplam, odenen_tutar, kalan_tutar
             FROM faturalar
             WHERE id = :fid AND cari_id = :cid
               AND belge_tipi IN (" . implode(',', $ph) . ")
               AND silindi_mi = 0 AND durum NOT IN ('iptal', 'taslak')
               AND company_id = :company_id
               AND kalan_tutar > 0.004
             FOR UPDATE",
            $params
        );

        if (!$secili) {
            $this->fifoOdemeDagit($cariId, $islemTipi, $tutar, $kasaHareketId);
            return;
        }

        $uygulamalar = self::fifoDagitimHesapla([$secili], $tutar);
        $uygulananToplam = 0.0;
        foreach ($uygulamalar as $guncelleme) {
            $this->db->update('faturalar', [
                'odenen_tutar' => $guncelleme['odenen_tutar'],
                'kalan_tutar'  => $guncelleme['kalan_tutar'],
                'durum'        => $guncelleme['durum'],
            ], ['id' => $guncelleme['id']]);

            if ($kasaHareketId !== null && $guncelleme['uygulanan'] > 0.004) {
                $this->db->insert('fatura_odeme_uygulamalari', [
                    'fatura_id'       => $guncelleme['id'],
                    'kasa_hareket_id' => $kasaHareketId,
                    'tutar'           => $guncelleme['uygulanan'],
                    'company_id'      => TenantContext::activeCompanyId(),
                    'period_id'       => TenantContext::activePeriodId(),
                ]);
            }
            $uygulananToplam += (float)$guncelleme['uygulanan'];
        }

        $artan = round($tutar - $uygulananToplam, 2);
        if ($artan > 0.004) {
            $this->fifoOdemeDagit($cariId, $islemTipi, $artan, $kasaHareketId);
        }
    }

    /**
     * Saf (DB'siz) FIFO dağıtım hesaplayıcısı — fifoOdemeDagit()'in test
     * edilebilir çekirdeği. $acikFaturalar zaten en eskiden yeniye SIRALI
     * (fatura_tarihi ASC, id ASC) ve kalan_tutar > 0 olan satırlar olmalı.
     * Ödeme tutarını sırayla tüketip, sadece GERÇEKTEN değişen faturalar
     * için güncelleme listesi döner.
     *
     * @param array<int, array{id:int|string, genel_toplam:float|string, odenen_tutar:float|string, kalan_tutar:float|string}> $acikFaturalar
     * @return array<int, array{id:int, odenen_tutar:float, kalan_tutar:float, durum:string, uygulanan:float}>
     */
    public static function fifoDagitimHesapla(array $acikFaturalar, float $tutar): array
    {
        $sonuc = [];
        $kalanOdeme = round($tutar, 2);
        if ($kalanOdeme <= 0.004) {
            return $sonuc;
        }

        foreach ($acikFaturalar as $f) {
            if ($kalanOdeme <= 0.004) {
                break;
            }
            $genelToplam = (float)$f['genel_toplam'];
            $faturaKalan = (float)$f['kalan_tutar'];
            if ($faturaKalan <= 0.004) {
                continue;
            }
            $uygulanacak = min($faturaKalan, $kalanOdeme);
            $yeniOdenen  = round((float)$f['odenen_tutar'] + $uygulanacak, 2);
            $yeniKalan   = max(0, round($genelToplam - $yeniOdenen, 2));

            $sonuc[] = [
                'id'           => (int)$f['id'],
                'odenen_tutar' => $yeniOdenen,
                'kalan_tutar'  => $yeniKalan,
                'durum'        => $yeniKalan <= 0.004 ? 'odendi' : 'kismi_odendi',
                'uygulanan'    => $uygulanacak,
            ];

            $kalanOdeme = round($kalanOdeme - $uygulanacak, 2);
        }

        return $sonuc;
    }

    /**
     * Bir carinin TÜM geçmiş tahsilat/ödeme kayıtlarını faturalarına baştan
     * FIFO ile yeniden dağıtır. Bu düzeltme canlıya alınmadan ÖNCE girilmiş
     * tahsilat/ödemeler faturalar.kalan_tutar'ı hiç güncellemediği için — o
     * carinin geçmiş kayıtlarını bir kerelik onarmak amacıyla kullanıcı
     * tarafından tetiklenir (bkz. Müşteri/Tedarikçi Detayı > Diğer İşlemler
     * > "Fatura Bakiyelerini Yeniden Hesapla"). Tamamen deterministiktir:
     * aynı cari üzerinde tekrar çalıştırmak her zaman aynı (doğru) sonucu
     * üretir, bu yüzden güvenle birden fazla kez tetiklenebilir.
     */
    public function fifoBakiyeleriYenidenHesapla(int $cariId): void
    {
        if ($cariId <= 0) {
            return;
        }
        // Ham UPDATE/DELETE'ler Database::update()'in dönem kilidinden geçmez:
        // aktif dönem kapalıyken bu yeniden hesaplama çalıştırılamaz.
        TenantContext::assertWritablePeriod('faturalar');
        $companyId = TenantContext::activeCompanyId();

        $this->db->begin();
        try {
            // 1) Açık (iptal/taslak dışı) satış+perakende+alış faturalarını
            //    henüz hiç tahsilat/ödeme uygulanmamış hale sıfırla.
            $this->db->query(
                "UPDATE faturalar
                 SET odenen_tutar = 0, kalan_tutar = genel_toplam, durum = 'onaylandi'
                 WHERE cari_id = :cid AND belge_tipi IN ('satis', 'perakende', 'alis')
                   AND silindi_mi = 0 AND durum NOT IN ('iptal', 'taslak')
                   AND company_id = :company_id",
                [':cid' => $cariId, ':company_id' => $companyId]
            );

            // 1b) Bu carinin faturalarına önceden kaydedilmiş "hangi ödeme
            //     hangi faturaya" uygulama kayıtlarını temizle — birazdan
            //     baştan (ve tekrar tekrar çalıştırılsa bile aynı sonucu
            //     verecek şekilde) yeniden yazılacaklar.
            $this->db->query(
                "DELETE fou FROM fatura_odeme_uygulamalari fou
                 INNER JOIN faturalar f ON f.id = fou.fatura_id
                 WHERE f.cari_id = :cid AND fou.company_id = :company_id",
                [':cid' => $cariId, ':company_id' => $companyId]
            );

            // 2) Bugüne kadarki her tahsilat/ödeme hareketini KENDİ kaydıyla
            //    (kasa_hareket_id ile) eskiden yeniye tek tek yeniden uygula —
            //    böylece hangi ödemenin hangi faturaya gittiği bilgisi de
            //    (fatura_odeme_uygulamalari) doğru şekilde yeniden kurulur.
            //    Tarihe göre sıralama, faturaların zaten sıralandığı "en eski
            //    önce" mantığıyla tutarlıdır.
            $hareketler = $this->db->select(
                "SELECT id, islem_tipi, tutar FROM kasa_hareketleri
                 WHERE cari_id = :cid AND silindi_mi = 0 AND company_id = :company_id
                 ORDER BY tarih ASC, id ASC",
                [':cid' => $cariId, ':company_id' => $companyId]
            );
            foreach ($hareketler as $h) {
                $this->fifoOdemeDagit($cariId, $h['islem_tipi'], (float)$h['tutar'], (int)$h['id']);
            }

            $this->recomputeCariBalance($cariId);

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Bir faturaya uygulanmış tüm ödeme kayıtlarını (fatura_odeme_uygulamalari
     * + kaynak kasa hareketi bilgileri) döner — "Fatura Detayı > Uygulanan
     * Ödemeler" listesi için.
     */
    public function odemeUygulamalariGetir(int $faturaId): array
    {
        return $this->db->select(
            "SELECT fou.id, fou.tutar AS uygulanan_tutar, fou.kasa_hareket_id,
                    kh.tarih, kh.odeme_yontemi, kh.aciklama, kh.islem_tipi, kh.kasa_id,
                    kb.hesap_adi AS kasa_adi
             FROM fatura_odeme_uygulamalari fou
             INNER JOIN kasa_hareketleri kh ON kh.id = fou.kasa_hareket_id
             LEFT JOIN kasa_banka kb ON kb.id = kh.kasa_id
             WHERE fou.fatura_id = :fid AND fou.company_id = :company_id
               AND kh.silindi_mi = 0
             ORDER BY kh.tarih DESC, fou.id DESC",
            [':fid' => $faturaId, ':company_id' => TenantContext::activeCompanyId()]
        );
    }

    /**
     * Bir faturanın kalemlerindeki stok hareketlerini ters yönde uygular
     * (iptal veya silme anında stoğu geri almak için) ve cari bakiyesini
     * yeniden hesaplar.
     */
    /**
     * İptal/silinen faturaya FIFO ile uygulanmış tahsilat/ödeme varsa, o
     * ödemeleri carinin kalan açık faturalarına yeniden dağıtır ve eski
     * uygulama kayıtlarını (fatura_odeme_uygulamalari) temizler. Fatura
     * durumu/silindi_mi bu çağrıdan ÖNCE güncellenmiş olmalı.
     */
    private function odemeDagiliminiYenile(array $fatura): void
    {
        $cariId = (int)($fatura['cari_id'] ?? 0);
        if ($cariId <= 0) {
            return;
        }
        $uygulamaVar = $this->db->selectOne(
            "SELECT 1 FROM fatura_odeme_uygulamalari WHERE fatura_id = :fid AND company_id = :cid LIMIT 1",
            [':fid' => (int)$fatura['id'], ':cid' => TenantContext::activeCompanyId()]
        );
        if ($uygulamaVar || (float)($fatura['odenen_tutar'] ?? 0) > 0.004) {
            $this->fifoBakiyeleriYenidenHesapla($cariId);
        }
    }

    /**
     * Faturanın stok hareketleri için kullanılacak depoyu belirler.
     *
     * Eskiden depo seçilmezse sabit 1 kullanılıyordu: boş veritabanında var
     * olmayan depoya, ikinci şirkette ise BİRİNCİ şirketin deposuna stok
     * yazılıyordu. Artık:
     *  - seçilen depo aktif şirkete ait olmalı (değilse hata),
     *  - seçilmemişse (düzenlemede) faturanın mevcut deposu geçerliyse o,
     *  - yoksa şirketin varsayılan deposu (hiç depo yoksa "Ana Depo" açılır).
     * Transfer faturalarındaki hedef_depo_id de aynı şekilde doğrulanır.
     */
    private function depoCoz(int $depoId, ?int $mevcutDepoId, array $fatura): int
    {
        require_once MODELS_PATH . '/Depo.php';
        $depo = new Depo();

        if (!empty($fatura['hedef_depo_id']) && !$depo->getir((int)$fatura['hedef_depo_id'])) {
            throw new InvalidArgumentException('Seçilen hedef depo bulunamadı veya bu şirkete ait değil.');
        }
        if ($depoId > 0) {
            if (!$depo->getir($depoId)) {
                throw new InvalidArgumentException('Seçilen depo bulunamadı veya bu şirkete ait değil.');
            }
            return $depoId;
        }
        if ($mevcutDepoId !== null && $mevcutDepoId > 0 && $depo->getir($mevcutDepoId)) {
            return $mevcutDepoId;
        }
        return $depo->varsayilanDepoId();
    }

    private function reverseStockAndBalance(array $fatura): void
    {
        $depoId = !empty($fatura['depo_id']) ? (int)$fatura['depo_id'] : 1;
        $stokPlani = $this->stokHareketPlani($fatura, $depoId);

        if (!empty($stokPlani)) {
            require_once MODELS_PATH . '/Urun.php';
            $uModel = new Urun();
            $moveDesc = $this->stokAciklamaEtiketi($fatura['belge_tipi']) . ' #' . $fatura['fatura_no'] . ' iptal/silme — stok geri alma';

            $kalemler = $this->kalemleriGetir((int)$fatura['id']);
            foreach ($kalemler as $kalem) {
                if (empty($kalem['urun_id'])) {
                    continue;
                }
                // Hata → istisna: çağıranın (iptalEt/sil/guncelle) transaction'ı
                // tamamen geri alınır; yarım stok geri alma kalıcı olmaz.
                foreach ($stokPlani as $hareket) {
                    $tersTip = $hareket['tip'] === 'giris' ? 'cikis' : 'giris';
                    $uModel->stokHareketiEkle((int)$kalem['urun_id'], (float)$kalem['miktar'], $tersTip, $moveDesc, $hareket['depo_id']);
                }
            }
        }

        // İrsaliyeden/teklifden dönüştürülen bir fatura iptal/silinirse, kaynak
        // belge yeniden "kullanılmadı" durumuna döner ki tekrar kullanılabilsin.
        if (!empty($fatura['kaynak_irsaliye_id'])) {
            $this->kaynakBelgeIsaretle((int)$fatura['kaynak_irsaliye_id'], 'irsaliye', 'irsaliye_kullanildi', false);
        }
        if (!empty($fatura['kaynak_teklif_id'])) {
            $this->kaynakBelgeIsaretle((int)$fatura['kaynak_teklif_id'], 'proforma', 'teklif_kullanildi', false);
        }

        if ((int)$fatura['cari_id'] > 0) {
            $this->recomputeCariBalance((int)$fatura['cari_id']);
        }
    }

    // ─── Durum Değiştirme ────────────────────────────────────────────────

    /** Faturayı iptal eder; daha önce yazılmış stok hareketini ve cari bakiyesini geri alır. */
    public function iptalEt(int $id): int
    {
        $this->db->begin();
        try {
            $fatura = $this->getir($id);
            if (!$fatura) {
                $this->db->rollBack();
                return 0;
            }
            TenantContext::assertKayitAktifDonemde($fatura, 'Fatura bulunamadı.');
            if ($fatura['durum'] === 'iptal') {
                // Zaten iptal — tekrar stok/bakiye geri alma (çift ters kayıt olmasın)
                $this->db->commit();
                return 0;
            }
            $sonuc = $this->db->update('faturalar', ['durum' => 'iptal'], ['id' => $id]);
            $this->reverseStockAndBalance($fatura);
            $this->odemeDagiliminiYenile($fatura);
            Audit::log('UPDATE', $this->moduleForBelgeTipi($fatura), $id, ['durum' => $fatura['durum']], ['durum' => 'iptal'], "Fatura iptal edildi: " . ($fatura['fatura_no'] ?? ''));
            $this->db->commit();
            return $sonuc;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** Taslak faturayı onaylar (stok/bakiye zaten kayıt anında işlendiği için burada tekrar dokunulmaz). */
    public function onaylaEt(int $id): int
    {
        $this->db->begin();
        try {
            $fatura = $this->getir($id);
            if (!$fatura) {
                $this->db->rollBack();
                return 0;
            }
            TenantContext::assertKayitAktifDonemde($fatura, 'Fatura bulunamadı.');
            if ($fatura['durum'] !== 'taslak') {
                $this->db->commit();
                return 0;
            }
            $sonuc = $this->db->update('faturalar', ['durum' => 'onaylandi'], ['id' => $id]);
            Audit::log('UPDATE', $this->moduleForBelgeTipi($fatura), $id, ['durum' => 'taslak'], ['durum' => 'onaylandi'], "Fatura onaylandı: " . ($fatura['fatura_no'] ?? ''));
            $this->db->commit();
            return $sonuc;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function onayla(int $id): int
    {
        return $this->db->update('faturalar', ['durum' => 'onaylandi'], ['id' => $id]);
    }

    /** Faturayı siler; hâlâ 'iptal' değilse (yani stoğa/bakiyeye hâlâ etkisi varsa) önce geri alır. */
    public function sil(int $id): int
    {
        $this->db->begin();
        try {
            $fatura = $this->getir($id);
            if (!$fatura) {
                $this->db->rollBack();
                return 0;
            }
            TenantContext::assertKayitAktifDonemde($fatura, 'Fatura bulunamadı.');
            // ÖNCE faturayı sil, SONRA stok/bakiye geri al: reverseStockAndBalance()
            // içindeki recomputeCariBalance() silindi_mi = 0 olan faturaları
            // topluyor. Sıra tersken silinen fatura carinin bakiyesinde kalıcı
            // olarak kalıyordu.
            $sonuc = $this->db->softDelete('faturalar', $id);
            if ($fatura['durum'] !== 'iptal') {
                $this->reverseStockAndBalance($fatura);
                $this->odemeDagiliminiYenile($fatura);
            }
            Audit::log('DELETE', $this->moduleForBelgeTipi($fatura), $id, $fatura, null, "Fatura silindi: " . ($fatura['fatura_no'] ?? ''));
            $this->db->commit();
            return $sonuc;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // ─── Fatura No Üretimi ───────────────────────────────────────────────

    /** company_settings tek istek içinde birden çok kez okunmasın diye küçük önbellek. */
    private ?array $settingsCache = null;

    /** Bilinen tüm belge tiplerinin listesi — seri çakışması kontrolünde kullanılır. */
    private const BELGE_TIPLERI = [
        'satis', 'alis', 'perakende', 'iade_satis', 'iade_alis',
        'proforma', 'siparis', 'irsaliye', 'numune',
    ];

    /**
     * Bir belge tipinin numara serisi ön eki. Satış ve alış ön ekleri şirket
     * ayarlarından gelir (varsayılan SAT/ALI), diğerleri sabittir.
     *
     * DİKKAT: Ön ekin sabit 'SAT' olduğunu varsaymayın — şirket kendi ön ekini
     * tanımlayabilir. Ön eke ihtiyaç duyan her yer bu metottan okumalıdır.
     */
    public function belgeOnEki(string $belgeTipi): string
    {
        if ($this->settingsCache === null) {
            $this->settingsCache = $this->db->selectOne(
                "SELECT * FROM company_settings WHERE company_id = :cid",
                [':cid' => TenantContext::activeCompanyId()]
            ) ?? [];
        }
        return match($belgeTipi) {
            'alis'        => $this->settingsCache['purchase_invoice_prefix'] ?: 'ALI',
            'satis'       => $this->settingsCache['invoice_prefix'] ?: 'SAT',
            'perakende'   => 'PRK',
            'iade_satis'  => 'IDS',
            'iade_alis'   => 'IDA',
            'proforma'    => 'PRO',
            'siparis'     => 'SIP',
            'irsaliye'    => 'IRS',
            'numune'      => 'NUM',
            default       => $this->settingsCache['invoice_prefix'] ?: 'SAT',
        };
    }

    /** Aktif dönemin mali yılı (takvim yılı DEĞİL — dönem 2025 iken 2026'da da 2025 döner). */
    private function aktifMaliYil(): string
    {
        $period = TenantContext::activePeriod();
        return (string)($period['fiscal_year'] ?? date('Y'));
    }

    /**
     * Verilen numara, belirtilen belge tipinin otomatik serisinden mi?
     * (ör. belgeTipi='satis', ön ek 'VAR', mali yıl 2026 → "VAR-2026-000004" → true)
     */
    public function otomatikNumaraMi(string $no, string $belgeTipi): bool
    {
        $onEk = $this->belgeOnEki($belgeTipi);
        return str_starts_with(trim($no), $onEk . '-' . $this->aktifMaliYil() . '-');
    }

    /**
     * Kaydedilecek NİHAİ belge numarasını belirler.
     *
     * Sorun: "Yeni Fatura" formu numarayı her zaman SATIŞ serisinden ön-doldurur.
     * Kullanıcı "İrsaliye/Numune/Proforma Kaydet" derse, o belge satış serisinden
     * bir numara götürür; ardından aynı numara gerçek bir satış faturasına ikinci
     * kez dağıtılır (mükerrer belge no). Bu yüzden numara, istemciden gelen metne
     * bakarak değil, HER ZAMAN belge tipine göre çözülür.
     *
     * @param string $girilen  Formdan gelen fatura_no
     * @param string $otoNo    Form yüklenirken ön-doldurulan numara (fatura_no_oto)
     * @param string $belgeTipi Kaydedilen gerçek belge tipi
     */
    public function belgeNoCozumle(string $girilen, string $otoNo, string $belgeTipi): string
    {
        $girilen = trim($girilen);
        $otoNo   = trim($otoNo);

        if ($girilen === '') {
            return $this->faturaNoUret($belgeTipi);
        }
        // Zaten doğru serideyse dokunma.
        if ($this->otomatikNumaraMi($girilen, $belgeTipi)) {
            return $girilen;
        }
        // Form ön-dolgusu hiç değiştirilmeden gönderilmiş → doğru seriden üret.
        if ($otoNo !== '' && $girilen === $otoNo) {
            return $this->faturaNoUret($belgeTipi);
        }
        // Gizli alan yoksa (eski önbellekli sayfa) yedek kontrol: numara BAŞKA bir
        // belge tipinin otomatik serisine aitse, o seriyi tüketmesine izin verme.
        foreach (self::BELGE_TIPLERI as $tip) {
            if ($tip !== $belgeTipi && $this->otomatikNumaraMi($girilen, $tip)) {
                return $this->faturaNoUret($belgeTipi);
            }
        }
        // Kullanıcı kendi numarasını yazmış — olduğu gibi kabul et.
        return $girilen;
    }

    /**
     * Örn: SAT-2024-000042
     * belge_tipi: satis → SAT, alis → ALI, perakende → PRK, vb.
     */
    public function faturaNoUret(string $belge_tipi = 'satis'): string
    {
        $prefix = $this->belgeOnEki($belge_tipi);
        $yil = $this->aktifMaliYil();

        // Sıradaki numara SERİ (ön ek) bazında bulunur, belge tipine göre DEĞİL:
        // geçmişte başka bir belge tipi bu seriden numara almış olabilir ve o
        // numara ikinci kez dağıtılmamalıdır. Silinmiş kayıtlar da sayılır —
        // silinen bir faturanın numarası yeniden kullanılmaz.
        $row = $this->db->selectOne(
            "SELECT MAX(CAST(SUBSTRING_INDEX(fatura_no, '-', -1) AS UNSIGNED)) AS maks
             FROM faturalar
             WHERE fatura_no LIKE :prefix
               AND company_id = :company_id AND period_id = :period_id",
            [
                ':prefix' => "{$prefix}-{$yil}-%",
                ':company_id' => TenantContext::activeCompanyId(),
                ':period_id' => TenantContext::activePeriodId(),
            ]
        );

        $siradaki = (int)($row['maks'] ?? 0) + 1;
        return sprintf('%s-%s-%06d', $prefix, $yil, $siradaki);
    }

    // ─── İrsaliye → Fatura Dönüştürme ─────────────────────────────────────

    /**
     * Henüz faturalandırılmamış, müşteriye sevk türündeki irsaliyeleri döner
     * ("Yeni Fatura" ekranındaki "İrsaliyeden Doldur" seçimi için). İptal edilmiş
     * ve depolar arası (müşterisiz) irsaliyeler listeye girmez.
     */
    /**
     * @param string $sevkTuru 'musteri' (Satışlar ekranı — müşteriye sevk edilen,
     *   henüz faturalandırılmamış irsaliyeler) veya 'tedarikci' (Alışlar ekranı —
     *   tedarikçiden teslim alınan, henüz faturalandırılmamış irsaliyeler).
     */
    public function faturalandirilmamisIrsaliyeler(?int $cariId = null, int $limit = 100, string $sevkTuru = 'musteri'): array
    {
        $sevkTuru = $sevkTuru === 'tedarikci' ? 'tedarikci' : 'musteri';
        $params = [
            ':company_id' => TenantContext::activeCompanyId(),
            ':period_id' => TenantContext::activePeriodId(),
            ':limit' => $limit,
        ];
        $cariSql = '';
        if ($cariId) {
            $cariSql = ' AND f.cari_id = :cari_id';
            $params[':cari_id'] = $cariId;
        }
        // 'musteri' değerinin yanı sıra NULL da tarihsel olarak "müşteriye sevk"
        // anlamına gelir (sevk_turu kolonu sonradan eklendi — bkz. ensureIrsaliyeSevkColumns).
        $sevkTuruSql = $sevkTuru === 'tedarikci' ? "f.sevk_turu = 'tedarikci'" : "(f.sevk_turu IS NULL OR f.sevk_turu = 'musteri')";
        return $this->db->select(
            "SELECT f.id, f.fatura_no, f.fatura_tarihi, f.cari_id, f.genel_toplam,
                    COALESCE(c.unvan, 'Cari yok') AS cari_unvan
             FROM faturalar f
             LEFT JOIN cariler c ON c.id = f.cari_id
             WHERE f.silindi_mi = 0 AND f.belge_tipi = 'irsaliye'
               AND {$sevkTuruSql}
               AND f.irsaliye_kullanildi = 0 AND f.durum <> 'iptal'
               AND f.company_id = :company_id AND f.period_id = :period_id
               {$cariSql}
             ORDER BY f.fatura_tarihi DESC, f.id DESC
             LIMIT :limit",
            $params
        );
    }

    /** Henüz satışa dönüştürülmemiş teklifleri (proforma) döner ("Yeni Fatura" ekranındaki "Tekliften Doldur" seçimi için). */
    public function faturalandirilmamisTeklifler(?int $cariId = null, int $limit = 100): array
    {
        $params = [
            ':company_id' => TenantContext::activeCompanyId(),
            ':period_id' => TenantContext::activePeriodId(),
            ':limit' => $limit,
        ];
        $cariSql = '';
        if ($cariId) {
            $cariSql = ' AND f.cari_id = :cari_id';
            $params[':cari_id'] = $cariId;
        }
        return $this->db->select(
            "SELECT f.id, f.fatura_no, f.fatura_tarihi, f.cari_id, f.genel_toplam,
                    COALESCE(c.unvan, 'Cari yok') AS cari_unvan
             FROM faturalar f
             LEFT JOIN cariler c ON c.id = f.cari_id
             WHERE f.silindi_mi = 0 AND f.belge_tipi = 'proforma'
               AND f.teklif_kullanildi = 0 AND f.durum <> 'iptal'
               AND f.company_id = :company_id AND f.period_id = :period_id
               {$cariSql}
             ORDER BY f.fatura_tarihi DESC, f.id DESC
             LIMIT :limit",
            $params
        );
    }

    // ─── AJAX Yardımcı ──────────────────────────────────────────────────

    /** Müşteri / cari arama (satış formunda autocomplete için). */
    public function cariAra(string $q, string $tip = 'musteri', int $limit = 20): array
    {
        $like = '%' . $q . '%';

        if ($q === '') {
            // Boş arama: tüm kayıtları getir
            return $this->db->select(
                "SELECT id, unvan, telefon, bakiye, para_birimi
                 FROM cariler
                 WHERE silindi_mi = 0
                   AND company_id = :company_id
                   AND (tip = :tip OR tip = 'her_ikisi')
                 ORDER BY unvan
                 LIMIT :limit",
                [':tip' => $tip, ':limit' => $limit, ':company_id' => TenantContext::activeCompanyId()]
            );
        }

        return $this->db->select(
            "SELECT id, unvan, telefon, bakiye, para_birimi
             FROM cariler
             WHERE silindi_mi = 0
               AND company_id = :company_id
               AND (tip = :tip OR tip = 'her_ikisi')
               AND (unvan LIKE :q1 OR cari_kodu LIKE :q2 OR vergi_no LIKE :q3)
             ORDER BY unvan
             LIMIT :limit",
            [':tip' => $tip, ':q1' => $like, ':q2' => $like, ':q3' => $like, ':limit' => $limit, ':company_id' => TenantContext::activeCompanyId()]
        );
    }

    /**
     * Ürün arama (satış VE alış formlarında autocomplete için — /satis/urunBul
     * uç noktası her iki taraftan da çağrılır).
     *
     * alis_kdv_orani her zaman döndürülür: kdv_orani ürünün SATIŞ KDV oranı,
     * alis_kdv_orani ise ALIŞ KDV oranıdır (bkz. Urun.php). Bu alan eksik
     * olduğunda alış formu kendi kalemine ürünün satış oranını uyguluyordu —
     * ikisi farklı olduğunda (ör. alışta %1, satışta %20) yanlış oran
     * seçiliyordu.
     */
    public function urunAra(string $q, int $limit = 20): array
    {
        $like = '%' . $q . '%';
        return $this->db->select(
            "SELECT id, ad, tip, birim, satis_fiyati, alis_fiyati, kdv_orani, alis_kdv_orani, stok_miktari, para_birimi, koli_ici_adet
             FROM urunler_hizmetler
             WHERE silindi_mi = 0
               AND company_id = :company_id
               AND (ad LIKE :q1 OR stok_kodu LIKE :q2 OR barkod LIKE :q3)
             ORDER BY ad
             LIMIT :limit",
            [':q1' => $like, ':q2' => $like, ':q3' => $like, ':limit' => $limit, ':company_id' => TenantContext::activeCompanyId()]
        );
    }

    /**
     * Verilen ürün id'leri için koli_ici_adet değerlerini toplu getirir.
     * Satış/alış fatura kalemlerinde "Koli" girişini adete çevirmek için
     * sunucu tarafında yetkili kaynak — istemciden gelen değere güvenilmez.
     * @return array<int,float> [urun_id => koli_ici_adet] (0'dan büyük olanlar)
     */
    public function koliIciAdetMap(array $urunIdler): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $urunIdler))));
        if (empty($ids)) {
            return [];
        }
        $params = [':company_id' => TenantContext::activeCompanyId()];
        $placeholders = [];
        foreach ($ids as $i => $id) {
            $key = ":id{$i}";
            $placeholders[] = $key;
            $params[$key] = $id;
        }
        $rows = $this->db->select(
            "SELECT id, koli_ici_adet FROM urunler_hizmetler
             WHERE id IN (" . implode(',', $placeholders) . ") AND company_id = :company_id",
            $params
        );
        $map = [];
        foreach ($rows as $row) {
            $deger = (float)($row['koli_ici_adet'] ?? 0);
            if ($deger > 0) {
                $map[(int)$row['id']] = $deger;
            }
        }
        return $map;
    }

    /**
     * Bir fatura kalemi için girilen miktarı, giriş tipine göre adete çevirir.
     * "koli" ve ürünün geçerli bir koli_ici_adet'i varsa çarpar; aksi halde
     * girileni adet olarak aynen kabul eder (mevcut davranış — geriye dönük uyumlu).
     */
    public static function kalemMiktarCevir(?int $urunId, float $miktarGirilen, string $girisTipi, array $koliMap): float
    {
        if ($girisTipi === 'koli' && $urunId !== null && ($koliMap[$urunId] ?? 0) > 0) {
            return $miktarGirilen * $koliMap[$urunId];
        }
        return $miktarGirilen;
    }

    /** Kalem alanlarının kabul edilebilir sınırları (bkz. kalemNormalize()). */
    private const KALEM_MAX_ORAN = 100.0;

    /**
     * Kullanıcıdan gelen HAM bir fatura kalemini doğrular ve normalize eder.
     *
     * Satış, alış ve perakende akışlarının TAMAMI kalemlerini buradan geçirir —
     * doğrulama kuralı tek yerde durur, akışlar arasında ayrışamaz.
     *
     * Neden kırpma değil de reddetme: %500 iskontoyu sessizce %100'e çekmek,
     * kullanıcının kastetmediği bir faturayı yine de kaydeder. Sınır dışı değer
     * bir veri giriş hatasıdır; düzeltilmesi gereken yer formdur.
     *
     * Tarayıcıdaki `min`/`max` öznitelikleri yalnızca istemci tarafıdır ve
     * geliştirici konsolu/doğrudan HTTP isteğiyle atlanabilir; bu yüzden asıl
     * doğrulama burada, sunucuda yapılır.
     *
     * @param  array $ham     urun_id, urun_adi, miktar, birim_fiyat, kdv_orani,
     *                        iskonto_orani, birim, giris_tipi
     * @param  array $koliMap [urun_id => koli_ici_adet] — "koli" girişini adete çevirmek için
     * @param  float $kur     Döviz faturalarında birim fiyatı TL'ye çevirmek için (varsayılan 1)
     * @return array          Fatura::ekle()/guncelle()'ye verilebilir kalem
     * @throws InvalidArgumentException Geçersiz değerde, kullanıcıya gösterilebilir mesajla
     */
    public static function kalemNormalize(array $ham, array $koliMap = [], float $kur = 1.0): array
    {
        $urunAdi = trim((string)($ham['urun_adi'] ?? ''));
        if ($urunAdi === '') {
            throw new InvalidArgumentException('Ürün/hizmet adı boş olan bir kalem gönderildi.');
        }
        // Hata mesajlarında satırı bulunabilir kılmak için ürün adını kullan.
        $etiket = mb_substr($urunAdi, 0, 60);

        $urunId    = !empty($ham['urun_id']) ? (int)$ham['urun_id'] : null;
        $girisTipi = ($ham['giris_tipi'] ?? 'adet') === 'koli' ? 'koli' : 'adet';

        $miktarGirilen = self::sayiyaCevir($ham['miktar'] ?? null, "«{$etiket}» kaleminde miktar");
        $miktar        = self::kalemMiktarCevir($urunId, $miktarGirilen, $girisTipi, $koliMap);
        if ($miktar <= 0) {
            throw new InvalidArgumentException("«{$etiket}» kaleminde miktar 0'dan büyük olmalıdır.");
        }

        $birimFiyat = self::sayiyaCevir($ham['birim_fiyat'] ?? null, "«{$etiket}» kaleminde birim fiyat");
        if ($birimFiyat < 0) {
            throw new InvalidArgumentException("«{$etiket}» kaleminde birim fiyat negatif olamaz.");
        }

        $kdvOrani = self::sayiyaCevir($ham['kdv_orani'] ?? null, "«{$etiket}» kaleminde KDV oranı", 20.0);
        if ($kdvOrani < 0 || $kdvOrani > self::KALEM_MAX_ORAN) {
            throw new InvalidArgumentException("«{$etiket}» kaleminde KDV oranı 0 ile 100 arasında olmalıdır.");
        }

        $iskontoOrani = self::sayiyaCevir($ham['iskonto_orani'] ?? null, "«{$etiket}» kaleminde iskonto oranı", 0.0);
        if ($iskontoOrani < 0 || $iskontoOrani > self::KALEM_MAX_ORAN) {
            // %100 üstü iskonto matrahı negatife çevirir; bu da negatif KDV ve
            // negatif fatura toplamı üretip cari bakiyeyi ters yönde bozar.
            throw new InvalidArgumentException("«{$etiket}» kaleminde iskonto oranı 0 ile 100 arasında olmalıdır.");
        }

        return [
            'urun_id'       => $urunId,
            'urun_adi'      => $urunAdi,
            'miktar'        => $miktar,
            // Döviz seçiliyse birim fiyat fatura kuruyla TL'ye çevrilir —
            // fatura_kalemleri her zaman TL tutar.
            'birim_fiyat'   => $birimFiyat * $kur,
            'kdv_orani'     => $kdvOrani,
            'iskonto_orani' => $iskontoOrani,
            'birim'         => trim((string)($ham['birim'] ?? 'Adet')) ?: 'Adet',
        ];
    }

    /**
     * Normalize edilmiş kalemlerden fatura toplamlarını hesaplar.
     *
     * Toplamlar HER ZAMAN kalemlerden üretilmelidir; istemciden gelen toplam
     * değerine güvenilmez (aksi halde depodan çıkan mal ile kaydedilen ciro
     * birbirinden kopabilir).
     *
     * @param  array $kalemler kalemNormalize() çıktıları
     * @return array{ara_toplam:float,iskonto_tutari:float,kdv_tutari:float,genel_toplam:float}
     */
    public static function kalemToplamlari(array $kalemler): array
    {
        $araToplam = 0.0; $iskontoTutar = 0.0; $kdvTutar = 0.0;
        foreach ($kalemler as $k) {
            $satir   = (float)$k['miktar'] * (float)$k['birim_fiyat'];
            $iskonto = $satir * ((float)($k['iskonto_orani'] ?? 0) / 100);
            $kdv     = ($satir - $iskonto) * ((float)($k['kdv_orani'] ?? 0) / 100);
            $araToplam    += $satir;
            $iskontoTutar += $iskonto;
            $kdvTutar     += $kdv;
        }
        return [
            'ara_toplam'     => round($araToplam, 2),
            'iskonto_tutari' => round($iskontoTutar, 2),
            'kdv_tutari'     => round($kdvTutar, 2),
            'genel_toplam'   => round($araToplam - $iskontoTutar + $kdvTutar, 2),
        ];
    }

    /**
     * Form/JSON'dan gelen sayısal değeri float'a çevirir. Türkçe ondalık virgülü
     * kabul edilir ("12,5" → 12.5). Boş değer $varsayilan'a düşer; sayı olmayan
     * bir metin ise sessizce 0'a düşmek yerine hata fırlatır.
     */
    private static function sayiyaCevir($deger, string $alanEtiketi, ?float $varsayilan = null): float
    {
        if ($deger === null || $deger === '') {
            if ($varsayilan !== null) {
                return $varsayilan;
            }
            throw new InvalidArgumentException("{$alanEtiketi} boş bırakılamaz.");
        }
        if (is_string($deger)) {
            $deger = str_replace(',', '.', trim($deger));
        }
        if (!is_numeric($deger)) {
            throw new InvalidArgumentException("{$alanEtiketi} geçerli bir sayı değil.");
        }
        $sayi = (float)$deger;
        if (!is_finite($sayi)) {
            throw new InvalidArgumentException("{$alanEtiketi} geçerli bir sayı değil.");
        }
        return $sayi;
    }

    // ─── Private Helpers ────────────────────────────────────────────────

    private function buildWhere(
        string $belge_tipi,
        string $arama,
        string $durum,
        string $donem,
        bool   $iptalleri
    ): array {
        $conds  = ['f.silindi_mi = 0', 'f.belge_tipi = :belge_tipi'];
        $params = [':belge_tipi' => $belge_tipi];
        $conds[] = 'f.company_id = :tenant_company_id';
        $conds[] = 'f.period_id = :tenant_period_id';
        $params[':tenant_company_id'] = TenantContext::activeCompanyId();
        $params[':tenant_period_id'] = TenantContext::activePeriodId();

        if (!$iptalleri) {
            $conds[] = "f.durum <> 'iptal'";
        }
        if ($durum !== '') {
            $conds[]       = 'f.durum = :durum';
            $params[':durum'] = $durum;
        }
        if ($arama !== '') {
            $conds[]       = "(c.unvan LIKE :arama1 OR f.fatura_no LIKE :arama2)";
            $params[':arama1'] = '%' . $arama . '%';
            $params[':arama2'] = '%' . $arama . '%';
        }

        // Dönem filtresi
        switch ($donem) {
            case 'bugun':
                $conds[] = 'f.fatura_tarihi = CURDATE()'; break;
            case 'haftaici':
                $conds[] = 'f.fatura_tarihi >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)'; break;
            case '1ay':
                $conds[] = 'f.fatura_tarihi >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)'; break;
            case 'bu_ay':
                $conds[] = 'MONTH(f.fatura_tarihi) = MONTH(CURDATE()) AND YEAR(f.fatura_tarihi) = YEAR(CURDATE())'; break;
            case 'bu_yil':
                $conds[] = 'YEAR(f.fatura_tarihi) = YEAR(CURDATE())'; break;
            // 'tumu' → filtre yok
        }

        return [implode(' AND ', $conds), $params];
    }

    private function assertCariBelongsToCompany($cariId): void
    {
        if (empty($cariId)) {
            return;
        }
        $row = $this->db->selectOne(
            "SELECT id FROM cariler WHERE id = :id AND company_id = :cid AND silindi_mi = 0",
            [':id' => (int)$cariId, ':cid' => TenantContext::activeCompanyId()]
        );
        if (!$row) {
            throw new RuntimeException('Seçilen cari aktif şirkete ait değil.');
        }
    }

    private function assertProductBelongsToCompany($urunId): void
    {
        if (empty($urunId)) {
            return;
        }
        $row = $this->db->selectOne(
            "SELECT id FROM urunler_hizmetler WHERE id = :id AND company_id = :cid AND silindi_mi = 0",
            [':id' => (int)$urunId, ':cid' => TenantContext::activeCompanyId()]
        );
        if (!$row) {
            throw new RuntimeException('Fatura kalemindeki ürün aktif şirkete ait değil.');
        }
    }
}
