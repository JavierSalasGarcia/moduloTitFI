<?php
/** Mis enlaces: enlaces personales con descripción, buscador y alta/edición al final. */
$grupos = [];
foreach ($enlaces as $en) {
    $grupos[$en['categoria'] !== '' ? $en['categoria'] : 'Sin categoría'][] = $en;
}
$categorias = array_values(array_filter(array_unique(array_column($enlaces, 'categoria'))));
$csrf = \App\Core\Auth::csrfToken();
?>
<div class="tarjeta">
  <div class="tarjeta-cuerpo">
    <div class="buscador-grande enl-buscador">
      <input type="search" id="enl-buscar" placeholder="Buscar por título, descripción, categoría o dirección…" autocomplete="off" aria-label="Buscar enlaces">
      <button type="button" class="btn" onclick="enlLimpiar()">Limpiar</button>
    </div>
    <p id="enl-conteo" class="texto-suave" style="margin: 0; font-size: 13px;" aria-live="polite"></p>
  </div>
</div>

<section class="tarjeta" style="margin-top: 20px;">
  <header class="tarjeta-cabecera" style="padding: 16px; border-bottom: 1px solid var(--gris-100);">
    <h2 style="margin: 0; font-size: 16px; color: var(--verde-900); display: flex; align-items: center; gap: 6px;"><?= icono('portafolio', 18) ?> Mis enlaces (<?= count($enlaces) ?>)</h2>
  </header>
  <div class="tarjeta-cuerpo" style="padding: 16px;">
    <?php foreach (array_unique(array_column($paraTodos ?? [], 'categoria')) as $cat): ?>
      <details class="enl-grupo" open>
        <summary><?= e($cat) ?> <span class="enl-num">(para toda la comunidad)</span></summary>
        <ul class="enl-lista">
          <?php foreach ($paraTodos as $en): if ($en['categoria'] !== $cat) { continue; } ?>
            <li class="enl-item" data-texto="<?= e(mb_strtolower($en['categoria'] . ' ' . $en['titulo'] . ' ' . $en['descripcion'] . ' ' . $en['url'])) ?>">
              <a class="enl-titulo" style="display: block;" href="<?= e($en['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($en['titulo']) ?></a>
              <div class="enl-desc" style="margin: 0 0 6px;"><?= e($en['descripcion']) ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      </details>
    <?php endforeach; ?>
    <?php if (!$enlaces): ?>
      <p class="texto-suave" style="text-align: center; padding: 20px 0;">Aún no tienes enlaces propios. Agrega el primero en «Agregar enlace», al final de la página.</p>
    <?php endif; ?>
    <?php foreach ($grupos as $cat => $lista): ?>
      <details class="enl-grupo" open>
        <summary><?= e($cat) ?> <span class="enl-num">(<?= count($lista) ?>)</span></summary>
        <ul class="enl-lista">
          <?php foreach ($lista as $en): ?>
            <li class="enl-item" data-texto="<?= e(mb_strtolower($en['categoria'] . ' ' . $en['titulo'] . ' ' . $en['descripcion'] . ' ' . $en['url'])) ?>">
              <div class="enl-fila">
                <a class="enl-titulo" href="<?= e($en['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($en['titulo']) ?></a>
                <div class="enl-acciones">
                  <button type="button" class="btn btn-mini" data-ver aria-expanded="false" aria-controls="enl-det-<?= (int) $en['id'] ?>" title="Ver detalles" aria-label="Ver detalles">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                  </button>
                  <button type="button" class="btn btn-mini" title="Editar" aria-label="Editar"
                          data-editar data-id="<?= (int) $en['id'] ?>" data-categoria="<?= e($en['categoria']) ?>" data-titulo="<?= e($en['titulo']) ?>" data-url="<?= e($en['url']) ?>" data-descripcion="<?= e((string) $en['descripcion']) ?>">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>
                  </button>
                </div>
              </div>
              <div class="enl-detalle" id="enl-det-<?= (int) $en['id'] ?>" hidden>
                <?php if ((string) $en['descripcion'] !== ''): ?><div class="enl-desc"><?= texto_enlazado($en['descripcion']) ?></div><?php endif; ?>
                <div class="enl-url monoespacio texto-suave"><?= e($en['url']) ?></div>
                <div class="enl-acciones">
                  <button type="button" class="btn btn-mini" data-copiar="<?= e($en['url']) ?>" title="Copiar enlace" aria-label="Copiar enlace">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                  </button>
                  <form method="POST" action="<?= url('enlaces/' . (int) $en['id'] . '/eliminar') ?>" onsubmit="return confirm('¿Eliminar este enlace de tu lista?');" style="display: inline;">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <button type="submit" class="btn btn-mini enl-borrar" title="Eliminar" aria-label="Eliminar">
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                    </button>
                  </form>
                </div>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      </details>
    <?php endforeach; ?>
    <p id="enl-vacio" class="texto-suave" style="display: none; text-align: center; padding: 16px 0;">Ningún enlace coincide con tu búsqueda.</p>
  </div>
