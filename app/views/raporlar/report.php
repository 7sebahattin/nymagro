<?php
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$moneyKeys = ['toplam','tutar','kdv','fiyat','kar','bakiye','borc','tahsilat','odeme','satis','alis'];
$isMoney = function ($key) use ($moneyKeys) {
    foreach ($moneyKeys as $needle) {
        if (str_contains($key, $needle) && !str_contains($key, 'miktar') && !str_contains($key, 'sayisi')) {
            return true;
        }
    }
    return false;
};
$fmt = function ($key, $value) use ($e, $isMoney) {
    if ($value === null || $value === '') return '-';
    if (is_numeric($value)) {
        if ($isMoney($key)) return number_format((float)$value, 2, ',', '.') . ' TL';
        return number_format((float)$value, 2, ',', '.');
    }
    return $e($value);
};
$has = fn($name) => in_array($name, $filtersEnabled ?? [], true);
$base = rtrim(BASE_URL, '/');
$activeCompany = class_exists('TenantContext') ? TenantContext::activeCompany() : null;
$activePeriod = class_exists('TenantContext') ? TenantContext::activePeriod() : null;
$printMeta = array_filter([
    $activeCompany['company_name'] ?? null,
    $activePeriod['period_name'] ?? null,
    date('d.m.Y H:i'),
]);
$companyName = $activeCompany['company_name'] ?? APP_NAME;
$companyLogoPath = trim((string)($activeCompany['logo_path'] ?? ''));
$companyLogoUrl = $companyLogoPath !== '' && !empty($activeCompany['id']) ? BASE_URL . '/companies/logo/' . (int)$activeCompany['id'] : '';
$excelQuery = $_GET;
unset($excelQuery['url']);
$excelQuery['export'] = 'xlsx';
$excelUrl = '?' . http_build_query($excelQuery);
?>

