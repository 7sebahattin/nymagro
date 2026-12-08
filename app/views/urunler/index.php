<?php
/**
 * View: urunler/index.php
 * Ürün ve Hizmetler Yönetimi — Açık / Koyu Tema Uyumlu Modern Tasarım
 */
$urunler     = $urunler ?? [];
$toplam      = (int)($toplam ?? count($urunler));
$arama       = (string)($arama ?? '');
$tipFlt      = (string)($tipFlt ?? '');
$katFlt      = (string)($katFlt ?? '');
$markaFlt    = (string)($markaFlt ?? '');
$kategoriler = $kategoriler ?? [];
$markalar    = $markalar ?? [];
$sayfa       = max(1, (int)($sayfa ?? 1));
$sayfaSayisi = max(1, (int)($sayfaSayisi ?? 1));
$limit           = max(1, (int)($limit ?? 50));
$flash           = $flash ?? [];
$hareketHaritasi = is_array($hareketHaritasi ?? null) ? $hareketHaritasi : [];

// Controller'dan $ozet gelmezse (ör. statik test render'ı) mevcut listeden hesapla
if (!isset($ozet) || !is_array($ozet)) {
    $ozet = [
        'toplam_kayit'  => $toplam,
        'toplam_stok'   => 0.0,
        'sitede_sayisi' => 0,
        'fiyat_eksik'   => 0,
    ];
    foreach ($urunler as $u) {
        if (($u['tip'] ?? 'urun') === 'urun' && ($u['stok_takibi'] ?? 'normal') !== 'yok') {
            $ozet['toplam_stok'] += (float)($u['stok_miktari'] ?? 0);
        }
        if (!empty($u['eticaret'])) {
            $ozet['sitede_sayisi']++;
        }
        if ((float)($u['satis_fiyati'] ?? 0) <= 0) {
            $ozet['fiyat_eksik']++;
        }
    }
}

$maxStok = 1.0;
foreach ($urunler as $u) {
    if (($u['tip'] ?? 'urun') === 'urun') {
        $s = (float)($u['stok_miktari'] ?? 0);
        if ($s > $maxStok) {
            $maxStok = $s;
        }
    }
}

$fmtPara = static function (float $tutar, string $pb = 'TRY'): string {
    $sembol = match (strtoupper($pb)) {
        'USD' => '$',
        'EUR' => '€',
        'GBP' => '£',
        default => '₺',
    };
    return number_format($tutar, 2, ',', '.') . ' ' . $sembol;
};

$fmtStok = static function (float $miktar): string {
    if (abs($miktar - round($miktar)) < 0.0005) {
        return number_format($miktar, 0, ',', '.');
    }
    return rtrim(rtrim(number_format($miktar, 2, ',', '.'), '0'), ',');
};

$qStr = static fn(array $extra = []): string => http_build_query(array_filter(array_merge(
    ['ara' => $arama, 'tip' => $tipFlt, 'kategori' => $katFlt, 'marka' => $markaFlt, 'sayfa' => $sayfa],
    $extra
), static fn($v): bool => $v !== '' && $v !== null));

$baslangic = $toplam > 0 ? (($sayfa - 1) * $limit + 1) : 0;
$bitis     = min($sayfa * $limit, $toplam);
?>

