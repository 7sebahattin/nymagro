<?php
/**
 * Regresyon testi: İrsaliyeler ve Numuneler Satışlar'dan bağımsız sayfalar;
 * kenar çubuğu sol boşluğu ve daraltılabilir (yalnızca ikon) kenar çubuğu.
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/irsaliye_numune_ayri_sayfa_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * Kullanıcı isteği:
 *   "İrsaliyeler ve Numuneleri Satışların içinden çıkaralım ve sol sidebara
 *    alışlar ile tekliflerin altına ayrı ayrı sayfa olarak ekleyelim …
 *    numuneler kendi, irsaliyeler kendi sayfasında listelensin ve eklensin."
 *   "sol sidebarın solundaki gereksiz boşluğu gider, sol sidebara ikonların
 *    açılıp kapanır yapı ekleyelim."
 *
 * Yapı:
 *   /irsaliye, /irsaliye/ekle → IrsaliyeController ($sabitTip='irsaliye')
 *   /numune,   /numune/ekle   → NumuneController   ($sabitTip='numune')
 *   Her ikisi SatisController'dan türer (aynı faturalar tablosu, aynı SATIS
 *   yetkileri). Satışlar sayfası yalnızca faturaları listeler, sekme yoktur.
 *   Eski /satis?tip=irsaliye|numune bağlantıları yeni sayfalara yönlenir.
 *
 * Sol boşluğun kök nedeni: Bootstrap reboot'un `ul { padding-left:2rem }`
 * kuralı (özgüllüğü panel-ui.css'teki `*` sıfırlamasından yüksek) menü
 * listesini 32px sağa itiyordu.
 *
 * Yapısal bir test: kaynağı metin olarak denetler, veritabanı gerektirmez.
 */

declare(strict_types=1);

$kok = dirname(__DIR__, 2);

/** @var array<int,array{ad:string,ok:bool,detay:string}> */
$sonuclar = [];

function kontrol(string $ad, bool $gecti, string $detay = ''): void
{
    global $sonuclar;
    $sonuclar[] = ['ad' => $ad, 'ok' => $gecti, 'detay' => $detay];
}

function oku(string $yol): string
{
    $icerik = @file_get_contents($yol);
    return $icerik === false ? '' : str_replace("\r\n", "\n", $icerik);
}

$router   = oku($kok . '/app/core/Router.php');
$rbac     = oku($kok . '/app/core/Rbac.php');
$satis    = oku($kok . '/app/controllers/SatisController.php');
$irsCtrl  = oku($kok . '/app/controllers/IrsaliyeController.php');
$numCtrl  = oku($kok . '/app/controllers/NumuneController.php');
$layout   = oku($kok . '/app/views/layout/main.php');
$indexHam = oku($kok . '/app/views/satislar/index.php');
$ekle     = oku($kok . '/app/views/satislar/ekle.php');
$detay    = oku($kok . '/app/views/satislar/detay.php');
$duzenle  = oku($kok . '/app/views/satislar/duzenle.php');
$css      = oku($kok . '/public/css/panel-ui.css');
$js       = oku($kok . '/public/js/panel-ui.js');
kontrol('Kaynak dosyalar okunabildi', $router !== '' && $rbac !== '' && $satis !== '' && $irsCtrl !== ''
    && $numCtrl !== '' && $layout !== '' && $indexHam !== '' && $css !== '' && $js !== '');

$index = (string)preg_replace('/<!--.*?-->/s', '', $indexHam);

