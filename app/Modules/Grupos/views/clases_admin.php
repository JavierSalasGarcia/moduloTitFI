<?php /** @var string $periodo @var array $periodos @var array $ventana @var array $total @var string $programa @var string $materia @var array $porMateria @var array $detalle
 * @var int $nGrupos @var array $asignaturas @var array $examenes @var array $disponibilidades @var array $errores @var array $uso */
use App\Core\Auth;
use App\Modules\Grupos\Services\Clases;
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$base = 'clases/administracion?periodo=' . rawurlencode($periodo);
$celda = static fn(int $n, int $de): string => '<td style="text-align:center">' . ($n === $de && $de > 0 ? '<span class="chip estado-resuelto">' : ($n === 0 ? '<span class="chip estado-pendiente">' : '<span class="chip">')) . $n . '/' . $de . '</span></td>';
$si = static fn($v, string $txt = 'Sí'): string => $v ? '<span class="chip estado-resuelto">' . e($txt) . '</span>' : '<span class="texto-suave">—</span>';
$tiposFinales = array_diff_key(Clases::EXAMENES, array_flip(Clases::PARCIALES)); ?>
<style>.ca-sec{padding:20px;margin-bottom:18px}.ca-sec h2{margin-top:0;font-size:18px}.ca-fila{display:flex;gap:10px;flex-wrap:wrap;align-items:end}.ca-fila label{margin:0}</style>
<form method="get" action="<?= url('clases/administracion') ?>" class="ca-fila" style="margin-bottom:16px"><label>Semestre<select name="periodo" onchange="this.form.submit()"><?php foreach ($periodos as $p): ?><option<?= $p === $periodo ? ' selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?></select></label>
  <a class="btn" href="<?= url('acuerdos-evaluacion?ver=todos') ?>">Todos los grupos</a><a class="btn" href="<?= url('clases/administracion/catalogo') ?>">Catálogo de grupos</a><a class="btn" href="<?= url('acuerdos-evaluacion/cargar') ?>">Cargar grupos con Excel</a><a class="btn" href="<?= url('clases/administracion/tutoria?periodo=' . rawurlencode($periodo)) ?>">Parciales para tutoría</a><a class="btn" href="<?= url('clases/administracion/alerta?periodo=' . rawurlencode($periodo)) ?>">Alerta temprana</a></form>

<section class="card ca-sec" id="avance">
  <h2>Avance del semestre <?= e($periodo) ?></h2>
  <p class="texto-suave" style="margin-top:0">De lo general a lo particular: toca una carrera para ver sus asignaturas y una asignatura para ver a cada profesor. <?= $nGrupos ?> grupos en total.</p>
  <?php if (!$total): ?><p>Todavía no hay grupos cargados en este semestre.</p><?php else: ?>
  <p style="margin:0 0 8px"><a href="<?= url($base) ?>#avance">Carreras</a><?php if ($programa !== ''): ?> › <a href="<?= url($base . '&programa=' . rawurlencode($programa)) ?>#avance"><?= e($programa) ?></a><?php endif; ?><?php if ($materia !== ''): ?> › <strong><?= e($materia) ?></strong><?php endif; ?></p>
  <div class="tabla-contenedor"><table class="tabla" data-no-tools>
  <?php if ($materia !== ''): ?>
    <thead><tr><th>Profesor</th><th>Grupo</th><th>Horario</th><th>Planeación</th><th>Acuerdo</th><th>Evidencias</th><th>Temas confirmados</th></tr></thead><tbody>
    <?php foreach ($detalle as $g): ?><tr><td><a href="<?= url('acuerdos-evaluacion/' . (int) $g['id']) ?>"><?= e($g['profesor']) ?></a></td><td><?= e($g['grupo']) ?></td><td><?= $si($g['horario']) ?></td>
      <td><?= (int) $g['planeacion'] === 2 ? $si(true, 'Propia') : ((int) $g['planeacion'] === 1 ? $si(true, 'De la Facultad') : $si(false)) ?> <?php if ((int) $g['planeacion']): ?><a href="<?= url('clases/' . (int) $g['id'] . '/planeacion') ?>">ver</a><?php endif; ?></td>
      <td><?= $si($g['acuerdo']) ?></td><td><?= $si($g['evidencias']) ?> <?php if ($g['evidencias']): ?><a href="<?= url('clases/' . (int) $g['id'] . '/evidencias') ?>">ver</a><?php endif; ?></td><td><?= (int) $g['confirmadas'] ?> de <?= (int) $g['sesiones'] ?> sesiones</td></tr><?php endforeach; ?>
  <?php else: $filas = $programa !== '' ? $porMateria : $total; ?>
    <thead><tr><th><?= $programa !== '' ? 'Asignatura' : 'Carrera' ?></th><th>Grupos</th><th>Con horario</th><th>Con planeación</th><th>Con acuerdo</th><th>Con evidencias</th></tr></thead><tbody>
    <?php foreach ($filas as $k => $r): ?><tr><td><a href="<?= url($base . '&programa=' . rawurlencode($programa !== '' ? $programa : (string) $k) . ($programa !== '' ? '&materia=' . rawurlencode((string) $k) : '')) ?>#avance"><strong><?= e((string) $k) ?></strong></a></td>
      <td style="text-align:center"><?= $r['grupos'] ?></td><?= $celda($r['horario'], $r['grupos']) . $celda($r['planeacion'], $r['grupos']) . $celda($r['acuerdo'], $r['grupos']) . $celda($r['evidencias'], $r['grupos']) ?></tr><?php endforeach; ?>
  <?php endif; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>

