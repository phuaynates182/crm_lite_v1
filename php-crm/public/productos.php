<?php
/**
 * Módulo de Productos y Servicios: catálogo usado en cotizaciones y órdenes de compra.
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();
require_perm('productos');
$pdo = db();

$edit = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id   = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $type = ($_POST['type'] ?? 'Producto') === 'Servicio' ? 'Servicio' : 'Producto';
        if ($name === '') {
            flash_set('err', 'El nombre es obligatorio.');
        } else {
            $exchangeRate = (float)($_POST['exchange_rate'] ?? 3.80);
            $data = [
                trim($_POST['code'] ?? ''),
                $name,
                $type,
                trim($_POST['unit'] ?? 'UNIDAD'),
                max(0, (float)($_POST['cost'] ?? 0)),
                max(0, (float)($_POST['unit_price'] ?? 0)),
                $exchangeRate,
                isset($_POST['active']) ? 1 : 0,
            ];
            try {
                if ($id > 0) {
                    $pdo->prepare("UPDATE products SET code=?, name=?, type=?, unit=?, cost=?, unit_price=?, exchange_rate=?, active=? WHERE id=?")
                        ->execute([...$data, $id]);
                    flash_set('ok', ucfirst(strtolower($type)) . ' actualizado.');
                } else {
                    $pdo->prepare("INSERT INTO products (code, name, type, unit, cost, unit_price, exchange_rate, active) VALUES (?,?,?,?,?,?,?,?)")
                        ->execute($data);
                    flash_set('ok', ucfirst(strtolower($type)) . ' agregado al catálogo.');
                }
            } catch (PDOException $e) {
                flash_set('err', 'Error al guardar.');
            }
        }
        header('Location: productos.php');
        exit;
    }

    if ($action === 'delete') {
        $pdo->prepare("DELETE FROM products WHERE id=?")->execute([(int)($_POST['id'] ?? 0)]);
        flash_set('ok', 'Eliminado del catálogo.');
        header('Location: productos.php');
        exit;
    }
}

if (isset($_GET['edit'])) {
    $st = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}

$products = $pdo->query("SELECT * FROM products ORDER BY type, name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM Lite - Productos y Servicios</title>
<link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>
<?php require __DIR__ . '/_menu.php'; ?>

<div class="container">
  <h1 class="page-title">Productos y Servicios</h1>
  <p class="page-sub">Catálogo disponible para cotizaciones y órdenes de compra</p>

  <?= flash_render() ?>

  <div class="card mb-4">
    <div class="card-header"><?= $edit ? 'Editar: ' . h($edit['name']) : 'Agregar al catálogo' ?></div>
    <div class="card-body">
      <form method="POST" action="productos.php">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
        <div class="form-row">
          <div class="col-2">
            <label class="form-label">Código</label>
            <input class="form-input" name="code" value="<?= h($edit['code'] ?? '') ?>" placeholder="P-001">
          </div>
          <div class="col-5">
            <label class="form-label">Nombre *</label>
            <input class="form-input" name="name" value="<?= h($edit['name'] ?? '') ?>" placeholder="Ej: Laptop Lenovo ThinkPad E16" required>
          </div>
          <div class="col-2">
            <label class="form-label">Tipo</label>
            <select class="form-select" name="type">
              <option <?= ($edit['type'] ?? '') === 'Producto' ? 'selected' : '' ?>>Producto</option>
              <option <?= ($edit['type'] ?? '') === 'Servicio' ? 'selected' : '' ?>>Servicio</option>
            </select>
          </div>
          <div class="col-2">
            <label class="form-label">Unidad</label>
            <input class="form-input" name="unit" value="<?= h($edit['unit'] ?? 'UNIDAD') ?>" placeholder="UNIDAD / HORA / MES">
          </div>
          <div class="col-3">
            <label class="form-label">Costo (S/, sin IGV)</label>
            <input type="number" step="0.01" min="0" class="form-input" name="cost" value="<?= h(($edit['cost'] ?? 0) + 0) ?>" placeholder="0.00">
          </div>
          <div class="col-3">
            <label class="form-label">Precio venta (S/, sin IGV)</label>
            <input type="number" step="0.01" min="0" class="form-input" name="unit_price" value="<?= h(($edit['unit_price'] ?? 0) + 0) ?>">
          </div>
          <div class="col-3">
            <label class="form-label">Tipo de cambio (USD → S/)</label>
            <input type="number" step="0.001" min="0" class="form-input" name="exchange_rate" value="<?= h(($edit['exchange_rate'] ?? 3.80) + 0) ?>" placeholder="3.800">
          </div>
          <div class="col-3">
            <label class="form-label">&nbsp;</label>
            <label style="display:flex;align-items:center;gap:8px;font-size:13px;color:#475569">
              <input type="checkbox" name="active" <?= !$edit || (int)$edit['active'] === 1 ? 'checked' : '' ?>> Activo en el catálogo
            </label>
          </div>
          <div class="col-6" style="display:flex;align-items:flex-end;justify-content:flex-end;gap:8px">
            <?php if ($edit): ?><a class="btn btn-outline" href="productos.php">Cancelar</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $edit ? 'Guardar cambios' : 'Agregar' ?></button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <div class="toolbar mb-4" style="justify-content:flex-end">
    <a class="btn btn-outline" href="crm-tools.php?action=export&type=products">Exportar CSV</a>
    <form class="inline-form" method="POST" action="crm-tools.php" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center">
      <input type="hidden" name="action" value="import">
      <input type="hidden" name="type" value="products">
      <label class="form-label" style="margin:0">Importar CSV</label>
      <input type="file" name="file" accept=".csv" style="width:auto">
      <button class="btn btn-outline" type="submit">Importar</button>
    </form>
  </div>

  <div class="card">
    <div class="card-header">Catálogo (<?= count($products) ?>)</div>
    <div class="card-body p0 table-wrap">
      <table class="data">
        <thead><tr><th>Código</th><th>Nombre</th><th>Tipo</th><th>Unidad</th><th class="num">Costo (sin IGV)</th><th class="num">Precio venta (sin IGV)</th><th class="num">Margen</th><th>Estado</th><th class="actions">Acciones</th></tr></thead>
        <tbody>
        <?php if (!$products): ?>
          <tr class="empty-row"><td colspan="9">Catálogo vacío</td></tr>
        <?php endif; ?>
        <?php foreach ($products as $p):
            $cost  = (float)$p['cost'];
            $price = (float)$p['unit_price'];
            $exchangeRate = (float)($p['exchange_rate'] ?? 3.80);
            $costS = round($cost * $exchangeRate, 2);
            $priceS = round($price * $exchangeRate, 2);
            $margenAbs = $priceS - $costS;
            $margenPct = ($priceS > 0 && $costS > 0) ? ($margenAbs / $priceS * 100) : null;
            if ($margenPct !== null) {
                $mClase = $margenPct >= 20 ? 'badge-green' : ($margenPct >= 10 ? 'badge-amber' : 'badge-red');
            }
        ?>
          <tr>
            <td><?= h($p['code'] ?: '—') ?></td>
            <td><strong><?= h($p['name']) ?></strong></td>
            <td><span class="badge <?= $p['type'] === 'Servicio' ? 'badge-violet' : 'badge-blue' ?>"><?= h($p['type']) ?></span></td>
            <td><?= h($p['unit']) ?></td>
            <td class="num"><?= number_format($costS, 2) ?></td>
            <td class="num"><?= number_format($priceS, 2) ?></td>
            <td class="num"><?php if ($margenPct === null): ?><span class="muted">—</span><?php else: ?><span class="badge <?= $mClase ?>" title="Utilidad fuera de impuestos: precio venta − costo">S/ <?= number_format($margenAbs, 2) ?> · <?= number_format($margenPct, 1) ?>%</span><?php endif; ?></td>
            <td><?= (int)$p['active'] === 1 ? '<span class="badge badge-green">Activo</span>' : '<span class="badge badge-gray">Inactivo</span>' ?></td>
            <td class="actions">
              <a class="btn btn-outline btn-sm" href="productos.php?edit=<?= (int)$p['id'] ?>">Editar</a>
              <form class="inline-form" method="POST" onsubmit="return confirm('¿Eliminar del catálogo?')">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <button class="btn btn-ghost-danger btn-sm">Eliminar</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
</body>
</html>
