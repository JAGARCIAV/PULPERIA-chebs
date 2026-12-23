<?php
// modelos/grafico_modelo.php — consultas de "Gráficos de ventas" (solo lectura).
// Reglas comunes: no cuentan ventas anuladas; $hasta es EXCLUSIVO ('Y-m-d H:i:s').

// Unidades de una línea. Las primeras ventas (feb-2026) guardaron unidades_reales=1
// aunque se vendieron varias; en esos casos vale la cantidad.
const GRAF_UNIDADES = "GREATEST(d.unidades_reales, d.cantidad)";

// Costo de una línea, con el mismo criterio que Perfiles. NULL = sin costo registrado:
// esa línea no entra en la ganancia.
const GRAF_COSTO = "CASE WHEN d.tipo_venta='paquete' AND pp.id IS NOT NULL
                         THEN COALESCE(NULLIF(pp.costo,0), NULLIF(p.costo_unidad,0) * pp.unidades)
                         WHEN d.tipo_venta='unidad' THEN NULLIF(p.costo_unidad,0) END";

function _grafFrom($categoria, $desde, $hasta, $producto_id = 0) {
    // Pulpería es casi toda la base: conviene leer primero las ventas del período y luego
    // su detalle. Si no se indica, MariaDB lee el detalle completo (unos 100 ms por consulta).
    // Con un solo producto o con librería (pocos productos) sí acierta por su cuenta.
    $join = ($categoria === 'pulperia' && $producto_id <= 0) ? 'STRAIGHT_JOIN' : 'JOIN';
    $sql = " FROM ventas v
             $join detalle_venta d ON d.venta_id = v.id
             JOIN productos p ON p.id = d.producto_id
             LEFT JOIN producto_presentaciones pp ON pp.id = d.presentacion_id
             WHERE v.anulada = 0 AND p.categoria = ? AND v.fecha >= ? AND v.fecha < ?";
    $types = 'sss'; $params = [$categoria, $desde, $hasta];
    if ($producto_id > 0) { $sql .= " AND p.id = ?"; $types .= 'i'; $params[] = (int)$producto_id; }
    return [$sql, $types, $params];
}

