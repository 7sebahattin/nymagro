<?php
/**
 * Regresyon testi: dağıtım sonrası OPcache sıfırlama.
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/opcache_dagitim_sifirlama_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * Olay: PR #50 canlıya alındıktan sonra sunucu, FTP ile üzerine yazılan
 * SatisController/Router/layout dosyalarının ESKİ derlenmiş hâllerini
 * çalıştırmaya devam etti; yeni eklenen IrsaliyeController ise taze derlendi:
 *   "Class IrsaliyeController cannot extend final class SatisController"
 * ve Satışlar'da eski sekmeler görünmeye devam etti.
 *
 * Önlem: Canlıya Al akışı her yüklemede rastgele bir anahtar üretip
 * app/deploy-anahtar.txt olarak gönderir ve yüklemeden sonra
 * public/opcache-sifirla.php'ye POST ederek OPcache'i temizler.
 */

declare(strict_types=1);

$kok = dirname(__DIR__, 2);
$sonuclar = [];
function kontrol(string $ad, bool $gecti): void { global $sonuclar; $sonuclar[] = [$ad, $gecti]; }

$wf  = (string)@file_get_contents($kok . '/.github/workflows/deploy.yml');
$uc  = (string)@file_get_contents($kok . '/public/opcache-sifirla.php');
$gi  = (string)@file_get_contents($kok . '/.gitignore');
$irs = (string)@file_get_contents($kok . '/app/controllers/IrsaliyeController.php');
$num = (string)@file_get_contents($kok . '/app/controllers/NumuneController.php');

// Akış: anahtar FTP'den ÖNCE üretilir, sıfırlama FTP'den SONRA yapılır.
$pAnahtar = strpos($wf, 'name: OPcache sıfırlama anahtarı üret');
$pFtp     = strpos($wf, 'name: Dosyaları gönder');
$pSifirla = strpos($wf, "name: OPcache'i sıfırla");
kontrol('Akış: anahtar üretimi → FTP yüklemesi → OPcache sıfırlama sırası',
    $pAnahtar !== false && $pFtp !== false && $pSifirla !== false && $pAnahtar < $pFtp && $pFtp < $pSifirla);
kontrol('Akış: anahtar rastgele üretiliyor ve log\'da maskeleniyor',
    str_contains($wf, 'openssl rand -hex 32') && str_contains($wf, '::add-mask::$anahtar'));
kontrol('Akış: anahtar app/deploy-anahtar.txt olarak gönderiliyor (app/ web\'e kapalı)',
    str_contains($wf, '> app/deploy-anahtar.txt'));
kontrol('Akış: sıfırlama yalnızca gerçek yüklemede, POST ile ve başarısızsa hata veriyor',
    str_contains($wf, 'if: ${{ !inputs.dry_run }}') && str_contains($wf, '-X POST --data-urlencode "anahtar=$OPCACHE_ANAHTAR"')
        && str_contains($wf, "::error::OPcache sıfırlanamadı"));
kontrol('Akış: anahtar dosyası FTP exclude listesinde DEĞİL (sunucuya gitmeli)',
    !preg_match('/exclude:.*deploy-anahtar/s', $wf));
kontrol('.gitignore: üretilen anahtar dosyası depoya girmiyor', str_contains($gi, 'app/deploy-anahtar.txt'));

// Uç
kontrol('Uç: yalnızca POST kabul ediyor', str_contains($uc, "!== 'POST'") && str_contains($uc, '405'));
kontrol('Uç: anahtarı zamanlamaya dayanıklı karşılaştırıyor ve kısa/boş anahtarı reddediyor',
    str_contains($uc, 'hash_equals($beklenen, $gelen)') && str_contains($uc, 'strlen($beklenen) < 32'));
kontrol('Uç: anahtarı app/deploy-anahtar.txt\'ten düz dosya olarak okuyor', str_contains($uc, "/app/deploy-anahtar.txt'"));
kontrol('Uç: dosyaları anında geçersiz kılıp opcache_reset çağırıyor',
    str_contains($uc, 'opcache_invalidate($dosya->getPathname(), true)') && str_contains($uc, 'opcache_reset()'));
kontrol('Uç: hiçbir uygulama dosyasını include etmiyor (eski koddan etkilenmez)',
    !preg_match('/\b(require|include)(_once)?\b/', (string)preg_replace('#/\*.*?\*/#s', '', $uc)));

// Güvenlik ağı: eski SatisController görülürse fatal yerine tazele
foreach (['IrsaliyeController' => $irs, 'NumuneController' => $num] as $ad => $kaynak) {
    kontrol("{$ad}: eski SatisController'a karşı korumalı (property_exists + EskiKodKorumasi)",
        str_contains($kaynak, "if (!property_exists('SatisController', 'sabitTip'))") && str_contains($kaynak, 'EskiKodKorumasi::tazele('));
    kontrol("{$ad}: sınıf koşullu tanımlanıyor (bağlama kontrolden sonra)",
        str_contains($kaynak, "if (!class_exists('{$ad}', false))"));
}

$basarisiz = array_filter($sonuclar, static fn($s) => !$s[1]);
echo "=== OPcache dağıtım sıfırlama regresyon testi ===\n\n";
foreach ($sonuclar as [$ad, $ok]) {
    echo ($ok ? '  [OK]   ' : '  [FAIL] ') . $ad . "\n";
}
echo "\n";
if ($basarisiz) {
    echo 'FAILED - ' . count($basarisiz) . ' / ' . count($sonuclar) . " kontrol başarısız.\n";
    exit(1);
}
echo 'PASSED - ' . count($sonuclar) . " kontrolün tamamı geçti.\n";
exit(0);
