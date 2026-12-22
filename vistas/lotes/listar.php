<?php
require_once __DIR__ . "/../../config/auth.php";
require_role(['admin']);

require_once "../../config/conexion.php";
require_once "../../modelos/lote_modelo.php";
include "../layout/header.php";

// ✅ Filtros, orden y paginación (los resuelve la base de datos)
$q      = trim((string)($_GET['q'] ?? ''));
$estado = (($_GET['estado'] ?? '') === 'inactivos') ? 'inactivos' : 'activos';
$orden  = (($_GET['orden'] ?? '') === 'venc') ? 'venc' : 'nombre';
$dir    = (($_GET['dir'] ?? '') === 'desc') ? 'desc' : 'asc';
$verActivos = ($estado === 'activos') ? 1 : 0;

$limite       = 50;
$total        = contarLotesLista($conexion, $q, $verActivos);
$totalPaginas = max(1, (int)ceil($total / $limite));
$pagina       = min(max(1, (int)($_GET['pagina'] ?? 1)), $totalPaginas);
$offset       = ($pagina - 1) * $limite;
$lotes        = obtenerLotesLista($conexion, $q, $verActivos, $orden, $dir, $limite, $offset);

$nombreTotal = $verActivos ? 'lotes activos' : 'lotes desactivados';
$qBase = array_filter(['q' => $q, 'estado' => $estado, 'orden' => $orden, 'dir' => $dir], 'strlen');

// Enlace del encabezado: si ya ordena por esa columna, invierte el sentido
function enlaceOrden($campo, $orden, $dir, $qBase) {
  $nuevo = ($campo === $orden && $dir === 'asc') ? 'desc' : 'asc';
  return '?' . htmlspecialchars(http_build_query(['orden' => $campo, 'dir' => $nuevo] + $qBase));
}
?>

