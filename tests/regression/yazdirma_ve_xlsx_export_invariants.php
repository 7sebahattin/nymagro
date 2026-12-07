<?php
/**
 * Regresyon testi: Yazdırma ekranları + Renkli XLSX dışa aktarma invariants.
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/yazdirma_ve_xlsx_export_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * Denetlenen kurallar:
 *   1) Yazdırma tetikleyen butonlarda "PDF" / "PDF'e Aktar" / "Yazdir / PDF Kaydet"
 *      etiketi kalmamış olmalı ("Yazdır" kullanılmalı).
 *   2) @media print bloklarında sayfa 1 boşluğu / kırpma üreten anti-pattern'ler
 *      (visibility:hidden + position:absolute, .table-wrap üzerinde break-inside:avoid,
 *      layout/print.php içinde 210mm/297mm sabitlemesi) bulunmamalı.
 *   3) Tüm Excel dışa aktarma uçları .csv / sahte .xls yerine gerçek .xlsx
 *      (XlsxExporter) kullanmalı.
 *   4) XlsxExporter::build() geçerli ZIP + şema sıralı OpenXML üretmeli
 *      (renkli stiller, KPI kartları, zebra satırlar, durum rozetleri,
 *      otomatik filtre, başlık sabitleme, SUM() alt toplamı, boş tablo).
 */

$kok = dirname(__DIR__, 2);
require_once $kok . '/app/core/XlsxExporter.php';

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

// ── 1) Yazdırma buton etiketleri ──────────────────────────────────────────

$reportView = oku($kok . '/app/views/raporlar/report.php');
$musteriView = oku($kok . '/app/views/raporlar/musteri.php');
$ekstreView = oku($kok . '/app/views/ekstre/cari.php');
$layoutPrint = oku($kok . '/app/views/layout/print.php');
$alisDetay = oku($kok . '/app/views/alislar/detay.php');
$satisDetay = oku($kok . '/app/views/satislar/detay.php');
$takvimView = oku($kok . '/app/views/takvim/index.php');

kontrol(
    'raporlar/report.php yazdırma butonu "Yazdır" etiketli (artık PDF değil)',
    str_contains($reportView, 'onclick="nymYazdir()"')
        && !preg_match('/onclick="nymYazdir\(\)"[^>]*>.*?PDF/i', $reportView)
        && preg_match('/onclick="nymYazdir\(\)"[^>]*>.*?Yazdır/u', $reportView) === 1
);

kontrol(
    'ekstre/cari.php yazdırma butonu "Yazdır" etiketli (artık PDF değil)',
    str_contains($ekstreView, 'onclick="nymYazdir()"')
        && !preg_match('/onclick="nymYazdir\(\)"[^>]*>.*?PDF/i', $ekstreView)
        && preg_match('/onclick="nymYazdir\(\)"[^>]*>.*?Yazdır/u', $ekstreView) === 1
);

kontrol(
    'raporlar/musteri.php yanıltıcı "PDF\'e Aktar" print bağlantısını göstermiyor',
    !str_contains($musteriView, "PDF'e Aktar")
        && str_contains($musteriView, 'onclick="nymYazdir()"')
);

kontrol(
    'layout/print.php yazdırma butonu "Yazdır" etiketli (artık Yazdir / PDF Kaydet değil)',
    !str_contains($layoutPrint, 'PDF Kaydet')
        && str_contains($layoutPrint, '>Yazdır<')
);

// ── 2) @media print sayfalama & düzen bozuklukları ────────────────────────

$printViews = [
    'app/views/raporlar/report.php' => $reportView,
    'app/views/raporlar/musteri.php' => $musteriView,
    'app/views/ekstre/cari.php' => $ekstreView,
    'app/views/alislar/detay.php' => $alisDetay,
    'app/views/satislar/detay.php' => $satisDetay,
    'app/views/takvim/index.php' => $takvimView,
];

