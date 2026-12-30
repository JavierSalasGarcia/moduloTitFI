<?php
use App\Core\Auth;
use App\Modules\Titulacion\Catalogo;
include __DIR__ . '/_estilos.php';

$base = 'titulacion/gestion/' . (int) $t['id'];
$ver = 'titulacion/licenciatura/tramite/' . (int) $t['id'];
$p = $t['datos']['datos'] ?? [];
$chips = [
  'firmas' => ['rev', 'Esperando firmas'],
    'pendiente' => ['pend', 'Pendiente'], 'en_revision' => ['rev', 'Por validar'], 'aprobado' => ['ok', 'Validado'],
    'rechazado' => ['mal', 'Devuelto'], 'no_aplica' => ['na', 'No le aplica'],
];
?>
<?php \App\Core\Portada::desde(__DIR__ . '/_portada_gestion.php', get_defined_vars()); ?>
<div class="tit-cabecera">
  <div>
    <p class="texto-secundario" style="margin:0"><a href="<?= url('titulacion/gestion') ?>">← Bandeja</a></p>
    <h2><?= e($t['folio']) ?> · <?= e($t['alumno_nombre']) ?></h2>
    <p class="texto-secundario"><?= e($modalidad['nombre'] ?? $t['modalidad']) ?><?= $t['variante'] ? ' (' . e($t['variante']) . ')' : '' ?><?php if ($t['titulo']): ?> · «<?= e($t['titulo']) ?>»<?php endif; ?></p>
  </div>
  <div style="text-align:right">
    <span class="estado estado-<?= e($t['estado']) ?>"><?= e(Catalogo::estadosTramite()[$t['estado']] ?? $t['estado']) ?></span>
    <?php if ($t['resultado']): ?><div class="texto-secundario">Resultado: <strong><?= e(\App\Modules\Titulacion\Catalogo::nombreResultado((string) $t['resultado'])) ?></strong></div><?php endif; ?>
    <div class="texto-secundario">Responsable: <?= e((string) ($t['responsable_nombre'] ?? 'sin asignar')) ?></div>
    <div style="margin-top:4px"><a class="btn btn-mini" href="<?= url('titulacion/ruta/' . (int) $t['id']) ?>">Ruta del trámite</a> <?php if (\App\Modules\Titulacion\Services\ExpedienteFinal::elegible($t)): ?><a class="btn btn-mini btn-primario" href="<?= url('titulacion/expedientes/' . (int) $t['id']) ?>">Verificación final</a> <?php endif; ?><a class="btn btn-mini btn-primario" href="<?= url(\App\Modules\Titulacion\Services\Archivos::url('expediente', (int) $t['id'])) ?>">Descargar todo el expediente (ZIP)</a></div>
    <form method="post" action="<?= url($base . '/tomar') ?>" style="margin-top:4px"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn btn-mini" type="submit">Asignarme</button></form>
  </div>
</div>

<?php if ($t['estado'] === 'abandonado'): ?>
<p class="tit-banner"><strong>Trámite en pausa</strong>El pasante lo dejó<?= !empty($t['abandonado_en']) ? ' el ' . e(fecha_corta((string) $t['abandonado_en'])) : '' ?>. No es un pendiente: se puede consultar, pero no modificar, y sus firmas pendientes están suspendidas. Si lo retoma, vuelve a tu bandeja donde se quedó.</p>
<?php endif; ?>

<?php $etapasCoasesoria = $flujo['etapas']; $esDuenoCoasesoria = false; $enlaceCoasesoria = '#etapa-desarrollo';
include __DIR__ . '/_aviso_coasesoria.php'; ?>

<div class="tit-dos">
<div style="display:flex;flex-direction:column;gap:18px">

