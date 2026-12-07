<?php
/**
 * Boş veritabanı duman testi (entegrasyon)
 * --------------------------------------------------------
 * Uygulamanın BOŞ bir veritabanında ayağa kalkıp kalkmadığını uçtan uca
 * doğrular:
 *
 *   1. Test veritabanındaki TÜM tablolar silinir (DB boşaltılır).
 *   2. Uygulama geçici bir kopyaya alınır, test DB'sini gösteren bir
 *      config.php yazılır ve `php -S` ile başlatılır. Geliştiricinin kendi
 *      app/config/config.php dosyasına DOKUNULMAZ.
 *   3. `admin` kullanıcısıyla giriş yapılır (ilk şifre
 *      NYM_ADMIN_INITIAL_PASSWORD ile sunucuya verilir).
 *   4. Paneldeki menüden ulaşılan tüm sayfalar taranır: fatal/Uncaught,
 *      "Hata kodu:" (genel hata sayfası), HTTP 5xx veya sonsuz yönlendirme
 *      olmamalıdır.
 *   5. Çekirdek formlar (müşteri, tedarikçi, ürün, depo, kasa/banka, masraf,
 *      tanım, personel, alış/satış faturası, tahsilat) POST edilir ve
 *      tablolardaki satır sayılarının gerçekten arttığı PDO ile doğrulanır.
 *   6. Veriyle ikinci bir tarama yapılır (detay sayfaları da açılır).
 *   7. /profil isteği başına SQL sayısı ölçülür (şema sürüm işareti, O3).
 *
 * Ortam değişkenleri:
 *   NYM_TEST_DB           Test veritabanı adı. YOKSA test "SKIPPED" yazıp 0 ile çıkar.
 *                         DİKKAT: bu veritabanındaki tüm tablolar SİLİNİR.
 *   NYM_TEST_DB_USER      (varsayılan: root)
 *   NYM_TEST_DB_PASS      (varsayılan: boş)
 *   NYM_TEST_DB_HOST      (varsayılan: 127.0.0.1)
 *   NYM_TEST_PORT         php -S portu (varsayılan: 8765)
 *   NYM_ADMIN_INITIAL_PASSWORD
 *                         Sunucuya ilk yönetici şifresi olarak verilir (en az
 *                         8 karakter). Yoksa NYM_TEST_ADMIN_PASS kullanılır.
 *   NYM_TEST_ADMIN_PASS   (varsayılan: admin123) Giriş önce
 *                         NYM_ADMIN_INITIAL_PASSWORD ile, olmazsa bununla denenir
 *                         (ortam değişkenini okumayan eski kurulumlar için).
 *   NYM_TEST_SORGU_SINIRI /profil için izin verilen en fazla SQL sayısı
 *                         (varsayılan 40). Ölçüm global "Questions" sayacıyla
 *                         yapılır; aynı MariaDB'yi başka işler de kullanıyorsa
 *                         0 vererek bu kontrolü kapatın.
 *
 * Çalıştırma:
 *   NYM_TEST_DB=nym_smoke NYM_TEST_DB_USER=root php tests/integration/bos_db_smoke.php
 *
 * Bilinen hatalar: aşağıdaki BILINEN_HATALAR listesindeki sayfalar başka bir
 * iş paketinin sorumluluğundadır. Hata verirlerse ayrı bir tabloda
 * "bilinen hata" olarak listelenir AMA yine de başarısızlık sayılır.
 */

declare(strict_types=1);

$dbAdi = getenv('NYM_TEST_DB');
if ($dbAdi === false || $dbAdi === '') {
    echo "SKIPPED - NYM_TEST_DB tanımlı değil (boş DB duman testi atlandı).\n";
    exit(0);
}
if (!preg_match('/^[A-Za-z0-9_]+$/', $dbAdi)) {
    fwrite(STDERR, "NYM_TEST_DB yalnızca harf, rakam ve _ içerebilir.\n");
    exit(1);
}

const BILINEN_HATALAR = [
    '/nakit/gelen-e-faturalar' => 'Gelen e-faturalar sayfası yönlendirme döngüsü (başka iş paketinin sorumluluğunda)',
];

$dbKullanici = getenv('NYM_TEST_DB_USER') ?: 'root';
$dbSifre     = getenv('NYM_TEST_DB_PASS') ?: '';
$dbSunucu    = getenv('NYM_TEST_DB_HOST') ?: '127.0.0.1';
$port        = (int) (getenv('NYM_TEST_PORT') ?: 8765);
$testSifre   = getenv('NYM_TEST_ADMIN_PASS') ?: 'admin123';
$adminSifre  = getenv('NYM_ADMIN_INITIAL_PASSWORD') ?: $testSifre;
$sorguSiniri = getenv('NYM_TEST_SORGU_SINIRI');
$sorguSiniri = ($sorguSiniri === false || $sorguSiniri === '') ? 40 : (int) $sorguSiniri;

