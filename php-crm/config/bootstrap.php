<?php
/**
 * Bootstrap del CRM: sesión, autenticación, configuración de empresa y utilidades.
 * Todas las páginas públicas incluyen este archivo.
 */
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ---------- Usuario y sesión ---------- */

function db(): PDO {
    return getPDO();
}

function h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function require_login(): void {
    if (!current_user()) {
        header('Location: login.php');
        exit;
    }
}

/* ---------- Roles y permisos ---------- */

/**
 * Mapa de módulos por rol.
 *  admin    -> acceso total
 *  ventas   -> cotizaciones, clientes, productos
 *  compras  -> órdenes de compra, proveedores, productos
 *  contable -> contabilidad (y lectura del panel)
 *  consulta -> solo panel
 */
function user_perms(): array {
    $role = current_user()['role'] ?? '';
    return match ($role) {
        'admin'    => ['dashboard', 'cotizaciones', 'ordenes', 'clientes', 'proveedores', 'productos', 'contabilidad', 'usuarios', 'configuracion'],
        'ventas'   => ['dashboard', 'cotizaciones', 'clientes', 'productos'],
        'compras'  => ['dashboard', 'ordenes', 'proveedores', 'productos'],
        'contable' => ['dashboard', 'contabilidad', 'productos'],
        default    => ['dashboard'],
    };
}

function can(string $module): bool {
    return in_array($module, user_perms(), true);
}

function require_perm(string $module): void {
    if (!can($module)) {
        flash_set('err', 'No tienes permiso para acceder a ese módulo.');
        header('Location: dashboard.php');
        exit;
    }
}

/* ---------- Mensajes flash ---------- */

function flash_set(string $type, string $msg): void {
    $_SESSION['flash'][] = ['t' => $type, 'm' => $msg];
}

function flash_render(): string {
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as $f) {
        $cls = $f['t'] === 'ok' ? 'alert-success' : 'alert-error';
        $out .= '<div class="alert ' . $cls . '">' . h($f['m']) . '</div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

/* ---------- Configuración de la empresa ---------- */

function settings(): array {
    static $s = null;
    if ($s === null) {
        $row = db()->query("SELECT * FROM settings WHERE id = 1")->fetch();
        $s = $row ?: [];
        $s += [
            'company_name' => 'Mi Empresa S.A.C.',
            'tax_id'       => '',
            'address'      => '',
            'phone'        => '',
            'email'        => '',
            'website'      => '',
            'logo'         => '',
            'signature'    => '',
        ];
    }
    return $s;
}

/* ---------- Utilidades ---------- */

function money(float $n, string $cur = 'S/'): string {
    return $cur . ' ' . number_format($n, 2);
}

/**
 * Directorio raíz de archivos subidos.
 * - Docker:  php-crm/public/uploads  (el docroot está en public/)
 * - cPanel:  uploads/                (los archivos públicos están en la raíz de la app)
 */
function uploads_root(): string {
    $appRoot = dirname(__DIR__);
    $base = is_dir($appRoot . '/public') ? $appRoot . '/public' : $appRoot;
    return $base . '/uploads';
}

/**
 * Guarda un archivo subido en uploads/<subdir>/ y devuelve la ruta relativa
 * (p.ej. "facturas/20261110-121345-a1b2c3d4.pdf") o null si no hay archivo válido.
 */
function save_upload(string $field, string $subdir, array $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'webp']): ?string {
    if (empty($_FILES[$field]['name']) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        return null;
    }
    $name = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dir  = uploads_root() . '/' . $subdir;
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $dir . '/' . $name)) {
        return null;
    }
    return $subdir . '/' . $name;
}

function delete_upload(?string $rel): void {
    if (!$rel) return;
    $p = uploads_root() . '/' . $rel;
    if (is_file($p)) {
        @unlink($p);
    }
}

/* ---------- Sincronización automática con Contabilidad ---------- */

/**
 * Crea/actualiza/elimina el comprobante BORRADOR de ventas vinculado a una
 * cotización. Se genera al marcarla Facturada; solo queda confirmarlo en
 * Contabilidad (la factura ya queda adjunta si se subió al facturar).
 */
