<?php /** @var array $v @var array $mia @var array $catalogo */
use App\Core\Auth;
use App\Modules\Grupos\Services\Clases;
use App\Modules\Grupos\Services\Disponibilidad;
$abierta = $v['abierta'];
$marcados = array_flip($mia['bloques']);
$bloques = Disponibilidad::bloques(); ?>
<style>
.dp-sec{padding:20px;margin-bottom:18px}.dp-sec h2{margin-top:0;font-size:18px}
.dp-asig{display:flex;gap:12px;align-items:center;flex-wrap:wrap;padding:10px 0;border-bottom:1px solid var(--gris-100)}.dp-asig>span:first-child{flex:1 1 240px}
.dp-asig label{display:flex;gap:8px;align-items:center;margin:0;font-weight:400}.dp-asig input[type=checkbox]{width:20px;height:20px;margin:0}
.dp-tabla{border-collapse:separate;border-spacing:4px;width:100%;table-layout:fixed}.dp-tabla th{font-size:13px;font-weight:600;text-align:center;padding:4px}
.dp-tabla td{padding:0}.dp-b{display:block;margin:0}.dp-b input{position:absolute;opacity:0}.dp-b span{display:block;text-align:center;padding:12px 2px;white-space:nowrap;border:1px solid var(--gris-100);border-radius:8px;cursor:pointer;background:#fff;font-size:13px}
.dp-b input:checked+span{background:var(--verde-700);border-color:var(--verde-700);color:#fff;font-weight:600}.dp-b input:focus-visible+span{outline:3px solid var(--oro);outline-offset:1px}
.dp-no{background:var(--gris-bg);border-radius:8px;height:100%}
</style>
<p><a href="<?= url('herramientas/asistencias') ?>#disponibilidad">← Mis grupos</a></p>
<?php if (!$abierta && !$mia['enviado_en']): ?>
  <section class="card dp-sec"><p style="margin:0">Por ahora no está abierto el registro de disponibilidad para <?= e($v['periodo']) ?>. La Subdirección Académica avisará cuando se abra.</p></section>
<?php else: ?>
<p>Semestre <strong><?= e($v['periodo']) ?></strong>. <?= $abierta ? 'Puedes llenarla o cambiarla hasta el <strong>' . e(date('d/m/Y', (int) strtotime($v['hasta']))) . '</strong>.' : 'El registro ya cerró; esto fue lo que enviaste.' ?></p>
<form method="post" action="<?= url('clases/disponibilidad') ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
<fieldset<?= $abierta ? '' : ' disabled' ?> style="border:0;padding:0;margin:0">
<section class="card dp-sec">
  <h2>1. Asignaturas que puedes impartir</h2>
  <?php if ($abierta): ?>
  <div style="display:flex;gap:8px;align-items:end;flex-wrap:wrap"><label style="flex:1 1 300px;margin:0">Busca la asignatura y agrégala
    <select id="dp-catalogo"><option value="">Escribe el nombre de la asignatura…</option><?php foreach ($catalogo as $a): ?><option value="<?= (int) $a['id'] ?>"><?= e($a['nombre'] . ' — ' . $a['siglas'] . ' ' . $a['anio']) ?></option><?php endforeach; ?></select></label>
    <button class="btn btn-primario" type="button" id="dp-agregar">Agregar</button></div>
  <?php endif; ?>
  <div id="dp-lista" style="margin-top:10px">
    <?php foreach ($mia['asignaturas'] as $a): ?>
    <div class="dp-asig"><span><?= e($a['nombre']) ?> <span class="texto-suave">— <?= e($a['siglas'] . ' ' . $a['anio']) ?></span><input type="hidden" name="asignaturas[]" value="<?= (int) $a['id'] ?>"></span>
      <label><input type="checkbox" name="definitividad[]" value="<?= (int) $a['id'] ?>"<?= (int) $a['definitividad'] ? ' checked' : '' ?>> Tengo definitividad</label>
      <button class="btn btn-mini" type="button" data-quitar aria-label="Quitar <?= e($a['nombre']) ?>">Quitar</button></div>
    <?php endforeach; ?>
  </div>
  <p class="texto-suave" id="dp-vacia"<?= $mia['asignaturas'] ? ' hidden' : '' ?>>Todavía no agregas asignaturas.</p>
</section>
<section class="card dp-sec">
  <h2>2. Horarios en que estás disponible</h2>
  <p class="texto-suave" style="margin-top:0">Toca cada bloque de dos horas en que puedes dar clase; queda en verde. Cada cuadro dice de qué hora a qué hora (7–9 es de 7 a 9 de la mañana; 19–21, de 7 a 9 de la noche). El sábado solo hay clases hasta las 15 h.</p>
  <div><table class="dp-tabla" data-no-tools data-no-cards><thead><tr><?php foreach (Clases::DIAS as $d): ?><th><abbr title="<?= $d ?>" style="text-decoration:none"><?= mb_substr($d, 0, 3) ?></abbr></th><?php endforeach; ?></tr></thead><tbody>
  <?php foreach (Disponibilidad::HORAS as $h): ?><tr>
    <?php foreach (Clases::DIAS as $n => $d): $k = $n . '-' . sprintf('%02d', $h); ?><td><?php if (isset($bloques[$k])): ?><label class="dp-b"><input type="checkbox" name="bloques[]" value="<?= $k ?>"<?= isset($marcados[$k]) ? ' checked' : '' ?> aria-label="<?= $d ?> de <?= $h ?> a <?= $h + 2 ?> horas"><span><?= $h ?>–<?= $h + 2 ?></span></label><?php else: ?><div class="dp-no" aria-hidden="true">&nbsp;</div><?php endif; ?></td><?php endforeach; ?></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <p class="flash flash-alerta" role="status" id="dp-demanda" hidden>Solo marcaste horarios de 7 a 13 h, que son los de <strong>mayor demanda</strong>. Te recomendamos seleccionar más horas de disponibilidad para que sea más fácil asignarte grupos.</p>
  <label style="margin-top:12px">Observaciones (opcional)<input type="text" name="observaciones" maxlength="500" value="<?= e($mia['observaciones']) ?>" placeholder="Por ejemplo: los jueves solo puedo después de las 11 h"></label>
</section>
<?php if ($abierta): ?><div class="acciones-formulario"><button class="btn btn-primario"><?= $mia['enviado_en'] ? 'Guardar cambios' : 'Enviar mi disponibilidad' ?></button></div><?php endif; ?>
</fieldset>
</form>
<script>
(function(){
  var lista=document.getElementById('dp-lista'),vacia=document.getElementById('dp-vacia'),cat=document.getElementById('dp-catalogo'),aviso=document.getElementById('dp-demanda');
  function estado(){vacia.hidden=!!lista.children.length}
  lista.addEventListener('click',function(e){var b=e.target.closest('[data-quitar]');if(b){b.closest('.dp-asig').remove();estado()}});
  var bot=document.getElementById('dp-agregar');
  if(bot)bot.onclick=function(){
    var o=cat.options[cat.selectedIndex];if(!o||!o.value)return;
    if(!lista.querySelector('input[name="asignaturas[]"][value="'+o.value+'"]')){
      var f=document.createElement('div');f.className='dp-asig';var p=o.textContent.split(' — ');
      var s=document.createElement('span');s.textContent=p[0]+' ';var m=document.createElement('span');m.className='texto-suave';m.textContent='— '+(p[1]||'');s.appendChild(m);
      var h=document.createElement('input');h.type='hidden';h.name='asignaturas[]';h.value=o.value;s.appendChild(h);
      var l=document.createElement('label'),c=document.createElement('input');c.type='checkbox';c.name='definitividad[]';c.value=o.value;l.appendChild(c);l.appendChild(document.createTextNode(' Tengo definitividad'));
      var q=document.createElement('button');q.type='button';q.className='btn btn-mini';q.setAttribute('data-quitar','');q.textContent='Quitar';
      f.appendChild(s);f.appendChild(l);f.appendChild(q);lista.appendChild(f);
    }
    cat.value='';cat.dispatchEvent(new Event('change'));estado();
  };
  function demanda(){var m=[].slice.call(document.querySelectorAll('input[name="bloques[]"]:checked')).map(function(i){return +i.value.split('-')[1]});
    aviso.hidden=!(m.length&&m.every(function(h){return h<13}))}
  document.querySelectorAll('input[name="bloques[]"]').forEach(function(i){i.addEventListener('change',demanda)});demanda();
})();
</script>
<?php endif; ?>
