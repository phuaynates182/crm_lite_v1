<?php
/**
 * Módulo de Clientes: alta, edición, listado y eliminación
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();
require_perm('clientes');
$pdo = db();

$edit = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id   = (int)($_POST['id'] ?? 0);
        $data = [
            trim($_POST['name'] ?? ''),
            trim($_POST['contact_name'] ?? ''),
            trim($_POST['tax_id'] ?? ''),
            trim($_POST['email'] ?? ''),
            trim($_POST['phone'] ?? ''),
            trim($_POST['address'] ?? ''),
        ];
        if ($data[0] === '') {
            flash_set('err', 'El nombre / razón social es obligatorio.');
        } else {
            try {
                if ($id > 0) {
                    $pdo->prepare("UPDATE clients SET name=?, contact_name=?, tax_id=?, email=?, phone=?, address=? WHERE id=?")
                        ->execute([...$data, $id]);
                    flash_set('ok', 'Cliente actualizado.');
                } else {
                    $pdo->prepare("INSERT INTO clients (name, contact_name, tax_id, email, phone, address) VALUES (?,?,?,?,?,?)")
                        ->execute($data);
                    flash_set('ok', 'Cliente registrado.');
                }
            } catch (PDOException $e) {
                flash_set('err', 'Error al guardar el cliente.');
            }
        }
        header('Location: clientes.php');
        exit;
    }

    if ($action === 'delete') {
        try {
            $pdo->prepare("DELETE FROM clients WHERE id=?")->execute([(int)($_POST['id'] ?? 0)]);
            flash_set('ok', 'Cliente eliminado.');
        } catch (PDOException $e) {
            flash_set('err', 'No se puede eliminar: tiene cotizaciones asociadas.');
        }
        header('Location: clientes.php');
        exit;
    }
}

if (isset($_GET['edit'])) {
    $st = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}

$clients = $pdo->query("SELECT * FROM clients ORDER BY name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM Lite - Clientes</title>
<link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>
<?php require __DIR__ . '/_menu.php'; ?>

<div class="container">
  <h1 class="page-title">Clientes</h1>
  <p class="page-sub">Datos de contacto y facturación de tus clientes</p>

  <?= flash_render() ?>

  <div class="card mb-4">
    <div class="card-header"><?= $edit ? 'Editar cliente: ' . h($edit['name']) : 'Nuevo cliente' ?></div>
    <div class="card-body">
      <form method="POST" action="clientes.php">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
        <div class="form-row">
          <div class="col-6">
            <label class="form-label">Nombre / Razón social *</label>
            <input class="form-input" name="name" value="<?= h($edit['name'] ?? '') ?>" required>
          </div>
          <div class="col-3">
            <label class="form-label">RUC / DNI</label>
            <input class="form-input" name="tax_id" value="<?= h($edit['tax_id'] ?? '') ?>">
          </div>
          <div class="col-3">
            <label class="form-label">Persona de contacto</label>
            <input class="form-input" name="contact_name" value="<?= h($edit['contact_name'] ?? '') ?>">
          </div>
          <div class="col-4">
            <label class="form-label">Correo</label>
            <input type="email" class="form-input" name="email" value="<?= h($edit['email'] ?? '') ?>">
          </div>
          <div class="col-4">
            <label class="form-label">Teléfono</label>
            <input class="form-input" name="phone" value="<?= h($edit['phone'] ?? '') ?>">
          </div>
          <div class="col-4">
            <label class="form-label">Dirección</label>
            <input class="form-input" name="address" value="<?= h($edit['address'] ?? '') ?>">
          </div>
        </div>
        <div class="toolbar mt-3" style="justify-content:flex-end">
          <?php if ($edit): ?><a class="btn btn-outline" href="clientes.php">Cancelar</a><?php endif; ?>
          <button type="submit" class="btn btn-primary"><?= $edit ? 'Guardar cambios' : 'Registrar cliente' ?></button>
        </div>
      </form>
    </div>
  </div>

  <div class="toolbar mb-4" style="justify-content:flex-end">
    <a class="btn btn-outline" href="crm-tools.php?action=export&type=customers">Exportar CSV</a>
    <form class="inline-form" method="POST" action="crm-tools.php" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center">
      <input type="hidden" name="action" value="import">
      <input type="hidden" name="type" value="customers">
      <label class="form-label" style="margin:0">Importar CSV</label>
      <input type="file" name="file" accept=".csv" style="width:auto">
      <button class="btn btn-outline" type="submit">Importar</button>
    </form>
  </div>

  <div class="card">
    <div class="card-header">Listado (<?= count($clients) ?>)</div>
    <div class="card-body p0 table-wrap">
      <table class="data">
        <thead><tr><th>Nombre</th><th>RUC / DNI</th><th>Contacto</th><th>Correo</th><th>Teléfono</th><th class="actions">Acciones</th></tr></thead>
        <tbody>
        <?php if (!$clients): ?>
          <tr class="empty-row"><td colspan="6">No hay clientes registrados</td></tr>
        <?php endif; ?>
        <?php foreach ($clients as $c): ?>
          <tr>
            <td><strong><?= h($c['name']) ?></strong></td>
            <td><?= h($c['tax_id'] ?: '—') ?></td>
            <td><?= h($c['contact_name'] ?: '—') ?></td>
            <td><?= h($c['email'] ?: '—') ?></td>
            <td><?= h($c['phone'] ?: '—') ?></td>
            <td class="actions">
              <a class="btn btn-outline btn-sm" href="clientes.php?edit=<?= (int)$c['id'] ?>">Editar</a>
              <form class="inline-form" method="POST" onsubmit="return confirm('¿Eliminar este cliente?')">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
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
