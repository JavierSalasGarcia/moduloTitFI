<?php
/** @var array $encargos @var array $porRevisar @var array $programas @var array $perfiles */
use App\Modules\Acreditaciones\Seguimiento;
require __DIR__ . '/_estilos.php';
$periodo = Seguimiento::periodo();
$dir = static fn(int $prog, string $perfil, string $crit, string $per): string => url('acreditaciones/programa/' . $prog . '/' . $perfil . '/' . str_replace('.', '-', $crit) . '?periodo=' . $per);
?>
<p class="acr-intro">Periodo en curso: <strong><?= e($periodo) ?></strong> (<?= e(Seguimiento::nombrePeriodo($periodo)) ?>). Su corte vence el <?= e(date('d/m/Y', strtotime(Seguimiento::vence($periodo)))) ?>. Lo que se suba después de esa fecha queda marcado como extemporáneo.</p>

<h2>Criterios a mi cargo</h2>
<?php if (!$encargos): ?>
<p class="acr-intro">No tienes criterios asignados. La coordinación de cada carrera asigna al responsable de cada criterio.</p>
<?php else: ?>
<div class="acr-desliza"><table class="acr-tabla">
  <thead><tr><th>Carrera</th><th>Organismo</th><th>Criterio</th><th>Papel</th><th>Año de comisión</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($encargos as $e): $p = $perfiles[$e['perfil']] ?? null; if (!$p) { continue; } $c = Seguimiento::criterio($p, (string) $e['criterio']); ?>
    <tr>
      <td><?= e($e['programa']) ?></td>
      <td><?= e($p['siglas']) ?></td>
      <td><span class="acr-num"><?= e($e['criterio']) ?></span> <?= e($c['nombre'] ?? '') ?><?= $e['aspecto'] !== '' ? ' <span class="acr-chip gris">' . e($e['aspecto']) . '</span>' : '' ?></td>
      <td><?= e(Seguimiento::PAPELES[$e['papel']] ?? $e['papel']) ?></td>
      <td>Febrero de <?= (int) $e['anio'] ?> a enero de <?= (int) $e['anio'] + 1 ?></td>
      <td><a class="btn btn-mini" href="<?= e($dir((int) $e['programa_id'], (string) $e['perfil'], (string) $e['criterio'], $periodo)) ?>">Abrir</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php if ($porRevisar): ?>
<h2>Por validar</h2>
<p class="acr-intro">Evidencias y cortes de otras personas que esperan revisión en criterios donde puedes validar.</p>
<div class="acr-desliza"><table class="acr-tabla">
  <thead><tr><th>Carrera</th><th>Criterio</th><th>Periodo</th><th>Pendiente</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($porRevisar as $r): ?>
    <tr>
      <td><?= e($r['programa']['nombre']) ?> · <?= e($perfiles[$r['perfil']]['siglas']) ?></td>
      <td class="acr-num"><?= e($r['criterio']) ?></td>
      <td><?= e($r['periodo']) ?></td>
      <td><?= $r['pendientes'] > 0 ? (int) $r['pendientes'] . ($r['pendientes'] === 1 ? ' evidencia' : ' evidencias') : '' ?><?= $r['pendientes'] > 0 && $r['corte'] === 'cerrado' ? ' y ' : '' ?><?= $r['corte'] === 'cerrado' ? 'el corte' : '' ?></td>
      <td><a class="btn btn-mini" href="<?= e($dir($r['programa']['id'], $r['perfil'], (string) $r['criterio'], $r['periodo'])) ?>">Revisar</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php if ($programas): ?>
<h2>Tableros</h2>
<div class="acr-rejilla">
  <?php foreach ($programas as $p): ?><a class="acr-tarjeta" href="<?= e(url('acreditaciones/programa/' . $p['id'])) ?>"><strong><?= e($p['nombre']) ?></strong><small>Avance de cada criterio en el periodo</small></a><?php endforeach; ?>
</div>
<?php endif; ?>
