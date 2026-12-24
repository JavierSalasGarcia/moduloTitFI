<?php
use App\Core\Auth;
use App\Modules\Titulacion\Catalogo;
include __DIR__ . '/_estilos.php';

$base = 'titulacion/licenciatura/tramite/' . (int) $t['id'];
$total = count($flujo['etapas']);
$hechas = count(array_filter($flujo['etapas'], static fn(array $e): bool => $e['situacion'] === 'completa'));
$chips = [
  'firmas' => ['rev', 'Esperando firmas'], 'borrador' => ['pend', 'Por enviar'],
    'pendiente' => ['pend', 'Pendiente'], 'en_revision' => ['rev', 'En validación'], 'aprobado' => ['ok', 'Validado'],
    'rechazado' => ['mal', 'Con observaciones'], 'no_aplica' => ['na', 'No me aplica'],
];
$bloqueada = $etapa['situacion'] === 'bloqueada';
$editable = $puedeEditar && $etapa['situacion'] === 'actual';
// La asesoría ayuda a llenar los datos y a subir los PDF de la etapa en curso; firmar, confirmar y dejar el trámite son del pasante.
$rolAsesoria = $rolAsesoria ?? null;
$captura = $puedeCapturar ?? $puedeEditar;
$editaCaptura = $captura && $etapa['situacion'] !== 'bloqueada';
$sube = $captura && $etapa['situacion'] === 'actual';
$datosEtapa = $t['datos'][$etapa['clave']] ?? [];
$nombreAlumno = (string) ($t['datos']['datos']['nombre'] ?? $t['alumno_nombre']);

// ---- Presentación guiada: todo se calcula con lo que ya entrega el controlador ----
$etapasLista = $flujo['etapas'];
$nEtapas = count($etapasLista);
$idxActual = null;
foreach ($etapasLista as $i => $x) { if ($x['situacion'] === 'actual') { $idxActual = $i; break; } }
$act = $idxActual !== null ? $etapasLista[$idxActual] : null;
$idxSel = (int) array_search($etapa['clave'], array_column($etapasLista, 'clave'), true);
$urlEtapa = static fn(string $clave, string $ancla = ''): string => url($base . '?etapa=' . $clave) . $ancla;
/** Primera frase de la descripción de una etapa: «qué vendrá». */
$frase = static function (array $x): string {
    $txt = trim((string) ($x['descripcion'] ?? ($x['personal']['descripcion'] ?? '')));
    if ($txt === '') { return ''; }
    $p = preg_split('/(?<=[.!?])\s+/u', $txt, 2);
    return (string) $p[0];
};
// Documentos devueltos en cualquier etapa: se muestran arriba, en tono constructivo.
$devueltos = [];
foreach ($etapasLista as $x) {
    foreach ($x['docs_estado'] ?? [] as $dc => $info) {
        if ($info['estado'] === 'rechazado' && $info['fila']) {
            $devueltos[] = ['etapa' => $x['clave'], 'doc' => $dc, 'nombre' => $info['def']['nombre'], 'revisor' => (string) ($info['fila']['revisor_nombre'] ?? ''), 'obs' => (string) ($info['fila']['comentario'] ?? '')];
        }
    }
}
// «Tu siguiente paso»: título, explicación y la acción principal (ancla al formulario que ya existe).
$sig = ['titulo' => '', 'texto' => '', 'boton' => null, 'href' => '', 'turno' => 'alumno'];
if ($act === null) {
    $sig['titulo'] = $t['estado'] === 'cancelado' ? 'Este trámite está cancelado' : 'Completaste todas las etapas';
    $sig['texto'] = $t['estado'] === 'cancelado' ? 'Ya no se pueden hacer cambios en él.' : 'Revisa tu historial y tus notificaciones; ahí te avisamos cualquier novedad.';
    $sig['turno'] = 'listo';
} else {
    $sig['titulo'] = $act['titulo'];
    $sig['texto'] = (string) ($act['paso']['texto'] ?? '');
    $sig['turno'] = (string) ($act['paso']['turno'] ?? 'alumno');
    $docAccion = null;
    foreach (['rechazado', 'pendiente'] as $buscado) {
        foreach ($act['docs_estado'] ?? [] as $dc => $info) {
            if ($info['estado'] === $buscado && !$info['ok']) { $docAccion = [$dc, $info]; break 2; }
        }
    }
    if ($sig['turno'] === 'alumno' && $puedeEditar) {
        if ($act['tipo'] === 'confirmacion' && empty($act['confirmada'])) {
            $sig['boton'] = 'Revisar y confirmar'; $sig['href'] = $urlEtapa($act['clave'], '#etapa-' . $act['clave']);
        } elseif (!$act['propia_ok'] && !empty($act['campos'])) {
            $sig['boton'] = 'Completar mis datos'; $sig['href'] = $urlEtapa($act['clave'], '#tit-captura');
        } elseif ($docAccion) {
            $sig['titulo'] = $docAccion[1]['def']['nombre'];
            $sig['boton'] = $docAccion[1]['estado'] === 'rechazado' ? 'Corregir este documento' : (!empty($docAccion[1]['def']['generado']) ? 'Generar y firmar' : 'Subir el PDF');
            $sig['href'] = $urlEtapa($act['clave'], '#doc-' . $docAccion[0]);
        } elseif ($act['propia_ok'] && !empty($act['agenda']) && empty($act['hito']) && !$act['sin_cotejo'] && !\App\Modules\Titulacion\Flujo::sinValidar($act)) {
            $sig['boton'] = 'Elegir fecha y hora'; $sig['href'] = $urlEtapa($act['clave'], '#etapa-' . $act['clave']);
        } else {
            $sig['boton'] = 'Ver esta etapa'; $sig['href'] = $urlEtapa($act['clave'], '#etapa-' . $act['clave']);
        }
    }
}
/** Resumen plegado de una etapa que no es la que se está viendo. */
$resumenEtapa = static function (array $x, int $i) use ($nEtapas, $frase, $urlEtapa, $chips): void {
    $sit = $x['situacion'];
    $cls = $sit === 'completa' ? 'hecha' : ($sit === 'actual' ? 'actual' : 'futura'); ?>
  <?php if ($sit === 'bloqueada'): ?>
  <div class="tit-etapa futura" id="resumen-<?= e($x['clave']) ?>">
    <div class="tit-et-cab"><span class="tit-marca" aria-hidden="true"><?= $i + 1 ?></span>
      <span class="tit-et-t"><?= e($x['titulo']) ?><span class="tit-et-s">Vendrá después: <?= e($frase($x)) ?></span></span></div>
  </div>
  <?php else: ?>
  <details class="tit-etapa <?= $cls ?>" id="resumen-<?= e($x['clave']) ?>">
    <summary><span class="tit-marca" aria-hidden="true"><?= $sit === 'completa' ? '✓' : $i + 1 ?></span>
      <span class="tit-et-t"><?= e($x['titulo']) ?><span class="tit-et-s"><?= $sit === 'completa' ? 'Lista. Ver lo que entregaste' : 'Etapa actual. ' . e($frase($x)) ?></span></span></summary>
    <div class="tit-cuerpo">
      <?php if (!empty($x['campos'])): ?><p class="nota" style="margin:4px 0">Datos: <?= $x['captura_ok'] ? '<span class="tit-chip ok">Completos</span>' : '<span class="tit-chip pend">Pendientes</span>' ?></p><?php endif; ?>
      <?php if (!empty($x['docs_estado'])): ?>
      <ul class="tit-entregado">
        <?php foreach ($x['docs_estado'] as $info): [$cl, $et] = $chips[$info['estado']] ?? ['pend', $info['estado']]; ?>
          <li><?= e($info['def']['nombre']) ?> <span class="tit-chip <?= $cl ?>"><?= e($et) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
      <p style="margin:10px 0 0"><a class="btn btn-mini" href="<?= $urlEtapa($x['clave']) ?>"><?= $sit === 'completa' ? 'Abrir esta etapa' : 'Ir a esta etapa' ?></a></p>
    </div>
  </details>
  <?php endif; ?>
<?php };
?>
<div class="tit-cabecera">
  <div>
    <p class="texto-secundario" style="margin:0"><?php if ($rolAsesoria): ?><a href="<?= url('titulacion/asesorados') ?>">← Mis asesorados</a><?php else: ?><a href="<?= url('titulacion/licenciatura') ?>">← Mis trámites y opciones</a><?php endif; ?></p>
    <h1><?= e($modalidad['nombre'] ?? $t['modalidad']) ?></h1>
    <p class="texto-secundario">Folio <strong><?= e($t['folio']) ?></strong> · <?= e($nombreAlumno) ?><?php if ($t['titulo']): ?> · «<?= e(mb_strimwidth($t['titulo'], 0, 110, '…')) ?>»<?php endif; ?></p>
  </div>
  <div style="text-align:right">
    <span class="estado estado-<?= e($t['estado']) ?>"><?= e(Catalogo::estadosTramite()[$t['estado']] ?? $t['estado']) ?></span>
    <?php if ($t['resultado']): ?><div class="texto-secundario" style="margin-top:4px">Resultado: <strong><?= e(\App\Modules\Titulacion\Catalogo::nombreResultado((string) $t['resultado'])) ?></strong></div><?php endif; ?>
    <?php if ($esPersonal && !$esDueno): ?><div style="margin-top:6px"><a class="btn btn-mini" href="<?= url('titulacion/gestion/' . (int) $t['id']) ?>">Abrir en validación</a></div><?php endif; ?>
  </div>
