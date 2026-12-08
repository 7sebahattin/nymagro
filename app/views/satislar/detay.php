<?php
$company = $company ?? [];
$settings = $settings ?? [];
$companyName = $company['company_name'] ?? $company['short_name'] ?? APP_NAME;
$logoPath = trim((string)($company['logo_path'] ?? ''));
$logoUrl = $logoPath !== '' && !empty($company['id']) ? BASE_URL . '/companies/logo/' . (int)$company['id'] : '';
$money = static fn($value) => number_format((float)$value, 2, ',', '.') . ' TL';
$date = static fn($value) => $value ? date('d.m.Y', strtotime($value)) : '-';
$printUrl = BASE_URL . '/satis/fatura/' . (int)$fatura['id'] . '/print';
?>
<style>
    .invoice-actions { display: flex; gap: 8px; margin-bottom: 16px; flex-wrap: wrap; align-items: center; }
    .btn-action { padding: 8px 14px; border-radius: 7px; font-weight: 700; font-size: 13px; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; border: 1px solid transparent; transition: filter .15s, background .15s; }
    .btn-action:hover { filter: brightness(1.08); }
    .btn-print { background: #1e293b; color: #fff; border-color: #334155; }
    .btn-print:hover { color: #fff; }
    .btn-edit { background: #0369a1; color: #fff; border-color: #075985; }
    .btn-edit:hover { color: #fff; }
    .btn-approve { background: #15803d; color: #fff; border-color: #166534; }
    .btn-approve:hover { color: #fff; }
    .btn-back { background: var(--card-bg); color: var(--text); border-color: var(--border2); }
    .btn-back:hover { background: var(--surface-2); color: var(--text); }

    .invoice-print-area { background: var(--card-bg); border: 1px solid var(--border); border-radius: 10px; box-shadow: var(--shadow-card); padding: 28px; margin-bottom: 20px; position: relative; max-width: 100%; }
    .invoice-header { display: grid; grid-template-columns: 1.3fr .8fr; gap: 24px; border-bottom: 2px solid var(--border2); padding-bottom: 18px; margin-bottom: 18px; }
    .company-brand { display: flex; align-items: flex-start; gap: 10px; min-width: 0; }
    .company-logo { width: 48px; height: 48px; object-fit: contain; border: 1px solid var(--border); border-radius: 6px; padding: 4px; background: var(--card-bg); flex: 0 0 auto; }
    .company-logo-fallback { width: 48px; height: 48px; border-radius: 6px; background: #1e293b; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 16px; flex: 0 0 auto; }
    .company-info { min-width: 0; }
    .company-info h2 { color: var(--text); margin: 0 0 5px; font-size: 22px; word-break: break-word; }
    .company-info p { margin: 2px 0; color: var(--text2); font-size: 13px; word-break: break-word; }
    .invoice-meta { text-align: right; min-width: 0; }
    .invoice-meta h3 { color: var(--success); margin: 0 0 8px; font-size: 22px; }
    .invoice-meta p { color: var(--text2); font-size: 13px; margin: 4px 0; }
    .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 22px; }
    .info-box { border: 1px solid var(--border); border-radius: 7px; padding: 13px 14px; min-width: 0; }
    .info-box h4 { font-size: 12px; color: var(--muted); text-transform: uppercase; margin: 0 0 9px; border-bottom: 1px solid var(--border); padding-bottom: 6px; }
    .info-box p { font-size: 14px; color: var(--text2); line-height: 1.55; margin: 3px 0; word-break: break-word; }
    .items-table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; margin-bottom: 22px; }
    .items-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .items-table th { text-align: left; background: var(--surface-2); padding: 10px; font-size: 12px; color: var(--muted); border: 1px solid var(--border); }
    .items-table td { padding: 10px; border: 1px solid var(--border); font-size: 13.5px; color: var(--text2); vertical-align: top; }
    .items-table .text-right { text-align: right; white-space: nowrap; }
    .items-table .line-name { word-break: break-word; }
    .totals-area { display: flex; justify-content: flex-end; break-inside: avoid; page-break-inside: avoid; }
    .totals-box { width: 290px; border: 1px solid var(--border2); border-radius: 7px; overflow: hidden; }
    .total-row { display: flex; justify-content: space-between; padding: 9px 12px; border-bottom: 1px solid var(--border); color: var(--text); }
    .total-row.grand { border-bottom: none; font-weight: 800; font-size: 17px; color: #fff; background: #1e293b; }

    @media (max-width: 767.98px) {
        .invoice-actions { gap: 8px; margin-bottom: 12px; }
        .invoice-print-area { padding: 14px; margin-bottom: 14px; }
        .invoice-header { grid-template-columns: 1fr; gap: 12px; padding-bottom: 12px; margin-bottom: 14px; }
        .company-logo, .company-logo-fallback { width: 40px; height: 40px; font-size: 14px; }
        .company-info h2 { font-size: 16px; line-height: 1.3; }
        .company-info p { font-size: 12px; }
        .invoice-meta { text-align: left; padding-top: 10px; border-top: 1px dashed var(--border); }
        .invoice-meta h3 { font-size: 16px; margin-bottom: 4px; }
        .invoice-meta p { font-size: 12.5px; display: inline-block; margin: 2px 12px 2px 0; }
        .info-grid { grid-template-columns: 1fr; gap: 10px; margin-bottom: 16px; }
        .info-box { padding: 11px 12px; }
        .info-box p { font-size: 13px; }
        .items-table-wrap { margin-bottom: 16px; }
        .items-table { table-layout: auto; min-width: 480px; }
        .items-table th, .items-table td { padding: 8px 9px; font-size: 12px; }
        .totals-area { justify-content: stretch; }
        .totals-box { width: 100%; }
        .total-row.grand { font-size: 15px; }
    }

    @page { size: A4 portrait; margin: 10mm; }
    @media print {
        html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; height: auto !important; min-height: 0 !important; overflow: visible !important; }
        .sidebar, .top-bar, .mobile-topbar, .bottom-nav, .bnav-more-panel, .bnav-overlay, .invoice-actions, .no-print { display: none !important; }
        .main-wrap, .page-content { display: block !important; margin: 0 !important; padding: 0 !important; min-height: 0 !important; width: 100% !important; overflow: visible !important; }
        .invoice-print-area {
            display: block !important;
            position: static !important;
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
            border: 0 !important;
            box-shadow: none !important;
            border-radius: 0 !important;
            color-adjust: exact;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
            font-size: 11px;
        }
        .invoice-header, .info-grid, .totals-area { break-inside: avoid; page-break-inside: avoid; }
        .items-table-wrap { overflow: visible !important; margin-bottom: 10px; }
        .items-table { margin-bottom: 0; min-width: 0 !important; }
        .items-table thead { display: table-header-group; }
        .items-table tr { break-inside: avoid; page-break-inside: avoid; }
        .items-table th { background: #1e293b !important; color: #fff !important; border-color: #1e293b !important; padding: 6px 7px; font-size: 10.5px; }
        .items-table td { color: #111827 !important; border-color: #cbd5e1 !important; padding: 6px 7px; font-size: 10.5px; }
        .info-grid { gap: 10px; margin-bottom: 12px; }
        .info-box { padding: 8px 9px; border-color: #cbd5e1 !important; }
        .company-logo, .company-logo-fallback { width: 34px; height: 34px; font-size: 12px; }
        .company-info h2 { font-size: 18px; color: #111827 !important; }
        .invoice-meta h3 { font-size: 17px; }
        .totals-box { width: 70mm; }
        .total-row { padding: 6px 9px; }
        .total-row.grand { font-size: 14px; }
    }
</style>

<div class="invoice-actions no-print">
    <a href="<?= BASE_URL ?>/<?= ['irsaliye' => 'irsaliye', 'numune' => 'numune'][$fatura['belge_tipi'] ?? ''] ?? 'satis' ?>" class="btn-action btn-back mob-icon-btn" title="Geri Dön" aria-label="Geri Dön"><i class="fa-solid fa-arrow-left"></i> <span class="mob-btn-label">Geri Dön</span></a>
    <?php if (($fatura['durum'] ?? '') !== 'iptal'): ?>
    <a href="<?= BASE_URL ?>/satis/duzenle/<?= (int)$fatura['id'] ?>" class="btn-action btn-edit mob-icon-btn" title="Düzenle" aria-label="Düzenle">
        <i class="fa-solid fa-pen"></i> <span class="mob-btn-label">Düzenle</span>
    </a>
    <?php endif; ?>
    <?php if (($fatura['durum'] ?? '') === 'taslak' && Rbac::currentUserCan('SATIS_UPDATE')): ?>
    <a href="#" class="btn-action btn-approve mob-icon-btn" title="Onayla" aria-label="Onayla"
       onclick="return nymPost('<?= BASE_URL ?>/satis/durum/<?= (int)$fatura['id'] ?>', 'Fatura onaylansın mı?')">
        <i class="fa-solid fa-check"></i> <span class="mob-btn-label">Onayla</span>
    </a>
    <?php endif; ?>
    <button type="button" onclick="window.open('<?= htmlspecialchars($printUrl) ?>', '_blank', 'noopener')" class="btn-action btn-print mob-icon-btn" title="Yazdır" aria-label="Yazdır">
        <i class="fa-solid fa-print"></i> <span class="mob-btn-label">Yazdır</span>
    </button>
</div>

<div class="invoice-print-area">
    <div class="invoice-header">
        <div class="company-info">
            <div class="company-brand">
                <?php if ($logoUrl): ?>
                    <img class="company-logo" src="<?= htmlspecialchars($logoUrl) ?>" alt="">
                <?php else: ?>
                    <div class="company-logo-fallback"><?= htmlspecialchars(mb_substr($companyName, 0, 1, 'UTF-8')) ?></div>
                <?php endif; ?>
                <div>
                    <h2><?= htmlspecialchars($companyName) ?></h2>
                    <?php if (!empty($company['address'])): ?><p><?= nl2br(htmlspecialchars($company['address'])) ?></p><?php endif; ?>
                    <p><?= htmlspecialchars(trim(($company['district'] ?? '') . ' ' . ($company['city'] ?? '') . ' ' . ($company['country'] ?? ''))) ?></p>
                    <p><?= htmlspecialchars(trim(($company['phone'] ?? '') . ' ' . ($company['email'] ?? ''))) ?></p>
                    <?php if (!empty($company['tax_number']) || !empty($company['tax_office'])): ?>
                        <p>Vergi: <?= htmlspecialchars(trim(($company['tax_office'] ?? '') . ' / ' . ($company['tax_number'] ?? ''), ' /')) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="invoice-meta">
            <h3>SATIŞ FATURASI</h3>
            <p><strong>No:</strong> <?= htmlspecialchars($fatura['fatura_no']) ?></p>
            <p><strong>Tarih:</strong> <?= $date($fatura['fatura_tarihi'] ?? null) ?></p>
            <p><strong>Vade:</strong> <?= $date($fatura['vade_tarihi'] ?? null) ?></p>
        </div>
    </div>

    <div class="info-grid">
        <div class="info-box">
            <h4>Müşteri Bilgileri</h4>
            <p><strong><?= htmlspecialchars($fatura['cari_unvan'] ?? '-') ?></strong></p>
            <p><?= nl2br(htmlspecialchars($fatura['cari_adres'] ?? '')) ?></p>
            <p>Tel: <?= htmlspecialchars($fatura['cari_tel'] ?? '-') ?></p>
            <?php if (!empty($fatura['cari_eposta'])): ?><p>E-posta: <?= htmlspecialchars($fatura['cari_eposta']) ?></p><?php endif; ?>
        </div>
        <div class="info-box">
            <h4>Ödeme Bilgileri</h4>
            <p><strong>Durum:</strong> <?= htmlspecialchars(strtoupper((string)($fatura['durum'] ?? '-'))) ?></p>
            <p><strong>Para Birimi:</strong> <?= htmlspecialchars($fatura['para_birimi'] ?? $settings['default_currency'] ?? 'TRY') ?><?php if (!empty($fatura['para_birimi']) && $fatura['para_birimi'] !== 'TRY' && !empty($fatura['kur'])): ?> (Kur: <?= number_format((float)$fatura['kur'], 4, ',', '.') ?>)<?php endif; ?></p>
            <p><strong>Açıklama:</strong> <?= htmlspecialchars($fatura['aciklama'] ?? '-') ?></p>
        </div>
    </div>

    <div class="items-table-wrap table-wrap">
    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 42%;">Ürün / Hizmet</th>
                <th class="text-right">Miktar</th>
                <th class="text-right">Birim Fiyat</th>
                <th class="text-right">KDV</th>
                <th class="text-right">Toplam</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($kalemler as $k): ?>
                <?php
                    $lineTotal = isset($k['toplam'])
                        ? (float)$k['toplam']
                        : ((float)($k['miktar'] ?? 0) * (float)($k['birim_fiyat'] ?? 0) * (1 + ((float)($k['kdv_orani'] ?? 0) / 100)));
                ?>
                <tr>
                    <td class="line-name"><?= htmlspecialchars($k['urun_adi'] ?? '-') ?></td>
                    <td class="text-right"><?= number_format((float)($k['miktar'] ?? 0), 2, ',', '.') ?></td>
                    <td class="text-right"><?= $money($k['birim_fiyat'] ?? 0) ?></td>
                    <td class="text-right">%<?= number_format((float)($k['kdv_orani'] ?? 0), 0, ',', '.') ?></td>
                    <td class="text-right"><?= $money($lineTotal) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <div class="totals-area">
        <div class="totals-box">
            <div class="total-row">
                <span>Ara Toplam</span>
                <span><?= $money($fatura['ara_toplam'] ?? 0) ?></span>
            </div>
            <div class="total-row">
                <span>KDV Toplam</span>
                <span><?= $money($fatura['kdv_tutari'] ?? 0) ?></span>
            </div>
            <?php if (!empty($fatura['iskonto_tutari'])): ?>
                <div class="total-row">
                    <span>İskonto</span>
                    <span><?= $money($fatura['iskonto_tutari']) ?></span>
                </div>
            <?php endif; ?>
            <div class="total-row grand">
                <span>GENEL TOPLAM</span>
                <span><?= $money($fatura['genel_toplam'] ?? 0) ?></span>
            </div>
            <?php if (!empty($fatura['para_birimi']) && $fatura['para_birimi'] !== 'TRY' && isset($fatura['genel_toplam_doviz'])): ?>
                <div class="total-row">
                    <span>Döviz Tutarı</span>
                    <span><?= number_format((float)$fatura['genel_toplam_doviz'], 2, ',', '.') ?> <?= htmlspecialchars($fatura['para_birimi']) ?></span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