$kok   = dirname(__DIR__, 2);
$taban = 'http://127.0.0.1:' . $port;

$hatalar        = [];   // [bolum, url, ayrinti]
$bilinenHatalar = [];   // [bolum, url, ayrinti, aciklama]

function bilgi(string $s): void { echo $s, "\n"; }

function hataEkle(string $bolum, string $url, string $ayrinti): void
{
    global $hatalar, $bilinenHatalar;
    foreach (BILINEN_HATALAR as $onek => $aciklama) {
        if ($url === $onek || str_starts_with($url, $onek . '/') || str_starts_with($url, $onek . '?')) {
            $bilinenHatalar[] = [$bolum, $url, $ayrinti, $aciklama];
            return;
        }
    }
    $hatalar[] = [$bolum, $url, $ayrinti];
}

// ── 1) Veritabanını boşalt ─────────────────────────────────────────────
try {
    $pdo = new PDO("mysql:host={$dbSunucu};charset=utf8mb4", $dbKullanici, $dbSifre, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbAdi}` CHARACTER SET utf8mb4 COLLATE utf8mb4_turkish_ci");
    $pdo->exec("USE `{$dbAdi}`");
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $nesneler = $pdo->query(
        "SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"
    )->fetchAll();
    foreach ($nesneler as $n) {
        $tur = $n['TABLE_TYPE'] === 'VIEW' ? 'VIEW' : 'TABLE';
        $pdo->exec("DROP {$tur} IF EXISTS `" . str_replace('`', '``', $n['TABLE_NAME']) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
} catch (PDOException $e) {
    fwrite(STDERR, "Test veritabanına bağlanılamadı: " . $e->getMessage() . "\n");
    exit(1);
}
bilgi("Veritabanı `{$dbAdi}` boşaltıldı (" . count($nesneler) . " nesne silindi).");

function tabloVar(string $tablo): bool
{
    global $pdo;
    $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $s->execute([$tablo]);
    return (int) $s->fetchColumn() > 0;
}

function satirSayisi(string $tablo): ?int
{
    global $pdo;
    if (!tabloVar($tablo)) {
        return null;
    }
    return (int) $pdo->query("SELECT COUNT(*) FROM `{$tablo}`")->fetchColumn();
}

function sonId(string $tablo, string $kosul = '1=1'): int
{
    global $pdo;
    return (int) $pdo->query("SELECT COALESCE(MAX(id), 0) FROM `{$tablo}` WHERE {$kosul}")->fetchColumn();
}

// ── 2) Uygulamayı geçici kopyada başlat ────────────────────────────────
function kopyala(string $kaynak, string $hedef, array $atla): void
{
    @mkdir($hedef, 0777, true);
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($kaynak, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $dosya) {
        $goreli = substr($dosya->getPathname(), strlen($kaynak) + 1);
        if (in_array(str_replace('\\', '/', $goreli), $atla, true)) {
            continue;
        }
        $yol = $hedef . DIRECTORY_SEPARATOR . $goreli;
        if ($dosya->isDir()) {
            @mkdir($yol, 0777, true);
        } else {
            copy($dosya->getPathname(), $yol);
        }
    }
}

function sil(string $yol): void
{
    if (!file_exists($yol) && !is_link($yol)) {
        return;
    }
    if (is_dir($yol) && !is_link($yol)) {
        foreach (scandir($yol) as $x) {
            if ($x !== '.' && $x !== '..') {
                sil($yol . DIRECTORY_SEPARATOR . $x);
            }
        }
        @rmdir($yol);
    } else {
        @unlink($yol);
    }
}

$gecici = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nym_smoke_' . bin2hex(random_bytes(4));
kopyala($kok . '/app', $gecici . '/app', ['config/config.php']);
kopyala($kok . '/public', $gecici . '/public', []);

$ornek = file_get_contents($kok . '/app/config/config.example.php');
$degerler = [
    'DB_HOST' => $dbSunucu,
    'DB_NAME' => $dbAdi,
    'DB_USER' => $dbKullanici,
    'DB_PASS' => $dbSifre,
    'APP_ENV' => 'development',
];
foreach ($degerler as $sabit => $deger) {
    $ornek = preg_replace(
        "/define\\('{$sabit}',\\s*'[^']*'\\);/",
        'define(' . var_export($sabit, true) . ', ' . var_export($deger, true) . ');',
        $ornek,
        1,
        $adet
    );
    if ($adet !== 1) {
        fwrite(STDERR, "config.example.php içinde {$sabit} tanımı bulunamadı.\n");
        sil($gecici);
        exit(1);
    }
}
file_put_contents($gecici . '/app/config/config.php', $ornek);

// Yerleşik sunucu için yönlendirici: statik dosya yoksa her şey index.php'ye.
file_put_contents($gecici . '/router.php', <<<'PHP'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($p !== '/' && is_file(__DIR__ . '/public' . $p)) {
    return false;
}
$_GET['url'] = ltrim((string) $p, '/');
chdir(__DIR__ . '/public');
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/public/index.php';
PHP);

