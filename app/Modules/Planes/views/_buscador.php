<?php
/**
 * Buscador dentro de la carrera abierta (va en carrera.php). Filtra los semestres plegables de #pln-contenido y, bajo cada
 * asignatura encontrada, dice en qué otras carreras está y con qué documentos. Si no está en esta carrera, muestra dónde sí.
 */
?>
<section class="tarjeta pln-buscador" id="pln-buscador" role="search" aria-label="Buscar asignaturas">
  <label class="pln-rotulo" for="pln-q">Busca una asignatura de <?= e($plan['nombre']) ?></label>
  <div class="pln-barra">
    <input type="search" id="pln-q" autocomplete="off" maxlength="80" placeholder="Busca una asignatura (ej. cálculo, robótica)" aria-controls="pln-contenido">
    <button type="button" class="pln-todos" data-abrir="1">Abrir todos</button>
    <button type="button" class="pln-todos" data-abrir="0">Cerrar todos</button>
  </div>
  <p class="pln-estado" id="pln-estado" aria-live="polite" hidden></p>
</section>
<div id="pln-resultados" class="pln-rejilla" hidden></div>
<script type="application/json" id="pln-indice"><?= json_encode($indice, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) ?></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const I = JSON.parse(document.getElementById('pln-indice').textContent);
  const q = document.getElementById('pln-q'), caja = document.getElementById('pln-resultados');
  const estado = document.getElementById('pln-estado'), contenido = document.getElementById('pln-contenido');
  // En un plan anterior la carrera se toma de su plan vigente y las coincidencias se muestran como «En los planes vigentes».
  const plan = Number(contenido.dataset.plan), carrera = I.carreras[Number(contenido.dataset.vigente)];
  const anterior = contenido.dataset.vigente !== contenido.dataset.plan;
  const biombos = [...contenido.querySelectorAll('details')];
  const base = <?= json_encode(url('planes/archivo/'), JSON_HEX_TAG) ?>;
  const limpio = (t) => t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  // Una misma asignatura se reconoce entre carreras por su nombre; «English 5» de una carrera es «Inglés 5» en las demás y «Cálculo 1» es «Cálculo I».
  const clave = (n) => limpio(n).replace(/^english (?=\d)/, 'ingles ').replace(/[^a-z0-9]+/g, ' ').trim().replace(/ ([123])$/, (_, d) => ' ' + 'i'.repeat(d));
  const grupos = new Map();
  for (const a of I.asignaturas) {
    const k = clave(a.n);
    if (!grupos.has(k)) grupos.set(k, {nombre: a.n, filas: []});
    grupos.get(k).filas.push(a);
  }
  // Los números romanos y los dígitos se comparan como palabra completa: «cálculo i» no debe traer «Cálculo III».
  const coincide = (nombre, palabras) => {
    const texto = clave(nombre) + ' ' + limpio(nombre), voces = texto.split(/[^a-z0-9]+/);
    return palabras.every((p) => /^(?:[ivx]+|\d+)$/.test(p) && palabras.length > 1 ? voces.includes(p) : texto.includes(p));
  };
  const nodo = (tag, clase, texto) => {
    const n = document.createElement(tag);
    if (clase) n.className = clase;
    if (texto !== undefined) n.textContent = texto;
    return n;
  };
  // Resalta cada palabra buscada sin perder los acentos del nombre.
  const resaltar = (destino, nombre, palabras) => {
    destino.replaceChildren();
    const plano = limpio(nombre), marca = new Array(nombre.length).fill(false);
    if (plano.length === nombre.length) {
      for (const p of palabras) for (let i = plano.indexOf(p); i >= 0; i = plano.indexOf(p, i + p.length)) marca.fill(true, i, i + p.length);
    }
    for (let i = 0; i < nombre.length;) {
      let j = i;
      while (j < nombre.length && marca[j] === marca[i]) j++;
      destino.append(marca[i] ? nodo('mark', '', nombre.slice(i, j)) : nombre.slice(i, j));
      i = j;
    }
  };
  const documento = ([tipo, id, titulo]) => {
    const t = I.tipos[tipo] || I.tipos.otro, a = nodo('a', 'pln-doc');
    a.dataset.tipo = tipo; a.href = base + id; a.target = '_blank'; a.rel = 'noopener';
    a.title = t.nombre + ': ' + titulo;
    a.setAttribute('aria-label', a.title + ' (PDF, se abre en otra pestaña)');
    a.innerHTML = t.icono; // SVG fijo de Planes::TIPOS
    return a;
  };
  // Un renglón por carrera: siglas, semestre e iconos de sus documentos.
  const enCarrera = (a, nombreBase) => {
    const c = I.carreras[a.p], f = nodo('div', 'pln-fila'), quien = nodo('div'), enlace = nodo('a', '', c.siglas);
    enlace.href = c.url + '?q=' + encodeURIComponent(q.value.trim()); enlace.title = c.nombre;
    quien.append(enlace, nodo('small', '', ' · Sem. ' + a.s + (a.o ? ' · Optativa' : '') + (a.n !== nombreBase ? ' · ' + a.n : '')));
    const docs = nodo('div', 'pln-docs');
    if (a.d.length) a.d.forEach((d) => docs.append(documento(d)));
    else docs.append(nodo('span', 'pln-sin', 'Sin documentos'));
    f.append(quien, docs);
    return f;
  };
  const filas = biombos.flatMap((b) => [...b.querySelectorAll('.pln-fila')].map((f) => {
    const n = f.querySelector('.pln-nombre');
    return {f, n, nombre: n.textContent, biombo: b};
  }));
  let abiertos = null; // biombos abiertos antes de empezar a buscar, para dejarlos igual al borrar la búsqueda

  const buscar = () => {
    const palabras = limpio(q.value).split(/[^a-z0-9]+/).filter(Boolean), activa = palabras.join('').length >= 2;
    const u = new URL(location.href);
    if (q.value.trim()) u.searchParams.set('q', q.value.trim()); else u.searchParams.delete('q');
    history.replaceState(null, '', u);
    contenido.querySelectorAll('.pln-tambien').forEach((x) => x.remove());
    caja.replaceChildren();
    if (!activa) {
      for (const x of filas) { x.f.hidden = false; x.n.textContent = x.nombre; }
      biombos.forEach((b) => { b.hidden = false; });
      if (abiertos) biombos.forEach((b) => { b.open = abiertos.has(b); });
      abiertos = null;
      estado.hidden = caja.hidden = true;
      contenido.hidden = false;
      return;
    }
    if (!abiertos) abiertos = new Set(biombos.filter((b) => b.open));
    let n = 0;
    for (const x of filas) {
      const si = coincide(x.nombre, palabras);
      x.f.hidden = !si;
      resaltar(x.n, x.nombre, si ? palabras : []);
      if (!si) continue;
      n++;
      const otras = (grupos.get(clave(x.nombre))?.filas || []).filter((a) => a.p !== plan);
      if (otras.length) {
        const t = nodo('div', 'pln-tambien');
        t.append(nodo('span', '', anterior ? 'En los planes vigentes' : 'También en'), ...otras.map((a) => enCarrera(a, x.nombre)));
        x.f.after(t);
      }
    }
    biombos.forEach((b) => { const hay = filas.some((x) => x.biombo === b && !x.f.hidden); b.hidden = !hay; b.open = hay; });
    contenido.hidden = n === 0;
    estado.hidden = false;
    if (n) {
      estado.textContent = n === 1 ? '1 asignatura encontrada en ' + carrera.siglas + '.' : n + ' asignaturas encontradas en ' + carrera.siglas + '.';
      caja.hidden = true;
      return;
    }
    // No está en esta carrera: se dice en cuáles sí.
    const fuera = [...grupos.values()].filter((g) => g.filas.some((a) => coincide(a.n, palabras)));
    estado.textContent = fuera.length ? (anterior ? 'No está en este plan; en los planes vigentes está en:' : 'No está en ' + carrera.nombre + '; sí está en:') : 'No hay asignaturas con ese nombre. Prueba con menos palabras.';
    caja.hidden = !fuera.length;
    for (const g of fuera) {
      const art = nodo('article', 'pln-resultado'), h = nodo('h2');
      resaltar(h, g.nombre, palabras);
      art.append(h, ...g.filas.map((a) => enCarrera(a, g.nombre)));
      caja.append(art);
    }
  };
  let espera;
  q.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(buscar, 80); });
  document.querySelectorAll('#pln-buscador .pln-todos').forEach((b) => b.addEventListener('click', () => {
    biombos.forEach((d) => { if (!d.hidden) d.open = b.dataset.abrir === '1'; });
  }));
  q.value = new URLSearchParams(location.search).get('q') || '';
  if (q.value) buscar();
});
</script>
