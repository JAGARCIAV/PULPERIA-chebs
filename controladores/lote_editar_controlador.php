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
    header("Location: ../vistas/lotes/listar.php?err=seguridad");
    exit;
}

$lote_id = (int)($_POST['lote_id'] ?? 0);
$fecha_vencimiento = trim((string)($_POST['fecha_vencimiento'] ?? ''));
$nueva_cantidad    = leerCantidadLote($_POST['cantidad_unidades'] ?? '');
$cantidad_original = leerCantidadLote($_POST['cantidad_original'] ?? ''); // la que se veía al abrir la página
$motivo = trim((string)($_POST['motivo'] ?? ''));

if ($lote_id <= 0) {
    header("Location: ../vistas/lotes/listar.php?err=id");
    exit;
}

$lote = obtenerLotePorId($conexion, $lote_id);
if (!$lote) {
    header("Location: ../vistas/lotes/listar.php?err=noexiste");
    exit;
}

$producto_id     = (int)($lote['producto_id'] ?? 0);

// ✅ Producto que no vence => lote sin fecha. Si vence, la fecha es obligatoria.
$producto = obtenerProductoPorId($conexion, $producto_id);
if ($producto && (int)$producto['vence'] === 0) {
    $fecha_vencimiento = null;
}

if ($fecha_vencimiento === '') {
    header("Location: ../vistas/lotes/editar.php?id=" . $lote_id . "&err=fecha");
    exit;
}

if ($nueva_cantidad === null) {
    header("Location: ../vistas/lotes/editar.php?id=" . $lote_id . "&err=cantidad");
    exit;
}

// ✅ Transacción para mantener consistencia
$conexion->begin_transaction();

try {
    // Se bloquea el lote y se lee su cantidad real de este momento.
    // Si se vendió mientras se editaba, no se pisa: se avisa y se muestra la nueva.
    $lote = obtenerLotePorId($conexion, $lote_id, true);
    if (!$lote) throw new Exception("El lote ya no existe.");
    $cantidad_actual  = (int)$lote['cantidad_unidades'];
    $cambia_cantidad  = ($nueva_cantidad !== $cantidad_original);

    if ($cambia_cantidad && $cantidad_original !== $cantidad_actual) {
        $conexion->rollback();
        header("Location: ../vistas/lotes/editar.php?id=" . $lote_id . "&err=cambio&antes=" . (int)$cantidad_original . "&querias=" . $nueva_cantidad);
        exit;
    }

    // 1) Actualizar fecha si cambió
    $fecha_actual = $lote['fecha_vencimiento'];
    if ($fecha_vencimiento !== $fecha_actual) {
        actualizarFechaLote($conexion, $lote_id, $fecha_vencimiento);
    }

    // 2) Ajuste cantidad
    if (!$cambia_cantidad || $nueva_cantidad === $cantidad_actual) {
        $conexion->commit();
        header("Location: ../vistas/lotes/editar.php?id=" . $lote_id . "&ok=1");
        exit;
    }

    $diferencia = $nueva_cantidad - $cantidad_actual;

    if ($diferencia != 0) {

        if ($motivo === '') {
            $conexion->rollback();
            header("Location: ../vistas/lotes/editar.php?id=" . $lote_id . "&err=motivo");
            exit;
        }

        // ✅ actualizarCantidadLote registra el movimiento y sincroniza stock_actual internamente
        actualizarCantidadLote($conexion, $lote_id, $nueva_cantidad);
    }

    $conexion->commit();
    header("Location: ../vistas/lotes/listar.php?ok=1");
    exit;

} catch (Throwable $e) {
    $conexion->rollback();
    error_log("[lote_editar_controlador] lote_id=$lote_id — " . $e->getMessage());
    header("Location: ../vistas/lotes/editar.php?id=" . $lote_id . "&err=sql");
    exit;
}
?>