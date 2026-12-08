<?php
/**
 * View: urunler/detay.php
 * Beklenen değişkenler:
 *   $urun array
 *   $satisGecmisi array
 *   $alisGecmisi array
 *   $manuelHareketler array
 */
$fmt = fn($n) => number_format((float)$n, 2, ',', '.');
$hareketSayilari = is_array($hareketSayilari ?? null) ? $hareketSayilari : [
    'fatura_kalemi' => count($satisGecmisi ?? []) + count($alisGecmisi ?? []),
    'stok_hareketi' => count($manuelHareketler ?? []),
];
$faturaSayisi      = (int)($hareketSayilari['fatura_kalemi'] ?? 0);
$stokHareketSayisi = (int)($hareketSayilari['stok_hareketi'] ?? 0);
$mevcutStok        = (float)($urun['stok_miktari'] ?? 0);
$depoStokVar       = false;
foreach (($depoStoklari ?? []) as $ds) {
    if (abs((float)($ds['miktar'] ?? 0)) > 0.0001) {
        $depoStokVar = true;
        break;
    }
}
$stokVar           = abs($mevcutStok) > 0.0001 || $depoStokVar;
$silinemez         = $stokVar || $faturaSayisi > 0 || $stokHareketSayisi > 0;
$silEngelParcalar  = [];
if ($stokVar) {
    $silEngelParcalar[] = number_format($mevcutStok, 2, ',', '.') . ' ' . (string)($urun['birim'] ?? 'Adet') . ' mevcut stok';
}
if ($faturaSayisi > 0) {
    $silEngelParcalar[] = $faturaSayisi . ' fatura/belge kalemi';
}
if ($stokHareketSayisi > 0) {
    $silEngelParcalar[] = $stokHareketSayisi . ' stok hareketi';
}
$silEngelSebebi = implode(', ', $silEngelParcalar);

