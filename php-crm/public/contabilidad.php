<?php
/**
 * Módulo Contable: comprobantes de VENTAS y COMPRAS (facturas subidas) y
 * liquidación mensual de impuestos (Resumen Formulario Virtual 621).
 *
 * Modelo replicado del archivo IMPUESTOS_NOVIEMBRE.xlsx:
 *  - Cada comprobante: base imponible → IGV (18% o tasa registrada) → total; ITF opcional (0.005%).
 *  - Compras con crédito fiscal: normal 18% o especial 10.5% (destinadas a ventas gravadas/exportación).
 *  - IGV resultante = IGV ventas − crédito fiscal compras (+ crédito mes anterior). Si es negativo, queda de saldo a favor.
 *  - Renta 3ra categoría = 1.5% de la base imponible de ventas.
 *  - Total a pagar = IGV por pagar + Renta por pagar + otros (Ret. dividendos F.617, ITAN F.648).
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();
require_perm('contabilidad');
$pdo = db();
$set = settings();

$tab    = ($_GET['tab'] ?? 'comprobantes') === 'resumen' ? 'resumen' : 'comprobantes';
$period = $_GET['period'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $period)) {
    $period = date('Y-m');
}

/* ---------- Guardar comprobante ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_entry') {
    $type   = ($_POST['type'] ?? 'Venta') === 'Compra' ? 'Compra' : 'Venta';
    $number = trim($_POST['number'] ?? '');
    $party  = trim($_POST['party_name'] ?? '');
    $base   = max(0, (float)($_POST['base_amount'] ?? 0));
    $ng     = max(0, (float)($_POST['non_taxed'] ?? 0));
    $rate   = max(0, (float)($_POST['tax_rate'] ?? 18));
    $itf    = max(0, (float)($_POST['itf'] ?? 0));
    $creditRaw = $_POST['credit_type'] ?? '18%';
    $credit = in_array($creditRaw, ['18%', '10.5%', 'No gravada'], true) ? $creditRaw : '18%';
    $date   = $_POST['entry_date'] ?: date('Y-m-d');
    $file   = save_upload('entry_file', 'facturas', ['pdf', 'jpg', 'jpeg', 'png', 'webp']);

    if ($number === '' || $party === '' || ($base <= 0 && $ng <= 0) || $file === null) {
        flash_set('err', 'Se requiere: nº de comprobante, razón social, importe y el archivo de la factura (PDF o imagen).');
    } else {
        $tax   = round($base * $rate / 100, 2);
        $total = round($base + $tax, 2);
        // registro manual: llega con su factura, nace confirmado
        $pdo->prepare("INSERT INTO accounting_entries (type, number, entry_date, party_name, party_tax_id, base_amount, non_taxed, tax_rate, tax_amount, total, itf, credit_type, status, file, notes, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?, 'Confirmado', ?,?,?)")
            ->execute([
                $type, $number, $date, $party, trim($_POST['party_tax_id'] ?? ''),
                $base, $ng, $rate, $tax, $total, $itf,
                $type === 'Compra' ? $credit : '18%',
                $file, trim($_POST['notes'] ?? ''), current_user()['id'],
            ]);
        flash_set('ok', "Comprobante $number registrado como $type.");
    }
    header('Location: contabilidad.php?tab=comprobantes');
    exit;
}

/* ---------- Confirmar comprobante (adjuntar factura y pasar a Confirmado) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_entry') {
    $id = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM accounting_entries WHERE id = ?");
    $st->execute([$id]);
    $e = $st->fetch();

    if (!$e) {
        flash_set('err', 'Comprobante no encontrado.');
    } else {
        $number = trim($_POST['number'] ?? '') ?: $e['number'];
        $date   = $_POST['entry_date'] ?: $e['entry_date'];
        $file   = save_upload('confirm_file', 'facturas', ['pdf', 'jpg', 'jpeg', 'png', 'webp']);
        if ($file !== null && $e['file']) delete_upload($e['file']);
        $newFile = $file !== null ? $file : $e['file'];

        if (!$newFile) {
            flash_set('err', 'Adjunta el archivo de la factura para confirmar el comprobante.');
        } else {
            $pdo->prepare("UPDATE accounting_entries SET number=?, entry_date=?, status='Confirmado', file=? WHERE id=?")
                ->execute([$number, $date, $newFile, $id]);
            flash_set('ok', "Comprobante $number confirmado. Ya cuenta en la liquidación del periodo.");
        }
    }
    header('Location: contabilidad.php?tab=comprobantes');
    exit;
}

/* ---------- Volver un comprobante a Borrador ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'revert_entry') {
    $pdo->prepare("UPDATE accounting_entries SET status='Borrador' WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
    flash_set('ok', 'Comprobante devuelto a borrador (no cuenta en la liquidación).');
    header('Location: contabilidad.php?tab=comprobantes');
    exit;
}

/* ---------- Eliminar comprobante ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_entry') {
    $id = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare("SELECT file, quotation_id, purchase_order_id FROM accounting_entries WHERE id = ?");
    $st->execute([$id]);
    $e = $st->fetch();
    if ($e && ($e['quotation_id'] || $e['purchase_order_id'])) {
        flash_set('err', 'Este comprobante fue generado automáticamente por una cotización u orden de compra. Elimínalo o modifica desde su módulo de origen.');
    } elseif ($e) {
        delete_upload($e['file'] ?: null);
        $pdo->prepare("DELETE FROM accounting_entries WHERE id = ?")->execute([$id]);
        flash_set('ok', 'Comprobante eliminado.');
    }
    header('Location: contabilidad.php?tab=comprobantes');
    exit;
}

/* ---------- Guardar ajustes del periodo (créditos previos / otros impuestos) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_period') {
    $pdo->prepare("INSERT INTO accounting_periods (period, prior_credit, renta_prior_credit, other_taxes, notes) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE prior_credit = VALUES(prior_credit), renta_prior_credit = VALUES(renta_prior_credit), other_taxes = VALUES(other_taxes), notes = VALUES(notes)")
        ->execute([
            $period,
            (float)($_POST['prior_credit'] ?? 0),
            (float)($_POST['renta_prior_credit'] ?? 0),
            (float)($_POST['other_taxes'] ?? 0),
            trim($_POST['notes'] ?? ''),
        ]);
    flash_set('ok', "Ajustes del periodo $period guardados.");
    header('Location: contabilidad.php?tab=resumen&period=' . $period);
    exit;
}

/* ---------- Datos: comprobantes ---------- */
$flt     = $_GET['flt'] ?? '';
$fltEst  = $_GET['estado'] ?? '';
$sql = "SELECT ae.*, q.number doc_quote, po.number doc_order, ROUND(ae.total - ae.base_amount, 2) AS ganancia_neta
        FROM accounting_entries ae
        LEFT JOIN quotations q ON ae.quotation_id = q.id
        LEFT JOIN purchase_orders po ON ae.purchase_order_id = po.id";
