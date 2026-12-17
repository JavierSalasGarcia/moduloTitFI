<?php
/** Buscador de asignaturas entre todas las carreras. Recibe $planes e $indice. El contenido con id «pln-contenido» se oculta mientras hay búsqueda. */
use App\Modules\Planes\Planes;
$presentes = array_flip($plnTipos); // de _estilos.php
?>
<section class="tarjeta pln-buscador" id="pln-buscador" role="search" aria-label="Buscar asignaturas">
  <label class="pln-rotulo" for="pln-q">Busca una asignatura en todas las carreras</label>
  <input type="search" id="pln-q" autocomplete="off" maxlength="80" placeholder="Busca una asignatura (ej. cálculo, robótica)" aria-controls="pln-resultados">
  <div class="pln-filtros-fila">
    <div class="pln-filtros" role="group" aria-label="Filtrar por carrera" data-filtro="carrera"><span>Carrera</span>
    <?php foreach ($planes as $p): ?><button type="button" class="pln-chip" aria-pressed="false" data-valor="<?= (int) $p['id'] ?>" title="<?= e($p['nombre']) ?>"><?= e($p['siglas']) ?></button><?php endforeach; ?>
    </div>
    <?php if (count($presentes) > 1): ?>
    <div class="pln-filtros" role="group" aria-label="Filtrar por documento" data-filtro="tipo"><span>Con</span>
    <?php foreach (Planes::TIPOS as $tipo => $t): if (isset($presentes[$tipo])): ?><button type="button" class="pln-chip" aria-pressed="false" data-valor="<?= e($tipo) ?>" title="<?= e($t[0]) ?>"><?= Planes::icono($tipo) ?><?= e($t[1]) ?></button><?php endif; endforeach; ?>
    </div>
    <?php endif; ?>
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
  const base = <?= json_encode(url('planes/archivo/'), JSON_HEX_TAG) ?>;
  const limpio = (t) => t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  // Una misma asignatura se agrupa entre carreras por su nombre; «English 5» de una carrera es «Inglés 5» en las demás.
  const clave = (n) => limpio(n).replace(/^english (?=\d)/, 'ingles ').replace(/[^a-z0-9]+/g, ' ').trim();
  const grupos = new Map();
  for (const a of I.asignaturas) {
    const k = clave(a.n);
    if (!grupos.has(k)) grupos.set(k, {nombre: a.n, texto: '', filas: []});
    const g = grupos.get(k);
    if (/^english \d/i.test(g.nombre)) g.nombre = a.n;
    g.texto += ' ' + k + ' ' + limpio(a.n);
    g.filas.push(a);
  }
  const lista = [...grupos.entries()].sort((x, y) => x[0].localeCompare(y[0], 'es', {numeric: true}));
  const filtros = {carrera: new Set(), tipo: new Set()};

  const nodo = (tag, clase, texto) => {
    const n = document.createElement(tag);
    if (clase) n.className = clase;
    if (texto !== undefined) n.textContent = texto;
    return n;
  };
  // Resalta cada palabra buscada sin perder los acentos del nombre. Si al quitar acentos cambia la longitud, no se resalta.
  const resaltar = (destino, nombre, palabras) => {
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
  const tarjeta = (g, filas, palabras) => {
    const art = nodo('article', 'pln-resultado'), h = nodo('h2');
    resaltar(h, g.nombre, palabras);
    h.append(nodo('small', '', filas.length === 1 ? '1 carrera' : filas.length + ' carreras'));
    art.append(h);
    for (const a of filas) {
      const c = I.carreras[a.p], f = nodo('div', 'pln-fila'), quien = nodo('div'), enlace = nodo('a', '', c.siglas);
      enlace.href = c.url; enlace.title = c.nombre;
      const detalle = ' · Sem. ' + a.s + (a.o ? ' · Optativa' : '') + (a.n !== g.nombre ? ' · ' + a.n : '');
      quien.append(enlace, nodo('small', '', detalle));
      const docs = nodo('div', 'pln-docs');
      if (a.d.length) a.d.forEach((d) => docs.append(documento(d)));
      else docs.append(nodo('span', 'pln-sin', 'Sin documentos'));
      f.append(quien, docs);
      art.append(f);
    }
    return art;
  };
  const buscar = () => {
    const palabras = limpio(q.value).split(/[^a-z0-9]+/).filter(Boolean);
    const activa = palabras.join('').length >= 2 || (!palabras.length && (filtros.carrera.size || filtros.tipo.size));
    caja.hidden = estado.hidden = !activa;
    if (contenido) contenido.hidden = !!activa;
    const u = new URL(location.href);
    if (q.value.trim()) u.searchParams.set('q', q.value.trim()); else u.searchParams.delete('q');
    history.replaceState(null, '', u);
    caja.replaceChildren();
    if (!activa) return;
    const puntaje = (k) => palabras.length && k === palabras.join(' ') ? 0 : palabras.length && k.startsWith(palabras[0]) ? 1 : 2;
    const hallados = [];
    for (const [k, g] of lista) {
      // Los números romanos y los dígitos se comparan como palabra completa: «cálculo i» no debe traer solo «Cálculo III».
      const voces = g.texto.split(/[^a-z0-9]+/);
      if (!palabras.every((p) => /^(?:[ivx]+|\d+)$/.test(p) ? voces.includes(p) || (palabras.length === 1 && g.texto.includes(p)) : g.texto.includes(p))) continue;
      const filas = g.filas.filter((a) => (!filtros.carrera.size || filtros.carrera.has(String(a.p))) &&
        [...filtros.tipo].every((t) => a.d.some((d) => d[0] === t)));
      if (filas.length) hallados.push([k, g, filas]);
    }
    hallados.sort((x, y) => puntaje(x[0]) - puntaje(y[0]));
    estado.textContent = hallados.length ? (hallados.length === 1 ? '1 asignatura encontrada.' : hallados.length + ' asignaturas encontradas.')
      : 'No hay asignaturas con esos datos. Prueba con menos palabras o quita algún filtro.';
    caja.append(...hallados.map(([, g, filas]) => tarjeta(g, filas, palabras)));
  };
  let espera;
  q.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(buscar, 80); });
  document.querySelectorAll('#pln-buscador [data-filtro] .pln-chip').forEach((b) => b.addEventListener('click', () => {
    const s = filtros[b.closest('[data-filtro]').dataset.filtro], v = b.dataset.valor;
    s.has(v) ? s.delete(v) : s.add(v);
    b.setAttribute('aria-pressed', String(s.has(v)));
    buscar();
  }));
  q.value = new URLSearchParams(location.search).get('q') || '';
  if (q.value) buscar();
});
</script>
