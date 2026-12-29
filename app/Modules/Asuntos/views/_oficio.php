<?php
/** Plantilla del oficio de la persona: llenar, revisar el PDF, firmar en pantalla y enviar; o subir uno ya firmado. @var string $folio @var array $oficina */
use App\Core\Auth;
use App\Core\FirmaElectronica;

$raiz = dirname(__DIR__, 4) . '/public/assets/js/';
$electronica = FirmaElectronica::autorizada();
?>
<form class="formulario" id="form-oficio" method="post" enctype="multipart/form-data" action="<?= e(url('fila/' . $oficina['ruta'] . '/reg.php?' . rawurlencode($folio))) ?>" novalidate>
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <input type="hidden" name="accion" value="oficio">
  <input type="hidden" name="trazo_png" value="">
  <fieldset class="oficio-modo">
    <legend>¿Cómo quieres entregar tu oficio?</legend>
    <label><input type="radio" name="modo" value="plantilla" checked> <span>Escribirlo aquí y firmarlo en la pantalla</span></label>
    <label><input type="radio" name="modo" value="archivo"> <span>Ya lo tengo firmado: subir el archivo</span></label>
  </fieldset>

  <div data-modo="plantilla">
    <label>¿De qué se trata?
      <input type="text" name="asunto" maxlength="200" placeholder="Por ejemplo: revisión de calificación final">
    </label>
    <label>Materia y grupo (si aplica)
      <input type="text" name="materia" maxlength="200">
    </label>
    <label>¿Qué pasó?
      <textarea name="hechos" rows="8" maxlength="8000" placeholder="Cuenta los hechos en orden, con fechas, lugares y las personas que intervinieron."></textarea>
    </label>
    <label>¿Qué has hecho para resolverlo? (opcional)
      <textarea name="gestiones" rows="3" maxlength="3000" placeholder="Con quién hablaste, cuándo y qué te respondieron."></textarea>
    </label>
    <label>¿Qué solicitas?
      <textarea name="peticion" rows="3" maxlength="3000"></textarea>
    </label>
  </div>

  <div data-modo="archivo" hidden>
    <label>¿De qué se trata?
      <input type="text" name="asunto_archivo" maxlength="200">
    </label>
    <label>Oficio firmado (PDF o foto)
      <input type="file" name="oficio" accept=".pdf,.jpg,.jpeg,.png">
    </label>
  </div>

  <div>
    <strong>Evidencias (opcional)</strong>
    <?php require __DIR__ . '/_adjuntar.php'; ?>
  </div>

  <div data-modo="plantilla" class="oficio-firma">
    <div><button class="btn" type="button" data-previa>Revisar mi oficio</button></div>
    <div data-hojas class="oficio-hojas" hidden aria-label="Vista previa del oficio"></div>
    <div data-firma hidden>
      <h3>Firma tu oficio</h3>
      <label class="oficio-opcion"><input type="radio" name="metodo" value="autografa" checked> <span><strong>Firma autógrafa (garabato)</strong><br><small class="texto-secundario">Se estampa sobre tu nombre, con la fecha y un código para comprobar en <a href="<?= e(url('verificar-pdf')) ?>" target="_blank" rel="noopener">verificar-pdf</a> que el PDF no cambió.</small></span></label>
      <label class="oficio-opcion" style="opacity:.55"><input type="radio" name="metodo" value="electronica" disabled> <span><strong>Firma electrónica</strong><br><small class="texto-secundario"><?= $electronica ? 'En esta pantalla se firma con garabato.' : e(FirmaElectronica::AVISO) ?></small></span></label>
      <canvas id="pad-oficio" class="oficio-pad" aria-label="Dibuja tu firma aquí con el dedo, un lápiz o el ratón"></canvas>
      <div><button type="button" class="btn btn-mini" data-borrar>Borrar</button></div>
    </div>
  </div>

  <p data-aviso role="alert" class="oficio-aviso"></p>
  <div class="acciones-formulario"><button class="btn btn-primario" type="submit" data-enviar disabled><?= icono('enviar', 16) ?> <span>Firmar y enviar</span></button></div>
</form>

