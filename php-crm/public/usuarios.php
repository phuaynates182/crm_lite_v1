<?php
/**
 * Módulo de Usuarios (solo admin): alta/edición con roles y activación.
 * Roles: admin (todo), ventas, compras, contable, consulta.
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();
require_perm('usuarios');
$pdo = db();

$edit = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id     = (int)($_POST['id'] ?? 0);
        $name   = trim($_POST['name'] ?? '');
        $email  = strtolower(trim($_POST['email'] ?? ''));
        $role   = $_POST['role'] ?? 'consulta';
        $pass   = $_POST['password'] ?? '';
        $active = isset($_POST['active']) ? 1 : 0;

        $roles = ['admin', 'ventas', 'compras', 'contable', 'consulta'];
        if (!in_array($role, $roles, true)) $role = 'consulta';

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash_set('err', 'Nombre y correo válidos son obligatorios.');
        } elseif ($pass !== '' && strlen($pass) < 6) {
            flash_set('err', 'La contraseña debe tener al menos 6 caracteres.');
        } else {
            try {
                if ($id > 0) {
                    // no dejar al sistema sin admins activos
                    $st = $pdo->prepare("SELECT role, active FROM users WHERE id = ?");
                    $st->execute([$id]);
                    $old = $st->fetch();
                    if ($old && $old['role'] === 'admin' && ($role !== 'admin' || $active === 0)) {
                        $n = $pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1 AND id <> $id")->fetchColumn();
                        if ((int)$n === 0) {
                            flash_set('err', 'Debe existir al menos un administrador activo.');
                            header('Location: usuarios.php');
                            exit;
                        }
                    }
                    if ($pass !== '') {
                        $pdo->prepare("UPDATE users SET name=?, email=?, role=?, active=?, password=? WHERE id=?")
                            ->execute([$name, $email, $role, $active, password_hash($pass, PASSWORD_DEFAULT), $id]);
                    } else {
                        $pdo->prepare("UPDATE users SET name=?, email=?, role=?, active=? WHERE id=?")
                            ->execute([$name, $email, $role, $active, $id]);
                    }
                    flash_set('ok', 'Usuario actualizado.');
                } else {
                    if ($pass === '') {
                        flash_set('err', 'Define una contraseña para el nuevo usuario.');
                        header('Location: usuarios.php');
                        exit;
                    }
                    $pdo->prepare("INSERT INTO users (name, email, password, role, active) VALUES (?,?,?,?,?)")
                        ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), $role, $active]);
                    flash_set('ok', 'Usuario creado.');
                }
            } catch (PDOException $e) {
                flash_set('err', $e->getCode() == 23000 ? 'Ese correo ya está registrado.' : 'Error al guardar.');
            }
        }
        header('Location: usuarios.php');
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)current_user()['id']) {
            flash_set('err', 'No puedes eliminar tu propio usuario.');
        } else {
            $st = $pdo->prepare("SELECT role FROM users WHERE id = ?");
            $st->execute([$id]);
            $role = $st->fetchColumn();
            if ($role === 'admin') {
                $n = $pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1 AND id <> $id")->fetchColumn();
                if ((int)$n === 0) {
                    flash_set('err', 'Debe existir al menos un administrador.');
                    header('Location: usuarios.php');
                    exit;
                }
            }
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            flash_set('ok', 'Usuario eliminado.');
        }
        header('Location: usuarios.php');
        exit;
    }
}

if (isset($_GET['edit'])) {
    $st = $pdo->prepare("SELECT id, name, email, role, active FROM users WHERE id = ?");
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}

$users = $pdo->query("SELECT id, name, email, role, active, created_at FROM users ORDER BY created_at")->fetchAll();
$roleLabels = [
    'admin'    => 'Administrador — acceso total',
    'ventas'   => 'Ventas — cotizaciones, clientes, productos',
    'compras'  => 'Compras — órdenes de compra, proveedores, productos',
    'contable' => 'Contable — contabilidad, productos',
    'consulta' => 'Consulta — solo panel',
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM Lite - Usuarios</title>
<link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>
<?php require __DIR__ . '/_menu.php'; ?>

<div class="container">
  <h1 class="page-title">Usuarios</h1>
  <p class="page-sub">Cada rol solo ve los módulos que le corresponden en el menú y por URL</p>

  <?= flash_render() ?>

  <div class="card mb-4">
    <div class="card-header"><?= $edit ? 'Editar usuario: ' . h($edit['name']) : 'Nuevo usuario' ?></div>
    <div class="card-body">
      <form method="POST" action="usuarios.php">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
        <div class="form-row">
          <div class="col-3">
            <label class="form-label">Nombre *</label>
            <input class="form-input" name="name" value="<?= h($edit['name'] ?? '') ?>" required>
          </div>
          <div class="col-3">
            <label class="form-label">Correo (usuario) *</label>
            <input type="email" class="form-input" name="email" value="<?= h($edit['email'] ?? '') ?>" required>
          </div>
          <div class="col-3">
            <label class="form-label">Rol *</label>
            <select class="form-select" name="role">
              <?php foreach ($roleLabels as $r => $desc): ?>
                <option value="<?= $r ?>" <?= ($edit['role'] ?? '') === $r ? 'selected' : '' ?>><?= $desc ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-3">
            <label class="form-label">Contraseña <?= $edit ? '(vaciar = sin cambio)' : '*' ?></label>
            <input type="password" class="form-input" name="password" minlength="6" <?= $edit ? '' : 'required' ?>>
          </div>
          <div class="col-6">
            <label style="display:flex;align-items:center;gap:8px;font-size:13px;color:#475569;margin-top:6px">
              <input type="checkbox" name="active" <?= !$edit || (int)$edit['active'] === 1 ? 'checked' : '' ?>> Usuario activo (puede iniciar sesión)
            </label>
          </div>
          <div class="col-6" style="display:flex;align-items:flex-end;justify-content:flex-end;gap:8px">
            <?php if ($edit): ?><a class="btn btn-outline" href="usuarios.php">Cancelar</a><?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $edit ? 'Guardar cambios' : 'Crear usuario' ?></button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">Usuarios (<?= count($users) ?>)</div>
    <div class="card-body p0 table-wrap">
      <table class="data">
        <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th>Alta</th><th class="actions">Acciones</th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td><strong><?= h($u['name']) ?></strong> <?= (int)$u['id'] === (int)current_user()['id'] ? '<span class="badge badge-blue">tú</span>' : '' ?></td>
            <td><?= h($u['email']) ?></td>
            <td><?= h($u['role']) ?></td>
            <td><?= (int)$u['active'] === 1 ? '<span class="badge badge-green">Activo</span>' : '<span class="badge badge-red">Inactivo</span>' ?></td>
            <td><?= fdate($u['created_at']) ?></td>
            <td class="actions">
              <a class="btn btn-outline btn-sm" href="usuarios.php?edit=<?= (int)$u['id'] ?>">Editar</a>
              <?php if ((int)$u['id'] !== (int)current_user()['id']): ?>
              <form class="inline-form" method="POST" onsubmit="return confirm('¿Eliminar este usuario?')">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <button class="btn btn-ghost-danger btn-sm">Eliminar</button>
              </form>
              <?php endif; ?>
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
