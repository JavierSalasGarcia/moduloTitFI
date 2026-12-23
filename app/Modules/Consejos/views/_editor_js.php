<?php /** Editor de solicitudes: pegado desde Word, herramientas, plantillas y menciones. Usa $plantillas y el formulario #form-asunto. */ ?>
<script>
(() => {
<?php include __DIR__ . '/_pegado_js.php'; ?>

  document.querySelectorAll('.cns-lienzo[data-herr]').forEach(ed => {
    ed.addEventListener('paste', ev => {
      const cd = ev.clipboardData; if (!cd) return;
      const html = cd.getData('text/html'); const txt = cd.getData('text/plain');
      ev.preventDefault();
      let limpio = html ? limpiarPegado(html) : '';
      if (!limpio.replace(/<[^>]*>/g,'').trim() && !/<table/.test(limpio)) limpio = txt.split(/\r?\n/).filter(l => l.trim()).map(l => '<p>' + esc(l.trim()) + '</p>').join('');
      if (ed.hasAttribute('data-solo-texto')) {
        const d = document.createElement('div'); d.innerHTML = limpio;
        limpio = [...d.querySelectorAll('p, li')].map(x => x.innerHTML.trim()).filter(Boolean).map(x => '<p>' + x + '</p>').join('');
      }
      document.execCommand('insertHTML', false, limpio);
    });
    ed.addEventListener('drop', e => e.preventDefault());
  });

  // Herramientas: negrita, cursiva, lista y tablas.
  const celdaActual = () => { const s = getSelection(); let n = s && s.anchorNode; while (n && n.nodeType !== 1) n = n.parentNode; return n ? n.closest('td,th') : null; };
  document.querySelectorAll('.cns-herr').forEach(b => b.addEventListener('mousedown', e => e.preventDefault()));
  document.querySelectorAll('[data-cmd]').forEach(btn => btn.addEventListener('click', () => {
    const cmd = btn.dataset.cmd, ed = btn.closest('.cns-herr').nextElementSibling;
    ed.focus();
    if (['bold','italic','insertUnorderedList','insertOrderedList'].includes(cmd)) { document.execCommand(cmd); return; }
    if (cmd === 'mencionar') { document.execCommand('insertText', false, '@'); return; }
    if (cmd === 'tabla') {
      const f = parseInt(prompt('¿Cuántas filas?', '3'), 10), c = parseInt(prompt('¿Cuántas columnas?', '3'), 10);
      if (!(f > 0 && c > 0)) return;
      let t = '<table><tbody>'; for (let i = 0; i < Math.min(f, 40); i++) { t += '<tr>'; for (let j = 0; j < Math.min(c, 12); j++) t += '<td><br></td>'; t += '</tr>'; }
      document.execCommand('insertHTML', false, t + '</tbody></table><p><br></p>'); return;
    }
    const td = celdaActual(); if (!td || !ed.contains(td)) { alert('Haz clic dentro de una celda de la tabla.'); return; }
    const tr = td.parentElement, tabla = td.closest('table'), idx = [...tr.children].indexOf(td);
    if (cmd === 'fila+') { const n = tr.cloneNode(true); n.querySelectorAll('td,th').forEach(x => { x.innerHTML = '<br>'; x.removeAttribute('rowspan'); }); tr.after(n); }
    else if (cmd === 'fila-') { if (tabla.rows.length > 1) tr.remove(); else tabla.remove(); }
    else if (cmd === 'col+') { [...tabla.rows].forEach(r => { const c = r.insertCell(Math.min(idx + 1, r.cells.length)); c.innerHTML = '<br>'; }); }
    else if (cmd === 'col-') { [...tabla.rows].forEach(r => { if (r.cells.length > 1 && r.cells[idx]) r.deleteCell(idx); }); }
    else if (cmd === 'tabla-') { if (confirm('¿Borrar toda la tabla?')) tabla.remove(); }
  }));

  // Plantillas de solicitud por tipo de trámite.
  const PLANTILLAS = <?= json_encode($plantillas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const selPl = document.getElementById('plantilla');
  if (selPl) selPl.addEventListener('change', () => {
    const p = PLANTILLAS[selPl.value]; if (!p) return;
    const sol = document.getElementById('ed-solicitud'), ant = document.getElementById('ed-antecedentes');
    if ((sol.textContent.trim() || (ant && ant.textContent.trim())) && !confirm('Esto reemplaza la solicitud y los antecedentes que ya escribiste. ¿Continuar?')) { selPl.value = ''; return; }
    sol.innerHTML = p.solicitud; if (ant) ant.innerHTML = p.antecedentes; sol.focus();
    const gs = document.getElementById('grupo-sel'); if (gs && p.grupo) gs.value = p.grupo;
    const cl = document.getElementById('plantilla-clave'); if (cl) cl.value = p.clave;
  });

  // Al enviar, el contenido de los lienzos viaja en campos ocultos.
  const form = document.getElementById('form-asunto');
  form.addEventListener('submit', ev => {
    const antEd = document.getElementById('ed-antecedentes');
    const pend = (document.getElementById('ed-solicitud').textContent + ' ' + (antEd ? antEd.textContent : '')).match(/\[[^\]]{2,60}\]/g);
    if (pend && !confirm('Aún hay datos entre corchetes sin llenar: ' + pend.slice(0, 3).join(', ') + (pend.length > 3 ? '…' : '') + '\n¿Guardar así?')) { ev.preventDefault(); return; }
    document.getElementById('in-solicitud').value = document.getElementById('ed-solicitud').innerHTML;
    if (antEd) document.getElementById('in-antecedentes').value = antEd.innerHTML;
  });

  // Menciones con @ en la solicitud y en los antecedentes: suman a la persona a «Profesores mencionados».
  document.addEventListener('DOMContentLoaded', () => {
    const sel = document.getElementById('personas');
    if (!sel || !window.SelectorPersonas) return;
    ['ed-solicitud', 'ed-antecedentes'].map(i => document.getElementById(i)).filter(Boolean).forEach(l => SelectorPersonas.mencionar(l, sel));
  });
})();
</script>
