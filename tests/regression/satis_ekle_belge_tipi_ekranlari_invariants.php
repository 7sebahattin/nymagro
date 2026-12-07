<?php
/**
 * Regresyon testi: Fatura / İrsaliye / Numune için ayrı "ekle" ekranları.
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/satis_ekle_belge_tipi_ekranlari_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * NEDEN VAR
 * Satışlar sayfasındaki Faturalar / İrsaliyeler / Numuneler sekmelerinin
 * "ekle" butonları üçü de aynı /satis/ekle (Yeni Satış Faturası) ekranını
 * açıyordu; o ekranda her belge tipi için ayrı kaydet butonu vardı. Artık her
 * belge tipinin kendi ekranı var:
 *   /satis/ekle                → Yeni Satış Faturası (Proforma + Fatura Kaydet)
 *   /irsaliye/ekle             → Yeni İrsaliye (yalnızca İrsaliye Kaydet; sevk türü)
 *   /numune/ekle               → Yeni Numune Fişi (yalnızca Numune Kaydet)
 *   (İrsaliyeler ve Numuneler sonradan Satışlar'dan ayrılıp kendi sidebar
 *   sayfaları oldu — bkz. irsaliye_numune_ayri_sayfa_invariants.php.)
 * Ayrıca müşteri seçilip forma gelindiğinde "Müşteri" arama kutusunda müşterinin
 * adı yazılı olmalıdır (başlıkta görünüp kutuda boş kalıyordu).
 *
 * BİLİNÇLİ OLARAK DOKUNULMAYAN: "Proforma Kaydet" fatura ekranında durur —
 * Teklifler sayfasındaki "Yeni Teklif" bağlantısı /satis/ekle'ye gider.
 *
 * Yapısal bir test: kaynağı metin olarak denetler, veritabanı gerektirmez.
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
    return $icerik === false ? '' : str_replace("\r\n", "\n", $icerik);
}

$controller = oku($kok . '/app/controllers/SatisController.php');
$indexHam   = oku($kok . '/app/views/satislar/index.php');
$ekleHam    = oku($kok . '/app/views/satislar/ekle.php');
kontrol('Kaynak dosyalar okunabildi', $controller !== '' && $indexHam !== '' && $ekleHam !== '');

// HTML yorumları (açıklayıcı metinler) çıkarılır; yoksa yorumdaki ifadeler eşleşir.
$index = (string)preg_replace('/<!--.*?-->/s', '', $indexHam);
$ekle  = (string)preg_replace('/<!--.*?-->/s', '', $ekleHam);

/** "<?php if/elseif (...) ?> ... " blok gövdesini [başlangıç, sonraki dal] arasında döndürür. */
function dalGovdesi(string $kaynak, string $kosul): string
{
    $a = strpos($kaynak, $kosul);
    if ($a === false) return '';
    $b = strpos($kaynak, '<?php elseif', $a + 1);
    $c = strpos($kaynak, '<?php else:', $a + 1);
    $d = strpos($kaynak, '<?php endif', $a + 1);
    $son = min(array_filter([$b, $c, $d], static fn($x) => $x !== false) ?: [strlen($kaynak)]);
    return substr($kaynak, $a, $son - $a);
}

