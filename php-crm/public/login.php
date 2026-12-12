<?php
/**
 * Login del CRM - estilos 100% locales (sin CDN)
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');

if (current_user()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare("SELECT id, name, email, password, role, active FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && (int)$user['active'] === 1 && password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'    => (int)$user['id'],
            'name'  => $user['name'],
            'email' => $user['email'],
            'role'  => $user['role'],
        ];
        header('Location: dashboard.php');
        exit;
    }
    $error = 'Credenciales inválidas';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM Lite - Iniciar Sesión</title>
<link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <div class="login-brand">CRM Lite</div>
    <div class="login-sub">Cotizaciones y órdenes de compra</div>

    <?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>

    <form method="POST" action="login.php">
      <div class="mb-3">
        <label class="form-label">Correo electrónico</label>
        <input type="email" name="email" class="form-input" value="admin@crm.local" required autofocus>
      </div>
      <div class="mb-3">
        <label class="form-label">Contraseña</label>
        <input type="password" name="password" class="form-input" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Iniciar Sesión</button>
    </form>
  </div>
</div>
</body>
</html>