<?php foreach ($flujo['etapas'] as $i => $e): ?>
  <section class="tarjeta" id="etapa-<?= e($e['clave']) ?>">
    <div class="tarjeta-cabecera">
      <h2><?= $i + 1 ?>. <?= e($e['titulo']) ?></h2>
      <span class="tit-chip <?= $e['situacion'] === 'completa' ? 'ok' : ($e['situacion'] === 'actual' ? 'rev' : 'na') ?>"><?= ['completa' => 'Completa', 'actual' => 'En turno', 'bloqueada' => 'Pendiente de etapas previas'][$e['situacion']] ?></span>
    </div>

    <?php if ($e['situacion'] === 'actual' && !empty($e['paso'])): ?>
      <p class="texto-secundario"><strong><?= $e['paso']['turno'] === 'personal' ? 'Te toca:' : 'Espera al pasante:' ?></strong> <?= e($e['paso']['texto']) ?></p>
    <?php endif; ?>

    <?php if (!empty($e['campos']) && $e['situacion'] !== 'bloqueada'): $de = $t['datos'][$e['clave']] ?? []; ?>
      <details <?= $e['situacion'] === 'actual' ? 'open' : '' ?>><summary>Datos capturados</summary>
        <dl style="display:grid;grid-template-columns:200px 1fr;gap:6px 14px;margin:8px 0">
          <?php foreach ($e['campos'] as $c): $v = $de[$c['k']] ?? ''; ?>
            <dt><strong><?= e($c['label']) ?></strong></dt>
            <dd style="margin:0;white-space:pre-wrap"><?php
              if ($c['tipo'] === 'cronograma') { foreach ((array) $v as $fila) { echo e($fila['a'] . ' → bimestres ' . implode(', ', $fila['b'])) . '<br>'; } if (!$v) echo '—'; }
              elseif ($c['tipo'] === 'select') { echo e($c['opciones'][$v] ?? '—'); }
              else { echo e((string) $v ?: '—'); } ?></dd>
          <?php endforeach; ?>
        </dl>
      </details>
    <?php endif; ?>

    <?php // En una etapa aún no alcanzada se muestra lo que el pasante ya envió por adelantado.
    $verDocs = $e['situacion'] !== 'bloqueada' ? $e['docs_estado'] : array_filter($e['docs_estado'], static fn(array $x): bool => $x['fila'] !== null && $x['estado'] !== 'borrador');
    if ($verDocs): foreach ($verDocs as $dc => $info): $d = $info['def']; $fila = $info['fila']; $est = $info['estado']; if ($est === 'borrador') { $est = 'pendiente'; $fila = null; } [$cl, $et] = $chips[$est] ?? ['pend', $est]; ?>
      <div class="tit-doc" id="doc-<?= $fila ? (int) $fila['id'] : e($dc) ?>">
        <div>
          <h4><?= e($d['nombre']) ?><?= !empty($d['fisico']) ? ' *' : '' ?> <span class="tit-chip <?= $cl ?>"><?= e($et) ?></span><?php if (!empty($d['cotejo']) && $est !== 'no_aplica'): ?> <span class="tit-chip <?= !empty($fila['cotejo_en']) ? 'ok' : 'pend' ?>"><?= !empty($fila['cotejo_en']) ? 'Original cotejado' : 'Original sin cotejar' ?></span><?php endif; ?></h4>
          <?php if ($d['nota']): ?><p class="nota"><?= e($d['nota']) ?></p><?php endif; ?>
          <?php if ($fila && $fila['ruta']): ?>
            <p class="nota"><a href="<?= url(\App\Modules\Titulacion\Services\Archivos::url('tramite_doc', (int) $t['id'], (int) $fila['id']) . '?ver=1') ?>" target="_blank" rel="noopener">Abrir PDF</a> · <?= e((string) $fila['nombre_original']) ?> · <?= e(fecha_corta($fila['creado_en'])) ?></p>
          <?php endif; ?>
          <?php if ($fila && $fila['comentario']): ?><div class="<?= $est === 'rechazado' ? 'tit-obs' : 'tit-ok' ?>"><?= e((string) $fila['comentario']) ?><?= $fila['revisor_nombre'] ? ' — ' . e($fila['revisor_nombre']) : '' ?></div><?php endif; ?>
          <?php if (!empty($d['cotejo']) && $fila && in_array($est, ['en_revision', 'aprobado'], true)): ?>
            <?php if ($fila['cotejo_en']): ?>
              <div class="tit-ok">Cotejado con el original por <?= e((string) $fila['cotejo_nombre']) ?> · <?= e(fecha_corta($fila['cotejo_en'])) ?></div>
              <?php if ($t['estado'] === 'abierto'): ?><form method="post" action="<?= url($base . '/cotejo/' . (int) $fila['id']) ?>" style="margin-top:4px" onsubmit="return confirm('¿Retirar el cotejo?')"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><input type="hidden" name="accion" value="quitar"><button class="btn btn-mini" type="submit">Retirar cotejo</button></form><?php endif; ?>
            <?php elseif ($t['estado'] === 'abierto'): ?>
              <form method="post" action="<?= url($base . '/cotejo/' . (int) $fila['id']) ?>" style="margin-top:8px">
                <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                <button class="btn btn-mini btn-primario" type="submit">Cotejado con el original</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
          <?php $porComision = ($d['validacion'] ?? '') === 'comision' && \App\Modules\Titulacion\RevisionRepository::comisionConfigurada((string) ($t['datos']['datos']['carrera'] ?? '')); ?>
          <?php if ($porComision): ?>
            <p class="nota">La valida la comisión de revisión de protocolos. <a href="<?= url('titulacion/protocolos') ?>">Ver revisión</a></p>
          <?php endif; ?>
          <?php if (!$porComision && $fila && in_array($est, ['en_revision', 'aprobado', 'no_aplica', 'rechazado'], true) && $t['estado'] === 'abierto'): ?>
            <form class="formulario" method="post" action="<?= url($base . '/documento/' . (int) $fila['id']) ?>" style="margin-top:8px">
              <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
              <input type="text" name="comentario" maxlength="900" placeholder="Observaciones (obligatorias si lo devuelves)" style="min-width:260px">
              <button class="btn btn-mini btn-primario" name="decision" value="aprobado" type="submit">Formato correcto y legible</button>
              <button class="btn btn-mini btn-peligro" name="decision" value="rechazado" type="submit">Devolver</button>
            </form>
          <?php endif; ?>
        </div>
        <div></div>
      </div>
    <?php endforeach; endif; ?>

    <?php if (isset($e['personal']) && $e['situacion'] !== 'bloqueada'): $hito = $e['hito']; $ent = $e['personal']['entrega'] ?? null;
          $filaEnt = $ent ? ($docs[$e['clave'] . '|' . $ent['clave']] ?? null) : null; ?>
      <h3><?= e($e['personal']['titulo']) ?></h3>
      <?php if ($e['personal']['descripcion'] ?? ''): ?><p class="texto-secundario"><?= e($e['personal']['descripcion']) ?></p><?php endif; ?>
      <?php if ($hito): ?>
        <div class="tit-ok">
          <?php foreach ($e['personal']['campos'] ?? [] as $c): $v = (string) ($hito['datos'][$c['k']] ?? ''); if ($v === '') continue; if (($c['tipo'] ?? '') === 'select') { $v = $c['opciones'][$v] ?? $v; } ?>
            <div><strong><?= e($c['label']) ?>:</strong> <span style="white-space:pre-wrap"><?= e($v) ?></span></div>
          <?php endforeach; ?>
          <?php if (!empty($e['agenda'])): ?><div><strong>Examen solicitado por el pasante:</strong> <?= e(\App\Modules\Titulacion\Services\Oficios::fecha((string) ($hito['datos']['fecha'] ?? ''))) ?>, <?= e((string) ($hito['datos']['hora'] ?? '')) ?> h, <?= e((string) ($hito['datos']['lugar'] ?? '')) ?></div><?php endif; ?>
          <?php if ($filaEnt): ?><div><a href="<?= url(\App\Modules\Titulacion\Services\Archivos::url('tramite_doc', (int) $t['id'], (int) $filaEnt['id']) . '?ver=1') ?>" target="_blank" rel="noopener"><?= e($ent['nombre']) ?></a><?= empty($filaEnt['subdir_en']) && empty($ent['asignacion']) ? ' · esperando firmas' : '' ?></div><?php endif; ?>
          <?php if (!empty($e['personal']['comision_fija'])): $cf = \App\Modules\Titulacion\Services\Autoridades::class; $pr = $cf::director(); $se = $cf::subdirector(); ?>
          <div>Comisión: <?= e($pr ? \App\Core\Persona::tratamiento($pr) : 'Director') ?> (<?= e(\App\Core\Persona::f($pr ?? [], 'presidente', 'presidenta')) ?>) y <?= e($se ? \App\Core\Persona::tratamiento($se) : 'Subdirector Académico') ?> (<?= e(\App\Core\Persona::f($se ?? [], 'secretario', 'secretaria')) ?>)</div>
        <?php endif; ?>