$sunucuLog = $gecici . '/sunucu.log';
$ortam = getenv();
$ortam['NYM_ADMIN_INITIAL_PASSWORD'] = $adminSifre;
unset($ortam['APP_BASE_URL']);
$sunucu = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $gecici . '/public', $gecici . '/router.php'],
    [0 => ['file', '/dev/null', 'r'], 1 => ['file', $sunucuLog, 'a'], 2 => ['file', $sunucuLog, 'a']],
    $borular,
    $gecici,
    $ortam
);
if (!is_resource($sunucu)) {
    fwrite(STDERR, "php -S başlatılamadı.\n");
    sil($gecici);
    exit(1);
}

register_shutdown_function(static function () use (&$sunucu, $gecici): void {
    if (is_resource($sunucu)) {
        proc_terminate($sunucu);
        proc_close($sunucu);
    }
    sil($gecici);
});

$hazir = false;
for ($i = 0; $i < 100; $i++) {
    $baglanti = @fsockopen('127.0.0.1', $port, $no, $mesaj, 0.2);
    if ($baglanti) {
        fclose($baglanti);
        $hazir = true;
        break;
    }
    usleep(100000);
}
if (!$hazir) {
    fwrite(STDERR, "php -S 127.0.0.1:{$port} ayağa kalkmadı.\n" . @file_get_contents($sunucuLog) . "\n");
    exit(1);
}
bilgi("Sunucu: {$taban} (geçici kopya: {$gecici})");

// ── HTTP yardımcıları (eklenti gerektirmez: akış bağlamı + elle çerez) ──
$cerezler = [];

/** @return array{kod:int, konum:string, govde:string} */
function istek(string $yol, ?array $alanlar = null, bool $cokParcali = false): array
{
    global $taban, $cerezler;
    $basliklar = ['User-Agent: nym-smoke-test', 'Connection: close'];
    if ($cerezler) {
        $c = [];
        foreach ($cerezler as $k => $v) {
            $c[] = $k . '=' . $v;
        }
        $basliklar[] = 'Cookie: ' . implode('; ', $c);
    }
    $http = ['method' => 'GET', 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 60];
    if ($alanlar !== null) {
        $http['method'] = 'POST';
        if ($cokParcali) {
            $sinir = '----nym' . bin2hex(random_bytes(8));
            $govde = '';
            foreach ($alanlar as [$k, $v]) {
                $govde .= "--{$sinir}\r\nContent-Disposition: form-data; name=\"{$k}\"\r\n\r\n{$v}\r\n";
            }
            $govde .= "--{$sinir}--\r\n";
            $basliklar[] = 'Content-Type: multipart/form-data; boundary=' . $sinir;
        } else {
            $parcalar = [];
            foreach ($alanlar as [$k, $v]) {
                $parcalar[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
            }
            $govde = implode('&', $parcalar);
            $basliklar[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $http['content'] = $govde;
    }
    $http['header'] = implode("\r\n", $basliklar);
    $govde = @file_get_contents($taban . $yol, false, stream_context_create(['http' => $http]));
    $yanitBasliklari = function_exists('http_get_last_response_headers')
        ? (http_get_last_response_headers() ?? [])
        : ($http_response_header ?? []);
    $kod = 0;
    $konum = '';
    foreach ($yanitBasliklari as $b) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $b, $m)) {
            $kod = (int) $m[1];
        } elseif (stripos($b, 'Location:') === 0) {
            $konum = trim(substr($b, 9));
        } elseif (stripos($b, 'Set-Cookie:') === 0) {
            $cerez = explode(';', trim(substr($b, 11)), 2)[0];
            [$ad, $deger] = array_pad(explode('=', $cerez, 2), 2, '');
            if ($deger === '' || $deger === 'deleted') {
                unset($cerezler[$ad]);
            } else {
                $cerezler[$ad] = $deger;
            }
        }
    }
    return ['kod' => $kod, 'konum' => $konum, 'govde' => $govde === false ? '' : $govde];
}

function yerelYol(string $konum): string
{
    global $taban;
    if (str_starts_with($konum, $taban)) {
        $konum = substr($konum, strlen($taban));
    }
    return $konum === '' ? '/' : $konum;
}

/** Gövdede fatal/Uncaught/genel hata sayfası işareti var mı? */
function govdeHatasi(string $govde): ?string
{
    $desenler = [
        '/(?:Fatal|Parse) error(?:<\/b>)?:\s*(.{0,240})/s',
        '/(Uncaught [A-Za-z\\\\]+(?:Exception|Error)\b.{0,200})/s',
        '/(Hata kodu:.{0,80})/s',
    ];
    foreach ($desenler as $d) {
        if (preg_match($d, $govde, $m)) {
            $metin = trim(preg_replace('/\s+/', ' ', strip_tags($m[0])));
            return mb_substr(explode(' in /', $metin)[0], 0, 220);
        }
    }
    return null;
}