<style>
  /* ── Ürün & Hizmetler Yönetimi: Koyu (varsayılan) & Açık Tema Tokenları ── */
  .urn-page {
    --urn-surface: var(--card-bg);
    --urn-surface-subtle: #162036;
    --urn-surface-hover: var(--surface-2);
    --urn-thead: #151f33;
    --urn-segment-bg: #0c1322;
    --urn-segment-active: #1e2b45;
    --urn-bar-track: #24324d;

    --urn-blue-bg: rgba(59, 130, 246, .16);
    --urn-blue-text: #93c5fd;
    --urn-blue-border: rgba(59, 130, 246, .32);

    --urn-purple-bg: rgba(139, 92, 246, .16);
    --urn-purple-text: #c4b5fd;
    --urn-purple-border: rgba(139, 92, 246, .32);

    --urn-green-bg: rgba(16, 185, 129, .16);
    --urn-green-text: #6ee7b7;
    --urn-green-border: rgba(16, 185, 129, .32);

    --urn-amber-bg: rgba(245, 158, 11, .16);
    --urn-amber-text: #fcd34d;
    --urn-amber-border: rgba(245, 158, 11, .32);

    --urn-neutral-bg: rgba(148, 163, 184, .14);
    --urn-neutral-text: #cbd5e1;
    --urn-neutral-border: rgba(148, 163, 184, .28);

    max-width: 1400px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: 20px;
  }

  body[data-theme="acik"] .urn-page {
    --urn-surface: #ffffff;
    --urn-surface-subtle: #f1f5f9;
    --urn-surface-hover: #f8fafc;
    --urn-thead: #f8fafc;
    --urn-segment-bg: #edf2f7;
    --urn-segment-active: #ffffff;
    --urn-bar-track: #e2e8f0;

    --urn-blue-bg: #eff6ff;
    --urn-blue-text: #1d4ed8;
    --urn-blue-border: #bfdbfe;

    --urn-purple-bg: #f5f3ff;
    --urn-purple-text: #6d28d9;
    --urn-purple-border: #ddd6fe;

    --urn-green-bg: #ecfdf5;
    --urn-green-text: #047857;
    --urn-green-border: #a7f3d0;

    --urn-amber-bg: #fffbeb;
    --urn-amber-text: #b45309;
    --urn-amber-border: #fde68a;

    --urn-neutral-bg: #f1f5f9;
    --urn-neutral-text: #334155;
    --urn-neutral-border: #cbd5e1;
  }

  /* ── Üst Başlık & Split Aksiyon Butonu ── */
  .urn-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
  }
  .urn-title-wrap {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
  }
  .urn-title-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    background: var(--urn-green-bg);
    border: 1px solid var(--urn-green-border);
    color: var(--urn-green-text);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
  }
  .urn-title {
    font-size: 20px;
    font-weight: 800;
    color: var(--text);
    margin: 0;
    line-height: 1.25;
    letter-spacing: -0.02em;
  }
  .urn-subtitle {
    font-size: 13px;
    color: var(--muted);
    margin: 2px 0 0;
  }

  /* Split Buton */
  .urn-split-wrap {
    position: relative;
    display: inline-flex;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(5, 150, 105, .24);
  }
  .urn-btn-add {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 16px;
    border-radius: 10px 0 0 10px;
    background: #059669;
    color: #ffffff;
    font-size: 13.5px;
    font-weight: 600;
    text-decoration: none;
    border: none;
    cursor: pointer;
    transition: background .16s;
  }
  .urn-btn-add:hover { background: #047857; color: #ffffff; }
  .urn-btn-caret {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 10px 11px;
    border-radius: 0 10px 10px 0;
    background: #059669;
    color: #ffffff;
    border: none;
    border-left: 1px solid rgba(255, 255, 255, .26);
    cursor: pointer;
    font-size: 12px;
    transition: background .16s;
  }
  .urn-btn-caret:hover { background: #047857; color: #ffffff; }

  .urn-dropdown {
    display: none;
    position: absolute;
    right: 0;
    top: calc(100% + 8px);
    min-width: 228px;
    background: var(--ink);
    border: 1px solid var(--border2);
    border-radius: 12px;
    box-shadow: 0 14px 36px rgba(0, 0, 0, .28);
    padding: 6px;
    z-index: 320;
  }
  .urn-dropdown.open { display: block; }
  .urn-dd-item {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 9px 12px;
    border-radius: 8px;
    border: none;
    background: transparent;
    color: var(--text2);
    font-size: 13px;
    font-weight: 500;
    text-decoration: none;
    text-align: left;
    cursor: pointer;
    transition: background .14s, color .14s;
  }
  .urn-dd-item:hover { background: var(--surface-2); color: var(--text); }
  .urn-dd-item i { width: 16px; text-align: center; font-size: 13px; }
  .urn-dd-item .ico-blue   { color: var(--urn-blue-text); }
  .urn-dd-item .ico-purple { color: var(--urn-purple-text); }
  .urn-dd-item .ico-green  { color: var(--urn-green-text); }
  .urn-dd-divider { height: 1px; background: var(--border); margin: 5px 4px; }

  /* ── 4'lü KPI Özet Şeridi ── */
  .urn-kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
  }
  .urn-kpi-card {
    background: var(--urn-surface);
    border: 1px solid var(--border);
    border-radius: 14px;
    box-shadow: var(--shadow-card);
    padding: 16px 18px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
  }
  .urn-kpi-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--muted);
    margin: 0;
  }
  .urn-kpi-value {
    font-size: 23px;
    font-weight: 800;
    color: var(--text);
    margin: 5px 0 0;
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
  }
  .urn-kpi-unit {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--muted);
    margin-left: 2px;
  }
  .urn-kpi-ico {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 17px;
    flex-shrink: 0;
  }
  .urn-kpi-ico.blue   { background: var(--urn-blue-bg);   color: var(--urn-blue-text); }
  .urn-kpi-ico.purple { background: var(--urn-purple-bg); color: var(--urn-purple-text); }
  .urn-kpi-ico.green  { background: var(--urn-green-bg);  color: var(--urn-green-text); }
  .urn-kpi-ico.amber  { background: var(--urn-amber-bg);  color: var(--urn-amber-text); }

  /* ── Ana Tablo Kartı ── */
  .urn-card {
    background: var(--urn-surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    box-shadow: var(--shadow-card);
    overflow: hidden;
  }

  /* Filtre & Arama Araç Çubuğu */
  .urn-toolbar {
    padding: 14px 18px;
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
  }
  .urn-filters {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    max-width: 100%;
  }

  /* Segmentli Sekmeler */
  .urn-segment-group {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 4px;
    border-radius: 11px;
    background: var(--urn-segment-bg);
    border: 1px solid var(--border);
  }
  .urn-segment-btn {
    padding: 6px 14px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    color: var(--text2);
    text-decoration: none;
    transition: background .16s, color .16s, box-shadow .16s;
    white-space: nowrap;
  }
  .urn-segment-btn:hover:not(.active) {
    color: var(--text);
    background: var(--urn-surface-hover);
  }
  .urn-segment-btn.active {
    background: var(--urn-segment-active);
    color: var(--text);
    font-weight: 700;
    border: 1px solid var(--border2);
    box-shadow: 0 1px 3px rgba(0, 0, 0, .14);
  }

  .urn-select {
    height: 38px;
    padding: 0 12px;
    border: 1px solid var(--border2);
    border-radius: 10px;
    font-size: 13px;
    font-weight: 500;
    color: var(--text);
    background: var(--input-bg);
    min-width: 152px;
    cursor: pointer;
    outline: none;
    transition: border-color .15s, box-shadow .15s;
  }
  .urn-select:focus {
    border-color: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, .18);
  }

  /* Arama Kutusu */
  .urn-search-box {
    position: relative;
    width: 280px;
    max-width: 100%;
  }
  .urn-search-box > i.fa-magnifying-glass {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--muted);
    font-size: 13px;
    pointer-events: none;
  }
  .urn-search-input {
    width: 100%;
    height: 38px;
    padding: 0 34px 0 36px;
    border: 1px solid var(--border2);
    border-radius: 10px;
    font-size: 13.5px;
    color: var(--text);
    background: var(--input-bg);
    outline: none;
    transition: border-color .15s, box-shadow .15s;
  }
  .urn-search-input:focus {
    border-color: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, .18);
  }
  .urn-search-clear {
    position: absolute;
    right: 8px;
    top: 50%;
    transform: translateY(-50%);
    width: 24px;
    height: 24px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--muted);
    text-decoration: none;
    font-size: 13px;
  }
  .urn-search-clear:hover { background: var(--surface-2); color: var(--text); }

  /* ── Tablo ── */
  .urn-table-wrap {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
  }
  .urn-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 680px;
    font-variant-numeric: tabular-nums;
  }
  .urn-table thead tr {
    background: var(--urn-thead);
    border-bottom: 1px solid var(--border);
  }
  .urn-table thead th {
    padding: 12px 16px;
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--text2);
    text-align: left;
    white-space: nowrap;
  }
  .urn-table thead th.col-num { text-align: right; width: 170px; }
  .urn-table thead th.col-act { text-align: right; width: 112px; }

  .urn-sort-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: transparent;
    border: none;
    padding: 0;
    color: inherit;
    font: inherit;
    text-transform: inherit;
    letter-spacing: inherit;
    cursor: pointer;
  }
  .urn-sort-btn:hover { color: var(--text); }
  .urn-sort-btn .sort-ico { font-size: 11px; opacity: .55; }
  .urn-sort-btn.is-sorted .sort-ico { opacity: 1; color: #10b981; }

  .urn-row {
    border-bottom: 1px solid var(--border);
    transition: background .14s ease;
  }
  .urn-row:last-child { border-bottom: none; }
  .urn-row:hover { background: var(--urn-surface-hover); }
  .urn-row td {
    padding: 14px 16px;
    vertical-align: middle;
    color: var(--text);
  }

  /* Ürün Adı & Rozetler */
  .urn-name-line {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 7px;
  }
  .urn-name-link {
    font-size: 14px;
    font-weight: 700;
    color: var(--text);
    text-decoration: none;
    letter-spacing: -0.01em;
    transition: color .14s;
  }
  .urn-name-link:hover { color: #10b981; text-decoration: underline; }

  .urn-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 8px;
    border-radius: 6px;
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: .03em;
    text-transform: uppercase;
    white-space: nowrap;
  }
  .urn-pill-ticari  { background: var(--urn-blue-bg);    color: var(--urn-blue-text);    border: 1px solid var(--urn-blue-border); }
  .urn-pill-hizmet  { background: var(--urn-purple-bg);  color: var(--urn-purple-text);  border: 1px solid var(--urn-purple-border); }
  .urn-pill-sitede  { background: var(--urn-green-bg);   color: var(--urn-green-text);   border: 1px solid var(--urn-green-border); }
  .urn-pill-kod     { background: var(--urn-neutral-bg); color: var(--urn-neutral-text); border: 1px solid var(--urn-neutral-border); }

  .urn-meta-line {
    margin-top: 4px;
    font-size: 12px;
    color: var(--muted);
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
  }
  .urn-meta-dot { opacity: .55; }

  /* Fiyat Hücresi */
  .urn-td-num { text-align: right; white-space: nowrap; }
  .urn-price-val {
    font-size: 14px;
    font-weight: 700;
    color: var(--text);
  }
  .urn-price-empty {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
  }
  .urn-dash { color: var(--muted); font-size: 14px; }
  .urn-add-price-link {
    opacity: 0;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 11.5px;
    font-weight: 600;
    color: var(--urn-green-text);
    background: var(--urn-green-bg);
    border: 1px solid var(--urn-green-border);
    text-decoration: none;
    transition: opacity .15s, filter .15s;
  }
  .urn-row:hover .urn-add-price-link,
  .urn-add-price-link:focus { opacity: 1; }
  .urn-add-price-link:hover { filter: brightness(1.06); color: var(--urn-green-text); }

  /* Stok Hücresi & İlerleme Çubuğu */
  .urn-stock-box {
    display: inline-flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 5px;
  }
  .urn-stock-val {
    font-size: 14px;
    font-weight: 700;
    color: var(--text);
  }
  .urn-stock-unit {
    font-size: 12px;
    font-weight: 500;
    color: var(--muted);
  }
  .urn-bar-track {
    width: 68px;
    height: 6px;
    border-radius: 999px;
    background: var(--urn-bar-track);
    overflow: hidden;
  }
  .urn-bar-fill {
    height: 100%;
    border-radius: 999px;
    transition: width .3s ease;
  }
  .urn-bar-fill.high { background: #10b981; }
  .urn-bar-fill.mid  { background: #3b82f6; }
  .urn-bar-fill.low  { background: #f59e0b; }
  .urn-bar-fill.zero { background: #ef4444; }

  /* Satır Aksiyonları */
  .urn-td-act { text-align: right; white-space: nowrap; }
  .urn-row-actions {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 4px;
    opacity: .65;
    transition: opacity .15s;
  }
  .urn-row:hover .urn-row-actions,
  .urn-row-actions:focus-within { opacity: 1; }
  .urn-icon-act {
    width: 34px;
    height: 34px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--text2);
    background: transparent;
    border: 1px solid transparent;
    text-decoration: none;
    cursor: pointer;
    font-size: 13.5px;
    transition: background .14s, color .14s, border-color .14s;
  }
  .urn-icon-act.edit:hover {
    background: var(--urn-blue-bg);
    color: var(--urn-blue-text);
    border-color: var(--urn-blue-border);
  }
  .urn-icon-act.del:hover {
    background: rgba(239, 68, 68, .15);
    color: var(--danger);
    border-color: rgba(239, 68, 68, .32);
  }
  .urn-icon-act.del-locked {
    color: var(--muted);
    background: transparent;
  }
  .urn-icon-act.del-locked:hover {
    background: var(--urn-amber-bg);
    color: var(--urn-amber-text);
    border-color: var(--urn-amber-border);
  }

  /* Boş Durum */
  .urn-empty {
    padding: 52px 24px;
    text-align: center;
  }
  .urn-empty-ico {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: var(--urn-surface-subtle);
    color: var(--muted);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    margin-bottom: 10px;
  }
  .urn-empty-title {
    font-size: 15px;
    font-weight: 700;
    color: var(--text);
    margin: 0 0 4px;
  }
  .urn-empty-sub {
    font-size: 13px;
    color: var(--muted);
    margin: 0;
  }

  /* Tablo Alt Bilgi & Sayfalama */
  .urn-footer {
    padding: 13px 18px;
    border-top: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    font-size: 12.5px;
    color: var(--muted);
  }
  .urn-footer-right {
    display: flex;
    align-items: center;
    gap: 14px;
    flex-wrap: wrap;
  }
  .urn-sync-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    font-weight: 500;
    color: var(--text2);
  }
  .urn-sync-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #10b981;
    display: inline-block;
  }
  .urn-pagination {
    display: flex;
    list-style: none;
    gap: 4px;
    margin: 0;
    padding: 0;
  }
  .urn-pg-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 32px;
    height: 32px;
    padding: 0 9px;
    border-radius: 8px;
    border: 1px solid var(--border2);
    background: var(--urn-surface);
    color: var(--text);
    font-size: 12.5px;
    font-weight: 600;
    text-decoration: none;
    transition: background .14s, border-color .14s;
  }
  .urn-pg-link:hover { background: var(--surface-2); color: var(--text); }
  .urn-pg-link.active {
    background: #059669;
    border-color: #059669;
    color: #ffffff;
  }

  /* ── Mevcut Üründen Kopyala Modalı ── */
  .urn-modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(2, 6, 23, .64);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
    display: none;
    align-items: center;
    justify-content: center;
    padding: 16px;
    z-index: 2000;
  }
  .urn-modal-backdrop.open { display: flex; }
  .urn-modal {
    width: min(500px, 100%);
    background: var(--ink);
    border: 1px solid var(--border2);
    border-radius: 16px;
    box-shadow: 0 24px 54px rgba(0, 0, 0, .42);
    overflow: hidden;
  }
  .urn-modal-head {
    padding: 16px 20px;
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
  }
  .urn-modal-head h2 {
    margin: 0;
    font-size: 15.5px;
    font-weight: 700;
    color: var(--text);
  }
  .urn-modal-close {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    border: none;
    background: transparent;
    color: var(--text2);
    font-size: 20px;
    line-height: 1;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }
  .urn-modal-close:hover { background: var(--surface-2); color: var(--text); }
  .urn-modal-body { padding: 20px; }
  .urn-modal-label {
    display: block;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text2);
    margin-bottom: 8px;
  }
  .urn-modal-input {
    width: 100%;
    height: 42px;
    padding: 0 14px;
    border: 1px solid var(--border2);
    border-radius: 10px;
    font-size: 14px;
    color: var(--text);
    background: var(--input-bg);
    outline: none;
  }
  .urn-modal-input:focus {
    border-color: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, .18);
  }
  .urn-copy-results {
    margin-top: 12px;
    max-height: 290px;
    overflow-y: auto;
    border: 1px solid var(--border);
    border-radius: 10px;
    display: none;
  }
  .urn-copy-item {
    padding: 11px 14px;
    border-bottom: 1px solid var(--border);
    cursor: pointer;
    font-size: 13.5px;
    color: var(--text);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    transition: background .12s;
  }
  .urn-copy-item:last-child { border-bottom: none; }
  .urn-copy-item:hover { background: var(--surface-2); }
  .urn-copy-sku { font-size: 12px; color: var(--muted); }

  /* ── Silme Onay & Engelleme Modalları ── */
  .urn-modal-title-group {
    display: flex;
    align-items: center;
    gap: 10px;
  }
  .urn-modal-ico {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    flex-shrink: 0;
  }
  .urn-modal-ico.danger {
    background: rgba(239, 68, 68, .16);
    color: var(--danger);
    border: 1px solid rgba(239, 68, 68, .32);
  }
  .urn-modal-ico.warn {
    background: var(--urn-amber-bg);
    color: var(--urn-amber-text);
    border: 1px solid var(--urn-amber-border);
  }
  .urn-del-target {
    padding: 12px 14px;
    border-radius: 10px;
    background: var(--surface-2);
    border: 1px solid var(--border);
    color: var(--text);
    margin-bottom: 14px;
  }
  .urn-del-target-name {
    font-size: 14px;
    font-weight: 700;
    color: var(--text);
    word-break: break-word;
  }
  .urn-del-target-code {
    margin-top: 3px;
    font-size: 12px;
    color: var(--muted);
  }
  .urn-del-notice {
    padding: 12px 14px;
    border-radius: 10px;
    font-size: 13px;
    line-height: 1.5;
    margin-bottom: 14px;
  }
  .urn-del-notice.danger {
    background: rgba(239, 68, 68, .12);
    border: 1px solid rgba(239, 68, 68, .28);
    color: var(--text);
  }
  .urn-del-notice.warn {
    background: var(--urn-amber-bg);
    border: 1px solid var(--urn-amber-border);
    color: var(--text);
  }
  .urn-del-reason {
    margin-top: 6px;
    font-weight: 700;
    color: var(--urn-amber-text);
  }
  .urn-del-check {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 11px 13px;
    border-radius: 10px;
    border: 1px solid var(--border2);
    background: var(--urn-surface);
    color: var(--text);
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    user-select: none;
  }
  .urn-del-check input {
    margin-top: 2px;
    width: 16px;
    height: 16px;
    accent-color: #dc2626;
    flex-shrink: 0;
    cursor: pointer;
  }
  .urn-modal-foot {
    padding: 14px 20px;
    border-top: 1px solid var(--border);
    background: var(--surface-2);
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
  }
  .urn-btn-secondary {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 16px;
    border-radius: 9px;
    border: 1px solid var(--border2);
    background: var(--urn-surface);
    color: var(--text);
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: background .14s;
  }
  .urn-btn-secondary:hover {
    background: var(--surface-2);
    color: var(--text);
  }
  .urn-btn-danger {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 16px;
    border-radius: 9px;
    border: none;
    background: #dc2626;
    color: #ffffff;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: background .14s, opacity .14s;
  }
  .urn-btn-danger:hover:not(:disabled) {
    background: #b91c1c;
    color: #ffffff;
  }
  .urn-btn-danger:disabled {
    opacity: .45;
    cursor: not-allowed;
  }
  .urn-btn-primary {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 16px;
    border-radius: 9px;
    border: none;
    background: #059669;
    color: #ffffff;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: background .14s;
  }
  .urn-btn-primary:hover {
    background: #047857;
    color: #ffffff;
  }

  /* ── Responsive ── */
  @media (max-width: 991.98px) {
    .urn-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .urn-search-box { width: 100%; }
  }
  @media (max-width: 767.98px) {
    .urn-row-actions { opacity: 1; }
    .urn-add-price-link { opacity: 1; }
    .urn-select { flex: 1 1 140px; min-width: 0; }
    .urn-dropdown { right: auto; left: 0; }
  }
  @media (max-width: 479.98px) {
    .urn-kpi-card { padding: 13px 14px; }
    .urn-kpi-value { font-size: 19px; }
    .urn-kpi-ico { width: 36px; height: 36px; font-size: 15px; }
  }
