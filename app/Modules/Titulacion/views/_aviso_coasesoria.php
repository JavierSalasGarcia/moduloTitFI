<?php
/**
 * Aviso visible en el expediente de licenciatura cuando el protocolo registra un coasesor: hay que someter a los H.H.
 * Consejos Académico y de Gobierno la solicitud de aval de coasesoría (justificación, datos del sustentante y del asesor,
 * modalidad del trabajo escrito) después de aprobado el protocolo y antes de solicitar la fecha del examen previo.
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
?>
<?php if ($infoCo['ok']): ?>
<div class="tit-ok" role="note" style="margin-bottom:14px"><strong>Coasesoría:</strong> la solicitud de aval para que <?= e($coasesorNombre) ?> participe como coasesor ya fue validada por Titulación para los H.H. Consejos Académico y de Gobierno.</div>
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
    <?php elseif ($estadoCo === 'en_revision'): ?>
      Estado: firmada; Titulación la valida para ingresarla a los Consejos.
    <?php elseif ($estadoCo === 'rechazado'): ?>
      Estado: Titulación la devolvió con observaciones; <?= $tu ? 'corrígela y vuelve a enviarla' : 'el alumno debe corregirla y volver a enviarla' ?>.
    <?php else: ?>
      Estado: pendiente. <?= $tu ? 'Captura la justificación en «Solicitudes y formatos adicionales» y genera la solicitud' : 'El alumno captura la justificación y genera la solicitud' ?> en la etapa «Desarrollo del trabajo escrito».
    <?php endif; ?>
    <?php if ($protocoloAprobado && !empty($enlaceCoasesoria)): ?> <a href="<?= e($enlaceCoasesoria) ?>">Ir a la solicitud</a><?php endif; ?>
  </p>
</div>
<?php endif; ?>
