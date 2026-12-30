<?php
use App\Core\Auth;
use App\Modules\Eventos\Clasificacion;
$visitante = !empty($visitante);
$sinLeer = ['todo' => 0];
foreach ($items as $it) {
    if (!$it['leido'] && !$visitante && !$it['borrador'] && empty($it['vencido'])) { $sinLeer['todo']++; }
}
if (!$visitante) {
    $siglasProg = array_column($programas, 'siglas', 'id');
    $hayFiltro = $filtros['programa'] || $filtros['semestre'] || $filtros['tema'] !== '' || $filtros['categoria'] !== '' || $filtros['modalidad'] !== '';
}
?>
<?php include __DIR__ . '/_cintillo.php'; ?>

<div class="barra-acciones">
  <p class="texto-suave" style="margin:0">
    <?php if ($visitante): ?>Avisos públicos de la Facultad de Ingeniería.
    <?php elseif ($sinLeer['todo'] > 0): ?><strong style="color:var(--verde-700)"><?= (int) $sinLeer['todo'] ?> sin leer</strong> · avisos y eventos de la Facultad, agrupados por categoría.
    <?php else: ?>Avisos y eventos de la Facultad, agrupados por categoría. Estás al día.<?php endif; ?>
  </p>
  <?php if (!$visitante && $sinLeer['todo'] > 0): ?>
    <form method="post" action="<?= url('eventos/leidos') ?>" style="margin:0"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn btn-mini" type="submit">✓ Marcar todo como leído</button></form>
  <?php endif; ?>
  <div class="buscador" style="margin:0"><?= icono('buscar', 16) ?><input type="search" id="buscar-avisos" placeholder="Buscar avisos y eventos…" autocomplete="off" aria-label="Buscar avisos y eventos"></div>
</div>
<?php // «Mi expediente de formación integral» y «Evidencias por carrera» son pestañas del centro «avisos»; «Oficios» tiene su propia entrada. ?>

<?php if (!$visitante && $perfil['grupo'] === 'alumno' && !$preferencias['vigente']): ?>
  <form method="post" action="<?= url('eventos/preferencias') ?>" class="card ux-toolbar" style="margin-bottom:14px;background:#FFFBEB;flex-wrap:wrap">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><input type="hidden" name="volver" value="eventos">
    <?php foreach ($preferencias['temas'] as $t): ?><input type="hidden" name="temas[]" value="<?= e($t) ?>"><?php endforeach; ?>
    <?php if ($preferencias['notificar']): ?><input type="hidden" name="notificar" value="1"><?php endif; ?>
    <span><strong>¿En qué semestre estás este periodo (<?= e(Clasificacion::periodo()) ?>)?</strong> Así te mostramos los eventos que te tocan.</span>
    <select name="semestre" required><option value="">Elige…</option><?php for ($i = 1; $i <= Clasificacion::SEMESTRE_MAX; $i++): ?><option value="<?= $i ?>" <?= $preferencias['semestre'] === $i ? 'selected' : '' ?>><?= $i ?>.°</option><?php endfor; ?></select>
    <button class="btn btn-primario btn-mini" type="submit">Guardar</button>
  </form>
<?php endif; ?>

