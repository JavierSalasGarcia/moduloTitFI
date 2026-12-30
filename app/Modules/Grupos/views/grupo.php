<?php /** @var array $g @var array $alumnos @var array $pendientes @var ?array $acuerdo @var array $cuentas @var array $sesiones @var array $justificantes @var string $enlace @var string $programa @var array $riesgo @var ?array $relacion @var string $parte */
use App\Core\Auth;
use App\Modules\Grupos\Services\Acuerdos;
use App\Modules\Grupos\Services\Justificantes;
$id = (int) $g['id'];
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$enRiesgo = array_flip(array_column($riesgo, 'usuario_id'));
$minimo = (int) \App\Modules\Grupos\Services\Riesgo::MINIMO;
$firmados = count(array_filter($acuerdo['firmantes'] ?? [], static fn(array $f): bool => $f['estado'] === 'firmado'));
?>
<style>
.gr-cod{font:700 24px/1.1 ui-monospace,Consolas,monospace;letter-spacing:.14em;color:var(--verde-900)}
.gr-sec{padding:20px;margin-bottom:18px}.gr-sec>h3{margin-top:0}
.gr-cab{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center;margin-bottom:10px}.gr-cab h3{margin:0}
.gr-acc{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.gr-sec summary{cursor:pointer;font-weight:600;padding:8px 0}
@media(max-width:620px){.gr-num{display:none}}
</style>
<?php if ($parte === 'acuerdo') { \App\Core\Portada::desde(__DIR__ . '/_portada_acuerdo.php', get_defined_vars()); }
$sec = []; ob_start(); ?>
<section class="card gr-sec">
  <div class="gr-cab">
    <div><strong><?= e($programa) ?></strong><br><span class="texto-suave">Grupo <?= e($g['grupo']) ?> · <?= e($g['periodo']) ?><?= $g['clave'] ? ' · ' . e($g['clave']) : '' ?><?= (int) $g['profesor_id'] !== Auth::id() ? ' · ' . e($g['profesor']) : '' ?><?= $g['activo'] ? '' : ' · Archivado' ?></span></div>
    <div class="gr-acc">
      <?php if (\App\Modules\Grupos\Services\Grupos::administra()): ?><a class="btn btn-mini" href="<?= url("acuerdos-evaluacion/$id/editar") ?>">Editar</a><?php endif; ?>
      <form method="post" action="<?= url("acuerdos-evaluacion/$id/archivar") ?>"><?= $csrf ?><input type="hidden" name="activo" value="<?= $g['activo'] ? 0 : 1 ?>"><button class="btn btn-mini"><?= $g['activo'] ? 'Archivar' : 'Reactivar' ?></button></form>
    </div>
  </div>
  <div class="gr-cab" style="margin:0">
    <div><span class="texto-suave">Código para que tus alumnos se unan</span><br><span class="gr-cod"><?= e($g['codigo']) ?></span>
      <span class="chip <?= $g['abierto'] ? 'estado-resuelto' : 'estado-cerrado' ?>"><?= $g['abierto'] ? 'Abierto' : 'Cerrado' ?></span></div>
    <div class="gr-acc">
      <a class="btn" href="<?= url("acuerdos-evaluacion/$id/codigo") ?>">Mostrar QR</a>
      <button class="btn" type="button" data-copiar="<?= e($enlace) ?>">Copiar enlace</button>
      <form method="post" action="<?= url("acuerdos-evaluacion/$id/abrir") ?>"><?= $csrf ?><input type="hidden" name="abierto" value="<?= $g['abierto'] ? 0 : 1 ?>"><button class="btn"><?= $g['abierto'] ? 'Cerrar el código' : 'Abrir el código' ?></button></form>
    </div>
  </div>
</section>

<?php $sec['codigo'] = ob_get_clean(); ob_start(); ?>
<section class="card gr-sec" id="acuerdo">
  <div class="gr-cab"><h3>Acuerdo de evaluación</h3>
    <div class="gr-acc">
      <?php if ($acuerdo && ($acuerdo['archivo'] || $acuerdo['solicitud_id'])): ?><a class="btn" href="<?= url("acuerdos-evaluacion/$id/archivo") ?>"><?= icono('descargar') ?> <?= $acuerdo['solicitud_id'] ? 'Descargar con las firmas' : 'Descargar' ?></a><?php endif; ?>
      <a class="btn <?= $acuerdo ? '' : 'btn-primario' ?>" href="<?= url("acuerdos-evaluacion/$id/acuerdo") ?>"><?= $acuerdo ? 'Reemplazar' : 'Subir acuerdo de evaluación' ?></a>
    </div></div>
  <?php if (!$acuerdo): ?><p class="texto-suave" style="margin:0">Todavía no hay acuerdo. Sube tu PDF, con el formato que ya usas, o ármalo aquí con tus rubros.</p>
  <?php else: ?>
    <?php if ($acuerdo['rubros']) { require __DIR__ . '/_rubros.php'; } ?>
    <?php if (!$acuerdo['solicitud_id']): ?><p class="texto-suave" style="margin:8px 0 0">Archivo publicado: <?= e((string) $acuerdo['nombre_archivo']) ?>. No pide firma.</p>
    <?php else: ?>
      <p style="margin:10px 0 0"><strong><?= $firmados ?> de <?= count($acuerdo['firmantes']) ?></strong> alumnos firmaron. <?php if ($acuerdo['firma_estado'] !== 'en_ruta' && strtotime((string) $acuerdo['vence_en']) > time()): ?>Ya respondieron todos.<?php else: ?><?= $acuerdo['abierto'] ? 'Se puede firmar hasta el ' : 'El plazo terminó el ' ?><?= e(date('d/m/Y H:i', (int) strtotime((string) $acuerdo['vence_en']))) ?> h.<?php endif; ?></p>
      <?php if ($acuerdo['firma_profesor'] !== null): ?><p style="margin:6px 0 0"><?php if ($acuerdo['firma_profesor'] === 'pendiente' && $acuerdo['abierto']): ?>Falta la firma del profesor.<?php if ((int) $g['profesor_id'] === Auth::id()): ?> <a class="btn btn-mini btn-primario" href="<?= url('firmas/' . (int) $acuerdo['solicitud_id']) ?>">Firmar el acuerdo</a><?php endif; ?><?php else: ?><?= $acuerdo['firma_profesor'] === 'firmado' ? 'El profesor ya firmó.' : 'El profesor no firmó.' ?><?php endif; ?></p><?php endif; ?>
      <details><summary>Ver quién firmó</summary><ul style="columns:2 240px;margin:6px 0;padding-left:18px">
        <?php foreach ($acuerdo['firmantes'] as $f): ?><li><?= e($f['nombre']) ?> <span class="texto-suave">· <?= $f['estado'] === 'firmado' ? 'firmó' : ($f['estado'] === 'rechazado' ? 'rechazó' : ($acuerdo['abierto'] ? 'pendiente' : 'no firmó')) ?></span></li><?php endforeach; ?></ul></details>
    <?php endif; ?>
  <?php endif; ?>
</section>

<?php $sec['acuerdo'] = ob_get_clean(); ob_start(); ?>
<section class="card gr-sec" id="alumnos">
  <?php if ($pendientes): ?>
  <h3>Solicitudes para unirse (<?= count($pendientes) ?>)</h3>
  <form method="post" action="<?= url("acuerdos-evaluacion/$id/resolver") ?>"><?= $csrf ?>
    <?php foreach ($pendientes as $a): ?><label class="fila-solicitud" style="font-weight:400;margin:0"><input type="checkbox" name="alumno[]" value="<?= (int) $a['id'] ?>" checked style="width:20px;height:20px"><span class="fila-cuerpo"><strong><?= e($a['nombre']) ?></strong><span class="texto-suave"><?= e($a['email']) ?></span></span></label><?php endforeach; ?>
    <div class="acciones-formulario" style="margin-bottom:20px"><button class="btn" name="accion" value="rechazar">Rechazar marcados</button><button class="btn btn-primario" name="accion" value="aceptar">Aceptar marcados</button></div>
  </form>
  <?php endif; ?>
  <div class="gr-cab"><h3>Alumnos (<?= count($alumnos) ?>)</h3><?php if ($alumnos && $sesiones): ?><a class="btn btn-mini" href="<?= url("acuerdos-evaluacion/$id/asistencia/exportar") ?>"><?= icono('descargar') ?> Descargar asistencia</a><?php endif; ?></div>
  <?php if ($riesgo): ?><p class="flash flash-alerta" id="riesgo" style="margin:0 0 12px"><strong><?= count($riesgo) === 1 ? '1 alumno va' : count($riesgo) . ' alumnos van' ?> abajo de <?= $minimo ?> % de asistencia:</strong> <?= e(implode('; ', array_map(static fn(array $r): string => $r['nombre'] . ' (' . $r['porcentaje'] . ' %)', $riesgo))) ?>. Traza FI le avisa a cada alumno cuando baja de ese porcentaje.</p><?php endif; ?>
  <?php if (!$alumnos): ?><p class="texto-suave" style="margin:0">Nadie se ha unido todavía. Comparte el código o proyecta el QR.</p>
  <?php else: ?>
  <form method="post" action="<?= url("acuerdos-evaluacion/$id/resolver") ?>"><?= $csrf ?>
  <div class="tabla-contenedor"><table class="tabla" data-no-cards data-no-sort><thead><tr><th style="width:34px"></th><th>Alumno</th><th class="gr-num">Asistencias</th><th class="gr-num">Justificadas</th><th class="gr-num">Faltas</th><th>Asistencia</th></tr></thead><tbody>
    <?php foreach ($alumnos as $a): $c = $cuentas[(int) $a['usuario_id']]; ?><tr><td><input type="checkbox" name="alumno[]" value="<?= (int) $a['id'] ?>" aria-label="Marcar a <?= e($a['nombre']) ?>"></td><td><?= e($a['nombre']) ?><?= isset($enRiesgo[(int) $a['usuario_id']]) ? ' <span class="chip estado-pendiente">En riesgo</span>' : '' ?></td><td class="gr-num"><?= $c['presentes'] ?></td><td class="gr-num"><?= $c['justificadas'] ?></td><td class="gr-num"><?= $c['faltas'] ?></td><td><?= $c['porcentaje'] === null ? '—' : '<strong>' . e((string) $c['porcentaje']) . ' %</strong>' ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <div class="acciones-formulario"><button class="btn btn-mini" name="accion" value="rechazar" data-confirmar="¿Quitar del grupo a los alumnos marcados? Sus asistencias se conservan.">Quitar marcados</button></div>
  </form>
  <?php if ($sesiones): ?>
  <div style="border-top:1px solid var(--gris-100);margin-top:14px;padding-top:14px" id="relacion">
    <strong>Relación de asistencia</strong>
    <p class="texto-suave" style="margin:4px 0 10px">Un PDF con las asistencias, justificadas, faltas y porcentaje de cada alumno hasta hoy. Al terminar el semestre, fírmala: queda en «Firmas» con tu firma y se puede verificar.</p>
    <div class="gr-acc"><a class="btn" target="_blank" href="<?= url("acuerdos-evaluacion/$id/asistencia/relacion") ?>">Ver la relación (PDF)</a>
      <form method="post" action="<?= url("acuerdos-evaluacion/$id/asistencia/relacion/firma") ?>"><?= $csrf ?><button class="btn btn-primario" data-confirmar="Se arma la relación con lo registrado hasta hoy y queda lista para tu firma. ¿Continuar?">Firmar la relación</button></form>
      <?php if ($relacion): ?><a href="<?= url('firmas/' . (int) $relacion['id']) ?>">Última enviada a firma: <?= e(date('d/m/Y', (int) strtotime((string) $relacion['creado_en']))) ?> · <?= $relacion['estado'] === 'completada' ? 'firmada' : ($relacion['estado'] === 'en_ruta' ? 'falta tu firma' : e((string) $relacion['estado'])) ?></a><?php endif; ?></div>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</section>

<?php $sec['alumnos'] = ob_get_clean(); ob_start(); ?>
<section class="card gr-sec" id="asistencia">
  <h3>Pasar asistencia</h3>
  <?php if ($alumnos): ?>
  <form method="post" action="<?= url("acuerdos-evaluacion/$id/sesion") ?>" class="gr-acc" style="align-items:end;margin-bottom:8px"><?= $csrf ?>
    <label>Fecha<input type="date" name="fecha" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
    <label>Hora<input type="time" class="campo-hora" name="hora" required value="<?= date('H:00') ?>"></label>
    <label style="flex:1;min-width:160px">Tema (opcional)<input type="text" name="tema" maxlength="160"></label>
    <button class="btn btn-primario">Pasar asistencia</button>
  </form>
  <details><summary>Importar el reporte de Teams</summary>
    <form method="post" enctype="multipart/form-data" action="<?= url("acuerdos-evaluacion/$id/teams") ?>"><?= $csrf ?>
      <p class="texto-suave" style="margin-top:0">En Teams abre la reunión, entra a «Asistencia» y descarga el reporte. Cuenta como presente quien estuvo conectado al menos la mitad del tiempo promedio. Verás el resultado antes de guardar.</p>
      <div class="gr-acc"><input type="file" name="reporte" data-max-mb="3" accept=".csv,.xlsx,.txt,.tsv" required aria-label="Reporte de Teams"><button class="btn">Revisar reporte</button></div>
    </form></details>
  <?php else: ?><p class="texto-suave">Para pasar asistencia primero acepta alumnos en el grupo.</p><?php endif; ?>
  <?php if ($sesiones): ?>
  <details id="sesiones"><summary>Sesiones anteriores (<?= count($sesiones) ?>)</summary>
  <div class="tabla-contenedor"><table class="tabla" data-no-cards data-no-sort><thead><tr><th>Sesión</th><th>Tema</th><th>Presentes</th><th style="width:96px"></th></tr></thead><tbody>
    <?php foreach ($sesiones as $s): ?><tr><td><?= e(date('d/m/Y', (int) strtotime($s['fecha']))) ?> <span class="texto-suave"><?= e(substr($s['hora'], 0, 5)) ?></span></td><td><?= e($s['tema']) ?><?= $s['modalidad'] === 'teams' ? ' <span class="chip">Teams</span>' : '' ?></td><td><?= (int) $s['presentes'] ?></td><td><a class="btn btn-mini" href="<?= url('herramientas/asistencia/' . (int) $s['id']) ?>">Abrir</a></td></tr><?php endforeach; ?>
  </tbody></table></div></details>
  <?php endif; ?>
</section>

<?php $sec['asistencia'] = ob_get_clean(); ob_start(); ?>
<?php if ($justificantes): ?>
<section class="card gr-sec" id="justificantes">
  <h3>Justificantes</h3>
  <p class="texto-suave" style="margin-top:0">Los aprobó la coordinación o la Subdirección Académica y ya cuentan en el porcentaje. No eximen de exámenes, trabajos ni prácticas: acuerda la entrega con cada alumno.</p>
  <div class="tabla-contenedor"><table class="tabla" data-no-sort><thead><tr><th>Alumno</th><th>Fechas</th><th>Motivo</th><th></th></tr></thead><tbody>
    <?php foreach ($justificantes as $j): ?><tr><td><?= e($j['alumno']) ?></td><td><?= e(Justificantes::fechas($j)) ?></td><td><?= e($j['caso'] === 'salud' ? 'Salud' : Justificantes::CASOS[$j['caso']][0]) ?></td><td><?php if ($j['oficio_estado'] === 'firmado'): ?><a class="btn btn-mini" style="white-space:nowrap" target="_blank" href="<?= url('justificantes-inasistencia/' . (int) $j['id'] . '/oficio') ?>">Ver oficio</a><?php else: ?><span class="texto-suave">Oficio en firma</span><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>
<?php $sec['justificantes'] = ob_get_clean();
// Cada página trae solo lo de su paso, en el orden en que se usa: sin alumnos, primero el código; con solicitudes, primero aceptarlas.
$orden = $parte === 'acuerdo' ? ['acuerdo'] : (!$alumnos ? ['codigo', 'alumnos'] : ($pendientes ? ['alumnos', 'asistencia', 'codigo', 'justificantes'] : ['asistencia', 'alumnos', 'codigo', 'justificantes']));
foreach ($orden as $k) { echo $sec[$k]; } ?>
<script>
document.querySelectorAll('[data-copiar]').forEach(function(b){b.addEventListener('click',function(){navigator.clipboard.writeText(b.dataset.copiar).then(function(){var t=b.textContent;b.textContent='Copiado';setTimeout(function(){b.textContent=t},1500)})})});
document.querySelectorAll('[data-confirmar]').forEach(function(b){b.addEventListener('click',function(e){if(!confirm(b.dataset.confirmar))e.preventDefault()})});
</script>
