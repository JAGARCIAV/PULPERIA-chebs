<?php
/* =========================
   LOTE MODELO (COMPLETO) + FIX CONCURRENCIA
   - ✅ Auto desactivar lotes sin stock
   - ✅ FIFO con bloqueo (FOR UPDATE) dentro de transacción
   - ✅ Activo consistente (si stock > 0 => activo=1)
   - ✅ Notificaciones: lotes vencidos activos
   - ✅ FIX FK: registrarMovimiento valida lote_id y existencia
   - ✅ FIX ID: guardarLote asegura insert_id > 0
   ========================= */

/* Máximo de unidades por lote: un código de barras leído en la casilla
   de cantidad (8 dígitos o más) nunca debe entrar como stock. */
if (!defined('LOTE_CANTIDAD_MAX'))   define('LOTE_CANTIDAD_MAX', 20000);
/* Desde aquí la pantalla pide confirmar la cantidad. */
if (!defined('LOTE_CANTIDAD_AVISO')) define('LOTE_CANTIDAD_AVISO', 1000);

/* Cantidad escrita en un formulario: entero de 0 al máximo, o null si no es válida */
function leerCantidadLote($valor) {
    $valor = trim((string)$valor);
    if (!preg_match('/^\d{1,9}$/', $valor)) return null;
    $n = (int)$valor;
    return ($n <= LOTE_CANTIDAD_MAX) ? $n : null;
}

/* =========================
   ✅ AUTO: desactivar lotes sin stock
   ========================= */
function autoDesactivarLotesSinStock($conexion) {
    $sql = "UPDATE lotes
            SET activo = 0
            WHERE activo = 1
              AND cantidad_unidades <= 0";
    $conexion->query($sql);
}

/* =========================
   ✅ Guardar lote (activo=1 por defecto)
   - $fecha_vencimiento = null => el producto no vence
   ========================= */
function guardarLote($conexion, $producto_id, $fecha_vencimiento, $cantidad) {
    $producto_id = (int)$producto_id;
    $cantidad    = (int)$cantidad;
    if ($fecha_vencimiento !== null) $fecha_vencimiento = trim((string)$fecha_vencimiento);

    if ($producto_id <= 0) return false;
    if ($fecha_vencimiento === '') return false;
    if ($cantidad <= 0 || $cantidad > LOTE_CANTIDAD_MAX) return false;

    $sql = "INSERT INTO lotes (producto_id, fecha_vencimiento, cantidad_unidades, activo, fecha_ingreso)
            VALUES (?, ?, ?, 1, NOW())";
    $stmt = $conexion->prepare($sql);
    if (!$stmt) return false;

    $stmt->bind_param("isi", $producto_id, $fecha_vencimiento, $cantidad);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) return false;

    $lote_id = (int)$conexion->insert_id;
    if ($lote_id <= 0) return false;

    return $lote_id;
}

/* =========================
   ✅ Select para combos
   ========================= */
function obtenerProductosSelect($conexion) {
    $sql = "SELECT id, nombre FROM productos WHERE activo=1 ORDER BY nombre ASC";
    return $conexion->query($sql);
}

/* =========================
   ✅ Listar lotes, por páginas
   ========================= */
function _lotesFiltro($busqueda, $activo) {
    $where  = "WHERE l.activo = ?";
    $types  = "i";
    $params = [$activo ? 1 : 0];

    if ($busqueda !== '') {
        $where .= " AND p.nombre LIKE ?";
        $types .= "s";
        $params[] = '%' . addcslashes($busqueda, '%_\\') . '%';
    }
    return [$where, $types, $params];
}

function contarLotesLista($conexion, $busqueda = '', $activo = 1) {
    [$where, $types, $params] = _lotesFiltro($busqueda, $activo);
    $stmt = $conexion->prepare("SELECT COUNT(*) AS total FROM lotes l JOIN productos p ON p.id = l.producto_id $where");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $total = (int)$stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    return $total;
}

