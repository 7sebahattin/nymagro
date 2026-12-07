<?php
/**
 * Entegrasyon testi: muhasebe bütünlüğü ve dönem kilidi (2. hata raporu).
 * --------------------------------------------------------------------------
 * Gerçek MariaDB/MySQL üzerinde, uygulamanın GERÇEK model/çekirdek
 * sınıflarıyla (taklit yok) raporun her bulgusunu tetikler ve sonucu
 * veritabanından okuyarak doğrular.
 *
 * Çalıştırma:
 *   NYM_TEST_DB=nym_test NYM_TEST_DB_USER=nym NYM_TEST_DB_PASS=nym \
 *     php tests/integration/muhasebe_butunluk_test.php
 *
 * Ortam değişkenleri:
 *   NYM_TEST_DB       veritabanı adı (yoksa test SKIPPED, çıkış 0). Boş ya da
 *                     uygulamanın kurulu olduğu bir TEST veritabanı olabilir;
 *                     test kendi şirketini/dönemlerini açar, başka veriye
 *                     dokunmaz. CANLI veritabanında ÇALIŞTIRMAYIN.
 *   NYM_TEST_DB_HOST  varsayılan 127.0.0.1
 *   NYM_TEST_DB_USER  varsayılan root
 *   NYM_TEST_DB_PASS  varsayılan boş
 *
 * Çıkış kodu: 0 = PASSED/SKIPPED, 1 = FAILED.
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
define('DB_USER', getenv('NYM_TEST_DB_USER') ?: 'root');
define('DB_PASS', getenv('NYM_TEST_DB_PASS') !== false ? (string)getenv('NYM_TEST_DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');
define('APP_NAME', 'Nymagro');
define('APP_ENV', 'development');
define('BASE_URL', '');
define('ROOT_PATH', $kok);
define('APP_PATH', $kok . '/app');
define('CONTROLLERS_PATH', APP_PATH . '/controllers');
define('MODELS_PATH', APP_PATH . '/models');
define('VIEWS_PATH', APP_PATH . '/views');
define('CORE_PATH', APP_PATH . '/core');

foreach (['HataMesaji', 'Tutar', 'Database', 'Schema', 'TenantContext', 'AuthGuard', 'Rbac', 'Audit'] as $sinif) {
    require_once CORE_PATH . '/' . $sinif . '.php';
}
foreach (['Cari', 'Fatura', 'Masraf', 'KasaHesap', 'Nakit', 'Personel', 'NakitModul', 'Depo', 'Urun', 'Company', 'Fihrist'] as $model) {
    require_once MODELS_PATH . '/' . $model . '.php';
}

$_SESSION = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/test';

/** @var array<int,array{ad:string,ok:bool,detay:string}> */
$sonuclar = [];
function kontrol(string $ad, bool $gecti, string $detay = ''): void
{
    global $sonuclar;
    $sonuclar[] = ['ad' => $ad, 'ok' => $gecti, 'detay' => $detay];
}

/** $fn bir istisna fırlatmalı; fırlatırsa mesajını döner, fırlatmazsa null. */
function hataBekle(callable $fn): ?string
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e->getMessage();
    }
    return null;
}

function tek(string $sql, array $p = []): mixed
{
    $row = Database::getInstance()->selectOne($sql, $p);
    return $row === null ? null : reset($row);
}

function bakiye(int $kasaId): float
{
    return round((float)tek('SELECT guncel_bakiye FROM kasa_banka WHERE id = :id', [':id' => $kasaId]), 2);
}

function cariBakiye(int $cariId): float
{
    return round((float)tek('SELECT bakiye FROM cariler WHERE id = :id', [':id' => $cariId]), 2);
}