foreach ($printViews as $dosya => $icerik) {
    kontrol(
        "{$dosya}: body * { visibility: hidden } hack'i kaldırıldı",
        !preg_match('/body\s*\*\s*\{\s*visibility\s*:\s*hidden/i', $icerik),
        'visibility:hidden + position:absolute çok sayfalı yazdırmayı bozar'
    );
    kontrol(
        "{$dosya}: eski .page-wrapper / .mobile-bottom-bar sınıfları yok",
        !str_contains($icerik, '.page-wrapper') && !str_contains($icerik, '.mobile-bottom-bar'),
        'gerçek layout sınıfları .main-wrap / .bottom-nav kullanılmalı'
    );
}

kontrol(
    'raporlar/report.php: .table-wrap üzerinde break-inside: avoid yok (Sayfa 1 boşluğu düzeltildi)',
    str_contains($reportView, '.table-wrap { display: block !important;')
        && str_contains($reportView, 'break-inside: auto !important;')
);

kontrol(
    'raporlar/report.php: özet KPI kartları (.summary-grid) yazdırmada gizlenmiyor',
    !preg_match('/\.report-print-area\s+\.summary-grid[^}]*display\s*:\s*none/s', $reportView)
);

kontrol(
    'raporlar/musteri.php: filtre kriterleri kartı no-print sınıfına sahip',
    str_contains($musteriView, '<div class="customer-report-card no-print">')
);

kontrol(
    'raporlar/musteri.php: JS sayfalama gizli satırları yazdırmada görünür oluyor',
    str_contains($musteriView, '.js-page-hidden{display:table-row!important}')
        && str_contains($musteriView, "classList.toggle('js-page-hidden'")
);

kontrol(
    'ekstre/cari.php: .ext-panel yazdırmada overflow:visible ve özet bandı içeriyor',
    str_contains($ekstreView, 'overflow:visible!important')
        && str_contains($ekstreView, 'ext-print-sum')
);

kontrol(
    'layout/print.php: @media print içinde 210mm / 297mm taşma kuralı yok',
    !preg_match('/@media\s+print\s*\{[^}]*210mm/s', $layoutPrint)
        && !preg_match('/@media\s+print\s*\{[^}]*297mm/s', $layoutPrint)
);

// ── 3) Excel (.xlsx) dışa aktarma denetimi (CSV / sahte XLS kalmamalı) ────

$raporCtrl = oku($kok . '/app/controllers/RaporController.php');
$ekstreCtrl = oku($kok . '/app/controllers/EkstreController.php');
$nakitCtrl = oku($kok . '/app/controllers/NakitController.php');
$auditCtrl = oku($kok . '/app/controllers/AuditController.php');
$auditView = oku($kok . '/app/views/audit/index.php');
$frontCtrl = oku($kok . '/public/index.php');

kontrol('public/index.php XlsxExporter sınıfını yüklüyor', str_contains($frontCtrl, "require_once CORE_PATH . '/XlsxExporter.php';"));

kontrol(
    'raporlar/report.php artık istemci taraflı rapor.csv üretmiyor, sunucu ?export=xlsx kullanıyor',
    !str_contains($reportView, 'exportReportCsv')
        && !str_contains($reportView, 'text/csv')
        && str_contains($reportView, "\$excelQuery['export'] = 'xlsx'")
);

kontrol(
    'RaporController tüm rapor ve müşteri listesi dışa aktarmalarında XlsxExporter kullanıyor (CSV yok)',
    !str_contains($raporCtrl, 'fputcsv')
        && !str_contains($raporCtrl, 'text/csv')
        && str_contains($raporCtrl, 'XlsxExporter::download')
);

kontrol(
    'EkstreController::excel() sahte HTML .xls yerine gerçek .xlsx üretiyor',
    !str_contains($ekstreCtrl, 'application/vnd.ms-excel')
        && str_contains($ekstreCtrl, 'XlsxExporter::download')
);