// ─────────────────────────────────────────────────────────────────────────
// 1) Rotalar, controller'lar ve yetki
// ─────────────────────────────────────────────────────────────────────────
kontrol("Router: 'irsaliye' → IrsaliyeController", (bool)preg_match("/'irsaliye'\s*=>\s*'IrsaliyeController'/", $router));
kontrol("Router: 'numune' → NumuneController", (bool)preg_match("/'numune'\s*=>\s*'NumuneController'/", $router));
kontrol('Rbac: IrsaliyeController SATIS modülüne bağlı (fail-closed reddedilmez)', (bool)preg_match("/'IrsaliyeController'\s*=>\s*'SATIS'/", $rbac));
kontrol('Rbac: NumuneController SATIS modülüne bağlı (fail-closed reddedilmez)', (bool)preg_match("/'NumuneController'\s*=>\s*'SATIS'/", $rbac));
kontrol('SatisController türetilebilir (final değil)', (bool)preg_match('/^class SatisController extends Controller/m', $satis));
kontrol('SatisController sabit belge tipi alanı var ($sabitTip, varsayılan null)', str_contains($satis, 'protected ?string $sabitTip = null;'));
kontrol("IrsaliyeController SatisController'dan türüyor ve tipi 'irsaliye'",
    (bool)preg_match('/class IrsaliyeController extends SatisController/', $irsCtrl) && str_contains($irsCtrl, "protected ?string \$sabitTip = 'irsaliye';"));
kontrol("NumuneController SatisController'dan türüyor ve tipi 'numune'",
    (bool)preg_match('/class NumuneController extends SatisController/', $numCtrl) && str_contains($numCtrl, "protected ?string \$sabitTip = 'numune';"));

// ─────────────────────────────────────────────────────────────────────────
// 2) Liste/ekle belge tipi sayfanın sabit tipinden gelir; eski bağlantılar yönlenir
// ─────────────────────────────────────────────────────────────────────────
preg_match('/public function index\(\): void\s*\{(.*?)\n    \}\n/s', $satis, $m);
$indexGovde = $m[1] ?? '';
kontrol('index() bulundu', $indexGovde !== '');
kontrol('index() belge tipini $sabitTip\'ten alıyor (Satışlar: yalnızca fatura/perakende)',
    str_contains($indexGovde, "\$belgeTipi = \$this->sabitTip ?? (\$tipParam === 'perakende' ? 'perakende' : 'satis');"));
kontrol('index() eski /satis?tip=irsaliye|numune bağlantısını yönlendiriyor', str_contains($indexGovde, '$this->eskiTipBaglantisiniYonlendir();'));
preg_match('/public function ekle\(\): void\s*\{(.*?)\n    \}\n/s', $satis, $m);
$ekleGovde = $m[1] ?? '';
kontrol("ekle() eski /satis/ekle?tip=… bağlantısını /{tip}/ekle'ye yönlendiriyor", str_contains($ekleGovde, "\$this->eskiTipBaglantisiniYonlendir('/ekle');"));
kontrol('Eski bağlantı yönlendirmesi yalnızca Satışlar sayfasında ve yalnızca irsaliye/numune için',
    (bool)preg_match("/function eskiTipBaglantisiniYonlendir.*?if \(\\\$this->sabitTip !== null \|\| !in_array\(\\\$tip, \['irsaliye', 'numune'\], true\)\)/s", $satis));
kontrol('listeYolu(): irsaliye/numune kendi yoluna, diğerleri satis\'e',
    (bool)preg_match("/function listeYolu\(\?string \\\$belgeTipi\): string\s*\{\s*return in_array\(\\\$belgeTipi, \['irsaliye', 'numune'\], true\) \? \\\$belgeTipi : 'satis';/", $satis));
kontrol("Kayıttan sonra irsaliye → /irsaliye, numune → /numune",
    (bool)preg_match("/'irsaliye'\s*=>\s*'irsaliye',\s*'proforma'\s*=>\s*'teklif',\s*'numune'\s*=>\s*'numune',/", $satis));
kontrol('Onay/iptal/sil sonrası belge kendi sayfasına dönüyor (3 yer)',
    substr_count($satis, "\$this->redirect(self::listeYolu(\$f['belge_tipi'] ?? null));") === 3);
kontrol('Artık hiçbir yönlendirme satis?tip=irsaliye|numune üretmiyor',
    !str_contains($satis, "'satis?tip=irsaliye'") && !str_contains($satis, "'satis?tip=numune'") && !str_contains($satis, "'?tip=' . \$f['belge_tipi']"));
