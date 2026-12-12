<?php
/**
 * Aviso visible en el expediente de licenciatura cuando el protocolo registra un coasesor: hay que someter a los H.H.
 * Consejos Académico y de Gobierno la solicitud de aval de coasesoría (justificación, datos del sustentante y del asesor,
 * modalidad del trabajo escrito) después de aprobado el protocolo y antes de solicitar la fecha del examen previo. En cuanto la
 * firman asesor y coasesor, la plataforma la envía a la Subdirección Académica (Services\Coasesoria) y aquí se refleja cuándo
 * se ingresa como caso, el acuerdo de los Consejos y el dictamen.
 * Espera $t (trámite), $etapasCoasesoria (etapas evaluadas por Flujo), $esDuenoCoasesoria y $enlaceCoasesoria (url o null).
 */
if (!\App\Modules\Titulacion\Flujo::tieneCoasesor($t)) {
    return;
}
$porClave = array_column($etapasCoasesoria, null, 'clave');
$infoCo = $porClave['desarrollo']['docs_estado']['solicitud_coasesoria'] ?? null;
if ($infoCo === null) {
    return; // Ya se fijó la fecha del examen previo o la modalidad no lleva trabajo escrito.
}
$coasesorNombre = trim((string) ($t['datos']['protocolo']['coasesor'] ?? ''));
$protocoloAprobado = ($porClave['protocolo']['situacion'] ?? '') === 'completa';
$estadoCo = (string) $infoCo['estado'];
$tu = $esDuenoCoasesoria ?? true;
$co = \App\Modules\Titulacion\Services\Coasesoria::estado((int) $t['id']);
// Solo cuenta lo que pasó en los Consejos con la versión vigente de la solicitud (si se generó otra, esa es la que corre).
$coDoc = $co && !empty($infoCo['fila']) && $co['documento_id'] === (int) $infoCo['fila']['id'] ? $co : null;
$fCons = static fn(?string $f): string => $f ? \App\Modules\Titulacion\Services\Hoja::fecha($f) : '';
?>
<?php if ($coDoc && $coDoc['estado'] === 'aprobada'): ?>
<div class="tit-ok" role="note" style="margin-bottom:14px"><strong>Coasesoría avalada por los H.H. Consejos.</strong> <?= e($coasesorNombre) ?> participa como coasesor (caso <?= e((string) $coDoc['clave']) ?>, <?= e((string) $coDoc['reunion']) ?>).
  <?php if ($coDoc['dictamen_doc']): ?><a href="<?= url(\App\Modules\Titulacion\Services\Archivos::url('tramite_doc', (int) $t['id'], (int) $coDoc['dictamen_doc']) . '?ver=1') ?>" target="_blank" rel="noopener">Ver el dictamen<?= $coDoc['dictamen_numero'] ? ' ' . e((string) $coDoc['dictamen_numero']) : '' ?></a><?php else: ?>El dictamen se agregará al expediente en cuanto se emita.<?php endif; ?></div>