kontrol(
    'NakitController::gelenEFaturaExport() CSV yerine gerçek .xlsx üretiyor',
    !str_contains($nakitCtrl, 'fputcsv')
        && !str_contains($nakitCtrl, 'text/csv')
        && str_contains($nakitCtrl, 'XlsxExporter::download')
);

kontrol(
    'AuditController::export() ve audit/index.php CSV yerine gerçek .xlsx kullanıyor',
    !str_contains($auditCtrl, 'fputcsv')
        && !str_contains($auditCtrl, 'text/csv')
        && str_contains($auditCtrl, 'XlsxExporter::download')
        && str_contains($auditView, "Excel'e Aktar")
);

// ── 4) XlsxExporter::build() fonksiyonel & OpenXML doğrulaması ────────────

$xlsxBin = XlsxExporter::build([
    'sheetName' => 'Basit Satış / Raporu: 2026*?',
    'title'     => 'Basit Satış Raporu',
    'meta'      => ['NYMAGRO TARIM SANAYİ VE TİCARET LİMİTED ŞİRKETİ', '2026 Dönemi', '07.12.2026 23:28'],
    'summary'   => [
        'Toplam satış tutarı'    => '3.603.305,00 TL',
        'Toplam KDV'             => '0,00 TL',
        'Toplam tahsilat'        => '3.043.338,00 TL',
        'Bekleyen tahsilat'      => '559.967,00 TL',
        'Fatura sayısı'          => 39,
        'Ortalama fatura tutarı' => '92.392,44 TL',
    ],
    'columns'   => [
        'fatura_tarihi'  => 'Tarih',
        'fatura_no'      => 'Fatura No',
        'cari_unvan'     => 'Müşteri Adı',
        'durum'          => 'Fatura Durumu',
        'ara_toplam'     => 'Ara Toplam',
        'kdv_tutari'     => 'KDV',
        'genel_toplam'   => 'Genel Toplam',
        'odenen_tutar'   => 'Tahsil Edilen',
        'kalan_tutar'    => 'Kalan Bakiye',
        'odeme_durumu'   => 'Ödeme Durumu',
    ],
    'rows'      => [
        [
            'fatura_tarihi' => '2026-12-07',
            'fatura_no'     => 'NYM-2026-000041',
            'cari_unvan'    => "DOĞTAR TARIM & İŞLETME \x0B",
            'durum'         => 'odendi',
            'ara_toplam'    => 27220.50,
            'kdv_tutari'    => 0,
            'genel_toplam'  => 27220.50,
            'odenen_tutar'  => 27220.50,
            'kalan_tutar'   => 0,
            'odeme_durumu'  => 'Ödendi',
        ],
        [
            'fatura_tarihi' => '2026-12-07',
            'fatura_no'     => 'NYM-2026-000039',
            'cari_unvan'    => 'NESA FİDE',
            'durum'         => 'onaylandi',
            'ara_toplam'    => 45150.00,
            'kdv_tutari'    => 0,
            'genel_toplam'  => 45150.00,
            'odenen_tutar'  => 0,
            'kalan_tutar'   => 45150.00,
            'odeme_durumu'  => 'Ödenmedi',
        ],
    ],
    'totals'    => true,
]);

kontrol('XlsxExporter::build() PK ZIP başlığı ile geçerli ikili üretiyor', str_starts_with($xlsxBin, "PK\x03\x04"));

$tmp = tempnam(sys_get_temp_dir(), 'nym_test_xlsx_');
file_put_contents($tmp, $xlsxBin);
$zip = new ZipArchive();
$opened = ($zip->open($tmp) === true);
kontrol('Üretilen .xlsx ZipArchive ile sorunsuz açılıyor', $opened);

