<?php
/**
 * Módulo de Cotizaciones: listado, cambio de estado y facturación.
 * Estados: Borrador → Enviado → Facturado (requiere nº de factura + archivo).
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();
require_perm('cotizaciones');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);

    if ($action === 'status') {
        $status = $_POST['status'] ?? 'Borrador';
        if (!in_array($status, ['Borrador', 'Enviado', 'Facturado'], true)) {
            $status = 'Borrador';
        }
        if ($status === 'Facturado') {
            $st = $pdo->prepare("SELECT invoice_number FROM quotations WHERE id = ?");
            $st->execute([$id]);
            if (!$st->fetchColumn()) {
                flash_set('err', 'Para marcar como Facturado usa el botón "Facturar" (número y archivo de factura).');
                header('Location: cotizaciones.php');
                exit;
            }
        }
        $pdo->prepare("UPDATE quotations SET status = ? WHERE id = ?")->execute([$status, $id]);
        sync_quotation_entry($id); // crea/quita el comprobante en contabilidad
        flash_set('ok', 'Estado actualizado.');
        header('Location: cotizaciones.php');
        exit;
    }

    if ($action === 'facturar') {
        $invoiceNumber = trim($_POST['invoice_number'] ?? '');
        $file = save_upload('invoice_file', 'facturas', ['pdf', 'jpg', 'jpeg', 'png', 'webp']);
        if ($invoiceNumber === '' || $file === null) {
            flash_set('err', 'Se requiere el número de factura y el archivo de la factura (PDF o imagen).');
        } else {
            $st = $pdo->prepare("SELECT invoice_file FROM quotations WHERE id = ?");
            $st->execute([$id]);
            delete_upload($st->fetchColumn() ?: null);
            $pdo->prepare("UPDATE quotations SET status='Facturado', invoice_number=?, invoice_file=? WHERE id=?")
                ->execute([$invoiceNumber, $file, $id]);
            sync_quotation_entry($id); // comprobante borrador automático en contabilidad
            flash_set('ok', "Factura $invoiceNumber registrada, cotización Facturada y venta enviada a Contabilidad (borrador).");
        }
        header('Location: cotizaciones.php');
        exit;
    }

    if ($action === 'quitar_factura') {
        $st = $pdo->prepare("SELECT invoice_file FROM quotations WHERE id = ?");
        $st->execute([$id]);
        delete_upload($st->fetchColumn() ?: null);
        $pdo->prepare("UPDATE quotations SET status='Enviado', invoice_number=NULL, invoice_file=NULL WHERE id=?")
            ->execute([$id]);
        sync_quotation_entry($id); // retira también el comprobante de contabilidad
        flash_set('ok', 'Factura retirada; la cotización volvió a estado Enviado.');
        header('Location: cotizaciones.php');
        exit;
    }

    if ($action === 'delete') {
        // retirar primero el comprobante vinculado en contabilidad (y su archivo)
        $st = $pdo->prepare("SELECT file FROM accounting_entries WHERE quotation_id = ?");
        $st->execute([$id]);
        delete_upload($st->fetchColumn() ?: null);
        $pdo->prepare("DELETE FROM accounting_entries WHERE quotation_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM quotations WHERE id = ?")->execute([$id]);
        flash_set('ok', 'Cotización eliminada.');
        header('Location: cotizaciones.php');
        exit;
    }
}

/* Alcance por vendedor (Versión 2): no-admin solo ve sus cotizaciones */
$me     = current_user();
$scope = ($me && ($me['role'] ?? '') !== 'admin') ? (int)$me['id'] : 0;
$qScope = $scope ? "AND created_by = $scope" : '';

