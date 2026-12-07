<?php
/**
 * Regresyon testi: kullanıcıya ham DB/istisna mesajı sızmaması (Y4) ve
 * merkezi hata yakalayıcı (O4).
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/hata_mesaji_sizintisi_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * Kural: listelenen kontrolcülerde/modellerde `$e->getMessage()` doğrudan
 * kullanıcıya giden bir ifadede (setFlash, JSON, view hatası, 'message' =>)
 * KULLANILMAZ; yalnızca error_log() içinde serbesttir. Kullanıcı metni
 * HataMesaji / kullaniciHataMesaji() üzerinden üretilir.
 */

$kok = dirname(__DIR__, 2);
$sonuc = [];
$kontrol = static function (string $ad, bool $ok, string $detay = '') use (&$sonuc): void {
    $sonuc[] = ['ad' => $ad, 'ok' => $ok, 'detay' => $detay];
};

$kontrolcular = ['Musteri', 'Tedarikci', 'Hesap', 'Personel', 'Tanim', 'Demirbas', 'Kredi', 'Portfoy', 'Proje',
    'User', 'Role', 'Company', 'Period', 'Fihrist', 'Takvim', 'Satis', 'Alis', 'Teklif', 'Depo', 'Urun'];
$dosyalar = [];
foreach ($kontrolcular as $k) {
    $dosyalar[] = "app/controllers/{$k}Controller.php";
}
$dosyalar[] = 'app/models/RoleAdmin.php';
$dosyalar[] = 'app/models/UserAdmin.php';

$sizan = [];
foreach ($dosyalar as $d) {
    $icerik = (string)@file_get_contents($kok . '/' . $d);
    if ($icerik === '') {
        $sizan[] = $d . ' (okunamadı)';
        continue;
    }
    foreach (preg_split('/\r?\n/', $icerik) as $i => $satir) {
        if (str_contains($satir, 'getMessage()') && !str_contains($satir, 'error_log')) {
            $sizan[] = $d . ':' . ($i + 1);
        }
    }
}
$kontrol('kontrolcü/modellerde kullanıcıya giden ham getMessage() yok', $sizan === [], implode(', ', $sizan));

$ctrl = (string)file_get_contents($kok . '/app/core/Controller.php');
$kontrol('Controller::kullaniciHataMesaji() HataMesaji\'ya delege ediyor',
    str_contains($ctrl, 'function kullaniciHataMesaji(Throwable $e') && str_contains($ctrl, 'HataMesaji::kullanici('));

$idx = (string)file_get_contents($kok . '/public/index.php');
$kontrol('index.php set_exception_handler kayıtlı', str_contains($idx, 'set_exception_handler('));
$kontrol('index.php register_shutdown_function kayıtlı', str_contains($idx, 'register_shutdown_function('));
$kontrol('shutdown E_ERROR/E_PARSE/E_CORE_ERROR/E_COMPILE_ERROR kapsıyor',
    (bool)preg_match('/E_ERROR\s*\|\s*E_PARSE\s*\|\s*E_CORE_ERROR\s*\|\s*E_COMPILE_ERROR/', $idx));
$kontrol('index.php HataMesaji.php\'yi yüklüyor', str_contains($idx, "CORE_PATH . '/HataMesaji.php'"));

$hm = (string)file_get_contents($kok . '/app/core/HataMesaji.php');
$kontrol('yakalayıcı HTTP 500 veriyor', str_contains($hm, 'http_response_code(500)'));
$kontrol('yakalayıcı JSON (success:false, hata_kodu) destekliyor',
    str_contains($hm, "'success' => false") && str_contains($hm, "'hata_kodu'") && str_contains($hm, 'HTTP_X_REQUESTED_WITH'));

// ── Dinamik: HataMesaji davranışı ──
require_once $kok . '/app/core/HataMesaji.php';
$log = tempnam(sys_get_temp_dir(), 'nymhm');
$eski = ini_set('error_log', $log);

$pdo = new PDOException("SQLSTATE[42S02]: Base table or view not found: 1146 Table 'x.cariler' doesn't exist");
$m = HataMesaji::kullanici($pdo, 'Kayıt sırasında hata.');
$kontrol('PDOException: ayrıntı gizli, hata kodu var',
    !str_contains($m, 'SQLSTATE') && !str_contains($m, 'cariler') && (bool)preg_match('/^Kayıt sırasında hata\. \(Hata kodu: [0-9A-F]{8}\)$/', $m), $m);
$kontrol('PDOException ayrıntısı error_log\'a yazıldı', str_contains((string)file_get_contents($log), 'SQLSTATE[42S02]'));

$kontrol('InvalidArgumentException mesajı aynen',
    HataMesaji::kullanici(new InvalidArgumentException('Kredi adı boş olamaz.')) === 'Kredi adı boş olamaz.');
$kontrol('DomainException mesajı aynen',
    HataMesaji::kullanici(new DomainException('Dönem kapalı.')) === 'Dönem kapalı.');
$kontrol('RuntimeException (doğrulama) mesajı aynen',
    HataMesaji::kullanici(new RuntimeException('Belge numarası boş olamaz.')) === 'Belge numarası boş olamaz.');
$m2 = HataMesaji::kullanici(new RuntimeException('SQLSTATE[23000]: Integrity constraint violation: 1048 Column x'));
$kontrol('RuntimeException + SQLSTATE gizlenir', !str_contains($m2, 'SQLSTATE') && str_contains($m2, 'Hata kodu:'), $m2);
$m3 = HataMesaji::kullanici(new RuntimeException('sarmalandı', 0, new PDOException('ham')));
$kontrol('önceki zincirde PDOException varsa gizlenir', str_contains($m3, 'Hata kodu:'), $m3);
$m4 = HataMesaji::kullanici(new TypeError('Argument #1 must be string in /var/www/x.php'));
$kontrol('Error türü (TypeError) gizlenir', !str_contains($m4, '/var/www') && str_contains($m4, 'Hata kodu:'), $m4);

ini_set('error_log', $eski === false ? '' : $eski);
@unlink($log);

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