function sync_quotation_entry(int $quoteId): void {
    $pdo = db();
    $st = $pdo->prepare("SELECT q.*, c.name client_name FROM quotations q LEFT JOIN clients c ON q.client_id = c.id WHERE q.id = ?");
    $st->execute([$quoteId]);
    $q = $st->fetch();
    if (!$q) return;

    $st = $pdo->prepare("SELECT id, status, file FROM accounting_entries WHERE quotation_id = ?");
    $st->execute([$quoteId]);
    $entry = $st->fetch();

    if ($q['status'] !== 'Facturado') {
        // la cotización dejó de estar facturada: fuera el comprobante (borrador o confirmado)
        if ($entry) {
            delete_upload($entry['file'] ?: null);
            $pdo->prepare("DELETE FROM accounting_entries WHERE id = ?")->execute([$entry['id']]);
        }
        return;
    }

    // ya confirmado en contabilidad: no se sobreescribe
    if ($entry && $entry['status'] === 'Confirmado') return;

    if ($entry) {
        $pdo->prepare("UPDATE accounting_entries SET number=?, entry_date=?, party_name=?, base_amount=?, tax_rate=?, tax_amount=?, total=?, file=? WHERE id=?")
            ->execute([$q['invoice_number'], $q['issue_date'], $q['client_name'] ?: 'Cliente', $q['subtotal'], $q['tax_rate'], $q['tax_amount'], $q['total'], $q['invoice_file'], $entry['id']]);
    } else {
        $pdo->prepare("INSERT INTO accounting_entries (type, number, entry_date, party_name, base_amount, tax_rate, tax_amount, total, file, status, quotation_id, created_by) VALUES ('Venta',?,?,?,?,?,?,?,?,'Borrador',?,?)")
            ->execute([$q['invoice_number'], $q['issue_date'], $q['client_name'] ?: 'Cliente', $q['subtotal'], $q['tax_rate'], $q['tax_amount'], $q['total'], $q['invoice_file'], $quoteId, current_user()['id']]);
    }
}

/**
 * Crea/actualiza/elimina el comprobante BORRADOR de compras vinculado a una
 * orden de compra (proveedor + monto final). Se confirma en Contabilidad al
 * recibir la factura del proveedor.
 */
function sync_order_entry(int $orderId): void {
    $pdo = db();
    $st = $pdo->prepare("SELECT po.*, s.name supplier_name FROM purchase_orders po LEFT JOIN suppliers s ON po.supplier_id = s.id WHERE po.id = ?");
    $st->execute([$orderId]);
    $o = $st->fetch();
    if (!$o) return;

    $st = $pdo->prepare("SELECT id, status FROM accounting_entries WHERE purchase_order_id = ?");
    $st->execute([$orderId]);
    $entry = $st->fetch();

    if ($o['status'] === 'Cancelado') {
        // orden cancelada: el borrador ya no debe contar
        if ($entry && $entry['status'] === 'Borrador') {
            $pdo->prepare("DELETE FROM accounting_entries WHERE id = ?")->execute([$entry['id']]);
        }
        return;
    }

    // ya confirmado en contabilidad: no se sobreescribe
    if ($entry && $entry['status'] === 'Confirmado') return;

    if ($entry) {
        $pdo->prepare("UPDATE accounting_entries SET number=?, entry_date=?, party_name=?, base_amount=?, tax_rate=?, tax_amount=?, total=? WHERE id=?")
            ->execute([$o['number'], $o['issue_date'], $o['supplier_name'] ?: 'Proveedor', $o['subtotal'], $o['tax_rate'], $o['tax_amount'], $o['total'], $entry['id']]);
    } else {
        $pdo->prepare("INSERT INTO accounting_entries (type, number, entry_date, party_name, base_amount, tax_rate, tax_amount, total, credit_type, status, purchase_order_id, created_by) VALUES ('Compra',?,?,?,?,?,?,?,'18%','Borrador',?,?)")
            ->execute([$o['number'], $o['issue_date'], $o['supplier_name'] ?: 'Proveedor', $o['subtotal'], $o['tax_rate'], $o['tax_amount'], $o['total'], $orderId, current_user()['id']]);
    }
}

function status_badge(string $s): string {
    $map = [
        'Borrador'  => 'badge-gray',
        'Enviado'   => 'badge-blue',
        'Facturado' => 'badge-green',
        'Atendido'  => 'badge-green',
        'Cancelado' => 'badge-red',
    ];
    $cls = $map[$s] ?? 'badge-gray';
    return '<span class="badge ' . $cls . '">' . h($s) . '</span>';
}

/** Fecha corta dd/mm/aaaa desde un valor de BD */
function fdate(?string $d): string {
    if (!$d) return '—';
    $ts = strtotime($d);
    return $ts ? date('d/m/Y', $ts) : '—';
}