/**
 * GET + yönlendirmeleri elle izler.
 * @return array{kod:int, son:string, govde:string, hata:?string, zincir:array}
 */
function sayfaAc(string $yol): array
{
    $zincir = [$yol];
    $y = istek($yol);
    for ($adim = 0; in_array($y['kod'], [301, 302, 303, 307, 308], true); $adim++) {
        $hedef = yerelYol($y['konum']);
        if ($adim >= 10 || in_array($hedef, $zincir, true)) {
            $zincir[] = $hedef;
            return ['kod' => $y['kod'], 'son' => $hedef, 'govde' => '', 'zincir' => $zincir,
                    'hata' => 'Sonsuz yönlendirme: ' . implode(' -> ', array_slice($zincir, 0, 12))];
        }
        if (!str_starts_with($hedef, '/')) {
            return ['kod' => $y['kod'], 'son' => $hedef, 'govde' => '', 'zincir' => $zincir, 'hata' => null];
        }
        $zincir[] = $hedef;
        $y = istek($hedef);
    }
    $hata = null;
    if ($y['kod'] >= 500 || $y['kod'] === 0) {
        $hata = 'HTTP ' . $y['kod'] . (govdeHatasi($y['govde']) ? ' - ' . govdeHatasi($y['govde']) : '');
    } elseif (($g = govdeHatasi($y['govde'])) !== null) {
        $hata = $g;
    } elseif (end($zincir) === '/giris' && $yol !== '/giris') {
        $hata = 'Oturum düştü (giriş sayfasına yönlendirildi)';
    }
    return ['kod' => $y['kod'], 'son' => end($zincir), 'govde' => $y['govde'], 'zincir' => $zincir, 'hata' => $hata];
}

function csrfAl(): string
{
    $s = sayfaAc('/profil');
    if (preg_match('/name="csrf-token" content="([^"]+)"/', $s['govde'], $m)
        || preg_match('/name="csrf_token" value="([^"]+)"/', $s['govde'], $m)) {
        return html_entity_decode($m[1]);
    }
    return '';
}

// ── 3) Giriş ──────────────────────────────────────────────────────────
$girisDurumu = '';
foreach (array_values(array_unique([$adminSifre, $testSifre])) as $sira => $sifre) {
    $giris = sayfaAc('/giris');
    if ($giris['hata'] !== null || !preg_match('/name="csrf_token" value="([^"]+)"/', $giris['govde'], $m)) {
        fwrite(STDERR, "Giriş sayfası açılamadı: " . ($giris['hata'] ?? 'csrf_token yok') . "\n");
        fwrite(STDERR, (string) @file_get_contents($sunucuLog) . "\n");
        exit(1);
    }
    $yanit = istek('/giris', [['csrf_token', html_entity_decode($m[1])], ['username', 'admin'], ['password', $sifre]]);
    $panel = sayfaAc('/dashboard');
    if ($panel['hata'] === null && $panel['son'] === '/dashboard') {
        $girisDurumu = $sira === 0 ? 'NYM_ADMIN_INITIAL_PASSWORD' : 'NYM_TEST_ADMIN_PASS';
        break;
    }
}
if ($girisDurumu === '') {
    fwrite(STDERR, "Giriş başarısız (HTTP {$yanit['kod']} -> {$yanit['konum']}); dashboard: "
        . ($panel['hata'] ?? $panel['son']) . "\n");
    exit(1);
}
bilgi("Giriş başarılı (admin, {$girisDurumu}).");

// ── 4) Tarama ─────────────────────────────────────────────────────────
function tara(string $etiket): array
{
    global $taban;
    // Durum değiştiren veya dosya üreten bağlantılar taranmaz.
    $atla = '#(cikis|logout|/sil\b|/sil/|delete|toggle|kapat|close|reopen|switch|export|indir|print|yazdir|pdf|excel|csv'
          . '|\.(png|jpe?g|gif|svg|ico|css|js|webmanifest|xml|txt)$)#i';
    $kuyruk = array_merge(['/dashboard'], array_keys(BILINEN_HATALAR));
    $gorulen = [];
    $sonuc = ['sayfa' => 0, 'hata' => 0, 'kodlar' => []];
    while ($kuyruk && count($gorulen) < 500) {
        $u = array_shift($kuyruk);
        if (isset($gorulen[$u])) {
            continue;
        }
        $gorulen[$u] = true;
        $s = sayfaAc($u);
        $sonuc['sayfa']++;
        $sonuc['kodlar'][$s['kod']] = ($sonuc['kodlar'][$s['kod']] ?? 0) + 1;
        if ($s['hata'] !== null) {
            $sonuc['hata']++;
            hataEkle($etiket, $u, $s['hata']);
            continue;
        }
        preg_match_all('#href="(?:' . preg_quote($taban, '#') . ')?(/[^"\#]*)"#', $s['govde'], $mm);
        foreach ($mm[1] as $h) {
            $h = html_entity_decode(explode('?', $h, 2)[0]);
            if ($h === '/' || preg_match('#^/(tr|en|ru|css|js|img|uploads|ikon)(/|$)#', $h)
                || preg_match($atla, $h) || preg_match("#[\\s'+{}<>]#", $h)) { // JS şablonundaki sahte bağlantılar
                continue;
            }
            if (!isset($gorulen[$h])) {
                $kuyruk[] = $h;
            }
        }
    }
    return $sonuc;
}

