<?php
/**
 * Dağıtım sonrası OPcache sıfırlama ucu
 * --------------------------------------------------------
 * Paylaşımlı sunucuda PHP OPcache, FTP ile ÜZERİNE YAZILAN .php dosyalarının
 * eski derlenmiş hâllerini bir süre çalıştırmaya devam ediyor (yeni eklenen
 * dosyalar ise hemen taze derleniyor). Sonuç: yeni ve eski kod karışıp
 * "Class IrsaliyeController cannot extend final class SatisController" gibi
 * hatalar. (Önceki örnek: e7c0770, UrunController OPcache koruması.)
 *
 * Canlıya Al (FTP) akışı her gerçek yüklemede rastgele bir anahtar üretip
 * app/deploy-anahtar.txt olarak sunucuya gönderir, yüklemeden hemen sonra da
 * bu uca POST ile o anahtarı yollar. Anahtar doğruysa OPcache tamamen
 * sıfırlanır ve uygulamadaki tüm .php dosyaları ayrıca tek tek geçersiz
 * kılınır (opcache_reset yalnızca "bekleyen" sıfırlama planlar;
 * opcache_invalidate ise anında etkilidir).
 *
 * Bu dosya bilerek Router/oturum/veritabanı dışındadır: hiçbir uygulama
 * dosyasını include etmez, böylece eski (önbellekteki) koddan etkilenmez.
 * app/ dizini web'e kapalı olduğu için anahtar dosyası dışarıdan okunamaz.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$cevap = static function (int $kod, array $veri): void {
    http_response_code($kod);
    echo json_encode($veri, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    $cevap(405, ['ok' => false, 'hata' => 'Yalnızca POST.']);
}

$kok = dirname(__DIR__);
$beklenen = trim((string)@file_get_contents($kok . '/app/deploy-anahtar.txt'));
$gelen = (string)($_POST['anahtar'] ?? '');
// Anahtar en az 32 karakter olmalı: boş/eksik dosya hiçbir zaman eşleşmesin.
if (strlen($beklenen) < 32 || !hash_equals($beklenen, $gelen)) {
    $cevap(403, ['ok' => false, 'hata' => 'Yetkisiz.']);
}

if (!function_exists('opcache_get_status')) {
    $cevap(200, ['ok' => true, 'opcache' => 'yok', 'not' => 'OPcache eklentisi yüklü değil — sıfırlanacak bir şey yok.']);
}

$durum = @opcache_get_status(false);
$etkin = is_array($durum) && !empty($durum['opcache_enabled']);

// Uygulamadaki tüm .php dosyalarını anında geçersiz kıl.
$gecersiz = 0;
$basarisiz = 0;
foreach (['app', 'public'] as $dizin) {
    $yol = $kok . DIRECTORY_SEPARATOR . $dizin;
    if (!is_dir($yol)) {
        continue;
    }
    $gezgin = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($yol, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($gezgin as $dosya) {
        if ($dosya->isFile() && strtolower($dosya->getExtension()) === 'php') {
            if (function_exists('opcache_invalidate') && @opcache_invalidate($dosya->getPathname(), true)) {
                $gecersiz++;
            } else {
                $basarisiz++;
            }
        }
    }
}

$sifirlandi = function_exists('opcache_reset') ? (bool)@opcache_reset() : false;

$cevap(200, [
    'ok'         => true,
    'opcache'    => $etkin ? 'etkin' : 'kapalı',
    'sifirlandi' => $sifirlandi,
    'gecersiz'   => $gecersiz,
    'onbellekte_olmayan' => $basarisiz,
]);
