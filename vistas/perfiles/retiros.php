<?php
require_once __DIR__ . "/../../config/auth.php";
require_role(['admin']);

require_once __DIR__ . "/../../config/conexion.php";
require_once __DIR__ . "/../../modelos/retiro_modelo.php";

function fechaValida($v) {
  if (!is_string($v)) return '';
  $d = DateTime::createFromFormat('!Y-m-d', $v);
  return ($d && $d->format('Y-m-d') === $v) ? $v : '';
}

$usuarioId = is_string($_GET['usuario'] ?? null) ? max(0, (int)$_GET['usuario']) : 0;
$desde     = fechaValida($_GET['desde'] ?? '');
$hasta     = fechaValida($_GET['hasta'] ?? '');

$usuarios = $conexion->query("SELECT id, nombre, rol, activo FROM usuarios ORDER BY activo DESC, nombre")->fetch_all(MYSQLI_ASSOC);
$nombreSel = '';
foreach ($usuarios as $u) { if ((int)$u['id'] === $usuarioId) $nombreSel = $u['nombre']; }
if ($nombreSel === '') $usuarioId = 0;

$resumen = resumenRetiros($conexion, $usuarioId, $desde, $hasta);

$limite       = 50;
$total        = $resumen['cantidad'];
$totalPaginas = max(1, (int)ceil($total / $limite));
$pagina       = min(max(1, (int)($_GET['pagina'] ?? 1)), $totalPaginas);
$offset       = ($pagina - 1) * $limite;
$retiros      = obtenerRetirosLista($conexion, $usuarioId, $desde, $hasta, $limite, $offset);

$nombreTotal = 'retiros';
$qBase = array_filter(['usuario' => $usuarioId ?: '', 'desde' => $desde, 'hasta' => $hasta], fn($v) => $v !== '');

include __DIR__ . "/../layout/header.php";
?>