<?php foreach ($e['personal']['extras'] ?? [] as $x): $fx = $docs[$e['clave'] . '|' . $x['clave']] ?? null; if ($fx): ?><div><a href="<?= url(\App\Modules\Titulacion\Services\Archivos::url('tramite_doc', (int) $t['id'], (int) $fx['id']) . '?ver=1') ?>" target="_blank" rel="noopener"><?= e($x['nombre']) ?></a><?= empty($fx['subdir_en']) ? ' · esperando la firma' : ' · firmado' ?></div><?php endif; endforeach; ?>
          <?php if (!empty($ent['asignacion'])): $asig = \App\Modules\Titulacion\Services\Jurado::vigente((int) $t['id'], $e['clave']); ?>
            <?php if ($asig && $asig['estado'] === 'solicitada'): ?>
              <div class="tit-aviso">Esperando al Coordinador de Docencia: <?= e($asig['coord_nombre']) ?> (<?= e($asig['coord_email']) ?>).
                <form method="post" action="<?= url($base . '/jurado/' . (int) $asig['id'] . '/reenviar') ?>" style="display:inline"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn btn-mini" type="submit">Reenviar correo</button></form></div>
            <?php elseif ($asig): foreach (\App\Modules\Titulacion\Services\Jurado::sinodales((int) $asig['id']) as $sn): ?>
              <div><?= e($sn['calidad'] === 'suplente' ? 'Suplente' : 'Propietario') ?>: <?= e($sn['nombre']) ?> · <?= e(['esperando_firma' => 'oficio por firmar', 'pendiente' => 'sin acuse', 'acuse' => 'acuse firmado'][$sn['estado']] ?? $sn['estado']) ?></div>
            <?php endforeach; endif; ?>
          <?php endif; ?>
          <?php if (!empty($ent['asignacion']) && $asig && $asig['estado'] !== 'solicitada'):
              $personasPerfil = array_map(static fn(array $sn): array => ['nombre' => (string) $sn['nombre'], 'email' => (string) $sn['email'], 'papel' => $sn['calidad'] === 'suplente' ? 'Suplente' : 'Propietario'], \App\Modules\Titulacion\Services\Jurado::sinodales((int) $asig['id']));
              $idPerfil = 'datos-perfil-' . $e['clave']; $volverPerfil = 'titulacion/gestion/' . (int) $t['id'] . '#' . $idPerfil;
              include APP_RAIZ . '/Views/recordatorios_perfil.php';
          endif; ?>
          <div class="texto-secundario">Registrado por <?= e($hito['completado_nombre']) ?> · <?= e(fecha_corta($hito['completado_en'])) ?></div>
        </div>
        <form method="post" action="<?= url($base . '/reabrir/' . $e['clave']) ?>" onsubmit="return confirm('<?= !empty($e['agenda']) ? '¿Reabrir esta etapa? Se libera el espacio apartado y el pasante podrá elegir otra fecha.' : '¿Reabrir esta etapa?' ?>')" style="margin-top:8px"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn btn-mini" type="submit">Reabrir etapa</button></form>
      <?php elseif ($e['situacion'] === 'actual' && $t['estado'] === 'abierto'): ?>
        <?php if ($e['sin_cotejo']): ?>
          <p class="tit-aviso"><?= e(\App\Modules\Titulacion\Flujo::textoSinCotejo($e)) ?></p>
        <?php elseif (!empty($e['agenda'])): ?>
          <p class="tit-aviso">El pasante elige la fecha y hora del examen y propone su sínodo; al enviarlo, la solicitud llega al Coordinador de Docencia.</p>
        <?php elseif (!$e['propia_ok'] || !$e['docs_ok']): ?>
          <p class="tit-aviso">Podrás completar esto cuando el pasante termine su captura y todos sus documentos estén validados.</p>
        <?php else: ?>
          <form class="formulario" method="post" action="<?= url($base . '/hito/' . $e['clave']) ?>">
            <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
            <div class="tit-campos">
              <?php foreach ($e['personal']['campos'] ?? [] as $campo): $valor = ''; $nombre = 'h[' . $campo['k'] . ']'; include __DIR__ . '/_campo.php'; endforeach; ?>
            </div>
            <?php if ($ent): ?>
              <p class="texto-secundario"><?= !empty($ent['asignacion']) ? 'Al registrar, se envía por correo al Coordinador de Docencia de la licenciatura la solicitud para asignar a los sinodales y firmar.' : 'Al registrar, la plataforma genera «' . e($ent['nombre']) . '» con estos datos y lo envía a la firma que corresponde.' ?></p>
            <?php endif; ?>
            <div class="acciones-formulario"><button class="btn btn-primario" type="submit">Registrar y completar etapa</button></div>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
