<?php
/**
 * Regresyon testi: ürün kartında tip='stoklu' yüzünden stok düşmemesi.
 * Çalıştırma: php tests/regression/urun_tip_stoklu_onarim_invariants.php
 * Veritabanı gerektirmez (davranış + kaynak denetimi).
 *
 * Arka plan: hızlı ürün modalı tip='stoklu' yazıyordu; geçerli değerler
 * 'urun'/'hizmet' olduğundan bu kartlar stok takibi dışında sayılıyor ve
 * numune/satış/irsaliye kaydedilince stok hiç değişmiyordu.
 */
declare(strict_types=1);

$kok = dirname(__DIR__, 2);
require_once $kok . '/app/models/Urun.php';

$basarisiz = [];
function kontrol(string $ad, bool $ok): void
{
    global $basarisiz;
    echo ($ok ? '  [OK]   ' : '  [FAIL] ') . $ad . "\n";
    if (!$ok) {
        $basarisiz[] = $ad;
    }
}
function oku(string $yol): string
{
    global $kok;
    return (string)file_get_contents($kok . '/' . $yol);
}

$urun = oku('app/models/Urun.php');
$ctrl = oku('app/controllers/UrunController.php');

kontrol("Davranış: tip='stoklu' kart stok takipli SAYILMAZ (bu yüzden veri onarımı şart)",
    Urun::stokTakipliSatirMi(['tip' => 'stoklu', 'stok_takibi' => 'normal']) === false);
kontrol("Davranış: tip='urun' kart stok takipli sayılır",
    Urun::stokTakipliSatirMi(['tip' => 'urun', 'stok_takibi' => 'normal']) === true);

kontrol('Urun::__construct() geçersiz tip onarımını çağırıyor',
    (bool)preg_match('/function __construct\(\).*?ensureGecerliTipDegerleri\(\)/s', $urun));
kontrol("Onarım: tip NOT IN ('urun','hizmet') olanları 'urun' yapıyor",
    str_contains($urun, "UPDATE urunler_hizmetler SET tip = 'urun' WHERE tip NOT IN ('urun', 'hizmet')"));
kontrol('Hızlı ürün ekleme varsayılanı artık stoklu değil',
    !str_contains($ctrl, "?? 'stoklu'"));
foreach (['app/views/satislar/ekle.php', 'app/views/satislar/duzenle.php'] as $v) {
    kontrol("$v: modal 'stoklu' değeri göndermiyor", !str_contains(oku($v), 'value="stoklu"'));
}

echo "\n" . ($basarisiz ? 'FAILED - ' . count($basarisiz) . " kontrol başarısız.\n" : "PASSED - tüm kontroller geçti.\n");
exit($basarisiz ? 1 : 0);