$tarama1 = tara('Boş DB taraması');
bilgi(sprintf('Boş DB taraması: %d sayfa, %d hata.', $tarama1['sayfa'], $tarama1['hata']));

// ── 5) Çekirdek formlar ───────────────────────────────────────────────
// 'id' : formdan sonra tablodaki son id bir sonraki formlarda {ad} olarak kullanılır.
// 'artis': tablo => beklenen satır artışı.
$formlar = [
    ['ad' => 'Müşteri', 'url' => '/musteri/kaydet', 'cok' => true, 'id' => ['musteri' => 'cariler'],
     'veri' => [['unvan', 'Duman Müşteri Ltd'], ['telefon', '5551112233'], ['para_birimi', 'TRY']],
     'artis' => ['cariler' => 1]],
    ['ad' => 'Tedarikçi', 'url' => '/tedarikci/kaydet', 'id' => ['tedarikci' => 'cariler'],
     'veri' => [['unvan', 'Duman Tedarik A.Ş.'], ['para_birimi', 'TRY']],
     'artis' => ['cariler' => 1]],
    ['ad' => 'Ürün', 'url' => '/urun/kaydet', 'cok' => true, 'id' => ['urun' => 'urunler_hizmetler'],
     'veri' => [['ad', 'Duman Gübre'], ['tip', 'urun'], ['birim', 'Adet'], ['satis_fiyati', '100'],
                ['kdv_orani', '20'], ['alis_fiyati', '60'], ['stok_takibi', 'normal']],
     'artis' => ['urunler_hizmetler' => 1]],
    ['ad' => 'Depo', 'url' => '/depo/kaydet', 'id' => ['depo' => 'depolar'],
     'veri' => [['ad', 'Duman Depo'], ['yetkili', 'Ali'], ['telefon', '555'], ['adres', 'x']],
     'artis' => ['depolar' => 1]],
    ['ad' => 'Kasa/Banka hesabı', 'url' => '/hesap/hesapKaydet', 'id' => ['kasa' => 'kasa_banka'],
     'veri' => [['hesap_adi', 'Duman Kasa'], ['tip', 'kasa'], ['para_birimi', 'TRY'], ['acilis_bakiyesi', '1000']],
     'artis' => ['kasa_banka' => 1]],
    ['ad' => 'Masraf kategorisi', 'url' => '/masraf/kategoriKaydet', 'id' => ['kategori' => 'masraf_kategoriler'],
     'veri' => [['ad', 'DUMAN KİRA'], ['renk', '#5bc0de']],
     'artis' => ['masraf_kategoriler' => 1]],
    ['ad' => 'Masraf (ödendi)', 'url' => '/masraf/kaydet',
     'veri' => [['kategori_id', '{kategori}'], ['kasa_id', '{kasa}'], ['aciklama', 'Ofis kirası'], ['tutar', '500'],
                ['kdv_orani', '20'], ['islem_tarihi', date('Y-m-d')], ['odeme_durumu', 'odendi'],
                ['odeme_tarihi', date('Y-m-d')]],
     'artis' => ['masraflar' => 1, 'kasa_hareketleri' => 1]],
    ['ad' => 'Tanım', 'url' => '/tanim/kaydet',
     'veri' => [['tur', 'urun_marka'], ['ad', 'Duman Marka'], ['renk', 'green']],
     'artis' => ['tanimlar' => 1]],
    ['ad' => 'Personel', 'url' => '/personel/ekle', 'id' => ['personel' => 'personeller'],
     'veri' => [['ad', 'Ayşe Duman'], ['gorev', 'Muhasebe'], ['departman', 'Finans'], ['maas', '30000'], ['aktif_mi', '1']],
     'artis' => ['personeller' => 1]],
    ['ad' => 'Personel hareketi (maaş ödendi)', 'url' => '/personel/hareket_ekle',
     'veri' => [['personel_id', '{personel}'], ['tarih', date('Y-m-d')], ['tip', 'maas'], ['tutar', '30000'],
                ['odeme_durumu', 'odendi'], ['kasa_id', '{kasa}']],
     'artis' => ['personel_hareketleri' => 1, 'masraflar' => 1, 'kasa_hareketleri' => 1]],
    ['ad' => 'Alış faturası (1 kalem)', 'url' => '/alis/kaydet',
     'veri' => [['cari_id', '{tedarikci}'], ['fatura_no', 'DUMAN-ALI-1'], ['fatura_tarihi', date('Y-m-d')],
                ['depo_id', '{depo}'], ['para_birimi', 'TRY'], ['kalem_urun_adi[]', 'Duman Gübre'],
                ['kalem_urun_id[]', '{urun}'], ['kalem_miktar[]', '10'], ['kalem_birim_fiyat[]', '60'],
                ['kalem_kdv_orani[]', '20'], ['kalem_iskonto_orani[]', '0'], ['kalem_birim[]', 'Adet'],
                ['kalem_giris_tipi[]', 'adet']],
     'artis' => ['faturalar' => 1, 'fatura_kalemleri' => 1, 'stok_hareketleri' => 1, 'urun_stok_depo' => 1],
     'stok' => 10],
    ['ad' => 'Satış faturası (1 kalem)', 'url' => '/satis/kaydet',
     'veri' => [['cari_id', '{musteri}'], ['fatura_no', 'DUMAN-SAT-1'], ['fatura_tarihi', date('Y-m-d')],
                ['vade_tarihi', date('Y-m-d', strtotime('+30 days'))], ['depo_id', '{depo}'], ['para_birimi', 'TRY'],
                ['kalem_urun_adi[]', 'Duman Gübre'], ['kalem_urun_id[]', '{urun}'], ['kalem_miktar[]', '3'],
                ['kalem_birim_fiyat[]', '100'], ['kalem_kdv_orani[]', '20'], ['kalem_iskonto_orani[]', '0'],
                ['kalem_birim[]', 'Adet'], ['kalem_giris_tipi[]', 'adet']],
     'artis' => ['faturalar' => 1, 'fatura_kalemleri' => 1, 'stok_hareketleri' => 1],
     'stok' => 7],
    // İrsaliyeler ve Numuneler Satışlar'dan bağımsız kendi sayfalarıdır: ekle
    // ekranları formu /satis/kaydet'e gönderir, kayıttan sonra kendi listelerine dönülür.
    ['ad' => 'İrsaliye (müşteriye sevk)', 'url' => '/satis/kaydet', 'konum' => '/irsaliye',
     'veri' => [['belge_tipi', 'irsaliye'], ['ekle_tipi', 'irsaliye'], ['sevk_turu', 'musteri'],
                ['cari_id', '{musteri}'], ['fatura_no', 'DUMAN-IRS-1'], ['fatura_tarihi', date('Y-m-d')],
                ['depo_id', '{depo}'], ['para_birimi', 'TRY'],
                ['kalem_urun_adi[]', 'Duman Gübre'], ['kalem_urun_id[]', '{urun}'], ['kalem_miktar[]', '2'],
                ['kalem_birim_fiyat[]', '100'], ['kalem_kdv_orani[]', '20'], ['kalem_iskonto_orani[]', '0'],
                ['kalem_birim[]', 'Adet'], ['kalem_giris_tipi[]', 'adet']],
     'artis' => ['faturalar' => 1, 'fatura_kalemleri' => 1, 'stok_hareketleri' => 1],
     'stok' => 5],
    ['ad' => 'Numune fişi', 'url' => '/satis/kaydet', 'konum' => '/numune',
     'veri' => [['belge_tipi', 'numune'], ['ekle_tipi', 'numune'],
                ['cari_id', '{musteri}'], ['fatura_no', 'DUMAN-NUM-1'], ['fatura_tarihi', date('Y-m-d')],
                ['depo_id', '{depo}'], ['para_birimi', 'TRY'],
                ['kalem_urun_adi[]', 'Duman Gübre'], ['kalem_urun_id[]', '{urun}'], ['kalem_miktar[]', '1'],
                ['kalem_birim_fiyat[]', '100'], ['kalem_kdv_orani[]', '20'], ['kalem_iskonto_orani[]', '0'],
                ['kalem_birim[]', 'Adet'], ['kalem_giris_tipi[]', 'adet']],
     'artis' => ['faturalar' => 1, 'fatura_kalemleri' => 1, 'stok_hareketleri' => 1],
     'stok' => 4],
    ['ad' => 'Tahsilat (kasa hareketi)', 'url' => '/hesap/hareketKaydet',
     'veri' => [['kasa_id', '{kasa}'], ['cari_id', '{musteri}'], ['islem_tipi', 'giris'], ['hareket_tipi', 'tahsilat'],
                ['tutar', '100'], ['tarih', date('Y-m-d')], ['aciklama', 'Duman tahsilat'], ['odeme_yontemi', 'Nakit']],
     'artis' => ['kasa_hareketleri' => 1]],
];