</style>

<div class="urn-page">
  <?php if (!empty($flash) && !empty($flash['mesaj'])): ?>
    <div class="flash <?= ($flash['tip'] ?? '') === 'success' ? 'flash-success' : 'flash-error' ?>">
      <i class="fa-solid fa-<?= ($flash['tip'] ?? '') === 'success' ? 'circle-check' : 'circle-exclamation' ?>"></i>
      <span><?= htmlspecialchars((string)$flash['mesaj']) ?></span>
    </div>
  <?php endif; ?>

  <!-- ── ÜST BAŞLIK & YENİ EKLE SPLIT BUTONU ── -->
  <header class="urn-header">
    <div class="urn-title-wrap">
      <div class="urn-title-icon" aria-hidden="true">
        <i class="fa-solid fa-cubes"></i>
      </div>
      <div>
        <h1 class="urn-title">Ürün ve Hizmetler</h1>
        <p class="urn-subtitle">Stok kalemleri, satış fiyatları ve web sitesi yayın durumları</p>
      </div>
    </div>

    <?php if (Rbac::currentUserCan('URUN_CREATE')): ?>
      <div class="urn-split-wrap" id="urnSplitWrap">
        <a href="<?= BASE_URL ?>/urun/ekle" class="urn-btn-add">
          <i class="fa-solid fa-plus"></i>
          <span>Yeni Ürün/Hizmet Ekle</span>
        </a>
        <button type="button" class="urn-btn-caret btn-add-caret" id="btnAddCaret" aria-haspopup="true" aria-expanded="false" aria-label="Diğer ekleme seçenekleri">
          <i class="fa-solid fa-chevron-down"></i>
        </button>
        <div class="urn-dropdown" id="addDropdown">
          <a href="<?= BASE_URL ?>/urun/ekle?tip=urun" class="urn-dd-item">
            <i class="fa-solid fa-box ico-blue"></i>
            <span>Yeni Ticari Mal Ekle</span>
          </a>
          <a href="<?= BASE_URL ?>/urun/ekle?tip=hizmet" class="urn-dd-item">
            <i class="fa-solid fa-wrench ico-purple"></i>
            <span>Yeni Hizmet Ekle</span>
          </a>
          <div class="urn-dd-divider"></div>
          <button type="button" class="urn-dd-item" onclick="openCopyModal()">
            <i class="fa-regular fa-copy ico-green"></i>
            <span>Mevcut Üründen Kopyala</span>
          </button>
        </div>
      </div>
    <?php endif; ?>
  </header>

  <!-- ── 4'LÜ KPI ÖZET ŞERİDİ ── -->
  <section class="urn-kpi-grid" aria-label="Özet İstatistikler">
    <div class="urn-kpi-card">
      <div>
        <p class="urn-kpi-label">Toplam Kayıt</p>
        <p class="urn-kpi-value"><?= number_format((int)$ozet['toplam_kayit'], 0, ',', '.') ?></p>
      </div>
      <div class="urn-kpi-ico blue" aria-hidden="true"><i class="fa-solid fa-table-cells-large"></i></div>
    </div>

    <div class="urn-kpi-card">
      <div>
        <p class="urn-kpi-label">Toplam Stok</p>
        <p class="urn-kpi-value">
          <?= $fmtStok((float)$ozet['toplam_stok']) ?><span class="urn-kpi-unit">ad</span>
        </p>
      </div>
      <div class="urn-kpi-ico purple" aria-hidden="true"><i class="fa-solid fa-layer-group"></i></div>
    </div>

    <div class="urn-kpi-card">
      <div>
        <p class="urn-kpi-label">Sitede Yayında</p>
        <p class="urn-kpi-value"><?= number_format((int)$ozet['sitede_sayisi'], 0, ',', '.') ?></p>
      </div>
      <div class="urn-kpi-ico green" aria-hidden="true"><i class="fa-solid fa-globe"></i></div>
    </div>

    <div class="urn-kpi-card">
      <div>
        <p class="urn-kpi-label">Fiyatı Eksik</p>
        <p class="urn-kpi-value"><?= number_format((int)$ozet['fiyat_eksik'], 0, ',', '.') ?></p>
      </div>
      <div class="urn-kpi-ico amber" aria-hidden="true"><i class="fa-solid fa-turkish-lira-sign"></i></div>
    </div>
  </section>

  <!-- ── ANA TABLO KARTI ── -->
  <section class="urn-card">
    <form method="GET" action="<?= BASE_URL ?>/urun" id="filterForm">
      <div class="urn-toolbar">
        <div class="urn-filters">
          <div class="urn-segment-group tab-scroll" role="tablist" aria-label="Ürün Tipi Filtresi">
            <?php foreach (Urun::LISTE_TIP_SEKMELERI as $sekmeDeger => $sekmeAd): ?>
              <a href="<?= BASE_URL ?>/urun?<?= $qStr(['tip' => $sekmeDeger, 'sayfa' => 1]) ?>"
                 class="urn-segment-btn <?= $tipFlt === $sekmeDeger ? 'active' : '' ?>"
                 role="tab" aria-selected="<?= $tipFlt === $sekmeDeger ? 'true' : 'false' ?>"><?= htmlspecialchars($sekmeAd) ?></a>
            <?php endforeach; ?>
          </div>

          <select class="urn-select" name="kategori" onchange="this.form.submit()" aria-label="Kategori filtresi">
            <option value="">Tüm kategoriler</option>
            <?php foreach ($kategoriler as $k): ?>
              <option value="<?= htmlspecialchars((string)$k['kategori']) ?>" <?= $katFlt === $k['kategori'] ? 'selected' : '' ?>>
                <?= htmlspecialchars((string)$k['kategori']) ?>
              </option>
            <?php endforeach; ?>
          </select>

          <select class="urn-select" name="marka" onchange="this.form.submit()" aria-label="Marka filtresi">
            <option value="">Tüm markalar</option>
            <?php foreach ($markalar as $m): ?>
              <option value="<?= htmlspecialchars((string)$m['marka']) ?>" <?= $markaFlt === $m['marka'] ? 'selected' : '' ?>>
                <?= htmlspecialchars((string)$m['marka']) ?>
              </option>
            <?php endforeach; ?>
          </select>

          <input type="hidden" name="tip" value="<?= htmlspecialchars($tipFlt) ?>">
          <input type="hidden" name="sayfa" value="1">
        </div>

        <div class="urn-search-box">
          <i class="fa-solid fa-magnifying-glass"></i>
          <input type="text" name="ara" id="urnSearchInput" class="urn-search-input"
                 placeholder="Ürün veya hizmet ara..."
                 value="<?= htmlspecialchars($arama) ?>"
                 autocomplete="off"
                 oninput="if(this.value.length===0||this.value.length>=3) this.form.submit()" />
          <?php if ($arama !== ''): ?>
            <a href="<?= BASE_URL ?>/urun?<?= $qStr(['ara' => '', 'sayfa' => 1]) ?>" class="urn-search-clear" title="Aramayı temizle" aria-label="Aramayı temizle">
              <i class="fa-solid fa-xmark"></i>
            </a>
          <?php endif; ?>
        </div>
      </div>
    </form>

    <div class="urn-table-wrap">
      <table class="urn-table" id="urnTable">
        <thead>
          <tr>
            <th>
              <button type="button" class="urn-sort-btn" data-sort="name">
                <span>Ürün / Hizmet Adı</span>
                <i class="fa-solid fa-sort sort-ico"></i>
              </button>
            </th>
            <th class="col-num">
              <button type="button" class="urn-sort-btn" data-sort="price">
                <span>Satış Fiyatı</span>
                <i class="fa-solid fa-sort sort-ico"></i>
              </button>
            </th>
            <th class="col-num">
              <button type="button" class="urn-sort-btn" data-sort="stock">
                <span>Stok Miktarı</span>
                <i class="fa-solid fa-sort sort-ico"></i>
              </button>
            </th>
            <th class="col-act">İşlemler</th>
          </tr>
        </thead>
        <tbody id="urnTableBody">
          <?php if (empty($urunler)): ?>
            <tr>
              <td colspan="4" class="urn-empty">
                <div class="urn-empty-ico"><i class="fa-solid fa-magnifying-glass"></i></div>
                <p class="urn-empty-title">Kayıt bulunamadı</p>
                <p class="urn-empty-sub">Filtreleri değiştirin veya yeni bir ürün/hizmet ekleyin.</p>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($urunler as $u):
              $id       = (int)($u['id'] ?? 0);
              $ad       = (string)($u['ad'] ?? '');
              $tip      = (string)($u['tip'] ?? 'urun');
              $isUrun   = $tip === 'urun';
              $stokTkp  = $isUrun && (($u['stok_takibi'] ?? 'normal') !== 'yok');
              $fiyat    = (float)($u['satis_fiyati'] ?? 0);
              $pb       = (string)($u['para_birimi'] ?? 'TRY');
              $stok     = (float)($u['stok_miktari'] ?? 0);
              $kritik   = (float)($u['kritik_stok'] ?? 0);
              $birim    = trim((string)($u['birim'] ?? '')) ?: 'ad';
              $kategori = trim((string)($u['kategori'] ?? ''));
              $marka    = trim((string)($u['marka'] ?? ''));
              $kod      = trim((string)($u['kod'] ?? ($u['stok_kodu'] ?? '')));
              $eticaret = !empty($u['eticaret']);

              $stokYuzde = $stokTkp && $stok > 0
                ? (int)min(100, max(8, round(($stok / $maxStok) * 100)))
                : 0;
              if ($stok <= 0 || ($kritik > 0 && $stok <= $kritik)) {
                $barClass = 'zero';
              } elseif ($stokYuzde >= 45) {
                $barClass = 'high';
              } elseif ($stokYuzde >= 25) {
                $barClass = 'mid';
              } else {
                $barClass = 'low';
              }

              $hareketInfo       = $hareketHaritasi[$id] ?? ['fatura_kalemi' => 0, 'stok_hareketi' => 0];
              $faturaSayisi      = (int)($hareketInfo['fatura_kalemi'] ?? 0);
              $stokHareketSayisi = (int)($hareketInfo['stok_hareketi'] ?? 0);
              $stokVar           = abs($stok) > 0.0001;
              $silinemez         = $stokVar || $faturaSayisi > 0 || $stokHareketSayisi > 0;
              $silEngelParcalar  = [];
              if ($stokVar) {
                $silEngelParcalar[] = $fmtStok($stok) . ' ' . mb_strtolower($birim, 'UTF-8') . ' mevcut stok';
              }
              if ($faturaSayisi > 0) {
                $silEngelParcalar[] = $faturaSayisi . ' fatura/belge kalemi';
              }
              if ($stokHareketSayisi > 0) {
                $silEngelParcalar[] = $stokHareketSayisi . ' stok hareketi';
              }
              $silEngelSebebi = implode(', ', $silEngelParcalar);
            ?>
              <tr class="urn-row"
                  data-name="<?= htmlspecialchars(mb_strtolower($ad, 'UTF-8')) ?>"
                  data-price="<?= $fiyat > 0 ? $fiyat : -1 ?>"
                  data-stock="<?= $stokTkp ? $stok : -1 ?>">
                <td>
                  <div class="urn-name-line">
                    <a href="<?= BASE_URL ?>/urun/detay/<?= $id ?>" class="urn-name-link">
                      <?= htmlspecialchars(mb_strtoupper($ad, 'UTF-8')) ?>
                    </a>

                    <?php if ($isUrun): ?>
                      <span class="urn-pill urn-pill-ticari">TİCARİ MAL</span>
                    <?php else: ?>
                      <span class="urn-pill urn-pill-hizmet">HİZMET</span>
                    <?php endif; ?>

                    <?php if ($eticaret): ?>
                      <span class="urn-pill urn-pill-sitede" title="E-ticaret sitesinde gösteriliyor">
                        <i class="fa-solid fa-globe"></i> SİTEDE
                      </span>
                    <?php endif; ?>

                    <?php if ($kod !== ''): ?>
                      <span class="urn-pill urn-pill-kod"><?= htmlspecialchars(mb_strtoupper($kod, 'UTF-8')) ?></span>
                    <?php endif; ?>
                  </div>

                  <?php if ($kategori !== '' || $marka !== ''): ?>
                    <div class="urn-meta-line">
                      <?php if ($kategori !== ''): ?>
                        <span><?= htmlspecialchars($kategori) ?></span>
                      <?php endif; ?>
                      <?php if ($kategori !== '' && $marka !== ''): ?>
                        <span class="urn-meta-dot">•</span>
                      <?php endif; ?>
                      <?php if ($marka !== ''): ?>
                        <span><?= htmlspecialchars($marka) ?></span>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </td>

                <td class="urn-td-num">
                  <?php if ($fiyat > 0): ?>
                    <span class="urn-price-val"><?= $fmtPara($fiyat, $pb) ?></span>
                  <?php else: ?>
                    <div class="urn-price-empty">
                      <span class="urn-dash">—</span>
                      <?php if (Rbac::currentUserCan('URUN_UPDATE')): ?>
                        <a href="<?= BASE_URL ?>/urun/duzenle/<?= $id ?>" class="urn-add-price-link">+ Fiyat ekle</a>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </td>

                <td class="urn-td-num">
                  <?php if ($stokTkp): ?>
                    <div class="urn-stock-box">
                      <div class="urn-stock-val">
                        <?= $fmtStok($stok) ?> <span class="urn-stock-unit"><?= htmlspecialchars(mb_strtolower($birim, 'UTF-8')) ?></span>
                      </div>
                      <div class="urn-bar-track" aria-hidden="true">
                        <div class="urn-bar-fill <?= $barClass ?>" style="width: <?= $stok > 0 ? $stokYuzde : 0 ?>%;"></div>
                      </div>
                    </div>
                  <?php else: ?>
                    <span class="urn-dash">—</span>
                  <?php endif; ?>
                </td>

                <td class="urn-td-act">
                  <div class="urn-row-actions">
                    <?php if (Rbac::currentUserCan('URUN_UPDATE')): ?>
                      <a href="<?= BASE_URL ?>/urun/duzenle/<?= $id ?>" class="urn-icon-act edit" title="Düzenle" aria-label="<?= htmlspecialchars($ad) ?> düzenle">
                        <i class="fa-solid fa-pen"></i>
                      </a>
                    <?php endif; ?>
                    <?php if (Rbac::currentUserCan('URUN_DELETE')): ?>
                      <?php if ($silinemez): ?>
                        <button type="button"
                                class="urn-icon-act del-locked js-urn-delete-blocked"
                                data-name="<?= htmlspecialchars($ad, ENT_QUOTES, 'UTF-8') ?>"
                                data-code="<?= htmlspecialchars($kod, ENT_QUOTES, 'UTF-8') ?>"
                                data-reason="<?= htmlspecialchars($silEngelSebebi, ENT_QUOTES, 'UTF-8') ?>"
                                data-detail-url="<?= BASE_URL ?>/urun/detay/<?= $id ?>"
                                title="Hareket veya stok bulunduğu için silinemez (<?= htmlspecialchars($silEngelSebebi, ENT_QUOTES, 'UTF-8') ?>)"
                                aria-label="<?= htmlspecialchars($ad, ENT_QUOTES, 'UTF-8') ?> silinemez">
                          <i class="fa-solid fa-lock"></i>
                        </button>
                      <?php else: ?>
                        <button type="button"
                                class="urn-icon-act del js-urn-delete-btn"
                                data-url="<?= BASE_URL ?>/urun/sil/<?= $id ?>"
                                data-name="<?= htmlspecialchars($ad, ENT_QUOTES, 'UTF-8') ?>"
                                data-code="<?= htmlspecialchars($kod, ENT_QUOTES, 'UTF-8') ?>"
                                title="Sil"
                                aria-label="<?= htmlspecialchars($ad, ENT_QUOTES, 'UTF-8') ?> sil">
                          <i class="fa-solid fa-trash-can"></i>
                        </button>
                      <?php endif; ?>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="urn-footer">
      <div style="font-weight: 600; font-variant-numeric: tabular-nums;">
        <?= number_format($toplam, 0, ',', '.') ?> kayıttan <?= $baslangic ?>–<?= $bitis ?> gösteriliyor
      </div>

      <div class="urn-footer-right">
        <?php if ($sayfaSayisi > 1): ?>
          <ul class="urn-pagination">
            <?php for ($i = 1; $i <= $sayfaSayisi; $i++): ?>
              <li>
                <a class="urn-pg-link <?= $i === $sayfa ? 'active' : '' ?>" href="<?= BASE_URL ?>/urun?<?= $qStr(['sayfa' => $i]) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>
          </ul>
        <?php endif; ?>
        <span class="urn-sync-status">
          <span class="urn-sync-dot" aria-hidden="true"></span>
          <span>Canlı stok senkronizasyonu aktif</span>
        </span>
      </div>
    </div>
  </section>
