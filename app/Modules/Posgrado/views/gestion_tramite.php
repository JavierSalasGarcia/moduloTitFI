<?php
use App\Core\Auth;
use App\Modules\Posgrado\Catalogo;
use App\Modules\Posgrado\Flujo;
use App\Modules\Posgrado\PosgradoAccess;
use App\Modules\Posgrado\Services\Firmas;
use App\Modules\Titulacion\Services\ReglasExamen;

include __DIR__ . '/_estilos.php';

$gbase = 'posgrado/gestion/' . (int) $t['id'];
$i = $t['datos']['interesado'] ?? [];
$s = $t['datos']['sinodo'] ?? [];
$actual = (int) $ev['actual'];
$momentos = Catalogo::momentos();
$opera = PosgradoAccess::esPersonalOperativo();
$abierto = $t['estado'] === 'abierto' && $opera;
$cotejado = isset($ev['hitos']['cotejo']);
$firmas = $ev['firmas'];
$prog = $ev['hitos']['programacion']['datos'] ?? [];
$res = $ev['hitos']['resultado']['datos'] ?? [];
$pv = $ev['previo'];
$p0 = $t['datos']['previo'] ?? [];
$recordatorios = $recordatorios ?? [];
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$chk = static fn(bool $b): string => $b ? ' checked' : '';
$valor = static fn(string $k): string => trim((string) ($i[$k] ?? '')) !== '' ? (string) $i[$k] : '—';
$persona = static fn(string $rol): string => \App\Core\Persona::conGrado((string) ($i[$rol . '_grado'] ?? ''), (string) ($i[$rol . '_nombre'] ?? '')) . (($i[$rol . '_correo'] ?? '') !== '' ? ' · ' . $i[$rol . '_correo'] : '');
$emitir = static function (string $clave, string $texto, bool $primario = true) use ($gbase, $csrf, $ev, $abierto): string {
    $g = $ev['generados'][$clave] ?? null;
    $h = '';
    if ($g) {
        $ef = Flujo::estadoFirma($ev['firmas'], $clave);
        $h .= $ef === 'firmado' ? '<span class="pos-estado pos-e-ok">Firmado</span> '
            : (Firmas::rolCompleto($ev['firmas'], $clave, 'coordinacion') ? '<span class="pos-estado pos-e-rev">Esperando acuses</span> ' : '<span class="pos-estado pos-e-rev">En firma de la Coordinación</span> ');
    }
    if ($g) {
        $h .= '<a class="btn btn-mini" href="' . url('posgrado/generado/' . (int) $g['id']) . '" target="_blank" rel="noopener">Ver ' . e(mb_strtolower($texto)) . '</a> ';
    }
    if ($abierto) {
        $h .= '<form method="post" action="' . url($gbase . '/emitir/' . $clave) . '" style="display:inline">' . $csrf
            . '<button class="btn btn-mini ' . ($g || !$primario ? '' : 'btn-primario') . '" type="submit">' . ($g ? 'Volver a emitir' : 'Emitir ' . e(mb_strtolower($texto))) . '</button></form>';
    }
    if ($g) {
        $h .= ' <small class="texto-secundario">Emitido ' . e(fecha_corta((string) $g['generado_en'])) . ' · SHA-256 ' . e(substr((string) $g['huella'], 0, 12)) . '…</small>';
    }
    return $h;
};
?>
<div class="pos-cabecera">
  <div>
    <p class="pos-volver"><a href="<?= url('posgrado/gestion') ?>">← Bandeja de trámites</a></p>
    <p><strong><?= e((string) $t['alumno_nombre']) ?></strong> · <?= e((string) $t['alumno_email']) ?></p>
    <p class="texto-secundario"><?= e(Catalogo::niveles()[$ev['nivel']] ?? '') ?> · <?= e((string) ($i['programa'] ?? '')) ?><?= $t['titulo'] ? ' · «' . e(mb_strimwidth((string) $t['titulo'], 0, 120, '…')) . '»' : '' ?></p>
  </div>
  <div>
    <span class="estado estado-<?= e($t['estado'] === 'concluido' ? 'concluida' : $t['estado']) ?>"><?= e(Catalogo::estados()[$t['estado']] ?? $t['estado']) ?></span>
    <?php if ($t['responsable_nombre']): ?><p class="texto-secundario">Atiende: <?= e((string) $t['responsable_nombre']) ?></p><?php endif; ?>
    <p><a class="btn btn-mini" href="<?= url('posgrado/tramite/' . (int) $t['id']) ?>">Ver como lo ve el egresado</a></p>
  </div>
</div>

