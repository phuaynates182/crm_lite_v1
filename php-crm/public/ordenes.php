<?php
/**
 * Módulo de Órdenes de Compra: listado, estados y cotización del proveedor adjunta.
 * Estados: Borrador → Enviado → Atendido / Cancelado.
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();
require_perm('ordenes');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);

    if ($action === 'status') {
        $status = $_POST['status'] ?? 'Borrador';
        if (!in_array($status, ['Borrador', 'Enviado', 'Atendido', 'Cancelado'], true)) {
            $status = 'Borrador';
        }
        $pdo->prepare("UPDATE purchase_orders SET status = ? WHERE id = ?")->execute([$status, $id]);
        sync_order_entry($id); // cancelar retira el borrador de contabilidad
        flash_set('ok', 'Estado actualizado.');
        header('Location: ordenes.php');
        exit;
    }

    if ($action === 'adjuntar') {
        $file = save_upload('supplier_quote', 'proveedores', ['pdf', 'jpg', 'jpeg', 'png', 'webp']);
        if ($file === null) {
            flash_set('err', 'Se requiere un archivo válido (PDF o imagen) de la cotización del proveedor.');
        } else {
            $st = $pdo->prepare("SELECT supplier_quote_file FROM purchase_orders WHERE id = ?");
            $st->execute([$id]);
            delete_upload($st->fetchColumn() ?: null);
            $pdo->prepare("UPDATE purchase_orders SET supplier_quote_file = ? WHERE id = ?")->execute([$file, $id]);
            flash_set('ok', 'Cotización del proveedor adjuntada.');
        }
        header('Location: ordenes.php');
        exit;
    }

    if ($action === 'delete') {
        // borrar el borrador vinculado en contabilidad (si estaba confirmado, se conserva desvinculado)
        $st = $pdo->prepare("SELECT status FROM accounting_entries WHERE purchase_order_id = ?");
        $st->execute([$id]);
        $entryStatus = $st->fetchColumn();
        if ($entryStatus === 'Borrador') {
            $stF = $pdo->prepare("SELECT file FROM accounting_entries WHERE purchase_order_id = ?");
            $stF->execute([$id]);
            delete_upload($stF->fetchColumn() ?: null);
            $pdo->prepare("DELETE FROM accounting_entries WHERE purchase_order_id = ?")->execute([$id]);
        }
        $st = $pdo->prepare("SELECT supplier_quote_file FROM purchase_orders WHERE id = ?");
        $st->execute([$id]);
        delete_upload($st->fetchColumn() ?: null);
        $pdo->prepare("DELETE FROM purchase_orders WHERE id = ?")->execute([$id]);
        flash_set('ok', 'Orden de compra eliminada.');
        header('Location: ordenes.php');
        exit;
    }
}

$orders = $pdo->query("
    SELECT po.*, s.name supplier_name, ae.status entry_status
    FROM purchase_orders po
    LEFT JOIN suppliers s ON po.supplier_id = s.id
    LEFT JOIN accounting_entries ae ON ae.purchase_order_id = po.id
    ORDER BY po.created_at DESC, po.id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM Lite - Órdenes de Compra</title>
<link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>
<?php require __DIR__ . '/_menu.php'; ?>

<div class="container">
  <div class="toolbar">
    <div>
      <h1 class="page-title">Órdenes de Compra</h1>
      <p class="page-sub" style="margin-bottom:0">Órdenes emitidas a proveedores</p>
    </div>
    <a class="btn btn-primary" href="orden-form.php">+ Nueva Orden de Compra</a>
  </div>

  <?= flash_render() ?>

  <div class="card">
    <div class="card-body p0 table-wrap">
      <table class="data">
        <thead>
          <tr>
            <th>Nº OC</th><th>Proveedor</th><th class="num">Total</th><th>Estado</th>
            <th>Cot. proveedor</th><th>Fecha</th><th class="actions">Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$orders): ?>
          <tr class="empty-row"><td colspan="7">No hay órdenes de compra registradas</td></tr>
        <?php endif; ?>
        <?php foreach ($orders as $o): ?>
          <tr>
            <td>
              <strong><?= h($o['number']) ?></strong>
              <?php if (can('contabilidad') && $o['entry_status']): ?>
                <?php if ($o['entry_status'] === 'Confirmado'): ?>
                  <div><span class="badge badge-blue" title="Factura confirmada en Contabilidad">contab. ✓</span></div>
                <?php else: ?>
                  <div><span class="badge badge-amber" title="Comprobante borrador en Contabilidad, pendiente de factura">contab. borrador</span></div>
                <?php endif; ?>
              <?php endif; ?>
            </td>
            <td><?= h($o['supplier_name'] ?? '—') ?></td>
            <td class="num"><?= money((float)$o['total'], $o['currency']) ?></td>
            <td>
              <form method="POST" class="inline-form">
                <input type="hidden" name="action" value="status">
                <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                <select name="status" class="form-select" style="width:auto;padding:5px 8px;font-size:12.5px" onchange="this.form.submit()">
                  <?php foreach (['Borrador', 'Enviado', 'Atendido', 'Cancelado'] as $s): ?>
                    <option <?= $o['status'] === $s ? 'selected' : '' ?>><?= $s ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </td>
            <td>
              <?php if ($o['supplier_quote_file']): ?>
                <a class="file-name" href="uploads/<?= h($o['supplier_quote_file']) ?>" target="_blank">ver archivo</a>
              <?php else: ?>
                <span class="muted small">sin adjuntar</span>
              <?php endif; ?>
            </td>
            <td><?= fdate($o['issue_date']) ?></td>
            <td class="actions">
              <a class="btn btn-outline btn-sm" href="orden-ver.php?id=<?= (int)$o['id'] ?>">Ver</a>
              <a class="btn btn-outline btn-sm" href="orden-form.php?id=<?= (int)$o['id'] ?>">Editar</a>
              <button class="btn btn-success btn-sm" onclick="toggleAdj(<?= (int)$o['id'] ?>)">Adjuntar</button>
              <form class="inline-form" method="POST" onsubmit="return confirm('¿Eliminar esta orden de compra?')">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                <button class="btn btn-ghost-danger btn-sm">Eliminar</button>
              </form>
            </td>
          </tr>
          <tr class="hidden" id="adj-<?= (int)$o['id'] ?>">
            <td colspan="7" style="background:#f0fdf4">
              <form method="POST" enctype="multipart/form-data" class="toolbar" style="margin-bottom:0">
                <input type="hidden" name="action" value="adjuntar">
                <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                <div class="group">
                  <strong class="small">Cotización del proveedor (<?= h($o['number']) ?>):</strong>
                  <input type="file" name="supplier_quote" class="form-input" accept=".pdf,image/*" required style="width:auto">
                  <button type="submit" class="btn btn-success btn-sm">Adjuntar</button>
                  <button type="button" class="btn btn-outline btn-sm" onclick="toggleAdj(<?= (int)$o['id'] ?>)">Cancelar</button>
                </div>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
function toggleAdj(id) {
    document.getElementById('adj-' + id).classList.toggle('hidden');
}
</script>
</body>
</html>