$params = [];
$conds = [];
if (in_array($flt, ['Venta', 'Compra'], true)) {
    $conds[] = "ae.type = ?";
    $params[] = $flt;
}
if (in_array($fltEst, ['Borrador', 'Confirmado'], true)) {
    $conds[] = "ae.status = ?";
    $params[] = $fltEst;
}
if ($conds) $sql .= " WHERE " . implode(' AND ', $conds);
$sql .= " ORDER BY ae.entry_date DESC, ae.id DESC LIMIT 200";
$st = $pdo->prepare($sql);
$st->execute($params);
$entries = $st->fetchAll();

/* ---------- Datos: liquidación 621 del periodo (solo comprobantes CONFIRMADOS) ---------- */
$sum = $pdo->prepare("SELECT type, credit_type, SUM(base_amount) base, SUM(tax_amount) igv, SUM(non_taxed) ng, SUM(total) total, SUM(itf) itf FROM accounting_entries WHERE DATE_FORMAT(entry_date, '%Y-%m') = ? AND status = 'Confirmado' GROUP BY type, credit_type");
$sum->execute([$period]);
$agg = [];
foreach ($sum->fetchAll() as $r) {
    $agg[$r['type'] . '|' . $r['credit_type']] = $r;
}
$g = fn(string $t, string $c = '18%'): array => $agg[$t . '|' . $c] ?? ['base' => 0, 'igv' => 0, 'ng' => 0, 'total' => 0, 'itf' => 0];

