<?php
/** @var ?array $o @var array{nombre:string,cargo:string,correo:string} $dest @var array $copias @var array $areas */
use App\Core\Auth;
$accion = $o ? 'oficios/subdireccion/' . (int) $o['id'] : 'oficios/subdireccion';
?>
<style>
  .of-form label{display:block;font-weight:600;margin:0 0 4px}
  .of-lienzo{min-height:300px;padding:16px 20px;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;background:#fff;font-family:'DM Sans',Arial,sans-serif;font-size:15px;line-height:1.3;outline:none}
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
  .dest-grid label{font-weight:400;font-size:13px;color:#445}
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
      data-url-personas="<?= e(url('oficios/subdireccion/personas')) ?>" data-url-sugerencia="<?= e(url('oficios/subdireccion/destinatarios/sugerencia/')) ?>">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <input type="hidden" name="cuerpo_html" id="cuerpo_html">
  <?php if (!$o && count($areas) > 1): ?>
    <div style="margin-bottom:14px"><label for="area">Área que emite el oficio</label>
      <select id="area" name="serie" required><?php foreach ($areas as $k => $a): ?><option value="<?= e($k) ?>"><?= e($a['nombre']) ?></option><?php endforeach; ?></select>
      <p class="texto-suave" style="margin:4px 0 0;font-size:13px">Define el número del oficio y quién lo firma.</p></div>
  <?php elseif (!$o): ?><input type="hidden" name="serie" value="<?= e((string) array_key_first($areas)) ?>">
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
    <input id="asunto" name="asunto" type="text" maxlength="250" required value="<?= e($o['asunto'] ?? '') ?>" style="width:100%">
  </div>

  <div style="margin-bottom:14px">
    <label id="lienzo-etq">Contenido del oficio</label>
    <div class="of-barra" role="toolbar" aria-label="Formato">
      <button type="button" data-cmd="bold" title="Negritas (Ctrl+B)"><b>N</b></button>
      <button type="button" data-cmd="italic" title="Cursivas (Ctrl+I)"><i>C</i></button>
    </div>
    <div id="lienzo" class="of-lienzo" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="lienzo-etq"
         data-vacio="Escribe aquí el oficio. Para una tabla, cópiala en Word o Excel y pégala con Ctrl+V."
         data-url-destinatarios="<?= e(url('oficios/subdireccion/destinatarios')) ?>" data-csrf="<?= e(Auth::csrfToken()) ?>"><?= $o ? $o['cuerpo_html'] : '' ?></div>
    <p class="texto-suave" style="margin:6px 0 0;font-size:13px">Solo hay negritas y cursivas. El interlineado es sencillo y el espacio entre párrafos es de 0.8 pt. La fuente de todos los oficios es DM Sans.</p>
  </div>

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
<script src="<?= e(url('assets/js/oficios-lienzo.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-lienzo.js'))) ?>"></script>