function senaryo(string $ad, callable $fn): void
{
    $db = Database::getInstance();
    try {
        $fn();
    } catch (Throwable $e) {
        kontrol($ad . ': beklenmeyen istisna', false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
    }
    while ($db->inTransaction()) {
        $db->rollBack();
    }
}

// ── Kurulum: şema + yönetici + kendi test şirketimiz ve iki dönemi ───────
Schema::bootstrap();
AuthGuard::bootstrap();
Rbac::bootstrap();
TenantContext::bootstrap();

$db = Database::getInstance();
$kullaniciId = (int)tek('SELECT id FROM users ORDER BY id LIMIT 1');
$_SESSION['user_id'] = $kullaniciId;

$ek = substr(bin2hex(random_bytes(4)), 0, 6);
$sirketId = $db->insert('companies', [
    'company_name' => 'Bütünlük Testi ' . $ek,
    'short_name'   => 'BT' . $ek,
    'status'       => 'active',
]);
$sirket2Id = $db->insert('companies', [
    'company_name' => 'Yabancı Şirket ' . $ek,
    'short_name'   => 'YS' . $ek,
    'status'       => 'active',
]);
$donem2025 = $db->insert('accounting_periods', [
    'company_id' => $sirketId, 'period_name' => '2025', 'fiscal_year' => 2025,
    'start_date' => '2025-01-01', 'end_date' => '2025-12-31', 'status' => 'open', 'is_active' => 0,
]);
$donem2026 = $db->insert('accounting_periods', [
    'company_id' => $sirketId, 'period_name' => '2026', 'fiscal_year' => 2026,
    'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open', 'is_active' => 1,
]);
$donemYabanci = $db->insert('accounting_periods', [
    'company_id' => $sirket2Id, 'period_name' => '2026', 'fiscal_year' => 2026,
    'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open', 'is_active' => 1,
]);

function donemSec(int $sirket, int $donem): void
{
    $_SESSION['active_company_id'] = $sirket;
    $_SESSION['active_period_id'] = $donem;
}

// Modeller kurucularında tablo/kolon kontrolü yapar — transaction dışında kurulur.
donemSec($sirketId, $donem2026);
$cariM   = new Cari();
$faturaM = new Fatura();
$masrafM = new Masraf();
$kasaM   = new KasaHesap();
$nakitM  = new Nakit();
$persM   = new Personel();
$nmM     = new NakitModul();
$depoM   = new Depo();
$urunM   = new Urun();
$sirketM = new Company();
$fihM    = new Fihrist();

$fno = 0;
function fatura(Fatura $m, int $cariId, float $tutar, string $tarih, array $ek = []): int
{
    global $fno, $ek_;
    $fno++;
    $veri = array_merge([
        'belge_tipi'    => 'satis',
        'fatura_no'     => 'BT-' . $GLOBALS['ek'] . '-' . $fno,
        'cari_id'       => $cariId,
        'fatura_tarihi' => $tarih,
        'ara_toplam'    => $tutar,
        'kdv_tutari'    => 0,
        'genel_toplam'  => $tutar,
        'odenen_tutar'  => 0,
        'kalan_tutar'   => $tutar,
        'durum'         => 'onaylandi',
    ], $ek);
    $kalemler = $ek['_kalemler'] ?? [['urun_adi' => 'Hizmet', 'miktar' => 1, 'birim_fiyat' => $tutar, 'kdv_orani' => 0]];
    unset($veri['_kalemler']);
    $depo = (int)($ek['_depo'] ?? 0);
    unset($veri['_depo']);
    return $m->ekle($veri, $kalemler, $depo);
}

$kasaA = $kasaM->ekle(['hesap_adi' => 'Kasa A ' . $ek, 'tip' => 'kasa']);
$kasaB = $kasaM->ekle(['hesap_adi' => 'Banka B ' . $ek, 'tip' => 'banka']);
$katId = $masrafM->kategoriEkle(['ad' => 'Genel ' . $ek]);

// ═════════════════════════════════════════════════════════════════════
// K1 — Fatura::sil() cari bakiyesini kalıcı bozmamalı + FIFO yeniden dağıtım
// ═════════════════════════════════════════════════════════════════════
senaryo('K1', function () use ($cariM, $faturaM, $nakitM, $kasaA) {
    $cari = $cariM->ekle(['unvan' => 'K1 Müşteri', 'tip' => 'musteri']);
    $fA = fatura($faturaM, $cari, 1000, '2026-01-10');
    $fB = fatura($faturaM, $cari, 500, '2026-02-10');
    kontrol('K1: iki fatura sonrası bakiye 1500', cariBakiye($cari) === 1500.0, (string)cariBakiye($cari));

    $nakitM->hareketEkle(['kasa_id' => $kasaA, 'cari_id' => $cari, 'islem_tipi' => 'giris', 'tutar' => 1000, 'odeme_yontemi' => 'Nakit']);
    kontrol('K1: 1000 tahsilat FIFO ile A faturasını kapattı',
        (float)tek('SELECT kalan_tutar FROM faturalar WHERE id = :id', [':id' => $fA]) == 0.0
        && (float)tek('SELECT kalan_tutar FROM faturalar WHERE id = :id', [':id' => $fB]) == 500.0);

    $faturaM->sil($fA);
    kontrol('K1: A silindikten sonra cari bakiyesi -500 (silinen fatura toplamda YOK)',
        cariBakiye($cari) === -500.0, 'bakiye=' . cariBakiye($cari));
    kontrol('K1: silinen faturaya uygulanmış ödeme kayıtları temizlendi',
        (int)tek('SELECT COUNT(*) FROM fatura_odeme_uygulamalari WHERE fatura_id = :id', [':id' => $fA]) === 0);
    kontrol('K1: tahsilat kalan açık faturaya (B) yeniden dağıtıldı → B kapandı',
        (float)tek('SELECT kalan_tutar FROM faturalar WHERE id = :id', [':id' => $fB]) == 0.0,
        'B kalan=' . tek('SELECT kalan_tutar FROM faturalar WHERE id = :id', [':id' => $fB]));

    // İptal akışı da aynı sonucu vermeli
    $cari2 = $cariM->ekle(['unvan' => 'K1 Müşteri 2', 'tip' => 'musteri']);
    $f2 = fatura($faturaM, $cari2, 400, '2026-03-01');
    $faturaM->iptalEt($f2);
    $faturaM->sil($f2);
    kontrol('K1: iptal + sil sonrası bakiye 0', cariBakiye($cari2) === 0.0, (string)cariBakiye($cari2));
});

// ═════════════════════════════════════════════════════════════════════
// Y2 — Fatura::guncelle() cari değişince eski cari bakiyesi düzelmeli
// ═════════════════════════════════════════════════════════════════════
senaryo('Y2', function () use ($cariM, $faturaM) {
    $x = $cariM->ekle(['unvan' => 'Y2 Eski Cari', 'tip' => 'musteri']);
    $y = $cariM->ekle(['unvan' => 'Y2 Yeni Cari', 'tip' => 'musteri']);
    $f = fatura($faturaM, $x, 300, '2026-04-01');
    $mevcut = $faturaM->getir($f);
    $faturaM->guncelle($f, [
        'belge_tipi' => 'satis', 'fatura_no' => $mevcut['fatura_no'], 'cari_id' => $y,
        'fatura_tarihi' => '2026-04-01', 'ara_toplam' => 300, 'kdv_tutari' => 0,
        'genel_toplam' => 300, 'odenen_tutar' => 0, 'kalan_tutar' => 300, 'durum' => 'onaylandi',
    ], [['urun_adi' => 'Hizmet', 'miktar' => 1, 'birim_fiyat' => 300, 'kdv_orani' => 0]]);
    kontrol('Y2: eski carinin bakiyesi 0 (fatura artık onda değil)', cariBakiye($x) === 0.0, (string)cariBakiye($x));
    kontrol('Y2: yeni carinin bakiyesi 300', cariBakiye($y) === 300.0, (string)cariBakiye($y));
});

// ═════════════════════════════════════════════════════════════════════
// K2 / K3 — Masraf çifte KDV ve binlik ayraç
// ═════════════════════════════════════════════════════════════════════
senaryo('K2', function () use ($masrafM, $kasaA, $katId) {
    $once = bakiye($kasaA);
    $id = $masrafM->ekle([
        'kategori_id' => $katId, 'kasa_id' => $kasaA, 'tutar' => 120, 'kdv_orani' => 20,
        'odeme_durumu' => 'odendi', 'islem_tarihi' => '2026-05-01', 'odeme_tarihi' => '2026-05-01',
        'aciklama' => 'K2 test',
    ]);
    kontrol('K2: %20 KDV dahil 120 TL masrafta kdv_tutari 20',
        (float)tek('SELECT kdv_tutari FROM masraflar WHERE id = :id', [':id' => $id]) == 20.0);
    kontrol('K2: kasadan 120 düşüldü (eskiden 140)', round($once - bakiye($kasaA), 2) === 120.0,
        'düşülen=' . round($once - bakiye($kasaA), 2));
    $hareket = (float)tek("SELECT tutar FROM kasa_hareketleri WHERE aciklama LIKE :p AND silindi_mi = 0", [':p' => '%[masraf#' . $id . ']%']);
    kontrol('K2: kasa hareketi tutarı 120', $hareket == 120.0, (string)$hareket);
    $masrafM->sil($id);
    kontrol('K2: silinince kasa eski bakiyeye döndü', bakiye($kasaA) === $once);
});

senaryo('K3', function () {
    kontrol('K3: "1.250,50" → 1250.50', Tutar::coz('1.250,50') === 1250.5);
    kontrol('K3: "1250.50" → 1250.50', Tutar::coz('1250.50') === 1250.5);
    kontrol('K3: "1250,50" → 1250.50', Tutar::coz('1250,50') === 1250.5);
    kontrol('K3: "12.345.678" → 12345678', Tutar::coz('12.345.678') === 12345678.0);
    $view = (string)file_get_contents(VIEWS_PATH . '/masraflar/ekle.php');
    kontrol('K3: düzenleme formu tutarı binlik ayraçsız basıyor', str_contains($view, "number_format((float)\$val('tutar'), 2, ',', '')"));
});

// ═════════════════════════════════════════════════════════════════════
// Y4 — Ödenmiş masraf güncellemede kasa senkronu
// ═════════════════════════════════════════════════════════════════════
senaryo('Y4', function () use ($masrafM, $kasaA, $kasaB, $katId) {
    $a0 = bakiye($kasaA);
    $b0 = bakiye($kasaB);
    $temel = ['kategori_id' => $katId, 'kdv_orani' => 0, 'islem_tarihi' => '2026-05-02', 'odeme_tarihi' => '2026-05-02', 'aciklama' => 'Y4'];
    $id = $masrafM->ekle($temel + ['kasa_id' => $kasaA, 'tutar' => 100, 'odeme_durumu' => 'odendi']);
    kontrol('Y4: ilk ödeme A hesabından 100', round($a0 - bakiye($kasaA), 2) === 100.0);

    $masrafM->guncelle($id, $temel + ['kasa_id' => $kasaA, 'tutar' => 250, 'odeme_durumu' => 'odendi']);
    kontrol('Y4: tutar 250 yapılınca A hesabından toplam 250 düşülü', round($a0 - bakiye($kasaA), 2) === 250.0,
        'düşülen=' . round($a0 - bakiye($kasaA), 2));

    $masrafM->guncelle($id, $temel + ['kasa_id' => $kasaB, 'tutar' => 250, 'odeme_durumu' => 'odendi']);
    kontrol('Y4: hesap B yapılınca A iade edildi', bakiye($kasaA) === $a0, 'A=' . bakiye($kasaA) . ' beklenen ' . $a0);
    kontrol('Y4: hesap B yapılınca B\'den 250 düşüldü (bir kez)', round($b0 - bakiye($kasaB), 2) === 250.0);

    $masrafM->guncelle($id, $temel + ['kasa_id' => $kasaB, 'tutar' => 250, 'odeme_durumu' => 'bekliyor']);
    kontrol('Y4: "bekliyor"a dönünce B iade edildi', bakiye($kasaB) === $b0);
    kontrol('Y4: masrafa bağlı aktif kasa hareketi kalmadı',
        (int)tek("SELECT COUNT(*) FROM kasa_hareketleri WHERE aciklama LIKE :p AND silindi_mi = 0", [':p' => '%[masraf#' . $id . ']%']) === 0);
    $masrafM->sil($id);
});

// ═════════════════════════════════════════════════════════════════════
// Y3 — Ödenmiş personel hareketi silinince kasa iadesi
// ═════════════════════════════════════════════════════════════════════
senaryo('Y3', function () use ($persM, $kasaA) {
    $pid = $persM->ekle(['ad_soyad' => 'Y3 Çalışan', 'ad' => 'Y3', 'soyad' => 'Çalışan']);
    $a0 = bakiye($kasaA);
    $hid = $persM->hareketEkle(['personel_id' => $pid, 'tip' => 'maas', 'tutar' => 500, 'tarih' => '2026-05-03', 'odeme_durumu' => 'odendi', 'kasa_id' => $kasaA]);
    kontrol('Y3: maaş ödemesi kasadan 500 düştü', round($a0 - bakiye($kasaA), 2) === 500.0);
    $persM->hareketSil($hid);
    kontrol('Y3: hareket silinince kasa bakiyesi geri geldi', bakiye($kasaA) === $a0, 'A=' . bakiye($kasaA));
    kontrol('Y3: bağlı kasa hareketi silindi',
        (int)tek("SELECT COUNT(*) FROM kasa_hareketleri kh JOIN personel_hareketleri ph ON kh.aciklama LIKE CONCAT('%[masraf#', ph.masraf_id, ']%') WHERE ph.id = :id AND kh.silindi_mi = 0", [':id' => $hid]) === 0);
});

// ═════════════════════════════════════════════════════════════════════
// Y5 — Virmanın bir tarafı silinince iki taraf da geri alınmalı
// ═════════════════════════════════════════════════════════════════════
senaryo('Y5', function () use ($kasaM, $kasaA, $kasaB) {
    $a0 = bakiye($kasaA);
    $b0 = bakiye($kasaB);
    $aciklama = 'Y5 virman ' . $GLOBALS['ek'];
    $kasaM->transfer($kasaA, $kasaB, 100, $aciklama, '2026-05-04 10:00:00');
    $giris = (int)tek("SELECT id FROM kasa_hareketleri WHERE hareket_tipi = 'virman_giris' AND kasa_id = :b AND silindi_mi = 0 ORDER BY id DESC LIMIT 1", [':b' => $kasaB]);
    $kasaM->hareketGuncelle($giris, ['tutar' => 150]);
    kontrol('Y5: virman düzenlenince iki taraf da 150', round($a0 - bakiye($kasaA), 2) === 150.0 && round(bakiye($kasaB) - $b0, 2) === 150.0,
        'A fark=' . round($a0 - bakiye($kasaA), 2) . ' B fark=' . round(bakiye($kasaB) - $b0, 2));
    $kasaM->hareketSil($giris);
    kontrol('Y5: giriş tarafı silinince A bakiyesi de geri geldi', bakiye($kasaA) === $a0, 'A=' . bakiye($kasaA) . ' beklenen ' . $a0);
    kontrol('Y5: B bakiyesi geri geldi', bakiye($kasaB) === $b0);
    kontrol('Y5: iki virman satırı da silindi',
        (int)tek("SELECT COUNT(*) FROM kasa_hareketleri WHERE aciklama = :a AND silindi_mi = 0", [':a' => $aciklama]) === 0);
});

// ═════════════════════════════════════════════════════════════════════
// Y1 / P2-3 — Varsayılan depo ve stoklu depo silme
// ═════════════════════════════════════════════════════════════════════
senaryo('Y1', function () use ($cariM, $faturaM, $urunM, $depoM, $sirket2Id, $donemYabanci, $db, $ek) {
    // Yabancı şirkette bir depo var; yeni açılan Y1 şirketinde HİÇ depo yok
    // (ana test şirketinde önceki senaryoların faturaları zaten Ana Depo açtı).
    donemSec($sirket2Id, $donemYabanci);
    $yabanciDepo = $depoM->ekle(['ad' => 'Yabancı Depo']);
    $sirket3 = $db->insert('companies', ['company_name' => 'Y1 Şirketi ' . $ek, 'short_name' => 'Y1' . $ek, 'status' => 'active']);
    $donem3 = $db->insert('accounting_periods', [
        'company_id' => $sirket3, 'period_name' => '2026', 'fiscal_year' => 2026,
        'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open', 'is_active' => 1,
    ]);
    donemSec($sirket3, $donem3);
    kontrol('Y1: test şirketinde başlangıçta depo yok', $depoM->ilkDepoId() === null);

    $urun = $urunM->ekle(['ad' => 'Y1 Ürün', 'tip' => 'urun', 'birim' => 'Adet', 'alis_fiyati' => 0, 'satis_fiyati' => 10, 'stok_takibi' => 1]);
    $cari = $cariM->ekle(['unvan' => 'Y1 Tedarikçi', 'tip' => 'tedarikci']);
    $f = fatura($faturaM, $cari, 50, '2026-05-05', [
        'belge_tipi' => 'alis',
        '_kalemler'  => [['urun_id' => $urun, 'urun_adi' => 'Y1 Ürün', 'miktar' => 5, 'birim_fiyat' => 10, 'kdv_orani' => 0]],
    ]);
    $anaDepo = $depoM->ilkDepoId();
    kontrol('Y1: depo seçilmeden kesilen fatura şirkete "Ana Depo" açtı', $anaDepo !== null);
    kontrol('Y1: fatura bu şirketin deposuna bağlandı', (int)tek('SELECT depo_id FROM faturalar WHERE id = :id', [':id' => $f]) === $anaDepo);
    kontrol('Y1: stok satırı bu şirketin deposunda (id=1 ya da yabancı depoda değil)',
        (int)tek('SELECT COUNT(*) FROM urun_stok_depo WHERE urun_id = :u AND depo_id = :d', [':u' => $urun, ':d' => $anaDepo]) === 1
        && (int)tek('SELECT COUNT(*) FROM urun_stok_depo WHERE urun_id = :u AND depo_id <> :d', [':u' => $urun, ':d' => $anaDepo]) === 0);

    $hata = hataBekle(fn() => fatura($faturaM, $cari, 10, '2026-05-05', [
        'belge_tipi' => 'alis', '_depo' => $yabanciDepo,
        '_kalemler'  => [['urun_id' => $urun, 'urun_adi' => 'Y1 Ürün', 'miktar' => 1, 'birim_fiyat' => 10, 'kdv_orani' => 0]],
    ]));
    kontrol('Y1: başka şirketin deposu seçilerek fatura kesilemiyor', $hata !== null, (string)$hata);

    // P2-3: alış fiyatı 0 olan stoklu ikinci depo silinemez
    $depo2 = $depoM->ekle(['ad' => 'Y1 İkinci Depo']);
    $urunM->stokHareketiEkle($urun, 3, 'giris', 'test', $depo2);
    $hata = hataBekle(fn() => $depoM->sil($depo2));
    kontrol('P2-3: değeri 0 TL ama stoklu depo silinemiyor', $hata !== null, (string)$hata);
    $hata = hataBekle(fn() => $depoM->sil($anaDepo));
    kontrol('Y1: şirketin ana deposu silinemiyor', $hata !== null);
    donemSec($GLOBALS['sirketId'], $GLOBALS['donem2026']);
});

// ═════════════════════════════════════════════════════════════════════
// P2-5 — Yabancı kasa/cari ile hareket eklenemez
// ═════════════════════════════════════════════════════════════════════
senaryo('P2-5', function () use ($nakitM, $kasaM, $kasaA, $sirketId, $sirket2Id, $donem2026, $donemYabanci) {
    donemSec($sirket2Id, $donemYabanci);
    $yabanciKasa = $kasaM->ekle(['hesap_adi' => 'Yabancı Kasa', 'tip' => 'kasa']);
    donemSec($sirketId, $donem2026);
    $once = (int)tek('SELECT COUNT(*) FROM kasa_hareketleri');
    $h1 = hataBekle(fn() => $nakitM->hareketEkle(['kasa_id' => $yabanciKasa, 'islem_tipi' => 'giris', 'tutar' => 10, 'odeme_yontemi' => 'Nakit']));
    $h2 = hataBekle(fn() => $kasaM->hareketEkle(['kasa_id' => $yabanciKasa, 'islem_tipi' => 'giris', 'tutar' => 10]));
    $h3 = hataBekle(fn() => $kasaM->transfer($kasaA, $yabanciKasa, 10));
    kontrol('P2-5: Nakit::hareketEkle yabancı kasa reddedildi', $h1 !== null);
    kontrol('P2-5: KasaHesap::hareketEkle yabancı kasa reddedildi', $h2 !== null);
    kontrol('P2-5: yabancı hesaba virman reddedildi', $h3 !== null);
    kontrol('P2-5: hiçbir yetim kasa hareketi yazılmadı', (int)tek('SELECT COUNT(*) FROM kasa_hareketleri') === $once);
});

// ═════════════════════════════════════════════════════════════════════
// K4 / DB-3 / Y6 — Kapalı dönem kayıtları açık dönemden değiştirilemez
// ═════════════════════════════════════════════════════════════════════
senaryo('K4', function () use ($cariM, $faturaM, $masrafM, $kasaM, $nmM, $persM, $fihM, $kasaA, $katId, $sirketId, $donem2025, $donem2026, $db) {
    donemSec($sirketId, $donem2025);
    $cari = $cariM->ekle(['unvan' => 'K4 Cari', 'tip' => 'musteri']);
    $f = fatura($faturaM, $cari, 700, '2025-06-01');
    $m = $masrafM->ekle(['kategori_id' => $katId, 'kasa_id' => $kasaA, 'tutar' => 80, 'kdv_orani' => 0,
        'odeme_durumu' => 'odendi', 'islem_tarihi' => '2025-06-01', 'odeme_tarihi' => '2025-06-01', 'aciklama' => 'K4']);
    $kh = $kasaM->hareketEkle(['kasa_id' => $kasaA, 'islem_tipi' => 'giris', 'tutar' => 55, 'aciklama' => 'K4 hareket']);
    $dem = $nmM->demirbasEkle(['ad' => 'K4 Demirbaş', 'alis_tarihi' => '2025-06-01', 'tutar' => 1000]);
    $kart = $fihM->kaydet(['unvan' => 'K4 Kart']);

    // 2025'i kapat, açık 2026'ya geç
    $db->update('accounting_periods', ['status' => 'closed'], ['id' => $donem2025]);
    donemSec($sirketId, $donem2026);
    $kasaOnce = bakiye($kasaA);

    $hatalar = [
        'Fatura::sil'            => hataBekle(fn() => $faturaM->sil($f)),
        'Fatura::iptalEt'        => hataBekle(fn() => $faturaM->iptalEt($f)),
        'Masraf::sil'            => hataBekle(fn() => $masrafM->sil($m)),
        'Masraf::guncelle'       => hataBekle(fn() => $masrafM->guncelle($m, ['tutar' => 1, 'kasa_id' => $kasaA])),
        'KasaHesap::hareketSil'  => hataBekle(fn() => $kasaM->hareketSil($kh)),
        'KasaHesap::hareketGuncelle' => hataBekle(fn() => $kasaM->hareketGuncelle($kh, ['tutar' => 1])),
        'NakitModul::demirbasSil'=> hataBekle(fn() => $nmM->demirbasSil($dem)),
        'Fihrist::sil'           => hataBekle(fn() => $fihM->sil($kart)),
    ];
    foreach ($hatalar as $islem => $mesaj) {
        kontrol("K4: açık dönemden kapalı döneme ait kayıtta {$islem} reddedildi", $mesaj !== null);
    }
    kontrol('K4: kapalı dönem faturası hâlâ duruyor',
        (int)tek('SELECT silindi_mi FROM faturalar WHERE id = :id', [':id' => $f]) === 0
        && (string)tek('SELECT durum FROM faturalar WHERE id = :id', [':id' => $f]) === 'onaylandi');
    kontrol('K4: kapalı dönem masrafı/kasa hareketi/demirbaş/kart değişmedi',
        (int)tek('SELECT silindi_mi FROM masraflar WHERE id = :id', [':id' => $m]) === 0
        && (float)tek('SELECT tutar FROM masraflar WHERE id = :id', [':id' => $m]) == 80.0
        && (int)tek('SELECT silindi_mi FROM kasa_hareketleri WHERE id = :id', [':id' => $kh]) === 0
        && (int)tek('SELECT silindi_mi FROM demirbaslar WHERE id = :id', [':id' => $dem]) === 0
        && (int)tek('SELECT silindi_mi FROM fihrist_kartlari WHERE id = :id', [':id' => $kart]) === 0);
    kontrol('K4: kasa bakiyesi değişmedi', bakiye($kasaA) === $kasaOnce);

    // DB-3 / Y6: kapalı dönem SEÇİLİYKEN yeni tablolar da yazılamaz
    donemSec($sirketId, $donem2025);
    kontrol('DB-3: kapalı dönemde fihrist kartı eklenemiyor', hataBekle(fn() => $fihM->kaydet(['unvan' => 'Yasak'])) !== null);
    kontrol('DB-3: kapalı dönemde personel eklenemiyor', hataBekle(fn() => $persM->ekle(['ad_soyad' => 'Yasak', 'ad' => 'Y', 'soyad' => 'Y'])) !== null);
    kontrol('Y6: kapalı dönemde FIFO yeniden hesaplama çalışmıyor', hataBekle(fn() => $faturaM->fifoBakiyeleriYenidenHesapla($cari)) !== null);
    donemSec($sirketId, $donem2026);
});

// ═════════════════════════════════════════════════════════════════════
// Y8 — Arşivlenmiş dönem updatePeriod() ile yeniden açılamaz
// ═════════════════════════════════════════════════════════════════════
senaryo('Y8', function () use ($sirketM, $db, $sirketId) {
    $arsiv = $db->insert('accounting_periods', [
        'company_id' => $sirketId, 'period_name' => '2020', 'fiscal_year' => 2020,
        'start_date' => '2020-01-01', 'end_date' => '2020-12-31', 'status' => 'archived', 'is_active' => 0,
    ]);
    $hata = hataBekle(fn() => $sirketM->updatePeriod($arsiv, ['status' => 'open', 'period_name' => '2020']));
    kontrol('Y8: arşivlenmiş dönem form ile açılamıyor', $hata !== null);
    kontrol('Y8: durum hâlâ archived', (string)tek('SELECT status FROM accounting_periods WHERE id = :id', [':id' => $arsiv]) === 'archived');
    kontrol('Y8: geçersiz durum değeri reddediliyor', hataBekle(fn() => $sirketM->updatePeriod($arsiv, ['status' => 'xyz'])) !== null);
});

// ── Sonuç ───────────────────────────────────────────────────────────────
$basarisiz = array_filter($sonuclar, fn($s) => !$s['ok']);
foreach ($sonuclar as $s) {
    echo ($s['ok'] ? '  [OK]   ' : '  [FAIL] ') . $s['ad'] . ($s['ok'] || $s['detay'] === '' ? '' : '  → ' . $s['detay']) . PHP_EOL;
}
echo PHP_EOL . 'Başarılı:       ' . (count($sonuclar) - count($basarisiz)) . PHP_EOL;
echo 'Başarısız:      ' . count($basarisiz) . PHP_EOL . PHP_EOL;
if ($basarisiz) {
    echo "FAILED\n";
    exit(1);
}
echo "PASSED - Tüm kontroller geçti.\n";
exit(0);
