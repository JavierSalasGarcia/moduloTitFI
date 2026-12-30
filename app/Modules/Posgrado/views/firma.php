<?php
/**
 * Página de firma de un documento del trámite de grado (por enlace personal o con sesión del mismo correo).
 * Muestra solo lo necesario de ESE documento: egresado, programa, título, qué se firma, el PDF y, en el visto bueno,
 * las tres preguntas y la vigencia de la firma electrónica UAEMéx.
 */
use App\Core\Auth;
use App\Modules\Perfil\FirmaUaemex;
use App\Modules\Posgrado\Catalogo;

include __DIR__ . '/_estilos.php';
$esVisto = in_array($f['documento'], ['visto_bueno', 'vb_previo'], true);
$conVigencia = $f['documento'] === 'visto_bueno';
$previo = $previo ?? false;
$enLinea = $enLinea ?? false;
$esAcuse = $conOficio;
$firmada = $f['estado'] === 'firmada';
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
\App\Core\Portada::desde(__DIR__ . '/_portada_firma.php', get_defined_vars());
$ayudaFise = 'Puedes verificar la fecha de validez de tu firma entrando a ';
?>
<section class="tarjeta" style="max-width:860px;margin:16px auto">
  <p class="pos-paso-etiqueta"><?= $esAcuse ? 'Invitación al sínodo' : 'Firma en línea' ?></p>
  <h2 style="margin-top:0"><?= e($documento) ?></h2>
  <dl class="pos-dl">
    <dt>Egresado(a)</dt><dd><?= e($alumno) ?></dd>
    <dt>Programa</dt><dd><?= e($programa) ?></dd>
    <dt>Trabajo de grado</dt><dd>«<?= e($tituloTrabajo) ?>»</dd>
    <dt>Firmas como</dt><dd><?= e($comoQuien) ?> · <?= e((string) $f['nombre']) ?></dd>
    <?php if (($esVisto || $esAcuse) && $fechaExamen !== ''): ?><dt><?= $esAcuse ? 'Fecha del examen' . ($previo ? ' previo' : '') : 'Fecha propuesta del examen' . ($previo ? ' previo' : '') ?></dt><dd><?= e(\App\Modules\Posgrado\Flujo::fechaLarga($fechaExamen)) ?></dd><?php endif; ?>
  </dl>

  <div class="pos-firma-doc">
    <?php if ($esAcuse): ?>
      <p style="margin:6px 0 0">La Coordinación de Estudios Avanzados le invita a integrar el sínodo<?= $previo ? ' del examen previo (evaluación previa)' : '' ?>. Lea su oficio de invitación y acuse de recibido.<?= $previo ? ' El egresado le entregará su tesis.' : '' ?></p>
      <p><a class="btn btn-primario" href="<?= url($base . '/oficio') ?>" target="_blank" rel="noopener noreferrer">Ver mi oficio de invitación (PDF)</a>
        <a class="btn" href="<?= url($base . '/pdf') ?>" target="_blank" rel="noopener noreferrer">Ver el acuse de recibido (PDF)</a></p>
    <?php else: ?>
      <p style="margin:6px 0 0">Se le pide firmar <?= e($que) ?>. Léalo antes de firmar.</p>
      <p><a class="btn" href="<?= url($base . '/pdf') ?>" target="_blank" rel="noopener noreferrer">Abrir o descargar el PDF</a></p>
    <?php endif; ?>
  </div>

  <?php if ($firmada): ?>
    <div class="pos-ok"><strong><?= $esAcuse ? 'Ya acusaste de recibido' : 'Ya firmaste este documento' ?></strong> el <?= e(date('d/m/Y', strtotime((string) $f['firmada_en']))) ?> a las <?= e(date('H:i', strtotime((string) $f['firmada_en']))) ?> horas. No hay nada más que hacer. Puedes descargar el documento firmado con el botón de arriba.</div>
    <?php if ($esVisto): ?>
      <p style="font-size:14px"><?php foreach (Catalogo::preguntasVistoBueno() as $k => $p): ?><?= e($p) ?>: <strong><?= ($respuestas[$k] ?? '') === 'si' ? 'Sí' : 'No' ?></strong> · <?php endforeach; ?>
        <?php if ($conVigencia): ?>Vigencia declarada de tu firma electrónica UAEMéx: <strong><?= e(FirmaUaemex::fechaLarga((string) ($respuestas['vigencia'] ?? ''))) ?></strong><?php endif; ?></p>
      <?php if ($conVigencia && !$alcanza): ?>
        <div class="pos-alerta" role="alert" id="vigencia"><strong>Tu firma electrónica UAEMéx vence el <?= e(FirmaUaemex::fechaLarga((string) ($respuestas['vigencia'] ?? ''))) ?> y no alcanza.</strong>
          Para la fecha del examen debe estar vigente al menos hasta el <strong><?= e(FirmaUaemex::fechaLarga($requerida)) ?></strong> (un mes después). Renuévala en
          <a href="<?= e(FirmaUaemex::URL) ?>" target="_blank" rel="noopener noreferrer">https://fise.uaemex.mx/</a> y vuelve a este enlace para actualizar la fecha (a más tardar <?= \App\Modules\Perfil\FirmaUaemex::DIAS_ANTES_EXAMEN ?> días naturales antes del examen). La programación del examen no se detiene, pero sin firma vigente no podrás firmar el acta. No necesitas volver a firmar el visto bueno.</div>
      <?php endif; ?>
      <?php if ($abierto && $conVigencia): ?>
      <details class="pos-grupo" <?= $alcanza ? '' : 'open' ?>>
        <summary>Actualizar la vigencia de mi firma electrónica UAEMéx</summary>
        <form class="formulario" method="post" action="<?= url($base . '/vigencia') ?>">
          <?= $csrf ?>
          <label>Vigencia de mi firma electrónica UAEMéx<input type="date" name="vigencia" required min="2000-01-01" max="2100-12-31" value="<?= e((string) ($respuestas['vigencia'] ?? '')) ?>">
            <small class="texto-secundario" style="display:block;font-weight:400"><?= e($ayudaFise) ?><a href="<?= e(FirmaUaemex::URL) ?>" target="_blank" rel="noopener noreferrer">https://fise.uaemex.mx/</a></small></label>
          <button class="btn btn-primario" type="submit">Actualizar la fecha</button>
        </form>
      </details>
      <?php endif; ?>
    <?php endif; ?>
  <?php elseif (!$abierto): ?>
    <p class="pos-nota">Este documento ya no está en firma.</p>
  <?php else: ?>
    <form class="formulario" method="post" action="<?= url($base . '/firmar') ?>" id="form-firma">
      <?= $csrf ?>
      <?php if ($esVisto): ?>
        <fieldset class="pos-fieldset">
          <legend>Su visto bueno respecto a</legend>
          <?php foreach (Catalogo::preguntasVistoBueno() as $k => $p): ?>
            <div class="pos-pregunta" role="radiogroup" aria-label="<?= e($p) ?>"><span><?= e($p) ?></span>
              <span class="pos-radios"><label><input type="radio" name="r_<?= e($k) ?>" value="si" required> Sí</label><label><input type="radio" name="r_<?= e($k) ?>" value="no"> No</label></span></div>
          <?php endforeach; ?>
        </fieldset>
        <?php if ($enLinea): ?><p class="pos-nota">El examen previo se propone <strong>en línea</strong><?= ($plataforma ?? '') !== '' ? ', por ' . e((string) $plataforma) : '' ?>. Al firmar este visto bueno usted da su consentimiento para realizarlo en esa modalidad.</p><?php endif; ?>
        <?php if ($conVigencia): ?>
        <fieldset class="pos-fieldset">
          <legend>Vigencia de su firma electrónica UAEMéx</legend>
          <p class="texto-secundario" style="margin:0 0 6px;font-size:14px">Es la firma institucional con la que el sínodo firma el acta en el SICDE de Servicios Escolares. Debe estar vigente al menos hasta el <strong><?= e($requerida !== '' ? FirmaUaemex::fechaLarga($requerida) : '—') ?></strong> (un mes después de la fecha propuesta del examen).</p>
          <?php $vigConocida = (string) ($vigencia ?? ''); $vigFija = FirmaUaemex::fechaValida($vigConocida) && ($requerida === '' || $vigConocida >= $requerida); ?>
          <?php if ($vigFija): ?>
          <p style="margin:0">Vigencia registrada en su perfil: <strong><?= e(FirmaUaemex::fechaLarga($vigConocida)) ?></strong>. No necesita capturarla.</p>
          <input type="hidden" name="vigencia" value="<?= e($vigConocida) ?>">
          <?php else: ?>
          <label>Fecha de vigencia de mi firma electrónica UAEMéx<input type="date" name="vigencia" required min="2000-01-01" max="2100-12-31" value="<?= e((string) ($vigencia ?? '')) ?>">
            <small class="texto-secundario" style="display:block;font-weight:400"><?= e($ayudaFise) ?><a href="<?= e(FirmaUaemex::URL) ?>" target="_blank" rel="noopener noreferrer">https://fise.uaemex.mx/</a></small></label>
          <?php endif; ?>
        </fieldset>
        <?php endif; ?>
        <?php if (!empty($pideIngreso)): ?>
        <fieldset class="pos-fieldset">
          <legend>Su antigüedad en la UAEMéx</legend>
          <label>Fecha en que ingresó a trabajar en la Universidad<input type="date" name="ingreso" required min="1950-01-01" max="<?= e(date('Y-m-d')) ?>">
            <small class="texto-secundario" style="display:block;font-weight:400">El Art. 65 del Reglamento de Estudios Avanzados asigna la presidencia del sínodo al académico de mayor antigüedad y la secretaría al de menor.</small></label>
        </fieldset>
        <?php endif; ?>
      <?php endif; ?>
      <label class="pos-check" style="margin:8px 0"><input type="checkbox" name="leido" value="1" required> He leído el documento</label>
      <?php include __DIR__ . '/_garabato.php'; ?>
      <p class="texto-secundario" style="font-size:14px">Al <?= $esAcuse ? 'acusar de recibido' : 'firmar' ?> se estampa su firma en el recuadro que marcó y se registran su correo, la fecha y la hora, su dirección IP, su navegador y la huella SHA-256 del documento.</p>
      <button class="btn btn-primario" type="submit"><?= $esAcuse ? 'Acusar de recibido' : 'Firmar' ?></button>
    </form>
  <?php endif; ?>
  <p class="texto-secundario" style="font-size:14px;margin-top:16px">Este enlace es personal; no lo comparta. Dudas: la Auxiliar de Estudios Avanzados, Facultad de Ingeniería.</p>
</section>
