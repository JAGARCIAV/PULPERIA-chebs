<?php /* Tabla + paginación de movimientos. Espera: $movimientos, $totalMovimientos, $pagina,
         $totalPaginas, $limite, $offset, $producto_id. La usa historial.php. */ ?>
  <!-- Tabla movimientos -->
  <div id="lista_resultados" data-parcial="1" class="bg-white border border-chebs-line rounded-3xl shadow-soft overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-gray-100">
          <tr class="text-left text-chebs-black border-b border-chebs-line">
            <th class="px-4 py-3 font-black">Fecha</th>
            <th class="px-4 py-3 font-black">Producto</th>
            <th class="px-4 py-3 font-black">Tipo</th>
            <th class="px-4 py-3 font-black">Cantidad</th>
            <th class="px-4 py-3 font-black">Lote (Vence)</th>
            <th class="px-4 py-3 font-black">Motivo</th>
          </tr>
        </thead>

        <tbody class="divide-y divide-chebs-line">
          <?php while($m = $movimientos->fetch_assoc()) {
            $tipo = strtolower($m['tipo'] ?? '');
            $badgeClass = "bg-gray-100 text-gray-700 border-gray-200";
            $rowAccent = "";
            $tipoLabel = strtoupper($tipo ?: '-');

            if ($tipo === 'entrada') {
              $badgeClass = "bg-green-100 text-green-800 border-green-200";
              $rowAccent  = "shadow-[inset_4px_0_0_0_rgba(34,197,94,0.35)]";
              $tipoLabel = "ENTRADA";
            } elseif ($tipo === 'salida') {
              $badgeClass = "bg-red-100 text-red-800 border-red-200";
              $rowAccent  = "shadow-[inset_4px_0_0_0_rgba(239,68,68,0.28)]";
              $tipoLabel = "SALIDA";
            } else {
              $badgeClass = "bg-yellow-100 text-yellow-800 border-yellow-200";
              $rowAccent  = "shadow-[inset_4px_0_0_0_rgba(234,179,8,0.28)]";
              $tipoLabel = strtoupper($tipo ?: 'AJUSTE');
            }

            $fechaV = $m['fecha_vencimiento'] ?? '-';
          ?>
            <tr class="hover:bg-chebs-soft/60 transition <?= $rowAccent ?>">
              <td class="px-4 py-3 whitespace-nowrap text-gray-700 font-semibold">
                <?= htmlspecialchars($m['fecha'] ?? '-') ?>
              </td>

              <td class="px-4 py-3 font-black text-chebs-black">
                <?= htmlspecialchars($m['producto'] ?? '-') ?>
              </td>

              <td class="px-4 py-3">
                <span class="inline-flex px-3 py-1 rounded-xl text-xs font-black border <?= $badgeClass ?>">
                  <?= htmlspecialchars($tipoLabel) ?>
                </span>
              </td>

              <td class="px-4 py-3">
                <span class="inline-flex px-3 py-1 rounded-xl text-xs font-black bg-chebs-soft/70 border border-chebs-line text-chebs-black">
                  <?= (int)($m['cantidad'] ?? 0) ?>
                </span>
              </td>

              <td class="px-4 py-3 whitespace-nowrap">
                <?php if (!$fechaV || $fechaV === '0000-00-00') { ?>
                  <span class="text-xs font-bold text-gray-600 bg-gray-100 border border-gray-200 px-3 py-1 rounded-full">
                    -
                  </span>
                <?php } else { ?>
                  <span class="text-sm font-semibold text-gray-700">
                    <?= htmlspecialchars($fechaV) ?>
                  </span>
                <?php } ?>
              </td>

              <td class="px-4 py-3 text-gray-700">
                <?= htmlspecialchars($m['motivo'] ?? '-') ?>
              </td>
            </tr>
          <?php } ?>

          <?php if ($totalMovimientos === 0): ?>
            <tr>
              <td colspan="6" class="px-4 py-6 text-gray-600">No hay movimientos registrados.</td>
            </tr>
          <?php endif; ?>
        </tbody>

      </table>
    </div>

    <!-- Paginación (igual que historial de ventas) -->
    <?php if ($totalPaginas > 1): ?>
    <?php
      $qBase = array_filter([
        'producto_id' => $producto_id,
      ]);
      $qPrev = http_build_query($qBase + ['pagina' => $pagina - 1]);
      $qNext = http_build_query($qBase + ['pagina' => $pagina + 1]);
    ?>
    <div class="flex items-center justify-between px-6 py-4 border-t border-chebs-line">
      <span class="text-sm text-gray-500">
        Mostrando <?= number_format($offset + 1) ?>–<?= number_format(min($offset + $limite, $totalMovimientos)) ?>
        de <?= number_format($totalMovimientos) ?> movimientos
      </span>
      <div class="flex gap-2">
        <?php if ($pagina > 1): ?>
          <a href="?<?= $qPrev ?>"
             class="px-4 py-2 rounded-2xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition text-sm">
            ← Anterior
          </a>
        <?php endif; ?>

        <span class="px-4 py-2 rounded-2xl bg-chebs-green text-white font-black text-sm">
          <?= $pagina ?> / <?= $totalPaginas ?>
        </span>

        <?php if ($pagina < $totalPaginas): ?>
          <a href="?<?= $qNext ?>"
             class="px-4 py-2 rounded-2xl border border-chebs-line bg-white font-black hover:bg-chebs-soft transition text-sm">
            Siguiente →
          </a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

  </div>