</div>

<?php if (Rbac::currentUserCan('URUN_CREATE')): ?>
<!-- ── MEVCUT ÜRÜNDEN KOPYALA MODALI ── -->
<div class="urn-modal-backdrop" id="copyProductModal" role="dialog" aria-modal="true" aria-labelledby="copyModalTitle">
  <div class="urn-modal">
    <div class="urn-modal-head">
      <h2 id="copyModalTitle">Mevcut Üründen Kopyala</h2>
      <button type="button" class="urn-modal-close" onclick="closeCopyModal()" aria-label="Kapat">&times;</button>
    </div>
    <div class="urn-modal-body">
      <label for="copySearchInput" class="urn-modal-label">Kopyalanacak Ürünü Arayın (en az 3 karakter)</label>
      <input type="text" id="copySearchInput" class="urn-modal-input" placeholder="Ürün adı veya stok kodu..." autocomplete="off">
      <div id="copySearchResults" class="urn-copy-results"></div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if (Rbac::currentUserCan('URUN_DELETE')): ?>
<!-- ── SİLME İKİ ADIMLI ONAY MODALI ── -->
<div class="urn-modal-backdrop" id="urnDeleteConfirmModal" role="dialog" aria-modal="true" aria-labelledby="urnDelConfirmTitle">
  <div class="urn-modal">
    <div class="urn-modal-head">
      <div class="urn-modal-title-group">
        <span class="urn-modal-ico danger" aria-hidden="true"><i class="fa-solid fa-triangle-exclamation"></i></span>
        <h2 id="urnDelConfirmTitle">Ürünü Silmeyi Onayla</h2>
      </div>
      <button type="button" class="urn-modal-close" id="urnDelConfirmClose" aria-label="Kapat">&times;</button>
    </div>
    <div class="urn-modal-body">
      <div class="urn-del-target">
        <div class="urn-del-target-name" id="urnDelConfirmName"></div>
        <div class="urn-del-target-code" id="urnDelConfirmCode"></div>
      </div>
      <div class="urn-del-notice danger">
        Bu kayıtta hareket veya stok bulunmamaktadır. Silme işlemi sonrasında bu ürün/hizmet listeden kaldırılır. Devam etmeden önce aşağıdaki onay kutusunu işaretleyin.
      </div>
      <label class="urn-del-check" for="urnDeleteConfirmCheck">
        <input type="checkbox" id="urnDeleteConfirmCheck">
        <span>Bu ürün/hizmeti silmek istediğimi onaylıyorum.</span>
      </label>
    </div>
    <div class="urn-modal-foot">
      <button type="button" class="urn-btn-secondary" id="urnDelConfirmCancel">Vazgeç</button>
      <button type="button" class="urn-btn-danger" id="urnDeleteConfirmSubmit" disabled>
        <i class="fa-solid fa-trash-can"></i>
        <span>Evet, Sil</span>
      </button>
    </div>
  </div>
