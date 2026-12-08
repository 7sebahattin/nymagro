<?php
/**
 * View: alislar/ekle.php
 * BizimHesap Tasarımı Korunarak Dinamikleştirildi
 */
$val = fn(string $k, string $def='') => htmlspecialchars($eski[$k] ?? $def, ENT_QUOTES);
?>
<style>
    /* ── Action Buttons ── */
    .top-action-row { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
    .top-btn {
      display: inline-flex; align-items: center; gap: 6px;
      padding: 8px 16px; border: none; border-radius: 5px;
      font-size: 13px; font-weight: 600; color: #fff; cursor: pointer;
      text-decoration: none; transition: filter .15s;
    }
    .top-btn:hover { filter: brightness(1.1); color: #fff; }
    .btn-proforma   { background: #15803d; color: #fff; }
    .btn-irsaliye   { background: #0369a1; color: #fff; }
    .btn-fatura     { background: #c81e1e; color: #fff; }
    .btn-geridon    { background: #b45309; color: #fff; }

    /* ── Panels ── */
    .panels-container { display: flex; gap: 20px; align-items: flex-start; }
    .panel { background: var(--card-bg); border-radius: 5px; box-shadow: 0 4px 15px rgba(0,0,0,.08); overflow: hidden; flex: 1; }
    .panel-left { max-width: 440px; }
    .panel-left .p-header { background: #2f73b6; color: #fff; padding: 14px 20px; font-size: 13.5px; font-weight: 700; text-transform: uppercase; }
    .panel-right .p-header { background: #5dbf68; color: #fff; padding: 14px 20px; font-size: 13.5px; font-weight: 700; text-transform: uppercase; }
    .p-body { padding: 24px 20px; display: flex; flex-direction: column; gap: 14px; }
    
    .fg { display: flex; align-items: flex-start; gap: 16px; }
    .fg label { width: 90px; text-align: right; font-size: 12.5px; font-weight: 600; color: var(--text2); padding-top: 8px; flex-shrink: 0; }
    .fi { flex: 1; padding: 7px 10px; border: 1px solid var(--border2); border-radius: 3px; font-size: 13px; background: #fff; color: #1a1a2e; outline: none; width: 100%; }
    .fi:focus { border-color: #2f73b6; }
    select.fi option { background: #fff; color: #1a1a2e; }
    .kalemler-tablo tbody td { vertical-align: top; }

    .ms-dropdown { position: absolute; top: 100%; left: 0; right: 0; background: var(--ink); border: 1px solid var(--border2); z-index: 200; max-height: 200px; overflow-y: auto; display: none; border-radius: 0 0 4px 4px; box-shadow: 0 4px 12px rgba(0,0,0,.1); }
    .ms-dropdown.open { display: block; }
    .ms-item { padding: 8px 12px; font-size: 13px; cursor: pointer; border-bottom: 1px solid var(--border); }
    .ms-item:hover { background: rgba(46,204,113,.10); }

    .kalemler-tablo { width: 100%; border-collapse: collapse; font-size: 13px; }
    .kalemler-tablo thead th { padding: 7px 8px; background: var(--surface-2); font-size: 11px; text-align: left; color: var(--muted); border-bottom: 2px solid var(--border); }
    .td-r { text-align: right; }
    .btn-sil { background: none; border: none; color: #ef4444; cursor: pointer; }

    .totals-box { margin-top: 16px; border-top: 2px solid var(--border); padding-top: 12px; }
    .totals-row { display: flex; justify-content: flex-end; gap: 10px; font-size: 13px; margin-bottom: 6px; }
    .totals-row.genel { font-size: 16px; font-weight: 800; color: var(--success); border-top: 1px solid var(--border); padding-top: 8px; }

    @media (max-width: 900px) { .panels-container { flex-direction: column; } .panel-left { max-width: 100%; } }
</style>

<form id="faturaForm" method="POST" action="<?= BASE_URL ?>/alis/kaydet">

<div class="top-action-row">
  <button type="submit" name="belge_tipi" value="siparis" class="top-btn btn-proforma"><i class="fa-solid fa-cloud-arrow-up"></i> Proforma/Sipariş Kaydet</button>
  <button type="submit" name="belge_tipi" value="irsaliye" class="top-btn btn-irsaliye"><i class="fa-solid fa-truck"></i> İrsaliye Kaydet</button>
  <button type="submit" name="belge_tipi" value="alis" class="top-btn btn-fatura"><i class="fa-solid fa-bolt"></i> Fatura Kaydet</button>
  <a href="<?= BASE_URL ?>/alis" class="top-btn btn-geridon"><i class="fa-solid fa-reply"></i> Geri Dön</a>
</div>

<?php if (!empty($flash)): ?>
  <div style="background:<?= ($flash['tip'] ?? '') === 'success' ? 'rgba(46,204,113,.15)' : 'rgba(231,76,60,.15)' ?>;border:1px solid <?= ($flash['tip'] ?? '') === 'success' ? 'rgba(46,204,113,.28)' : 'rgba(231,76,60,.28)' ?>;color:var(--<?= ($flash['tip'] ?? '') === 'success' ? 'success' : 'danger' ?>);padding:12px 18px;border-radius:8px;margin-bottom:14px;font-size:13px;">
    <i class="fa-solid fa-<?= ($flash['tip'] ?? '') === 'success' ? 'check-circle' : 'circle-exclamation' ?>"></i> <?= htmlspecialchars($flash['mesaj'] ?? '') ?>
  </div>
<?php endif; ?>

<?php if (!empty($hatalar['kaynak_irsaliye_id'])): ?>
  <div style="background:rgba(231,76,60,.15);border:1px solid rgba(231,76,60,.28);color:var(--danger);padding:12px 18px;border-radius:8px;margin-bottom:14px;font-size:13px;">
    <i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($hatalar['kaynak_irsaliye_id']) ?>
  </div>
<?php endif; ?>

<?php if (!empty($acikIrsaliyeler)): ?>
<div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; background:rgba(76,162,218,.12); border:1px solid rgba(76,162,218,.3); border-radius:6px; padding:10px 14px; margin-bottom:14px;">
  <i class="fa-solid fa-truck-fast" style="color:#4ca2da;"></i>
  <label for="irsaliyeDoldurSel" style="font-size:12.5px;font-weight:600;color:var(--text2);white-space:nowrap;">Faturalandırılmamış irsaliyeden doldur:</label>
  <select id="irsaliyeDoldurSel" class="fi" style="max-width:340px;flex:none;">
    <option value="">— seçiniz —</option>
    <?php foreach ($acikIrsaliyeler as $ir): ?>
      <option value="<?= (int)$ir['id'] ?>" <?= (int)($presetKaynakIrsaliyeId ?? 0) === (int)$ir['id'] ? 'selected' : '' ?>>
        <?= htmlspecialchars($ir['fatura_no']) ?> — <?= htmlspecialchars($ir['cari_unvan']) ?> (<?= date('d.m.Y', strtotime($ir['fatura_tarihi'])) ?>)
      </option>
    <?php endforeach; ?>
  </select>
  <span style="font-size:11px;color:var(--muted);">seçilince kalemler ve tedarikçi otomatik dolar; stok tekrar hareket ettirilmez — yalnızca "Fatura Kaydet" ile kullanın</span>
</div>
<?php endif; ?>
<input type="hidden" name="kaynak_irsaliye_id" id="kaynakIrsaliyeIdHidden" value="<?= (int)($presetKaynakIrsaliyeId ?? 0) ?: '' ?>">

<div class="panels-container">
  <!-- Left Panel -->
  <div class="panel panel-left">
    <?php 
      $displayTitle = 'TEDARİKÇİ SEÇİN';
      if (isset($cari) && $cari) $displayTitle = $cari['unvan'];
      elseif (!empty($tedarikciAdi)) $displayTitle = $tedarikciAdi;
    ?>
    <div class="p-header" id="phMusteri"><?= htmlspecialchars($displayTitle) ?></div>
    <div class="p-body">
      <div class="fg">
        <label>Tedarikçi</label>
        <div style="position:relative; flex:1;">
          <input type="text" id="musteriAraInput" class="fi" placeholder="tedarikçi ara..." autocomplete="off" value="<?= htmlspecialchars($cari['unvan'] ?? $tedarikciAdi ?? '') ?>">
          <div class="ms-dropdown" id="msDrop"></div>
        </div>
      </div>
      <input type="hidden" name="cari_id" id="cariIdHidden" value="<?= $cari['id'] ?? '' ?>">

      <div class="fg">
        <label>Fatura No</label>
        <input type="text" name="fatura_no" class="fi" value="<?= $val('fatura_no', $faturaNo) ?>">
        <!-- Ön-doldurulan numara: elle değiştirilip değiştirilmediğini ayırt etmek
             için sunucuya birlikte gönderilir (bkz. Fatura::belgeNoCozumle). -->
        <input type="hidden" name="fatura_no_oto" value="<?= htmlspecialchars($faturaNo, ENT_QUOTES) ?>">
      </div>

      <div class="fg">
        <label>Tarihi</label>
        <input type="date" name="fatura_tarihi" class="fi" value="<?= $val('fatura_tarihi', $bugun) ?>">
      </div>

      <div class="fg">
        <label>Depo</label>
        <select name="depo_id" class="fi">
          <?php foreach (($depolar ?? []) as $d): ?>
            <option value="<?= (int)$d['id'] ?>" <?= (int)($eski['depo_id'] ?? 1) === (int)$d['id'] ? 'selected' : '' ?>><?= htmlspecialchars($d['ad']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="fg">
        <label>Para Birimi</label>
        <select name="para_birimi" id="paraBirimiSel" class="fi" onchange="paraBirimiDegisti()">
          <?php foreach (['TRY','USD','EUR','GBP'] as $pb): ?>
            <option value="<?= $pb ?>" <?= ($eski['para_birimi'] ?? 'TRY') === $pb ? 'selected' : '' ?>><?= $pb ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="fg" id="kurAlani" style="display:none;">
        <label>Kur</label>
        <input type="number" name="kur" id="kurInput" class="fi" step="0.0001" min="0.0001"
               value="<?= $val('kur', '') ?>" placeholder="1 birim = ? TL">
      </div>
      <?php if (!empty($hatalar['kur'])): ?>
        <div class="fg"><label></label><span style="color:#ef4444;font-size:12px;"><?= htmlspecialchars($hatalar['kur']) ?></span></div>
      <?php endif; ?>

      <div class="fg">
        <label>Açıklama</label>
        <textarea name="aciklama" class="fi" style="min-height:80px;"><?= $val('aciklama') ?></textarea>
      </div>
    </div>
  </div>

  <!-- Right Panel -->
  <div class="panel panel-right">
    <div class="p-header">ALINAN ÜRÜNLER</div>
    <div class="p-body">
      <div style="position:relative; margin-bottom:12px;">
        <input type="text" id="urunAraInput" class="fi" placeholder="Ürün adı veya kodu ile arayın...">
        <div class="ms-dropdown" id="urunDrop"></div>
      </div>

      <div style="overflow-x: auto;">
        <table class="kalemler-tablo" style="min-width:680px;">
          <thead>
            <tr>
              <th style="width:23%;">Ürün / Hizmet</th>
              <th style="width:130px;">Miktar</th>
              <th style="width:95px;">Birim</th>
              <th style="width:110px;">Fiyat</th>
              <th style="width:50px;">KDV</th>
              <th class="td-r" style="width:100px;">Toplam</th>
              <th style="width:30px;"></th>
            </tr>
          </thead>
          <tbody id="kalemlerBody">
            <tr id="emptyRow"><td colspan="7" style="text-align:center; padding:30px; color:var(--muted);">Ürün eklemek için yukarıdan arama yapın.</td></tr>
          </tbody>
        </table>
      </div>

      <div class="totals-box" id="totalsBox" style="display:none;">
        <div class="totals-row"><span>Ara Toplam:</span> <span id="tAra">0,00 ₺</span></div>
        <div class="totals-row"><span>KDV:</span> <span id="tKdv">0,00 ₺</span></div>
        <div class="totals-row genel"><span>GENEL TOPLAM:</span> <span id="tGenel">0,00 ₺</span></div>
        <div class="totals-row" id="tlKarsiligiRow" style="display:none;font-size:12px;color:var(--muted);"><span>TL Karşılığı:</span> <span id="tTlKarsiligi">0,00 ₺</span></div>
      </div>
    </div>
  </div>
</div>
</form>

<script>
(function() {
  const BASE = '<?= BASE_URL ?>';
  const msInput = document.getElementById('musteriAraInput'), msDrop = document.getElementById('msDrop');
  const urunInput = document.getElementById('urunAraInput'), urunDrop = document.getElementById('urunDrop');
  const tbody = document.getElementById('kalemlerBody'), emptyRow = document.getElementById('emptyRow');
  let sayac = 0;

  function escHtml(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }
  /* Ürün/kalem KDV oranını güvenle çöz: %0 GEÇERLİ bir orandır, "değer yok"
     demek değil. `deger || 20` kısayolu 0'ı da düşürüp her zaman 20'ye
     kayardı. Ayrıca ürünün KENDİ alış KDV oranı (alis_kdv_orani) yerine
     yanlışlıkla satış KDV oranı (kdv_orani) kullanılıyordu — ürün aramasından
     yeni eklenen satırlar için önce alis_kdv_orani'ye bakılır; mevcut bir
     faturadan yüklenen kalemlerde (mevcutKalemler) bu alan hiç yok, o zaman
     kalemin kendi kayıtlı kdv_orani'sine düşülür. İlk tanımlı (undefined/
     null/boş olmayan) değer kullanılır, hiçbiri yoksa varsayılana düşülür. */
  function kdvOraniCoz(...degerler) {
    for (const d of degerler) {
      if (d !== undefined && d !== null && d !== '') return parseFloat(d);
    }
    return 20;
  }
  const BIRIM_LISTESI = ['Adet','Ay','Bağ','Bidon','Boy','Cc','Cilt','Cm','Cm2','Çift','Çuval','Dakika','Dekar','Desi','Deste','Dilim','Dönem','Düzine','Galon','Gram','Gross','Grup','Gün','Hektar','Ibc','Karat','Kasa','Kavanoz','Kilogram','Kilometre','Kişi','Koçan','Koli','Kontör','Kova','Kutu','Kwatt','Kwh','Libre','Litre','Makara','Metre','Metre2','Metre3','Metretül','Mililitre','Milimetre','Mwh','Paket','Palet','Porsiyon','Puan','Rulo','Saat','Saniye','Santilitre','Sayfa','Seans','Servis','Set','Sqft2','Sütun/Cm','Şişe','Tabaka','Takım','Teneke','Tepsi','Test','Tır','Ton','Top','Torba','Ünite','Varil','Viyol','Yard','Yıl'];
  function birimSecenekleriHtml(secili) {
    secili = secili || 'Adet';
    let opts = BIRIM_LISTESI.includes(secili) ? '' : `<option value="${escHtml(secili)}" selected>${escHtml(secili)}</option>`;
    opts += BIRIM_LISTESI.map(b => `<option value="${b}"${b === secili ? ' selected' : ''}>${b}</option>`).join('');
    return opts;
  }

  const paraBirimiSel = document.getElementById('paraBirimiSel');
  const kurAlani = document.getElementById('kurAlani');
  const kurInput = document.getElementById('kurInput');
  window.paraBirimiDegisti = function() {
    const doviz = paraBirimiSel.value !== 'TRY';
    kurAlani.style.display = doviz ? '' : 'none';
    kurInput.required = doviz;
    if (!doviz) kurInput.value = '';
    if (typeof hesapla === 'function') hesapla();
  };
  kurInput.addEventListener('input', () => { if (typeof hesapla === 'function') hesapla(); });

  // Autocomplete helpers
  msInput.addEventListener('input', e => {
    const q = e.target.value.trim(); if(q.length<2) return msDrop.classList.remove('open');
    fetch(BASE + '/tedarikci/tedarikciBul?q=' + encodeURIComponent(q))
      .then(r => r.json()).then(data => {
        msDrop.innerHTML = '';
        data.forEach(m => {
          const d = document.createElement('div'); d.className='ms-item'; d.textContent=m.unvan;
          d.onclick = () => { document.getElementById('cariIdHidden').value=m.id; msInput.value=m.unvan; document.getElementById('phMusteri').textContent=m.unvan.toUpperCase(); msDrop.classList.remove('open'); };
          msDrop.appendChild(d);
        });
        msDrop.classList.add('open');
      });
  });

  urunInput.addEventListener('input', e => {
    const q = e.target.value.trim(); if(q.length<2) return urunDrop.classList.remove('open');
    fetch(BASE + '/satis/urunBul?q=' + encodeURIComponent(q))
      .then(r => r.json()).then(data => {
        urunDrop.innerHTML = '';
        data.forEach(u => {
          const d = document.createElement('div'); d.className='ms-item'; d.textContent=u.ad;
          d.onclick = () => { kalemEkle(u); urunInput.value=''; urunDrop.classList.remove('open'); };
          urunDrop.appendChild(d);
        });
        urunDrop.classList.add('open');
      });
  });

  function kalemEkle(u) {
    emptyRow.style.display = 'none';
    document.getElementById('totalsBox').style.display = 'block';
    const id = sayac++;
    const tr = document.createElement('tr');
    tr.id = 'k-' + id;
    const koliIci = parseFloat(u.koli_ici_adet || 0);
    tr.dataset.koliIciAdet = koliIci;
    tr.innerHTML = `
      <td><input type="hidden" name="kalem_urun_id[]" value="${u.id}"><input type="text" name="kalem_urun_adi[]" class="fi" style="padding:4px;" value="${u.ad}"></td>
      <td class="td-miktar">
        <input type="number" name="kalem_miktar[]" class="fi" style="padding:4px;width:56px;" value="1" step="any" oninput="hesapla()">
        <input type="hidden" name="kalem_giris_tipi[]" value="${u.birim === 'Koli' && koliIci > 0 ? 'koli' : 'adet'}">
        ${koliIci > 0 ? `<div class="koli-hint" style="font-size:10px;color:var(--muted);margin-top:2px;display:none;white-space:nowrap;"></div>` : ''}
      </td>
      <td><select name="kalem_birim[]" class="fi" style="padding:4px;" onchange="birimDegisti(this)">${birimSecenekleriHtml(u.birim)}</select></td>
      <td><input type="number" name="kalem_birim_fiyat[]" class="fi" style="padding:4px;" value="${u.alis_fiyati || 0}" step="any" oninput="hesapla()"></td>
      <td><input type="number" name="kalem_kdv_orani[]" class="fi" style="padding:4px;" value="${kdvOraniCoz(u.alis_kdv_orani, u.kdv_orani)}" oninput="hesapla()"></td>
      <td class="td-r" id="top-${id}" style="font-weight:700;">0,00 ₺</td>
      <td><button type="button" class="btn-sil" onclick="this.closest('tr').remove(); hesapla();">×</button></td>
    `;
    tbody.appendChild(tr);
    hesapla();
  }

  /* ══════════════════════════════════════
     İRSALİYEDEN DOLDUR
     Mal irsaliye ile teslim alınırken zaten depoya girdiği için, buradan
     doldurulan faturada stok sunucu tarafında (Fatura::stokHareketPlani())
     bir daha hareket ettirilmez — bu yalnızca kalemleri/tedarikçiyi kopyalar.
  ══════════════════════════════════════ */
  const irsaliyeSel = document.getElementById('irsaliyeDoldurSel');
  const kaynakIrsaliyeHid = document.getElementById('kaynakIrsaliyeIdHidden');
  const cariIdHidden = document.getElementById('cariIdHidden');
  const phMusteri = document.getElementById('phMusteri');

  function kalemleriTemizle() {
    tbody.querySelectorAll('tr:not(#emptyRow)').forEach(tr => tr.remove());
    emptyRow.style.display = '';
    document.getElementById('totalsBox').style.display = 'none';
  }

  function irsaliyedenDoldur(id) {
    if (!id) return;
    fetch(BASE + '/alis/irsaliye-getir/' + encodeURIComponent(id))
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
          cariIdHidden.value = data.cari_id;
          msInput.value = data.cari_unvan || '';
          phMusteri.textContent = (data.cari_unvan || 'TEDARİKÇİ SEÇİN').toUpperCase();
        }
        (data.kalemler || []).forEach(k => {
          kalemEkle(k);
          const tr = tbody.lastElementChild;
          if (!tr) return;
          const miktarInput = tr.querySelector('[name="kalem_miktar[]"]');
          if (miktarInput) miktarInput.value = k.miktar || 1;
        });
        hesapla();
        kaynakIrsaliyeHid.value = id;
      })
      .catch(() => alert('İrsaliye getirilirken ağ hatası oluştu.'));
  }

  if (irsaliyeSel) {
    irsaliyeSel.addEventListener('change', function () { irsaliyedenDoldur(this.value); });
    <?php if (!empty($presetKaynakIrsaliyeId)): ?>
    irsaliyedenDoldur('<?= (int)$presetKaynakIrsaliyeId ?>');
    <?php endif; ?>
  }

  /* Birim seçimi "Koli" olduğunda (ve ürünün koli içi adedi tanımlıysa) miktar
     alanı otomatik olarak koli bazlı sayılır — ayrı bir "Adet/Koli" seçici
     tutmak yerine tek alan (Birim) üzerinden yönetilir. */
  window.birimDegisti = function(birimSel) {
    const tr = birimSel.closest('tr');
    if (!tr) return;
    const girisTipiEl = tr.querySelector('[name="kalem_giris_tipi[]"]');
    const koliIci     = parseFloat(tr.dataset.koliIciAdet || '0');
    if (girisTipiEl) {
      girisTipiEl.value = (birimSel.value === 'Koli' && koliIci > 0) ? 'koli' : 'adet';
    }
    hesapla();
  };

  window.hesapla = function() {
    let ara = 0, kdv = 0;
    tbody.querySelectorAll('tr:not(#emptyRow)').forEach(tr => {
      const mGirilen = parseFloat(tr.querySelector('[name="kalem_miktar[]"]').value) || 0;
      const girisTipiEl = tr.querySelector('[name="kalem_giris_tipi[]"]');
      const girisTipi = girisTipiEl ? girisTipiEl.value : 'adet';
      const koliIci = parseFloat(tr.dataset.koliIciAdet || '0');
      const m = (girisTipi === 'koli' && koliIci > 0) ? mGirilen * koliIci : mGirilen;
      const f = parseFloat(tr.querySelector('[name="kalem_birim_fiyat[]"]').value) || 0;
      const k = parseFloat(tr.querySelector('[name="kalem_kdv_orani[]"]').value) || 0;
      const lAra = m * f; const lKdv = lAra * (k/100);
      ara += lAra; kdv += lKdv;
      const satirSembol = paraBirimiSel.value === 'TRY' ? '₺' : paraBirimiSel.value;
      tr.querySelector('.td-r').textContent = (lAra + lKdv).toLocaleString('tr-TR', {minimumFractionDigits:2}) + ' ' + satirSembol;

      const hint = tr.querySelector('.koli-hint');
      if (hint) {
        if (girisTipi === 'koli' && koliIci > 0) {
          hint.textContent = '= ' + m.toLocaleString('tr-TR', {maximumFractionDigits: 3}) + ' adet';
          hint.style.display = 'block';
        } else {
          hint.style.display = 'none';
        }
      }
    });
    const sembol = paraBirimiSel.value === 'TRY' ? '₺' : paraBirimiSel.value;
    document.getElementById('tAra').textContent = ara.toLocaleString('tr-TR', {minimumFractionDigits:2}) + ' ' + sembol;
    document.getElementById('tKdv').textContent = kdv.toLocaleString('tr-TR', {minimumFractionDigits:2}) + ' ' + sembol;
    document.getElementById('tGenel').textContent = (ara + kdv).toLocaleString('tr-TR', {minimumFractionDigits:2}) + ' ' + sembol;

    const tlRow = document.getElementById('tlKarsiligiRow');
    if (paraBirimiSel.value !== 'TRY') {
      const kur = parseFloat(kurInput.value) || 0;
      document.getElementById('tTlKarsiligi').textContent = ((ara + kdv) * kur).toLocaleString('tr-TR', {minimumFractionDigits:2}) + ' ₺';
      tlRow.style.display = '';
    } else {
      tlRow.style.display = 'none';
    }
  };

  paraBirimiDegisti();
})();
</script>