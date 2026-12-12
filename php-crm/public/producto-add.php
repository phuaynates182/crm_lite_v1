<?php
/**
 * Endpoint AJAX: crea un Producto/Servicio en el catálogo desde los editores
 * de cotización u orden de compra, y devuelve sus datos en JSON.
 */
require (is_file(__DIR__ . '/config/bootstrap.php') ? __DIR__ . '/config/bootstrap.php' : dirname(__DIR__) . '/config/bootstrap.php');
require_login();

header('Content-Type: application/json; charset=utf-8');

if (!can('productos')) {
    http_response_code(403);
    echo json_encode(['error' => 'Tu rol no permite agregar productos al catálogo.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido.']);
    exit;
}

$name  = trim($_POST['name'] ?? '');
$type  = ($_POST['type'] ?? 'Producto') === 'Servicio' ? 'Servicio' : 'Producto';
$unit  = trim($_POST['unit'] ?? '') ?: 'UNIDAD';
$price = max(0, (float)($_POST['unit_price'] ?? 0));
$cost  = max(0, (float)($_POST['cost'] ?? 0));
$exchangeRate = (float)($_POST['exchange_rate'] ?? 3.80);
$code  = trim($_POST['code'] ?? '');

if ($name === '') {
    http_response_code(422);
    echo json_encode(['error' => 'El nombre del producto o servicio es obligatorio.']);
    exit;
}

try {
    db()->prepare("INSERT INTO products (code, name, type, unit, cost, unit_price, exchange_rate, active) VALUES (?,?,?,?,?,?,?,1)")
        ->execute([$code, $name, $type, $unit, $cost, $price, $exchangeRate]);
    echo json_encode([
        'id'         => (int)db()->lastInsertId(),
        'code'       => $code,
        'name'       => $name,
        'type'       => $type,
        'unit'       => $unit,
        'cost'       => $cost,
        'unit_price' => $price,
        'exchange_rate' => $exchangeRate,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error al guardar el producto en el catálogo.']);
}
