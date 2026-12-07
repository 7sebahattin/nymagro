<?php
/**
 * Regresyon testi: Ürün detay 4 etkileşimli kart (fiyat geçmişi, depo stok,
 * stok değeri) + müşteri / cari ekstre kart hover animasyonları.
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/urun_detay_kart_modallari_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 */

declare(strict_types=1);

$kok = dirname(__DIR__, 2);
require_once $kok . '/app/core/TenantContext.php';
require_once $kok . '/app/core/Rbac.php';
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
// 1) Model, TenantContext ve RBAC kontrolleri
// ═════════════════════════════════════════════════════════════════════

kontrol('Urun::fiyatGecmisiTabloHazirla() mevcut', method_exists('Urun', 'fiyatGecmisiTabloHazirla'));
kontrol('Urun::fiyatGecmisiGetir() mevcut', method_exists('Urun', 'fiyatGecmisiGetir'));
kontrol('Urun::planliFiyatlariSenkronla() mevcut', method_exists('Urun', 'planliFiyatlariSenkronla'));
kontrol('Urun::fiyatGuncelleVeKaydet() mevcut', method_exists('Urun', 'fiyatGuncelleVeKaydet'));

$tabloGovde = method_exists('Urun', 'fiyatGecmisiTabloHazirla') ? metotGovdesi('Urun', 'fiyatGecmisiTabloHazirla') : '';
kontrol('fiyatGecmisiTabloHazirla(): CREATE TABLE IF NOT EXISTS urun_fiyat_gecmisi ve transaction koruması var',
    strpos($tabloGovde, 'CREATE TABLE IF NOT EXISTS urun_fiyat_gecmisi') !== false
    && strpos($tabloGovde, 'inTransaction()') !== false);

$fiyatKaydetGovde = method_exists('Urun', 'fiyatGuncelleVeKaydet') ? metotGovdesi('Urun', 'fiyatGuncelleVeKaydet') : '';
kontrol('fiyatGuncelleVeKaydet(): alis/satis tipi, gecerlilik_tarihi ve ileri tarih desteği var',
    strpos($fiyatKaydetGovde, "['alis', 'satis']") !== false
    && strpos($fiyatKaydetGovde, 'gecerlilik_tarihi') !== false
    && strpos($fiyatKaydetGovde, 'ileri_tarihli') !== false);

$rcTenant = new ReflectionClass('TenantContext');
foreach (['COMPANY_TABLES', 'WRITE_TABLES'] as $sabit) {
    $deger = $rcTenant->getConstant($sabit);
    kontrol("TenantContext::{$sabit} içinde 'urun_fiyat_gecmisi' kayıtlı",
        is_array($deger) && in_array('urun_fiyat_gecmisi', $deger, true));
}

kontrol("Rbac::requiredPermissionFor('UrunController', 'fiyatGuncelle') === 'URUN_UPDATE'",
    Rbac::requiredPermissionFor('UrunController', 'fiyatGuncelle') === 'URUN_UPDATE');

// ═════════════════════════════════════════════════════════════════════
// 2) Controller: OPcache korumalı detay() ve POST fiyatGuncelle()
// ═════════════════════════════════════════════════════════════════════

$ctrl = kodSadece(oku('app/controllers/UrunController.php'));
kontrol('UrunController::detay(): planliFiyatlariSenkronla ve fiyatGecmisiGetir method_exists() korumalı',
    strpos($ctrl, "method_exists(\$this->urun, 'planliFiyatlariSenkronla')") !== false
    && strpos($ctrl, "method_exists(\$this->urun, 'fiyatGecmisiGetir')") !== false
    && strpos($ctrl, "'alisFiyatGecmisi'") !== false
    && strpos($ctrl, "'satisFiyatGecmisi'") !== false);

kontrol('UrunController::fiyatGuncelle(): POST zorunlu ve method_exists() korumalı',
    strpos($ctrl, 'function fiyatGuncelle(') !== false
    && strpos($ctrl, "method_exists(\$this->urun, 'fiyatGuncelleVeKaydet')") !== false);

// ═════════════════════════════════════════════════════════════════════
// 3) View: urunler/detay.php — 4 etkileşimli kart + modallar + hover
// ═════════════════════════════════════════════════════════════════════

$detay = oku('app/views/urunler/detay.php');
kontrol('urunler/detay.php: 4 kart ilgili modalları açıyor (alis, satis, depoStokModal, stokDegeriModal)',
    strpos($detay, "openFiyatModal('alis')") !== false
    && strpos($detay, "openFiyatModal('satis')") !== false
    && strpos($detay, "openModal('depoStokModal')") !== false
    && strpos($detay, "openModal('stokDegeriModal')") !== false);

kontrol('urunler/detay.php: fiyat modalında tarih seçici, yeni fiyat alanı, CSRF ve geçmiş listeleri var',
    strpos($detay, 'id="fiyatModal"') !== false
    && strpos($detay, '/urun/fiyatGuncelle/') !== false
    && strpos($detay, 'name="gecerlilik_tarihi"') !== false
    && strpos($detay, 'name="yeni_fiyat"') !== false
    && strpos($detay, 'Csrf::fieldHtml()') !== false
    && strpos($detay, 'id="fiyatGecmisAlisWrap"') !== false
    && strpos($detay, 'id="fiyatGecmisSatisWrap"') !== false);

kontrol('urunler/detay.php: depo stok ve stok değeri modalları mevcut',
    strpos($detay, 'id="depoStokModal"') !== false
    && strpos($detay, 'id="stokDegeriModal"') !== false);

kontrol('urunler/detay.php: .stat-card:hover büyüme/hareket animasyonu tanımlı',
    strpos($detay, '.stat-card:hover') !== false
    && strpos($detay, 'scale(1.028)') !== false);

// ═════════════════════════════════════════════════════════════════════
// 4) Müşteri / Cari Ekstre renkli kart hover animasyonları
// ═════════════════════════════════════════════════════════════════════

$cariDetay = oku('app/views/partials/cari_detay_modern.php');
kontrol('cari_detay_modern.php: .cd-stat:hover öne büyüme animasyonu tanımlı',
    strpos($cariDetay, '.cd-stat:hover') !== false
    && strpos($cariDetay, 'scale(1.028)') !== false);

$cariListe = oku('app/views/partials/cari_liste.php');
kontrol('cari_liste.php: .cari-sum-card:hover öne büyüme animasyonu tanımlı',
    strpos($cariListe, '.cari-sum-card:hover') !== false
    && strpos($cariListe, 'scale(1.022)') !== false);

$ekstre = oku('app/views/ekstre/cari.php');
kontrol('ekstre/cari.php: .ext-card:hover öne büyüme animasyonu tanımlı',
    strpos($ekstre, '.ext-card:hover') !== false
    && strpos($ekstre, 'scale(1.028)') !== false);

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