if ($opened) {
    $expectedParts = [
        '[Content_Types].xml',
        '_rels/.rels',
        'docProps/core.xml',
        'docProps/app.xml',
        'xl/workbook.xml',
        'xl/_rels/workbook.xml.rels',
        'xl/styles.xml',
        'xl/worksheets/sheet1.xml',
    ];
    $allXmlValid = true;
    foreach ($expectedParts as $part) {
        $xml = $zip->getFromName($part);
        if (!is_string($xml) || $xml === '') {
            $allXmlValid = false;
            break;
        }
        $dom = new DOMDocument();
        if (!$dom->loadXML($xml)) {
            $allXmlValid = false;
            break;
        }
    }
    kontrol('Tüm 8 zorunlu OpenXML parçası mevcut ve geçerli XML', $allXmlValid);

    $stylesXml = (string)$zip->getFromName('xl/styles.xml');
    $sheetXml  = (string)$zip->getFromName('xl/worksheets/sheet1.xml');
    $wbXml     = (string)$zip->getFromName('xl/workbook.xml');

    kontrol(
        'styles.xml renkli başlık, tablo başlığı, zebra ve durum dolgu renklerini içeriyor',
        str_contains($stylesXml, 'FF1B365D')
            && str_contains($stylesXml, 'FF0D623A')
            && str_contains($stylesXml, 'FFF1F5F9')
            && str_contains($stylesXml, 'FFDCFCE7')
            && str_contains($stylesXml, 'FFFEE2E2')
            && str_contains($stylesXml, 'FFDBEAFE')
    );

    kontrol(
        'sheet1.xml OpenXML şema sırasını koruyor (sheetData < autoFilter < mergeCells < pageSetup)',
        strpos($sheetXml, '</sheetData>') < strpos($sheetXml, '<autoFilter ')
            && strpos($sheetXml, '<autoFilter ') < strpos($sheetXml, '<mergeCells ')
            && strpos($sheetXml, '<mergeCells ') < strpos($sheetXml, '<pageSetup ')
    );

    kontrol(
        'sheet1.xml sayısal tutar (t="n"), SUM() formülü, başlık sabitleme (frozen) ve Türkçe metin içeriyor',
        str_contains($sheetXml, 't="n"><v>27220.5</v>')
            && str_contains($sheetXml, '<f>SUM(')
            && str_contains($sheetXml, 'state="frozen"')
            && str_contains($sheetXml, 'DOĞTAR TARIM &amp; İŞLETME')
    );

    kontrol(
        'workbook.xml sayfa adını geçersiz Excel karakterlerinden temizliyor (<=31 karakter)',
        preg_match('/name="([^"]+)"/', $wbXml, $m) === 1
            && mb_strlen($m[1], 'UTF-8') <= 31
            && !preg_match('/[\\\\\/\?\*\[\]\:]/', $m[1])
    );

    $zip->close();
}
@unlink($tmp);

// Boş satırlı tablo da geçerli .xlsx üretmeli (autoFilter olmadan)
$emptyBin = XlsxExporter::build([
    'title'   => 'Boş Rapor',
    'columns' => ['a' => 'Tarih', 'b' => 'Tutar'],
    'rows'    => [],
    'totals'  => true,
]);
$tmpEmpty = tempnam(sys_get_temp_dir(), 'nym_test_empty_');
file_put_contents($tmpEmpty, $emptyBin);
$zEmpty = new ZipArchive();
$emptyOk = ($zEmpty->open($tmpEmpty) === true);
$emptySheet = $emptyOk ? (string)$zEmpty->getFromName('xl/worksheets/sheet1.xml') : '';
if ($emptyOk) {
    $zEmpty->close();
}
@unlink($tmpEmpty);
$domEmpty = new DOMDocument();
kontrol(
    'Boş kayıtlı rapor geçerli .xlsx üretiyor ve boş durum mesajını içeriyor',
    $emptyOk && $emptySheet !== '' && $domEmpty->loadXML($emptySheet) && str_contains($emptySheet, 'kayıt bulunamadı')
);

// ── Rapor ─────────────────────────────────────────────────────────────────

$gecen = array_values(array_filter($sonuclar, static fn(array $s): bool => $s['ok']));
$kalan = array_values(array_filter($sonuclar, static fn(array $s): bool => !$s['ok']));

echo "=== Yazdırma ekranları & Renkli XLSX export regresyon taraması ===\n";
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