<div class="max-w-7xl mx-auto px-4 py-8">

  <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4 mb-6">
    <div>
      <h1 class="text-3xl font-black text-chebs-black">Retiros de caja</h1>
      <p class="text-sm text-gray-600 mt-1">
        <?= $nombreSel !== '' ? 'Dinero que retiró ' . htmlspecialchars($nombreSel) : 'Dinero retirado por todos los usuarios' ?>
      </p>
    </div>
    <a href="/PULPERIA-CHEBS/vistas/perfiles/perfiles_usuarios.php"
       class="px-5 py-3 rounded-2xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition text-center">
      ← Volver a perfiles
    </a>
  </div>

  <?php $okMsg = ['corregir' => 'Retiro corregido.', 'anular' => 'Retiro anulado.'][is_string($_GET['ok'] ?? null) ? $_GET['ok'] : ''] ?? ''; ?>
  <?php if ($okMsg !== ''): ?>
    <div class="mb-6 text-sm font-semibold text-chebs-green bg-white border border-chebs-line px-4 py-3 rounded-2xl">✅ <?= $okMsg ?></div>
  <?php elseif (is_string($_GET['err'] ?? null)): ?>
    <div class="mb-6 text-sm font-semibold text-red-700 bg-red-50 border border-red-200 px-4 py-3 rounded-2xl">❌ <?= htmlspecialchars($_GET['err']) ?></div>
  <?php endif; ?>

  <form method="GET" class="bg-white border border-chebs-line rounded-3xl shadow-soft p-6 mb-6 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
    <div>
      <label for="f_usuario" class="text-sm font-semibold text-chebs-black">Usuario</label>
      <select name="usuario" id="f_usuario" class="w-full rounded-2xl border border-chebs-line px-4 py-3 bg-white">
        <option value="">Todos</option>
        <?php foreach ($usuarios as $u): ?>
          <option value="<?= (int)$u['id'] ?>" <?= (int)$u['id'] === $usuarioId ? 'selected' : '' ?>>
            <?= htmlspecialchars($u['nombre']) ?> (<?= $u['rol'] === 'admin' ? 'admin' : 'personal' ?><?= (int)$u['activo'] ? '' : ', inactivo' ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="f_desde" class="text-sm font-semibold text-chebs-black">Desde</label>
      <input type="date" name="desde" id="f_desde" value="<?= $desde ?>" class="w-full rounded-2xl border border-chebs-line px-4 py-3 bg-white">
    </div>
    <div>
      <label for="f_hasta" class="text-sm font-semibold text-chebs-black">Hasta</label>
      <input type="date" name="hasta" id="f_hasta" value="<?= $hasta ?>" class="w-full rounded-2xl border border-chebs-line px-4 py-3 bg-white">
    </div>
    <div class="flex gap-2">
      <button type="submit" class="px-5 py-3 rounded-2xl bg-chebs-green text-white font-black hover:bg-chebs-greenDark transition">Filtrar</button>
      <a href="retiros.php" class="px-5 py-3 rounded-2xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition">Limpiar</a>
    </div>
  </form>

  <div class="bg-white border border-chebs-line rounded-3xl shadow-soft overflow-hidden">
    <div class="px-6 py-4 border-b border-chebs-line bg-chebs-soft/60 flex items-center justify-between gap-3">
      <span class="font-black text-chebs-black">Total retirado</span>
      <span class="text-2xl font-black text-red-600 tabular-nums">Bs <?= number_format($resumen['total'], 2) ?></span>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-gray-50">
          <tr class="text-left text-chebs-black">
            <th class="px-5 py-3 font-black">Fecha y hora</th>
            <th class="px-5 py-3 font-black">Retiró</th>
            <th class="px-5 py-3 font-black">Motivo</th>
            <th class="px-5 py-3 font-black">Turno</th>
            <th class="px-5 py-3 font-black text-right">Monto</th>
            <th class="px-5 py-3 font-black text-right">Acción</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-chebs-line">
          <?php foreach ($retiros as $r): $anulado = (int)$r['anulado'] === 1; ?>
            <tr class="<?= $anulado ? 'bg-gray-50 text-gray-500' : 'hover:bg-pink-50/40' ?> transition">
              <td class="px-5 py-3 tabular-nums"><?= date('d/m/Y H:i', strtotime($r['creado_en'])) ?></td>
              <td class="px-5 py-3 font-semibold">
                <?= htmlspecialchars($r['nombre']) ?>
                <span class="text-xs text-gray-500"><?= $r['rol'] === 'admin' ? 'ADMIN' : 'PERSONAL' ?></span>
              </td>
              <td class="px-5 py-3" style="overflow-wrap:anywhere"><?= htmlspecialchars($r['motivo'] ?? '—') ?>
                <?php if ($anulado): ?>
                  <div class="text-xs font-semibold text-red-600">⛔ ANULADO por <?= htmlspecialchars($r['anulado_por_nombre'] ?? '—') ?> · <?= date('d/m/Y H:i', strtotime($r['anulado_en'])) ?></div>
                <?php elseif ($r['corrige_a']): ?>
                  <div class="text-xs text-gray-500">Corregido por el admin (reemplaza a uno anulado)</div>
                <?php endif; ?>
              </td>
              <td class="px-5 py-3 text-gray-700">#<?= (int)$r['turno_id'] ?> · <?= htmlspecialchars($r['responsable']) ?></td>
              <td class="px-5 py-3 text-right font-black tabular-nums whitespace-nowrap" <?= $anulado ? 'style="text-decoration:line-through"' : '' ?>>Bs <?= number_format((float)$r['monto'], 2) ?></td>
              <td class="px-5 py-3 text-right">
                <?php if (!$anulado): ?>
                  <button type="button" onclick="abrirCorregir(this)"
                          data-id="<?= (int)$r['id'] ?>" data-monto="<?= htmlspecialchars($r['monto']) ?>"
                          data-motivo="<?= htmlspecialchars($r['motivo'] ?? '') ?>" data-nombre="<?= htmlspecialchars($r['nombre']) ?>"
                          data-cerrado="<?= $r['turno_estado'] === 'cerrado' ? 1 : 0 ?>"
                          class="px-4 py-2 rounded-xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition">Corregir</button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$retiros): ?>
            <tr><td colspan="6" class="px-5 py-6 text-gray-600">No hay retiros para mostrar.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php include __DIR__ . "/../layout/paginacion.php"; ?>
  </div>
