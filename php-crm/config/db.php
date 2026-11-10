<?php
/**
 * Configuración de base de datos MySQL
 * Usa variables de entorno en Docker; valores por defecto para desarrollo local
 */

define('DB_HOST', getenv('DATABASE_HOST') ?: 'db');
define('DB_NAME', getenv('DATABASE_NAME') ?: 'crm_lite');
define('DB_USER', getenv('DATABASE_USER') ?: 'crm_user');
define('DB_PASS', getenv('DATABASE_PASSWORD') ?: 'crm_password');

function getPDO(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
    return $pdo;
}