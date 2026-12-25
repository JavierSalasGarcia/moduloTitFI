<?php /** @var array $g @var ?array $acuerdo @var int $nAlumnos @var ?array $previo */
use App\Core\Auth;
use App\Modules\Grupos\Services\Acuerdos;
$modo = $previo['modo'] ?? ($acuerdo['modo'] ?? '');     // sin acuerdo previo no hay nada elegido: primero se escoge la forma
$filas = [];
if ($previo) { foreach ((array) ($previo['rubro'] ?? []) as $i => $r) $filas[] = [(string) $r, (string) ($previo['descripcion'][$i] ?? ''), (string) ($previo['valor'][$i] ?? '')]; }
else foreach ($acuerdo['rubros'] ?? [] as $r) $filas[] = [$r['rubro'], $r['descripcion'], Acuerdos::valor((float) $r['valor'])];
$filas = $filas ?: [['', '', ''], ['', '', ''], ['', '', '']];
$fila = static function (array $f): void { ?>
<div class="rb"><input type="text" name="rubro[]" maxlength="120" placeholder="Rubro, p. ej. Examen parcial" aria-label="Rubro" value="<?= e($f[0]) ?>"><input type="text" name="descripcion[]" maxlength="600" placeholder="Descripción" aria-label="Descripción" value="<?= e($f[1]) ?>"><input type="text" name="valor[]" inputmode="decimal" maxlength="6" placeholder="%" aria-label="Valor en porcentaje" value="<?= e($f[2]) ?>"><button type="button" class="btn btn-mini" data-quitar aria-label="Quitar rubro">×</button></div>
<?php };
?>
<style>
.pa{border:0;padding:0;margin:0;min-width:0}.pa[hidden]{display:none}#f-ac h3{margin:18px 0 10px}#f-ac h3:first-of-type{margin-top:0}
.rb{display:grid;grid-template-columns:1.1fr 2fr 84px 40px;gap:8px;margin-bottom:8px}.rb input{margin:0;width:100%}.rb button{min-height:40px}
.md{display:flex!important;gap:10px;align-items:flex-start;border:1px solid var(--gris-100);border-radius:8px;padding:12px;margin:0 0 8px!important;cursor:pointer}.md:has(:checked){border-color:var(--verde-700);background:var(--verde-050)}.md input{margin-top:3px;width:auto}.md span small{display:block;font-weight:400}
@media(max-width:620px){.rb{grid-template-columns:1fr 84px 40px;padding-bottom:10px;border-bottom:1px solid var(--gris-100)}.rb input:first-child{grid-column:1/-1}}
</style>
<p><a href="<?= url('acuerdos-evaluacion/' . (int) $g['id']) ?>">← <?= e($g['materia'] . ' · ' . $g['grupo']) ?></a></p>
<form class="card formulario" id="f-ac" style="padding:20px;max-width:900px" method="post" enctype="multipart/form-data" action="<?= url('acuerdos-evaluacion/' . (int) $g['id'] . '/acuerdo') ?>">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <?php if ($acuerdo): ?><p class="flash flash-alerta">Este acuerdo reemplaza al anterior<?= $acuerdo['abierto'] ? '. Su proceso de firma se cancela y tus alumnos deberán firmar el nuevo' : '' ?>.</p><?php endif; ?>
  <h3>1. ¿Cómo quieres hacer tu acuerdo?</h3>
  <?php $ayuda = ['plataforma' => 'Llenas un formulario con tus rubros y Traza FI arma el PDF. Lo firman tú y tus alumnos.', 'pdf' => 'Adjuntas tu documento, de hasta 3 MB, y se le agrega la hoja de firmas. Lo firman tú y tus alumnos.', 'libre' => 'Adjuntas el PDF o .zip del acuerdo que ya firmaron en papel. Tus alumnos solo lo consultan.'];
  foreach (Acuerdos::MODOS as $k => $t): ?><label class="md"><input type="radio" name="modo" value="<?= $k ?>" required<?= $modo === $k ? ' checked' : '' ?>><span><?= e($t) ?><small class="texto-suave"><?= e($ayuda[$k]) ?></small></span></label><?php endforeach; ?>
  <fieldset class="pa" data-para="plataforma">
  <h3>2. Escribe tus rubros</h3>
  <div id="rubros"><?php foreach ($filas as $f) $fila($f); ?></div>
  <p style="display:flex;justify-content:space-between;align-items:center;gap:10px"><button type="button" class="btn btn-mini" id="mas-rubro">Agregar rubro</button><strong id="suma" aria-live="polite"></strong></p>
  <label>Notas para tus alumnos <small class="texto-suave">(opcional)</small><textarea name="notas" rows="4" maxlength="3000"><?= e((string) ($previo['notas'] ?? $acuerdo['notas'] ?? '')) ?></textarea></label>
  </fieldset>
  <fieldset class="pa" data-para="pdf libre">
  <h3>2. Adjunta tu documento</h3>
  <label>Archivo<input type="file" name="archivo" data-sin-mejora required></label>
  </fieldset>
  <div data-para="plataforma pdf libre">
  <p class="ayuda-form" data-firma>Al enviarlo firmas tú y después tus alumnos: los <?= $nAlumnos ?> aceptados reciben un aviso y tienen 8 días. Quien no firme queda registrado sin firma. Quien se una con el plazo abierto también podrá firmar.</p>
  <div class="acciones-formulario"><button class="btn btn-primario" id="ac-enviar">Enviar a firma</button></div>
  </div>
</form>
<template id="t-rubro"><?php $fila(['', '', '']); ?></template>
<script>
(function(){
  var f=document.getElementById('f-ac'),c=document.getElementById('rubros'),s=document.getElementById('suma'),n=<?= $nAlumnos ?>;
  function sumar(){var t=0;c.querySelectorAll('[name="valor[]"]').forEach(function(i){t+=parseFloat(i.value.replace(',','.'))||0});t=Math.round(t*100)/100;s.textContent='Suma: '+t+' de 100';s.style.color=t===100?'var(--ok)':'var(--alerta)'}
  function modo(){var r=f.querySelector('[name=modo]:checked'),m=r?r.value:'';
    f.querySelectorAll('[data-para]').forEach(function(x){x.hidden=!m||x.dataset.para.split(' ').indexOf(m)<0;if(x.tagName==='FIELDSET')x.disabled=x.hidden});
    f.querySelector('[name=archivo]').accept=m==='libre'?'.pdf,.zip':'.pdf';f.querySelector('[data-firma]').hidden=m==='libre';
    var b=document.getElementById('ac-enviar');b.textContent=m==='libre'?'Publicar':'Enviar a firma';b.disabled=m!=='libre'&&!n;b.title=b.disabled?'Primero acepta alumnos en el grupo':''}
  document.getElementById('mas-rubro').onclick=function(){c.appendChild(document.getElementById('t-rubro').content.cloneNode(true));c.lastElementChild.querySelector('input').focus()};
  c.addEventListener('click',function(e){var b=e.target.closest('[data-quitar]');if(b){b.closest('.rb').remove();sumar()}});
  c.addEventListener('input',sumar);f.addEventListener('change',modo);sumar();modo();
})();
</script>
