<?php /** @var array $g @var ?array $acuerdo @var ?array $mio @var ?array $cuenta @var array $sesiones */ ?>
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
<?php // Programación del curso y exámenes (docs/MIS_CLASES.md): lo mismo que ve el profesor, sin poder cambiarlo.
$clPrograma = (int) ($g['asignatura_id'] ?? 0) > 0 ? \App\Modules\Grupos\Services\Clases::programa($g) : null;
$clMapa = $clPrograma['mapa'] ?? \App\Modules\Grupos\Services\Clases::mapa($g);
$clExamenes = \App\Modules\Grupos\Services\Clases::examenes($g);
$clCalif = \App\Modules\Grupos\Services\Clases::calificaciones((int) $g['id'], \App\Core\Auth::id());
$clParciales = \App\Modules\Grupos\Services\Clases::parciales($g);
$clNombres = [];
foreach (array_merge($clParciales, array_diff(array_keys(\App\Modules\Grupos\Services\Clases::EXAMENES), \App\Modules\Grupos\Services\Clases::PARCIALES)) as $clT) { $clNombres[$clT] = \App\Modules\Grupos\Services\Clases::nombreExamen($clT); } ?>
<section class="card" style="padding:20px;margin-bottom:18px" id="examenes">
  <h3 style="margin-top:0">Exámenes</h3>
  <p class="texto-suave" style="margin-top:0">Fecha y hora de cada examen. Si cambia alguna te llega un aviso en Traza; también aparecen en «Mi Calendario».</p>
  <?php foreach ($clNombres as $tipo => $nombre): $x = $clExamenes[$tipo] ?? null; $parcial = in_array($tipo, $clParciales, true); $per = $clMapa['parciales'][$tipo]['periodo'] ?? []; ?>
  <div style="display:flex;gap:10px 16px;flex-wrap:wrap;align-items:center;padding:10px 0;border-bottom:1px solid var(--gris-100)">
    <span style="flex:1 1 260px"><strong><?= e($nombre) ?>:</strong>
      <?= $x ? e(\App\Modules\Grupos\Services\Clases::momento((string) $x['fecha'], (string) $x['hora']) . ($x['salon'] !== '' ? ', ' . $x['salon'] : '')) : '<span class="texto-suave">' . ($per ? 'del ' . e(\App\Modules\Grupos\Services\Clases::rango($per[0], $per[count($per) - 1])) . '; tu profesor confirmará el día' : 'por publicarse') . '</span>' ?></span>
    <?php if ($parcial): ?>
    <form method="post" action="<?= url('clases/materia/' . (int) $g['id'] . '/calificacion') ?>" style="display:flex;gap:8px;align-items:end;margin:0"><input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>"><input type="hidden" name="tipo" value="<?= $tipo ?>">
      <label style="margin:0">¿Cuánto sacaste?<input type="text" name="calificacion" inputmode="decimal" maxlength="4" placeholder="0 a 10" value="<?= e($clCalif[$tipo] ?? '') ?>" style="width:110px" aria-label="Mi calificación del <?= e(mb_strtolower($nombre)) ?>"></label>
      <button class="btn btn-mini"><?= isset($clCalif[$tipo]) ? 'Cambiar' : 'Guardar' ?></button></form>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <p class="texto-suave" style="margin-bottom:0">Anotar lo que sacaste en cada parcial es voluntario. Solo lo ven tú y el área de tutoría, para ofrecerte apoyo durante el semestre y no esperar al final.</p>
</section>
<?php if ($clPrograma && array_filter(array_column($clPrograma['filas'], 'temas'))): ?>
<section class="card" style="padding:20px;margin-bottom:18px" id="programacion">
  <h3 style="margin-top:0">Temas y fechas del curso</h3>
  <div class="tabla-contenedor"><table class="tabla" data-no-tools data-no-cards><thead><tr><th style="width:210px">Fechas</th><th>Tema</th></tr></thead><tbody>
  <?php foreach ($clPrograma['filas'] as $f): if ($f['fechas'] === '') { continue; } ?>
    <tr><td><?= e($f['fechas']) ?></td><td><?php if ($f['examen']): ?><strong><?= e($clNombres[$f['examen']]) ?></strong> y su revisión<br><?php endif; ?><?php foreach ($f['temas'] as $t): ?><?= e($t['clave'] . ' ' . $t['titulo']) ?><br><?php endforeach; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <p class="texto-suave" style="margin-bottom:0">Es la planeación de tu profesor; puede ajustarse durante el semestre.</p>
</section>
<?php endif; ?>
<section class="card" style="padding:20px">
  <h3 style="margin-top:0">Mis asistencias<?= $cuenta && $cuenta['porcentaje'] !== null ? ': ' . e((string) $cuenta['porcentaje']) . ' %' : '' ?></h3>
  <?php if (!$sesiones): ?><p class="texto-suave" style="margin:0">Tu profesor no ha registrado sesiones.</p>
  <?php else: ?>
  <p class="texto-suave" style="margin-top:0">Sesiones: <?= $cuenta['total'] ?> · Asistencias: <?= $cuenta['presentes'] ?> · Justificadas: <?= $cuenta['justificadas'] ?> · Faltas: <?= $cuenta['faltas'] ?></p>
  <?php $fr = \App\Modules\Grupos\Services\Riesgo::frase($g, $cuenta); if ($fr !== ''): $bajo = \App\Modules\Grupos\Services\Riesgo::margen($cuenta)['bajo']; ?><p class="<?= $bajo ? 'flash flash-alerta' : 'texto-suave' ?>" style="margin-top:0"><?= e($fr) ?><?= $bajo && \App\Modules\Grupos\Services\Grupos::esAlumno() ? ' Si tus faltas tienen motivo, <a href="' . url('herramientas/mis-asistencias/justificante') . '">solicita un justificante</a>.' : '' ?></p><?php endif; ?>
  <?php $cons = \App\Modules\Grupos\Services\Riesgo::consecuencia($g, $cuenta); if ($cons !== ''): ?><p class="texto-suave" style="margin-top:0"><?= e($cons) ?></p><?php endif; ?>
  <div class="tabla-contenedor"><table class="tabla" data-no-tools data-no-cards><thead><tr><th style="width:120px">Sesión</th><th>Tema</th><th>Registro</th></tr></thead><tbody>
  <?php foreach ($sesiones as $s): ?><tr><td><?= e(date('d/m/Y', (int) strtotime($s['fecha']))) ?></td><td><?= e($s['tema']) ?></td><td><span class="chip <?= ['asistencia' => 'estado-resuelto', 'justificada' => 'estado-en_atencion', 'falta' => 'estado-cerrado'][$s['estado']] ?>"><?= ucfirst($s['estado']) ?></span></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>