<section class="card ca-sec" id="pase-de-lista">
  <h2>Pase de lista en Traza FI</h2>
  <?php if (!$uso['total']): ?><p style="margin:0">Todavía no hay grupos cargados en este semestre.</p><?php else: ?>
  <p style="margin-top:0"><strong><?= (int) $uso['con_lista'] ?> de <?= (int) $uso['total'] ?></strong> grupos han pasado lista al menos una vez y <strong><?= (int) $uso['recientes'] ?></strong> lo hicieron en los últimos 14 días.</p>
  <a class="btn" href="<?= url('clases/administracion/uso?periodo=' . rawurlencode($periodo)) ?>">Ver grupo por grupo</a>
  <?php endif; ?>
</section>

<section class="card ca-sec" id="disponibilidad">
  <h2>Disponibilidad de profesores para el próximo semestre</h2>
  <p class="texto-suave" style="margin-top:0">Mientras el periodo esté abierto, cada profesor ve al final de «Mis grupos» el formulario para indicar qué asignaturas puede impartir y en qué horarios. <?= $ventana['abierta'] ? '<strong>Hoy está abierto.</strong>' : '<strong>Hoy está cerrado.</strong>' ?></p>
  <form method="post" action="<?= url('clases/administracion/disponibilidad') ?>" class="ca-fila"><?= $csrf ?>
    <label>Semestre que se planea<input type="text" name="semestre" required pattern="20\d\d-[AB]" maxlength="6" value="<?= e($ventana['periodo']) ?>" style="width:120px"></label>
    <label>Se abre el<input type="date" name="desde" required value="<?= e($ventana['desde']) ?>"></label>
    <label>Se cierra el<input type="date" name="hasta" required value="<?= e($ventana['hasta']) ?>"></label>
    <button class="btn btn-primario">Guardar periodo</button></form>
  <h3 style="font-size:15px;margin-bottom:6px">Recibidas para <?= e($ventana['periodo']) ?>: <?= count($disponibilidades) ?></h3>
  <?php if ($disponibilidades): ?>
  <p><a class="btn btn-mini" href="<?= url('clases/administracion/disponibilidad/exportar?periodo=' . rawurlencode($ventana['periodo'])) ?>"><?= icono('descargar') ?> Descargar en Excel (CSV)</a></p>
  <div class="tabla-contenedor"><table class="tabla"><thead><tr><th>Profesor</th><th>Asignaturas que puede impartir</th><th>Horarios disponibles</th><th>Observaciones</th></tr></thead><tbody>
  <?php foreach ($disponibilidades as $d): ?><tr><td><?= e($d['profesor']) ?></td><td><?php foreach ($d['asignaturas'] as $a): ?><?= e($a['nombre'] . ' (' . $a['siglas'] . ')') ?><?= (int) $a['definitividad'] ? ' <span class="chip estado-resuelto">Definitividad</span>' : '' ?><br><?php endforeach; ?></td><td><?= e($d['horario']) ?></td><td><?= e($d['observaciones']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php else: ?><p class="texto-suave" style="margin:0">Aún no hay respuestas para ese semestre.</p><?php endif; ?>
</section>

<section class="card ca-sec" id="examenes">
  <h2>Exámenes ordinario, extraordinario y a título</h2>
  <p class="texto-suave" style="margin-top:0">La fecha y la hora son las mismas para todos los grupos de la asignatura. Cada vez que cargas o cambias un examen, sus alumnos y profesores reciben un aviso en Traza y lo ven en su calendario. Los parciales los fija cada profesor en su planeación.</p>
  <?php if ($errores): ?><div class="flash flash-error" role="alert"><strong>El archivo no se cargó:</strong><ul style="margin:6px 0 0"><?php foreach ($errores as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <h3 style="font-size:15px;margin-bottom:6px">Cargar con Excel</h3>
  <form method="post" action="<?= url('clases/administracion/examenes') ?>" enctype="multipart/form-data" class="ca-fila"><?= $csrf ?><input type="hidden" name="periodo" value="<?= e($periodo) ?>">
    <label style="flex:1 1 260px">Archivo de Excel o CSV<input type="file" name="archivo" required accept=".xlsx,.csv"></label><button class="btn btn-primario">Cargar exámenes</button>
    <a class="btn" href="<?= url('clases/administracion/examenes/plantilla') ?>"><?= icono('descargar') ?> Plantilla</a></form>
  <p class="texto-suave">Columnas: programa (siglas), asignatura (como en el plan vigente), tipo (ordinario, extraordinario o título), fecha, hora y salón. Si un renglón está mal no se guarda ninguno.</p>
  <h3 style="font-size:15px;margin-bottom:6px">O capturar uno</h3>
  <?php if ($asignaturas): ?>
  <form method="post" action="<?= url('clases/administracion/examen') ?>" class="ca-fila"><?= $csrf ?><input type="hidden" name="periodo" value="<?= e($periodo) ?>">
    <label style="flex:2 1 260px">Asignatura<select name="asignatura_id" required><option value="">Elige la asignatura…</option><?php foreach ($asignaturas as $a): ?><option value="<?= (int) $a['id'] ?>"><?= e($a['nombre'] . ' — ' . $a['siglas'] . ' (' . $a['grupos'] . ((int) $a['grupos'] === 1 ? ' grupo)' : ' grupos)')) ?></option><?php endforeach; ?></select></label>
    <label>Examen<select name="tipo" required data-sin-filtro><?php foreach ($tiposFinales as $k => $n): ?><option value="<?= $k ?>"><?= e($n) ?></option><?php endforeach; ?></select></label>
    <label>Fecha<input type="date" name="fecha" required></label><label>Hora<input type="time" class="campo-hora" name="hora" required></label>
    <label>Salón (opcional)<input type="text" name="salon" maxlength="60" style="width:120px"></label><button class="btn">Guardar y avisar</button></form>
  <?php else: ?><p class="texto-suave">Aparecerán aquí las asignaturas cuando haya grupos cargados en <?= e($periodo) ?>.</p><?php endif; ?>
  <?php if ($examenes): ?>
  <h3 style="font-size:15px;margin-bottom:6px">Cargados: <?= count($examenes) ?></h3>
  <div class="tabla-contenedor"><table class="tabla"><thead><tr><th>Asignatura</th><th>Carrera</th><th>Examen</th><th>Fecha y hora</th><th>Salón</th></tr></thead><tbody>
  <?php foreach ($examenes as $x): ?><tr><td><?= e($x['nombre']) ?></td><td><?= e($x['siglas']) ?></td><td><?= e(Clases::EXAMENES[$x['tipo']]) ?></td><td><?= e(Clases::momento((string) $x['fecha'], (string) $x['hora'])) ?></td><td><?= e($x['salon']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</section>
