<?php
/**
 * View: depolar/sayim.php
 */
?>
<style>
  .page-container { padding: 20px; min-height: 100vh; }
  .sayim-card { background: var(--card-bg); border: 1px solid var(--border); border-radius: 4px; overflow: hidden; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
  .sayim-header { background: #1e293b; color: #fff; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
  .sayim-title { font-size: 15px; font-weight: 700; }
  
  .sayim-table { width: 100%; min-width: 520px; border-collapse: collapse; }
  .sayim-table th { background: var(--surface-2); padding: 12px 15px; border-bottom: 2px solid var(--border); text-align: left; font-size: 12px; font-weight: 600; color: var(--text2); white-space: nowrap; }
  .sayim-table td { padding: 10px 15px; border-bottom: 1px solid var(--border); font-size: 13px; vertical-align: middle; }
  
  .input-sayim { width: 100px; padding: 6px 10px; border: 1px solid var(--border2); border-radius: 4px; outline: none; font-weight: 700; text-align: center; color: var(--info); }
  .input-sayim:focus { border-color: #0369a1; box-shadow: 0 0 0 3px rgba(3,105,161,0.16); }
  
  .btn-save { background: #15803d; color: #fff; border: none; padding: 10px 20px; border-radius: 6px; font-size: 13.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; }
  .btn-save:hover { background: #166534; }
  
  .info-box { background: rgba(59,130,246,.15); color: var(--info); border: 1px solid rgba(59,130,246,.28); padding: 14px; border-radius: 6px; margin-bottom: 16px; font-size: 13px; }
  @media (max-width: 767.98px) {
    .page-container { padding: 0; min-height: 0; }
    .sayim-header { padding: 12px; }
    .sayim-header .btn-save { width: 100%; justify-content: center; }
  }
</style>

<div class="page-container">
  <div class="info-box">
    <i class="fa-solid fa-circle-info" style="margin-right:8px;"></i>
    <b>Nasıl Yapılır?</b> Depodaki fiziksel ürünleri sayın ve "Sayım Miktarı" sütununa yazın. 
    Kaydettiğinizde, sistemdeki miktar ile girdiğiniz miktar arasındaki fark otomatik olarak stok girişi veya çıkışı olarak işlenecektir.
  </div>

  <form action="<?= BASE_URL ?>/depo/sayimKaydet/<?= $depo['id'] ?>" method="POST">
    <div class="sayim-card">
      <div class="sayim-header">
        <div class="sayim-title"><?= htmlspecialchars($depo['ad']) ?> - Stok Sayımı</div>
        <button type="submit" class="btn-save">
          <i class="fa-solid fa-check"></i> Sayımı Kaydet ve Stokları Güncelle
        </button>
      </div>
      
      <div class="table-wrap">
      <table class="sayim-table">
        <thead>
          <tr>
            <th>Ürün Adı</th>
            <th>Stok Kodu</th>
            <th style="width:150px; text-align:center;">Sistemdeki Miktar</th>
            <th style="width:150px; text-align:center;">Sayım Miktarı</th>
            <th>Birim</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($stoklar)): ?>
            <tr><td colspan="5" style="text-align:center; padding:30px; color:var(--muted);">Bu depoda sayılacak ürün bulunamadı.</td></tr>
          <?php else: ?>
            <?php foreach ($stoklar as $s): ?>
              <tr>
                <td style="font-weight:600;"><?= htmlspecialchars($s['urun_adi']) ?></td>
                <td style="color:var(--muted); font-size:12px;"><?= htmlspecialchars($s['stok_kodu'] ?: '-') ?></td>
                <td style="text-align:center; color:var(--muted);">
                  <?= number_format($s['miktar'], 0) ?>
                </td>
                <td style="text-align:center;">
                  <input type="number" name="sayim[<?= $s['urun_id'] ?>]" class="input-sayim" value="<?= (int)$s['miktar'] ?>" min="0" step="1">
                </td>
                <td style="color:var(--muted);"><?= htmlspecialchars($s['birim']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
      </div>
      
      <div style="padding:16px; display:flex; align-items:center; justify-content:flex-end; gap:14px; flex-wrap:wrap; background:var(--surface-2); border-top:1px solid var(--border);">
        <a href="<?= BASE_URL ?>/depo/detay/<?= $depo['id'] ?>" style="color:var(--text2); font-size:13px; text-decoration:none; font-weight:600;">Vazgeç</a>
        <button type="submit" class="btn-save">
          <i class="fa-solid fa-check"></i> Sayımı Kaydet ve Stokları Güncelle
        </button>
      </div>
    </div>
  </form>
</div>
