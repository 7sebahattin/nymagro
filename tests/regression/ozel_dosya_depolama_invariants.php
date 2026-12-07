<?php
/**
 * Regresyon testi: hassas dosyaların özel depolanması (K3 + Y2).
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/ozel_dosya_depolama_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * NEDEN VAR
 *  - K3: NakitController::storePdf göreli 'public/uploads/...' yoluyla
 *    public/public/uploads altına yazıyor, deploy siliyor, girişsiz indiriliyordu.
 *  - Y2: Cari dokümanları / masraf belgeleri public/uploads altındaydı (girişsiz
 *    erişim) ve masraf dosya adı uniqid() (tahmin edilebilir) idi.
 *
 * Bu test DB gerektirmez: statik kaynak kontrolleri + OzelDosya'nın yol
 * çözümleme/sunum güvenliği için küçük dinamik denemeler.
 */

$kok = dirname(__DIR__, 2);
$basarisiz = 0;
function kontrol(string $ad, bool $kosul): void
{
    global $basarisiz;
    echo ($kosul ? 'PASSED' : 'FAILED') . ' - ' . $ad . "\n";
    if (!$kosul) {
        $basarisiz++;
    }
}
function oku(string $yol): string
{
    global $kok;
    return (string)file_get_contents($kok . '/' . $yol);
}
/** Yorumları at: yorumdaki açıklamalar yanlış alarm vermesin. */
function kodOnly(string $src): string
{
    $out = '';
    foreach (token_get_all($src) as $t) {
        if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $out .= is_array($t) ? $t[1] : $t;
    }
    return $out;
}

$oz       = oku('app/core/OzelDosya.php');
$dokuman  = kodOnly(oku('app/controllers/DokumanController.php'));
$masraf   = kodOnly(oku('app/controllers/MasrafController.php'));
$nakit    = kodOnly(oku('app/controllers/NakitController.php'));
$detayV   = oku('app/views/nakit/gelen_efaturalar/detay.php');
$cariV    = oku('app/views/dokuman/cari.php');
$gef      = kodOnly(oku('app/models/GelenEFatura.php'));

// ── Depo altyapısı ──
kontrol('OzelDosya: kök ROOT_PATH/storage/private (web kökü dışı)',
    str_contains($oz, "'storage' . DIRECTORY_SEPARATOR . 'private'") && str_contains($oz, 'ROOT_PATH'));
kontrol('OzelDosya: rastgele ad bin2hex(random_bytes(16))', str_contains($oz, 'bin2hex(random_bytes(16))'));
kontrol('OzelDosya: klasörler 0750', str_contains($oz, '0750'));
kontrol('OzelDosya: realpath ile kök dışına çıkış engeli', substr_count($oz, 'realpath(') >= 3 && str_contains($oz, 'icinde('));
kontrol("OzelDosya: '..' segmenti reddedilir", str_contains($oz, "'..'"));
kontrol('OzelDosya: Content-Type finfo ile', str_contains($oz, 'finfo_open') && str_contains($oz, "header('Content-Type: '"));
kontrol('OzelDosya: X-Content-Type-Options: nosniff', str_contains($oz, 'X-Content-Type-Options: nosniff'));
kontrol('OzelDosya: Content-Disposition inline/attachment ayrımı', str_contains($oz, "'inline'") && str_contains($oz, "'attachment'"));
kontrol('OzelDosya: dosya adı kontrol karakterlerinden temizlenir (header injection)', str_contains($oz, '\\x00-\\x1f'));
kontrol('OzelDosya: readfile ile sunum', str_contains($oz, 'readfile('));

$ht = oku('storage/.htaccess');
kontrol('storage/.htaccess: Require all denied', str_contains($ht, 'Require all denied'));
kontrol('storage/.htaccess: eski Apache için Deny from all', str_contains($ht, 'Deny from all'));
kontrol('.gitignore: storage/private/', (bool)preg_match('~^storage/private/\s*$~m', oku('.gitignore')));
$dep = oku('.github/workflows/deploy.yml');
kontrol('deploy.yml exclude: storage/private/**', (bool)preg_match('~^\s+storage/private/\*\*\s*$~m', $dep));
kontrol('deploy.yml exclude: public/public/uploads/** (eski hatalı konum)', (bool)preg_match('~^\s+public/public/uploads/\*\*\s*$~m', $dep));

