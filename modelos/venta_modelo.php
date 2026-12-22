<?php
require_once __DIR__ . "/turno_modelo.php";

/* =========================================================
   ✅ VENTA MODELO (LIMPIO)
   ========================================================= */

// Llamar dentro de una transacción.
// $clave: identifica el intento de cobro; la BD no admite dos ventas con la misma.
function crearVenta($conexion, $clave = null) {

    $turno = obtenerTurnoAbiertoHoy($conexion);
    if (!$turno) return 0;

    $turno_id = (int)$turno["id"];

    // El turno queda apartado hasta terminar la venta: si se está cerrando, se espera
    // y ya no se vende en él; si se está vendiendo, el cierre espera y la cuenta.
    $chk = $conexion->prepare("SELECT id FROM turnos WHERE id = ? AND estado = 'abierto' LOCK IN SHARE MODE");
    $chk->bind_param("i", $turno_id);
    $chk->execute();
    $sigueAbierto = $chk->get_result()->fetch_assoc();
    $chk->close();
    if (!$sigueAbierto) return 0;

    $sql = "INSERT INTO ventas (fecha, total, turno_id, clave)
            VALUES (NOW(), 0, ?, ?)";
    $stmt = $conexion->prepare($sql);
    if (!$stmt) return 0;

    $stmt->bind_param("is", $turno_id, $clave);

    if (!$stmt->execute()) {
        $stmt->close();
        return 0;
    }

    $id = (int)$conexion->insert_id;
    $stmt->close();
    return $id;
}

/* Venta ya guardada con esa clave, con sus líneas; null si no existe */
function obtenerVentaPorClave($conexion, $clave) {
    $stmt = $conexion->prepare("SELECT id, total, anulada FROM ventas WHERE clave = ? LIMIT 1");
    $stmt->bind_param("s", $clave);
    $stmt->execute();
    $venta = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$venta) return null;

    $stmt = $conexion->prepare("SELECT producto_id, tipo_venta, presentacion_id, cantidad FROM detalle_venta WHERE venta_id = ?");
    $stmt->bind_param("i", $venta["id"]);
    $stmt->execute();
    $venta["lineas"] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $venta;
}

function agregarDetalleVenta($conexion, $venta_id, $producto_id, $tipo_venta, $cantidad, $precio_unitario, $subtotal, $presentacion_id = null, $unidades_reales = null) {

    $venta_id    = (int)$venta_id;
    $producto_id = (int)$producto_id;
    $cantidad    = (int)$cantidad;
    $precio_unitario = (float)$precio_unitario;
    $subtotal    = (float)$subtotal;
    $tipo_venta  = (string)$tipo_venta;

    if ($unidades_reales === null) $unidades_reales = $cantidad;
    $unidades_reales = (int)$unidades_reales;

    if ($presentacion_id === null) {
        $sql = "INSERT INTO detalle_venta
                (venta_id, producto_id, presentacion_id, tipo_venta, cantidad, precio_unitario, subtotal, unidades_reales)
                VALUES (?, ?, NULL, ?, ?, ?, ?, ?)";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("iisiddi", $venta_id, $producto_id, $tipo_venta, $cantidad, $precio_unitario, $subtotal, $unidades_reales);
        $stmt->execute();
        $stmt->close();
        return;
    }

    $presentacion_id = (int)$presentacion_id;

    $sql = "INSERT INTO detalle_venta
            (venta_id, producto_id, presentacion_id, tipo_venta, cantidad, precio_unitario, subtotal, unidades_reales)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("iiisiddi", $venta_id, $producto_id, $presentacion_id, $tipo_venta, $cantidad, $precio_unitario, $subtotal, $unidades_reales);
    $stmt->execute();
    $stmt->close();
}

function actualizarTotalVenta($conexion, $venta_id) {
    $venta_id = (int)$venta_id;
    $sql = "UPDATE ventas
            SET total = (SELECT COALESCE(SUM(subtotal),0) FROM detalle_venta WHERE venta_id = ?)
            WHERE id = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("ii", $venta_id, $venta_id);
    $stmt->execute();
    $stmt->close();
}

function obtenerUltimasVentasDesde($conexion, $desde_id = 0, $limite = 10, $turno_id = 0) {
    $desde_id = (int)$desde_id;
    $limite   = (int)$limite;
    $turno_id = (int)$turno_id;

    // ✅ FIX: filtra por turno_id para no mezclar ventas de otros turnos del mismo día
    if ($turno_id > 0) {
        $sql = "SELECT id, fecha, total
                FROM ventas
                WHERE turno_id = ?
                  AND anulada = 0
                  AND id > ?
                ORDER BY id DESC
                LIMIT ?";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("iii", $turno_id, $desde_id, $limite);
    } else {
        $sql = "SELECT id, fecha, total
                FROM ventas
                WHERE DATE(fecha)=CURDATE()
                  AND anulada = 0
                  AND id > ?
                ORDER BY id DESC
                LIMIT ?";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("ii", $desde_id, $limite);
    }

    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    return $res;
}

function obtenerDetalleVenta($conexion, $venta_id) {
    $venta_id = (int)$venta_id;

    $sql = "SELECT d.tipo_venta, d.cantidad, d.precio_unitario, d.subtotal, d.unidades_reales, p.nombre
            FROM detalle_venta d
            JOIN productos p ON p.id = d.producto_id
            WHERE d.venta_id = ?
            ORDER BY d.id ASC";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $venta_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    return $res;
}