/* Borradores del periodo pendientes de confirmar (aviso) */
$stDrafts = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(total),0) monto FROM accounting_entries WHERE DATE_FORMAT(entry_date, '%Y-%m') = ? AND status = 'Borrador'");
$stDrafts->execute([$period]);
$drafts = $stDrafts->fetch();

$ventas = $g('Venta');
$ventasBase = (float)$ventas['base'];
$ventasIgv  = (float)$ventas['igv'];
$ventasNg   = (float)$ventas['ng'];
$ventasTot  = $ventasBase + $ventasIgv + $ventasNg;

$c18   = $g('Compra', '18%');
$c105  = $g('Compra', '10.5%');
$cng   = $g('Compra', 'No gravada');
$c18Base  = (float)$c18['base'];
$c18Igv   = (float)$c18['igv'];
$c105Base = (float)$c105['base'];
$c105Credit = round($c105Base * 0.105, 2);
$cNgBase  = (float)$cng['base'] + (float)$cng['ng'];
$cTotal   = $c18Base + $c18Igv + $c105Base + round($c105Base * 0.105, 2) + $cNgBase;
$creditoCompras = round($c18Igv + $c105Credit, 2);

$igvResultante = round($ventasIgv - $creditoCompras, 2);

$stP = $pdo->prepare("SELECT * FROM accounting_periods WHERE period = ?");
$stP->execute([$period]);
$prow = $stP->fetch() ?: ['prior_credit' => 0, 'renta_prior_credit' => 0, 'other_taxes' => 0, 'notes' => ''];

$igvAcumulado = round($igvResultante + (float)$prow['prior_credit'], 2);
$igvPagar     = max(0, $igvAcumulado);

$rentaBase   = $ventasBase;
$rentaResult = round($ventasBase * 0.015, 2);
$rentaAcum   = round($rentaResult - (float)$prow['renta_prior_credit'], 2);
$rentaPagar  = max(0, $rentaAcum);

$totalPagar = round($igvPagar + $rentaPagar + (float)$prow['other_taxes'], 2);

$mes = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio','07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'][$period ? substr($period, 5, 2) : '01'] . ' ' . substr($period, 0, 4);

