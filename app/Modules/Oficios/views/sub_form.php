<?php
/** @var ?array $o @var array{nombre:string,cargo:string,correo:string} $dest @var array $copias @var array $areas @var string $plantilla @var array $datos @var array $anexos @var array $firmas @var string $firma @var bool $consejos @var array $tipos @var string $tipo */
use App\Core\Auth;
use App\Modules\Oficios\Services\Plantillas;
$esJus = $plantilla === Plantillas::JUSTIFICANTE;
$accion = $o ? 'oficios/subdireccion/' . (int) $o['id'] : 'oficios/subdireccion';
?>
<style>
  .of-form label{display:block;font-weight:600;margin:0 0 4px}
  .of-lienzo{min-height:300px;padding:16px 20px;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;background:#fff;font-family:'DM Sans',Arial,sans-serif;font-size:16px;line-height:1.3;outline:none}
  .of-lienzo:focus{border-color:var(--verde-700,#3e7350);box-shadow:0 0 0 2px rgba(44,82,52,.18)}
  .of-lienzo p{margin:0 0 .06em}
  .of-lienzo table{border-collapse:collapse;margin:8px 0;width:100%}
  .of-lienzo td,.of-lienzo th{border:1px solid #888;padding:4px 6px;vertical-align:top}
  .of-lienzo:empty:before{content:attr(data-vacio);color:#7a8a7f}
  .of-barra{display:flex;gap:6px;margin:0 0 6px}
  .of-barra button{min-width:44px;min-height:40px;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;background:#fff;cursor:pointer;font-size:16px}
  .of-form input[type=text],.of-form input[type=email],.of-form textarea{width:100%;font:inherit}
  .dest-bloque{border:1px solid var(--gris-300,#cbd5e1);border-radius:10px;padding:12px 14px;margin:0}
  .dest-bloque legend{font-weight:600;padding:0 6px}
  .dest-grid{display:grid;grid-template-columns:1.2fr 1.4fr 1fr;gap:10px}
  .dest-grid label{font-weight:400;font-size:14px;color:#445}
  .dest-pos{position:relative}
  .dest-lista{position:absolute;z-index:20;left:0;right:0;top:100%;background:#fff;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;box-shadow:0 8px 20px rgba(0,0,0,.12);max-height:260px;overflow:auto}
  .dest-op{display:block;width:100%;text-align:left;border:0;background:none;padding:10px 12px;cursor:pointer;font-size:14px}
  .dest-op:hover{background:var(--verde-050,#eef4ef)}
  .dest-op small{display:block;color:#5b6b60}
  .dest-aviso{margin:10px 0 0;background:#fffbeb;border:1px solid #f1e1a6;border-radius:8px;padding:8px 12px;font-size:14px}
  .ccp-fila{display:grid;grid-template-columns:1.2fr 1.4fr auto;gap:10px;align-items:start;margin:0 0 8px}
  @media (max-width:760px){.dest-grid,.ccp-fila{grid-template-columns:1fr}}
</style>
<form id="form-oficio" class="of-form card" method="post" action="<?= e(url($accion)) ?>"
      <?= $esJus ? 'enctype="multipart/form-data"' : '' ?> data-url-personas="<?= e(url('oficios/subdireccion/personas')) ?>" data-url-sugerencia="<?= e(url('oficios/subdireccion/destinatarios/sugerencia/')) ?>">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <input type="hidden" name="cuerpo_html" id="cuerpo_html">
  <input type="hidden" name="plantilla" value="<?= e($plantilla) ?>">
  <?php if ($o): ?><input type="hidden" name="version" value="<?= e((string) $o['actualizado_en']) ?>"><?php endif; ?>
  <?php if (!$o): ?>
    <nav class="grupo-chips" aria-label="Plantilla del oficio" style="margin-bottom:12px">
      <?php foreach (Plantillas::NOMBRES as $k => $t): ?><a class="chip<?= $plantilla === $k ? ' estado-en_atencion' : '' ?>" href="<?= e(url('oficios/subdireccion/nuevo?plantilla=' . $k)) ?>"><?= e($t) ?></a><?php endforeach; ?>
    </nav>
  <?php elseif ($esJus): ?><p class="texto-suave" style="margin:0 0 12px">Plantilla: <strong><?= e(Plantillas::NOMBRES[$plantilla]) ?></strong></p><?php endif; ?>
  <?php if (!$o && count($areas) > 1): ?>
    <div style="margin-bottom:14px"><label for="area">Área que emite el oficio</label>
      <select id="area" name="serie" required><?php foreach ($areas as $k => $a): ?><option value="<?= e($k) ?>"><?= e($a['nombre']) ?></option><?php endforeach; ?></select>
      <p class="texto-suave" style="margin:4px 0 0;font-size:14px">Define el número del oficio y quién lo firma.</p></div>
  <?php elseif (!$o): ?><input type="hidden" name="serie" value="<?= e((string) array_key_first($areas)) ?>">
  <?php endif; ?>
  <?php if ($firmas && !$esJus): ?>
    <div id="quien-firma" style="margin-bottom:14px"><label for="tipo">Tipo de documento</label>
      <select id="tipo" name="tipo"><?php foreach ($tipos as $k => $t): ?><option value="<?= e($k) ?>"<?= $tipo === $k ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
      <p class="texto-suave" style="margin:4px 0 14px;font-size:14px">Define la serie del número. Si firma primero la Dirección, lleva el folio de la Dirección.</p>
      <label for="firmas">Quién firma</label>
      <select id="firmas" name="firmas"><?php foreach ($firmas as $k => $t): ?><option value="<?= e($k) ?>"<?= $firma === $k ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select>
      <label style="display:flex;gap:8px;align-items:center;font-weight:400;margin-top:8px;min-height:40px"><input type="checkbox" name="firma_consejos" value="1"<?= $consejos ? ' checked' : '' ?>> Firman como Secretario y Presidente de los H. H. Consejos Académico y de Gobierno</label>
      <p class="texto-suave" style="margin:4px 0 0;font-size:14px">Con dos firmas, la segunda persona lo recibe cuando ya firmó la primera.<?= $o && $o['numero'] ? ' El oficio conserva su número: solo aparecen las opciones que lo permiten.' : '' ?></p></div>
  <?php endif; ?>
  <?php if ($o && $o['observacion']): ?><p class="texto-suave" style="background:#fffbeb;border:1px solid #f1e1a6;border-radius:8px;padding:10px 12px"><strong>El titular lo devolvió:</strong> <?= e($o['observacion']) ?></p><?php endif; ?>

  <fieldset class="dest-bloque" style="margin-bottom:14px">
    <legend>Destinatario</legend>
    <div class="dest-grid">
      <div class="dest-pos"><label for="dest-nombre">Nombre (así aparece en el oficio)</label>
        <input type="text" id="dest-nombre" name="dest_nombre" maxlength="160" required autocomplete="off" value="<?= e($dest['nombre']) ?>" placeholder="Escribe para buscar a la persona">
        <div class="dest-lista" hidden></div></div>
      <div><label for="dest-cargo">Cargo</label>
        <textarea id="dest-cargo" name="dest_cargo" rows="3" maxlength="900" placeholder="Un renglón por línea: cargo, dependencia…"><?= e($dest['cargo']) ?></textarea></div>
      <div><label for="dest-correo">Correo electrónico</label>
        <input type="email" id="dest-correo" name="dest_correo" maxlength="190" autocomplete="off" value="<?= e($dest['correo']) ?>" placeholder="nombre@uaemex.mx"></div>
    </div>
    <p class="dest-aviso" id="dest-aviso" hidden><strong>Sin correo electrónico:</strong> al firmar, este oficio no se enviará ni llegará a ninguna bandeja; tendrás que hacérselo llegar a la persona por otro medio.</p>
  </fieldset>

  <div style="margin-bottom:14px">
    <label for="asunto">Asunto</label>
    <input id="asunto" name="asunto" type="text" maxlength="250" required value="<?= e($o['asunto'] ?? ($esJus ? Plantillas::ASUNTO_JUSTIFICANTE : '')) ?>" style="width:100%">
  </div>

  <?php if (!$esJus && ($o['plantilla'] ?? 'libre') === 'libre'): $x = $o ? \App\Modules\Oficios\Services\Borradores::extras($o) : ['fecha' => '', 'acta' => '', 'caso' => '']; ?>
  <div class="dest-grid" style="margin-bottom:14px">
    <div><label for="fecha_oficio">Fecha del oficio (opcional)</label><input type="date" id="fecha_oficio" name="fecha_oficio" value="<?= e($x['fecha']) ?>"><p class="texto-suave" style="margin:4px 0 0;font-size:14px">Vacía: la del día en que se envía a firma. El folio sale del año de esta fecha.</p></div>
    <div><label for="acta">Acta o sesión (opcional)</label><input type="text" id="acta" name="acta" maxlength="120" value="<?= e($x['acta']) ?>" placeholder="Para agrupar sus oficios"></div>
    <div><label for="caso">Caso (opcional)</label><input type="text" id="caso" name="caso" maxlength="40" value="<?= e($x['caso']) ?>" placeholder="AG26"></div>
  </div>
  <?php endif; ?>
  <?php if ($esJus): ?>
  <fieldset class="dest-bloque" style="margin-bottom:14px">
    <legend>Justificante de faltas</legend>
    <p class="texto-suave" style="margin:0 0 10px;font-size:14px">El texto del oficio ya viene redactado: solo captura el periodo, el motivo y a las y los alumnos. Los documentos que los respaldan se anexan al final del mismo PDF.</p>
    <div class="dest-grid" style="grid-template-columns:1fr 1fr;margin-bottom:10px">
      <div><label for="j-periodo">Periodo de inasistencia</label><input type="text" id="j-periodo" name="periodo" maxlength="200" required value="<?= e($datos['periodo'] ?? '') ?>" placeholder="Del 3 al 7 de noviembre de 2026"></div>
      <div><label for="j-motivo">Motivo</label><input type="text" id="j-motivo" name="motivo" maxlength="600" required value="<?= e($datos['motivo'] ?? '') ?>" placeholder="Participación en el torneo universitario"></div>
    </div>
    <label for="j-alumnos" style="font-size:14px;color:#445;font-weight:400">Alumnas y alumnos, uno por renglón: nombre; número de cuenta; grupo</label>
    <textarea id="j-alumnos" name="alumnos" rows="7" required maxlength="8000" placeholder="Ana Pérez López; 2012345; 5A"><?= e($datos['alumnos'] ?? '') ?></textarea>
    <div style="margin-top:10px">
      <label for="j-anexos">Anexos (PDF, JPG o PNG; hasta <?= Plantillas::MAX_ANEXOS ?>)</label>
      <?php foreach ($anexos as $a): ?>
        <p style="margin:0 0 4px;font-size:14px"><?= e($a['nombre']) ?> · <button type="submit" class="btn btn-mini" formaction="<?= e(url('oficios/subdireccion/' . (int) $o['id'] . '/adjunto/' . (int) $a['id'] . '/quitar')) ?>" formnovalidate onclick="return confirm('¿Quitar este anexo?')">Quitar</button></p>
      <?php endforeach; ?>
      <input type="file" id="j-anexos" name="anexos[]" multiple accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
    </div>
  </fieldset>
  <div id="lienzo" hidden></div>
  <?php else: ?>
  <div style="margin-bottom:14px">
    <label id="lienzo-etq">Contenido del oficio</label>
    <div class="of-barra" role="toolbar" aria-label="Formato">
      <button type="button" data-cmd="bold" title="Negritas (Ctrl+B)"><b>N</b></button>
      <button type="button" data-cmd="italic" title="Cursivas (Ctrl+I)"><i>C</i></button>
    </div>
    <div id="lienzo" class="of-lienzo" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="lienzo-etq"
         data-vacio="Escribe aquí el oficio. Para una tabla, cópiala en Word o Excel y pégala con Ctrl+V."
         data-url-destinatarios="<?= e(url('oficios/subdireccion/destinatarios')) ?>" data-csrf="<?= e(Auth::csrfToken()) ?>"><?= $o ? $o['cuerpo_html'] : '' ?></div>
    <p class="texto-suave" style="margin:6px 0 0;font-size:14px">Solo hay negritas y cursivas. El interlineado es sencillo y el espacio entre párrafos es de 0.8 pt. La fuente de todos los oficios es DM Sans.</p>
  </div>
  <?php endif; ?>

  <fieldset class="dest-bloque" style="margin-bottom:14px">
    <legend>Con copia para (c.c.p., opcional)</legend>
    <div id="ccp-filas" data-iniciales="<?= e(json_encode($copias, JSON_UNESCAPED_UNICODE)) ?>"></div>
    <button type="button" class="btn btn-mini" id="ccp-agregar">+ Agregar una copia</button>
  </fieldset>

  <div class="const-acciones" style="display:flex;gap:10px;flex-wrap:wrap">
    <button class="btn btn-primario" type="submit">Guardar borrador</button>
    <a class="btn" href="<?= e(url($o ? 'oficios/subdireccion/' . (int) $o['id'] : 'oficios/subdireccion')) ?>">Cancelar</a>
  </div>
</form>
<script>
(function () { var a = document.getElementById('area'), q = document.getElementById('quien-firma'); if (!a || !q) return;
  function ver() { q.hidden = a.value !== 'subdireccion'; q.querySelectorAll('select,input').forEach(function (x) { x.disabled = q.hidden; }); }
  a.addEventListener('change', ver); ver(); })();
</script>
<script src="<?= e(url('assets/js/oficios-lienzo.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-lienzo.js'))) ?>"></script>