$idler = [];
$formSonuclari = [];
foreach ($formlar as $f) {
    $once = [];
    foreach (array_keys($f['artis']) as $t) {
        $once[$t] = satirSayisi($t);
    }
    $veri = [['csrf_token', csrfAl()]];
    $eksikId = null;
    foreach ($f['veri'] as [$k, $v]) {
        $v = preg_replace_callback('/\{(\w+)\}/', static function ($m) use ($idler, &$eksikId) {
            if (empty($idler[$m[1]])) {
                $eksikId = $m[1];
                return '0';
            }
            return (string) $idler[$m[1]];
        }, $v);
        $veri[] = [$k, $v];
    }
    $y = istek($f['url'], $veri, !empty($f['cok']));
    $sonra = [];
    foreach (array_keys($f['artis']) as $t) {
        $sonra[$t] = satirSayisi($t);
    }

    $sorunlar = [];
    if ($eksikId !== null) {
        $sorunlar[] = "önceki formdan '{$eksikId}' kimliği alınamadı";
    }
    if ($y['kod'] >= 500 || $y['kod'] === 0) {
        $sorunlar[] = 'HTTP ' . $y['kod'];
    }
    if (($g = govdeHatasi($y['govde'])) !== null) {
        $sorunlar[] = $g;
    }
    if (yerelYol($y['konum']) === '/giris') {
        $sorunlar[] = 'oturum düştü';
    }
    if (isset($f['konum']) && yerelYol($y['konum']) !== $f['konum']) {
        $sorunlar[] = "kayıttan sonra {$f['konum']} beklenirken '" . yerelYol($y['konum']) . "' adresine yönlendirildi";
    }
    foreach ($f['artis'] as $t => $beklenen) {
        $fark = (int) $sonra[$t] - (int) $once[$t];
        if ($sonra[$t] === null || $fark < $beklenen) {
            $sorunlar[] = "{$t}: beklenen +{$beklenen}, gerçek " . ($sonra[$t] === null ? 'tablo yok' : '+' . $fark);
        }
    }
    if (isset($f['stok']) && !empty($idler['urun']) && !empty($idler['depo'])) {
        $s = $pdo->prepare('SELECT miktar FROM urun_stok_depo WHERE urun_id = ? AND depo_id = ?');
        $s->execute([$idler['urun'], $idler['depo']]);
        $miktar = $s->fetchColumn();
        if ($miktar === false || abs((float) $miktar - $f['stok']) > 0.0001) {
            $sorunlar[] = "urun_stok_depo.miktar beklenen {$f['stok']}, gerçek " . var_export($miktar, true);
        }
    }
    foreach ($f['id'] ?? [] as $ad => $tablo) {
        $idler[$ad] = sonId($tablo);
    }

    if ($sorunlar) {
        hataEkle('Form', $f['ad'] . ' (' . $f['url'] . ')', implode('; ', $sorunlar));
    }
    $formSonuclari[] = [$f['ad'], $y['kod'], $once, $sonra, $sorunlar ? 'HATA' : 'OK'];
}

