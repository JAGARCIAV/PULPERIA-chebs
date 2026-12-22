<?php 
require_once __DIR__ . "/../../config/auth.php";
require_role(['admin']);

require_once "../../config/conexion.php";
require_once "../../modelos/producto_modelo.php";

include "../layout/header.php";

// ✅ base URL para construir src correcto
$base = '/PULPERIA-CHEBS/';

// ✅ Filtros, orden y paginación (los resuelve la base de datos)
$q         = trim((string)($_GET['q'] ?? ''));
$categoria = normalizarCategoria($_GET['categoria'] ?? '', '');
$orden     = (($_GET['orden'] ?? '') === 'id') ? 'id' : 'nombre';
$dir       = (($_GET['dir'] ?? '') === 'desc') ? 'desc' : 'asc';

$limite       = 50;
$total        = contarProductosLista($conexion, $q, $categoria);
$totalPaginas = max(1, (int)ceil($total / $limite));
$pagina       = min(max(1, (int)($_GET['pagina'] ?? 1)), $totalPaginas);
$offset       = ($pagina - 1) * $limite;
$rows         = obtenerProductosLista($conexion, $q, $categoria, $orden, $dir, $limite, $offset);

$nombreTotal = 'productos';
$qBase = array_filter(['q' => $q, 'categoria' => $categoria, 'orden' => $orden, 'dir' => $dir], 'strlen');

// Enlace del encabezado: si ya ordena por esa columna, invierte el sentido
function enlaceOrden($campo, $dirInicial, $orden, $dir, $qBase) {
  $nuevo = ($campo === $orden) ? ($dir === 'asc' ? 'desc' : 'asc') : $dirInicial;
  return '?' . htmlspecialchars(http_build_query(['orden' => $campo, 'dir' => $nuevo] + $qBase));
}
?>

<div class="max-w-7xl mx-auto px-4 py-8">

  <!-- ✅ Mensaje OK -->
  <?php if(isset($_GET['ok']) && ($_GET['ok'] == '1')): ?>
    <div class="p-4 mb-6 rounded-2xl bg-green-100 border border-green-200 text-green-800 font-bold">
      ✅ <?= htmlspecialchars((string)($_GET['msg'] ?? 'Acción realizada')) ?>
    </div>
  <?php endif; ?>

  <?php if(isset($_GET['warn']) && ($_GET['warn'] == '1')): ?>
    <div class="p-4 mb-6 rounded-2xl bg-yellow-100 border border-yellow-300 text-yellow-900 font-bold">
      ⚠️ <?= htmlspecialchars((string)($_GET['msg'] ?? 'Advertencia')) ?>
    </div>
  <?php endif; ?>

  <!-- Header -->
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
    <div>
      <h1 class="text-3xl font-black text-chebs-black">Productos</h1>
      <p class="text-sm text-gray-600">
        Gestiona precios y revisa stock actual.
        <span class="ml-2 inline-flex px-3 py-1 rounded-xl text-xs font-black bg-yellow-100 text-yellow-800 border border-yellow-200">
          Tip: los nombres duplicados salen en amarillo
        </span>
      </p>
    </div>

    <a href="crear.php"
       class="inline-flex items-center justify-center px-6 py-3 rounded-2xl bg-chebs-green text-white font-black
              hover:bg-chebs-greenDark transition shadow-soft">
      ➕ Nuevo producto
    </a>
  </div>

  <!-- Buscador -->
  <form id="form_filtros" method="GET" class="bg-pink-50 border-2 border-pink-50 
       rounded-3xl shadow-soft p-4 mb-6 flex flex-col md:flex-row gap-3">
    <input id="buscador"
           type="text"
           name="q"
           value="<?= htmlspecialchars($q) ?>"
           autocomplete="off"
           placeholder="Buscar producto por nombre..."
           class="w-full px-4 py-3 rounded-2xl 
       bg-pink-50 border-2 border-pink-300 
       outline-none focus:ring-4 focus:ring-pink-200 
       focus:border-pink-500">

    <select id="filtro_categoria"
            name="categoria"
            aria-label="Filtrar por categoría"
            class="px-4 py-3 rounded-2xl bg-white border-2 border-pink-300 font-bold
                   outline-none focus:ring-4 focus:ring-pink-200 focus:border-pink-500">
      <option value="">Todas las categorías</option>
      <?php foreach (categoriasProducto() as $clave => $texto): ?>
        <option value="<?= htmlspecialchars($clave) ?>" <?= $categoria === $clave ? 'selected' : '' ?>><?= htmlspecialchars($texto) ?></option>
      <?php endforeach; ?>
    </select>
  </form>

