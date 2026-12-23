<?php
// Inicio de sesión único: lo usan auth.php y conexion.php, sea cual sea el que se cargue primero.
if (session_status() === PHP_SESSION_NONE) {
    ini_set('display_errors', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Strict');
    // El límite de inactividad lo pone auth.php (30 min). PHP borraba la sesión a los 24.
    ini_set('session.gc_maxlifetime', '43200');
    session_start();
}

// ¿La pidió el JavaScript de una página (espera datos) o es una página normal?
function peticion_de_js() {
    return ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'empty'
        || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
        || strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false
        || strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
}

function responder_json($codigo, $msg) {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'msg' => $msg]);
    exit;
}