<div class="max-w-7xl mx-auto px-4 py-8">

  <!-- Header -->
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
    <div>
      <h1 class="text-3xl font-black text-chebs-black">Lotes</h1>
      <p class="text-sm text-gray-600">Control de vencimientos, cantidades y estado activo.</p>
    </div>

    <a href="registrar_lote.php"
       class="inline-flex items-center justify-center px-6 py-3 rounded-2xl bg-chebs-green text-white font-black
              hover:bg-chebs-greenDark transition shadow-soft">
      ➕ Nuevo lote
    </a>
  </div>

  <!-- Buscador + Filtro Activo/Inactivo -->
  <form id="form_filtros" method="GET" class="bg-pink-50 border-2 border-pink-50 rounded-3xl shadow-soft p-4 mb-6">
    <input type="hidden" name="estado" value="<?= $estado ?>">
    <div class="flex flex-col lg:flex-row gap-3 lg:items-center lg:justify-between">

      <!-- Buscador -->
      <input id="buscador"
             type="text"
             name="q"
             value="<?= htmlspecialchars($q) ?>"
             autocomplete="off"
             placeholder="Buscar por nombre de producto..."
             class="w-full lg:flex-1 px-4 py-3 rounded-2xl 
                    bg-pink-50 border-2 border-pink-300 
                    outline-none focus:ring-4 focus:ring-pink-200 
                    focus:border-pink-500">

      <!-- Botones filtro -->
      <div class="flex gap-2">
        <button type="button" id="btn_activos" onclick="this.form.estado.value='activos'; this.form.submit()"
           class="px-5 py-3 rounded-2xl font-black bg-green-600 text-white <?= $verActivos ? '' : 'opacity-60' ?> shadow-soft hover:bg-green-700 transition">
          Ver lotes activos
        </button>

        <button type="button" id="btn_inactivos" onclick="this.form.estado.value='inactivos'; this.form.submit()"
           class="px-5 py-3 rounded-2xl font-black bg-red-600 text-white <?= $verActivos ? 'opacity-60' : '' ?> shadow-soft hover:bg-red-700 transition">
          Ver lotes desactivados
        </button>
      </div>

    </div>
  </form>

  <!-- Tabla -->
  <div id="lista_resultados" class="bg-white border border-green-100 rounded-3xl shadow-soft overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-green-50">
          <tr class="text-left text-gray-800">
            <!-- ✅ CLICK PARA ORDENAR -->
            <th class="px-4 py-3 font-black text-green-700 whitespace-nowrap">
              <a href="<?= enlaceOrden('nombre', $orden, $dir, $qBase) ?>">Producto <?= $orden === 'nombre' ? ($dir === 'asc' ? 'A→Z' : 'Z→A') : '⬍' ?></a>
            </th>

            <th class="px-4 py-3 font-black text-green-700 whitespace-nowrap">
              <a href="<?= enlaceOrden('venc', $orden, $dir, $qBase) ?>">Vencimiento <?= $orden === 'venc' ? ($dir === 'asc' ? '↑' : '↓') : '⬍' ?></a>
            </th>

            <th class="px-4 py-3 font-black text-green-700">Cantidad</th>
            <th class="px-4 py-3 font-black text-green-700">Estado</th>
            <th class="px-4 py-3 font-black text-right text-green-700">Acciones</th>
          </tr>
        </thead>

        <tbody id="tabla_body" class="divide-y divide-green-100">
        <?php if (!$lotes): ?>
          <tr>
            <td colspan="5" class="px-4 py-6 text-center text-gray-500">No se encontraron lotes.</td>
          </tr>
        <?php endif; ?>
        <?php foreach ($lotes as $l) {
          $fechaV = $l['fecha_vencimiento'] ?? '';
          $vencido = false;

          if (!empty($fechaV) && $fechaV !== '0000-00-00') {
            $vencido = (strtotime($fechaV) < strtotime(date('Y-m-d')));
          }

          $activo = !empty($l['activo']) ? 1 : 0;
        ?>
          <tr class="border-t border-green-100 hover:bg-green-50 transition <?= $vencido ? 'bg-red-50' : '' ?>">

            <!-- Producto -->
            <td class="px-4 py-3">
              <div class="font-semibold text-chebs-black">
                <?= htmlspecialchars($l['nombre']) ?>
              </div>
              <div class="text-xs text-gray-500">Lote #<?= (int)$l['id'] ?></div>
            </td>

            <!-- Vencimiento -->
            <td class="px-4 py-3">
              <?php if (!$fechaV || $fechaV === '0000-00-00'): ?>
                <span class="text-xs font-bold text-gray-600 bg-gray-100 border border-gray-200 px-3 py-1 rounded-full">
                  Sin fecha
                </span>
              <?php else: ?>
                <div class="flex items-center gap-2">
                  <span class="font-semibold"><?= htmlspecialchars($fechaV) ?></span>

                  <?php if ($vencido): ?>
                    <span class="text-xs font-black text-red-800 bg-red-200 border border-red-300 px-3 py-1 rounded-full">
                      Vencido
                    </span>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </td>

            <!-- Cantidad -->
            <td class="px-4 py-3">
              <span class="inline-flex px-3 py-1 rounded-xl text-xs font-black bg-green-50 border border-green-100 text-green-800">
                <?= (int)$l['cantidad_unidades'] ?>
              </span>
            </td>

            <!-- Estado -->
            <td class="px-4 py-3">
              <?php if ($activo): ?>
                <span class="inline-flex px-3 py-1 rounded-xl text-xs font-black bg-green-100 text-green-700 border border-green-200">
                  Activo
                </span>
              <?php else: ?>
                <span class="inline-flex px-3 py-1 rounded-xl text-xs font-black bg-gray-200 text-gray-700 border border-gray-300">
                  Inactivo
                </span>
              <?php endif; ?>
            </td>

            <!-- Acciones -->
            <td class="px-4 py-3">
              <div class="flex flex-wrap gap-2 justify-end">

                <a href="editar.php?id=<?= (int)$l['id'] ?>"
                   class="inline-flex items-center justify-center px-4 py-2 rounded-xl border border-green-100 bg-white
                          hover:bg-green-50 font-bold text-sm transition">
                  ✏️ Editar
                </a>

                <a href="corregir_producto.php?id=<?= (int)$l['id'] ?>"
                   class="inline-flex items-center justify-center px-4 py-2 rounded-xl border border-green-100 bg-white
                          hover:bg-green-50 font-bold text-sm transition">
                  🔁 Corregir
                </a>

                <?php if ($activo): ?>
                  <button type="button"
                          class="inline-flex items-center justify-center px-4 py-2 rounded-xl border border-red-200 bg-red-50
                                 hover:bg-red-100 font-black text-sm text-red-700 transition"
                          onclick="confirmarDesactivar(<?= (int)$l['id'] ?>,'Lote #<?= (int)$l['id'] ?>')">
                    ⛔ Desactivar
                  </button>
                <?php else: ?>
                  <span class="inline-flex items-center justify-center px-4 py-2 rounded-xl border border-gray-200 bg-gray-50
                               font-bold text-sm text-gray-600">
                    —
                  </span>
                <?php endif; ?>

              </div>
            </td>

          </tr>
        <?php } ?>

        </tbody>
      </table>
    </div>

    <?php include "../layout/paginacion.php"; ?>
  </div>

