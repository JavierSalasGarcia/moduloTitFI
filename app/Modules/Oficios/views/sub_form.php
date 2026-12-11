<?php
/** @var ?array $o @var array $dest @var ?array $alumnos @var array $programas */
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
  .dest-chips{list-style:none;margin:0 0 8px;padding:0;display:flex;flex-wrap:wrap;gap:6px}
  .dest-chip{display:inline-flex;align-items:center;gap:6px;background:var(--verde-050,#eef4ef);border:1px solid var(--gris-100,#dfe6e0);border-radius:999px;padding:4px 6px 4px 12px;font-size:14px}
  .dest-filas{list-style:none;margin:0 0 10px;padding:0;display:grid;gap:10px}
  .dest-fila{border:1px solid var(--gris-300,#cbd5e1);border-radius:10px;background:#fff;overflow:hidden}
  .dest-fila-of{padding:10px 12px;display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr) auto;gap:4px 10px;align-items:end}
  .dest-fila-of small,.dest-fila-env small{grid-column:1/-1;color:#5b6b60;font-size:12px;text-transform:uppercase;letter-spacing:.04em}
  .dest-fila-of label{display:grid;gap:2px;font-size:13px;font-weight:400;margin:0}
  .dest-fila-of input{margin:0;font-size:14px;padding:6px 10px;width:100%}
  .dest-fila-of .dest-quitar{align-self:end;border:1px solid var(--gris-300,#cbd5e1);background:#fff;border-radius:8px;padding:6px 10px;cursor:pointer;font-size:13px}
  .dest-fila-env{padding:8px 12px;background:var(--verde-050,#eef4ef);border-top:1px dashed var(--gris-300,#cbd5e1);display:flex;flex-wrap:wrap;gap:4px 12px;align-items:center}
  .dest-fila-env label{display:flex;gap:8px;align-items:center;font-size:14px;font-weight:500;margin:0}
  @media (max-width:640px){.dest-fila-of{grid-template-columns:1fr}}
  .dest-chip button{border:0;background:none;cursor:pointer;font-size:18px;line-height:1;min-width:28px;min-height:28px}
  .dest-wrap{position:relative}
  .dest-lista{position:absolute;z-index:20;left:0;right:0;top:100%;background:#fff;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;box-shadow:0 8px 20px rgba(0,0,0,.12);max-height:260px;overflow:auto}
  .dest-op{display:block;width:100%;text-align:left;border:0;background:none;padding:10px 12px;cursor:pointer;font-size:14px}
  .dest-op:hover{background:var(--verde-050,#eef4ef)}
  .dest-nuevo{border:1px dashed var(--gris-300,#cbd5e1);border-radius:8px;padding:10px;margin-top:8px;display:grid;gap:8px}
</style>
<form id="form-oficio" class="of-form card" method="post" action="<?= e(url($accion)) ?>">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <input type="hidden" name="cuerpo_html" id="cuerpo_html">
  <?php if ($o && $o['observacion']): ?><p class="texto-suave" style="background:#fffbeb;border:1px solid #f1e1a6;border-radius:8px;padding:10px 12px"><strong>El titular lo devolvió:</strong> <?= e($o['observacion']) ?></p><?php endif; ?>

  <div style="margin-bottom:14px">
    <label for="dest-buscar">Destinatarios (Para)</label>
    <p class="texto-suave" style="margin:0 0 8px;font-size:13px">Cada recuadro tiene dos partes: <strong>lo que se imprime</strong> en el oficio (nombre y cargo, que puedes ajustar) y <strong>el envío</strong> a su bandeja de Oficios.</p>
    <ul class="dest-filas" id="dest-chips" aria-live="polite" data-iniciales="<?= e(json_encode($dest, JSON_UNESCAPED_UNICODE)) ?>"></ul>
    <div class="dest-wrap">
      <input id="dest-buscar" type="search" autocomplete="off" placeholder="Buscar para agregar: guardados, profesores y grupos (tiempo completo, programas…)" style="width:100%">
      <div class="dest-lista" id="dest-lista" hidden></div>
    </div>
    <button type="button" class="btn btn-mini" id="dest-nuevo-abrir" data-destino="dest" style="margin-top:6px">+ Agregar a alguien por nombre o correo</button>
    <div class="dest-nuevo" id="dest-nuevo" hidden data-url="<?= e(url('oficios/subdireccion/destinatarios')) ?>" data-sugerencia="<?= e(url('oficios/subdireccion/destinatarios/sugerencia/')) ?>">
      <?php
        $campo = 'nuevo_persona'; $url = url('oficios/subdireccion/personas'); $max = 1; $libre = 'correo'; $valor = 'id'; $id = 'dest-selector'; $seleccion = [];
        $etiqueta = 'Persona destinataria'; $placeholder = 'Escribe el nombre o el correo…';
        include dirname(__DIR__, 3) . '/Views/selector_personas.php';
      ?>
      <p class="texto-suave" style="margin:0;font-size:13px">Elígela y se agrega a la lista de arriba; ahí ajustas su nombre y cargo. Si escribes un correo que aún no tiene cuenta, el oficio le aparecerá cuando se registre y verifique ese correo.</p>
      <div id="dest-nuevo-libre" hidden style="display:none;gap:8px">
        <input type="text" name="nombre" maxlength="160" placeholder="Nombre de esa persona, con su grado (Dra. Ana López Pérez)" aria-label="Nombre de la persona">
        <div><button type="button" class="btn btn-primario btn-mini" id="dest-nuevo-guardar">Agregar a la lista</button></div>
      </div>
      <span id="dest-nuevo-msg" class="texto-suave" role="alert"></span>
    </div>
    <p class="texto-suave" style="margin:6px 0 0;font-size:13px">Los destinatarios se guardan para usarlos en otros oficios. Cada oficio firmado aparece en «Avisos y eventos → Oficios» de sus destinatarios.</p>

    <fieldset style="margin:12px 0 0;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px">
      <legend style="font-weight:600;padding:0 6px">Alumnado</legend>
      <label style="display:flex;gap:8px;align-items:center;font-weight:400"><input type="checkbox" name="alumnos_activo" value="1" id="alumnos-activo"<?= $alumnos !== null ? ' checked' : '' ?>> Dirigir también a alumnas y alumnos</label>
      <div id="alumnos-filtros"<?= $alumnos === null ? ' hidden' : '' ?> style="margin-top:8px;display:grid;gap:8px">
        <div><strong style="font-size:14px">Semestres</strong> <small class="texto-suave">(sin marcar = todos)</small>
          <div style="display:flex;flex-wrap:wrap;gap:6px 14px;margin-top:4px">
            <?php for ($i = 1; $i <= \App\Modules\Oficios\Services\Destinatarios::SEMESTRE_MAX; $i++): ?>
              <label style="font-weight:400;display:inline-flex;gap:4px;align-items:center"><input type="checkbox" name="alumnos_sem[]" value="<?= $i ?>"<?= $alumnos && in_array($i, $alumnos['semestres'], true) ? ' checked' : '' ?>> <?= $i ?>.º</label>
            <?php endfor; ?>
          </div></div>
        <div><strong style="font-size:14px">Programas</strong> <small class="texto-suave">(sin marcar = todos)</small>
          <div style="display:flex;flex-wrap:wrap;gap:6px 14px;margin-top:4px">
            <?php foreach ($programas as $pr): ?>
              <label style="font-weight:400;display:inline-flex;gap:4px;align-items:center" title="<?= e($pr['nombre']) ?>"><input type="checkbox" name="alumnos_prog[]" value="<?= (int) $pr['id'] ?>"<?= $alumnos && in_array((int) $pr['id'], $alumnos['programas'], true) ? ' checked' : '' ?>> <?= e($pr['siglas']) ?></label>
            <?php endforeach; ?>
          </div></div>
        <p class="texto-suave" style="margin:0;font-size:13px">Lo ve quien declaró ese semestre este periodo en su perfil (quien no lo declaró solo ve lo dirigido a todos los semestres). Se imprime como «Alumnas y alumnos…» en el oficio.</p>
      </div>
    </fieldset>
  </div>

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

  <div style="margin-bottom:14px">
    <label for="ccp-buscar">Con copia para (c.c.p., opcional)</label>
    <ul class="dest-filas" id="ccp-chips" aria-live="polite" data-iniciales="<?= e(json_encode($copias, JSON_UNESCAPED_UNICODE)) ?>"></ul>
    <div class="dest-wrap">
      <input id="ccp-buscar" type="search" autocomplete="off" placeholder="Buscar para agregar una copia: guardados y profesores" style="width:100%">
      <div class="dest-lista" id="ccp-lista" hidden></div>
    </div>
    <button type="button" class="btn btn-mini" id="ccp-nuevo-abrir" data-destino="ccp" style="margin-top:6px">+ Agregar a alguien por nombre o correo</button>
    <button type="button" class="btn btn-mini" id="ccp-texto" style="margin-top:6px" title="Escribe el nombre en el buscador y pulsa aquí">Agregar solo como texto (sin envío)</button>
    <p class="texto-suave" style="margin:6px 0 0;font-size:13px">Se imprime como «c.c.p. Nombre.- Cargo.». Quien tenga cuenta o ficha puede recibir también la copia en su bandeja de Oficios.</p>
  </div>

  <div class="const-acciones" style="display:flex;gap:10px;flex-wrap:wrap">
    <button class="btn btn-primario" type="submit">Guardar borrador</button>
    <a class="btn" href="<?= e(url($o ? 'oficios/subdireccion/' . (int) $o['id'] : 'oficios/subdireccion')) ?>">Cancelar</a>
  </div>
</form>
<script>document.getElementById('alumnos-activo').addEventListener('change', function () { document.getElementById('alumnos-filtros').hidden = !this.checked; });</script>
<script src="<?= e(url('assets/js/oficios-lienzo.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-lienzo.js'))) ?>"></script>
