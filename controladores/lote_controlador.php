<?php
require_once __DIR__ . "/../config/auth.php";
require_role(['admin']);

require_once __DIR__ . "/../config/conexion.php";
require_once __DIR__ . "/../modelos/lote_modelo.php";
require_once __DIR__ . "/../modelos/producto_modelo.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../vistas/lotes/listar.php");
    exit;
}

if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    header("Location: ../vistas/lotes/listar.php?err=" . urlencode("Error de seguridad. Recarga la página."));
    exit;
}

$producto_id       = (int)($_POST['producto_id'] ?? 0);
$fecha_vencimiento = trim((string)($_POST['fecha_vencimiento'] ?? ''));
$cantidad          = leerCantidadLote($_POST['cantidad'] ?? '');

$producto = ($producto_id > 0) ? obtenerProductoPorId($conexion, $producto_id) : null;

// ✅ La regla la decide el producto, no el formulario
if ($producto && (int)$producto['vence'] === 0) {
    $fecha_vencimiento = null;
}

if ($producto && ($cantidad === null || $cantidad <= 0)) {
    header("Location: ../vistas/lotes/registrar_lote.php?producto_id=" . $producto_id . "&err=cantidad");
    exit;
}

if (!$producto || $fecha_vencimiento === '') {
    header("Location: ../vistas/lotes/listar.php?err=datos");
    exit;
}

// ✅ Transacción (para que no quede lote sin movimiento)
$conexion->begin_transaction();

try {
    // 1) crear lote (devuelve ID real)
    $lote_id = guardarLote($conexion, $producto_id, $fecha_vencimiento, $cantidad);

    if (!$lote_id || (int)$lote_id <= 0) {
        throw new Exception("Error al guardar el lote.");
    }

    // 2) registrar movimiento (ya está protegido en el modelo)
    $okMov = registrarMovimiento(
        $conexion,
        $producto_id,
        (int)$lote_id,
        'entrada',
        $cantidad,
        'Nuevo lote registrado'
    );

    if (!$okMov) {
        throw new Exception("Lote creado (ID $lote_id) pero no se pudo registrar el movimiento.");
    }

    $conexion->commit();

    header("Location: ../vistas/lotes/listar.php?ok=1");
    exit;

} catch (Throwable $e) {
    $conexion->rollback();
    error_log("[lote_controlador] " . $e->getMessage());
    header("Location: ../vistas/lotes/listar.php?err=guardar");
    exit;
}
?>