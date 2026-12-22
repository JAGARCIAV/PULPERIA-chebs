<?php
/* Pie de paginación. Espera: $pagina, $totalPaginas, $offset, $limite, $total, $nombreTotal, $qBase */
?>
<div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4 border-t border-chebs-line">
  <span class="text-sm text-gray-500">
    <?php if ($total > 0): ?>
      Mostrando <?= number_format($offset + 1) ?>–<?= number_format(min($offset + $limite, $total)) ?>
      de <?= number_format($total) ?> <?= htmlspecialchars($nombreTotal) ?>
    <?php else: ?>
      0 <?= htmlspecialchars($nombreTotal) ?>
    <?php endif; ?>
  </span>

  <?php if ($totalPaginas > 1): ?>
  <div class="flex gap-2">
    <?php if ($pagina > 1): ?>
      <a href="?<?= htmlspecialchars(http_build_query(['pagina' => $pagina - 1] + $qBase)) ?>"
         class="px-4 py-2 rounded-2xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition text-sm">
        ← Anterior
      </a>
    <?php endif; ?>

    <span class="px-4 py-2 rounded-2xl bg-chebs-green text-white font-black text-sm">
      <?= $pagina ?> / <?= $totalPaginas ?>
    </span>

    <?php if ($pagina < $totalPaginas): ?>
      <a href="?<?= htmlspecialchars(http_build_query(['pagina' => $pagina + 1] + $qBase)) ?>"
         class="px-4 py-2 rounded-2xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition text-sm">
        Siguiente →
      </a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
