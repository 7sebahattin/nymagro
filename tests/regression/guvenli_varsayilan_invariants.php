<?php
/**
 * Regresyon testi: güvenli varsayılan kurulum (Y1).
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/guvenli_varsayilan_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * Korunan davranış:
 *  - config.example.php varsayılanı APP_ENV = 'production' (development değil).
 *  - Kodda sabit varsayılan yönetici şifresi YOK; ilk şifre
 *    NYM_ADMIN_INITIAL_PASSWORD (>= 8 karakter) veya rastgele üretilir.
 *  - Rastgele şifreyle açılan admin için users.must_change_password akışı:
 *    kolon, seed değeri, requireLogin yönlendirmesi, ProfilController sıfırlama.
 */

$kok = dirname(__DIR__, 2);
$sonuc = [];
$kontrol = static function (string $ad, bool $ok, string $detay = '') use (&$sonuc): void {
    $sonuc[] = ['ad' => $ad, 'ok' => $ok, 'detay' => $detay];
};
$oku = static fn(string $yol): string => (string)@file_get_contents($kok . '/' . $yol);

$cfg   = $oku('app/config/config.example.php');
$guard = $oku('app/core/AuthGuard.php');
$prof  = $oku('app/controllers/ProfilController.php');

$kontrol("config.example APP_ENV 'production'",
    (bool)preg_match("/define\\(\\s*'APP_ENV'\\s*,\\s*'production'\\s*\\)/", $cfg)
    && !preg_match("/define\\(\\s*'APP_ENV'\\s*,\\s*'development'/", $cfg));

// 'admin123' app/, public/, config ve KURULUM dışındaki kod yollarında hiç geçmemeli.
$bulunan = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($kok . '/app', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f->isFile() && str_ends_with($f->getFilename(), '.php')
        && !str_ends_with($f->getFilename(), 'config.php')
        && preg_match('/admin123(?![0-9])/i', (string)file_get_contents($f->getPathname()))) {
        $bulunan[] = substr($f->getPathname(), strlen($kok) + 1);
    }
}
$kontrol("app/ altında 'admin123' geçmiyor", $bulunan === [], implode(', ', $bulunan));

$kontrol('ilk şifre NYM_ADMIN_INITIAL_PASSWORD ortam değişkeninden okunuyor',
    str_contains($guard, "getenv('NYM_ADMIN_INITIAL_PASSWORD')") && str_contains($guard, '>= 8'));
$kontrol('ortam değişkeni yoksa generateStrongPassword() kullanılıyor',
    (bool)preg_match('/\\$envKullan\\s*\\?\\s*\\$envPassword\\s*:\\s*self::generateStrongPassword\\(\\)/', $guard));
$kontrol('APP_ENV\'e bağlı sabit şifre dalı yok (isProduction ? ... : sabit)',
    !preg_match('/\\$isProduction\\s*\\?\\s*self::generateStrongPassword/', $guard));
$kontrol('rastgele şifre error_log\'a yazılıyor',
    (bool)preg_match('/if \\(!\\$envKullan\\)\\s*\\{\\s*error_log\\(/', $guard));

$kontrol('must_change_password kolonu ensureUserProfileColumns içinde (TINYINT(1) NOT NULL DEFAULT 0)',
    str_contains($guard, "'must_change_password' => \"ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0\""));
$kontrol('seed: rastgele şifrede 1, ortam şifresinde 0',
    str_contains($guard, "'must_change_password' => \$envKullan ? 0 : 1"));
$kontrol('requireLogin akışı /profil/sifre-degistir\'e yönlendiriyor',
    str_contains($guard, "BASE_URL . '/profil/sifre-degistir'")
    && str_contains($guard, "must_change_password'] ?? 0) === 1"));
$kontrol('yönlendirme döngüsü yok: şifre sayfası ve POST\'u istisna',
    str_contains($guard, "'profil/sifre-degistir'") && str_contains($guard, "'profil/sifre-guncelle'")
    && str_contains($guard, 'sifreDegistirmeIstegiMi()'));
$kontrol('ProfilController başarılı değişimde bayrağı 0 yapıyor',
    (bool)preg_match("/\\['must_change_password'\\s*=>\\s*0\\]/", $prof));

// Yönlendirme istisnası /cikis ve statik dosyaları kapsıyor (requireLogin erken dönüşü).
$kontrol('cikis ve statik dosyalar PUBLIC listelerinde (yönlendirmeden önce döner)',
    str_contains($guard, "'cikis'") && str_contains($guard, "'css', 'js', 'img', 'uploads'"));

$kalan = array_filter($sonuc, static fn($s) => !$s['ok']);
foreach ($sonuc as $s) {
    echo ($s['ok'] ? '  [GEÇTİ] ' : '  [KALDI] ') . $s['ad'] . "\n";
    if (!$s['ok'] && $s['detay'] !== '') {
        echo '         → ' . $s['detay'] . "\n";
    }
}
echo "\n";
if (!$kalan) {
    echo 'PASSED - ' . count($sonuc) . " kontrolün tamamı geçti.\n";
    exit(0);
}
echo 'FAILED - ' . count($kalan) . ' kontrol başarısız (' . (count($sonuc) - count($kalan)) . " geçti).\n";
exit(1);
