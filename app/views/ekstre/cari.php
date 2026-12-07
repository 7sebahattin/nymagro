<?php
$cari = $cari ?? [];
$cariTip = $cariTip ?? 'musteri';
$rows = $rows ?? [];
$baslangic = $baslangic ?? date('Y-m-d', strtotime('-1 year'));
$bitis = $bitis ?? date('Y-m-d');
$toplamBorc = (float)($toplamBorc ?? 0);
$toplamAlacak = (float)($toplamAlacak ?? 0);
$bakiye = (float)($bakiye ?? 0);
$backUrl = BASE_URL . '/' . ($cariTip === 'musteri' ? 'musteri' : 'tedarikci') . '/detay/' . (int)($cari['id'] ?? 0);
$currentUrl = BASE_URL . '/ekstre/cari/' . $cariTip . '/' . (int)($cari['id'] ?? 0);
$excelUrl = BASE_URL . '/ekstre/excel/' . $cariTip . '/' . (int)($cari['id'] ?? 0) . '?baslangic=' . urlencode($baslangic) . '&bitis=' . urlencode($bitis);

$firmaAdi = (string)($firmaAdi ?? APP_NAME);

$money = static fn($value): string => number_format((float)$value, 2, ',', '.');
$dateTr = static function($value): string {
    if (empty($value)) return '';
    $ts = strtotime((string)$value);
    return $ts ? date('d.m.Y', $ts) : '';
};
?>