</div>

<aside style="display:flex;flex-direction:column;gap:18px">
  <?php if ($t['tipo'] === 'con_trabajo'): $pr = $t['datos']['protocolo'] ?? []; $ad = $t['datos']['adicional'] ?? [];
        $sugerido = ['asesor' => (string) ($ad['cambio_asesor']['propuesto'] ?? ''), 'coasesor' => (string) ($ad['coasesoria']['coasesor'] ?? '')]; ?>
  <section class="tarjeta">
    <h2 style="font-size:16px">Asesor y coasesor</h2>
    <p class="texto-secundario" style="margin:0 0 8px">De aquí salen las constancias de director y codirector. Si el Comité o los Consejos autorizaron un cambio, regístralo; la solicitud del pasante por sí sola no cambia nada.</p>
    <?php foreach (['asesor' => 'Asesor (director)', 'coasesor' => 'Coasesor (codirector)'] as $rol => $rotulo): ?>
      <details style="margin-bottom:6px">
        <summary><strong><?= e($rotulo) ?>:</strong> <?= e(\App\Core\Persona::conGrado((string) ($pr[$rol . '_grado'] ?? ''), (string) ($pr[$rol] ?? '')) ?: '—') ?></summary>
        <?php if ($sugerido[$rol] !== ''): ?><p class="texto-secundario">El pasante propuso: «<?= e($sugerido[$rol]) ?>».</p><?php endif; ?>
        <form method="post" action="<?= url('titulacion/gestion/' . (int) $t['id'] . '/profesor/' . $rol) ?>" style="display:flex;flex-direction:column;gap:6px"
              onsubmit="return confirm('¿Registrar este cambio? Si ya hay constancias de este profesor, se rehacen y vuelven a firma.')">
          <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
          <label>Nombre <input name="nombre" maxlength="160" value="<?= e((string) ($pr[$rol] ?? '')) ?>" <?= $rol === 'asesor' ? 'required' : '' ?> data-prof="g-<?= e($rol) ?>" autocomplete="off" placeholder="Escribe el nombre o correo…"></label>
          <label>Grado <input name="grado" maxlength="30" value="<?= e((string) ($pr[$rol . '_grado'] ?? '')) ?>" placeholder="Dr., Mtra., Ing." data-prof-grado="g-<?= e($rol) ?>"></label>
          <label>Correo <input type="email" name="correo" maxlength="120" value="<?= e((string) ($pr[$rol . '_correo'] ?? '')) ?>" data-prof-correo="g-<?= e($rol) ?>" autocomplete="off"></label>
          <label>Género <select name="genero" data-prof-genero="g-<?= e($rol) ?>"><option value="">—</option><?php foreach (['masculino' => 'Masculino', 'femenino' => 'Femenino'] as $k => $n): ?><option value="<?= e($k) ?>" <?= ($pr[$rol . '_genero'] ?? '') === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
          <?php if ($rol === 'coasesor'): ?><span class="texto-secundario">Deja el nombre vacío para dar de baja al coasesor.</span><?php endif; ?>
          <button class="btn btn-primario" type="submit">Registrar</button>
        </form>
      </details>
    <?php endforeach; ?>
    <script src="<?= url('assets/js/titulacion-profesores.js?v=2') ?>" data-url="<?= url('titulacion/profesores') ?>" defer></script>
    <?php foreach ($t['datos']['cambios_profesor'] ?? [] as $c): ?><div class="texto-secundario"><?= e((string) $c['fecha']) ?> · <?= e((string) $c['rol']) ?>: <?= e((string) ($c['antes'] ?: '—')) ?> → <?= e((string) ($c['despues'] ?: '—')) ?></div><?php endforeach; ?>
  </section>
  <?php endif; ?>
  <section class="tarjeta">
    <h2 style="font-size:16px">Pasante</h2>
    <p style="margin:0"><strong><?= e((string) ($p['nombre'] ?? $t['alumno_nombre'])) ?></strong><br>
      Cuenta: <?= e((string) ($p['cuenta'] ?? '—')) ?><br>
      <?= e($carreras[$p['carrera'] ?? '']['nombre'] ?? '—') ?> · <?= e($sistemas[$p['sistema'] ?? ''] ?? '—') ?><br>
      Ingreso <?= e((string) ($p['anio_ingreso'] ?? '—')) ?> · Egreso <?= e((string) ($p['anio_egreso'] ?? '—')) ?><br>
      <?= e((string) ($p['telefono'] ?? '')) ?><br><?= e((string) ($p['correo_inst'] ?? $t['alumno_email'])) ?><br><?= e((string) ($p['correo_pers'] ?? '')) ?></p>
    <?php // Registro de la Biblioteca (donaciones para licenciatura), para cotejarlo con el comprobante que sube el pasante.
    $programaLibros = 0; $donante = (int) $t['alumno_id']; $nivelLibros = 'licenciatura'; $consejoLibros = false; $esDuenoLibros = false;
    include dirname(__DIR__, 2) . '/Libros/views/_aviso_tramite.php'; ?>
  </section>

  <section class="tarjeta">
    <h2 style="font-size:16px">Mensaje o nota</h2>
    <form class="formulario" method="post" action="<?= url($base . '/mensaje') ?>">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <textarea name="mensaje" rows="3" maxlength="480" required></textarea>
      <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="visible" value="1" checked> Visible para el pasante</label>
      <div class="acciones-formulario"><button class="btn btn-mini btn-primario" type="submit">Guardar</button></div>
    </form>
  </section>

  <section class="tarjeta">
    <h2 style="font-size:16px">Bitácora</h2>
    <?php foreach ($eventos as $ev): ?>
      <div class="tit-evento"><?= e($ev['detalle']) ?><?= $ev['visible_alumno'] ? '' : ' <em>(interno)</em>' ?><time><?= e($ev['autor']) ?> · <?= e(fecha_corta($ev['creado_en'])) ?></time></div>
    <?php endforeach; ?>
  </section>
</aside>
</div>
