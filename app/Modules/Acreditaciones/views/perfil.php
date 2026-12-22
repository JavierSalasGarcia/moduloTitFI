<?php
/** @var array $p */
use App\Modules\Acreditaciones\Perfiles;
require __DIR__ . '/_estilos.php';
$r = Perfiles::resumen($p);
$grupo = '';
?>
<p class="acr-intro"><strong><?= e($p['organismo']) ?></strong>. <?= e($p['marco']) ?> (<?= e($p['version']) ?>). Aplica a: <?= e(mb_strtolower(mb_substr($p['aplica'], 0, 1)) . mb_substr($p['aplica'], 1)) ?>.</p>
<p><a class="enlace" href="<?= e(url('acreditaciones/marcos')) ?>">Todos los marcos</a></p>

<h2>Estructura</h2>
<p class="acr-intro"><?= count($p['estructura']) ?> categorías y <?= (int) $r['total'] ?> elementos que se evalúan. Las etiquetas indican los criterios transversales del SEAES que cada uno atiende, según <?= e(mb_strtolower(mb_substr($p['seaes_fuente'], 0, 1)) . mb_substr($p['seaes_fuente'], 1)) ?>.</p>
<?php foreach ($p['estructura'] as $c): ?>
  <?php if (!empty($c['grupo']) && $c['grupo'] !== $grupo): $grupo = $c['grupo']; ?><p class="acr-grupo"><?= e($grupo) ?></p><?php endif; ?>
  <h3 class="acr-cat"><?= e($c['num']) ?>. <?= e($c['nombre']) ?></h3>
  <div class="acr-desliza"><table class="acr-tabla">
    <thead><tr><th><?= e($p['niveles'][1]) ?></th><th>Nombre</th><th>SEAES</th><th>Formatos</th></tr></thead>
    <tbody>
    <?php foreach ($c['hijos'] as $h): ?>
      <tr>
        <td class="acr-num"><?= e($h['num']) ?></td>
        <td><?= e($h['nombre']) ?><?= isset($h['estandares']) ? ' <span class="acr-chip gris">' . (int) $h['estandares'] . ((int) $h['estandares'] === 1 ? ' estándar' : ' estándares') . '</span>' : '' ?></td>
        <td><?php foreach ($h['seaes'] as $s): ?><span class="acr-chip" title="<?= e(Perfiles::SEAES[$s] ?? $s) ?>"><?= e(Perfiles::SEAES[$s] ?? $s) ?></span><?php endforeach; ?></td>
        <td><?php foreach ($h['formatos'] as $f): ?><span class="acr-chip gris"><?= e($f) ?></span><?php endforeach; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
<?php endforeach; ?>

<h2>Cómo se captura en el portal</h2>
<p class="acr-intro"><?= e($p['portal']['nombre']) ?><?= $p['portal']['siglas'] !== '' ? ' (' . e($p['portal']['siglas']) . ')' : '' ?>. En cada elemento se captura:</p>
<ul class="acr-lista"><?php foreach ($p['portal']['captura'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul>
<p class="acr-intro">Reglas que conviene respetar desde que se junta la evidencia:</p>
<ul class="acr-lista"><?php foreach ($p['portal']['reglas'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul>

<?php if ($p['formatos']): ?>
<h2>Formatos</h2>
<div class="acr-desliza"><table class="acr-tabla">
  <thead><tr><th>Clave</th><th>Formato</th><th>Campos</th></tr></thead>
  <tbody>
  <?php foreach ($p['formatos'] as $f): ?>
    <tr><td class="acr-num"><?= e($f['clave']) ?></td><td><?= e($f['nombre']) ?><?= $f['criterio'] !== '' ? ' <span class="acr-chip gris">' . e($p['niveles'][1]) . ' ' . e($f['criterio']) . '</span>' : '' ?></td><td><?= $f['campos'] ? e(implode(' · ', $f['campos'])) : '<span style="color:#6b7280">Se llena en el archivo del organismo</span>' ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<h2>Ciclo</h2>
<ol class="acr-lista"><?php foreach ($p['ciclo'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ol>

<h2>Documentos oficiales</h2>
<ul class="acr-lista"><?php foreach ($p['fuentes'] as $f): ?><li><a class="enlace" href="<?= e(url_externa($f['url'])) ?>" target="_blank" rel="noopener noreferrer"><?= e($f['titulo']) ?></a></li><?php endforeach; ?></ul>

<?php if (!empty($p['pendiente'])): ?>
<div class="acr-nota"><strong>Falta por incorporar a este perfil.</strong>
  <ul><?php foreach ($p['pendiente'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul>
</div>
<?php endif; ?>