<!-- Tabla -->
<div id="lista_resultados" class="bg-white border border-teal-100 rounded-3xl shadow-soft overflow-hidden">
  <div class="overflow-x-auto">
    <table class="w-full text-sm">
      
      <thead class="bg-teal-50">
        <tr class="text-left text-gray-800">
          
          <!-- 🔽 ORDENAR POR ID -->
          <th class="px-4 py-3 font-black text-teal-700 whitespace-nowrap">
            <a href="<?= enlaceOrden('id', 'desc', $orden, $dir, $qBase) ?>">ID <?= $orden === 'id' ? ($dir === 'asc' ? '↑' : '↓') : '⬍' ?></a>
          </th>

          <th class="px-4 py-3 font-black text-teal-700">
            Imagen
          </th>

          <!-- 🔽 ORDENAR POR NOMBRE -->
          <th class="px-4 py-3 font-black text-teal-700 whitespace-nowrap">
            <a href="<?= enlaceOrden('nombre', 'asc', $orden, $dir, $qBase) ?>">Nombre <?= $orden === 'nombre' ? ($dir === 'asc' ? 'A→Z' : 'Z→A') : '⬍' ?></a>
          </th>

          <th class="px-4 py-3 font-black text-teal-700">Precio Unidad</th>
          <th class="px-4 py-3 font-black text-teal-700">Precio Paquete</th>
          <th class="px-4 py-3 font-black text-teal-700">Stock</th>
          <th class="px-4 py-3 font-black text-right text-teal-700">Acciones</th>
        </tr>
      </thead>

      <tbody id="tabla_body">
      <?php if (!$rows): ?>
        <tr>
          <td colspan="7" class="px-4 py-6 text-center text-gray-500">No se encontraron productos.</td>
        </tr>
      <?php endif; ?>
      <?php foreach($rows as $p) {

$stock = (int)($p['stock_total'] ?? 0);
        $img_db = trim((string)($p['imagen'] ?? ''));
        $img_url = '';
        if ($img_db !== '') {
          $img_url = ($img_db[0] === '/')
            ? $img_db
            : $base . ltrim($img_db, './');
        }

        $esDuplicado = ((int)$p['veces_nombre'] >= 2);

        // ✅ Si es duplicado: resaltar fila con amarillo suave
        $trClass = $esDuplicado
          ? "border-t border-yellow-200 bg-yellow-50 hover:bg-yellow-100 transition"
          : "border-t border-teal-100 hover:bg-teal-50 transition";
      ?>
        <tr class="<?= $trClass ?>">
          <td class="px-4 py-3"><?= (int)$p['id'] ?></td>

          <!-- Imagen -->
          <td class="px-4 py-3">
            <div class="w-14 h-14 rounded-2xl border border-teal-100 bg-white overflow-hidden flex items-center justify-center">
              <?php if($img_url !== ''){ ?>
                <img src="<?= htmlspecialchars($img_url) ?>"
                     alt=""
                     loading="lazy"
                     class="w-full h-full object-cover">
              <?php } else { ?>
                <span class="text-2xl">🧃</span>
              <?php } ?>
            </div>
          </td>

          <td class="px-4 py-3 font-semibold">
            <div class="flex items-center gap-2">
              <span><?= htmlspecialchars($p['nombre']) ?></span>

              <?php if($esDuplicado): ?>
                <span class="inline-flex px-3 py-1 rounded-xl text-xs font-black bg-yellow-200 text-yellow-900 border border-yellow-300">
                  Duplicado
                </span>
              <?php endif; ?>
            </div>
            <div class="text-xs text-gray-500">
              <?= htmlspecialchars(categoriasProducto()[$p['categoria']] ?? $p['categoria']) ?><?= (int)$p['vence'] === 0 ? ' · No vence' : '' ?>
            </div>
          </td>

          <td class="px-4 py-3">
            Bs <?= number_format((float)$p['precio_unidad'], 2) ?>
          </td>

          <td class="px-4 py-3">
            Bs <?= number_format((float)$p['precio_paquete'], 2) ?>
          </td>

          <td class="px-4 py-3">
            <?php if ($stock > 0): ?>
              <span class="inline-flex px-3 py-1 rounded-xl text-xs font-bold bg-green-100 text-green-700 border border-green-200">
                <?= (int)$stock ?> en stock
              </span>
            <?php else: ?>
              <span class="inline-flex px-3 py-1 rounded-xl text-xs font-bold bg-red-100 text-red-700 border border-red-200">
                Sin stock
              </span>
            <?php endif; ?>
          </td>

          <td class="px-4 py-3 text-right">
            <div class="inline-flex gap-2">
              <a href="editar.php?id=<?= (int)$p['id'] ?>"
                 class="inline-flex items-center justify-center px-4 py-2 rounded-xl border border-teal-100 bg-white hover:bg-teal-50 font-bold text-sm transition">
                ✏️ Editar
              </a>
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

<script src="../../public/js/lista_paginada.js?v=<?= filemtime(__DIR__ . '/../../public/js/lista_paginada.js') ?>"></script>

<?php include "../layout/footer.php"; ?>