// ── Üç tür de public/uploads'a yazmaz, uniqid kullanmaz ──
foreach (['DokumanController' => $dokuman, 'MasrafController' => $masraf, 'NakitController' => $nakit] as $ad => $src) {
    kontrol("$ad: OzelDosya kullanır", str_contains($src, 'OzelDosya::'));
    kontrol("$ad: move_uploaded_file doğrudan çağrılmaz (depo üzerinden)", !str_contains($src, 'move_uploaded_file'));
}
kontrol("DokumanController: 'uploads' yoluna yazmaz", !preg_match("~'uploads'|uploads/~", $dokuman));
kontrol("MasrafController: 'masraflar' uploads yoluna yazmaz", !preg_match("~'uploads'~", $masraf) && !str_contains($masraf, 'uploads/masraflar'));
kontrol("NakitController: göreli 'public/uploads' yolu yok", !str_contains($nakit, 'public/uploads'));
kontrol('NakitController: storePdf özel depoya yazar', (bool)preg_match('~function storePdf.*?OzelDosya::kaydet\(.*?TUR_EFATURA~s', $nakit));
kontrol('MasrafController: uniqid ile dosya adı yok', !str_contains($masraf, 'uniqid('));
kontrol('DokumanController: uniqid ile dosya adı yok', !str_contains($dokuman, 'uniqid('));
kontrol('NakitController: uniqid ile dosya adı yok', !str_contains($nakit, 'uniqid('));

// ── İndirme uçları ──
kontrol('DokumanController::indir: OzelDosya::sun', (bool)preg_match('~function indir\(.*?OzelDosya::sun\(~s', $dokuman));
kontrol('DokumanController::indir: cari modülü izni (MUSTERI_VIEW/TEDARIKCI_VIEW)',
    str_contains($dokuman, "'MUSTERI_VIEW'") && str_contains($dokuman, "'TEDARIKCI_VIEW'"));
kontrol('CariDokuman::getir: company_id süzer', (bool)preg_match('~function getir.*?company_id|d\.company_id = :cid~s', oku('app/models/CariDokuman.php')));
kontrol('MasrafController::belgeIndir: OzelDosya::sun', (bool)preg_match('~function belgeIndir\(.*?OzelDosya::sun\(~s', $masraf));
kontrol('Masraf::belgeGetir: company_id süzer', (bool)preg_match('~function belgeGetir.*?b\.company_id = :cid~s', oku('app/models/Masraf.php')));
kontrol("NakitController: 'pdf' alt aksiyonu match'te", str_contains($nakit, "'pdf' => \$this->gelenEFaturaPdfIndir("));
kontrol('NakitController::gelenEFaturaPdfIndir: şirket/dönem süzen detay() + OzelDosya::sun',
    (bool)preg_match('~function gelenEFaturaPdfIndir.*?->detay\(.*?OzelDosya::sun\(~s', $nakit));
kontrol("GelenEFatura::detay: company_id + period_id süzer", (bool)preg_match('~function detay\(.*?company_id = :company_id.*?period_id = :period_id~s', $gef));
$rbac = oku('app/core/Rbac.php');
kontrol('Rbac: indirme uçları VIEW izniyle eşlenmiş',
    str_contains($rbac, "'DokumanController::indir'") && str_contains($rbac, "'MasrafController::belgeIndir'"));

// ── Görünümler: doğrudan /uploads bağlantısı yok ──
kontrol('e-fatura detay: PDF bağlantısı indirme ucuna', str_contains($detayV, '/nakit/gelen-e-faturalar/pdf/'));
kontrol('e-fatura detay: doğrudan pdf_path bağlantısı yok', !preg_match("~BASE_URL \. '/' \. htmlspecialchars\(\\\$fatura\['pdf_path'\]\)~", $detayV));
kontrol('cari döküman görünümü: /dokuman/indir ucu, /uploads yok', str_contains($cariV, '/dokuman/indir/') && !str_contains($cariV, '/uploads/'));

