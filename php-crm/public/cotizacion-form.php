<?php
/**
 * Editor de Cotizaciones - portado de COTIZADOR_FORMATO.html
 * Mismo formato A4, 3 temas, tabla de ítems, totales con IGV, moneda S//-€.
 * Permite elegir un cliente existente o crear uno nuevo en línea.
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();
require_perm('cotizaciones');
$pdo = db();
$set = settings();

$id = (int)($_GET['id'] ?? 0);

$doc = [
    'number'     => sprintf('COT-%03d', (int)$pdo->query("SELECT COALESCE(MAX(id),0)+1 FROM quotations")->fetchColumn() + 0),
    'issue_date' => date('Y-m-d'),
    'validity'   => '15 días',
    'currency'   => 'S/',
    'exchange_rate' => 3.80,
    'tax_rate'   => '18',
    'theme'      => 1,
    'notes'      => '',
    'client_id'  => 0,
];
$items = [];

if ($id > 0) {
    $st = $pdo->prepare("SELECT * FROM quotations WHERE id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    if ($row) {
        $doc = array_merge($doc, [
            'number'     => $row['number'],
            'issue_date' => $row['issue_date'],
            'validity'   => (string)$row['validity'],
            'currency'   => $row['currency'],
            'exchange_rate' => (float)($row['exchange_rate'] ?? 3.80),
            'tax_rate'   => $row['tax_rate'],
            'theme'      => (int)$row['theme'],
            'notes'      => (string)$row['notes'],
            'client_id'  => (int)$row['client_id'],
        ]);
        $its = $pdo->prepare("SELECT * FROM quotation_items WHERE quotation_id = ? ORDER BY sort_order, id");
        $its->execute([$id]);
        $items = $its->fetchAll();
    }
}

/* ---------- Guardar ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $clientId = (int)($_POST['client_id'] ?? 0);
    $newName  = trim($_POST['new_client_name'] ?? '');
    $back     = 'cotizacion-form.php' . ($id ? "?id=$id" : '');

    if ($newName !== '') { // creación de cliente en línea
        $pdo->prepare("INSERT INTO clients (name, contact_name, tax_id, email, phone, address) VALUES (?,?,?,?,?,?)")
            ->execute([
                $newName,
                trim($_POST['new_client_contact'] ?? ''),
                trim($_POST['new_client_tax_id'] ?? ''),
                trim($_POST['new_client_email'] ?? ''),
                trim($_POST['new_client_phone'] ?? ''),
                trim($_POST['new_client_address'] ?? ''),
            ]);
        $clientId = (int)$pdo->lastInsertId();
    }
    if ($clientId <= 0) {
        flash_set('err', 'Selecciona un cliente o crea uno nuevo.');
        header("Location: $back"); exit;
    }

    $clean = [];
    $subtotal = 0.0;
    $exchangeRate = (float)($_POST['exchange_rate'] ?? 3.80);
    $quoteCurrency = (string)($_POST['currency'] ?? $doc['currency'] ?? 'S/');
    foreach (($_POST['items'] ?? []) as $i => $it) {
        $desc = trim($it['description'] ?? '');
        if ($desc === '') continue;
        $qty   = max(0, (float)($it['quantity'] ?? 0));
        $price = max(0, (float)($it['unit_price'] ?? 0));
        // Precio en la moneda del documento ($ o S/) -> se convierte a S/ con el tipo de cambio
        $priceS = (($quoteCurrency === '$') && $exchangeRate > 0) ? round($price * $exchangeRate, 2) : $price;
        $sub   = round($qty * $priceS, 2);
        $subtotal += $sub;
        $clean[] = [(int)$i, $qty, $desc, $price, $sub];
    }
    if (!$clean) {
        flash_set('err', 'Agrega al menos un ítem con descripción.');
        header("Location: $back"); exit;
    }

    $taxRate  = (float)($_POST['tax_rate'] ?? 18);
    $tax      = round($subtotal * $taxRate / 100, 2);
    $total    = round($subtotal + $tax, 2);

    try {
        $pdo->beginTransaction();
        if ($id > 0) {
            // al editar se conserva el número correlativo original
            $pdo->prepare("UPDATE quotations SET client_id=?, issue_date=?, validity=?, currency=?, exchange_rate=?, tax_rate=?, subtotal=?, tax_amount=?, total=?, theme=?, notes=? WHERE id=?")
                ->execute([$clientId, $_POST['issue_date'] ?: date('Y-m-d'), trim($_POST['validity'] ?? ''), $_POST['currency'] ?? 'S/', $exchangeRate, $taxRate, $subtotal, $tax, $total, (int)($_POST['theme'] ?? 1), trim($_POST['notes'] ?? ''), $id]);
        } else {
            // Nº correlativo automático según el id asignado: COT-001, COT-002, …
            $tmp = 'TMP-' . bin2hex(random_bytes(8));
            $pdo->prepare("INSERT INTO quotations (number, client_id, issue_date, validity, currency, exchange_rate, tax_rate, subtotal, tax_amount, total, theme, notes, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$tmp, $clientId, $_POST['issue_date'] ?: date('Y-m-d'), trim($_POST['validity'] ?? ''), $_POST['currency'] ?? 'S/', $exchangeRate, $taxRate, $subtotal, $tax, $total, (int)($_POST['theme'] ?? 1), trim($_POST['notes'] ?? ''), current_user()['id']]);
            $id = (int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE quotations SET number = ? WHERE id = ?")
                ->execute(['COT-' . str_pad((string)$id, 3, '0', STR_PAD_LEFT), $id]);
        }
        $pdo->prepare("DELETE FROM quotation_items WHERE quotation_id = ?")->execute([$id]);
        $ins = $pdo->prepare("INSERT INTO quotation_items (quotation_id, sort_order, quantity, description, unit_price, subtotal) VALUES (?,?,?,?,?,?)");
        foreach ($clean as $c) $ins->execute([$id, ...$c]);
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        flash_set('err', 'Error al guardar la cotización.');
        header('Location: cotizacion-form.php' . ((int)($_POST['id'] ?? 0) ? '?id=' . (int)$_POST['id'] : ''));
        exit;
    }
    header('Location: cotizacion-ver.php?id=' . $id);
    exit;
}

$clients = $pdo->query("SELECT id, name FROM clients ORDER BY name")->fetchAll();
$catalog = $pdo->query("SELECT id, code, name, unit_price FROM products WHERE active = 1 ORDER BY name")->fetchAll();
$cur = $doc['currency'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Editor de Cotización - CRM Lite</title>
<link rel="stylesheet" href="assets/css/estilos.css">
<link rel="stylesheet" href="assets/css/documento.css">
</head>
<body class="doc-page">
<?php require __DIR__ . '/_menu.php'; ?>

<div style="max-width:210mm;margin:0 auto 20px;padding:0 16px">
  <?= flash_render() ?>
</div>

<form method="POST" action="cotizacion-form.php<?= $id ? '?id=' . $id : '' ?>">
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= $id ?>">

  <!-- Barra de herramientas (no se imprime) -->
  <div class="no-print" style="max-width:210mm;margin:0 auto 16px;padding:0 16px">
    <div class="toolbar">
      <div class="group">
        <label class="form-label" style="margin:0">Estilo:</label>
        <select name="theme" class="form-select" style="width:auto" onchange="changeTheme(this.value)">
          <option value="1" <?= $doc['theme'] == 1 ? 'selected' : '' ?>>Corporativo (Azul)</option>
          <option value="2" <?= $doc['theme'] == 2 ? 'selected' : '' ?>>Ecológico (Verde)</option>
          <option value="3" <?= $doc['theme'] == 3 ? 'selected' : '' ?>>Minimalista (Oscuro)</option>
        </select>
      </div>
      <div class="group">
        <a class="btn btn-outline" href="cotizaciones.php">Volver</a>
        <button type="button" class="btn btn-outline" id="btn-pdf" onclick="generatePDF()">Guardar PDF</button>
        <button type="submit" class="btn btn-primary">Guardar Cotización</button>
      </div>
    </div>
  </div>

  <!-- Documento A4 -->
  <div id="quote-document" data-theme="<?= (int)$doc['theme'] ?>">

    <header class="doc-header">
      <div class="logo-box">
        <div class="logo-frame">
          <?php if ($set['logo']): ?>
            <img src="uploads/<?= h($set['logo']) ?>" alt="Logo">
          <?php else: ?>
            <span>Configura tu logo en Configuración</span>
          <?php endif; ?>
        </div>
      </div>

      <div class="header-info">
        <h2 class="doc-title">Cotización</h2>
        <div class="info-rows">
          <div class="info-row">
            <span class="info-label">Nº:</span>
            <span class="info-value" title="Se asigna automáticamente al guardar (correlativo)"><?= h($doc['number']) ?><?= $id ? '' : ' <small class="no-print" style="font-weight:400;color:#94a3b8">(automático)</small>' ?></span>
          </div>
          <div class="info-row">
            <span class="info-label">Fecha:</span>
            <input type="date" id="quote-date" name="issue_date" value="<?= h($doc['issue_date']) ?>"
                   style="border:none;border-bottom:1px solid transparent;background:transparent;outline:none;width:7.5rem;font-size:12px;color:#334155;font-family:inherit">
          </div>
          <div class="info-row">
            <span class="info-label">Validez:</span>
            <input type="text" id="quote-validity" name="validity" value="<?= h($doc['validity']) ?>" placeholder="15 días" maxlength="50"
                   class="inline-edit" title="Haz clic para editar la validez" list="validity-options" style="width:7.5rem;font-size:12px">
            <datalist id="validity-options">
              <option value="7 días"><option value="15 días"><option value="30 días"><option value="60 días">
            </datalist>
          </div>
        </div>
      </div>
    </header>

    <section class="party-grid">
      <div class="party-box theme-bg-light">
        <h3 class="party-title">Preparado para:</h3>
        <select name="client_id" class="party-select" style="width:100%;font-weight:700;color:#1e293b;border:none;border-bottom:1px solid transparent;background:transparent;font-size:14px;padding:0;margin:0 0 2px;outline:none;font-family:inherit">
          <option value="0">— Selecciona un cliente —</option>
          <?php foreach ($clients as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $doc['client_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="no-print mt-2">
          <button type="button" class="btn btn-outline btn-sm" onclick="toggleNewClient()">+ Nuevo cliente</button>
        </div>
        <div id="new-client-fields" class="hidden mt-2">
          <input type="text" name="new_client_name" id="new_client_name" placeholder="Nombre del cliente o empresa" class="party-input" style="font-size:13px;font-weight:700">
          <input type="text" name="new_client_contact" placeholder="Atención: [contacto]" class="party-input">
          <input type="text" name="new_client_tax_id" placeholder="RUC / DNI" class="party-input">
          <input type="email" name="new_client_email" placeholder="Correo" class="party-input">
          <input type="text" name="new_client_phone" placeholder="Teléfono" class="party-input">
          <textarea name="new_client_address" rows="2" placeholder="Dirección" class="party-textarea"></textarea>
        </div>
      </div>

      <div class="party-plain">
        <h3 class="party-title">Emitido por:</h3>
        <p class="party-name"><?= h($set['company_name']) ?></p>
        <p class="party-small"><?php
            $emitLines = [];
            if ($set['tax_id']) $emitLines[] = 'RUC: ' . $set['tax_id'];
            if ($set['email'])  $emitLines[] = $set['email'];
            if ($set['phone'])  $emitLines[] = 'Tel: ' . $set['phone'];
            echo h(implode("\n", $emitLines));
        ?></p>
      </div>
    </section>

    <section>
      <div class="items-wrap">
        <table class="items-table">
          <colgroup><col style="width:10%"><col style="width:50%"><col style="width:20%"><col style="width:20%"><col style="width:4%"></colgroup>
          <thead>
            <tr>
              <th class="cell-c">Cant</th>
              <th>Descripción</th>
              <th class="cell-r">P. Unit <span class="tot-cur">(<span class="currency-display"><?= h($cur) ?></span>)</span></th>
              <th class="cell-r">Subtotal <span class="tot-cur">(<span class="currency-display"><?= h($cur) ?></span>)</span></th>
              <th class="no-print"></th>
            </tr>
          </thead>
          <tbody id="items-body">
            <?php foreach ($items as $i => $it): ?>
            <tr>
              <td class="cell-c"><input type="number" min="0" step="0.01" value="<?= h($it['quantity'] + 0) ?>" name="items[<?= $i ?>][quantity]" class="table-input row-qty" style="font-weight:700;text-align:center" oninput="calculateRow(this)"></td>
              <td><textarea rows="1" placeholder="Descripción del ítem" name="items[<?= $i ?>][description]" class="table-input row-desc" oninput="autoResize(this)"><?= h($it['description']) ?></textarea></td>
              <td class="cell-r"><input type="number" min="0" step="0.01" value="<?= h($it['unit_price'] + 0) ?>" name="items[<?= $i ?>][unit_price]" class="table-input row-price" style="font-weight:700;text-align:right" oninput="calculateRow(this)"></td>
              <td class="cell-r"><span class="row-subtotal"><?= number_format((float)$it['subtotal'], 2) ?></span></td>
              <td class="cell-c no-print"><button type="button" class="row-del" title="Eliminar" onclick="removeRow(this)">✕</button></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <input type="hidden" id="row-start" value="<?= count($items) ?>">
      <div class="no-print center" style="margin-top:8px;display:flex;gap:8px;justify-content:center;align-items:center;flex-wrap:wrap">
        <?php if ($catalog): ?>
        <select class="form-select" style="max-width:300px;width:100%;font-size:12.5px" data-role="catalog-picker" onchange="addFromCatalog(this)">
          <option value="">+ Agregar del catálogo…</option>
          <?php foreach ($catalog as $p): ?>
            <option value="<?= (int)$p['id'] ?>" data-name="<?= h($p['name']) ?>" data-price="<?= h($p['unit_price'] + 0) ?>"><?= h($p['code'] ? $p['code'] . ' · ' : '') . h($p['name']) ?> (S/ <?= number_format((float)$p['unit_price'], 2) ?>)</option>
          <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <button type="button" class="btn btn-outline btn-sm" onclick="toggleNewProduct()" title="Crea el producto y lo guarda en el catálogo">+ Nuevo producto</button>
        <button type="button" class="btn btn-outline btn-sm" onclick="addNewRow()">+ Agregar línea</button>
      </div>
      <div id="new-product-fields" class="hidden no-print" style="max-width:210mm;margin:10px auto 0;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:12px 14px;display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap;justify-content:center">
        <div>
          <label class="form-label" style="margin-bottom:2px">Nombre *</label>
          <input id="np_name" placeholder="Producto o servicio" class="form-input" style="width:210px">
        </div>
        <div>
          <label class="form-label" style="margin-bottom:2px">Tipo</label>
          <select id="np_type" class="form-select" style="width:auto">
            <option>Producto</option>
            <option>Servicio</option>
          </select>
        </div>
        <div>
          <label class="form-label" style="margin-bottom:2px">Unidad</label>
          <input id="np_unit" placeholder="UNIDAD" class="form-input" style="width:100px">
        </div>
        <div>
          <label class="form-label" style="margin-bottom:2px">Costo (S/)</label>
          <input id="np_cost" type="number" step="0.01" min="0" placeholder="0.00" class="form-input" style="width:100px">
        </div>
        <div>
          <label class="form-label" style="margin-bottom:2px">Precio venta (S/) *</label>
          <input id="np_price" type="number" step="0.01" min="0" placeholder="0.00" class="form-input" style="width:110px">
        </div>
        <button type="button" class="btn btn-primary btn-sm" onclick="saveNewProduct()">Guardar en catálogo y agregar</button>
      </div>
    </section>

    <section class="totals-section page-break-avoid">
      <div class="notes-box">
        <h3 class="notes-title">Términos y Condiciones:</h3>
        <textarea id="quote-notes" name="notes" rows="4" class="notes-area"
          placeholder="- Precios no incluyen IGV.&#10;- Pago: 50% adelantado.&#10;- Cuentas BCP: 191-xxxxxx-x-xx"><?= h($doc['notes']) ?></textarea>
      </div>

      <div class="totals-box">
        <div class="tot-row">
          <span class="tot-label">Subtotal</span>
          <div class="tot-left">
            <span class="tot-cur" id="currency-symbol-sub"><?= h($cur) ?></span>
            <span class="tot-val" id="calc-subtotal">0.00</span>
          </div>
        </div>
        <div class="tot-row">
          <div class="tot-left">
            <span class="tot-label">Impuesto</span>
            <input type="number" id="tax-rate" name="tax_rate" value="<?= h($doc['tax_rate'] + 0) ?>" class="tax-input" oninput="calculateTotals()">
            <span class="tot-cur">%</span>
          </div>
          <div class="tot-left">
            <span class="tot-cur" id="currency-symbol-tax"><?= h($cur) ?></span>
            <span class="tot-val" id="calc-tax">0.00</span>
          </div>
        </div>
        <div class="total-row">
          <span class="total-label">TOTAL</span>
          <div class="total-right">
            <select id="currency-selector" name="currency" class="currency-select" onchange="updateCurrencySymbols()">
              <option value="S/" <?= $cur === 'S/' ? 'selected' : '' ?>>PEN (S/)</option>
              <option value="$"   <?= $cur === '$'   ? 'selected' : '' ?>>USD ($)</option>
              <option value="€"   <?= $cur === '€'   ? 'selected' : '' ?>>EUR (€)</option>
            </select>
            <span class="total-val" id="calc-total">0.00</span>
          </div>
        </div>
      </div>
    </section>

    <footer class="doc-footer page-break-avoid">
      <p>Gracias por su preferencia.</p>
    </footer>

    <!-- Firmas -->
    <section class="sign-section page-break-avoid">
      <div class="sign-col">
        <?php if ($set['signature']): ?>
          <img src="uploads/<?= h($set['signature']) ?>" alt="Firma" style="max-width:120px;height:auto;margin-bottom:.5rem">
        <?php else: ?>
          <div class="sign-line"></div>
        <?php endif; ?>
        <div class="sign-name">Nombre / Firma Autorizada</div>
        <div class="sign-sub">Cargo / Departamento</div>
      </div>
      <div class="sign-col">
        <div class="sign-line"></div>
        <div class="sign-name">Cliente</div>
        <div class="sign-sub">Fecha</div>
      </div>
    </section>
  </div>
</form>

<script src="assets/js/html2pdf.bundle.min.js"></script>
<script src="assets/js/documento.js"></script>
<script>
function toggleNewClient() {
    const box = document.getElementById('new-client-fields');
    box.classList.toggle('hidden');
    if (!box.classList.contains('hidden')) document.getElementById('new_client_name').focus();
}
</script>
</body>
</html>
