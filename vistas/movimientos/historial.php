<?php 
require_once __DIR__ . "/../../config/auth.php";
require_role(['admin']);

require_once "../../config/conexion.php";
require_once "../../modelos/movimiento_modelo.php";

$producto_id = $_GET['producto_id'] ?? null;
$producto_id = ($producto_id !== null && $producto_id !== '') ? (int)$producto_id : null;

/* ======================================================
   Historial de movimientos (PAGINADO, igual que historial de ventas)
   ====================================================== */
$pagina = max(1, (int)($_GET['pagina'] ?? 1));
$limite = 50;
$offset = ($pagina - 1) * $limite;

$totalMovimientos = contarMovimientos($conexion, $producto_id);
$totalPaginas     = max(1, (int)ceil($totalMovimientos / $limite));
if ($pagina > $totalPaginas) { $pagina = $totalPaginas; $offset = ($pagina - 1) * $limite; }

$movimientos = obtenerMovimientos($conexion, $producto_id, $limite, $offset);

// Al pasar de página, lista_paginada.js pide solo la tabla
if (($_GET['parcial'] ?? '') === '1') {
  include __DIR__ . "/tabla_movimientos.php";
  exit;
}

include "../layout/header.php";

?>

<div class="max-w-7xl mx-auto px-4 py-6">

  <!-- Título y buscador en una sola barra (sin overflow-hidden: cortaría la lista de resultados) -->
  <div class="bg-white border border-chebs-line rounded-3xl shadow-soft px-6 py-4 mb-4 relative">
    <form method="GET" class="flex flex-wrap items-center gap-3" onsubmit="return validarFiltro();">

      <div style="flex:1 1 230px">
        <h1 class="text-2xl font-black text-chebs-black leading-tight">Movimientos</h1>
        <p class="text-xs text-gray-600">Entradas, salidas y ajustes de tus productos.</p>
      </div>

      <!-- Autocomplete producto -->
      <div class="relative z-[9999]" style="flex:2 1 280px">
        <input id="producto_buscar"
               type="text"
               placeholder="Buscar producto… (vacío = todos)"
               aria-label="Filtrar por producto"
               autocomplete="off"
               class="w-full px-4 py-2 rounded-2xl border border-chebs-line bg-white text-sm
                      focus:outline-none focus:ring-2 focus:ring-chebs-green/40
                      hover:border-chebs-green/40 transition">

        <input type="hidden" name="producto_id" id="producto_id_real" value="<?= $producto_id ? (int)$producto_id : '' ?>">

        <div class="hidden">
          <datalist id="lista_productos_mov">
            <?php
              $productos2 = $conexion->query("SELECT id, nombre FROM productos");
              while($p = $productos2->fetch_assoc()) { ?>
              <option value="<?= htmlspecialchars($p['nombre']) ?>" data-id="<?= (int)$p['id'] ?>"></option>
            <?php } ?>
          </datalist>
        </div>

        <!-- Dropdown -->
        <div id="auto_box"
             class="hidden absolute left-0 right-0 mt-2 z-[99999]
                    rounded-2xl border border-chebs-line bg-white shadow-soft overflow-hidden">
          <!-- ✅ FIX: z-[99999] para que no se meta detrás -->

          <div class="px-4 py-2 text-xs text-chebs-black bg-chebs-soft/60 border-b border-chebs-line flex items-center justify-between">
            <span class="font-bold">Resultados</span>
            <span class="hidden sm:inline text-gray-600">↑ ↓ · Enter</span>
          </div>

          <div id="auto_list" class="max-h-64 overflow-auto"></div>

          <div id="auto_empty" class="hidden px-4 py-3 text-sm text-gray-500">
            Sin resultados
          </div>
        </div>

        <div id="prod_error" class="hidden mt-2 text-sm font-semibold text-red-600"></div>
      </div>

      <div class="flex gap-2">
        <button type="submit" class="px-4 py-2 rounded-2xl font-black text-sm transition whitespace-nowrap border border-chebs-green bg-chebs-green text-white hover:bg-chebs-greenDark">Filtrar</button>
        <a href="historial.php" class="px-4 py-2 rounded-2xl font-black text-sm transition whitespace-nowrap border border-chebs-line bg-white hover:bg-chebs-soft text-center">Limpiar</a>
      </div>
    </form>
  </div>

  <?php include __DIR__ . "/tabla_movimientos.php"; ?>

</div>

<style>
  #auto_list::-webkit-scrollbar { width: 10px; }
  #auto_list::-webkit-scrollbar-thumb { background: rgba(78,122,43,.35); border-radius: 10px; }
  #auto_list::-webkit-scrollbar-thumb:hover { background: rgba(78,122,43,.55); }
  #auto_list::-webkit-scrollbar-track { background: transparent; }