// ── Göç aracı ──
$goc = oku('tools/ozel_dosya_goc.php');
kontrol('göç aracı: yalnızca CLI', str_contains($goc, "PHP_SAPI !== 'cli'"));
kontrol('göç aracı: varsayılan dry-run, --uygula ile gerçek', str_contains($goc, "'--uygula'") && str_contains($goc, 'DRY-RUN'));
kontrol('göç aracı: üç tür (cari/masraf/e-fatura)',
    str_contains($goc, 'cari_dokumanlar') && str_contains($goc, 'masraf_belgeler') && str_contains($goc, 'gelen_efaturalar'));

// ── Dinamik: OzelDosya yol çözümleme güvenliği ──
define('ROOT_PATH', sys_get_temp_dir() . '/ozel_dosya_test_' . getmypid());
require_once $kok . '/app/core/OzelDosya.php';
$kd = OzelDosya::kok() . '/cari-dokumanlar/1/2';
mkdir($kd, 0750, true);
file_put_contents($kd . '/a.pdf', '%PDF-1.4');
file_put_contents(ROOT_PATH . '/gizli.txt', 'sir');
mkdir(ROOT_PATH . '/public/uploads/cari-dokumanlar/9', 0750, true);
file_put_contents(ROOT_PATH . '/public/uploads/cari-dokumanlar/9/eski.pdf', '%PDF-1.4');
mkdir(ROOT_PATH . '/public/public/uploads/gelen-efaturalar', 0750, true);
file_put_contents(ROOT_PATH . '/public/public/uploads/gelen-efaturalar/k3.pdf', '%PDF-1.4');
mkdir(ROOT_PATH . '/public/uploads/site', 0750, true);
file_put_contents(ROOT_PATH . '/public/uploads/site/logo.png', 'x');

kontrol('coz: özel depodaki dosya bulunur', OzelDosya::coz('cari-dokumanlar/1/2/a.pdf', OzelDosya::TUR_CARI) !== null);
kontrol("coz: '..' ile kök dışına çıkış reddedilir", OzelDosya::coz('cari-dokumanlar/../../gizli.txt', OzelDosya::TUR_CARI) === null);
kontrol('coz: tür sınırı dışı yol reddedilir', OzelDosya::coz('cari-dokumanlar/1/2/a.pdf', OzelDosya::TUR_MASRAF) === null);
kontrol('coz: eski konum (uploads/...) bulunur', OzelDosya::coz('uploads/cari-dokumanlar/9/eski.pdf', OzelDosya::TUR_CARI) !== null);
kontrol('coz: eski konum (public/uploads/...) bulunur', OzelDosya::coz('public/uploads/cari-dokumanlar/9/eski.pdf', OzelDosya::TUR_CARI) !== null);
kontrol('coz: K3 konumu (public/public/uploads/...) bulunur', OzelDosya::coz('public/uploads/gelen-efaturalar/k3.pdf', OzelDosya::TUR_EFATURA) !== null);
kontrol('coz: site görseli üç türün dışında olduğundan sunulamaz', OzelDosya::coz('public/uploads/site/logo.png', OzelDosya::TUR_CARI) === null);
kontrol('coz: eskiDahil=false eski konuma bakmaz', OzelDosya::coz('uploads/cari-dokumanlar/9/eski.pdf', OzelDosya::TUR_CARI, false) === null);
kontrol('coz: mutlak yol / boş yol / NUL reddedilir',
    OzelDosya::coz('/etc/passwd', OzelDosya::TUR_CARI) === null && OzelDosya::coz('', OzelDosya::TUR_CARI) === null
    && OzelDosya::coz("cari-dokumanlar/1\0/a.pdf", OzelDosya::TUR_CARI) === null);

// Temizlik
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT_PATH, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $f) {
    $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
}
rmdir(ROOT_PATH);

echo $basarisiz === 0 ? "\nTüm kontroller PASSED\n" : "\n$basarisiz kontrol FAILED\n";
exit($basarisiz === 0 ? 0 : 1);
