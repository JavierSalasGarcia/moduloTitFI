<?php /** @var array $g @var ?array $acuerdo @var ?array $mio @var ?array $cuenta @var array $sesiones */ ?>
<p><a href="<?= url('herramientas/mis-asistencias') ?>">← Mis asistencias</a></p>
<p class="texto-suave">Grupo <?= e($g['grupo']) ?> · <?= e($g['periodo']) ?> · <?= e($g['profesor']) ?></p>
<section class="card" style="padding:20px;margin-bottom:18px">
  <h3 style="margin-top:0">Acuerdo de evaluación</h3>
  <?php if (!$acuerdo): ?><p class="texto-suave" style="margin:0">Tu profesor todavía no lo publica.</p>
  <?php else: ?>
    <?php if ($acuerdo['rubros']) { require __DIR__ . '/_rubros.php'; } ?>
    <p style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:12px 0 0">
      <?php if ($mio && $mio['estado'] === 'pendiente' && $acuerdo['abierto']): ?><a class="btn btn-primario" href="<?= url('firmas/' . (int) $acuerdo['solicitud_id']) ?>">Firmar el acuerdo</a><span>Tienes hasta el <?= e(date('d/m/Y H:i', (int) strtotime((string) $acuerdo['vence_en']))) ?> h.</span>
      <?php elseif ($mio): ?><span class="chip <?= $mio['estado'] === 'firmado' ? 'estado-resuelto' : 'estado-cerrado' ?>"><?= $mio['estado'] === 'firmado' ? 'Ya lo firmaste' : ($mio['estado'] === 'rechazado' ? 'Lo rechazaste' : 'No lo firmaste') ?></span><?php endif; ?>
      <a class="btn" href="<?= url('acuerdos-evaluacion/' . (int) $g['id'] . '/archivo') ?>"><?= icono('descargar') ?> <?= $acuerdo['solicitud_id'] ? 'Descargar con las firmas' : 'Descargar' ?></a>
    </p>
  <?php endif; ?>
</section>
<section class="card" style="padding:20px">
  <h3 style="margin-top:0">Mis asistencias<?= $cuenta && $cuenta['porcentaje'] !== null ? ': ' . e((string) $cuenta['porcentaje']) . ' %' : '' ?></h3>
  <?php if (!$sesiones): ?><p class="texto-suave" style="margin:0">Tu profesor no ha registrado sesiones.</p>
  <?php else: ?>
  <p class="texto-suave" style="margin-top:0">Sesiones: <?= $cuenta['total'] ?> · Asistencias: <?= $cuenta['presentes'] ?> · Justificadas: <?= $cuenta['justificadas'] ?> · Faltas: <?= $cuenta['faltas'] ?></p>
  <div class="tabla-contenedor"><table class="tabla" data-no-tools data-no-cards><thead><tr><th>Sesión</th><th>Tema</th><th>Registro</th></tr></thead><tbody>
  <?php foreach ($sesiones as $s): ?><tr><td><?= e(date('d/m/Y', (int) strtotime($s['fecha']))) ?></td><td><?= e($s['tema']) ?></td><td><span class="chip <?= ['asistencia' => 'estado-resuelto', 'justificada' => 'estado-en_atencion', 'falta' => 'estado-cerrado'][$s['estado']] ?>"><?= ucfirst($s['estado']) ?></span></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>
