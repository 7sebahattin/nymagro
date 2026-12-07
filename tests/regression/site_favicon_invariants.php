<?php
/**
 * Regresyon testi: Site Yönetimi → Genel & İletişim → Favicon alanı.
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/site_favicon_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * NEDEN VAR
 * Özel favicon ilk sürümde yalnızca public site layout'una bağlanmıştı; panel,
 * giriş, yazdırma sayfaları ve PWA manifestleri sabit yeşil stok dosyalara
 * (favicon.ico, android-chrome-*.png ...) bakmaya devam etti: sekmede ve
 * "Uygulamayı yükle" penceresinde eski simge görünüyordu.
 *
 * Kapsam
 *  - Yapısal: ayar anahtarı, yükleme/kaldırma uçları, form alanı, hiçbir layout'un
 *    sabit favicon dosyasına doğrudan bağlanmaması (hepsi SiteIkon::etiketler()),
 *    /ikon rotasının auth/şema bootstrap'inden ÖNCE gelmesi, RBAC kaydı.
 *  - Dinamik (ayrı PHP süreçlerinde, DB'siz): özel favicon varsa etiketler /ikon
 *    adreslerine gider, PNG kare ve doğru boyutta üretilir (180px opak beyaz zemin),
 *    manifest simgeleri özel favicon'a döner; favicon yoksa eski davranış aynen
 *    korunur; uploads/site/favicon dışına işaret eden ayar reddedilir.
 *    GD yoksa dinamik ölçekleme kontrolleri atlanır.
 */

$kok = dirname(__DIR__, 2);

// ═══════════════════════════════════════════════════════════════════════
// ÇOCUK SÜREÇ MODU — dinamik senaryoları DB'siz çalıştırır, JSON basar.
// ═══════════════════════════════════════════════════════════════════════
if (getenv('IKON_TEST_ROOT') !== false) {
    define('ROOT_PATH', (string)getenv('IKON_TEST_ROOT'));
    define('BASE_URL', 'https://ornek.test');
    define('CORE_PATH', $kok . '/app/core');
    final class Database
    {
        public static function getInstance(): self { return new self(); }
        public function selectOne(string $sql, array $p = []): ?array
        {
            $ayar = getenv('IKON_TEST_AYAR');
            return $ayar === false ? null : ['setting_value' => $ayar];
        }
    }
    require_once CORE_PATH . '/Varlik.php';
    require_once CORE_PATH . '/SiteIkon.php';
    require_once CORE_PATH . '/Controller.php';
    require_once $kok . '/app/controllers/IkonController.php';

    $ctrl = new IkonController();
    $cagir = static function (string $metot, ...$arg) use ($ctrl) {
        $m = new ReflectionMethod($ctrl, $metot);
        $m->setAccessible(true);
        return $m->invoke($ctrl, ...$arg);
    };

    $out = [
        'dosya_var'  => SiteIkon::dosya() !== null,
        'etiketler'  => SiteIkon::etiketler('panel'),
        'etiketlerSiz' => SiteIkon::etiketler(),
        'manifest'   => $cagir('manifestVerisi', 'panel'),
        'manifestSite' => $cagir('manifestVerisi', 'site'),
        'manifestGecersiz' => $cagir('manifestVerisi', '../x'),
    ];
    if (SiteIkon::dosya() !== null && function_exists('imagecreatefromstring')) {
        foreach ([32, 180, 512] as $b) {
            $png = $cagir('olcekle', SiteIkon::dosya(), $b, $b === 180);
            $im = $png === null ? false : @imagecreatefromstring($png);
            $out['png'][$b] = $im === false ? null : [
                'g' => imagesx($im), 'y' => imagesy($im),
                // sol üst köşe: alfa (127 = tamamen şeffaf) ve RGB
                'kose' => imagecolorsforindex($im, imagecolorat($im, 0, 0)),
                'orta' => imagecolorsforindex($im, imagecolorat($im, intdiv($b, 2), intdiv($b, 2))),
            ];
        }
    }
    echo json_encode($out);
    exit(0);
}

// ═══════════════════════════════════════════════════════════════════════
// ANA SÜREÇ
// ═══════════════════════════════════════════════════════════════════════
$fail = 0;
$check = static function (string $ad, bool $ok, string $not = '') use (&$fail): void {
    echo ($ok ? 'PASSED' : 'FAILED') . '  ' . $ad . ($ok || $not === '' ? '' : "  → $not") . PHP_EOL;
    if (!$ok) $fail++;
};
$oku = static fn(string $p): string => (string)file_get_contents($kok . '/' . $p);

$model = $oku('app/models/SiteIcerik.php');
$ctrl  = $oku('app/controllers/SiteController.php');
$view  = $oku('app/views/site/yonetim.php');
$web   = $oku('app/controllers/WebsiteController.php');
$router = $oku('app/core/Router.php');
$rbac  = $oku('app/core/Rbac.php');
$index = $oku('public/index.php');

// ── Yapısal: yükleme / kaldırma / form ──────────────────────────────────
$check('model: favicon_path varsayılan ayarı tanımlı',
    (bool)preg_match("~DEFAULT_SETTINGS.*?'favicon_path'\s*=>\s*''~s", $model));