</div>

<!-- ✅ Modal confirm Chebs -->
<div id="modalConfirmacion" class="hidden fixed inset-0 z-[9999]">
  <div class="absolute inset-0 bg-black/40" onclick="cerrarConfirm()"></div>
  <div class="absolute inset-0 flex items-center justify-center p-4">
    <div class="w-full max-w-md rounded-3xl bg-white shadow-soft border border-chebs-line overflow-hidden">
      <div class="px-6 py-5 border-b border-chebs-line">
        <h3 class="text-lg font-black text-chebs-black" id="confirm_titulo">Confirmar</h3>
        <p class="text-sm text-gray-600" id="confirm_texto">¿Estás seguro?</p>
      </div>

      <div class="px-6 py-5 border-t border-chebs-line flex justify-end gap-2">
        <button type="button"
                class="px-5 py-3 rounded-2xl border border-chebs-line font-semibold hover:bg-gray-50"
                onclick="cerrarConfirm()">
          Cancelar
        </button>

        <button type="button" id="confirm_btn"
                onclick="document.getElementById('form_desactivar').submit()"
                class="px-5 py-3 rounded-2xl bg-chebs-green text-white font-black hover:bg-chebs-greenDark transition">
          Sí, continuar
        </button>
      </div>
    </div>
  </div>
</div>

<!-- ✅ Form POST para desactivar lote (CSRF protegido) -->
<form id="form_desactivar" method="POST" action="../../controladores/desactivar_lote.php">
  <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
  <input type="hidden" name="id" id="desactivar_lote_id" value="">
</form>

<script>
// ✅ Confirmar desactivación de lote (POST + CSRF)
function confirmarDesactivar(loteId, nombreLote) {
  document.getElementById('confirm_titulo').textContent = 'Desactivar lote';
  document.getElementById('confirm_texto').textContent = '¿Desactivar ' + (nombreLote || 'este lote') + '? Esta acción se puede reactivar desde el modelo.';
  document.getElementById('desactivar_lote_id').value = loteId;
  document.getElementById('modalConfirmacion').classList.remove('hidden');
}

function cerrarConfirm(){
  document.getElementById('modalConfirmacion').classList.add('hidden');
  document.getElementById('desactivar_lote_id').value = '';
}

// ESC cierra modal
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') cerrarConfirm();
});
</script>

<script src="../../public/js/lista_paginada.js?v=<?= filemtime(__DIR__ . '/../../public/js/lista_paginada.js') ?>"></script>

<?php include "../layout/footer.php"; ?>