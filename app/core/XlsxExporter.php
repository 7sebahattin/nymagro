<?php
/**
 * XlsxExporter
 * --------------------------------------------------------
 * Harici kütüphane gerektirmeyen, saf PHP OpenXML (.xlsx) dışa aktarıcı.
 *
 * Özellikler:
 *   - Gerçek Office Open XML (.xlsx) — Microsoft Excel, LibreOffice Calc,
 *     Google Sheets ve Apple Numbers ile uyarısız açılır.
 *   - Kurumsal renkli başlık bandı, bilgi/filtre satırı ve özet KPI kartları.
 *   - Renkli tablo başlıkları, zebra (dönüşümlü) satır renkleri, sütun tipine
 *     göre hafif renklendirme ve anlamsal durum vurguları (yeşil/kırmızı/amber).
 *   - Gerçek sayısal hücreler (t="n") ve Excel para/sayı biçimleri — kullanıcı
 *     Excel'de metin ayrıştırmadan doğrudan TOPLA/filtre/grafik kullanabilir.
 *   - Canlı SUM() formüllü ve ön-hesaplanmış değerli alt toplam satırı.
 *   - Otomatik sütun genişliği, otomatik filtre (AutoFilter), başlık satırı
 *     sabitleme (Freeze Panes) ve yatay A4 yazdırma ayarı.
 *   - ZipArchive yoksa saf PHP ZIP yedekleyici ile her ortamda çalışır.
 */
final class XlsxExporter
{
    // ── Stil indeksleri (xl/styles.xml cellXfs sırasıyla birebir eşleşir) ──
    private const S_DEFAULT        = 0;
    private const S_TITLE          = 1;  // Lacivert başlık bandı (beyaz kalın 14pt)
    private const S_SUBTITLE       = 2;  // Açık mavi bilgi/filtre satırı
    private const S_KPI_LABEL      = 3;  // Yeşil tonlu özet kart başlığı
    private const S_KPI_VALUE      = 4;  // Özet kart değeri (kalın lacivert)
    private const S_TH_LEFT        = 5;  // Tablo başlığı (sola hizalı, Nymagro yeşili)
    private const S_TH_CENTER      = 6;  // Tablo başlığı (ortalı)
    private const S_TH_RIGHT       = 7;  // Tablo başlığı (sağa hizalı)

    // Veri hücreleri — tek (beyaz) ve çift (açık gri-mavi zebra)
    private const S_TEXT_ODD       = 8;
    private const S_TEXT_EVEN      = 9;
    private const S_CENTER_ODD     = 10;
    private const S_CENTER_EVEN    = 11;
    private const S_MONEY_ODD      = 12; // Hafif mavi sütun tonu + #,##0.00 "TL"
    private const S_MONEY_EVEN     = 13;
    private const S_MONEY_NEG_ODD  = 14; // Negatif tutar (kırmızı metin)
    private const S_MONEY_NEG_EVEN = 15;
    private const S_NUM_ODD        = 16; // #,##0.00
    private const S_NUM_EVEN       = 17;
    private const S_INT_ODD        = 18; // #,##0
    private const S_INT_EVEN       = 19;
    private const S_PCT_ODD        = 20; // 0.00"%"
    private const S_PCT_EVEN       = 21;

    // Anlamsal durum / renkli sütun hücreleri
    private const S_BADGE_GREEN    = 22; // Ödendi / Alacaklı / Başarılı / Aktif
    private const S_BADGE_RED      = 23; // Ödenmedi / Borçlu / Gecikti / Başarısız
    private const S_BADGE_AMBER    = 24; // Kısmi / Bekliyor / Taslak / Uyarı
    private const S_BADGE_BLUE     = 25; // Bilgi / Onaylandı / Nötr vurgu
    private const S_DEBIT_MONEY    = 26; // Borç tutarı (hafif kırmızı zemin)
    private const S_CREDIT_MONEY   = 27; // Alacak tutarı (hafif yeşil zemin)
    private const S_BALANCE_MONEY  = 28; // Bakiye tutarı (kalın lacivert ton)

    // Alt toplam (Toplam) satırı
    private const S_TOTAL_TEXT     = 29;
    private const S_TOTAL_MONEY    = 30;
    private const S_TOTAL_NUM      = 31;
    private const S_TOTAL_INT      = 32;

    // Boş veri mesajı
    private const S_EMPTY          = 33;

    // Devir / vurgulu satır
    private const S_HIGHLIGHT_TEXT  = 34;
    private const S_HIGHLIGHT_MONEY = 35;