<style>
.oficio-modo{border:0;padding:0;margin:0;display:grid;gap:8px}
.oficio-modo legend{font-weight:700;margin-bottom:6px}
.oficio-modo label,.oficio-opcion{display:flex;gap:10px;align-items:flex-start;font-weight:400;min-height:32px}
.oficio-modo input,.oficio-opcion input{width:auto;margin-top:4px}
#form-oficio [data-modo]:not([hidden]){display:flex;flex-direction:column;gap:14px}
.oficio-hojas{background:#e5e7eb;border:1px solid #cbd5e1;border-radius:10px;padding:10px;display:grid;gap:10px;max-height:75vh;overflow:auto}
.oficio-hojas[hidden]{display:none}
.oficio-hojas canvas{width:100%;height:auto;background:#fff;display:block}
.oficio-pad{width:100%;max-width:560px;height:180px;border:2px dashed #cbd5e1;border-radius:10px;background:#fff;display:block;touch-action:none;margin:8px 0}
.oficio-aviso{color:#b91c1c;font-weight:600;margin:0}
.oficio-aviso:empty{display:none}
</style>
<script src="<?= e(url('assets/vendor/pdfjs/pdf.min.js')) ?>"></script>
<script src="<?= e(url('assets/js/oficios-trazo.js?v=' . (string) filemtime($raiz . 'oficios-trazo.js'))) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const form = document.getElementById('form-oficio'), aviso = form.querySelector('[data-aviso]'), enviar = form.querySelector('[data-enviar]');
  const hojas = form.querySelector('[data-hojas]'), firma = form.querySelector('[data-firma]'), previa = form.querySelector('[data-previa]');
  const lib = window.pdfjsLib || window['pdfjs-dist/build/pdf'];
  if (lib) lib.GlobalWorkerOptions.workerSrc = <?= json_js(url('assets/vendor/pdfjs/pdf.worker.min.js')) ?>;
  let pad = null, revisado = false, enviando = false;
  const modo = () => form.elements.modo.value;
  const estado = () => {
    form.querySelectorAll('[data-modo]').forEach(x => { x.hidden = x.dataset.modo !== modo(); });
    enviar.querySelector('span').textContent = modo() === 'archivo' ? 'Enviar' : 'Firmar y enviar';
    enviar.disabled = enviando || (modo() === 'plantilla' && (!revisado || !pad || pad.vacio()));
  };
  const error = t => { aviso.textContent = t; if (t) aviso.scrollIntoView({block: 'center', behavior: 'smooth'}); };
  const pedir = async datos => {
    const r = await fetch(form.action, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json'}, body: datos});
    if ((r.headers.get('Content-Type') || '').includes('application/pdf')) return r.arrayBuffer();
    const d = await r.json().catch(() => ({ok: false, error: r.status === 419 ? 'Tu sesión terminó. Copia tu texto, recarga la página y vuelve a entrar.' : 'No se pudo completar. Vuelve a intentarlo.'}));
    if (!d.ok) throw new Error(d.error || 'No se pudo completar. Vuelve a intentarlo.');
    return d;
  };
  // Si cambia el texto, hay que volver a revisar el oficio antes de firmarlo.
  ['asunto', 'materia', 'hechos', 'gestiones', 'peticion'].forEach(n => form.elements[n].addEventListener('input', () => {
    if (!revisado) return;
    revisado = false; hojas.hidden = true; firma.hidden = true; previa.textContent = 'Volver a revisar mi oficio'; estado();
  }));
  form.querySelectorAll('[name=modo]').forEach(r => r.addEventListener('change', () => { error(''); estado(); }));
  previa.addEventListener('click', async () => {
    error(''); previa.disabled = true;
    try {
      const datos = new FormData();
      ['_csrf', 'asunto', 'materia', 'hechos', 'gestiones', 'peticion'].forEach(n => datos.set(n, form.elements[n].value));
      datos.set('accion', 'oficio_previa');
      const doc = await lib.getDocument({data: new Uint8Array(await pedir(datos))}).promise;
      hojas.replaceChildren();
      for (let i = 1; i <= doc.numPages; i++) {
        const hoja = await doc.getPage(i), v = hoja.getViewport({scale: 1.8}), c = document.createElement('canvas');
        c.width = v.width; c.height = v.height; hojas.appendChild(c);
        await hoja.render({canvasContext: c.getContext('2d'), viewport: v}).promise;
      }
      hojas.hidden = false; firma.hidden = false; revisado = true;
      if (!pad) pad = OficioTrazo.montar(document.getElementById('pad-oficio'), {onCambio: estado});
      hojas.scrollIntoView({block: 'start', behavior: 'smooth'});
    } catch (x) { error(x.message); }
    previa.disabled = false; estado();
  });
  form.querySelector('[data-borrar]').addEventListener('click', () => pad && pad.limpiar());
  form.addEventListener('submit', async e => {
    if (e.defaultPrevented) return;   // una foto sigue preparándose
    e.preventDefault();
    if (enviando) return;
    if (modo() === 'plantilla') {
      if (!revisado || !pad || pad.vacio()) { error('Revisa tu oficio y fírmalo antes de enviarlo.'); return; }
      form.elements.trazo_png.value = pad.png();
    } else { form.elements.trazo_png.value = ''; }
    enviando = true; error(''); estado(); enviar.querySelector('span').textContent = 'Enviando…';
    try { const d = await pedir(new FormData(form)); location.assign(d.url); }
    catch (x) { enviando = false; estado(); error(x.message); }
  });
  estado();
});
</script>