<?php if (!$visitante): ?>
  <details class="card" style="margin:0 0 16px" <?= $hayFiltro ? 'open' : '' ?>>
    <summary style="cursor:pointer;font-weight:600">Filtrar eventos por carrera, semestre, tema o modalidad</summary>
    <form method="get" action="<?= url('eventos') ?>" class="ux-toolbar" style="margin-top:10px;flex-wrap:wrap">
      <label>Ver<select name="ver"><option value="para_mi" <?= $filtros['ver'] === 'para_mi' ? 'selected' : '' ?>>Para mí</option><option value="todos" <?= $filtros['ver'] === 'todos' ? 'selected' : '' ?>>Todos</option></select></label>
      <label>Carrera<select name="programa"><option value="">Todas</option><?php foreach ($programas as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $filtros['programa'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['siglas']) ?></option><?php endforeach; ?></select></label>
      <label>Semestre<select name="semestre"><option value="">Todos</option><?php for ($i = 1; $i <= Clasificacion::SEMESTRE_MAX; $i++): ?><option value="<?= $i ?>" <?= $filtros['semestre'] === $i ? 'selected' : '' ?>><?= $i ?>.°</option><?php endfor; ?></select></label>
      <label>Tema<select name="tema"><option value="">Todos</option><?php foreach (Clasificacion::TEMAS as $k => $n): ?><option value="<?= e($k) ?>" <?= $filtros['tema'] === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
      <label>Formato<select name="categoria"><option value="">Todos</option><?php foreach ($categorias as $k => $n): ?><option value="<?= e($k) ?>" <?= $filtros['categoria'] === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
      <label>Modalidad<select name="modalidad"><option value="">Todas</option><?php foreach (Clasificacion::MODALIDADES as $k => $n): ?><option value="<?= e($k) ?>" <?= $filtros['modalidad'] === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
      <button class="btn btn-mini btn-primario" type="submit">Filtrar</button>
      <?php if ($hayFiltro): ?><a class="btn btn-mini" href="<?= url('eventos') ?>">Quitar filtros</a><?php endif; ?>
    </form>
  </details>
<?php endif; ?>

<?php foreach ($secciones as $clave => $sec): ?>
  <section class="seccion-area av-seccion" id="<?= e($clave) ?>">
    <h2 class="titulo-area"><?= e($sec['nombre']) ?> · <?= count($sec['items']) ?></h2>
    <div class="carrusel" tabindex="0" aria-label="Carrusel de <?= e($sec['nombre']) ?>">
      <?php foreach ($sec['items'] as $it): $ev = $it['tipo'] === 'evento' ? $it['dato'] : null; $pasado = !empty($it['vencido']);
          $nuevo = !$visitante && !$it['leido'] && !$pasado && !$it['borrador']; ?>
        <div class="av-tarjeta<?= $pasado ? ' pasado' : '' ?>" data-texto="<?= e(mb_strtolower($it['titulo'] . ' ' . $it['texto'] . ' ' . $it['origen'])) ?>">
          <a class="evento-card cat-<?= e($ev ? (string) $ev['categoria'] : $clave) ?><?= $nuevo ? ' no-leido' : '' ?>" href="<?= e(url($it['url'])) ?>">
            <span class="evento-card-fecha"><?= e(fecha_corta($ev ? $ev['inicio'] : $it['fecha'])) ?></span>
            <span class="grupo-chips" style="gap:4px">
              <?php if ($pasado): ?><span class="badge badge-vencido"><?= $ev ? 'Concluido' : 'Vencido' ?></span><?php endif; ?>
              <?php if ($nuevo): ?><span class="badge badge-nuevo">● Nuevo</span><?php endif; ?>
              <?php if ($it['importante'] && !$pasado): ?><span class="badge badge-importante">⭐ Importante</span><?php endif; ?>
              <?php if ($it['borrador']): ?><span class="badge badge-vencido">Borrador</span><?php endif; ?>
            </span>
            <strong class="evento-card-titulo"><?= e($it['titulo']) ?></strong>
            <span class="texto-suave evento-card-depto"><?= e($it['origen']) ?><?= $ev && $ev['lugar'] ? ' · ' . e($ev['lugar']) : '' ?><?= !empty($it['adjuntos']) ? ' · 📎 ' . (int) $it['adjuntos'] : '' ?></span>
            <?php if ($it['filtro'] !== 'examenes'): ?><span class="evento-card-desc"><?= e(mb_strimwidth(preg_replace('/\s+/', ' ', $it['texto']), 0, 110, '…')) ?></span><?php endif; ?>
          </a>
          <?php if ($ev && !$pasado && !$visitante): ?>
            <form method="post" action="<?= url('eventos/' . $ev['id'] . '/suscribir') ?>">
              <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><input type="hidden" name="volver" value="eventos">
              <button type="submit" class="btn btn-mini <?= $ev['suscrito'] ? '' : 'btn-primario' ?>"><?= $ev['suscrito'] ? '✓ En mi calendario' : '+ A mi calendario' ?></button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>
<div class="card" id="sin-resultados" <?= $items ? 'hidden' : '' ?>><p class="texto-suave" style="margin:0"><?= $items ? 'Nada coincide con tu búsqueda.' : ($visitante ? 'Por ahora no hay avisos públicos.' : 'No hay avisos ni eventos por ahora.') ?></p></div>

<?php if (!$visitante && ($puedeEmitir || $puedeEmitirComunicados || $gestionables || !empty($verEstadisticas))): ?>
<section class="seccion-area" style="margin-top:28px">
  <h2 class="titulo-area">Publicar y editar</h2>
  <div class="grupo-chips" style="margin-bottom:12px">
    <?php if ($puedeEmitir): ?><a class="btn btn-mini btn-primario" href="<?= url('eventos/nuevo') ?>">+ Publicar evento</a><?php endif; ?>
    <?php if (!empty($verEstadisticas)): ?><a class="btn btn-mini" href="<?= url('eventos/estadisticas') ?>">📊 Estadísticas</a><?php endif; ?>
  </div>
<?php if ($puedeEmitirComunicados): ?>
  <details class="card" style="margin:0 0 12px">
    <summary style="cursor:pointer;font-weight:700;color:var(--verde-900)">+ Publicar aviso oficial, convocatoria o exámenes</summary>
    <form method="post" action="<?= url('comunicados') ?>" class="formulario" style="margin-top:12px">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <label>Tipo<select name="clase"><option value="aviso">Aviso oficial</option><option value="convocatoria">Convocatoria</option><option value="examenes">Exámenes</option></select></label>
      <label>Título <span class="req">*</span><input type="text" name="titulo" required maxlength="180" placeholder="Ej. Exámenes definitivos 2026B"></label>
      <?php if (count($emisores) > 1): ?>
      <label>Emitir como<select name="depto_id"><?php foreach ($emisores as $em): ?><option value="<?= (int) $em['id'] ?>"><?= e($em['nombre']) ?></option><?php endforeach; ?></select></label>
      <?php endif; ?>
      <label>Dirigido a <span class="req">*</span><select name="destinatarios"><?php foreach (\App\Modules\Comunicados\Avisos::DESTINATARIOS as $k => $n): ?><option value="<?= e($k) ?>"><?= e($n) ?></option><?php endforeach; ?></select></label>
      <label>Alcance <span class="req">*</span>
        <select name="alcance" onchange="document.getElementById('carrera-select-wrapper').style.display = this.value === 'programa' ? 'block' : 'none'">
          <option value="todos">Todos los programas</option><option value="licenciatura">Solo Licenciatura</option><option value="posgrado">Solo Posgrado</option><option value="programa">Uno o varios programas específicos…</option>
        </select>
      </label>
      <fieldset id="carrera-select-wrapper" style="display:none;border:1px solid var(--gris-200);border-radius:6px;padding:8px 12px">
        <legend>Programas a los que aplica</legend>
        <?php foreach ($programas as $p): ?><label style="display:block;font-weight:400"><input type="checkbox" name="programas[]" value="<?= (int) $p['id'] ?>"> <?= e($p['siglas']) ?> · <?= e($p['nombre']) ?></label><?php endforeach; ?>
      </fieldset>
      <fieldset style="border:1px solid var(--gris-200);border-radius:6px;padding:8px 12px">
        <legend>Semestres (opcional, solo para alumnos)</legend>
        <label style="display:inline-block;font-weight:400;margin-right:14px">Desde <select name="semestre_min"><option value="">Cualquiera</option><?php for ($s = 1; $s <= \App\Modules\Eventos\Clasificacion::SEMESTRE_MAX; $s++): ?><option value="<?= $s ?>"><?= $s ?>.°</option><?php endfor; ?></select></label>
        <label style="display:inline-block;font-weight:400">Hasta <select name="semestre_max"><option value="">Cualquiera</option><?php for ($s = 1; $s <= \App\Modules\Eventos\Clasificacion::SEMESTRE_MAX; $s++): ?><option value="<?= $s ?>"><?= $s ?>.°</option><?php endfor; ?></select></label>
        <small class="ayuda-form">Para un solo semestre elige el mismo en ambos. No lo ven los alumnos que declararon otro semestre en su perfil; quienes no lo han declarado sí lo reciben.</small>
      </fieldset>
      <label>Contenido <span class="req">*</span><textarea name="contenido" rows="5" required></textarea></label>
      <label>Vigente hasta (opcional)<input type="date" name="vence_en"><small class="ayuda-form">Después de esta fecha pasa al archivo.</small></label>
      <label style="font-weight:400"><input type="checkbox" name="publico" value="1"> Se puede consultar sin iniciar sesión (página pública de avisos)</label>
      <label style="font-weight:400"><input type="checkbox" name="borrador" value="1"> Guardar como borrador para revisarlo y adjuntar archivos (PDF) antes de publicarlo</label>
      <div class="acciones-formulario"><button type="submit" class="btn btn-primario">Guardar</button></div>
    </form>
  </details>
<?php endif; ?>

  <?php if ($gestionables): ?>
    <details class="card">
      <summary style="cursor:pointer;font-weight:700;color:var(--verde-900)">Editar lo publicado · <?= count($gestionables) ?></summary>
      <ul class="av-editar">
        <?php foreach ($gestionables as $it): $esEvento = $it['tipo'] === 'evento'; ?>
          <li data-texto="<?= e(mb_strtolower($it['titulo'])) ?>">
            <span><?= e($it['titulo']) ?> <small class="texto-suave"><?= e(fecha_corta($esEvento ? $it['dato']['inicio'] : $it['fecha'])) ?></small></span>
            <a class="btn btn-mini" href="<?= e(url($esEvento ? $it['url'] . '/editar' : $it['url'])) ?>"><?= $esEvento ? 'Editar' : 'Administrar' ?></a>
          </li>
        <?php endforeach; ?>
      </ul>
    </details>
  <?php endif; ?>
</section>
<?php endif; ?>

<style>
.av-seccion .carrusel{align-items:stretch}
.av-tarjeta{flex:0 0 235px;display:flex;flex-direction:column;gap:6px;scroll-snap-align:start}
.av-tarjeta[hidden],.av-seccion[hidden],#sin-resultados[hidden]{display:none!important}
.av-tarjeta .evento-card{flex:1}
.av-tarjeta .btn{width:100%}
.av-tarjeta .badge{text-transform:none}
.av-tarjeta .grupo-chips:empty{display:none}
.av-tarjeta .no-leido{background:#f6fbf8;box-shadow:0 0 0 2px var(--verde-700,#2c6b4a)}
.av-tarjeta.pasado .evento-card{background:#f1f2f4;border-color:#dde1e5;border-top-color:#b6bcc4;color:#7b838d}
.av-tarjeta.pasado .evento-card-fecha,.av-tarjeta.pasado .evento-card-desc,.av-tarjeta.pasado .evento-card-depto{color:#8a94a0}
.cat-avisos{border-top-color:#1f4d36}.cat-convocatorias,.cat-convocatoria{border-top-color:#b54708}.cat-examenes{border-top-color:#1d4ed8}
.badge-nuevo{background:#fee4e2;color:#b42318;border-color:#fecdca}
.badge-vencido{background:#e4e7eb;color:#5f6875;border-color:#d0d5db}
.badge-importante{background:#fef3c7;color:#b45309;border-color:#fde68a}
.av-editar{list-style:none;margin:10px 0 0;padding:0}
.av-editar li{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:8px 0;border-top:1px solid var(--gris-100)}
</style>
<script>
(() => {
  const buscador = document.getElementById('buscar-avisos'), vacio = document.getElementById('sin-resultados');
  const secciones = document.querySelectorAll('.av-seccion');
  // En el teléfono las tarjetas van una debajo de otra: se ven tres y «Ver más» abre el resto. Al buscar se ven todas las que coinciden.
  secciones.forEach(sec => {
    const carrusel = sec.querySelector('.carrusel'), total = carrusel.children.length;
    if (total < 4) return;
    const mas = document.createElement('button');
    mas.type = 'button'; mas.className = 'btn btn-mini av-mas'; mas.textContent = `Ver las ${total}`;
    mas.addEventListener('click', () => { carrusel.classList.remove('resumida'); mas.hidden = true; carrusel.children[3].querySelector('a')?.focus(); });
    carrusel.classList.add('resumida'); carrusel.after(mas);
  });
  buscador.addEventListener('input', () => {
    const q = (buscador.value || '').trim().toLowerCase(); let total = 0;
    if (q) { document.querySelectorAll('.av-mas').forEach(b => b.hidden = true); document.querySelectorAll('.carrusel.resumida').forEach(c => c.classList.remove('resumida')); }
    secciones.forEach(sec => {
      let n = 0;
      sec.querySelectorAll('.av-tarjeta').forEach(t => { const ok = !q || t.dataset.texto.includes(q); t.hidden = !ok; if (ok) n++; });
      sec.hidden = n === 0; total += n;
    });
    if (secciones.length) vacio.hidden = total > 0;
  });
  // Al volver con «Atrás», el navegador mostraría la página guardada con las marcas viejas: se recarga.
  window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
})();
</script>