function _grafFilas($conexion, $sql, $types, $params) {
    $st = $conexion->prepare($sql);
    $st->bind_param($types, ...$params);
    $st->execute();
    return $st->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** Total, n.º de ventas, unidades, utilidad y monto con costo conocido. */
function grafResumen($conexion, $categoria, $desde, $hasta, $producto_id = 0) {
    [$from, $t, $p] = _grafFrom($categoria, $desde, $hasta, $producto_id);
    $costo = GRAF_COSTO;
    $r = _grafFilas($conexion, "SELECT COALESCE(SUM(d.subtotal),0) AS total,
            COUNT(DISTINCT v.id) AS ventas,
            COALESCE(SUM(" . GRAF_UNIDADES . "),0) AS unidades,
            COALESCE(SUM(d.subtotal - ($costo) * d.cantidad),0) AS utilidad,
            COALESCE(SUM(IF(($costo) IS NULL, 0, d.subtotal)),0) AS total_con_costo $from", $t, $p)[0];
    return array_map('floatval', $r);
}

/** Serie por 'hora', 'dia' o 'mes': [clave => ['total','unidades']]. */
function grafSerie($conexion, $categoria, $desde, $hasta, $grupo, $producto_id = 0) {
    $clave = ['hora' => "HOUR(v.fecha)", 'dia' => "DATE(v.fecha)", 'mes' => "DATE_FORMAT(v.fecha,'%Y-%m')"][$grupo];
    [$from, $t, $p] = _grafFrom($categoria, $desde, $hasta, $producto_id);
    $out = [];
    foreach (_grafFilas($conexion, "SELECT $clave AS k, SUM(d.subtotal) AS total, SUM(" . GRAF_UNIDADES . ") AS unidades $from GROUP BY k ORDER BY k", $t, $p) as $f) {
        $out[$f['k']] = ['total' => (float)$f['total'], 'unidades' => (int)$f['unidades']];
    }
    return $out;
}

/** Toda la tienda, mes por mes (el más nuevo primero): pulperia, libreria, total, utilidad, total_con_costo. */
function grafMeses($conexion) {
    $costo = GRAF_COSTO;
    $r = $conexion->query("SELECT DATE_FORMAT(v.fecha,'%Y-%m') AS mes,
            SUM(IF(p.categoria='libreria', d.subtotal, 0)) AS libreria,
            SUM(d.subtotal) AS total,
            COALESCE(SUM(d.subtotal - ($costo) * d.cantidad),0) AS utilidad,
            SUM(IF(($costo) IS NULL, 0, d.subtotal)) AS total_con_costo
         FROM ventas v
         STRAIGHT_JOIN detalle_venta d ON d.venta_id = v.id
         JOIN productos p ON p.id = d.producto_id
         LEFT JOIN producto_presentaciones pp ON pp.id = d.presentacion_id
         WHERE v.anulada = 0
         GROUP BY mes ORDER BY mes DESC");
    $out = [];
    foreach ($r->fetch_all(MYSQLI_ASSOC) as $f) {
        $mes = $f['mes']; unset($f['mes']);
        $f = array_map('floatval', $f);
        $out[$mes] = $f + ['pulperia' => $f['total'] - $f['libreria']];
    }
    return $out;
}

/** Promedio por día de la semana (0=lunes … 6=domingo), solo entre días en que la tienda vendió algo. */
function grafDiasSemana($conexion, $categoria, $desde, $hasta, $producto_id = 0) {
    $dias = array_fill(0, 7, 0);
    foreach (_grafFilas($conexion, "SELECT WEEKDAY(fecha) AS k, COUNT(DISTINCT DATE(fecha)) AS n
              FROM ventas WHERE anulada=0 AND fecha>=? AND fecha<? GROUP BY k", 'ss', [$desde, $hasta]) as $f) $dias[(int)$f['k']] = (int)$f['n'];
    [$from, $t, $p] = _grafFrom($categoria, $desde, $hasta, $producto_id);
    $out = array_fill(0, 7, 0.0);
    foreach (_grafFilas($conexion, "SELECT WEEKDAY(v.fecha) AS k, SUM(d.subtotal) AS total $from GROUP BY k", $t, $p) as $f) {
        $k = (int)$f['k'];
        $out[$k] = $dias[$k] > 0 ? (float)$f['total'] / $dias[$k] : 0.0;
    }
    return $out;
}

/** $orden: 'mas' | 'menos'. $medida: 'unidades' | 'total'. En 'menos' solo entran productos activos. */
function grafContarVendidos($conexion, $categoria, $desde, $hasta, $orden) {
    [$from, $t, $p] = _grafFrom($categoria, $desde, $hasta);
    if ($orden === 'menos') $from .= " AND p.activo = 1";
    return (int)_grafFilas($conexion, "SELECT COUNT(DISTINCT p.id) AS n $from", $t, $p)[0]['n'];
}

function grafVendidos($conexion, $categoria, $desde, $hasta, $orden, $medida, $limite, $offset = 0) {
    [$from, $t, $p] = _grafFrom($categoria, $desde, $hasta);
    if ($orden === 'menos') $from .= " AND p.activo = 1";
    $dir = $orden === 'menos' ? 'ASC' : 'DESC';
    $col = $medida === 'total' ? "total $dir, unidades $dir" : "unidades $dir, total $dir";
    $t .= 'ii'; $p[] = (int)$limite; $p[] = (int)$offset;
    return _grafFilas($conexion, "SELECT p.id, p.nombre, p.imagen, SUM(" . GRAF_UNIDADES . ") AS unidades, SUM(d.subtotal) AS total
        $from GROUP BY p.id, p.nombre, p.imagen ORDER BY $col, p.nombre, p.id LIMIT ? OFFSET ?", $t, $p);
}

/** Productos activos que no se vendieron ni una vez en el período. */
function _grafSinVentas() {
    return " FROM productos p WHERE p.activo = 1 AND p.categoria = ? AND p.fecha_creacion < ?
             AND NOT EXISTS (SELECT 1 FROM detalle_venta d JOIN ventas v ON v.id = d.venta_id
                             WHERE d.producto_id = p.id AND v.anulada = 0 AND v.fecha >= ? AND v.fecha < ?)";
}

function grafContarSinVentas($conexion, $categoria, $desde, $hasta) {
    return (int)_grafFilas($conexion, "SELECT COUNT(*) AS n" . _grafSinVentas(), 'ssss', [$categoria, $hasta, $desde, $hasta])[0]['n'];
}

function grafSinVentas($conexion, $categoria, $desde, $hasta, $limite, $offset = 0) {
    return _grafFilas($conexion, "SELECT p.id, p.nombre, p.imagen, 0 AS unidades, 0 AS total,
            (SELECT MAX(v2.fecha) FROM detalle_venta d2 JOIN ventas v2 ON v2.id = d2.venta_id
             WHERE d2.producto_id = p.id AND v2.anulada = 0) AS ultima" . _grafSinVentas() .
        " ORDER BY ultima IS NOT NULL, ultima, p.nombre, p.id LIMIT ? OFFSET ?",
        'ssssii', [$categoria, $hasta, $desde, $hasta, (int)$limite, (int)$offset]);
}

/** Para el Excel: cada producto en cada mes. 'costo' solo suma las líneas con costo conocido, que valen 'con_costo'. */
function grafExportar($conexion, $desde, $hasta) {
    $costo = GRAF_COSTO;
    $filas = _grafFilas($conexion, "SELECT DATE_FORMAT(v.fecha,'%Y-%m') AS mes, p.id,
            SUM(" . GRAF_UNIDADES . ") AS unidades, SUM(d.subtotal) AS total,
            COALESCE(SUM(($costo) * d.cantidad),0) AS costo,
            SUM(IF(($costo) IS NULL, 0, d.subtotal)) AS con_costo
         FROM ventas v
         STRAIGHT_JOIN detalle_venta d ON d.venta_id = v.id
         JOIN productos p ON p.id = d.producto_id
         LEFT JOIN producto_presentaciones pp ON pp.id = d.presentacion_id
         WHERE v.anulada = 0 AND v.fecha >= ? AND v.fecha < ?
         GROUP BY mes, p.id", 'ss', [$desde, $hasta]);
    foreach ($filas as &$f) foreach (['unidades', 'total', 'costo', 'con_costo'] as $k) $f[$k] = (float)$f[$k];
    return $filas;
}
