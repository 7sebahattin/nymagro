<?php
/**
 * Model: Urun
 * --------------------------------------------------------
 * urunler_hizmetler tablosu üzerinde CRUD işlemleri.
 * tip: 'urun' | 'hizmet'
 */

class Urun
{
    private Database $db;
    private static bool $fiyatTabloHazir = false;
    private static bool $tipDegerleriOnarildi = false;

    /** Toplu atama için izin verilen sütunlar */
    private array $fillable = [
        'tip', 'stok_kodu', 'barkod', 'ad', 'aciklama', 'birim',
        'satis_fiyati', 'alis_fiyati', 'kdv_orani', 'para_birimi', 'kdv_dahil',
        'alis_para_birimi', 'alis_kdv_orani', 'alis_iskonto',
        'stok_miktari', 'kritik_stok', 'koli_ici_adet', 'kategori', 'marka', 'resim_yolu',
        'company_id', 'eticaret', 'site_urun_id',
        'stok_takibi', 'fatura_basligi', 'gtip',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        // DDL örtük commit yapar — açık transaction içindeyken çalıştırma
        // (bkz. Fatura::__construct() üzerindeki açıklama).
        if (!$this->db->inTransaction()) {
            $this->ensureSyncColumns();
            $this->ensurePerformansIndeksi();
            $this->ensureGecerliTipDegerleri();
        }
    }

    /**
     * Hızlı ürün ekleme (satış/numune/irsaliye ekranındaki "Yeni Ürün" modalı)
     * eskiden tip olarak 'stoklu' yazıyordu. Geçerli değerler yalnızca
     * 'urun'/'hizmet' olduğu için stokTakipliSatirMi() bu kartları stok
     * takibine tabi saymıyor, stokHareketiEkle() de hiçbir belgede (numune,
     * satış, irsaliye, alış) stok hareketi yazmıyordu — belge kaydedilir ama
     * stok DEĞİŞMEZ. kartAlanlariniNormalize() yalnızca YENİ yazmaları
     * düzeltiyordu; eski kartlar bozuk kalmıştı.
     *
     * Tanınmayan her tip 'urun' yapılır (hizmet olanlar zaten 'hizmet').
     * Idempotent: önce ucuz bir varlık kontrolü, gerekirse tek UPDATE.
     * Geçmişte stoksuz kalmış belgelerin stoğu otomatik DÜZELTİLMEZ —
     * hangi miktarın doğru olduğu bilinemez; Depolar > Stok Sayımı ile
     * sayım yapılmalıdır.
     */
    private function ensureGecerliTipDegerleri(): void
    {
        if (self::$tipDegerleriOnarildi) {
            return;
        }
        self::$tipDegerleriOnarildi = true;
        try {
            $var = $this->db->selectOne(
                "SELECT 1 AS n FROM urunler_hizmetler WHERE tip NOT IN ('urun', 'hizmet') LIMIT 1"
            );
            if ($var) {
                $this->db->query("UPDATE urunler_hizmetler SET tip = 'urun' WHERE tip NOT IN ('urun', 'hizmet')");
                self::stokTakipCacheTemizle();
            }
        } catch (\Throwable $e) {
            error_log('[NYMAGRO] urunler_hizmetler.tip değerleri onarılamadı: ' . $e->getMessage());
        }
    }

    /**
     * stok_hareketleri.urun_id hiç index'lenmemişti — ürün detayındaki
     * satış/alış/stok geçmişi ve rapordaki stok hareket sorguları tam tablo
     * taraması yapıyordu. Idempotent: yalnızca eksikse ALTER atar.
     */
    private function ensurePerformansIndeksi(): void
    {
        try {
            $var = $this->db->selectOne(
                "SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stok_hareketleri' AND INDEX_NAME = 'idx_sh_urun'"
            );
            if (!$var) {
                $this->db->query("ALTER TABLE stok_hareketleri ADD INDEX idx_sh_urun (urun_id, company_id, period_id)");
            }
        } catch (\Throwable $e) { /* sessizce geç */ }
    }

    /** Panel ürünü ↔ site_urunler senkronu için gereken kolonlar (idempotent). */
    private function ensureSyncColumns(): void
    {
        // 'aciklama' $fillable'da ve formda her zaman vardı ama bazı kurulumlarda
        // tabloya hiç eklenmemiş — ekleme/güncelleme "Unknown column" ile patlıyordu.
        $this->addColumnIfMissing('urunler_hizmetler', 'aciklama', 'TEXT NULL AFTER birim');
        $this->addColumnIfMissing('urunler_hizmetler', 'para_birimi', "VARCHAR(5) NOT NULL DEFAULT 'TRY' AFTER kdv_orani");
        $this->addColumnIfMissing('urunler_hizmetler', 'eticaret', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER resim_yolu');
        $this->addColumnIfMissing('urunler_hizmetler', 'site_urun_id', 'INT UNSIGNED NULL AFTER eticaret');

        // Fiyatlandırma formunda ("Alış KDV Oranı", "Alış İskontosu" vb.) var
        // olan alanlar hiçbir zaman şemaya eklenmemişti — form değerleri
        // hiçbir yere kaydedilmeden sessizce kayboluyordu.
        $this->addColumnIfMissing('urunler_hizmetler', 'kdv_dahil', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER kdv_orani');
        $this->addColumnIfMissing('urunler_hizmetler', 'alis_para_birimi', "VARCHAR(5) NOT NULL DEFAULT 'TRY' AFTER alis_fiyati");
        $this->addColumnIfMissing('urunler_hizmetler', 'alis_kdv_orani', 'DECIMAL(5,2) NOT NULL DEFAULT 20.00 AFTER alis_para_birimi');
        $this->addColumnIfMissing('urunler_hizmetler', 'alis_iskonto', 'DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER alis_kdv_orani');

        // Koli/adet dönüşümü: bir kolide kaç adet olduğu. NULL/0 = koli modu yok,
        // sadece adet bazlı giriş/çıkış. Stok girişi, satış ve alış faturalarında
        // "Koli" seçilince bu değerle çarpılıp adete çevrilir.
        $this->addColumnIfMissing('urunler_hizmetler', 'koli_ici_adet', 'DECIMAL(18,3) NULL DEFAULT NULL AFTER kritik_stok');

        // Diğer Bilgiler formundaki alanlar: stok takibi biçimi, fatura başlığı ve GTİP kodu.
        $this->addColumnIfMissing('urunler_hizmetler', 'stok_takibi', "VARCHAR(20) NOT NULL DEFAULT 'normal'");
        $this->addColumnIfMissing('urunler_hizmetler', 'fatura_basligi', 'VARCHAR(255) NULL DEFAULT NULL');
        $this->addColumnIfMissing('urunler_hizmetler', 'gtip', 'VARCHAR(20) NULL DEFAULT NULL');
    }

    private function addColumnIfMissing(string $table, string $column, string $definition): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)) {
            throw new InvalidArgumentException('Geçersiz tablo veya kolon adı.');
        }
        $row = $this->db->selectOne("SHOW COLUMNS FROM {$table} LIKE " . $this->db->pdo()->quote($column));
        if (!$row) {
            $this->db->query("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
        }
    }