</div>

<?php $etapasCoasesoria = $etapasLista; $esDuenoCoasesoria = (bool) $esDueno; $enlaceCoasesoria = $urlEtapa('desarrollo', '#doc-solicitud_coasesoria');
include __DIR__ . '/_aviso_coasesoria.php'; ?>

<?php if ($rolAsesoria): ?>
<div class="tit-ok" role="note" style="margin-bottom:14px">Ves este expediente como <?= $rolAsesoria === 'coasesor' ? 'coasesor(a)' : 'asesor(a)' ?>. Puedes llenar los datos y subir los PDF de la etapa en curso; firmar, confirmar y enviar le corresponde a tu asesorado. Lo que hagas queda en su bitácora con tu nombre. La revisión del protocolo es doble ciego: no verás quiénes lo revisan.</div>
<?php endif; ?>

<?php if ($devueltos): ?>
<div class="tit-devuelto" role="alert">
  <strong>Falta corregir <?= count($devueltos) === 1 ? 'un documento' : count($devueltos) . ' documentos' ?></strong>
  <ul>
    <?php foreach ($devueltos as $dv): ?>
      <li><a href="<?= $urlEtapa($dv['etapa'], '#doc-' . $dv['doc']) ?>"><?= e($dv['nombre']) ?></a><?= $dv['obs'] !== '' ? ': ' . e($dv['obs']) : '' ?><?= $dv['revisor'] !== '' ? ' (' . e($dv['revisor']) . ')' : '' ?></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<?php if ($t['estado'] === 'abandonado'): ?>
<section class="tit-siguiente espera" aria-labelledby="tit-sig-t">
  <p class="tit-sobre">Trámite en pausa</p>
  <h2 id="tit-sig-t">Dejaste este trámite en pausa</h2>
  <p>Lo dejaste<?= !empty($t['abandonado_en']) ? ' el ' . e(fecha_corta((string) $t['abandonado_en'])) : '' ?><?= $act ? ' cuando ibas en «' . e($act['titulo']) . '»' : '' ?>. Todo lo que llevas se conserva tal como estaba; mientras siga en pausa nadie puede firmar ni revisar nada en él.</p>
  <?php if ($esDueno): ?>
  <form method="post" action="<?= url($base . '/retomar') ?>">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <button class="tit-boton" type="submit">Retomar este trámite</button>
  </form>
  <?php endif; ?>