<style>
.report-page { display: flex; flex-direction: column; gap: 14px; }
.report-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.report-btn-sm { display: inline-flex; align-items: center; justify-content: center; gap: 6px; border: 1px solid transparent; border-radius: 7px; padding: 8px 14px; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer; transition: filter .15s, background .15s, border-color .15s; }
.report-btn-sm:hover { filter: brightness(1.06); }
.report-primary { background: #0369a1; color: #fff; border-color: #075985; }
.report-primary:hover { color: #fff; }
.report-excel { background: #15803d; color: #fff; border-color: #166534; }
.report-excel:hover { color: #fff; }
.report-muted { background: var(--card-bg); color: var(--text); border-color: var(--border2); }
.report-muted:hover { background: var(--surface-2); color: var(--text); border-color: var(--text2); }
.report-filter-toggle { display: none; margin-left: auto; }
.filter-box { background: var(--card-bg); border: 1px solid var(--border); border-radius: 8px; padding: 12px; }
.filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; align-items: end; }
.filter-field label { display: block; font-size: 12px; color: var(--text2); font-weight: 700; margin-bottom: 4px; }
.filter-field input, .filter-field select { width: 100%; height: 36px; border: 1px solid var(--border2); border-radius: 6px; padding: 6px 9px; font-size: 13px; background: var(--input-bg); color: var(--text); }
.summary-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; }
.summary-card { background: var(--card-bg); border: 1px solid var(--border); border-radius: 8px; padding: 12px; }
.summary-card span { display: block; color: var(--muted); font-size: 12px; font-weight: 700; }
.summary-card strong { display: block; color: var(--text); font-size: 18px; margin-top: 5px; }
.report-note { background: rgba(243,156,18,.15); border: 1px solid rgba(243,156,18,.30); color: var(--warning); border-radius: 8px; padding: 12px; font-size: 13px; line-height: 1.45; }
.table-wrap { overflow-x: auto; background: var(--card-bg); border: 1px solid var(--border); border-radius: 8px; }
.report-table { width: 100%; border-collapse: collapse; min-width: 920px; }
.report-table th { background: var(--surface-2); color: var(--text2); text-align: left; padding: 10px; font-size: 12px; white-space: nowrap; }
.report-table td { border-top: 1px solid var(--border); padding: 9px 10px; font-size: 13px; color: var(--text); vertical-align: top; }
.report-table tfoot td { background: var(--surface-2); font-weight: 800; }
.empty-state { text-align: center; padding: 36px 12px; color: var(--muted); font-size: 14px; }
.chart-bars { display: flex; gap: 8px; align-items: end; min-height: 170px; padding: 14px; border: 1px solid var(--border); border-radius: 8px; background: var(--card-bg); overflow-x: auto; }
.chart-bar { min-width: 80px; display: flex; flex-direction: column; justify-content: end; align-items: center; gap: 6px; color: var(--text2); font-size: 11px; }
.chart-bar i { display: block; width: 38px; background: #2563eb; border-radius: 4px 4px 0 0; }
.report-print-area { display: flex; flex-direction: column; gap: 14px; }
.report-print-title { background: var(--card-bg); border: 1px solid var(--border); border-radius: 8px; padding: 12px 14px; }
.report-print-brand { display: flex; align-items: center; gap: 10px; min-width: 0; }
.report-print-logo { width: 38px; height: 38px; object-fit: contain; border: 1px solid var(--border); border-radius: 6px; padding: 3px; background: var(--card-bg); flex: 0 0 auto; }
.report-print-logo-fallback { width: 38px; height: 38px; border-radius: 6px; background: #1e293b; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 800; flex: 0 0 auto; }
.report-print-title h1 { margin: 0; color: var(--text); font-size: 20px; line-height: 1.2; font-weight: 800; }
.report-print-title p { margin: 5px 0 0; color: var(--muted); font-size: 12px; font-weight: 600; }
@media print {
  @page { size: A4 landscape; margin: 8mm; }
  html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; height: auto !important; min-height: 0 !important; overflow: visible !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .sidebar, .top-bar, .mobile-topbar, .bottom-nav, .bnav-more-panel, .bnav-overlay, .report-actions, .filter-box, .no-print { display: none !important; }
  .main-wrap, .page-content { display: block !important; margin: 0 !important; padding: 0 !important; min-height: 0 !important; width: 100% !important; overflow: visible !important; }
  .report-page { display: block !important; gap: 0 !important; margin: 0 !important; padding: 0 !important; }
  .report-print-area { display: block !important; position: static !important; width: 100% !important; }
  .report-print-title { padding: 4px 0 7px !important; margin: 0 0 8px !important; border: 0 !important; border-bottom: 2px solid #1e293b !important; border-radius: 0 !important; box-shadow: none !important; break-inside: avoid; page-break-inside: avoid; }
  .report-print-brand { gap: 8px; }
  .report-print-logo, .report-print-logo-fallback { width: 26px; height: 26px; font-size: 10px; padding: 2px; }
  .report-print-title h1 { font-size: 15px !important; color: #111827 !important; }
  .report-print-title p { font-size: 9px !important; margin-top: 2px !important; color: #475569 !important; }
  .report-note { padding: 5px 8px !important; margin: 0 0 7px !important; font-size: 8.5px !important; line-height: 1.3 !important; border-radius: 4px !important; box-shadow: none !important; break-inside: avoid; page-break-inside: avoid; color: #1e3a5f !important; background: #f8fafc !important; border: 1px solid #cbd5e1 !important; }
  .summary-grid { display: grid !important; grid-template-columns: repeat(auto-fit, minmax(115px, 1fr)) !important; gap: 6px !important; margin: 0 0 8px !important; break-inside: avoid; page-break-inside: avoid; }
  .summary-card { padding: 5px 7px !important; border: 1px solid #cbd5e1 !important; border-radius: 4px !important; background: #f8fafc !important; box-shadow: none !important; break-inside: avoid; page-break-inside: avoid; }
  .summary-card span { font-size: 7.5px !important; color: #475569 !important; }
  .summary-card strong { font-size: 10.5px !important; margin-top: 2px !important; color: #0f172a !important; }
  .chart-bars { min-height: 85px !important; padding: 6px !important; margin: 0 0 8px !important; overflow: visible !important; border: 1px solid #cbd5e1 !important; border-radius: 4px !important; box-shadow: none !important; break-inside: avoid; page-break-inside: avoid; }
  .chart-bar { min-width: 44px; font-size: 7.5px; gap: 2px; }
  .chart-bar i { width: 22px; max-height: 70px; }
  .table-wrap { display: block !important; overflow: visible !important; border: 0 !important; border-radius: 0 !important; background: transparent !important; box-shadow: none !important; break-inside: auto !important; page-break-inside: auto !important; margin: 0 !important; }
  .report-table { width: 100% !important; min-width: 0 !important; border-collapse: collapse !important; table-layout: auto !important; font-size: 8px !important; }
  .report-table thead { display: table-header-group; }
  .report-table tfoot { display: table-row-group; }
  .report-table tr { break-inside: avoid; page-break-inside: avoid; }
  .report-table th { background: #1e293b !important; color: #fff !important; border: 1px solid #1e293b !important; padding: 4px 5px !important; font-size: 7.5px !important; white-space: normal !important; }
  .report-table td { color: #111827 !important; padding: 3.5px 5px !important; font-size: 7.5px !important; border: 1px solid #d7dce3 !important; word-break: break-word; }
  .report-table tbody tr:nth-child(even) td { background: #f8fafc !important; }
  .report-table tfoot td { background: #e2e8f0 !important; color: #0f172a !important; font-weight: 800 !important; border-top: 2px solid #1e293b !important; }
  .empty-state { padding: 12px 4px; font-size: 9px; }
}
@media (max-width: 767.98px) {
  .report-page { gap: 10px; }
  .report-filter-toggle { display: inline-flex; }
  .filter-box.mob-collapsed { display: none; }
  .filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
  .filter-grid > .report-btn-sm { width: 100%; }
  .summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
  .summary-card { padding: 10px; }
  .summary-card span { font-size: 10.5px; }
  .summary-card strong { font-size: 14.5px; margin-top: 3px; }
  .report-print-title { padding: 10px 12px; }
  .report-print-title h1 { font-size: 16px; }
}
</style>

<div class="report-page">
    <div class="report-actions no-print">
        <a class="report-btn-sm report-muted mob-icon-btn" href="<?= $base ?>/rapor/satis_alis" title="Geri dön" aria-label="Geri dön"><i class="fa-solid fa-arrow-left"></i> <span class="mob-btn-label">Geri dön</span></a>
        <button class="report-btn-sm report-muted mob-icon-btn" type="button" onclick="nymYazdir()" title="Yazdır" aria-label="Yazdır"><i class="fa-solid fa-print"></i> <span class="mob-btn-label">Yazdır</span></button>
        <a class="report-btn-sm report-excel mob-icon-btn" href="<?= $e($excelUrl) ?>" title="Excel İndir" aria-label="Excel İndir"><i class="fa-solid fa-file-excel"></i> <span class="mob-btn-label">Excel</span></a>
        <button class="report-btn-sm report-muted report-filter-toggle" type="button" onclick="document.getElementById('reportFilterBox').classList.toggle('mob-collapsed')" aria-controls="reportFilterBox">
            <i class="fa-solid fa-sliders"></i> Filtreler
        </button>
    </div>

    <form class="filter-box no-print mob-collapsed" id="reportFilterBox" method="get">
        <div class="filter-grid">
            <?php if ($has('date')): ?>
                <div class="filter-field">
                    <label>Dönem</label>
                    <select name="period">
                        <?php foreach (['' => 'Özel/Tümü', 'today' => 'Bugün', 'yesterday' => 'Dün', 'last_7' => 'Son 7 gün', 'last_30' => 'Son 30 gün', 'this_month' => 'Bu ay', 'last_month' => 'Geçen ay', 'last_6' => 'Son 6 ay', 'this_year' => 'Bu yıl'] as $k => $v): ?>
                            <option value="<?= $e($k) ?>" <?= ($filters['period'] ?? '') === $k ? 'selected' : '' ?>><?= $e($v) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-field"><label>Başlangıç tarihi</label><input type="date" name="start_date" value="<?= $e($filters['start_date'] ?? '') ?>"></div>
                <div class="filter-field"><label>Bitiş tarihi</label><input type="date" name="end_date" value="<?= $e($filters['end_date'] ?? '') ?>"></div>
            <?php endif; ?>

            <?php if ($has('customer')): ?>
                <div class="filter-field"><label>Müşteri</label><select name="customer_id"><option value="">Tümü</option><?php foreach (($options['customers'] ?? []) as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)($filters['customer_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= $e($c['unvan']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if ($has('supplier')): ?>
                <div class="filter-field"><label>Tedarikçi</label><select name="supplier_id"><option value="">Tümü</option><?php foreach (($options['suppliers'] ?? []) as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)($filters['supplier_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= $e($c['unvan']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if ($has('product')): ?>
                <div class="filter-field"><label>Ürün</label><select name="product_id"><option value="">Tümü</option><?php foreach (($options['products'] ?? []) as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)($filters['product_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>><?= $e($p['ad']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if ($has('category')): ?>
                <div class="filter-field"><label>Kategori</label><select name="category"><option value="">Tümü</option><?php foreach (($options['categories'] ?? []) as $cat): ?><option value="<?= $e($cat['ad']) ?>" <?= ($filters['category'] ?? '') === $cat['ad'] ? 'selected' : '' ?>><?= $e($cat['ad']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if ($has('product_search')): ?><div class="filter-field"><label>Ürün adı/kodu/barkod</label><input name="product_search" value="<?= $e($filters['product_search'] ?? '') ?>"></div><?php endif; ?>
            <?php if ($has('status')): ?>
                <?php
                    // Bazı raporların (ör. çek/senet) kendi durum sözlüğü fatura
                    // durumundan tamamen farklıdır; o raporlar $options['status_options']
                    // ile kendi seçeneklerini sağlar, aksi halde varsayılan fatura
                    // durumları kullanılır.
                    $statusOpts = $options['status_options'] ?? array_combine(
                        ['taslak', 'onaylandi', 'odendi', 'kismi_odendi', 'iptal'],
                        ['taslak', 'onaylandi', 'odendi', 'kismi_odendi', 'iptal']
                    );
                ?>
                <div class="filter-field"><label>Durum</label><select name="status"><option value="">Tümü</option><?php foreach ($statusOpts as $sVal => $sLabel): ?><option value="<?= $e($sVal) ?>" <?= ($filters['status'] ?? '') === $sVal ? 'selected' : '' ?>><?= $e($sLabel) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if ($has('warehouse')): ?>
                <div class="filter-field"><label>Depo</label><select name="warehouse_id"><option value="">Tümü</option><?php foreach (($options['warehouses'] ?? []) as $w): ?><option value="<?= (int)$w['id'] ?>" <?= (int)($filters['warehouse_id'] ?? 0) === (int)$w['id'] ? 'selected' : '' ?>><?= $e($w['depo_adi']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if ($has('source_type')): ?>
                <div class="filter-field"><label>Kaynak türü</label><select name="source_type"><option value="">Tümü</option><?php foreach (['alis_faturasi' => 'Alış faturası', 'satis_faturasi' => 'Satış faturası', 'satis_iadesi' => 'Satış iadesi', 'alis_iadesi' => 'Alış iadesi', 'manuel' => 'Manuel'] as $sv => $sl): ?><option value="<?= $e($sv) ?>" <?= ($filters['source_type'] ?? '') === $sv ? 'selected' : '' ?>><?= $e($sl) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if ($has('qty_range')): ?>
                <div class="filter-field"><label>Minimum miktar</label><input type="number" step="0.001" name="min_qty" value="<?= $e($filters['min_qty'] ?? '') ?>"></div>
                <div class="filter-field"><label>Maksimum miktar</label><input type="number" step="0.001" name="max_qty" value="<?= $e($filters['max_qty'] ?? '') ?>"></div>
            <?php endif; ?>
            <?php if ($has('price_range')): ?>
                <div class="filter-field"><label>Minimum fiyat</label><input type="number" step="0.01" name="min_price" value="<?= $e($filters['min_price'] ?? '') ?>"></div>
                <div class="filter-field"><label>Maksimum fiyat</label><input type="number" step="0.01" name="max_price" value="<?= $e($filters['max_price'] ?? '') ?>"></div>
            <?php endif; ?>
            <?php if ($has('inactive_days')): ?>
                <div class="filter-field"><label>Hareketsizlik eşiği</label><select name="inactive_days"><?php foreach ([30,60,90,180,365] as $d): ?><option value="<?= $d ?>" <?= (int)($filters['inactive_days'] ?? 90) === $d ? 'selected' : '' ?>><?= $d ?> gün</option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if ($has('payment')): ?>
                <div class="filter-field"><label>Ödeme durumu</label><select name="payment_status"><option value="">Tümü</option><option value="paid" <?= ($filters['payment_status'] ?? '') === 'paid' ? 'selected' : '' ?>>Ödendi</option><option value="partial" <?= ($filters['payment_status'] ?? '') === 'partial' ? 'selected' : '' ?>>Kısmi</option><option value="unpaid" <?= ($filters['payment_status'] ?? '') === 'unpaid' ? 'selected' : '' ?>>Ödenmedi</option></select></div>
            <?php endif; ?>
            <?php if ($has('invoice')): ?><div class="filter-field"><label>Fatura no</label><input name="invoice_no" value="<?= $e($filters['invoice_no'] ?? '') ?>"></div><?php endif; ?>
            <?php if ($has('amount')): ?><div class="filter-field"><label>Minimum tutar</label><input type="number" step="0.01" name="min_amount" value="<?= $e($filters['min_amount'] ?? '') ?>"></div><div class="filter-field"><label>Maksimum tutar</label><input type="number" step="0.01" name="max_amount" value="<?= $e($filters['max_amount'] ?? '') ?>"></div><?php endif; ?>
            <?php if ($has('min_qty')): ?><div class="filter-field"><label>Minimum satış miktarı</label><input type="number" step="0.001" name="min_qty" value="<?= $e($filters['min_qty'] ?? '') ?>"></div><?php endif; ?>
            <?php if ($has('customer_search')): ?><div class="filter-field"><label>Müşteri adı</label><input name="customer_search" value="<?= $e($filters['customer_search'] ?? '') ?>"></div><?php endif; ?>
            <?php if ($has('balance')): ?><div class="filter-field"><label>Bakiye filtresi</label><select name="balance_filter"><option value="">Tümü</option><option value="debtors" <?= ($filters['balance_filter'] ?? '') === 'debtors' ? 'selected' : '' ?>>Sadece borçlular</option><option value="paid" <?= ($filters['balance_filter'] ?? '') === 'paid' ? 'selected' : '' ?>>Tahsilatı tamamlananlar</option></select></div><?php endif; ?>
            <?php if ($has('stock')): ?><div class="filter-field"><label>Stok filtresi</label><select name="stock_filter"><option value="">Tümü</option><option value="in_stock" <?= ($filters['stock_filter'] ?? '') === 'in_stock' ? 'selected' : '' ?>>Stokta olanlar</option><option value="out_of_stock" <?= ($filters['stock_filter'] ?? '') === 'out_of_stock' ? 'selected' : '' ?>>Stokta olmayanlar</option><option value="critical" <?= ($filters['stock_filter'] ?? '') === 'critical' ? 'selected' : '' ?>>Kritik stoktakiler</option></select></div><?php endif; ?>
            <?php if ($has('return_type')): ?><div class="filter-field"><label>İade türü</label><select name="return_type"><option value="">Tümü</option><option value="iade_satis" <?= ($filters['return_type'] ?? '') === 'iade_satis' ? 'selected' : '' ?>>Satış iadesi</option><option value="iade_alis" <?= ($filters['return_type'] ?? '') === 'iade_alis' ? 'selected' : '' ?>>Alış iadesi</option></select></div><?php endif; ?>
            <?php if ($has('account')): ?>
                <div class="filter-field"><label>Kasa/Banka</label><select name="account_id"><option value="">Tümü</option><?php foreach (($options['accounts'] ?? []) as $a): ?><option value="<?= (int)$a['id'] ?>" <?= (int)($filters['account_id'] ?? 0) === (int)$a['id'] ? 'selected' : '' ?>><?= $e($a['tip'] . ' - ' . $a['hesap_adi']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if ($has('transaction_type')): ?>
                <div class="filter-field"><label>İşlem tipi</label><select name="transaction_type"><option value="">Tümü</option><option value="giris" <?= ($filters['transaction_type'] ?? '') === 'giris' ? 'selected' : '' ?>>Giriş</option><option value="cikis" <?= ($filters['transaction_type'] ?? '') === 'cikis' ? 'selected' : '' ?>>Çıkış</option></select></div>
            <?php endif; ?>
            <?php if ($has('cari_search')): ?><div class="filter-field"><label>Cari adı</label><input name="cari_search" value="<?= $e($filters['cari_search'] ?? '') ?>"></div><?php endif; ?>
            <?php if ($has('description')): ?><div class="filter-field"><label>Açıklama arama</label><input name="description" value="<?= $e($filters['description'] ?? '') ?>"></div><?php endif; ?>
            <?php if ($has('month_year')): ?>
                <div class="filter-field"><label>Ay</label><select name="month"><option value="">Tümü</option><?php for ($i = 1; $i <= 12; $i++): ?><option value="<?= $i ?>" <?= (int)($filters['month'] ?? 0) === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
                <div class="filter-field"><label>Yıl</label><input type="number" name="year" min="2000" max="2100" value="<?= $e($filters['year'] ?? '') ?>"></div>
            <?php endif; ?>
            <?php if ($has('vat_rate')): ?><div class="filter-field"><label>KDV oranı</label><input type="number" step="0.01" name="vat_rate" value="<?= $e($filters['vat_rate'] ?? '') ?>"></div><?php endif; ?>
            <?php if ($has('invoice_type')): ?><div class="filter-field"><label>Fatura türü</label><select name="invoice_type"><option value="">Tümü</option><option value="satis" <?= ($filters['invoice_type'] ?? '') === 'satis' ? 'selected' : '' ?>>Satış</option><option value="alis" <?= ($filters['invoice_type'] ?? '') === 'alis' ? 'selected' : '' ?>>Alış</option></select></div><?php endif; ?>
            <?php if ($has('expense_category')): ?>
                <div class="filter-field"><label>Masraf kategorisi</label><select name="expense_category_id"><option value="">Tümü</option><?php foreach (($options['expense_categories'] ?? []) as $cat): ?><option value="<?= (int)$cat['id'] ?>" <?= (int)($filters['expense_category_id'] ?? 0) === (int)$cat['id'] ? 'selected' : '' ?>><?= $e($cat['ad']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if ($has('user')): ?>
                <div class="filter-field"><label>Kullanıcı</label><select name="user_id"><option value="">Tümü</option><?php foreach (($options['users'] ?? []) as $u): ?><option value="<?= (int)$u['id'] ?>" <?= (int)($filters['user_id'] ?? 0) === (int)$u['id'] ? 'selected' : '' ?>><?= $e($u['ad']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if ($has('min_days')): ?><div class="filter-field"><label>Minimum gecikme günü</label><input type="number" name="min_days" value="<?= $e($filters['min_days'] ?? '') ?>"></div><?php endif; ?>
            <?php if ($has('overdue_flags')): ?>
                <div class="filter-field"><label>Vade filtresi</label><select name="only_overdue"><option value="">Tümü</option><option value="1" <?= !empty($filters['only_overdue']) ? 'selected' : '' ?>>Sadece vadesi geçenler</option></select></div>
                <div class="filter-field"><label>Risk filtresi</label><select name="high_risk"><option value="">Tümü</option><option value="1" <?= !empty($filters['high_risk']) ? 'selected' : '' ?>>Sadece yüksek riskliler</option></select></div>
            <?php endif; ?>
            <?php if ($has('transaction_group')): ?><div class="filter-field"><label>BA / BS</label><select name="transaction_group"><option value="">Tümü</option><option value="BA" <?= ($filters['transaction_group'] ?? '') === 'BA' ? 'selected' : '' ?>>BA</option><option value="BS" <?= ($filters['transaction_group'] ?? '') === 'BS' ? 'selected' : '' ?>>BS</option></select></div><?php endif; ?>
            <?php if ($has('tax_no')): ?><div class="filter-field"><label>Vergi no</label><input name="tax_no" value="<?= $e($filters['tax_no'] ?? '') ?>"></div><?php endif; ?>
            <?php if ($has('group_by')): ?><div class="filter-field"><label>Görünüm</label><select name="group_by"><option value="monthly" <?= ($filters['group_by'] ?? '') === 'monthly' ? 'selected' : '' ?>>Aylık</option><option value="daily" <?= ($filters['group_by'] ?? '') === 'daily' ? 'selected' : '' ?>>Günlük</option><option value="yearly" <?= ($filters['group_by'] ?? '') === 'yearly' ? 'selected' : '' ?>>Yıllık</option></select></div><?php endif; ?>
            <?php if ($has('account_type')): ?><div class="filter-field"><label>Hesap türü</label><select name="account_type"><option value="">Tümü</option><?php foreach (['Müşteri','Tedarikçi','Kasa','Banka'] as $t): ?><option value="<?= $e($t) ?>" <?= ($filters['account_type'] ?? '') === $t ? 'selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?></select></div><?php endif; ?>
            <?php if ($has('balance_state')): ?><div class="filter-field"><label>Bakiye durumu</label><select name="balance_state"><option value="">Tümü</option><?php foreach (['Borçlu','Alacaklı','Sıfır'] as $t): ?><option value="<?= $e($t) ?>" <?= ($filters['balance_state'] ?? '') === $t ? 'selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?></select></div><?php endif; ?>
            <?php if ($has('employee_search')): ?><div class="filter-field"><label>Çalışan adı</label><input name="employee_search" value="<?= $e($filters['employee_search'] ?? '') ?>"></div><?php endif; ?>
            <?php if ($has('employee')): ?>
                <div class="filter-field"><label>Çalışan</label><select name="employee_id"><option value="">Tümü</option><?php foreach (($options['employees'] ?? []) as $emp): ?><option value="<?= (int)$emp['id'] ?>" <?= (int)($filters['employee_id'] ?? 0) === (int)$emp['id'] ? 'selected' : '' ?>><?= $e($emp['ad']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if ($has('bank')): ?><div class="filter-field"><label>Banka</label><input name="bank" value="<?= $e($filters['bank'] ?? '') ?>"></div><?php endif; ?>
            <?php if ($has('voucher_type')): ?><div class="filter-field"><label>Fiş türü</label><select name="voucher_type"><option value="">Tümü</option><option value="borc" <?= ($filters['voucher_type'] ?? '') === 'borc' ? 'selected' : '' ?>>Borç</option><option value="alacak" <?= ($filters['voucher_type'] ?? '') === 'alacak' ? 'selected' : '' ?>>Alacak</option></select></div><?php endif; ?>
            <button class="report-btn-sm report-primary" type="submit"><i class="fa-solid fa-filter"></i> Filtrele</button>
            <a class="report-btn-sm report-muted" href="?"><i class="fa-solid fa-eraser"></i> Temizle</a>
        </div>
    </form>

    <div class="report-print-area">
        <div class="report-print-title">
            <div class="report-print-brand">
                <?php if ($companyLogoUrl): ?>
                    <img class="report-print-logo" src="<?= $e($companyLogoUrl) ?>" alt="">
                <?php else: ?>
                    <div class="report-print-logo-fallback"><?= $e(mb_substr($companyName, 0, 1, 'UTF-8')) ?></div>
                <?php endif; ?>
                <div>
                    <h1><?= $e($title ?? 'Rapor') ?></h1>
                    <?php if ($printMeta): ?><p><?= $e(implode(' | ', $printMeta)) ?></p><?php endif; ?>
                </div>
            </div>
        </div>

    <?php if (!empty($description)): ?>
        <div class="report-note" style="background:rgba(59,130,246,.15);border-color:#bfdbfe;color:var(--info);"><?= $e($description) ?></div>
    <?php endif; ?>

    <?php if (!empty($summary)): ?>
        <div class="summary-grid">
            <?php foreach ($summary as $label => $value): ?>
                <div class="summary-card"><span><?= $e($label) ?></span><strong><?= $e($value) ?></strong></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($note)): ?><div class="report-note"><?= $e($note) ?></div><?php endif; ?>

    <?php if (($title ?? '') === '6 Aylık Satışlar Raporu' && !empty($rows)): ?>
        <?php $max = max(array_map(fn($r) => (float)($r['toplam_satis'] ?? 0), $rows)) ?: 1; ?>
        <div class="chart-bars">
            <?php foreach ($rows as $r): $h = max(8, ((float)$r['toplam_satis'] / $max) * 140); ?>
                <div class="chart-bar"><i style="height: <?= (int)$h ?>px"></i><strong><?= $e($r['ay']) ?></strong><span><?= number_format((float)$r['toplam_satis'], 0, ',', '.') ?></span></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="table-wrap">
        <table class="report-table" id="reportTable">
            <thead><tr><?php foreach ($columns as $label): ?><th><?= $e($label) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="<?= count($columns) ?>"><div class="empty-state">Bu filtreye uygun kayıt bulunamadı.</div></td></tr>
            <?php else: ?>
                <?php foreach ($rows as $row): ?><tr><?php foreach ($columns as $key => $label): ?><td><?= $fmt($key, $row[$key] ?? '') ?></td><?php endforeach; ?></tr><?php endforeach; ?>
            <?php endif; ?>
            </tbody>
            <?php if (!empty($rows)): ?>
                <tfoot><tr><?php $first = true; foreach ($columns as $key => $label): ?><td><?php if ($first) { echo 'Toplam'; $first = false; } elseif (is_numeric($rows[0][$key] ?? null)) { echo $fmt($key, array_sum(array_map(fn($r) => (float)($r[$key] ?? 0), $rows))); } ?></td><?php endforeach; ?></tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
    </div>
</div>