function obtenerTotalVentasHoy($conexion) {
    $sql = "SELECT COALESCE(SUM(total),0) AS total_hoy
            FROM ventas
            WHERE DATE(fecha) = CURDATE()
              AND anulada = 0";
    $res = $conexion->query($sql);
    $row = $res->fetch_assoc();
    return (float)($row["total_hoy"] ?? 0);
}

function _ventasFiltroBase($fecha, $turno, $tipo, $busqueda, $estado = 'todas') {
    // ✅ Historial admin: por defecto se ven TODAS (activas + anuladas), marcadas
    // en la vista. 'activas' / 'anuladas' filtran una u otra. Caja (venta.php)
    // NO usa esta función — sigue sin ver anuladas (obtenerUltimasVentasDesde).
    $where  = " WHERE 1=1";
    if ($estado === 'activas') {
        $where .= " AND v.anulada = 0";
    } elseif ($estado === 'anuladas') {
        $where .= " AND v.anulada = 1";
    }
    $params = [];
    $types  = "";

    if ($fecha) {
        $where .= " AND DATE(v.fecha) = ?";
        $params[] = $fecha;
        $types .= "s";
    }
    if ($turno) {
        // ✅ FIX I-1: antes se calculaba por la hora de CADA VENTA (v.fecha),
        // así que un mismo turno que cruzaba el mediodía quedaba partido entre
        // "mañana" y "tarde" en el reporte. Ahora se usa la hora en que se
        // ABRIÓ EL TURNO (t.abierto_en) — todas las ventas de un mismo turno
        // caen siempre del mismo lado, que es lo que representa "turno real".
        if ($turno === "mañana") {
            $where .= " AND TIME(t.abierto_en) < '12:00:00'";
        } elseif ($turno === "tarde") {
            $where .= " AND TIME(t.abierto_en) >= '12:00:00'";
        }
    }
    if ($busqueda && $tipo) {
        if ($tipo === "id") {
            $where .= " AND v.id = ?";
            $params[] = (int)$busqueda;
            $types .= "i";
        }
        if ($tipo === "responsable") {
            $where .= " AND u.nombre LIKE ?";
            $params[] = "%$busqueda%";
            $types .= "s";
        }
    }
    return [$where, $params, $types];
}

function obtenerTotalVentasFiltradas($conexion, $fecha = null, $turno = null, $tipo = null, $busqueda = null, $estado = 'todas') {
    [$where, $params, $types] = _ventasFiltroBase($fecha, $turno, $tipo, $busqueda, $estado);
    $sql = "SELECT COUNT(*) AS total
            FROM ventas v
            JOIN turnos t ON t.id = v.turno_id
            JOIN usuarios u ON u.id = t.usuario_id"
           . $where;
    $stmt = $conexion->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $total = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();
    return $total;
}

function obtenerVentasFiltradas($conexion, $fecha = null, $turno = null, $tipo = null, $busqueda = null, $estado = 'todas', $limite = 50, $offset = 0) {
    [$where, $params, $types] = _ventasFiltroBase($fecha, $turno, $tipo, $busqueda, $estado);

    $sql = "SELECT v.id, v.fecha, v.total,
                   v.turno_id,
                   v.anulada,
                   v.anulado_en,
                   au.nombre AS anulado_por_nombre,
                   u.nombre AS responsable,
                   -- ✅ FIX I-1: mañana/tarde según cuándo se ABRIÓ el turno
                   -- (t.abierto_en), no según la hora de cada venta suelta.
                   CASE
                     WHEN TIME(t.abierto_en) < '12:00:00' THEN 'mañana'
                     ELSE 'tarde'
                   END AS turno
            -- Empieza por la última venta y se detiene al juntar los 50 de la página.
            -- Sin STRAIGHT_JOIN y FORCE INDEX, MariaDB lee y ordena todas las ventas,
            -- porque la tabla usuarios es muy chica y prefiere no usar su índice.
            FROM ventas v FORCE INDEX (PRIMARY)
            STRAIGHT_JOIN turnos t FORCE INDEX (PRIMARY) ON t.id = v.turno_id
            STRAIGHT_JOIN usuarios u FORCE INDEX (PRIMARY) ON u.id = t.usuario_id
            LEFT JOIN usuarios au FORCE INDEX (PRIMARY) ON au.id = v.anulado_por"
           . $where
           . " ORDER BY v.id DESC LIMIT ? OFFSET ?";

    $params[] = $limite;
    $params[] = $offset;
    $types   .= "ii";

    $stmt = $conexion->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    return $res;
}

function obtenerVentaPorId($conexion, $id) {
    $id = (int)$id;
    $sql = "SELECT id, fecha, total, turno_id, anulada
            FROM ventas
            WHERE id=? LIMIT 1";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $res;
}

function corregirVenta($conexion, $venta_id) {
    $venta_id = (int)$venta_id;

    $sql = "SELECT d.id, d.producto_id, d.presentacion_id, d.tipo_venta,
                   d.cantidad, d.precio_unitario, d.subtotal, d.unidades_reales,
                   p.nombre
            FROM detalle_venta d
            JOIN productos p ON p.id = d.producto_id
            WHERE d.venta_id = ?
            ORDER BY d.id ASC";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $venta_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    return $res;
}