// ── 5b) İrsaliyeler / Numuneler ayrı sayfalar ─────────────────────────
// Her liste yalnızca kendi belge tipini gösterir; ekle ekranları kendi
// tipindedir; eski /satis?tip=… bağlantıları yeni sayfalara yönlenir.
$ayriSayfalar = [
    ['/satis',    'DUMAN-SAT-1', ['DUMAN-IRS-1', 'DUMAN-NUM-1']],
    ['/irsaliye', 'DUMAN-IRS-1', ['DUMAN-SAT-1', 'DUMAN-NUM-1']],
    ['/numune',   'DUMAN-NUM-1', ['DUMAN-SAT-1', 'DUMAN-IRS-1']],
];
foreach ($ayriSayfalar as [$yol, $olmali, $olmamali]) {
    $s = sayfaAc($yol);
    if ($s['hata'] !== null || end($s['zincir']) !== $yol) {
        hataEkle('Ayrı sayfa', $yol, $s['hata'] ?? ('yönlendirildi: ' . implode(' -> ', $s['zincir'])));
        continue;
    }
    if (!str_contains($s['govde'], $olmali)) {
        hataEkle('Ayrı sayfa', $yol, "{$olmali} listede yok");
    }
    foreach ($olmamali as $n) {
        if (str_contains($s['govde'], $n)) {
            hataEkle('Ayrı sayfa', $yol, "{$n} bu listede görünmemeli");
        }
    }
}
foreach (['/irsaliye/ekle' => ['Yeni İrsaliye', 'value="irsaliye"'], '/numune/ekle' => ['Yeni Numune Fişi', 'value="numune"']] as $yol => $isaretler) {
    $s = sayfaAc($yol);
    if ($s['hata'] !== null || end($s['zincir']) !== $yol) {
        hataEkle('Ayrı sayfa', $yol, $s['hata'] ?? ('yönlendirildi: ' . implode(' -> ', $s['zincir'])));
        continue;
    }
    foreach ($isaretler as $isaret) {
        if (!str_contains($s['govde'], $isaret)) {
            hataEkle('Ayrı sayfa', $yol, "'{$isaret}' bulunamadı");
        }
    }
}
foreach (['/satis?tip=irsaliye' => '/irsaliye', '/satis?tip=numune&durum=taslak' => '/numune?durum=taslak',
          '/satis/ekle?tip=irsaliye' => '/irsaliye/ekle', '/satis/ekle?tip=numune&cari_id=1' => '/numune/ekle?cari_id=1'] as $eski => $yeni) {
    $y = istek($eski);
    if ($y['kod'] !== 302 || yerelYol($y['konum']) !== $yeni) {
        hataEkle('Ayrı sayfa', $eski, "{$yeni} adresine yönlenmesi beklenirken HTTP {$y['kod']} -> '" . yerelYol($y['konum']) . "'");
    }
}
bilgi('İrsaliyeler/Numuneler ayrı sayfa kontrolleri tamamlandı.');