</section>

<section class="tarjeta" id="enl-agregar" style="margin-top: 20px;">
  <header class="tarjeta-cabecera" style="padding: 16px; border-bottom: 1px solid var(--gris-100);">
    <h2 id="enl-form-titulo" style="margin: 0; font-size: 16px; color: var(--verde-900); display: flex; align-items: center; gap: 6px;"><?= icono('mas', 18) ?> <span>Agregar enlace</span></h2>
  </header>
  <div class="tarjeta-cuerpo" style="padding: 16px;">
    <form id="enl-form" method="POST" action="<?= url('enlaces') ?>" class="enl-form">
      <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
      <label>Título <span class="req">*</span>
        <input type="text" name="titulo" id="enl-f-titulo" required maxlength="160" placeholder="Ej: Formato de servicio social">
      </label>
      <label>Dirección (enlace completo) <span class="req">*</span>
        <input type="url" name="url" id="enl-f-url" required maxlength="1000" placeholder="https://…">
      </label>
      <label>Descripción
        <textarea name="descripcion" id="enl-f-desc" rows="3" maxlength="2000" placeholder="Para qué sirve; las palabras que escribas aquí te ayudarán a encontrarlo."></textarea>
      </label>
      <label>Categoría
        <select name="categoria" id="enl-f-cat">
          <option value="">Sin categoría</option>
          <?php foreach ($categorias as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
          <option value="__nueva__">＋ Crear una categoría nueva…</option>
        </select>
      </label>
      <label id="enl-nueva-cat" style="display: none;">Nombre de la nueva categoría
        <input type="text" name="categoria_nueva" id="enl-f-catnueva" maxlength="80" placeholder="Ej: Documentos compartidos, Sitios web">
      </label>
      <div class="enl-form-botones">
        <button type="submit" class="btn btn-primario" id="enl-f-enviar">Agregar enlace</button>
        <button type="button" class="btn" id="enl-f-cancelar" style="display: none;" onclick="enlCancelarEdicion()">Cancelar edición</button>
      </div>
    </form>
  </div>
</section>

<style>
.enl-buscador { display: flex; gap: 8px; margin-bottom: 8px; }
.enl-buscador input { flex: 1; padding: 10px; border: 1px solid var(--gris-100); border-radius: var(--radio); font-size: 14px; }
.enl-grupo { margin-bottom: 12px; }
.enl-grupo > summary { cursor: pointer; font-weight: bold; color: var(--oro-texto); text-transform: uppercase; font-size: 12px; letter-spacing: .5px; padding: 6px 0; }
.enl-num { font-weight: normal; color: var(--gris-600); }
.enl-lista { list-style: none; margin: 4px 0 0; padding: 0; display: grid; gap: 8px; }
.enl-item { border: 1px solid var(--gris-100); border-radius: var(--radio); padding: 6px 12px; background: #fafafa; }
.enl-fila { display: flex; gap: 12px; justify-content: space-between; align-items: center; }
.enl-detalle { border-top: 1px solid var(--gris-100); margin-top: 6px; padding-top: 6px; }
.enl-detalle .enl-acciones { justify-content: flex-end; margin-top: 6px; }
.enl-titulo { flex: 1; min-width: 0; font-weight: bold; font-size: 15px; overflow-wrap: anywhere; padding: 6px 0; }
.enl-desc { font-size: 13px; margin-top: 4px; overflow-wrap: anywhere; }
.enl-url { font-size: 11px; margin-top: 4px; overflow-wrap: anywhere; }
.enl-acciones { display: flex; gap: 6px; flex: none; }
.enl-acciones .btn { width: 32px; height: 32px; padding: 0; display: inline-flex; align-items: center; justify-content: center; }
.enl-borrar { border: 1px solid var(--error) !important; color: var(--error); background: none; }
.enl-form { display: grid; gap: 12px; max-width: 640px; }
.enl-form label { display: grid; gap: 4px; font-weight: bold; font-size: 13px; }
.enl-form input, .enl-form textarea, .enl-form select { width: 100%; padding: 8px; border: 1px solid var(--gris-100); border-radius: var(--radio); font-size: 14px; font-weight: normal; box-sizing: border-box; }
.enl-form-botones { display: flex; gap: 8px; flex-wrap: wrap; }
@media (max-width: 700px) {
  .enl-buscador { flex-direction: column; }
  .enl-buscador input, .enl-buscador .btn { min-height: 44px; }
  .enl-acciones .btn { width: 44px; height: 44px; }
  .enl-form input, .enl-form textarea, .enl-form select { font-size: 16px; min-height: 44px; }
  .enl-form-botones .btn { flex: 1; min-height: 44px; }
}
</style>

<script>
(function () {
  const buscar = document.getElementById('enl-buscar');
  const items = Array.from(document.querySelectorAll('.enl-item'));
  const conteo = document.getElementById('enl-conteo');

  function filtrar() {
    const q = buscar.value.trim().toLowerCase();
    let n = 0;
    items.forEach(li => {
      const ok = q === '' || li.dataset.texto.includes(q);
      li.style.display = ok ? '' : 'none';
      if (ok) n++;
    });
    document.querySelectorAll('.enl-grupo').forEach(g => {
      const visibles = g.querySelectorAll('.enl-item:not([style*="display: none"])').length;
      g.style.display = visibles ? '' : 'none';
      if (q !== '' && visibles) g.open = true;
    });
    document.getElementById('enl-vacio').style.display = (items.length && n === 0) ? 'block' : 'none';
    conteo.textContent = q === '' ? '' : n + ' resultado(s)';
  }
  buscar.addEventListener('input', filtrar);
  window.enlLimpiar = function () { buscar.value = ''; filtrar(); buscar.focus(); };

  document.querySelectorAll('[data-ver]').forEach(b => b.addEventListener('click', () => {
    const det = document.getElementById(b.getAttribute('aria-controls'));
    det.hidden = !det.hidden;
    b.setAttribute('aria-expanded', String(!det.hidden));
    b.title = det.hidden ? 'Ver detalles' : 'Ocultar detalles';
    b.setAttribute('aria-label', b.title);
  }));

  document.querySelectorAll('[data-copiar]').forEach(b => b.addEventListener('click', () => {
    navigator.clipboard.writeText(b.dataset.copiar).then(() => {
      const html = b.innerHTML;
      b.innerHTML = '<span style="font-weight:bold;color:var(--ok);">✓</span>';
      setTimeout(() => { b.innerHTML = html; }, 1500);
    });
  }));

  const form = document.getElementById('enl-form');
  const accionNueva = form.action;
  document.querySelectorAll('[data-editar]').forEach(b => b.addEventListener('click', () => {
    form.action = <?= json_js(url('enlaces')) ?> + '/' + b.dataset.id + '/editar';
    document.getElementById('enl-f-titulo').value = b.dataset.titulo;
    document.getElementById('enl-f-url').value = b.dataset.url;
    document.getElementById('enl-f-desc').value = b.dataset.descripcion;
    document.getElementById('enl-f-cat').value = b.dataset.categoria;
    enlCat();
    document.querySelector('#enl-form-titulo span').textContent = 'Editar enlace';
    document.getElementById('enl-f-enviar').textContent = 'Guardar cambios';
    document.getElementById('enl-f-cancelar').style.display = '';
    document.getElementById('enl-agregar').scrollIntoView({ behavior: 'smooth', block: 'start' });
    document.getElementById('enl-f-titulo').focus({ preventScroll: true });
  }));
  const selCat = document.getElementById('enl-f-cat');
  function enlCat() {
    const nueva = selCat.value === '__nueva__';
    document.getElementById('enl-nueva-cat').style.display = nueva ? '' : 'none';
    const t = document.getElementById('enl-f-catnueva');
    t.required = nueva;
    if (nueva) t.focus(); else t.value = '';
  }
  selCat.addEventListener('change', enlCat);
  window.enlCancelarEdicion = function () {
    form.reset();
    enlCat();
    form.action = accionNueva;
    document.querySelector('#enl-form-titulo span').textContent = 'Agregar enlace';
    document.getElementById('enl-f-enviar').textContent = 'Agregar enlace';
    document.getElementById('enl-f-cancelar').style.display = 'none';
  };
})();
</script>