    /**
     * Ürün listesi sekmelerinin ($_GET['tip']) hangi kayıtları göstereceği.
     *
     * urunler_hizmetler tablosu hem ticari malları (tip='urun') hem de
     * hizmet/masraf kalemlerini (tip='hizmet') tutar.
     *
     * ESKİ (hatalı) davranış:
     *   ''    → hiç filtre yok  → ticari mallar VE hizmetler karışık listeleniyordu
     *   'all' → "tip = 'all'"   → hiçbir kayıt eşleşmiyordu; "Tüm Ürünler"
     *                             sekmesi HER ZAMAN boş dönüyordu.
     * Yani iki sekme de yanlıştı: varsayılan sekme fazlasını, "tümü" sekmesi
     * hiçbir şeyi gösteriyordu.
     *
     * YENİ davranış (kullanıcı talebi): varsayılan sekme yalnızca ticari
     * malları listeler; "Tümü" gerçekten hepsini listeler.
     *
     * @return string|null Filtrelenecek tip; null = filtre yok (hepsi)
     */
    public static function listeTipKosulu(string $tipFlt): ?string
    {
        return match ($tipFlt) {
            'all'    => null,
            'hizmet' => 'hizmet',
            default  => 'urun',
        };
    }

    /** Ürün listesi sekmeleri: $_GET['tip'] değeri => etiket */
    public const LISTE_TIP_SEKMELERI = [
        ''       => 'Ticari Mallar',
        'hizmet' => 'Hizmetler',
        'all'    => 'Tümü',
    ];

    // ─── STOK TAKİBİ: TEK DOĞRULUK KAYNAĞI ────────────────────────────────
    //
    // Bir kalem yalnızca ŞU İKİ koşulu birden sağlıyorsa depoda stoklanır:
    //   1) tip = 'urun'          → hizmet/masraf kalemi değil
    //   2) stok_takibi <> 'yok'  → kullanıcı bu kart için takibi kapatmamış
    //
    // Bu kural sektör standardıdır (Logo, Mikro, Odoo, SAP): hizmetler
    // faturada satılır/alınır ama ambara girmez, sayımda çıkmaz, stok
    // değerlemesine katılmaz.
    //
    // NEDEN TEK YERDE: kural daha önce yalnızca Fatura::assertStokYeterli()
    // içinde vardı; stok HAREKETİ oluşturan yol bu kuralı bilmediği için
    // "ARDİYE HİZMET BEDELİ" gibi hizmet kalemleri alış faturasından depoya
    // 1 adet olarak giriyor ve stok sayımı ekranında listeleniyordu.

    /**
     * Stok takibine tabi kalemler için SQL koşulu.
     * @param string $alias urunler_hizmetler tablosunun sorgudaki takma adı
     */
    public static function stokTakipKosuluSql(string $alias = 'u'): string
    {
        return "{$alias}.tip = 'urun' AND COALESCE({$alias}.stok_takibi, 'normal') <> 'yok'";
    }

    /** Verilen kalem satırı (tip + stok_takibi alanlarıyla) stok takibine tabi mi? */
    public static function stokTakipliSatirMi(?array $urun): bool
    {
        if (!$urun) {
            return false;
        }
        return ($urun['tip'] ?? 'urun') === 'urun'
            && ($urun['stok_takibi'] ?? 'normal') !== 'yok';
    }

    /**
     * İstek başına stok-takibi önbelleği: "urunId:companyId" => bool.
     * Kalemli bir faturada aynı ürün birden çok satırda geçebilir ve
     * stokHareketiEkle() her satır için çağrılır; aynı sorguyu tekrar
     * tekrar çalıştırmamak için.
     */
    private static array $stokTakipCache = [];

    /** Ürün id'sine göre stok takibine tabi mi? (bulunamazsa false — fail-closed) */
    public function stokTakipliMi(int $urunId): bool
    {
        if ($urunId <= 0) {
            return false;
        }
        $anahtar = $urunId . ':' . (int)TenantContext::activeCompanyId();
        if (array_key_exists($anahtar, self::$stokTakipCache)) {
            return self::$stokTakipCache[$anahtar];
        }
        $row = $this->db->selectOne(
            "SELECT tip, stok_takibi FROM urunler_hizmetler
             WHERE id = :id AND company_id = :cid",
            [':id' => $urunId, ':cid' => TenantContext::activeCompanyId()]
        );
        return self::$stokTakipCache[$anahtar] = self::stokTakipliSatirMi($row);
    }

    /**
     * Önbelleği temizler — ürün kaydedildikten/güncellendikten sonra
     * (tip veya stok_takibi değişmiş olabilir) çağrılmalıdır.
     */
    public static function stokTakipCacheTemizle(): void
    {
        self::$stokTakipCache = [];
    }

    /** Kartın tip alanının alabileceği değerler. */
    public const TIPLER = ['urun', 'hizmet'];

    /** stok_takibi alanının alabileceği değerler. */
    public const STOK_TAKIP_MODLARI = ['normal', 'seri', 'lot', 'yok'];

    /**
     * Kart alanlarını tutarlı hale getirir — TÜM yazma yollarının ortak geçidi.
     *
     * NEDEN MODELDE: ürün kartı üç ayrı yerden oluşturulup güncelleniyor
     * (ürün formu, e-Belge aktarımında otomatik kart açma, site vitrini
     * senkronu). Kural sadece formda olsaydı, e-Fatura'dan gelen
     * "ARDİYE HİZMET BEDELİ" gibi kalemler yine stok parametreleriyle
     * kaydedilirdi.
     *
     * Uygulanan kurallar:
     *   1) tip yalnızca 'urun' veya 'hizmet' olabilir; tanınmayan değer
     *      'urun' sayılır (tanınmayan bir tip, stokTakipliSatirMi()
     *      fail-closed davrandığı için ürünü sessizce stok dışına düşürürdü).
     *   2) stok_takibi yalnızca tanımlı modlardan biri olabilir.
     *   3) HİZMET kartında stok parametresi bulunmaz: stok_takibi 'yok',
     *      kritik stok 0. Yeni kayıtta stok miktarı da 0'dır.
     *
     * BİLEREK YAPILMAYAN: mevcut bir ürün hizmete çevrilirken stok_miktari
     * sessizce sıfırlanmaz. Bu, defter kaydı olmadan envanter silmek olurdu.
     * Böyle bir kart Depolar sayfasındaki "hatalı stok" taramasına düşer ve
     * kullanıcı onarımı başlattığında düzeltme hareketiyle sıfırlanır.
     *
     * @param array<string,mixed>      $temiz  fillable'a göre süzülmüş veri
     * @param array<string,mixed>|null $mevcut güncellemede kartın önceki hali
     * @return array<string,mixed>
     */
    private static function kartAlanlariniNormalize(array $temiz, ?array $mevcut = null): array
    {
        if (array_key_exists('tip', $temiz) && !in_array($temiz['tip'], self::TIPLER, true)) {
            $temiz['tip'] = 'urun';
        }
        if (array_key_exists('stok_takibi', $temiz)
            && !in_array($temiz['stok_takibi'], self::STOK_TAKIP_MODLARI, true)) {
            $temiz['stok_takibi'] = 'normal';
        }

        $tip = $temiz['tip'] ?? ($mevcut['tip'] ?? 'urun');
        if ($tip === 'hizmet') {
            $temiz['stok_takibi'] = 'yok';
            $temiz['kritik_stok'] = 0;
            if ($mevcut === null) {
                $temiz['stok_miktari'] = 0;
            }
        }

        return $temiz;
    }

