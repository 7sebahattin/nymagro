<?php
/**
 * Regresyon testi: Müşteri/Tedarikçi silme, kapalı dönemde anlamlı mesaj verir.
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/cari_sil_donem_kilidi_mesaj_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * NEDEN VAR
 * Cari::sil() kapalı/kilitli dönemde TenantContext::assertWritablePeriod()
 * ile RuntimeException fırlatır (O2). MusteriController::sil() ve
 * TedarikciController::sil() bu çağrıyı try/catch dışında yaptığı için
 * kullanıcı "Seçili dönem kapalı..." mesajı yerine genel 500 sayfasını
 * görüyordu. Çağrılar try bloğuna alındı; mesaj kullaniciHataMesaji ile
 * (ham DB ayrıntısı olmadan) gösterilir.
 *
 * Statik kontrol (veritabanı gerektirmez).
 */

$kok = dirname(__DIR__, 2);
$hatalar = 0;
$sayac = 0;

function kontrol(string $ad, bool $gecti): void
{
    global $hatalar, $sayac;
    $sayac++;
    echo ($gecti ? '  [OK]   ' : '  [FAIL] ') . $ad . PHP_EOL;
    if (!$gecti) {
        $hatalar++;
    }
}

/** sil() metodunun gövdesini döndürür (bir sonraki "public function"a kadar). */
function silGovdesi(string $kaynak): string
{
    $bas = strpos($kaynak, 'public function sil(');
    if ($bas === false) {
        return '';
    }
    $son = strpos($kaynak, 'public function ', $bas + 10);
    return substr($kaynak, $bas, $son === false ? null : $son - $bas);
}

foreach (['MusteriController', 'TedarikciController'] as $ad) {
    $kaynak = (string)@file_get_contents($kok . '/app/controllers/' . $ad . '.php');
    $govde  = silGovdesi($kaynak);
    kontrol("{$ad}::sil() bulundu", $govde !== '');

    $cagri = strpos($govde, '$this->cariModel->sil(');
    $try   = strpos($govde, 'try {');
    $catch = strpos($govde, 'catch (Throwable $e)');
    kontrol("{$ad}::sil() içinde cariModel->sil( çağrısı var", $cagri !== false);
    kontrol("{$ad}::sil() çağrısı try bloğu içinde", $try !== false && $cagri !== false && $try < $cagri);
    kontrol("{$ad}::sil() catch (Throwable) çağrıdan sonra", $catch !== false && $cagri !== false && $catch > $cagri);
    kontrol("{$ad}::sil() hata mesajı kullaniciHataMesaji ile", str_contains($govde, 'kullaniciHataMesaji('));
    kontrol("{$ad}::sil() ham getMessage() kullanıcıya gitmiyor", !str_contains($govde, '$e->getMessage()'));
}

$cari = (string)@file_get_contents($kok . '/app/models/Cari.php');
kontrol('Cari::sil() kalıcı silmeden önce dönem kilidini kontrol ediyor', str_contains($cari, "TenantContext::assertWritablePeriod('cariler')"));

if ($hatalar === 0) {
    echo "PASSED - {$sayac} kontrolün tamamı geçti." . PHP_EOL;
    exit(0);
}
echo "FAILED - {$hatalar}/{$sayac} kontrol başarısız." . PHP_EOL;
exit(1);