kontrol('Detay/düzenle ekranlarında sidebar belge tipinin sayfasını işaretliyor',
    substr_count($satis, "'activeMenu'  => self::menuAnahtari(\$f['belge_tipi'] ?? null) ?? '',") === 2);

// ─────────────────────────────────────────────────────────────────────────
// 3) Satışlar sayfasında sekme yok; filtre/sayfalama sayfanın kendi yolunda
// ─────────────────────────────────────────────────────────────────────────
kontrol('Satışlar listesinde Faturalar/İrsaliyeler/Numuneler sekme şeridi yok',
    !str_contains($index, '<div class="tab-scroll"') && !str_contains($index, '/satis?tip=irsaliye') && !str_contains($index, '/satis?tip=numune'));
kontrol('Liste view sayfa yolunu belge tipinden türetiyor ($listeYolu)',
    str_contains($index, "\$listeYolu = ['irsaliye' => 'irsaliye', 'numune' => 'numune'][\$belgeTipi] ?? 'satis';"));
kontrol('Filtre formu sayfanın kendi yoluna gönderiyor', str_contains($index, 'action="<?= BASE_URL ?>/<?= $listeYolu ?>" id="filterForm"'));
kontrol('Dönem ve sayfalama bağlantıları sayfanın kendi yolunda', substr_count($index, 'BASE_URL ?>/<?= $listeYolu ?>?<?= $qStr(') === 2);
kontrol('İrsaliyeler/Numuneler "ekle" butonları kendi ekle ekranlarına gidiyor',
    str_contains($index, 'BASE_URL ?>/irsaliye/ekle"') && str_contains($index, 'BASE_URL ?>/numune/ekle"'));
kontrol('Ekle ekranının breadcrumb/Geri Dön bağlantısı kendi listesine gidiyor',
    str_contains($ekle, "'liste' => BASE_URL . '/irsaliye'") && str_contains($ekle, "'liste' => BASE_URL . '/numune'"));
kontrol('Detay "Geri Dön" irsaliye/numune için kendi listesine gidiyor',
    str_contains($detay, "['irsaliye' => 'irsaliye', 'numune' => 'numune'][\$fatura['belge_tipi'] ?? ''] ?? 'satis'"));
kontrol('Düzenle breadcrumb irsaliye/numune için kendi listesine gidiyor',
    str_contains($duzenle, "'irsaliye' => ['/irsaliye',") && str_contains($duzenle, "'numune'   => ['/numune',"));

// ─────────────────────────────────────────────────────────────────────────
// 4) Sidebar: Alışlar → İrsaliyeler → Numuneler → Teklifler
// ─────────────────────────────────────────────────────────────────────────
$posAlis   = strpos($layout, "'key' => 'alislar'");
$posTeklif = strpos($layout, "'key' => 'teklifler'");
$posIrs    = strpos($layout, "'key' => 'irsaliyeler'");
$posNum    = strpos($layout, "'key' => 'numuneler'");
kontrol('Sidebar: İrsaliyeler menüsü /irsaliye', (bool)preg_match("/'key' => 'irsaliyeler', 'ad' => 'İrsaliyeler', 'ikon' => '[^']+', 'url' => '\/irsaliye'/", $layout));
kontrol('Sidebar: Numuneler menüsü /numune', (bool)preg_match("/'key' => 'numuneler', 'ad' => 'Numuneler', 'ikon' => '[^']+', 'url' => '\/numune'/", $layout));
kontrol('Sidebar sırası: Alışlar → İrsaliyeler → Numuneler → Teklifler',
    $posAlis !== false && $posTeklif !== false && $posIrs !== false && $posNum !== false
        && $posAlis < $posIrs && $posIrs < $posNum && $posNum < $posTeklif);
kontrol('Sidebar: İrsaliyeler/Numuneler SATIS_VIEW yetkisine bağlı',
    str_contains($layout, "'irsaliyeler' => 'SATIS_VIEW', 'numuneler' => 'SATIS_VIEW'"));
