<?php
$pageTitle = $pageTitle ?? 'Fatura Yazdır';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle) ?></title>
  <?= SiteIkon::etiketler() ?>
  <style>
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #eef2f7; color: #111827; font-family: Arial, Helvetica, sans-serif; }
    .print-shell { min-height: 100vh; padding: 18px; }
    .print-toolbar { width: 190mm; max-width: 100%; margin: 0 auto 12px; display: flex; justify-content: flex-end; gap: 8px; }
    .print-toolbar button, .print-toolbar a { border: 0; border-radius: 6px; padding: 9px 13px; font-size: 13px; font-weight: 700; cursor: pointer; text-decoration: none; }
    .print-toolbar button { background: #111827; color: #fff; }
    .print-toolbar a { background: #64748b; color: #fff; }
    @page { size: A4 portrait; margin: 10mm; }
    @media print {
      html, body { width: auto !important; height: auto !important; min-height: 0 !important; background: #fff !important; overflow: visible !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
      .print-shell { min-height: 0 !important; padding: 0 !important; }
      .print-toolbar, .no-print { display: none !important; }
      .invoice-print-area { width: 100% !important; max-width: none !important; margin: 0 !important; padding: 0 !important; border: 0 !important; box-shadow: none !important; border-radius: 0 !important; }
    }
  </style>
</head>
<body>
  <div class="print-shell">
    <div class="print-toolbar no-print">
      <a href="javascript:window.close()">Kapat</a>
      <button type="button" onclick="window.print()">Yazdır</button>
    </div>
    <?= $content ?>
  </div>
  <script>
    window.addEventListener('load', function () {
      setTimeout(function () { window.print(); }, 250);
    });
  </script>
</body>
</html>
