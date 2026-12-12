<?php
/**
 * Cómo se eligen los revisores de una licenciatura. Variables: $carreraClave, $modoInfo ['modo' rige, 'configurado', 'grupo' bool], $volver ('' | 'estructura').
 */
$csrfModo = e(\App\Core\Auth::csrfToken());
$modoRige = $modoInfo['modo'];
?>
<form class="formulario" method="post" action="<?= url('titulacion/comision/modo') ?>" style="margin-top:14px">
  <input type="hidden" name="_csrf" value="<?= $csrfModo ?>"><input type="hidden" name="carrera" value="<?= e($carreraClave) ?>"><input type="hidden" name="volver" value="<?= e($volver ?? '') ?>">
  <strong>Cómo se eligen los revisores de protocolos</strong>
  <div style="display:flex;flex-direction:column;gap:6px;margin-top:6px">
    <label style="display:flex;gap:8px;align-items:flex-start"><input type="radio" name="modo" value="manual" <?= $modoInfo['configurado'] !== 'automatico' ? 'checked' : '' ?>>
      <span><strong>Manual</strong> (por omisión): el responsable del comité escribe el nombre del profesor en el buscador de personas y lo elige; no hay un grupo fijo ni sorteo.</span></label>
    <label style="display:flex;gap:8px;align-items:flex-start"><input type="radio" name="modo" value="automatico" <?= $modoInfo['configurado'] === 'automatico' ? 'checked' : '' ?> <?= !$modoInfo['grupo'] ? 'disabled' : '' ?>>
      <span><strong>Automático</strong>: la plataforma sortea una propuesta equitativa entre el grupo fijo de integrantes del comité y el responsable la aprueba o la edita.<?= !$modoInfo['grupo'] ? ' <em>Requiere al menos un integrante fijo (Titulación → Estructura).</em>' : '' ?></span></label>
  </div>
  <p class="texto-secundario" style="font-size:13px;margin:6px 0">Rige ahora: <strong><?= $modoRige === 'automatico' ? 'automático' : 'manual' ?></strong><?= $modoInfo['configurado'] === 'automatico' && $modoRige === 'manual' ? ' (se configuró automático pero no hay grupo de integrantes)' : '' ?>.</p>
  <div class="acciones-formulario"><button class="btn btn-mini btn-primario" type="submit">Guardar</button></div>
</form>
