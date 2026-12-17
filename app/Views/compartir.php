<?php
/**
 * Botón «Compartir» del pie de página (lo incluye identidad_pie.php y el layout del plan). Abre el menú de compartir del
 * dispositivo (WhatsApp, correo, Teams…) con el enlace de la página; donde el navegador no lo tiene, ofrece un menú propio.
 * Se comparte solo la dirección de la página y, si la hay, la búsqueda «q»; nunca otros parámetros.
 * No aparece en páginas a las que se entra con una clave personal en la dirección (firmas, revisiones, registros, asistencia):
 * compartirlas daría acceso a otra persona.
 */
$rutaCompartir = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$conClave = preg_match('#/(t|s|dictamen|asistir|trazo|archivo)/[^/]+#', $rutaCompartir) === 1;
foreach (explode('/', $rutaCompartir) as $segmento) {
    if (strlen($segmento) >= 20 && preg_match('/^[A-Za-z0-9_-]+$/', $segmento) && preg_match('/\d/', $segmento)) {
        $conClave = true;
    }
}
if ($conClave || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    return;
}
?>
<div class="compartir">
  <button type="button" class="compartir-boton" aria-haspopup="true" aria-expanded="false" title="Compartir el enlace de esta página">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg>
    <span>Compartir</span>
  </button>
  <div class="compartir-menu" role="menu" hidden>
    <a role="menuitem" data-red="whatsapp" target="_blank" rel="noopener noreferrer">WhatsApp</a>
    <a role="menuitem" data-red="telegram" target="_blank" rel="noopener noreferrer">Telegram</a>
    <a role="menuitem" data-red="correo">Correo</a>
    <a role="menuitem" data-red="facebook" target="_blank" rel="noopener noreferrer">Facebook</a>
    <a role="menuitem" data-red="x" target="_blank" rel="noopener noreferrer">X</a>
    <button type="button" role="menuitem" data-red="copiar">Copiar enlace</button>
  </div>
  <p class="compartir-aviso" aria-live="polite"></p>
</div>
<style>
.compartir{position:relative;display:flex;flex-direction:column;align-items:center;margin:14px auto 8px;font-family:inherit}
.compartir-boton{display:inline-flex;align-items:center;gap:6px;min-height:40px;padding:6px 16px;border:1px solid #c9d3cc;border-radius:20px;background:#fff;color:#1f4d36;font:inherit;font-size:14px;font-weight:600;cursor:pointer}
.compartir-boton:hover,.compartir-boton:focus-visible{border-color:#1f4d36;background:#eef4f0}
.compartir-menu{position:absolute;bottom:calc(100% + 6px);z-index:50;display:flex;flex-direction:column;min-width:190px;padding:6px;background:#fff;border:1px solid #c9d3cc;border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.14)}
.compartir-menu[hidden]{display:none}
.compartir-menu a,.compartir-menu button{display:block;width:100%;padding:10px 12px;border:0;border-radius:6px;background:none;color:#1d2b23;font:inherit;font-size:14px;text-align:left;text-decoration:none;cursor:pointer}
.compartir-menu a:hover,.compartir-menu a:focus-visible,.compartir-menu button:hover,.compartir-menu button:focus-visible{background:#eef4f0}
.compartir-aviso{min-height:1em;margin:4px 0 0;font-size:12px;color:#5b6b61}
@media print{.compartir{display:none}}
</style>
<script>
(() => {
  const caja = document.currentScript.previousElementSibling.previousElementSibling;
  const boton = caja.querySelector('.compartir-boton'), menu = caja.querySelector('.compartir-menu'), aviso = caja.querySelector('.compartir-aviso');
  const enlace = () => {
    const u = new URL(location.href), q = u.searchParams.get('q');
    u.search = q ? '?' + new URLSearchParams({q}) : '';
    u.hash = '';
    return u.toString();
  };
  const titulo = () => document.title.replace(/\s*·\s*Traza FI\s*$/, '') + ' · Traza FI';
  const cerrar = () => { menu.hidden = true; boton.setAttribute('aria-expanded', 'false'); };
  const abrirMenu = () => {
    const u = encodeURIComponent(enlace()), t = encodeURIComponent(titulo());
    const destinos = {
      whatsapp: 'https://wa.me/?text=' + t + '%20' + u,
      telegram: 'https://t.me/share/url?url=' + u + '&text=' + t,
      correo: 'mailto:?subject=' + t + '&body=' + u,
      facebook: 'https://www.facebook.com/sharer/sharer.php?u=' + u,
      x: 'https://x.com/intent/post?url=' + u + '&text=' + t,
    };
    menu.querySelectorAll('a[data-red]').forEach((a) => { a.href = destinos[a.dataset.red]; });
    menu.hidden = false;
    boton.setAttribute('aria-expanded', 'true');
    menu.querySelector('[role=menuitem]').focus();
  };
  boton.addEventListener('click', async () => {
    if (!menu.hidden) return cerrar();
    if (navigator.share) {
      try { await navigator.share({title: titulo(), url: enlace()}); return; }
      catch (e) { if (e.name === 'AbortError') return; }
    }
    abrirMenu();
  });
  menu.addEventListener('click', async (e) => {
    const op = e.target.closest('[data-red]');
    if (!op) return;
    if (op.dataset.red === 'copiar') {
      try { await navigator.clipboard.writeText(enlace()); aviso.textContent = 'Enlace copiado.'; }
      catch { window.prompt('Copia el enlace:', enlace()); }
      setTimeout(() => { aviso.textContent = ''; }, 2500);
    }
    cerrar();
  });
  document.addEventListener('click', (e) => { if (!caja.contains(e.target)) cerrar(); });
  caja.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !menu.hidden) { cerrar(); boton.focus(); } });
})();
</script>
