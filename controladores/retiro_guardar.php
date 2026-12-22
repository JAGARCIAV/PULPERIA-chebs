<?php
require_once __DIR__ . "/../config/auth.php";
require_role(['admin','empleado']); // queda registrado quién retira (el usuario de la sesión)

require_once __DIR__ . "/../config/conexion.php";
require_once __DIR__ . "/../modelos/retiro_modelo.php";

if (session_status() === PHP_SESSION_NONE) session_start();

if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    header("Location: /PULPERIA-CHEBS/vistas/ventas/venta.php?ret_err=" . urlencode("Error de seguridad. Recarga la página."));
    exit;
}

$turnoId = (int)($_POST['turno_id'] ?? 0);
$monto   = (float)($_POST['monto'] ?? 0);
$motivo  = is_string($_POST['motivo'] ?? null) ? $_POST['motivo'] : '';

$usuarioId = (int)($_SESSION['user']['id'] ?? 0);
if ($usuarioId <= 0) {
    header("Location: /PULPERIA-CHEBS/vistas/login.php");
    exit;
}

if ($turnoId <= 0) {
    header("Location: /PULPERIA-CHEBS/vistas/ventas/venta.php?ret_err=" . urlencode("Turno inválido."));
    exit;
}

if ($monto <= 0) {
    header("Location: /PULPERIA-CHEBS/vistas/ventas/venta.php?ret_err=" . urlencode("El monto debe ser mayor que cero."));
    exit;
}

$res = registrarRetiroCaja($conexion, $turnoId, $usuarioId, $monto, $motivo);

if (!$res["ok"]) {
    header("Location: /PULPERIA-CHEBS/vistas/ventas/venta.php?ret_err=" . urlencode($res["msg"]));
    exit;
}

header("Location: /PULPERIA-CHEBS/vistas/ventas/venta.php?ret_ok=1");
exit;
