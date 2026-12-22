<?php
/** @var array $perfiles */
use App\Modules\Acreditaciones\Perfiles;
require __DIR__ . '/_estilos.php';
?>
<p class="acr-intro">Un perfil reúne lo que pide un organismo: la estructura de su marco, lo que se captura en su portal, sus formatos y su correspondencia con los criterios transversales del SEAES (Sistema de Evaluación y Acreditación de la Educación Superior).</p>
<div class="acr-rejilla">
<?php foreach ($perfiles as $k => $p): $r = Perfiles::resumen($p); ?>
  <a class="acr-tarjeta" href="<?= e(url('acreditaciones/marcos/' . $k)) ?>">
    <strong><?= e($p['siglas']) ?></strong>
    <small><?= e($p['organismo']) ?></small>
    <small><?= e($p['marco']) ?></small>
    <small><?= count($p['estructura']) ?> categorías · <?= (int) $r['total'] ?> <?= e(mb_strtolower($p['niveles'][1])) ?><?= $r['total'] === 1 ? '' : (str_ends_with($p['niveles'][1], 'r') ? 'es' : 's') ?> · <?= count($p['formatos']) ?> formatos</small>
  </a>
<?php endforeach; ?>
</div>
<p><a class="enlace" href="<?= e(url('acreditaciones/seaes')) ?>">Ver la alineación de los tres marcos con el SEAES</a></p>
