<?php
/**
 * View: satislar/ekle.php
 * Beklenen değişkenler:
 *   $faturaNo  string — önerilen fatura no
 *   $bugun     string — bugünün tarihi (dd.mm.yyyy)
 *   $hatalar   array
 *   $eski      array
 *   $belgeTipi string — 'satis' (varsayılan) | 'irsaliye' | 'numune'
 *                       Her belge tipinin kendi giriş ekranı vardır; bu view
 *                       tipe göre başlık/butonlar/alanları uyarlar.
 */
$belgeTipi = in_array($belgeTipi ?? 'satis', ['irsaliye', 'numune'], true) ? $belgeTipi : 'satis';
$tipMeta = [
    // İrsaliyeler ve Numuneler Satışlar'dan bağımsız kendi sidebar sayfalarıdır.
    'satis'    => ['etiket' => 'Yeni Fatura',  'no' => 'Fatura No',   'bos' => 'PERAKENDE', 'liste' => BASE_URL . '/satis',    'sayfa' => 'Satışlar',    'ikon' => 'fa-cart-shopping'],
    'irsaliye' => ['etiket' => 'Yeni İrsaliye', 'no' => 'İrsaliye No', 'bos' => 'İRSALİYE',  'liste' => BASE_URL . '/irsaliye', 'sayfa' => 'İrsaliyeler', 'ikon' => 'fa-truck-ramp-box'],
    'numune'   => ['etiket' => 'Yeni Numune Fişi', 'no' => 'Numune No', 'bos' => 'NUMUNE',   'liste' => BASE_URL . '/numune',   'sayfa' => 'Numuneler',   'ikon' => 'fa-flask'],
][$belgeTipi];
$irsaliyeEkrani = $belgeTipi === 'irsaliye';
$numuneEkrani   = $belgeTipi === 'numune';
$faturaEkrani   = $belgeTipi === 'satis';
$val = fn(string $k, string $def='') => htmlspecialchars($eski[$k] ?? $def, ENT_QUOTES);
$err = function(string $k) use ($hatalar): string {
    if (empty($hatalar[$k])) return '';
    return '<span style="color:#ef4444;font-size:11.5px;margin-top:3px;display:block;">'
         . htmlspecialchars($hatalar[$k]) . '</span>';
};
?>
<style>
  /* ── Action Buttons ── */
  .top-action-row { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px; }
  .top-btn { display:inline-flex; align-items:center; gap:6px; padding:8px 16px; border:none; border-radius:5px; font-size:13px; font-weight:600; color:#fff; cursor:pointer; text-decoration:none; transition:filter .15s,transform .1s; box-shadow:0 2px 4px rgba(0,0,0,.15); }
  .top-btn:hover { filter:brightness(1.1); transform:translateY(-1px); color:#fff; }
  .btn-kaydet   { background:#c81e1e; color:#fff; }
  .btn-taslak   { background:#15803d; color:#fff; }
  .btn-geridon  { background:#b45309; color:#fff; }

  /* ── Panels ── */
  .panels-container { display:flex; gap:20px; align-items:flex-start; }
  .panel { background:var(--card-bg); border-radius:6px; box-shadow:0 4px 15px rgba(0,0,0,.08); overflow:hidden; flex:1; }
  .panel-left  { max-width:420px; }
  .p-header { padding:13px 18px; font-size:13.5px; font-weight:700; color:#fff; text-transform:uppercase; }
  .p-header-blue  { background:#2f73b6; }
  .p-header-green { background:#5dbf68; }
  .p-body { padding:20px 18px; display:flex; flex-direction:column; gap:12px; }

  /* Form groups */
  .fg { display:flex; align-items:flex-start; gap:14px; }
  .fg label { width:90px; text-align:right; font-size:12.5px; font-weight:600; color:var(--text2); padding-top:8px; flex-shrink:0; }
  .fg-inp-wrap { flex:1; display:flex; gap:8px; align-items:center; }
  .fi { flex:1; padding:7px 10px; border:1px solid var(--border2); border-radius:3px; font-size:13px; background:#fff; color:#1a1a2e; outline:none; box-shadow:inset 0 1px 3px rgba(0,0,0,.04); transition:border-color .2s; width:100%; }
  .fi:focus { border-color:#2f73b6; }
  textarea.fi { resize:vertical; min-height:70px; }
  .is-err .fi { border-color:#ef4444; }
  select.fi option { background:#fff; color:#1a1a2e; }

  /* Müşteri seçimi */
  .musteri-secim-wrap { flex:1; position:relative; }
  .musteri-input { width:100%; }
  .musteri-ac-btn { padding:7px 12px; border:1px solid #2f73b6; border-radius:3px; background:#2f73b6; color:#fff; font-size:12px; font-weight:600; cursor:pointer; white-space:nowrap; flex-shrink:0; }
  .musteri-ac-btn:hover { background:#245d9a; }
  .ms-dropdown { position:absolute; top:100%; left:0; right:0; background:var(--ink); border:1.5px solid var(--border2); border-top:none; border-radius:0 0 6px 6px; box-shadow:0 6px 16px rgba(0,0,0,.12); z-index:200; max-height:200px; overflow-y:auto; display:none; }
  .ms-dropdown.open { display:block; }
  .ms-item { padding:8px 12px; font-size:13px; color:var(--text2); cursor:pointer; border-bottom:1px solid var(--border); }
  .ms-item:hover { background:rgba(46,204,113,.10); }
  .ms-item:last-child { border-bottom:none; }
  .ms-hint { padding:8px 12px; font-size:12.5px; color:var(--muted); font-style:italic; }

  /* ── Ürün paneli ── */
  .urun-search-wrap { margin-bottom:12px; position:relative; }
  .urun-input { width:100%; padding:8px 12px; border:1px solid var(--border2); border-radius:3px; font-size:13px; color:var(--text); outline:none; }
  .urun-input:focus { border-color:#5dbf68; }
  .urun-dropdown { position:absolute; top:100%; left:0; right:0; background:var(--ink); border:1.5px solid var(--border2); border-top:none; border-radius:0 0 6px 6px; box-shadow:0 6px 16px rgba(0,0,0,.12); z-index:200; max-height:200px; overflow-y:auto; display:none; }
  .urun-dropdown.open { display:block; }
  .urun-item { padding:8px 12px; font-size:13px; color:var(--text2); cursor:pointer; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; }
  .urun-item:hover { background:rgba(46,204,113,.10); }
  .urun-item-price { font-size:12px; color:var(--muted); }

  /* Kalemler tablosu */
  .kalemler-tablo { width:100%; border-collapse:collapse; font-size:13px; }
  .kalemler-tablo thead tr { background:var(--surface-2); }
  .kalemler-tablo thead th { padding:7px 8px; font-size:11.5px; font-weight:700; color:var(--muted); text-align:left; border-bottom:2px solid var(--border); }
  .kalemler-tablo tbody tr { border-bottom:1px solid var(--border); }
  .kalemler-tablo tbody tr:last-child { border-bottom:none; }
  .kalemler-tablo tbody td { padding:6px 5px; vertical-align:top; }
  .kalem-input { width:100%; padding:5px 7px; border:1px solid var(--border); border-radius:3px; font-size:12.5px; background:#fff; color:#1a1a2e; outline:none; }
  .kalem-input:focus { border-color:#5dbf68; }
  select.kalem-input option { background:#fff; color:#1a1a2e; }
  .td-r { text-align:right; }
  .td-sil { width:34px; text-align:center; }
  .btn-kalem-sil { background:none; border:none; color:#ef4444; cursor:pointer; font-size:14px; padding:2px 5px; }
  .btn-kalem-sil:hover { background:rgba(239,68,68,.08); border-radius:3px; }

  /* Toplam Özet */
  .totals-box { margin-top:16px; border-top:2px solid var(--border); padding-top:12px; }
  .totals-row { display:flex; justify-content:flex-end; gap:10px; font-size:13px; color:var(--text2); margin-bottom:6px; }
  .totals-row span:first-child { font-weight:600; }
  .totals-row span:last-child  { min-width:110px; text-align:right; font-weight:700; color:var(--text); }
  .totals-row.genel span:last-child { font-size:16px; color:var(--success); }

  /* Ödeme sekli */
  .odeme-sekli-sel { padding:7px 10px; border:1px solid var(--border2); border-radius:3px; font-size:13px; color:var(--text); outline:none; }

  .alert-error { background:rgba(231,76,60,.15); border:1px solid rgba(231,76,60,.28); color:var(--danger); padding:12px 18px; border-radius:8px; margin-bottom:14px; font-size:13px; }
  .alert-success { background:rgba(46,204,113,.15); border:1px solid rgba(46,204,113,.28); color:var(--success); padding:12px 18px; border-radius:8px; margin-bottom:14px; font-size:13px; }

  @media (max-width:900px) { .panels-container { flex-direction:column; } .panel-left { max-width:100%; } }
</style>

<!-- Breadcrumb -->
<div style="display:flex;align-items:center;gap:6px;margin-bottom:14px;font-size:12.5px;color:var(--muted);">
  <a href="<?= $tipMeta['liste'] ?>" style="color:var(--muted);text-decoration:none;">
    <i class="fa-solid <?= $tipMeta['ikon'] ?>"></i> <?= htmlspecialchars($tipMeta['sayfa']) ?>
  </a>
  <i class="fa-solid fa-chevron-right" style="font-size:10px;"></i>
  <span><?= htmlspecialchars($tipMeta['etiket']) ?></span>
</div>

<?php if (!empty($flash)): ?>
  <div class="alert-<?= ($flash['tip'] ?? '') === 'success' ? 'success' : 'error' ?>">
    <i class="fa-solid fa-<?= ($flash['tip'] ?? '') === 'success' ? 'check-circle' : 'circle-exclamation' ?>"></i>
    <?= htmlspecialchars($flash['mesaj'] ?? '') ?>
  </div>
<?php endif; ?>

<?php if (!empty($hatalar['kalemler'])): ?>
  <div class="alert-error">
    <i class="fa-solid fa-circle-exclamation"></i>
    <?= htmlspecialchars($hatalar['kalemler']) ?>
  </div>
<?php endif; ?>

<?php if (!empty($hatalar['kaynak_irsaliye_id'])): ?>
  <div class="alert-error">
    <i class="fa-solid fa-circle-exclamation"></i>
    <?= htmlspecialchars($hatalar['kaynak_irsaliye_id']) ?>
  </div>
<?php endif; ?>

<?php if (!empty($hatalar['kaynak_teklif_id'])): ?>
  <div class="alert-error">
    <i class="fa-solid fa-circle-exclamation"></i>
    <?= htmlspecialchars($hatalar['kaynak_teklif_id']) ?>
  </div>
<?php endif; ?>

<form id="faturaForm" method="POST" action="<?= BASE_URL ?>/satis/kaydet">
<!-- Hatalı kayıtta kullanıcıyı kendi belge tipinin ekranına döndürmek için (bkz. SatisController::kaydet) -->
<input type="hidden" name="ekle_tipi" value="<?= $belgeTipi ?>">

<!-- Action Buttons — her ekranda yalnızca o belge tipine ait kaydet butonu bulunur.
     (Enter ile gönderimde tarayıcı ilk submit butonunu kullanır; bu yüzden irsaliye/numune
     ekranlarında yanlışlıkla fatura kaydedilmesi mümkün değildir.) -->
<div class="top-action-row">
  <?php if ($irsaliyeEkrani): ?>
  <button type="submit" name="belge_tipi" value="irsaliye" id="btnIrsaliye" class="top-btn" style="background:#5bc0de; color:#fff;">
    <i class="fa-solid fa-truck"></i> İrsaliye Kaydet
  </button>
  <?php elseif ($numuneEkrani): ?>
  <button type="submit" name="belge_tipi" value="numune" id="btnNumune" class="top-btn" style="background:#8e44ad; color:#fff;">
    <i class="fa-solid fa-flask"></i> Numune Kaydet
  </button>
  <?php else: ?>
  <button type="submit" name="belge_tipi" value="proforma" id="btnProforma" class="top-btn" style="background:#5cb85c; color:#fff;">
    <i class="fa-solid fa-cloud-arrow-up"></i> Proforma Kaydet
  </button>
  <button type="submit" name="belge_tipi" value="satis" id="btnFatura" class="top-btn btn-kaydet">
    <i class="fa-solid fa-bolt"></i> Fatura Kaydet
  </button>
  <?php endif; ?>
  <a href="<?= $tipMeta['liste'] ?>" class="top-btn btn-geridon">
    <i class="fa-solid fa-reply"></i> Geri Dön
  </a>
</div>

<?php if (!empty($acikIrsaliyeler)): ?>
<div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; background:rgba(91,192,222,.12); border:1px solid rgba(91,192,222,.3); border-radius:6px; padding:10px 14px; margin-bottom:16px;">
  <i class="fa-solid fa-truck-fast" style="color:#5bc0de;"></i>
  <label for="irsaliyeDoldurSel" style="font-size:12.5px;font-weight:600;color:var(--text2);white-space:nowrap;">Faturalandırılmamış irsaliyeden doldur:</label>
  <select id="irsaliyeDoldurSel" class="fi" style="max-width:340px;">
    <option value="">— seçiniz —</option>
    <?php foreach ($acikIrsaliyeler as $ir): ?>
      <option value="<?= (int)$ir['id'] ?>" <?= (int)($presetKaynakIrsaliyeId ?? 0) === (int)$ir['id'] ? 'selected' : '' ?>>
        <?= htmlspecialchars($ir['fatura_no']) ?> — <?= htmlspecialchars($ir['cari_unvan']) ?> (<?= date('d.m.Y', strtotime($ir['fatura_tarihi'])) ?>)
      </option>
    <?php endforeach; ?>
  </select>
  <span style="font-size:11px;color:var(--muted);">seçilince kalemler ve müşteri otomatik dolar; stok tekrar düşürülmez — yalnızca "Fatura Kaydet" ile kullanın</span>
</div>
<?php endif; ?>
<?php if ($faturaEkrani): ?>
<input type="hidden" name="kaynak_irsaliye_id" id="kaynakIrsaliyeIdHidden" value="<?= (int)($presetKaynakIrsaliyeId ?? 0) ?: '' ?>">
<?php endif; ?>

<?php if (!empty($acikTeklifler)): ?>
<div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; background:rgba(93,191,104,.12); border:1px solid rgba(93,191,104,.3); border-radius:6px; padding:10px 14px; margin-bottom:16px;">
  <i class="fa-solid fa-file-invoice" style="color:#5dbf68;"></i>
  <label for="teklifDoldurSel" style="font-size:12.5px;font-weight:600;color:var(--text2);white-space:nowrap;">Satışa dönüştürülmemiş tekliften doldur:</label>
  <select id="teklifDoldurSel" class="fi" style="max-width:340px;">
    <option value="">— seçiniz —</option>
    <?php foreach ($acikTeklifler as $tk): ?>
      <option value="<?= (int)$tk['id'] ?>" <?= (int)($presetKaynakTeklifId ?? 0) === (int)$tk['id'] ? 'selected' : '' ?>>
        <?= htmlspecialchars($tk['fatura_no']) ?> — <?= htmlspecialchars($tk['cari_unvan']) ?> (<?= date('d.m.Y', strtotime($tk['fatura_tarihi'])) ?>)
      </option>
    <?php endforeach; ?>
  </select>
  <span style="font-size:11px;color:var(--muted);">seçilince kalemler ve müşteri otomatik dolar — yalnızca "Fatura Kaydet" ile kullanın</span>
</div>
<?php endif; ?>
<?php if ($faturaEkrani): ?>
<input type="hidden" name="kaynak_teklif_id" id="kaynakTeklifIdHidden" value="<?= (int)($presetKaynakTeklifId ?? 0) ?: '' ?>">
<?php endif; ?>

<div class="panels-container">

  <!-- ══ Sol Panel: Müşteri & Belge Bilgisi ══ -->
  <div class="panel panel-left">
    <div class="p-header p-header-blue" id="phMusteri"><?= isset($cari) && $cari ? htmlspecialchars($cari['unvan']) : $tipMeta['bos'] ?></div>
    <div class="p-body">

      <!-- Müşteri Seçimi -->
      <div class="fg" id="musteriAlani">
        <label>Müşteri</label>
        <div class="fg-inp-wrap" style="position:relative; flex:1;">
          <div class="musteri-secim-wrap">
            <input type="text" id="musteriAraInput" class="fi musteri-input"
                   placeholder="müşteri ara..." autocomplete="off"
                   value="<?= isset($cari) && $cari ? htmlspecialchars($cari['unvan'], ENT_QUOTES) : '' ?>" />
            <div class="ms-dropdown" id="msDrop"></div>
          </div>
          <button type="button" class="musteri-ac-btn" onclick="document.getElementById('musteriAraInput').focus()">
            <i class="fa-solid fa-search"></i>
          </button>
        </div>
      </div>
      <input type="hidden" name="cari_id" id="cariIdHidden" value="<?= isset($cari) && $cari ? $cari['id'] : $val('cari_id') ?>">

      <!-- Fatura No -->
      <div class="fg <?= !empty($hatalar['fatura_no']) ? 'is-err' : '' ?>">
        <label><?= htmlspecialchars($tipMeta['no']) ?></label>
        <div class="fg-inp-wrap">
          <input type="text" name="fatura_no" class="fi"
                 value="<?= $val('fatura_no', $faturaNo) ?>" />
          <!-- Ön-doldurulan numara: kullanıcının elle değiştirip değiştirmediğini
               ayırt etmek için sunucuya birlikte gönderilir (bkz. Fatura::belgeNoCozumle). -->
          <input type="hidden" name="fatura_no_oto" value="<?= htmlspecialchars($faturaNo, ENT_QUOTES) ?>">
        </div>
      </div>
      <?= $err('fatura_no') ?>

      <!-- Tarih -->
      <div class="fg <?= !empty($hatalar['fatura_tarihi']) ? 'is-err' : '' ?>">
        <label>Tarihi</label>
        <div class="fg-inp-wrap">
          <input type="date" name="fatura_tarihi" class="fi"
                 value="<?= $val('fatura_tarihi', $bugun) ?>" />
        </div>
      </div>

      <?php if ($faturaEkrani): /* vade/ödeme şekli yalnızca fatura için anlamlıdır */ ?>
      <!-- Vade Tarihi -->
      <div class="fg">
        <label>Vadesi</label>
        <div class="fg-inp-wrap">
          <input type="date" name="vade_tarihi" class="fi"
                 value="<?= $val('vade_tarihi', $bugun) ?>" />
        </div>
      </div>

      <!-- Ödeme Şekli -->
      <div class="fg">
        <label>Ödeme</label>
        <div class="fg-inp-wrap">
          <select name="odeme_sekli" class="fi odeme-sekli-sel" style="padding-left:8px;">
            <?php foreach (['Nakit','Kredi Kartı','Havale/EFT','Çek','Senet','Vadeli'] as $os): ?>
              <option value="<?= $os ?>" <?= ($eski['odeme_sekli'] ?? '') === $os ? 'selected' : '' ?>>
                <?= $os ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <?php endif; ?>

      <!-- Depo Seçimi -->
      <div class="fg">
        <label>Depo</label>
        <div class="fg-inp-wrap">
          <select name="depo_id" id="depoSel" class="fi" onchange="if(typeof sevkTuruDegisti==='function')sevkTuruDegisti()">
            <?php foreach (($depolar ?? []) as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= (int)($eski['depo_id'] ?? 1) === (int)$d['id'] ? 'selected' : '' ?>><?= htmlspecialchars($d['ad']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <?php if ($irsaliyeEkrani): ?>
      <!-- Sevk Türü (yalnızca İrsaliye Kaydet için geçerlidir) -->
      <div class="fg" id="sevkTuruAlani">
        <label>Sevk Türü</label>
        <div class="fg-inp-wrap">
          <select name="sevk_turu" id="sevkTuruSel" class="fi" onchange="sevkTuruDegisti()">
            <option value="musteri" <?= ($eski['sevk_turu'] ?? 'musteri') === 'musteri' ? 'selected' : '' ?>>Müşteriye Sevk</option>
            <option value="depolar_arasi" <?= ($eski['sevk_turu'] ?? '') === 'depolar_arasi' ? 'selected' : '' ?>>Depolar Arası Sevk</option>
          </select>
        </div>
      </div>

      <!-- Hedef Depo (depolar arası sevk seçilince görünür) -->
      <div class="fg <?= !empty($hatalar['hedef_depo_id']) ? 'is-err' : '' ?>" id="hedefDepoAlani" style="display:none;">
        <label>Hedef Depo</label>
        <div class="fg-inp-wrap">
          <select name="hedef_depo_id" id="hedefDepoSel" class="fi">
            <?php foreach (($depolar ?? []) as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= (int)($eski['hedef_depo_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>><?= htmlspecialchars($d['ad']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <?= $err('hedef_depo_id') ?>
      <?php endif; ?>

      <!-- Para Birimi -->
      <div class="fg">
        <label>Para Birimi</label>
        <div class="fg-inp-wrap">
          <select name="para_birimi" id="paraBirimiSel" class="fi" onchange="paraBirimiDegisti()">
            <?php foreach (['TRY','USD','EUR','GBP'] as $pb): ?>
              <option value="<?= $pb ?>" <?= ($eski['para_birimi'] ?? 'TRY') === $pb ? 'selected' : '' ?>><?= $pb ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <!-- Kur (döviz seçilince zorunlu) -->
      <div class="fg <?= !empty($hatalar['kur']) ? 'is-err' : '' ?>" id="kurAlani" style="display:none;">
        <label>Kur</label>
        <div class="fg-inp-wrap">
          <input type="number" name="kur" id="kurInput" class="fi" step="0.0001" min="0.0001"
                 value="<?= $val('kur', '') ?>" placeholder="1 birim = ? TL" />
        </div>
      </div>
      <?= $err('kur') ?>

      <!-- Açıklama -->
      <div class="fg">
        <label>Açıklama</label>
        <div class="fg-inp-wrap">
          <textarea name="aciklama" class="fi" rows="3"
                    placeholder="isteğe bağlı"><?= $val('aciklama') ?></textarea>
        </div>
      </div>

    </div>
  </div>

  <!-- ══ Sağ Panel: Ürünler ══ -->
  <div class="panel panel-right">
    <div class="p-header p-header-green">ÜRÜN / HİZMETLER</div>
    <div class="p-body">

      <!-- Ürün Arama -->
      <div class="urun-search-wrap">
        <input type="text" id="urunAraInput" class="urun-input"
               placeholder="Ürün adı, kodu veya barkod ile arayın..."
               autocomplete="off" />
        <div class="urun-dropdown" id="urunDrop"></div>
      </div>
      <a href="#" data-bs-toggle="modal" data-bs-target="#yeniUrunModal" style="font-size:11.5px;color:#5dbf68;text-decoration:none;display:block;margin-bottom:14px;">
        listede olmayan ürün eklemek için tıklayın
      </a>

      <!-- Kalemler Tablosu -->
      <div style="overflow-x: auto;">
        <table class="kalemler-tablo" id="kalemlerTablo" style="min-width: 680px;">
          <thead>
            <tr>
              <th style="width:17%;">Ürün / Hizmet</th>
              <th style="width:18%;">Miktar</th>
              <th style="width:12%;">Birim</th>
              <th style="width:14%;">Birim Fiyat</th>
              <th style="width:7%;">KDV%</th>
              <th style="width:7%;">İsk%</th>
              <th class="td-r" style="width:12%;">Toplam</th>
              <th class="td-sil"></th>
            </tr>
          </thead>
          <tbody id="kalemlerBody">
            <!-- Dinamik satırlar JS ile eklenir -->
            <tr id="emptyRow">
              <td colspan="8" style="padding:20px;text-align:center;color:var(--muted);font-size:13px;">
                <i class="fa-solid fa-box-open" style="font-size:24px;margin-bottom:8px;display:block;color:var(--text2);"></i>
                Henüz ürün eklenmedi. Yukarıdan ürün arayın veya tıklayın.
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Toplamlar -->
      <div class="totals-box" id="totalsBox" style="display:none;">
        <div class="totals-row">
          <span>Ara Toplam:</span>
          <span id="tAraToplam">0,00 ₺</span>
        </div>
        <div class="totals-row">
          <span>İskonto:</span>
          <span id="tIskonto">0,00 ₺</span>
        </div>
        <div class="totals-row">
          <span>KDV:</span>
          <span id="tKdv">0,00 ₺</span>
        </div>
        <div class="totals-row genel">
          <span>Genel Toplam:</span>
          <span id="tGenel">0,00 ₺</span>
        </div>
        <div class="totals-row" id="tlKarsiligiRow" style="display:none;font-size:12px;color:var(--muted);">
          <span>TL Karşılığı:</span>
          <span id="tTlKarsiligi">0,00 ₺</span>
        </div>
      </div>

    </div>
  </div>

</div>
</form>

<script>
(function () {
  'use strict';

  const BASE = '<?= BASE_URL ?>';
  let kalemSayac = 0;

  /* ══════════════════════════════════════
     BİRİM SEÇENEKLERİ
  ══════════════════════════════════════ */
  const BIRIM_LISTESI = ['Adet','Ay','Bağ','Bidon','Boy','Cc','Cilt','Cm','Cm2','Çift','Çuval','Dakika','Dekar','Desi','Deste','Dilim','Dönem','Düzine','Galon','Gram','Gross','Grup','Gün','Hektar','Ibc','Karat','Kasa','Kavanoz','Kilogram','Kilometre','Kişi','Koçan','Koli','Kontör','Kova','Kutu','Kwatt','Kwh','Libre','Litre','Makara','Metre','Metre2','Metre3','Metretül','Mililitre','Milimetre','Mwh','Paket','Palet','Porsiyon','Puan','Rulo','Saat','Saniye','Santilitre','Sayfa','Seans','Servis','Set','Sqft2','Sütun/Cm','Şişe','Tabaka','Takım','Teneke','Tepsi','Test','Tır','Ton','Top','Torba','Ünite','Varil','Viyol','Yard','Yıl'];
  function birimSecenekleriHtml(secili) {
    secili = secili || 'Adet';
    let opts = BIRIM_LISTESI.includes(secili) ? '' : `<option value="${escHtml(secili)}" selected>${escHtml(secili)}</option>`;
    opts += BIRIM_LISTESI.map(b => `<option value="${b}"${b === secili ? ' selected' : ''}>${b}</option>`).join('');
    return opts;
  }

  /* ══════════════════════════════════════
     PARA BİRİMİ / KUR
  ══════════════════════════════════════ */
  const paraBirimiSel = document.getElementById('paraBirimiSel');
  const kurAlani = document.getElementById('kurAlani');
  const kurInput = document.getElementById('kurInput');

  window.paraBirimiDegisti = function() {
    const doviz = paraBirimiSel.value !== 'TRY';
    kurAlani.style.display = doviz ? '' : 'none';
    kurInput.required = doviz;
    if (!doviz) kurInput.value = '';
    if (typeof genelHesapla === 'function') genelHesapla();
  };
  kurInput.addEventListener('input', () => { if (typeof genelHesapla === 'function') genelHesapla(); });

  /* ══════════════════════════════════════
     MÜŞTERİ ARAMA (autocomplete)
  ══════════════════════════════════════ */
  const msInput  = document.getElementById('musteriAraInput');
  const msDrop   = document.getElementById('msDrop');
  const cariHid  = document.getElementById('cariIdHidden');
  const phBaslik = document.getElementById('phMusteri');
  let msTimer;

  /* ══════════════════════════════════════
     SEVK TÜRÜ (yalnızca İrsaliye Kaydet için)
     Müşteriye Sevk: mal depodan çıkar, cari borcu/gelir faturada oluşur.
     Depolar Arası Sevk: müşteri yok, kaynak depodan hedef depoya transfer olur.
  ══════════════════════════════════════ */
  const sevkTuruSel    = document.getElementById('sevkTuruSel');
  const hedefDepoAlani = document.getElementById('hedefDepoAlani');
  const musteriAlani   = document.getElementById('musteriAlani');
  const depoSel        = document.getElementById('depoSel');
  const hedefDepoSel   = document.getElementById('hedefDepoSel');

  const VARSAYILAN_BASLIK = <?= json_encode($tipMeta['bos'], JSON_UNESCAPED_UNICODE) ?>;

  // Sevk türü alanı yalnızca irsaliye ekranında bulunur.
  window.sevkTuruDegisti = function () {
    if (!sevkTuruSel) return;
    const depolarArasi = sevkTuruSel.value === 'depolar_arasi';
    hedefDepoAlani.style.display = depolarArasi ? '' : 'none';
    musteriAlani.style.display   = depolarArasi ? 'none' : '';
    if (depolarArasi) {
      cariHid.value = '';
      msInput.value = '';
      phBaslik.textContent = 'DEPOLAR ARASI SEVK';
      if (hedefDepoSel.value === depoSel.value) {
        for (const opt of hedefDepoSel.options) {
          if (opt.value !== depoSel.value) { hedefDepoSel.value = opt.value; break; }
        }
      }
    } else if (phBaslik.textContent === 'DEPOLAR ARASI SEVK') {
      phBaslik.textContent = VARSAYILAN_BASLIK;
    }
  };

  msInput.addEventListener('input', function () {
    clearTimeout(msTimer);
    const q = this.value.trim();
    if (q.length < 2) { msDrop.classList.remove('open'); msDrop.innerHTML=''; return; }
    msTimer = setTimeout(() => fetchMusteri(q), 300);
  });

  msInput.addEventListener('blur', () => setTimeout(() => msDrop.classList.remove('open'), 200));

  function fetchMusteri(q) {
    fetch(BASE + '/satis/musteriBul?q=' + encodeURIComponent(q))
      .then(r => r.json())
      .then(data => {
        msDrop.innerHTML = '';
        if (!data.length) {
          msDrop.innerHTML = '<div class="ms-hint">Sonuç yok</div>';
        } else {
          data.forEach(m => {
            const d = document.createElement('div');
            d.className = 'ms-item';
            d.textContent = m.unvan;
            d.addEventListener('mousedown', () => {
              cariHid.value  = m.id;
              msInput.value  = m.unvan;
              phBaslik.textContent = m.unvan.toUpperCase();
              msDrop.classList.remove('open');
            });
            msDrop.appendChild(d);
          });
        }
        msDrop.classList.add('open');
      })
      .catch(() => {});
  }

  document.addEventListener('click', e => {
    if (!msInput.contains(e.target)) msDrop.classList.remove('open');
  });

  /* ══════════════════════════════════════
     ÜRÜN ARAMA (autocomplete)
  ══════════════════════════════════════ */
  const urunInput = document.getElementById('urunAraInput');
  const urunDrop  = document.getElementById('urunDrop');
  let urunTimer;

  urunInput.addEventListener('input', function () {
    clearTimeout(urunTimer);
    const q = this.value.trim();
    if (q.length < 2) { urunDrop.classList.remove('open'); urunDrop.innerHTML=''; return; }
    urunTimer = setTimeout(() => fetchUrun(q), 300);
  });

  urunInput.addEventListener('blur', () => setTimeout(() => urunDrop.classList.remove('open'), 200));

  function fetchUrun(q) {
    fetch(BASE + '/satis/urunBul?q=' + encodeURIComponent(q))
      .then(r => r.json())
      .then(data => {
        urunDrop.innerHTML = '';
        if (!data.length) {
          urunDrop.innerHTML = '<div class="ms-hint">Sonuç yok — <a href="' + BASE + '/urun/ekle" target="_blank" style="color:#5dbf68;">yeni ürün ekle</a></div>';
        } else {
          data.forEach(u => {
            const d = document.createElement('div');
            d.className = 'urun-item';
            d.innerHTML = `<span>${u.ad} <small style="color:var(--muted);">(${u.birim})</small></span>
                           <span class="urun-item-price">${formatPara(u.satis_fiyati)} ₺</span>`;
            d.addEventListener('mousedown', () => {
              kalemEkle(u);
              urunInput.value = '';
              urunDrop.classList.remove('open');
            });
            urunDrop.appendChild(d);
          });
        }
        urunDrop.classList.add('open');
      })
      .catch(() => {});
  }

  document.addEventListener('click', e => {
    if (!urunInput.contains(e.target)) urunDrop.classList.remove('open');
  });

  /* ══════════════════════════════════════
     KALEM YÖNETİMİ
  ══════════════════════════════════════ */
  const tbody     = document.getElementById('kalemlerBody');
  const emptyRow  = document.getElementById('emptyRow');
  const totalsBox = document.getElementById('totalsBox');

  function kalemEkle(urun) {
    const idx = kalemSayac++;
    emptyRow.style.display = 'none';
    totalsBox.style.display = 'block';

    const tr = document.createElement('tr');
    tr.id = 'kalem-' + idx;
    const koliIci = parseFloat(urun.koli_ici_adet || 0);
    tr.dataset.koliIciAdet = koliIci;
    tr.innerHTML = `
      <td>
        <input type="hidden" name="kalem_urun_id[]" value="${urun.id || ''}">
        <input type="text" name="kalem_urun_adi[]" class="kalem-input"
               value="${escHtml(urun.ad)}" required />
      </td>
      <td class="td-miktar">
        <input type="number" name="kalem_miktar[]" class="kalem-input"
               value="1" min="0.001" step="any"
               oninput="satirHesapla('${idx}')" style="width:56px;" />
        <input type="hidden" name="kalem_giris_tipi[]" value="${urun.birim === 'Koli' && koliIci > 0 ? 'koli' : 'adet'}">
        ${koliIci > 0 ? `<div id="koliHint-${idx}" style="font-size:10px;color:var(--muted);margin-top:2px;display:none;white-space:nowrap;"></div>` : ''}
      </td>
      <td>
        <select name="kalem_birim[]" class="kalem-input" style="padding:4px;" onchange="birimDegisti('${idx}')">${birimSecenekleriHtml(urun.birim)}</select>
      </td>
      <td>
        <input type="number" name="kalem_birim_fiyat[]" class="kalem-input"
               value="${parseFloat(urun.satis_fiyati||0).toFixed(2)}" min="0" step="any"
               oninput="satinHesapla('${idx}')" />
      </td>
      <td>
        <select name="kalem_kdv_orani[]" class="kalem-input" onchange="satinHesapla('${idx}')"
                style="padding:4px 4px;">
          ${[0,1,8,10,18,20].map(k => `<option value="${k}" ${k===kdvOraniCoz(urun.kdv_orani)?'selected':''}>${k}</option>`).join('')}
        </select>
      </td>
      <td>
        <input type="number" name="kalem_iskonto_orani[]" class="kalem-input"
               value="0" min="0" max="100" step="any"
               oninput="satinHesapla('${idx}')" style="width:50px;" />
      </td>
      <td class="td-r" id="toplam-${idx}" style="font-weight:700;white-space:nowrap;">
        ${formatPara(urun.satis_fiyati)} ₺
      </td>
      <td class="td-sil">
        <button type="button" class="btn-kalem-sil" onclick="kalemSil('${idx}')">
          <i class="fa-solid fa-times"></i>
        </button>
      </td>`;
    tbody.insertBefore(tr, emptyRow);
    genelHesapla();
  }

  window.kalemEkle = kalemEkle;

  function efektifMiktar(tr) {
    const miktarGirilen = parseFloat(tr.querySelector('[name="kalem_miktar[]"]')?.value) || 0;
    const girisTipiEl   = tr.querySelector('[name="kalem_giris_tipi[]"]');
    const girisTipi     = girisTipiEl ? girisTipiEl.value : 'adet';
    const koliIci       = parseFloat(tr.dataset.koliIciAdet || '0');
    return (girisTipi === 'koli' && koliIci > 0) ? miktarGirilen * koliIci : miktarGirilen;
  }

  /* Birim seçimi "Koli" olduğunda (ve ürünün koli içi adedi tanımlıysa) miktar
     alanı otomatik olarak koli bazlı sayılır — ayrı bir "Adet/Koli" seçici
     tutmak yerine tek alan (Birim) üzerinden yönetilir. */
  window.birimDegisti = function(idx) {
    const tr = document.getElementById('kalem-' + idx);
    if (!tr) return;
    const birimSel    = tr.querySelector('[name="kalem_birim[]"]');
    const girisTipiEl = tr.querySelector('[name="kalem_giris_tipi[]"]');
    const koliIci     = parseFloat(tr.dataset.koliIciAdet || '0');
    if (girisTipiEl) {
      girisTipiEl.value = (birimSel && birimSel.value === 'Koli' && koliIci > 0) ? 'koli' : 'adet';
    }
    satirHesapla(idx);
  };

  window.satinHesapla = function(idx) {
    const tr         = document.getElementById('kalem-' + idx);
    if (!tr) return;
    const miktar     = efektifMiktar(tr);
    const fiyat      = parseFloat(tr.querySelector('[name="kalem_birim_fiyat[]"]').value)   || 0;
    const kdv        = parseFloat(tr.querySelector('[name="kalem_kdv_orani[]"]').value)      || 0;
    const iskonto    = parseFloat(tr.querySelector('[name="kalem_iskonto_orani[]"]').value)  || 0;
    const ara        = miktar * fiyat;
    const iskontoT   = ara * (iskonto / 100);
    const kdvTabani  = ara - iskontoT;
    const kdvT       = kdvTabani * (kdv / 100);
    const toplam     = kdvTabani + kdvT;
    document.getElementById('toplam-' + idx).textContent = formatPara(toplam) + ' ₺';

    const hint = document.getElementById('koliHint-' + idx);
    if (hint) {
      const girisTipiEl = tr.querySelector('[name="kalem_giris_tipi[]"]');
      const koliIci = parseFloat(tr.dataset.koliIciAdet || '0');
      if (girisTipiEl && girisTipiEl.value === 'koli' && koliIci > 0) {
        hint.textContent = '= ' + miktar.toLocaleString('tr-TR', {maximumFractionDigits: 3}) + ' adet';
        hint.style.display = 'block';
      } else {
        hint.style.display = 'none';
      }
    }
    genelHesapla();
  };

  // Alias: satırHesapla → satinHesapla
  window.satirHesapla = window.satinHesapla;

  window.kalemSil = function(idx) {
    const tr = document.getElementById('kalem-' + idx);
    if (tr) tr.remove();
    const kalms = tbody.querySelectorAll('tr:not(#emptyRow)');
    if (!kalms.length) { emptyRow.style.display=''; totalsBox.style.display='none'; }
    genelHesapla();
  };

  function kalemleriTemizle() {
    tbody.querySelectorAll('tr:not(#emptyRow)').forEach(tr => tr.remove());
    emptyRow.style.display = '';
    totalsBox.style.display = 'none';
  }

  /* ══════════════════════════════════════
     İRSALİYEDEN DOLDUR
     Mal irsaliye kesilirken zaten depodan düşürüldüğü için, buradan
     doldurulan faturada stok sunucu tarafında (Fatura::stokHareketPlani())
     bir daha hareket ettirilmez — bu yalnızca kalemleri/müşteriyi kopyalar.
  ══════════════════════════════════════ */
  const irsaliyeSel       = document.getElementById('irsaliyeDoldurSel');
  const kaynakIrsaliyeHid = document.getElementById('kaynakIrsaliyeIdHidden');

  function irsaliyedenDoldur(id) {
    if (!id) return;
    fetch(BASE + '/satis/irsaliye-getir/' + encodeURIComponent(id))
      .then(r => r.json())
      .then(data => {
        if (data.status !== 'success') {
          kaynakIrsaliyeHid.value = '';
          if (irsaliyeSel) irsaliyeSel.value = '';
          alert(data.message || 'İrsaliye getirilemedi.');
          return;
        }
        kalemleriTemizle();
        if (data.cari_id) {
          cariHid.value = data.cari_id;
          msInput.value = data.cari_unvan || '';
          phBaslik.textContent = (data.cari_unvan || VARSAYILAN_BASLIK).toUpperCase();
        }
        (data.kalemler || []).forEach(k => {
          kalemEkle(k);
          const tr = emptyRow.previousElementSibling;
          if (!tr) return;
          const miktarInput = tr.querySelector('[name="kalem_miktar[]"]');
          if (miktarInput) miktarInput.value = k.miktar || 1;
          const iskInput = tr.querySelector('[name="kalem_iskonto_orani[]"]');
          if (iskInput) iskInput.value = k.iskonto_orani || 0;
          const m = tr.id.match(/^kalem-(\d+)$/);
          if (m) window.satirHesapla(m[1]);
        });
        kaynakIrsaliyeHid.value = id;
      })
      .catch(() => alert('İrsaliye getirilirken ağ hatası oluştu.'));
  }

  if (irsaliyeSel) {
    irsaliyeSel.addEventListener('change', function () { irsaliyedenDoldur(this.value); });
  }

  /* ══════════════════════════════════════
     TEKLİFTEN DOLDUR
     Yalnızca "Fatura Kaydet" ile kullanılmalıdır; kalemleri/müşteriyi
     seçilen teklif (proforma) belgesinden kopyalar.
  ══════════════════════════════════════ */
  const teklifSel       = document.getElementById('teklifDoldurSel');
  const kaynakTeklifHid = document.getElementById('kaynakTeklifIdHidden');

  function teklifdenDoldur(id) {
    if (!id) return;
    fetch(BASE + '/satis/teklif-getir/' + encodeURIComponent(id))
      .then(r => r.json())
      .then(data => {
        if (data.status !== 'success') {
          kaynakTeklifHid.value = '';
          if (teklifSel) teklifSel.value = '';
          alert(data.message || 'Teklif getirilemedi.');
          return;
        }
        kalemleriTemizle();
        if (data.cari_id) {
          cariHid.value = data.cari_id;
          msInput.value = data.cari_unvan || '';
          phBaslik.textContent = (data.cari_unvan || VARSAYILAN_BASLIK).toUpperCase();
        }
        (data.kalemler || []).forEach(k => {
          kalemEkle(k);
          const tr = emptyRow.previousElementSibling;
          if (!tr) return;
          const miktarInput = tr.querySelector('[name="kalem_miktar[]"]');
          if (miktarInput) miktarInput.value = k.miktar || 1;
          const iskInput = tr.querySelector('[name="kalem_iskonto_orani[]"]');
          if (iskInput) iskInput.value = k.iskonto_orani || 0;
          const m = tr.id.match(/^kalem-(\d+)$/);
          if (m) window.satirHesapla(m[1]);
        });
        kaynakTeklifHid.value = id;
      })
      .catch(() => alert('Teklif getirilirken ağ hatası oluştu.'));
  }

  if (teklifSel) {
    teklifSel.addEventListener('change', function () { teklifdenDoldur(this.value); });
  }

  function genelHesapla() {
    let araToplam = 0, iskontoT = 0, kdvT = 0;
    tbody.querySelectorAll('tr:not(#emptyRow)').forEach(tr => {
      const idx     = tr.id.replace('kalem-','');
      const miktar  = efektifMiktar(tr);
      const fiyat   = parseFloat(tr.querySelector('[name="kalem_birim_fiyat[]"]')?.value)  || 0;
      const kdv     = parseFloat(tr.querySelector('[name="kalem_kdv_orani[]"]')?.value)     || 0;
      const isk     = parseFloat(tr.querySelector('[name="kalem_iskonto_orani[]"]')?.value) || 0;
      const ara     = miktar * fiyat;
      const it      = ara * (isk / 100);
      const kt      = (ara - it) * (kdv / 100);
      araToplam += ara;
      iskontoT  += it;
      kdvT      += kt;
    });
    const genel = araToplam - iskontoT + kdvT;
    const sembol = paraBirimiSel.value === 'TRY' ? '₺' : paraBirimiSel.value;
    document.getElementById('tAraToplam').textContent = formatPara(araToplam) + ' ' + sembol;
    document.getElementById('tIskonto').textContent   = formatPara(iskontoT)  + ' ' + sembol;
    document.getElementById('tKdv').textContent       = formatPara(kdvT)      + ' ' + sembol;
    document.getElementById('tGenel').textContent     = formatPara(genel)     + ' ' + sembol;

    const tlRow = document.getElementById('tlKarsiligiRow');
    if (paraBirimiSel.value !== 'TRY') {
      const kur = parseFloat(kurInput.value) || 0;
      document.getElementById('tTlKarsiligi').textContent = formatPara(genel * kur) + ' ₺';
      tlRow.style.display = '';
    } else {
      tlRow.style.display = 'none';
    }
  }

  /* ══════════════════════════════════════
     YARDIMCI FONKSİYONLAR
  ══════════════════════════════════════ */
  function formatPara(n) {
    return parseFloat(n||0).toLocaleString('tr-TR', {minimumFractionDigits:2, maximumFractionDigits:2});
  }
  function escHtml(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }
  /* Ürün/kalem KDV oranını güvenle çöz: %0 GEÇERLİ bir orandır, "değer yok"
     demek değil. `deger || varsayilan` kısayolu 0'ı da düşürüp her zaman
     varsayılana kayardı — bu yüzden KDV'si %0 tanımlı bir ürün bile satıra
     her zaman %20 ile ekleniyordu. İlk tanımlı (undefined/null/boş olmayan)
     değer kullanılır, hiçbiri yoksa varsayılana düşülür. */
  function kdvOraniCoz(...degerler) {
    for (const d of degerler) {
      if (d !== undefined && d !== null && d !== '') return parseFloat(d);
    }
    return 20;
  }

  paraBirimiDegisti();
  sevkTuruDegisti();

  <?php if (!empty($presetKaynakIrsaliyeId)): ?>
  irsaliyedenDoldur('<?= (int)$presetKaynakIrsaliyeId ?>');
  <?php endif; ?>

  <?php if (!empty($presetKaynakTeklifId)): ?>
  teklifdenDoldur('<?= (int)$presetKaynakTeklifId ?>');
  <?php endif; ?>
})();
</script>

<!-- Yeni Ürün Modal -->
<div class="modal fade" id="yeniUrunModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content" style="border:none; border-radius:4px;">
      <div class="modal-header" style="background:#58d68d; color:#fff; border-bottom:none;">
        <h5 class="modal-title" style="font-size:16px; font-weight:600;">Yeni Ürün Kaydı</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="padding:20px;">
        <div style="background:rgba(243,156,18,.15); color:var(--warning); padding:10px; border:1px solid rgba(243,156,18,.28); border-radius:4px; font-size:13px; margin-bottom:16px;">
          Ürün listenizde tanımlı olmayan bir ürünü buradan ekleyebilirsiniz.
          Kaydettiğiniz ürünün marka, kategori, alış fiyatı vb gibi detay bilgilerini daha sonra "Ürün Tanımları" sayfasından güncelleyebilirsiniz.
        </div>
        <form id="formHizliUrun">
            <div class="row mb-3">
                <div class="col-md-6">
                    <label style="font-weight:600; font-size:13px; color:var(--text2);">Ürün Adı</label>
                    <input type="text" class="form-control" name="ad" required style="font-size:13px;">
                </div>
                <div class="col-md-6">
                    <label style="font-weight:600; font-size:13px; color:var(--text2);">Ürün Tipi</label>
                    <select class="form-select" name="tip" style="font-size:13px;">
                        <option value="stoklu">Stoklu ürün</option>
                        <option value="hizmet">Hizmet</option>
                    </select>
                </div>
            </div>
            <div class="row mb-3">
                <div class="col-md-6">
                    <label style="font-weight:600; font-size:13px; color:var(--text2);">Marka</label>
                    <input type="text" class="form-control" name="marka" style="font-size:13px;">
                </div>
                <div class="col-md-6">
                    <label style="font-weight:600; font-size:13px; color:var(--text2);">Kategori</label>
                    <input type="text" class="form-control" name="kategori" style="font-size:13px;">
                </div>
            </div>
            <div class="row mb-3">
                <div class="col-md-6">
                    <label style="font-weight:600; font-size:13px; color:var(--text2);">Ürün Kodu</label>
                    <input type="text" class="form-control" name="urun_kodu" placeholder="varsa ürün kodu girin" style="font-size:13px;">
                </div>
                <div class="col-md-6">
                    <label style="font-weight:600; font-size:13px; color:var(--text2);">Barkodu</label>
                    <input type="text" class="form-control" name="barkod" placeholder="varsa barkod girin" style="font-size:13px;">
                </div>
            </div>
            <div class="row mb-3">
                <div class="col-md-6">
                    <label style="font-weight:600; font-size:13px; color:var(--text2);">Birim Fiyatı</label>
                    <div class="input-group">
                        <input type="text" class="form-control" name="satis_fiyati" required style="font-size:13px;">
                        <span class="input-group-text" style="font-size:13px;">TL</span>
                    </div>
                </div>
                <div class="col-md-6">
                    <label style="font-weight:600; font-size:13px; color:var(--text2);">KDV Dahil mi?</label>
                    <select class="form-select" name="kdv_dahil_mi" style="font-size:13px;">
                        <option value="0">KDV hariç</option>
                        <option value="1">KDV dahil</option>
                    </select>
                </div>
            </div>
            <div class="row mb-3">
                <div class="col-md-6">
                    <label style="font-weight:600; font-size:13px; color:var(--text2);">KDV Oranı (%)</label>
                    <select class="form-select" name="kdv_orani" style="font-size:13px;">
                        <option value="20">20</option>
                        <option value="10">10</option>
                        <option value="1">1</option>
                        <option value="0">0</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label style="font-weight:600; font-size:13px; color:var(--text2);">Birimi</label>
                    <select class="form-select" name="birim" style="font-size:13px;">
                        <option value="Adet">Adet</option>
                        <option value="Kg">Kg</option>
                        <option value="Lt">Lt</option>
                        <option value="Mt">Mt</option>
                    </select>
                </div>
            </div>
        </form>
      </div>
      <div class="modal-footer" style="justify-content:flex-end;">
        <button type="button" class="btn btn-warning" data-bs-dismiss="modal" style="color:#fff; border:none; background:#f0ad4e;"><i class="fa-solid fa-times"></i> Vazgeç</button>
        <button type="button" class="btn btn-success" id="btnHizliUrunKaydet" style="border:none; background:#d9534f;"><i class="fa-solid fa-check"></i> Kaydet</button>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnHizliUrun = document.getElementById('btnHizliUrunKaydet');
    if (btnHizliUrun) {
        btnHizliUrun.addEventListener('click', async function() {
            const form = document.getElementById('formHizliUrun');
            if(!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            const formData = new FormData(form);
            try {
                btnHizliUrun.disabled = true;
                btnHizliUrun.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Bekleyin...';
                
                const response = await fetch('<?= BASE_URL ?>/urun/hizli_ekle', {
                    method: 'POST',
                    body: formData
                });
                const res = await response.json();
                if(res.status === 'success') {
                    // Close modal
                    const modalEl = document.getElementById('yeniUrunModal');
                    const modal = bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();
                    
                    // Add item to table
                    if (window.kalemEkle) {
                        window.kalemEkle(res.urun);
                    }
                    
                    // Reset form
                    form.reset();
                    btnHizliUrun.disabled = false;
                    btnHizliUrun.innerHTML = '<i class="fa-solid fa-check"></i> Kaydet';
                } else {
                    alert('Hata: ' + (res.message || 'Bilinmeyen hata'));
                    btnHizliUrun.disabled = false;
                    btnHizliUrun.innerHTML = '<i class="fa-solid fa-check"></i> Kaydet';
                }
            } catch (err) {
                console.error(err);
                alert('Ağ hatası!');
                btnHizliUrun.disabled = false;
                btnHizliUrun.innerHTML = '<i class="fa-solid fa-check"></i> Kaydet';
            }
        });
    }
});
</script>
