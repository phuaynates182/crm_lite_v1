<?php
/**
 * Herramienta de importación / exportación (Versión 2).
 * - GET  action=export&type=customers|suppliers|products  -> descarga CSV
 * - POST action=import&type=...                          -> sube un CSV y lo importa
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();

$meT = current_user();
if (!($meT && ($meT['role'] ?? '') === 'admin')) {
    http_response_code(403);
    exit('Solo el administrador puede exportar/importar.');
}

function crm_csv_headers(array $fields): string {
    $out = fopen('php://temp', 'w+');
    fputcsv($out, $fields, ',', '"', '\\');
    rewind($out);
    $data = stream_get_contents($out);
    fclose($out);
    return (string)$data;
}

function crm_csv_rows(string $sql, array $params = []): array {
    $pdo = db();
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $rows[] = array_map(fn($v) => (string)$v, $r);
    }
    return $rows;
}

function crm_download(string $name, array $header, array $rows): void {
    $out = fopen('php://temp', 'w+');
    foreach ($header as $h) { fputcsv($out, $h, ',', '"', '\\'); }
    foreach ($rows as $r) { fputcsv($out, $r, ',', '"', '\\'); }
    rewind($out);
    $data = stream_get_contents($out);
    fclose($out);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    echo $data;
    exit;
}

if ($action === 'export') {
    $map = [
        'customers' => 'clients',
        'suppliers' => 'suppliers',
        'products'  => 'products',
    ];
    if (!isset($map[$type])) { http_response_code(400); exit('Tipo no válido'); }
    $list = [
        'customers' => ['id', 'name', 'contact_name', 'tax_id', 'email', 'phone', 'address', 'created_at'],
        'suppliers' => ['id', 'name', 'contact_name', 'tax_id', 'email', 'phone', 'address', 'created_at'],
        'products'  => ['id', 'code', 'name', 'type', 'unit', 'exchange_rate', 'cost', 'unit_price', 'active', 'created_at'],
    ];
    $rows = crm_csv_rows("SELECT * FROM " . $map[$type] . " ORDER BY id");
    crm_download('crm_lite_' . $type . '_' . date('Ymd') . '.csv', $list[$type], $rows);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import') {
    $type = strtolower((string)($_POST['type'] ?? ''));
    $map = [
        'customers' => true,
        'suppliers' => true,
        'products'  => true,
    ];
    if (!isset($map[$type])) { http_response_code(400); exit('Tipo no válido'); }

    if (empty($_FILES['file']['tmp_name']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        http_response_code(400);
        exit('Archivo CSV requerido (campo: file).');
    }
    $handle = fopen($_FILES['file']['tmp_name'], 'r');
    if (!$handle) { http_response_code(500); exit('No se pudo leer el archivo.'); }
    $header = fgetcsv($handle, 0, ',', '"', '\\');
    $inserted = 0;
    while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
        $vals = [];
        $has = false;
        foreach ($row as $v) { $vals[] = trim((string)$v); if (trim((string)$v) !== '') { $has = true; } }
        if (!$has) { continue; }
        if ($type === 'customers') {
            $pdo = db();
            $pdo->prepare("INSERT INTO clients (name, contact_name, tax_id, email, phone, address) VALUES (?,?,?,?,?,?)")
                ->execute(array_slice($vals, 1, 6));
            $inserted++;
        } elseif ($type === 'suppliers') {
            $pdo = db();
            $pdo->prepare("INSERT INTO suppliers (name, contact_name, tax_id, email, phone, address) VALUES (?,?,?,?,?,?)")
                ->execute(array_slice($vals, 1, 6));
            $inserted++;
        } elseif ($type === 'products') {
            if (count($vals) < 8) { continue; }
            $pdo = db();
            $pdo->prepare("INSERT INTO products (code, name, type, unit, cost, unit_price, exchange_rate, active) VALUES (?,?,?,?,?,?,?,?)")
                ->execute([
                    $vals[0],
                    $vals[1],
                    ($vals[2] === 'Servicio' ? 'Servicio' : 'Producto'),
                    $vals[3],
                    (float)($vals[4] ?? 0),
                    (float)($vals[5] ?? 0),
                    (float)($vals[6] ?? 3.80),
                    ($vals[7] === '1' || $vals[7] === 'on' ? 1 : 0),
                ]);
            $inserted++;
        }
    }
    fclose($handle);
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'inserted' => $inserted]);
    exit;
}

http_response_code(400);
exit('Acción no válida.');