<?php return; endif; ?>
<?php if ($infoCo['ok']): ?>
<div class="tit-ok" role="note" style="margin-bottom:14px"><strong>Coasesoría:</strong> la solicitud de aval para que <?= e($coasesorNombre) ?> participe como coasesor ya cuenta con el aval de los H.H. Consejos Académico y de Gobierno.</div>
<?php else: ?>
<div role="alert" style="background:#FEF2F2;border:2px solid #B91C1C;border-radius:6px;padding:12px 14px;margin:0 0 14px;color:#7F1D1D">
  <strong style="font-size:15px">⚠ Coasesor registrado: se requiere el aval de los H.H. Consejos Académico y de Gobierno</strong>
  <p style="margin:6px 0 0">
    <?= $tu ? 'Tu protocolo registra' : 'El protocolo registra' ?> a <strong><?= e($coasesorNombre) ?></strong> como coasesor. Para que participe, debe ingresarse a los H.H. Consejos el oficio de solicitud de aval de coasesoría, con la justificación, los datos del sustentante y del asesor, y la modalidad del trabajo escrito.
    <strong>Solo puede ingresarse después de aprobado el protocolo y antes de solicitar la fecha del examen previo</strong>; sin ella no se puede solicitar esa fecha.
  </p>
  <p style="margin:6px 0 0">
    <?php if (!$protocoloAprobado): ?>
      Estado: el protocolo aún no está aprobado; la solicitud se habilita en la etapa «Desarrollo del trabajo escrito».
    <?php elseif ($estadoCo === 'firmas'): ?>
      Estado: en firma del asesor y del coasesor (les llegó un correo con su enlace).
    <?php elseif ($coDoc && $coDoc['estado'] === 'cartera'): ?>
      Estado: firmada y enviada a la Subdirección Académica (folio <?= e((string) $coDoc['folio']) ?>), que la ingresará como caso en la próxima reunión de los Consejos.
    <?php elseif ($coDoc && $coDoc['estado'] === 'caso'): ?>
      Estado: ingresada como <strong>caso <?= e((string) $coDoc['clave']) ?></strong> de la reunión <?= e((string) $coDoc['reunion']) ?><?= $coDoc['academico_fecha'] ? '; el H. Consejo Académico sesiona el ' . e($fCons($coDoc['academico_fecha'])) : '' ?><?= $coDoc['gobierno_fecha'] ? ' y el de Gobierno el ' . e($fCons($coDoc['gobierno_fecha'])) : '' ?>.<?= $coDoc['aval'] ? ' El H. Consejo Académico ' . ($coDoc['aval'] === 'avala' ? 'ya la avaló' : 'no la avaló') . '; falta el acuerdo del H. Consejo de Gobierno.' : '' ?>
    <?php elseif ($coDoc && $coDoc['estado'] === 'no_aprobada'): ?>
      Estado: los H.H. Consejos <strong>no la aprobaron</strong> (caso <?= e((string) $coDoc['clave']) ?>)<?= $coDoc['motivo'] !== '' ? ': «' . e($coDoc['motivo']) . '»' : '' ?>. <?= $tu ? 'Atiende el acuerdo con tu asesor y genera de nuevo la solicitud' : 'El alumno debe atender el acuerdo y generar de nuevo la solicitud' ?>.
      <?php if ($coDoc['dictamen_doc']): ?><a href="<?= url(\App\Modules\Titulacion\Services\Archivos::url('tramite_doc', (int) $t['id'], (int) $coDoc['dictamen_doc']) . '?ver=1') ?>" target="_blank" rel="noopener">Ver el dictamen</a><?php endif; ?>
    <?php elseif ($coDoc && $coDoc['estado'] === 'devuelta'): ?>
      Estado: la Subdirección Académica la devolvió sin ingresarla<?= $coDoc['motivo'] !== '' ? ': «' . e($coDoc['motivo']) . '»' : '' ?>. <?= $tu ? 'Corrígela y genera de nuevo la solicitud' : 'El alumno debe corregirla y generar de nuevo la solicitud' ?>.
    <?php elseif ($estadoCo === 'en_revision'): ?>
      Estado: firmada; se está enviando a la Subdirección Académica.
    <?php elseif ($estadoCo === 'rechazado'): ?>
      Estado: devuelta con observaciones; <?= $tu ? 'corrígela y vuelve a generarla' : 'el alumno debe corregirla y volver a generarla' ?>.
    <?php else: ?>
      Estado: pendiente. <?= $tu ? 'Captura la justificación en «Solicitudes y formatos adicionales» y genera la solicitud' : 'El alumno captura la justificación y genera la solicitud' ?> en la etapa «Desarrollo del trabajo escrito».
    <?php endif; ?>
    <?php if ($protocoloAprobado && !empty($enlaceCoasesoria)): ?> <a href="<?= e($enlaceCoasesoria) ?>">Ir a la solicitud</a><?php endif; ?>
  </p>
</div>
<?php endif; ?>
