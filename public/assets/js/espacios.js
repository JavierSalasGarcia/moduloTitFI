/* Auditorios y salas: detalle de cada ocupación y selección de horas arrastrando con el dedo (docs/ESPACIOS.md). */
(() => {
  const linea = document.getElementById('esp-linea');
  if (!linea) return;
  const abrir = (id) => { const d = document.getElementById('esp-d' + id); if (d && d.showModal) d.showModal(); };
  document.querySelectorAll('.esp dialog').forEach((d) => d.addEventListener('click', (e) => { if (e.target === d) d.close(); }));

  const editable = linea.classList.contains('esp-editable');
  // Día sin labores del Calendario Escolar: las horas libres no se eligen; tocarlas resalta el motivo.
  const sinLabores = linea.dataset.sinLabores || '';
  const avisoSinLabores = document.querySelector('.esp-sin-labores-aviso');
  linea.addEventListener('click', (e) => {
    if (sinLabores && e.target.closest('.esp-libre') && avisoSinLabores) {
      avisoSinLabores.classList.remove('destello'); void avisoSinLabores.offsetWidth; avisoSinLabores.classList.add('destello');
      avisoSinLabores.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    const bloque = e.target.closest('.esp-bloque');
    // En una ocupación propia el toque lo resuelve el arrastre; aquí solo el botón del tipo y las ajenas.
    if (bloque && (e.target.closest('.esp-tipo') || !editable || !bloque.classList.contains('mio'))) abrir(bloque.dataset.id);
  });
  if (!editable) return;

  const total = Number(linea.dataset.total);
  const inicio = Number(linea.dataset.inicio); // minutos desde la medianoche
  const hora = (i) => { const m = inicio + i * 30; return String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0'); };
  const libres = new Set(sinLabores ? [] : [...linea.querySelectorAll('.esp-libre')].map((c) => Number(c.dataset.i)));
  const forma = document.getElementById('esp-forma');
  const barra = document.getElementById('esp-liberar');
  let marca = null, gesto = null;

  const indice = (y) => {
    const primero = linea.getBoundingClientRect().top + parseFloat(getComputedStyle(linea).paddingTop);
    const alto = parseFloat(getComputedStyle(linea).gridAutoRows);
    return Math.max(0, Math.min(total - 1, Math.floor((y - primero) / alto)));
  };
  const pintar = (a, b, liberar) => {
    if (!marca) { marca = document.createElement('div'); linea.appendChild(marca); }
    marca.className = 'esp-marca' + (liberar ? ' liberar' : '');
    marca.style.gridRow = (a + 1) + ' / ' + (b + 2);
    const x = document.createElement('button');
    x.type = 'button'; x.className = 'esp-quitar'; x.textContent = '×';
    x.setAttribute('aria-label', liberar ? 'No liberar' : 'Borrar las horas elegidas');
    x.addEventListener('click', liberar ? quitarMarca : borrar);
    marca.replaceChildren((liberar ? 'Liberar ' : '') + hora(a) + ' – ' + hora(b + 1), x);
  };
  const quitarMarca = () => { if (marca) { marca.remove(); marca = null; } if (barra) barra.hidden = true; };
  // Deshacer la selección: quita la marca del día y vacía las horas del formulario (lo demás que se haya escrito se conserva).
  const boton = document.getElementById('esp-borrar');
  const verBoton = () => { if (boton) boton.hidden = !(forma.elements.inicio.value || forma.elements.fin.value); };
  const borrar = () => {
    quitarMarca();
    if (!forma) return;
    forma.elements.inicio.value = ''; forma.elements.fin.value = '';
    verBoton();
  };
  if (boton) boton.addEventListener('click', borrar);
  document.addEventListener('keydown', (e) => { const suprimir = e.key === 'Delete' && !e.target.closest('input, textarea, select, [contenteditable]'); if ((e.key === 'Escape' || suprimir) && marca && !gesto && !document.querySelector('.esp dialog[open]')) { if (marca.classList.contains('liberar')) quitarMarca(); else borrar(); } });

  // Con el dedo, deslizar desplaza la página: solo se elige después de mantener presionado (con ratón o lápiz, de inmediato).
  const ESPERA = 400, TOLERANCIA = 10;
  let espera = null;
  const soltarEspera = () => { if (espera) { clearTimeout(espera.reloj); espera = null; } };
  const empezar = (g, puntero) => {
    gesto = g;
    quitarMarca();
    pintar(g.a, g.a, g.modo === 'liberar');
    try { linea.setPointerCapture(puntero); } catch (e) { /* el puntero ya no está */ }
  };

  linea.addEventListener('pointerdown', (e) => {
    if (e.button !== 0 || e.target.closest('.esp-tipo, .esp-quitar')) return;
    soltarEspera();
    const i = indice(e.clientY);
    let nuevo = null;
    const bloque = e.target.closest('.esp-bloque');
    if (bloque) {
      if (!bloque.classList.contains('mio')) return;
      nuevo = { modo: 'liberar', a: i, b: i, min: Number(bloque.dataset.desde), max: Number(bloque.dataset.hasta) - 1, id: bloque.dataset.id, y: e.clientY, movido: false };
    } else if (libres.has(i)) {
      let min = i, max = i;
      while (libres.has(min - 1)) min--;
      while (libres.has(max + 1)) max++;
      nuevo = { modo: 'apartar', a: i, b: i, min, max, y: e.clientY, movido: false };
    } else return;
    if (!nuevo) return;
    if (e.pointerType === 'touch') {
      const puntero = e.pointerId;
      espera = { x: e.clientX, y: e.clientY, bloque: bloque ? nuevo.id : null, reloj: setTimeout(() => {
        espera = null;
        nuevo.sostenido = true;
        empezar(nuevo, puntero);
        if (navigator.vibrate) navigator.vibrate(15);
      }, ESPERA) };
      return;
    }
    if (nuevo.modo === 'apartar') empezar(nuevo, e.pointerId); else { quitarMarca(); gesto = nuevo; try { linea.setPointerCapture(e.pointerId); } catch (x) { /* sin captura */ } }
    e.preventDefault();
  });
  // Ya elegido con el dedo, arrastrar extiende la selección en lugar de desplazar la página.
  linea.addEventListener('touchmove', (e) => { if (gesto && e.cancelable) e.preventDefault(); }, { passive: false });
  linea.addEventListener('contextmenu', (e) => { if (gesto || espera) e.preventDefault(); });
  window.addEventListener('scroll', soltarEspera, { passive: true });
  linea.addEventListener('pointermove', (e) => {
    if (espera && Math.hypot(e.clientX - espera.x, e.clientY - espera.y) > TOLERANCIA) soltarEspera();
    if (!gesto) return;
    if (Math.abs(e.clientY - gesto.y) > 8) gesto.movido = true;
    if (gesto.modo === 'liberar' && !gesto.movido && !gesto.sostenido) return;
    gesto.b = Math.max(gesto.min, Math.min(gesto.max, indice(e.clientY)));
    pintar(Math.min(gesto.a, gesto.b), Math.max(gesto.a, gesto.b), gesto.modo === 'liberar');
  });
  linea.addEventListener('pointercancel', () => { soltarEspera(); if (gesto) { gesto = null; quitarMarca(); } });
  linea.addEventListener('pointerup', () => {
    if (espera) {   // toque corto: en una ocupación propia abre su detalle; en una hora libre no hace nada
      const propio = espera.bloque;
      soltarEspera();
      if (propio) abrir(propio);
      return;
    }
    if (!gesto) return;
    const g = gesto; gesto = null;
    const a = Math.min(g.a, g.b), b = Math.max(g.a, g.b);
    if (g.modo === 'liberar') {
      if (!g.movido && !g.sostenido) { abrir(g.id); return; }
      barra.querySelector('form').action = barra.dataset.accion.replace('__ID__', g.id);
      barra.querySelector('[name=desde]').value = hora(a);
      barra.querySelector('[name=hasta]').value = hora(b + 1);
      barra.querySelector('strong').textContent = hora(a) + ' – ' + hora(b + 1);
      barra.hidden = false;
      return;
    }
    if (!forma) return;
    forma.elements.inicio.value = hora(a);
    forma.elements.fin.value = hora(b + 1);
    verBoton();
    if (g.movido) document.getElementById('esp-nueva').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  });
  if (barra) barra.querySelector('[data-cancelar]').addEventListener('click', quitarMarca);

  if (!forma) return;
  // Elegir las horas en las listas también marca el calendario.
  const marcar = () => {
    const i = forma.elements.inicio.selectedIndex - 1, f = forma.elements.fin.selectedIndex - 1;
    if (i >= 0 && f >= i) pintar(i, f, false); else quitarMarca();
    verBoton();
  };
  forma.elements.inicio.addEventListener('change', marcar);
  forma.elements.fin.addEventListener('change', marcar);
  const tipo = forma.elements.tipo, programa = document.getElementById('esp-programa');
  const verPrograma = () => { const s = tipo.value === 'examen'; programa.hidden = !s; programa.querySelector('select').required = s; };
  tipo.addEventListener('change', verPrograma); verPrograma();
  forma.elements.evento_id.addEventListener('change', (e) => {
    const o = e.target.selectedOptions[0];
    if (o && o.dataset.titulo && !forma.elements.descripcion.value.trim()) forma.elements.descripcion.value = o.dataset.titulo;
  });
  forma.addEventListener('submit', (e) => {
    if (forma.elements.fin.value <= forma.elements.inicio.value) { e.preventDefault(); alert('La hora de término debe ser posterior a la de inicio.'); }
  });
})();
