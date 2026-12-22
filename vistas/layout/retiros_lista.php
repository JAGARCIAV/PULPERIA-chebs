<?php /* Lista corta de retiros de un turno. Espera: $retirosLista */ ?>
<div class="max-h-40 overflow-auto rounded-2xl border border-chebs-line bg-white divide-y divide-chebs-line text-sm">
  <?php foreach ($retirosLista as $r): ?>
    <div class="px-4 py-3 flex justify-between gap-3">
      <div class="min-w-0">
        <div class="font-semibold text-chebs-black" style="overflow-wrap:anywhere"><?= htmlspecialchars($r['motivo'] ?? 'Sin motivo') ?></div>
        <div class="text-xs text-gray-500"><?= date('H:i', strtotime($r['creado_en'])) ?> · <?= htmlspecialchars($r['nombre']) ?></div>
      </div>
      <div class="font-black text-red-600 tabular-nums whitespace-nowrap">− Bs <?= number_format((float)$r['monto'], 2) ?></div>
    </div>
  <?php endforeach; ?>
</div>
