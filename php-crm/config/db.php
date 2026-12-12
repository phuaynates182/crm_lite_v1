<?php
/**
 * Configuración de base de datos MySQL
 * Compatible con Docker (variables de entorno) y hosting compartido cPanel (valores directos).
 *
 * Para cPanel: edita las constantes de abajo con las credenciales de tu base de datos.
 * Si usas Docker, las variables de entorno DATABASE_* tienen prioridad.
 */

// === CREDENCIALES PARA HOSTING COMPARTIDO (cPanel) ===
// Edita estos valores con los datos de tu cPanel → Bases de datos MySQL
define('DB_HOST', getenv('DATABASE_HOST') ?: 'localhost');
define('DB_NAME', getenv('DATABASE_NAME') ?: 'crm_lite');
define('DB_USER', getenv('DATABASE_USER') ?: 'tu_usuario_bd');
define('DB_PASS', getenv('DATABASE_PASSWORD') ?: 'tu_password_bd');

function getPDO(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            error_log('CRM Lite - Error de conexión MySQL: ' . $e->getMessage());
            http_response_code(500);
            die('No se pudo conectar a la base de datos. Revisa las credenciales en config/db.php.');
        }
    }
    return $pdo;
}