</div>

<!-- ── SİLME ENGELLENDİ BİLGİ MODALI ── -->
<div class="urn-modal-backdrop" id="urnDeleteBlockedModal" role="dialog" aria-modal="true" aria-labelledby="urnDelBlockedTitle">
  <div class="urn-modal">
    <div class="urn-modal-head">
      <div class="urn-modal-title-group">
        <span class="urn-modal-ico warn" aria-hidden="true"><i class="fa-solid fa-lock"></i></span>
        <h2 id="urnDelBlockedTitle">Silme Engellendi</h2>
      </div>
      <button type="button" class="urn-modal-close" id="urnDelBlockedClose" aria-label="Kapat">&times;</button>
    </div>
    <div class="urn-modal-body">
      <div class="urn-del-target">
        <div class="urn-del-target-name" id="urnDelBlockedName"></div>
        <div class="urn-del-target-code" id="urnDelBlockedCode"></div>
      </div>
      <div class="urn-del-notice warn">
        Bu ürün/hizmete ait stok veya geçmiş işlem hareketi bulunduğu için muhasebe bütünlüğünü korumak adına silinemez.
        <div class="urn-del-reason" id="urnDelBlockedReason"></div>
      </div>
    </div>
    <div class="urn-modal-foot">
      <a href="#" class="urn-btn-secondary" id="urnDelBlockedDetailLink">
        <i class="fa-solid fa-eye"></i>
        <span>Hareketleri Gör</span>
      </a>
      <button type="button" class="urn-btn-primary" id="urnDelBlockedOk">Anladım</button>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