$check('controller: favicon yüklemesi dosyaYukle() üzerinden',
    (bool)preg_match("~\\\$_FILES\['favicon'\].*?dosyaYukle\(\\\$_FILES\['favicon'\],\s*'favicon'\)~s", $ctrl));
$check('controller: faviconSil metodu var ve POST zorunlu',
    (bool)preg_match("~function faviconSil\(\).*?REQUEST_METHOD'\]\s*!==\s*'POST'.*?ayarKaydet\('favicon_path',\s*''\)~s", $ctrl));
$check('view: favicon dosya alanı (name="favicon") formda',
    str_contains($view, 'name="favicon"') && str_contains($view, 'id="faviconFile"'));
$check("view: kaldır butonu faviconSil'e nymPost (POST) ile gider",
    str_contains($view, "/site/faviconSil'"));
$check('view: SVG kabul edilmiyor (accept listesinde svg yok)',
    (bool)preg_match('~name="favicon"[^>]*accept="([^"]*)"~', $view, $m) && !str_contains($m[1] ?? 'svg', 'svg'));
$check("WebsiteController: favicon_path public URL'e normalleştirilir",
    (bool)preg_match("~\\\$imageKeys\s*=\s*\[[^\]]*'favicon_path'~", $web));

// ── Yapısal: hiçbir layout sabit favicon dosyasına DOĞRUDAN bağlanmaz ────
foreach (['app/views/layout/main.php', 'app/views/auth/login.php',
          'app/views/layout/print.php', 'app/views/web/layout.php'] as $d) {
    $k = $oku($d);
    $check("$d: simgeler SiteIkon::etiketler() ile basılıyor",
        str_contains($k, 'SiteIkon::etiketler('));
    $check("$d: sabit favicon/apple-touch/manifest dosyasına doğrudan bağ yok",
        !preg_match('~favicon\.ico|favicon-\d+x\d+\.png|apple-touch-icon\.png|\.webmanifest~', $k));
}

// ── Yapısal: rota, kayıt ────────────────────────────────────────────────
$posIkon = strpos($router, "=== 'ikon'");
$posBoot = strpos($router, 'AuthGuard::bootstrap()');
$check('Router: /ikon rotası auth/şema bootstrap\'inden ÖNCE ele alınıyor',
    $posIkon !== false && $posBoot !== false && $posIkon < $posBoot);
$check('Router: yalnızca bilinen ikon/manifest kalıpları yönlendiriliyor',
    str_contains($router, "'IkonController', 'png'") && str_contains($router, "'IkonController', 'manifest'"));
$check('Rbac: IkonController UNMANAGED (herkese açık) listesinde kayıtlı',
    (bool)preg_match("~UNMANAGED_CONTROLLERS\s*=\s*\[[^\]]*'IkonController'~s", $rbac));
$check('public/index.php: SiteIkon çekirdeği yükleniyor',
    str_contains($index, "CORE_PATH . '/SiteIkon.php'"));

// ── Dinamik senaryolar ──────────────────────────────────────────────────
$tmp = sys_get_temp_dir() . '/ikon_test_' . bin2hex(random_bytes(4));
$favDizin = $tmp . '/public/uploads/site/favicon';
mkdir($favDizin, 0755, true);
copy($kok . '/public/panel.webmanifest', $tmp . '/public/panel.webmanifest');
copy($kok . '/public/site.webmanifest', $tmp . '/public/site.webmanifest');
foreach (['favicon.ico', 'favicon-16x16.png', 'favicon-32x32.png', 'apple-touch-icon.png'] as $f) {
    copy($kok . '/public/' . $f, $tmp . '/public/' . $f);
}
$gdVar = function_exists('imagecreatetruecolor') && function_exists('imagepng');
if ($gdVar) {
    // 300x100, şeffaf zeminli, ortası kırmızı yatay dikdörtgen (kare olmayan favicon)
    $im = imagecreatetruecolor(300, 100);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
    imagefilledrectangle($im, 0, 0, 299, 99, imagecolorallocatealpha($im, 255, 0, 0, 0));
    imagepng($im, $favDizin . '/favicon_test.png');
} else {
    file_put_contents($favDizin . '/favicon_test.png', 'x');
}
file_put_contents($tmp . '/gizli.txt', 'gizli');

