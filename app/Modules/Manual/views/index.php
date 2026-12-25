<?php
/** @var array $guias @var array $menu @var array $temas @var array $pdfs @var array $ver */
use App\Modules\Manual\{Manual, Markdown};
require __DIR__ . '/_estilos.php';
?>
<p class="man-intro">Este manual se arma con tu cuenta: muestra las guías de tus roles y, opción por opción, lo que hay en <strong>tu</strong> menú. Si una opción cambia de lugar, aquí aparece donde esté ahora.</p>

<?php if ($pdfs): ?>
<p class="man-intro">Descarga el manual completo en PDF (se guarda en tu dispositivo; siempre es la versión más reciente).</p>
<p><?php foreach ($pdfs as $rol => $nombre): ?><a class="btn" href="<?= e(url('manual/pdf/' . $rol) . '?v=' . ($ver[$rol] ?? '')) ?>" download="manual-traza-fi-<?= e($rol) ?>.pdf" rel="noopener">&#8681; Descargar manual en PDF · <?= e($nombre) ?></a> <?php endforeach; ?></p>
<?php endif; ?>

<?php if ($temas): ?>
<h2>Para empezar</h2>
<div class="man-rejilla">
  <?php foreach ($temas as $slug => $t): ?>
  <a class="man-tarjeta" href="<?= e(url('manual/tema/' . $slug)) ?>"><strong><?= e($t['titulo']) ?></strong><small><?= e($t['resumen']) ?></small></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($guias): ?>
<h2>Guías paso a paso</h2>
<p class="man-intro">Cada guía recorre una tarea completa, con la pantalla de cada paso.</p>
<div class="man-rejilla">
  <?php foreach ($guias as $g): ?>
  <a class="man-tarjeta" href="<?= e(url('manual/guia/' . $g['numero'])) ?>"><strong><?= e($g['titulo']) ?></strong><small><?= App\Core\Auth::tieneRol('admin') ? e($g['para']) . ' · ' : '' ?><?= (int) $g['pasos'] ?> pasos</small></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<h2>Tu menú, opción por opción</h2>
<?php foreach ($menu as $grupo => $g): ?>
<section>
  <h2 id="grupo-<?= e(strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $grupo))) ?>"><?= e($grupo) ?></h2>
  <?php if ($g['frase'] !== ''): ?><p class="man-intro"><?= e($g['frase']) ?></p><?php endif; ?>
  <?php foreach ($g['items'] as $i): ?>
  <article class="man-funcion">
    <h3><?= e($i['titulo']) ?></h3>
    <p class="man-donde">Dónde está: <span class="man-menu"><?= e(Manual::camino($i['ruta'])) ?></span></p>
    <?php if ($i['descripcion'] !== ''): ?><p><?= e($i['descripcion']) ?></p><?php endif; ?>
    <?= $i['nota'] !== '' ? Markdown::html($i['nota'], Manual::camino(...)) : '' /* Markdown::html escapa todo el texto */ ?>
    <p><a class="enlace" href="<?= e(url($i['ruta'])) ?>">Abrir «<?= e($i['titulo']) ?>»</a></p>
  </article>
  <?php endforeach; ?>
</section>
<?php endforeach; ?>