</section>
<?php else: ?>
<section class="tit-siguiente <?= $sig['turno'] === 'alumno' ? '' : ($sig['turno'] === 'listo' ? 'listo' : 'espera') ?>" aria-labelledby="tit-sig-t">
  <p class="tit-sobre">Tu siguiente paso<?= $act ? ' · Etapa ' . ($idxActual + 1) . ' de ' . $nEtapas : '' ?></p>
  <h2 id="tit-sig-t"><?= e($sig['titulo']) ?></h2>
  <?php if ($sig['turno'] === 'personal'): ?><p><strong>Ahora le toca al personal de Titulación.</strong> <?= e($sig['texto']) ?></p>
  <?php elseif ($sig['texto'] !== ''): ?><p><?= e($sig['texto']) ?></p><?php endif; ?>
  <?php if ($sig['boton']): ?><a class="tit-boton" href="<?= $sig['href'] ?>"><?= e($sig['boton']) ?></a><?php endif; ?>
</section>
<?php endif; ?>

<?php
// Donación de libros: el registro de la Biblioteca (solo las donaciones para licenciatura) lo ven el alumno, su asesor y
// coasesor. Sin registro, desde que se abre el expediente se recomienda comprar con anticipación, hasta que Titulación
// valida el documento de la Biblioteca.
$donacionValidada = (bool) array_filter($etapasLista, static fn(array $x): bool => ($x['docs_estado']['contra_recibo_donacion']['estado'] ?? '') === 'aprobado');
if ($t['estado'] === 'abierto') {
    $programaLibros = \App\Modules\Libros\LibrosAccess::programaDeCarrera((string) ($t['datos']['datos']['carrera'] ?? ''));
    $donante = (int) $t['alumno_id'];
    $nivelLibros = 'licenciatura';
    $consejoLibros = !$donacionValidada;
    $esDuenoLibros = (bool) $esDueno;
    include dirname(__DIR__, 2) . '/Libros/views/_aviso_tramite.php';
}
?>

<?php if ($t['estado'] === 'abierto') { include __DIR__ . '/_checklist.php'; } ?>

<nav aria-label="Avance por etapas">
  <ol class="tit-progreso">
    <?php foreach ($etapasLista as $i => $x): $c = $x['situacion'] === 'completa' ? 'hecho' : ($x['situacion'] === 'actual' ? 'actual' : 'pendiente'); ?>
      <li class="<?= $c ?>">
        <?php if ($x['situacion'] === 'bloqueada'): ?><span class="tit-seg"><i class="tit-barrita"></i><span class="tit-nom"><?= e($x['titulo']) ?><span class="sr-only"> (pendiente)</span></span></span>
        <?php else: ?><a href="<?= url($base . '?etapa=' . $x['clave']) ?>"<?= $x['clave'] === $etapa['clave'] ? ' aria-current="step"' : '' ?>><i class="tit-barrita"></i><span class="tit-nom"><?= $x['situacion'] === 'completa' ? '✓ ' : '' ?><?= e($x['titulo']) ?><span class="sr-only"><?= $x['situacion'] === 'completa' ? ' (hecha)' : ' (etapa actual)' ?></span></span></a><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ol>
  <p class="tit-progreso-leyenda"><?= $act ? 'Etapa ' . ($idxActual + 1) . ' de ' . $nEtapas . ' · ' . $hechas . ' ' . ($hechas === 1 ? 'terminada' : 'terminadas') : $hechas . ' de ' . $nEtapas . ' etapas terminadas' ?></p>
</nav>

