<?php
/**
 * Vista imprimible de la Cotización (formato A4, portado de COTIZADOR_FORMATO.html).
 * Todos los datos se muestran como texto estático, listos para PDF/impresión.
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();
require_perm('cotizaciones');
$pdo = db();
$set = settings();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("
    SELECT q.*, c.name client_name, c.contact_name client_contact, c.tax_id client_tax,
           c.email client_email, c.phone client_phone, c.address client_address
    FROM quotations q LEFT JOIN clients c ON q.client_id = c.id
    WHERE q.id = ?
");
$st->execute([$id]);
$q = $st->fetch();

if (!$q) {
    flash_set('err', 'La cotización solicitada no existe.');
    header('Location: cotizaciones.php');
    exit;
}

$its = $pdo->prepare("SELECT * FROM quotation_items WHERE quotation_id = ? ORDER BY sort_order, id");
$its->execute([$id]);
$items = $its->fetchAll();

$cur     = $q['currency'];
$isFact  = $q['status'] === 'Facturado';
$theme   = (int)$q['theme'];
$company = trim(($set['tax_id'] ? 'RUC: ' . $set['tax_id'] . "\n" : '') . $set['email'] . "\n" . ($set['phone'] ? 'Tel: ' . $set['phone'] : ''));
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cotización <?= h($q['number']) ?> - CRM Lite</title>
<link rel="stylesheet" href="assets/css/estilos.css">
<link rel="stylesheet" href="assets/css/documento.css">
</head>
<body class="doc-page">
<?php require __DIR__ . '/_menu.php'; ?>

<div class="no-print" style="max-width:210mm;margin:0 auto 16px;padding:0 16px">
  <?= flash_render() ?>
  <div class="toolbar">
    <div class="group">
      <?= status_badge($q['status']) ?>
      <?php if ($isFact): ?>
        <span class="badge badge-green">Factura: <?= h($q['invoice_number']) ?></span>
      <?php endif; ?>
    </div>
    <div class="group">
      <a class="btn btn-outline" href="cotizaciones.php">Volver</a>
      <a class="btn btn-outline" href="cotizacion-form.php?id=<?= $id ?>">Editar</a>
      <button type="button" class="btn btn-primary" id="btn-pdf" onclick="generatePDF()">Guardar PDF</button>
    </div>
  </div>
</div>

<div id="quote-document" data-theme="<?= $theme ?>">

  <header class="doc-header">
    <div class="logo-box">
      <div class="logo-frame">
        <?php if ($set['logo']): ?>
          <img src="uploads/<?= h($set['logo']) ?>" alt="Logo">
        <?php else: ?>
          <span>&nbsp;</span>
        <?php endif; ?>
      </div>
    </div>

    <div class="header-info">
      <h2 class="doc-title">Cotización</h2>
      <div class="info-rows">
        <div class="info-row">
          <span class="info-label">Nº:</span>
          <span class="info-value"><?= h($q['number']) ?></span>
        </div>
        <div class="info-row">
          <span class="info-label">Fecha:</span>
          <span class="info-value-plain"><?= fdate($q['issue_date']) ?></span>
        </div>
        <?php if ($q['validity'] !== ''): ?>
        <div class="info-row">
          <span class="info-label">Validez:</span>
          <span class="info-value-plain"><?= h($q['validity']) ?></span>
        </div>
        <?php endif; ?>
        <?php if ($isFact): ?>
        <div class="info-row">
          <span class="info-label">Factura:</span>
          <span class="invoice-chip"><?= h($q['invoice_number']) ?></span>
          <?php if ($q['invoice_file']): ?>
            <a class="no-print small" href="uploads/<?= h($q['invoice_file']) ?>" target="_blank">ver archivo</a>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <section class="party-grid">
    <div class="party-box theme-bg-light">
      <h3 class="party-title">Preparado para:</h3>
      <p class="party-name"><?= h($q['client_name'] ?? '—') ?></p>
      <p class="party-small"><?= h(trim(
          ($q['client_contact'] ? 'Atención: ' . $q['client_contact'] . "\n" : '') .
          ($q['client_tax'] ? 'RUC: ' . $q['client_tax'] . "\n" : '') .
          ($q['client_email'] ?: '') . "\n" .
          ($q['client_phone'] ?: '') . "\n" .
          ($q['client_address'] ?: '')
      )) ?></p>
    </div>

    <div class="party-plain">
      <h3 class="party-title">Emitido por:</h3>
      <p class="party-name"><?= h($set['company_name']) ?></p>
      <p class="party-small"><?= h($company) ?></p>
    </div>
  </section>

  <section>
    <div class="items-wrap">
      <table class="items-table">
        <colgroup><col style="width:10%"><col style="width:50%"><col style="width:20%"><col style="width:20%"></colgroup>
        <thead>
          <tr>
            <th class="cell-c">Cant</th>
            <th>Descripción</th>
            <th class="cell-r">P. Unit <span class="tot-cur">(<span class="currency-display"><?= h($cur) ?></span>)</span></th>
            <th class="cell-r">Subtotal <span class="tot-cur">(<span class="currency-display"><?= h($cur) ?></span>)</span></th>
          </tr>
        </thead>
        <tbody id="items-body">
          <?php foreach ($items as $it): ?>
          <tr>
            <td class="cell-c"><?= h($it['quantity'] + 0) ?></td>
            <td><?= h($it['description']) ?></td>
            <td class="cell-r"><?= number_format((float)$it['unit_price'], 2) ?></td>
            <td class="cell-r"><span class="static-sub"><?= number_format((float)$it['subtotal'], 2) ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="totals-section page-break-avoid">
    <div class="notes-box">
      <h3 class="notes-title">Términos y Condiciones:</h3>
      <div class="notes-static"><?= h((string)$q['notes']) ?></div>
    </div>

    <div class="totals-box">
      <div class="tot-row">
        <span class="tot-label">Subtotal</span>
        <div class="tot-left">
          <span class="tot-cur"><?= h($cur) ?></span>
          <span class="tot-val"><?= number_format((float)$q['subtotal'], 2) ?></span>
        </div>
      </div>
      <div class="tot-row">
        <span class="tot-label">Impuesto (<?= h($q['tax_rate'] + 0) ?>%)</span>
        <div class="tot-left">
          <span class="tot-cur"><?= h($cur) ?></span>
          <span class="tot-val"><?= number_format((float)$q['tax_amount'], 2) ?></span>
        </div>
      </div>
      <div class="total-row">
        <span class="total-label">TOTAL</span>
        <div class="total-right">
          <span class="currency-display" style="font-size:12px;color:#64748b;font-weight:700"><?= h($cur) ?></span>
          <span class="total-val"><?= number_format((float)$q['total'], 2) ?></span>
        </div>
      </div>
    </div>
  </section>

  <footer class="doc-footer page-break-avoid">
    <p>Gracias por su preferencia.</p>
  </footer>
</div>

<script src="assets/js/html2pdf.bundle.min.js"></script>
<script src="assets/js/documento.js"></script>
</body>
</html>
