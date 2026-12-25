<?php
/** @var array $programa @var array $claves @var ?array $perfil @var string $periodo @var array $tablero @var array $perfiles */
use App\Modules\Acreditaciones\Seguimiento;
require __DIR__ . '/_estilos.php';
$base = 'acreditaciones/programa/' . $programa['id'];
$actual = Seguimiento::periodo();
$opciones = array_values(array_unique([$actual, Seguimiento::anterior($actual), Seguimiento::anterior(Seguimiento::anterior($actual)), $periodo]));
?>
<p><a class="enlace" href="<?= e(url('acreditaciones')) ?>">Carreras y organismos</a></p>
<?php if (!$perfil): ?>
<div class="acr-nota">Esta carrera no tiene organismo asignado. Se asigna en «Carreras y organismos».</div>
<?php return; endif; ?>

<p class="acr-linea">
  <?php foreach ($claves as $k): ?><a class="btn<?= $k === $perfil['clave'] ? ' btn-primario' : '' ?>" href="<?= e(url($base . '?perfil=' . $k . '&periodo=' . $periodo)) ?>"><?= e($perfiles[$k]['siglas']) ?></a><?php endforeach; ?>
  <span style="margin-left:8px">Periodo:</span>
  <?php foreach ($opciones as $o): ?><a class="btn btn-mini<?= $o === $periodo ? ' btn-primario' : '' ?>" href="<?= e(url($base . '?perfil=' . $perfil['clave'] . '&periodo=' . $o)) ?>"><?= e($o) ?></a><?php endforeach; ?>
</p>
<p class="acr-intro"><?= e($perfil['marco']) ?>. Periodo <?= e($periodo) ?> (<?= e(Seguimiento::nombrePeriodo($periodo)) ?>); el corte <?= Seguimiento::vencido($periodo) ? 'venció' : 'vence' ?> el <?= e(date('d/m/Y', strtotime(Seguimiento::vence($periodo)))) ?>.</p>
<p class="acr-linea">
  <a class="btn" href="<?= e(url('acreditaciones/comision/' . $programa['id'] . '/' . $perfil['clave'] . '?anio=' . Seguimiento::anioDe($periodo))) ?>">Comisión anual, constancia y consolidado</a>
  <?php if (\App\Modules\Acreditaciones\Cedulas::delPerfil($perfil)): ?><a class="btn" href="<?= e(url('acreditaciones/cedulas/' . $programa['id'] . '/' . $perfil['clave'] . '?periodo=' . $periodo)) ?>">Cédulas del <?= e($perfil['siglas']) ?></a><?php endif; ?>
</p>
<p class="acr-leyenda"><span><i class="acr-sem verde"></i>Corte validado</span><span><i class="acr-sem azul"></i>Cerrado, por validar</span><span><i class="acr-sem ambar"></i>En plazo</span><span><i class="acr-sem rojo"></i>Vencido u observado</span><span><i class="acr-sem"></i>Sin responsable</span></p>

<?php foreach ($perfil['estructura'] as $c): ?>
<h3 class="acr-cat"><?= e($c['num']) ?>. <?= e($c['nombre']) ?></h3>
<div class="acr-desliza"><table class="acr-tabla">
  <thead><tr><th><?= e($perfil['niveles'][1]) ?></th><th>Responsable</th><th>Evidencias</th><th>Corte</th></tr></thead>
  <tbody>
  <?php foreach ($c['hijos'] as $h): $t = $tablero[$h['num']]; $resp = array_values(array_filter($t['encargados'], static fn(array $e): bool => $e['papel'] === 'responsable')); $col = count($t['encargados']) - count($resp); ?>
    <tr>
      <td><i class="acr-sem <?= e($t['semaforo'] === 'gris' ? '' : $t['semaforo']) ?>"></i><a class="enlace" href="<?= e(url($base . '/' . $perfil['clave'] . '/' . str_replace('.', '-', $h['num']) . '?periodo=' . $periodo)) ?>"><span class="acr-num"><?= e($h['num']) ?></span> <?= e($h['nombre']) ?></a></td>
      <td><?= $resp ? e($resp[0]['nombre']) : '<span style="color:#6b7280">Sin asignar</span>' ?><?= $col > 0 ? ' <span class="acr-chip gris">+' . $col . '</span>' : '' ?></td>
      <td><?= $t['total'] > 0 ? (int) $t['validadas'] . ' de ' . (int) $t['total'] . ' validadas' : '<span style="color:#6b7280">Ninguna</span>' ?></td>
      <td><?= $t['corte'] === '' ? '<span style="color:#6b7280">Abierto</span>' : e(ucfirst($t['corte'])) ?><?= $t['extemporaneo'] ? ' <span class="acr-chip rojo">extemporáneo</span>' : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endforeach; ?>