$calistir = static function (?string $ayar) use ($tmp): ?array {
    $env = ['IKON_TEST_ROOT' => $tmp, 'PATH' => (string)getenv('PATH')];
    if ($ayar !== null) $env['IKON_TEST_AYAR'] = $ayar;
    $p = proc_open([PHP_BINARY, __FILE__], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    $stdout = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    $j = json_decode((string)$stdout, true);
    return is_array($j) ? $j : null;
};

$ozel = $calistir('uploads/site/favicon/favicon_test.png');
$check('dinamik: özel favicon çözülüyor', is_array($ozel) && ($ozel['dosya_var'] ?? false) === true);
if (is_array($ozel)) {
    $h = $ozel['etiketler'];
    $check('özel favicon: <link rel="icon"> /ikon/32.png ve /ikon/16.png adresine gider',
        str_contains($h, 'https://ornek.test/ikon/32.png?v=') && str_contains($h, 'https://ornek.test/ikon/16.png?v='));
    $check('özel favicon: apple-touch-icon /ikon/180.png adresine gider',
        (bool)preg_match('~rel="apple-touch-icon"[^>]*href="https://ornek\.test/ikon/180\.png\?v=~', $h));
    $check('özel favicon: manifest /ikon/panel.webmanifest adresine gider',
        str_contains($h, 'https://ornek.test/ikon/panel.webmanifest?v='));
    $check('özel favicon: sabit yeşil dosyalara HİÇ bağlanmıyor',
        !preg_match('~favicon\.ico|favicon-\d+x\d+\.png|apple-touch-icon\.png|android-chrome~', $h));
    $check('özel favicon: manifest etiketi istenmediyse basılmıyor',
        !str_contains($ozel['etiketlerSiz'], 'rel="manifest"'));
    $srcler = array_column($ozel['manifest']['icons'] ?? [], 'src');
    $check('özel favicon: panel manifest simgeleri /ikon/192 ve /ikon/512',
        count($srcler) === 2
        && str_contains($srcler[0], '/ikon/192.png?v=') && str_contains($srcler[1], '/ikon/512.png?v='));
    $check('özel favicon: manifest simgelerinde sabit android-chrome dosyası kalmadı',
        !str_contains(json_encode($ozel['manifest']), 'android-chrome'));
    $check('özel favicon: manifest diğer alanları (start_url, ad) korunuyor',
        ($ozel['manifest']['name'] ?? '') === 'Nymagro' && ($ozel['manifest']['start_url'] ?? '') === '/dashboard');
    $siteSrc = array_column($ozel['manifestSite']['icons'] ?? [], 'src');
    $check('özel favicon: site manifesti de özel simgeye döner (192 + 512, android-chrome yok)',
        count($siteSrc) === 2 && str_contains($siteSrc[1], '/ikon/512.png?v=')
        && !str_contains(json_encode($ozel['manifestSite']), 'android-chrome'));
    $check('manifest: geçersiz tip (../x) reddediliyor', $ozel['manifestGecersiz'] === null);

    if ($gdVar && isset($ozel['png'])) {
        foreach ([32, 180, 512] as $b) {
            $p = $ozel['png'][$b] ?? null;
            $check("PNG {$b}: kare ({$b}x{$b}) üretiliyor", $p !== null && $p['g'] === $b && $p['y'] === $b);
        }
        $p32 = $ozel['png'][32] ?? null;
        $check('PNG 32: kare olmayan görsel kırpılmadan sığdırılır, boş alan ŞEFFAF',
            $p32 !== null && $p32['kose']['alpha'] === 127 && $p32['orta']['red'] === 255 && $p32['orta']['alpha'] === 0);
        $p180 = $ozel['png'][180] ?? null;
        $check('PNG 180 (iOS): boş alan opak BEYAZ',
            $p180 !== null && $p180['kose']['alpha'] === 0
            && $p180['kose']['red'] === 255 && $p180['kose']['green'] === 255 && $p180['kose']['blue'] === 255);
    } else {
        echo "SKIPPED  GD yok: ölçekleme kontrolleri atlandı" . PHP_EOL;
    }
}

$yok = $calistir(null);
$check('favicon ayarı yokken: dosya_var=false', is_array($yok) && $yok['dosya_var'] === false);
if (is_array($yok)) {
    $h = $yok['etiketler'];
    $check('favicon yokken: eski sabit dosya etiketleri aynen basılıyor',
        str_contains($h, '/favicon.ico') && str_contains($h, '/favicon-32x32.png')
        && str_contains($h, '/favicon-16x16.png') && str_contains($h, '/apple-touch-icon.png')
        && str_contains($h, '/panel.webmanifest') && !str_contains($h, '/ikon/'));
    $check('favicon yokken: manifest şablondaki android-chrome simgeleriyle aynen sunulur',
        str_contains(json_encode($yok['manifest']), 'android-chrome-512x512.png')
        && !str_contains(json_encode($yok['manifest']), 'ikon'));
}

$kacak = $calistir('../../gizli.txt');
$check('güvenlik: uploads/site/favicon dışına (../) işaret eden ayar reddediliyor',
    is_array($kacak) && $kacak['dosya_var'] === false);
$mutlak = $calistir('https://baska.example/ikon.png');
$check('güvenlik: harici URL ayarı özel dosya sayılmaz (SSRF/yerel okuma yok)',
    is_array($mutlak) && $mutlak['dosya_var'] === false);

// temizlik
$sil = static function (string $d) use (&$sil): void {
    foreach (scandir($d) ?: [] as $f) {
        if ($f === '.' || $f === '..') continue;
        is_dir("$d/$f") ? $sil("$d/$f") : @unlink("$d/$f");
    }
    @rmdir($d);
};
$sil($tmp);

echo PHP_EOL . ($fail === 0 ? 'ALL PASSED' : "$fail FAILED") . PHP_EOL;
exit($fail === 0 ? 0 : 1);
