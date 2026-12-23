<?php 
require_once __DIR__ . "/../../config/auth.php";
require_role(['admin']);

require_once "../../config/conexion.php";
require_once "../../modelos/producto_modelo.php";
include "../layout/header.php";

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { ?>

  <div class="max-w-7xl mx-auto px-4 py-6">
    <div class="bg-white border border-red-200 rounded-3xl shadow-soft p-6 text-red-700 font-semibold">
      ❌ ID inválido
    </div>
    <a href="listar.php"
       class="mt-4 inline-flex px-6 py-3 rounded-2xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition">
      ← Volver
    </a>
  </div>
<?php
  include "../layout/footer.php";
  exit;
}

$producto = obtenerProductoPorId($conexion, $id);
if (!$producto) { ?>
  <div class="max-w-7xl mx-auto px-4 py-6">
    <div class="bg-white border border-red-200 rounded-3xl shadow-soft p-6 text-red-700 font-semibold">
      ❌ Producto no encontrado
    </div>
    <a href="listar.php"
       class="mt-4 inline-flex px-6 py-3 rounded-2xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition">
      ← Volver
    </a>
  </div>
<?php
  include "../layout/footer.php";
  exit;
}

$presentaciones = obtenerPresentacionesPorProducto($conexion, $id);

// ✅ URL base del proyecto (para mostrar imagen correcta en el navegador)
$base = '/PULPERIA-CHEBS/';

// ✅ Ruta/URL de la imagen actual (si existe)
$img_db = trim((string)($producto['imagen'] ?? ''));
$img_url = '';
if ($img_db !== '') {
  $img_url = ($img_db[0] === '/')
    ? $img_db
    : $base . ltrim($img_db, './');
}
?>

<!-- ✅ MODAL: PRODUCTO DUPLICADO (pegar aquí) -->
<?php if(($_GET['err'] ?? '') === 'duplicado'): 
  $idExist = (int)($_GET['id_existente'] ?? 0);
  $nomExist = trim((string)($_GET['nombre'] ?? ''));
?>
<div id="modalDuplicado" class="fixed inset-0 bg-black/40 flex items-center justify-center z-50">
  <div class="bg-white rounded-3xl p-8 w-full max-w-md shadow-soft border border-chebs-line animate-fadeIn">

    <div class="flex items-center justify-center w-16 h-16 mx-auto rounded-full bg-red-100 mb-4">
      <span class="text-3xl">⚠️</span>
    </div>

    <h2 class="text-xl font-black text-center text-chebs-black mb-2">
      Producto ya existe
    </h2>

    <p class="text-center text-gray-600 mb-6">
      Ya existe otro producto activo con ese nombre.
      <?php if($nomExist !== ''): ?>
        <br><span class="font-black text-chebs-black"><?= htmlspecialchars($nomExist) ?></span>
      <?php endif; ?>
    </p>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
      <?php if($idExist > 0): ?>
      <a href="editar.php?id=<?= $idExist ?>"
         class="px-4 py-3 rounded-2xl bg-chebs-green text-white font-black hover:bg-chebs-greenDark transition text-center">
        ✏️ Ir al existente
      </a>
      <?php endif; ?>

      <button type="button" onclick="cerrarDuplicado()"
        class="px-4 py-3 rounded-2xl bg-gray-900 text-white font-black hover:bg-black transition">
        Entendido
      </button>
    </div>

  </div>
</div>

<script>
function cerrarDuplicado(){
  const m = document.getElementById('modalDuplicado');
  if(m) m.remove();
}
document.addEventListener('keydown', (e)=>{ if(e.key==='Escape') cerrarDuplicado(); });
</script>

<style>
@keyframes fadeIn {
  from { opacity: 0; transform: scale(0.97); }
  to   { opacity: 1; transform: scale(1); }
}
.animate-fadeIn{ animation: fadeIn .18s ease-out; }
</style>
<?php endif; ?>
<!-- ✅ /MODAL -->


