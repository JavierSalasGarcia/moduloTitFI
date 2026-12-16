<?php /** Limpieza del HTML que se pega o se edita en el navegador (funciones `esc` y `limpiarPegado`). La comparten el editor de casos y la sesión proyectada; va dentro de un bloque de script. El servidor vuelve a limpiar con Services\Html. */ ?>
  const BLOQUES = new Set(['P','DIV','UL','OL','TABLE','H1','H2','H3','H4','H5','H6','BLOCKQUOTE','PRE','CENTER']);
  const DESCARTAR = new Set(['SCRIPT','STYLE','HEAD','TITLE','META','LINK','XML','OBJECT','IFRAME','SVG','IMG','CANVAS','NOSCRIPT','TEMPLATE']);
  const esc = s => s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
  // HTML de Word → HTML mínimo (el servidor lo vuelve a limpiar: esto solo mejora lo que se ve al pegar).
  function inline(n) {
    let s = '';
    n.childNodes.forEach(h => {
      if (h.nodeType === 3) { s += esc(h.nodeValue.replace(/ /g,' ').replace(/\s+/g,' ')); return; }
      if (h.nodeType !== 1 || DESCARTAR.has(h.tagName)) return;
      if (h.tagName === 'BR') { s += '<br>'; return; }
      if (BLOQUES.has(h.tagName)) { s += inline(h) + '<br>'; return; }
      let d = inline(h); if (!d.replace(/<[^>]*>/g,'').trim()) { s += d; return; }
      const st = (h.getAttribute('style') || '').toLowerCase();
      if (h.tagName === 'U' || st.includes('underline')) d = '<u>' + d + '</u>';
      if (h.tagName === 'I' || h.tagName === 'EM' || st.includes('italic')) d = '<i>' + d + '</i>';
      if (h.tagName === 'B' || h.tagName === 'STRONG' || /font-weight:\s*(bold|[6-9]00)/.test(st)) d = '<b>' + d + '</b>';
      s += d;
    });
    return s;
  }
  function bloques(n) {
    let out = '', pend = '';
    const vaciar = () => { if (pend.replace(/<[^>]*>/g,'').trim()) out += '<p>' + pend.trim() + '</p>'; pend = ''; };
    n.childNodes.forEach(h => {
      if (h.nodeType === 3) { pend += esc(h.nodeValue.replace(/ /g,' ').replace(/\s+/g,' ')); return; }
      if (h.nodeType !== 1 || DESCARTAR.has(h.tagName)) return;
      const t = h.tagName;
      if (t === 'UL' || t === 'OL') {
        vaciar(); let li = '';
        h.querySelectorAll(':scope > li').forEach(x => { const c = inline(x).trim(); if (c.replace(/<[^>]*>/g,'').trim()) li += '<li>' + c + '</li>'; });
        if (li) out += '<' + t.toLowerCase() + '>' + li + '</' + t.toLowerCase() + '>';
      } else if (t === 'TABLE') {
        vaciar(); let f = '';
        h.querySelectorAll('tr').forEach(tr => {
          if (tr.closest('table') !== h) return;
          let c = '';
          tr.querySelectorAll(':scope > td, :scope > th').forEach(td => {
            const tg = td.tagName.toLowerCase(); let at = '';
            ['colspan','rowspan'].forEach(a => { const v = parseInt(td.getAttribute(a), 10); if (v > 1) at += ' ' + a + '="' + Math.min(v, 30) + '"'; });
            c += '<' + tg + at + '>' + (bloques(td) || '') + '</' + tg + '>';
          });
          if (c) f += '<tr>' + c + '</tr>';
        });
        if (f) out += '<table><tbody>' + f + '</tbody></table>';
      } else if (BLOQUES.has(t)) {
        vaciar();
        if ([...h.children].some(x => BLOQUES.has(x.tagName))) out += bloques(h);
        else { const c = inline(h).trim(); if (c.replace(/<[^>]*>/g,'').trim()) out += /^H\d$/.test(t) ? '<p><b>' + c + '</b></p>' : '<p>' + c + '</p>'; }
      } else { pend += inline({childNodes: [h]}); }
    });
    vaciar(); return out;
  }
  function limpiarPegado(html) {
    const m = html.match(/<!--StartFragment-->([\s\S]*?)<!--EndFragment-->/);
    const doc = new DOMParser().parseFromString(m ? m[1] : html, 'text/html');
    return bloques(doc.body);
  }
