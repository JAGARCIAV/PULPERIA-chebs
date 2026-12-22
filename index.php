<?php
require_once __DIR__ . "/config/auth.php";
require_role(['admin','empleado']);

require_once __DIR__ . "/config/conexion.php";
require_once __DIR__ . "/modelos/turno_modelo.php";
require_once __DIR__ . "/modelos/lote_modelo.php";

$nombre  = $_SESSION['user']['nombre'] ?? ($_SESSION['user']['usuario'] ?? '');
$esAdmin = (($_SESSION['user']['rol'] ?? '') === 'admin');

$DIAS  = ['domingo','lunes','martes','miércoles','jueves','viernes','sábado'];
$MESES = [1=>'enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$e      = fn($s) => htmlspecialchars((string)$s);
$fCorta = fn($f) => (int)substr($f, 8, 2) . ' ' . substr($MESES[(int)substr($f, 5, 2)], 0, 3);

$turno = obtenerTurnoAbiertoHoy($conexion);
$venc  = $esAdmin ? array_merge(obtenerLotesVencidosActivos($conexion), obtenerLotesPorVencer($conexion, 30)) : [];

// Accesos del admin: [dirección, título, descripción, dibujo]
$accesos = !$esAdmin ? [] : [
  ['vistas/productos/listar.php', 'Productos', 'Crear, editar y poner precios', '<path d="M4 8l8-4 8 4v8l-8 4-8-4zM4 8l8 4 8-4M12 12v8"/>'],
  ['vistas/lotes/listar.php', 'Lotes', 'Entradas y stock por lote', '<path d="M4 4h16v5H4zM5.500 9v11h13V9M10 13h4"/>'],
  ['vistas/movimientos/historial.php', 'Movimientos', 'Entradas, salidas y ajustes', '<path d="M7 4v15M3.500 15.500L7 19l3.500-3.500M17 20V5M13.500 8.500L17 5l3.500 3.500"/>'],
  ['vistas/ventas/historial.php', 'Ventas', 'Revisar o anular ventas', '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9.500 8h5M9.500 12h5"/>'],
  ['vistas/ventas/graficos.php', 'Gráficos', 'Lo más y lo menos vendido', '<path d="M4 20h16M7 16v-5M12 16V5M17 16V9"/>'],
  ['vistas/perfiles/perfiles_usuarios.php', 'Usuarios', 'Personal, turnos y retiros', '<circle cx="9" cy="8" r="3.500"/><path d="M2.500 20c0-4 3-6 6.500-6s6.500 2 6.500 6M16 4.800a3.500 3.500 0 0 1 0 6.400M18 14.500c2.200.8 3.500 2.700 3.500 5.500"/>'],
];
$dibujo = fn($d) => '<svg viewBox="0 0 24 24" aria-hidden="true">' . $d . '</svg>';

include __DIR__ . "/vistas/layout/header.php";
?>
<style>
  .panel{max-width:1180px;margin:0 auto;padding:28px 16px;color:#1c2617}
  .panel h1{font-size:30px;font-weight:700;line-height:1.2;letter-spacing:-.015em}
  .panel .fecha{color:#44523a;font-size:15px;margin:2px 0 22px}
  .panel .cuerpo{display:grid;grid-template-columns:1.75fr 1fr;gap:18px;align-items:stretch}
  .panel .cuerpo.solo{grid-template-columns:1fr;max-width:620px}
  .panel .accesos{display:grid;grid-template-columns:repeat(3,1fr);grid-template-rows:auto 1fr 1fr;gap:18px}
  .panel svg{width:24px;height:24px;flex:none;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
  .panel .acc,.panel .venc{background:#fff;border-radius:18px;box-shadow:0 1px 2px rgba(40,60,25,.10),0 10px 28px rgba(40,60,25,.07)}
  .panel .acc{display:flex;flex-direction:column;justify-content:space-between;gap:22px;min-height:150px;padding:22px;transition:background-color .15s,box-shadow .15s}
  .panel .acc svg{color:#4e7a2b}
  .panel .acc h2,.panel .caja-g h2{font-size:18px;font-weight:700;line-height:1.3}
  .panel .acc p{font-size:13.5px;color:#66705f;line-height:1.4}
  .panel .acc:hover{background:#f6faf3;box-shadow:0 0 0 2px #4e7a2b}
  .panel .caja-g{grid-column:1/-1;display:flex;align-items:center;gap:18px;padding:24px;border-radius:18px;background:#3b631d;color:#fff;box-shadow:0 10px 28px rgba(40,60,25,.18);transition:background-color .15s}
  .panel .caja-g:hover{background:#32551a}
  .panel .caja-g svg{width:30px;height:30px}
  .panel .caja-g div{flex:1;min-width:0}
  .panel .caja-g h2{font-size:21px}
  .panel .caja-g p{font-size:14px;color:#dbe7d1}
  .panel .caja-g b{padding:10px 18px;border-radius:11px;background:#fff;color:#33561a;font-size:14px;font-weight:700;white-space:nowrap}
  .panel a:focus-visible,.panel button:focus-visible{outline:3px solid #f0b429;outline-offset:2px}
  .panel .venc{display:flex;flex-direction:column;padding:22px 0 0}
  .panel .venc h2{padding:0 22px 12px;font-size:18px;font-weight:700}
  .panel .venc li{display:flex;align-items:center;gap:12px;padding:10px 22px;border-top:1px solid #eef0ec;font-size:14px}
  .panel .venc li[hidden]{display:none}
  .panel .venc .nom{flex:1;min-width:0;font-weight:600;overflow-wrap:anywhere;line-height:1.35}
  .panel .venc small{display:block;font-size:12.5px;font-weight:400;color:#66705f}
  .panel .dias{flex:none;padding:3px 10px;border-radius:8px;font-size:12.5px;font-weight:700;background:#fdf0d0;color:#7a4b00;white-space:nowrap}
  .panel .dias.mal{background:#fde4e2;color:#a01c14}
  .panel .pie{display:flex;margin-top:auto;border-top:1px solid #eef0ec}
  .panel .pie>*{flex:1;padding:14px 8px;font-size:13.5px;font-weight:600;color:#33561a;text-align:center;cursor:pointer}
  .panel .pie>*+*{border-left:1px solid #eef0ec}
  .panel .pie>*:hover{text-decoration:underline}
  .panel .nada{padding:14px 22px 22px;border-top:1px solid #eef0ec;font-size:14px;color:#66705f}
  @media(max-width:960px){.panel .cuerpo{grid-template-columns:1fr}}
  @media(max-width:560px){.panel{padding:12px 0}.panel .accesos{grid-template-columns:1fr 1fr;gap:12px}.panel .acc{min-height:130px;padding:16px;gap:14px}.panel .caja-g{padding:18px;gap:14px}}
</style>

<div class="panel">
  <h1>Hola, <?= $e($nombre) ?></h1>
  <p class="fecha"><?= ucfirst($DIAS[(int)date('w')]) . date(' j') . ' de ' . $MESES[(int)date('n')] ?></p>

  <div class="cuerpo<?= $esAdmin ? '' : ' solo' ?>">
    <div class="accesos">
      <a class="caja-g" href="/PULPERIA-CHEBS/vistas/ventas/venta.php">
        <?= $dibujo('<path d="M3 11h18v9H3zM6 11V7h8v4M9 4h7v3M7 15.500h4M16 15.500h1.500"/>') ?>
        <div><h2>Caja</h2><p><?php if ($turno): $dia = substr($turno['abierto_en'], 0, 10); ?>Abierta por <?= $e($turno['responsable']) ?> desde <?= $dia === date('Y-m-d') ? 'las' : 'el ' . $fCorta($dia) . ' a las' ?> <?= substr($turno['abierto_en'], 11, 5) ?><?php else: ?>Cerrada. Abre un turno para vender.<?php endif; ?></p></div>
        <b><?= $turno ? 'Ir a caja' : 'Abrir turno' ?></b>
      </a>
      <?php foreach ($accesos as [$dir, $tit, $desc, $d]): ?>
      <a class="acc" href="/PULPERIA-CHEBS/<?= $dir ?>"><?= $dibujo($d) ?><div><h2><?= $tit ?></h2><p><?= $desc ?></p></div></a>
      <?php endforeach; ?>
    </div>

    <?php if ($esAdmin): $VER = 6; $hayVencidos = $venc && !isset($venc[0]['dias']); ?>
    <section class="venc">
      <h2>Vencidos y por vencer</h2>
      <?php if (!$venc): ?><p class="nada">Nada vencido ni por vencer en los próximos 30 días.</p><?php else: ?>
      <ul>
        <?php foreach ($venc as $i => $l): $pasado = !isset($l['dias']); $n = (int)($l['dias'] ?? 0); ?>
        <li<?= $i >= $VER ? ' class="extra" hidden' : '' ?>>
          <span class="nom"><?= $e($l['producto_nombre']) ?><small><?= (int)$l['cantidad_unidades'] ?> unid., <?= $pasado ? 'venció' : 'vence' ?> el <?= $fCorta($l['fecha_vencimiento']) ?></small></span>
          <span class="dias<?= $pasado ? ' mal' : '' ?>"><?= $pasado ? 'Vencido' : ($n === 0 ? 'Hoy' : ($n === 1 ? 'Mañana' : "En $n días")) ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php if (count($venc) > $VER || $hayVencidos): ?>
      <div class="pie">
        <?php if (count($venc) > $VER): ?><button type="button" aria-expanded="false">Ver los <?= count($venc) ?></button><?php endif; ?>
        <?php if ($hayVencidos): ?><a href="/PULPERIA-CHEBS/vistas/notificacion/notificacion.php">Dar de baja vencidos</a><?php endif; ?>
      </div>
      <?php endif; endif; ?>
    </section>
    <script>
      document.querySelector('.panel .pie button')?.addEventListener('click', (ev) => {
        const b = ev.currentTarget, abrir = b.getAttribute('aria-expanded') !== 'true';
        document.querySelectorAll('.panel .extra').forEach((li) => { li.hidden = !abrir; });
        b.setAttribute('aria-expanded', abrir);
        b.textContent = abrir ? 'Ver menos' : 'Ver los <?= count($venc) ?>';
      });
    </script>
    <?php endif; ?>
  </div>
</div>
<?php include __DIR__ . "/vistas/layout/footer.php"; ?>