<style>
.ext-page{min-height:calc(100vh - 104px);padding-bottom:24px}
.ext-back{display:inline-flex;align-items:center;gap:8px;background:#0369a1;color:#fff;text-decoration:none;border-radius:8px;padding:9px 15px;font-weight:700;font-size:13.5px;box-shadow:0 2px 8px rgba(3,105,161,.22);margin-bottom:18px;transition:filter .15s}
.ext-back:hover{color:#fff;filter:brightness(1.08)}
.ext-panel{border-radius:var(--radius);overflow:hidden;border:1px solid var(--border);background:var(--card-bg);box-shadow:var(--shadow-card)}
.ext-head{background:#1e3a5f;color:#fff;padding:15px 20px;font-size:14.5px;font-weight:700;letter-spacing:.02em;text-transform:uppercase}
.ext-filter{display:flex;align-items:center;justify-content:center;gap:10px;padding:16px 20px;flex-wrap:wrap;border-bottom:1px solid var(--border)}
.ext-filter label{font-size:13.5px;font-weight:600;color:var(--text2);margin-right:6px}
.ext-filter input{height:38px;border:1px solid var(--border2);border-radius:7px;padding:6px 12px;min-width:170px;color:var(--text);font-size:13.5px}
.ext-filter span{height:38px;display:inline-flex;align-items:center;border:1px solid var(--border2);border-radius:7px;padding:0 12px;color:var(--text2);font-weight:600;background:var(--surface-2)}
.ext-filter button{height:38px;border:0;border-radius:7px;background:#c81e1e;color:#fff;font-weight:700;padding:0 16px;font-size:13.5px;cursor:pointer;transition:filter .15s}
.ext-filter button:hover{filter:brightness(1.08)}
.ext-summary{display:grid;grid-template-columns:repeat(3,minmax(180px,1fr));gap:18px;padding:18px 20px}
.ext-card{min-height:74px;border-radius:10px;color:#fff;display:grid;grid-template-columns:68px 1fr;align-items:center;overflow:hidden;box-shadow:0 3px 10px rgba(0,0,0,.14);position:relative;transition:transform .22s cubic-bezier(.22,.61,.36,1),box-shadow .22s ease,filter .22s ease;will-change:transform}
.ext-card:hover{transform:translateY(-4px) scale(1.028);box-shadow:0 14px 28px rgba(0,0,0,.28);filter:brightness(1.05);z-index:2}
.ext-card i{font-size:28px;text-align:center;color:rgba(255,255,255,.95);transition:transform .22s ease}
.ext-card:hover i{transform:scale(1.08)}
.ext-card-body{text-align:center;padding:10px 18px 10px 0}
.ext-card-title{font-size:12.5px;font-weight:700;letter-spacing:.02em;opacity:.96;margin-bottom:4px}
.ext-card-value{font-size:20px;font-weight:700;font-variant-numeric:tabular-nums;letter-spacing:-.01em}
.ext-red{background:#c81e1e}.ext-blue{background:#0369a1}.ext-green{background:#047857}
.ext-tools{display:flex;gap:10px;padding:0 20px 18px;flex-wrap:wrap}
.ext-tool{border:0;border-radius:7px;color:#fff;font-weight:700;font-size:13px;padding:9px 14px;box-shadow:0 2px 8px rgba(15,23,42,.15);text-decoration:none;display:inline-flex;align-items:center;gap:6px;cursor:pointer;transition:filter .15s}
.ext-tool:hover{color:#fff;filter:brightness(1.08)}.ext-tool.green{background:#15803d}.ext-tool.orange{background:#b45309}.ext-tool.dark{background:#334155}
.ext-table-wrap{padding:0 20px 22px;overflow:auto}
.ext-table{width:100%;border-collapse:collapse;min-width:980px;font-size:13.5px;font-variant-numeric:tabular-nums}
.ext-table th{background:var(--surface-2);color:var(--text);border:1px solid var(--border);border-bottom:2px solid var(--border2);font-weight:700;font-size:12.5px;text-align:left;padding:11px 12px;white-space:nowrap}
.ext-table td{border:1px solid var(--border);color:var(--text);padding:11px 12px;vertical-align:middle;line-height:1.45}
.ext-table tbody tr:hover td{background:var(--surface-2)}
.ext-table .num{text-align:right;white-space:nowrap;font-weight:600}
.ext-empty{text-align:center;color:var(--muted);padding:26px;font-size:14px}
.ext-print-head{display:none}
.ext-tool.wa{background:#15803d}
.ext-tool:disabled{opacity:.7;cursor:wait}
/* WhatsApp görseli: ekran dışında, açık temalı ekstre kartı (html2canvas ile resme çevrilir) */
.ext-share{position:fixed;left:-20000px;top:0;width:960px;background:#fff;color:#0f172a;padding:28px 28px 22px;font-family:inherit;box-sizing:border-box}
.ext-share-top{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;border-bottom:3px solid #1e3a5f;padding-bottom:14px;margin-bottom:16px}
.ext-share-firma{font-size:13px;font-weight:800;color:#1e3a5f;text-transform:uppercase;letter-spacing:.3px}
.ext-share-title{font-size:20px;font-weight:800;color:#0f172a;margin-top:4px}
.ext-share-cari{font-size:15px;font-weight:700;color:#1e293b;margin-top:2px}
.ext-share-meta{text-align:right;font-size:12.5px;color:#334155;line-height:1.6;white-space:nowrap}
.ext-share-meta b{color:#0f172a}
.ext-share-sum{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:16px}
.ext-share-sum div{border-radius:8px;color:#fff;padding:11px 12px;text-align:center}
.ext-share-sum small{display:block;font-size:11.5px;font-weight:700;opacity:.96}
.ext-share-sum strong{display:block;font-size:18px;font-weight:700;margin-top:2px}
.ext-share .ext-table{min-width:0;width:100%;font-size:12.5px}
.ext-share .ext-table th{background:#e8f0f8;color:#0f172a;border:1px solid #cbd5e1;padding:8px 10px}
.ext-share .ext-table td{background:#fff;color:#0f172a;border:1px solid #cbd5e1;padding:8px 10px}
.ext-share .ext-table tbody tr:nth-child(even) td{background:#f8fafc}
.ext-share .ext-table tbody tr:last-child td{font-weight:700}
.ext-share-foot{display:flex;justify-content:space-between;font-size:11.5px;color:#475569;margin-top:12px}
/* Önizleme penceresi */
.ext-wa-modal{position:fixed;inset:0;background:rgba(2,6,23,.72);z-index:2000;display:none;align-items:center;justify-content:center;padding:16px}
.ext-wa-modal.open{display:flex}
.ext-wa-box{background:var(--ink);color:var(--text);border:1px solid var(--border2);border-radius:12px;width:min(760px,100%);max-height:calc(100vh - 32px);display:flex;flex-direction:column;overflow:hidden}
.ext-wa-head{display:flex;justify-content:space-between;align-items:center;padding:13px 16px;border-bottom:1px solid var(--border);font-weight:700;color:var(--text)}
.ext-wa-head i{color:var(--success)}
.ext-wa-close{background:none;border:0;color:var(--text2);font-size:22px;line-height:1;cursor:pointer}
.ext-wa-body{padding:14px 16px;overflow:auto}
.ext-wa-body img{width:100%;border:1px solid var(--border);border-radius:6px;background:#fff}
.ext-wa-note{font-size:12.5px;color:var(--muted);margin-top:10px}
.ext-wa-foot{display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap;padding:12px 16px;border-top:1px solid var(--border)}
@media(max-width:760px){
  .ext-filter{justify-content:flex-start}.ext-filter input{min-width:0;width:calc(50% - 24px)}
  .ext-summary{grid-template-columns:1fr;gap:12px}.ext-tools{gap:8px}.ext-tool{flex:1;text-align:center;justify-content:center}
}
@media print{
  @page{size:A4 landscape;margin:8mm}
  html,body{display:block!important;background:#fff!important;height:auto!important;min-height:0!important;overflow:visible!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
  .sidebar,.top-bar,.mobile-topbar,.bottom-nav,.bnav-more-panel,.bnav-overlay,.ext-back,.ext-head,.ext-filter,.ext-summary,.ext-tools,.ext-share,.ext-wa-modal{display:none!important}
  .main-wrap,.page-content{display:block!important;margin:0!important;padding:0!important;min-height:0!important;width:100%!important;overflow:visible!important}
  .ext-page{background:#fff!important;min-height:0!important;padding:0!important}
  .ext-panel{border:0!important;background:#fff!important;box-shadow:none!important;overflow:visible!important;border-radius:0!important}
  .ext-print-head{display:block!important;margin:0 0 10px!important;padding-bottom:8px!important;border-bottom:2px solid #1e293b!important;color:#111827!important;break-inside:avoid;page-break-inside:avoid}
  .ext-print-head .ext-print-firma{font-size:10px!important;font-weight:700!important;color:#475569!important;text-align:center!important;margin-bottom:2px!important;text-transform:uppercase!important}
  .ext-print-head h1{font-size:15px!important;font-weight:800!important;text-align:center!important;margin:0 0 4px!important;text-transform:uppercase!important;color:#111827!important}
  .ext-print-head .ext-print-range{font-size:10px!important;text-align:center!important;margin:0 0 8px!important;color:#334155!important}
  .ext-print-sum{display:grid!important;grid-template-columns:repeat(3,1fr)!important;gap:8px!important;margin-top:6px!important}
  .ext-print-sum-item{border:1px solid #cbd5e1!important;background:#f8fafc!important;border-radius:4px!important;padding:5px 8px!important;text-align:center!important}
  .ext-print-sum-item small{display:block!important;font-size:8px!important;font-weight:700!important;color:#475569!important}
  .ext-print-sum-item strong{display:block!important;font-size:11px!important;font-weight:800!important;color:#0f172a!important;margin-top:2px!important}
  .ext-table-wrap{padding:0!important;overflow:visible!important}
  .ext-table{width:100%!important;min-width:0!important;font-size:8.5px!important;border-collapse:collapse!important}
  .ext-table thead{display:table-header-group}
  .ext-table tr{break-inside:avoid;page-break-inside:avoid}
  .ext-table th{background:#1e293b!important;color:#fff!important;border:1px solid #1e293b!important;padding:4.5px 5px!important;font-size:8px!important}
  .ext-table td{color:#111827!important;border:1px solid #cbd5e1!important;padding:4px 5px!important;font-size:8px!important}
  .ext-table tbody tr:nth-child(even) td{background:#f8fafc!important}
  .ext-table .num{text-align:right!important;white-space:nowrap!important}
  a[href]::after{content:""!important}
}
</style>

<div class="ext-page">
  <a class="ext-back" href="<?= htmlspecialchars($backUrl) ?>"><i class="fa-solid fa-reply"></i> Geri Dön</a>

  <section class="ext-panel">
    <div class="ext-head"><?= htmlspecialchars($cari['unvan'] ?? '-') ?> HESAP EKSTRESİ</div>

    <form class="ext-filter" method="get" action="<?= htmlspecialchars($currentUrl) ?>">
      <label>Tarih Aralığı</label>
      <input type="date" name="baslangic" value="<?= htmlspecialchars($baslangic) ?>">
      <span>-</span>
      <input type="date" name="bitis" value="<?= htmlspecialchars($bitis) ?>">
      <button type="submit"><i class="fa-solid fa-bolt"></i> Raporu Hazırla</button>
    </form>

    <div class="ext-summary">
      <div class="ext-card ext-red">
        <i class="fa-regular fa-money-bill-1"></i>
        <div class="ext-card-body">
          <div class="ext-card-title">Toplam Borç</div>
          <div class="ext-card-value"><?= $money($toplamBorc) ?></div>
        </div>
      </div>
      <div class="ext-card ext-blue">
        <i class="fa-regular fa-money-bill-1"></i>
        <div class="ext-card-body">
          <div class="ext-card-title">Toplam Alacak</div>
          <div class="ext-card-value"><?= $money($toplamAlacak) ?></div>
        </div>
      </div>
      <div class="ext-card ext-green">
        <i class="fa-regular fa-money-bill-1"></i>
        <div class="ext-card-body">
          <div class="ext-card-title">Bakiye</div>
          <div class="ext-card-value"><?= $money($bakiye) ?></div>
        </div>
      </div>
    </div>

    <div class="ext-tools">
      <a class="ext-tool green" href="<?= htmlspecialchars($excelUrl) ?>"><i class="fa-solid fa-file-excel"></i> Excel</a>
      <button class="ext-tool orange" type="button" onclick="nymYazdir()"><i class="fa-solid fa-print"></i> Yazdır</button>
      <a class="ext-tool dark" href="mailto:?subject=Hesap%20Ekstresi&body=Hesap%20ekstresi%20ektedir."><i class="fa-regular fa-envelope"></i> Gönder</a>
      <button class="ext-tool wa" type="button" id="extWaBtn"><i class="fa-brands fa-whatsapp"></i> WhatsApp Gönder</button>
    </div>

    <div class="ext-table-wrap">
      <div class="ext-print-head">
        <div class="ext-print-firma"><?= htmlspecialchars($firmaAdi) ?></div>
        <h1><?= htmlspecialchars($cari['unvan'] ?? '-') ?> Hesap Ekstresi</h1>
        <div class="ext-print-range">Tarih Aralığı: <?= htmlspecialchars($dateTr($baslangic)) ?> - <?= htmlspecialchars($dateTr($bitis)) ?> | Düzenleme: <?= date('d.m.Y H:i') ?></div>
        <div class="ext-print-sum">
          <div class="ext-print-sum-item"><small>Toplam Borç</small><strong><?= $money($toplamBorc) ?> TL</strong></div>
          <div class="ext-print-sum-item"><small>Toplam Alacak</small><strong><?= $money($toplamAlacak) ?> TL</strong></div>
          <div class="ext-print-sum-item"><small>Bakiye</small><strong><?= $money($bakiye) ?> TL</strong></div>
        </div>
      </div>
      <table class="ext-table">
        <thead>
          <tr>
            <th>Tarih</th>
            <th>Vade</th>
            <th>Hareket</th>
            <th>Belge No</th>
            <th>Açıklama</th>
            <th class="num">Miktar</th>
            <th>Ödeme</th>
            <th class="num">Fiyat</th>
            <th class="num">Borç</th>
            <th class="num">Alacak</th>
            <th class="num">Bakiye</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="11" class="ext-empty">Bu tarih aralığında hareket bulunamadı.</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $row): ?>
              <tr>
                <td><?= htmlspecialchars($dateTr($row['tarih'] ?? '')) ?></td>
                <td><?= htmlspecialchars($dateTr($row['vade'] ?? '')) ?></td>
                <td><?= htmlspecialchars($row['hareket'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['belge_no'] ?? '') ?></td>
                <td><?= htmlspecialchars($row['aciklama'] ?? '') ?></td>
                <td class="num"><?= htmlspecialchars((string)($row['miktar'] ?? '')) ?></td>
                <td><?= htmlspecialchars($row['odeme'] ?? '') ?></td>
                <td class="num"><?= htmlspecialchars((string)($row['fiyat'] ?? '')) ?></td>
                <td class="num"><?= ((float)($row['borc'] ?? 0) !== 0.0) ? $money($row['borc']) : '' ?></td>
                <td class="num"><?= ((float)($row['alacak'] ?? 0) !== 0.0) ? $money($row['alacak']) : '' ?></td>
                <td class="num"><?= $money($row['bakiye'] ?? 0) ?> TL</td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<!-- WhatsApp'a gönderilecek ekstre görseli (ekran dışında çizilir) -->
<div class="ext-share" id="extShare" aria-hidden="true">
  <div class="ext-share-top">
    <div>
      <div class="ext-share-firma"><?= htmlspecialchars($firmaAdi) ?></div>
      <div class="ext-share-title">Cari Hesap Ekstresi</div>
      <div class="ext-share-cari"><?= htmlspecialchars($cari['unvan'] ?? '-') ?></div>
    </div>
    <div class="ext-share-meta">
      Tarih Aralığı: <b><?= htmlspecialchars($dateTr($baslangic)) ?> - <?= htmlspecialchars($dateTr($bitis)) ?></b><br>
      Düzenleme: <b><?= date('d.m.Y H:i') ?></b>
    </div>
  </div>
  <div class="ext-share-sum">
    <div style="background:#c81e1e"><small>Toplam Borç</small><strong><?= $money($toplamBorc) ?> TL</strong></div>
    <div style="background:#0369a1"><small>Toplam Alacak</small><strong><?= $money($toplamAlacak) ?> TL</strong></div>
    <div style="background:#047857"><small>Bakiye</small><strong><?= $money($bakiye) ?> TL</strong></div>
  </div>
  <div id="extShareTable"></div>
  <div class="ext-share-foot">
    <span><?= htmlspecialchars($firmaAdi) ?></span>
    <span>Hata ve unutma müstesnadır.</span>
  </div>
</div>

<div class="ext-wa-modal" id="extWaModal" role="dialog" aria-modal="true" aria-labelledby="extWaTitle">
  <div class="ext-wa-box">
    <div class="ext-wa-head">
      <span id="extWaTitle"><i class="fa-brands fa-whatsapp"></i> WhatsApp ile Gönder</span>
      <button type="button" class="ext-wa-close" data-wa-close aria-label="Kapat">&times;</button>
    </div>
    <div class="ext-wa-body">
      <img id="extWaImg" alt="Hesap ekstresi görseli">
      <div class="ext-wa-note" id="extWaNote"></div>
    </div>
    <div class="ext-wa-foot">
      <button type="button" class="ext-tool dark" id="extWaDownload"><i class="fa-solid fa-download"></i> İndir</button>
      <button type="button" class="ext-tool wa" id="extWaShare"><i class="fa-solid fa-share-nodes"></i> Paylaş</button>
    </div>
  </div>
</div>

<script>
(function () {
  var H2C_URL = 'https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js';
  var info = <?= json_encode([
      'unvan' => (string)($cari['unvan'] ?? ''),
      'firma' => $firmaAdi,
      'aralik' => $dateTr($baslangic) . ' - ' . $dateTr($bitis),
      'bakiye' => $money($bakiye),
      'dosya' => 'Hesap_Ekstresi_' . (trim((string)preg_replace('/[^A-Za-z0-9]+/', '_', strtr((string)($cari['unvan'] ?? ''), ['ç'=>'c','Ç'=>'C','ğ'=>'g','Ğ'=>'G','ı'=>'i','İ'=>'I','ö'=>'o','Ö'=>'O','ş'=>'s','Ş'=>'S','ü'=>'u','Ü'=>'U'])), '_') ?: 'cari') . '_' . $bitis . '.png',
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

  var btn = document.getElementById('extWaBtn');
  var modal = document.getElementById('extWaModal');
  var img = document.getElementById('extWaImg');
  var note = document.getElementById('extWaNote');
  var shareBtn = document.getElementById('extWaShare');
  var blob = null, file = null, objectUrl = null;

  function loadHtml2Canvas() {
    if (window.html2canvas) return Promise.resolve(window.html2canvas);
    return new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = H2C_URL;
      s.onload = function () { window.html2canvas ? resolve(window.html2canvas) : reject(new Error('html2canvas')); };
      s.onerror = function () { reject(new Error('html2canvas yüklenemedi')); };
      document.head.appendChild(s);
    });
  }

  // Ekrandaki tabloyu kopyala; resimde tamamen boş kalan yardımcı sütunları gizle (telefonda okunurluk için).
  function buildTable() {
    var holder = document.getElementById('extShareTable');
    var table = document.querySelector('.ext-table-wrap .ext-table').cloneNode(true);
    var bodyRows = Array.prototype.slice.call(table.tBodies[0].rows);
    var hasData = bodyRows.length && !bodyRows[0].querySelector('.ext-empty');
    if (hasData) {
      [7, 6, 5, 3, 2, 1].forEach(function (col) { // Fiyat, Ödeme, Miktar, Belge No, Hareket, Vade
        var empty = bodyRows.every(function (tr) { return !tr.cells[col] || tr.cells[col].textContent.trim() === ''; });
        if (!empty) return;
        Array.prototype.forEach.call(table.rows, function (tr) { if (tr.cells[col]) tr.deleteCell(col); });
      });
    }
    holder.innerHTML = '';
    holder.appendChild(table);
  }

  function message() {
    return 'Sayın ' + info.unvan + ',\n' + info.aralik + ' tarih aralığına ait hesap ekstreniz ektedir.\n'
      + 'Güncel bakiye: ' + info.bakiye + ' TL\n\n' + info.firma;
  }

  // Telefon/tablet: paylaşım menüsü (WhatsApp'a görsel + mesaj). Bilgisayar: görsel panoya kopyalanır.
  function isMobile() {
    if (navigator.userAgentData && navigator.userAgentData.mobile) return true;
    var ua = navigator.userAgent || '';
    return /Android|iPhone|iPad|iPod|Mobile/i.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
  }

  function canShareFile() {
    if (!isMobile()) return false;
    try { return !!(file && navigator.canShare && navigator.canShare({ files: [file] })); } catch (e) { return false; }
  }

  function download() {
    var a = document.createElement('a');
    a.href = objectUrl;
    a.download = info.dosya;
    document.body.appendChild(a);
    a.click();
    a.remove();
  }

  function copyToClipboard() {
    if (!navigator.clipboard || !window.ClipboardItem) return Promise.resolve(false);
    return navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]).then(function () { return true; }, function () { return false; });
  }

  function openModal() {
    modal.classList.add('open');
    note.textContent = canShareFile()
      ? '"Paylaş" ile açılan menüden WhatsApp\'ı seçip görseli mesajıyla birlikte gönderebilirsiniz.'
      : '"Paylaş" görseli panoya kopyalar; WhatsApp sohbetinde Ctrl+V (Mac: Cmd+V) ile yapıştırıp gönderin.';
  }

  function closeModal() { modal.classList.remove('open'); }

  btn.addEventListener('click', function () {
    var label = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Hazırlanıyor...';
    buildTable();
    loadHtml2Canvas().then(function (h2c) {
      var card = document.getElementById('extShare');
      return h2c(card, {
        scale: 2,
        backgroundColor: '#ffffff',
        useCORS: true,
        logging: false,
        windowWidth: 1200,
        onclone: function (doc) {
          var c = doc.getElementById('extShare');
          c.style.left = '0';
          c.style.top = '0';
          c.style.position = 'absolute';
        }
      });
    }).then(function (canvas) {
      return new Promise(function (resolve, reject) {
        canvas.toBlob(function (b) { b ? resolve(b) : reject(new Error('Görsel oluşturulamadı')); }, 'image/png');
      });
    }).then(function (b) {
      blob = b;
      file = new File([b], info.dosya, { type: 'image/png' });
      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = URL.createObjectURL(b);
      img.src = objectUrl;
      openModal();
    }).catch(function (err) {
      alert('Ekstre görseli oluşturulamadı: ' + (err && err.message ? err.message : err));
    }).finally(function () {
      btn.disabled = false;
      btn.innerHTML = label;
    });
  });

  shareBtn.addEventListener('click', function () {
    if (!canShareFile()) {
      copyToClipboard().then(function (ok) {
        if (!ok) download();
        note.textContent = ok
          ? 'Görsel panoya kopyalandı. WhatsApp sohbetinde Ctrl+V (Mac: Cmd+V) ile yapıştırıp gönderin.'
          : 'Tarayıcı panoya kopyalamaya izin vermedi; görsel indirildi. WhatsApp sohbetine dosyayı ekleyip gönderin.';
      });
      return;
    }
    navigator.share({ files: [file], title: 'Hesap Ekstresi - ' + info.unvan, text: message() })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        // Bazı tarayıcılar metin+dosyayı birlikte kabul etmiyor: yalnızca dosyayla dene.
        return navigator.share({ files: [file] }).catch(function () {});
      });
  });

  document.getElementById('extWaDownload').addEventListener('click', download);
  modal.addEventListener('click', function (e) {
    if (e.target === modal || e.target.closest('[data-wa-close]')) closeModal();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModal(); });
})();
</script>
