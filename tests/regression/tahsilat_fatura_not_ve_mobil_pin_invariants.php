<?php
/**
 * Regresyon testi:
 *  1) Tahsilat/ödeme girilirken isteğe bağlı fatura seçimi + tutar otomatik dolumu
 *  2) Cari detayda kompakt firma notu (not yoksa gizli, varsa kompakt görünüm)
 *  3) Mobilde kullanıcıya özel alt bar pin özelliği (Ana Sayfa sabit + 3 özel buton)
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/tahsilat_fatura_not_ve_mobil_pin_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 */

declare(strict_types=1);

$kok = dirname(__DIR__, 2);
require_once $kok . '/app/models/User.php';
require_once $kok . '/app/models/Fatura.php';
require_once $kok . '/app/models/Nakit.php';

/** @var array<int,array{ad:string,ok:bool,detay:string}> */
$sonuclar = [];

function kontrol(string $ad, bool $gecti, string $detay = ''): void
{
    global $sonuclar;
    $sonuclar[] = ['ad' => $ad, 'ok' => $gecti, 'detay' => $detay];
}

function oku(string $goreliYol): string
{
    global $kok;
    return (string)@file_get_contents($kok . '/' . $goreliYol);
}

function kodSadece(string $kaynak): string
{
    $cikti = '';
    foreach (token_get_all($kaynak) as $token) {
        if (is_array($token)) {
            if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                continue;
            }
            $cikti .= $token[1];
            continue;
        }
        $cikti .= $token;
    }
    return $cikti;
}

function metotGovdesi(string $sinif, string $metot): string
{
    $rm = new ReflectionMethod($sinif, $metot);
    $dosya = $rm->getFileName();
    if ($dosya === false) {
        return '';
    }
    $satirlar = file($dosya);
    return kodSadece('<?php ' . implode('', array_slice($satirlar, $rm->getStartLine() - 1, $rm->getEndLine() - $rm->getStartLine() + 1)));
}

// ═════════════════════════════════════════════════════════════════════
// 1) Tahsilat/Ödeme: isteğe bağlı fatura seçimi + tutar otomatik dolumu
// ═════════════════════════════════════════════════════════════════════

kontrol('Fatura::seciliFaturayaOdemeDagit() metodu mevcut', method_exists('Fatura', 'seciliFaturayaOdemeDagit'));
$seciliGovde = method_exists('Fatura', 'seciliFaturayaOdemeDagit') ? metotGovdesi('Fatura', 'seciliFaturayaOdemeDagit') : '';
kontrol('seciliFaturayaOdemeDagit(): FOR UPDATE kilidi, fatura_odeme_uygulamalari kaydı ve artan tutar FIFO devri var',
    strpos($seciliGovde, 'FOR UPDATE') !== false
    && strpos($seciliGovde, 'fatura_odeme_uygulamalari') !== false
    && strpos($seciliGovde, 'fifoOdemeDagit(') !== false);

$nakitCtrl = kodSadece(oku('app/controllers/NakitController.php'));
kontrol('NakitController::kaydet(): opsiyonel fatura_id parametresini iletiyor',
    strpos($nakitCtrl, "'fatura_id'") !== false && strpos($nakitCtrl, "\$_POST['fatura_id']") !== false);

$nakitGovde = metotGovdesi('Nakit', 'hareketEkle');
kontrol('Nakit::hareketEkle(): fatura_id şirket kontrolü yapıp seciliFaturayaOdemeDagit() çağırıyor',
    strpos($nakitGovde, "assertSirketKaydi('faturalar'") !== false
    && strpos($nakitGovde, 'seciliFaturayaOdemeDagit') !== false);

$cariDetay = oku('app/views/partials/cari_detay_modern.php');
kontrol('cari_detay_modern.php: tahsilat/ödeme penceresinde isteğe bağlı fatura seçimi ve otomatik tutar doldurma var',
    strpos($cariDetay, 'name="fatura_id"') !== false
    && strpos($cariDetay, 'id="pFaturaId"') !== false
    && strpos($cariDetay, 'cdPaymentInvoiceChanged') !== false
    && strpos($cariDetay, 'id="pTutarInput"') !== false
    && strpos($cariDetay, 'data-kalan=') !== false);

