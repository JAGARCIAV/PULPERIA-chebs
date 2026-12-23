<?php 
if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

require_once __DIR__ . "/../../config/auth.php";
require_login();

$rol = $_SESSION['user']['rol'] ?? '';
$esAdmin = ($rol === 'admin');

$cssPathFs = __DIR__ . "/../../dist/output.css";
$cssVer = file_exists($cssPathFs) ? filemtime($cssPathFs) : time();

/* ✅ Ruta actual (solo PATH, sin ?query) */
$ruta = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';

/* ✅ Helper para saber si estoy en esa pestaña */
function esRuta($rutaActual, $needle){
  return (strpos($rutaActual, $needle) !== false);
}

/* ✅ Activos */
$actInicio   = ($ruta === '/PULPERIA-CHEBS/' || $ruta === '/PULPERIA-CHEBS/index.php');
$actProd     = esRuta($ruta, '/vistas/productos/');
$actLotes    = esRuta($ruta, '/vistas/lotes/');
$actNotif    = esRuta($ruta, '/vistas/notificacion/');
$actMov      = esRuta($ruta, '/vistas/movimientos/');
$actHistV    = esRuta($ruta, '/vistas/ventas/historial.php');
$actGraf     = esRuta($ruta, '/vistas/ventas/graficos.php');
$actUsuarios = esRuta($ruta, '/vistas/perfiles/');
$actCaja     = esRuta($ruta, '/vistas/ventas/venta.php');

/* Enlaces del menú (solo admin): [dirección, texto, está activo] */
$enlaces = [
  ['index.php', 'Inicio', $actInicio],
  ['vistas/productos/listar.php', 'Productos', $actProd],
  ['vistas/lotes/listar.php', 'Lotes', $actLotes],
  ['vistas/notificacion/notificacion.php', 'Notificaciones', $actNotif],
  ['vistas/movimientos/historial.php', 'Movimientos', $actMov],
  ['vistas/ventas/historial.php', 'Ventas', $actHistV],
  ['vistas/ventas/graficos.php', 'Gráficos', $actGraf],
  ['vistas/perfiles/perfiles_usuarios.php', 'Usuarios', $actUsuarios],
];
if (!$esAdmin) $enlaces = []; // el personal solo usa Caja

