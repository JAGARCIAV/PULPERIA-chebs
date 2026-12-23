<?php
// ✅ contador global de notificaciones en el header (sin popups)
include __DIR__ . "/../notificacion/notificacion_badge.php";
?>

  </div> <!-- ✅ cierra el <div class="... mx-auto"> que abre header.php -->
</main>

<footer class="text-center text-xs text-gray-500 py-6 mt-auto">
  © <?= date('Y') ?> Pulpería Chebs · Sistema de ventas
</footer>

<script>
// Un solo envío por formulario: el doble clic guardaba dos veces o avisaba "ya existe"
(() => {
  const marcar = (f) => {
    if (f.dataset.enviando) return false;
    f.dataset.enviando = '1';
    // Después de enviar, para que el botón pulsado también llegue al servidor
    setTimeout(() => f.querySelectorAll('button:not([type="button"]):not([type="reset"])').forEach((b) => {
      b.dataset.texto = b.innerHTML;
      b.textContent = 'Un momento…';
      b.disabled = true;
    }));
    return true;
  };
  addEventListener('submit', (e) => {
    if (e.defaultPrevented || e.target.method !== 'post') return;
    if (!marcar(e.target)) e.preventDefault();
  });
  const enviar = HTMLFormElement.prototype.submit; // los que se envían desde una ventana de confirmación
  HTMLFormElement.prototype.submit = function () {
    if (this.method !== 'post' || marcar(this)) enviar.call(this);
  };
  // Al volver con la flecha "atrás", dejarlo listo otra vez
  addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    document.querySelectorAll('form[data-enviando]').forEach((f) => {
      delete f.dataset.enviando;
      f.querySelectorAll('button[data-texto]').forEach((b) => { b.innerHTML = b.dataset.texto; b.disabled = false; });
    });
  });
})();
</script>
</body>
</html>