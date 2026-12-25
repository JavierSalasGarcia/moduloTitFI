<?php
/** @var array $programa @var array $perfil @var string $periodo @var array $cedulas @var array $resumen */
use App\Modules\Acreditaciones\{Cedulas, Seguimiento};
require __DIR__ . '/_estilos.php';
$base = 'acreditaciones/cedulas/' . $programa['id'] . '/' . $perfil['clave'];
$actual = Seguimiento::periodo();
$opciones = array_values(array_unique([$actual, Seguimiento::anterior($actual), Seguimiento::anterior(Seguimiento::anterior($actual)), $periodo]));
$chip = ['' => 'gris', 'borrador' => 'prep', 'cerrada' => 'azul', 'validada' => '', 'observada' => 'rojo'];
?>
<p><a class="enlace" href="<?= e(url('acreditaciones/programa/' . $programa['id'] . '?perfil=' . $perfil['clave'] . '&periodo=' . $periodo)) ?>"><?= e($programa['nombre']) ?> · <?= e($perfil['siglas']) ?></a></p>
<p class="acr-linea"><span>Periodo:</span>
  <?php foreach ($opciones as $o): ?><a class="btn btn-mini<?= $o === $periodo ? ' btn-primario' : '' ?>" href="<?= e(url($base . '?periodo=' . $o)) ?>"><?= e($o) ?></a><?php endforeach; ?>
</p>
<?php if (!$cedulas): ?>
<div class="acr-nota">El <?= e($perfil['siglas']) ?> no tiene cédulas con campos cargados en Traza FI. Sus formatos se suben como evidencia en cada criterio.</div>
<?php return; endif; ?>
<p class="acr-intro">Cada cédula se llena aquí con los campos que pide el <?= e($perfil['siglas']) ?>, una vez por periodo (<?= e(Seguimiento::nombrePeriodo($periodo)) ?>). La captura quien atiende su criterio y la valida otra persona.</p>
<div class="acr-desliza"><table class="acr-tabla">
  <thead><tr><th>Cédula</th><th>Criterio</th><th>Registros</th><th>Estado</th></tr></thead>
  <tbody>
  <?php foreach ($cedulas as $k => $d): $r = $resumen[$k] ?? ['estado' => '', 'registros' => 0]; ?>
    <tr>
      <td><a class="enlace" href="<?= e(url($base . '/' . str_replace('.', '-', $k) . '?periodo=' . $periodo)) ?>"><span class="acr-num"><?= e($k) ?></span> <?= e($d['nombre']) ?></a></td>
      <td><?= e($d['criterio']) ?></td>
      <td><?= (int) $r['registros'] ?></td>
      <td><span class="acr-chip <?= e($chip[$r['estado']]) ?>"><?= e(Cedulas::ESTADOS[$r['estado']]) ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