<div class="max-w-7xl mx-auto px-4 py-6">

  <div class="bg-white border border-chebs-line rounded-3xl shadow-soft overflow-hidden">

    <!-- Header -->
    <div class="px-6 py-5 border-b border-chebs-line bg-chebs-soft/30">
      <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-3">
        <div>
          <h1 class="text-2xl md:text-3xl font-black text-chebs-black">Editar producto</h1>
          <p class="text-sm text-gray-600 mt-1">
            Actualiza nombre, precios, costo y estado.
          </p>
        </div>

        <a href="listar.php"
           class="inline-flex items-center justify-center px-5 py-2 rounded-2xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition">
          ← Volver a lista
        </a>
      </div>

      <?php if(isset($_GET['ok'])){ ?>
        <div class="mt-4 rounded-2xl bg-chebs-soft/70 border border-chebs-line px-4 py-3 text-sm font-semibold text-chebs-green">
          ✅ Guardado correctamente.
        </div>
      <?php } ?>

      <?php if ($txtFoto = textoErrorFoto($_GET['foto'] ?? '')){ ?>
        <div class="mt-4 rounded-2xl bg-red-100 border border-red-200 px-4 py-3 text-sm font-semibold text-red-700">⚠ <?= $txtFoto ?></div>
      <?php } ?>

      <!-- ✅ Mensajes de error amigables -->
      <?php if(($_GET['error'] ?? '') === 'costo_mayor'){ ?>
        <div class="mt-4 rounded-2xl bg-red-100 border border-red-200 px-4 py-3 text-sm font-semibold text-red-700">
          ⚠ El costo mayorista no puede ser mayor que el precio de venta.
        </div>
      <?php } elseif(($_GET['error'] ?? '') === 'pres_costo_mayor'){ ?>
        <div class="mt-4 rounded-2xl bg-red-100 border border-red-200 px-4 py-3 text-sm font-semibold text-red-700">
          ⚠ En una presentación, el costo mayorista del pack no puede ser mayor que su precio de venta.
          <?php if(isset($_GET['idx'])){ ?> (Fila #<?= (int)$_GET['idx'] ?>)<?php } ?>
        </div>
      <?php } elseif(($_GET['error'] ?? '') === 'pres_derivado_mayor'){ ?>
        <div class="mt-4 rounded-2xl bg-red-100 border border-red-200 px-4 py-3 text-sm font-semibold text-red-700">
          ⚠ En una presentación, el costo derivado (costo_unidad × unidades) sería mayor que el precio del pack.
          <?php if(isset($_GET['idx'])){ ?> (Fila #<?= (int)$_GET['idx'] ?>)<?php } ?>
        </div>
      <?php } elseif(($_GET['error'] ?? '') === 'sql'){ ?>
        <div class="mt-4 rounded-2xl bg-red-100 border border-red-200 px-4 py-3 text-sm font-semibold text-red-700">
          ⚠ No se pudo guardar. Revisa precios/costos (la base de datos bloqueó la operación).
        </div>
      <?php } elseif(($_GET['error'] ?? '') === 'barcode_duplicado'){ ?>
        <div class="mt-4 rounded-2xl bg-red-100 border border-red-200 px-4 py-3 text-sm font-semibold text-red-700">
          ⚠ Ese codigo de barras ya esta asignado a otro producto.
        </div>
      <?php } elseif(($_GET['error'] ?? '') === 'barcode_largo'){ ?>
        <div class="mt-4 rounded-2xl bg-red-100 border border-red-200 px-4 py-3 text-sm font-semibold text-red-700">
          ⚠ El codigo de barras es demasiado largo (max 50 caracteres).
        </div>
      <?php } elseif(($_GET['error'] ?? '') === 'seguridad'){ ?>
        <div class="mt-4 rounded-2xl bg-red-100 border border-red-200 px-4 py-3 text-sm font-semibold text-red-700">
          ⚠ Token de seguridad invalido. Recarga la pagina e intenta de nuevo.
        </div>
      <?php } elseif(($_GET['error'] ?? '') !== ''){ ?>
        <div class="mt-4 rounded-2xl bg-red-100 border border-red-200 px-4 py-3 text-sm font-semibold text-red-700">
          ⚠ No se guardó. Revisa que el nombre, el precio y los paquetes estén completos.
        </div>
      <?php } ?>
    </div>

    <div class="p-6">

      <!-- ✅ Mensaje de validación JS -->
      <div id="form_error" class="hidden mb-4 p-4 rounded-2xl bg-red-100 border border-red-300 text-red-800 font-bold"></div>

      <!-- ✅ Form en 2 columnas -->
      <form id="form_producto"
            action="../../controladores/producto_actualizar.php"
            method="POST"
            enctype="multipart/form-data"
            class="grid grid-cols-1 lg:grid-cols-2 gap-6"
            onsubmit="return validarPrecioCosto() && confirmarSinVencimiento();">

        <input type="hidden" name="id" value="<?= (int)$producto['id'] ?>">
        <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">

        <!-- =========================
             COLUMNA IZQUIERDA
             ========================= -->
        <div class="space-y-4">

          <div>
            <label class="block text-sm font-bold mb-2 text-chebs-black">Nombre</label>
            <input type="text"
                   name="nombre"
                   value="<?= htmlspecialchars($producto['nombre']) ?>"
                   required
                   class="w-full px-4 py-3 rounded-2xl bg-pink-50 border-2 border-pink-300
                          outline-none focus:ring-4 focus:ring-pink-200 focus:border-pink-500">
          </div>

          <div>
            <label class="block text-sm font-bold mb-2 text-chebs-black">
              Codigo de barras
              <span class="text-gray-500 font-semibold">(opcional)</span>
            </label>
            <input type="text" name="barcode" id="input_barcode"
              maxlength="50"
              autocomplete="off"
              value="<?= htmlspecialchars($producto['barcode'] ?? '') ?>"
              class="w-full px-4 py-3 rounded-2xl bg-white border-2 border-chebs-line
                     outline-none focus:ring-4 focus:ring-chebs-soft focus:border-chebs-green font-mono"
              placeholder="Escanea o escribe el codigo">
            <div id="barcode_nota"></div>
            <?php if(!empty($producto['barcode'])): ?>
              <div class="text-xs text-chebs-green font-semibold mt-1">
                Codigo actual: <?= htmlspecialchars($producto['barcode']) ?>
              </div>
            <?php else: ?>
              <div class="text-xs text-gray-500 mt-1">
                Sin codigo asignado. Puedes escanearlo con el lector apuntando aqui.
              </div>
            <?php endif; ?>
          </div>

          <!-- Categoría y vencimiento -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label for="categoria" class="block text-sm font-bold mb-2 text-chebs-black">Categoría</label>
              <select id="categoria" name="categoria"
                      class="w-full px-4 py-3 rounded-2xl bg-pink-50 border-2 border-pink-300
                             outline-none focus:ring-4 focus:ring-pink-200 focus:border-pink-500">
                <?php foreach (categoriasProducto() as $clave => $texto): ?>
                  <option value="<?= htmlspecialchars($clave) ?>" <?= $producto['categoria'] === $clave ? 'selected' : '' ?>><?= htmlspecialchars($texto) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div>
              <label for="vence" class="block text-sm font-bold mb-2 text-chebs-black">Fecha de vencimiento</label>
              <select id="vence" name="vence"
                      class="w-full px-4 py-3 rounded-2xl bg-pink-50 border-2 border-pink-300
                             outline-none focus:ring-4 focus:ring-pink-200 focus:border-pink-500">
                <option value="1" <?= (int)$producto['vence'] === 1 ? 'selected' : '' ?>>Sí vence</option>
                <option value="0" <?= (int)$producto['vence'] === 0 ? 'selected' : '' ?>>No vence</option>
              </select>
              <div class="text-xs text-gray-500 mt-1">
                Si no vence, no se pedirá fecha al registrar sus lotes.
              </div>
            </div>
          </div>

          <!-- ✅ PRECIOS -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

            <div>
              <label class="block text-sm font-bold mb-2 text-chebs-black">Precio unidad (venta)</label>
              <input id="precio_unidad"
                     type="number"
                     step="0.01"
                     name="precio_unidad"
                     value="<?= htmlspecialchars($producto['precio_unidad']) ?>"
                     required
                     class="w-full px-4 py-3 rounded-2xl bg-pink-50 border-2 border-pink-300
                            outline-none focus:ring-4 focus:ring-pink-200 focus:border-pink-500">
            </div>

            <div>
              <label class="block text-sm font-bold mb-2 text-chebs-black">
                Precio mayorista (costo) unidad <span class="text-gray-500 font-semibold">(opcional)</span>
              </label>
              <input id="costo_unidad"
                     type="number"
                     step="0.01"
                     min="0"
                     name="costo_unidad"
                     value="<?= htmlspecialchars($producto['costo_unidad'] ?? '') ?>"
                     class="w-full px-4 py-3 rounded-2xl bg-white border-2 border-chebs-line
                            outline-none focus:ring-4 focus:ring-chebs-soft focus:border-chebs-green"
                     placeholder="Ej: 8.30">
              <p class="mt-2 text-xs text-gray-500">
                Se usa para calcular ganancia en reportes.
              </p>
            </div>

          </div>

          <!-- ✅ Calculadora -->
          <div class="rounded-2xl border border-chebs-line p-4 bg-chebs-soft/40">
            <div class="font-black text-chebs-black mb-1">Calculadora de costo por unidad</div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
              <div>
                <label class="block text-xs font-bold mb-1">Total unidades</label>
                <input id="calc_unidades" type="number" min="1" step="1"
                  class="w-full px-3 py-2 rounded-xl bg-pink-50 border-2 border-pink-300
                         outline-none focus:ring-4 focus:ring-pink-200 focus:border-pink-500"
                  placeholder="Ej: 18">
              </div>

              <div>
                <label class="block text-xs font-bold mb-1">Total pagado (Bs)</label>
                <input id="calc_total" type="number" min="0" step="0.01"
                  class="w-full px-3 py-2 rounded-xl bg-green-50 border-2 border-green-300
                         outline-none focus:ring-4 focus:ring-green-200 focus:border-green-500"
                  placeholder="Ej: 54.00">
              </div>

              <div>
                <label class="block text-xs font-bold mb-1">Costo por unidad (resultado)</label>
                <input id="calc_result" type="text" readonly
                  class="w-full rounded-xl bg-white border border-chebs-line px-3 py-2 font-black text-chebs-black"
                  placeholder="—">
              </div>
            </div>

            <div class="mt-3 flex flex-col sm:flex-row gap-2">
              <button type="button" id="btn_aplicar_costo"
                class="px-4 py-2 rounded-xl bg-chebs-green text-white font-black hover:bg-chebs-greenDark transition">
                Aplicar al precio
              </button>

              <button type="button" id="btn_limpiar_calc"
                class="px-4 py-2 rounded-xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition">
                Limpiar
              </button>
            </div>
          </div>

          <!-- ✅ Estado -->
          <div>
            <label class="block text-sm font-bold mb-2 text-chebs-black">Estado</label>
            <select name="activo"
                    class="w-full px-4 py-3 rounded-2xl bg-pink-50 border-2 border-pink-300
                           outline-none focus:ring-4 focus:ring-pink-200 focus:border-pink-500">
              <option value="1" <?= !empty($producto['activo']) ? 'selected' : '' ?>>Activo</option>
              <option value="0" <?= empty($producto['activo']) ? 'selected' : '' ?>>Desactivado</option>
            </select>

            <div class="mt-3 rounded-2xl border border-chebs-line bg-chebs-soft/60 px-4 py-3 text-sm text-gray-700">
              <span class="font-bold">Tip:</span> Si desactivas un producto, no debería aparecer para vender.
            </div>
          </div>

          <!-- Botones móviles -->
          <div class="flex flex-col sm:flex-row gap-3 pt-2 lg:hidden">
            <button type="submit"
                    class="flex-1 px-6 py-3 rounded-2xl bg-chebs-green text-white font-black hover:bg-chebs-greenDark transition shadow-soft">
              💾 Guardar cambios
            </button>

            <a href="listar.php"
               class="flex-1 px-6 py-3 rounded-2xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition text-center">
              ← Volver
            </a>
          </div>

        </div>

        <!-- =========================
             COLUMNA DERECHA (sticky)
             ========================= -->
        <div class="space-y-4 lg:sticky lg:top-6 self-start">

          <!-- ✅ IMAGEN DEL PRODUCTO (solo UI) -->
          <div class="rounded-2xl border-2 border-chebs-green/30 p-4 bg-chebs-green/10">
            <div class="flex items-start justify-between gap-3">
              <div>
                <div class="font-black text-chebs-green">Imagen del producto</div>
                <div class="text-xs text-chebs-green/80">
                  Puedes subir una nueva imagen. Si no subes nada, se mantiene la actual.
                </div>
              </div>

              <span class="text-[11px] font-black text-chebs-green bg-white/70 border border-chebs-green/30 px-2 py-1 rounded-xl">
                opcional
              </span>
            </div>


            <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
              <div>
                <label class="block text-xs font-bold mb-2">Archivo</label>
                <input id="imagen_producto"
                       type="file"
                       name="imagen"
                       accept="image/*"
                       class="w-full rounded-2xl bg-white border-2 border-chebs-line px-4 py-3
                              outline-none focus:ring-4 focus:ring-chebs-soft focus:border-chebs-green">

                <div class="mt-2 flex gap-2">
                  <button type="button" id="btn_quitar_img"
                    class="px-4 py-2 rounded-xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition">
                    Quitar
                  </button>

                  <div class="text-xs text-gray-600 self-center" id="img_hint">
                    <?php if($img_db !== ''){ ?>
                      Imagen actual: <?= htmlspecialchars(basename($img_db)) ?>
                    <?php } else { ?>
                      Sin imagen
                    <?php } ?>
                  </div>
                </div>
              </div>

              <div>
                <label class="block text-xs font-bold mb-2">Vista previa</label>
                <div class="rounded-2xl border border-chebs-line bg-chebs-soft/40 p-3">
                  <div class="w-full aspect-square rounded-2xl bg-white border border-chebs-line overflow-hidden flex items-center justify-center">
                    <img id="img_preview"
                         src="<?= htmlspecialchars($img_url) ?>"
                         alt=""
                         class="<?= ($img_url !== '' ? '' : 'hidden') ?> w-full h-full object-cover">
                    <div id="img_placeholder" class="<?= ($img_url === '' ? '' : 'hidden') ?> text-center px-4">
                      <div class="text-4xl">🧃</div>
                      <div class="text-xs text-gray-500 font-bold mt-2">Aún sin imagen</div>
                    </div>
                  </div>

                  <?php if($img_url !== ''){ ?>
                    <a href="<?= htmlspecialchars($img_url) ?>" target="_blank"
                       class="mt-3 inline-flex items-center justify-center w-full px-4 py-2 rounded-xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition">
                      Ver imagen actual
                    </a>
                  <?php } ?>
                </div>
              </div>
            </div>
          </div>

          <!-- ✅ Presentaciones -->
          <div class="rounded-2xl border border-chebs-line p-4 bg-white">
            <div class="flex items-center justify-between gap-3 mb-3">
              <div>
                <div class="font-black text-chebs-black">Venta de paquetes</div>
              </div>

              <span class="text-[11px] font-black text-gray-600 bg-chebs-soft/60 border border-chebs-line px-2 py-1 rounded-xl">
                opcional
              </span>

              <button type="button" id="btn_add_pres"
                class="px-4 py-2 rounded-xl bg-orange-400 text-black font-black hover:bg-orange-500 transition">
                + Agregar venta por paquete
              </button>
            </div>

            <div class="overflow-x-auto rounded-xl border border-chebs-line">
              <table class="w-full text-sm">
                <thead class="bg-chebs-soft/60">
                  <tr>
                    <th class="text-left px-3 py-2 font-black">Nombre</th>
                    <th class="text-left px-3 py-2 font-black">Unidades</th>
                    <th class="text-left px-3 py-2 font-black">Precio venta</th>
                    <th class="text-left px-3 py-2 font-black">Costo (opcional)</th>
                    <th class="px-3 py-2 font-black text-center">×</th>
                  </tr>
                </thead>

                <tbody id="pres_body" class="divide-y divide-chebs-line">
                  <?php foreach($presentaciones as $pr){ ?>
                    <tr>
                      <td class="px-3 py-2">
                        <input name="pres_nombre[]" value="<?= htmlspecialchars($pr['nombre']) ?>" required
                          class="w-full rounded-xl border border-chebs-line px-3 py-2 outline-none focus:ring-2 focus:ring-chebs-soft">
                      </td>
                      <td class="px-3 py-2">
                        <input name="pres_unidades[]" type="number" min="1" value="<?= (int)$pr['unidades'] ?>" required
                          class="w-full rounded-xl border border-chebs-line px-3 py-2 outline-none focus:ring-2 focus:ring-chebs-soft">
                      </td>
                      <td class="px-3 py-2">
                        <input name="pres_precio[]" type="number" step="0.01" min="0" value="<?= htmlspecialchars($pr['precio_venta']) ?>" required
                          class="w-full rounded-xl border border-chebs-line px-3 py-2 outline-none focus:ring-2 focus:ring-chebs-soft">
                      </td>
                      <td class="px-3 py-2">
                        <input name="pres_costo[]" type="number" step="0.01" min="0" value="<?= htmlspecialchars($pr['costo'] ?? '') ?>"
                          class="w-full rounded-xl border border-chebs-line px-3 py-2 outline-none focus:ring-2 focus:ring-chebs-soft"
                          placeholder="Opcional">
                      </td>
                      <td class="px-3 py-2 text-center">
                        <button type="button"
                          class="px-3 py-2 rounded-xl border border-chebs-line hover:bg-red-50 hover:border-red-200 font-black"
                          onclick="this.closest('tr').remove()">✕</button>
                      </td>
                    </tr>
                  <?php } ?>
                </tbody>
              </table>
            </div>

            <div class="mt-2 text-xs text-gray-500">
              Si no agregas paquetes, el producto se venderá solo por unidad.
            </div>
          </div>
        </div>

        <!-- Botones desktop -->
        <div class="hidden lg:flex flex-col sm:flex-row gap-3 pt-2">
          <button type="submit"
                  class="flex-1 px-6 py-3 rounded-2xl bg-chebs-green text-white font-black hover:bg-chebs-greenDark transition shadow-soft">
            💾 Guardar cambios
          </button>
        </div>

        <a href="listar.php"
           class="flex-1 px-6 py-3 rounded-2xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition text-center">
          ← Volver
        </a>

      </form>
    </div>
  </div>
</div>

<script>
(function(){
  const body = document.getElementById('pres_body');
  const btn  = document.getElementById('btn_add_pres');
  if(!body || !btn) return;

  btn.addEventListener('click', () => {
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td class="px-3 py-2">
        <input name="pres_nombre[]" required
          class="w-full rounded-xl border border-chebs-line px-3 py-2 outline-none focus:ring-2 focus:ring-chebs-soft"
          placeholder="Ej: Cajetilla 10">
      </td>
      <td class="px-3 py-2">
        <input name="pres_unidades[]" type="number" min="1" required
          class="w-full rounded-xl border border-chebs-line px-3 py-2 outline-none focus:ring-2 focus:ring-chebs-soft"
          placeholder="10">
      </td>
      <td class="px-3 py-2">
        <input name="pres_precio[]" type="number" step="0.01" min="0" required
          class="w-full rounded-xl border border-chebs-line px-3 py-2 outline-none focus:ring-2 focus:ring-chebs-soft"
          placeholder="9.00">
      </td>
      <td class="px-3 py-2">
        <input name="pres_costo[]" type="number" step="0.01" min="0"
          class="w-full rounded-xl border border-chebs-line px-3 py-2 outline-none focus:ring-2 focus:ring-chebs-soft"
          placeholder="Opcional">
      </td>
      <td class="px-3 py-2 text-center">
        <button type="button"
          class="px-3 py-2 rounded-xl border border-chebs-line hover:bg-red-50 hover:border-red-200 font-black"
          onclick="this.closest('tr').remove()">✕</button>
      </td>
    `;
    body.appendChild(tr);
  });
})();
</script>

<script>
/* ✅ Preview imagen (solo UI, no toca backend) */
(function(){
  const input = document.getElementById('imagen_producto');
  const img   = document.getElementById('img_preview');
  const ph    = document.getElementById('img_placeholder');
  const hint  = document.getElementById('img_hint');
  const btnQ  = document.getElementById('btn_quitar_img');

  if(!input || !img || !ph || !hint || !btnQ) return;

  const originalSrc = img && !img.classList.contains('hidden') ? img.src : '';

  function limpiar(){
    input.value = '';
    if(originalSrc){
      img.src = originalSrc;
      img.classList.remove('hidden');
      ph.classList.add('hidden');
      hint.textContent = 'Imagen actual: ' + (originalSrc.split('/').pop() || 'archivo');
    } else {
      img.src = '';
      img.classList.add('hidden');
      ph.classList.remove('hidden');
      hint.textContent = 'Sin imagen';
    }
  }

  input.addEventListener('change', ()=>{
    const file = input.files && input.files[0] ? input.files[0] : null;
    if(!file){
      limpiar();
      return;
    }
    const ok = /^image\//.test(file.type || '');
    if(!ok){
      limpiar();
      alert('Selecciona un archivo de imagen (JPG/PNG/WebP).');
      return;
    }

    const url = URL.createObjectURL(file);
    img.src = url;
    img.classList.remove('hidden');
    ph.classList.add('hidden');
    hint.textContent = file.name;
  });

  btnQ.addEventListener('click', limpiar);
})();
</script>

<script>
/* Al pasar de "Sí vence" a "No vence" se quita la fecha de los lotes con stock: avisar antes */
function confirmarSinVencimiento(){
  const antes = <?= (int)$producto['vence'] ?>;
  if (antes !== 1 || document.getElementById('vence').value !== '0') return true;
  return confirm(
    'Vas a marcar este producto como "No vence".\n\n' +
    'Se quitará la fecha de vencimiento de sus lotes con stock, incluidos los que ya estén vencidos, ' +
    'y volverán a poder venderse.\n\n¿Continuar?'
  );
}
</script>

<script>
/* ✅ Calculadora costo por unidad -> llena costo_unidad */
(function(){
  function toNum(v){
    const n = parseFloat(String(v ?? '').replace(',', '.'));
    return Number.isFinite(n) ? n : NaN;
  }

  const inpUnidades = document.getElementById('calc_unidades');
  const inpTotal    = document.getElementById('calc_total');
  const outResult   = document.getElementById('calc_result');
  const btnAplicar  = document.getElementById('btn_aplicar_costo');
  const btnLimpiar  = document.getElementById('btn_limpiar_calc');
  const costoUnidad = document.getElementById('costo_unidad');

  if(!inpUnidades || !inpTotal || !outResult || !btnAplicar || !btnLimpiar || !costoUnidad) return;

  function recalcular(){
    const u = toNum(inpUnidades.value);
    const t = toNum(inpTotal.value);

    if(!Number.isFinite(u) || u <= 0 || !Number.isFinite(t) || t < 0){
      outResult.value = '';
      outResult.placeholder = '—';
      return;
    }

    const r = t / u;
    outResult.value = r.toFixed(2);
  }

  inpUnidades.addEventListener('input', recalcular);
  inpTotal.addEventListener('input', recalcular);

  btnAplicar.addEventListener('click', ()=>{
    recalcular();
    if(outResult.value){
      costoUnidad.value = outResult.value;
      costoUnidad.dispatchEvent(new Event('input', { bubbles: true }));
    }
  });

  btnLimpiar.addEventListener('click', ()=>{
    inpUnidades.value = '';
    inpTotal.value = '';
    outResult.value = '';
    outResult.placeholder = '—';
  });
})();
</script>

<script>
/* ✅ Validaciones: costo <= precio (unidad y packs) */
function showFormError(msg){
  const el = document.getElementById('form_error');
  if(!el) return;
  el.textContent = msg;
  el.classList.remove('hidden');
}

function clearFormError(){
  const el = document.getElementById('form_error');
  if(!el) return;
  el.textContent = '';
  el.classList.add('hidden');
}

function toNum(v){
  const n = parseFloat(String(v ?? '').replace(',', '.'));
  return Number.isFinite(n) ? n : NaN;
}

function validarPrecioCosto(){
  clearFormError();

  const precioUnidad = toNum(document.getElementById('precio_unidad')?.value);
  const costoUnidad  = toNum(document.getElementById('costo_unidad')?.value);

  if(Number.isFinite(costoUnidad) && Number.isFinite(precioUnidad) && costoUnidad > precioUnidad){
    showFormError("⚠ El costo mayorista por unidad no puede ser mayor que el precio de venta.");
    document.getElementById('costo_unidad')?.focus();
    return false;
  }

  const rows = Array.from(document.querySelectorAll('#pres_body tr'));
  for(let idx=0; idx<rows.length; idx++){
    const tr = rows[idx];
    const unidades = toNum(tr.querySelector('input[name="pres_unidades[]"]')?.value);
    const pVenta   = toNum(tr.querySelector('input[name="pres_precio[]"]')?.value);
    const pCosto   = toNum(tr.querySelector('input[name="pres_costo[]"]')?.value);

    if(Number.isFinite(pCosto) && Number.isFinite(pVenta) && pCosto > pVenta){
      showFormError(`⚠ En la presentación #${idx+1}, el costo mayorista del pack no puede ser mayor que su precio de venta.`);
      tr.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return false;
    }

    if(!Number.isFinite(pCosto) && Number.isFinite(costoUnidad) && Number.isFinite(unidades) && Number.isFinite(pVenta)){
      const costoDerivado = costoUnidad * unidades;
      if(costoDerivado > pVenta){
        showFormError(`⚠ En la presentación #${idx+1}, el costo derivado (costo_unidad × unidades = ${costoDerivado.toFixed(2)}) sería mayor que el precio del pack. Ajusta el precio del pack o el costo.`);
        tr.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return false;
      }
    }
  }

  return true;
}
</script>

<script>
// El lector de códigos envía Enter al terminar: no debe guardar. Solo guarda el botón "Guardar".
document.getElementById('form_producto').addEventListener('keydown', (e) => {
  if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') return;
  e.preventDefault();
  if (e.target.id !== 'input_barcode' || !e.target.value.trim()) return;
  e.target.select(); // si se escanea otra vez, reemplaza el código en vez de sumarlo
  const nota = document.getElementById('barcode_nota');
  nota.textContent = 'Código leído. Completa lo que falte y presiona Guardar.';
  nota.className = 'text-xs text-chebs-green font-semibold mt-1';
});
</script>

<?php include "../layout/footer.php"; ?>