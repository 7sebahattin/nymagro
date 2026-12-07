<?php
/**
 * Regresyon testi: Fatura iptal/sil aksiyonları try/catch içinde.
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/fatura_iptal_sil_hata_yonetimi_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * NEDEN VAR
 * Fatura::iptalEt() ve Fatura::sil() stok geri alma başarısız olursa artık
 * istisna fırlatıyor. Kontrolcülerdeki çağrılar try/catch dışındaydı; istisna
 * yakalanmadığı için kullanıcı genel 500 hata sayfasını görüyordu. Çağrılar
 * try bloğuna alındı: hata durumunda kullanıcıya "Fatura iptal edilemedi." /
 * "Fatura silinemedi." hata mesajı (kullaniciHataMesaji ile, ham DB mesajı
 * olmadan) ve aynı sayfaya yönlendirme yapılır; başarı mesajı yalnızca işlem
 * başarılıysa gösterilir.
 *
 * Bu test statik bir kontroldür (veritabanı gerektirmez): kontrolcü
 * kaynağındaki her $this->fatura->iptalEt( / ->sil( çağrısının bir try
 * bloğunun içinde ve bir catch (Throwable) ile eşleşmiş olduğunu doğrular.
 */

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
    return $icerik === false ? '' : $icerik;
}

$hedefler = [
    'SatisController' => $kok . '/app/controllers/SatisController.php',
    'AlisController'  => $kok . '/app/controllers/AlisController.php',
    'TeklifController' => $kok . '/app/controllers/TeklifController.php',
];

// Korunan her çağrı: "$this->fatura->iptalEt(...)" veya "$this->fatura->sil(...)"
$cagriDesen = '/\$this->fatura->(?:iptalEt|sil)\s*\(/';
// Çağrının try bloğu içinde olduğu ve bir catch (Throwable) ile eşlendiği desen
$sarmalDesen = '/try\s*\{\s*\$this->fatura->(?:iptalEt|sil)\s*\([^;]*;.*?\}\s*catch\s*\(\s*\\\\?Throwable\s+\$e\s*\)/s';

foreach ($hedefler as $ad => $yol) {
    $kaynak = oku($yol);
    kontrol("{$ad} kaynağı okunabildi", $kaynak !== '');

    $toplam = preg_match_all($cagriDesen, $kaynak);
    $sarili = preg_match_all($sarmalDesen, $kaynak);

    kontrol(
        "{$ad}: fatura iptal/sil çağrıları try/catch içinde (çağrı={$toplam}, sarılı={$sarili})",
        $toplam === $sarili,
        'try bloğu dışında kalan iptalEt/sil çağrısı var — istisna kullanıcıya 500 olarak döner'
    );
}

// Sarmalanan catch bloklarının kullanıcıya hata mesajı göstermesi
$satisKaynak = oku($kok . '/app/controllers/SatisController.php');
$alisKaynak  = oku($kok . '/app/controllers/AlisController.php');

foreach (['SatisController' => $satisKaynak, 'AlisController' => $alisKaynak] as $ad => $kaynak) {
    kontrol(
        "{$ad}: iptal hatasında 'Fatura iptal edilemedi.' mesajı kullanılıyor",
        (bool)preg_match('/kullaniciHataMesaji\(\$e,\s*\'Fatura iptal edilemedi\.\'\)/', $kaynak),
        'iptal hata mesajı eksik veya değişmiş'
    );
    kontrol(
        "{$ad}: silme hatasında 'Fatura silinemedi.' mesajı kullanılıyor",
        (bool)preg_match('/kullaniciHataMesaji\(\$e,\s*\'Fatura silinemedi\.\'\)/', $kaynak),
        'silme hata mesajı eksik veya değişmiş'
    );
    kontrol(
        "{$ad}: catch bloğu hata flash'ı ham \$e->getMessage() göstermiyor",
        !preg_match('/setFlash\(\'error\',\s*\$e->getMessage\(\)\)/', $kaynak),
        'kullanıcıya ham DB/istisna mesajı gösteriliyor'
    );
}

// ─────────────────────────────────────────────────────────────────────────
// Rapor
// ─────────────────────────────────────────────────────────────────────────
$gecen = array_values(array_filter($sonuclar, static fn(array $s): bool => $s['ok']));
$kalan = array_values(array_filter($sonuclar, static fn(array $s): bool => !$s['ok']));

echo "=== Fatura iptal/sil hata yönetimi regresyon taraması ===\n";
echo 'Kontrol sayısı: ' . count($sonuclar) . "\n\n";

foreach ($sonuclar as $s) {
    echo ($s['ok'] ? '  [OK]   ' : '  [HATA] ') . $s['ad'] . "\n";
    if (!$s['ok'] && $s['detay'] !== '') {
        echo '         → ' . $s['detay'] . "\n";
    }
}
echo "\n";

if (empty($kalan)) {
    echo 'PASSED - ' . count($gecen) . " kontrolün tamamı geçti.\n";
    exit(0);
}

echo 'FAILED - ' . count($kalan) . ' kontrol başarısız (' . count($gecen) . " geçti).\n";
exit(1);
