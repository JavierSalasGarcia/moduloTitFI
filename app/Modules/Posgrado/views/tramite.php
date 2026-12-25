<?php
use App\Core\Auth;
use App\Modules\Posgrado\Catalogo;
use App\Modules\Posgrado\Flujo;
use App\Modules\Posgrado\Services\Firmas;
use App\Modules\Titulacion\Services\ReglasExamen;

include __DIR__ . '/_estilos.php';

$base = 'posgrado/tramite/' . (int) $t['id'];
$i = $t['datos']['interesado'] ?? [];
$s = $t['datos']['sinodo'] ?? [];
$paso = $ev['paso'];
$actual = (int) $ev['actual'];
$momentos = Catalogo::momentos();
$editable = $puedeEditar;
// El director o codirector ayuda a capturar los datos y a subir los PDF; pedir el voto, firmar y proponer el sínodo son del egresado.
$rolDireccion = $rolDireccion ?? null;
$captura = $puedeCapturar ?? $puedeEditar;
$prog = $ev['hitos']['programacion']['datos'] ?? [];
$res = $ev['hitos']['resultado']['datos'] ?? [];
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$sel = static fn(string $a, string $b): string => $a === $b ? ' selected' : '';
$chk = static fn(bool $b): string => $b ? ' checked' : '';
$maxMb = (int) $maxMb;
$cotejado = isset($ev['hitos']['cotejo']);
$firmas = $ev['firmas'];
$pv = $ev['previo'];
// Para el sínodo: NAB del programa y el comité del egresado (asesor, coasesor y tutor) que se rellena al elegir el tipo.
$progSinodo = \App\Modules\Posgrado\Services\Comites::programaDeTramite($i);
$nabLista = $progSinodo ? \App\Modules\Posgrado\Services\Comites::nab($progSinodo['id']) : [];
$comiteJs = [];
foreach (['director', 'codirector', 'tutor'] as $rolC) {
    if (trim((string) ($i[$rolC . '_nombre'] ?? '')) !== '') {
        $comiteJs[$rolC] = ['nombre' => \App\Core\Persona::conGrado((string) ($i[$rolC . '_grado'] ?? ''), (string) $i[$rolC . '_nombre']), 'correo' => (string) ($i[$rolC . '_correo'] ?? '')];
    }
}
$comiteJs = json_encode($comiteJs, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG);
$recordatorios = $recordatorios ?? [];
$puedeRecordar = $puedeRecordar ?? false;
?>
<div class="pos-cabecera">
  <div>
    <p class="pos-volver"><?php if ($rolDireccion): ?><a href="<?= url('posgrado/asesorados') ?>">← Mis asesorados</a><?php else: ?><a href="<?= url('posgrado') ?>">← Mi trámite de grado</a><?php endif; ?></p>
    <p class="texto-secundario">Folio <strong><?= e($t['folio']) ?></strong><?= ($i['programa'] ?? '') !== '' ? ' · ' . e((string) $i['programa']) : '' ?></p>
  </div>
  <div>
    <span class="estado estado-<?= e($t['estado'] === 'concluido' ? 'concluida' : $t['estado']) ?>"><?= e(Catalogo::estados()[$t['estado']] ?? $t['estado']) ?></span>
    <?php if ($esPersonal && !$esDueno): ?> <a class="btn btn-mini" href="<?= url('posgrado/gestion/' . (int) $t['id']) ?>">Abrir en validación</a><?php endif; ?>
  </div>
</div>