</div>

<!-- Corregir / anular -->
<div id="modalCorregir" class="hidden fixed inset-0 z-[9999]">
  <div class="absolute inset-0 bg-black/40" onclick="cerrarCorregir()"></div>
  <div class="absolute inset-0 flex items-center justify-center p-4">
    <form action="/PULPERIA-CHEBS/controladores/retiro_corregir.php" method="POST" id="form_corregir"
          class="relative w-full max-w-lg rounded-3xl bg-white shadow-soft border border-chebs-line overflow-hidden">
      <div class="px-6 py-5 border-b border-chebs-line">
        <h3 class="text-lg font-black text-chebs-black">Corregir retiro</h3>
        <p class="text-sm text-gray-500" id="c_detalle"></p>
      </div>
      <div class="px-6 py-5 space-y-3">
        <input type="hidden" name="csrf_token" value="<?= get_csrf_token() ?>">
        <input type="hidden" name="retiro_id" id="c_id">
        <?php foreach ($qBase + ['pagina' => $pagina] as $k => $v): ?>
          <input type="hidden" name="<?= $k ?>" value="<?= htmlspecialchars((string)$v) ?>">
        <?php endforeach; ?>
        <label for="c_monto" class="text-sm font-semibold text-chebs-black">Monto correcto</label>
        <input type="number" step="0.01" min="0.01" name="monto" id="c_monto" required
               class="w-full rounded-2xl border border-chebs-line px-4 py-3 bg-white">
        <label for="c_motivo" class="text-sm font-semibold text-chebs-black">Motivo</label>
        <input type="text" name="motivo" id="c_motivo" maxlength="255" required autocomplete="off"
               class="w-full rounded-2xl border border-chebs-line px-4 py-3 bg-white">
        <p id="c_cerrado" class="text-xs text-gray-500">Ese turno ya está cerrado: se recalculará su diferencia de caja.</p>
      </div>
      <div class="px-6 py-5 border-t border-chebs-line flex flex-wrap justify-end gap-2">
        <button type="button" onclick="cerrarCorregir()" class="px-5 py-3 rounded-2xl border border-chebs-line font-semibold hover:bg-gray-50">Volver</button>
        <button type="submit" name="accion" value="anular" formnovalidate
                onclick="return confirm('¿Anular este retiro? Dejará de restarse de la caja.')"
                class="px-5 py-3 rounded-2xl bg-red-50 text-red-700 border border-red-200 font-black hover:bg-red-100 transition">Anular retiro</button>
        <button type="submit" name="accion" value="corregir" id="c_guardar" class="px-5 py-3 rounded-2xl bg-chebs-green text-white font-black hover:bg-chebs-greenDark transition">Guardar</button>
      </div>
    </form>
  </div>
</div>

<script>
const modalCorregir = document.getElementById('modalCorregir');
function abrirCorregir(b){
  const d = b.dataset;
  document.getElementById('c_id').value = d.id;
  document.getElementById('c_monto').value = d.monto;
  document.getElementById('c_motivo').value = d.motivo;
  document.getElementById('c_detalle').textContent = 'Retiró ' + d.nombre + ' · registrado como Bs ' + d.monto;
  document.getElementById('c_cerrado').classList.toggle('hidden', d.cerrado !== '1');
  modalCorregir.classList.remove('hidden');
  document.getElementById('c_monto').select();
}
function cerrarCorregir(){ modalCorregir.classList.add('hidden'); }
document.addEventListener('keydown', e => { if (e.key === 'Escape') cerrarCorregir(); });
// Enter en un campo debe guardar, nunca anular (el navegador usaría el primer botón)
document.getElementById('form_corregir').addEventListener('keydown', e => {
  if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); document.getElementById('c_guardar').click(); }
});
</script>

<?php include __DIR__ . "/../layout/footer.php"; ?>
