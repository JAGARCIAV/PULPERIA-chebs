<?php
require_once __DIR__ . "/../config/auth.php";
require_role(['admin']); // solo admin corrige o anula retiros

require_once __DIR__ . "/../config/conexion.php";
require_once __DIR__ . "/../modelos/retiro_modelo.php";

$txt = fn($k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';

// Vuelve a la lista con los mismos filtros
function volverRetiros($extra) {
    $q = [];
    foreach (['usuario', 'desde', 'hasta', 'pagina'] as $k) {
        if (is_string($_POST[$k] ?? null) && $_POST[$k] !== '') $q[$k] = $_POST[$k];
    }
    header("Location: /PULPERIA-CHEBS/vistas/perfiles/retiros.php?" . http_build_query($extra + $q));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !validate_csrf_token($txt('csrf_token'))) {
    volverRetiros(['err' => 'Error de seguridad. Recarga la página.']);
}

$retiroId = (int)$txt('retiro_id');
$adminId  = (int)($_SESSION['user']['id'] ?? 0);
$accion   = $txt('accion');

if ($accion === 'anular') {
    $res = corregirRetiroCaja($conexion, $retiroId, $adminId);
} elseif ($accion === 'corregir') {
    $res = corregirRetiroCaja($conexion, $retiroId, $adminId, (float)$txt('monto'), $txt('motivo'));
} else {
    $res = ["ok" => false, "msg" => "Acción inválida."];
}

volverRetiros($res['ok'] ? ['ok' => $accion] : ['err' => $res['msg']]);