<?php if ($rolDireccion): ?>
<p class="pos-nota" role="note" style="margin-bottom:14px">Ves este expediente como <?= $rolDireccion === 'codirector' ? 'codirector(a)' : 'director(a)' ?> de tesis. Puedes capturar los datos del egresado y subir sus PDF; los datos de la dirección de tesis, pedir el voto, firmar y proponer el sínodo le corresponden al egresado. Lo que hagas queda en su bitácora con tu nombre.</p>
<?php endif; ?>
<div class="pos-pila">
  <?php if ($t['estado'] === 'abandonado'): ?>
  <section class="pos-paso espera" aria-labelledby="pos-paso-titulo">
    <p class="pos-paso-etiqueta">Trámite en pausa</p>
    <h2 id="pos-paso-titulo">Dejaste este trámite en pausa</h2>
    <p>Lo dejaste<?= !empty($t['abandonado_en']) ? ' el ' . e(fecha_corta((string) $t['abandonado_en'])) : '' ?> cuando ibas en «<?= e((string) ($momentos[$actual]['titulo'] ?? '')) ?>». Todo lo que llevas se conserva tal como estaba; mientras siga en pausa nadie puede firmar nada en él.</p>
    <?php if ($esDueno): ?>
    <form method="post" action="<?= url($base . '/retomar') ?>"><?= $csrf ?><button class="btn btn-primario" type="submit">Retomar este trámite</button></form>
    <?php endif; ?>
  </section>
  <?php else: ?>
  <section class="pos-paso <?= e($paso['turno']) ?>" aria-labelledby="pos-paso-titulo">
    <p class="pos-paso-etiqueta"><?= $paso['turno'] === 'personal' ? 'Ahora le toca a la Auxiliar de Estudios Avanzados' : ($paso['turno'] === 'nadie' ? 'Tu trámite' : ($paso['turno'] === 'espera' ? ($rolDireccion ? 'Siguiente paso de tu asesorado · en espera' : 'Tu siguiente paso · en espera') : ($rolDireccion ? 'Siguiente paso de tu asesorado' : 'Tu siguiente paso'))) ?></p>
    <h2 id="pos-paso-titulo"><?= e($paso['titulo']) ?></h2>
    <p><?= e($paso['texto']) ?></p>
    <?php if ($paso['turno'] === 'tuyo' && $paso['boton'] && $editable): ?>
      <a class="btn btn-primario" href="#<?= e((string) $paso['ancla']) ?>"><?= e($paso['boton']) ?> <?= icono('flecha-der', 16) ?></a>
    <?php elseif ($paso['turno'] === 'espera'): ?>
      <?php if (!empty($paso['reenviar']) && $editable): ?>
        <form method="post" action="<?= url($base . '/firma/' . (int) $paso['reenviar'] . '/reenviar') ?>"><?= $csrf ?><input type="hidden" name="volver" value="<?= e((string) $paso['ancla']) ?>"><button class="btn btn-primario" type="submit">Reenviar enlace</button></form>
      <?php endif; ?>
      <a class="btn" href="#<?= e((string) $paso['ancla']) ?>">Ver quién falta</a>
    <?php elseif ($paso['turno'] === 'personal'): ?>
      <p class="texto-secundario" style="margin:0">No tienes que hacer nada en la plataforma por ahora; te avisaremos en tus notificaciones y por correo.</p>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php
  // Barra general: todos los requisitos del trámite (previo y definitivo, sin repetir los que comparten) y los momentos hechos.
  $unicos = [];
  foreach (array_merge($pv['hecho'] ? [] : $pv['requisitos'], $ev['requisitos']) as $kReq => $rReq) {
      if (($rReq['cuenta'] ?? true) !== false && !isset($unicos[$kReq])) {
          $unicos[$kReq] = !empty($rReq['listo']);
      }
  }
  $totalReq = count($unicos);
  $listosReq = count(array_filter($unicos));
  $pctReq = $totalReq > 0 ? (int) round(100 * $listosReq / $totalReq) : 0;
  $momentosHechos = count(array_filter($ev['hecho']));
  ?>
  <div class="pos-avance" role="group" aria-label="Avance general de tu trámite">
    <strong><?= $listosReq ?> de <?= $totalReq ?> requisitos listos · <?= $momentosHechos ?> de 5 momentos</strong>
    <div class="pos-barra" role="progressbar" aria-label="Requisitos listos de todo el trámite" aria-valuemin="0" aria-valuemax="<?= $totalReq ?>" aria-valuenow="<?= $listosReq ?>"><i style="width:<?= $pctReq ?>%"></i></div>
  </div>

  <nav aria-label="Avance de tu trámite">
    <ol class="pos-momentos">
      <?php foreach ($momentos as $n => $m):
        $clase = $ev['hecho'][$n] ? 'hecho' : ($n === $actual ? 'actual' : 'pendiente'); ?>
        <li class="<?= $clase ?>"<?= $n === $actual ? ' aria-current="step"' : '' ?>>
          <a href="#momento-<?= (int) $n ?>"><span class="pos-num" aria-hidden="true"><?= $ev['hecho'][$n] ? '✓' : ($n ? (int) $n : 'P') ?></span><?= e($m['breve']) ?><span class="sr-only"> (<?= $clase === 'hecho' ? 'hecho' : ($clase === 'actual' ? 'en curso' : 'pendiente') ?>)</span></a>
        </li>
      <?php endforeach; ?>
    </ol>
  </nav>

  <?php if ($t['estado'] === 'abierto' && !$ev['completo']) { include __DIR__ . '/_checklist.php'; } ?>
  <?php include __DIR__ . '/_oficios.php'; ?>

  <?php if ($puedeRecordar && $recordatorios): ?>
  <section class="tarjeta" id="recordatorios" aria-labelledby="rec-titulo">
    <h2 id="rec-titulo" style="font-size:16px">Quién falta y recordatorios</h2>
    <p class="texto-secundario" style="margin:0 0 8px">Si alguien no ha hecho su parte, mándale un recordatorio. A cada quien se le puede recordar una vez cada <?= (int) \App\Modules\Posgrado\Services\Recordatorios::HORAS ?> horas; a los firmantes se les envía un enlace nuevo.</p>
    <ul class="pos-firmantes">
      <?php foreach ($recordatorios as $clave => $r): ?>
        <li><div><strong><?= e($r['a']) ?></strong><br><small class="texto-secundario"><?= e($r['que']) ?><?= $r['ultimo'] ? ' · ' . e(\App\Modules\Posgrado\Services\Recordatorios::hace($r['ultimo'])) : '' ?></small></div>
          <form method="post" action="<?= url($base . '/recordar') ?>"><?= $csrf ?><input type="hidden" name="a" value="<?= e((string) $clave) ?>"><input type="hidden" name="desde" value="tramite"><input type="hidden" name="volver" value="recordatorios">
            <button class="btn btn-mini" type="submit"<?= $r['disponible'] ? '' : ' disabled title="Ya se le recordó hace poco"' ?>>Enviar recordatorio</button></form></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <?php /* ---------------------------------------------------------------- Examen previo */ ?>
  <details class="pos-momento <?= $actual === 0 ? 'actual' : '' ?>" id="momento-0" <?= $actual === 0 ? 'open' : '' ?>>
    <summary><?= e($momentos[0]['titulo']) ?> <small><?= $pv['hecho'] ? ($pv['externo'] ? '· Presentado fuera de Traza FI' : '· Hecho') : '· ' . (int) $pv['listos'] . ' de ' . (int) $pv['total'] . ' requisitos' ?></small></summary>
    <div class="pos-momento-cuerpo">
      <?php if ($pv['externo']): ?>
        <div class="pos-ok">La Auxiliar de Estudios Avanzados registró tu examen previo<?= ($i['fecha_previo'] ?? '') !== '' ? ' del ' . e(Flujo::fechaLarga((string) $i['fecha_previo'])) : '' ?>, presentado antes de Traza FI.</div>
      <?php elseif ($pv['hecho']): $rp = $pv['resultado'] ?? []; ?>
        <div class="pos-ok"><strong>Examen previo realizado</strong> el <?= e(Flujo::fechaLarga((string) ($rp['fecha'] ?? ''))) ?>. Atiende con tu director las observaciones del sínodo antes de pedir tu voto aprobatorio.<?= !empty($rp['observaciones']) ? '<br><small>Nota de la Auxiliar de Estudios Avanzados: ' . e((string) $rp['observaciones']) . '</small>' : '' ?></div>
      <?php else: ?>
        <p>En el examen previo tu sínodo revisa tu tesis concluida. Se tramita aquí: <?= $rolDireccion ? 'tú o el egresado proponen' : 'tú o tu director proponen' ?> fecha y sínodo, el director firma en línea la solicitud dirigida a la Coordinación de Estudios Avanzados y cada sinodal su visto bueno; la Auxiliar de Estudios Avanzados lo programa, la Coordinación firma las invitaciones y cada sinodal acusa de recibido en línea. Entre la entrega total de requisitos y el examen debe haber al menos <?= Catalogo::PREVIO_DIAS_MINIMOS ?> días hábiles (sugerimos <?= Catalogo::PREVIO_DIAS_SUGERIDOS ?>).</p>
        <p class="pos-nota"><strong>Todo esto se envía antes de solicitar el examen de grado.</strong> Si ya presentaste tu previo antes de usar Traza FI, sube aquí sus requisitos y pide a la Auxiliar de Estudios Avanzados que lo registre.</p>

        <h3 class="pos-sub" id="previo-requisitos">Requisitos del examen previo</h3>
        <ul class="pos-lista">
          <?php foreach ($pv['requisitos'] as $fila) {
              $prefijo = 'prev-';
              $puedeSubir = $captura && !$cotejado && ($fila['clave'] !== 'reporte_previo' || $pv['programado']);
              include __DIR__ . '/_doc.php';
          } ?>
          <li class="pos-doc"><span class="pos-icono <?= $pv['firmasOk'] ? 'pos-e-ok' : 'pos-e-pend' ?>" aria-hidden="true"></span><div><h4>Oficio de solicitud de evaluación previa (3) y visto bueno del sínodo (4)</h4><p class="pos-ayuda">Se firman en línea al enviar la propuesta de abajo.</p></div></li>
        </ul>

        <h3 class="pos-sub" id="previo-propuesta">Propuesta del examen previo</h3>
        <?php
        $p0 = $t['datos']['previo'] ?? [];
        $mp = $p0['miembros'] ?? [];
        if (!$mp) {
            foreach (['director', 'codirector'] as $rol) {
                if (trim((string) ($i[$rol . '_nombre'] ?? '')) !== '') {
                    $mp[] = ['nombre' => \App\Core\Persona::conGrado((string) ($i[$rol . '_grado'] ?? ''), (string) $i[$rol . '_nombre']), 'tipo' => $rol, 'correo' => (string) ($i[$rol . '_correo'] ?? ''), 'externo' => 0];
                }
            }
        }
        $editaPrevio = $captura && !$pv['programado'];
        if (!$pv['propuestaEnviada'] && $pv['requisitosOk']): ?>
          <p class="pos-nota">Elige una fecha a partir del <strong><?= e(Flujo::fechaLarga($previoMinima)) ?></strong>; te sugerimos del <strong><?= e(Flujo::fechaLarga($previoSugerida)) ?></strong> en adelante. Si la entrega de requisitos se retrasa, la Auxiliar de Estudios Avanzados cuenta los <?= Catalogo::PREVIO_DIAS_MINIMOS ?> días hábiles desde la entrega total.</p>
        <?php endif; ?>
        <?php if ($pv['propuestaEnviada']): ?><details class="pos-grupo"><summary>Propuesta: <?= e(Flujo::fechaLarga((string) ($p0['fecha'] ?? ''))) ?>, <?= e((string) ($p0['hora'] ?? '')) ?> horas<?= $editaPrevio ? ' · ver o cambiar' : '' ?></summary><?php endif; ?>
        <form class="formulario" method="post" action="<?= url($base . '/previo') ?>" data-draft="posgrado-previo">
          <?= $csrf ?>
          <fieldset class="pos-fieldset" <?= $editaPrevio ? '' : 'disabled' ?>>
            <legend>Sínodo propuesto: cinco propietarios y dos suplentes</legend>
            <p class="texto-secundario" style="margin:0 0 6px;font-size:13px">Nombre con grado y correo de cada integrante: ahí recibe su enlace para firmar el visto bueno y, después, su invitación. <small><?= e('Cinco propietarios y dos suplentes. A lo más un externo al NAB entre los propietarios y uno entre los suplentes (dos en total).') ?></small></p>
            <?php $etapaRegla = 'previo'; include __DIR__ . '/_regla_sinodo.php'; ?>
            <?php for ($n = 0; $n < Catalogo::PREVIO_MAX_SINODALES; $n++): $m = $mp[$n] ?? []; ?>
              <?php $pref = 'pos-p'; $rotulo = $n < Catalogo::SINODO_PROPIETARIOS ? 'Propietario ' . ($n + 1) : 'Suplente ' . ($n - Catalogo::SINODO_PROPIETARIOS + 1); include __DIR__ . '/_miembro_sinodo.php'; ?>
            <?php endfor; ?>
          </fieldset>
          <fieldset class="pos-fieldset" <?= $editaPrevio ? '' : 'disabled' ?>>
            <legend>Fecha, hora, modalidad y modelo de tesis</legend>
            <div class="pos-campos">
              <label>Fecha propuesta<input type="date" name="fecha" min="<?= e($previoMinima) ?>" value="<?= e((string) ($p0['fecha'] ?? '')) ?>"<?= $pv['requisitosOk'] ? '' : ' disabled' ?>></label>
              <label>Hora propuesta<input type="time" name="hora" min="07:00" max="20:00" step="900" value="<?= e((string) ($p0['hora'] ?? '')) ?>"<?= $pv['requisitosOk'] ? '' : ' disabled' ?>></label>
              <?php if (!$pv['requisitosOk']): ?><p class="pos-nota ancho">La fecha y la hora se habilitan cuando la Auxiliar de Estudios Avanzados valide los documentos de tu examen previo.</p><?php endif; ?>
              <label>Modelo de tesis<select name="modelo"><option value="">Elige…</option><?php foreach (Catalogo::modelosPrevio() as $k => $v): ?><option value="<?= e($k) ?>"<?= $sel($k, (string) ($p0['modelo'] ?? '')) ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
              <?php $cierre = $pv['propuestaEnviada'] ? null : ReglasExamen::errorPeriodo('posgrado', 'previo'); $txtPeriodo = $pv['propuestaEnviada'] ? '' : ReglasExamen::textoPeriodo('posgrado', 'previo'); ?>
              <?php if ($txtPeriodo !== ''): ?><p class="<?= $cierre ? 'pos-alerta' : 'pos-nota' ?> ancho"><?= e($cierre ? $cierre . ' Mientras tanto puedes guardar tu borrador.' : $txtPeriodo) ?></p><?php endif; ?>
              <?php $lineaPrevio = ReglasExamen::enLinea('posgrado', 'previo', (int) $t['id']) || ($pv['propuestaEnviada'] && ($p0['modalidad'] ?? '') === 'en_linea'); ?>
              <div class="ancho"><span style="font-size:13px;font-weight:600">Modalidad</span>
                <div class="pos-radios"><label><input type="radio" name="modalidad" value="presencial"<?= $chk(!$lineaPrevio || ($p0['modalidad'] ?? '') === 'presencial') ?>> Presencial</label><?php if ($lineaPrevio): ?><label><input type="radio" name="modalidad" value="en_linea"<?= $chk(($p0['modalidad'] ?? '') === 'en_linea') ?>> En línea</label><?php endif; ?></div>
                <?php if (!$lineaPrevio): ?><small class="texto-secundario"><?= e(ReglasExamen::textoEnLinea('posgrado')) ?></small><?php endif; ?></div>
              <?php if ($lineaPrevio): ?><label class="ancho">Plataforma (solo en línea)<input type="text" name="plataforma" maxlength="80" placeholder="Microsoft Teams, Zoom…" value="<?= e((string) ($p0['plataforma'] ?? '')) ?>">
                <small>En línea: el sínodo da su consentimiento al firmar el visto bueno; el director programa la reunión, la graba en una USB y entrega el reporte final de observaciones firmado por el sínodo a más tardar <?= Catalogo::PREVIO_REPORTE_DIAS ?> días hábiles después.</small></label><?php endif; ?>
            </div>
          </fieldset>
          <?php if ($editaPrevio): ?><div class="acciones-formulario">
            <?php if ($pv['propuestaEnviada']): ?>
              <button class="btn btn-primario" type="submit">Guardar cambios</button>
              <small class="texto-secundario" style="display:block;margin-top:6px">Si cambias nombres, fecha u hora, la solicitud y el visto bueno se regeneran y se piden de nuevo todas las firmas.</small>
            <?php else: ?>
              <button class="btn" type="submit">Guardar borrador</button>
              <?php if (!$cierre): ?><button class="btn btn-primario" type="submit" name="enviar" value="1">Guardar y enviar a firma</button><?php endif; ?>
              <small class="texto-secundario" style="display:block;margin-top:6px">Al enviar, el director recibe la solicitud y cada integrante el visto bueno, con un enlace personal para firmar en línea.</small>
            <?php endif; ?>
          </div><?php endif; ?>
        </form>
        <?php if ($pv['propuestaEnviada']): ?></details><?php endif; ?>

        <div id="previo-firmas">
        <h3 class="pos-sub">Firmas de la propuesta</h3>
        <?php if (!$pv['propuestaEnviada']): ?>
          <p class="texto-secundario"><?= $pv['faltanPropuesta'] ? 'Cuando completes la propuesta podrás enviarla a firma.' : 'La propuesta aún no se envía a firma.' ?>
            <?php if (!$pv['faltanPropuesta'] && !$pv['faltanDatos']): ?><a href="<?= url($base . '/formato/solicitud_previo') ?>" target="_blank" rel="noopener">Vista previa de la solicitud</a> · <a href="<?= url($base . '/formato/vb_previo') ?>" target="_blank" rel="noopener">vista previa del visto bueno</a><?php endif; ?></p>
        <?php else: ?>
          <?php foreach ($pv['respuestasNo'] as $rn): ?><p class="pos-alerta"><strong><?= e($rn['nombre']) ?></strong> contestó «No» a: <?= e(implode(', ', $rn['preguntas'])) ?>. La Auxiliar de Estudios Avanzados revisará la propuesta.</p><?php endforeach; ?>
          <?php foreach (['solicitud_previo' => 'Solicitud de evaluación previa (la firma el director)', 'vb_previo' => 'Visto bueno del sínodo (lo firma cada integrante)'] as $doc => $etq):
              $docFirmas = $firmas[$doc] ?? null; $g = $ev['generados'][$doc] ?? null; ?>
            <h4 style="margin:12px 0 4px;font-size:14px"><?= e($etq) ?> <?php if ($docFirmas): ?><span class="pos-estado <?= $docFirmas['completo'] ? 'pos-e-ok' : 'pos-e-rev' ?>"><?= $docFirmas['completo'] ? 'Firmado por todos' : 'En firma' ?></span><?php endif; ?>
              <?php if ($g): ?> <a class="btn btn-mini" href="<?= url('posgrado/generado/' . (int) $g['id']) ?>" target="_blank" rel="noopener">Ver PDF</a><?php endif; ?></h4>
            <?php $gestiona = $captura && !$pv['programado']; $volver = 'previo-firmas'; $fechaExamen = ''; include __DIR__ . '/_firmantes.php'; ?>
          <?php endforeach; ?>
        <?php endif; ?>
        </div>

        <div id="previo-invitaciones">
        <?php if ($pv['programado']): $pp = $pv['prog']; ?>
          <h3 class="pos-sub" id="previo-programacion">Examen previo programado</h3>
          <div class="pos-ok"><?= e(Flujo::fechaLarga((string) ($pp['fecha'] ?? ''))) ?> a las <?= e((string) ($pp['hora'] ?? '')) ?> horas, <?= ($pp['modalidad'] ?? '') === 'en_linea' ? 'en línea por ' . e((string) ($pp['plataforma'] ?? '')) : 'en ' . e((string) ($pp['lugar'] ?? '')) ?>.</div>
          <?php foreach (['invitaciones_previo' => 'Oficios de invitación (los firma la Coordinación)', 'acuse_previo' => 'Acuse de entrega de oficios (cada sinodal acusa de recibido en línea)'] as $doc => $etq):
              $docFirmas = $firmas[$doc] ?? null; $g = $ev['generados'][$doc] ?? null; ?>
            <h4 style="margin:12px 0 4px;font-size:14px"><?= e($etq) ?> <?php if ($docFirmas): ?><span class="pos-estado <?= $docFirmas['completo'] ? 'pos-e-ok' : 'pos-e-rev' ?>"><?= $docFirmas['completo'] ? 'Completo' : 'En curso' ?></span><?php endif; ?>
              <?php if ($g && ($doc !== 'invitaciones_previo' || $pv['invitacionesFirmadas'])): ?> <a class="btn btn-mini" href="<?= url('posgrado/generado/' . (int) $g['id']) ?>" target="_blank" rel="noopener">Ver PDF</a><?php endif; ?></h4>
            <?php $gestiona = $captura; $volver = 'previo-invitaciones'; $fechaExamen = ''; include __DIR__ . '/_firmantes.php'; ?>
          <?php endforeach; ?>
          <p class="texto-secundario">Entrega a cada integrante del sínodo su invitación junto con tu tesis. Los acuses deben quedar completos al menos <?= Catalogo::PREVIO_ACUSE_DIAS_ANTES ?> días antes del examen.</p>
          <?php if ($pv['enLinea']): ?><p class="pos-nota">Examen en línea: el director programa la reunión y la envía al sínodo, la graba en una USB y entrega el reporte final de observaciones firmado por el sínodo a más tardar <?= Catalogo::PREVIO_REPORTE_DIAS ?> días hábiles después (súbelo arriba, en «Reporte final de observaciones»; la USB va en persona a la Auxiliar de Estudios Avanzados). El acta en el Libro de Exámenes Previos se llena a mano después.</p><?php endif; ?>
        <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </details>

  <?php /* ---------------------------------------------------------------- Momento 1 */ ?>
  <details class="pos-momento <?= $actual === 1 ? 'actual' : '' ?>" id="momento-1" <?= $actual === 1 ? 'open' : '' ?>>
    <summary>1. <?= e($momentos[1]['titulo']) ?> <small><?= $ev['hecho'][1] ? '· Hecho' : '· ' . (int) $ev['listos'] . ' de ' . (int) $ev['total'] . ' listos' ?></small></summary>
    <div class="pos-momento-cuerpo">
      <?php if ($cotejado): $c = $ev['hitos']['cotejo']['datos']; ?>
        <div class="pos-ok">La Auxiliar de Estudios Avanzados cotejó tus originales el <?= e(Flujo::fechaLarga((string) ($c['fecha'] ?? ''))) ?> a las <?= e((string) ($c['hora'] ?? '')) ?> horas.
          <?php if ($ev['hecho'][1] && isset($ev['generados']['cotejo'])): ?> <a href="<?= url('posgrado/generado/' . (int) $ev['generados']['cotejo']['id']) ?>" target="_blank" rel="noopener">Ver el oficio de cotejo para tu director</a>.
          <?php else: ?> El oficio de cotejo está en firma de la Coordinación.<?php endif; ?></div>
      <?php endif; ?>

      <?php $programaLibros = 0; $donante = (int) $t['alumno_id']; $nivelLibros = 'posgrado'; $consejoLibros = !$cotejado; $esDuenoLibros = (bool) $esDueno;
            include dirname(__DIR__, 2) . '/Libros/views/_aviso_tramite.php'; ?>

      <details id="datos" class="pos-grupo" <?= $ev['faltanDatos'] ? 'open' : '' ?>>
        <summary>Tus datos y los de tu director <span class="pos-cuenta"><?= $ev['faltanDatos'] ? count($ev['faltanDatos']) . ' por capturar' : 'Completos' ?></span></summary>
        <?php $editaDatos = $captura && !$cotejado; ?>
        <form class="formulario" method="post" action="<?= url($base . '/datos') ?>" data-draft="posgrado-datos">
          <?= $csrf ?>
          <fieldset class="pos-fieldset" <?= $editaDatos ? '' : 'disabled' ?>>
            <legend>Datos del interesado</legend>
            <div class="pos-campos">
              <label class="ancho">Tu nombre tal como irá en tu grado
                <input type="text" name="c[nombre]" maxlength="120" value="<?= e((string) ($i['nombre'] ?? '')) ?>" autocomplete="name">
                <small>Con mayúsculas, minúsculas y acentos, igual que en tu CURP.</small></label>
              <div class="ancho"><span style="font-size:13px;font-weight:600">¿Tu nombre lleva acentos?</span>
                <div class="pos-radios"><label><input type="radio" name="c[acentos]" value="si"<?= $chk(($i['acentos'] ?? '') === 'si') ?>> Sí</label><label><input type="radio" name="c[acentos]" value="no"<?= $chk(($i['acentos'] ?? '') === 'no') ?>> No</label></div></div>
              <label>Número de cuenta<input type="text" name="c[cuenta]" inputmode="numeric" maxlength="12" value="<?= e((string) ($i['cuenta'] ?? '')) ?>"></label>
              <?php $progActual = \App\Modules\Posgrado\Services\Comites::programaDeTramite($i); ?>
              <label class="ancho">Programa de posgrado
                <select name="c[programa_id]" required><option value="">Elige tu programa…</option><?php foreach (\App\Modules\Posgrado\Services\Comites::programas() as $pg): ?><option value="<?= (int) $pg['id'] ?>"<?= $progActual && $progActual['id'] === $pg['id'] ? ' selected' : '' ?>><?= e($pg['nombre']) ?></option><?php endforeach; ?></select>
                <small>Los programas que oferta la Facultad; el nivel (maestría o doctorado) se toma de tu elección.</small></label>
              <?php $planPadron = \App\Modules\Posgrado\Catalogo::planDelPadron((int) $t['alumno_id']); ?>
              <div class="pos-dato-fijo"><strong>Plan de estudios</strong><br><?= e($planPadron !== '' ? $planPadron : 'El de tu programa') ?>
                <small style="display:block"><?= $planPadron !== '' ? 'Tomado de SICDE con tu número de cuenta.' : 'Se toma de SICDE en cuanto tu número de cuenta esté validado; mientras, los formatos muestran tu programa.' ?></small></div>
              <label>Periodo en que iniciaste tus estudios<input type="text" name="c[periodo_inicio]" maxlength="5" placeholder="2024B" value="<?= e((string) ($i['periodo_inicio'] ?? '')) ?>"></label>
              <label>Teléfono<input type="tel" name="c[telefono]" maxlength="30" value="<?= e((string) ($i['telefono'] ?? '')) ?>" autocomplete="tel"></label>
              <label>Correo electrónico<input type="email" name="c[correo]" maxlength="120" value="<?= e((string) ($i['correo'] ?? '')) ?>" autocomplete="email"></label>
              <label class="ancho">Ocupación actual<input type="text" name="c[ocupacion]" maxlength="120" value="<?= e((string) ($i['ocupacion'] ?? '')) ?>"></label>
            </div>
          </fieldset>
          <fieldset class="pos-fieldset" <?= $editaDatos ? '' : 'disabled' ?>>
            <legend>Tu trabajo de grado</legend>
            <div class="pos-campos">
              <label class="ancho">Título<textarea name="c[titulo]" rows="2" maxlength="500"><?= e((string) ($i['titulo'] ?? '')) ?></textarea><small>Igual al de tu constancia de registro de protocolo.</small></label>
              <label>Modalidad
                <select name="c[modalidad]"><option value="">Elige…</option><?php foreach (Catalogo::modalidades() as $k => $v): ?><option value="<?= e($k) ?>"<?= $sel($k, (string) ($i['modalidad'] ?? '')) ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
              <?php if (($i['fecha_previo'] ?? '') !== ''): ?>
              <p class="texto-secundario" style="margin:0">Examen previo: <?= e(Flujo::fechaLarga((string) $i['fecha_previo'])) ?> (registrado por la Auxiliar de Estudios Avanzados).</p>
              <?php endif; ?>
              <label>Fecha de registro de tu última calificación<input type="date" name="c[ultima_calificacion]" max="<?= e(date('Y-m-d')) ?>" value="<?= e((string) ($i['ultima_calificacion'] ?? '')) ?>">
                <small>Viene en tu certificado o historial. De ella dependen los plazos del Art. 53 del REA; la Auxiliar de Estudios Avanzados la confirma en el cotejo.</small></label>
            </div>
          </fieldset>
          <datalist id="pos-grados"><?php foreach (Catalogo::grados() as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?></datalist>
          <?php foreach (['director' => 'Director(a) de tesis', 'codirector' => 'Codirector(a) (si tienes)', 'tutor' => 'Tutor(a) (si tienes)'] as $rol => $leyenda): ?>
          <?php $fijoComite = in_array($rol, (array) ($i['comite_registrado'] ?? []), true); ?>
          <fieldset class="pos-fieldset" <?= $editaDatos && !$rolDireccion && !$fijoComite ? '' : 'disabled' ?>>
            <legend><?= e($leyenda) ?></legend>
            <?php if ($fijoComite): ?><p class="pos-nota" style="margin:0 0 8px">Lo registró la Coordinación de tu programa; si algo no es correcto, pídeselo a ella.</p><?php endif; ?>
            <div class="pos-campos">
              <label>Grado<input type="text" name="c[<?= $rol ?>_grado]" list="pos-grados" maxlength="20" placeholder="Dr., Dra., Mtro., Mtra." value="<?= e((string) ($i[$rol . '_grado'] ?? '')) ?>" data-prof-grado="pos-<?= $rol ?>"></label>
              <label>Nombre completo<input type="text" name="c[<?= $rol ?>_nombre]" maxlength="120" value="<?= e((string) ($i[$rol . '_nombre'] ?? '')) ?>" data-prof="pos-<?= $rol ?>" autocomplete="off" placeholder="Escribe el nombre o correo…"></label>
              <label class="ancho">Correo<?= $rol === 'director' ? ' (obligatorio)' : '' ?><input type="email" name="c[<?= $rol ?>_correo]" maxlength="120" value="<?= e((string) ($i[$rol . '_correo'] ?? '')) ?>" data-prof-correo="pos-<?= $rol ?>" autocomplete="off"<?= $rol === 'director' ? ' aria-describedby="ayuda-dir-correo"' : '' ?>>
                <?php if ($rol === 'director'): ?><small id="ayuda-dir-correo">A este correo le llega su enlace personal para firmar en línea el voto aprobatorio y la solicitud.</small><?php endif; ?></label>
            </div>
          </fieldset>
          <?php endforeach; ?>
          <?php if ($editaDatos): ?><div class="acciones-formulario"><button class="btn btn-primario" type="submit"><?= $rolDireccion ? 'Guardar datos' : 'Guardar mis datos' ?></button></div>
          <?php elseif ($cotejado): ?><p class="texto-secundario">Tus datos ya se cotejaron; si algo está mal, pídele a la Auxiliar de Estudios Avanzados que lo corrija.</p><?php endif; ?>
        </form>
      </details>

      <div id="requisitos">
        <h3 class="pos-sub">Tus requisitos</h3>
        <div class="pos-avance">
          <strong><?= (int) $ev['listos'] ?> de <?= (int) $ev['total'] ?> listos</strong>
          <div class="pos-barra" role="progressbar" aria-label="Requisitos listos" aria-valuemin="0" aria-valuemax="<?= (int) $ev['total'] ?>" aria-valuenow="<?= (int) $ev['listos'] ?>"><i style="width:<?= $ev['total'] > 0 ? round(100 * $ev['listos'] / $ev['total']) : 0 ?>%"></i></div>
        </div>
        <p class="texto-secundario" style="margin:0 0 8px">Sube cada documento escaneado en PDF. <?= $cotejado ? '' : e(Catalogo::AVISO_COTEJO) ?> El voto aprobatorio y tu formato de datos se firman en línea.</p>
        <?php
        $porGrupo = [];
        foreach ($ev['requisitos'] as $r) {
            $porGrupo[$r['grupo']][] = $r;
        }
        foreach (Catalogo::grupos() as $g => $nombreGrupo):
            $filas = $porGrupo[$g] ?? [];
            if (!$filas) {
                continue;
            }
            $cuentan = array_filter($filas, static fn(array $r): bool => $r['cuenta'] ?? true);
            $hechos = count(array_filter($cuentan, static fn(array $r): bool => $r['listo']));
            $abrir = !$cotejado && $hechos < count($cuentan); ?>
          <details class="pos-grupo" <?= $abrir ? 'open' : '' ?>>
            <summary><?= e($nombreGrupo) ?> <span class="pos-cuenta"><?= $hechos ?> de <?= count($cuentan) ?></span></summary>
            <ul class="pos-lista">
              <?php foreach ($filas as $fila) {
                  $prefijo = 'req-';
                  $puedeSubir = $captura && (!$cotejado || str_starts_with((string) $fila['aplica'], 'art53'));
                  include __DIR__ . '/_doc.php';
              } ?>
            </ul>
          </details>
        <?php endforeach; ?>
      </div>
    </div>
  </details>

  <?php /* ---------------------------------------------------------------- Momento 2 */ ?>
  <details class="pos-momento <?= $actual === 2 ? 'actual' : '' ?>" id="momento-2" <?= $actual === 2 ? 'open' : '' ?>>
    <summary>2. <?= e($momentos[2]['titulo']) ?> <small><?= $ev['hecho'][2] ? '· Hecho' : ($actual < 2 ? '· Después del cotejo' : '') ?></small></summary>
    <div class="pos-momento-cuerpo" id="sinodo">
      <?php if (!empty($t['datos']['aplazamientos']) && !$ev['hecho'][2]): ?>
        <p class="pos-nota">Tu examen definitivo anterior quedó aplazado. Propón una nueva fecha y envíala a firma: tu director y tu sínodo firmarán otra vez en línea.</p>
      <?php endif; ?>
        <?php if (!$ev['hecho'][1]): ?>
          <p class="pos-nota">Puedes ir capturando tu sínodo y guardarlo como borrador. Se envía a firma cuando todos tus documentos estén validados y cotejados con el original y la Coordinación firme el oficio de cotejo.</p>
        <?php endif; ?>
        <?php if ($ev['hecho'][2]): ?>
          <div class="pos-ok"><strong>Examen definitivo programado:</strong> <?= e(Flujo::fechaLarga((string) ($prog['fecha'] ?? ''))) ?> a las <?= e((string) ($prog['hora'] ?? '')) ?> horas, <?= ($prog['modalidad'] ?? '') === 'virtual' ? 'modalidad virtual' : 'modalidad presencial' ?>, en <?= e((string) ($prog['lugar'] ?? '')) ?>.</div>
          <?php if (($prog['modalidad'] ?? '') !== 'virtual' && ($vd = ReglasExamen::vocal((int) $t['id']))): ?><p class="pos-nota"><strong>Vocal a distancia:</strong> <?= e($vd['nombre']) ?> participará por <?= e((string) $vd['plataforma']) ?>; los demás integrantes estarán en la sala.</p><?php endif; ?>
        <?php elseif (!$ev['propuestaEnviada'] && $ev['hecho'][1]): ?>
          <p class="pos-nota">Elige una fecha a partir del <strong><?= e(Flujo::fechaLarga($fechaMinima)) ?></strong> (10 días hábiles). Te sugerimos dejar 15 días hábiles, es decir, del <strong><?= e(Flujo::fechaLarga($fechaSugerida)) ?></strong> en adelante, para que firmen con calma. Cada integrante necesita su correo: ahí recibe su enlace para firmar el visto bueno y, después, su invitación. Su firma electrónica UAEMéx debe estar vigente al menos un mes después del examen.</p>
        <?php endif; ?>
        <?php
        $miembros = $s['miembros'] ?? [];
        if (!$miembros && !empty($t['datos']['previo']['miembros'])) {
            $miembros = array_values($t['datos']['previo']['miembros']);
        }
        if (!$miembros) {
            $pre = [];
            foreach (['director', 'codirector', 'tutor'] as $rol) {
                if (trim((string) ($i[$rol . '_nombre'] ?? '')) !== '') {
                    $pre[] = ['nombre' => \App\Core\Persona::conGrado((string) ($i[$rol . '_grado'] ?? ''), (string) $i[$rol . '_nombre']), 'tipo' => $rol, 'correo' => (string) ($i[$rol . '_correo'] ?? ''), 'externo' => 0];
                }
            }
            $miembros = $pre;
        }
        $editaSinodo = $editable && !$ev['hecho'][2];
        ?>
        <?php if ($ev['propuestaEnviada']): ?><details class="pos-grupo"><summary>Tu propuesta: <?= e(Flujo::fechaLarga((string) ($s['fecha'] ?? ''))) ?>, <?= e((string) ($s['hora'] ?? '')) ?> horas<?= $editaSinodo ? ' · ver o cambiar' : '' ?></summary><?php endif; ?>
        <form class="formulario" method="post" action="<?= url($base . '/sinodo') ?>" data-draft="posgrado-sinodo">
          <?= $csrf ?>
          <fieldset class="pos-fieldset" <?= $editaSinodo ? '' : 'disabled' ?>>
            <legend>Tu sínodo: cinco propietarios y dos suplentes</legend>
            <p class="texto-secundario" style="margin:0 0 6px;font-size:13px">Escribe el nombre con su grado (por ejemplo «Dra. Ana López Pérez»). <small><?= e('Cinco propietarios y dos suplentes. A lo más un externo al NAB entre los propietarios y uno entre los suplentes (dos en total).') ?></small></p>
            <?php $etapaRegla = 'definitivo'; include __DIR__ . '/_regla_sinodo.php'; ?>
            <?php for ($n = 0; $n < 7; $n++): $m = $miembros[$n] ?? []; ?>
              <?php if ($n === 0): ?><p class="pos-n" style="margin:8px 0 0">Propietarios</p><?php elseif ($n === 5): ?><p class="pos-n" style="margin:12px 0 0">Suplentes</p><?php endif; ?>
              <?php $pref = 'pos-m'; $rotulo = $n < 5 ? 'Propietario ' . ($n + 1) : 'Suplente ' . ($n - 4); include __DIR__ . '/_miembro_sinodo.php'; ?>
            <?php endfor; ?>
          </fieldset>
          <fieldset class="pos-fieldset" <?= $editaSinodo ? '' : 'disabled' ?>>
            <legend>Fecha, hora y modelo de tesis que propones</legend>
            <div class="pos-campos">
              <label>Fecha<input type="date" name="fecha" min="<?= e($fechaMinima) ?>" value="<?= e((string) ($s['fecha'] ?? '')) ?>"<?= $ev['hecho'][1] ? '' : ' disabled' ?>></label>
              <label>Hora<input type="time" name="hora" min="07:00" max="20:00" step="900" value="<?= e((string) ($s['hora'] ?? '')) ?>"<?= $ev['hecho'][1] ? '' : ' disabled' ?>></label>
              <?php if (!$ev['hecho'][1]): ?><p class="pos-nota ancho">La fecha y la hora se habilitan cuando tu documentación quede validada y cotejada.</p><?php endif; ?>
              <?php $modeloDef = (string) (($s['modelo'] ?? '') !== '' ? $s['modelo'] : ($t['datos']['previo']['modelo'] ?? '')); ?>
              <label>Modelo de tesis<select name="modelo"><option value="">Elige…</option><?php foreach (Catalogo::modelosPrevio() as $k => $v): ?><option value="<?= e($k) ?>"<?= $modeloDef === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
              <?php $cierre = $ev['propuestaEnviada'] ? null : ReglasExamen::errorPeriodo('posgrado', 'definitivo'); $txtPeriodo = $ev['propuestaEnviada'] ? '' : ReglasExamen::textoPeriodo('posgrado', 'definitivo'); ?>
              <?php if ($txtPeriodo !== ''): ?><p class="<?= $cierre ? 'pos-alerta' : 'pos-nota' ?> ancho"><?= e($cierre ? $cierre . ' Mientras tanto puedes guardar tu borrador.' : $txtPeriodo) ?></p><?php endif; ?>
              <?php $lineaDef = ReglasExamen::enLinea('posgrado', 'definitivo', (int) $t['id']) || ($ev['propuestaEnviada'] && ($s['modalidad'] ?? '') === 'virtual'); ?>
              <div class="ancho"><span style="font-size:13px;font-weight:600">Modalidad del examen</span>
                <div class="pos-radios"><label><input type="radio" name="modalidad" value="presencial"<?= $chk(!$lineaDef || ($s['modalidad'] ?? 'presencial') !== 'virtual') ?>> Presencial</label><?php if ($lineaDef): ?><label><input type="radio" name="modalidad" value="virtual"<?= $chk(($s['modalidad'] ?? '') === 'virtual') ?>> En línea</label><?php endif; ?></div>
                <?php if (!$lineaDef): ?><small class="texto-secundario"><?= e(ReglasExamen::textoEnLinea('posgrado')) ?></small><?php endif; ?></div>
            </div>
          </fieldset>
          <?php if ($editaSinodo): ?><div class="acciones-formulario">
            <?php if ($ev['propuestaEnviada']): ?>
              <button class="btn btn-primario" type="submit">Guardar cambios</button>
              <small class="texto-secundario" style="display:block;margin-top:6px">Si cambias nombres, fecha u hora, la solicitud y el visto bueno se regeneran y se piden de nuevo todas las firmas. Si solo corriges un correo, se envía un enlace nuevo a esa persona.</small>
            <?php else: ?>
              <button class="btn" type="submit">Guardar borrador</button>
              <?php if ($ev['hecho'][1] && !$cierre): ?>
              <button class="btn btn-primario" type="submit" name="enviar" value="1">Guardar y enviar a firma</button>
              <small class="texto-secundario" style="display:block;margin-top:6px">Al enviar, tu director recibe la solicitud y cada integrante el visto bueno, con un enlace personal para firmar en línea.</small>
              <?php endif; ?>
            <?php endif; ?>
          </div><?php endif; ?>
        </form>
        <?php if ($ev['propuestaEnviada']): ?></details><?php endif; ?>

        <?php if ($ev['externos']): ?>
          <div class="pos-nota"><strong>Tienes sinodales externos.</strong> La Auxiliar de Estudios Avanzados verificará que estén registrados en el Sistema de Servicios Escolares de la UAEMéx; si no lo están, les pedirán a ti y a tu director los documentos del profesor para darlo de alta. Además, cada externo necesita su firma electrónica para firmar el acta en el SICDE.
            <br><span class="pos-estado <?= $ev['externosAlta'] ? 'pos-e-ok' : 'pos-e-pend' ?>" style="margin-top:6px"><?= $ev['externosAlta'] ? 'Externos dados de alta en Servicios Escolares' : 'Alta de externos: pendiente' ?></span>
            <small class="texto-secundario" style="display:block;margin-top:4px">Punto 4 de «Puntos a considerar».</small></div>
        <?php endif; ?>

        <div id="firmas-m2">
        <h3 class="pos-sub">Firmas de tu propuesta</h3>
        <?php if (!$ev['propuestaEnviada']): ?>
          <p class="texto-secundario"><?= $ev['faltanSinodo'] ? 'Cuando completes tu propuesta podrás enviarla a firma.' : 'Tu propuesta aún no se envía a firma.' ?> <?php if (!$ev['faltanSinodo']): ?><a href="<?= url($base . '/formato/solicitud') ?>" target="_blank" rel="noopener">Vista previa de la solicitud</a> · <a href="<?= url($base . '/formato/visto_bueno') ?>" target="_blank" rel="noopener">vista previa del visto bueno</a><?php endif; ?></p>
        <?php else: ?>
          <?php foreach ($ev['avisosVigencia'] as $aviso): ?><p class="pos-alerta" role="alert"><strong><?= e($aviso) ?></strong> Debe renovarla en <a href="https://fise.uaemex.mx/" target="_blank" rel="noopener noreferrer">https://fise.uaemex.mx/</a> y actualizar la fecha desde su enlace.</p><?php endforeach; ?>
          <?php foreach ($ev['respuestasNo'] as $rn): ?><p class="pos-alerta"><strong><?= e($rn['nombre']) ?></strong> contestó «No» a: <?= e(implode(', ', $rn['preguntas'])) ?>. La Auxiliar de Estudios Avanzados revisará la propuesta.</p><?php endforeach; ?>
          <?php foreach (['solicitud' => 'Solicitud de evaluación de grado (la firma tu director)', 'visto_bueno' => 'Visto bueno del sínodo (lo firma cada integrante)'] as $doc => $etq):
              $docFirmas = $firmas[$doc] ?? null; $g = $ev['generados'][$doc] ?? null; ?>
            <h4 style="margin:12px 0 4px;font-size:14px"><?= e($etq) ?> <?php if ($docFirmas): ?><span class="pos-estado <?= $docFirmas['completo'] ? 'pos-e-ok' : 'pos-e-rev' ?>"><?= $docFirmas['completo'] ? 'Firmado por todos' : 'En firma' ?></span><?php endif; ?>
              <?php if ($g): ?> <a class="btn btn-mini" href="<?= url('posgrado/generado/' . (int) $g['id']) ?>" target="_blank" rel="noopener">Ver PDF</a><?php endif; ?></h4>
            <?php $gestiona = $editable && !$ev['hecho'][2]; $volver = 'firmas-m2'; $fechaExamen = $ev['fechaExamen']; include __DIR__ . '/_firmantes.php'; ?>
          <?php endforeach; ?>
        <?php endif; ?>
        </div>
    </div>
  </details>

  <?php /* ---------------------------------------------------------------- Momento 3 */ ?>
  <details class="pos-momento <?= $actual === 3 ? 'actual' : '' ?>" id="momento-3" <?= $actual === 3 ? 'open' : '' ?>>
    <summary>3. <?= e($momentos[3]['titulo']) ?> <small><?= $ev['hecho'][3] ? '· Hecho' : '' ?></small></summary>
    <div class="pos-momento-cuerpo" id="invitaciones">
      <?php if (!$ev['hecho'][2]): ?>
        <p class="texto-secundario">Cuando la Auxiliar de Estudios Avanzados programe tu examen, aquí descargarás los oficios de invitación para tu sínodo.</p>
      <?php else: ?>
        <p>La Coordinación firma tus oficios de invitación; después cada integrante recibe el suyo por correo y acusa de recibido en línea. Tú solo entrégales tu trabajo final.</p>
        <ul class="pos-lista">
          <?php foreach (['invitaciones' => 'Una hoja por cada integrante (propietarios y suplentes).', 'notificacion' => 'Para tu director: explica lo que debe hacer antes, durante y después del examen. Descárgala y compártela con él.', 'acuse' => 'Cada integrante acusa de recibido en línea su invitación; su firma queda en su renglón.'] as $clave => $ayuda):
              $g = $ev['generados'][$clave] ?? null; $ef = Flujo::estadoFirma($firmas, $clave);
              $listo = $ef === 'firmado' || ($clave === 'acuse' && Firmas::rolCompleto($firmas, 'acuse', 'coordinacion')); ?>
            <li class="pos-doc" id="doc-<?= e($clave) ?>">
              <span class="pos-icono <?= $ef === 'firmado' ? 'pos-e-ok' : ($g ? 'pos-e-rev' : 'pos-e-pend') ?>" aria-hidden="true"><?= $ef === 'firmado' ? icono('ok', 18) : '' ?></span>
              <div><h4><?= e(Catalogo::emitibles()[$clave]['nombre']) ?>
                <?php if ($ef === 'firmado'): ?><span class="pos-estado pos-e-ok">Firmado</span><?php elseif ($g && !$listo): ?><span class="pos-estado pos-e-rev">En firma de la Coordinación</span><?php elseif ($g): ?><span class="pos-estado pos-e-rev">Esperando acuses</span><?php endif; ?></h4>
                <p class="pos-ayuda"><?= e($ayuda) ?></p></div>
              <?php if ($clave === 'acuse' && $listo): ?><div style="grid-column:2"><?php $docFirmas = $firmas['acuse'] ?? null; $gestiona = $editable; $volver = 'doc-acuse'; $fechaExamen = ''; include __DIR__ . '/_firmantes.php'; ?></div><?php endif; ?>
              <div class="pos-doc-acciones"><?= $g && $listo ? '<a class="btn btn-mini" href="' . url('posgrado/generado/' . (int) $g['id']) . '" target="_blank" rel="noopener">Descargar</a>' : '<span class="texto-secundario">' . ($g ? 'Disponible cuando lo firme la Coordinación.' : 'La Auxiliar de Estudios Avanzados lo emitirá pronto.') . '</span>' ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if (isset($ev['hitos']['acuse_cierre'])): ?><p class="pos-ok">La Auxiliar de Estudios Avanzados cerró las invitaciones.</p><?php endif; ?>
      <?php endif; ?>
    </div>
  </details>

  <?php /* ---------------------------------------------------------------- Momento 4 */ ?>
  <details class="pos-momento <?= $actual >= 4 ? 'actual' : '' ?>" id="momento-4" <?= $actual >= 4 ? 'open' : '' ?>>
    <summary>4. <?= e($momentos[4]['titulo']) ?> <small><?= $ev['hecho'][4] ? '· Concluido' : '' ?></small></summary>
    <div class="pos-momento-cuerpo" id="cierre">
      <?php if (!$ev['hecho'][3]): ?>
        <p class="texto-secundario">Aquí verás el resultado de tu examen definitivo y lo que sigue para cerrar tu trámite.</p>
      <?php else: ?>
        <?php if (!$res): ?>
          <p>Tu examen definitivo: <strong><?= e(Flujo::fechaLarga((string) ($prog['fecha'] ?? ''))) ?></strong> a las <strong><?= e((string) ($prog['hora'] ?? '')) ?> horas</strong>, en <?= e((string) ($prog['lugar'] ?? '')) ?>.</p>
        <?php else: ?>
          <div class="pos-ok"><strong><?= e(Catalogo::resultados()[$res['resultado']] ?? '') ?></strong> el <?= e(Flujo::fechaLarga((string) ($res['fecha'] ?? ''))) ?>.</div>
        <?php endif; ?>
        <?php if ($ev['aprobado']): ?>
          <h3 class="pos-sub">Registra tu grado en el SICDE</h3>
          <p>Tienes <strong>48 horas</strong> después del examen para registrar tu grado electrónico en el portal de alumnos de Servicios Escolares. Después captura aquí el folio de seguimiento que te da el SICDE.</p>
          <form class="formulario" method="post" action="<?= url($base . '/sicde') ?>">
            <?= $csrf ?>
            <div class="pos-campos">
              <label>Folio de seguimiento del SICDE<input type="text" name="folio_sicde" maxlength="40" value="<?= e($ev['folioSicde']) ?>" <?= $editable ? 'required' : 'disabled' ?>></label>
            </div>
            <?php if ($editable): ?><div class="acciones-formulario"><button class="btn btn-primario" type="submit"><?= $ev['folioSicde'] !== '' ? 'Actualizar folio' : 'Guardar folio' ?></button></div><?php endif; ?>
          </form>
          <h3 class="pos-sub">Para cerrar</h3>
          <ul>
            <li>Todos los sinodales firman electrónicamente el acta dentro de las 24 horas siguientes al examen.</li>
            <li>Tu director debe subir tu tesis al Repositorio Institucional (RI) en los 3 días siguientes a la aprobación.</li>
          </ul>
          <?php
          $constancias = array_filter(['constancias_revisores', 'constancias_direccion', 'no_adeudo', 'integracion'], static fn(string $c): bool => isset($ev['generados'][$c]));
          if ($constancias): ?>
            <h3 class="pos-sub">Documentos emitidos</h3>
            <ul>
              <?php foreach ($constancias as $c): ?><li><?php if (Flujo::estadoFirma($firmas, $c) === 'firmado'): ?><a href="<?= url('posgrado/generado/' . (int) $ev['generados'][$c]['id']) ?>" target="_blank" rel="noopener"><?= e(Catalogo::emitibles()[$c]['nombre']) ?></a><?php else: ?><?= e(Catalogo::emitibles()[$c]['nombre']) ?> <span class="pos-estado pos-e-rev">En firma de la Coordinación</span><?php endif; ?></li><?php endforeach; ?>
            </ul>
          <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </details>

  <details class="pos-momento">
    <summary>Historial <small>· <?= count($eventos) ?> movimientos</small></summary>
    <div class="pos-momento-cuerpo">
      <?php if (!$eventos): ?><p class="texto-secundario">Sin movimientos.</p><?php endif; ?>
      <?php foreach ($eventos as $evt): ?>
        <div class="pos-evento"><time datetime="<?= e((string) $evt['creado_en']) ?>"><?= e(fecha_corta((string) $evt['creado_en'])) ?> · <?= e((string) $evt['autor']) ?></time><?= e((string) $evt['detalle']) ?></div>
      <?php endforeach; ?>
    </div>
  </details>

  <?php if ($dejar !== null): ?>
  <details class="pos-dejar">
    <summary>¿Elegiste otra modalidad o quieres dejar este trámite?</summary>
    <?php if ($dejar === 'borrar'): ?>
      <p>Nadie más ha intervenido en tu trámite, así que puedes borrarlo definitivamente y comenzar otro. Antes de borrar te diremos exactamente qué se pierde.</p>
      <a class="btn btn-mini" href="<?= url($base . '/dejar') ?>">Borrar este trámite</a>
    <?php else: ?>
      <p>Otras personas ya intervinieron en tu trámite, así que no se puede borrar. Puedes dejarlo en pausa: se conserva todo y podrás retomarlo donde se quedó. Antes te diremos por qué y qué se conserva.</p>
      <a class="btn btn-mini" href="<?= url($base . '/dejar') ?>">Dejar en pausa (abandonar)</a>
    <?php endif; ?>
  </details>
  <?php endif; ?>
</div>
<script src="<?= url('assets/js/titulacion-profesores.js?v=2') ?>" data-url="<?= url('posgrado/personas') ?>" defer></script>
<script>
// Renglones del sínodo: asesor, coasesor y tutor salen del comité del egresado; el NAB se elige de la lista del programa.
(function () {
  document.querySelectorAll('[data-miembro]').forEach(function (f) {
    var tipo = f.querySelector('[data-tipo]'), nab = f.querySelector('[data-nab]'), cajaNab = f.querySelector('[data-caja-nab]'), cajaNombre = f.querySelector('[data-caja-nombre]');
    var nombre = f.querySelector('input[name$="[nombre]"]'), correo = f.querySelector('input[name$="[correo]"]');
    var comite = {};
    try { comite = JSON.parse(f.getAttribute('data-comite') || '{}'); } catch (e) { comite = {}; }
    function aplicar(cambio) {
      var t = tipo.value, fijo = comite[t];
      cajaNab.hidden = t !== 'nab' || nab.options.length < 2;
      cajaNombre.hidden = t === 'nab' && nab.options.length > 1;
      nombre.readOnly = correo.readOnly = !!fijo || (t === 'nab' && nab.options.length > 1);
      if (cambio && fijo) { nombre.value = fijo.nombre; correo.value = fijo.correo; }
      if (cambio && t === 'nab') { nab.value = ''; nombre.value = ''; correo.value = ''; }
      if (cambio && (t === '' || t === 'profesor' || t === 'externo') && (comite.director && nombre.value === comite.director.nombre)) { nombre.value = ''; correo.value = ''; }
    }
    nab.addEventListener('change', function () { var o = nab.selectedOptions[0]; nombre.value = o && o.value ? o.getAttribute('data-nombre') : ''; correo.value = o && o.value ? o.value : ''; });
    tipo.addEventListener('change', function () { aplicar(true); });
    if (tipo.value === 'nab') { nab.value = correo.value; }
    aplicar(false);
  });
})();
// Abre los apartados plegados que contienen el destino de un enlace interno (#req-…, #datos, #sinodo…).
(function () {
  function abrir() {
    var id = decodeURIComponent(location.hash.slice(1));
    var el = id ? document.getElementById(id) : null;
    for (var n = el; n; n = n.parentElement) { if (n.tagName === 'DETAILS') { n.open = true; } }
    if (el) { el.scrollIntoView({block: 'start'}); }
  }
  window.addEventListener('hashchange', abrir);
  if (location.hash) { abrir(); }
})();
</script>