    /**
     * .xlsx dosyasını üretir ve HTTP indirme yanıtı olarak gönderip çıkar.
     */
    public static function download(string $filename, array $config): void
    {
        if (!str_ends_with(strtolower($filename), '.xlsx')) {
            $filename .= '.xlsx';
        }
        $filename = self::sanitizeDownloadName($filename);
        $binary = self::build($config);

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($binary));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        echo $binary;
        exit;
    }

    /**
     * Güvenli, ASCII-temiz indirme dosya adı üretir (.xlsx uzantılı).
     */
    public static function safeFilename(string $base, string $fallback = 'rapor'): string
    {
        $map = [
            'ç' => 'c', 'Ç' => 'C', 'ğ' => 'g', 'Ğ' => 'G',
            'ı' => 'i', 'İ' => 'I', 'ö' => 'o', 'Ö' => 'O',
            'ş' => 's', 'Ş' => 'S', 'ü' => 'u', 'Ü' => 'U',
        ];
        $clean = strtr($base, $map);
        $clean = strtolower($clean);
        $clean = preg_replace('/\.xlsx$/i', '', $clean) ?? $clean;
        $clean = preg_replace('/[^a-z0-9_-]+/', '_', $clean) ?? '';
        $clean = trim($clean, '_-');
        if ($clean === '') {
            $clean = $fallback;
        }
        return $clean . '.xlsx';
    }

    /**
     * Yapılandırmaya göre tam, geçerli .xlsx ikili içeriğini üretir.
     */
    public static function build(array $config): string
    {
        $title       = trim((string)($config['title'] ?? 'Rapor'));
        $subtitle    = trim((string)($config['subtitle'] ?? ''));
        $meta        = array_values(array_filter(array_map('strval', $config['meta'] ?? [])));
        $summary     = is_array($config['summary'] ?? null) ? $config['summary'] : [];
        $columns     = self::normalizeColumns($config['columns'] ?? []);
        $rows        = is_array($config['rows'] ?? null) ? array_values($config['rows']) : [];
        $totalsOpt   = $config['totals'] ?? false;
        $totalsLabel = (string)($config['totalsLabel'] ?? 'TOPLAM');
        $orientation = (($config['orientation'] ?? 'landscape') === 'portrait') ? 'portrait' : 'landscape';
        $sheetName   = self::sanitizeSheetName((string)($config['sheetName'] ?? $title));

        if ($subtitle === '' && !empty($meta)) {
            $subtitle = implode('  |  ', $meta);
        }

        $colCount = max(1, count($columns));
        $lastCol  = self::colLetter($colCount);

        // Sütun genişlik izleyici (karakter cinsinden)
        $colWidths = array_fill(1, $colCount, 10.0);
        foreach ($columns as $idx => $col) {
            $colNum = $idx + 1;
            $colWidths[$colNum] = max($colWidths[$colNum], self::measureText($col['label']) + 4.5);
        }

        $sheetRows = [];
        $merges    = [];
        $rowNum    = 1;

        // 1) Kurumsal başlık bandı
        $bannerCells = [];
        for ($c = 1; $c <= $colCount; $c++) {
            $bannerCells[] = self::inlineStrCell(self::colLetter($c) . $rowNum, $c === 1 ? $title : '', self::S_TITLE);
        }
        $sheetRows[] = self::wrapRow($rowNum, 28, $bannerCells);
        if ($colCount > 1) {
            $merges[] = "A{$rowNum}:{$lastCol}{$rowNum}";
        }
        $rowNum++;

        // 2) Alt başlık (Şirket | Dönem | Tarih | Filtre özeti)
        if ($subtitle !== '') {
            $subCells = [];
            for ($c = 1; $c <= $colCount; $c++) {
                $subCells[] = self::inlineStrCell(self::colLetter($c) . $rowNum, $c === 1 ? $subtitle : '', self::S_SUBTITLE);
            }
            $sheetRows[] = self::wrapRow($rowNum, 20, $subCells);
            if ($colCount > 1) {
                $merges[] = "A{$rowNum}:{$lastCol}{$rowNum}";
            }
            $rowNum++;
        }

        // 3) Özet KPI kartları (varsa)
        if (!empty($summary)) {
            // Boş ayırıcı satır
            $sheetRows[] = self::wrapRow($rowNum, 8, []);
            $rowNum++;

            $kpiItems = [];
            foreach ($summary as $kLabel => $kVal) {
                $kpiItems[] = [(string)$kLabel, self::formatSummaryValue($kVal)];
            }

            $kpiCount = count($kpiItems);
            $maxPerRow = $colCount >= 6 ? max(1, (int)floor($colCount / 2)) : max(1, $colCount);
            $rowCount  = max(1, (int)ceil($kpiCount / $maxPerRow));
            $perRow    = (int)ceil($kpiCount / $rowCount);
            $span      = max(1, min(3, (int)floor($colCount / $perRow)));
            $chunks    = array_chunk($kpiItems, $perRow);

            foreach ($chunks as $chunk) {
                $labelRowNum = $rowNum;
                $valRowNum   = $rowNum + 1;
                $labelCells  = [];
                $valCells    = [];

                $colCursor = 1;
                foreach ($chunk as [$kLabel, $kVal]) {
                    $startCol = $colCursor;
                    $endCol   = min($colCount, $colCursor + $span - 1);
                    for ($c = $startCol; $c <= $endCol; $c++) {
                        $labelCells[] = self::inlineStrCell(self::colLetter($c) . $labelRowNum, $c === $startCol ? $kLabel : '', self::S_KPI_LABEL);
                        $valCells[]   = self::inlineStrCell(self::colLetter($c) . $valRowNum, $c === $startCol ? $kVal : '', self::S_KPI_VALUE);
                    }
                    if ($endCol > $startCol) {
                        $merges[] = self::colLetter($startCol) . $labelRowNum . ':' . self::colLetter($endCol) . $labelRowNum;
                        $merges[] = self::colLetter($startCol) . $valRowNum . ':' . self::colLetter($endCol) . $valRowNum;
                    } else {
                        $need = max(self::measureText($kLabel), self::measureText($kVal)) + 3.0;
                        $colWidths[$startCol] = max($colWidths[$startCol], min(28.0, $need));
                    }
                    $colCursor = $endCol + 1;
                }

                $sheetRows[] = self::wrapRow($labelRowNum, 18, $labelCells);
                $sheetRows[] = self::wrapRow($valRowNum, 22, $valCells);
                $rowNum += 2;
            }
        }

        // Tablo öncesi küçük ayırıcı boşluk
        $sheetRows[] = self::wrapRow($rowNum, 8, []);
        $rowNum++;

        // 4) Tablo başlık satırı
        $headerRowNum = $rowNum;
        $headerCells  = [];
        foreach ($columns as $idx => $col) {
            $colNum = $idx + 1;
            $style = match ($col['align']) {
                'right'  => self::S_TH_RIGHT,
                'center' => self::S_TH_CENTER,
                default  => self::S_TH_LEFT,
            };
            $headerCells[] = self::inlineStrCell(self::colLetter($colNum) . $rowNum, $col['label'], $style);
        }
        $sheetRows[] = self::wrapRow($rowNum, 26, $headerCells);
        $rowNum++;

        // 5) Veri satırları
        $firstDataRow = $rowNum;
        $colSums      = array_fill(0, $colCount, 0.0);
        $colHasNum    = array_fill(0, $colCount, false);

        if (empty($rows)) {
            $emptyCells = [];
            for ($c = 1; $c <= $colCount; $c++) {
                $emptyCells[] = self::inlineStrCell(
                    self::colLetter($c) . $rowNum,
                    $c === 1 ? 'Bu filtreye uygun kayıt bulunamadı.' : '',
                    self::S_EMPTY
                );
            }
            $sheetRows[] = self::wrapRow($rowNum, 24, $emptyCells);
            if ($colCount > 1) {
                $merges[] = "A{$rowNum}:{$lastCol}{$rowNum}";
            }
            $lastDataRow = $rowNum;
            $rowNum++;
        } else {
            foreach ($rows as $rowIdx => $row) {
                $isEven = ($rowIdx % 2 === 1);
                $isHighlight = !empty($row['_highlight']);
                $rowCells = [];
                $maxLines = 1;

                foreach ($columns as $idx => $col) {
                    $colNum = $idx + 1;
                    $ref    = self::colLetter($colNum) . $rowNum;
                    $raw    = self::extractCellValue($row, $col['key'], $idx);
                    $type   = $col['type'];
                    $tint   = $col['tint'];

                    $numericVal = self::parseNumeric($raw, $type);
                    if ($numericVal !== null && in_array($type, ['money', 'number', 'int', 'percent'], true)) {
                        $colSums[$idx]   += $numericVal;
                        $colHasNum[$idx]  = true;
                        $style = self::pickNumericStyle($type, $tint, $numericVal, $isEven, $isHighlight);
                        $rowCells[] = self::numberCell($ref, $numericVal, $style);

                        $displayLen = strlen(number_format($numericVal, $type === 'int' ? 0 : 2, ',', '.'))
                            + ($type === 'money' ? 4 : ($type === 'percent' ? 2 : 1));
                        $colWidths[$colNum] = max($colWidths[$colNum], $displayLen + 3.0);
                    } else {
                        $text = self::formatTextValue($raw, $type);
                        $style = self::pickTextStyle($col, $text, $isEven, $isHighlight);
                        $rowCells[] = self::inlineStrCell($ref, $text, $style);

                        $lines = substr_count($text, "\n") + 1;
                        if ($lines > $maxLines) {
                            $maxLines = $lines;
                        }
                        $longestLine = self::measureLongestLine($text);
                        $colWidths[$colNum] = max($colWidths[$colNum], min(48.0, $longestLine + 3.5));
                    }
                }

                $rowHeight = max(20, min(64, $maxLines * 15 + 5));
                $sheetRows[] = self::wrapRow($rowNum, $rowHeight, $rowCells);
                $rowNum++;
            }
            $lastDataRow = $rowNum - 1;
        }

        // 6) Alt toplam satırı
        if (!empty($rows) && $totalsOpt !== false) {
            $customTotals = is_array($totalsOpt) ? $totalsOpt : null;
            $hasAnyTotal = false;
            $totalCells = [];

            foreach ($columns as $idx => $col) {
                $colNum = $idx + 1;
                $colLet = self::colLetter($colNum);
                $ref    = $colLet . $rowNum;
                $key    = $col['key'];

                if ($idx === 0) {
                    $totalCells[] = self::inlineStrCell($ref, $totalsLabel, self::S_TOTAL_TEXT);
                    continue;
                }

                $hasCustom = $customTotals !== null && (array_key_exists($key, $customTotals) || array_key_exists($idx, $customTotals));
                if ($hasCustom) {
                    $cVal = array_key_exists($key, $customTotals) ? $customTotals[$key] : $customTotals[$idx];
                    if ($cVal === null || $cVal === '') {
                        $totalCells[] = self::inlineStrCell($ref, '', self::S_TOTAL_TEXT);
                    } elseif (is_numeric($cVal)) {
                        $hasAnyTotal = true;
                        $numVal = (float)$cVal;
                        $tStyle = self::pickTotalStyle($col['type']);
                        $totalCells[] = self::numberCell($ref, $numVal, $tStyle);
                        $colWidths[$colNum] = max($colWidths[$colNum], strlen(number_format($numVal, 2, ',', '.')) + 6.5);
                    } else {
                        $hasAnyTotal = true;
                        $totalCells[] = self::inlineStrCell($ref, (string)$cVal, self::S_TOTAL_TEXT);
                    }
                    continue;
                }

                if ($customTotals === null && $col['sum'] && $colHasNum[$idx]) {
                    $hasAnyTotal = true;
                    $sumVal  = round($colSums[$idx], 4);
                    $formula = "SUM({$colLet}{$firstDataRow}:{$colLet}{$lastDataRow})";
                    $tStyle  = self::pickTotalStyle($col['type']);
                    $totalCells[] = self::formulaNumberCell($ref, $formula, $sumVal, $tStyle);
                    $colWidths[$colNum] = max($colWidths[$colNum], strlen(number_format($sumVal, 2, ',', '.')) + 6.5);
                } else {
                    $totalCells[] = self::inlineStrCell($ref, '', self::S_TOTAL_TEXT);
                }
            }

            if ($hasAnyTotal) {
                $sheetRows[] = self::wrapRow($rowNum, 24, $totalCells);
                $rowNum++;
            }
        }

        $totalRows = $rowNum - 1;
        $dimension = "A1:{$lastCol}{$totalRows}";
        $autoFilterRef = !empty($rows) ? "A{$headerRowNum}:{$lastCol}{$lastDataRow}" : null;
        $freezeAfterRow = ($headerRowNum <= 10) ? $headerRowNum : null;

        $sheetXml = self::buildWorksheetXml(
            $dimension,
            $colWidths,
            $sheetRows,
            $autoFilterRef,
            $merges,
            $freezeAfterRow,
            $orientation
        );

        $files = [
            '[Content_Types].xml'        => self::buildContentTypesXml(),
            '_rels/.rels'                => self::buildRootRelsXml(),
            'docProps/core.xml'          => self::buildCorePropsXml($title),
            'docProps/app.xml'           => self::buildAppPropsXml($sheetName),
            'xl/workbook.xml'            => self::buildWorkbookXml($sheetName),
            'xl/_rels/workbook.xml.rels' => self::buildWorkbookRelsXml(),
            'xl/styles.xml'              => self::buildStylesXml(),
            'xl/worksheets/sheet1.xml'   => $sheetXml,
        ];

        return self::packZip($files);
    }

    // ── Yardımcı Normalizasyon ────────────────────────────────────────────

    /**
     * @return array<int, array{key:string,label:string,type:string,align:string,sum:bool,tint:string}>
     */
    private static function normalizeColumns(array $columns): array
    {
        $out = [];
        foreach ($columns as $k => $col) {
            if (is_string($col)) {
                $key   = is_string($k) ? $k : (string)$k;
                $label = $col;
                $type  = self::inferColumnType($key, $label);
                $align = self::defaultAlignForType($type);
                $sum   = self::defaultSumForColumn($key, $type);
                $tint  = self::defaultTintForColumn($key, $type);
            } else {
                $key   = (string)($col['key'] ?? (is_string($k) ? $k : $k));
                $label = (string)($col['label'] ?? $key);
                $type  = (string)($col['type'] ?? self::inferColumnType($key, $label));
                $align = (string)($col['align'] ?? self::defaultAlignForType($type));
                $sum   = array_key_exists('sum', $col) ? (bool)$col['sum'] : self::defaultSumForColumn($key, $type);
                $tint  = (string)($col['tint'] ?? self::defaultTintForColumn($key, $type));
            }
            $out[] = [
                'key'   => $key,
                'label' => $label,
                'type'  => $type,
                'align' => $align,
                'sum'   => $sum,
                'tint'  => $tint,
            ];
        }
        return $out;
    }

    public static function inferColumnType(string $key, string $label = ''): string
    {
        $k = mb_strtolower($key, 'UTF-8');
        $l = mb_strtolower($label, 'UTF-8');

        if (str_contains($k, 'durum') || str_contains($k, 'sonuc') || str_contains($l, 'durum') || str_contains($l, 'sonuç')) {
            return 'status';
        }
        if (str_contains($k, 'tarih') || $k === 'vade' || $k === 'created_at' || str_contains($l, 'tarih')) {
            return 'date';
        }
        if (str_contains($k, 'marj') || str_contains($k, 'payi') || str_contains($k, 'orani') || str_contains($l, '%')) {
            return 'percent';
        }
        if (str_contains($k, 'sayisi') || str_contains($k, 'gunu') || str_contains($k, 'cesidi')
            || str_contains($k, 'gun_yeter') || str_contains($k, 'taksit_sayisi')) {
            return 'int';
        }
        if (str_contains($k, 'miktar') || str_contains($k, 'stok') && !str_contains($k, 'deger') && !str_contains($k, 'kodu') && !str_contains($k, 'uyari')) {
            if (str_contains($k, 'kodu') || str_contains($k, 'uyari') || str_contains($k, 'tarih')) {
                return 'text';
            }
            return 'number';
        }
        $moneyNeedles = [
            'toplam', 'tutar', 'kdv', 'fiyat', 'kar', 'bakiye', 'borc', 'alacak',
            'tahsilat', 'odeme', 'odenen', 'kalan', 'satis', 'alis', 'gelir', 'gider',
            'masraf', 'maas', 'prim', 'avans', 'kesinti', 'maliyet', 'matrah',
            'iskonto', 'ana_para', 'giris', 'cikis', 'risk_limiti', 'stok_degeri', 'degeri',
        ];
        foreach ($moneyNeedles as $needle) {
            if (str_contains($k, $needle)
                && !str_contains($k, 'miktar')
                && !str_contains($k, 'sayisi')
                && !str_contains($k, 'tarih')
                && !str_contains($k, 'durum')
                && !str_contains($k, 'yontem')
                && !str_contains($k, 'turu')
                && !str_contains($k, 'donustu')
                && !str_contains($k, 'faturasi_sayisi')
                && !str_contains($k, 'eleman')) {
                return 'money';
            }
        }
        return 'text';
    }

    private static function defaultAlignForType(string $type): string
    {
        return match ($type) {
            'money', 'number', 'int', 'percent' => 'right',
            'date', 'status'                    => 'center',
            default                             => 'left',
        };
    }

    private static function defaultSumForColumn(string $key, string $type): bool
    {
        if (!in_array($type, ['money', 'number', 'int'], true)) {
            return false;
        }
        $k = mb_strtolower($key, 'UTF-8');
        $noSum = ['ort_', 'ortalama', 'fiyat', 'birim_maliyet', 'birim_fiyat', 'oran', 'marj', 'payi', 'gecikme', 'kac_gun', 'kac_ay', 'hareketsiz', 'urun_id', 'minimum_stok', 'taksit_sayisi', 'risk_limiti'];
        foreach ($noSum as $needle) {
            if (str_contains($k, $needle)) {
                return false;
            }
        }
        return true;
    }

    private static function defaultTintForColumn(string $key, string $type): string
    {
        if ($type !== 'money') {
            return 'none';
        }
        $k = mb_strtolower($key, 'UTF-8');
        if ($k === 'borc' || $k === 'toplam_borc' || $k === 'gider_tutari' || $k === 'cikis') {
            return 'debit';
        }
        if ($k === 'alacak' || $k === 'toplam_alacak' || $k === 'gelir_tutari' || $k === 'giris' || $k === 'odenen_tutar' || $k === 'toplam_tahsilat') {
            return 'credit';
        }
        if (str_contains($k, 'bakiye') || $k === 'genel_toplam' || $k === 'net_gelir_gider_farki') {
            return 'balance';
        }
        return 'money';
    }

    private static function extractCellValue(array $row, string $key, int $idx)
    {
        if (array_key_exists($key, $row)) {
            return $row[$key];
        }
        if (array_key_exists($idx, $row)) {
            return $row[$idx];
        }
        return '';
    }

    private static function parseNumeric($raw, string $type): ?float
    {
        if ($raw === null || $raw === '' || is_bool($raw)) {
            return null;
        }
        if (is_int($raw) || is_float($raw)) {
            return (float)$raw;
        }
        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '' || $trimmed === '-') {
                return null;
            }
            if (is_numeric($trimmed)) {
                return (float)$trimmed;
            }
            // Türkçe formatlı tutar/sayı desteği (ör. "1.234,56 TL" veya "45,50")
            if (in_array($type, ['money', 'number', 'int', 'percent'], true)) {
                $clean = preg_replace('/\s*(TL|TRY|₺|%)\s*$/iu', '', $trimmed) ?? $trimmed;
                if (preg_match('/^-?\d{1,3}(\.\d{3})*(,\d+)?$/', $clean)) {
                    $clean = str_replace(['.', ','], ['', '.'], $clean);
                    return (float)$clean;
                }
                if (preg_match('/^-?\d+,\d+$/', $clean)) {
                    $clean = str_replace(',', '.', $clean);
                    return (float)$clean;
                }
            }
        }
        return null;
    }

    private static function formatTextValue($raw, string $type): string
    {
        if ($raw === null || $raw === '') {
            return '';
        }
        $str = trim((string)$raw);
        if ($type === 'date' && $str !== '' && $str !== '-' && $str !== '1000-01-01') {
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $str, $m)) {
                return "{$m[3]}.{$m[2]}.{$m[1]}";
            }
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})\s+(\d{2}:\d{2})(?::\d{2})?$/', $str, $m)) {
                return "{$m[3]}.{$m[2]}.{$m[1]} {$m[4]}";
            }
        }
        return $str;
    }

    private static function formatSummaryValue($val): string
    {
        if (is_float($val)) {
            return number_format($val, 2, ',', '.');
        }
        if (is_int($val)) {
            return number_format($val, 0, ',', '.');
        }
        return trim((string)$val);
    }

    private static function pickNumericStyle(string $type, string $tint, float $val, bool $isEven, bool $isHighlight): int
    {
        if ($isHighlight && $type === 'money') {
            return self::S_HIGHLIGHT_MONEY;
        }
        if ($type === 'int') {
            return $isEven ? self::S_INT_EVEN : self::S_INT_ODD;
        }
        if ($type === 'percent') {
            return $isEven ? self::S_PCT_EVEN : self::S_PCT_ODD;
        }
        if ($type === 'number') {
            return $isEven ? self::S_NUM_EVEN : self::S_NUM_ODD;
        }
        // money
        if ($tint === 'debit' && $val > 0.0001) {
            return self::S_DEBIT_MONEY;
        }
        if ($tint === 'credit' && $val > 0.0001) {
            return self::S_CREDIT_MONEY;
        }
        if ($tint === 'balance') {
            return $val < -0.0001 ? ($isEven ? self::S_MONEY_NEG_EVEN : self::S_MONEY_NEG_ODD) : self::S_BALANCE_MONEY;
        }
        if ($val < -0.0001) {
            return $isEven ? self::S_MONEY_NEG_EVEN : self::S_MONEY_NEG_ODD;
        }
        return $isEven ? self::S_MONEY_EVEN : self::S_MONEY_ODD;
    }

    private static function pickTextStyle(array $col, string $text, bool $isEven, bool $isHighlight): int
    {
        if ($isHighlight) {
            return self::S_HIGHLIGHT_TEXT;
        }
        if ($col['type'] === 'status' && $text !== '' && $text !== '-') {
            $badge = self::semanticBadgeStyle($text);
            if ($badge !== null) {
                return $badge;
            }
        }
        if ($col['align'] === 'center') {
            return $isEven ? self::S_CENTER_EVEN : self::S_CENTER_ODD;
        }
        return $isEven ? self::S_TEXT_EVEN : self::S_TEXT_ODD;
    }

    private static function semanticBadgeStyle(string $text): ?int
    {
        $n = mb_strtolower(trim($text), 'UTF-8');
        $redWords = ['ödenmedi', 'odenmedi', 'borçlu', 'borclu', 'vadesi geçmiş', 'vadesi gecmis', 'gecikti', 'yüksek', 'yuksek', 'başarısız', 'basarisiz', 'iptal', 'zarar', 'kritik', 'protestolu', 'pasif', 'eksik'];
        foreach ($redWords as $w) {
            if (str_contains($n, $w)) {
                return self::S_BADGE_RED;
            }
        }
        $amberWords = ['kısmi', 'kismi', 'bekliyor', 'taslak', 'orta', 'uyarı', 'uyari', 'ciro', 'yaklaş', 'yaklas'];
        foreach ($amberWords as $w) {
            if (str_contains($n, $w)) {
                return self::S_BADGE_AMBER;
            }
        }
        $greenWords = ['ödendi', 'odendi', 'alacaklı', 'alacakli', 'başarılı', 'basarili', 'aktif', 'tahsil', 'kâr', 'kar', 'normal', 'yeterli', 'evet', 'kapandı', 'kapandi'];
        foreach ($greenWords as $w) {
            if (str_contains($n, $w)) {
                return self::S_BADGE_GREEN;
            }
        }
        $blueWords = ['onaylandı', 'onaylandi', 'sıfır', 'sifir', 'portföy', 'portfoy', 'açık', 'acik'];
        foreach ($blueWords as $w) {
            if (str_contains($n, $w)) {
                return self::S_BADGE_BLUE;
            }
        }
        return null;
    }

    private static function pickTotalStyle(string $type): int
    {
        return match ($type) {
            'money'  => self::S_TOTAL_MONEY,
            'int'    => self::S_TOTAL_INT,
            'number' => self::S_TOTAL_NUM,
            default  => self::S_TOTAL_TEXT,
        };
    }

    // ── XML Hücre & Satır Üretimi ─────────────────────────────────────────

    private static function wrapRow(int $rowNum, float $height, array $cells): string
    {
        $hAttr = number_format($height, 1, '.', '');
        return '<row r="' . $rowNum . '" ht="' . $hAttr . '" customHeight="1">' . implode('', $cells) . '</row>';
    }

    private static function inlineStrCell(string $ref, string $value, int $style): string
    {
        $clean = self::xmlSafe($value);
        if ($clean === '') {
            return '<c r="' . $ref . '" s="' . $style . '"/>';
        }
        return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . $clean . '</t></is></c>';
    }

    private static function numberCell(string $ref, float $value, int $style): string
    {
        $num = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
        if ($num === '' || $num === '-0') {
            $num = '0';
        }
        return '<c r="' . $ref . '" s="' . $style . '" t="n"><v>' . $num . '</v></c>';
    }

    private static function formulaNumberCell(string $ref, string $formula, float $cachedValue, int $style): string
    {
        $num = rtrim(rtrim(number_format($cachedValue, 6, '.', ''), '0'), '.');
        if ($num === '' || $num === '-0') {
            $num = '0';
        }
        return '<c r="' . $ref . '" s="' . $style . '"><f>' . self::xmlSafe($formula) . '</f><v>' . $num . '</v></c>';
    }

    private static function xmlSafe(string $value): string
    {
        // XML 1.0 geçersiz kontrol karakterlerini temizle
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function colLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $index = intdiv($index - 1, 26);
        }
        return $letter;
    }

    private static function measureText(string $text): float
    {
        return (float)mb_strlen($text, 'UTF-8');
    }

    private static function measureLongestLine(string $text): float
    {
        $max = 0;
        foreach (explode("\n", $text) as $line) {
            $len = mb_strlen($line, 'UTF-8');
            if ($len > $max) {
                $max = $len;
            }
        }
        return (float)$max;
    }

    private static function sanitizeSheetName(string $name): string
    {
        $name = preg_replace('/[\\\\\/\?\*\[\]\:]+/', ' ', $name) ?? 'Rapor';
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if ($name === '') {
            $name = 'Rapor';
        }
        if (mb_strlen($name, 'UTF-8') > 31) {
            $name = rtrim(mb_substr($name, 0, 31, 'UTF-8'));
        }
        return $name;
    }

    private static function sanitizeDownloadName(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $name) ?? 'rapor.xlsx';
        $name = trim($name, '_');
        return $name !== '' ? $name : 'rapor.xlsx';
    }

    // ── OpenXML Parça Şablonları ──────────────────────────────────────────

    private static function buildWorksheetXml(
        string $dimension,
        array $colWidths,
        array $sheetRows,
        ?string $autoFilterRef,
        array $merges,
        ?int $freezeAfterRow,
        string $orientation
    ): string {
        $paneXml = '';
        if ($freezeAfterRow !== null && $freezeAfterRow >= 1) {
            $topLeft = 'A' . ($freezeAfterRow + 1);
            $paneXml = '<pane ySplit="' . $freezeAfterRow . '" topLeftCell="' . $topLeft . '" activePane="bottomLeft" state="frozen"/>'
                . '<selection pane="bottomLeft" activeCell="' . $topLeft . '" sqref="' . $topLeft . '"/>';
        }

        $colsXml = '<cols>';
        foreach ($colWidths as $colNum => $width) {
            $w = number_format(max(10.0, min(52.0, $width)), 2, '.', '');
            $colsXml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . $w . '" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $autoFilterXml = $autoFilterRef !== null
            ? '<autoFilter ref="' . $autoFilterRef . '"/>'
            : '';

        $mergeXml = '';
        if (!empty($merges)) {
            $mergeXml = '<mergeCells count="' . count($merges) . '">';
            foreach ($merges as $ref) {
                $mergeXml .= '<mergeCell ref="' . $ref . '"/>';
            }
            $mergeXml .= '</mergeCells>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<dimension ref="' . $dimension . '"/>'
            . '<sheetViews><sheetView showGridLines="1" workbookViewId="0">' . $paneXml . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="20"/>'
            . $colsXml
            . '<sheetData>' . implode('', $sheetRows) . '</sheetData>'
            . $autoFilterXml
            . $mergeXml
            . '<pageMargins left="0.35" right="0.35" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
            . '<pageSetup paperSize="9" orientation="' . $orientation . '" fitToWidth="1" fitToHeight="0"/>'
            . '</worksheet>';
    }

    private static function buildStylesXml(): string
    {
        // Fontlar:
        // 0: Normal koyu (10pt)
        // 1: Beyaz kalın 14pt (Başlık bandı)
        // 2: Lacivert italik 9.5pt (Alt başlık)
        // 3: Koyu yeşil kalın 9pt (KPI başlık)
        // 4: Koyu lacivert kalın 11pt (KPI değer)
        // 5: Beyaz kalın 10pt (Tablo başlığı)
        // 6: Koyu kırmızı kalın 10pt (Negatif / Borç / Kırmızı rozet)
        // 7: Koyu yeşil kalın 10pt (Alacak / Yeşil rozet)
        // 8: Koyu amber kalın 10pt (Uyarı / Kısmi rozet)
        // 9: Koyu mavi kalın 10pt (Bilgi rozet)
        // 10: Koyu lacivert kalın 10pt (Bakiye / Alt toplam / Vurgulu)
        // 11: Gri italik 10pt (Boş kayıt mesajı)
        $fonts = [
            '<font><sz val="10"/><color rgb="FF1E293B"/><name val="Calibri"/></font>',
            '<font><b/><sz val="14"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>',
            '<font><i/><sz val="9.5"/><color rgb="FF1E3A5F"/><name val="Calibri"/></font>',
            '<font><b/><sz val="9"/><color rgb="FF065F46"/><name val="Calibri"/></font>',
            '<font><b/><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/></font>',
            '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>',
            '<font><b/><sz val="10"/><color rgb="FF991B1B"/><name val="Calibri"/></font>',
            '<font><b/><sz val="10"/><color rgb="FF166534"/><name val="Calibri"/></font>',
            '<font><b/><sz val="10"/><color rgb="FF92400E"/><name val="Calibri"/></font>',
            '<font><b/><sz val="10"/><color rgb="FF1E40AF"/><name val="Calibri"/></font>',
            '<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>',
            '<font><i/><sz val="10"/><color rgb="FF64748B"/><name val="Calibri"/></font>',
        ];

        // Dolgular (0=none, 1=gray125 OpenXML zorunlu!):
        // 2: #1B365D — Kurumsal Lacivert (Başlık bandı)
        // 3: #E8F0FE — Açık Buz Mavisi (Alt başlık)
        // 4: #D1FAE5 — Açık Zümrüt (KPI etiketi)
        // 5: #F8FAFC — Çok Açık Gri (KPI değeri / Money tek satır)
        // 6: #0D623A — Nymagro Orman Yeşili (Tablo başlığı)
        // 7: #FFFFFF — Beyaz (Tek satır)
        // 8: #F1F5F9 — Soğuk Açık Gri (Zebra çift satır)
        // 9: #EBF2FA — Açık Mavi-Gri (Money çift satır)
        // 10: #DCFCE7 — Yumuşak Yeşil (Yeşil rozet / Alacak)
        // 11: #FEE2E2 — Yumuşak Kırmızı (Kırmızı rozet / Borç)
        // 12: #FEF3C7 — Yumuşak Amber (Amber rozet / Devir vurgu)
        // 13: #DBEAFE — Yumuşak Mavi (Bilgi rozet / Alt toplam / Bakiye)
        $fills = [
            '<fill><patternFill patternType="none"/></fill>',
            '<fill><patternFill patternType="gray125"/></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="FF1B365D"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="FFE8F0FE"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="FF0D623A"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="FFEBF2FA"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="FFDCFCE7"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/></patternFill></fill>',
            '<fill><patternFill patternType="solid"><fgColor rgb="FFDBEAFE"/></patternFill></fill>',
        ];

        // Kenarlıklar:
        // 0: Boş
        // 1: İnce gri veri hücresi (#CBD5E1)
        // 2: Tablo başlığı (beyaz dikey ayırıcı + koyu alt çizgi)
        // 3: Alt başlık (alt orta lacivert çizgi)
        // 4: KPI kartı (yumuşak yeşil kenarlık #6EE7B7)
        // 5: Alt toplam (üst orta lacivert, alt çift lacivert — muhasebe standardı)
        $borders = [
            '<border><left/><right/><top/><bottom/><diagonal/></border>',
            '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/></border>',
            '<border><left style="thin"><color rgb="FF15803D"/></left><right style="thin"><color rgb="FF15803D"/></right><top style="thin"><color rgb="FF0A4A2B"/></top><bottom style="medium"><color rgb="FF064E3B"/></bottom><diagonal/></border>',
            '<border><left style="thin"><color rgb="FFBFDBFE"/></left><right style="thin"><color rgb="FFBFDBFE"/></right><top/><bottom style="medium"><color rgb="FF1B365D"/></bottom><diagonal/></border>',
            '<border><left style="thin"><color rgb="FF6EE7B7"/></left><right style="thin"><color rgb="FF6EE7B7"/></right><top style="thin"><color rgb="FF6EE7B7"/></top><bottom style="thin"><color rgb="FF6EE7B7"/></bottom><diagonal/></border>',
            '<border><left style="thin"><color rgb="FF93C5FD"/></left><right style="thin"><color rgb="FF93C5FD"/></right><top style="medium"><color rgb="FF1B365D"/></top><bottom style="double"><color rgb="FF1B365D"/></bottom><diagonal/></border>',
        ];

        // Özel sayı biçimleri:
        // 164: #,##0.00" TL"
        // 165: #,##0.00
        // 166: #,##0
        // 167: 0.00"%"
        $numFmts = [
            '<numFmt numFmtId="164" formatCode="#,##0.00&quot; TL&quot;"/>',
            '<numFmt numFmtId="165" formatCode="#,##0.00"/>',
            '<numFmt numFmtId="166" formatCode="#,##0"/>',
            '<numFmt numFmtId="167" formatCode="0.00&quot;%&quot;"/>',
        ];

        $xf = static function (int $numFmt, int $font, int $fill, int $border, string $hAlign = 'left', bool $wrap = false): string {
            $wrapAttr = $wrap ? ' wrapText="1"' : '';
            return '<xf numFmtId="' . $numFmt . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
                . ' applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
                . '<alignment horizontal="' . $hAlign . '" vertical="center"' . $wrapAttr . '/>'
                . '</xf>';
        };

        // İndeksler üstteki S_* sabitleriyle birebir aynı sırada olmalı!
        $cellXfs = [
            0  => $xf(0,   0,  0, 0, 'left',   false), // S_DEFAULT
            1  => $xf(0,   1,  2, 0, 'left',   false), // S_TITLE
            2  => $xf(0,   2,  3, 3, 'left',   true),  // S_SUBTITLE
            3  => $xf(0,   3,  4, 4, 'center', true),  // S_KPI_LABEL
            4  => $xf(0,   4,  5, 4, 'center', false), // S_KPI_VALUE
            5  => $xf(0,   5,  6, 2, 'left',   true),  // S_TH_LEFT
            6  => $xf(0,   5,  6, 2, 'center', true),  // S_TH_CENTER
            7  => $xf(0,   5,  6, 2, 'right',  true),  // S_TH_RIGHT
            8  => $xf(0,   0,  7, 1, 'left',   true),  // S_TEXT_ODD
            9  => $xf(0,   0,  8, 1, 'left',   true),  // S_TEXT_EVEN
            10 => $xf(0,   0,  7, 1, 'center', false), // S_CENTER_ODD
            11 => $xf(0,   0,  8, 1, 'center', false), // S_CENTER_EVEN
            12 => $xf(164, 0,  5, 1, 'right',  false), // S_MONEY_ODD
            13 => $xf(164, 0,  9, 1, 'right',  false), // S_MONEY_EVEN
            14 => $xf(164, 6,  5, 1, 'right',  false), // S_MONEY_NEG_ODD
            15 => $xf(164, 6,  9, 1, 'right',  false), // S_MONEY_NEG_EVEN
            16 => $xf(165, 0,  7, 1, 'right',  false), // S_NUM_ODD
            17 => $xf(165, 0,  8, 1, 'right',  false), // S_NUM_EVEN
            18 => $xf(166, 0,  7, 1, 'right',  false), // S_INT_ODD
            19 => $xf(166, 0,  8, 1, 'right',  false), // S_INT_EVEN
            20 => $xf(167, 0,  7, 1, 'right',  false), // S_PCT_ODD
            21 => $xf(167, 0,  8, 1, 'right',  false), // S_PCT_EVEN
            22 => $xf(0,   7, 10, 1, 'center', false), // S_BADGE_GREEN
            23 => $xf(0,   6, 11, 1, 'center', false), // S_BADGE_RED
            24 => $xf(0,   8, 12, 1, 'center', false), // S_BADGE_AMBER
            25 => $xf(0,   9, 13, 1, 'center', false), // S_BADGE_BLUE
            26 => $xf(164, 6, 11, 1, 'right',  false), // S_DEBIT_MONEY
            27 => $xf(164, 7, 10, 1, 'right',  false), // S_CREDIT_MONEY
            28 => $xf(164,10, 13, 1, 'right',  false), // S_BALANCE_MONEY
            29 => $xf(0,  10, 13, 5, 'left',   false), // S_TOTAL_TEXT
            30 => $xf(164,10, 13, 5, 'right',  false), // S_TOTAL_MONEY
            31 => $xf(165,10, 13, 5, 'right',  false), // S_TOTAL_NUM
            32 => $xf(166,10, 13, 5, 'right',  false), // S_TOTAL_INT
            33 => $xf(0,  11,  5, 1, 'center', false), // S_EMPTY
            34 => $xf(0,  10, 12, 1, 'left',   true),  // S_HIGHLIGHT_TEXT
            35 => $xf(164,10, 12, 1, 'right',  false), // S_HIGHLIGHT_MONEY
        ];

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="' . count($numFmts) . '">' . implode('', $numFmts) . '</numFmts>'
            . '<fonts count="' . count($fonts) . '">' . implode('', $fonts) . '</fonts>'
            . '<fills count="' . count($fills) . '">' . implode('', $fills) . '</fills>'
            . '<borders count="' . count($borders) . '">' . implode('', $borders) . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="' . count($cellXfs) . '">' . implode('', $cellXfs) . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private static function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';
    }

    private static function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    private static function buildWorkbookXml(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::xmlSafe($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private static function buildWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private static function buildCorePropsXml(string $title): string
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $creator = defined('APP_NAME') ? (string)APP_NAME : 'Nymagro';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
            . ' xmlns:dc="http://purl.org/dc/elements/1.1/"'
            . ' xmlns:dcterms="http://purl.org/dc/terms/"'
            . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . self::xmlSafe($title) . '</dc:title>'
            . '<dc:creator>' . self::xmlSafe($creator) . '</dc:creator>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
            . '</cp:coreProperties>';
    }

    private static function buildAppPropsXml(string $sheetName): string
    {
        $app = defined('APP_NAME') ? (string)APP_NAME : 'Nymagro';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"'
            . ' xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            . '<Application>' . self::xmlSafe($app) . '</Application>'
            . '<TitlesOfParts><vt:vector size="1" baseType="lpstr"><vt:lpstr>' . self::xmlSafe($sheetName) . '</vt:lpstr></vt:vector></TitlesOfParts>'
            . '</Properties>';
    }

    // ── ZIP Paketleyici (ZipArchive + Saf PHP Yedek) ──────────────────────

    /**
     * @param array<string, string> $files
     */
    private static function packZip(array $files): string
    {
        if (class_exists('ZipArchive')) {
            $tmp = tempnam(sys_get_temp_dir(), 'nym_xlsx_');
            if ($tmp !== false) {
                $zip = new ZipArchive();
                if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                    foreach ($files as $path => $content) {
                        $zip->addFromString($path, $content);
                    }
                    $zip->close();
                    $data = @file_get_contents($tmp);
                    @unlink($tmp);
                    if ($data !== false && $data !== '') {
                        return $data;
                    }
                } else {
                    @unlink($tmp);
                }
            }
        }

        // Saf PHP ZIP oluşturucu (ZipArchive eklentisi olmayan sunucular için)
        $localData  = '';
        $centralDir = '';
        $offset     = 0;
        $count      = 0;
        $useDeflate = function_exists('gzdeflate');

        foreach ($files as $name => $content) {
            $crc        = crc32($content) & 0xFFFFFFFF;
            $uncompSize = strlen($content);
            if ($useDeflate) {
                $compressed = gzdeflate($content, 6);
                $method     = 8;
            } else {
                $compressed = $content;
                $method     = 0;
            }
            $compSize = strlen($compressed);
            $nameLen  = strlen($name);

            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034b50,
                20,
                0x0800, // UTF-8
                $method,
                0,
                0,
                $crc,
                $compSize,
                $uncompSize,
                $nameLen,
                0
            );
            $localData .= $localHeader . $name . $compressed;

            $centralHeader = pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,
                20,
                0x0800,
                $method,
                0,
                0,
                $crc,
                $compSize,
                $uncompSize,
                $nameLen,
                0,
                0,
                0,
                0,
                32,
                $offset
            );
            $centralDir .= $centralHeader . $name;

            $offset += strlen($localHeader) + $nameLen + $compSize;
            $count++;
        }

        $eocd = pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            $count,
            $count,
            strlen($centralDir),
            $offset,
            0
        );

        return $localData . $centralDir . $eocd;
    }
}