// ── 6) Veriyle ikinci tarama (detay/düzenleme sayfaları da açılır) ────
$tarama2 = tara('Veriyle tarama');
bilgi(sprintf('Veriyle tarama: %d sayfa, %d hata.', $tarama2['sayfa'], $tarama2['hata']));

// ── 7) İstek başına SQL sayısı (/profil) ─────────────────────────────
$sorguSayisi = null;
if ($sorguSiniri > 0) {
    $olcumler = [];
    sayfaAc('/profil'); // ısınma: imza/bayraklar ilk istekte yazılmış olmalı
    for ($i = 0; $i < 5; $i++) {
        $once = (int) $pdo->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetch()['Value'];
        istek('/profil');
        $sonra = (int) $pdo->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetch()['Value'];
        // Ölçüm sorgusunun kendisi 1 sayılır.
        $olcumler[] = $sonra - $once - 1;
    }
    $sorguSayisi = min($olcumler);
    if ($sorguSayisi > $sorguSiniri) {
        hataEkle('Performans', '/profil', "İstek başına {$sorguSayisi} SQL (sınır {$sorguSiniri})");
    }
}

// ── Rapor ─────────────────────────────────────────────────────────────
bilgi('');
bilgi('== Tarama ==');
bilgi('| Tarama | Sayfa | Hata | HTTP kodları |');
bilgi('|---|---|---|---|');
foreach (['Boş DB' => $tarama1, 'Veriyle' => $tarama2] as $ad => $t) {
    ksort($t['kodlar']);
    $kodlar = [];
    foreach ($t['kodlar'] as $k => $n) {
        $kodlar[] = "{$k}:{$n}";
    }
    bilgi("| {$ad} | {$t['sayfa']} | {$t['hata']} | " . implode(' ', $kodlar) . ' |');
}

bilgi('');
bilgi('== Formlar (satır sayısı önce -> sonra) ==');
bilgi('| Form | HTTP | Tablolar | Sonuç |');
bilgi('|---|---|---|---|');
foreach ($formSonuclari as [$ad, $kod, $once, $sonra, $durum]) {
    $tablolar = [];
    foreach ($once as $t => $n) {
        $tablolar[] = $t . ' ' . ($n ?? 'YOK') . '->' . ($sonra[$t] ?? 'YOK');
    }
    bilgi("| {$ad} | {$kod} | " . implode(', ', $tablolar) . " | {$durum} |");
}

if ($sorguSayisi !== null) {
    bilgi('');
    bilgi("/profil istek başına SQL: {$sorguSayisi} (sınır {$sorguSiniri})");
}

if ($bilinenHatalar) {
    bilgi('');
    bilgi('== Bilinen hatalar (başarısızlık sayılır) ==');
    bilgi('| Bölüm | Sayfa | Hata | Not |');
    bilgi('|---|---|---|---|');
    foreach ($bilinenHatalar as [$b, $u, $a, $n]) {
        bilgi("| {$b} | {$u} | {$a} | {$n} |");
    }
}

if ($hatalar) {
    bilgi('');
    bilgi('== Hatalar ==');
    bilgi('| Bölüm | Sayfa/Form | Ayrıntı |');
    bilgi('|---|---|---|');
    foreach ($hatalar as [$b, $u, $a]) {
        bilgi("| {$b} | {$u} | {$a} |");
    }
}

$toplam = count($hatalar) + count($bilinenHatalar);
bilgi('');
if ($toplam > 0) {
    $log = (string) @file_get_contents($sunucuLog);
    $satirlar = array_filter(explode("\n", $log), static fn ($s) => preg_match('/(Fatal|Uncaught|PHP (Warning|Error))/', $s));
    if ($satirlar) {
        bilgi('== Sunucu günlüğünden (son 20) ==');
        bilgi(implode("\n", array_slice($satirlar, -20)));
        bilgi('');
    }
    bilgi("FAILED - {$toplam} hata (" . count($bilinenHatalar) . ' bilinen).');
    exit(1);
}
bilgi('PASSED - Boş veritabanında tüm sayfalar ve çekirdek formlar çalıştı.');
exit(0);
