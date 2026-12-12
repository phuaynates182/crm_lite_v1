<?php
/**
 * Panel principal: resumen de cotizaciones, órdenes de compra, clientes y proveedores
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();
$pdo = db();

/* ---------- Alcance por vendedor (Versión 2) ---------- */
$me     = current_user();
$scope = ($me && ($me['role'] ?? '') !== 'admin') ? (int)$me['id'] : 0;
$qs     = $scope ? 'AND created_by = ' . $scope : '';

$stats = $pdo->query("
    SELECT
        (SELECT COUNT(*) FROM quotations WHERE 1=1 $qs)                                        AS q_total,
        (SELECT COUNT(*) FROM quotations WHERE status = 'Borrador' $qs)              AS q_borrador,
        (SELECT COUNT(*) FROM quotations WHERE status = 'Enviado' $qs)               AS q_enviado,
        (SELECT COUNT(*) FROM quotations WHERE status = 'Facturado' $qs)             AS q_facturado,
        (SELECT COALESCE(SUM(total),0) FROM quotations WHERE status='Facturado' $qs) AS q_facturado_monto,
        (SELECT COUNT(*) FROM purchase_orders)                                   AS po_total,
        (SELECT COALESCE(SUM(total),0) FROM purchase_orders)                     AS po_monto,
        (SELECT COUNT(*) FROM clients)                                           AS cl_total,
        (SELECT COUNT(*) FROM suppliers)                                         AS sp_total
")->fetch();

/* Cotizaciones enviadas: cantidad y sumatoria */
$qEnv = $pdo->query("SELECT COUNT(*) n, COALESCE(SUM(total),0) monto FROM quotations WHERE status = 'Enviado' $qs")->fetch();

/* Órdenes de compra facturadas: con su factura confirmada en Contabilidad */
$poFac = $pdo->query("
    SELECT COUNT(DISTINCT po.id) n, COALESCE(SUM(po.total),0) monto
    FROM purchase_orders po
    JOIN accounting_entries ae ON ae.purchase_order_id = po.id AND ae.status = 'Confirmado'
")->fetch();

$recentQ = $pdo->query("
    SELECT q.id, q.number, q.total, q.currency, q.status, q.created_at, c.name client_name
    FROM quotations q LEFT JOIN clients c ON q.client_id = c.id
    WHERE 1=1 $qs
    ORDER BY q.created_at DESC, q.id DESC LIMIT 6
")->fetchAll();

$recentP = $pdo->query("
    SELECT po.id, po.number, po.total, po.currency, po.status, po.created_at, s.name supplier_name
    FROM purchase_orders po LEFT JOIN suppliers s ON po.supplier_id = s.id
    ORDER BY po.created_at DESC, po.id DESC LIMIT 6
")->fetchAll();

/* Impuestos del mes en curso (solo comprobantes confirmados; visible para contabilidad/admin) */
$mesActual = date('Y-m');
$taxRow = $pdo->prepare("SELECT
    COALESCE(SUM(CASE WHEN type='Venta' THEN base_amount END),0) AS v_base,
    COALESCE(SUM(CASE WHEN type='Venta' THEN tax_amount END),0) AS v_igv,
    COALESCE(SUM(CASE WHEN type='Compra' AND credit_type='18%' THEN tax_amount
                      WHEN type='Compra' AND credit_type='10.5%' THEN base_amount*0.105
                      ELSE 0 END),0) AS c_credito
    FROM accounting_entries WHERE DATE_FORMAT(entry_date, '%Y-%m') = ? AND status = 'Confirmado'");
$taxRow->execute([$mesActual]);
$t = $taxRow->fetch();
$igvMes  = max(0, (float)$t['v_igv'] - (float)$t['c_credito']);
$rentaMes = (float)$t['v_base'] * 0.015;
$impMes  = $igvMes + $rentaMes;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CRM Lite - Panel</title>
<link rel="stylesheet" href="assets/css/estilos.css">
</head>
<body>
<?php require __DIR__ . '/_menu.php'; ?>

<div class="container">
  <h1 class="page-title">Hola, <?= h(current_user()['name']) ?> 👋</h1>
  <p class="page-sub">Resumen general del sistema</p>

  <?= flash_render() ?>

  <div class="kpi-grid">
    <div class="kpi">
      <div class="kpi-icon blue">📋</div>
      <div>
        <div class="kpi-label">Cotizaciones</div>
        <div class="kpi-value"><?= (int)$stats['q_total'] ?></div>
        <div class="small muted"><?= (int)$stats['q_borrador'] ?> borrador · <?= (int)$stats['q_enviado'] ?> enviado · <?= (int)$stats['q_facturado'] ?> facturado</div>
      </div>
    </div>
    <div class="kpi">
      <div class="kpi-icon green">🧾</div>
      <div>
        <div class="kpi-label">Facturado</div>
        <div class="kpi-value">S/ <?= number_format($stats['q_facturado_monto'], 2) ?></div>
        <div class="small muted"><?= (int)$stats['q_facturado'] ?> cotizaciones facturadas</div>
      </div>
    </div>
    <div class="kpi">
      <div class="kpi-icon amber">📦</div>
      <div>
        <div class="kpi-label">Órdenes de Compra</div>
        <div class="kpi-value"><?= (int)$stats['po_total'] ?></div>
        <div class="small muted">S/ <?= number_format($stats['po_monto'], 2) ?> en compras</div>
      </div>
    </div>
    <div class="kpi">
      <div class="kpi-icon violet">👥</div>
      <div>
        <div class="kpi-label">Clientes / Proveedores</div>
        <div class="kpi-value"><?= (int)$stats['cl_total'] ?> / <?= (int)$stats['sp_total'] ?></div>
        <div class="small muted">registrados en el sistema</div>
      </div>
    </div>
    <?php if (can('cotizaciones')): ?>
    <div class="kpi">
      <div class="kpi-icon blue">📤</div>
      <div>
        <div class="kpi-label">Cotizaciones enviadas</div>
        <div class="kpi-value"><?= (int)$qEnv['n'] ?></div>
        <div class="small muted">sumatoria: S/ <?= number_format((float)$qEnv['monto'], 2) ?></div>
      </div>
    </div>
    <?php endif; ?>
    <?php if (can('ordenes')): ?>
    <div class="kpi">
      <div class="kpi-icon green">📈</div>
      <div>
        <div class="kpi-label">Órdenes facturadas</div>
        <div class="kpi-value"><?= (int)$poFac['n'] ?></div>
        <div class="small muted">sumatoria: S/ <?= number_format((float)$poFac['monto'], 2) ?></div>
      </div>
    </div>
    <?php endif; ?>
    <?php if (can('contabilidad')): ?>
    <div class="kpi">
      <div class="kpi-icon amber">🧮</div>
      <div>
        <div class="kpi-label">Impuestos por pagar (<?= date('m/Y') ?>)</div>
        <div class="kpi-value">S/ <?= number_format($impMes, 2) ?></div>
        <div class="small muted">IGV <?= number_format($igvMes, 2) ?> + Renta 3ra <?= number_format($rentaMes, 2) ?></div>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div class="card mb-4">
    <div class="card-header">Últimas cotizaciones</div>
    <div class="card-body p0 table-wrap">
      <table class="data">
        <thead><tr><th>Nº</th><th>Cliente</th><th class="num">Total</th><th>Estado</th><th>Fecha</th><th></th></tr></thead>
        <tbody>
        <?php if (!$recentQ): ?>
          <tr class="empty-row"><td colspan="6">No hay cotizaciones. <a href="cotizacion-form.php">Crear la primera →</a></td></tr>
        <?php endif; ?>
        <?php foreach ($recentQ as $q): ?>
          <tr>
            <td><strong><?= h($q['number']) ?></strong></td>
            <td><?= h($q['client_name'] ?? '—') ?></td>
            <td class="num"><?= money((float)$q['total'], $q['currency']) ?></td>
            <td><?= status_badge($q['status']) ?></td>
            <td><?= fdate($q['created_at']) ?></td>
            <td class="actions"><a class="btn btn-outline btn-sm" href="cotizacion-ver.php?id=<?= (int)$q['id'] ?>">Ver</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header">Últimas órdenes de compra</div>
    <div class="card-body p0 table-wrap">
      <table class="data">
        <thead><tr><th>Nº OC</th><th>Proveedor</th><th class="num">Total</th><th>Estado</th><th>Fecha</th><th></th></tr></thead>
        <tbody>
        <?php if (!$recentP): ?>
          <tr class="empty-row"><td colspan="6">No hay órdenes de compra. <a href="orden-form.php">Crear la primera →</a></td></tr>
        <?php endif; ?>
        <?php foreach ($recentP as $o): ?>
          <tr>
            <td><strong><?= h($o['number']) ?></strong></td>
            <td><?= h($o['supplier_name'] ?? '—') ?></td>
            <td class="num"><?= money((float)$o['total'], $o['currency']) ?></td>
            <td><?= status_badge($o['status']) ?></td>
            <td><?= fdate($o['created_at']) ?></td>
            <td class="actions"><a class="btn btn-outline btn-sm" href="orden-ver.php?id=<?= (int)$o['id'] ?>">Ver</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
</body>
</html>
