<?php
/**
 * Panel lateral de módulos (barra izquierda): plegable con iconos en desktop,
 * cajón deslizante en móvil. Solo muestra los módulos permitidos según el rol.
 */
$u    = current_user();
$base = basename($_SERVER['PHP_SELF']);
if (!function_exists('nav_active')) {
    function nav_active(string $p, string $c): string { return $p === $c ? 'active' : ''; }
}

/* SVGs inline (sin dependencias externas) */
$I = fn(string $inner): string =>
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';

$menuLinks = [
    ['dashboard.php',     'Inicio',                'dashboard',    $I('<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>')],
    ['cotizaciones.php',  'Cotizaciones',          'cotizaciones', $I('<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M9 13h6"/><path d="M9 17h4"/>')],
    ['ordenes.php',       'Órdenes de Compra',     'ordenes',      $I('<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>')],
    ['clientes.php',      'Clientes',              'clientes',     $I('<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>')],
    ['proveedores.php',   'Proveedores',           'proveedores',  $I('<rect x="1" y="4" width="14" height="12" rx="1"/><path d="M15 9h4l4 4v3h-8z"/><circle cx="5.5" cy="18.5" r="2"/><circle cx="18.5" cy="18.5" r="2"/>')],
    ['productos.php',     'Productos y Servicios', 'productos',    $I('<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7 12 12l8.7-5"/><path d="M12 22V12"/>')],
    ['contabilidad.php',  'Contabilidad',          'contabilidad', $I('<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M8 6h8"/><path d="M8 11h.01"/><path d="M12 11h.01"/><path d="M16 11h.01"/><path d="M8 15h.01"/><path d="M12 15h.01"/><path d="M16 15h.01"/><path d="M8 19h.01"/><path d="M12 19h.01"/><path d="M16 19h.01"/>')],
    ['usuarios.php',      'Usuarios',              'usuarios',     $I('<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="M20 8v6"/><path d="M23 11h-6"/>')],
    ['configuracion.php', 'Configuración',         'configuracion',$I('<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>')],
];
?>
<button class="sb-mobile-btn" id="sbMobile" aria-label="Abrir menú">
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/></svg>
</button>

<aside class="sidebar" id="sidebar">
  <div class="sb-brand">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M23 6l-9.5 9.5-5-5L1 18"/><path d="M17 6h6v6"/></svg>
    <span class="sb-brand-text">CRM Lite</span>
    <button class="sb-collapse" id="sbCollapse" type="button" title="Plegar / desplegar" aria-label="Plegar menú">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 17l-5-5 5-5"/><path d="M18 17l-5-5 5-5"/></svg>
    </button>
  </div>

  <nav class="sb-nav">
    <?php foreach ($menuLinks as [$href, $label, $perm, $icon]): ?>
      <?php if (can($perm)): ?>
        <a class="sb-link <?= nav_active($href, $base) ?>" href="<?= $href ?>" title="<?= h($label) ?>">
          <?= $icon ?><span class="sb-label"><?= h($label) ?></span>
        </a>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>

  <div class="sb-footer">
    <div class="sb-user" title="<?= h(($u['name'] ?? '') . ' · ' . ($u['role'] ?? '')) ?>">
      <span class="sb-avatar"><?= h(strtoupper(substr($u['name'] ?? '?', 0, 1))) ?></span>
      <span class="sb-label sb-user-meta">
        <strong><?= h($u['name'] ?? '') ?></strong>
        <small><?= h($u['role'] ?? '') ?></small>
      </span>
    </div>
    <a class="sb-link" href="logout.php" title="Cerrar sesión">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
      <span class="sb-label">Salir</span>
    </a>
  </div>
</aside>

<div class="sb-backdrop" id="sbBackdrop"></div>

<script>
(function () {
    var body = document.body;
    try {
        if (localStorage.getItem('crm-sb') === 'c') body.classList.add('sb-collapsed');
    } catch (e) {}

    var col = document.getElementById('sbCollapse');
    if (col) col.addEventListener('click', function () {
        body.classList.toggle('sb-collapsed');
        try { localStorage.setItem('crm-sb', body.classList.contains('sb-collapsed') ? 'c' : 'e'); } catch (e) {}
    });

    var mob = document.getElementById('sbMobile');
    if (mob) mob.addEventListener('click', function () { body.classList.add('sb-open'); });

    var bd = document.getElementById('sbBackdrop');
    if (bd) bd.addEventListener('click', function () { body.classList.remove('sb-open'); });
})();
</script>
