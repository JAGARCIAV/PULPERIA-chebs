// Gráficos de ventas. Sin librerías: funciona sin internet.

// ---- Gráfico de línea "Ventas por fecha" ----
let quitarLinea = () => {};
function montarLinea() {
  quitarLinea(); quitarLinea = () => {};
  const caja = document.getElementById('linea');
  if (!caja) return;
  const S = JSON.parse(caja.dataset.serie), n = S.length, NS = 'http://www.w3.org/2000/svg';
  const bs = v => 'Bs ' + v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const el = (t, a, p) => { const x = document.createElementNS(NS, t); for (const k in a) x.setAttribute(k, a[k]); p.appendChild(x); return x; };
  const css = k => getComputedStyle(caja).getPropertyValue(k).trim();
  let sel = S.reduce((m, s, i) => s.t > S[m].t ? i : m, 0), pintarSel = () => {};

  // Escala con números redondos
  const max = Math.max(...S.map(s => s.t)), bruto = max / 4, pot = 10 ** Math.floor(Math.log10(bruto));
  const paso = [1, 2, 2.5, 5, 10].map(x => x * pot).find(x => x >= bruto), tope = Math.ceil(max / paso) * paso;

  function dibujar() {
    const W = caja.clientWidth, H = caja.clientHeight, L = 58, R = 18, T = 58, B = 30;
    if (!W) return;
    caja.textContent = '';
    const svg = el('svg', { viewBox: `0 0 ${W} ${H}` }, caja);
    const x = i => n === 1 ? (L + W - R) / 2 : L + 8 + i * (W - L - R - 16) / (n - 1), y = v => H - B - v / tope * (H - T - B);
    for (let v = 0; v <= tope + paso / 2; v += paso) {
      el('line', { x1: L, x2: W - R, y1: y(v), y2: y(v), stroke: css(v ? '--linea' : '--base'), 'stroke-width': 1 }, svg);
      el('text', { x: L - 10, y: y(v) + 4, 'text-anchor': 'end' }, svg).textContent = v.toLocaleString('en-US', { maximumFractionDigits: 2 });
    }
    const cada = Math.max(1, Math.ceil(n * 62 / (W - L - R)));
    S.forEach((s, i) => { if ((n - 1 - i) % cada === 0) el('text', { x: x(i), y: H - 8, 'text-anchor': 'middle' }, svg).textContent = s.c; });

    // Curva monótona: suaviza sin inventar picos ni bajar de cero
    const P = S.map((s, i) => [x(i), y(s.t)]);
    let d = `M${P[0]}`;
    if (n > 1) {
      const dx = P[1][0] - P[0][0], m = P.slice(1).map((p, i) => (p[1] - P[i][1]) / dx);
      const t = P.map((_, i) => i === 0 ? m[0] : i === n - 1 ? m[n - 2] : m[i - 1] * m[i] <= 0 ? 0 : 2 * m[i - 1] * m[i] / (m[i - 1] + m[i]));
      for (let i = 0; i < n - 1; i++) d += `C${P[i][0] + dx / 3},${P[i][1] + t[i] * dx / 3} ${P[i + 1][0] - dx / 3},${P[i + 1][1] - t[i + 1] * dx / 3} ${P[i + 1]}`;
      const g = el('linearGradient', { id: 'gr', x1: 0, y1: 0, x2: 0, y2: 1 }, el('defs', {}, svg));
      el('stop', { offset: 0, 'stop-color': css('--ac'), 'stop-opacity': .5 }, g);
      el('stop', { offset: 1, 'stop-color': css('--ac'), 'stop-opacity': .03 }, g);
      el('path', { d: `${d}L${x(n - 1)},${y(0)}L${x(0)},${y(0)}Z`, fill: 'url(#gr)', stroke: 'none' }, svg);
      el('path', { d, stroke: css('--ac2'), 'stroke-width': 2.5 }, svg);
    }
    if (n <= 31) P.forEach(p => el('circle', { cx: p[0], cy: p[1], r: 4, fill: '#fff', stroke: css('--ac'), 'stroke-width': 1.5 }, svg));

    const guia = el('line', { stroke: css('--ac2'), 'stroke-width': 1 }, svg), pt = el('circle', { r: 6, fill: '#fff', stroke: css('--ac'), 'stroke-width': 2.5 }, svg);
    const tip = document.createElement('div'); tip.className = 'tip'; tip.setAttribute('aria-live', 'polite'); caja.appendChild(tip);
    pintarSel = () => {
      const [px, py] = P[sel], s = S[sel], b = document.createElement('b');
      for (const [k, v] of Object.entries({ x1: px, x2: px, y1: py, y2: y(0) })) guia.setAttribute(k, v);
      pt.setAttribute('cx', px); pt.setAttribute('cy', py);
      tip.textContent = s.l; b.textContent = bs(s.t); tip.append(b, `${s.u.toLocaleString('en-US')} unid.`);
      const m = tip.offsetWidth / 2;
      tip.style.left = Math.min(W - m, Math.max(m, px)) + 'px';
      // Si no cabe encima del punto, va al costado
      const alto = tip.offsetHeight;
      if (py - 12 >= alto) tip.style.top = py - 12 + 'px';
      else { tip.style.top = alto + 'px'; tip.style.left = (px + 14 + 2 * m < W ? px + 14 + m : px - 14 - m) + 'px'; }
    };
    pintarSel();
    svg.addEventListener('pointermove', e => {
      const r = svg.getBoundingClientRect(), i = n === 1 ? 0 : Math.round((e.clientX - r.left - x(0)) / (x(1) - x(0)));
      sel = Math.min(n - 1, Math.max(0, i)); pintarSel();
    });
  }
  caja.addEventListener('keydown', e => {
    const c = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
    if (c) { e.preventDefault(); sel = Math.min(n - 1, Math.max(0, sel + c)); pintarSel(); }
  });
  dibujar();
  let ancho = caja.clientWidth;
  const ro = new ResizeObserver(() => { if (caja.clientWidth !== ancho) { ancho = caja.clientWidth; dibujar(); } });
  ro.observe(caja);
  quitarLinea = () => ro.disconnect();
}
montarLinea();

