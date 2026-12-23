<?php
// Descarga las ventas por producto en Excel: ?mes=2026-11, ?anio=2026 o ?desde=…&hasta=…
require_once __DIR__ . "/../config/auth.php";
require_role(['admin']); // muestra costos y ganancias: solo admin
require_once __DIR__ . "/../config/conexion.php";
require_once __DIR__ . "/../modelos/producto_modelo.php";
require_once __DIR__ . "/../modelos/grafico_modelo.php";
require_once __DIR__ . "/../modelos/excel_simple.php";
session_write_close();

$g = fn($k) => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
$fecha = function ($v) { $d = DateTime::createFromFormat('!Y-m-d', $v); return $d && $d->format('Y-m-d') === $v ? $v : ''; };
$MES = [1=>'enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$nomMes = fn($ym) => ucfirst($MES[(int)substr($ym, 5, 2)]) . ' ' . substr($ym, 0, 4);

if ($desde = $fecha($g('mes') . '-01')) {
    $hasta = date('Y-m-t', strtotime($desde)); $titulo = $nomMes($desde); $archivo = $g('mes');
} elseif (preg_match('/^20\d\d$/', $g('anio'))) {
    $desde = $g('anio') . '-01-01'; $hasta = $g('anio') . '-12-31'; $titulo = 'Año ' . $g('anio'); $archivo = $g('anio');
} elseif (($desde = $fecha($g('desde'))) && ($hasta = $fecha($g('hasta')))) {
    if ($desde > $hasta) [$desde, $hasta] = [$hasta, $desde];
    $titulo = date('d/m/Y', strtotime($desde)) . ' al ' . date('d/m/Y', strtotime($hasta)); $archivo = "{$desde}_a_$hasta";
} else {
    header("Location: /PULPERIA-CHEBS/vistas/ventas/graficos.php"); exit;
}
$fin = date('Y-m-d', strtotime("$hasta +1 day"));

/* ===== Datos ===== */
$prods = [];
foreach ($conexion->query("SELECT id, nombre, categoria, activo, costo_unidad, precio_unidad, fecha_creacion FROM productos")->fetch_all(MYSQLI_ASSOC) as $p) $prods[$p['id']] = $p;
$cats = categoriasProducto();
$suma = ['unidades' => 0, 'total' => 0.0, 'costo' => 0.0, 'con_costo' => 0.0];
$porProd = $porMes = $detalle = [];
foreach (grafExportar($conexion, "$desde 00:00:00", "$fin 00:00:00") as $f) {
    foreach ([[&$porProd, $f['id']], [&$porMes, $f['mes']]] as [&$grupo, $k]) {
        $grupo[$k] ??= $suma + ['pulperia' => 0.0, 'libreria' => 0.0];
        foreach ($suma as $c => $_) $grupo[$k][$c] += $f[$c];
        $grupo[$k][$prods[$f['id']]['categoria'] === 'libreria' ? 'libreria' : 'pulperia'] += $f['total'];
    }
    unset($grupo);
    $detalle[] = $f;
}
ksort($porMes);
uasort($porProd, fn($a, $b) => $b['total'] <=> $a['total']);
usort($detalle, fn($a, $b) => [$a['mes'], $b['total']] <=> [$b['mes'], $a['total']]);

/* ===== Celdas ===== */
$din = fn($n) => [$n === null ? null : round((float)$n, 2), 4];
// Costo, ganancia y margen; vacíos si el producto no tiene costo registrado
$gan = function ($d) use ($din) {
    if ($d['con_costo'] <= 0) return [$din(null), $din(null), [null, 6]];
    $u = $d['con_costo'] - $d['costo'];
    return [$din($d['costo']), $din($u), [$u / $d['con_costo'], 6]];
};
$aviso = fn($d) => $d['con_costo'] <= 0 ? ['Falta registrar el costo', 10] : ($d['con_costo'] < $d['total'] - 0.01 ? ['Costo incompleto: parte de las ventas no tiene costo', 10] : null);
$enc = fn(...$t) => array_map(fn($x) => [$x, 3], $t);
// Totales con SUBTOTAL: al filtrar en Excel se recalculan solos
$tot = fn($col, $n, $v, $s = 7) => [$v, $s, "SUBTOTAL(109,{$col}6:{$col}" . max(6, 5 + $n) . ')'];
$sum = fn($filas, $c) => array_sum(array_column($filas, $c));
$ganT = $sum($porProd, 'con_costo') - $sum($porProd, 'costo');
$precio = fn($v) => $din((float)$v > 0 ? $v : null);

$x = new ExcelSimple();

$n = count($porProd);
$filas = [[["Ventas por producto: $titulo", 1]],
    [['Las ventas anuladas no cuentan. Precio mayorista y precio de venta: los actuales, por unidad. El total vendido es lo que se cobró de verdad.', 2]],
    [['El costo se calcula con el costo registrado hoy. Los productos sin costo no suman ganancia.', 2]],
    [['TOTAL', 9], [null, 9], $tot('C', $n, (int)$sum($porProd, 'unidades'), 8), [null, 9], [null, 9], $tot('F', $n, $sum($porProd, 'total')), $tot('G', $n, $sum($porProd, 'costo')), $tot('H', $n, $ganT), [null, 9], [null, 9]],
    $enc('Producto', 'Categoría', 'Unidades vendidas', 'Precio mayorista', 'Precio venta', 'Total vendido', 'Costo total', 'Ganancia', 'Margen', 'Observación')];
foreach ($porProd as $id => $d) {
    $p = $prods[$id];
    $filas[] = [$p['nombre'], $cats[$p['categoria']] ?? $p['categoria'], [(int)$d['unidades'], 5], $precio($p['costo_unidad']), $precio($p['precio_unidad']), $din($d['total']), ...$gan($d), $aviso($d)];
}
if (!$n) $filas[] = ['Sin ventas en este período'];
$x->hoja('Productos', [46, 12, 11, 12, 11, 13, 13, 13, 10, 48], $filas, 5);

$n = count($porMes);
$filas = [[["Ventas por mes: $titulo", 1]], [['Las ventas anuladas no cuentan.', 2]], [],
    [['TOTAL', 9], $tot('B', $n, $sum($porMes, 'pulperia')), $tot('C', $n, $sum($porMes, 'libreria')), $tot('D', $n, $sum($porMes, 'total')), $tot('E', $n, $sum($porMes, 'costo')), $tot('F', $n, $ganT), [null, 9]],
    $enc('Mes', 'Pulpería', 'Librería', 'Total vendido', 'Costo total', 'Ganancia', 'Margen')];
foreach ($porMes as $m => $d) $filas[] = [$nomMes($m), $din($d['pulperia']), $din($d['libreria']), $din($d['total']), ...$gan($d)];
$x->hoja('Por mes', [20, 14, 14, 14, 14, 14, 10], $filas, 5);

if ($n > 1) {
    $n = count($detalle);
    $filas = [[["Cada producto, mes por mes: $titulo", 1]], [['Usa el filtro de "Producto" o de "Mes": los totales de arriba se recalculan solos.', 2]], [],
        [['TOTAL', 9], [null, 9], $tot('C', $n, (int)$sum($detalle, 'unidades'), 8), $tot('D', $n, $sum($detalle, 'total')), $tot('E', $n, $sum($detalle, 'costo')), $tot('F', $n, $ganT), [null, 9]],
        $enc('Mes', 'Producto', 'Unidades vendidas', 'Total vendido', 'Costo total', 'Ganancia', 'Margen')];
    foreach ($detalle as $d) $filas[] = [$nomMes($d['mes']), $prods[$d['id']]['nombre'], [(int)$d['unidades'], 5], $din($d['total']), ...$gan($d)];
    $x->hoja('Productos por mes', [18, 46, 11, 14, 14, 14, 10], $filas, 5);
}

$ultima = array_column($conexion->query("SELECT d.producto_id, MAX(v.fecha) AS f FROM detalle_venta d JOIN ventas v ON v.id = d.venta_id WHERE v.anulada = 0 GROUP BY d.producto_id")->fetch_all(MYSQLI_ASSOC), 'f', 'producto_id');
$filas = [[["Productos activos que no se vendieron: $titulo", 1]], [['Última venta: la más reciente de todas, aunque sea de otra fecha.', 2]], [], [],
    $enc('Producto', 'Categoría', 'Precio mayorista', 'Precio venta', 'Última venta')];
$sin = array_filter($prods, fn($p) => $p['activo'] && !isset($porProd[$p['id']]) && $p['fecha_creacion'] < $fin);
usort($sin, fn($a, $b) => strcasecmp($a['nombre'], $b['nombre']));
foreach ($sin as $p) $filas[] = [$p['nombre'], $cats[$p['categoria']] ?? $p['categoria'], $precio($p['costo_unidad']), $precio($p['precio_unidad']), isset($ultima[$p['id']]) ? substr($ultima[$p['id']], 0, 10) : 'Nunca'];
$x->hoja('Sin ventas', [46, 12, 13, 12, 14], $filas, 5);

$bin = $x->contenido();
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header("Content-Disposition: attachment; filename=\"ventas_$archivo.xlsx\"");
header('Content-Length: ' . strlen($bin));
header('Cache-Control: no-store');
echo $bin;