<div class="pos-pila">
  <?php if ($t['estado'] === 'abandonado'): ?>
  <p class="pos-nota"><strong>Trámite en pausa.</strong> El egresado lo dejó<?= !empty($t['abandonado_en']) ? ' el ' . e(fecha_corta((string) $t['abandonado_en'])) : '' ?>. No es un pendiente: se puede consultar, pero no modificar, y sus firmas pendientes están suspendidas. Si lo retoma, vuelve a tu bandeja donde se quedó.</p>
  <?php endif; ?>
  <nav aria-label="Avance del trámite">
    <ol class="pos-momentos">
      <?php foreach ($momentos as $n => $m): $clase = $ev['hecho'][$n] ? 'hecho' : ($n === $actual ? 'actual' : 'pendiente'); ?>
        <li class="<?= $clase ?>"<?= $n === $actual ? ' aria-current="step"' : '' ?>><a href="#momento-<?= (int) $n ?>"><span class="pos-num" aria-hidden="true"><?= $ev['hecho'][$n] ? '✓' : ($n ? (int) $n : 'P') ?></span><?= e($m['breve']) ?></a></li>
      <?php endforeach; ?>
    </ol>
  </nav>

  <section class="pos-paso <?= $ev['paso']['turno'] === 'personal' ? '' : 'personal' ?>">
    <p class="pos-paso-etiqueta"><?= $ev['paso']['turno'] === 'personal' ? 'Le toca a la Auxiliar de Estudios Avanzados' : ($ev['paso']['turno'] === 'tuyo' ? 'Le toca al egresado' : 'Estado') ?></p>
    <h2><?= e($ev['paso']['titulo']) ?></h2>
    <p style="margin:0"><?= e($ev['paso']['texto']) ?></p>
  </section>

  <?php if ($recordatorios && $t['estado'] === 'abierto'): ?>
  <?php include __DIR__ . '/_oficios.php'; ?>
  <section class="tarjeta" id="recordatorios">
    <h2 style="font-size:16px">Quién falta y recordatorios</h2>
    <ul class="pos-firmantes">
      <?php foreach ($recordatorios as $clave => $r): ?>
        <li><div><strong><?= e($r['a']) ?></strong><br><small class="texto-secundario"><?= e($r['que']) ?><?= $r['ultimo'] ? ' · ' . e(\App\Modules\Posgrado\Services\Recordatorios::hace($r['ultimo'])) : '' ?></small></div>
          <?php if ($opera): ?><form method="post" action="<?= url('posgrado/tramite/' . (int) $t['id'] . '/recordar') ?>"><?= $csrf ?><input type="hidden" name="a" value="<?= e((string) $clave) ?>"><input type="hidden" name="volver" value="recordatorios">
            <button class="btn btn-mini" type="submit"<?= $r['disponible'] ? '' : ' disabled title="Ya se le recordó hace poco"' ?>>Enviar recordatorio</button></form><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <?php /* ------------------------------------------------------------ Examen previo */ ?>
  <details class="pos-momento <?= $actual === 0 ? 'actual' : '' ?>" id="momento-0" <?= $actual === 0 ? 'open' : '' ?>>
    <summary>Examen previo <small>· <?= $pv['hecho'] ? ($pv['externo'] ? 'Presentado fuera de Traza FI' : 'Realizado') : (int) $pv['listos'] . ' de ' . (int) $pv['total'] . ' requisitos' . ($pv['enRevision'] ? ', ' . (int) $pv['enRevision'] . ' por validar' : '') ?></small></summary>
    <div class="pos-momento-cuerpo">
      <?php if ($pv['externo']): ?>
        <p class="pos-ok">Examen previo presentado antes de Traza FI<?= ($i['fecha_previo'] ?? '') !== '' ? ', el ' . e(Flujo::fechaLarga((string) $i['fecha_previo'])) : '' ?>. <?= e((string) ($pv['resultado']['justificacion'] ?? '')) ?></p>
      <?php else: ?>
        <h3 class="pos-sub">Requisitos del examen previo</h3>
        <ul class="pos-lista">
          <?php foreach ($pv['requisitos'] as $fila) {
              $prefijo = 'doc-';
              $bloqueado = $cotejado || !$abierto;
              include __DIR__ . '/_doc_personal.php';
          } ?>
        </ul>

        <h3 class="pos-sub">Propuesta y firmas</h3>
        <?php if (!$pv['propuestaEnviada']): ?>
          <p class="texto-secundario">El egresado o su director aún no envían la propuesta a firma<?= $pv['faltanPropuesta'] ? ' (falta: ' . e(implode(', ', array_slice($pv['faltanPropuesta'], 0, 4))) . ')' : '' ?>.</p>
        <?php else: ?>
          <p>Propuesta: <strong><?= e(Flujo::fechaLarga((string) ($p0['fecha'] ?? ''))) ?></strong> a las <strong><?= e((string) ($p0['hora'] ?? '')) ?></strong> · <?= ($p0['modalidad'] ?? '') === 'en_linea' ? 'en línea (' . e((string) ($p0['plataforma'] ?? '')) . ')' : 'presencial' ?> · <?= e(Catalogo::modelosPrevio()[$p0['modelo'] ?? ''] ?? '') ?></p>
          <?php foreach ($pv['respuestasNo'] as $rn): ?><p class="pos-alerta"><strong><?= e($rn['nombre']) ?> contestó «No»</strong> a: <?= e(implode(', ', $rn['preguntas'])) ?>. Devuelve la propuesta para que la ajusten.</p><?php endforeach; ?>
          <?php foreach (['solicitud_previo' => 'Solicitud de evaluación previa (director)', 'vb_previo' => 'Visto bueno del sínodo'] as $doc => $etq): $docFirmas = $firmas[$doc] ?? null; $g = $ev['generados'][$doc] ?? null; ?>
            <h4 style="margin:12px 0 4px;font-size:14px"><?= e($etq) ?> <?php if ($docFirmas): ?><span class="pos-estado <?= $docFirmas['completo'] ? 'pos-e-ok' : 'pos-e-rev' ?>"><?= $docFirmas['completo'] ? 'Firmado por todos' : 'En firma' ?></span><?php endif; ?>
              <?php if ($g): ?> <a class="btn btn-mini" href="<?= url('posgrado/generado/' . (int) $g['id']) ?>" target="_blank" rel="noopener">Ver PDF</a><?php endif; ?></h4>
            <?php $gestiona = $abierto && !$pv['programado']; $volver = 'momento-0'; $fechaExamen = ''; include __DIR__ . '/_firmantes.php'; ?>
          <?php endforeach; ?>
          <?php if ($abierto && !$pv['programado']): ?>
            <details class="pos-reemplazar" style="margin-top:8px"><summary>Devolver la propuesta del previo</summary>
              <form method="post" action="<?= url($gbase . '/previo/devolver') ?>"><?= $csrf ?>
                <label class="sr-only" for="prev-devolver">Qué deben ajustar</label>
                <textarea id="prev-devolver" name="comentario" rows="2" maxlength="600" placeholder="Qué deben ajustar el egresado y su director" required></textarea>
                <button class="btn btn-mini btn-peligro" type="submit">Devolver y cancelar las firmas</button></form>
            </details>
          <?php endif; ?>
        <?php endif; ?>

        <h3 class="pos-sub">Programación del examen previo</h3>
        <?php if ($pv['recepcion'] !== ''): ?><p class="texto-secundario" style="font-size:13px">Recepción total de requisitos y firmas: <?= e(fecha_corta($pv['recepcion'])) ?>. Fecha mínima (<?= Catalogo::PREVIO_DIAS_MINIMOS ?> días hábiles): <strong><?= e(Flujo::fechaLarga($pv['fechaMinima'])) ?></strong>.</p><?php endif; ?>
        <?php if ($pv['programado']): $pp = $pv['prog']; ?>
          <div class="pos-ok"><?= e(Flujo::fechaLarga((string) ($pp['fecha'] ?? ''))) ?>, <?= e((string) ($pp['hora'] ?? '')) ?> horas, <?= ($pp['modalidad'] ?? '') === 'en_linea' ? 'en línea por ' . e((string) ($pp['plataforma'] ?? '')) : 'en ' . e((string) ($pp['lugar'] ?? '')) ?>.<?= !empty($pp['justificacion']) ? '<br><small>Justificación: ' . e((string) $pp['justificacion']) . '</small>' : '' ?></div>
        <?php endif; ?>
        <?php if ($abierto && $pv['propuestaEnviada'] && !$pv['hecho']):
            $salvedadP = !$pv['requisitosOk'] || !$pv['firmasOk'] || $pv['respuestasNo'];
            $pp = $pv['prog'] ?: ['fecha' => $p0['fecha'] ?? '', 'hora' => $p0['hora'] ?? '', 'modalidad' => $p0['modalidad'] ?? 'presencial', 'plataforma' => $p0['plataforma'] ?? '', 'lugar' => '']; ?>
          <?php if ($salvedadP): ?><p class="pos-nota">No se puede programar todavía: faltan requisitos validados o las firmas del director y del sínodo, o alguien contestó «No».</p><?php endif; ?>
          <details class="pos-grupo" <?= $pv['programado'] ? '' : 'open' ?>><summary><?= $pv['programado'] ? 'Reprogramar (se emiten de nuevo invitaciones y acuse)' : 'Programar' ?></summary>
          <form class="formulario" method="post" action="<?= url($gbase . '/previo/programar') ?>"><?= $csrf ?>
            <div class="pos-campos">
              <label>Fecha<input type="date" name="fecha" min="<?= e(date('Y-m-d')) ?>" value="<?= e((string) $pp['fecha']) ?>" <?= $pv['requisitosOk'] ? '' : 'disabled' ?> required><small>Mínimo sugerido: <?= e(Flujo::fechaLarga($previoMinima)) ?>.</small></label>
              <label>Hora<input type="time" name="hora" value="<?= e((string) $pp['hora']) ?>" required></label>
              <?php $lineaPrevio = ReglasExamen::enLinea('posgrado', 'previo', (int) $t['id']) || in_array('en_linea', [$p0['modalidad'] ?? '', $pp['modalidad'] ?? ''], true); ?>
              <div class="ancho"><div class="pos-radios"><label><input type="radio" name="modalidad" value="presencial"<?= $chk(($pp['modalidad'] ?? '') !== 'en_linea') ?>> Presencial</label><?php if ($lineaPrevio): ?><label><input type="radio" name="modalidad" value="en_linea"<?= $chk(($pp['modalidad'] ?? '') === 'en_linea') ?>> En línea</label><?php endif; ?></div>
                <?php if (!$lineaPrevio && ReglasExamen::puede('posgrado')): ?><small class="texto-secundario">Para programarlo en línea, primero habilítalo en <a href="<?= url('posgrado/configuracion/examenes') ?>">Periodo y modalidad de exámenes</a>.</small><?php endif; ?></div>
              <label class="ancho">Lugar (presencial), como irá en los oficios<input type="text" name="lugar" maxlength="200" placeholder="la Sala de Usos Múltiples de la Coordinación de Estudios Avanzados" value="<?= e((string) ($pp['lugar'] ?? '')) ?>"></label>
              <?php if ($lineaPrevio): ?><label class="ancho">Plataforma (en línea)<input type="text" name="plataforma" maxlength="80" value="<?= e((string) ($pp['plataforma'] ?? '')) ?>"></label><?php endif; ?>
            </div>
            <div class="acciones-formulario"><button class="btn btn-primario" type="submit" <?= $salvedadP ? 'disabled' : '' ?>><?= $pv['programado'] ? 'Reprogramar' : 'Programar el examen previo' ?></button>
              <small class="texto-secundario" style="display:block;margin-top:6px">Al programar se emiten los oficios de invitación y el acuse para la firma de la Coordinación; al firmarlos, cada sinodal recibe su invitación por correo para acusar de recibido. Se avisa al egresado y a su director.</small></div>
          </form>
          </details>
        <?php endif; ?>

        <?php if ($pv['programado']): ?>
          <h3 class="pos-sub">Invitaciones y acuses</h3>
          <?php foreach (['invitaciones_previo' => 'Oficios de invitación', 'acuse_previo' => 'Acuse de entrega de oficios'] as $doc => $etq): $docFirmas = $firmas[$doc] ?? null; ?>
            <h4 style="margin:12px 0 4px;font-size:14px"><?= e($etq) ?></h4>
            <p><?= $emitir($doc, $etq, false) ?></p>
            <?php $gestiona = $abierto; $volver = 'momento-0'; $fechaExamen = ''; include __DIR__ . '/_firmantes.php'; ?>
          <?php endforeach; ?>
          <?php if (isset($ev['hitos']['acuse_previo_cierre'])): ?>
            <div class="pos-ok">Acuses cerrados con justificación: <?= e((string) ($ev['hitos']['acuse_previo_cierre']['datos']['justificacion'] ?? '')) ?></div>
          <?php elseif ($abierto && $pv['invitacionesFirmadas'] && !$pv['acusesOk']): ?>
            <details class="pos-reemplazar"><summary>Cerrar sin todos los acuses</summary>
              <form method="post" action="<?= url($gbase . '/previo/cerrar-acuse') ?>"><?= $csrf ?>
                <label class="sr-only" for="prev-cierre">Justificación</label>
                <textarea id="prev-cierre" name="justificacion" rows="2" maxlength="900" placeholder="Por qué se cierra sin todos los acuses (p. ej. el acuse se recibió en papel)" required></textarea>
                <button class="btn btn-mini" type="submit">Cerrar con justificación</button></form>
            </details>
          <?php endif; ?>

          <h3 class="pos-sub">Registro del examen previo</h3>
          <?php if ($pv['hecho']): $rp = $pv['resultado'] ?? []; ?>
            <div class="pos-ok">Realizado el <?= e(Flujo::fechaLarga((string) ($rp['fecha'] ?? ''))) ?>; Libro de Exámenes Previos revisado.<?= !empty($rp['observaciones']) ? '<br><small>' . e((string) $rp['observaciones']) . '</small>' : '' ?></div>
          <?php elseif ($abierto): ?>
            <?php if ($pv['enLinea'] && !$pv['reporteOk']): ?><p class="pos-nota">En línea: antes de registrar, valida arriba el reporte final de observaciones firmado por el sínodo (y recibe la USB con la grabación).</p><?php endif; ?>
            <form class="formulario" method="post" action="<?= url($gbase . '/previo/resultado') ?>"><?= $csrf ?>
              <div class="pos-campos">
                <label>Fecha en que se realizó<input type="date" name="fecha" max="<?= e(date('Y-m-d')) ?>" value="<?= e((string) ($pv['prog']['fecha'] ?? '')) ?>" required></label>
                <label class="pos-check ancho"><input type="checkbox" name="libro" value="1" required> Revisé el llenado del Libro de Exámenes Previos</label>
                <label class="ancho">Observaciones para el expediente (opcional)<textarea name="observaciones" rows="2" maxlength="900"></textarea></label>
              </div>
              <div class="acciones-formulario"><button class="btn btn-primario" type="submit" <?= $pv['acusesOk'] && (!$pv['enLinea'] || $pv['reporteOk']) ? '' : 'disabled' ?>>Registrar el examen previo</button></div>
            </form>
          <?php endif; ?>
        <?php endif; ?>

        <?php if ($abierto && !$pv['hecho'] && !$pv['programado']): ?>
          <details class="pos-reemplazar" style="margin-top:12px"><summary>Registrar un previo presentado antes de Traza FI</summary>
            <?php if (!$pv['requisitosOk']): ?><p class="pos-nota">Primero valida arriba los requisitos del examen previo que suba el egresado.</p><?php endif; ?>
            <form class="formulario" method="post" action="<?= url($gbase . '/previo/resultado') ?>"><?= $csrf ?><input type="hidden" name="externo" value="1">
              <div class="pos-campos">
                <label>Fecha en que se realizó<input type="date" name="fecha" max="<?= e(date('Y-m-d')) ?>" required></label>
                <label class="pos-check ancho"><input type="checkbox" name="expediente" value="1" required> Tengo el oficio de solicitud del director y el visto bueno firmado por el sínodo</label>
                <label class="pos-check ancho"><input type="checkbox" name="libro" value="1" required> Revisé el llenado del Libro de Exámenes Previos</label>
                <label class="ancho">De dónde consta (folio del libro, oficio o correo)<textarea name="justificacion" rows="2" maxlength="900" required></textarea></label>
              </div>
              <div class="acciones-formulario"><button class="btn btn-mini btn-primario" type="submit" <?= $pv['requisitosOk'] ? '' : 'disabled' ?>>Registrar ese examen previo</button></div>
            </form>
          </details>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </details>

  <?php /* ------------------------------------------------------------ Momento 1 */ ?>
  <details class="pos-momento <?= $actual === 1 ? 'actual' : '' ?>" id="momento-1" <?= $actual === 1 ? 'open' : '' ?>>
    <summary>1. Requisitos y cotejo <small>· <?= $ev['hecho'][1] ? 'Cotejado' : (int) $ev['listos'] . ' de ' . (int) $ev['total'] . ' listos' . ($ev['enRevision'] ? ', ' . (int) $ev['enRevision'] . ' por validar' : '') ?></small></summary>
    <div class="pos-momento-cuerpo">
      <?php // Registro de la Biblioteca (solo donaciones para posgrado), para cotejarlo con el comprobante que sube el egresado.
      $programaLibros = 0; $donante = (int) $t['alumno_id']; $nivelLibros = 'posgrado'; $consejoLibros = false; $esDuenoLibros = false;
      include dirname(__DIR__, 2) . '/Libros/views/_aviso_tramite.php'; ?>
      <details class="pos-grupo" <?= $ev['faltanDatos'] ? 'open' : '' ?>>
        <summary>Datos del interesado <span class="pos-cuenta"><?= $ev['faltanDatos'] ? 'Faltan: ' . e(implode(', ', array_slice($ev['faltanDatos'], 0, 4))) : 'Completos' ?></span></summary>
        <dl class="pos-dl">
          <dt>Nombre (como irá en el grado)</dt><dd><?= e($valor('nombre')) ?> · acentos: <?= e($valor('acentos')) ?></dd>
          <dt>Número de cuenta</dt><dd><?= e($valor('cuenta')) ?></dd>
          <dt>Programa y nivel</dt><dd><?= e($valor('programa')) ?> · <?= e(Catalogo::niveles()[$i['nivel'] ?? ''] ?? '—') ?></dd>
          <dt>Plan de estudios · inicio</dt><dd><?= e($valor('plan')) ?> · <?= e($valor('periodo_inicio')) ?></dd>
          <dt>Teléfono · correo</dt><dd><?= e($valor('telefono')) ?> · <?= e($valor('correo')) ?></dd>
          <dt>Ocupación</dt><dd><?= e($valor('ocupacion')) ?></dd>
          <dt>Modalidad</dt><dd><?= e(Catalogo::modalidades()[$i['modalidad'] ?? ''] ?? '—') ?></dd>
          <dt>Examen previo</dt><dd><?= e($valor('fecha_previo')) ?><?= $pv['externo'] ? ' (presentado fuera de Traza FI, declarado por el egresado)' : '' ?></dd>
          <dt>Director(a)</dt><dd><?= e($persona('director') ?: '—') ?></dd>
          <dt>Codirector(a) · Tutor(a)</dt><dd><?= e($persona('codirector') ?: '—') ?> · <?= e($persona('tutor') ?: '—') ?></dd>
          <dt>Última calificación (Art. 53)</dt><dd><?= e($valor('ultima_calificacion')) ?> · <?= e(['dentro de los 6 meses', 'requiere autorización de la Comisión Académica', 'último periodo: autorización y examen de suficiencia', 'plazos vencidos'][$ev['art53']]) ?></dd>
          <dt>Título</dt><dd><?= e($valor('titulo')) ?></dd>
        </dl>

      </details>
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
          $porValidar = count(array_filter($filas, static fn(array $r): bool => $r['estado'] === 'subido')); ?>
        <details class="pos-grupo" <?= !$ev['hecho'][1] && ($porValidar > 0 || $hechos < count($cuentan)) ? 'open' : '' ?>>
          <summary><?= e($nombreGrupo) ?> <span class="pos-cuenta"><?= $hechos ?> de <?= count($cuentan) ?><?= $porValidar ? ' · ' . $porValidar . ' por validar' : '' ?></span></summary>
          <ul class="pos-lista">
            <?php foreach ($filas as $fila) {
                $prefijo = 'req-';
                $bloqueado = !$abierto || ($cotejado && !str_starts_with((string) $fila['aplica'], 'art53'));
                if ($fila['tipo'] === 'generado' && ($fila['formato'] ?? '') === 'no_adeudo') {
                    $bloqueado = !$abierto;
                }
                include __DIR__ . '/_doc_personal.php';
            } ?>
          </ul>
        </details>
      <?php endforeach; ?>

      <h3 class="pos-sub">Cotejo de originales</h3>
      <?php if ($cotejado): $c = $ev['hitos']['cotejo']; ?>
        <div class="pos-ok">Cotejo registrado: <?= e(Flujo::fechaLarga((string) ($c['datos']['fecha'] ?? ''))) ?>, <?= e((string) ($c['datos']['hora'] ?? '')) ?> horas, por <?= e((string) $c['completado_nombre']) ?>.</div>
        <p><?= $emitir('cotejo', 'Oficio de cotejo') ?></p>
      <?php elseif ($abierto): ?>
        <?php if (!$ev['requisitosCompletos']): ?><p class="pos-nota">Marca «Cotejado con el original» en cada documento, en cualquier momento. Para registrar el total y emitir el oficio de cotejo deben estar completos los datos, firmados el voto aprobatorio y el formato de datos, validados todos los PDF y cotejados los que llevan original<?= $ev['porCotejar'] ? ' (faltan ' . count($ev['porCotejar']) . ')' : '' ?>, marcadas las entregas en físico y firmada por la Coordinación la constancia de no adeudo.</p><?php endif; ?>
        <form class="formulario" method="post" action="<?= url($gbase . '/cotejo') ?>">
          <?= $csrf ?>
          <div class="pos-campos">
            <label>Fecha de registro de la última calificación (según el certificado)<input type="date" name="ultima_calificacion" max="<?= e(date('Y-m-d')) ?>" value="<?= e((string) ($i['ultima_calificacion'] ?? '')) ?>" required></label>
            <label>Fecha de recepción del total de requisitos<input type="date" name="fecha" max="<?= e(date('Y-m-d')) ?>" value="<?= e(date('Y-m-d')) ?>" required></label>
            <label>Hora<input type="time" name="hora" value="<?= e(date('H:i')) ?>" required></label>
          </div>
          <div class="acciones-formulario"><button class="btn btn-primario" type="submit" <?= $ev['requisitosCompletos'] ? '' : 'disabled' ?>>Registrar cotejo y emitir oficio</button> <small class="texto-secundario">El oficio queda en firma de la Coordinación.</small></div>
        </form>
      <?php endif; ?>
    </div>
  </details>

  <?php /* ------------------------------------------------------------ Momento 2 */ ?>
  <details class="pos-momento <?= $actual === 2 ? 'actual' : '' ?>" id="momento-2" <?= $actual === 2 ? 'open' : '' ?>>
    <summary>2. Sínodo, fecha y programación <small><?= $ev['hecho'][2] ? '· Programado' : '' ?></small></summary>
    <div class="pos-momento-cuerpo">
      <?php if (!empty($t['datos']['aplazamientos'])): ?>
        <p class="pos-nota">Aplazamientos anteriores: <?= e(implode(', ', array_map(static fn(array $a): string => Flujo::fechaLarga((string) ($a['fecha'] ?? '')), $t['datos']['aplazamientos']))) ?>.</p>
      <?php endif; ?>
      <?php if (!($s['miembros'] ?? [])): ?>
        <p class="texto-secundario">El egresado aún no propone su sínodo.</p>
      <?php else: ?>
        <div class="tabla-contenedor">
          <table class="tabla">
            <thead><tr><th>#</th><th>Integrante</th><th>Tipo</th><th>Cargo</th><th>Correo</th><th>Externo</th></tr></thead>
            <tbody>
            <?php foreach ($s['miembros'] as $n => $m): ?>
              <tr><td><?= $n + 1 ?></td><td><?= e((string) $m['nombre']) ?></td><td><?= e(Catalogo::tipoMiembro((string) $m['tipo'], (string) ($i['programa_siglas'] ?? ''))) ?></td><td><?= $n < 5 ? 'Propietario' : 'Suplente' ?></td><td><?= e((string) ($m['correo'] ?? '')) ?></td><td><?= !empty($m['externo']) ? 'Sí' : 'No' ?></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <p>Propuesta: <strong><?= e(Flujo::fechaLarga((string) ($s['fecha'] ?? '')) ?: '—') ?></strong> a las <strong><?= e((string) ($s['hora'] ?? '—')) ?></strong> · <?= e((string) ($s['modalidad'] ?? '')) ?>
          <?php if (!$ev['faltanSinodo']): ?> · <a href="<?= url('posgrado/tramite/' . (int) $t['id'] . '/formato/solicitud') ?>">Solicitud</a> · <a href="<?= url('posgrado/tramite/' . (int) $t['id'] . '/formato/visto_bueno') ?>">Visto bueno</a><?php endif; ?></p>
      <?php endif; ?>
      <?php $personasPerfil = [];
        foreach (['director' => 'Director(a) de tesis', 'codirector' => 'Codirector(a)', 'tutor' => 'Tutor(a)'] as $rolP => $papelP) {
            $personasPerfil[] = ['nombre' => (string) ($i[$rolP . '_nombre'] ?? ''), 'email' => (string) ($i[$rolP . '_correo'] ?? ''), 'papel' => $papelP];
        }
        foreach ($s['miembros'] ?? [] as $nP => $mP) {
            $personasPerfil[] = ['nombre' => (string) ($mP['nombre'] ?? ''), 'email' => (string) ($mP['correo'] ?? ''), 'papel' => $nP < 5 ? 'Propietario ' . ($nP + 1) : 'Suplente ' . ($nP - 4)];
        }
        $volverPerfil = 'posgrado/gestion/' . (int) $t['id'] . '#datos-perfil';
        include APP_RAIZ . '/Views/recordatorios_perfil.php'; ?>
      <div id="firmas-m2">
      <?php if (!$ev['propuestaEnviada']): ?>
        <p class="texto-secundario">El egresado aún no envía su propuesta a firma.</p>
      <?php else: ?>
        <?php foreach ($ev['avisosVigencia'] as $aviso): ?><p class="pos-alerta" role="alert"><strong><?= e($aviso) ?></strong></p><?php endforeach; ?>
        <?php foreach ($ev['respuestasNo'] as $rn): ?><p class="pos-alerta"><strong><?= e($rn['nombre']) ?> contestó «No»</strong> a: <?= e(implode(', ', $rn['preguntas'])) ?>. Decide si validas la propuesta (al programar, con justificación) o la devuelves al egresado.</p><?php endforeach; ?>
        <?php foreach (['solicitud' => 'Solicitud de evaluación de grado', 'visto_bueno' => 'Visto bueno del sínodo'] as $doc => $etq): $docFirmas = $firmas[$doc] ?? null; $g = $ev['generados'][$doc] ?? null; ?>
          <h4 style="margin:12px 0 4px;font-size:14px"><?= e($etq) ?> <?php if ($docFirmas): ?><span class="pos-estado <?= $docFirmas['completo'] ? 'pos-e-ok' : 'pos-e-rev' ?>"><?= $docFirmas['completo'] ? 'Firmado por todos' : 'En firma' ?></span><?php endif; ?>
            <?php if ($g): ?> <a class="btn btn-mini" href="<?= url('posgrado/generado/' . (int) $g['id']) ?>" target="_blank" rel="noopener">Ver PDF</a><?php endif; ?></h4>
          <?php $gestiona = $abierto && !$ev['hecho'][2]; $volver = 'firmas-m2'; $fechaExamen = $ev['fechaExamen']; include __DIR__ . '/_firmantes.php'; ?>
        <?php endforeach; ?>
        <?php if ($abierto && !$ev['hecho'][2]): ?>
          <details class="pos-reemplazar" style="margin-top:8px"><summary>Devolver la propuesta al egresado</summary>
            <form method="post" action="<?= url($gbase . '/devolver') ?>">
              <?= $csrf ?>
              <label class="sr-only" for="devolver-com">Qué debe ajustar</label>
              <textarea id="devolver-com" name="comentario" rows="2" maxlength="600" placeholder="Qué debe ajustar el egresado" required></textarea>
              <button class="btn btn-mini btn-peligro" type="submit">Devolver y cancelar las firmas</button>
            </form>
          </details>
        <?php endif; ?>
      <?php endif; ?>
      </div>
      <?php if ($ev['externos']): ?>
        <div class="pos-nota" id="externos"><strong>Hay sinodales externos.</strong> Verifica que estén registrados en el Sistema de Servicios Escolares y que tengan firma electrónica para el SICDE.
          <?php if ($abierto && !$ev['hecho'][2]): ?>
          <form method="post" action="<?= url($gbase . '/externos') ?>" style="margin-top:8px">
            <?= $csrf ?>
            <input type="hidden" name="accion" value="<?= $ev['externosAlta'] ? 'quitar' : 'marcar' ?>">
            <button class="btn btn-mini <?= $ev['externosAlta'] ? '' : 'btn-primario' ?>" type="submit"><?= $ev['externosAlta'] ? 'Desmarcar «externos dados de alta»' : 'Marcar: externos dados de alta en Servicios Escolares' ?></button>
          </form>
          <?php elseif ($ev['externosAlta']): ?><br><span class="pos-estado pos-e-ok">Externos dados de alta en Servicios Escolares</span><?php endif; ?>
        </div>
      <?php endif; ?>

      <h3 class="pos-sub">Programación del examen definitivo</h3>
      <?php if (($prog['modalidad'] ?? '') !== 'virtual' && ($vd = ReglasExamen::vocal((int) $t['id']))): ?><p class="pos-nota"><strong>Vocal a distancia:</strong> <?= e($vd['nombre']) ?> participará por <?= e((string) $vd['plataforma']) ?>. El presidente firma en su lugar (Art. 67 Bis del REA).</p><?php endif; ?>
      <?php if ($ev['hecho'][2]): ?>
        <div class="pos-ok"><?= e(Flujo::fechaLarga((string) $prog['fecha'])) ?>, <?= e((string) $prog['hora']) ?> horas, <?= e((string) $prog['modalidad']) ?>, en <?= e((string) $prog['lugar']) ?>.<br><small><?= e(\App\Modules\Posgrado\Services\Presidencia::texto($s['miembros'] ?? [], $prog)) ?></small></div>
      <?php elseif ($abierto && $ev['hecho'][1]):
          $listo = !$ev['faltanSinodo'] && $ev['propuestaEnviada'] && (!$ev['externos'] || $ev['externosAlta']);
          $salvedad = !$ev['firmasM2'] || $ev['respuestasNo']; ?>
        <?php if (!$listo): ?><p class="pos-nota">Se habilita con la propuesta enviada a firma<?= $ev['externos'] ? ' y el alta de externos' : '' ?>.</p>
        <?php elseif ($salvedad): ?><p class="pos-nota">No se puede programar todavía: faltan firmas del director o de los siete integrantes, o alguien contestó «No».</p><?php endif; ?>
        <?php if ($listo): ?><p class="texto-secundario" style="font-size:13px">La vigencia de la firma electrónica UAEMéx (FISE) no impide programar: al registrar la fecha, la plataforma revisa la de cada sinodal y a quien no la tenga vigente ese día le manda un aviso urgente para renovarla y registrarla al menos <?= \App\Modules\Perfil\FirmaUaemex::DIAS_ANTES_EXAMEN ?> días naturales antes del examen; también se avisa al director.</p><?php endif; ?>
        <form class="formulario" method="post" action="<?= url($gbase . '/programacion') ?>">
          <?= $csrf ?>
          <div class="pos-campos">
            <label>Fecha<input type="date" name="fecha" min="<?= e(date('Y-m-d')) ?>" value="<?= e((string) ($s['fecha'] ?? '')) ?>" required></label>
            <label>Hora<input type="time" name="hora" value="<?= e((string) ($s['hora'] ?? '')) ?>" required></label>
            <label class="ancho">Lugar, como irá en los oficios<input type="text" name="lugar" maxlength="200" placeholder="el Auditorio 120 de la Facultad de Ingeniería" required>
              <small>Se escribe después de «en …». Si es virtual, indica la plataforma.</small></label>
            <?php $declarado = [];
            foreach ($firmas['visto_bueno']['firmas'] ?? [] as $f) { $declarado[(int) $f['orden']] = (string) ($f['respuestas']['ingreso'] ?? ''); }
            foreach ($s['miembros'] ?? [] as $n => $m): if (\App\Modules\Posgrado\Services\Presidencia::externoUaemex($m)) { continue; } ?>
              <label>Ingreso a la UAEMéx: <?= e((string) $m['nombre']) ?><input type="date" name="ingreso[<?= (int) $n ?>]" min="1950-01-01" max="<?= e(date('Y-m-d')) ?>" value="<?= e($declarado[$n] ?? '') ?>" required></label>
            <?php endforeach; ?>
            <p class="texto-secundario ancho" style="font-size:12px;margin:0">Art. 65 del REA: preside quien tenga más antigüedad (o el Director de la Facultad si integra el sínodo) y es secretario quien tenga menos, nunca un externo al programa. Cada sinodal declara su fecha al firmar el visto bueno.</p>
            <?php $lineaDef = ReglasExamen::enLinea('posgrado', 'definitivo', (int) $t['id']) || in_array('virtual', [$s['modalidad'] ?? '', $ev['hitos']['programacion']['datos']['modalidad'] ?? ''], true); ?>
            <div class="ancho"><div class="pos-radios"><label><input type="radio" name="modalidad" value="presencial"<?= $chk(($s['modalidad'] ?? 'presencial') !== 'virtual') ?>> Presencial</label><?php if ($lineaDef): ?><label><input type="radio" name="modalidad" value="virtual"<?= $chk(($s['modalidad'] ?? '') === 'virtual') ?>> En línea</label><?php endif; ?></div>
              <?php if (!$lineaDef && ReglasExamen::puede('posgrado')): ?><small class="texto-secundario">Para programarlo en línea, o autorizar a un vocal a distancia, usa <a href="<?= url('posgrado/configuracion/examenes') ?>">Periodo y modalidad de exámenes</a>.</small><?php endif; ?></div>
          </div>
          <div class="acciones-formulario"><button class="btn btn-primario" type="submit" <?= $listo ? '' : 'disabled' ?>>Registrar programación</button></div>
        </form>
      <?php endif; ?>
    </div>
  </details>

  <?php /* ------------------------------------------------------------ Momento 3 */ ?>
  <details class="pos-momento <?= $actual === 3 ? 'actual' : '' ?>" id="momento-3" <?= $actual === 3 ? 'open' : '' ?>>
    <summary>3. Invitaciones al sínodo <small><?= $ev['hecho'][3] ? '· Acuses completos' : '' ?></small></summary>
    <div class="pos-momento-cuerpo">
      <?php if (!$ev['hecho'][2]): ?>
        <p class="texto-secundario">Se habilita al registrar la programación.</p>
      <?php else: ?>
        <form method="get" action="<?= url('posgrado/gestion/' . (int) $t['id'] . '/pago-sinodales') ?>" target="_blank" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap;margin-bottom:10px">
          <label>Folio interno<input type="text" name="folio" maxlength="10" inputmode="numeric" style="max-width:120px"></label>
          <button class="btn btn-mini" type="submit">Relación de pago de sinodales (PDF)</button>
        </form>
        <ul class="pos-lista">
          <li class="pos-doc"><span class="pos-icono <?= isset($ev['generados']['invitaciones']) ? 'pos-e-ok' : 'pos-e-pend' ?>" aria-hidden="true"></span><div><h4>Oficios de invitación (una hoja por integrante)</h4></div><div class="pos-doc-acciones"><?= $emitir('invitaciones', 'Invitaciones') ?></div></li>
          <li class="pos-doc" id="doc-acuse"><span class="pos-icono <?= isset($ev['generados']['acuse']) ? 'pos-e-ok' : 'pos-e-pend' ?>" aria-hidden="true"></span><div><h4>Acuse de recibido de oficios</h4><p class="pos-ayuda">Cuando la Coordinación firma las invitaciones y el acuse, cada integrante recibe su invitación por correo y acusa de recibido en línea.</p></div>
            <?php if (isset($firmas['acuse'])): ?><div style="grid-column:2"><?php $docFirmas = $firmas['acuse']; $gestiona = $abierto; $volver = 'doc-acuse'; $fechaExamen = ''; include __DIR__ . '/_firmantes.php'; ?></div><?php endif; ?>
            <div class="pos-doc-acciones"><?= $emitir('acuse', 'Acuse') ?></div></li>
          <li class="pos-doc"><span class="pos-icono <?= isset($ev['generados']['notificacion']) ? 'pos-e-ok' : 'pos-e-pend' ?>" aria-hidden="true"></span><div><h4>Notificación al director de tesis</h4><p class="pos-ayuda">Lleva los datos de contacto de <a href="<?= url('posgrado/configuracion') ?>">Configuración</a>.</p></div><div class="pos-doc-acciones"><?= $emitir('notificacion', 'Notificación') ?></div></li>
        </ul>
        <?php if (isset($ev['hitos']['acuse_cierre'])): ?>
          <div class="pos-ok">Invitaciones cerradas con justificación: <?= e((string) ($ev['hitos']['acuse_cierre']['datos']['justificacion'] ?? '')) ?></div>
        <?php elseif ($abierto && !$ev['hecho'][3] && $ev['invitacionesFirmadas']): ?>
          <details class="pos-reemplazar"><summary>Cerrar sin todos los acuses</summary>
            <form method="post" action="<?= url($gbase . '/acuse') ?>">
              <?= $csrf ?>
              <label class="sr-only" for="cierre-just">Justificación</label>
              <textarea id="cierre-just" name="justificacion" rows="2" maxlength="900" placeholder="Por qué se cierra sin todos los acuses" required></textarea>
              <button class="btn btn-mini" type="submit">Cerrar invitaciones</button>
            </form>
          </details>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </details>

  <?php /* ------------------------------------------------------------ Momento 4 */ ?>
  <details class="pos-momento <?= $actual >= 4 ? 'actual' : '' ?>" id="momento-4" <?= $actual >= 4 ? 'open' : '' ?>>
    <summary>4. Examen definitivo y cierre <small><?= $ev['hecho'][4] ? '· Expediente integrado' : '' ?></small></summary>
    <div class="pos-momento-cuerpo">
      <?php if (!$ev['hecho'][3]): ?>
        <p class="texto-secundario">Se habilita cuando el sínodo acusa de recibido sus invitaciones (o al cerrarlas con justificación).</p>
      <?php else: ?>
        <h3 class="pos-sub">Resultado</h3>
        <?php if ($res): ?>
          <div class="pos-ok"><strong><?= e(Catalogo::resultados()[$res['resultado']] ?? '') ?></strong> · <?= e(Flujo::fechaLarga((string) $res['fecha'])) ?>. Sínodo definitivo: <?= e(implode('; ', array_map(static fn($n): string => (string) ($s['miembros'][(int) $n]['nombre'] ?? ''), (array) ($res['definitivo'] ?? [])))) ?>.</div>
        <?php elseif ($abierto): ?>
          <form class="formulario" method="post" action="<?= url($gbase . '/resultado') ?>">
            <?= $csrf ?>
            <div class="pos-radios"><?php foreach (Catalogo::resultados() as $k => $v): ?><label><input type="radio" name="resultado" value="<?= e($k) ?>" required> <?= e($v) ?></label><?php endforeach; ?></div>
            <div class="pos-campos"><label>Fecha del examen definitivo<input type="date" name="fecha" max="<?= e(date('Y-m-d')) ?>" value="<?= e(min(date('Y-m-d'), (string) ($prog['fecha'] ?? date('Y-m-d')))) ?>" required></label></div>
            <fieldset class="pos-fieldset"><legend>Sínodo definitivo (marca a los cinco que participaron)</legend>
              <?php foreach ($s['miembros'] ?? [] as $n => $m): ?>
                <label class="pos-check" style="display:flex !important;margin:4px 0"><input type="checkbox" name="definitivo[]" value="<?= (int) $n ?>"<?= $chk($n < 5) ?>> <?= e((string) $m['nombre']) ?> <small class="texto-secundario">(<?= $n < 5 ? 'propietario' : 'suplente' ?>)</small></label>
              <?php endforeach; ?>
            </fieldset>
            <p class="texto-secundario" style="font-size:13px">«Aplazado» devuelve el trámite a «Propón sínodo y fecha» para reprogramar; se conserva el antecedente.</p>
            <div class="acciones-formulario"><button class="btn btn-primario" type="submit">Registrar resultado</button></div>
          </form>
        <?php endif; ?>
        <?php if ($ev['aprobado']): ?>
          <h3 class="pos-sub">Cierre</h3>
          <p>Folio de seguimiento del SICDE: <strong><?= $ev['folioSicde'] !== '' ? e($ev['folioSicde']) : 'el egresado aún no lo captura' ?></strong></p>
          <ul class="pos-lista">
            <li class="pos-doc"><span class="pos-icono <?= isset($ev['generados']['constancias_revisores']) ? 'pos-e-ok' : 'pos-e-pend' ?>" aria-hidden="true"></span><div><h4>Constancias de revisores</h4><p class="pos-ayuda">Una hoja por integrante del sínodo definitivo.</p></div><div class="pos-doc-acciones"><?= $emitir('constancias_revisores', 'Constancias') ?></div></li>
            <li class="pos-doc"><span class="pos-icono <?= isset($ev['generados']['constancias_direccion']) ? 'pos-e-ok' : 'pos-e-pend' ?>" aria-hidden="true"></span><div><h4>Constancias de director, codirector y tutor</h4></div><div class="pos-doc-acciones"><?= $emitir('constancias_direccion', 'Constancias') ?></div></li>
            <li class="pos-doc"><span class="pos-icono <?= isset($ev['generados']['no_adeudo']) ? 'pos-e-ok' : 'pos-e-pend' ?>" aria-hidden="true"></span><div><h4>Constancia de no adeudo de equipo y mobiliario</h4></div><div class="pos-doc-acciones"><?= $emitir('no_adeudo', 'Constancia', false) ?></div></li>
            <li class="pos-doc"><span class="pos-icono <?= isset($ev['generados']['integracion']) ? 'pos-e-ok' : 'pos-e-pend' ?>" aria-hidden="true"></span><div><h4>Formato de integración de expediente</h4><p class="pos-ayuda">Casillas marcadas según modalidad y nivel.</p></div><div class="pos-doc-acciones"><?= $emitir('integracion', 'Formato') ?></div></li>
          </ul>
          <?php if ($ev['hecho'][4]): ?>
            <div class="pos-ok">Expediente integrado el <?= e(Flujo::fechaLarga((string) ($ev['hitos']['expediente']['datos']['fecha'] ?? ''))) ?>. Trámite concluido.</div>
          <?php elseif ($abierto): $puede = $ev['folioSicde'] !== '' && Flujo::estadoFirma($firmas, 'integracion') === 'firmado'; ?>
            <form method="post" action="<?= url($gbase . '/expediente') ?>">
              <?= $csrf ?>
              <?php if (!$puede): ?><p class="pos-nota">Se habilita cuando el egresado capture su folio del SICDE y la Coordinación firme el formato de integración.</p><?php endif; ?>
              <button class="btn btn-primario" type="submit" <?= $puede ? '' : 'disabled' ?>>Marcar expediente como integrado y concluir</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </details>

  <details class="pos-momento">
    <summary>Bitácora <small>· <?= count($eventos) ?> movimientos</small></summary>
    <div class="pos-momento-cuerpo">
      <?php foreach ($eventos as $evt): ?>
        <div class="pos-evento"><time datetime="<?= e((string) $evt['creado_en']) ?>"><?= e(fecha_corta((string) $evt['creado_en'])) ?> · <?= e((string) $evt['autor']) ?><?= $evt['visible_alumno'] ? '' : ' · solo personal' ?></time><?= e((string) $evt['detalle']) ?></div>
      <?php endforeach; ?>
    </div>
  </details>
</div>
<script>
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