// ─────────────────────────────────────────────────────────────────────────
// 1) Controller: ekle() belge tipini sayfanın sabit tipinden alır, doğru seriden numara üretir
// ─────────────────────────────────────────────────────────────────────────
preg_match('/public function ekle\(\): void\s*\{(.*?)\n    \}\n/s', $controller, $m);
$ekleGovde = $m[1] ?? '';
kontrol('ekle() bulundu', $ekleGovde !== '');
kontrol('ekle() belge tipini sayfanın sabit tipinden ($sabitTip) alıyor', str_contains($ekleGovde, "\$belgeTipi = \$this->sabitTip ?? 'satis';"));
kontrol('ekle() view\'a belgeTipi geçiriyor', (bool)preg_match("/'belgeTipi'\s*=>\s*\\\$belgeTipi/", $ekleGovde));
kontrol('ekle() fatura numarasını belge tipinin serisinden üretiyor', (bool)preg_match('/faturaNoUret\(\s*\$belgeTipi\s*\)/', $ekleGovde));
kontrol(
    'Geçerli ekleme tipleri yalnızca irsaliye/numune (aksi halde fatura)',
    (bool)preg_match("/function ekleBelgeTipi\(.*?in_array\(\s*\\\$tip,\s*\['irsaliye',\s*'numune'\],\s*true\)\s*\?\s*\\\$tip\s*:\s*'satis'/s", $controller)
);
kontrol('Her ekran kendi başlığını alıyor (EKLE_BASLIK)', (bool)preg_match("/EKLE_BASLIK\s*=\s*\[.*?'irsaliye'.*?'numune'.*?\]/s", $controller));

// ─────────────────────────────────────────────────────────────────────────
// 2) Controller: kaydet() hatasında kullanıcı kendi ekranında kalır, müşteri korunur
// ─────────────────────────────────────────────────────────────────────────
preg_match('/public function kaydet\(\): void\s*\{(.*?)\n    \}\n/s', $controller, $m);
$kaydetGovde = $m[1] ?? '';
kontrol('kaydet() bulundu', $kaydetGovde !== '');
kontrol('kaydet() ekle_tipi alanını okuyor', str_contains($kaydetGovde, "\$_POST['ekle_tipi']"));
kontrol('Doğrulama hatasında ekran belge tipiyle yeniden çiziliyor', (bool)preg_match("/view\('satislar\/ekle',\s*\[\s*'belgeTipi'\s*=>\s*\\\$ekleTipi/", $kaydetGovde));
kontrol('Doğrulama hatasında seçili müşteri (cari) view\'a geri veriliyor', (bool)preg_match("/'cari'\s*=>\s*\\\$cariId\s*\?\s*\\\$this->cariModel->getir\(\\\$cariId\)/", $kaydetGovde));
kontrol('Kayıt istisnasında yönlendirme belge tipinin ekranına dönüyor', str_contains($kaydetGovde, "\$this->redirect(self::listeYolu(\$ekleTipi) . '/ekle');"));

// ─────────────────────────────────────────────────────────────────────────
// 3) Liste ekranı: her sekmenin "ekle" butonu kendi ekranına gider
// ─────────────────────────────────────────────────────────────────────────
$irsBlok = dalGovdesi($index, "<?php elseif (\$belgeTipi === 'irsaliye'): ?>");
$numBlok = dalGovdesi($index, "<?php elseif (\$belgeTipi === 'numune'): ?>");
kontrol('İrsaliyeler sayfası "ekle" butonu /irsaliye/ekle\'ye gidiyor', str_contains($irsBlok, '/irsaliye/ekle"'));
kontrol('Numuneler sayfası "ekle" butonu /numune/ekle\'ye gidiyor', str_contains($numBlok, '/numune/ekle"'));
kontrol('İrsaliye/Numune sekmelerinde çıplak /satis/ekle bağlantısı kalmadı', !preg_match('#/satis/ekle"#', $irsBlok . $numBlok));

// ─────────────────────────────────────────────────────────────────────────
// 4) Ekle view: belge tipine göre butonlar ve alanlar
// ─────────────────────────────────────────────────────────────────────────
$butonSatirlari = (string)substr($ekle, (int)strpos($ekle, '<div class="top-action-row">'), 2500);
$irsDal = dalGovdesi($butonSatirlari, '<?php if ($irsaliyeEkrani): ?>');
$numDal = dalGovdesi($butonSatirlari, '<?php elseif ($numuneEkrani): ?>');
$fatDalBasi = (int)strpos($butonSatirlari, '<?php else: ?>');
$fatDal = substr($butonSatirlari, $fatDalBasi, (int)strpos($butonSatirlari, '<?php endif; ?>', $fatDalBasi) - $fatDalBasi);

