<?php /** @var array $g @var ?array $asignatura @var array $temas @var array $horario @var array $programa @var array $planes @var ?array $reporte */
use App\Core\Auth;
use App\Modules\Grupos\Services\Clases;
$id = (int) $g['id'];
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$plan = $programa['planeacion'];
$ex = $programa['examenes'];
$mapa = $programa['mapa'];
$origen = ['propia' => 'Esta es tu planeación.', 'facultad' => 'Esta es la planeación que propone la Facultad. Si la cambias y guardas, se crea la tuya; la de la Facultad y la de otros profesores no se tocan.',
    'reparto' => 'Esta asignatura aún no tiene planeación de la Facultad: repartimos los temas por partes iguales para que tengas de dónde empezar.'][$plan['origen']];
$estados = ['a tiempo' => 'estado-resuelto', 'adelantado' => 'estado-en_atencion', 'atrasado' => 'estado-pendiente', 'no visto' => 'estado-cerrado', 'pendiente' => '', 'sin planear' => ''];
?>
<style>
.pl-sec{padding:20px;margin-bottom:18px}.pl-sec>h2{margin-top:0;font-size:18px}.pl-paso{border-left:4px solid var(--oro);}
.pl-ex{background:#FEF9C3;border-radius:6px;padding:2px 8px;font-weight:600;display:inline-block}
.pl-tema{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:6px 14px;align-items:center;padding:10px 0;border-bottom:1px solid var(--gris-100)}
.pl-sem{display:flex;gap:6px;align-items:center;white-space:nowrap}.pl-sem input{width:64px;text-align:center}
.pl-nota{grid-column:1/-1}.pl-nota input{width:100%}
.pl-uni{margin:18px 0 4px;font-size:15px;color:var(--verde-900)}
.pl-hor{display:grid;grid-template-columns:1.3fr 1fr 1fr 1.2fr;gap:8px;margin-bottom:8px}
@media(max-width:620px){.pl-tema{grid-template-columns:1fr}.pl-hor{grid-template-columns:1fr 1fr}}
</style>
<p><a href="<?= url('herramientas/asistencias') ?>#grupo-<?= $id ?>">← Mis grupos</a></p>
<p><strong><?= e($g['materia']) ?></strong> · Grupo <?= e($g['grupo']) ?> · <?= e($g['periodo']) ?><?= (int) $g['profesor_id'] !== Auth::id() ? ' · ' . e($g['profesor']) : '' ?><?= $horario ? '<br><span class="texto-suave">' . e(Clases::horarioTexto($horario)) . '</span>' : '' ?></p>

<?php if (!$asignatura): ?>
<section class="card pl-sec pl-paso" id="asignatura">
  <h2>Paso 1 de 2 · Elige tu asignatura</h2>
  <p>Al elegirla se cargan solos los temas del programa de estudios, ya repartidos por semana. Después podrás moverlos.</p>
  <form method="post" action="<?= url("clases/$id/asignatura") ?>" class="formulario"><?= $csrf ?>
    <div class="form-rejilla">
      <label>Carrera<select id="pl-carrera" required data-sin-filtro><option value="">Elige la carrera…</option></select></label>
      <label>Plan de estudios<select id="pl-plan" required data-sin-filtro disabled><option value="">Primero la carrera…</option></select></label>
      <label>Asignatura<select name="asignatura_id" id="pl-asignatura" required disabled><option value="">Primero el plan…</option></select></label>
    </div>
    <div class="acciones-formulario"><button class="btn btn-primario">Cargar los temas del programa</button></div>
  </form>
</section>
<script>
(function(){
  var P=<?= json_js($planes) ?>,c=document.getElementById('pl-carrera'),p=document.getElementById('pl-plan'),a=document.getElementById('pl-asignatura'),sig=<?= json_js((string) $g['programa']) ?>;
  function op(s,v,t){var o=document.createElement('option');o.value=v;o.textContent=t;s.appendChild(o)}
  function vaciar(s,t){s.innerHTML='';op(s,'',t)}
  var vistas={};P.forEach(function(x){if(!vistas[x.siglas]){vistas[x.siglas]=1;op(c,x.siglas,x.programa)}});
  c.onchange=function(){vaciar(p,'Elige el plan…');vaciar(a,'Primero el plan…');a.disabled=true;a.dispatchEvent(new Event('change'));
    P.filter(function(x){return x.siglas===c.value}).forEach(function(x){op(p,x.id,'Plan '+x.anio+(x.vigente?' (vigente)':''))});p.disabled=!c.value;
    if(p.options.length===2){p.selectedIndex=1;p.onchange()}};
  p.onchange=function(){vaciar(a,'Elige la asignatura…');var x=P.filter(function(y){return String(y.id)===p.value})[0];
    (x?x.asignaturas:[]).forEach(function(m){op(a,m.id,m.nombre+(m.temas?'':' (sin temas cargados)'))});a.disabled=!x;a.dispatchEvent(new Event('change'))};
  if(vistas[sig]){c.value=sig;c.onchange()}
})();
</script>
<?php else: ?>

<?php if (!$horario): ?>
<section class="card pl-sec pl-paso" id="horario">
  <h2>Paso 2 de 2 · Captura tu horario de clase</h2>
  <p>Con tus días y horas calculamos en qué fecha cae cada tema, sin contar días festivos ni vacaciones.</p>
  <?php $filasHorario = array_fill(0, 3, ['dia' => 0, 'inicio' => '', 'fin' => '', 'salon' => '']); require __DIR__ . '/_horario.php'; ?>
</section>
<?php endif; ?>

<section class="card pl-sec" id="planeacion">
  <h2>Temas y fechas</h2>
  <p class="texto-suave" style="margin-top:0"><?= e($asignatura['nombre']) ?> · <?= e($asignatura['siglas']) ?>, plan <?= (int) $asignatura['anio'] ?>. <?= e($origen) ?></p>
  <?php if (!$temas): ?><p class="flash flash-alerta" role="note">El programa de esta asignatura todavía no tiene sus temas cargados. Avisa a la Subdirección Académica para que los agregue.</p><?php endif; ?>
  <div class="tabla-contenedor"><table class="tabla" data-no-tools data-no-cards><thead><tr><th style="width:210px">Fechas</th><th>Tema</th></tr></thead><tbody>
  <?php foreach ($programa['filas'] as $f): ?>
    <tr><td><?= $f['fechas'] !== '' ? e($f['fechas']) : '<span class="chip estado-pendiente">Ya no cabe en el semestre</span>' ?></td><td>
      <?php if ($f['examen']): $x = $mapa['parciales'][$f['examen']]; ?><span class="pl-ex"><?= e(Clases::EXAMENES[$f['examen']]) ?><?= $x['fijado'] ? ': ' . e(Clases::momento($x['fecha'], $x['hora'])) : ' (fecha por confirmar)' ?></span> <span class="texto-suave">y su revisión</span><br><?php endif; ?>
      <?php foreach ($f['temas'] as $t): ?><?= e($t['clave'] . ' ' . $t['titulo']) ?><br><?php endforeach; ?>
      <?php if (!$f['temas'] && !$f['examen']): ?><span class="texto-suave">Sin tema planeado</span><?php endif; ?>
    </td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php if (!$mapa['semanas']): ?><p class="texto-suave">El calendario escolar de <?= e($g['periodo']) ?> todavía no está cargado, por eso no hay fechas.</p>
  <?php else: ?><p class="texto-suave" style="margin-bottom:0">Las fechas ya descuentan días festivos y vacaciones, y dejan libres las semanas de los parciales que marca el calendario escolar.</p><?php endif; ?>
</section>

<section class="card pl-sec" id="examenes">
  <h2>Exámenes</h2>
  <p class="texto-suave" style="margin-top:0">Elige en cuál de tus clases aplicarás cada parcial, dentro del periodo que marca el calendario escolar. Cada vez que guardes o cambies una fecha, tus alumnos reciben un aviso en Traza y la ven en su calendario.</p>
  <?php foreach (Clases::PARCIALES as $tipo): $x = $mapa['parciales'][$tipo]; $clases = Clases::clasesParaExamen($g, $tipo); $sel = $x['fecha'] !== null && $x['hora'] !== null ? $x['fecha'] . '|' . $x['hora'] : ''; ?>
  <form method="post" action="<?= url("clases/$id/examen") ?>" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-bottom:12px"><?= $csrf ?><input type="hidden" name="tipo" value="<?= $tipo ?>">
    <label style="flex:2 1 260px;margin:0"><?= e(Clases::EXAMENES[$tipo]) ?> <span class="texto-suave"><?= $x['periodo'] ? '(periodo oficial: ' . e(Clases::rango($x['periodo'][0], $x['periodo'][count($x['periodo']) - 1])) . ')' : '' ?><?= $x['fijado'] ? '' : ' · sin fijar' ?></span>
      <select name="clase" required data-sin-filtro><option value="">Elige la clase…</option><?php foreach ($clases as $k => $txt): ?><option value="<?= e($k) ?>"<?= $k === $sel ? ' selected' : '' ?>><?= e($txt) ?></option><?php endforeach; ?></select></label>
    <label style="flex:1 1 140px;margin:0">Salón (opcional)<input type="text" name="salon" maxlength="60" value="<?= e($x['salon']) ?>"></label>
    <button class="btn <?= $x['fijado'] ? '' : 'btn-primario' ?>"<?= $clases ? '' : ' disabled' ?>><?= $x['fijado'] ? 'Cambiar fecha y avisar' : 'Fijar fecha y avisar' ?></button>
  </form>
  <?php endforeach; ?>
  <?php if (!$horario): ?><p class="flash flash-alerta" role="note">Para fijar los parciales primero captura el horario del grupo.</p><?php endif; ?>
  <h3 style="font-size:15px;margin-bottom:6px">Ordinario, extraordinario y título de suficiencia</h3>
  <p class="texto-suave" style="margin-top:0">Estas fechas las publica la Subdirección Académica: son las mismas para todos los grupos de la asignatura.</p>
  <ul style="margin:0;padding-left:18px"><?php foreach (array_diff(array_keys(Clases::EXAMENES), Clases::PARCIALES) as $tipo): $x = $ex[$tipo] ?? null; ?>
    <li><strong><?= e(Clases::EXAMENES[$tipo]) ?>:</strong> <?= $x ? e(Clases::momento((string) $x['fecha'], (string) $x['hora']) . ($x['salon'] !== '' ? ', ' . $x['salon'] : '')) : '<span class="texto-suave">por publicarse</span>' ?></li><?php endforeach; ?></ul>
</section>
<?php if ($temas): ?>
<section class="card pl-sec" id="avance">
  <h2>Planeado contra lo que has visto</h2>
  <p class="texto-suave" style="margin-top:0">Se llena solo cada vez que pasas lista y confirmas el tema. Sesiones registradas: <?= (int) $reporte['sesiones']['total'] ?><?= $reporte['sesiones']['sin_confirmar'] ? ' (' . (int) $reporte['sesiones']['sin_confirmar'] . ' sin confirmar tema)' : '' ?>.</p>
  <details><summary style="cursor:pointer;font-weight:600;padding:6px 0">Ver el avance tema por tema</summary>
  <div class="tabla-contenedor"><table class="tabla" data-no-tools data-no-cards><thead><tr><th>Tema</th><th>Planeado</th><th>Visto</th><th>Resultado</th></tr></thead><tbody>
  <?php foreach ($reporte['temas'] as $t): ?><tr><td><?= e($t['clave'] . ' ' . $t['titulo']) ?></td><td><?= e($t['planeado']) ?></td><td><?= e($t['visto']) ?></td><td><?= $estados[$t['estado']] !== '' ? '<span class="chip ' . $estados[$t['estado']] . '">' . e(ucfirst($t['estado'])) . '</span>' : '<span class="texto-suave">' . e(ucfirst($t['estado'])) . '</span>' ?></td></tr><?php endforeach; ?>
  </tbody></table></div></details>
  <p style="margin-bottom:0"><a class="btn" href="<?= url("clases/$id/reporte") ?>"><?= icono('descargar') ?> Descargar planeado contra ejecutado</a></p>
</section>

<section class="card pl-sec" id="editar">
  <h2>Editar mi planeación</h2>
  <p style="margin-top:0">En cada tema escribe en qué semana de clase lo empiezas y en cuál lo terminas (de la 1 a la <?= Clases::SEMANAS ?>). Si te lleva una sola semana, pon el mismo número en los dos cuadros. No cuentes las semanas de parcial: esas las acomoda solo el calendario escolar.</p>
  <p class="texto-suave">Las observaciones son opcionales: anota si faltó o sobró tiempo. Junto con el reporte de lo visto, sirven a la comisión de la próxima reestructuración del plan para decidir qué cambiar.</p>
  <form method="post" action="<?= url("clases/$id/planeacion") ?>"><?= $csrf ?>
    <?php $unidad = null; foreach ($temas as $t): $tid = (int) $t['id']; $p = $plan['temas'][$tid] ?? ['semana' => 1, 'hasta' => 1, 'nota' => '']; ?>
      <?php if ($unidad !== (int) $t['unidad']): $unidad = (int) $t['unidad']; ?><h3 class="pl-uni">Unidad <?= $unidad ?><?= $t['unidad_titulo'] !== '' ? ' · ' . e($t['unidad_titulo']) : '' ?></h3><?php endif; ?>
      <div class="pl-tema">
        <span><strong><?= e($t['clave']) ?></strong> <?= e($t['titulo']) ?></span>
        <span class="pl-sem">Semana <input type="number" name="semana[<?= $tid ?>]" min="1" max="<?= Clases::SEMANAS ?>" required value="<?= (int) $p['semana'] ?>" aria-label="Semana en que empieza el tema <?= e($t['clave']) ?>"> a la
          <input type="number" name="hasta[<?= $tid ?>]" min="1" max="<?= Clases::SEMANAS ?>" required value="<?= (int) $p['hasta'] ?>" aria-label="Semana en que termina el tema <?= e($t['clave']) ?>"></span>
        <span class="pl-nota"><input type="text" name="nota[<?= $tid ?>]" maxlength="300" value="<?= e($p['nota']) ?>" placeholder="Observaciones (opcional): faltó tiempo, sobra una semana…" aria-label="Observaciones del tema <?= e($t['clave']) ?>"></span>
      </div>
    <?php endforeach; ?>
    <div class="acciones-formulario"><button class="btn btn-primario">Guardar mi planeación</button></div>
  </form>
  <?php if ($plan['origen'] === 'propia'): ?>
  <form method="post" action="<?= url("clases/$id/planeacion/restaurar") ?>" onsubmit="return confirm('¿Descartar tu planeación y volver a la de la Facultad? Se pierden tus cambios y observaciones.')" style="margin-top:10px"><?= $csrf ?><button class="btn btn-mini">Volver a la planeación de la Facultad</button></form>
  <?php endif; ?>
</section>
<script>
// Al mover la semana de inicio, la de término la acompaña si quedó atrás.
document.querySelectorAll('.pl-sem').forEach(function(s){var i=s.querySelectorAll('input');i[0].addEventListener('change',function(){if(+i[1].value<+i[0].value)i[1].value=i[0].value})});
</script>
<?php endif; ?>

<?php if ($horario): ?>
<section class="card pl-sec" id="horario">
  <details><summary style="cursor:pointer;font-weight:600">Cambiar el horario del grupo</summary>
    <p class="texto-suave">Si cambias de días, las fechas de la planeación se recalculan. Un parcial ya fijado conserva su fecha hasta que la cambies.</p>
    <?php $filasHorario = array_merge($horario, [['dia' => 0, 'inicio' => '', 'fin' => '', 'salon' => '']]); require __DIR__ . '/_horario.php'; ?>
  </details>
</section>
<?php endif; ?>
<?php endif; ?>
