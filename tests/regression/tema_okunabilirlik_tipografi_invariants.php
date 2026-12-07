<?php
/**
 * Regresyon testi — Tema okunabilirliği, WCAG kontrastı ve tek tip yazı tipi
 * ---------------------------------------------------------------------------
 * Doğrulanan kurallar:
 *  1) Tüm site (panel, giriş, kurumsal web) tek standart yazı tipini (Inter)
 *     kullanır; Playfair Display / DM Sans / Manrope karışıklığı geri dönmez.
 *  2) Koyu (:root) ve açık (body[data-theme="acik"]) temalarda birincil
 *     (--text), ikincil (--text2) ve yardımcı (--muted) metin renkleri,
 *     --card-bg ve --surface-2 üzerinde WCAG AAA (>= 7.0:1) kontrast sağlar.
 *  3) Anlamsal durum renkleri (--success, --danger, --warning, --info) her iki
 *     temada da --card-bg üzerinde WCAG AA (>= 4.5:1) kontrast sağlar.
 *  4) Tema güvenliği tarayıcısı (tests/mobile/tema_tarayici.php) 0 bulgu verir.
 */

declare(strict_types=1);

$kok = dirname(__DIR__, 2);
$basarili = 0;
$basarisiz = 0;

function kontrol(string $ad, bool $kosul, string $detay = ''): void
{
    global $basarili, $basarisiz;
    if ($kosul) {
        $basarili++;
        echo "  [OK]   {$ad}\n";
    } else {
        $basarisiz++;
        echo "  [FAIL] {$ad}" . ($detay !== '' ? " — {$detay}" : '') . "\n";
    }
}

function parlaklik(string $hex): float
{
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    $f = static function (int $v): float {
        $s = $v / 255;
        return $s <= 0.03928 ? $s / 12.92 : pow(($s + 0.055) / 1.055, 2.4);
    };
    return 0.2126 * $f((int)hexdec(substr($hex, 0, 2)))
         + 0.7152 * $f((int)hexdec(substr($hex, 2, 2)))
         + 0.0722 * $f((int)hexdec(substr($hex, 4, 2)));
}

function kontrast(string $hexA, string $hexB): float
{
    $l1 = parlaklik($hexA);
    $l2 = parlaklik($hexB);
    return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
}

function bloktanDegiskenler(string $css, string $seciciDeseni): array
{
    if (!preg_match($seciciDeseni, $css, $m)) {
        return [];
    }
    $sonuc = [];
    if (preg_match_all('/(--[a-z0-9-]+)\s*:\s*(#[0-9a-fA-F]{3,6})\b/', $m[1], $mm, PREG_SET_ORDER)) {
        foreach ($mm as $satir) {
            $sonuc[$satir[1]] = strtolower($satir[2]);
        }
    }
    return $sonuc;
}

echo "=== Tema okunabilirliği & tek tip yazı tipi regresyon testi ===\n";

$css = (string)file_get_contents($kok . '/public/css/panel-ui.css');
$mainLayout = (string)file_get_contents($kok . '/app/views/layout/main.php');
$loginView  = (string)file_get_contents($kok . '/app/views/auth/login.php');
$webLayout  = (string)file_get_contents($kok . '/app/views/web/layout.php');

// 1) Tek standart yazı tipi (Inter)
kontrol('main.php yalnızca Inter yazı tipini yüklüyor',
    str_contains($mainLayout, 'family=Inter') && !preg_match('/Playfair|DM\+Sans|DM Sans|Manrope/i', $mainLayout));
kontrol('auth/login.php yalnızca Inter yazı tipini yüklüyor',
    str_contains($loginView, 'family=Inter') && !preg_match('/Playfair|DM\+Sans|DM Sans|Manrope/i', $loginView));
kontrol('web/layout.php yalnızca Inter yazı tipini kullanıyor',
    str_contains($webLayout, 'family=Inter') && !preg_match('/Playfair|DM\+Sans|DM Sans|Manrope/i', $webLayout));
kontrol('panel-ui.css Playfair Display veya DM Sans içermiyor',
    !preg_match('/Playfair|DM Sans|Manrope/i', $css));
kontrol('panel-ui.css --font-sans değişkenini Inter ile tanımlıyor',
    (bool)preg_match("/--font-sans\s*:\s*'Inter'/", $css));

// 2) Koyu ve açık tema renk değişkenlerini ayrıştır ve WCAG kontrastını doğrula
$koyu = bloktanDegiskenler($css, '/:root\s*\{([^}]*)\}/s');
$acik = bloktanDegiskenler($css, '/body\[data-theme="acik"\]\s*\{([^}]*)\}/s');

kontrol('Koyu tema temel renk değişkenleri tanımlı',
    isset($koyu['--card-bg'], $koyu['--surface-2'], $koyu['--text'], $koyu['--text2'], $koyu['--muted']));
kontrol('Açık tema temel renk değişkenleri tanımlı',
    isset($acik['--card-bg'], $acik['--surface-2'], $acik['--text'], $acik['--text2'], $acik['--muted']));

foreach (['koyu' => $koyu, 'acik' => $acik] as $temaAdi => $palet) {
    if (empty($palet)) {
        continue;
    }
    foreach (['--text', '--text2', '--muted'] as $tok) {
        $cCard = kontrast($palet[$tok], $palet['--card-bg']);
        $cSurf = kontrast($palet[$tok], $palet['--surface-2']);
        kontrol(
            sprintf('%s tema %s kontrastı >= 7.0 (card=%.2f, surface-2=%.2f)', $temaAdi, $tok, $cCard, $cSurf),
            $cCard >= 7.0 && $cSurf >= 7.0
        );
    }
    foreach (['--success', '--danger', '--warning', '--info'] as $tok) {
        $cCard = kontrast($palet[$tok], $palet['--card-bg']);
        kontrol(
            sprintf('%s tema %s kontrastı >= 4.5 (card=%.2f)', $temaAdi, $tok, $cCard),
            $cCard >= 4.5
        );
    }
}

// 3) Tema tarayıcısı 0 bulgu vermeli
$tarayiciCikti = shell_exec('php ' . escapeshellarg($kok . '/tests/mobile/tema_tarayici.php') . ' --json');
$tarayiciJson = json_decode((string)$tarayiciCikti, true);
$bulguSayisi = is_array($tarayiciJson['bulgular'] ?? null) ? count($tarayiciJson['bulgular']) : -1;
kontrol('tema_tarayici.php sıfır bulgu bildiriyor', $bulguSayisi === 0, "bulgu sayısı: {$bulguSayisi}");

echo "\nToplam: " . ($basarili + $basarisiz) . " | Başarılı: {$basarili} | Başarısız: {$basarisiz}\n";
if ($basarisiz > 0) {
    echo "FAILED\n";
    exit(1);
}
echo "PASSED - Tüm tema okunabilirliği ve tipografi kontrolleri geçti.\n";
