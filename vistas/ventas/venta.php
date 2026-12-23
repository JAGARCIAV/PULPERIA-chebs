<?php
require_once __DIR__ . "/../../config/auth.php";
require_role(['admin','empleado']);

require_once __DIR__ . "/../../config/conexion.php";
require_once __DIR__ . "/../../modelos/producto_modelo.php";
require_once __DIR__ . "/../../modelos/venta_modelo.php";
require_once __DIR__ . "/../../modelos/turno_modelo.php";
require_once __DIR__ . "/../../modelos/lote_modelo.php";
require_once __DIR__ . "/../../modelos/retiro_modelo.php";

include __DIR__ . "/../layout/header.php";

if (session_status() === PHP_SESSION_NONE) session_start();

$rol    = $_SESSION['user']['rol'] ?? '';
$userId = (int)($_SESSION['user']['id'] ?? 0);

// ✅ Turno abierto primero
$turnoAbierto = obtenerTurnoAbiertoHoy($conexion);

$totalHoy  = obtenerTotalVentasHoy($conexion);

// ✅ Historial desde marca del turno — FIX #6: pasa turno_id para filtrar correctamente
$desde = 0;
$turnoIdActual = 0;
if ($turnoAbierto) {
  $desde = (int)($turnoAbierto["historial_desde_venta_id"] ?? 0);
  $turnoIdActual = (int)($turnoAbierto["id"] ?? 0);
}
// Se muestran 10; "Ver todas" pide el resto del turno, para poder anular una venta de hace horas
$verTodas = isset($_GET['todas']) && $turnoAbierto;
$ultimasVentas = obtenerUltimasVentasDesde($conexion, $desde, $verTodas ? 2000 : 11, $turnoIdActual)->fetch_all(MYSQLI_ASSOC);
$hayMasVentas = !$verTodas && $turnoAbierto && count($ultimasVentas) > 10;
if (!$verTodas) $ultimasVentas = array_slice($ultimasVentas, 0, 10);

// ✅ Total vendido en turno
$totalTurno = 0;
if ($turnoAbierto) {
  $totalTurno = totalVentasTurno($conexion, (int)$turnoAbierto["id"]);
}

// ✅ Retiros en turno
$totalRetiros = 0;
if ($turnoAbierto && function_exists('totalRetirosTurno')) {
  $totalRetiros = (float) totalRetirosTurno($conexion, (int)$turnoAbierto['id']);
}
$retirosTurno = $turnoAbierto ? obtenerRetirosTurno($conexion, (int)$turnoAbierto['id']) : [];

// ✅ Resumen del turno recién cerrado (se muestra una sola vez)
$cierreResumen = null;
if (isset($_GET['turno_cerrado']) && !empty($_SESSION['cierre_resumen'])) {
  $cierreResumen = $_SESSION['cierre_resumen'];
}
unset($_SESSION['cierre_resumen']);

// ✅ Efectivo inicial contado
$montoInicialUI = 0;
if ($turnoAbierto) {
  $montoInicialUI = (float)($turnoAbierto['efectivo_inicial_contado'] ?? $turnoAbierto['monto_inicial'] ?? 0);
}

// ✅ Efectivo esperado = inicial + ventas - retiros
$efectivoEsperadoUI = 0;
if ($turnoAbierto) {
  $efectivoEsperadoUI = $montoInicialUI + $totalTurno - $totalRetiros;
}
?>

<style>
  /* ✅ FULL WIDTH FORZADO (aunque el layout tenga max-w-*) */
  .chebs-full{
    width: 100% !important;
    max-width: none !important;
  }

  /* Scrollbar (listas) */
  .chebs-scroll::-webkit-scrollbar{ width: 10px; height:10px; }
  .chebs-scroll::-webkit-scrollbar-thumb{ background: rgba(78,122,43,.35); border-radius: 10px; }
  .chebs-scroll::-webkit-scrollbar-thumb:hover{ background: rgba(78,122,43,.55); }
  .chebs-scroll::-webkit-scrollbar-track{ background: transparent; }

  /* Tabla detalle: encabezado fijo */
  .chebs-table thead th{ position: sticky; top: 0; z-index: 2; }
  .tabular-nums{ font-variant-numeric: tabular-nums; }

  /* Ocultar spinner nativo en inputs de cantidad con botones +/- */
  .qty-stepper-input::-webkit-outer-spin-button,
  .qty-stepper-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
  .qty-stepper-input { -moz-appearance: textfield; }

  /* Modales */
  .chebs-hidden { display:none; }

  /* ✅ FIX: Botón X no pegado al borde */
  #tabla_detalle th:last-child,
  #tabla_detalle td:last-child{
    width: 72px;
  }
  #tabla_detalle td:last-child{
    padding-right: 14px !important;
    padding-left: 10px !important;
  }
  /* Estilo pro para el botón eliminar (cubre casi cualquier botón que renderice venta.js) */
  #tabla_detalle td:last-child button,
  #tabla_detalle td:last-child .btn-eliminar,
  #tabla_detalle td:last-child .btn-remove,
  #tabla_detalle td:last-child a{
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border-radius: 14px;
    border: 2px solid #f9a8d4;   /* pink-300 */
    background: #fff;
    color: #ef4444;              /* red-500 */
    font-weight: 900;
    line-height: 1;
    margin-right: 4px;
  }
  #tabla_detalle td:last-child button:hover,
  #tabla_detalle td:last-child .btn-eliminar:hover,
  #tabla_detalle td:last-child .btn-remove:hover,
  #tabla_detalle td:last-child a:hover{
    background: #fdf2f8;         /* pink-50 */
  }

  /* ✅ FIX: Sticky header del detalle NO se mezcla al hacer scroll */
  #tabla_detalle{
    border-collapse: separate;   /* importante para sticky */
    border-spacing: 0;
  }

  #tabla_detalle thead{
    position: sticky;
    top: 0;
    z-index: 50;                 /* arriba de todo */
  }

  #tabla_detalle thead th{
    position: sticky;
    top: 0;
    z-index: 51;
    background: #e5efdc;         /* verde suave (igual que tu header) */
  }

  #tabla_detalle thead tr{
    box-shadow: 0 2px 0 rgba(0,0,0,0.10); /* línea separadora */
  }

  #tabla_detalle tbody td{
    position: relative;
    z-index: 1;
  }

  /* por si el botón eliminar trae z-index raro */
  #tabla_detalle td:last-child button,
  #tabla_detalle td:last-child .btn-eliminar,
  #tabla_detalle td:last-child .btn-remove,
  #tabla_detalle td:last-child a{
    position: relative;
    z-index: 1;
  }

  /* =========================
     AUTOCOMPLETE ENCIMA DE TODO
  ========================= */
#auto_box{
  position: absolute !important;
  left: -25px;
  right: -800px;  /* ← crece a la derecha */
  top: 100%;
  margin-top: 10px;
  z-index: 999999 !important;
  background: #fff;
}


  /* 3) BAJAMOS el z-index del header sticky de la tabla */
  #tabla_detalle thead{
    z-index: 5 !important;
  }

  #tabla_detalle thead th{
    z-index: 6 !important;
  }

  /* 4) Por si el contenedor del scroll crea stacking raro */
  .max-h-\[44vh\]{
    position: relative;
    z-index: 1 !important;
  }

  /* =========================
     ✅ CAMBIO: AUTOCOMPLETE EN TARJETAS (GRID) + IMÁGENES CUADRADAS
  ========================= */
  #auto_list{
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr)); /* móvil: 2 columnas */
    gap: 14px;
    padding: 14px;
  }
@media (min-width: 768px){
  #auto_list{
    grid-template-columns: repeat(5, minmax(0, 1fr)); /* antes 4 */
  }
}


  .chebs-auto-card{
    background: #fff;
    border: 2px solid #f7d7e9;           /* pink-200 */
    border-radius: 18px;
    overflow: hidden;
    cursor: pointer;
    transition: .15s ease;
    box-shadow: 0 10px 25px rgba(236,72,153,0.08);
  }
  .chebs-auto-card:hover{
    background: #f87abf;                 /* pink-50 */
  }
  .chebs-auto-card.is-active{
    border-color: #ec4899;               /* pink-500 */
    box-shadow: 0 0 0 4px rgba(236, 72, 154, 0.22);
  }

.chebs-auto-imgbox{
  width: 100%;
  aspect-ratio: 4 / 3;   /* ✅ SIEMPRE CUADRADA  TAMAÑO*/
  background: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}



.chebs-auto-imgbox img{
  width: 100%;
  height: 100%;
  object-fit: contain;   /* producto centrado */
  padding: 10px;         /* ajusta tamaño del producto */
}


  .chebs-auto-info{
    padding: 12px 12px 14px;
    border-top: 1px solid #fce7f3;       /* pink-100 */
  }
  .chebs-auto-title{
    font-weight: 900;
    font-size: 14px;
    line-height: 1.15;
    color: #000000;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    min-height: 34px;
  }
  .chebs-auto-sub{
    margin-top: 6px;
    font-size: 12px;
    font-weight: 800;
    color: #6b7280;
  }

  .stock-zero{
    font-size: 14px;
    font-weight: 900;
    color: #dc2626;
  }

  /* ✅ PRECIO EN TARJETA DEL AUTOCOMPLETE */
  .chebs-auto-price {
    margin-top: 7px;
    display: inline-flex;
    align-items: baseline;
    gap: 3px;
    background: #000;
    border-radius: 8px;
    padding: 4px 10px;
    box-shadow: 0 3px 10px rgba(0,0,0,0.35);
    line-height: 1;
    color: #fff;
    font-weight: 900;
    font-variant-numeric: tabular-nums;
  }
  .chebs-auto-price .ap-bs {
    font-size: 11px;
    font-weight: 900;
    line-height: 1;
  }
  .chebs-auto-price .ap-num {
    font-size: 18px;
    font-weight: 900;
    line-height: 1;
  }

</style>