<div class="tit-dos">
<div style="display:flex;flex-direction:column;gap:18px">

  <?php if ($idxSel > 0): ?><div class="tit-etapas-lista"><?php foreach (array_slice($etapasLista, 0, $idxSel, true) as $i => $x) { $resumenEtapa($x, $i); } ?></div><?php endif; ?>

  <section class="tarjeta tit-etapa-vista" id="etapa-<?= e($etapa['clave']) ?>">
    <div class="tarjeta-cabecera">
      <div>
        <p class="tit-sobre" style="margin:0 0 2px;font-size:13px;color:var(--gris-600)">Etapa <?= $idxSel + 1 ?> de <?= $nEtapas ?></p>
        <h2><?= e($etapa['titulo']) ?></h2>
        <?php if ($etapa['situacion'] === 'actual' && !empty($etapa['paso'])): ?>
          <p class="texto-secundario"><strong><?= $etapa['paso']['turno'] === 'alumno' ? 'Te toca a ti:' : 'En revisión:' ?></strong> <?= e($etapa['paso']['texto']) ?></p>
        <?php elseif ($etapa['situacion'] === 'completa'): ?>
          <p class="texto-secundario">Etapa completa.</p>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($bloqueada): ?>
      <p class="tit-aviso">Esta etapa se habilita cuando termines las anteriores.</p>
    <?php endif; ?>
    <?php if (!empty($etapa['descripcion'])): ?><p><?= e($etapa['descripcion']) ?></p><?php endif; ?>
    <?php if (!empty($recepcionCerrada)): ?><p class="aviso aviso-alerta" role="note"><?= e(\App\Modules\Titulacion\Catalogo::avisoRecepcionProtocolos()) ?></p><?php endif; ?>

    <?php if (!$bloqueada && !empty($linea)): ?>
      <h3>Revisión de tu protocolo<?= $linea['numero'] > 0 ? ' · ' . e(\App\Modules\Titulacion\Services\Mensajes::ordinal((int) $linea['numero'])) . ' vuelta' : '' ?></h3>
      <ol class="tit-linea" aria-label="Avance de la revisión del protocolo">
        <?php foreach ($linea['pasos'] as $p): ?><li class="<?= e($p['clase']) ?>"><?= e($p['texto']) ?></li><?php endforeach; ?>
      </ol>
      <?php if (!empty($linea['ronda'])): $rr = $linea['ronda']; ?>
        <div class="<?= $rr['dictamen'] === 'aprobado' ? 'tit-ok' : 'tit-obs' ?>" style="margin-top:12px">
          <strong><?= $rr['dictamen'] === 'aprobado' ? 'El comité aprobó tu protocolo.' : 'El comité te pide atender observaciones.' ?></strong>
          <?php if ($rr['dictamen'] !== 'aprobado'): ?><div style="margin-top:4px">Léelas en tus <a href="<?= url('notificaciones') ?>">Notificaciones</a>; corrige aquí tu protocolo y vuelve a firmarlo para enviarlo.</div><?php endif; ?>
          <div style="margin-top:4px"><a href="<?= url(\App\Modules\Titulacion\Services\Archivos::url('tramite_dictamen', (int) $t['id'], (int) $rr['id'])) ?>" target="_blank" rel="noopener">Ver el dictamen firmado (PDF)</a></div>
        </div>
      <?php endif; ?>
    <?php endif; ?>

    <?php if (!$bloqueada && !empty($etapa['campos'])): ?>
      <h3 id="tit-captura">Datos <?= $etapa['captura_ok'] ? '<span class="tit-chip ok">Completos</span>' : '<span class="tit-chip pend">Pendientes</span>' ?></h3>
      <form class="formulario" method="post" action="<?= url($base . '/captura/' . $etapa['clave']) ?>">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <div class="tit-campos">
          <?php foreach ($etapa['campos'] as $campo): ?>
            <?php $valor = $datosEtapa[$campo['k']] ?? ($campo['tipo'] === 'cronograma' ? [] : '');
                  if ($valor === '' && $etapa['clave'] === 'revision' && $campo['k'] === 'fecha_protocolo') { $valor = $flujo['hitos']['protocolo']['datos']['fecha'] ?? ''; }
                  if ($valor === '' && $etapa['clave'] === 'revision' && $campo['k'] === 'titulo') { $valor = (string) ($t['titulo'] ?? ''); }
                  if ($valor === '' && $etapa['clave'] === 'datos' && $campo['k'] === 'plan' && (int) ($t['alumno_id'] ?? 0) > 0) { $valor = \App\Modules\Titulacion\Catalogo::planDelPadron((int) $t['alumno_id']); }
                  $nombre = 'c[' . $campo['k'] . ']'; ?>
            <?php if ($editaCaptura && !($rolAsesoria && \App\Modules\Titulacion\Services\Asesorias::campoDeAsesoria($campo))): include __DIR__ . '/_campo.php'; else: ?>
              <div class="tit-campo <?= $campo['tipo'] === 'area' ? 'ancho' : '' ?>"><strong><?= e($campo['label']) ?></strong><br>
                <?php if ($campo['tipo'] === 'cronograma'): ?><?= $valor ? e(count($valor) . ' actividad(es)') : '—' ?>
                <?php elseif ($campo['tipo'] === 'select'): ?><?= e($campo['opciones'][$valor] ?? '—') ?>
                <?php else: ?><span style="white-space:pre-wrap"><?= e((string) $valor ?: '—') ?></span><?php endif; ?></div>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
        <?php if ($editaCaptura): ?>
          <div class="acciones-formulario"><button class="btn btn-primario" type="submit">Guardar datos</button></div>
        <?php endif; ?>
      </form>
    <?php endif; ?>

    <?php if (!$bloqueada && $formatos): ?>
      <h3>Formatos de esta etapa</h3>
      <p class="texto-secundario">Se llenan con los datos que capturaste. Puedes descargar una copia de consulta; en la sección de documentos los firmas con tu garabato y la plataforma los envía.</p>
      <?php foreach ($formatos as $clave => $f): ?>
        <div class="tit-doc" <?= $clave === 'art5' ? 'id="art5"' : '' ?>>
          <div>
            <h4><?= e($f['def']['nombre']) ?></h4>
            <p class="nota">Formato <?= $f['def']['tipo'] === 'docx' ? 'Word (.docx)' : 'PDF' ?>.</p>
            <?php if ($clave === 'art5' && $editaCaptura && $puedeEditar): ?>
              <form class="formulario" method="post" action="<?= url($base . '/art5') ?>" style="margin-top:8px">
                <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                <label>Motivos por los que excediste el plazo
                  <textarea name="motivos" rows="3" maxlength="900" required><?= e((string) ($t['datos']['art5']['motivos'] ?? '')) ?></textarea></label>
                <div class="acciones-formulario"><button class="btn btn-mini" type="submit">Guardar motivos</button></div>
              </form>
            <?php endif; ?>
            <?php if ($f['impedimento']): ?><p class="nota" style="color:var(--alerta)"><?= e($f['impedimento']) ?></p><?php endif; ?>
          </div>
          <div>
            <?php if (!$f['impedimento']): ?>
              <a class="btn btn-primario btn-mini" href="<?= url($base . '/formato/' . $clave) ?>"><?= icono('lista', 14) ?> Descargar copia</a>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>

    <?php if (!$bloqueada && !empty($etapa['protocolo_vencido']) && isset($etapa['docs_estado']['oficio_prorroga'])): ?>
      <p class="tit-aviso">Tu protocolo se aprobó hace más del plazo de exclusividad del tema (Art. 86, REP). Para solicitar tu examen debes subir el oficio de prórroga.</p>
    <?php endif; ?>

    <?php if (!$bloqueada && !empty($etapa['documentos'])): ?>
      <h3>Documentos <span class="texto-secundario" style="font-weight:400;font-size:13px">(solo PDF escaneado, no fotografías; legible y a color; máximo 5 MB)</span></h3>
      <?php foreach ($etapa['docs_estado'] as $dc => $info): $d = $info['def']; $fila = $info['fila']; $est = $info['estado']; [$cl, $et] = $chips[$est] ?? ['pend', $est]; ?>
        <div class="tit-doc" id="doc-<?= e($dc) ?>">
          <div>
            <h4><?= e($d['nombre']) ?><?= !empty($d['fisico']) ? ' <span title="Entrega en físico" aria-label="Entrega en físico">*</span>' : '' ?> <span class="tit-chip <?= $cl ?>"><?= e($et) ?></span>
              <?php if (!empty($d['cotejo']) && $est !== 'no_aplica'): ?>
                <?php if ($fila && $fila['cotejo_en']): ?><span class="tit-chip ok">Original cotejado</span>
                <?php else: ?><span class="tit-chip rev">Falta cotejar el original</span><?php endif; ?>
              <?php endif; ?></h4>
            <?php if (!empty($d['cotejo']) && $fila && $fila['cotejo_en']): ?>
              <p class="nota">Cotejado por <?= e((string) $fila['cotejo_nombre']) ?> el <?= e(fecha_corta($fila['cotejo_en'])) ?></p>
            <?php endif; ?>
            <?php if ($d['nota']): ?><p class="nota"><?= e($d['nota']) ?></p><?php endif; ?>
            <?php if ($dc === 'contra_recibo_donacion'): ?><p class="nota"><a href="<?= url('titulacion/libros') ?>">Ver los libros que puedes donar</a></p><?php endif; ?>
            <?php if ($d['condicion']): ?><p class="nota"><em><?= e($d['condicion']) ?></em></p><?php endif; ?>
            <?php if ($est === 'rechazado' && $fila): ?><div class="tit-obs"><strong>Observaciones<?= $fila['revisor_nombre'] ? ' de ' . e($fila['revisor_nombre']) : '' ?>:</strong> <?= e((string) $fila['comentario']) ?></div><?php endif; ?>
            <?php if ($est === 'aprobado' && $fila && $fila['comentario']): ?><div class="tit-ok"><?= e((string) $fila['comentario']) ?></div><?php endif; ?>
            <?php if ($fila && $fila['ruta']): ?>
              <p class="nota"><a href="<?= url(\App\Modules\Titulacion\Services\Archivos::url('tramite_doc', (int) $t['id'], (int) $fila['id']) . '?ver=1') ?>" target="_blank" rel="noopener"><?= !empty($d['generado']) ? 'Ver PDF firmado' : 'Ver PDF enviado' ?></a><?= empty($d['generado']) ? ' · ' . e((string) $fila['nombre_original']) : '' ?><?= !empty($fila['subdir_en']) ? ' · firmado por la Subdirección el ' . e(fecha_corta($fila['subdir_en'])) : ($est === 'aprobado' && \App\Modules\Titulacion\Services\SubdireccionFirma::tipoDeDocumento($d) !== null ? ' · esperando la firma de la Subdirección' : '') ?></p>
            <?php endif; ?>
            <?php if ($fila && !empty($fila['pendiente_firmas'])): ?>
              <?php $fxs = \App\Modules\Titulacion\Services\FirmasExternas::pendientesDe((int) $fila['id']); $miFirma = null; foreach ($fxs as $x) { if ($x['rol'] === 'pasante' && $x['estado'] === 'pendiente') { $miFirma = $x; } } ?>
              <?php if ($miFirma): ?>
                <p class="nota"><strong>Falta tu firma.</strong> Marca en el documento el área de tu firma y dibuja tu garabato; después tu asesoría recibe el correo para firmar.</p>
                <?php if ($rolAsesoria === null): ?><p><a class="btn btn-mini btn-primario" href="<?= url('titulacion/firma/mia/' . (int) $miFirma['id']) ?>">Firmar el documento</a></p><?php endif; ?>
              <?php else: ?>
              <p class="nota">Falta la firma de: <?= e(implode(', ', array_map(static fn(array $x): string => $x['nombre'] . ' (' . \App\Modules\Titulacion\Services\FirmasExternas::etiquetaRol((string) $x['rol']) . ')', array_filter($fxs, static fn(array $x): bool => $x['estado'] === 'pendiente')))) ?>. Les llegó un correo con su enlace.</p>
              <?php endif; ?>
              <?php if ($editable && !$miFirma): ?>
                <form method="post" action="<?= url($base . '/reenviar/' . $dc) ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn btn-mini" type="submit">Reenviar el correo a quienes faltan</button></form>
              <?php endif; ?>
            <?php elseif (($d['validacion'] ?? '') === 'comision' && $protocoloEnRevision): ?>
              <p class="nota">Tu protocolo está con el comité de revisión; recibirás el resultado en tus Notificaciones y por correo.</p>
              <?php if ($editable): ?><form method="post" action="<?= url($base . '/estatus') ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn btn-mini" type="submit">Pedir informe de estatus del protocolo (firmado)</button></form><?php endif; ?>
            <?php elseif (!empty($d['generado']) && $editable && ($etapa['propia_ok'] || !empty($d['sin_confirmar'])) && !in_array($est, ['aprobado', 'en_revision'], true)): ?>
              <?php if (isset($formatos[$d['formato']]) && $formatos[$d['formato']]['impedimento']): ?>
                <p class="nota" style="color:var(--alerta)"><?= e($formatos[$d['formato']]['impedimento']) ?><?php if (!empty($d['alternativa'])): ?> Captúralos en <a href="#adicionales">«Solicitudes y formatos adicionales»</a> (<?= e(\App\Modules\Titulacion\Catalogo::formatos()[$d['formato']]['nombre'] ?? '') ?>).<?php endif; ?></p>
              <?php else: ?>
                <form method="post" action="<?= url($base . '/generar/' . $etapa['clave'] . '/' . $dc) ?>">
                  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                  <button class="btn btn-mini btn-primario" type="submit"><?= $dc === 'protocolo_firmado' ? ($est === 'rechazado' ? 'Generar la versión corregida y firmarla' : 'Generar el protocolo y firmarlo') : ($dc === 'voto_aprobatorio' ? 'Generar el voto y pedir las firmas' : ($dc === 'solicitud_coasesoria' ? 'Generar y pedir la firma de mi asesor y coasesor' : ($dc === 'carta_ri' ? 'Generar la carta de autorización y firmarla' : 'Generar y firmar'))) ?></button>
                </form>
                <?php if (!empty($d['alternativa'])): $impAlt = \App\Modules\Titulacion\Services\Formatos::impedimento((string) $d['alternativa'], $t); ?>
                  <p class="nota" style="margin-top:8px"><strong>¿Tu trabajo está en dictaminación o con embargo en una revista o editorial?</strong> Entonces corresponde la carta de excepción.
                  <?php if ($impAlt): ?>Captura primero el medio, el folio y la fecha en que termina el embargo en <a href="#adicionales">«Solicitudes y formatos adicionales»</a> (Carta de excepción).<?php endif; ?></p>
                  <?php if (!$impAlt): ?>
                    <form method="post" action="<?= url($base . '/generar/' . $etapa['clave'] . '/' . $dc) ?>">
                      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><input type="hidden" name="formato" value="<?= e((string) $d['alternativa']) ?>">
                      <button class="btn btn-mini" type="submit">Generar la carta de excepción y firmarla</button>
                    </form>
                  <?php endif; ?>
                <?php endif; ?>
              <?php endif; ?>
              <?php if ($d['condicion'] && $est !== 'no_aplica' && empty($d['oficio'])): ?>
                <form method="post" action="<?= url($base . '/noaplica/' . $etapa['clave'] . '/' . $dc) ?>" style="margin-top:4px">
                  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                  <button class="btn btn-mini" type="submit">No me aplica</button>
                </form>
              <?php endif; ?>
            <?php elseif (!empty($d['generado'])): ?>
            <?php elseif ($captura && $est !== 'aprobado' && ($sube || (($d['validacion'] ?? '') !== 'comision' && $dc !== 'protocolo_firmado'))): ?>
              <form method="post" enctype="multipart/form-data" action="<?= url($base . '/documento/' . $etapa['clave'] . '/' . $dc) ?>">
                <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                <input type="file" name="archivo" accept="application/pdf,.pdf" required aria-label="PDF de <?= e($d['nombre']) ?>">
                <button class="btn btn-mini btn-primario" type="submit"><?= $fila && $fila['ruta'] ? 'Reemplazar' : 'Subir PDF' ?></button>
              </form>
              <?php if ($editable && $d['condicion'] && $est !== 'no_aplica'): ?>
                <form method="post" action="<?= url($base . '/noaplica/' . $etapa['clave'] . '/' . $dc) ?>" style="margin-top:4px">
                  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                  <button class="btn btn-mini" type="submit">No me aplica</button>
                </form>
              <?php endif; ?>
            <?php endif; ?>
          </div>
          <div>
            <?php if (!empty($d['formato']) && isset($formatos[$d['formato']]) && !$formatos[$d['formato']]['impedimento']): ?>
              <a class="btn btn-mini" href="<?= url($base . '/formato/' . $d['formato']) ?>">Formato llenado</a>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>

    <?php if (!$bloqueada && array_filter($etapa['docs_estado'] ?? [], static fn(array $x): bool => !empty($x['def']['fisico']))): ?>
      <p class="texto-secundario" style="font-size:13px">* Este documento también se entrega en físico en el Departamento de Titulación.</p>
    <?php endif; ?>

    <?php if (!$bloqueada && !empty($etapa['presencial'])): ?>
      <h3>Entrega presencial en Apoyo a Titulación</h3>
      <ul class="tit-lista-simple"><?php foreach ($etapa['presencial'] as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>

    <?php if (!$bloqueada && $etapa['tipo'] === 'confirmacion'): ?>
      <?php if ($etapa['confirmada']): ?>
        <p class="tit-ok">Confirmaste que tu trabajo está listo para revisión.</p>
      <?php elseif ($editable): ?>
        <form method="post" action="<?= url($base . '/confirmar/' . $etapa['clave']) ?>">
          <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
          <button class="btn btn-primario" type="submit"><?= e($etapa['confirmar']) ?></button>
        </form>
      <?php endif; ?>
    <?php endif; ?>

    <?php if (!$bloqueada && !empty($etapa['egel_aun_no'])): ?>
      <div class="tit-aviso">
        <?php if ($etapa['egel_segunda']): ?>
          <p style="margin:0">Obtuviste «Aún no satisfactorio» en tu segunda y última presentación del EGEL. Acude al Departamento de Titulación para elegir otra opción de titulación.</p>
        <?php else: ?>
          <p style="margin:0 0 8px">Obtuviste «Aún no satisfactorio»: cuenta como evaluación aplazada. Puedes presentar el EGEL una segunda y última vez, después de seis meses. Al continuar, tu solicitud pasa a «Segunda vez»: genera y firma la nueva solicitud y, cuando presentes el examen, sube tu nuevo comprobante y tu nuevo reporte. Tus certificados validados se conservan.</p>
          <form method="post" action="<?= url($base . '/egel-segunda') ?>" onsubmit="return confirm('¿Presentar el EGEL por segunda y última vez?')">
            <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
            <button class="btn btn-primario" type="submit">Presentar el EGEL por segunda vez</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if (!$bloqueada && $etapa['sin_cotejo']): ?>
      <p class="tit-aviso"><?= e(\App\Modules\Titulacion\Flujo::textoSinCotejo($etapa)) ?></p>
    <?php elseif (!$bloqueada && !empty($etapa['agenda']) && empty($etapa['hito'])): include __DIR__ . '/_agenda.php'; endif; ?>

    <?php if (!$bloqueada && isset($etapa['personal'])): $hito = $etapa['hito']; ?>
      <h3><?= e($etapa['personal']['titulo']) ?></h3>
      <?php if ($hito): ?>
        <div class="tit-ok">
          <?php if (!empty($etapa['agenda'])): ?><div><strong>Examen:</strong> <?= e(\App\Modules\Titulacion\Services\Oficios::fecha((string) ($hito['datos']['fecha'] ?? ''))) ?>, <?= e((string) ($hito['datos']['hora'] ?? '')) ?> h, <?= e(\App\Modules\Titulacion\Services\ReglasExamen::en((string) ($hito['datos']['lugar'] ?? ''))) ?></div><?php endif; ?>
          <?php foreach ($etapa['personal']['campos'] ?? [] as $c): $v = (string) ($hito['datos'][$c['k']] ?? ''); if ($v === '') continue;
            if (($c['tipo'] ?? '') === 'select') { $v = $c['opciones'][$v] ?? $v; } ?>
            <div><strong><?= e($c['label']) ?>:</strong> <span style="white-space:pre-wrap"><?= e($v) ?></span></div>
          <?php endforeach; ?>
          <?php $ent = $etapa['personal']['entrega'] ?? null; $filaEnt = $ent ? ($docs[$etapa['clave'] . '|' . $ent['clave']] ?? null) : null; ?>
          <?php if ($filaEnt): ?><div><a href="<?= url(\App\Modules\Titulacion\Services\Archivos::url('tramite_doc', (int) $t['id'], (int) $filaEnt['id']) . '?ver=1') ?>" target="_blank" rel="noopener"><?= e($ent['nombre']) ?></a><?= empty($filaEnt['subdir_en']) && !empty($ent['oficio']) ? ' · esperando la firma' : '' ?></div><?php endif; ?>
          <?php if (!empty($etapa['personal']['comision_fija'])): $cf = \App\Modules\Titulacion\Services\Autoridades::class; $pr = $cf::director(); $se = $cf::subdirector(); ?>
          <div>Comisión: <?= e($pr ? \App\Core\Persona::tratamiento($pr) : 'Director') ?> (<?= e(\App\Core\Persona::f($pr ?? [], 'presidente', 'presidenta')) ?>) y <?= e($se ? \App\Core\Persona::tratamiento($se) : 'Subdirector Académico') ?> (<?= e(\App\Core\Persona::f($se ?? [], 'secretario', 'secretaria')) ?>)</div>
        <?php endif; ?>
<?php foreach ($etapa['personal']['extras'] ?? [] as $x): $fx = $docs[$etapa['clave'] . '|' . $x['clave']] ?? null; if ($fx): ?><div><a href="<?= url(\App\Modules\Titulacion\Services\Archivos::url('tramite_doc', (int) $t['id'], (int) $fx['id']) . '?ver=1') ?>" target="_blank" rel="noopener"><?= e($x['nombre']) ?></a><?= empty($fx['subdir_en']) ? ' · esperando la firma' : ' · firmado' ?></div><?php endif; endforeach; ?>
        </div>
        <?php if (!empty($ent['asignacion'])): $asig = \App\Modules\Titulacion\Services\Jurado::vigente((int) $t['id'], $etapa['clave']); ?>
          <?php if ($asig && $asig['estado'] === 'solicitada'): ?>
            <p class="texto-secundario">El Coordinador de Docencia (<?= e($asig['coord_nombre']) ?>) está revisando el sínodo que propusiste; le llegó un correo con su enlace.</p>
          <?php elseif ($asig): $sins = \App\Modules\Titulacion\Services\Jurado::sinodales((int) $asig['id']); ?>
            <h4 style="margin-top:12px">Oficios a tus sinodales</h4>
            <p class="texto-secundario">Tú das seguimiento: cada profesor debe firmar de recibido su oficio. Si tarda, mándale un recordatorio por aquí o visítalo para asegurarte de que revise su correo.</p>
            <div class="tabla-contenedor"><table class="tabla">
              <thead><tr><th>Calidad</th><th>Profesor</th><th>Oficio</th><th>Estado</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($sins as $sn): $of = $docs[$etapa['clave'] . '|oficio_sinodal_' . $sn['orden']] ?? null; ?>
                <tr>
                  <td><?= e($sn['calidad'] === 'suplente' ? 'Suplente' : 'Propietario') ?></td>
                  <td><?= e($sn['nombre']) ?><br><small><?= e($sn['email']) ?></small></td>
                  <td><?php if ($of && !empty($of['subdir_en'])): ?><a href="<?= url(\App\Modules\Titulacion\Services\Archivos::url('tramite_doc', (int) $t['id'], (int) $of['id']) . '?ver=1') ?>" target="_blank" rel="noopener">Ver / descargar</a><?php else: ?><span class="texto-secundario">Esperando firma de la Subdirección</span><?php endif; ?></td>
                  <td><?php if ($sn['estado'] === 'acuse'): ?><span class="tit-chip ok">Firmó de recibido el <?= e(fecha_corta($sn['acuse_en'])) ?></span><?php elseif ($sn['estado'] === 'pendiente'): ?><span class="tit-chip rev">Sin firmar</span><?php else: ?><span class="tit-chip pend">Oficio por firmar</span><?php endif; ?></td>
                  <td><?php if ($sn['estado'] === 'pendiente' && $editable): ?><form method="post" action="<?= url($base . '/sinodal/' . (int) $sn['id'] . '/recordar') ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn btn-mini" type="submit">Enviar recordatorio</button></form><?php endif; ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table></div>
            <p class="nota">La memoria USB con tu trabajo en un estuche se acuerda directamente con cada profesor.</p>
          <?php endif; ?>
        <?php endif; ?>
      <?php else: ?>
        <p class="texto-secundario"><?= e($etapa['personal']['descripcion'] ?? 'Esta parte la realiza el Departamento de Evaluación Profesional; te avisaremos aquí cuando esté lista.') ?></p>
      <?php endif; ?>
    <?php endif; ?>

    <?php if (!empty($etapa['blanco'])): ?>
      <h3>Formatos en blanco</h3>
      <ul class="tit-lista-simple">
        <?php foreach ($etapa['blanco'] as $b): if (!isset($blanco[$b])) continue; ?>
          <li><a href="<?= url('titulacion/licenciatura/blanco/' . $b) ?>"><?= e($blanco[$b][0]) ?></a></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <?php if ($idxSel < $nEtapas - 1): ?><div class="tit-etapas-lista"><?php foreach (array_slice($etapasLista, $idxSel + 1, null, true) as $i => $x) { $resumenEtapa($x, $i); } ?></div><?php endif; ?>

  <?php if ($adicionales): ?>
  <section class="tarjeta" id="adicionales">
    <h2 style="font-size:16px">Solicitudes y formatos adicionales</h2>
    <p class="texto-secundario" style="font-size:13px">Si necesitas alguno de estos trámites, captura lo que se pide y descarga el formato oficial ya llenado con tus datos (lleva el ID de tu proceso).</p>
    <?php foreach ($adicionales as $fa => $camposA): $defA = \App\Modules\Titulacion\Catalogo::formatos()[$fa] ?? null; if (!$defA) continue;
      $imp = \App\Modules\Titulacion\Services\Formatos::impedimento($fa, $t); $valA = $t['datos']['adicional'][$fa] ?? ($fa === 'art5' ? ($t['datos']['art5'] ?? []) : []); ?>
      <details style="border-bottom:1px solid var(--gris-100);padding:6px 0">
        <summary><strong><?= e($defA['nombre']) ?></strong> <span class="texto-secundario" style="font-size:12px">· firma <?= e($defA['firma']) ?></span></summary>
        <?php if ($camposA && $puedeEditar): ?>
          <form class="formulario" method="post" action="<?= url($base . '/adicional/' . $fa) ?>" style="margin-top:8px">
            <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
            <div class="tit-campos">
              <?php $prefijoId = 'a-' . $fa; foreach ($camposA as $campo): $valor = (string) \App\Modules\Titulacion\Services\Formatos::valorAdicional($t, $fa, $campo); $nombre = 'a[' . $campo['k'] . ']'; include __DIR__ . '/_campo.php'; endforeach; $prefijoId = null; ?>
            </div>
            <div class="acciones-formulario"><button class="btn btn-mini" type="submit">Guardar datos</button></div>
          </form>
        <?php endif; ?>
        <p style="margin:6px 0"><?php if ($imp): ?><span class="texto-secundario" style="font-size:13px"><?= e($imp) ?></span><?php else: ?><a class="btn btn-mini btn-primario" href="<?= url($base . '/formato/' . $fa) ?>">Descargar formato llenado (PDF)</a><?php endif; ?></p>
      </details>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <?php if ($dejar !== null): ?>
  <details class="tit-dejar">
    <summary>¿Elegiste otra modalidad o quieres dejar este trámite?</summary>
    <?php if ($dejar === 'borrar'): ?>
      <p>Nadie más ha intervenido en tu trámite, así que puedes borrarlo definitivamente y elegir otra opción. Antes de borrar te diremos exactamente qué se pierde.</p>
      <a class="btn btn-mini" href="<?= url($base . '/dejar') ?>">Borrar este trámite</a>
    <?php else: ?>
      <p>Otras personas ya intervinieron en tu trámite, así que no se puede borrar. Puedes dejarlo en pausa: se conserva todo y podrás retomarlo donde se quedó. Antes te diremos por qué y qué se conserva.</p>
      <a class="btn btn-mini" href="<?= url($base . '/dejar') ?>">Dejar en pausa (abandonar)</a>
    <?php endif; ?>
  </details>
  <?php endif; ?>
</div>

<aside style="display:flex;flex-direction:column;gap:18px">
  <section class="tarjeta">
    <?php /* El recorrido completo queda a un clic: mostrar de entrada todos los pasos intimida a quien empieza. */ ?>
    <details class="tit-recorrido">
      <summary><span>Ver las etapas del trámite</span></summary>
      <p style="margin:10px 0"><a class="btn btn-mini" href="<?= url('titulacion/ruta/' . (int) $t['id']) ?>">Abrir en página completa</a></p>
      <?php $compacta = true; include __DIR__ . '/_ruta.php'; ?>
    </details>
  </section>

  <section class="tarjeta">
    <h2 style="font-size:16px">Historial</h2>
    <?php if (!$eventos): ?><p class="texto-secundario">Sin movimientos.</p><?php endif; ?>
    <?php foreach (array_slice($eventos, 0, 12) as $ev): ?>
      <div class="tit-evento"><?= e($ev['detalle']) ?><time><?= e($ev['autor']) ?> · <?= e(fecha_corta($ev['creado_en'])) ?></time></div>
    <?php endforeach; ?>
  </section>

  <section class="tarjeta">
    <h2 style="font-size:16px">¿Dudas?</h2>
    <p class="texto-secundario" style="font-size:13px">Apoyo a Titulación · 9:00 a 15:00 y 16:00 a 17:30 h<br><a href="mailto:titulacion_fi@uaemex.mx">titulacion_fi@uaemex.mx</a></p>
  </section>
</aside>
</div>
<script src="<?= url('assets/js/titulacion-profesores.js') ?>" data-url="<?= url('titulacion/profesores') ?>" defer></script>
