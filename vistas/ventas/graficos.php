<?php
require_once __DIR__ . "/../../config/auth.php";
require_role(['admin']); // muestra el dinero del negocio: solo admin

require_once __DIR__ . "/../../config/conexion.php";
require_once __DIR__ . "/../../modelos/producto_modelo.php";
require_once __DIR__ . "/../../modelos/grafico_modelo.php";

// Se suelta la sesión mientras se consultan los datos: si no, al salir a otra página
// esa página espera a que esta termine. El encabezado la vuelve a abrir.
session_write_close();

/* ========= Parámetros ========= */
$g      = fn($k) => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
$cat    = in_array($g('cat'), ['libreria', 'general'], true) ? $g('cat') : 'pulperia';
$ver    = $cat === 'general' ? 'general' : ($g('ver') === 'productos' ? 'productos' : 'resumen');
$lista  = in_array($g('lista'), ['mas', 'menos', 'cero'], true) ? $g('lista') : 'mas';
$medida = $g('medida') === 'total' ? 'total' : 'unidades';
$catTxt = $cat === 'libreria' ? 'Librería' : 'Pulpería';

$fechaOk = function ($v) {
  $d = DateTime::createFromFormat('!Y-m-d', $v);
  return ($d && $d->format('Y-m-d') === $v) ? $v : '';
};
$MES  = [1=>'enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$DIA  = ['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'];
$mesC = fn($n) => ucfirst(mb_substr($MES[(int)$n], 0, 3));
$fCorta = fn($ymd) => (int)substr($ymd, 8, 2) . ' ' . mb_strtolower($mesC(substr($ymd, 5, 2)));

/* ========= Período ========= */
$hoy = date('Y-m-d');
$periodos = ['hoy' => 'Hoy', '7d' => '7 días', '30d' => '30 días', 'mes' => 'Este mes', 'mesant' => 'Mes pasado', 'anio' => 'Este año'];
$per = $g('per');
$desde = $fechaOk($g('desde')); $hasta = $fechaOk($g('hasta'));
if ($per === 'rango' && $desde !== '' && $hasta !== '') {
  if ($desde > $hasta) [$desde, $hasta] = [$hasta, $desde];
  if ($desde > $hoy) $desde = $hoy;
  if ($hasta > $hoy) $hasta = $hoy;
} else {
  if (!isset($periodos[$per])) $per = '30d';
  $hasta = $hoy;
  $desde = match ($per) {
    'hoy' => $hoy,
    '7d'  => date('Y-m-d', strtotime('-6 days')),
    '30d' => date('Y-m-d', strtotime('-29 days')),
    'mes' => date('Y-m-01'),
    'mesant' => date('Y-m-d', strtotime('first day of last month')),
    'anio' => date('Y-01-01'),
  };
  if ($per === 'mesant') $hasta = date('Y-m-d', strtotime('last day of last month'));
}
$nDias = (new DateTime($desde))->diff(new DateTime($hasta))->days + 1;
$ini = "$desde 00:00:00";
$fin = date('Y-m-d 00:00:00', strtotime("$hasta +1 day"));
$perTxt = $per === 'rango' ? $fCorta($desde) . ' – ' . $fCorta($hasta) . ' ' . substr($hasta, 0, 4) : $periodos[$per];

/* ========= Enlaces que conservan lo elegido ========= */
$base = ['cat' => $cat, 'ver' => $ver, 'per' => $per];
if ($per === 'rango') $base += ['desde' => $desde, 'hasta' => $hasta];
if ($ver === 'productos') $base += ['lista' => $lista, 'medida' => $medida];
$url = fn($cambios = []) => '?' . htmlspecialchars(http_build_query(array_filter($cambios + $base, fn($v) => $v !== null)));

$bs  = fn($n) => 'Bs ' . number_format((float)$n, 2);
$num = fn($n) => number_format((float)$n);
$col = fn($i) => 'c' . ($i % 8); // color de barra: clases .c0 a .c7 de graficos.css
$e   = fn($s) => htmlspecialchars((string)$s);

/* ========= Datos ========= */
if ($ver === 'general') {
  // Toda la tienda: pulpería + librería
  $mesesG = grafMeses($conexion);
  $mAct = $mesesG[date('Y-m')] ?? ['total' => 0, 'utilidad' => 0, 'total_con_costo' => 0];
  $man  = date('Y-m-d 00:00:00', strtotime('+1 day'));
  $dP = grafResumen($conexion, 'pulperia', "$hoy 00:00:00", $man);
  $dL = grafResumen($conexion, 'libreria', "$hoy 00:00:00", $man);
  $maxMes = $mesesG ? max(array_column($mesesG, 'total')) : 0;
} elseif ($ver === 'resumen') {
  $prodId = max(0, (int)$g('producto'));
  $prod = null;
  if ($prodId) {
    $st = $conexion->prepare("SELECT id, nombre, imagen FROM productos WHERE id=? AND categoria=?");
    $st->bind_param('is', $prodId, $cat); $st->execute();
    $prod = $st->get_result()->fetch_assoc();
    if (!$prod) $prodId = 0; else $base['producto'] = $prodId;
  }
  $act = grafResumen($conexion, $cat, $ini, $fin, $prodId);

  // Se compara contra el mismo tiempo transcurrido (hoy a las 11 vs. ayer hasta las 11)
  $finReal = min($fin, date('Y-m-d H:i:s'));
  $ant = grafResumen($conexion, $cat, date('Y-m-d H:i:s', strtotime("$ini -$nDias days")), date('Y-m-d H:i:s', strtotime("$finReal -$nDias days")), $prodId);
  $vs = $per === 'hoy' ? 'vs. ayer a esta hora' : ($nDias === 1 ? 'vs. el día anterior' : "vs. los $nDias días previos");

  // Serie de fechas, con los días sin ventas en cero
  $grupo = $nDias === 1 ? 'hora' : ($nDias <= 62 ? 'dia' : 'mes');
  $datos = grafSerie($conexion, $cat, $ini, $fin, $grupo, $prodId);
  $serie = [];
  $pto = function ($k, $corto, $largo) use (&$serie, $datos) {
    $serie[] = ['c' => $corto, 'l' => $largo, 't' => $datos[$k]['total'] ?? 0, 'u' => $datos[$k]['unidades'] ?? 0];
  };
  if ($grupo === 'hora' && $datos) {
    for ($h = min(array_keys($datos)); $h <= max(array_keys($datos)); $h++) $pto($h, "{$h}h", sprintf('%02d:00 a %02d:59', $h, $h));
  } elseif ($grupo === 'dia') {
    for ($d = strtotime($desde); $d <= strtotime($hasta); $d = strtotime('+1 day', $d)) {
      $k = date('Y-m-d', $d); $sem = $DIA[(int)date('N', $d) - 1];
      $pto($k, $nDias <= 7 ? mb_substr($sem, 0, 3) . ' ' . date('j', $d) : $fCorta($k), "$sem " . $fCorta($k));
    }
  } elseif ($grupo === 'mes') {
    for ($d = strtotime(substr($desde, 0, 7) . '-01'); $d <= strtotime($hasta); $d = strtotime('+1 month', $d)) {
      $pto(date('Y-m', $d), $mesC(date('n', $d)), ucfirst($MES[(int)date('n', $d)]) . date(' Y', $d));
    }
  }
  $hayVentas = $act['total'] > 0;
  $mejor = $hayVentas ? array_reduce($serie, fn($m, $s) => $m === null || $s['t'] > $m['t'] ? $s : $m) : null;

  // Fijos, no dependen del período elegido
  $semana = grafDiasSemana($conexion, $cat, date('Y-m-d 00:00:00', strtotime('-90 days')), "$hoy 00:00:00", $prodId);
  $mesIni = strtotime(date('Y-m-01') . ' -5 months');
  $mDatos = grafSerie($conexion, $cat, date('Y-m-d 00:00:00', $mesIni), date('Y-m-d 00:00:00', strtotime('+1 day')), 'mes', $prodId);
  $meses = [];
  for ($i = 0; $i < 6; $i++) { $d = strtotime("+$i months", $mesIni); $meses[] = ['m' => $mesC(date('n', $d)), 't' => $mDatos[date('Y-m', $d)]['total'] ?? 0]; }

  $top = grafVendidos($conexion, $cat, $ini, $fin, 'mas', 'unidades', 5);
} else {
  $limite = 50;
  $nMas   = grafContarVendidos($conexion, $cat, $ini, $fin, 'mas');
  $nMenos = grafContarVendidos($conexion, $cat, $ini, $fin, 'menos');
  $nCero  = grafContarSinVentas($conexion, $cat, $ini, $fin);
  $total  = ['mas' => $nMas, 'menos' => $nMenos, 'cero' => $nCero][$lista];
  $totalPaginas = max(1, (int)ceil($total / $limite));
  $pagina = min(max(1, (int)$g('pagina')), $totalPaginas);
  $offset = ($pagina - 1) * $limite;
  $prods  = $lista === 'cero'
    ? grafSinVentas($conexion, $cat, $ini, $fin, $limite, $offset)
    : grafVendidos($conexion, $cat, $ini, $fin, $lista, $medida, $limite, $offset);
  $maxPag = $prods ? max(array_map(fn($p) => (float)$p[$medida], $prods)) : 0;
  // En "menos vendidos" una venta de 1 debe verse corta aunque toda la página sea de 1
  if ($lista === 'menos') $maxPag = max($maxPag, $medida === 'total' ? 50 : 10);
}

/* ========= Meses que se pueden descargar en Excel ========= */
$lim = $conexion->query("SELECT MIN(fecha) AS a, MAX(fecha) AS b FROM ventas WHERE anulada=0")->fetch_assoc();
$mesesX = [];
if ($lim['a']) for ($d = strtotime(substr($lim['b'], 0, 7) . '-01'); $d >= strtotime(substr($lim['a'], 0, 7) . '-01'); $d = strtotime('-1 month', $d)) $mesesX[date('Y-m', $d)] = ucfirst($MES[(int)date('n', $d)]) . date(' Y', $d);

/* ========= Piezas ========= */
function ico($n) {
  $p = [
    'barras' => '<path d="M5 20v-6M12 20V9M19 20V4"/>',
    'caja' => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9zM4 7.5l8 4.5 8-4.5M12 12v9"/>',
    'carro' => '<path d="M2 4h3l2.5 11h11L21 7H6"/><circle cx="9" cy="19.5" r="1.5"/><circle cx="17" cy="19.5" r="1.5"/>',
    'bolsa' => '<path d="M5 8h14l1 13H4zM9 8V6a3 3 0 0 1 6 0v2"/>', 'ticket' => '<path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2zM9 8h6M9 12h6"/>',
    'moneda' => '<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v6c0 1.7 3.1 3 7 3s7-1.300 7-3V6M5 12v6c0 1.700 3.100 3 7 3s7-1.300 7-3v-6"/>',
    'lapiz' => '<path d="m4 20 1-5L16 4l4 4L9 19zM14 6l4 4"/>', 'copa' => '<path d="M7 4h10v6a5 5 0 0 1-10 0zM7 6H3v1a4 4 0 0 0 4 4M17 6h4v1a4 4 0 0 1-4 4M12 15v5M8 20h8"/>',
    'fecha' => '<path d="M4 6h16v15H4zM4 11h16M8 3v5M16 3v5"/>',
   
    'sube' => '<path d="M12 20V5M6 11l6-6 6 6"/>', 'baja' => '<path d="M12 4v15M6 13l6 6 6-6"/>',
  ][$n];
  return '<svg viewBox="0 0 24 24" aria-hidden="true">' . $p . '</svg>';
}
function fotoProd($img) {
  $img = trim((string)$img);
  $src = $img === '' ? '' : ($img[0] === '/' ? $img : '/PULPERIA-CHEBS/' . ltrim($img, './'));
  return '<span class="foto">' . ico('caja') . ($src === '' ? '' : '<img src="' . htmlspecialchars($src) . '" alt="" loading="lazy" onerror="this.remove()">') . '</span>';
}
$vs = $vs ?? '';
$delta = function ($a, $b) use ($vs) {
  if ($b <= 0) return '<span class="d">Sin datos previos</span>';
  $p = ($a - $b) / $b * 100;
  $c = abs($p) < 0.05 ? '' : ($p > 0 ? 'ok' : 'mal');
  return '<span class="d"><b class="' . $c . '">' . ($c === 'ok' ? '↑ +' : ($c === 'mal' ? '↓ −' : '= ')) . number_format(abs($p), 1) . ' %</b> ' . $vs . '</span>';
};
$ver_ = fn($f) => $f . '?v=' . filemtime(__DIR__ . '/../../' . $f);
$cssPagina = $ver_('public/CSS/graficos.css');
include __DIR__ . "/../layout/header.php";
?>

<div class="graf <?= $cat ?>">
  <div class="cab">
    <div>
      <h1><?= ['general' => 'Toda la tienda', 'productos' => "Productos de $catTxt", 'resumen' => "Ventas de $catTxt"][$ver] ?></h1>
      <p><?= ['general' => 'Pulpería y librería juntas', 'productos' => 'Lo que más sale y lo que casi no se mueve', 'resumen' => 'Resumen y análisis de ventas'][$ver] ?></p>
    </div>
    <?php $verCat = $ver === 'general' ? ['ver' => null] : []; ?>
    <nav class="cats" aria-label="Categoría">
      <a class="s-pul <?= $cat === 'pulperia' ? 'on' : '' ?>" <?= $cat === 'pulperia' ? 'aria-current="page"' : '' ?> href="<?= $url(['cat' => 'pulperia', 'producto' => null] + $verCat) ?>"><?= ico('carro') ?>Pulpería</a>
      <a class="s-lib <?= $cat === 'libreria' ? 'on' : '' ?>" <?= $cat === 'libreria' ? 'aria-current="page"' : '' ?> href="<?= $url(['cat' => 'libreria', 'producto' => null] + $verCat) ?>"><?= ico('lapiz') ?>Librería</a>
      <a class="s-gen <?= $cat === 'general' ? 'on' : '' ?>" <?= $cat === 'general' ? 'aria-current="page"' : '' ?> href="<?= $url(['cat' => 'general', 'ver' => null, 'lista' => null, 'medida' => null, 'producto' => null]) ?>"><?= ico('barras') ?>General</a>
    </nav>
    <?php if ($mesesX): ?>
    <details class="excel">
      <summary class="btn">Descargar Excel</summary>
      <div class="tj">
        <p class="nota">Cada producto con unidades, precio mayorista, precio de venta y ganancia. Incluye pulpería y librería.</p>
        <form method="GET" action="/PULPERIA-CHEBS/controladores/exportar_excel.php">
          <label>Un mes <select name="mes"><?php foreach ($mesesX as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach; ?></select></label>
          <button class="btn">Descargar</button>
        </form>
        <form method="GET" action="/PULPERIA-CHEBS/controladores/exportar_excel.php">
          <label>Un año <select name="anio"><?php foreach (array_unique(array_map(fn($k) => substr($k, 0, 4), array_keys($mesesX))) as $a): ?><option><?= $a ?></option><?php endforeach; ?></select></label>
          <button class="btn">Descargar</button>
        </form>
        <form method="GET" action="/PULPERIA-CHEBS/controladores/exportar_excel.php">
          <label>Desde <input type="date" name="desde" required max="<?= $hoy ?>" value="<?= $desde ?>"></label>
          <label>Hasta <input type="date" name="hasta" required max="<?= $hoy ?>" value="<?= $hasta ?>"></label>
          <button class="btn">Descargar</button>
        </form>
      </div>
    </details>
    <?php endif; ?>
    <?php if ($ver === 'productos'): ?>
      <a class="btn" href="<?= $url(['ver' => 'resumen', 'lista' => null, 'medida' => null]) ?>">← Volver al resumen</a>
    <?php endif; ?>
  </div>

<?php if ($ver === 'general'): ?>
  <section class="kpis">
    <div class="tj kpi"><i class="k1"><?= ico('carro') ?></i><div><h2>Vendido hoy</h2><strong><?= $bs($dP['total'] + $dL['total']) ?></strong><span class="d"><?= $fCorta($hoy) ?></span></div></div>
    <div class="tj kpi"><i class="k4"><?= ico('moneda') ?></i><div><h2>Ganancia de hoy</h2><strong><?= $bs($dP['utilidad'] + $dL['utilidad']) ?></strong><span class="d">Solo productos con costo</span></div></div>
    <div class="tj kpi"><i class="k2"><?= ico('fecha') ?></i><div><h2>Vendido este mes</h2><strong><?= $bs($mAct['total']) ?></strong><span class="d"><?= ucfirst($MES[(int)date('n')]) . date(' Y') ?></span></div></div>
    <div class="tj kpi"><i class="k4"><?= ico('moneda') ?></i><div><h2>Ganancia del mes</h2><strong><?= $bs($mAct['utilidad']) ?></strong><span class="d"><?= $mAct['total_con_costo'] > 0 ? 'Margen ' . number_format($mAct['utilidad'] / $mAct['total_con_costo'] * 100, 1) . ' %' : 'Sin ventas' ?></span></div></div>
  </section>

  <div class="tj">
    <div class="barra">
      <div><h3><?= ico('fecha') ?>Ventas y ganancia por mes</h3><p class="nota">Ganancia = venta − costo. No cuentan las ventas anuladas.</p></div>
      <div class="leyenda"><span><i class="c-pul"></i>Color del mes: pulpería</span><span><i class="c-lib"></i>Parte clara: librería</span></div>
    </div>
    <?php if (!$mesesG): ?><p class="vacio">Todavía no hay ventas.</p><?php else: ?>
    <div class="desliza"><table class="tmeses">
      <tr><th>Mes</th><th class="cb"><span class="oculto">Comparación</span></th><th>Pulpería</th><th>Librería</th><th>Total vendido</th><th title="Lo vendido de productos que tienen su costo registrado">Con costo</th><th>Ganancia</th><th>Margen</th></tr>
      <?php foreach ($mesesG as $k => $m): ?>
        <tr class="<?= $col((int)substr($k, 5) - 1) ?>"><td><?= ucfirst($MES[(int)substr($k, 5)]) . ' ' . substr($k, 0, 4) ?><?= $k === date('Y-m') ? ' <small>hasta hoy</small>' : '' ?></td>
          <td class="cb"><div class="doble"><?php foreach (['pulperia' => 'c-pul', 'libreria' => 'c-lib'] as $x => $cl): if ($m[$x] > 0): ?><i class="<?= $cl ?>" style="width:<?= round($m[$x] / $maxMes * 100, 2) ?>%"></i><?php endif; endforeach; ?></div></td>
          <td><?= $bs($m['pulperia']) ?></td><td><?= $bs($m['libreria']) ?></td><td><b><?= $bs($m['total']) ?></b></td><td><?= $bs($m['total_con_costo']) ?></td>
          <td class="<?= $m['utilidad'] < 0 ? 'mal' : 'ok' ?>"><b><?= $bs($m['utilidad']) ?></b></td><td><?= $m['total_con_costo'] > 0 ? number_format($m['utilidad'] / $m['total_con_costo'] * 100, 1) . ' %' : '—' ?></td></tr>
      <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="filtros">
    <div class="chips" role="group" aria-label="Período">
      <?php foreach ($periodos as $k => $t): ?>
        <a class="<?= $per === $k ? 'on' : '' ?>" <?= $per === $k ? 'aria-current="true"' : '' ?> href="<?= $url(['per' => $k, 'desde' => null, 'hasta' => null]) ?>"><?= $t ?></a>
      <?php endforeach; ?>
    </div>
    <form method="GET" class="rango <?= $per === 'rango' ? 'on' : '' ?>">
      <?php foreach (['per' => 'rango'] + $base as $k => $v): if ($k === 'desde' || $k === 'hasta') continue; ?>
        <input type="hidden" name="<?= $k ?>" value="<?= $e($v) ?>">
      <?php endforeach; ?>
      <label>Desde <input type="date" name="desde" required max="<?= $hoy ?>" value="<?= $desde ?>"></label>
      <label>Hasta <input type="date" name="hasta" required max="<?= $hoy ?>" value="<?= $hasta ?>"></label>
      <button class="btn">Ver</button>
    </form>
  </div>

<?php if ($ver === 'resumen'): ?>

  <?php if ($prod): ?>
    <div class="solo"><?= fotoProd($prod['imagen']) ?>
      <span>Viendo solo <b><?= $e($prod['nombre']) ?></b></span>
      <a class="btn" href="<?= $url(['producto' => null]) ?>">✕ Ver todos</a>
    </div>
  <?php endif; ?>

  <section class="kpis">
    <div class="tj kpi"><i class="k1"><?= ico('carro') ?></i><div><h2>Total vendido</h2><strong><?= $bs($act['total']) ?></strong><?= $delta($act['total'], $ant['total']) ?></div></div>
    <div class="tj kpi"><i class="k2"><?= ico('bolsa') ?></i><div><h2>N.º de ventas</h2><strong><?= $num($act['ventas']) ?></strong><?= $delta($act['ventas'], $ant['ventas']) ?></div></div>
    <div class="tj kpi"><i class="k3"><?= ico('ticket') ?></i><div>
      <?php if ($prod): ?><h2>Unidades vendidas</h2><strong><?= $num($act['unidades']) ?></strong><?= $delta($act['unidades'], $ant['unidades']) ?>
      <?php else: $tA = $act['ventas'] ? $act['total'] / $act['ventas'] : 0; $tB = $ant['ventas'] ? $ant['total'] / $ant['ventas'] : 0; ?>
        <h2>Promedio por venta</h2><strong><?= $bs($tA) ?></strong><?= $delta($tA, $tB) ?><?php endif; ?></div></div>
    <div class="tj kpi"><i class="k4"><?= ico('moneda') ?></i><div><h2>Ganancia estimada</h2>
      <?php if ($act['total_con_costo'] > 0): ?>
        <strong><?= $bs($act['utilidad']) ?></strong>
        <span class="d">Margen <?= number_format($act['utilidad'] / $act['total_con_costo'] * 100, 1) ?> %<?= $act['total_con_costo'] < $act['total'] - 0.01 ? ' · solo productos con costo' : '' ?></span>
      <?php else: ?><strong>—</strong><span class="d"><?= $hayVentas ? 'Falta registrar el costo' : 'Sin ventas' ?></span><?php endif; ?></div></div>
  </section>

  <section class="fila f1">
    <div class="tj">
      <h3><?= ico('fecha') ?>Ventas por fecha <small><?= $e($perTxt) ?></small></h3>
      <?php if ($hayVentas): ?>
        <p class="nota">Lo más fuerte: <b><?= $e($mejor['l']) ?></b>, con <?= $bs($mejor['t']) ?></p>
        <div id="linea" class="linea" tabindex="0" role="img" aria-label="Ventas por fecha. Usa las flechas para recorrer los puntos." data-serie="<?= $e(json_encode($serie, JSON_UNESCAPED_UNICODE)) ?>"></div>
        <details><summary>Ver en tabla</summary><div class="tabla"><table>
          <tr><th>Fecha</th><th>Unidades</th><th>Vendido</th></tr>
          <?php foreach ($serie as $s): ?><tr><td><?= $e($s['l']) ?></td><td><?= $num($s['u']) ?></td><td><?= $bs($s['t']) ?></td></tr><?php endforeach; ?>
        </table></div></details>
      <?php else: ?><p class="vacio">No hay ventas de <?= $catTxt ?> en este período.</p><?php endif; ?>
    </div>

    <div class="tj">
      <h3><?= ico('barras') ?>Días que más se vende</h3>
      <p class="nota">Promedio por día, últimos 90 días</p>
      <?php $mx = max($semana); if ($mx > 0): ?>
        <div class="semana">
          <?php foreach ($semana as $i => $v): ?>
            <div class="<?= $col($i) . ($v === $mx ? ' top' : '') ?>"><span><?= $DIA[$i] ?></span><div class="riel"><i style="width:<?= round($v / $mx * 100, 1) ?>%"></i></div><b><?= $bs($v) ?></b></div>
          <?php endforeach; ?>
        </div>
      <?php else: ?><p class="vacio">Todavía no hay suficientes días de venta para comparar.</p><?php endif; ?>
    </div>
  </section>

  <section class="fila f2">
    <div class="tj">
      <h3><?= ico('copa') ?>Top productos vendidos <small><?= $e($perTxt) ?></small></h3>
      <?php if ($top): ?>
        <ol class="top5">
          <?php foreach ($top as $i => $p): ?>
            <li class="<?= $col($i) . ((int)$p['id'] === $prodId ? ' on' : '') ?>"><a href="<?= $url(['producto' => (int)$p['id']]) ?>" title="Ver las fechas de este producto">
              <em><?= $i + 1 ?></em><?= fotoProd($p['imagen']) ?><span><?= $e($p['nombre']) ?></span><small><?= $num($p['unidades']) ?> unid.</small><b><?= $bs($p['total']) ?></b></a></li>
          <?php endforeach; ?>
        </ol>
      <?php else: ?><p class="vacio">Cuando se venda un producto de <?= $catTxt ?>, aparecerá aquí.</p><?php endif; ?>
      <a class="btn lleno" href="<?= $url(['ver' => 'productos', 'producto' => null]) ?>">Ver más vendidos y menos vendidos →</a>
    </div>

    <div class="tj">
      <h3><?= ico('fecha') ?>Últimos 6 meses</h3>
      <?php $mx = max(array_column($meses, 't')); if ($mx > 0): ?>
        <div class="meses">
          <?php foreach ($meses as $i => $m): ?>
            <div class="<?= $col($i) . ($i === 5 ? ' top' : '') ?>"><div class="torre"><i style="height:<?= round($m['t'] / $mx * 100, 1) ?>%"></i></div><span><?= $m['m'] ?></span><b><?= $bs($m['t']) ?></b><?= $i === 5 ? '<small>hasta hoy</small>' : '' ?></div>
          <?php endforeach; ?>
        </div>
      <?php else: ?><p class="vacio">Aún no hay ventas en los últimos 6 meses.</p><?php endif; ?>
    </div>
  </section>

<?php else: ?>

  <nav class="dos" aria-label="Lista de productos">
    <a class="<?= $lista === 'mas' ? 'on' : '' ?>" <?= $lista === 'mas' ? 'aria-current="page"' : '' ?> href="<?= $url(['lista' => 'mas']) ?>"><?= ico('sube') ?><span><b>Más vendidos</b><?= $num($nMas) ?> productos</span></a>
    <a class="<?= $lista !== 'mas' ? 'on' : '' ?>" <?= $lista !== 'mas' ? 'aria-current="page"' : '' ?> href="<?= $url(['lista' => 'menos']) ?>"><?= ico('baja') ?><span><b>Menos vendidos</b><?= $num($nMenos + $nCero) ?> productos</span></a>
  </nav>

  <div class="tj muro">
    <div class="barra">
      <div>
        <h3><?= ['mas' => 'Del más vendido al menos vendido', 'menos' => 'Del menos vendido hacia arriba', 'cero' => 'No se vendieron ni una vez'][$lista] ?> <small><?= $e($perTxt) ?></small></h3>
        <?php if ($lista !== 'cero' && $prods): ?><p class="nota"><?= $totalPaginas > 1 ? 'El alto de las barras compara los productos de esta página. ' : '' ?>Toca un producto para ver sus fechas.</p>
        <?php elseif ($lista === 'cero' && $prods): ?><p class="nota">Primero los que nunca se vendieron; luego los que llevan más tiempo sin venderse.</p><?php endif; ?>
      </div>
      <div class="chips">
        <?php if ($lista !== 'mas'): ?>
          <a class="<?= $lista === 'menos' ? 'on' : '' ?>" href="<?= $url(['lista' => 'menos']) ?>">Pocas ventas (<?= $num($nMenos) ?>)</a>
          <a class="<?= $lista === 'cero' ? 'on' : '' ?>" href="<?= $url(['lista' => 'cero']) ?>">Sin ventas (<?= $num($nCero) ?>)</a>
        <?php endif; ?>
        <?php if ($lista !== 'cero'): ?>
          <?php if ($lista !== 'mas'): ?><i></i><?php endif; ?>
          <a class="<?= $medida === 'unidades' ? 'on' : '' ?>" href="<?= $url(['medida' => 'unidades']) ?>">Por cantidad</a>
          <a class="<?= $medida === 'total' ? 'on' : '' ?>" href="<?= $url(['medida' => 'total']) ?>">Por dinero</a>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!$prods): ?>
      <p class="vacio"><?= $lista === 'cero' ? 'Todos los productos se vendieron al menos una vez.' : "No hay ventas de $catTxt en este período." ?></p>
    <?php elseif ($lista === 'cero'): ?>
      <ul class="ceros">
        <?php foreach ($prods as $p): ?>
          <li><?= fotoProd($p['imagen']) ?><span><?= $e($p['nombre']) ?><small><?= $p['ultima'] ? 'Última venta: ' . $fCorta($p['ultima']) . ' ' . substr($p['ultima'], 0, 4) : 'Nunca se vendió' ?></small></span></li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <ol class="estante <?= $lista ?>">
        <?php foreach ($prods as $i => $p):
          $h = $maxPag > 0 ? max(3, round((float)$p[$medida] / $maxPag * 150)) : 3;
          $v1 = $medida === 'total' ? $bs($p['total']) : $num($p['unidades']);
          $v2 = $medida === 'total' ? $num($p['unidades']) . ' unid.' : $bs($p['total']); ?>
          <li class="<?= $col($i) ?>"><a href="<?= $url(['ver' => 'resumen', 'lista' => null, 'medida' => null, 'producto' => (int)$p['id']]) ?>" title="<?= $e($p['nombre']) ?>">
            <span class="col"><b><?= $v1 ?></b><?= fotoProd($p['imagen']) ?><i style="height:<?= $h ?>px"></i></span>
            <span class="nom"><em><?= $offset + $i + 1 ?></em><?= $e($p['nombre']) ?></span><small><?= $v2 ?></small>
          </a></li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>

    <?php if ($total > 0): ?>
      <div class="pie"><span>Mostrando <?= $num($offset + 1) ?>–<?= $num(min($offset + $limite, $total)) ?> de <?= $num($total) ?> productos</span>
        <?php if ($totalPaginas > 1): ?><div>
          <?php if ($pagina > 1): ?><a class="btn" href="<?= $url(['pagina' => $pagina - 1]) ?>">← Anterior</a><?php endif; ?>
          <span><?= $pagina ?> / <?= $totalPaginas ?></span>
          <?php if ($pagina < $totalPaginas): ?><a class="btn" href="<?= $url(['pagina' => $pagina + 1]) ?>">Siguiente →</a><?php endif; ?>
        </div><?php endif; ?></div>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php endif; // general ?>
</div>
<script src="/PULPERIA-CHEBS/<?= $ver_('public/js/graficos.js') ?>"></script>
<?php include __DIR__ . "/../layout/footer.php"; ?>
