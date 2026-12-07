<?php
/**
 * Regresyon testi: (O1) NakitModul varsayılan değer kalıbı ve
 * (O2) Cari::sil() ham DELETE kapalı dönem kilidi / şirket kapsamı.
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/null_varsayilan_ve_donem_kilidi_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * NEDEN VAR
 * O1: `in_array(($data['k'] ?? 'v'), [...], true) ? $data['k'] : 'v'` kalıbında
 * kontrol varsayılanla yapılıyor ama atama $data['k'] üzerinden yapılıyordu.
 * Alan hiç gönderilmezse atama null'a düşüyor ve NOT NULL kolonda "cannot be
 * null" hatasıyla kayıt yazılmıyordu. Değer önce değişkene alınarak düzeltildi.
 *
 * O2: Cari::sil() kalıcı silme dalında ham "DELETE FROM cariler" kullanıyordu;
 * bu yol TenantContext::assertWritablePeriod() kilidini atlıyor ve company_id
 * koşulu içermiyordu. Silmeden önce kilit kontrolü ve company_id koşulu eklendi.
 *
 * Bu test DB gerektirmez; kaynak dosyaları metin olarak denetler.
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

/** Verilen kaynakta metnin kaç kez geçtiğini döndürür. */
function say(string $kaynak, string $aranan): int
{
    return substr_count($kaynak, $aranan);
}

// ─────────────────────────────────────────────────────────────────────────
// 1) O1 — NakitModul: "? \$data['k'] :" kalıbı kalmamış olmalı
// ─────────────────────────────────────────────────────────────────────────
$nakit = oku($kok . '/app/models/NakitModul.php');
kontrol('NakitModul.php dosyası okunabildi', $nakit !== '', 'app/models/NakitModul.php bulunamadı');

$eskiKalip = [
    "? \$data['odeme_takvimi'] :",
    "? \$data['durum'] :",
];
foreach ($eskiKalip as $kalip) {
    $adet = say($nakit, $kalip);
    kontrol(
        "NakitModul: '$kalip' kalıbı kaldırıldı",
        $adet === 0,
        "Hâlâ $adet adet bulundu (varsayılan yerine null atanabilir)"
    );
}

// Yeni desen: değer önce değişkene alınıp hem kontrol hem atamada kullanılmalı.
kontrol(
    "NakitModul: odeme_takvimi değeri değişkene alınıyor",
    (bool)preg_match("/\\\$odemeTakvimi\\s*=\\s*\\\$data\\['odeme_takvimi'\\]\\s*\\?\\?\\s*'aylik';/", $nakit),
    'odemeTakvimi değişkeni tanımlı değil'
);
kontrol(
    "NakitModul: durum (proje) değeri değişkene alınıyor",
    (bool)preg_match("/\\\$durum\\s*=\\s*\\\$data\\['durum'\\]\\s*\\?\\?\\s*'aktif';/", $nakit),
    "\$durum = \$data['durum'] ?? 'aktif'; bulunamadı"
);
kontrol(
    "NakitModul: durum (çek/senet) değeri değişkene alınıyor",
    (bool)preg_match("/\\\$durum\\s*=\\s*\\\$data\\['durum'\\]\\s*\\?\\?\\s*'bekliyor';/", $nakit),
    "\$durum = \$data['durum'] ?? 'bekliyor'; bulunamadı"
);

// ─────────────────────────────────────────────────────────────────────────
// 2) O2 — Cari::sil(): kilit kontrolü ve company_id koşulu
// ─────────────────────────────────────────────────────────────────────────
$cari = oku($kok . '/app/models/Cari.php');
kontrol('Cari.php dosyası okunabildi', $cari !== '', 'app/models/Cari.php bulunamadı');

// sil() gövdesini çıkar (bir sonraki public/private fonksiyona kadar).
$silGovde = '';
if (preg_match('/public function sil\(int \$id\): int\s*\{(.*?)\n    \}\n/s', $cari, $m)) {
    $silGovde = $m[1];
}
kontrol('Cari::sil() gövdesi bulunabildi', $silGovde !== '', 'public function sil(int $id) bulunamadı');

kontrol(
    "Cari::sil() içinde TenantContext::assertWritablePeriod('cariler') çağrısı var",
    str_contains($silGovde, "TenantContext::assertWritablePeriod('cariler');"),
    'Kalıcı silme dalında dönem kilidi kontrolü yok'
);

// Kilit çağrısı DELETE'ten önce gelmeli.
$kilitPos = strpos($silGovde, "assertWritablePeriod('cariler')");
$delPos = strpos($silGovde, 'DELETE FROM cariler');
kontrol(
    "Cari::sil() kilit kontrolü DELETE'ten önce çalışıyor",
    $kilitPos !== false && $delPos !== false && $kilitPos < $delPos,
    'assertWritablePeriod DELETE sorgusundan sonra veya hiç yok'
);

kontrol(
    "Cari::sil() DELETE sorgusunda company_id koşulu var",
    (bool)preg_match('/DELETE FROM cariler WHERE id = :id AND company_id = :cid/', $silGovde),
    'DELETE sorgusunda AND company_id = :cid koşulu yok'
);

kontrol(
    "Cari::sil() DELETE parametrelerinde company_id (activeCompanyId) geçiriliyor",
    (bool)preg_match("/':cid' => TenantContext::activeCompanyId\(\)/", $silGovde),
    "':cid' => TenantContext::activeCompanyId() parametresi yok"
);

// ─────────────────────────────────────────────────────────────────────────
// Rapor
// ─────────────────────────────────────────────────────────────────────────
$gecen = array_values(array_filter($sonuclar, static fn(array $s): bool => $s['ok']));
$kalan = array_values(array_filter($sonuclar, static fn(array $s): bool => !$s['ok']));

echo "=== NULL varsayılan ve dönem kilidi regresyon taraması ===\n";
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
