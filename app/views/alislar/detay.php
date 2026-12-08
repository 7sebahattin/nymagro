<?php
/**
 * View: alislar/detay.php
 * BizimHesap Tasarımı Korunarak Dinamikleştirildi
 */
if (!isset($fatura)) die('Fatura verisi eksik.');
$company = $company ?? [];
$companyName = $company['company_name'] ?? $company['short_name'] ?? APP_NAME;
$companyLogoPath = trim((string)($company['logo_path'] ?? ''));
$companyLogoUrl = $companyLogoPath !== '' && !empty($company['id']) ? BASE_URL . '/companies/logo/' . (int)$company['id'] : '';
?>
<style>
    /* ── Action Buttons Row ── */
    .top-action-row { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px; align-items: center; }
    .btn-act {
      display: inline-flex; align-items: center; gap: 6px;
      padding: 7px 14px; border: 1px solid transparent; border-radius: 6px;
      font-size: 12.5px; font-weight: 600; color: #fff; cursor: pointer;
      text-decoration: none; transition: filter .15s;
    }
    .btn-act:hover { filter: brightness(1.08); color: #fff; text-decoration: none; }
    
    .b-yazdir { background: #b45309; color: #fff; }
    .b-duzenle { background: #334155; color: #fff; border-color: #475569; }
    .b-iptal { background: #c81e1e; color: #fff; }
    .b-paylas { background: #15803d; color: #fff; }
    .b-kopyala { background: #14603c; color: #fff; }
    .b-tedarikci { background: #0369a1; color: #fff; }
    .b-geri { background: var(--card-bg); color: var(--text); border-color: var(--border2); }
    .b-geri:hover { background: var(--surface-2); color: var(--text); }

    /* ── Panels Container ── */
    .panels-container { display: flex; gap: 20px; align-items: flex-start; }
    .panel { background: var(--card-bg); border: 1px solid var(--border); border-radius: 8px; box-shadow: var(--shadow-card); flex: 1; display: flex; flex-direction: column; overflow:hidden; }
    
    /* ── Left Panel ── */
    .panel-left { max-width: 440px; }
    .panel-left .p-header { background: #0369a1; color: #fff; padding: 12px 20px; font-size: 13.5px; font-weight: 700; text-transform: uppercase; }
    
    .ro-group { display: flex; align-items: baseline; gap: 16px; padding: 7px 24px; font-size: 13px; border-bottom: 1px solid var(--border); }
    .ro-group label { width: 90px; text-align: right; color: var(--text); font-weight: 700; flex-shrink: 0; }
    .ro-group .val { color: var(--text2); flex: 1; min-width: 0; word-break: break-word; }
    .badge-fatura { background: #15803d; color: #fff; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 700; }

    /* ── Right Panel ── */
    .panel-right .p-header { background: #15803d; color: #fff; padding: 12px 20px; font-size: 13.5px; font-weight: 700; text-transform: uppercase; }
    
    .ro-table { width: 100%; border-collapse: collapse; min-width: 520px; }
    .ro-table thead { background: var(--surface-2); border-bottom: 1px solid var(--border); }
    .ro-table th { font-size: 11px; color: var(--muted); font-weight: 600; padding: 8px 12px; text-align: right; white-space: nowrap; }
    .ro-table th:first-child, .ro-table th:nth-child(2) { text-align: left; }
    .ro-table td { padding: 12px 12px; font-size: 12px; color: var(--text2); text-align: right; border-bottom: 1px solid var(--border); }
    .ro-table td:first-child, .ro-table td:nth-child(2) { text-align: left; }
    
    .totals-area { padding: 20px 24px; text-align: right; font-size: 12px; color: var(--muted); line-height: 2; }
    .totals-area .val { color: var(--text2); display: inline-block; width: 120px; text-align: right; }
    .grand-total { font-size: 14px; font-weight: 700; color: var(--text); margin-top: 8px; border-top: 1px solid var(--border); padding-top: 8px; }
    .grand-total .val { color: var(--success); font-size: 18px; }

    .purchase-print-area { display: block; }
    .purchase-print-title { display: none; }

    @page { size: A4 portrait; margin: 10mm; }
    @media print {
      html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; height: auto !important; min-height: 0 !important; overflow: visible !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
      .sidebar, .top-bar, .mobile-topbar, .bottom-nav, .bnav-more-panel, .bnav-overlay, .top-action-row, .no-print { display: none !important; }
      .main-wrap, .page-content { display: block !important; margin: 0 !important; padding: 0 !important; min-height: 0 !important; width: 100% !important; overflow: visible !important; }
      .purchase-print-area { display: block !important; position: static !important; width: 100% !important; }
      .purchase-print-title { display: flex; align-items: center; gap: 8px; border-bottom: 2px solid #1e293b; padding-bottom: 7px; margin-bottom: 10px; break-inside: avoid; page-break-inside: avoid; }
      .purchase-print-logo { width: 32px; height: 32px; object-fit: contain; border: 1px solid #cbd5e1; border-radius: 5px; padding: 2px; background: #fff; }
      .purchase-print-logo-fallback { width: 32px; height: 32px; border-radius: 5px; background: #1e293b; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 800; }
      .purchase-print-title h1 { margin: 0; font-size: 16px; color: #111827 !important; line-height: 1.15; }
      .purchase-print-title p { margin: 2px 0 0; color: #475569 !important; font-size: 10px; }
      .panels-container { display: block !important; }
      .panel { box-shadow: none !important; border: 1px solid #cbd5e1 !important; border-radius: 4px !important; overflow: visible !important; background: #fff !important; margin-bottom: 10px !important; }
      .panel-left { max-width: none !important; break-inside: avoid; page-break-inside: avoid; }
      .panel-right { break-inside: auto !important; page-break-inside: auto !important; }
      .panel-right > div { overflow: visible !important; }
      .panel-left .p-header, .panel-right .p-header { background: #1e293b !important; color: #fff !important; padding: 6px 10px; font-size: 10px; }
      .ro-group { padding: 4px 10px; gap: 10px; font-size: 9.5px; border-bottom: 1px solid #e2e8f0 !important; }
      .ro-group label { width: 85px; color: #111827 !important; }
      .ro-group .val { color: #334155 !important; }
      .ro-table { width: 100% !important; min-width: 0 !important; table-layout: auto; border-collapse: collapse !important; }
      .ro-table thead { display: table-header-group; }
      .ro-table tr { break-inside: avoid; page-break-inside: avoid; }
      .ro-table th { background: #f1f5f9 !important; color: #1e293b !important; border-bottom: 1px solid #cbd5e1 !important; padding: 5px 6px; font-size: 9px; white-space: normal; }
      .ro-table td { color: #111827 !important; border-bottom: 1px solid #e2e8f0 !important; padding: 5px 6px; font-size: 9px; }
      .totals-area { padding: 8px 10px; font-size: 9.5px; line-height: 1.6; color: #334155 !important; break-inside: avoid; page-break-inside: avoid; }
      .totals-area .val { width: 95px; color: #111827 !important; font-weight: 600; }
      .grand-total { font-size: 11px; margin-top: 5px; padding-top: 5px; color: #0f172a !important; }
      .grand-total .val { font-size: 12px; color: #0f172a !important; }
    }

    @media (max-width: 1000px) { .panels-container { flex-direction: column; } .panel-left { max-width: 100%; } }
    @media (max-width: 767.98px) {
      .ro-group { padding: 8px 14px; gap: 10px; }
      .ro-group label { width: 76px; text-align: left; }
      .totals-area { padding: 14px; }
    }
</style>

<!-- Action Buttons -->
<div class="top-action-row no-print">
  <a href="<?= BASE_URL ?>/alis" class="btn-act b-geri mob-icon-btn" title="Geri Dön" aria-label="Geri Dön"><i class="fa-solid fa-arrow-left"></i> <span class="mob-btn-label">Geri Dön</span></a>
  <button class="btn-act b-yazdir mob-icon-btn" onclick="nymYazdir()" title="Yazdır" aria-label="Yazdır"><i class="fa-solid fa-print"></i> <span class="mob-btn-label">Yazdır</span></button>
  <?php if (($fatura['durum'] ?? '') !== 'iptal' && Rbac::currentUserCan('ALIS_UPDATE')): ?>
  <a href="<?= BASE_URL ?>/alis/duzenle/<?= (int)$fatura['id'] ?>" class="btn-act b-duzenle mob-icon-btn" title="Düzenle" aria-label="Düzenle"><i class="fa-solid fa-pen"></i> <span class="mob-btn-label">Düzenle</span></a>
  <?php endif; ?>
  <?php if (($fatura['durum'] ?? '') !== 'iptal' && Rbac::currentUserCan('ALIS_UPDATE')): ?>
  <button type="button" class="btn-act b-iptal mob-icon-btn" title="İptal Et" aria-label="İptal Et" onclick="return nymPost('<?= BASE_URL ?>/alis/iptal/<?= $fatura['id'] ?>', 'İptal edilsin mi?')"><i class="fa-solid fa-xmark"></i> <span class="mob-btn-label">İptal Et</span></button>
  <?php endif; ?>
  <button class="btn-act b-paylas mob-icon-btn" onclick="alisPaylas(this)" title="Paylaş" aria-label="Paylaş"><i class="fa-regular fa-envelope"></i> <span class="mob-btn-label">Paylaş</span></button>
  <button class="btn-act b-tedarikci mob-icon-btn" title="Tedarikçi Sayfası" aria-label="Tedarikçi Sayfası" onclick="window.location.href='<?= BASE_URL ?>/tedarikci/detay/<?= (int)$fatura['cari_id'] ?>'"><i class="fa-solid fa-user"></i> <span class="mob-btn-label">Tedarikçi Sayfası</span></button>
</div>

<div class="purchase-print-area">
<div class="purchase-print-title">
  <?php if ($companyLogoUrl): ?>
    <img class="purchase-print-logo" src="<?= htmlspecialchars($companyLogoUrl) ?>" alt="">
  <?php else: ?>
    <div class="purchase-print-logo-fallback"><?= htmlspecialchars(mb_substr($companyName, 0, 1, 'UTF-8')) ?></div>
  <?php endif; ?>
  <div>
    <h1>Alış Faturası</h1>
    <p><?= htmlspecialchars($companyName) ?> | <?= htmlspecialchars($fatura['fatura_no'] ?? '-') ?></p>
  </div>
</div>
<div class="panels-container">
  <!-- Left Info -->
  <div class="panel panel-left">
    <div class="p-header"><?= htmlspecialchars($fatura['cari_unvan'] ?? 'BİLİNMEYEN TEDARİKÇİ') ?></div>
    <div style="padding: 15px 0;">
      <div class="ro-group"><label>Belge No</label><div class="val"><?= htmlspecialchars($fatura['fatura_no']) ?></div></div>
      <div class="ro-group"><label>Durumu</label><div class="val"><span class="badge-fatura"><?= $fatura['durum'] === 'onaylandi' ? 'Faturalaşmış' : 'Taslak' ?></span></div></div>
      <div class="ro-group"><label>Tarihi</label><div class="val"><?= date('d.m.Y', strtotime($fatura['fatura_tarihi'])) ?></div></div>
      <div class="ro-group"><label>Vadesi</label><div class="val"><?= $fatura['vade_tarihi'] ? date('d.m.Y', strtotime($fatura['vade_tarihi'])) : '-' ?></div></div>
      <div class="ro-group"><label>Ödeme</label><div class="val"><?= htmlspecialchars($fatura['odeme_sekli'] ?? '-') ?></div></div>
      <div class="ro-group"><label>Açıklama</label><div class="val"><?= nl2br(htmlspecialchars($fatura['aciklama'] ?? '')) ?></div></div>
    </div>
  </div>

  <!-- Right Details -->
  <div class="panel panel-right">
    <div class="p-header">DETAYLAR</div>
    <div style="overflow-x: auto;">
      <table class="ro-table">
        <thead>
          <tr>
            <th style="width: 40px;">#</th>
            <th>Açıklama</th>
            <th>Miktar</th>
            <th>Fiyat</th>
            <th>Tutar</th>
            <th>KDV</th>
            <th>Net</th>
          </tr>
        </thead>
        <tbody>
          <?php $i=1; foreach($kalemler as $k): ?>
            <tr>
              <td><?= $i++ ?></td>
              <td><?= htmlspecialchars($k['urun_adi']) ?></td>
              <td><?= number_format($k['miktar'], 2, ',', '.') ?> <?= $k['birim'] ?></td>
              <td><?= number_format($k['birim_fiyat'], 2, ',', '.') ?></td>
              <td><?= number_format($k['ara_toplam'], 2, ',', '.') ?></td>
              <td>%<?= (int)$k['kdv_orani'] ?></td>
              <td><strong><?= number_format($k['toplam'], 2, ',', '.') ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="totals-area">
      <div>Brüt Toplam <span class="val"><?= number_format($fatura['ara_toplam'], 2, ',', '.') ?> TL</span></div>
      <div>İndirim <span class="val"><?= number_format($fatura['iskonto_tutari'], 2, ',', '.') ?> TL</span></div>
      <div>KDV Toplam <span class="val"><?= number_format($fatura['kdv_tutari'], 2, ',', '.') ?> TL</span></div>
      <div class="grand-total">
        GENEL TOPLAM <span class="val"><?= number_format($fatura['genel_toplam'], 2, ',', '.') ?> TL</span>
      </div>
      <?php if (!empty($fatura['para_birimi']) && $fatura['para_birimi'] !== 'TRY' && isset($fatura['genel_toplam_doviz'])): ?>
      <div>
        Döviz Tutarı <span class="val"><?= number_format((float)$fatura['genel_toplam_doviz'], 2, ',', '.') ?> <?= htmlspecialchars($fatura['para_birimi']) ?><?php if (!empty($fatura['kur'])): ?> (Kur: <?= number_format((float)$fatura['kur'], 4, ',', '.') ?>)<?php endif; ?></span>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
</div>

<script>
function alisPaylas(btn) {
  const link = window.location.href.split('?')[0];
  navigator.clipboard.writeText(link).then(function () {
    const orjinal = btn.innerHTML;
    btn.innerHTML = '<i class="fa-solid fa-check"></i> Kopyalandı';
    setTimeout(function () { btn.innerHTML = orjinal; }, 1800);
  }).catch(function () {
    prompt('Fatura linkini kopyalayın:', link);
  });
}
</script>

<?php if (!empty($_GET['print'])): ?>
<script>
window.addEventListener('load', function () {
  nymYazdir();
});
</script>
<?php endif; ?>
