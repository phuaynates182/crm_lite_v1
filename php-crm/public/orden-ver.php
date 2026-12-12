<?php
/**
 * Vista imprimible de la Orden de Compra (formato A4, portado de orden_de_compra.html).
 * Incluye sección de firmas, tipo de cambio de referencia y adjunto del proveedor.
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();
require_perm('ordenes');
$pdo = db();
$set = settings();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("
    SELECT po.*, s.name supplier_name, s.contact_name supplier_contact, s.tax_id supplier_tax,
           s.email supplier_email, s.phone supplier_phone, s.address supplier_address
    FROM purchase_orders po LEFT JOIN suppliers s ON po.supplier_id = s.id
    WHERE po.id = ?
");
$st->execute([$id]);
$o = $st->fetch();

if (!$o) {
    flash_set('err', 'La orden de compra solicitada no existe.');
    header('Location: ordenes.php');
    exit;
}

$its = $pdo->prepare("SELECT * FROM purchase_order_items WHERE purchase_order_id = ? ORDER BY sort_order, id");
$its->execute([$id]);
$items = $its->fetchAll();

$cur     = $o['currency'];
$theme   = (int)$o['theme'];
$company = trim(($set['tax_id'] ? 'RUC: ' . $set['tax_id'] . "\n" : '') . $set['address'] . "\n" . ($set['phone'] ? 'Tel: ' . $set['phone'] : ''));
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Orden de Compra <?= h($o['number']) ?> - CRM Lite</title>
<link rel="stylesheet" href="assets/css/estilos.css">
<link rel="stylesheet" href="assets/css/documento.css">
</head>
<body class="doc-page">
<?php require __DIR__ . '/_menu.php'; ?>

<div class="no-print" style="max-width:210mm;margin:0 auto 16px;padding:0 16px">
  <?= flash_render() ?>
  <div class="toolbar">
    <div class="group"><?= status_badge($o['status']) ?></div>
    <div class="group">
      <a class="btn btn-outline" href="ordenes.php">Volver</a>
      <a class="btn btn-outline" href="orden-form.php?id=<?= $id ?>">Editar</a>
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
      <h2 class="doc-title">Orden de Compra</h2>
      <div class="info-rows">
        <div class="info-row">
          <span class="info-label">Nº OC:</span>
          <span class="info-value"><?= h($o['number']) ?></span>
        </div>
        <div class="info-row">
          <span class="info-label">Fecha:</span>
          <span class="info-value-plain"><?= fdate($o['issue_date']) ?></span>
        </div>
        <?php if ($o['delivery'] !== ''): ?>
        <div class="info-row">
          <span class="info-label">Entrega:</span>
          <span class="info-value-plain"><?= h($o['delivery']) ?></span>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <section class="party-grid">
    <div class="party-box theme-bg-light">
      <h3 class="party-title">Proveedor:</h3>
      <p class="party-name"><?= h($o['supplier_name'] ?? '—') ?></p>
      <p class="party-small"><?= h(trim(
          ($o['supplier_contact'] ? 'Atención: ' . $o['supplier_contact'] . "\n" : '') .
          ($o['supplier_tax'] ? 'RUC: ' . $o['supplier_tax'] . "\n" : '') .
          ($o['supplier_email'] ?: '') . "\n" .
          ($o['supplier_phone'] ?: '') . "\n" .
          ($o['supplier_address'] ?: '')
      )) ?></p>
    </div>

    <div class="party-plain">
      <h3 class="party-title">Facturar / Entregar a:</h3>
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
            <th>Descripción del Bien / Servicio</th>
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
      <h3 class="notes-title">Instrucciones y Condiciones:</h3>
      <div class="notes-static"><?= h((string)$o['notes']) ?></div>
      <?php if ($o['supplier_quote_file']): ?>
        <p class="no-print small mt-2">Cotización del proveedor: <a href="uploads/<?= h($o['supplier_quote_file']) ?>" target="_blank">ver archivo adjunto</a></p>
      <?php endif; ?>
    </div>

    <div class="totals-box">
      <div class="tot-row">
        <span class="tot-label">Subtotal</span>
        <div class="tot-left">
          <span class="tot-cur"><?= h($cur) ?></span>
          <span class="tot-val"><?= number_format((float)$o['subtotal'], 2) ?></span>
        </div>
      </div>
      <div class="tot-row">
        <span class="tot-label">Impuesto (<?= h($o['tax_rate'] + 0) ?>%)</span>
        <div class="tot-left">
          <span class="tot-cur"><?= h($cur) ?></span>
          <span class="tot-val"><?= number_format((float)$o['tax_amount'], 2) ?></span>
        </div>
      </div>
      <div class="total-row">
        <span class="total-label">TOTAL</span>
        <div class="total-right">
          <span class="currency-display" style="font-size:12px;color:#64748b;font-weight:700"><?= h($cur) ?></span>
          <span class="total-val"><?= number_format((float)$o['total'], 2) ?></span>
        </div>
      </div>

      <div class="tc-row">
        <div class="tc-left">
          <span class="tc-label">T.C.</span>
          <span class="info-value-plain"><?= h($o['exchange_rate'] + 0) ?> <?= $o['exchange_op'] === '/' ? '÷' : '×' ?></span>
        </div>
        <div class="tc-right">
          <span class="tc-ref">Ref:</span>
          <span style="font-size:10px;font-weight:700;color:#64748b"><?= h($o['exchange_target']) ?></span>
          <?php
              $rate = max(0.0001, (float)$o['exchange_rate']);
              $conv = $o['exchange_op'] === '/' ? (float)$o['total'] / $rate : (float)$o['total'] * $rate;
          ?>
          <span class="tc-val"><?= number_format($conv, 2) ?></span>
        </div>
      </div>
    </div>
  </section>

  <!-- Firmas -->
  <section class="sign-section page-break-avoid">
    <div class="sign-col">
      <div class="sign-line"></div>
      <div class="sign-name">Nombre / Firma Autorizada</div>
      <div class="sign-sub">Cargo / Departamento</div>
    </div>
    <div class="sign-col">
      <div class="sign-line"></div>
      <div class="sign-name">Aceptación del Proveedor</div>
      <div class="sign-sub">Fecha y Sello</div>
    </div>
  </section>

  <footer class="doc-footer page-break-avoid">
  </footer>
</div>

<script src="assets/js/html2pdf.bundle.min.js"></script>
<script src="assets/js/documento.js"></script>
</body>
</html>