// ---- Cambiar de categoría, período o página sin recargar todo (evita el parpadeo) ----
(function () {
  const guardado = new Map(); // url -> { t, p }: lo que ya se pidió al pasar el mouse
  let turno = 0;

  function pedir(url) {
    const g = guardado.get(url);
    if (g && Date.now() - g.t < 10000) return g.p;
    const p = fetch(url, { credentials: 'same-origin' }).then(async r => {
      if (!r.ok || r.redirected) throw new Error('sin datos'); // p. ej. la sesión venció
      const n = new DOMParser().parseFromString(await r.text(), 'text/html').querySelector('.graf');
      if (!n) throw new Error('sin datos');
      return n;
    });
    p.catch(() => guardado.delete(url));
    guardado.set(url, { t: Date.now(), p });
    return p;
  }

  async function ir(url, historial = true) {
    const mio = ++turno, viejo = document.querySelector('.graf');
    viejo.classList.add('cargando');
    let nuevo;
    try { nuevo = document.importNode(await pedir(url), true); }
    catch { if (mio === turno) location.href = url; return; } // carga normal: el servidor decide
    if (mio !== turno) return;

    const a = new URL(location.href), b = new URL(url), de = k => [a, b].map(u => u.searchParams.get(k) || '');
    const subir = ['ver', 'pagina', 'producto'].some(k => { const [x, y] = de(k); return x !== y; });
    if (historial) history.pushState(null, '', url);
    const cambiar = () => {
      const foco = document.activeElement?.closest?.('.graf a')?.textContent.trim();
      document.querySelector('.graf').replaceWith(nuevo);
      montarLinea();
      if (foco) [...nuevo.querySelectorAll('a')].find(x => x.textContent.trim() === foco)?.focus({ preventScroll: true });
      if (subir && historial) scrollTo(0, 0);
    };
    if (document.startViewTransition) document.startViewTransition(cambiar); else cambiar();
  }

  const interno = e => {
    const a = e.target.closest?.('.graf a[href]');
    return a && a.origin === location.origin && a.pathname === location.pathname ? a : null;
  };
  document.addEventListener('click', e => {
    const a = interno(e);
    if (!a || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    e.preventDefault(); ir(a.href);
  });
  // Al apuntar a Pulpería/Librería se va pidiendo, y el cambio sale casi al instante
  document.addEventListener('pointerover', e => { const a = interno(e); if (a?.closest('.cats') && !a.classList.contains('on')) pedir(a.href).catch(() => {}); });
  document.addEventListener('submit', e => {
    if (!e.target.matches('.graf .rango')) return;
    e.preventDefault(); ir(location.origin + location.pathname + '?' + new URLSearchParams(new FormData(e.target)));
  });
  addEventListener('popstate', () => ir(location.href, false));
})();