kontrol('Sidebar: /irsaliye ve /numune yolları kendi menü öğesini aktif yapıyor',
    str_contains($layout, "'irsaliye' => 'irsaliyeler',") && str_contains($layout, "'numune' => 'numuneler',"));

// ─────────────────────────────────────────────────────────────────────────
// 5) Sol boşluk ve daraltılabilir kenar çubuğu
// ─────────────────────────────────────────────────────────────────────────
kontrol('CSS: sidebar menü listesi Bootstrap ul padding/margin\'inden arındırılmış',
    (bool)preg_match('/\.sidebar-nav ul\s*\{[^}]*padding-left:\s*0[^}]*margin:\s*0/s', $css));
kontrol('CSS: daraltılmış genişlik değişkeni tanımlı (--sidebar-w-dar)', (bool)preg_match('/--sidebar-w-dar:\s*\d+px/', $css));
kontrol('CSS: daraltılmışken içerik daraltılmış genişliğe göre kayıyor',
    (bool)preg_match('/body\.sidebar-dar \.main-wrap\s*\{\s*margin-left:\s*var\(--sidebar-w-dar\)/', $css));
kontrol('CSS: daraltılmışken yalnızca ikonlar kalıyor (metin/ok/alt menü gizli)',
    str_contains($css, 'body.sidebar-dar .sidebar:not(:hover) .nav-txt')
        && str_contains($css, 'body.sidebar-dar .sidebar:not(:hover) .nav-caret')
        && str_contains($css, 'body.sidebar-dar .sidebar:not(:hover) .nav-group'));
kontrol('CSS: daraltma yalnızca masaüstü kenar çubuğunu etkiliyor (mobil margin-left:0 !important korunuyor)',
    (bool)preg_match('/@media \(max-width: 767\.98px\)\s*\{.*?\.main-wrap\s*\{\s*margin-left:\s*0 !important;/s', $css));
kontrol('Layout: daralt/genişlet düğmesi kenar çubuğunun en üstünde (üst barda değil)',
    (bool)preg_match('/<aside class="sidebar">\s*<div class="sidebar-head">.*?class="icon-btn sidebar-toggle js-sidebar-toggle".*?<\/aside>/s', $layout)
        && !preg_match('/<header class="top-bar">.*?js-sidebar-toggle.*?<\/header>/s', $layout));
kontrol('Layout: tercih çerezden okunup <body class="sidebar-dar"> sunucuda basılıyor (titreme yok)',
    str_contains($layout, "\$sidebarDar = (\$_COOKIE['nym_sidebar'] ?? '') === 'dar';")
        && str_contains($layout, "<?= \$sidebarDar ? ' class=\"sidebar-dar\"' : '' ?>"));
kontrol('JS: düğme sidebar-dar sınıfını değiştirip tercihi çereze yazıyor',
    str_contains($js, "document.body.classList.toggle('sidebar-dar')") && str_contains($js, "document.cookie = 'nym_sidebar='"));

// ─────────────────────────────────────────────────────────────────────────
// Rapor
// ─────────────────────────────────────────────────────────────────────────
$basarisiz = array_filter($sonuclar, static fn($s) => !$s['ok']);
echo "=== İrsaliyeler/Numuneler ayrı sayfa + kenar çubuğu regresyon testi ===\n\n";
foreach ($sonuclar as $s) {
    echo ($s['ok'] ? '  [OK]   ' : '  [FAIL] ') . $s['ad'] . ($s['ok'] || $s['detay'] === '' ? '' : ' — ' . $s['detay']) . "\n";
}
echo "\n";
if ($basarisiz) {
    echo 'FAILED - ' . count($basarisiz) . ' / ' . count($sonuclar) . " kontrol başarısız.\n";
    exit(1);
}
echo 'PASSED - ' . count($sonuclar) . " kontrolün tamamı geçti.\n";
exit(0);
