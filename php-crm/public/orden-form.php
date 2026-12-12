<?php
/**
 * Editor de Órdenes de Compra - portado de orden_de_compra.html
 * Formato A4, proveedor (o creación en línea), tabla de ítems, totales con IGV,
 * calculadora de tipo de cambio (T.C.), cotización del proveedor adjunta y firmas.
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();
require_perm('ordenes');
$pdo = db();
$set = settings();

$id = (int)($_GET['id'] ?? 0);

$doc = [
    'number'          => sprintf('OC-%03d', (int)$pdo->query("SELECT COALESCE(MAX(id),0)+1 FROM purchase_orders")->fetchColumn() + 0),
    'issue_date'      => date('Y-m-d'),
    'delivery'        => 'Inmediata',
    'currency'        => 'S/',
    'exchange_rate'   => '3.80',
    'exchange_op'     => '/',
    'exchange_target' => '$',
    'tax_rate'        => '18',
    'theme'           => 1,
    'notes'           => '',
    'supplier_id'     => 0,
    'supplier_quote_file' => '',
];
$items = [];

if ($id > 0) {
    $st = $pdo->prepare("SELECT * FROM purchase_orders WHERE id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    if ($row) {
        $doc = array_merge($doc, [
            'number'          => $row['number'],
            'issue_date'      => $row['issue_date'],
            'delivery'        => (string)$row['delivery'],
            'currency'        => $row['currency'],
            'exchange_rate'   => $row['exchange_rate'] + 0,
            'exchange_op'     => $row['exchange_op'],
            'exchange_target' => $row['exchange_target'],
            'tax_rate'        => $row['tax_rate'],
            'theme'           => (int)$row['theme'],
            'notes'           => (string)$row['notes'],
            'supplier_id'     => (int)$row['supplier_id'],
            'supplier_quote_file' => (string)$row['supplier_quote_file'],
        ]);
        $its = $pdo->prepare("SELECT * FROM purchase_order_items WHERE purchase_order_id = ? ORDER BY sort_order, id");
        $its->execute([$id]);
        $items = $its->fetchAll();
    }
}

/* ---------- Guardar ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $supplierId = (int)($_POST['supplier_id'] ?? 0);
    $newName    = trim($_POST['new_supplier_name'] ?? '');
    $back       = 'orden-form.php' . ((int)($_POST['id'] ?? 0) ? '?id=' . (int)$_POST['id'] : '');

    if ($newName !== '') { // creación de proveedor en línea
        $pdo->prepare("INSERT INTO suppliers (name, contact_name, tax_id, email, phone, address) VALUES (?,?,?,?,?,?)")
            ->execute([
                $newName,
                trim($_POST['new_supplier_contact'] ?? ''),
                trim($_POST['new_supplier_tax_id'] ?? ''),
                trim($_POST['new_supplier_email'] ?? ''),
                trim($_POST['new_supplier_phone'] ?? ''),
                trim($_POST['new_supplier_address'] ?? ''),
            ]);
        $supplierId = (int)$pdo->lastInsertId();
    }
    if ($supplierId <= 0) {
        flash_set('err', 'Selecciona un proveedor o crea uno nuevo.');
        header("Location: $back"); exit;
    }

    $clean = [];
    $subtotal = 0.0;
    foreach (($_POST['items'] ?? []) as $i => $it) {
        $desc = trim($it['description'] ?? '');
        if ($desc === '') continue;
        $qty   = max(0, (float)($it['quantity'] ?? 0));
        $price = max(0, (float)($it['unit_price'] ?? 0));
        $sub   = round($qty * $price, 2);
        $subtotal += $sub;
        $clean[] = [(int)$i, $qty, $desc, $price, $sub];
    }
    if (!$clean) {
        flash_set('err', 'Agrega al menos un ítem con descripción.');
        header("Location: $back"); exit;
    }

    $taxRate = (float)($_POST['tax_rate'] ?? 18);
    $tax     = round($subtotal * $taxRate / 100, 2);
    $total   = round($subtotal + $tax, 2);

    $exRate   = max(0.0001, (float)($_POST['exchange_rate'] ?? 3.8));
    $exOp     = ($_POST['exchange_op'] ?? '/') === '*' ? '*' : '/';
    $exTarget = $_POST['exchange_target'] ?? '$';

    $file = save_upload('supplier_quote', 'proveedores', ['pdf', 'jpg', 'jpeg', 'png', 'webp']);
    if ($file !== null) { // reemplazo del adjunto anterior
        delete_upload($doc['supplier_quote_file'] ?: null);
        $doc['supplier_quote_file'] = $file;
    }

    try {
        $pdo->beginTransaction();
        if ($id > 0) {
            // al editar se conserva el número correlativo original
            $pdo->prepare("UPDATE purchase_orders SET supplier_id=?, issue_date=?, delivery=?, currency=?, exchange_rate=?, exchange_op=?, exchange_target=?, tax_rate=?, subtotal=?, tax_amount=?, total=?, theme=?, notes=?, supplier_quote_file=? WHERE id=?")
                ->execute([$supplierId, $_POST['issue_date'] ?: date('Y-m-d'), trim($_POST['delivery'] ?? ''), $_POST['currency'] ?? 'S/', $exRate, $exOp, $exTarget, $taxRate, $subtotal, $tax, $total, (int)($_POST['theme'] ?? 1), trim($_POST['notes'] ?? ''), $doc['supplier_quote_file'], $id]);
        } else {
            // Nº correlativo automático según el id asignado: OC-001, OC-002, …
            $tmp = 'TMP-' . bin2hex(random_bytes(8));
            $pdo->prepare("INSERT INTO purchase_orders (number, supplier_id, issue_date, delivery, currency, exchange_rate, exchange_op, exchange_target, tax_rate, subtotal, tax_amount, total, theme, notes, supplier_quote_file, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$tmp, $supplierId, $_POST['issue_date'] ?: date('Y-m-d'), trim($_POST['delivery'] ?? ''), $_POST['currency'] ?? 'S/', $exRate, $exOp, $exTarget, $taxRate, $subtotal, $tax, $total, (int)($_POST['theme'] ?? 1), trim($_POST['notes'] ?? ''), $doc['supplier_quote_file'], current_user()['id']]);
            $id = (int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE purchase_orders SET number = ? WHERE id = ?")
                ->execute(['OC-' . str_pad((string)$id, 3, '0', STR_PAD_LEFT), $id]);
        }
        $pdo->prepare("DELETE FROM purchase_order_items WHERE purchase_order_id = ?")->execute([$id]);
        $ins = $pdo->prepare("INSERT INTO purchase_order_items (purchase_order_id, sort_order, quantity, description, unit_price, subtotal) VALUES (?,?,?,?,?,?)");
        foreach ($clean as $c) $ins->execute([$id, ...$c]);
        $pdo->commit();
        // El comprobante borrador en Contabilidad se crea/actualiza automáticamente
        sync_order_entry($id);
    } catch (PDOException $e) {
        $pdo->rollBack();
        flash_set('err', 'Error al guardar la orden de compra.');
        header("Location: $back");
        exit;
    }
    header('Location: orden-ver.php?id=' . $id);
    exit;
}

$suppliers = $pdo->query("SELECT id, name FROM suppliers ORDER BY name")->fetchAll();
$catalog = $pdo->query("SELECT id, code, name, unit_price FROM products WHERE active = 1 ORDER BY name")->fetchAll();
$cur = $doc['currency'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Editor de Orden de Compra - CRM Lite</title>
<link rel="stylesheet" href="assets/css/estilos.css">
<link rel="stylesheet" href="assets/css/documento.css">
</head>
<body class="doc-page">
<?php require __DIR__ . '/_menu.php'; ?>

<div style="max-width:210mm;margin:0 auto 20px;padding:0 16px">
  <?= flash_render() ?>
</div>

<form method="POST" action="orden-form.php<?= $id ? '?id=' . $id : '' ?>" enctype="multipart/form-data">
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
        <a class="btn btn-outline" href="ordenes.php">Volver</a>
        <button type="button" class="btn btn-outline" id="btn-pdf" onclick="generatePDF()">Guardar PDF</button>
        <button type="submit" class="btn btn-primary">Guardar Orden</button>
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
        <h2 class="doc-title">Orden de Compra</h2>
        <div class="info-rows">
          <div class="info-row">
            <span class="info-label">Nº OC:</span>
            <span class="info-value" title="Se asigna automáticamente al guardar (correlativo)"><?= h($doc['number']) ?><?= $id ? '' : ' <small class="no-print" style="font-weight:400;color:#94a3b8">(automático)</small>' ?></span>
          </div>
          <div class="info-row">
            <span class="info-label">Fecha:</span>
            <input type="date" id="quote-date" name="issue_date" value="<?= h($doc['issue_date']) ?>"
                   style="border:none;border-bottom:1px solid transparent;background:transparent;outline:none;width:7.5rem;font-size:12px;color:#334155;font-family:inherit">
          </div>
          <div class="info-row">
            <span class="info-label">Entrega:</span>
            <input type="text" id="quote-validity" name="delivery" value="<?= h($doc['delivery']) ?>" placeholder="Inmediata" maxlength="80"
                   class="inline-edit" title="Haz clic para editar el plazo de entrega" style="width:7.5rem;font-size:12px">
          </div>
        </div>
      </div>
    </header>

    <section class="party-grid">
      <div class="party-box theme-bg-light">
        <h3 class="party-title">Proveedor:</h3>
        <select name="supplier_id" style="width:100%;font-weight:700;color:#1e293b;border:none;border-bottom:1px solid transparent;background:transparent;font-size:14px;padding:0;margin:0 0 2px;outline:none;font-family:inherit">
          <option value="0">— Selecciona un proveedor —</option>
          <?php foreach ($suppliers as $s): ?>
            <option value="<?= (int)$s['id'] ?>" <?= $doc['supplier_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= h($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="no-print mt-2">
          <button type="button" class="btn btn-outline btn-sm" onclick="toggleNewSupplier()">+ Nuevo proveedor</button>
        </div>
        <div id="new-supplier-fields" class="hidden mt-2">
          <input type="text" name="new_supplier_name" id="new_supplier_name" placeholder="Nombre del proveedor / razón social" class="party-input" style="font-size:13px;font-weight:700">
          <input type="text" name="new_supplier_contact" placeholder="Atención: [vendedor]" class="party-input">
          <input type="text" name="new_supplier_tax_id" placeholder="RUC" class="party-input">
          <input type="email" name="new_supplier_email" placeholder="Correo" class="party-input">
          <input type="text" name="new_supplier_phone" placeholder="Teléfono" class="party-input">
          <textarea name="new_supplier_address" rows="2" placeholder="Dirección" class="party-textarea"></textarea>
        </div>
      </div>

      <div class="party-plain">
        <h3 class="party-title">Facturar / Entregar a:</h3>
        <p class="party-name"><?= h($set['company_name']) ?></p>
        <p class="party-small"><?php
            $empLines = [];
            if ($set['tax_id'])  $empLines[] = 'RUC: ' . $set['tax_id'];
            if ($set['address']) $empLines[] = $set['address'];
            if ($set['phone'])   $empLines[] = 'Tel: ' . $set['phone'];
            echo h(implode("\n", $empLines));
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
              <th>Descripción del Bien / Servicio</th>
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
        <h3 class="notes-title">Instrucciones y Condiciones:</h3>
        <textarea id="quote-notes" name="notes" rows="4" class="notes-area"
          placeholder="- Incluir número de OC en la factura.&#10;- Horario de recepción: L-V 9am a 5pm.&#10;- Pago a 30 días fecha de factura."><?= h($doc['notes']) ?></textarea>

        <div class="no-print mt-2">
          <label class="form-label">Cotización del proveedor (PDF o imagen):</label>
          <input type="file" name="supplier_quote" class="form-input" accept=".pdf,image/*" style="width:auto">
          <?php if ($doc['supplier_quote_file']): ?>
            <div class="form-hint">Actual: <a href="uploads/<?= h($doc['supplier_quote_file']) ?>" target="_blank">ver archivo adjunto</a></div>
          <?php endif; ?>
        </div>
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

        <!-- Calculadora de tipo de cambio -->
        <div class="tc-row">
          <div class="tc-left">
            <span class="tc-label">T.C.</span>
            <input type="number" id="exchange-rate" name="exchange_rate" value="<?= h($doc['exchange_rate']) ?>" step="0.01" class="tc-input" oninput="calculateTotals()">
            <select id="exchange-op" name="exchange_op" class="tc-select" onchange="calculateTotals()">
              <option value="/" <?= $doc['exchange_op'] === '/' ? 'selected' : '' ?>>÷</option>
              <option value="*" <?= $doc['exchange_op'] === '*' ? 'selected' : '' ?>>×</option>
            </select>
          </div>
          <div class="tc-right">
            <span class="tc-ref">Ref:</span>
            <select id="target-currency-selector" name="exchange_target" class="tc-select">
              <option value="$"   <?= $doc['exchange_target'] === '$'   ? 'selected' : '' ?>>USD ($)</option>
              <option value="S/"  <?= $doc['exchange_target'] === 'S/'  ? 'selected' : '' ?>>PEN (S/)</option>
              <option value="€"   <?= $doc['exchange_target'] === '€'   ? 'selected' : '' ?>>EUR (€)</option>
            </select>
            <span class="tc-val" id="calc-converted-total">0.00</span>
          </div>
        </div>
      </div>
    </section>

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
        <div class="sign-name">Aceptación del Proveedor</div>
        <div class="sign-sub">Fecha y Sello</div>
      </div>
    </section>

    <footer class="doc-footer page-break-avoid">
      <p style="margin:0">&nbsp;</p>
    </footer>
  </div>
</form>

<script src="assets/js/html2pdf.bundle.min.js"></script>
<script src="assets/js/documento.js"></script>
<script>
function toggleNewSupplier() {
    const box = document.getElementById('new-supplier-fields');
    box.classList.toggle('hidden');
    if (!box.classList.contains('hidden')) document.getElementById('new_supplier_name').focus();
}
</script>
</body>
</html>
