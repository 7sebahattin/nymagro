<?php
/**
 * Regresyon testi: Ürün/Hizmet silme hareket koruması ve iki adımlı onay.
 * ------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/urun_silme_hareket_korumasi_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * Korunan kurallar:
 *  1) Urun::sil() yalnızca mevcut stok bakiyesini değil, geçmiş fatura/belge
 *     kalemlerini (fatura_kalemleri + faturalar.silindi_mi = 0) ve stok
 *     hareketlerini (stok_hareketleri) de şirket bazında kontrol eder;
 *     herhangi biri > 0 ise RuntimeException fırlatır ve softDelete çağrılmaz.
 *  2) UrunController::index() ve detay() yeni Urun metotlarını OPcache
 *     kaymasına karşı method_exists() korumasıyla çağırır.
 *  3) urunler/index.php ve urunler/detay.php ekranlarında:
 *     - Hareketi/stoğu olan ürünlerde silme eylemi kilitli görünür ve
 *       "Silme Engellendi" bilgi penceresini açar.
 *     - Hareketi/stoğu olmayan ürünlerde tek tıkla / yalın confirm() ile
 *       silinmez; onay kutulu (checkbox) iki adımlı onay modalı açılır ve
 *       onaydan sonra nymPost() ile CSRF korumalı POST gönderilir.
 */

declare(strict_types=1);

$kok = dirname(__DIR__, 2);
require_once $kok . '/app/models/Urun.php';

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
// 1) Model: Urun::hareketSayilari(), hareketliUrunSayilari(), sil()
// ═════════════════════════════════════════════════════════════════════

kontrol('Urun::hareketSayilari() metodu mevcut', method_exists('Urun', 'hareketSayilari'));
kontrol('Urun::hareketliUrunSayilari() metodu mevcut', method_exists('Urun', 'hareketliUrunSayilari'));

$hsGovde = method_exists('Urun', 'hareketSayilari') ? metotGovdesi('Urun', 'hareketSayilari') : '';
kontrol('hareketSayilari(): fatura_kalemleri + faturalar.silindi_mi = 0 + company_id kontrolü var',
    strpos($hsGovde, 'fatura_kalemleri') !== false
    && strpos($hsGovde, 'silindi_mi = 0') !== false
    && strpos($hsGovde, 'company_id') !== false);
kontrol('hareketSayilari(): stok_hareketleri + company_id kontrolü var',
    strpos($hsGovde, 'stok_hareketleri') !== false
    && strpos($hsGovde, 'TenantContext::tableExists') !== false);

$hlGovde = method_exists('Urun', 'hareketliUrunSayilari') ? metotGovdesi('Urun', 'hareketliUrunSayilari') : '';
kontrol('hareketliUrunSayilari(): toplu IN sorgusu ile fatura_kalemleri ve stok_hareketleri sorgulanıyor',
    strpos($hlGovde, 'fatura_kalemleri') !== false
    && strpos($hlGovde, 'stok_hareketleri') !== false
    && strpos($hlGovde, 'GROUP BY') !== false);

$silGovde = metotGovdesi('Urun', 'sil');
$hareketPos = strpos($silGovde, 'hareketSayilari(');
$softDelPos = strpos($silGovde, "softDelete('urunler_hizmetler'");
kontrol('Urun::sil(): depo stok toplamı SUM(ABS(miktar)) ile kontrol ediliyor',
    strpos($silGovde, 'SUM(ABS(miktar))') !== false);
kontrol('Urun::sil(): softDelete öncesinde hareketSayilari() çağırıp RuntimeException fırlatıyor',
    $hareketPos !== false && $softDelPos !== false && $hareketPos < $softDelPos
    && strpos($silGovde, 'RuntimeException') !== false);

// ═════════════════════════════════════════════════════════════════════
// 2) Controller: UrunController OPcache koruması ve view aktarımları
// ═════════════════════════════════════════════════════════════════════

$ctrl = kodSadece(oku('app/controllers/UrunController.php'));
kontrol("UrunController::index(): method_exists(..., 'hareketliUrunSayilari') OPcache koruması var",
    strpos($ctrl, "method_exists(\$this->urun, 'hareketliUrunSayilari')") !== false
    && strpos($ctrl, "'hareketHaritasi'") !== false);
kontrol("UrunController::detay(): method_exists(..., 'hareketSayilari') OPcache koruması var",
    strpos($ctrl, "method_exists(\$this->urun, 'hareketSayilari')") !== false
    && strpos($ctrl, "'hareketSayilari'") !== false);
kontrol('UrunController::sil(): RuntimeException yakalanıp flash hata mesajı gösteriliyor',
    strpos($ctrl, 'catch (RuntimeException $e)') !== false);

// ═════════════════════════════════════════════════════════════════════
// 3) View: urunler/index.php — kilitli buton + iki adımlı onay modalı
// ═════════════════════════════════════════════════════════════════════

$indexView = oku('app/views/urunler/index.php');
kontrol('urunler/index.php: $hareketHaritasi varsayılan boş diziyle güvenli başlatılıyor',
    strpos($indexView, '$hareketHaritasi =') !== false);
kontrol('urunler/index.php: doğrudan tek tık/confirm nymPost silme bağlantısı kaldırıldı',
    strpos($indexView, "Bu kayıt silinsin mi?") === false
    && !preg_match('/onclick="return nymPost\([^"]*\/urun\/sil\//', $indexView));
kontrol('urunler/index.php: kilitli silme butonu ve Silme Engellendi modalı mevcut',
    strpos($indexView, 'js-urn-delete-blocked') !== false
    && strpos($indexView, 'id="urnDeleteBlockedModal"') !== false);
kontrol('urunler/index.php: iki adımlı onay modalı, onay kutusu (checkbox) ve disabled silme butonu mevcut',
    strpos($indexView, 'id="urnDeleteConfirmModal"') !== false
    && strpos($indexView, 'id="urnDeleteConfirmCheck"') !== false
    && strpos($indexView, 'id="urnDeleteConfirmSubmit" disabled') !== false
    && strpos($indexView, 'window.nymPost(url)') !== false);

// ═════════════════════════════════════════════════════════════════════
// 4) View: urunler/detay.php — kilitli menü + iki adımlı onay modalı
// ═════════════════════════════════════════════════════════════════════

$detayView = oku('app/views/urunler/detay.php');
kontrol('urunler/detay.php: doğrudan tek tık/confirm nymPost silme bağlantısı kaldırıldı',
    !preg_match('/onclick="return nymPost\([^"]*\/urun\/sil\//', $detayView));
kontrol('urunler/detay.php: kilitli menü seçeneği ve Silme Engellendi modalı mevcut',
    strpos($detayView, "openDetayDeleteModal('blocked')") !== false
    && strpos($detayView, 'id="detayDeleteBlockedModal"') !== false);
kontrol('urunler/detay.php: iki adımlı onay modalı, onay kutusu (checkbox) ve disabled silme butonu mevcut',
    strpos($detayView, 'id="detayDeleteConfirmModal"') !== false
    && strpos($detayView, 'id="detayDeleteConfirmCheck"') !== false
    && strpos($detayView, 'id="detayDeleteConfirmSubmit" disabled') !== false
    && strpos($detayView, "window.nymPost('<?= BASE_URL ?>/urun/sil/") !== false);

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