(function () {
  /* Split buton açılır menü */
  var caret = document.getElementById('btnAddCaret');
  var menu  = document.getElementById('addDropdown');
  var wrap  = document.getElementById('urnSplitWrap');
  if (caret && menu && wrap) {
    caret.addEventListener('click', function (e) {
      e.stopPropagation();
      var acik = menu.classList.toggle('open');
      caret.setAttribute('aria-expanded', acik ? 'true' : 'false');
    });
    document.addEventListener('click', function (e) {
      if (!wrap.contains(e.target)) {
        menu.classList.remove('open');
        caret.setAttribute('aria-expanded', 'false');
      }
    });
  }

  /* Mevcut üründen kopyala modalı */
  var modal = document.getElementById('copyProductModal');
  var copyInput = document.getElementById('copySearchInput');
  var copyRes = document.getElementById('copySearchResults');
  var copyTimer = null;

  window.openCopyModal = function () {
    if (menu) menu.classList.remove('open');
    if (caret) caret.setAttribute('aria-expanded', 'false');
    if (!modal) return;
    modal.classList.add('open');
    if (copyInput) setTimeout(function () { copyInput.focus(); }, 40);
  };

  window.closeCopyModal = function () {
    if (!modal) return;
    modal.classList.remove('open');
    if (copyInput) copyInput.value = '';
    if (copyRes) { copyRes.style.display = 'none'; copyRes.innerHTML = ''; }
  };

  if (modal) {
    modal.addEventListener('click', function (e) {
      if (e.target === modal) window.closeCopyModal();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && modal.classList.contains('open')) window.closeCopyModal();
    });
  }

  if (copyInput && copyRes) {
    copyInput.addEventListener('input', function () {
      var q = copyInput.value.trim();
      clearTimeout(copyTimer);
      if (q.length < 3) {
        copyRes.style.display = 'none';
        return;
      }
      copyTimer = setTimeout(function () {
        fetch('<?= BASE_URL ?>/urun/searchAjax?q=' + encodeURIComponent(q))
          .then(function (r) { return r.json(); })
          .then(function (data) {
            copyRes.innerHTML = '';
            if (Array.isArray(data) && data.length > 0) {
              data.forEach(function (item) {
                var row = document.createElement('div');
                row.className = 'urn-copy-item';
                var strong = document.createElement('strong');
                strong.textContent = item.ad || '';
                var sku = document.createElement('span');
                sku.className = 'urn-copy-sku';
                sku.textContent = item.stok_kodu || '-';
                row.appendChild(strong);
                row.appendChild(sku);
                row.addEventListener('click', function () {
                  window.location.href = '<?= BASE_URL ?>/urun/ekle?copy_id=' + encodeURIComponent(item.id);
                });
                copyRes.appendChild(row);
              });
            } else {
              var empty = document.createElement('div');
              empty.style.cssText = 'padding:16px;text-align:center;color:var(--muted);font-size:13px;';
              empty.textContent = 'Sonuç bulunamadı.';
              copyRes.appendChild(empty);
            }
            copyRes.style.display = 'block';
          })
          .catch(function () {});
      }, 280);
    });
  }

  /* Silme iki adımlı onay & engelleme modalları */
  var delConfirmModal = document.getElementById('urnDeleteConfirmModal');
  var delConfirmName  = document.getElementById('urnDelConfirmName');
  var delConfirmCode  = document.getElementById('urnDelConfirmCode');
  var delConfirmCheck = document.getElementById('urnDeleteConfirmCheck');
  var delConfirmBtn   = document.getElementById('urnDeleteConfirmSubmit');
  var delConfirmClose = document.getElementById('urnDelConfirmClose');
  var delConfirmCancel = document.getElementById('urnDelConfirmCancel');
  var pendingDeleteUrl = '';

  var delBlockedModal = document.getElementById('urnDeleteBlockedModal');
  var delBlockedName  = document.getElementById('urnDelBlockedName');
  var delBlockedCode  = document.getElementById('urnDelBlockedCode');
  var delBlockedReason = document.getElementById('urnDelBlockedReason');
  var delBlockedDetail = document.getElementById('urnDelBlockedDetailLink');
  var delBlockedClose = document.getElementById('urnDelBlockedClose');
  var delBlockedOk    = document.getElementById('urnDelBlockedOk');

  function closeDeleteConfirm() {
    if (!delConfirmModal) return;
    delConfirmModal.classList.remove('open');
    pendingDeleteUrl = '';
    if (delConfirmCheck) delConfirmCheck.checked = false;
    if (delConfirmBtn) delConfirmBtn.disabled = true;
  }

  function closeDeleteBlocked() {
    if (!delBlockedModal) return;
    delBlockedModal.classList.remove('open');
  }

  document.querySelectorAll('.js-urn-delete-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!delConfirmModal) return;
      pendingDeleteUrl = btn.getAttribute('data-url') || '';
      if (delConfirmName) delConfirmName.textContent = (btn.getAttribute('data-name') || '').toLocaleUpperCase('tr');
      if (delConfirmCode) {
        var code = btn.getAttribute('data-code') || '';
        delConfirmCode.textContent = code ? ('Stok Kodu: ' + code) : '';
        delConfirmCode.style.display = code ? 'block' : 'none';
      }
      if (delConfirmCheck) delConfirmCheck.checked = false;
      if (delConfirmBtn) delConfirmBtn.disabled = true;
      delConfirmModal.classList.add('open');
    });
  });

  document.querySelectorAll('.js-urn-delete-blocked').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!delBlockedModal) return;
      if (delBlockedName) delBlockedName.textContent = (btn.getAttribute('data-name') || '').toLocaleUpperCase('tr');
      if (delBlockedCode) {
        var code = btn.getAttribute('data-code') || '';
        delBlockedCode.textContent = code ? ('Stok Kodu: ' + code) : '';
        delBlockedCode.style.display = code ? 'block' : 'none';
      }
      if (delBlockedReason) {
        var reason = btn.getAttribute('data-reason') || '';
        delBlockedReason.textContent = reason ? ('Tespit edilen kayıtlar: ' + reason) : '';
      }
      if (delBlockedDetail) {
        delBlockedDetail.href = btn.getAttribute('data-detail-url') || '#';
      }
      delBlockedModal.classList.add('open');
    });
  });

  if (delConfirmCheck && delConfirmBtn) {
    delConfirmCheck.addEventListener('change', function () {
      delConfirmBtn.disabled = !delConfirmCheck.checked;
    });
  }
  if (delConfirmBtn) {
    delConfirmBtn.addEventListener('click', function () {
      if (!delConfirmCheck || !delConfirmCheck.checked || !pendingDeleteUrl) return;
      var url = pendingDeleteUrl;
      closeDeleteConfirm();
      if (typeof window.nymPost === 'function') {
        window.nymPost(url);
      }
    });
  }
  if (delConfirmClose) delConfirmClose.addEventListener('click', closeDeleteConfirm);
  if (delConfirmCancel) delConfirmCancel.addEventListener('click', closeDeleteConfirm);
  if (delConfirmModal) {
    delConfirmModal.addEventListener('click', function (e) {
      if (e.target === delConfirmModal) closeDeleteConfirm();
    });
  }
  if (delBlockedClose) delBlockedClose.addEventListener('click', closeDeleteBlocked);
  if (delBlockedOk) delBlockedOk.addEventListener('click', closeDeleteBlocked);
  if (delBlockedModal) {
    delBlockedModal.addEventListener('click', function (e) {
      if (e.target === delBlockedModal) closeDeleteBlocked();
    });
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      if (delConfirmModal && delConfirmModal.classList.contains('open')) closeDeleteConfirm();
      if (delBlockedModal && delBlockedModal.classList.contains('open')) closeDeleteBlocked();
    }
  });

  /* İstemci tarafı sütun sıralama (mevcut sayfadaki kayıtlar) */
  var tbody = document.getElementById('urnTableBody');
  var sortBtns = document.querySelectorAll('.urn-sort-btn');
  var sortState = { key: null, dir: 'asc' };

  sortBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!tbody) return;
      var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr.urn-row'));
      if (rows.length < 2) return;

      var key = btn.getAttribute('data-sort');
      if (sortState.key === key) {
        sortState.dir = sortState.dir === 'asc' ? 'desc' : 'asc';
      } else {
        sortState.key = key;
        sortState.dir = 'asc';
      }

      var dir = sortState.dir === 'asc' ? 1 : -1;
      rows.sort(function (a, b) {
        if (key === 'name') {
          return (a.dataset.name || '').localeCompare(b.dataset.name || '', 'tr') * dir;
        }
        var va = parseFloat(a.dataset[key] || '-1');
        var vb = parseFloat(b.dataset[key] || '-1');
        return (va - vb) * dir;
      });
      rows.forEach(function (r) { tbody.appendChild(r); });

      sortBtns.forEach(function (b) {
        var ico = b.querySelector('.sort-ico');
        var active = b.getAttribute('data-sort') === sortState.key;
        b.classList.toggle('is-sorted', active);
        if (ico) {
          ico.className = 'fa-solid sort-ico ' + (active ? (sortState.dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down') : 'fa-sort');
        }
      });
    });
  });
})();
</script>