    /**
     * Stok takibine tabi OLMAYAN kalemlerde (hizmet / stok takibi kapalı)
     * hatalı oluşmuş stok kayıtlarını tespit eder.
     *
     * Yalnızca RAPORLAR — hiçbir şey değiştirmez. Onarımdan önce kullanıcıya
     * "ne düzeltilecek" diye göstermek için.
     *
     * NOT: stok_hareketleri geçmiş hareket sayısına BAKILMAZ. Defter
     * append-only'dir; onarım bile deftere düzeltme hareketi yazar. Geçmiş
     * hareket sayısını tetikleyici saymak, bir kez onarılmış kalemin
     * sonsuza dek "hatalı" görünmesine yol açardı (onarım hiçbir zaman
     * kalıcı sonuç vermeyen bu durum, tam olarak yaşanan hataydı — banner
     * onarımdan sonra bile kaybolmuyordu). Tek gerçek sinyal: kalemin ŞU AN
     * canlı bir stok bakiyesi olması (kart toplamı veya depo kırılımı).
     *
     * @return array<int,array{id:int,ad:string,tip:string,stok_takibi:string,stok_miktari:float,depo_satiri:int}>
     */
    public function stokTakipDisiHataliKayitlar(): array
    {
        $cid = TenantContext::activeCompanyId();
        return $this->db->select(
            "SELECT u.id, u.ad, u.tip, COALESCE(u.stok_takibi,'normal') AS stok_takibi,
                    COALESCE(u.stok_miktari, 0) AS stok_miktari,
                    (SELECT COUNT(*) FROM urun_stok_depo d
                      WHERE d.urun_id = u.id AND d.company_id = :cid2) AS depo_satiri
             FROM urunler_hizmetler u
             WHERE u.company_id = :cid AND u.silindi_mi = 0
               AND NOT (" . self::stokTakipKosuluSql('u') . ")
             HAVING stok_miktari <> 0 OR depo_satiri > 0
             ORDER BY u.ad",
            [':cid' => $cid, ':cid2' => $cid]
        );
    }