/* Prefill desde cotizaciones facturadas (?type=Venta&number=...&party_name=...&base=...) */
$pre = [
    'type'       => ($_GET['type'] ?? '') === 'Compra' ? 'Compra' : 'Venta',
    'number'     => $_GET['number'] ?? '',
    'party_name' => $_GET['party_name'] ?? '',
    'base'       => $_GET['base'] ?? '',
    'date'       => $_GET['entry_date'] ?? date('Y-m-d'),
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM Lite - Contabilidad</title>
<link rel="stylesheet" href="assets/css/estilos.css">
<style>
.liqui td, .liqui th { padding: 6px 12px; font-size: 13px; }
.liqui .tname { color: #334155; }
.liqui .num { text-align: right; font-variant-numeric: tabular-nums; }
.liqui .totalrow { background: #f8fafc; font-weight: 700; }
.liqui .payrow { background: #fffbeb; font-weight: 700; }
</style>
</head>
<body>
<?php require __DIR__ . '/_menu.php'; ?>

<div class="container">
  <h1 class="page-title">Contabilidad</h1>
  <p class="page-sub">Comprobantes de ventas y compras · Liquidación mensual de impuestos (Formulario Virtual 621)</p>

  <div class="toolbar">
    <div class="group">
      <a class="btn <?= $tab === 'comprobantes' ? 'btn-primary' : 'btn-outline' ?>" href="contabilidad.php?tab=comprobantes">Comprobantes</a>
      <a class="btn <?= $tab === 'resumen' ? 'btn-primary' : 'btn-outline' ?>" href="contabilidad.php?tab=resumen&period=<?= h($period) ?>">Resumen 621 (<?= h($mes) ?>)</a>
    </div>
  </div>

  <?= flash_render() ?>

  <?php if ($tab === 'comprobantes'): ?>

  <!-- ===== Nuevo comprobante ===== -->
  <div class="card mb-4">
    <div class="card-header">Registrar comprobante (factura de venta o compra)</div>
    <div class="card-body">
      <form method="POST" action="contabilidad.php?tab=comprobantes" enctype="multipart/form-data">
        <input type="hidden" name="action" value="save_entry">
        <div class="form-row">
          <div class="col-2">
            <label class="form-label">Tipo *</label>
            <select class="form-select" name="type" id="entry-type">
              <option <?= $pre['type'] === 'Venta' ? 'selected' : '' ?>>Venta</option>
              <option <?= $pre['type'] === 'Compra' ? 'selected' : '' ?>>Compra</option>
            </select>
          </div>
          <div class="col-3">
            <label class="form-label">Nº comprobante *</label>
            <input class="form-input" name="number" value="<?= h($pre['number']) ?>" placeholder="F001-000123" required>
          </div>
          <div class="col-3">
            <label class="form-label">Fecha *</label>
            <input type="date" class="form-input" name="entry_date" value="<?= h($pre['date']) ?>" required>
          </div>
          <div class="col-4">
            <label class="form-label">Razón social (cliente / proveedor) *</label>
            <input class="form-input" name="party_name" value="<?= h($pre['party_name']) ?>" required>
          </div>
          <div class="col-3">
            <label class="form-label">RUC / DNI</label>
            <input class="form-input" name="party_tax_id">
          </div>
          <div class="col-3">
            <label class="form-label">Base imponible *</label>
            <input type="number" step="0.01" min="0" class="form-input" name="base_amount" value="<?= h($pre['base']) ?>" required>
          </div>
          <div class="col-2">
            <label class="form-label">No gravados</label>
            <input type="number" step="0.01" min="0" class="form-input" name="non_taxed" value="0">
          </div>
          <div class="col-2">
            <label class="form-label">IGV %</label>
            <input type="number" step="0.01" min="0" class="form-input" name="tax_rate" value="18">
          </div>
          <div class="col-2">
            <label class="form-label">ITF</label>
            <input type="number" step="0.00001" min="0" class="form-input" name="itf" value="0">
          </div>
          <div class="col-2" id="credit-wrap">
            <label class="form-label">Crédito (compras)</label>
            <select class="form-select" name="credit_type">
              <option>18%</option>
              <option>10.5%</option>
              <option>No gravada</option>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label">Archivo de la factura * (PDF o imagen)</label>
            <input type="file" name="entry_file" class="form-input" accept=".pdf,image/*" required>
          </div>
          <div class="col-6">
            <label class="form-label">Notas</label>
            <input class="form-input" name="notes">
          </div>
        </div>
        <div class="toolbar mt-3" style="justify-content:flex-end">
          <button type="submit" class="btn btn-primary">Registrar comprobante</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ===== Listado ===== -->
  <div class="card">
    <div class="card-header">
      Comprobantes registrados
      <form method="GET" class="inline-form" style="margin-left:12px">
        <input type="hidden" name="tab" value="comprobantes">
        <select class="form-select" style="width:auto;padding:4px 8px;font-size:12.5px" name="flt" onchange="this.form.submit()">
          <option value="">Todos</option>
          <option <?= $flt === 'Venta' ? 'selected' : '' ?>>Ventas</option>
          <option <?= $flt === 'Compra' ? 'selected' : '' ?>>Compras</option>
        </select>
      </form>
      <form method="GET" class="inline-form" style="margin-left:8px">
        <input type="hidden" name="tab" value="comprobantes">
        <select class="form-select" style="width:auto;padding:4px 8px;font-size:12.5px" name="estado" onchange="this.form.submit()">
          <option value="">Estado: todos</option>
          <option <?= $fltEst === 'Borrador' ? 'selected' : '' ?>>Borrador</option>
          <option <?= $fltEst === 'Confirmado' ? 'selected' : '' ?>>Confirmado</option>
        </select>
      </form>
    </div>
    <div class="card-body p0 table-wrap">
      <table class="data">
        <thead><tr><th>Tipo</th><th>Nº</th><th>Fecha</th><th>Razón social</th><th class="num">Base</th><th class="num">IGV</th><th class="num">Total</th><th class="num">Ganancia neta</th><th>Estado</th><th>Factura</th><th class="actions"></th></tr></thead>
        <tbody>
        <?php if (!$entries): ?>
          <tr class="empty-row"><td colspan="10">No hay comprobantes registrados</td></tr>
        <?php endif; ?>
        <?php foreach ($entries as $e): ?>
          <tr>
            <td><span class="badge <?= $e['type'] === 'Venta' ? 'badge-green' : 'badge-amber' ?>"><?= h($e['type']) ?></span></td>
            <td>
              <strong><?= h($e['number']) ?></strong>
              <?php if ($e['doc_quote']): ?><div class="small muted">desde <?= h($e['doc_quote']) ?></div><?php endif; ?>
              <?php if ($e['doc_order']): ?><div class="small muted">desde <?= h($e['doc_order']) ?></div><?php endif; ?>
            </td>
            <td><?= fdate($e['entry_date']) ?></td>
            <td><?= h($e['party_name']) ?></td>
            <td class="num"><?= number_format((float)$e['base_amount'], 2) ?></td>
            <td class="num"><?= number_format((float)$e['tax_amount'], 2) ?></td>
            <td class="num"><strong><?= number_format((float)$e['total'], 2) ?></strong></td>
            <td class="num"><?= number_format((float)($e['ganancia_neta'] ?? 0), 2) ?></td>
            <td><?= $e['status'] === 'Confirmado' ? '<span class="badge badge-green">Confirmado</span>' : '<span class="badge badge-amber">Borrador</span>' ?></td>
            <td><?php if ($e['file']): ?><a class="file-name" href="uploads/<?= h($e['file']) ?>" target="_blank">ver factura</a><?php endif; ?></td>
            <td class="actions">
              <?php if ($e['status'] === 'Borrador'): ?>
                <button class="btn btn-success btn-sm" onclick="toggleConfirm(<?= (int)$e['id'] ?>)">Confirmar</button>
              <?php else: ?>
                <form class="inline-form" method="POST" onsubmit="return confirm('¿Devolver a borrador? Dejará de contar en la liquidación.')">
                  <input type="hidden" name="action" value="revert_entry">
                  <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                  <button class="btn btn-outline btn-sm" title="Volver a estado borrador">A borrador</button>
                </form>
              <?php endif; ?>
              <?php if (!$e['quotation_id'] && !$e['purchase_order_id']): ?>
              <form class="inline-form" method="POST" onsubmit="return confirm('¿Eliminar este comprobante?')">
                <input type="hidden" name="action" value="delete_entry">
                <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                <button class="btn btn-ghost-danger btn-sm">Eliminar</button>
              </form>
              <?php endif; ?>
            </td>
          </tr>
          <?php if ($e['status'] === 'Borrador'): ?>
          <tr class="hidden" id="conf-<?= (int)$e['id'] ?>">
            <td colspan="10" style="background:#f0fdf4">
              <form method="POST" enctype="multipart/form-data" class="toolbar" style="margin-bottom:0">
                <input type="hidden" name="action" value="confirm_entry">
                <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                <div class="group">
                  <strong class="small">Confirmar <?= h($e['number']) ?>:</strong>
                  <input class="form-input" name="number" value="<?= h($e['number']) ?>" placeholder="Nº de factura real" style="width:190px" title="Corrige el número si la factura real es distinto">
                  <input type="date" class="form-input" name="entry_date" value="<?= h($e['entry_date']) ?>" style="width:auto">
                  <input type="file" name="confirm_file" class="form-input" accept=".pdf,image/*" <?= $e['file'] ? '' : 'required' ?> style="width:auto">
                  <button type="submit" class="btn btn-success btn-sm">Confirmar<?= $e['file'] ? '' : ' con factura' ?></button>
                  <button type="button" class="btn btn-outline btn-sm" onclick="toggleConfirm(<?= (int)$e['id'] ?>)">Cancelar</button>
                </div>
              </form>
            </td>
          </tr>
          <?php endif; ?>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php else: ?>

  <!-- ===== RESUMEN 621 ===== -->
  <?php if ((int)$drafts['n'] > 0): ?>
  <div class="card mb-4" style="border-left:4px solid #f59e0b">
    <div class="card-body" style="padding:10px 16px;font-size:13px;color:#92400e">
      ⏳ Hay <strong><?= (int)$drafts['n'] ?> comprobante(s) en borrador</strong> sin confirmar (S/ <?= number_format((float)$drafts['monto'], 2) ?>).
      No se incluyen en esta liquidación hasta que se adjunte su factura y se confirmen en la pestaña <strong>Comprobantes</strong>.
    </div>
  </div>
  <?php endif; ?>
  <div class="toolbar">
    <form method="GET" class="group">
      <input type="hidden" name="tab" value="resumen">
      <label class="form-label" style="margin:0">Periodo:</label>
      <input type="month" name="period" class="form-input" value="<?= h($period) ?>" style="width:auto">
      <button class="btn btn-outline btn-sm">Ver</button>
    </form>
  </div>

  <div class="card mb-4">
    <div class="card-header">
      <strong><?= h($set['company_name']) ?></strong> · RUC <?= h($set['tax_id']) ?>
      <span class="muted">— RESUMEN LIQUIDACIÓN FORMULARIO VIRTUAL 621 — <?= h($mes) ?></span>
    </div>
    <div class="card-body p0 table-wrap">
      <table class="data liqui">
        <thead>
          <tr><th style="width:55%">Ventas</th><th class="num">Base Imponible</th><th class="num">IGV</th><th class="num">No Gravados</th><th class="num">Total</th></tr>
        </thead>
        <tbody>
          <tr><td class="tname">Gravadas (IGV 18.00%)</td>
              <td class="num"><?= number_format($ventasBase, 2) ?></td>
              <td class="num"><?= number_format($ventasIgv, 2) ?></td>
              <td class="num">0.00</td>
              <td class="num"><?= number_format($ventasBase + $ventasIgv, 2) ?></td></tr>
          <tr><td class="tname">No gravadas (sin exportaciones)</td>
              <td class="num">0.00</td><td class="num">0.00</td>
              <td class="num"><?= number_format($ventasNg, 2) ?></td>
              <td class="num"><?= number_format($ventasNg, 2) ?></td></tr>
          <tr class="totalrow"><td>Total ventas</td>
              <td class="num"><?= number_format($ventasBase, 2) ?></td>
              <td class="num"><?= number_format($ventasIgv, 2) ?></td>
              <td class="num"><?= number_format($ventasNg, 2) ?></td>
              <td class="num"><?= number_format($ventasBase + $ventasIgv + $ventasNg, 2) ?></td></tr>
        </tbody>
        <thead>
          <tr><th>Compras</th><th class="num">Base Imponible</th><th class="num">IGV</th><th class="num">No Gravados</th><th class="num">Total</th></tr>
        </thead>
        <tbody>
          <tr><td class="tname">Con IGV destinadas a Ventas Gravadas y/o Exportación (10.50%)</td>
              <td class="num"><?= number_format($c105Base, 2) ?></td>
              <td class="num"><?= number_format($c105Credit, 2) ?></td>
              <td class="num">0.00</td>
              <td class="num"><?= number_format($c105Base + $c105Credit, 2) ?></td></tr>
          <tr><td class="tname">Con IGV destinadas a Ventas Gravadas y/o Exportación (18.00%)</td>
              <td class="num"><?= number_format($c18Base, 2) ?></td>
              <td class="num"><?= number_format($c18Igv, 2) ?></td>
              <td class="num">0.00</td>
              <td class="num"><?= number_format($c18Base + $c18Igv, 2) ?></td></tr>
          <tr><td class="tname">No gravadas (internas)</td>
              <td class="num">0.00</td><td class="num">0.00</td>
              <td class="num"><?= number_format($cNgBase, 2) ?></td>
              <td class="num"><?= number_format($cNgBase, 2) ?></td></tr>
          <tr class="totalrow"><td>Total compras</td>
              <td class="num"><?= number_format($c18Base + $c105Base, 2) ?></td>
              <td class="num"><?= number_format($creditoCompras, 2) ?></td>
              <td class="num"><?= number_format($cNgBase, 2) ?></td>
              <td class="num"><?= number_format($cTotal, 2) ?></td></tr>
        </tbody>
        <tbody>
          <tr><td class="tname">IGV resultante del periodo</td>
              <td class="num" colspan="4"><?= number_format($igvResultante, 2) ?></td></tr>
          <tr><td class="tname">Crédito fiscal del mes anterior (<?= h($mes) ?>)</td>
              <td class="num" colspan="4"><?= number_format((float)$prow['prior_credit'], 2) ?></td></tr>
          <tr class="totalrow"><td>Crédito o Débito Acumulado del IGV</td>
              <td class="num" colspan="4"><?= number_format($igvAcumulado, 2) ?> <?= $igvAcumulado < 0 ? '(saldo a favor)' : '' ?></td></tr>
          <tr><td class="tname">Renta 3ra Categoría resultante del periodo (1.5% ventas)</td>
              <td class="num" colspan="4"><?= number_format($rentaResult, 2) ?></td></tr>
          <tr><td class="tname">Crédito del mes anterior (Renta 3ra)</td>
              <td class="num" colspan="4"><?= number_format((float)$prow['renta_prior_credit'], 2) ?></td></tr>
          <tr class="totalrow"><td>Crédito o Débito Acumulado de Renta 3ra Categoría</td>
              <td class="num" colspan="4"><?= number_format($rentaAcum, 2) ?> <?= $rentaAcum < 0 ? '(saldo a favor)' : '' ?></td></tr>
        </tbody>
        <thead>
          <tr><th colspan="5">IMPUESTOS POR PAGAR</th></tr>
        </thead>
        <tbody>
          <tr><td class="tname">Formulario virtual 621 — IGV cta propia</td>
              <td class="num" colspan="4"><?= number_format($igvPagar, 2) ?></td></tr>
          <tr><td class="tname">Formulario virtual 621 — Renta 3ra Categ.</td>
              <td class="num" colspan="4"><?= number_format($rentaPagar, 2) ?></td></tr>
          <tr><td class="tname">Formularios 617 / 648 — Ret. Dividendos e ITAN (cuotas)</td>
              <td class="num" colspan="4"><?= number_format((float)$prow['other_taxes'], 2) ?></td></tr>
          <tr class="payrow"><td>TOTAL A PAGAR</td>
              <td class="num" colspan="4">S/ <?= number_format($totalPagar, 2) ?></td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card" style="max-width:760px">
    <div class="card-header">Ajustes del periodo <?= h($mes) ?></div>
    <div class="card-body">
      <form method="POST" action="contabilidad.php?tab=resumen&period=<?= h($period) ?>">
        <input type="hidden" name="action" value="save_period">
        <div class="form-row">
          <div class="col-4">
            <label class="form-label">Crédito fiscal IGV mes anterior</label>
            <input type="number" step="0.01" class="form-input" name="prior_credit" value="<?= h($prow['prior_credit'] + 0) ?>">
          </div>
          <div class="col-4">
            <label class="form-label">Crédito Renta 3ra mes anterior</label>
            <input type="number" step="0.01" class="form-input" name="renta_prior_credit" value="<?= h($prow['renta_prior_credit'] + 0) ?>">
          </div>
          <div class="col-4">
            <label class="form-label">Otros impuestos (F.617 + F.648)</label>
            <input type="number" step="0.01" class="form-input" name="other_taxes" value="<?= h($prow['other_taxes'] + 0) ?>">
          </div>
          <div class="col-12">
            <label class="form-label">Notas</label>
            <input class="form-input" name="notes" value="<?= h($prow['notes']) ?>">
          </div>
        </div>
        <div class="toolbar mt-3" style="justify-content:flex-end">
          <button type="submit" class="btn btn-primary">Guardar ajustes</button>
        </div>
      </form>
    </div>
  </div>

  <?php endif; ?>
</div>

<script>
function toggleConfirm(id) {
    document.getElementById('conf-' + id).classList.toggle('hidden');
}
</script>
</body>
</html>
