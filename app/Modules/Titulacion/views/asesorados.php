<?php
use App\Modules\Titulacion\Catalogo;
include __DIR__ . '/_estilos.php';
$estados = Catalogo::estadosTramite();
$enCurso = array_values(array_filter($filas, static fn(array $f): bool => $f['t']['estado'] === 'abierto'));
$otros = array_values(array_filter($filas, static fn(array $f): bool => $f['t']['estado'] !== 'abierto'));
$turnos = ['alumno' => 'Le toca al estudiante', 'personal' => 'Le toca a Titulación', 'nadie' => ''];
?>
<div class="tit-cabecera"><div>
  <p class="texto-secundario">Estudiantes de licenciatura que asesoras o coasesoras. Abre su expediente para ver lo que falta, llenar los datos de la etapa en curso y subir sus PDF. Firmar y enviar le corresponde al estudiante.</p>
  <p class="texto-secundario" style="font-size:13px">La revisión del protocolo es doble ciego: ni tú ni tu asesorado sabrán quiénes lo revisaron; sus observaciones llegan como «Revisor 1, 2…».</p>
</div></div>

<?php if ($enCurso): ?>
<section class="tarjeta" style="margin-bottom:18px">
  <div class="tarjeta-cabecera"><h2>En curso</h2></div>
  <div class="tabla-contenedor"><table class="tabla">
    <thead><tr><th>Estudiante</th><th>Opción</th><th>Etapa actual</th><th>Lo que falta</th><th>Actualizado</th></tr></thead>
    <tbody>
    <?php foreach ($enCurso as $f): $t = $f['t']; $act = $f['etapa']; ?>
      <tr>
        <td><a href="<?= url('titulacion/licenciatura/tramite/' . (int) $t['id']) ?>"><strong><?= e((string) ($t['datos']['datos']['nombre'] ?? $t['alumno_nombre'])) ?></strong></a>
          <br><span class="texto-secundario" style="font-size:12px"><?= e($t['folio']) ?> · <?= $f['rol'] === 'coasesor' ? 'Coasesoría' : 'Asesoría' ?></span></td>
        <td><?= e($modalidades[$t['modalidad']]['nombre'] ?? $t['modalidad']) ?></td>
        <td><?php if ($act): ?><?= e($act['titulo']) ?><br><span class="texto-secundario" style="font-size:12px">Etapa <?= (int) $f['hechas'] + 1 ?> de <?= (int) $f['total'] ?></span><?php else: ?>—<?php endif; ?></td>
        <td>
          <?php if ($f['observados']): ?><div class="tit-obs" style="margin:0 0 4px">Con observaciones: <?= e(implode(', ', $f['observados'])) ?></div><?php endif; ?>
          <?php if ($f['faltanDatos']): ?><div>Faltan datos de esta etapa.</div><?php endif; ?>
          <?php if ($f['faltan']): ?><div>Por subir: <?= e(implode(', ', array_slice($f['faltan'], 0, 6))) ?><?= count($f['faltan']) > 6 ? '…' : '' ?></div><?php endif; ?>
          <?php if ($act && !empty($act['paso'])): ?>
            <div class="texto-secundario" style="font-size:12px;margin-top:2px"><?= e($turnos[$act['paso']['turno']] ?? '') ?><?= ($turnos[$act['paso']['turno']] ?? '') !== '' ? ': ' : '' ?><?= e($act['paso']['texto']) ?></div>
          <?php endif; ?>
        </td>
        <td><?= e(date('d/m/Y', strtotime((string) $t['actualizado_en']))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php else: ?>
  <div class="ux-empty" style="margin-bottom:18px">Ninguno de tus asesorados tiene un trámite en curso.</div>
<?php endif; ?>

<?php if ($otros): ?>
<section class="tarjeta">
  <div class="tarjeta-cabecera"><h2>Concluidos o en pausa</h2></div>
  <div class="tabla-contenedor"><table class="tabla">
    <thead><tr><th>Estudiante</th><th>Opción</th><th>Estado</th><th>Actualizado</th></tr></thead>
    <tbody>
    <?php foreach ($otros as $f): $t = $f['t']; ?>
      <tr>
        <td><a href="<?= url('titulacion/licenciatura/tramite/' . (int) $t['id']) ?>"><?= e((string) ($t['datos']['datos']['nombre'] ?? $t['alumno_nombre'])) ?></a>
          <br><span class="texto-secundario" style="font-size:12px"><?= e($t['folio']) ?> · <?= $f['rol'] === 'coasesor' ? 'Coasesoría' : 'Asesoría' ?></span></td>
        <td><?= e($modalidades[$t['modalidad']]['nombre'] ?? $t['modalidad']) ?></td>
        <td><?= e($estados[$t['estado']] ?? ($t['estado'] === 'abandonado' ? 'En pausa' : $t['estado'])) ?><?= $t['resultado'] ? ' · ' . e(\App\Modules\Titulacion\Catalogo::nombreResultado((string) $t['resultado'])) : '' ?></td>
        <td><?= e(date('d/m/Y', strtotime((string) $t['actualizado_en']))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>