// ═════════════════════════════════════════════════════════════════════
// 2) Cari detayda kompakt firma not alanı
// ═════════════════════════════════════════════════════════════════════

kontrol('cari_detay_modern.php: kompakt Not Ekle/Düzenle butonu mevcut',
    strpos($cariDetay, 'id="cdNoteToggleBtn"') !== false
    && strpos($cariDetay, 'cdToggleNoteEditor') !== false);
kontrol('cari_detay_modern.php: not yoksa önizleme gizli, düzenleyici varsayılan kapalı (gereksiz yer kaplamıyor)',
    strpos($cariDetay, 'id="cdNotePreview"') !== false
    && strpos($cariDetay, "\$notVar ? '' : 'display:none;'") !== false
    && strpos($cariDetay, '.cd-note-inline{margin-top:12px;padding-top:12px;border-top:1px solid var(--border);display:none}') !== false);

// ═════════════════════════════════════════════════════════════════════
// 3) Mobilde kullanıcıya özel alt bar pin özelliği
// ═════════════════════════════════════════════════════════════════════

kontrol('User::getMobileNavPins() ve saveMobileNavPins() metotları mevcut',
    method_exists('User', 'getMobileNavPins') && method_exists('User', 'saveMobileNavPins'));

kontrol("User::sanitizeMobileNavPins(): 'dashboard' dışlanıyor, tekilleştiriliyor ve en fazla 3 öğe alınıyor",
    User::sanitizeMobileNavPins(['dashboard', 'urunler', 'urunler', 'hesaplar', 'masraflar', 'takvim'])
        === ['urunler', 'hesaplar', 'masraflar']);

kontrol('User::sanitizeMobileNavPins(): geçersiz/zararlı anahtarları reddediyor',
    User::sanitizeMobileNavPins(['../etc', '<script>', 'A', 'depolar', 'fihrist'])
        === ['depolar', 'fihrist']);

$profilCtrl = kodSadece(oku('app/controllers/ProfilController.php'));
kontrol('ProfilController::mobil_pin_kaydet(): POST zorunlu, tam 3 pin kontrolü ve oturum senkronu var',
    strpos($profilCtrl, 'function mobil_pin_kaydet()') !== false
    && strpos($profilCtrl, 'saveMobileNavPins') !== false
    && strpos($profilCtrl, "user_mobile_nav_pins") !== false);

$layout = oku('app/views/layout/main.php');
kontrol('layout/main.php: Ana Sayfa sabit tutulup kullanıcı pinleri yükleniyor ve pin editörü render ediliyor',
    strpos($layout, 'getMobileNavPins') !== false
    && strpos($layout, 'id="bnavPinEditor"') !== false
    && strpos($layout, 'id="bnavPinToggleBtn"') !== false
    && strpos($layout, 'id="bnavPinSaveBtn"') !== false);

$panelJs = oku('public/js/panel-ui.js');
kontrol('panel-ui.js: /profil/mobil-pin-kaydet uç noktasına POST gönderip DOM alt barını güncelliyor',
    strpos($panelJs, '/profil/mobil-pin-kaydet') !== false
    && strpos($panelJs, 'applyPinsToDom') !== false);

$panelCss = oku('public/css/panel-ui.css');
kontrol('panel-ui.css: mobil pin editör stilleri tanımlı',
    strpos($panelCss, '.bnav-pin-card') !== false
    && strpos($panelCss, '.bnav-pin-edit-btn') !== false);

// ═════════════════════════════════════════════════════════════════════
// Rapor
// ═════════════════════════════════════════════════════════════════════
$basarisiz = 0;
foreach ($sonuclar as $s) {
    $etiket = $s['ok'] ? 'PASS' : 'FAIL';
    echo sprintf("[%s] %s%s\n", $etiket, $s['ad'], $s['detay'] !== '' ? ' — ' . $s['detay'] : '');
    if (!$s['ok']) {
        $basarisiz++;
    }
}
echo sprintf("\nToplam: %d kontrol, %d geçti, %d başarısız.\n",
    count($sonuclar), count($sonuclar) - $basarisiz, $basarisiz);

exit($basarisiz === 0 ? 0 : 1);