$alisFiyatGecmisi  = is_array($alisFiyatGecmisi ?? null) ? $alisFiyatGecmisi : [];
$satisFiyatGecmisi = is_array($satisFiyatGecmisi ?? null) ? $satisFiyatGecmisi : [];
$depoStoklari      = is_array($depoStoklari ?? null) ? $depoStoklari : [];
$alisFiyati        = (float)($urun['alis_fiyati'] ?? 0);
$satisFiyati       = (float)($urun['satis_fiyati'] ?? 0);
$birimAdi          = (string)($urun['birim'] ?? 'Adet');
$maliyetStokDegeri = $mevcutStok * $alisFiyati;
$satisStokDegeri   = $mevcutStok * $satisFiyati;
$tahminiKar        = $satisStokDegeri - $maliyetStokDegeri;
$depoToplami       = 0.0;
$doluDepoSayisi    = 0;
foreach ($depoStoklari as $ds) {
    $m = (float)($ds['miktar'] ?? 0);
    $depoToplami += $m;
    if (abs($m) > 0.0001) {
        $doluDepoSayisi++;
    }
}
$dagitilmamisStok = $mevcutStok - $depoToplami;
$fmtMiktar = static function (float $miktar): string {
    if (abs($miktar - round($miktar)) < 0.0005) {
        return number_format($miktar, 0, ',', '.');
    }
    return rtrim(rtrim(number_format($miktar, 2, ',', '.'), '0'), ',');
};
$fmtTarihTr = static function (?string $tarih): string {
    if (empty($tarih)) return '-';
    $ts = strtotime($tarih);
    return $ts ? date('d.m.Y', $ts) : (string)$tarih;
};
$bugunIso = date('Y-m-d');
$guncelleyebilir = Rbac::currentUserCan('URUN_UPDATE');
?>
<style>
  /* Base & Layout */
  *, *::before, *::after { box-sizing: border-box; }
  .page-container { font-family: inherit; }
  
  /* Flash Messages */
  .alert { padding: 12px 18px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; display: flex; align-items: center; gap: 8px; }
  .alert-success { background: rgba(46,204,113,.15); border: 1px solid rgba(46,204,113,.28); color: var(--success); }
  .alert-error { background: rgba(231,76,60,.15); border: 1px solid rgba(231,76,60,.28); color: var(--danger); }

  /* Breadcrumb & Header */
  .detail-header { background: #337ab7; color: #fff; padding: 15px 20px; border-radius: 4px 4px 0 0; font-size: 16px; font-weight: 600; }
  .detail-tags { background: var(--card-bg); padding: 10px 20px; border: 1px solid var(--border); border-top: none; border-radius: 0 0 4px 4px; display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 20px; }
  
  .d-badge { font-size: 10px; font-weight: 700; padding: 4px 8px; border-radius: 3px; text-transform: uppercase; color: #fff; }
  .bg-red { background: #d9534f; }
  .bg-blue { background: #337ab7; }
  .bg-green { background: #5cb85c; }
  .bg-orange { background: #f0ad4e; }
  
  /* 4 Stat Cards */
  .stat-cards-container { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin-bottom: 20px; }
  .stat-card {
    border: none;
    width: 100%;
    text-align: left;
    font-family: inherit;
    color: #fff;
    border-radius: 10px;
    display: flex;
    align-items: center;
    padding: 16px 20px;
    gap: 15px;
    position: relative;
    overflow: hidden;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(0, 0, 0, .18);
    transition: transform .22s cubic-bezier(.22, .61, .36, 1), box-shadow .22s ease, filter .22s ease;
    will-change: transform;
  }
  .stat-card:hover,
  .stat-card:focus-visible {
    transform: translateY(-4px) scale(1.028);
    box-shadow: 0 14px 28px rgba(0, 0, 0, .30);
    filter: brightness(1.05);
    outline: none;
    z-index: 2;
  }
  .stat-card:active {
    transform: translateY(-1px) scale(1.01);
  }
  .stat-card-icon { font-size: 32px; opacity: 0.9; transition: transform .22s ease; }
  .stat-card:hover .stat-card-icon { transform: scale(1.08); }
  .stat-card-body { flex: 1; text-align: center; }
  .stat-card-title { font-size: 13px; font-weight: 700; opacity: 0.96; margin-bottom: 5px; }
  .stat-card-val { font-size: 19px; font-weight: 800; font-variant-numeric: tabular-nums; }
  .stat-card-hint { font-size: 11px; font-weight: 600; opacity: 0.88; margin-top: 4px; }
  .stat-card-arrow { position: absolute; right: 13px; bottom: 11px; font-size: 12px; opacity: 0.82; transition: transform .2s ease; }
  .stat-card:hover .stat-card-arrow { transform: translateX(3px); }
  
  /* Responsive Stat Cards */
  @media (max-width: 1024px) {
    .stat-cards-container { grid-template-columns: repeat(2, 1fr); gap: 10px; }
  }
  @media (max-width: 767.98px) {
    .stat-cards-container { grid-template-columns: repeat(2, 1fr); gap: 8px; margin-bottom: 14px; }
    .stat-card { padding: 12px 10px; gap: 8px; }
    .stat-card-icon { font-size: 20px; }
    .stat-card-title { font-size: 11px; margin-bottom: 2px; }
    .stat-card-val { font-size: 14.5px; }
    .stat-card-hint { font-size: 10px; margin-top: 2px; }
    .stat-card-arrow { right: 8px; bottom: 6px; font-size: 10px; }
    .actions-row { gap: 6px; margin-bottom: 14px; }
    .actions-row > .btn-act, .actions-row > .btn-dropdown-wrap { flex: 1 1 0; }
    .actions-row .btn-act { width: 100%; justify-content: center; }
  }

  /* Action Buttons */
  .actions-row { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
  .btn-act { border: 1px solid transparent; padding: 8px 16px; border-radius: 6px; color: #fff; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
  .btn-act:hover { filter: brightness(1.08); color: #fff; }
  .btn-act-orange { background: #b45309; color: #fff; }
  .btn-act-green { background: #15803d; color: #fff; }
  .btn-act-dark { background: #334155; color: #fff; border-color: #475569; }
  .btn-act-red { background: #c81e1e; color: #fff; }
  
  .btn-dropdown-wrap { position: relative; display: inline-block; }
  .dropdown-menu-custom { position: absolute; top: calc(100% + 2px); right: 0; background: var(--ink); border: 1px solid var(--border2); border-radius: 4px; box-shadow: 0 6px 12px rgba(0,0,0,.175); min-width: 190px; z-index: 300; display: none; overflow: hidden; }
  .dropdown-menu-custom.open { display: block; }
  .dd-item { display: flex; align-items: center; gap: 8px; padding: 9px 16px; font-size: 13px; color: var(--text); text-decoration: none; cursor: pointer; width: 100%; border: none; background: transparent; text-align: left; font-family: inherit; }
  .dd-item:hover { background: var(--surface-2); color: var(--text); }
  .dd-item-danger { color: var(--danger); }
  .dd-item-danger:hover { background: rgba(231,76,60,.15); color: var(--danger); }
  .dd-item-locked { color: var(--muted); }
  .dd-item-locked:hover { background: rgba(245,158,11,.14); color: var(--text); }
  
  /* Accordion Panels */
  .accordion-panel { border: 1px solid var(--border); border-radius: 4px; margin-bottom: 10px; background: var(--card-bg); }
  .accordion-header { background: #3a4a5a; color: #fff; padding: 12px 15px; font-size: 13px; font-weight: 700; cursor: pointer; display: flex; justify-content: space-between; align-items: center; }
  .accordion-header:hover { background: #2c3845; }
  .accordion-body { padding: 15px; display: none; }
  .accordion-body.open { display: block; }
  .accordion-caret { transition: transform 0.2s; background: var(--card-bg); color: var(--text); width: 22px; height: 22px; display: flex; align-items: center; justify-content: center; border-radius: 3px; }
  .accordion-panel.open .accordion-caret { transform: rotate(180deg); }
  
  .empty-data { padding: 20px; text-align: center; color: var(--muted); font-size: 13px; }

  /* History Tables */
  .hist-table { width: 100%; border-collapse: collapse; font-size: 13px; color: var(--text); }
  .hist-table th { background: var(--surface-2); padding: 8px 12px; border-bottom: 2px solid var(--border); text-align: left; }
  .hist-table td { padding: 8px 12px; border-bottom: 1px solid var(--border); }
  .hist-table tr:hover { background: var(--surface-2); }
  
  /* Modal Overlay */
  .modal-overlay { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(2,6,23,0.62); backdrop-filter: blur(3px); z-index: 1000; display: none; align-items: center; justify-content: center; padding: 16px; }
  .modal-overlay.open { display: flex; }
  .modal-box { background: var(--ink); border: 1px solid var(--border2); border-radius: 12px; width: 440px; max-width: 100%; max-height: calc(100vh - 32px); display: flex; flex-direction: column; box-shadow: 0 20px 44px rgba(0,0,0,0.42); overflow: hidden; }
  .modal-box.modal-wide { width: 640px; }
  .modal-header { background: var(--surface-2); color: var(--text); padding: 15px 18px; border-bottom: 1px solid var(--border); font-weight: 700; font-size: 15px; display: flex; justify-content: space-between; align-items: center; flex-shrink: 0; }
  .modal-close { cursor: pointer; border: none; background: transparent; font-size: 20px; line-height: 1; color: var(--text2); padding: 2px 6px; border-radius: 6px; }
  .modal-close:hover { background: var(--card-bg); color: var(--text); }
  .modal-body { padding: 18px 20px; color: var(--text); overflow-y: auto; }
  .modal-footer { padding: 13px 18px; border-top: 1px solid var(--border); background: var(--surface-2); text-align: right; display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap; flex-shrink: 0; }
  .form-group { margin-bottom: 14px; }
  .form-group label { display: block; font-size: 12.5px; font-weight: 700; margin-bottom: 5px; color: var(--text2); }
  .form-control { width: 100%; padding: 9px 12px; border: 1px solid var(--border2); border-radius: 8px; font-size: 13.5px; background: var(--input-bg); color: var(--text); }
  .stok-giris-tipi { display: flex; gap: 14px; }
  .stok-giris-tipi-opt { display: flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600; color: var(--text); cursor: pointer; }
  .stok-giris-tipi-opt input { width: auto; margin: 0; }
  .btn-modal { display: inline-flex; align-items: center; gap: 6px; padding: 9px 16px; border: none; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; color: #fff; text-decoration: none; }
  .btn-modal:hover { filter: brightness(1.08); color: #fff; }
  .btn-cancel { background: #64748b; color: #fff; }
  .btn-save { background: #059669; color: #fff; }
  .btn-info-solid { background: #0369a1; color: #fff; }
  .btn-del-confirm { background: #dc2626; color: #fff; }
  .btn-del-confirm:disabled { opacity: .45; cursor: not-allowed; }
  .detay-del-box { padding: 11px 13px; border-radius: 8px; background: var(--surface-2); border: 1px solid var(--border); color: var(--text); font-weight: 700; font-size: 13.5px; margin-bottom: 12px; }
  .detay-del-warn { padding: 11px 13px; border-radius: 8px; font-size: 13px; line-height: 1.5; margin-bottom: 12px; color: var(--text); }
  .detay-del-warn.danger { background: rgba(239,68,68,.12); border: 1px solid rgba(239,68,68,.28); }
  .detay-del-warn.blocked { background: rgba(245,158,11,.14); border: 1px solid rgba(245,158,11,.32); }
  .detay-del-check { display: flex; align-items: flex-start; gap: 9px; padding: 10px 12px; border-radius: 8px; border: 1px solid var(--border2); background: var(--card-bg); color: var(--text); font-size: 13px; cursor: pointer; user-select: none; }
  .detay-del-check input { margin-top: 2px; width: 16px; height: 16px; accent-color: #dc2626; flex-shrink: 0; }

  /* Kart Modal İçerikleri (Fiyat, Depo Stok, Stok Değeri) */
  .km-current-box { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 13px 15px; border-radius: 10px; background: var(--surface-2); border: 1px solid var(--border); margin-bottom: 16px; }
  .km-current-label { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); }
  .km-current-val { font-size: 22px; font-weight: 800; color: var(--text); font-variant-numeric: tabular-nums; margin-top: 2px; }
  .km-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
  .km-hint { font-size: 12px; color: var(--muted); margin-top: 5px; line-height: 1.45; }
  .km-section-title { font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: var(--text2); margin: 18px 0 10px; display: flex; align-items: center; justify-content: space-between; gap: 8px; }
  .km-table-wrap { border: 1px solid var(--border); border-radius: 10px; overflow: hidden; }
  .km-table { width: 100%; border-collapse: collapse; font-size: 12.5px; color: var(--text); font-variant-numeric: tabular-nums; }
  .km-table th { background: var(--surface-2); color: var(--text2); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; padding: 9px 11px; border-bottom: 1px solid var(--border); text-align: left; }
  .km-table td { padding: 9px 11px; border-bottom: 1px solid var(--border); color: var(--text); vertical-align: middle; }
  .km-table tr:last-child td { border-bottom: none; }
  .km-table .num { text-align: right; white-space: nowrap; font-weight: 700; }
  .km-badge { display: inline-flex; align-items: center; gap: 4px; padding: 2px 7px; border-radius: 999px; font-size: 11px; font-weight: 700; white-space: nowrap; }
  .km-badge-active { background: rgba(16,185,129,.16); color: var(--success); }
  .km-badge-plan { background: rgba(59,130,246,.16); color: var(--info); }
  .km-badge-past { background: rgba(148,163,184,.18); color: var(--text2); }
  .km-badge-up { background: rgba(239,68,68,.14); color: var(--danger); }
  .km-badge-down { background: rgba(16,185,129,.16); color: var(--success); }
  .km-kpi-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px; }
  .km-kpi { padding: 13px 15px; border-radius: 10px; background: var(--surface-2); border: 1px solid var(--border); color: var(--text); }
  .km-kpi-lbl { font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); }
  .km-kpi-val { font-size: 19px; font-weight: 800; color: var(--text); margin-top: 4px; font-variant-numeric: tabular-nums; }
  .km-kpi-sub { font-size: 11.5px; color: var(--muted); margin-top: 3px; }
  .km-bar-track { width: 100%; height: 6px; border-radius: 999px; background: var(--border); overflow: hidden; margin-top: 5px; }
  .km-bar-fill { height: 100%; border-radius: 999px; background: #10b981; }
  .km-empty { padding: 18px 14px; text-align: center; font-size: 13px; color: var(--muted); background: var(--surface-2); border-radius: 10px; border: 1px dashed var(--border2); }
  .km-tip { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding: 11px 14px; border-radius: 10px; background: rgba(245,158,11,.14); border: 1px solid rgba(245,158,11,.32); color: var(--text); font-size: 12.5px; margin-bottom: 14px; }
  @media (max-width: 576px) {
    .km-grid-2, .km-kpi-grid { grid-template-columns: 1fr; }
  }
</style>

<div class="page-container">

  <?php $flash = $flash ?? []; ?>
  <?php if (!empty($flash)): ?>
    <div class="alert alert-<?= $flash['tip'] === 'success' ? 'success' : 'error' ?>">
      <i class="fa-solid fa-<?= $flash['tip'] === 'success' ? 'check-circle' : 'circle-exclamation' ?>"></i>
      <?= htmlspecialchars($flash['mesaj']) ?>
    </div>
  <?php endif; ?>
  
  <!-- Header & Tags -->
  <div class="detail-header">
    <?= mb_strtoupper(htmlspecialchars($urun['ad'])) ?>
  </div>
  <div class="detail-tags">
    <?php if (!empty($urun['stok_kodu'])): ?>
      <span class="d-badge bg-red"><?= htmlspecialchars($urun['stok_kodu']) ?></span>
    <?php endif; ?>
    <?php if ($urun['tip'] === 'urun'): ?>
      <span class="d-badge bg-blue">TİCARİ MAL</span>
    <?php endif; ?>
    <?php if (!empty($urun['marka'])): ?>
      <span class="d-badge bg-green"><?= htmlspecialchars($urun['marka']) ?></span>
    <?php endif; ?>
    <span class="d-badge bg-orange">KDV %<?= number_format((float)$urun['kdv_orani'], 2, ',', '.') ?></span>
  </div>

  <!-- Stat Cards -->
  <div class="stat-cards-container">
    <button type="button" class="stat-card" style="background: #c81e1e; color: #fff;" onclick="openFiyatModal('alis')" title="Alış fiyatını görüntüle / yeni fiyat ekle">
      <div class="stat-card-icon"><i class="fa-solid fa-money-bill-1"></i></div>
      <div class="stat-card-body">
        <div class="stat-card-title">Alış Fiyatı</div>
        <div class="stat-card-val">TL <?= $fmt($alisFiyati) ?></div>
        <div class="stat-card-hint"><?= count($alisFiyatGecmisi) > 0 ? count($alisFiyatGecmisi) . ' fiyat kaydı' : 'Fiyat girmek için tıklayın' ?></div>
      </div>
      <i class="fa-solid fa-pen-to-square stat-card-arrow" aria-hidden="true"></i>
    </button>
    
    <button type="button" class="stat-card" style="background: #0369a1; color: #fff;" onclick="openFiyatModal('satis')" title="Satış fiyatını görüntüle / yeni fiyat ekle">
      <div class="stat-card-icon"><i class="fa-solid fa-tag"></i></div>
      <div class="stat-card-body">
        <div class="stat-card-title">Satış Fiyatı</div>
        <div class="stat-card-val">TL <?= $fmt($satisFiyati) ?></div>
        <div class="stat-card-hint"><?= count($satisFiyatGecmisi) > 0 ? count($satisFiyatGecmisi) . ' fiyat kaydı' : 'Fiyat girmek için tıklayın' ?></div>
      </div>
      <i class="fa-solid fa-pen-to-square stat-card-arrow" aria-hidden="true"></i>
    </button>
    
    <button type="button" class="stat-card" style="background: #047857; color: #fff;" onclick="openModal('depoStokModal')" title="Depo bazlı stok adetlerini görüntüle">
      <div class="stat-card-icon"><i class="fa-solid fa-gavel"></i></div>
      <div class="stat-card-body">
        <div class="stat-card-title">Toplam Stok</div>
        <div class="stat-card-val"><?= $fmtMiktar($mevcutStok) ?> <?= htmlspecialchars($birimAdi) ?></div>
        <div class="stat-card-hint"><?= $doluDepoSayisi > 0 ? $doluDepoSayisi . ' depoda stoklu' : 'Depo dağılımını gör' ?></div>
      </div>
      <i class="fa-solid fa-arrow-right stat-card-arrow" aria-hidden="true"></i>
    </button>
    
    <button type="button" class="stat-card" style="background: #b45309; color: #fff;" onclick="openModal('stokDegeriModal')" title="Stok değeri detaylarını görüntüle">
      <div class="stat-card-icon"><i class="fa-solid fa-eye"></i></div>
      <div class="stat-card-body">
        <div class="stat-card-title">Stok Değeri</div>
        <div class="stat-card-val">₺ <?= $fmt($maliyetStokDegeri) ?></div>
        <div class="stat-card-hint">Değer detayını gör</div>
      </div>
      <i class="fa-solid fa-chart-pie stat-card-arrow" aria-hidden="true"></i>
    </button>
  </div>

  <!-- Actions -->
  <div class="actions-row">
    <?php if (Rbac::currentUserCan('URUN_UPDATE')): ?>
      <a href="<?= BASE_URL ?>/urun/duzenle/<?= $urun['id'] ?>" class="btn-act btn-act-orange mob-icon-btn" title="Güncelle" aria-label="Güncelle"><i class="fa-solid fa-pen"></i> <span class="mob-btn-label">Güncelle</span></a>
      <button type="button" class="btn-act btn-act-green mob-icon-btn" onclick="openModal('stokModal')" title="Stoklara Giriş Yap" aria-label="Stoklara Giriş Yap"><i class="fa-solid fa-arrow-down"></i> <span class="mob-btn-label">Stoklara Giriş Yap</span></button>
    <?php endif; ?>

    <a href="<?= BASE_URL ?>/urun/stokEkstresi/<?= $urun['id'] ?>" class="btn-act btn-act-dark mob-icon-btn" title="Stok Ekstresi" aria-label="Stok Ekstresi"><i class="fa-solid fa-list"></i> <span class="mob-btn-label">Stok Ekstresi</span></a>

    <?php if (Rbac::currentUserCan('URUN_CREATE') || Rbac::currentUserCan('URUN_UPDATE') || Rbac::currentUserCan('URUN_DELETE')): ?>
    <div class="btn-dropdown-wrap">
      <button type="button" class="btn-act btn-act-red mob-icon-btn" id="btnDigerIslemler" title="Diğer İşlemler" aria-label="Diğer İşlemler"><i class="fa-solid fa-bars"></i> <span class="mob-btn-label">Diğer İşlemler</span> <i class="fa-solid fa-caret-down mob-btn-label" style="margin-left:4px;"></i></button>
      <div class="dropdown-menu-custom" id="digerIslemlerMenu">
        <?php if (Rbac::currentUserCan('URUN_CREATE')): ?>
          <a href="<?= BASE_URL ?>/urun/ekle?copy_id=<?= $urun['id'] ?>" class="dd-item"><i class="fa-regular fa-copy"></i> Bu üründen kopyala</a>
        <?php endif; ?>
        <?php if (Rbac::currentUserCan('URUN_UPDATE')): ?>
          <a href="<?= BASE_URL ?>/urun/varyantlar" class="dd-item"><i class="fa-solid fa-sliders"></i> Varyantlar</a>
        <?php endif; ?>
        <?php if (Rbac::currentUserCan('URUN_DELETE')): ?>
          <?php if ($silinemez): ?>
            <button type="button" class="dd-item dd-item-locked" onclick="openDetayDeleteModal('blocked')"
                    title="Hareket veya stok bulunduğu için silinemez">
              <i class="fa-solid fa-lock"></i> Ürünü sil (Kilitli)
            </button>
          <?php else: ?>
            <button type="button" class="dd-item dd-item-danger" onclick="openDetayDeleteModal('confirm')">
              <i class="fa-solid fa-trash"></i> Ürünü sil
            </button>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- Accordions -->
  <div class="accordion-panel" id="accSatislar">
    <div class="accordion-header" onclick="toggleAccordion('accSatislar')">
      <div>ÖNCEKİ SATIŞLAR</div>
      <div class="accordion-caret"><i class="fa-solid fa-chevron-down"></i></div>
    </div>
    <div class="accordion-body">
      <?php if (empty($satisGecmisi)): ?>
        <div class="empty-data">Bu ürüne ait önceki satış kaydı bulunmamaktadır.</div>
      <?php else: ?>
        <table class="hist-table">
          <thead>
            <tr>
              <th>Tarih</th>
              <th>Belge Tipi</th>
              <th>Fatura No</th>
              <th>Cari / Müşteri</th>
              <th>Miktar</th>
              <th>Birim Fiyat</th>
              <th>Toplam</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($satisGecmisi as $sg): ?>
              <tr>
                <td><?= htmlspecialchars($sg['fatura_tarihi']) ?></td>
                <td><?= htmlspecialchars($sg['belge_tipi']) ?></td>
                <td><?= htmlspecialchars($sg['fatura_no']) ?></td>
                <td><?= htmlspecialchars($sg['cari_unvan'] ?? 'Perakende Müşteri') ?></td>
                <td><?= number_format((float)$sg['miktar'], 2, ',', '.') ?></td>
                <td><?= $fmt($sg['birim_fiyat']) ?></td>
                <td><?= $fmt($sg['toplam']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>

  <div class="accordion-panel" id="accAlislar">
    <div class="accordion-header" onclick="toggleAccordion('accAlislar')">
      <div>ÖNCEKİ ALIŞLAR</div>
      <div class="accordion-caret"><i class="fa-solid fa-chevron-down"></i></div>
    </div>
    <div class="accordion-body">
      <?php if (empty($alisGecmisi)): ?>
        <div class="empty-data">Bu ürüne ait önceki alış kaydı bulunmamaktadır.</div>
      <?php else: ?>
        <table class="hist-table">
          <thead>
            <tr>
              <th>Tarih</th>
              <th>Belge Tipi</th>
              <th>Fatura No</th>
              <th>Tedarikçi</th>
              <th>Miktar</th>
              <th>Birim Fiyat</th>
              <th>Toplam</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($alisGecmisi as $ag): ?>
              <tr>
                <td><?= htmlspecialchars($ag['fatura_tarihi']) ?></td>
                <td><?= htmlspecialchars($ag['belge_tipi']) ?></td>
                <td><?= htmlspecialchars($ag['fatura_no']) ?></td>
                <td><?= htmlspecialchars($ag['cari_unvan']) ?></td>
                <td><?= number_format((float)$ag['miktar'], 2, ',', '.') ?></td>
                <td><?= $fmt($ag['birim_fiyat']) ?></td>
                <td><?= $fmt($ag['toplam']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>

  <div class="accordion-panel" id="accDepoStok">
    <div class="accordion-header" onclick="toggleAccordion('accDepoStok')">
      <div>DEPO BAZLI STOK DAĞILIMI <i class="fa-solid fa-warehouse" style="color:#3b82f6; margin-left:8px;"></i></div>
      <div class="accordion-caret"><i class="fa-solid fa-chevron-down"></i></div>
    </div>
    <div class="accordion-body">
      <?php if (empty($depoStoklari)): ?>
        <div class="empty-data">Bu ürün henüz hiçbir depoda stoklanmamış.</div>
      <?php else: ?>
        <table class="hist-table">
          <thead>
            <tr>
              <th>Depo Adı</th>
              <th>Mevcut Miktar</th>
              <th>Birim</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($depoStoklari as $ds): ?>
              <tr>
                <td style="font-weight:600; color:var(--text);"><?= htmlspecialchars($ds['depo_adi']) ?></td>
                <td style="font-weight:700; color:#3b82f6;"><?= number_format((float)$ds['miktar'], 2, ',', '.') ?></td>
                <td><?= htmlspecialchars($urun['birim']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>

  <div class="accordion-panel" id="accStok">
    <div class="accordion-header" onclick="toggleAccordion('accStok')">
      <div>MANUEL STOK HAREKETLERİ</div>
      <div class="accordion-caret"><i class="fa-solid fa-chevron-down"></i></div>
    </div>
    <div class="accordion-body">
      <?php if (empty($manuelHareketler)): ?>
        <div class="empty-data">Bu ürüne ait manuel stok hareketi bulunmamaktadır.</div>
      <?php else: ?>
        <table class="hist-table">
          <thead>
            <tr>
              <th>Tarih</th>
              <th>İşlem Tipi</th>
              <th>Depo</th>
              <th>Miktar</th>
              <th>Açıklama</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($manuelHareketler as $mh): ?>
              <tr>
                <td><?= htmlspecialchars($mh['olusturulma_tarihi']) ?></td>
                <td>
                   <span class="d-badge <?= $mh['islem_tipi'] === 'giris' ? 'bg-green' : 'bg-red' ?>">
                     <?= htmlspecialchars($mh['islem_tipi']) ?>
                   </span>
                </td>
                <td><i class="fa-solid fa-warehouse" style="font-size:11px; color:var(--muted); margin-right:4px;"></i> <?= htmlspecialchars($mh['depo_adi'] ?: 'Belirtilmemiş') ?></td>
                <td style="font-weight:700;"><?= number_format((float)$mh['miktar'], 2, ',', '.') ?></td>
                <td><?= htmlspecialchars($mh['aciklama']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>

</div>

<!-- Modal: Stok Giriş -->
<div class="modal-overlay" id="stokModal">
  <div class="modal-box">
    <div class="modal-header">
      Stok Girişi Yap
      <button type="button" class="modal-close" onclick="closeModal('stokModal')">&times;</button>
    </div>
    <form action="<?= BASE_URL ?>/urun/stokGiris/<?= $urun['id'] ?>" method="POST">
      <div class="modal-body">
        <?php $koliIciAdet = (float)($urun['koli_ici_adet'] ?? 0); ?>
        <?php if ($koliIciAdet > 0): ?>
        <div class="form-group">
          <label>Giriş Şekli</label>
          <div class="stok-giris-tipi">
            <label class="stok-giris-tipi-opt">
              <input type="radio" name="giris_tipi" value="adet" checked onchange="stokGirisTipiDegisti()"> Adet
            </label>
            <label class="stok-giris-tipi-opt">
              <input type="radio" name="giris_tipi" value="koli" onchange="stokGirisTipiDegisti()">
              Koli <span style="color:var(--muted);font-weight:400;">(1 koli = <?= rtrim(rtrim(number_format($koliIciAdet, 3, '.', ''), '0'), '.') ?> <?= htmlspecialchars($urun['birim']) ?>)</span>
            </label>
          </div>
        </div>
        <?php endif; ?>
        <div class="form-group">
          <label id="stokMiktarLabel">Miktar (<?= htmlspecialchars($urun['birim']) ?>)</label>
          <input type="number" name="miktar" id="stokMiktarInput" class="form-control" step="0.01" min="0.01" required placeholder="0.00" <?= $koliIciAdet > 0 ? 'oninput="stokGirisHesapla()"' : '' ?>>
          <?php if ($koliIciAdet > 0): ?>
            <div id="stokAdetOnizleme" style="font-size:12px;color:var(--muted);margin-top:5px;display:none;"></div>
          <?php endif; ?>
        </div>
        <div class="form-group">
          <label>Giriş Yapılacak Depo</label>
          <select name="depo_id" class="form-control" required>
            <?php foreach ($depolar as $d): ?>
              <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['ad']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Açıklama</label>
          <textarea name="aciklama" class="form-control" rows="3" placeholder="Giriş sebebi vb..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-modal btn-cancel" onclick="closeModal('stokModal')">İptal</button>
        <button type="submit" class="btn-modal btn-save">Kaydet</button>
      </div>
    </form>
  </div>
</div>

<?php if (Rbac::currentUserCan('URUN_DELETE')): ?>
<!-- Modal: Silme İki Adımlı Onay -->
<div class="modal-overlay" id="detayDeleteConfirmModal" role="dialog" aria-modal="true" aria-labelledby="detayDelConfirmTitle">
  <div class="modal-box">
    <div class="modal-header">
      <span id="detayDelConfirmTitle"><i class="fa-solid fa-triangle-exclamation" style="color:var(--danger);margin-right:8px;"></i>Ürünü Silmeyi Onayla</span>
      <button type="button" class="modal-close" onclick="closeModal('detayDeleteConfirmModal')" aria-label="Kapat">&times;</button>
    </div>
    <div class="modal-body">
      <div class="detay-del-box"><?= htmlspecialchars(mb_strtoupper((string)($urun['ad'] ?? ''), 'UTF-8')) ?></div>
      <div class="detay-del-warn danger">
        Bu kayıtta hareket veya stok bulunmamaktadır. Silme işlemi sonrasında bu ürün/hizmet listeden kaldırılır. Devam etmek için aşağıdaki onay kutusunu işaretleyin.
      </div>
      <label class="detay-del-check" for="detayDeleteConfirmCheck">
        <input type="checkbox" id="detayDeleteConfirmCheck">
        <span>Bu ürün/hizmeti silmek istediğimi onaylıyorum.</span>
      </label>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn-modal btn-cancel" onclick="closeModal('detayDeleteConfirmModal')">Vazgeç</button>
      <button type="button" class="btn-modal btn-del-confirm" id="detayDeleteConfirmSubmit" disabled>
        <i class="fa-solid fa-trash-can"></i> Evet, Sil
      </button>
    </div>
  </div>
</div>

<!-- Modal: Silme Engellendi -->
<div class="modal-overlay" id="detayDeleteBlockedModal" role="dialog" aria-modal="true" aria-labelledby="detayDelBlockedTitle">
  <div class="modal-box">
    <div class="modal-header">
      <span id="detayDelBlockedTitle"><i class="fa-solid fa-lock" style="color:#f59e0b;margin-right:8px;"></i>Silme Engellendi</span>
      <button type="button" class="modal-close" onclick="closeModal('detayDeleteBlockedModal')" aria-label="Kapat">&times;</button>
    </div>
    <div class="modal-body">
      <div class="detay-del-box"><?= htmlspecialchars(mb_strtoupper((string)($urun['ad'] ?? ''), 'UTF-8')) ?></div>
      <div class="detay-del-warn blocked">
        Bu ürün/hizmete ait stok veya geçmiş işlem hareketi bulunduğu için muhasebe bütünlüğünü korumak adına silinemez.
        <?php if ($silEngelSebebi !== ''): ?>
          <div style="margin-top:6px;font-weight:700;">Tespit edilen kayıtlar: <?= htmlspecialchars($silEngelSebebi) ?></div>
        <?php endif; ?>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn-modal btn-save" onclick="closeModal('detayDeleteBlockedModal')">Anladım</button>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Modal: Alış / Satış Fiyatı & Değişiklik Geçmişi -->
<div class="modal-overlay" id="fiyatModal" role="dialog" aria-modal="true" aria-labelledby="fiyatModalTitle">
  <div class="modal-box modal-wide">
    <div class="modal-header">
      <span id="fiyatModalTitle"><i class="fa-solid fa-tag" style="margin-right:8px;"></i>Fiyat Yönetimi</span>
      <button type="button" class="modal-close" onclick="closeModal('fiyatModal')" aria-label="Kapat">&times;</button>
    </div>
    <div class="modal-body">
      <div class="km-current-box">
        <div>
          <div class="km-current-label" id="fiyatCurrentLabel">Güncel Fiyat</div>
          <div class="km-current-val" id="fiyatCurrentVal">TL 0,00</div>
        </div>
        <div style="text-align:right;font-size:12px;color:var(--muted);">
          <div><?= htmlspecialchars(mb_strtoupper((string)($urun['ad'] ?? ''), 'UTF-8')) ?></div>
          <div>KDV %<?= number_format((float)($urun['kdv_orani'] ?? 0), 2, ',', '.') ?></div>
        </div>
      </div>

      <?php if ($guncelleyebilir): ?>
      <form action="<?= BASE_URL ?>/urun/fiyatGuncelle/<?= (int)$urun['id'] ?>" method="POST" id="fiyatGuncelleForm">
        <?= class_exists('Csrf') ? Csrf::fieldHtml() : '' ?>
        <input type="hidden" name="fiyat_tipi" id="fiyatTipiInput" value="satis">

        <div class="km-grid-2">
          <div class="form-group">
            <label for="yeniFiyatInput" id="yeniFiyatLabel">Yeni Fiyat (TL)</label>
            <input type="number" name="yeni_fiyat" id="yeniFiyatInput" class="form-control" step="0.01" min="0" required placeholder="0,00">
          </div>
          <div class="form-group">
            <label for="gecerlilikTarihiInput">Geçerlilik Başlangıç Tarihi</label>
            <input type="date" name="gecerlilik_tarihi" id="gecerlilikTarihiInput" class="form-control" value="<?= htmlspecialchars($bugunIso) ?>" required>
          </div>
        </div>

        <div class="form-group" style="margin-bottom:10px;">
          <label for="fiyatAciklamaInput">Açıklama (Opsiyonel)</label>
          <input type="text" name="aciklama" id="fiyatAciklamaInput" class="form-control" maxlength="255" placeholder="Ör. Yeni sezon listesi, kur güncellemesi...">
          <div class="km-hint">Bugün veya geçmiş bir tarih seçerseniz fiyat hemen güncellenir; ileri bir tarih seçerseniz o tarihten itibaren otomatik geçerli olur.</div>
        </div>

        <div style="display:flex;justify-content:flex-end;margin-bottom:6px;">
          <button type="submit" class="btn-modal btn-save" id="fiyatKaydetBtn">
            <i class="fa-solid fa-floppy-disk"></i> Yeni Fiyatı Kaydet
          </button>
        </div>
      </form>
      <?php endif; ?>

      <!-- Alış Fiyatı Geçmişi -->
      <div id="fiyatGecmisAlisWrap" style="display:none;">
        <div class="km-section-title">
          <span><i class="fa-solid fa-clock-rotate-left" style="margin-right:6px;"></i>Alış Fiyatı Değişiklikleri</span>
          <span style="font-weight:600;color:var(--muted);"><?= count($alisFiyatGecmisi) ?> kayıt</span>
        </div>
        <?php if (empty($alisFiyatGecmisi)): ?>
          <div class="km-empty">
            <?php if ($alisFiyati > 0): ?>
              Güncel alış fiyatı <strong>TL <?= $fmt($alisFiyati) ?></strong>. Yukarıdan yeni tarih ve fiyat eklediğinizde değişiklik geçmişi burada listelenir.
            <?php else: ?>
              Henüz alış fiyatı girilmemiş. Yukarıdan alış fiyatını ve başlangıç tarihini girip kaydedebilirsiniz.
            <?php endif; ?>
          </div>
        <?php else: ?>
          <?php
          $aktifAlisId = null;
          foreach ($alisFiyatGecmisi as $fg) {
              if (($fg['gecerlilik_tarihi'] ?? '') <= $bugunIso) {
                  $aktifAlisId = (int)$fg['id'];
                  break;
              }
          }
          ?>
          <div class="km-table-wrap">
            <table class="km-table">
              <thead>
                <tr>
                  <th>Başlangıç</th>
                  <th class="num">Eski Fiyat</th>
                  <th class="num">Yeni Fiyat</th>
                  <th>Durum</th>
                  <th>Açıklama</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($alisFiyatGecmisi as $fg):
                  $eski = $fg['eski_fiyat'] !== null ? (float)$fg['eski_fiyat'] : null;
                  $yeni = (float)($fg['yeni_fiyat'] ?? 0);
                  $tarih = (string)($fg['gecerlilik_tarihi'] ?? '');
                  $isPlan = $tarih > $bugunIso;
                  $isAktif = !$isPlan && $aktifAlisId !== null && (int)$fg['id'] === $aktifAlisId;
                  $degisimYuzde = ($eski !== null && $eski > 0) ? (($yeni - $eski) / $eski) * 100 : null;
                ?>
                  <tr>
                    <td>
                      <div style="font-weight:700;"><?= htmlspecialchars($fmtTarihTr($tarih)) ?></div>
                      <?php if (!empty($fg['olusturan_ad'])): ?>
                        <div style="font-size:11px;color:var(--muted);"><?= htmlspecialchars((string)$fg['olusturan_ad']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td class="num" style="color:var(--muted);"><?= $eski !== null ? ('TL ' . $fmt($eski)) : '—' ?></td>
                    <td class="num">
                      TL <?= $fmt($yeni) ?>
                      <?php if ($degisimYuzde !== null && abs($degisimYuzde) >= 0.05): ?>
                        <div>
                          <span class="km-badge <?= $degisimYuzde > 0 ? 'km-badge-up' : 'km-badge-down' ?>">
                            <?= $degisimYuzde > 0 ? '+' : '' ?><?= number_format($degisimYuzde, 1, ',', '.') ?>%
                          </span>
                        </div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if ($isPlan): ?>
                        <span class="km-badge km-badge-plan">Planlandı</span>
                      <?php elseif ($isAktif): ?>
                        <span class="km-badge km-badge-active">Aktif</span>
                      <?php else: ?>
                        <span class="km-badge km-badge-past">Geçmiş</span>
                      <?php endif; ?>
                    </td>
                    <td style="color:var(--text2);"><?= htmlspecialchars((string)($fg['aciklama'] ?: '—')) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <!-- Satış Fiyatı Geçmişi -->
      <div id="fiyatGecmisSatisWrap" style="display:none;">
        <div class="km-section-title">
          <span><i class="fa-solid fa-clock-rotate-left" style="margin-right:6px;"></i>Satış Fiyatı Değişiklikleri</span>
          <span style="font-weight:600;color:var(--muted);"><?= count($satisFiyatGecmisi) ?> kayıt</span>
        </div>
        <?php if (empty($satisFiyatGecmisi)): ?>
          <div class="km-empty">
            <?php if ($satisFiyati > 0): ?>
              Güncel satış fiyatı <strong>TL <?= $fmt($satisFiyati) ?></strong>. Yukarıdan yeni tarih ve fiyat eklediğinizde değişiklik geçmişi burada listelenir.
            <?php else: ?>
              Henüz satış fiyatı girilmemiş. Yukarıdan satış fiyatını ve başlangıç tarihini girip kaydedebilirsiniz.
            <?php endif; ?>
          </div>
        <?php else: ?>
          <?php
          $aktifSatisId = null;
          foreach ($satisFiyatGecmisi as $fg) {
              if (($fg['gecerlilik_tarihi'] ?? '') <= $bugunIso) {
                  $aktifSatisId = (int)$fg['id'];
                  break;
              }
          }
          ?>
          <div class="km-table-wrap">
            <table class="km-table">
              <thead>
                <tr>
                  <th>Başlangıç</th>
                  <th class="num">Eski Fiyat</th>
                  <th class="num">Yeni Fiyat</th>
                  <th>Durum</th>
                  <th>Açıklama</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($satisFiyatGecmisi as $fg):
                  $eski = $fg['eski_fiyat'] !== null ? (float)$fg['eski_fiyat'] : null;
                  $yeni = (float)($fg['yeni_fiyat'] ?? 0);
                  $tarih = (string)($fg['gecerlilik_tarihi'] ?? '');
                  $isPlan = $tarih > $bugunIso;
                  $isAktif = !$isPlan && $aktifSatisId !== null && (int)$fg['id'] === $aktifSatisId;
                  $degisimYuzde = ($eski !== null && $eski > 0) ? (($yeni - $eski) / $eski) * 100 : null;
                ?>
                  <tr>
                    <td>
                      <div style="font-weight:700;"><?= htmlspecialchars($fmtTarihTr($tarih)) ?></div>
                      <?php if (!empty($fg['olusturan_ad'])): ?>
                        <div style="font-size:11px;color:var(--muted);"><?= htmlspecialchars((string)$fg['olusturan_ad']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td class="num" style="color:var(--muted);"><?= $eski !== null ? ('TL ' . $fmt($eski)) : '—' ?></td>
                    <td class="num">
                      TL <?= $fmt($yeni) ?>
                      <?php if ($degisimYuzde !== null && abs($degisimYuzde) >= 0.05): ?>
                        <div>
                          <span class="km-badge <?= $degisimYuzde > 0 ? 'km-badge-up' : 'km-badge-down' ?>">
                            <?= $degisimYuzde > 0 ? '+' : '' ?><?= number_format($degisimYuzde, 1, ',', '.') ?>%
                          </span>
                        </div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if ($isPlan): ?>
                        <span class="km-badge km-badge-plan">Planlandı</span>
                      <?php elseif ($isAktif): ?>
                        <span class="km-badge km-badge-active">Aktif</span>
                      <?php else: ?>
                        <span class="km-badge km-badge-past">Geçmiş</span>
                      <?php endif; ?>
                    </td>
                    <td style="color:var(--text2);"><?= htmlspecialchars((string)($fg['aciklama'] ?: '—')) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn-modal btn-cancel" onclick="closeModal('fiyatModal')">Kapat</button>
    </div>
  </div>
</div>

<!-- Modal: Toplam Stok — Depo Dağılımı -->
<div class="modal-overlay" id="depoStokModal" role="dialog" aria-modal="true" aria-labelledby="depoStokModalTitle">
  <div class="modal-box modal-wide">
    <div class="modal-header">
      <span id="depoStokModalTitle"><i class="fa-solid fa-warehouse" style="color:#10b981;margin-right:8px;"></i>Depo Bazlı Stok Dağılımı</span>
      <button type="button" class="modal-close" onclick="closeModal('depoStokModal')" aria-label="Kapat">&times;</button>
    </div>
    <div class="modal-body">
      <div class="km-kpi-grid">
        <div class="km-kpi">
          <div class="km-kpi-lbl">Toplam Stok</div>
          <div class="km-kpi-val"><?= $fmtMiktar($mevcutStok) ?> <?= htmlspecialchars($birimAdi) ?></div>
          <div class="km-kpi-sub"><?= htmlspecialchars(mb_strtoupper((string)($urun['ad'] ?? ''), 'UTF-8')) ?></div>
        </div>
        <div class="km-kpi">
          <div class="km-kpi-lbl">Stok Bulunan Depo</div>
          <div class="km-kpi-val"><?= $doluDepoSayisi ?> Depo</div>
          <div class="km-kpi-sub">Toplam <?= count($depoStoklari) ?> depo kaydı</div>
        </div>
      </div>

      <?php if (empty($depoStoklari) && abs($mevcutStok) < 0.0001): ?>
        <div class="km-empty">Bu ürün henüz hiçbir depoda stoklanmamış.</div>
      <?php else: ?>
        <div class="km-table-wrap">
          <table class="km-table">
            <thead>
              <tr>
                <th>Depo Adı</th>
                <th class="num">Stok Adedi</th>
                <th style="width:120px;">Pay</th>
              </tr>
            </thead>
            <tbody>
              <?php
              $payTabani = max(0.0001, abs($mevcutStok));
              foreach ($depoStoklari as $ds):
                $dMiktar = (float)($ds['miktar'] ?? 0);
                $oran = $mevcutStok > 0 && $dMiktar > 0 ? min(100, round(($dMiktar / $payTabani) * 100, 1)) : 0;
              ?>
                <tr>
                  <td style="font-weight:700;">
                    <i class="fa-solid fa-warehouse" style="color:var(--info);margin-right:7px;"></i>
                    <?= htmlspecialchars((string)$ds['depo_adi']) ?>
                  </td>
                  <td class="num"><?= $fmtMiktar($dMiktar) ?> <?= htmlspecialchars($birimAdi) ?></td>
                  <td>
                    <div style="font-size:11.5px;color:var(--muted);font-weight:700;">%<?= number_format($oran, 1, ',', '.') ?></div>
                    <div class="km-bar-track"><div class="km-bar-fill" style="width:<?= $oran ?>%;"></div></div>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (abs($dagitilmamisStok) > 0.0001):
                $oranD = $mevcutStok > 0 && $dagitilmamisStok > 0 ? min(100, round(($dagitilmamisStok / $payTabani) * 100, 1)) : 0;
              ?>
                <tr>
                  <td style="font-weight:600;color:var(--muted);">
                    <i class="fa-solid fa-box" style="margin-right:7px;"></i>
                    Depo Belirtilmemiş / Genel Stok
                  </td>
                  <td class="num"><?= $fmtMiktar($dagitilmamisStok) ?> <?= htmlspecialchars($birimAdi) ?></td>
                  <td>
                    <div style="font-size:11.5px;color:var(--muted);font-weight:700;">%<?= number_format($oranD, 1, ',', '.') ?></div>
                    <div class="km-bar-track"><div class="km-bar-fill" style="width:<?= $oranD ?>%;background:#64748b;"></div></div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
    <div class="modal-footer">
      <a href="<?= BASE_URL ?>/urun/stokEkstresi/<?= (int)$urun['id'] ?>" class="btn-modal btn-info-solid">
        <i class="fa-solid fa-list"></i> Stok Ekstresi
      </a>
      <?php if ($guncelleyebilir): ?>
        <button type="button" class="btn-modal btn-save" onclick="closeModal('depoStokModal'); openModal('stokModal');">
          <i class="fa-solid fa-arrow-down"></i> Stok Girişi Yap
        </button>
      <?php endif; ?>
      <button type="button" class="btn-modal btn-cancel" onclick="closeModal('depoStokModal')">Kapat</button>
    </div>
  </div>
</div>

<!-- Modal: Stok Değeri Detayı -->
<div class="modal-overlay" id="stokDegeriModal" role="dialog" aria-modal="true" aria-labelledby="stokDegeriModalTitle">
  <div class="modal-box modal-wide">
    <div class="modal-header">
      <span id="stokDegeriModalTitle"><i class="fa-solid fa-chart-pie" style="color:#f59e0b;margin-right:8px;"></i>Stok Değeri Özeti</span>
      <button type="button" class="modal-close" onclick="closeModal('stokDegeriModal')" aria-label="Kapat">&times;</button>
    </div>
    <div class="modal-body">
      <div class="km-kpi-grid">
        <div class="km-kpi">
          <div class="km-kpi-lbl">Maliyet Bazlı Stok Değeri</div>
          <div class="km-kpi-val">₺ <?= $fmt($maliyetStokDegeri) ?></div>
          <div class="km-kpi-sub"><?= $fmtMiktar($mevcutStok) ?> <?= htmlspecialchars($birimAdi) ?> × TL <?= $fmt($alisFiyati) ?></div>
        </div>
        <div class="km-kpi">
          <div class="km-kpi-lbl">Satış Fiyatı Bazlı Değer</div>
          <div class="km-kpi-val">₺ <?= $fmt($satisStokDegeri) ?></div>
          <div class="km-kpi-sub"><?= $fmtMiktar($mevcutStok) ?> <?= htmlspecialchars($birimAdi) ?> × TL <?= $fmt($satisFiyati) ?></div>
        </div>
      </div>

      <?php if ($alisFiyati > 0 && $satisFiyati > 0):
        $marjYuzde = (($satisFiyati - $alisFiyati) / $alisFiyati) * 100;
      ?>
        <div class="km-current-box" style="margin-bottom:14px;">
          <div>
            <div class="km-current-label">Tahmini Brüt Kâr (Mevcut Stok)</div>
            <div class="km-current-val" style="font-size:19px;color:<?= $tahminiKar >= 0 ? 'var(--success)' : 'var(--danger)' ?>;">
              ₺ <?= $fmt($tahminiKar) ?>
            </div>
          </div>
          <div style="text-align:right;">
            <span class="km-badge <?= $marjYuzde >= 0 ? 'km-badge-active' : 'km-badge-up' ?>">
              <?= $marjYuzde >= 0 ? '+' : '' ?><?= number_format($marjYuzde, 1, ',', '.') ?>% kâr marjı
            </span>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($alisFiyati <= 0 && abs($mevcutStok) > 0.0001): ?>
        <div class="km-tip">
          <span><i class="fa-solid fa-circle-info" style="margin-right:6px;"></i>Alış fiyatı henüz girilmediği için maliyet bazlı stok değeri <strong>₺ 0,00</strong> görünüyor.</span>
          <?php if ($guncelleyebilir): ?>
            <button type="button" class="btn-modal btn-save" style="padding:6px 12px;font-size:12px;" onclick="closeModal('stokDegeriModal'); openFiyatModal('alis');">
              <i class="fa-solid fa-pen"></i> Alış Fiyatı Gir
            </button>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($depoStoklari)): ?>
        <div class="km-section-title">
          <span><i class="fa-solid fa-warehouse" style="margin-right:6px;"></i>Depo Bazlı Stok Değerleri</span>
        </div>
        <div class="km-table-wrap">
          <table class="km-table">
            <thead>
              <tr>
                <th>Depo Adı</th>
                <th class="num">Miktar</th>
                <th class="num">Alış Değeri</th>
                <th class="num">Satış Değeri</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($depoStoklari as $ds):
                $dm = (float)($ds['miktar'] ?? 0);
              ?>
                <tr>
                  <td style="font-weight:700;"><?= htmlspecialchars((string)$ds['depo_adi']) ?></td>
                  <td class="num"><?= $fmtMiktar($dm) ?> <?= htmlspecialchars($birimAdi) ?></td>
                  <td class="num">₺ <?= $fmt($dm * $alisFiyati) ?></td>
                  <td class="num">₺ <?= $fmt($dm * $satisFiyati) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn-modal btn-cancel" onclick="closeModal('stokDegeriModal')">Kapat</button>
    </div>
  </div>
</div>

<script>
function toggleAccordion(id) {
  const panel = document.getElementById(id);
  const body = panel.querySelector('.accordion-body');
  
  if (panel.classList.contains('open')) {
    panel.classList.remove('open');
    body.classList.remove('open');
  } else {
    panel.classList.add('open');
    body.classList.add('open');
  }
}

function openModal(id) {
  var el = document.getElementById(id);
  if (el) el.classList.add('open');
}

function closeModal(id) {
  var el = document.getElementById(id);
  if (el) el.classList.remove('open');
}

var URUN_FIYAT_META = {
  alis: {
    title: 'Alış Fiyatı & Değişiklik Geçmişi',
    currentLabel: 'Güncel Alış Fiyatı',
    currentText: 'TL <?= $fmt($alisFiyati) ?>',
    currentRaw: <?= json_encode($alisFiyati > 0 ? number_format($alisFiyati, 2, '.', '') : '') ?>,
    inputLabel: 'Yeni Alış Fiyatı (TL)',
    iconColor: '#f17b71'
  },
  satis: {
    title: 'Satış Fiyatı & Değişiklik Geçmişi',
    currentLabel: 'Güncel Satış Fiyatı',
    currentText: 'TL <?= $fmt($satisFiyati) ?>',
    currentRaw: <?= json_encode($satisFiyati > 0 ? number_format($satisFiyati, 2, '.', '') : '') ?>,
    inputLabel: 'Yeni Satış Fiyatı (TL)',
    iconColor: '#5bc0de'
  }
};

function openFiyatModal(tip) {
  var cfg = URUN_FIYAT_META[tip] || URUN_FIYAT_META.satis;
  var titleEl = document.getElementById('fiyatModalTitle');
  if (titleEl) {
    titleEl.innerHTML = '';
    var ico = document.createElement('i');
    ico.className = tip === 'alis' ? 'fa-solid fa-money-bill-1' : 'fa-solid fa-tag';
    ico.style.color = cfg.iconColor;
    ico.style.marginRight = '8px';
    titleEl.appendChild(ico);
    titleEl.appendChild(document.createTextNode(cfg.title));
  }
  var curLabel = document.getElementById('fiyatCurrentLabel');
  var curVal   = document.getElementById('fiyatCurrentVal');
  var tipInp   = document.getElementById('fiyatTipiInput');
  var inpLabel = document.getElementById('yeniFiyatLabel');
  var fiyatInp = document.getElementById('yeniFiyatInput');
  var tarihInp = document.getElementById('gecerlilikTarihiInput');
  var acikInp  = document.getElementById('fiyatAciklamaInput');

  if (curLabel) curLabel.textContent = cfg.currentLabel;
  if (curVal) curVal.textContent = cfg.currentText;
  if (tipInp) tipInp.value = tip === 'alis' ? 'alis' : 'satis';
  if (inpLabel) inpLabel.textContent = cfg.inputLabel;
  if (fiyatInp) fiyatInp.value = cfg.currentRaw;
  if (tarihInp) tarihInp.value = <?= json_encode($bugunIso) ?>;
  if (acikInp) acikInp.value = '';

  var alisWrap  = document.getElementById('fiyatGecmisAlisWrap');
  var satisWrap = document.getElementById('fiyatGecmisSatisWrap');
  if (alisWrap) alisWrap.style.display = tip === 'alis' ? 'block' : 'none';
  if (satisWrap) satisWrap.style.display = tip === 'satis' ? 'block' : 'none';

  openModal('fiyatModal');
  if (fiyatInp) {
    setTimeout(function () { fiyatInp.focus(); fiyatInp.select(); }, 50);
  }
}

function openDetayDeleteModal(mode) {
  var menu = document.getElementById('digerIslemlerMenu');
  if (menu) menu.classList.remove('open');
  if (mode === 'blocked') {
    openModal('detayDeleteBlockedModal');
    return;
  }
  var chk = document.getElementById('detayDeleteConfirmCheck');
  var btn = document.getElementById('detayDeleteConfirmSubmit');
  if (chk) chk.checked = false;
  if (btn) btn.disabled = true;
  openModal('detayDeleteConfirmModal');
}

var STOK_KOLI_ICI_ADET = <?= json_encode((float)($urun['koli_ici_adet'] ?? 0)) ?>;
var STOK_URUN_BIRIM = <?= json_encode($urun['birim'] ?? 'Adet') ?>;

function stokGirisTipiDegisti() {
  var secili = document.querySelector('input[name="giris_tipi"]:checked');
  var tip = secili ? secili.value : 'adet';
  var label = document.getElementById('stokMiktarLabel');
  var input = document.getElementById('stokMiktarInput');
  if (!label || !input) return;
  label.textContent = tip === 'koli' ? 'Koli Sayısı' : ('Miktar (' + STOK_URUN_BIRIM + ')');
  stokGirisHesapla();
}

function stokGirisHesapla() {
  var onizleme = document.getElementById('stokAdetOnizleme');
  if (!onizleme) return;
  var secili = document.querySelector('input[name="giris_tipi"]:checked');
  var tip = secili ? secili.value : 'adet';
  if (tip === 'koli') {
    var koliSayisi = parseFloat(document.getElementById('stokMiktarInput').value) || 0;
    var adet = koliSayisi * STOK_KOLI_ICI_ADET;
    onizleme.textContent = '= ' + adet.toLocaleString('tr-TR', {maximumFractionDigits: 3}) + ' ' + STOK_URUN_BIRIM;
    onizleme.style.display = 'block';
  } else {
    onizleme.style.display = 'none';
  }
}

/* "Diğer İşlemler" açılır menüsü ve tüm modalların dışarı tıklama / ESC kapanışı */
(function () {
  const btn  = document.getElementById('btnDigerIslemler');
  const menu = document.getElementById('digerIslemlerMenu');
  if (btn && menu) {
    btn.addEventListener('click', (e) => {
      e.stopPropagation();
      menu.classList.toggle('open');
    });
    document.addEventListener('click', () => menu.classList.remove('open'));
  }

  var chk = document.getElementById('detayDeleteConfirmCheck');
  var submitBtn = document.getElementById('detayDeleteConfirmSubmit');
  if (chk && submitBtn) {
    chk.addEventListener('change', function () {
      submitBtn.disabled = !chk.checked;
    });
    submitBtn.addEventListener('click', function () {
      if (!chk.checked) return;
      closeModal('detayDeleteConfirmModal');
      if (typeof window.nymPost === 'function') {
        window.nymPost('<?= BASE_URL ?>/urun/sil/<?= (int)$urun['id'] ?>');
      }
    });
  }

  var tumModallar = [
    'stokModal',
    'fiyatModal',
    'depoStokModal',
    'stokDegeriModal',
    'detayDeleteConfirmModal',
    'detayDeleteBlockedModal'
  ];

  tumModallar.forEach(function (mid) {
    var ov = document.getElementById(mid);
    if (ov) {
      ov.addEventListener('click', function (e) {
        if (e.target === ov) closeModal(mid);
      });
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      if (menu) menu.classList.remove('open');
      tumModallar.forEach(closeModal);
    }
  });
})();
</script>