/* ✅ Main ancho completo en Caja */
$esCaja = $actCaja;
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Pulpería Chebs</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= get_csrf_token() ?>">

  <link rel="icon" type="image/png" href="/PULPERIA-CHEBS/public/img/logo.png">

  <!-- ✅ Tailwind LOCAL (sin internet) + anti-caché -->
  <link rel="stylesheet" href="/PULPERIA-CHEBS/dist/output.css?v=<?= $cssVer ?>">
  <?php if (!empty($cssPagina)): /* estilos propios de una página: van aquí para que no parpadee al cargar */ ?>
  <link rel="stylesheet" href="/PULPERIA-CHEBS/<?= htmlspecialchars($cssPagina) ?>">
  <?php endif; ?>

  <style>
    /* ✅ Fallback mínimo SOLO para el logo (por si Tailwind no carga) */
    .chebs-logo-fallback{
      width:32px !important;
      height:32px !important;
      object-fit:contain !important;
      display:block !important;
    }

    /* Barra de desplazamiento siempre presente: si aparece solo en algunas páginas, el menú se corre */
    html{overflow-x:hidden;overflow-y:scroll}
    body{overflow:visible !important}

    /* Encabezado: mismo grosor de letra en todo; el activo se marca con fondo, no con parpadeo */
    .enc{height:72px;display:flex;align-items:center;gap:20px;font-size:14px;font-weight:600;line-height:20px}
    .enc a{display:inline-flex;align-items:center;gap:7px;white-space:nowrap;border-radius:10px;transition:background-color .15s,color .15s}
    .enc a:focus-visible{outline:2px solid #4e7a2b;outline-offset:-2px}
    .enc svg{width:18px;height:18px;flex:none;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
    .enc .marca{gap:11px;flex:none}
    .enc .marca b,.enc .marca small{display:block;line-height:1.25}
    .enc .marca b{font-size:15px;font-weight:700}
    .enc .marca small{font-size:12px;font-weight:400;color:#6b7280}
    .enc nav{flex:1;min-width:0;display:flex;gap:4px;overflow-x:auto;scrollbar-width:none}
    .enc nav::-webkit-scrollbar{display:none}
    .enc nav a:first-child{margin-left:auto}
    .enc nav a{padding:9px 13px;color:#374151}
    .enc nav a:hover{background:#f0f4ec;color:#111}
    .enc nav a[aria-current]{background:#dfe9d6;color:#33561a}
    .enc .campana{position:relative;display:inline-flex;margin-right:8px} /* espacio fijo: el número llega después y no debe empujar el menú */
    .enc .num{position:absolute;top:-7px;left:11px;min-width:16px;height:16px;padding:0 4px;border-radius:8px;background:#dc2626;color:#fff;font-size:11px;font-weight:700;line-height:16px;text-align:center;box-shadow:0 0 0 2px #fff}
    .enc .num.hidden{display:none}
    .enc .campana svg{width:20px;height:20px}
    .enc .acciones{display:flex;align-items:center;gap:6px;flex:none;padding-left:20px;border-left:1px solid #e5e7eb}
    .enc .caja{padding:10px 18px;background:#4e7a2b;color:#fff}
    .enc .caja:hover{background:#3b631d}
    .enc .caja[aria-current]{background:#33561a}
    .enc .salir{flex:none;padding:8px 11px;color:#6b7280;border:1px solid #e5e7eb;font-size:13px}
    .enc .salir svg{width:16px;height:16px}
    .enc .salir:hover{background:#fef2f2;border-color:#fecaca;color:#b91c1c}
    @media(max-width:1340px){.enc{gap:12px}.enc nav{gap:0}.enc nav a{padding:9px 10px}.enc .acciones{padding-left:12px}}
    @media(max-width:760px){.enc .marca span,.enc .salir span{display:none}.enc .caja{padding:10px 13px}}
    @media(prefers-reduced-motion:reduce){.enc a{transition:none}}
  </style>
</head>

<body class="min-h-screen bg-chebs-soft text-chebs-black overflow-x-hidden">

<header class="fixed top-0 left-0 w-full z-50">
  <div class="bg-white border-b border-chebs-line shadow-soft">
    <div class="max-w-[1440px] mx-auto px-6">
      <div class="enc">

        <a class="marca" href="/PULPERIA-CHEBS/<?= $esAdmin ? 'index.php' : 'vistas/ventas/venta.php' ?>">
          <!-- tamaño fijo aunque Tailwind no cargue -->
          <img src="/PULPERIA-CHEBS/public/img/logo.png" alt="" class="chebs-logo-fallback" style="width:36px !important;height:36px !important">
          <span><b>Pulpería Chebs</b><small><?= $esAdmin ? 'Administrador' : 'Empleado' ?></small></span>
        </a>

        <!-- Salir va junto al usuario, lejos de Caja, para no cerrar la sesión por error -->
        <a class="salir" href="/PULPERIA-CHEBS/controladores/logout.php" title="Cerrar sesión" aria-label="Salir"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4H5v16h4M15 8l4 4-4 4M19 12H9"/></svg><span>Salir</span></a>

        <nav aria-label="Menú principal">
          <?php foreach ($enlaces as [$dir, $texto, $activo]): $esNotif = ($texto === 'Notificaciones'); ?>
          <a href="/PULPERIA-CHEBS/<?= $dir ?>"<?= $esNotif ? ' id="nav_notif"' : '' ?><?= $activo ? ' aria-current="page"' : '' ?>><?php if ($esNotif): ?><span class="campana"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 7 2.5 7h-17S6 15 6 9M10 20a2.2 2.2 0 0 0 4 0"/></svg><span id="nav_notif_badge" class="num hidden">0</span></span><?php endif; ?><?= $texto ?></a>
          <?php endforeach; ?>
        </nav>

        <div class="acciones">
          <a class="caja" href="/PULPERIA-CHEBS/vistas/ventas/venta.php"<?= $actCaja ? ' aria-current="page"' : '' ?>>Caja</a>
        </div>

      </div>
    </div>
  </div>
  <script>
    // En pantallas angostas el menú se desliza: que la pestaña activa quede a la vista
    (() => { const n = document.querySelector('.enc nav'), a = n.querySelector('[aria-current]');
      if (a) n.scrollLeft = a.offsetLeft - n.offsetLeft - 20; })();
  </script>
</header>

<main class="pt-[88px] px-6 pb-6 w-full">
  <div class="<?= $esCaja ? 'w-full max-w-none' : 'max-w-[1440px]' ?> mx-auto">