</style>

<script>
/* =========================
   ✅ AUTOCOMPLETE FILTRO
   ========================= */

const inputP = document.getElementById('producto_buscar');
const hiddenP = document.getElementById('producto_id_real');

const autoBox  = document.getElementById('auto_box');
const autoList = document.getElementById('auto_list');
const autoEmpty= document.getElementById('auto_empty');

const dataOptions = Array.from(document.querySelectorAll('#lista_productos_mov option'))
  .map(o => ({ label: o.value, id: o.dataset.id }));

let autoIndex = -1;
let autoItems = [];

(function preloadSelected(){
  const selectedId = hiddenP.value;
  if(!selectedId) return;
  const found = dataOptions.find(x => String(x.id) === String(selectedId));
  if(found) inputP.value = found.label;
})();

function abrirAuto(){ autoBox.classList.remove('hidden'); }
function cerrarAuto(){ autoBox.classList.add('hidden'); autoIndex = -1; }

function filtrar(q){
  const t = q.trim().toLowerCase();
  if(t.length === 0){ autoItems = []; return; }

  autoItems = dataOptions
    .filter(x => x.label.toLowerCase().includes(t))
    .slice(0, 12);

  autoIndex = autoItems.length ? 0 : -1;
}

function renderAuto(){
  autoList.innerHTML = '';
  autoEmpty.classList.add('hidden');

  if(autoItems.length === 0){
    autoEmpty.classList.remove('hidden');
    return;
  }

  autoItems.forEach((it, idx) => {
    const div = document.createElement('div');
    div.className =
      "px-4 py-3 text-sm cursor-pointer border-b border-chebs-line last:border-b-0 " +
      (idx === autoIndex ? "bg-chebs-soft/70 font-black" : "hover:bg-chebs-soft/60");

    const q = inputP.value.trim();
    if(q.length > 0){
      const safe = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      const re = new RegExp(safe, 'ig');
      div.innerHTML = it.label.replace(re, (m)=>`<span class="font-black text-chebs-green">${m}</span>`);
    } else {
      div.textContent = it.label;
    }

    div.addEventListener('mousedown', (e) => {
      e.preventDefault();
      seleccionarItem(idx);
    });

    autoList.appendChild(div);
  });
}

function seleccionarItem(idx){
  const it = autoItems[idx];
  if(!it) return;

  inputP.value = it.label;
  hiddenP.value = it.id;
  cerrarAuto();
  setError('');
}

inputP.addEventListener('input', () => {
  hiddenP.value = '';
  setError('');

  filtrar(inputP.value);
  if(inputP.value.trim().length > 0){
    abrirAuto();
    renderAuto();
  } else {
    cerrarAuto();
  }
});

inputP.addEventListener('focus', () => {
  filtrar(inputP.value);
  if(inputP.value.trim().length > 0 && autoItems.length > 0){
    abrirAuto();
    renderAuto();
  }
});

inputP.addEventListener('keydown', (e) => {
  if(autoBox.classList.contains('hidden')) return;

  if(e.key === 'ArrowDown'){
    e.preventDefault();
    autoIndex = Math.min(autoIndex + 1, autoItems.length - 1);
    renderAuto();
    return;
  }
  if(e.key === 'ArrowUp'){
    e.preventDefault();
    autoIndex = Math.max(autoIndex - 1, 0);
    renderAuto();
    return;
  }
  if(e.key === 'Enter'){
    if(autoIndex >= 0 && autoItems[autoIndex]){
      e.preventDefault();
      seleccionarItem(autoIndex);
      return;
    }
  }
  if(e.key === 'Escape'){
    cerrarAuto();
  }
});

document.addEventListener('click', (e) => {
  if(!autoBox.contains(e.target) && e.target !== inputP){
    cerrarAuto();
  }
});

function setError(msg){
  const el = document.getElementById('prod_error');
  if(!msg){
    el.classList.add('hidden');
    el.textContent = '';
    return;
  }
  el.classList.remove('hidden');
  el.textContent = msg;
}

function validarFiltro(){
  if(inputP.value.trim() === ''){
    hiddenP.value = '';
    setError('');
    return true;
  }

  if(!hiddenP.value){
    // Auto-seleccionar primer resultado si hay coincidencia
    filtrar(inputP.value);
    if(autoItems.length > 0){
      seleccionarItem(0);
      return true;
    }
    setError('No se encontró ese producto. Revisa el nombre o deja vacío para ver todos.');
    inputP.focus();
    return false;
  }

  setError('');
  return true;
}
</script>

<script src="../../public/js/lista_paginada.js?v=<?= filemtime(__DIR__ . '/../../public/js/lista_paginada.js') ?>"></script>
<?php include "../layout/footer.php"; ?>