    /**
     * Hatalı stok kayıtlarını onarır (hizmet/stok takibi kapalı kalemler için).
     *
     * YÖNTEM — sektör standardı: stok_hareketleri bir DEFTERDİR (append-only),
     * geçmiş hareket SİLİNMEZ. Bunun yerine bakiyeyi sıfırlayan bir DÜZELTME
     * HAREKETİ yazılır; böylece "ne oldu, ne zaman düzeltildi" izi korunur.
     * Ardından depo kırılımı ve toplam stok sıfırlanır.
     *
     * Idempotenttir: ikinci çalıştırmada düzeltilecek kayıt kalmaz.
     *
     * @return array{onarilan:int, detay:array<int,string>}
     */
    public function stokTakipDisiKayitlariOnar(): array
    {
        $hatalilar = $this->stokTakipDisiHataliKayitlar();
        if (!$hatalilar) {
            return ['onarilan' => 0, 'detay' => []];
        }

        // Aşağıdaki ham UPDATE'ler Database::update()'in dönem kilidinden geçmez.
        TenantContext::assertWritablePeriod('stok_hareketleri');
        $cid = TenantContext::activeCompanyId();
        $detay = [];

        $this->db->begin();
        try {
            foreach ($hatalilar as $u) {
                $urunId = (int)$u['id'];

                // 1) Depo kırılımındaki her satır için düzeltme hareketi yaz.
                //    (Hareket doğrudan yazılır: stokHareketiEkle() artık bu
                //     kalemler için bilinçli olarak hiçbir şey yapmaz.)
                $depoSatirlari = $this->db->select(
                    "SELECT depo_id, miktar FROM urun_stok_depo
                     WHERE urun_id = :uid AND company_id = :cid AND miktar <> 0",
                    [':uid' => $urunId, ':cid' => $cid]
                );
                foreach ($depoSatirlari as $ds) {
                    $miktar = (float)$ds['miktar'];
                    $this->db->insert('stok_hareketleri', [
                        'urun_id'      => $urunId,
                        'depo_id'      => (int)$ds['depo_id'],
                        'islem_tipi'   => $miktar > 0 ? 'cikis' : 'giris',
                        'hareket_tipi' => $miktar > 0 ? 'cikis' : 'giris',
                        'miktar'       => abs($miktar),
                        'aciklama'     => 'Düzeltme: hizmet/stok takibi kapalı kalem depoda stok tutamaz',
                        'company_id'   => $cid,
                        'period_id'    => TenantContext::activePeriodId(),
                    ]);
                }

                // 2) Depo kırılımını temizle
                $this->db->query(
                    "DELETE FROM urun_stok_depo WHERE urun_id = :uid AND company_id = :cid",
                    [':uid' => $urunId, ':cid' => $cid]
                );

                // 3) Toplam stok miktarını sıfırla
                $this->db->query(
                    "UPDATE urunler_hizmetler SET stok_miktari = 0
                     WHERE id = :uid AND company_id = :cid",
                    [':uid' => $urunId, ':cid' => $cid]
                );

                $detay[] = sprintf(
                    '%s (%s) — %s adet stok sıfırlandı, %d depo satırı temizlendi',
                    (string)$u['ad'],
                    $u['tip'] === 'hizmet' ? 'hizmet' : 'stok takibi kapalı',
                    rtrim(rtrim(number_format((float)$u['stok_miktari'], 3, ',', '.'), '0'), ','),
                    (int)$u['depo_satiri']
                );

                Audit::log('UPDATE', 'URUN', $urunId,
                    ['stok_miktari' => $u['stok_miktari']],
                    ['stok_miktari' => 0],
                    'Stok onarımı: hizmet/stok takibi kapalı kalemin depo stoğu sıfırlandı.');
            }

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return ['onarilan' => count($hatalilar), 'detay' => $detay];
    }

    /**
     * Sayfalanmış ürün listesi.
     * $tip: '' = ticari mallar, 'hizmet' = hizmetler, 'all' = hepsi
     * (bkz. listeTipKosulu)
     */
    public function listele(
        string $arama   = '',
        string $tip     = '',
        string $kategori= '',
        string $marka   = '',
        int    $limit   = 50,
        int    $offset  = 0
    ): array {
        [$where, $params] = $this->buildWhere($arama, $tip, $kategori, $marka);

        $sql = "SELECT * FROM urunler_hizmetler
                WHERE {$where}
                ORDER BY olusturulma_tarihi DESC
                LIMIT :limit OFFSET :offset";

        $params[':limit']  = $limit;
        $params[':offset'] = $offset;

        return $this->db->select($sql, $params);
    }

    /** Toplam kayıt sayısı (filtreyle birlikte). */
    public function say(
        string $arama   = '',
        string $tip     = '',
        string $kategori= '',
        string $marka   = ''
    ): int {
        [$where, $params] = $this->buildWhere($arama, $tip, $kategori, $marka);
        $row = $this->db->selectOne(
            "SELECT COUNT(*) AS n FROM urunler_hizmetler WHERE {$where}",
            $params
        );
        return (int)($row['n'] ?? 0);
    }

    /** Liste ekranı KPI kartları için filtrelenmiş özet istatistikler. */
    public function listeOzeti(
        string $arama    = '',
        string $tip      = '',
        string $kategori = '',
        string $marka    = ''
    ): array {
        [$where, $params] = $this->buildWhere($arama, $tip, $kategori, $marka);
        $row = $this->db->selectOne(
            "SELECT
                COUNT(*) AS toplam_kayit,
                COALESCE(SUM(CASE WHEN tip = 'urun' AND COALESCE(stok_takibi, 'normal') <> 'yok' THEN stok_miktari ELSE 0 END), 0) AS toplam_stok,
                COALESCE(SUM(CASE WHEN eticaret = 1 THEN 1 ELSE 0 END), 0) AS sitede_sayisi,
                COALESCE(SUM(CASE WHEN satis_fiyati IS NULL OR satis_fiyati <= 0 THEN 1 ELSE 0 END), 0) AS fiyat_eksik
             FROM urunler_hizmetler
             WHERE {$where}",
            $params
        );
        return [
            'toplam_kayit'  => (int)($row['toplam_kayit'] ?? 0),
            'toplam_stok'   => (float)($row['toplam_stok'] ?? 0),
            'sitede_sayisi' => (int)($row['sitede_sayisi'] ?? 0),
            'fiyat_eksik'   => (int)($row['fiyat_eksik'] ?? 0),
        ];
    }

    /** Tekil kayıt getir. */
    public function getir(int $id): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM urunler_hizmetler WHERE id = :id AND silindi_mi = 0 AND company_id = :cid",
            [':id' => $id, ':cid' => TenantContext::activeCompanyId()]
        );
    }

    /** Yeni kayıt ekle. */
    public function ekle(array $veri): int
    {
        $temiz = array_intersect_key($veri, array_flip($this->fillable));
        $temiz = self::kartAlanlariniNormalize($temiz);
        $id = $this->db->insert('urunler_hizmetler', $temiz);
        self::stokTakipCacheTemizle();   // tip/stok_takibi yeni belirlendi
        Audit::log('CREATE', 'URUN', $id, null, $temiz, 'Ürün/hizmet eklendi: ' . ($temiz['ad'] ?? ''));
        return $id;
    }

    /** Kayıt güncelle. */
    public function guncelle(int $id, array $veri): int
    {
        $temiz = array_intersect_key($veri, array_flip($this->fillable));
        $before = $this->getir($id);
        $temiz = self::kartAlanlariniNormalize($temiz, $before);
        $result = $this->db->update('urunler_hizmetler', $temiz, ['id' => $id]);
        self::stokTakipCacheTemizle();   // tip/stok_takibi değişmiş olabilir
        Audit::log('UPDATE', 'URUN', $id, $before, $temiz, 'Ürün/hizmet güncellendi: ' . ($before['ad'] ?? $temiz['ad'] ?? ''));

        // Ürün düzenleme ekranından alış/satış fiyatı değiştiyse geçmişe de işle
        if ($before && !$this->db->inTransaction()) {
            try {
                $paraBirimi = (string)($temiz['para_birimi'] ?? $before['para_birimi'] ?? 'TRY');
                $degisimler = [
                    'alis'  => ['alan' => 'alis_fiyati',  'aciklama' => 'Ürün düzenleme ekranından güncellendi'],
                    'satis' => ['alan' => 'satis_fiyati', 'aciklama' => 'Ürün düzenleme ekranından güncellendi'],
                ];
                foreach ($degisimler as $tip => $bilgi) {
                    $alan = $bilgi['alan'];
                    if (!array_key_exists($alan, $temiz)) {
                        continue;
                    }
                    $eski = (float)($before[$alan] ?? 0);
                    $yeni = (float)$temiz[$alan];
                    if (abs($yeni - $eski) > 0.00005) {
                        $this->fiyatGecmisiTabloHazirla();
                        $this->fiyatGecmisiKayitEkle($id, $tip, $eski, $yeni, $paraBirimi, date('Y-m-d'), $bilgi['aciklama']);
                    }
                }
            } catch (\Throwable $e) {
                // Fiyat geçmişi yazılamasa bile ürün güncellemesi bozulmasın
            }
        }

        return $result;
    }

    /**
     * Bir ürün/hizmete ait aktif belge (fatura/irsaliye/teklif) kalemi ve
     * stok hareketi sayılarını şirket genelinde (tüm dönemler) döndürür.
     *
     * @return array{fatura_kalemi:int, stok_hareketi:int}
     */
    public function hareketSayilari(int $id): array
    {
        $cid = TenantContext::activeCompanyId();
        $faturaKalemi = 0;
        $stokHareketi = 0;

        if (TenantContext::tableExists('fatura_kalemleri') && TenantContext::tableExists('faturalar')) {
            $row = $this->db->selectOne(
                "SELECT COUNT(*) AS n
                 FROM fatura_kalemleri fk
                 JOIN faturalar f ON f.id = fk.fatura_id
                 WHERE fk.urun_id = :id AND f.silindi_mi = 0 AND f.company_id = :cid",
                [':id' => $id, ':cid' => $cid]
            );
            $faturaKalemi = (int)($row['n'] ?? 0);
        }

        if (TenantContext::tableExists('stok_hareketleri')) {
            $row = $this->db->selectOne(
                "SELECT COUNT(*) AS n
                 FROM stok_hareketleri
                 WHERE urun_id = :id AND company_id = :cid",
                [':id' => $id, ':cid' => $cid]
            );
            $stokHareketi = (int)($row['n'] ?? 0);
        }

        return [
            'fatura_kalemi' => $faturaKalemi,
            'stok_hareketi' => $stokHareketi,
        ];
    }

    /**
     * Liste ekranı için toplu hareket sayıları (N+1 sorgu olmadan).
     *
     * @param array<int,int|string> $ids
     * @return array<int,array{fatura_kalemi:int, stok_hareketi:int}>
     */
    public function hareketliUrunSayilari(array $ids): array
    {
        $temizIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $v): bool => $v > 0)));
        if (empty($temizIds)) {
            return [];
        }

        $cid = TenantContext::activeCompanyId();
        $sonuc = [];
        foreach ($temizIds as $uid) {
            $sonuc[$uid] = ['fatura_kalemi' => 0, 'stok_hareketi' => 0];
        }

        $placeholders = [];
        $baseParams = [':cid' => $cid];
        foreach ($temizIds as $i => $uid) {
            $ph = ':u' . $i;
            $placeholders[] = $ph;
            $baseParams[$ph] = $uid;
        }
        $inList = implode(',', $placeholders);

        if (TenantContext::tableExists('fatura_kalemleri') && TenantContext::tableExists('faturalar')) {
            $rows = $this->db->select(
                "SELECT fk.urun_id, COUNT(*) AS n
                 FROM fatura_kalemleri fk
                 JOIN faturalar f ON f.id = fk.fatura_id
                 WHERE fk.urun_id IN ({$inList}) AND f.silindi_mi = 0 AND f.company_id = :cid
                 GROUP BY fk.urun_id",
                $baseParams
            );
            foreach ($rows as $r) {
                $uid = (int)($r['urun_id'] ?? 0);
                if (isset($sonuc[$uid])) {
                    $sonuc[$uid]['fatura_kalemi'] = (int)($r['n'] ?? 0);
                }
            }
        }

        if (TenantContext::tableExists('stok_hareketleri')) {
            $rows = $this->db->select(
                "SELECT urun_id, COUNT(*) AS n
                 FROM stok_hareketleri
                 WHERE urun_id IN ({$inList}) AND company_id = :cid
                 GROUP BY urun_id",
                $baseParams
            );
            foreach ($rows as $r) {
                $uid = (int)($r['urun_id'] ?? 0);
                if (isset($sonuc[$uid])) {
                    $sonuc[$uid]['stok_hareketi'] = (int)($r['n'] ?? 0);
                }
            }
        }

        return $sonuc;
    }

    /**
     * Soft-delete.
     * Muhasebe ve stok geçmişini korumak için:
     *  1) Stok bakiyesi sıfırdan farklı olan ürün silinemez.
     *  2) Herhangi bir aktif fatura/belge kalemi veya stok hareketi bulunan
     *     ürün/hizmet (stoğu sonradan sıfırlanmış olsa bile) silinemez.
     */
    public function sil(int $id): int
    {
        $urun = $this->getir($id);
        // stokHareketiEkle() sıfır tabanı zorlamıyor (negatif stoğa
        // düşebilir) — bu yüzden yalnızca >0 değil, herhangi bir sıfırdan
        // farklı (pozitif veya negatif) miktar engellenmeli.
        if ($urun && abs((float)($urun['stok_miktari'] ?? 0)) > 0.0001) {
            throw new RuntimeException('Stokta miktarı olan ürün silinemez. Önce stoğu sıfırlayın.');
        }
        // Genel toplam sıfır görünse bile depo bazlı satırlarda sıfırdan
        // farklı miktar kalmış olabilir — onu da kontrol et.
        $depoStok = $this->db->selectOne(
            "SELECT SUM(ABS(miktar)) AS toplam FROM urun_stok_depo WHERE urun_id = :id AND company_id = :cid",
            [':id' => $id, ':cid' => TenantContext::activeCompanyId()]
        );
        if ($depoStok && abs((float)($depoStok['toplam'] ?? 0)) > 0.0001) {
            throw new RuntimeException('Stokta miktarı olan ürün silinemez. Önce stoğu sıfırlayın.');
        }

        // Hareket kontrolü: geçmiş fatura/irsaliye/teklif veya stok hareketi
        // bulunan bir ürün/hizmet muhasebe bütünlüğü için silinemez.
        $hareket = $this->hareketSayilari($id);
        if ($hareket['fatura_kalemi'] > 0 || $hareket['stok_hareketi'] > 0) {
            $parcalar = [];
            if ($hareket['fatura_kalemi'] > 0) {
                $parcalar[] = $hareket['fatura_kalemi'] . ' fatura/belge kalemi';
            }
            if ($hareket['stok_hareketi'] > 0) {
                $parcalar[] = $hareket['stok_hareketi'] . ' stok hareketi';
            }
            throw new RuntimeException(
                'Bu ürün/hizmete ait hareket bulunduğu için silinemez (' . implode(', ', $parcalar) . ').'
            );
        }

        $result = $this->db->softDelete('urunler_hizmetler', $id);
        Audit::log('DELETE', 'URUN', $id, $urun, null, 'Ürün/hizmet silindi: ' . ($urun['ad'] ?? ''));
        return $result;
    }

    /** Stok kodu/barkod benzersiz mi? */
    public function kodMevcutMu(string $alan, string $deger, int $haricId = 0): bool
    {
        $alan = in_array($alan, ['stok_kodu', 'barkod']) ? $alan : 'stok_kodu';
        $row = $this->db->selectOne(
            "SELECT id FROM urunler_hizmetler
             WHERE `{$alan}` = :deger AND silindi_mi = 0 AND id <> :haric AND company_id = :cid",
            [':deger' => $deger, ':haric' => $haricId, ':cid' => TenantContext::activeCompanyId()]
        );
        return $row !== null;
    }

    /** Mevcut kategorileri listele (distinct). */
    public function kategoriler(): array
    {
        return $this->db->select(
            "SELECT DISTINCT kategori FROM urunler_hizmetler
             WHERE silindi_mi = 0 AND company_id = :cid AND kategori IS NOT NULL AND kategori <> ''
             ORDER BY kategori"
            , [':cid' => TenantContext::activeCompanyId()]
        );
    }

    /** Mevcut markaları listele (distinct). */
    public function markalar(): array
    {
        return $this->db->select(
            "SELECT DISTINCT marka FROM urunler_hizmetler
             WHERE silindi_mi = 0 AND company_id = :cid AND marka IS NOT NULL AND marka <> ''
             ORDER BY marka"
            , [':cid' => TenantContext::activeCompanyId()]
        );
    }

    /** "Ürün Kopyala" arama kutusu için hızlı arama (ad veya stok kodu). */
    public function aramaKopya(string $q): array
    {
        return $this->db->select(
            "SELECT id, ad, stok_kodu, marka FROM urunler_hizmetler
             WHERE (ad LIKE :q OR stok_kodu LIKE :q) AND silindi_mi = 0 AND company_id = :cid
             ORDER BY ad ASC LIMIT 10",
            [':q' => "%{$q}%", ':cid' => TenantContext::activeCompanyId()]
        );
    }

    // ─── SİTE VİTRİNİ SENKRONU ────────────────────────────────────────────

    private const SITE_KATEGORI_ETIKETLERI = [
        'micro'        => 'Şelatlı Mikro Element',
        'macro'        => 'Makro Besin',
        'biostimulant' => 'Biyostimülant',
    ];

    /**
     * Site Yönetimi'nde eklenen/güncellenen bir ürünü panele yansıtır.
     * $siteUrun zaten panele bağlıysa (panel_urun_id) o satırı günceller,
     * değilse "vitrin şirketi" altında yeni bir ürün oluşturur. Fiyat/stok
     * gibi yalnız-panel alanlarına dokunmaz — sadece ad/açıklama/görsel/
     * kategori senkronlanır.
     */
    public function syncFromSiteUrun(array $siteUrun, int $storefrontCompanyId): int
    {
        $veri = [
            'ad'         => trim((string)($siteUrun['ad_tr'] ?? '')),
            'aciklama'   => trim((string)($siteUrun['aciklama_tr'] ?? '')) ?: null,
            'resim_yolu' => trim((string)($siteUrun['gorsel'] ?? '')) ?: null,
            'kategori'   => self::SITE_KATEGORI_ETIKETLERI[$siteUrun['kategori'] ?? 'micro']
                ?? self::SITE_KATEGORI_ETIKETLERI['micro'],
            'site_urun_id' => (int)($siteUrun['id'] ?? 0),
        ];
        if ($veri['ad'] === '') {
            return 0;
        }

        $mevcutId = (int)($siteUrun['panel_urun_id'] ?? 0);
        if ($mevcutId > 0) {
            $satirVarMi = $this->db->selectOne(
                "SELECT id FROM urunler_hizmetler WHERE id = :id AND company_id = :cid AND silindi_mi = 0",
                [':id' => $mevcutId, ':cid' => $storefrontCompanyId]
            );
            if ($satirVarMi) {
                $this->db->update(
                    'urunler_hizmetler',
                    array_intersect_key($veri, array_flip($this->fillable)),
                    ['id' => $mevcutId, 'company_id' => $storefrontCompanyId]
                );
                return $mevcutId;
            }
        }

        $veri['tip']          = 'urun';
        $veri['birim']        = 'Adet';
        $veri['satis_fiyati'] = 0;
        $veri['alis_fiyati']  = 0;
        $veri['stok_miktari'] = 0;
        $veri['kritik_stok']  = 0;
        $veri['kdv_orani']    = 20;
        $veri['para_birimi']  = 'TRY';
        $veri['eticaret']     = 1;
        $veri['company_id']   = $storefrontCompanyId;

        return $this->ekle($veri);
    }

    // ─── STOK VE GEÇMİŞ İŞLEMLERİ ───────────────────────────────────────

    /**
     * Manuel stok hareketi ekle ve stok miktarını güncelle.
     *
     * @return bool true: hareket yazıldı YA DA ürün stok takipsiz olduğu için
     *              bilerek atlandı (aşağıdaki kapı). Yazma hatası artık false
     *              ile DEĞİL, istisna ile bildirilir.
     * @throws Throwable stok hareketi yazılamazsa — kendi (iç) işlemi geri
     *              alındıktan sonra istisna YENİDEN fırlatılır. Eskiden hata
     *              yutulup false dönülüyordu; çağıranlar (Fatura::ekle/guncelle,
     *              reverseStockAndBalance) dönüşü kontrol etmediği için fatura
     *              kısmi yazılıyor ve "kaydedildi" deniyordu (bkz. Database::begin()).
     */
    public function stokHareketiEkle(int $urunId, float $miktar, string $islemTipi, string $aciklama = '', ?int $depoId = null): bool
    {
        // ── STOK TAKİBİ KAPISI (tüm stok yollarının ortak geçidi) ──────────
        // Hizmet ve "stok takibi yok" kalemleri ambara girmez. Bu kontrol
        // BİLEREK burada, tek bir yerde yapılır: fatura, stok sayımı, ürün
        // düzenleme farkı, açılış stoğu ve e-Fatura aktarımı dahil stok
        // yazan YEDİ ayrı çağrının hepsi bu metottan geçer. Tek tek çağrı
        // yerlerine kontrol eklemek, ileride eklenecek yeni bir çağrıda
        // yine unutulmasına yol açardı (bu hatanın kök nedeni tam olarak
        // buydu: kural yalnızca Fatura::assertStokYeterli() içinde vardı).
        //
        // İstisna DEĞİL, sessiz atlama döner: bir alış faturasında hizmet
        // kalemi bulunması tamamen normaldir; fatura kaydı bozulmamalı,
        // yalnızca o satır için stok hareketi yazılmamalıdır.
        if (!$this->stokTakipliMi($urunId)) {
            return true;
        }

        // begin() try DIŞINDA: begin() başarısız olursa catch'teki rollBack()
        // açılmamış bir seviyeyi (dıştaki işlemi) kapatmasın.
        $this->db->begin();
        try {
            // Hareketi kaydet
            $this->db->insert('stok_hareketleri', [
                'urun_id'    => $urunId,
                'depo_id'    => $depoId,
                'islem_tipi' => $islemTipi,
                'hareket_tipi' => $islemTipi,
                'miktar'     => $miktar,
                'aciklama'   => $aciklama,
                'company_id'  => TenantContext::activeCompanyId(),
                'period_id'   => TenantContext::activePeriodId(),
            ]);

            // Depo bazlı stok güncelle
            // NOT: işaret PHP tarafında uygulanır (ilgili depo için ilk hareket
            // olduğunda INSERT dalı çalışır — SQL'de "{$op}" sadece UPDATE dalına
            // uygulanırsa ilk çıkışlar yanlışlıkla pozitif kaydedilir).
            if ($depoId) {
                $isaretliMiktar = $islemTipi === 'giris' ? $miktar : -$miktar;
                $sqlDepo = "INSERT INTO urun_stok_depo (urun_id, depo_id, miktar, company_id)
                            VALUES (:uid, :did, :miktar, :company_id)
                            ON DUPLICATE KEY UPDATE miktar = miktar + VALUES(miktar)";
                $this->db->query($sqlDepo, [
                    ':uid'    => $urunId,
                    ':did'    => $depoId,
                    ':miktar' => $isaretliMiktar,
                    ':company_id' => TenantContext::activeCompanyId(),
                ]);
            }

            // Genel Stok miktarını güncelle (Toplam)
            $operator = $islemTipi === 'giris' ? '+' : '-';
            $sqlTotal = "UPDATE urunler_hizmetler SET stok_miktari = stok_miktari {$operator} :miktar WHERE id = :id AND company_id = :company_id";
            $this->db->query($sqlTotal, [':miktar' => $miktar, ':id' => $urunId, ':company_id' => TenantContext::activeCompanyId()]);

            $this->db->commit();
        } catch (Throwable $e) {
            // Yalnızca bu metodun kendi işini geri al (iç seviyede savepoint)
            // ve hatayı YUTMA: dıştaki işlem (örn. fatura) bunu görüp tamamen
            // geri almalı; kullanıcıya "başarılı" denmemeli.
            $this->db->rollBack();
            throw $e;
        }

        // Audit commit'ten SONRA ve try DIŞINDA: burada oluşacak bir hata,
        // commit edilmiş bu seviye yerine dıştaki işlemi geri almasın.
        Audit::log('UPDATE', 'URUN', $urunId, null,
            ['islem_tipi' => $islemTipi, 'miktar' => $miktar, 'depo_id' => $depoId],
            "Stok hareketi: {$aciklama}");
        return true;
    }

    /** Önceki Satışlar (faturalar tablosundan) */
    public function satisGecmisi(int $urunId): array
    {
        $sql = "SELECT f.fatura_no, f.fatura_tarihi, f.belge_tipi, c.unvan as cari_unvan, 
                       fk.miktar, fk.birim_fiyat, fk.toplam
                FROM fatura_kalemleri fk
                JOIN faturalar f ON fk.fatura_id = f.id
                LEFT JOIN cariler c ON f.cari_id = c.id
                WHERE fk.urun_id = :urun_id 
                  AND f.belge_tipi IN ('satis', 'perakende') 
                  AND f.silindi_mi = 0 AND fk.silindi_mi = 0
                  AND f.company_id = :company_id AND f.period_id = :period_id
                ORDER BY f.fatura_tarihi DESC, f.olusturulma_tarihi DESC
                LIMIT 50";
        return $this->db->select($sql, [':urun_id' => $urunId, ':company_id' => TenantContext::activeCompanyId(), ':period_id' => TenantContext::activePeriodId()]);
    }

    /** Önceki Alışlar (faturalar tablosundan) */
    public function alisGecmisi(int $urunId): array
    {
        $sql = "SELECT f.fatura_no, f.fatura_tarihi, f.belge_tipi, c.unvan as cari_unvan, 
                       fk.miktar, fk.birim_fiyat, fk.toplam
                FROM fatura_kalemleri fk
                JOIN faturalar f ON fk.fatura_id = f.id
                LEFT JOIN cariler c ON f.cari_id = c.id
                WHERE fk.urun_id = :urun_id 
                  AND f.belge_tipi = 'alis' 
                  AND f.silindi_mi = 0 AND fk.silindi_mi = 0
                  AND f.company_id = :company_id AND f.period_id = :period_id
                ORDER BY f.fatura_tarihi DESC, f.olusturulma_tarihi DESC
                LIMIT 50";
        return $this->db->select($sql, [':urun_id' => $urunId, ':company_id' => TenantContext::activeCompanyId(), ':period_id' => TenantContext::activePeriodId()]);
    }

    /** Manuel Stok Hareketleri */
    public function stokHareketleri(int $urunId): array
    {
        $sql = "SELECT sh.*, d.ad as depo_adi 
                FROM stok_hareketleri sh
                LEFT JOIN depolar d ON sh.depo_id = d.id
                WHERE sh.urun_id = :urun_id 
                  AND sh.company_id = :company_id AND sh.period_id = :period_id
                ORDER BY sh.olusturulma_tarihi DESC 
                LIMIT 100";
        return $this->db->select($sql, [':urun_id' => $urunId, ':company_id' => TenantContext::activeCompanyId(), ':period_id' => TenantContext::activePeriodId()]);
    }

    /**
     * Stok ekstresi — ürünün TÜM stok hareketleri, tarihe göre artan.
     *
     * NOT: Burada faturalar tablosu ayrıca birleştirilmez. Fatura::ekle() ve
     * iptal/silme akışları da stokHareketiEkle() çağırdığı için fatura
     * kaynaklı giriş/çıkışlar zaten stok_hareketleri içinde duruyor
     * (aciklama = "Alış Faturası #..." / "Satış Faturası #..."). Faturaları
     * ayrıca UNION etmek her faturayı iki kez sayardı; bu tablo tek
     * doğruluk kaynağıdır.
     */
    public function ekstreHareketleri(int $urunId, string $bas = '', string $bit = ''): array
    {
        $sql = "SELECT sh.id, sh.olusturulma_tarihi, sh.islem_tipi, sh.miktar,
                       sh.aciklama, d.ad AS depo_adi
                FROM stok_hareketleri sh
                LEFT JOIN depolar d ON sh.depo_id = d.id
                WHERE sh.urun_id = :urun_id
                  AND sh.company_id = :company_id AND sh.period_id = :period_id";
        $params = [
            ':urun_id'    => $urunId,
            ':company_id' => TenantContext::activeCompanyId(),
            ':period_id'  => TenantContext::activePeriodId(),
        ];
        if ($bas !== '') {
            $sql .= " AND sh.olusturulma_tarihi >= :bas";
            $params[':bas'] = $bas . ' 00:00:00';
        }
        if ($bit !== '') {
            $sql .= " AND sh.olusturulma_tarihi <= :bit";
            $params[':bit'] = $bit . ' 23:59:59';
        }
        $sql .= " ORDER BY sh.olusturulma_tarihi ASC, sh.id ASC";

        return $this->db->select($sql, $params);
    }

    /**
     * Ekstrede tarih filtresi varsa, başlangıç tarihinden önceki net stok
     * (devir bakiyesi). Filtre yoksa 0 döner.
     */
    public function ekstreDevirBakiyesi(int $urunId, string $bas = ''): float
    {
        if ($bas === '') {
            return 0.0;
        }

        $sql = "SELECT COALESCE(SUM(CASE WHEN islem_tipi = 'giris' THEN miktar ELSE 0 END), 0)
                     - COALESCE(SUM(CASE WHEN islem_tipi <> 'giris' THEN miktar ELSE 0 END), 0) AS devir
                FROM stok_hareketleri
                WHERE urun_id = :urun_id
                  AND company_id = :company_id AND period_id = :period_id
                  AND olusturulma_tarihi < :bas";

        $rows = $this->db->select($sql, [
            ':urun_id'    => $urunId,
            ':company_id' => TenantContext::activeCompanyId(),
            ':period_id'  => TenantContext::activePeriodId(),
            ':bas'        => $bas . ' 00:00:00',
        ]);

        return (float)($rows[0]['devir'] ?? 0);
    }

    /** Ürünün depolara göre stok dağılımını getirir */
    public function depoStoklariniGetir(int $urunId): array
    {
        $sql = "SELECT d.ad as depo_adi, usd.miktar 
                FROM urun_stok_depo usd
                JOIN depolar d ON usd.depo_id = d.id
                WHERE usd.urun_id = :urun_id AND d.silindi_mi = 0 AND usd.company_id = :company_id
                ORDER BY d.ad ASC";
        return $this->db->select($sql, [':urun_id' => $urunId, ':company_id' => TenantContext::activeCompanyId()]);
    }

    /**
     * urun_fiyat_gecmisi tablosunu idempotent olarak hazırlar.
     * Açık transaction içindeyken DDL örtük commit yapacağı için atlanır.
     */
    public function fiyatGecmisiTabloHazirla(): void
    {
        if (self::$fiyatTabloHazir || $this->db->inTransaction()) {
            return;
        }
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS urun_fiyat_gecmisi (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                company_id INT UNSIGNED NOT NULL DEFAULT 1,
                urun_id INT UNSIGNED NOT NULL,
                fiyat_tipi VARCHAR(16) NOT NULL,
                eski_fiyat DECIMAL(15,4) NULL DEFAULT NULL,
                yeni_fiyat DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
                para_birimi VARCHAR(10) NOT NULL DEFAULT 'TRY',
                gecerlilik_tarihi DATE NOT NULL,
                aciklama VARCHAR(255) NULL DEFAULT NULL,
                olusturan_id INT UNSIGNED NULL DEFAULT NULL,
                olusturan_ad VARCHAR(120) NULL DEFAULT NULL,
                olusturulma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ufg_company_urun_tip_tarih (company_id, urun_id, fiyat_tipi, gecerlilik_tarihi, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        self::$fiyatTabloHazir = true;
    }

    /**
     * Bir ürüne ait fiyat değişiklik geçmişini (en yeni geçerlilik tarihinden
     * eskiye) döndürür. $fiyatTipi 'alis' veya 'satis' verilirse filtrelenir.
     */
    public function fiyatGecmisiGetir(int $urunId, ?string $fiyatTipi = null): array
    {
        $this->fiyatGecmisiTabloHazirla();
        $params = [
            ':urun_id'    => $urunId,
            ':company_id' => TenantContext::activeCompanyId(),
        ];
        $where = "urun_id = :urun_id AND company_id = :company_id";
        if ($fiyatTipi === 'alis' || $fiyatTipi === 'satis') {
            $where .= " AND fiyat_tipi = :tip";
            $params[':tip'] = $fiyatTipi;
        }
        return $this->db->select(
            "SELECT id, fiyat_tipi, eski_fiyat, yeni_fiyat, para_birimi,
                    gecerlilik_tarihi, aciklama, olusturan_ad, olusturulma_tarihi
             FROM urun_fiyat_gecmisi
             WHERE {$where}
             ORDER BY gecerlilik_tarihi DESC, id DESC
             LIMIT 100",
            $params
        );
    }

    /**
     * İleri tarihli olarak planlanıp geçerlilik tarihi bugüne ulaşmış bir fiyat
     * varsa ürünün güncel alis_fiyati / satis_fiyati alanını otomatik eşitler.
     * Kapalı dönemlerde sessizce atlanır (okuma ekranını bozmaz).
     */
    public function planliFiyatlariSenkronla(int $urunId): void
    {
        if (TenantContext::isCurrentPeriodClosed()) {
            return;
        }
        $this->fiyatGecmisiTabloHazirla();
        $urun = $this->getir($urunId);
        if (!$urun) {
            return;
        }

        $bugun = date('Y-m-d');
        $cid   = TenantContext::activeCompanyId();
        $guncelle = [];

        foreach (['alis' => 'alis_fiyati', 'satis' => 'satis_fiyati'] as $tip => $alan) {
            $aktif = $this->db->selectOne(
                "SELECT yeni_fiyat FROM urun_fiyat_gecmisi
                 WHERE urun_id = :urun_id AND company_id = :company_id
                   AND fiyat_tipi = :tip AND gecerlilik_tarihi <= :bugun
                 ORDER BY gecerlilik_tarihi DESC, id DESC
                 LIMIT 1",
                [
                    ':urun_id'    => $urunId,
                    ':company_id' => $cid,
                    ':tip'        => $tip,
                    ':bugun'      => $bugun,
                ]
            );
            if ($aktif !== null) {
                $hedef = (float)$aktif['yeni_fiyat'];
                if (abs($hedef - (float)($urun[$alan] ?? 0)) > 0.00005) {
                    $guncelle[$alan] = $hedef;
                }
            }
        }

        if (!empty($guncelle)) {
            $this->db->update('urunler_hizmetler', $guncelle, ['id' => $urunId]);
        }
    }

    /**
     * Ürün detayındaki Alış/Satış Fiyatı kartından yeni fiyat ve geçerlilik
     * tarihi kaydeder.
     *
     * - Geçerlilik tarihi bugün veya daha eski ise, geçerli en güncel fiyata
     *   göre urunler_hizmetler.alis_fiyati / satis_fiyati hemen güncellenir.
     * - Geçerlilik tarihi ilerideki bir tarih ise kayıt planlı fiyat olarak
     *   saklanır ve o tarih geldiğinde otomatik devreye girer.
     *
     * @return array{ileri_tarihli:bool, aktif_fiyat:float, kaydedilen_fiyat:float, gecerlilik_tarihi:string}
     */
    public function fiyatGuncelleVeKaydet(
        int $urunId,
        string $fiyatTipi,
        float $yeniFiyat,
        string $gecerlilikTarihi,
        string $aciklama = ''
    ): array {
        if (!in_array($fiyatTipi, ['alis', 'satis'], true)) {
            throw new RuntimeException('Geçersiz fiyat tipi.');
        }
        if ($yeniFiyat < 0) {
            throw new RuntimeException('Fiyat sıfırdan küçük olamaz.');
        }
        $gecerlilikTarihi = trim($gecerlilikTarihi);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $gecerlilikTarihi)) {
            $gecerlilikTarihi = date('Y-m-d');
        } else {
            [$y, $m, $d] = array_map('intval', explode('-', $gecerlilikTarihi));
            if (!checkdate($m, $d, $y)) {
                throw new RuntimeException('Geçerli bir başlangıç tarihi seçiniz.');
            }
        }

        $urun = $this->getir($urunId);
        if (!$urun) {
            throw new RuntimeException('Ürün bulunamadı.');
        }

        $this->fiyatGecmisiTabloHazirla();

        $alan        = $fiyatTipi === 'alis' ? 'alis_fiyati' : 'satis_fiyati';
        $mevcutFiyat = (float)($urun[$alan] ?? 0);
        $paraBirimi  = (string)($urun['para_birimi'] ?? 'TRY');
        $bugun       = date('Y-m-d');
        $ileriTarih  = $gecerlilikTarihi > $bugun;

        $this->fiyatGecmisiKayitEkle(
            $urunId,
            $fiyatTipi,
            $mevcutFiyat,
            $yeniFiyat,
            $paraBirimi,
            $gecerlilikTarihi,
            $aciklama
        );

        $aktifFiyat = $mevcutFiyat;
        if (!$ileriTarih) {
            $enGuncel = $this->db->selectOne(
                "SELECT yeni_fiyat FROM urun_fiyat_gecmisi
                 WHERE urun_id = :urun_id AND company_id = :company_id
                   AND fiyat_tipi = :tip AND gecerlilik_tarihi <= :bugun
                 ORDER BY gecerlilik_tarihi DESC, id DESC
                 LIMIT 1",
                [
                    ':urun_id'    => $urunId,
                    ':company_id' => TenantContext::activeCompanyId(),
                    ':tip'        => $fiyatTipi,
                    ':bugun'      => $bugun,
                ]
            );
            $aktifFiyat = $enGuncel !== null ? (float)$enGuncel['yeni_fiyat'] : $yeniFiyat;
            $this->db->update('urunler_hizmetler', [$alan => $aktifFiyat], ['id' => $urunId]);
        }

        $etiket = $fiyatTipi === 'alis' ? 'Alış fiyatı' : 'Satış fiyatı';
        Audit::log(
            'UPDATE',
            'URUN',
            $urunId,
            [$alan => $mevcutFiyat],
            [$alan => $yeniFiyat, 'gecerlilik_tarihi' => $gecerlilikTarihi],
            "{$etiket} kaydedildi ({$gecerlilikTarihi}): " . ($urun['ad'] ?? '')
        );

        return [
            'ileri_tarihli'     => $ileriTarih,
            'aktif_fiyat'       => $aktifFiyat,
            'kaydedilen_fiyat'  => $yeniFiyat,
            'gecerlilik_tarihi' => $gecerlilikTarihi,
        ];
    }

    private function fiyatGecmisiKayitEkle(
        int $urunId,
        string $fiyatTipi,
        ?float $eskiFiyat,
        float $yeniFiyat,
        string $paraBirimi,
        string $gecerlilikTarihi,
        string $aciklama = ''
    ): int {
        $userId = (class_exists('AuthGuard') && AuthGuard::isLoggedIn()) ? AuthGuard::userId() : null;
        $userAd = (class_exists('AuthGuard') && AuthGuard::isLoggedIn()) ? AuthGuard::userName() : null;
        return $this->db->insert('urun_fiyat_gecmisi', [
            'urun_id'           => $urunId,
            'fiyat_tipi'        => $fiyatTipi,
            'eski_fiyat'        => $eskiFiyat,
            'yeni_fiyat'        => round($yeniFiyat, 4),
            'para_birimi'       => $paraBirimi !== '' ? $paraBirimi : 'TRY',
            'gecerlilik_tarihi' => $gecerlilikTarihi,
            'aciklama'          => mb_substr(trim($aciklama), 0, 255) ?: null,
            'olusturan_id'      => $userId,
            'olusturan_ad'      => $userAd ? mb_substr((string)$userAd, 0, 120) : null,
        ]);
    }

    // ─── Private Helpers ──────────────────────────────────────────────────

    private function buildWhere(
        string $arama,
        string $tip,
        string $kategori,
        string $marka
    ): array {
        $conds  = ['silindi_mi = 0'];
        $params = [':company_id' => TenantContext::activeCompanyId()];
        $conds[] = 'company_id = :company_id';

        if ($arama !== '') {
            $conds[]        = "(ad LIKE :arama OR stok_kodu LIKE :arama OR barkod LIKE :arama)";
            $params[':arama'] = '%' . $arama . '%';
        }
        // Sekme değeri ('' | 'hizmet' | 'all') → gerçek tip koşulu.
        // 'all' dışındaki her değer bir tip'e sabitlenir; böylece tanınmayan
        // bir sekme değeri sessizce "filtresiz" davranmaz.
        $tipKosulu = self::listeTipKosulu($tip);
        if ($tipKosulu !== null) {
            $conds[]      = "tip = :tip";
            $params[':tip'] = $tipKosulu;
        }
        if ($kategori !== '') {
            $conds[]          = "kategori = :kategori";
            $params[':kategori'] = $kategori;
        }
        if ($marka !== '') {
            $conds[]        = "marka = :marka";
            $params[':marka'] = $marka;
        }

        return [implode(' AND ', $conds), $params];
    }
}
