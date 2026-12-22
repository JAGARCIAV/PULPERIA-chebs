/* Pasar de página u ordenar sin recargar todo: pide la página elegida y reemplaza solo
   #lista_resultados. La usan Productos, Lotes, Historial de ventas y de inventario. */
(() => {
  let peticion = null;

  document.addEventListener("click", async (e) => {
    const a = e.target.closest?.('#lista_resultados a[href^="?"]');
    if (!a || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    e.preventDefault();

    const lista = document.getElementById("lista_resultados");
    if (peticion) peticion.abort();
    const actual = peticion = new AbortController();
    const pedir = new URL(a.href);
    if (lista.dataset.parcial) pedir.searchParams.set("parcial", "1"); // el servidor manda solo la tabla
    lista.style.opacity = ".6";

    try {
      const res = await fetch(pedir, { signal: actual.signal });
      const doc = new DOMParser().parseFromString(await res.text(), "text/html");
      const nuevo = doc.getElementById("lista_resultados");
      if (!res.ok || !nuevo) throw new Error("Respuesta inesperada");
      const texto = a.textContent.trim();
      lista.replaceWith(nuevo);
      history.pushState(null, "", a.href);
      const top = nuevo.getBoundingClientRect().top;
      if (top < 90) scrollBy(0, top - 90);        // volver al inicio de la lista (90 = encabezado fijo)
      [...nuevo.querySelectorAll("a")].find((x) => x.textContent.trim() === texto)?.focus({ preventScroll: true });
    } catch (err) {
      if (err.name !== "AbortError") location.href = a.href;
    }
  });

  addEventListener("popstate", () => location.reload());
})();

/* Buscador de Productos y Lotes.
   La búsqueda la hace el servidor sobre TODOS los registros; aquí solo se pide
   el resultado mientras se escribe y se reemplaza #lista_resultados, sin perder el foco. */
(() => {
  const form = document.getElementById("form_filtros");
  if (!form) return;

  let timer = null;
  let peticion = null;

  async function actualizar() {
    clearTimeout(timer);
    if (peticion) peticion.abort();
    const actual = peticion = new AbortController();
    const params = new URLSearchParams(new FormData(form));
    const actuales = new URLSearchParams(location.search);
    for (const k of ["orden", "dir"]) {           // conservar el orden elegido
      if (actuales.has(k)) params.set(k, actuales.get(k));
    }
    const url = location.pathname + "?" + params;

    try {
      const res = await fetch(url, { signal: actual.signal });
      const doc = new DOMParser().parseFromString(await res.text(), "text/html");
      const nuevo = doc.getElementById("lista_resultados");
      if (!res.ok || !nuevo) throw new Error("Respuesta inesperada");
      document.getElementById("lista_resultados").replaceWith(nuevo);
      history.replaceState(null, "", url);
    } catch (err) {
      // Si falla (sesión vencida, sin conexión), carga normal para que se vea el motivo
      if (err.name !== "AbortError") location.href = url;
    }
  }

  form.addEventListener("submit", (e) => { e.preventDefault(); actualizar(); });
  form.addEventListener("change", (e) => { if (e.target.name !== "q") actualizar(); });
  form.addEventListener("input", (e) => {
    if (e.target.name !== "q") return;
    clearTimeout(timer);
    timer = setTimeout(actualizar, 300);
  });
})();
