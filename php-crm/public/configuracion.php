<?php
/**
 * Configuración de la empresa: datos principales, contacto y logo.
 * Estos datos aparecen en el encabezado de cotizaciones y órdenes de compra.
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();
require_perm('configuracion');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $companyName = trim($_POST['company_name'] ?? '');
    if ($companyName === '') {
        flash_set('err', 'El nombre de la empresa es obligatorio.');
    } else {
        $logo = $_POST['current_logo'] ?? '';
        $newLogo = save_upload('logo', 'logos', ['jpg', 'jpeg', 'png', 'webp', 'svg']);
        if ($newLogo !== null) {
            delete_upload($logo ?: null);
            $logo = $newLogo;
        }
        $signature = $_POST['current_signature'] ?? '';
        $newSignature = save_upload('signature', 'logos', ['jpg', 'jpeg', 'png', 'webp']);
        if ($newSignature !== null) {
            delete_upload($signature ?: null);
            $signature = $newSignature;
        }
        $pdo->prepare("UPDATE settings SET company_name=?, tax_id=?, address=?, phone=?, email=?, website=?, logo=?, signature=? WHERE id=1")
            ->execute([
                $companyName,
                trim($_POST['tax_id'] ?? ''),
                trim($_POST['address'] ?? ''),
                trim($_POST['phone'] ?? ''),
                trim($_POST['email'] ?? ''),
                trim($_POST['website'] ?? ''),
                $logo,
                $signature,
            ]);
        flash_set('ok', 'Configuración guardada correctamente.');
    }
    header('Location: configuracion.php');
    exit;
}

$s = settings();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM Lite - Configuración</title>
<link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>
<?php require __DIR__ . '/_menu.php'; ?>

<div class="container">
  <h1 class="page-title">Configuración de la empresa</h1>
  <p class="page-sub">Estos datos se imprimen en el encabezado de las cotizaciones y órdenes de compra</p>

  <?= flash_render() ?>

  <div class="card" style="max-width:760px">
    <div class="card-header">Datos de la empresa</div>
    <div class="card-body">
      <form method="POST" action="configuracion.php" enctype="multipart/form-data">
        <input type="hidden" name="current_logo" value="<?= h($s['logo']) ?>">

        <div class="form-row">
          <div class="col-6">
            <label class="form-label">Nombre / Razón social *</label>
            <input class="form-input" name="company_name" value="<?= h($s['company_name']) ?>" required>
          </div>
          <div class="col-3">
            <label class="form-label">RUC</label>
            <input class="form-input" name="tax_id" value="<?= h($s['tax_id']) ?>">
          </div>
          <div class="col-3">
            <label class="form-label">Teléfono</label>
            <input class="form-input" name="phone" value="<?= h($s['phone']) ?>">
          </div>
          <div class="col-6">
            <label class="form-label">Correo de contacto</label>
            <input type="email" class="form-input" name="email" value="<?= h($s['email']) ?>">
          </div>
          <div class="col-6">
            <label class="form-label">Sitio web</label>
            <input class="form-input" name="website" value="<?= h($s['website']) ?>" placeholder="www.miempresa.com">
          </div>
          <div class="col-12">
            <label class="form-label">Dirección</label>
            <input class="form-input" name="address" value="<?= h($s['address']) ?>">
          </div>
          <div class="col-6">
            <label class="form-label">Logo (aparece en los documentos)</label>
            <input type="file" name="logo" class="form-input" accept="image/*">
            <div class="form-hint">Formatos: JPG, PNG, WebP, SVG. Máx. recomendado 500&nbsp;KB.</div>
          </div>
          <div class="col-6">
            <label class="form-label">Logo actual</label>
            <div class="logo-frame" style="position:relative">
              <?php if ($s['logo']): ?>
                <img src="uploads/<?= h($s['logo']) ?>" alt="Logo">
              <?php else: ?>
                <span>Sin logo</span>
              <?php endif; ?>
            </div>
          </div>
          <div class="col-6">
            <label class="form-label">Firma (aparece en cotización y orden de compra)</label>
            <input type="file" name="signature" class="form-input" accept="image/*">
            <div class="form-hint">Formato recomendado: PNG con fondo transparente. Máx. recomendado 500&nbsp;KB.</div>
          </div>
          <div class="col-6">
            <label class="form-label">Firma actual</label>
            <div class="logo-frame" style="position:relative">
              <?php if ($s['signature']): ?>
                <img src="uploads/<?= h($s['signature']) ?>" alt="Firma">
              <?php else: ?>
                <span>Sin firma</span>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <input type="hidden" name="current_logo" value="<?= h($s['logo']) ?>">
        <input type="hidden" name="current_signature" value="<?= h($s['signature']) ?>">

        <div class="toolbar mt-3" style="justify-content:flex-end">
          <button type="submit" class="btn btn-primary">Guardar configuración</button>
        </div>
      </form>
    </div>
  </div>
</div>
</body>
</html>