<!-- ✅ WRAPPER FULL ANCHO -->
<div class="chebs-full px-6 py-6">

  <!-- =========================
       LAYOUT PRO (19")
  ========================= -->
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

    <!-- =========================
         IZQUIERDA (VENTA)
    ========================= -->
    <section class="lg:col-span-8 space-y-6">

      <!-- CABECERA CAJA (✅ overflow visible para dropdown) -->
      <div class="bg-white border border-chebs-line rounded-3xl shadow-soft overflow-visible">
        <div class="px-6 py-4 bg-chebs-soft/50 border-b border-chebs-line flex items-center justify-between gap-4">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-2xl bg-chebs-green/10 border border-chebs-green/20 flex items-center justify-center">
              <span class="text-chebs-green font-black">💳</span>
            </div>
            <div class="leading-tight">
              <div class="text-xs text-gray-500 font-bold">MÓDULO</div>
              <h1 class="text-xl font-black text-chebs-black">CAJA</h1>
            </div>
          </div>

          <?php if(!$turnoAbierto){ ?>
            <span class="text-xs font-black text-red-700 bg-red-50 border border-red-200 px-3 py-2 rounded-full">
              Turno cerrado
            </span>
          <?php } else { ?>
            <span class="text-xs font-black text-chebs-green bg-chebs-green/10 border border-chebs-green/20 px-3 py-2 rounded-full">
              Turno abierto
            </span>
          <?php } ?>
        </div>

        <!-- FORM PRODUCTO -->
        <div class="px-6 py-5">

<form id="form_producto" onsubmit="return false;" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start">

  <!-- Producto (SOLO label + input + dropdown) -->
  <div class="md:col-span-8 z-50 flex flex-col">
<label for="producto_nombre" class="block text-sm font-black text-pink-600 mb-2 leading-none">
  Buscar producto
</label>


    <!-- Autocomplete AJAX -->

    <!-- ✅ Wrapper relative SOLO para input + dropdown -->
    <div class="relative z-50">
      <input id="producto_nombre" type="text" name="producto_nombre"
            placeholder="Escribe el nombre del producto…"
            autocomplete="off"
            autofocus
            required
            class="w-full h-[52px] rounded-2xl bg-pink-50 border-2 border-pink-300 px-4 text-gray-800 placeholder-pink-400
                  outline-none focus:ring-4 focus:ring-pink-200 focus:border-pink-500 text-[16px] font-semibold">

      <!-- ✅ Autocomplete AJAX -->
      <div id="auto_box"
          class="hidden absolute left-0 right-0 top-full mt-2 z-[999]
                rounded-2xl bg-white overflow-hidden border-2 border-pink-400
                shadow-[0_18px_40px_rgba(236,72,153,0.20)]">
        <div class="px-4 py-2 text-xs text-chebs-black bg-pink-50 border-b border-pink-200 flex items-center justify-between">
          <span class="font-black">Resultados</span>
          <span class="hidden sm:inline text-gray-600">↑ ↓ · Enter</span>
        </div>

        <div id="auto_list" class="max-h-20 overflow-auto chebs-scroll"></div>

        <div id="auto_empty" class="hidden px-4 py-3 text-sm text-gray-500">
          Sin resultados
        </div>
      </div>
    </div>

    <input type="hidden" id="producto_id">

<!-- Fin bloque buscador -->
  </div>

  <!-- Cantidad -->
  <div class="md:col-span-2 flex flex-col">
<label for="cantidad" class="block text-sm font-black text-pink-600 mb-2 leading-none">
  Cantidad
</label>


    <div class="flex items-center w-full h-[52px] rounded-2xl bg-pink-50 border-2 border-pink-300
                focus-within:ring-4 focus-within:ring-pink-200 focus-within:border-pink-500 overflow-hidden">
      <button type="button"
              onclick="const el=document.getElementById('cantidad'); el.value=Math.max(1,parseInt(el.value||1,10)-1);"
              class="w-10 shrink-0 h-full flex items-center justify-center
                     text-pink-500 font-black text-2xl leading-none
                     hover:bg-pink-100 active:bg-pink-200 transition-colors select-none">−</button>
      <input type="number" id="cantidad" min="1" value="1"
             class="qty-stepper-input flex-1 min-w-0 h-full bg-transparent text-center text-gray-800
                    text-[16px] font-semibold outline-none">
      <button type="button"
              onclick="const el=document.getElementById('cantidad'); el.value=parseInt(el.value||0,10)+1;"
              class="w-10 shrink-0 h-full flex items-center justify-center
                     text-pink-500 font-black text-2xl leading-none
                     hover:bg-pink-100 active:bg-pink-200 transition-colors select-none">+</button>
    </div>
  </div>

  <!-- Botón agregar -->
  <div class="md:col-span-2 flex flex-col">
    <div class="mb-2 text-sm font-black opacity-0 leading-none select-none">.</div>

    <button type="button" onclick="agregarDesdeFormulario()"
            class="relative w-full h-[52px] rounded-2xl text-white font-black
                   bg-gradient-to-b from-[#6fa83c] to-[#4e7a2b]
                   shadow-[0_6px_0_#35541d,0_14px_26px_rgba(0,0,0,0.25)]
                   transition-all duration-150
                   hover:from-[#7fb94a] hover:to-[#5a8b33]
                   hover:shadow-[0_6px_0_#35541d,0_16px_28px_rgba(0,0,0,0.30)]
                   hover:-translate-y-[1px]
                   active:translate-y-[4px]
                   active:shadow-[0_2px_0_#35541d,0_8px_14px_rgba(0,0,0,0.22)]
                   focus:outline-none focus:ring-4 focus:ring-chebs-green/30
                   after:content-[''] after:absolute after:inset-[-10px] after:rounded-[26px]
                   after:bg-[#35541d]/35 after:blur-2xl after:animate-pulse after:-z-10">
      Agregar
    </button>
  </div>

  <!-- FILA 2 -->
  <div class="md:col-span-12">
    <div id="stock_info" class="mt-2 text-xs text-gray-600 min-h-[18px]"></div>

    <div id="barcode_msg" class="hidden mt-2 px-4 py-2 rounded-2xl text-sm font-bold"></div>

    <div id="presentacion_box" class="hidden mt-3">
  <label for="presentacion_select" class="block text-xs font-black text-pink-600 mb-2 leading-none">
  Presentación
</label>

      <select id="presentacion_select"
              class="w-full h-[52px] rounded-2xl bg-white border-2 border-pink-300 px-4 text-gray-800
                     outline-none focus:ring-4 focus:ring-pink-200 focus:border-pink-500 font-semibold">
        <option value="">Unidad</option>
      </select>
      <input type="hidden" id="presentacion_id" value="">
    </div>
  </div>

</form>

        </div>
      </div>

      <!-- DETALLE DE VENTA -->
      <div class="bg-white border border-chebs-line rounded-3xl shadow-soft overflow-hidden">

        <div class="px-6 py-4 border-b border-chebs-line bg-white flex items-center justify-between gap-4">
          <div>
            <h3 class="text-lg font-black text-chebs-black">Detalle de la venta</h3>
            <p class="text-sm text-gray-500">Revisa productos antes de confirmar</p>
          </div>

          <div class="text-right">
            <div class="text-xs text-gray-500 font-bold">TOTAL</div>
            <div class="text-3xl font-black text-chebs-green tabular-nums">
              Bs <span id="total">0.00</span>
            </div>
          </div>
        </div>

        <div class="px-6 py-5">

          <div class="rounded-2xl border border-chebs-line overflow-hidden">
            <div class="max-h-[44vh] overflow-auto chebs-scroll relative">

              <table class="w-full text-[15px] chebs-table table-auto" id="tabla_detalle">
                <colgroup>
                  <col class="w-[58%]">
                  <col class="w-[10%]">
                  <col class="w-[14%]">
                  <col class="w-[14%]">
                  <col class="w-[4%]">
                </colgroup>

                <thead class="bg-chebs-soft/60 text-chebs-black">
                  <tr>
                    <th class="text-left font-black px-4 py-3">Producto</th>
                    <th class="text-center font-black px-4 py-3">Cant.</th>
                    <th class="text-right font-black px-4 py-3">Precio</th>
                    <th class="text-right font-black px-4 py-3">Subtotal</th>
                    <th class="text-center font-black px-2 py-3">
                      <span class="text-black font-black text-lg leading-none">×</span>
                    </th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-chebs-line bg-white"></tbody>
              </table>

            </div>
          </div>

          <?php if(!$turnoAbierto){ ?>
            <div class="mt-4 text-sm font-semibold text-red-700 bg-red-50 border border-red-200 px-4 py-3 rounded-2xl">
              ❌ Abra turno para poder vender.
            </div>
          <?php } ?>

          <div class="mt-4 flex flex-col sm:flex-row gap-3 sm:items-center sm:justify-between">
            <div class="text-xs text-gray-500">
              Tip: usa ↑ ↓ y Enter en el buscador para seleccionar rápido.
            </div>

            <button id="btn_confirmar" type="button"
                    <?= (!$turnoAbierto ? "disabled" : "") ?>
                    class="relative px-8 h-[52px] rounded-2xl font-black transition-all duration-150
                    <?= (!$turnoAbierto
                        ? "bg-gray-200 text-gray-500 cursor-not-allowed
                           shadow-[0_4px_0_#bdbdbd,0_8px_14px_rgba(0,0,0,0.15)]"
                        : "text-white
                           bg-gradient-to-b from-[#6fa83c] to-[#4e7a2b]
                           shadow-[0_6px_0_#35541d,0_14px_26px_rgba(0,0,0,0.25)]
                           hover:from-[#7fb94a] hover:to-[#5a8b33]
                           hover:shadow-[0_6px_0_#35541d,0_16px_28px_rgba(0,0,0,0.30)]
                           hover:-translate-y-[1px]
                           active:translate-y-[4px]
                           active:shadow-[0_2px_0_#35541d,0_8px_14px_rgba(0,0,0,0.22)]
                           focus:outline-none focus:ring-4 focus:ring-chebs-green/30
                           after:content-[''] after:absolute after:inset-[-10px]
                           after:rounded-[26px] after:bg-[#35541d]/35
                           after:blur-2xl after:animate-pulse after:-z-10") ?>">
              Confirmar venta
            </button>

          </div>

        </div>
      </div>

    </section>

    <!-- =========================
         DERECHA (TURNO + HISTORIAL)
    ========================= -->
    <aside class="lg:col-span-4 space-y-6">

      <!-- TURNO / CAJA -->
      <div class="bg-white border border-chebs-line rounded-3xl shadow-soft overflow-hidden">
        <div class="px-6 py-4 bg-chebs-soft/50 border-b border-chebs-line flex items-center justify-between gap-3">
          <div class="flex items-center gap-2">
            <h3 class="text-lg font-black">⏱ Turno / Caja</h3>
            <?php if(!$turnoAbierto){ ?>
              <span class="text-xs font-black text-red-700 bg-red-50 border border-red-200 px-3 py-1 rounded-full">Cerrado</span>
            <?php } else { ?>
              <span class="text-xs font-black text-chebs-green bg-chebs-green/10 border border-chebs-green/20 px-3 py-1 rounded-full">Abierto</span>
            <?php } ?>
          </div>

          <button type="button"
                  id="btn_toggle_turno"
                  class="px-3 py-2 rounded-xl border border-chebs-line font-black hover:bg-chebs-soft transition"
                  aria-expanded="true">
            Minimizar
          </button>
        </div>

        <div class="px-6 py-5" id="turno_contenido">

          <div class="space-y-2">
            <?php if (isset($_GET["turno_ok"])) { ?>
              <div class="text-sm font-semibold text-chebs-green bg-chebs-green/10 border border-chebs-green/20 px-4 py-3 rounded-2xl">
                ✅ Turno abierto.
              </div>
            <?php } ?>
            <?php if (isset($_GET["turno_cerrado"])) { ?>
              <div class="text-sm font-semibold text-chebs-green bg-chebs-green/10 border border-chebs-green/20 px-4 py-3 rounded-2xl">
                ✅ Turno cerrado.
              </div>
              <?php if ($cierreResumen) { ?>
                <div class="rounded-2xl border border-chebs-line bg-white p-4 space-y-2 text-sm text-gray-700" id="cierre_resumen">
                  <div class="font-black text-chebs-black">Resumen del turno #<?= (int)$cierreResumen['turno_id'] ?></div>
                  <div class="flex justify-between gap-3"><span class="font-semibold">Inicial contado</span><span class="tabular-nums">Bs <?= number_format($cierreResumen['monto_inicial'],2) ?></span></div>
                  <div class="flex justify-between gap-3"><span class="font-semibold">Total vendido</span><span class="tabular-nums">Bs <?= number_format($cierreResumen['total_ventas'],2) ?></span></div>
                  <div class="flex justify-between gap-3"><span class="font-semibold">Retiros</span><span class="tabular-nums text-red-600">− Bs <?= number_format($cierreResumen['total_retiros'],2) ?></span></div>
                  <div class="flex justify-between gap-3"><span class="font-semibold">Efectivo esperado</span><span class="tabular-nums">Bs <?= number_format($cierreResumen['efectivo_esperado'],2) ?></span></div>
                  <?php if ($cierreResumen['efectivo_cierre'] !== null) { ?>
                    <div class="flex justify-between gap-3"><span class="font-semibold">Efectivo contado</span><span class="tabular-nums">Bs <?= number_format($cierreResumen['efectivo_cierre'],2) ?></span></div>
                    <div class="flex justify-between gap-3"><span class="font-semibold">Diferencia</span><span class="tabular-nums font-black <?= round($cierreResumen['diferencia'],2) < 0 ? 'text-red-600' : 'text-chebs-green' ?>">Bs <?= number_format($cierreResumen['diferencia'],2) ?></span></div>
                  <?php } ?>
                  <?php $retirosLista = obtenerRetirosTurno($conexion, $cierreResumen['turno_id']);
                        if ($retirosLista) include __DIR__ . "/../layout/retiros_lista.php"; ?>
                </div>
              <?php } ?>
            <?php } ?>
            <?php if (isset($_GET["turno_err"])) { ?>
              <div class="text-sm font-semibold text-red-700 bg-red-50 border border-red-200 px-4 py-3 rounded-2xl">
                ❌ <?= htmlspecialchars($_GET["turno_err"]) ?>
              </div>
            <?php } ?>
            <?php if (isset($_GET["ret_ok"])) { ?>
              <div class="text-sm font-semibold text-chebs-green bg-chebs-green/10 border border-chebs-green/20 px-4 py-3 rounded-2xl">
                ✅ Retiro registrado.
              </div>
            <?php } ?>
            <?php if (isset($_GET["corregir_ok"])) { ?>
              <div class="text-sm font-semibold text-chebs-green bg-chebs-green/10 border border-chebs-green/20 px-4 py-3 rounded-2xl">
                ✅ Venta corregida y stock ajustado.
              </div>
            <?php } ?>
            <?php if (isset($_GET["ret_err"])) { ?>
              <div class="text-sm font-semibold text-red-700 bg-red-50 border border-red-200 px-4 py-3 rounded-2xl">
                ❌ <?= htmlspecialchars($_GET["ret_err"]) ?>
              </div>
            <?php } ?>
          </div>

          <?php if (!$turnoAbierto) { ?>

            <p class="mt-4 text-sm text-gray-700">
              Para vender primero debes <b>abrir turno</b> contando el efectivo real que hay en caja.
            </p>

            <button type="button"
                    class="mt-4 w-full px-5 py-3 rounded-2xl bg-chebs-green text-white font-black hover:bg-chebs-greenDark transition shadow-soft"
                    onclick="abrirModal('modalAbrirTurno')">
              Abrir turno
            </button>

          <?php } else { ?>

            <div class="mt-4 space-y-2 text-sm text-gray-700">
              <div class="flex justify-between gap-3"><span class="font-semibold">Turno ID</span><span class="tabular-nums">#<?= (int)$turnoAbierto["id"] ?></span></div>
              <div class="flex justify-between gap-3"><span class="font-semibold">Responsable</span><span><?= htmlspecialchars($turnoAbierto["responsable"]) ?></span></div>
              <div class="flex justify-between gap-3"><span class="font-semibold">Abierto</span><span><?= htmlspecialchars($turnoAbierto["abierto_en"]) ?></span></div>

              <div class="h-px bg-chebs-line my-2"></div>

              <div class="flex justify-between gap-3"><span class="font-semibold">Inicial contado</span><span class="tabular-nums">Bs <?= number_format($montoInicialUI,2) ?></span></div>
              <div class="flex justify-between gap-3"><span class="font-semibold">Total vendido</span><span class="tabular-nums">Bs <?= number_format($totalTurno,2) ?></span></div>
              <div class="flex justify-between gap-3"><span class="font-semibold">Retiros</span><span class="tabular-nums<?= $totalRetiros > 0 ? ' text-red-600' : '' ?>"><?= $totalRetiros > 0 ? '− ' : '' ?>Bs <?= number_format($totalRetiros,2) ?></span></div>
              <?php if ($retirosTurno) { $retirosLista = $retirosTurno; include __DIR__ . "/../layout/retiros_lista.php"; } ?>
              <?php if ($retirosTurno && $rol === 'admin') { ?>
                <a href="/PULPERIA-CHEBS/vistas/perfiles/retiros.php" class="block text-center text-sm font-black text-chebs-green">Corregir o anular un retiro →</a>
              <?php } ?>

              <div class="mt-3 rounded-2xl border border-chebs-line bg-chebs-soft/50 p-4 flex items-center justify-between">
                <div class="text-sm font-semibold text-gray-700">Efectivo esperado</div>
                <div class="text-xl font-black text-chebs-green tabular-nums">
                  Bs <?= number_format($efectivoEsperadoUI,2) ?>
                </div>
              </div>
            </div>

            <button type="button"
                    class="mt-4 w-full px-5 py-3 rounded-2xl border border-chebs-line font-black hover:bg-chebs-soft transition"
                    onclick="abrirModal('modalRetiro')">
              Retiro de caja
            </button>

            <button type="button"
                    class="mt-3 w-full px-5 py-3 rounded-2xl bg-chebs-green text-white font-black hover:bg-chebs-greenDark transition shadow-soft"
                    onclick="abrirModal('modalCerrarTurno')">
              Cerrar turno
            </button>

          <?php } ?>

        </div>
      </div>

<!-- HISTORIAL HOY -->
<div class="bg-white border border-chebs-line rounded-3xl shadow-soft overflow-hidden">
  <div class="px-6 py-4 bg-white border-b border-chebs-line flex items-center justify-between gap-4">
    <div>
      <h3 class="text-lg font-black text-chebs-black">Historial (hoy)</h3>
      <p class="text-sm text-gray-500">Últimas ventas del turno</p>
    </div>

    <!-- ✅ CAMBIO: ahora es cuadrado con radio 5 -->
    <div class="w-[120px] h-[76px] rounded-[5px] bg-chebs-green/10 border border-chebs-green/20 flex flex-col items-center justify-center">
      <div class="text-[10px] font-black text-gray-600 leading-none">HOY</div>
      <div class="text-sm font-black text-chebs-black tabular-nums leading-tight">
        Bs <?= number_format($totalHoy, 2) ?>
      </div>
    </div>

  </div>

        <div class="px-3 py-5 md:px-4">
          <div id="ventas_turno" class="max-h-[54vh] overflow-auto pr-1 chebs-scroll space-y-4">
            <?php foreach ($ultimasVentas as $v) { ?>
              <div class="rounded-2xl border border-chebs-line px-3 py-3 bg-white hover:bg-chebs-soft/40 transition">
                <div class="flex items-center justify-between gap-3">
                  <div class="font-black">Venta #<?= (int)$v['id'] ?></div>
                  <div class="text-xs text-gray-500"><?= htmlspecialchars($v['fecha']) ?></div>
                </div>

                <div class="mt-3 space-y-2">
                  <?php
                    $det = obtenerDetalleVenta($conexion, (int)$v['id']);
                    while($d = $det->fetch_assoc()) {
                  ?>
                    <div class="flex items-start justify-between gap-3 text-sm">
                      <div class="flex-1">
                        <div class="font-semibold text-chebs-black">
                          <?= htmlspecialchars($d['nombre']) ?>
                          <span class="text-xs text-gray-500">(<?= htmlspecialchars($d['tipo_venta']) ?>)</span>
                        </div>
                        <div class="text-xs text-gray-500 tabular-nums">
                          x<?= (int)$d['cantidad'] ?> · Bs <?= number_format((float)$d['precio_unitario'], 2) ?> c/u
                        </div>
                      </div>
                      <div class="font-bold tabular-nums">Bs <?= number_format((float)$d['subtotal'], 2) ?></div>
                    </div>
                  <?php } ?>
                </div>

                <div class="mt-3 flex items-center justify-between">
                  <a href="/PULPERIA-CHEBS/vistas/ventas/corregir_venta.php?id=<?= (int)$v['id'] ?>"
                     class="text-xs font-black text-red-600 bg-red-50 px-3 py-2 rounded-xl hover:bg-red-100 transition border border-red-100">
                    Anular venta
                  </a>

                  <div class="font-black text-chebs-green tabular-nums">
                    Total: Bs <?= number_format((float)$v['total'], 2) ?>
                  </div>
                </div>
              </div>
            <?php } ?>
            <?php if ($hayMasVentas) { ?>
              <button type="button" onclick="verTodasLasVentas(this)"
                      class="w-full px-5 py-3 rounded-2xl border border-chebs-line font-black hover:bg-chebs-soft transition">
                Ver todas las ventas del turno
              </button>
            <?php } ?>
          </div>
        </div>

      </div>

    </aside>
  </div>

</div> <!-- ✅ FIN WRAPPER FULL ANCHO -->

<!-- ========================= -->
<!-- ✅ MODALES CHEBS -->
<!-- ========================= -->

<!-- ✅ MODAL: ABRIR TURNO -->
<div id="modalAbrirTurno" class="chebs-hidden fixed inset-0 z-[9999]">
  <div class="absolute inset-0 bg-black/40" onclick="cerrarModal('modalAbrirTurno')"></div>
  <div class="absolute inset-0 flex items-center justify-center p-4">
    <div class="w-full max-w-lg rounded-3xl bg-white shadow-soft border border-chebs-line overflow-hidden">
      <div class="px-6 py-5 border-b border-chebs-line">
        <h3 class="text-lg font-black text-chebs-black">Abrir turno</h3>
        <p class="text-sm text-gray-500">¿Cuánto efectivo hay en caja ahora?</p>
      </div>

      <form action="../../controladores/turno_abrir.php" method="POST" onsubmit="return validarAbrirTurno();">
        <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
        <div class="px-6 py-5 space-y-2">
          <div class="text-xs text-gray-500">(Cuenta el dinero físico antes de empezar)</div>

<label for="abrir_monto" class="text-sm font-semibold text-chebs-black">
  Efectivo inicial
</label>
          <input type="number" step="0.01" name="monto_inicial" id="abrir_monto"
                 value="0" required
                 class="w-full rounded-2xl border border-chebs-line px-4 py-3 outline-none focus:ring-4 focus:ring-chebs-soft bg-white">

          <div id="abrir_error" class="hidden text-sm font-semibold text-red-600"></div>
        </div>

        <div class="px-6 py-5 border-t border-chebs-line flex justify-end gap-2">
          <button type="button"
                  class="px-5 py-3 rounded-2xl border border-chebs-line font-semibold hover:bg-gray-50"
                  onclick="cerrarModal('modalAbrirTurno')">
            Cancelar
          </button>
          <button type="submit"
                  class="px-5 py-3 rounded-2xl bg-chebs-green text-white font-bold hover:bg-chebs-greenDark">
            Abrir
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ✅ MODAL: CERRAR TURNO -->
<div id="modalCerrarTurno" class="chebs-hidden fixed inset-0 z-[9999]">
  <div class="absolute inset-0 bg-black/40" onclick="cerrarModal('modalCerrarTurno')"></div>
  <div class="absolute inset-0 flex items-center justify-center p-4">
    <div class="w-full max-w-lg rounded-3xl bg-white shadow-soft border border-chebs-line overflow-hidden">
      <div class="px-6 py-5 border-b border-chebs-line">
        <h3 class="text-lg font-black text-chebs-black">Cerrar turno</h3>
        <p class="text-sm text-gray-500">Confirma el efectivo final antes de cerrar.</p>
      </div>

      <form action="../../controladores/turno_cerrar.php" method="POST" onsubmit="return abrirConfirmacion('confirmCerrarTurno');">
        <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
        <div class="px-6 py-5 space-y-3">
          <input type="hidden" name="turno_id" value="<?= $turnoAbierto ? (int)$turnoAbierto["id"] : 0 ?>">

          <div class="space-y-2 text-sm text-gray-700">
            <div class="flex justify-between gap-3"><span class="font-semibold">Inicial contado</span><span class="tabular-nums">Bs <?= number_format($montoInicialUI,2) ?></span></div>
            <div class="flex justify-between gap-3"><span class="font-semibold">Total vendido</span><span class="tabular-nums">Bs <?= number_format($totalTurno,2) ?></span></div>
            <div class="flex justify-between gap-3"><span class="font-semibold">Retiros</span><span class="tabular-nums text-red-600">− Bs <?= number_format($totalRetiros,2) ?></span></div>
            <?php if ($retirosTurno) { $retirosLista = $retirosTurno; include __DIR__ . "/../layout/retiros_lista.php"; } ?>
          </div>

          <div class="rounded-2xl bg-chebs-soft/60 border border-chebs-line p-4">
            <div class="text-sm text-gray-600">Efectivo esperado</div>
            <div class="text-2xl font-black text-chebs-green">
              Bs <?= number_format($efectivoEsperadoUI,2) ?>
            </div>
            <div class="text-xs text-gray-500">(Inicial + Ventas - Retiros)</div>
          </div>

<label for="cerrar_efectivo" class="text-sm font-semibold text-chebs-black">
  ¿Cuánto efectivo estás dejando?
</label>
          <input type="number" step="0.01" name="efectivo_cierre" id="cerrar_efectivo"
                 value="<?= number_format(max(0, $efectivoEsperadoUI),2,'.','') ?>"
                 required
                 class="w-full rounded-2xl border border-chebs-line px-4 py-3 outline-none focus:ring-4 focus:ring-chebs-soft bg-white">
          <div class="text-xs text-gray-500">(Cuenta el dinero físico en caja y escribe el total)</div>

          <div id="cerrar_error" class="hidden text-sm font-semibold text-red-600"></div>
        </div>

        <div class="px-6 py-5 border-t border-chebs-line flex justify-end gap-2">
          <button type="button"
                  class="px-5 py-3 rounded-2xl border border-chebs-line font-semibold hover:bg-gray-50"
                  onclick="cerrarModal('modalCerrarTurno')">
            Cancelar
          </button>
          <button type="submit"
                  class="px-5 py-3 rounded-2xl bg-chebs-green text-white font-bold hover:bg-chebs-greenDark">
            Cerrar turno
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ✅ MODAL: RETIRO (admin y personal) -->
<?php if ($turnoAbierto) { ?>
<div id="modalRetiro" class="chebs-hidden fixed inset-0 z-[9999]">
  <div class="absolute inset-0 bg-black/40" onclick="cerrarModal('modalRetiro')"></div>
  <div class="absolute inset-0 flex items-center justify-center p-4">
    <div class="w-full max-w-lg rounded-3xl bg-white shadow-soft border border-chebs-line overflow-hidden">
      <div class="px-6 py-5 border-b border-chebs-line">
        <h3 class="text-lg font-black text-chebs-black">Retiro de caja</h3>
        <p class="text-sm text-gray-500">Se registrará a nombre de <b><?= htmlspecialchars($_SESSION['user']['nombre'] ?? '') ?></b>.</p>
      </div>

      <form action="../../controladores/retiro_guardar.php" method="POST" data-esperado="<?= number_format($efectivoEsperadoUI,2,'.','') ?>" onsubmit="return abrirConfirmacion('confirmRetiro');">
        <div class="px-6 py-5 space-y-3">
          <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
          <input type="hidden" name="turno_id" value="<?= $turnoAbierto ? (int)$turnoAbierto["id"] : 0 ?>">

          <div class="rounded-2xl bg-chebs-soft/60 border border-chebs-line p-4">
            <div class="text-sm text-gray-600">Efectivo esperado ahora</div>
            <div class="text-2xl font-black text-chebs-green">
              Bs <?= number_format($efectivoEsperadoUI,2) ?>
            </div>
            <div class="text-xs text-gray-500">Turno #<?= $turnoAbierto ? (int)$turnoAbierto["id"] : 0 ?></div>
          </div>

          <!-- ✅ Label asociado -->
          <label for="retiro_monto" class="text-sm font-semibold text-chebs-black">
            Monto a retirar
          </label>
          <input
            type="number"
            step="0.01"
            name="monto"
            id="retiro_monto"
            min="0.01"
            placeholder="Ej.: 20"
            required
            class="w-full rounded-2xl border border-chebs-line px-4 py-3 outline-none focus:ring-4 focus:ring-chebs-soft bg-white"
          >

          <!-- ✅ Label asociado (agregamos id al input) -->
          <label for="retiro_motivo" class="text-sm font-semibold text-chebs-black">
            ¿Para qué se retira?
          </label>
          <input
            type="text"
            name="motivo"
            id="retiro_motivo"
            maxlength="255"
            required
            autocomplete="off"
            placeholder="Ej.: completar pago a proveedor"
            class="w-full rounded-2xl border border-chebs-line px-4 py-3 outline-none focus:ring-4 focus:ring-chebs-soft bg-white"
          >

          <div id="retiro_error" class="hidden text-sm font-semibold text-red-600"></div>
        </div>

        <div class="px-6 py-5 border-t border-chebs-line flex justify-end gap-2">
          <button
            type="button"
            class="px-5 py-3 rounded-2xl border border-chebs-line font-semibold hover:bg-gray-50"
            onclick="cerrarModal('modalRetiro')"
          >
            Cancelar
          </button>
          <button
            type="submit"
            class="px-5 py-3 rounded-2xl bg-chebs-green text-white font-bold hover:bg-chebs-greenDark"
          >
            Guardar retiro
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php } ?>


<!-- ✅ MODAL: CONFIRMACIÓN / MENSAJE -->
<div id="modalConfirmacion" class="chebs-hidden fixed inset-0 z-[9999]">
  <div class="absolute inset-0 bg-black/40" onclick="cerrarModal('modalConfirmacion')"></div>

  <div class="absolute inset-0 flex items-center justify-center p-4">
    <div id="confirm_card"
         class="w-full max-w-md rounded-3xl bg-white shadow-soft border border-chebs-line overflow-hidden">

      <div id="confirm_header" class="px-6 py-5 border-b border-chebs-line">
        <h3 class="text-lg font-black text-chebs-black" id="confirm_titulo">Confirmar</h3>
        <p class="text-sm text-gray-500" id="confirm_texto">¿Estás seguro?</p>
      </div>

      <div id="confirm_body" class="hidden px-6 py-5 space-y-4">
        <div class="rounded-2xl border border-chebs-line bg-chebs-soft/50 p-4">
          <div class="text-xs text-gray-500">TOTAL A COBRAR</div>
          <div class="text-4xl font-black text-chebs-green">
            Bs <span id="confirm_total_big">0.00</span>
          </div>
        </div>

        <div>
<label for="confirm_pago" class="text-sm font-black text-chebs-black">
  Cliente paga
</label>
          <input id="confirm_pago"
                 type="number"
                 step="0.01"
                 inputmode="decimal"
                 placeholder="Ej: 200"
                 class="mt-2 w-full rounded-2xl border-2 border-chebs-line px-4 py-3 outline-none
                        focus:ring-4 focus:ring-chebs-soft bg-white text-lg font-bold">
          <div class="text-xs text-gray-500 mt-1">Escribe cuánto te dio el cliente.</div>
        </div>

        <div class="rounded-2xl border border-chebs-line bg-white p-4">
          <div class="text-xs text-gray-500">CAMBIO</div>
          <div id="confirm_cambio_big" class="text-4xl font-black text-chebs-black">
            Bs 0.00
          </div>
          <div id="confirm_falta" class="hidden mt-2 text-sm font-black text-red-600">
            Falta: Bs 0.00
          </div>
        </div>
      </div>

      <div id="confirm_footer" class="px-6 py-5 border-t border-chebs-line flex justify-end gap-2">
        <button type="button"
                id="confirm_btn_cancel"
                class="px-5 py-3 rounded-2xl bg-red-600 text-white font-black hover:bg-red-700 transition"
                onclick="cerrarModal('modalConfirmacion')">
          ✕ Cancelar
        </button>

        <button type="button"
                class="px-5 py-3 rounded-2xl bg-chebs-green text-white font-bold hover:bg-chebs-greenDark"
                id="confirm_btn_ok">
          Sí, confirmar
        </button>
      </div>
    </div>
  </div>
</div>

<!-- MODAL: COMO VENDER (unidad, cajetilla...) Y CUANTOS. Se abre al escanear o al elegir de la lista -->
<style>
  /* Medidas propias del modal: varias no están en dist/output.css */
  #modalPresentacion > div:first-child{background:rgba(0,0,0,.6)}
  #modalPresentacion .rounded-3xl{width:360px;max-width:90vw}
  #modalPresentacion .rounded-3xl > div:first-child{padding:24px 24px 20px}
  #modalPresentacion .rounded-3xl > div:first-child > span{margin-bottom:12px}
  #modal_pres_subtitulo{margin-top:6px}
  #modal_pres_lista button{padding:14px 16px;margin-top:8px;cursor:pointer}
  #modal_pres_lista button:first-child{margin-top:0}
  #modal_pres_lista button:disabled{cursor:not-allowed}
  #modalPresentacion kbd{margin-right:6px}
</style>
<div id="modalPresentacion" class="chebs-hidden fixed inset-0 z-[9999]">
  <div class="absolute inset-0 bg-black/60" style="backdrop-filter:blur(3px);" onclick="cerrarModalPresentacion()"></div>
  <div class="absolute inset-0 flex items-center justify-center p-4">
    <div class="w-[360px] max-w-[90vw] rounded-3xl bg-white overflow-hidden"
         style="box-shadow:0 24px 64px rgba(0,0,0,0.35),0 0 0 1px rgba(0,0,0,0.07);">

      <!-- Cabecera (siempre visible) -->
      <div class="px-6 pt-6 pb-5 border-b border-chebs-line" style="background:linear-gradient(160deg,#eef5e7 0%,#fff 100%);">
        <span class="inline-flex items-center px-2 py-0.5 rounded-full border text-[10px] font-black tracking-widest uppercase mb-3"
              style="background:rgba(78,122,43,0.10);border-color:rgba(78,122,43,0.22);color:#4e7a2b;">
          Presentación
        </span>
        <h3 class="text-xl font-black text-chebs-black leading-tight" id="modal_pres_nombre"
            style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">Producto</h3>
        <p class="text-xs text-gray-500 mt-1.5 font-semibold" id="modal_pres_subtitulo">Selecciona cómo vender este producto</p>
      </div>

      <!-- STEP 1: Lista de opciones -->
      <div id="modal_pres_step1">
        <div class="px-5 py-4">
          <div id="modal_pres_lista" class="space-y-2"></div>
        </div>
        <div class="px-5 py-3 border-t border-chebs-line" style="background:#f9fafb;">
          <div class="flex items-center justify-center gap-3 flex-wrap">
            <span class="inline-flex items-center gap-1.5 text-[10px] text-gray-500">
              <kbd style="display:inline-flex;align-items:center;padding:1px 6px;border-radius:5px;border:1px solid #d1d5db;background:#fff;font-weight:900;color:#374151;font-size:10px;line-height:1.5;box-shadow:0 1px 0 #c0c8d0;">1&ndash;9</kbd>
              seleccionar
            </span>
            <span class="text-gray-300 text-xs select-none">&middot;</span>
            <span class="inline-flex items-center gap-1.5 text-[10px] text-gray-500">
              <kbd style="display:inline-flex;align-items:center;padding:1px 6px;border-radius:5px;border:1px solid #d1d5db;background:#fff;font-weight:900;color:#374151;font-size:10px;line-height:1.5;box-shadow:0 1px 0 #c0c8d0;">&uarr;&darr;</kbd>
              navegar
            </span>
            <span class="text-gray-300 text-xs select-none">&middot;</span>
            <span class="inline-flex items-center gap-1.5 text-[10px] text-gray-500">
              <kbd style="display:inline-flex;align-items:center;padding:1px 6px;border-radius:5px;border:1px solid #d1d5db;background:#fff;font-weight:900;color:#374151;font-size:10px;line-height:1.5;box-shadow:0 1px 0 #c0c8d0;">Enter</kbd>
              confirmar
            </span>
            <span class="text-gray-300 text-xs select-none">&middot;</span>
            <span class="inline-flex items-center gap-1.5 text-[10px] text-gray-500">
              <kbd style="display:inline-flex;align-items:center;padding:1px 6px;border-radius:5px;border:1px solid #d1d5db;background:#fff;font-weight:900;color:#374151;font-size:10px;line-height:1.5;box-shadow:0 1px 0 #c0c8d0;">Esc</kbd>
              cancelar
            </span>
          </div>
        </div>
      </div>

      <!-- STEP 2: Selector de cantidad -->
      <div id="modal_pres_step2" class="chebs-hidden">
        <div class="px-5 py-6">
          <p id="mp_cant_pregunta" class="text-base text-chebs-black text-center font-bold" style="margin-bottom:20px;">¿Cuántas unidades?</p>
          <div class="flex items-center justify-center gap-5">
            <button id="mp_cant_dec" type="button"
                    style="width:56px;height:56px;border-radius:16px;border:2px solid #e5e7eb;background:#fff;font-size:28px;font-weight:900;color:#374151;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;flex-shrink:0;line-height:1;">
              &minus;
            </button>
            <span id="mp_cant_display"
                  style="min-width:90px;text-align:center;font-size:56px;font-weight:900;color:#1f2937;line-height:1;font-variant-numeric:tabular-nums;">
              1
            </span>
            <button id="mp_cant_inc" type="button"
                    style="width:56px;height:56px;border-radius:16px;border:2px solid #4e7a2b;background:#4e7a2b;font-size:28px;font-weight:900;color:#fff;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;flex-shrink:0;line-height:1;">
              +
            </button>
          </div>
          <p class="text-center mt-5 text-xl font-black text-chebs-black tabular-nums" id="mp_total"></p>
          <p class="text-center text-sm font-semibold text-gray-500" id="mp_nota" style="min-height:20px;"></p>
        </div>
        <div class="px-5 pb-5">
          <button id="mp_cant_ok" type="button"
                  style="width:100%;padding:14px 0;border-radius:16px;background:#4e7a2b;color:#fff;font-size:16px;font-weight:900;border:none;cursor:pointer;letter-spacing:0.01em;">
            Agregar al carrito
          </button>
          <button id="mp_volver" type="button" class="w-full mt-2 py-2 text-sm font-bold text-gray-600 hover:underline" style="cursor:pointer;">
            Cambiar presentación
          </button>
        </div>
        <div class="px-5 py-3 border-t border-chebs-line" style="background:#f9fafb;">
          <div class="flex items-center justify-center gap-3 flex-wrap">
            <span class="inline-flex items-center gap-1.5 text-[10px] text-gray-500">
              <kbd style="display:inline-flex;align-items:center;padding:1px 6px;border-radius:5px;border:1px solid #d1d5db;background:#fff;font-weight:900;color:#374151;font-size:10px;line-height:1.5;box-shadow:0 1px 0 #c0c8d0;">0&ndash;9</kbd>
              escribir
            </span>
            <span class="text-gray-300 text-xs select-none">&middot;</span>
            <span class="inline-flex items-center gap-1.5 text-[10px] text-gray-500">
              <kbd style="display:inline-flex;align-items:center;padding:1px 6px;border-radius:5px;border:1px solid #d1d5db;background:#fff;font-weight:900;color:#374151;font-size:10px;line-height:1.5;box-shadow:0 1px 0 #c0c8d0;">Enter</kbd>
              confirmar
            </span>
            <span class="text-gray-300 text-xs select-none">&middot;</span>
            <span class="inline-flex items-center gap-1.5 text-[10px] text-gray-500">
              <kbd style="display:inline-flex;align-items:center;padding:1px 6px;border-radius:5px;border:1px solid #d1d5db;background:#fff;font-weight:900;color:#374151;font-size:10px;line-height:1.5;box-shadow:0 1px 0 #c0c8d0;">Esc</kbd>
              volver
            </span>
          </div>
        </div>
      </div>

    </div>
  </div>
</div>

<script>
function abrirModal(id){
  document.getElementById(id).classList.remove('chebs-hidden');
}
function cerrarModal(id){
  document.getElementById(id).classList.add('chebs-hidden');
}

// Trae la lista completa sin recargar la página, para no perder el carrito
async function verTodasLasVentas(btn){
  btn.disabled = true;
  btn.textContent = 'Cargando…';
  try {
    const res = await fetch('venta.php?todas=1');
    if (res.status === 401) { window.sesionVencida(); throw new Error('sesion'); }
    const nueva = new DOMParser().parseFromString(await res.text(), 'text/html').getElementById('ventas_turno');
    if (!res.ok || !nueva) throw new Error('respuesta');
    const lista = document.getElementById('ventas_turno'), y = lista.scrollTop;
    lista.replaceWith(nueva);
    nueva.scrollTop = y;
  } catch (e) {
    btn.disabled = false;
    btn.textContent = 'No se pudo cargar. Intentar de nuevo';
  }
}

// ESC para cerrar
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    ['modalAbrirTurno','modalCerrarTurno','modalRetiro','modalConfirmacion'].forEach(id=>{
      const el = document.getElementById(id);
      if (el && !el.classList.contains('chebs-hidden')) el.classList.add('chebs-hidden');
    });
    cerrarAuto();
  }
});

function setError(id, msg){
  const el = document.getElementById(id);
  if(!el) return;
  if(!msg){
    el.classList.add('hidden');
    el.textContent = '';
    return;
  }
  el.classList.remove('hidden');
  el.textContent = msg;
}

function validarAbrirTurno(){
  const v = parseFloat(document.getElementById('abrir_monto').value || '0');
  if (isNaN(v) || v < 0) {
    setError('abrir_error', 'Monto inválido (debe ser 0 o mayor).');
    document.getElementById('abrir_monto').focus();
    return false;
  }
  setError('abrir_error', '');
  return true;
}

// ✅ Modal tipo MENSAJE (solo Aceptar)
function mostrarMensaje(titulo, texto){
  const card   = document.getElementById('confirm_card');
  const header = document.getElementById('confirm_header');
  const body   = document.getElementById('confirm_body');
  const footer = document.getElementById('confirm_footer');

  document.getElementById('confirm_titulo').textContent = titulo || 'Mensaje';
  document.getElementById('confirm_texto').textContent  = texto || '';

  card.className = "w-full max-w-md rounded-3xl bg-white shadow-soft border border-chebs-line overflow-hidden";
  header.className = "px-6 py-5 border-b border-chebs-line";
  footer.className = "px-6 py-5 border-t border-chebs-line flex justify-end gap-2";

  if (body) body.classList.add('hidden');

  const btnCancel = document.getElementById('confirm_btn_cancel');
  if (btnCancel) btnCancel.classList.add('hidden');

  const btnOk = document.getElementById('confirm_btn_ok');
  if (btnOk) {
    btnOk.textContent = 'Aceptar';
    btnOk.onclick = () => cerrarModal('modalConfirmacion');
  }

  abrirModal('modalConfirmacion');
}

// ✅ ✅ ÉXITO VERDE auto-cierre 1.5s (VENTA EXITOSA)
function mostrarExitoAuto(){
  const card   = document.getElementById('confirm_card');
  const header = document.getElementById('confirm_header');
  const body   = document.getElementById('confirm_body');
  const footer = document.getElementById('confirm_footer');

  card.className = "w-full max-w-md rounded-3xl bg-green-600 shadow-soft border-4 border-green-700 overflow-hidden";
  header.className = "px-6 py-6 border-b border-green-700";

  const titulo = document.getElementById('confirm_titulo');
  const texto  = document.getElementById('confirm_texto');

  if (titulo) {
    titulo.textContent = "VENTA EXITOSA";
    titulo.className = "text-2xl font-black text-white text-center";
  }
  if (texto) {
    texto.textContent = "";
    texto.className = "hidden";
  }

  if (body) {
    body.classList.remove('hidden');
    body.innerHTML = `
      <div class="flex items-center justify-center py-6">
        <div class="w-24 h-24 rounded-full bg-white/15 flex items-center justify-center border-4 border-white">
          <svg xmlns="http://www.w3.org/2000/svg" class="w-14 h-14" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
            <path d="M20 6 9 17l-5-5"></path>
          </svg>
        </div>
      </div>
    `;
  }

  if (footer) footer.classList.add('hidden');

  abrirModal('modalConfirmacion');

  setTimeout(() => {
    cerrarModal('modalConfirmacion');
    location.reload();
  }, 1500);
}

// ✅ Modal confirm normal (restaura Cancelar)
function confirmarSubmit(formSelector, titulo, texto){
  document.getElementById('confirm_titulo').textContent = titulo || 'Confirmar';
  document.getElementById('confirm_texto').textContent = texto || '¿Estás seguro?';

  const btnCancel = document.getElementById('confirm_btn_cancel');
  btnCancel.classList.remove('hidden');

  const btnOk = document.getElementById('confirm_btn_ok');
  btnOk.textContent = 'Sí, confirmar';
  btnOk.onclick = () => {
    cerrarModal('modalConfirmacion');
    const form = document.querySelector(formSelector);
    if(form) form.submit();
  };

  abrirModal('modalConfirmacion');
}

function abrirConfirmacion(tipo){
  if(tipo === 'confirmCerrarTurno'){
    const v = parseFloat(document.getElementById('cerrar_efectivo').value || '0');
    if (isNaN(v) || v < 0) {
      setError('cerrar_error', 'Efectivo inválido (debe ser 0 o mayor).');
      document.getElementById('cerrar_efectivo').focus();
      return false;
    }
    setError('cerrar_error', '');
    confirmarSubmit('#modalCerrarTurno form', 'Cerrar turno', '¿Seguro que deseas cerrar el turno?');
    return false;
  }

  if(tipo === 'confirmRetiro'){
    const v = parseFloat(document.getElementById('retiro_monto').value || '0');
    if (isNaN(v) || v <= 0) {
      setError('retiro_error', 'El retiro debe ser mayor a 0.');
      document.getElementById('retiro_monto').focus();
      return false;
    }
    if (!document.getElementById('retiro_motivo').value.trim()) {
      setError('retiro_error', 'Escribe para qué se retira.');
      document.getElementById('retiro_motivo').focus();
      return false;
    }
    setError('retiro_error', '');
    const esperado = parseFloat(document.querySelector('#modalRetiro form').dataset.esperado);
    let texto = '¿Registrar un retiro de Bs ' + v.toFixed(2) + '?';
    if (v > esperado) {
      texto = '⚠️ Vas a retirar Bs ' + v.toFixed(2) + ', pero según el sistema en caja hay Bs ' + esperado.toFixed(2) + '. Revisa el monto. ¿Registrar de todos modos?';
    }
    confirmarSubmit('#modalRetiro form', 'Registrar retiro', texto);
    return false;
  }

  return true;
}

/* =========================
   ✅ AUTOCOMPLETE CHEBS
   ========================= */

const inputProducto = document.getElementById('producto_nombre');
const hiddenId = document.getElementById('producto_id');
const stockInfo = document.getElementById('stock_info');

const autoBox  = document.getElementById('auto_box');
const autoList = document.getElementById('auto_list');
const autoEmpty= document.getElementById('auto_empty');

// Variables de estado del autocomplete AJAX
let autoIndex = -1;
let autoItems = [];
let searchTimer;
let busquedaN = 0; // si llega tarde la respuesta de una búsqueda vieja, no se muestra

const escTxt = (s) => String(s).replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);

// Datos del servidor. Si la sesión venció, avisa (venta.js) y corta.
async function leerJSON(res){
  if (res.status === 401) { window.sesionVencida(); throw new Error('sesion'); }
  const data = await res.json();
  if (!res.ok) throw new Error(data.msg || 'No se pudo consultar. Intenta de nuevo.');
  return data;
}

function abrirAuto(){ autoBox.classList.remove('hidden'); }
function cerrarAuto(){ autoBox.classList.add('hidden'); autoIndex = -1; }

/* ✅ CAMBIO: renderAuto en GRID de tarjetas con imagen cuadrada */
function renderAuto(){
  autoList.innerHTML = '';
  autoEmpty.classList.add('hidden');

  if (autoItems.length === 0) {
    autoEmpty.classList.remove('hidden');
    return;
  }

  const q = inputProducto.value.trim();
  const safe = q.length ? q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') : '';
  const re = safe ? new RegExp(`(${safe})`, 'ig') : null;

  autoItems.forEach((it, idx) => {
    const card = document.createElement('div');

    card.className = "chebs-auto-card" + (idx === autoIndex ? " is-active" : "");

    // Al partir por lo buscado, las partes impares son las que coinciden
    const tituloHtml = (re ? it.label.split(re) : [it.label])
      .map((p, i) => i % 2 ? `<span style="font-weight:900;color:#850547">${escTxt(p)}</span>` : escTxt(p)).join('');

    const img = (it.imagen || '').trim();
    const imgHtml = img
      ? `<img src="${escTxt(img)}" alt="" loading="lazy">`
      : `<div style="font-size:40px;opacity:.6">🧃</div>`;

    const precioCard = it.precio_unidad > 0
      ? `<div class="chebs-auto-price"><span class="ap-bs">Bs</span><span class="ap-num">${Number(it.precio_unidad).toFixed(2)}</span></div>`
      : '';

    card.innerHTML = `
      <div class="chebs-auto-imgbox">${imgHtml}</div>
      <div class="chebs-auto-info">
        <div class="chebs-auto-title">${tituloHtml}</div>
        ${precioCard}
      </div>
    `;

    card.addEventListener('mousedown', (e) => {
      e.preventDefault();
      seleccionarItem(idx);
    });

    autoList.appendChild(card);
  });

  ajustarAltoAuto();
}

function ajustarAltoAuto(){
  if(!autoBox || autoBox.classList.contains('hidden')) return;

  const rect = inputProducto.getBoundingClientRect();
  const top = rect.bottom + 8;
  const espacioAbajo = window.innerHeight - top - 12;

  const header = autoBox.querySelector('div');
  const headerH = header ? header.getBoundingClientRect().height : 40;

  /* ✅ opcional (más alto): antes Math.max(180, ...) */
  const maxList = Math.max(260, espacioAbajo - headerH);

  autoList.style.maxHeight = maxList + "px";
  autoBox.style.maxHeight = (headerH + maxList) + "px";
}

function ajustarAltoAutoDebounced(){
  clearTimeout(window.__chebsAutoT);
  window.__chebsAutoT = setTimeout(ajustarAltoAuto, 30);
}

async function seleccionarItem(idx){
  const it = autoItems[idx];
  if(!it) return;

  clearTimeout(searchTimer);
  busquedaN++;
  inputProducto.value = it.label;
  hiddenId.value = it.id;
  hiddenId.dataset.img = it.imagen; // ✅ Persistencia para el carrito
  cerrarAuto();

  // Se vende por unidad o por cajetilla/paquete: preguntar, igual que al escanear
  if (it.presentaciones.length > 0) {
    stockInfo.classList.remove('stock-zero');
    stockInfo.textContent = 'Stock disponible: ' + it.stock_total;
    abrirModalPresentacion(it);
    return;
  }

  try{
    const s = await fetch(`${"/PULPERIA-CHEBS"}/controladores/stock_fetch.php`, {
      method: "POST",
      headers: {"Content-Type":"application/json"},
      body: JSON.stringify({ producto_id: parseInt(it.id) })
    });
    const js = await leerJSON(s);
    if (hiddenId.value !== String(it.id)) return; // ya se eligió o agregó otra cosa
    if(!js.ok){
      stockInfo.textContent = "Stock: error";
    } else {
      const st = parseInt(js.stock);

      if (Number.isFinite(st) && st <= 0) {
        stockInfo.classList.add('stock-zero');
        stockInfo.classList.remove('text-xs','text-gray-600');
        stockInfo.textContent = 'SIN STOCK (0)';
      } else if (Number.isFinite(st)) {
        stockInfo.classList.remove('stock-zero');
        stockInfo.classList.add('text-xs','text-gray-600');
        stockInfo.textContent = `Stock disponible: ${st}`;
      } else {
        stockInfo.classList.remove('stock-zero');
        stockInfo.classList.add('text-xs','text-gray-600');
        stockInfo.textContent = 'Stock: -';
      }
    }
  } catch {
    stockInfo.textContent = "Stock: error";
  }
}

// Filtrado vía AJAX habilitado

inputProducto.addEventListener('input', () => {
  hiddenId.value = '';
  stockInfo.textContent = '';

  clearTimeout(searchTimer);
  const mia = ++busquedaN;
  const q = inputProducto.value.trim();
  if (q.length < 2) { cerrarAuto(); return; }

  searchTimer = setTimeout(async () => {
    let items;
    try {
      items = await leerJSON(await fetch(`../../controladores/producto_buscador_ajax.php?q=${encodeURIComponent(q)}`));
    } catch (err) {
      if (mia !== busquedaN || err.message === 'sesion') return;
      cerrarAuto();
      mostrarToastBarcode(err instanceof TypeError ? 'No se pudo conectar con el sistema. Espera unos segundos e intenta de nuevo.' : err.message, 'error');
      return;
    }
    if (mia !== busquedaN) return;
    autoItems = items;
    autoIndex = autoItems.length ? 0 : -1;
    abrirAuto();
    renderAuto();
  }, 200);
});

// Autocomplete AJAX gestionado por el listener de input

window.addEventListener('resize', ajustarAltoAutoDebounced);

// =========================================================================
// BARCODE SCANNER: deteccion en Enter cuando el dropdown esta cerrado
// =========================================================================

let barcodeEnProceso = false;

function mostrarToastBarcode(msg, tipo) {
  const el = document.getElementById('barcode_msg');
  if (!el) return;
  el.textContent = msg;
  el.className = tipo === 'ok'
    ? 'mt-2 px-4 py-2 rounded-2xl text-sm font-bold bg-chebs-green/10 border border-chebs-green/30 text-chebs-green'
    : 'mt-2 px-4 py-2 rounded-2xl text-sm font-bold bg-red-100 border border-red-300 text-red-700';
  clearTimeout(el._timer);
  el._timer = setTimeout(function() {
    el.className = 'hidden mt-2 px-4 py-2 rounded-2xl text-sm font-bold';
    el.textContent = '';
  }, 2500);
}

async function buscarPorBarcode(codigo) {
  if (barcodeEnProceso) return;
  barcodeEnProceso = true;
  clearTimeout(searchTimer);
  busquedaN++;
  cerrarAuto();
  try {
    const res = await fetch(
      '/PULPERIA-CHEBS/controladores/producto_buscar_venta_ajax.php?q=' + encodeURIComponent(codigo)
    );
    const data = await leerJSON(res);

    if (data.modo === 'barcode') {
      const it = data.resultado;
      // Poblar igual que seleccionarItem() — sin el stock fetch adicional
      inputProducto.value = it.label;
      hiddenId.value = it.id;
      hiddenId.dataset.img = it.imagen;
      cerrarAuto();
      // Stock info
      if (stockInfo) {
        stockInfo.classList.remove('stock-zero');
        stockInfo.classList.add('text-xs', 'text-gray-600');
        stockInfo.textContent = 'Stock disponible: ' + it.stock_total;
      }
      // Con presentaciones: modal; sin ellas: agregar directo
      if (it.presentaciones && it.presentaciones.length > 0) {
        abrirModalPresentacion(it);
      } else if (typeof agregarDesdeFormulario === 'function') {
        agregarDesdeFormulario();
      }
    } else if (data.modo === 'barcode_sin_stock') {
      const nombre = (data.resultado && data.resultado.label) ? data.resultado.label : codigo;
      mostrarToastBarcode('Sin stock: ' + nombre, 'error');
      inputProducto.value = '';
    } else {
      mostrarToastBarcode('Codigo no registrado. Busca por nombre.', 'error');
      inputProducto.value = '';
    }
  } catch (err) {
    mostrarToastBarcode('Error al verificar codigo. Intenta de nuevo.', 'error');
  } finally {
    barcodeEnProceso = false;
    inputProducto.focus();
  }
}

// =========================================================================
// MODAL DE PRESENTACIONES (al escanear o al elegir de la lista)
// =========================================================================

var _mpIT       = null;
var _mpOps      = [];
var _mpIdx      = 0;
var _mpStep     = 1;
var _mpCantidad = 1;
var _mpTyping   = false;
var _mpDigitos  = []; // hora de cada número tecleado, para reconocer un escaneo

function abrirModalPresentacion(it) {
  // Lo que ya está en el carrito también ocupa stock
  var libre = it.stock_total - window.unidadesEnCarrito(it.id);
  if (libre <= 0) {
    mostrarToastBarcode('Ya agregaste todo el stock de ' + it.label, 'error');
    cerrarModalPresentacion();
    return;
  }

  _mpIT       = it;
  _mpStep     = 1;
  _mpTyping   = false;
  _mpDigitos  = [];
  _mpCantidad = parseInt(document.getElementById('cantidad').value, 10) || 1;

  document.getElementById('modal_pres_nombre').textContent = it.label;

  _mpOps = [];
  if (it.precio_unidad > 0) _mpOps.push({ id: null, nombre: 'Unidad', unidades: 1, precio: it.precio_unidad });
  it.presentaciones.forEach(function(p) {
    _mpOps.push({ id: p.id, nombre: p.nombre, unidades: p.unidades, precio: p.precio_venta });
  });
  _mpOps.forEach(function(op) { op.max = Math.min(Math.floor(libre / op.unidades), 999); });
  _mpIdx = Math.max(_mpOps.findIndex(function(op) { return op.max > 0; }), 0);

  // Mueve el foco al modal: evita que activeElement siga en producto_nombre
  _volverStep1();
  abrirModal('modalPresentacion');
}

function _renderModalPres() {
  var lista = document.getElementById('modal_pres_lista');
  if (!lista) return;
  lista.innerHTML = '';
  _mpOps.forEach(function(op, idx) {
    var btn = document.createElement('button');
    btn.type = 'button';
    var isActive = (idx === _mpIdx);
    // Activo: fondo verde solido, texto blanco, sombra
    // Inactivo: borde fino, hover rosa
    btn.disabled = op.max < 1;
    if (isActive) {
      btn.className = 'w-full flex items-center gap-3 px-4 py-3.5 rounded-2xl border-2 text-left transition-all';
      btn.style.cssText = 'border-color:#4e7a2b;background:#4e7a2b;color:#fff;box-shadow:0 4px 14px rgba(78,122,43,0.40);';
    } else {
      btn.className = 'w-full flex items-center gap-3 px-4 py-3.5 rounded-2xl border-2 text-left transition-all hover:border-pink-300 hover:bg-pink-50';
      btn.style.cssText = 'border-color:#e5e7eb;background:#fff;color:#1f2937;' + (btn.disabled ? 'opacity:.5;' : '');
    }

    // Badge de numero: activo = blanco/verde, inactivo = gris
    var numBg  = isActive ? 'background:#fff;color:#4e7a2b;' : 'background:#f3f4f6;color:#374151;';
    var numTag = (idx <= 8)
      ? '<span style="width:26px;height:26px;border-radius:8px;display:inline-flex;align-items:center;justify-content:center;font-size:11px;font-weight:900;flex-shrink:0;' + numBg + '">' + (idx + 1) + '</span>'
      : '<span style="width:26px;height:26px;flex-shrink:0;"></span>';

    // Unidades como badge separado del nombre
    var unidadesTag = (op.unidades > 1)
      ? '<span style="font-size:10px;font-weight:800;opacity:0.70;margin-left:5px;letter-spacing:0.02em;">' + op.unidades + ' u.</span>'
      : '';

    // Precio como pill
    var priceBg = isActive
      ? 'background:rgba(255,255,255,0.22);color:#fff;border:1px solid rgba(255,255,255,0.35);'
      : 'background:#111;color:#fff;border:none;';
    var priceTag = '<span style="' + priceBg + 'border-radius:8px;padding:4px 11px;font-size:14px;font-weight:900;font-variant-numeric:tabular-nums;flex-shrink:0;white-space:nowrap;line-height:1.4;">Bs ' + Number(op.precio).toFixed(2) + '</span>';

    btn.innerHTML = numTag
      + '<span style="flex:1;font-size:15px;font-weight:700;line-height:1.25;text-align:left;">'
      + op.nombre.replace(/&/g, '&amp;').replace(/</g, '&lt;') + unidadesTag
      + (btn.disabled ? '<span style="display:block;font-size:12px;">No alcanza el stock</span>' : '')
      + '</span>'
      + priceTag;
    btn.addEventListener('mousedown', function(e) {
      e.preventDefault();
      _confirmarModalPres(idx);
    });
    lista.appendChild(btn);
  });
}

function _confirmarModalPres(idx) {
  var op = _mpOps[idx];
  if (!op || op.max < 1) return;
  _mpIdx      = idx;
  _mpStep     = 2;
  _mpTyping   = false;
  document.getElementById('modal_pres_step1').classList.add('chebs-hidden');
  document.getElementById('modal_pres_step2').classList.remove('chebs-hidden');
  document.getElementById('modal_pres_subtitulo').textContent =
    op.id ? op.nombre + ' de ' + op.unidades + ' unidades' : 'Por unidad';
  document.getElementById('mp_cant_pregunta').textContent =
    op.id ? '¿Cuántos paquetes o cajetillas?' : '¿Cuántas unidades?';
  _ponerCantidad(_mpCantidad);
  setTimeout(function() { document.getElementById('mp_cant_inc').focus(); }, 30);
}

// Deja la cantidad entre 1 y lo que alcanza el stock, y muestra cuánto se cobra
function _ponerCantidad(n) {
  var op = _mpOps[_mpIdx];
  _mpCantidad = Math.max(1, Math.min(n, op.max));
  document.getElementById('mp_cant_display').textContent = String(_mpCantidad);

  var total = _mpCantidad * op.precio, nota = '';
  if (op.id) {
    nota = (_mpCantidad * op.unidades) + ' unidades en total';
  } else {
    // Si las unidades completan una cajetilla, se cobra al precio de cajetilla
    var r = window.desglosarUnidades({ nombre: '', precio_unidad: op.precio, presentaciones: _mpIT.presentaciones.slice() }, _mpCantidad);
    if (r.items) {
      total = r.items.reduce(function(s, x) { return s + x.cantidad * x.precio; }, 0);
      if (r.items.some(function(x) { return x.tipo === 'paquete'; })) {
        nota = 'Se cobra como ' + r.items.map(function(x) {
          return x.cantidad + ' ' + (x.tipo === 'paquete' ? x.nombre.replace(/^ - /, '') : 'por unidad');
        }).join(' + ');
      }
    }
  }
  if (n > op.max) nota = 'Solo alcanza para ' + op.max;
  document.getElementById('mp_total').textContent = 'Bs ' + total.toFixed(2);
  document.getElementById('mp_nota').textContent  = nota;
}

function _confirmarStep2() {
  var op = _mpOps[_mpIdx];
  document.getElementById('cantidad').value = _mpCantidad;
  cerrarModal('modalPresentacion');
  _mpStep   = 1;
  _mpTyping = false;
  _mpIT     = null;
  _mpOps    = [];
  agregarDesdeFormulario(op.id);
}

function _volverStep1() {
  _mpStep   = 1;
  _mpTyping = false;
  document.getElementById('modal_pres_step1').classList.remove('chebs-hidden');
  document.getElementById('modal_pres_step2').classList.add('chebs-hidden');
  var sub = document.getElementById('modal_pres_subtitulo');
  if (sub) sub.textContent = 'Selecciona cómo vender este producto';
  _renderModalPres();
  setTimeout(function() {
    var btns = document.querySelectorAll('#modal_pres_lista button');
    if (btns[_mpIdx]) btns[_mpIdx].focus();
  }, 30);
}

function cerrarModalPresentacion() {
  cerrarModal('modalPresentacion');
  _mpIT       = null;
  _mpOps      = [];
  _mpStep     = 1;
  _mpCantidad = 1;
  _mpTyping   = false;
  // Resetear step1/step2 al estado inicial
  var s1 = document.getElementById('modal_pres_step1');
  var s2 = document.getElementById('modal_pres_step2');
  if (s1) s1.classList.remove('chebs-hidden');
  if (s2) s2.classList.add('chebs-hidden');
  var sub = document.getElementById('modal_pres_subtitulo');
  if (sub) sub.textContent = 'Selecciona cómo vender este producto';
  inputProducto.value = '';
  hiddenId.value = '';
  var cantEl = document.getElementById('cantidad');
  if (cantEl) cantEl.value = 1;
  if (stockInfo) stockInfo.textContent = '';
  inputProducto.focus();
}

// Teclado del modal — dispara antes que venta.js (el inline script se carga primero)
document.addEventListener('keydown', function(e) {
  var modal = document.getElementById('modalPresentacion');
  if (!modal || modal.classList.contains('chebs-hidden')) return;

  // Si se escanea otro producto con el modal abierto, su código no debe
  // entrar como cantidad: 6 números seguidos en menos de medio segundo.
  if (/^\d$/.test(e.key)) _mpDigitos.push(Date.now());
  if (e.key === 'Enter') {
    var ult = _mpDigitos.slice(-6);
    _mpDigitos = [];
    if (ult.length === 6 && Date.now() - ult[0] < 500) {
      e.preventDefault(); e.stopImmediatePropagation();
      _mpCantidad = 1;
      _volverStep1();
      document.getElementById('modal_pres_subtitulo').textContent = 'Termina este producto antes de escanear otro';
      return;
    }
  }

  // ---- STEP 2: selector de cantidad ----
  if (_mpStep === 2) {
    if (e.key === 'Escape') {
      e.preventDefault(); e.stopImmediatePropagation();
      _mpCantidad = 1;
      _volverStep1();
      return;
    }
    if (e.key === 'Enter') {
      e.preventDefault(); e.stopImmediatePropagation();
      _confirmarStep2();
      return;
    }
    if (e.key === 'Backspace') {
      e.preventDefault(); e.stopImmediatePropagation();
      if (_mpTyping) {
        var s = String(_mpCantidad);
        if (s.length <= 1) _mpTyping = false;
        _ponerCantidad(s.length > 1 ? parseInt(s.slice(0, -1), 10) : 1);
      } else {
        _ponerCantidad(1);
      }
      return;
    }
    if (e.key === 'ArrowUp') {
      e.preventDefault(); e.stopImmediatePropagation();
      _mpTyping = false;
      _ponerCantidad(_mpCantidad + 1);
      return;
    }
    if (e.key === 'ArrowDown') {
      e.preventDefault(); e.stopImmediatePropagation();
      _mpTyping = false;
      _ponerCantidad(_mpCantidad - 1);
      return;
    }
    var d = parseInt(e.key, 10);
    if (!isNaN(d)) {
      e.preventDefault(); e.stopImmediatePropagation();
      if (!_mpTyping) {
        if (d !== 0) _mpTyping = true;
        _ponerCantidad(d);
      } else {
        _ponerCantidad(parseInt(String(_mpCantidad) + String(d), 10));
      }
      return;
    }
    return;
  }

  // ---- STEP 1: selección de presentación ----
  if (e.key === 'Escape') {
    e.preventDefault();
    e.stopImmediatePropagation();
    cerrarModalPresentacion();
    return;
  }
  if (e.key === 'ArrowDown') {
    e.preventDefault();
    e.stopImmediatePropagation();
    for (var s = _mpIdx + 1; s < _mpOps.length; s++) if (_mpOps[s].max > 0) { _mpIdx = s; break; }
    _renderModalPres();
    var btns = document.querySelectorAll('#modal_pres_lista button');
    if (btns[_mpIdx]) btns[_mpIdx].focus();
    return;
  }
  if (e.key === 'ArrowUp') {
    e.preventDefault();
    e.stopImmediatePropagation();
    for (var a = _mpIdx - 1; a >= 0; a--) if (_mpOps[a].max > 0) { _mpIdx = a; break; }
    _renderModalPres();
    var btns = document.querySelectorAll('#modal_pres_lista button');
    if (btns[_mpIdx]) btns[_mpIdx].focus();
    return;
  }
  if (e.key === 'Enter') {
    e.preventDefault();
    e.stopImmediatePropagation();
    _confirmarModalPres(_mpIdx);
    return;
  }
  var n = parseInt(e.key, 10);
  if (!isNaN(n) && n >= 1 && n <= _mpOps.length) {
    e.preventDefault();
    e.stopImmediatePropagation();
    _confirmarModalPres(n - 1);
  }
});

// Botones del step 2
document.getElementById('mp_cant_dec').addEventListener('mousedown', function(e) {
  e.preventDefault();
  _mpTyping = false;
  _ponerCantidad(_mpCantidad - 1);
});
document.getElementById('mp_cant_inc').addEventListener('mousedown', function(e) {
  e.preventDefault();
  _mpTyping = false;
  _ponerCantidad(_mpCantidad + 1);
});
document.getElementById('mp_volver').addEventListener('click', function() { _mpCantidad = 1; _volverStep1(); });
document.getElementById('mp_cant_ok').addEventListener('mousedown', function(e) {
  e.preventDefault();
  _confirmarStep2();
});

inputProducto.addEventListener('keydown', (e) => {
  // Escape: siempre cierra el dropdown
  if (e.key === 'Escape') {
    cerrarAuto();
    return;
  }

  // Enter con un código de barras (6-50 dígitos): va antes que la lista, por si el lector
  // es lento y la lista ya se abrió. Si se bajó con las flechas, manda lo elegido.
  if (e.key === 'Enter' && (autoBox.classList.contains('hidden') || autoIndex <= 0)) {
    const val = inputProducto.value.trim();
    if (/^\d{6,50}$/.test(val)) {
      e.preventDefault();
      e.stopPropagation();
      buscarPorBarcode(val);
      return;
    }
  }

  // Dropdown abierto: navegacion normal
  if (!autoBox.classList.contains('hidden')) {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      autoIndex = Math.min(autoIndex + 1, autoItems.length - 1);
      renderAuto();
      return;
    }
    if (e.key === 'ArrowUp') {
      e.preventDefault();
      autoIndex = Math.max(autoIndex - 1, 0);
      renderAuto();
      return;
    }
    if (e.key === 'Enter' && autoIndex >= 0 && autoItems[autoIndex]) {
      e.preventDefault();
      // Con presentaciones se abre el modal; que este Enter no agregue ya el producto
      if (autoItems[autoIndex].presentaciones.length > 0) e.stopPropagation();
      seleccionarItem(autoIndex);
    }
  }
});

document.addEventListener('click', (e) => {
  if (!autoBox.contains(e.target) && e.target !== inputProducto) {
    cerrarAuto();
  }
});

/* =========================
   ✅ MINIMIZAR TURNO/CAJA
   ========================= */
(function(){
  const btn  = document.getElementById('btn_toggle_turno');
  const cont = document.getElementById('turno_contenido');
  if(!btn || !cont) return;

  const KEY = "chebs_turno_min";

  function pintar(minimizado){
    if(minimizado){
      cont.classList.add('hidden');
      btn.textContent = 'Mostrar';
      btn.setAttribute('aria-expanded', 'false');
    } else {
      cont.classList.remove('hidden');
      btn.textContent = 'Minimizar';
      btn.setAttribute('aria-expanded', 'true');
    }
  }

  const guardado = localStorage.getItem(KEY);
  const minimizadoInicial = (guardado === null) ? true : (guardado === "1");
  // Si hay un aviso (turno, retiro, resumen de cierre) se abre para que se vea.
  // Luego se limpia la URL para que no reaparezca al recargar.
  const params = new URLSearchParams(location.search);
  const hayAviso = ['turno_ok','turno_cerrado','turno_err','ret_ok','ret_err','corregir_ok'].some(k => params.has(k));
  pintar(hayAviso ? false : minimizadoInicial);
  if (hayAviso) history.replaceState(null, '', location.pathname);

  btn.addEventListener('click', () => {
    const estaMin = cont.classList.contains('hidden');
    const nuevoMin = !estaMin;
    pintar(nuevoMin);
    localStorage.setItem(KEY, nuevoMin ? "1" : "0");
  });
})();
</script>

<script src="../../public/js/venta.js?v=<?= filemtime(__DIR__ . '/../../public/js/venta.js') ?>"></script>
<?php include __DIR__ . "/../layout/footer.php"; ?>