$quotes = $pdo->query("
    SELECT q.*, c.name client_name, ae.status entry_status
    FROM quotations q
    LEFT JOIN clients c ON q.client_id = c.id
    LEFT JOIN accounting_entries ae ON ae.quotation_id = q.id
    $qScope
    ORDER BY q.created_at DESC, q.id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM Lite - Cotizaciones</title>
<link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>
<?php require __DIR__ . '/_menu.php'; ?>

<div class="container">
  <div class="toolbar">
    <div>
      <h1 class="page-title">Cotizaciones</h1>
      <p class="page-sub" style="margin-bottom:0">Estados: Borrador → Enviado → Facturado</p>
    </div>
    <a class="btn btn-primary" href="cotizacion-form.php">+ Nueva Cotización</a>
  </div>

  <?= flash_render() ?>

  <div class="card">
    <div class="card-body p0 table-wrap">
      <table class="data">
        <thead>
          <tr>
            <th>Nº</th><th>Cliente</th><th class="num">Total</th><th>Estado</th>
            <th>Factura</th><th>Fecha</th><th class="actions">Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$quotes): ?>
          <tr class="empty-row"><td colspan="7">No hay cotizaciones registradas</td></tr>
        <?php endif; ?>
        <?php foreach ($quotes as $q): ?>
          <tr>
            <td><strong><?= h($q['number']) ?></strong></td>
            <td><?= h($q['client_name'] ?? '—') ?></td>
            <td class="num"><?= money((float)$q['total'], $q['currency']) ?></td>
            <td>
              <form method="POST" class="inline-form">
                <input type="hidden" name="action" value="status">
                <input type="hidden" name="id" value="<?= (int)$q['id'] ?>">
                <select name="status" class="form-select" style="width:auto;padding:5px 8px;font-size:12.5px" onchange="this.form.submit()">
                  <?php foreach (['Borrador', 'Enviado', 'Facturado'] as $s): ?>
                    <option <?= $q['status'] === $s ? 'selected' : '' ?>><?= $s ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </td>
            <td>
              <?php if ($q['status'] === 'Facturado'): ?>
                <span class="badge badge-green"><?= h($q['invoice_number']) ?></span>
                <?php if ($q['invoice_file']): ?>
                  <a class="file-name" href="uploads/<?= h($q['invoice_file']) ?>" target="_blank">ver archivo</a>
                <?php endif; ?>
                <?php if (can('contabilidad')): ?>
                  <?php if ($q['entry_status'] === 'Confirmado'): ?>
                    <span class="badge badge-blue" title="El comprobante ya fue confirmado en Contabilidad">en contabilidad ✓</span>
                  <?php else: ?>
                    <span class="badge badge-amber" title="Venta enviada automáticamente a Contabilidad; adjunta/confirmaste la factura allí">en contabilidad (borrador)</span>
                  <?php endif; ?>
                <?php endif; ?>
              <?php else: ?>
                <span class="muted small">—</span>
              <?php endif; ?>
            </td>
            <td><?= fdate($q['issue_date']) ?></td>
            <td class="actions">
              <a class="btn btn-outline btn-sm" href="cotizacion-ver.php?id=<?= (int)$q['id'] ?>">Ver</a>
              <a class="btn btn-outline btn-sm" href="cotizacion-form.php?id=<?= (int)$q['id'] ?>">Editar</a>
              <?php if ($q['status'] !== 'Facturado'): ?>
                <button class="btn btn-success btn-sm" onclick="toggleInvoice(<?= (int)$q['id'] ?>)">Facturar</button>
              <?php else: ?>
                <form class="inline-form" method="POST" onsubmit="return confirm('¿Retirar la factura y volver a Enviado?')">
                  <input type="hidden" name="action" value="quitar_factura">
                  <input type="hidden" name="id" value="<?= (int)$q['id'] ?>">
                  <button class="btn btn-outline btn-sm">Quitar factura</button>
                </form>
              <?php endif; ?>
              <form class="inline-form" method="POST" onsubmit="return confirm('¿Eliminar esta cotización?')">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$q['id'] ?>">
                <button class="btn btn-ghost-danger btn-sm">Eliminar</button>
              </form>
            </td>
          </tr>
          <?php if ($q['status'] !== 'Facturado'): ?>
          <tr class="hidden" id="inv-<?= (int)$q['id'] ?>">
            <td colspan="7" style="background:#f0fdf4">
              <form method="POST" enctype="multipart/form-data" class="toolbar" style="margin-bottom:0">
                <input type="hidden" name="action" value="facturar">
                <input type="hidden" name="id" value="<?= (int)$q['id'] ?>">
                <div class="group">
                  <strong class="small">Facturar <?= h($q['number']) ?>:</strong>
                  <input class="form-input" name="invoice_number" placeholder="Nº de factura (ej. F001-000123)" required style="width:220px">
                  <input type="file" name="invoice_file" class="form-input" accept=".pdf,image/*" required style="width:auto">
                  <button type="submit" class="btn btn-success btn-sm">Guardar factura</button>
                  <button type="button" class="btn btn-outline btn-sm" onclick="toggleInvoice(<?= (int)$q['id'] ?>)">Cancelar</button>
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
</div>

<script>
function toggleInvoice(id) {
    document.getElementById('inv-' + id).classList.toggle('hidden');
}
</script>
</body>
</html>