function obtenerLotesLista($conexion, $busqueda, $activo, $orden, $dir, $limite, $offset) {
    [$where, $types, $params] = _lotesFiltro($busqueda, $activo);
    $dir = ($dir === 'desc') ? 'DESC' : 'ASC';

    // Sin fecha = no vence: se ordena como la fecha más lejana
    $venc    = "COALESCE(NULLIF(l.fecha_vencimiento, '0000-00-00'), '9999-12-31')";
    $orderBy = ($orden === 'venc')
        ? "$venc $dir, p.nombre ASC, l.id ASC"
        : "p.nombre $dir, $venc ASC, l.id ASC";

    $types   .= "ii";
    $params[] = (int)$limite;
    $params[] = (int)$offset;

    $stmt = $conexion->prepare("
        SELECT l.*, p.nombre
        FROM lotes l
        JOIN productos p ON p.id = l.producto_id
        $where
        ORDER BY $orderBy
        LIMIT ? OFFSET ?
    ");
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/* =========================
   ✅ Stock total disponible
   (solo lotes activos + NO vencidos + con unidades)
   ========================= */
function obtenerStockDisponible($conexion, $producto_id) {
    $producto_id = (int)$producto_id;

    $sql = "SELECT COALESCE(SUM(cantidad_unidades),0) AS total
            FROM lotes
            WHERE producto_id = ?
              AND activo = 1
              AND cantidad_unidades > 0
              AND (fecha_vencimiento IS NULL OR fecha_vencimiento = '0000-00-00' OR fecha_vencimiento >= CURDATE())";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $producto_id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)($res['total'] ?? 0);
}

/* =========================
   ✅ NOTIF: lotes vencidos activos
   ========================= */
function obtenerLotesVencidosActivos($conexion) {
    $sql = "
        SELECT 
          l.id AS lote_id,
          l.producto_id,
          p.nombre AS producto_nombre,
          l.fecha_vencimiento,
          l.cantidad_unidades
        FROM lotes l
        INNER JOIN productos p ON p.id = l.producto_id
        WHERE l.activo = 1
          AND l.fecha_vencimiento < CURDATE()
          AND l.cantidad_unidades > 0
        ORDER BY l.fecha_vencimiento ASC, l.id ASC
    ";
    $res = $conexion->query($sql);
    $out = [];
    if ($res) {
        while($row = $res->fetch_assoc()) $out[] = $row;
    }
    return $out;
}

/** Lotes con stock que vencen desde hoy hasta dentro de $dias días (para el panel de Inicio). */
function obtenerLotesPorVencer($conexion, $dias = 30) {
    $dias = (int)$dias;
    $res = $conexion->query("
        SELECT l.id AS lote_id, p.nombre AS producto_nombre, l.fecha_vencimiento, l.cantidad_unidades,
               DATEDIFF(l.fecha_vencimiento, CURDATE()) AS dias
        FROM lotes l
        INNER JOIN productos p ON p.id = l.producto_id
        WHERE l.activo = 1
          AND l.cantidad_unidades > 0
          AND l.fecha_vencimiento BETWEEN CURDATE() AND CURDATE() + INTERVAL $dias DAY
        ORDER BY l.fecha_vencimiento, p.nombre");
    return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

/* =========================
   ✅ Descontar FIFO (CON FIX DE CONCURRENCIA)
   - Solo lotes activos + NO vencidos
   - ✅ BLOQUEA filas (FOR UPDATE) si estás dentro de begin_transaction()
   - ✅ Si stock final > 0 => activo=1
   - ✅ Si stock final = 0 => activo=0
   ========================= */
function descontarStockFIFO($conexion, $producto_id, $unidades_a_descontar, $venta_id) {
    $producto_id = (int)$producto_id;
    $unidades_a_descontar = (int)$unidades_a_descontar;

    if ($producto_id <= 0) return false;
    if ($unidades_a_descontar <= 0) return true;

    autoDesactivarLotesSinStock($conexion);

    // ✅ BLOQUEO DE FILAS (FOR UPDATE): Otros procesos esperarán aquí
    $sql = "SELECT id, cantidad_unidades
            FROM lotes
            WHERE producto_id = ?
              AND activo = 1
              AND cantidad_unidades > 0
              AND (fecha_vencimiento IS NULL OR fecha_vencimiento = '0000-00-00' OR fecha_vencimiento >= CURDATE())
            ORDER BY (fecha_vencimiento IS NULL OR fecha_vencimiento = '0000-00-00') ASC,
                     fecha_vencimiento ASC, fecha_ingreso ASC, id ASC
            FOR UPDATE";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $producto_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    // 1. VALIDACIÓN DE SUFICIENCIA (Sin tocar la base de datos aún)
    $stock_acumulado = 0;
    $filas_bloqueadas = [];
    while ($row = $result->fetch_assoc()) {
        $stock_acumulado += (int)$row['cantidad_unidades'];
        $filas_bloqueadas[] = $row;
    }

    // Si el stock bloqueado no alcanza, fallamos inmediatamente sin cambios parciales
    if ($stock_acumulado < $unidades_a_descontar) {
        return false;
    }

    // 2. PROCESAMIENTO (Solo llegamos aquí si hay stock suficiente)
    $descontado_total = 0;
    $restante = $unidades_a_descontar;

    foreach ($filas_bloqueadas as $row) {
        if ($restante <= 0) break;

        $lote_id = (int)$row['id'];
        $disp    = (int)$row['cantidad_unidades'];
        $restar  = min($disp, $restante);

        // ✅ UPDATE atómico por lote
        // IMPORTANTE: MySQL evalúa SET en orden, por lo que en el IF
        // `cantidad_unidades` ya tiene el valor nuevo (después de restar).
        // Correcto: desactivar si el nuevo valor es <= 0, no comparar con $restar.
        $up = $conexion->prepare("
            UPDATE lotes
            SET cantidad_unidades = cantidad_unidades - ?,
                activo = IF(cantidad_unidades <= 0, 0, 1)
            WHERE id = ?
        ");
        $up->bind_param("ii", $restar, $lote_id);
        $up->execute();
        $up->close();

        // ✅ Movimiento (Integración V2: Registro relacional)
        registrarMovimiento(
            $conexion,
            $producto_id,
            $lote_id,
            'salida',
            -$restar,
            'Venta ID ' . $venta_id,
            $venta_id, // referencia_id
            'venta'    // referencia_tipo
        );

        $restante         -= $restar;
        $descontado_total     += $restar;
    }

    return true;
}

/* =========================
   ✅ Desactivar un lote (manual)
   ========================= */
function desactivarLote($conexion, $lote_id) {
    $lote_id = (int)$lote_id;
    if ($lote_id <= 0) return false;

    $lote = obtenerLotePorId($conexion, $lote_id, true);
    if ($lote && (int)$lote['cantidad_unidades'] > 0) {
        $cant_lote  = (int)$lote['cantidad_unidades'];
        $prod_id    = (int)$lote['producto_id'];

        registrarMovimiento(
            $conexion,
            $prod_id,
            $lote_id,
            'ajuste',
            -$cant_lote,
            'Desactivación de lote'
        );
    }

    $sql = "UPDATE lotes 
            SET cantidad_unidades = 0, activo = 0 
            WHERE id = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $lote_id);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

/* =========================
   ✅ Activar lote
   ========================= */
function activarLote($conexion, $lote_id) {
    $lote_id = (int)$lote_id;
    if ($lote_id <= 0) return false;

    $lote = obtenerLotePorId($conexion, $lote_id);
    if (!$lote) return false;

    $cant    = (int)$lote['cantidad_unidades'];
    $prod_id = (int)$lote['producto_id'];

    $sql  = "UPDATE lotes SET activo = 1 WHERE id = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $lote_id);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

/* =========================
   Obtener / actualizar lote
   ========================= */
// $bloquear = true (dentro de una transacción): nadie más cambia el lote hasta terminar
function obtenerLotePorId($conexion, $id, $bloquear = false) {
    $id = (int)$id;
    $sql = "SELECT * FROM lotes WHERE id = ? LIMIT 1" . ($bloquear ? " FOR UPDATE" : "");
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

function actualizarFechaLote($conexion, $id, $fecha_vencimiento) {
    $id = (int)$id;
    $sql = "UPDATE lotes SET fecha_vencimiento = ? WHERE id = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("si", $fecha_vencimiento, $id);
    $stmt->execute();
    $stmt->close();
}

/* =========================
   ✅ Producto que NO vence: quitar la fecha a sus lotes con stock
   - Se deja la fecha anterior en el historial, por si hay que recuperarla
   - Llamar dentro de una transacción
   ========================= */
function quitarFechaLotesConStock($conexion, $producto_id) {
    $producto_id = (int)$producto_id;

    $stmt = $conexion->prepare("
        SELECT id, fecha_vencimiento
        FROM lotes
        WHERE producto_id = ?
          AND activo = 1
          AND cantidad_unidades > 0
          AND fecha_vencimiento IS NOT NULL
        FOR UPDATE
    ");
    $stmt->bind_param("i", $producto_id);
    $stmt->execute();
    $lotes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($lotes as $l) {
        actualizarFechaLote($conexion, (int)$l['id'], null);
        registrarMovimiento(
            $conexion,
            $producto_id,
            (int)$l['id'],
            'ajuste',
            0,
            'Producto sin vencimiento (fecha anterior: ' . $l['fecha_vencimiento'] . ')'
        );
    }

    return count($lotes);
}

function actualizarCantidadLote($conexion, $id, $nueva_cantidad) {
    $id             = (int)$id;
    $nueva_cantidad = (int)$nueva_cantidad;

    // ✅ Leer estado actual para calcular diferencia
    $lote_actual = obtenerLotePorId($conexion, $id, true);
    $cant_anterior = $lote_actual ? (int)$lote_actual['cantidad_unidades'] : 0;
    $prod_id       = $lote_actual ? (int)$lote_actual['producto_id']       : 0;

    $sql = "UPDATE lotes
            SET cantidad_unidades = ?,
                activo = CASE WHEN ? <= 0 THEN 0 ELSE 1 END
            WHERE id = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("iii", $nueva_cantidad, $nueva_cantidad, $id);
    $stmt->execute();
    $stmt->close();

    $diff = $nueva_cantidad - $cant_anterior;
    if ($diff !== 0 && $prod_id > 0) {
        $tipo = $diff > 0 ? 'entrada' : 'ajuste';
        registrarMovimiento($conexion, $prod_id, $id, $tipo, $diff, 'Corrección de cantidad lote');
    }

    // Si el lote quedó con stock positivo, reactivar el producto si estaba inactivo
    // (puede quedar inactivo por el fallback de eliminación fallida)
    if ($nueva_cantidad > 0 && $prod_id > 0) {
        $stmtp = $conexion->prepare(
            "UPDATE productos SET activo = 1 WHERE id = ? AND activo = 0"
        );
        $stmtp->bind_param("i", $prod_id);
        $stmtp->execute();
        $stmtp->close();
    }

}

/* =========================
   Movimientos inventario
   ========================= */
function registrarMovimiento($conexion, $producto_id, $lote_id, $tipo, $cantidad, $motivo, $ref_id = null, $ref_tipo = null) {
    $producto_id = (int)$producto_id;
    $lote_id     = (int)$lote_id;
    $tipo        = (string)$tipo;
    $cantidad    = (int)$cantidad;
    $motivo      = (string)$motivo;

    if ($producto_id <= 0 || $lote_id <= 0) {
        return false;
    }

    $chk = $conexion->prepare("SELECT id FROM lotes WHERE id = ? LIMIT 1");
    if (!$chk) return false;
    $chk->bind_param("i", $lote_id);
    $chk->execute();
    $existe = $chk->get_result()->fetch_assoc();
    $chk->close();

    if (!$existe) {
        return false;
    }

    $sql = "INSERT INTO movimientos_inventario 
            (producto_id, lote_id, tipo, cantidad, motivo, referencia_id, referencia_tipo)
            VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conexion->prepare($sql);
    if (!$stmt) return false;

    $stmt->bind_param("iisisis", $producto_id, $lote_id, $tipo, $cantidad, $motivo, $ref_id, $ref_tipo);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/* =========================
   ✅ DEVOLUCIONES
   ========================= */
function devolverStockProductoDesdeVenta($conexion, $venta_id, $producto_id, $unidades_devolver) {
    $venta_id = (int)$venta_id;
    $producto_id = (int)$producto_id;
    $unidades_devolver = (int)$unidades_devolver;

    if ($venta_id <= 0 || $producto_id <= 0) return false;
    if ($unidades_devolver <= 0) return true;

    // ✅ INTEGRIDAD V2: Ya no dependemos de comparar texto en 'motivo'
    $sql = "
        SELECT id, lote_id, cantidad
        FROM movimientos_inventario
        WHERE producto_id = ?
          AND tipo = 'salida'
          AND referencia_id = ?
          AND referencia_tipo = 'venta'
        ORDER BY id DESC
    ";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("ii", $producto_id, $venta_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();

    // ✅ CONTROL DE DATOS: Si no hay movimientos relacionales, la anulación debe fallar
    // Esto asegura que no devolvemos stock si no hay trazabilidad clara.
    if ($res->num_rows === 0) return false;

    $devuelto_total = 0;
    $unidades_restantes = $unidades_devolver;

    while ($row = $res->fetch_assoc()) {
        if ($unidades_restantes <= 0) break;

        $lote_id = (int)$row["lote_id"];
        $salio   = abs((int)$row["cantidad"]);

        if ($lote_id <= 0 || $salio <= 0) continue;

        $a_devolver = min($salio, $unidades_restantes);

        // Si después de la venta el lote se pasó a otro producto, lo devuelto
        // no puede entrar ahí: vuelve en un lote propio con la misma fecha.
        $lote_origen = obtenerLotePorId($conexion, $lote_id, true);
        if ($lote_origen && (int)$lote_origen['producto_id'] !== $producto_id) {
            $nuevo = $conexion->prepare("
                INSERT INTO lotes (producto_id, fecha_vencimiento, cantidad_unidades, activo, fecha_ingreso)
                VALUES (?, ?, 0, 0, ?)
            ");
            $nuevo->bind_param("iss", $producto_id, $lote_origen['fecha_vencimiento'], $lote_origen['fecha_ingreso']);
            $nuevo->execute();
            $lote_id = (int)$conexion->insert_id;
            $nuevo->close();
            if ($lote_id <= 0) return false;
        }

        // El lote queda activo aunque ya haya vencido: así sale en Notificaciones
        // y el admin decide. No se vende, porque la venta excluye los vencidos por fecha.
        $up = $conexion->prepare("
            UPDATE lotes
            SET cantidad_unidades = cantidad_unidades + ?,
                activo = 1
            WHERE id = ?
        ");
        $up->bind_param("ii", $a_devolver, $lote_id);
        $up->execute();
        $up->close();

        registrarMovimiento(
            $conexion,
            $producto_id,
            $lote_id,
            'entrada',
            $a_devolver,
            'Devolución Venta ID ' . $venta_id,
            $venta_id, // referencia_id
            'venta'    // referencia_tipo
        );

        $unidades_restantes -= $a_devolver;
        $devuelto_total     += $a_devolver;
    }

    return ($unidades_restantes <= 0);
}

function devolverStockCompletoVenta($conexion, $venta_id) {
    $venta_id = (int)$venta_id;
    if ($venta_id <= 0) return false;

    $stmt = $conexion->prepare("
        SELECT producto_id, SUM(unidades_reales) AS uds
        FROM detalle_venta
        WHERE venta_id = ?
        GROUP BY producto_id
    ");
    $stmt->bind_param("i", $venta_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();

    while ($row = $res->fetch_assoc()) {
        $pid = (int)$row["producto_id"];
        $uds = (int)$row["uds"];
        if ($pid > 0 && $uds > 0) {
            $ok = devolverStockProductoDesdeVenta($conexion, $venta_id, $pid, $uds);
            if (!$ok) return false;
        }
    }
    return true;
}

/* =========================
   ✅ Corregir producto del lote (igual que tenías)
   ========================= */
function corregirProductoDeLote($conexion, $lote_id, $nuevo_producto_id) {
    $lote_id = (int)$lote_id;
    $nuevo_producto_id = (int)$nuevo_producto_id;

    if ($lote_id <= 0 || $nuevo_producto_id <= 0) return false;

    $lote = obtenerLotePorId($conexion, $lote_id, true);
    if (!$lote) return false;

    $producto_actual = (int)($lote['producto_id'] ?? 0);
    if ($producto_actual <= 0) return false;

    if ($producto_actual === $nuevo_producto_id) return true;

    $cant = (int)$lote['cantidad_unidades'];

    $stmt = $conexion->prepare("UPDATE lotes SET producto_id = ? WHERE id = ? LIMIT 1");
    if (!$stmt) return false;
    $stmt->bind_param("ii", $nuevo_producto_id, $lote_id);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) return false;

    // Sale del producto anterior y entra al nuevo: así cuadra el historial de los dos
    registrarMovimiento(
        $conexion,
        $producto_actual,
        $lote_id,
        'ajuste',
        -$cant,
        "Corrección: lote movido de producto $producto_actual a $nuevo_producto_id"
    );
    registrarMovimiento(
        $conexion,
        $nuevo_producto_id,
        $lote_id,
        'ajuste',
        $cant,
        "Corrección: lote movido de producto $producto_actual a $nuevo_producto_id"
    );

    return true;
}