kontrol('İrsaliye ekranında yalnızca İrsaliye Kaydet butonu var', str_contains($irsDal, 'value="irsaliye"') && substr_count($irsDal, 'type="submit"') === 1);
kontrol('Numune ekranında yalnızca Numune Kaydet butonu var', str_contains($numDal, 'value="numune"') && substr_count($numDal, 'type="submit"') === 1);
kontrol(
    'Fatura ekranında Fatura Kaydet (+ mevcut Proforma Kaydet) var; irsaliye/numune butonu yok',
    str_contains($fatDal, 'value="satis"') && str_contains($fatDal, 'value="proforma"')
        && !str_contains($fatDal, 'value="irsaliye"') && !str_contains($fatDal, 'value="numune"')
);
kontrol('Form ekle_tipi gizli alanını gönderiyor', (bool)preg_match('/<input type="hidden" name="ekle_tipi" value="<\?= \$belgeTipi \?>">/', $ekle));
kontrol('Geri Dön bağlantısı belge tipinin kendi liste sayfasına gidiyor', str_contains($ekle, "\$tipMeta['liste']") && str_contains($ekle, "BASE_URL . '/irsaliye'") && str_contains($ekle, "BASE_URL . '/numune'"));
kontrol('Sevk Türü alanı yalnızca irsaliye ekranında render ediliyor', (bool)preg_match('/<\?php if \(\$irsaliyeEkrani\): \?>\s*<div class="fg" id="sevkTuruAlani">/', $ekle));
kontrol('Vade/Ödeme alanları yalnızca fatura ekranında render ediliyor', (bool)preg_match('/<\?php if \(\$faturaEkrani\):[^?]*\?>\s*<div class="fg">\s*<label>Vadesi<\/label>/', $ekle));
kontrol('Fatura No etiketi belge tipine göre değişiyor', str_contains($ekle, "htmlspecialchars(\$tipMeta['no'])"));
kontrol('Kaynak irsaliye/teklif gizli alanları yalnızca fatura ekranında', (bool)preg_match('/<\?php if \(\$faturaEkrani\): \?>\s*<input type="hidden" name="kaynak_irsaliye_id"/', $ekle) && (bool)preg_match('/<\?php if \(\$faturaEkrani\): \?>\s*<input type="hidden" name="kaynak_teklif_id"/', $ekle));
kontrol('sevkTuruDegisti() alan yoksa (irsaliye dışı ekranlar) güvenle çıkıyor', (bool)preg_match('/window\.sevkTuruDegisti\s*=\s*function\s*\(\)\s*\{\s*if \(!sevkTuruSel\) return;/', $ekle));

// ─────────────────────────────────────────────────────────────────────────
// 5) Seçilen müşterinin adı "Müşteri" arama kutusunda görünür
// ─────────────────────────────────────────────────────────────────────────
preg_match('/<input type="text" id="musteriAraInput"[^>]*>/s', $ekle, $m);
$araInput = $m[0] ?? '';
kontrol('Müşteri arama kutusu $cari seçiliyse unvanla önceden dolduruluyor', (bool)preg_match('/value="<\?= isset\(\$cari\) && \$cari \? htmlspecialchars\(\$cari\[\'unvan\'\]/', $araInput));

// ─────────────────────────────────────────────────────────────────────────
// Rapor
// ─────────────────────────────────────────────────────────────────────────
$gecen = array_values(array_filter($sonuclar, static fn(array $s): bool => $s['ok']));
$kalan = array_values(array_filter($sonuclar, static fn(array $s): bool => !$s['ok']));

echo "=== Satış ekle ekranları (fatura/irsaliye/numune) regresyon taraması ===\n";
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
