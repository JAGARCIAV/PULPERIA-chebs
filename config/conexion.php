<?php
// ✅ Producción: ocultar errores al usuario, registrar internamente
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

$_chebs_log_dir = __DIR__ . '/../logs';
if (!is_dir($_chebs_log_dir)) {
    @mkdir($_chebs_log_dir, 0755, true);
}
ini_set('error_log', $_chebs_log_dir . '/php_errors.log');
unset($_chebs_log_dir);

require_once __DIR__ . '/sesion.php';

// ✅ Zona horaria PHP (Bolivia)
date_default_timezone_set('America/La_Paz');

// ✅ Credenciales desde archivo externo (no hardcodeadas)
$_db_cfg = __DIR__ . '/db_config.php';
if (!file_exists($_db_cfg)) {
    error_log("CHEBS: db_config.php no encontrado en " . __DIR__);
    if (peticion_de_js()) responder_json(503, "Error de configuración del servidor.");
    http_response_code(503);
    echo "<h2>Configuración incompleta</h2><p>Copia <code>config/db_config.example.php</code> como <code>config/db_config.php</code> y completa tus credenciales.</p>";
    exit;
}
require_once $_db_cfg;
unset($_db_cfg);

// Si MySQL está apagado o todavía arrancando, avisar en vez de dejar la página en blanco
try {
    // "localhost" puede perder hasta 2 segundos por página probando antes otra dirección (IPv6)
    $conexion = new mysqli(DB_HOST === 'localhost' ? '127.0.0.1' : DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
} catch (mysqli_sql_exception $e) {
    error_log("CHEBS: Error de conexión MySQLi — " . $e->getMessage());
    if (peticion_de_js()) responder_json(503, "La base de datos todavía no responde. Espera unos segundos e intenta de nuevo.");
    http_response_code(503);
    include __DIR__ . '/../vistas/layout/sin_base.php';
    exit;
}

// ✅ charset seguro
$conexion->set_charset("utf8mb4");

// ✅ Zona horaria MySQL (Bolivia -04:00)
// Esto arregla CURDATE(), NOW(), DATE(fecha) y comparaciones por día.
$conexion->query("SET time_zone = '-04:00'");

// --- Red de seguridad V2 (Pre-flight check) ---

if (empty($_SESSION['db_v2_ready'])) {
    // Buscamos ambas columnas en una sola consulta
    $check = $conexion->query("SHOW COLUMNS FROM movimientos_inventario WHERE Field IN ('referencia_id', 'referencia_tipo')");
    
    if ($check && $check->num_rows === 2) {
        $_SESSION['db_v2_ready'] = true; // Cacheamos el éxito en la sesión
    } else {
        if (peticion_de_js()) responder_json(503, "Actualización de base de datos requerida (V2).");
        include __DIR__ . '/../vistas/layout/error_db.php'; // vista de error limpia
        exit;
    }
}
?>