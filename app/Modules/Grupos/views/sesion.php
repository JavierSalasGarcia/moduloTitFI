<?php /** @var array $g @var array $s @var array $alumnos @var array $presentes @var array $justificados */
use App\Core\Auth;
$sid = (int) $s['id']; ?>
<style>
.es-cam{position:relative;background:#101a13;border-radius:12px;overflow:hidden;aspect-ratio:4/3;max-height:60vh;margin:0 auto 10px}.es-cam video{width:100%;height:100%;object-fit:cover}
.es-cam::after{content:"";position:absolute;inset:16% 24%;border:3px solid #fff;border-radius:14px;opacity:.75;pointer-events:none}
.es-msg{min-height:58px;border-radius:10px;padding:10px 14px;background:var(--gris-bg);font-size:16px}.es-msg strong{display:block;font-size:18px}.es-msg.ok{background:#DCFCE7}.es-msg.ya{background:#FEF9C3}.es-msg.no{background:#FEE2E2}
.es-al{display:flex!important;align-items:center;gap:12px;padding:10px 4px;margin:0!important;border-bottom:1px solid var(--gris-100);font-weight:400!important;min-height:46px;cursor:pointer}.es-al input{width:22px;height:22px;margin:0}
.es-des{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:8px;align-items:stretch}.es-fl{font-size:22px;padding:0 14px}
.es-tarjeta{border:2px solid var(--gris-100);border-radius:14px;padding:14px 16px;background:#fff;display:flex;flex-direction:column;gap:8px;align-items:flex-start;min-height:150px}
.es-tarjeta.vista{border-color:var(--verde-700);background:#F0FDF4}.es-tt{margin:0;font-size:17px}.es-tarjeta .btn{margin-top:auto}
#es-barra{width:100%;margin:8px 0 4px;accent-color:var(--verde-700)}
.es-vistos{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:10px}
.es-chip{border:1px solid var(--verde-700);background:#DCFCE7;border-radius:999px;padding:6px 12px;font:inherit;font-size:14px;cursor:pointer;text-align:left}
</style>
<p><strong><?= e(date('d/m/Y', (int) strtotime($s['fecha']))) ?>, <?= e(substr($s['hora'], 0, 5)) ?> h</strong><?= $s['tema'] ? ' · ' . e($s['tema']) : '' ?> · <span id="es-total"><?= count($presentes) ?></span> de <?= count($alumnos) ?> presentes</p>
<?php // Tema visto: el profesor lo confirma eligiéndolo de la lista del programa (planeado contra ejecutado).
$clTemas = \App\Modules\Grupos\Services\Clases::temas((int) ($g['asignatura_id'] ?? 0));
$clVisto = \App\Modules\Grupos\Services\Clases::vistoEn($s);
$clPlan = \App\Modules\Grupos\Services\Clases::temasPlaneados($g, (string) $s['fecha']);
$clMarcados = $clVisto['actividad'] !== null ? $clVisto['temas'] : $clPlan;
$clAct = $clVisto['actividad'] ?? 'clase'; ?>
<section class="card" style="padding:18px;margin-bottom:16px;border-left:4px solid <?= $clVisto['actividad'] === null ? 'var(--oro)' : 'var(--verde-700)' ?>" id="tema">
  <h3 style="margin-top:0">¿Qué se vio en esta sesión? <?= $clVisto['actividad'] !== null ? '<span class="chip estado-resuelto">Confirmado</span>' : '<span class="chip estado-pendiente">Falta confirmar</span>' ?></h3>
  <form method="post" action="<?= url("herramientas/asistencia/$sid/tema") ?>" id="es-tema"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <div style="display:flex;gap:8px 18px;flex-wrap:wrap;margin-bottom:10px"><?php foreach (\App\Modules\Grupos\Services\Clases::ACTIVIDADES as $k => $txt): ?>
      <label style="display:flex;gap:8px;align-items:center;margin:0;font-weight:400"><input type="radio" name="actividad" value="<?= $k ?>"<?= $clAct === $k ? ' checked' : '' ?> style="width:20px;height:20px;margin:0"> <?= e($txt) ?></label><?php endforeach; ?></div>
    <div id="es-temas">
    <?php if (!$clTemas): ?><p class="texto-suave">Este grupo aún no tiene los temas del programa. <a href="<?= url('clases/' . (int) $g['id'] . '/planeacion') ?>">Elige la asignatura en la planeación</a> para poder marcar el tema.</p>
    <?php else: ?>
      <?php $clDatos = array_map(static fn(array $t): array => ['id' => (int) $t['id'], 'clave' => (string) $t['clave'], 'titulo' => (string) $t['titulo'], 'unidad' => 'Unidad ' . (int) $t['unidad'] . (($t['unidad_titulo'] ?? '') !== '' ? ' · ' . $t['unidad_titulo'] : ''),
          'plan' => in_array((int) $t['id'], $clPlan, true), 'visto' => in_array((int) $t['id'], $clMarcados, true)], $clTemas); ?>
      <p style="margin:0 0 8px"><?= $clPlan ? 'Ya viene marcado lo que tu planeación tiene para esta semana. Si viste otro tema, recórrelos con el deslizador y márcalo.' : 'Recorre los temas con el deslizador y marca el que viste.' ?></p>
      <div class="es-vistos" id="es-vistos" aria-live="polite"></div>
      <div id="es-campos"></div>
      <div class="es-des"><button type="button" class="btn es-fl" id="es-ant" aria-label="Tema anterior">‹</button>
        <div class="es-tarjeta" id="es-tarjeta"></div>
        <button type="button" class="btn es-fl" id="es-sig" aria-label="Tema siguiente">›</button></div>
      <input type="range" id="es-barra" min="0" max="<?= count($clDatos) - 1 ?>" step="1" value="0" aria-label="Recorrer los temas del programa">
      <script>
      (function(){
        var T=<?= json_js($clDatos) ?>,tar=document.getElementById('es-tarjeta'),barra=document.getElementById('es-barra'),vistos=document.getElementById('es-vistos'),campos=document.getElementById('es-campos'),i=0;
        T.forEach(function(t,k){if(t.visto&&!i)i=k});if(!T.some(function(t){return t.visto}))T.forEach(function(t,k){if(t.plan&&!i)i=k});
        function el(n,c,x){var e=document.createElement(n);if(c)e.className=c;if(x!==undefined)e.textContent=x;return e}
        function pintar(){
          var t=T[i];barra.value=i;tar.textContent='';tar.className='es-tarjeta'+(t.visto?' vista':'');
          tar.appendChild(el('small','texto-suave',t.unidad+' · tema '+(i+1)+' de '+T.length));
          var h=el('p','es-tt');h.appendChild(el('b','',t.clave));h.appendChild(document.createTextNode(' '+t.titulo));tar.appendChild(h);
          if(t.plan)tar.appendChild(el('span','chip estado-en_atencion','Planeado para esta semana'));
          var b=el('button','btn '+(t.visto?'':'btn-primario'),t.visto?'Quitar: no lo vi':'Marcar: lo vi');b.type='button';b.id='es-marcar';b.addEventListener('click',function(){t.visto=!t.visto;pintar()});tar.appendChild(b);
          vistos.textContent='';campos.textContent='';
          var m=T.filter(function(x){return x.visto});vistos.appendChild(el('strong','',m.length?'Visto en esta sesión:':'Aún no marcas ningún tema.'));
          m.forEach(function(x){var c=el('button','es-chip',x.clave+' '+x.titulo+'  ×');c.type='button';c.setAttribute('aria-label','Quitar '+x.clave+' '+x.titulo);c.addEventListener('click',function(){x.visto=false;pintar()});vistos.appendChild(c);
            var n=el('input');n.type='hidden';n.name='temas[]';n.value=x.id;campos.appendChild(n)});
        }
        function ir(k){i=Math.max(0,Math.min(T.length-1,k));pintar()}
        barra.addEventListener('input',function(){ir(+barra.value)});
        document.getElementById('es-ant').addEventListener('click',function(){ir(i-1)});
        document.getElementById('es-sig').addEventListener('click',function(){ir(i+1)});
        pintar();
      })();
      </script>
    <?php endif; ?>
    </div>
    <label style="margin-top:12px">Anotación <small class="texto-suave">(opcional): faltó tiempo, sobró, quedó pendiente un ejercicio…</small><input type="text" name="nota" maxlength="300" value="<?= e((string) ($s['nota'] ?? '')) ?>"></label>
    <div class="acciones-formulario"><button class="btn btn-primario"><?= $clVisto['actividad'] !== null ? 'Guardar cambio' : 'Confirmar' ?></button></div>
  </form>
</section>
<script>(function(){var f=document.getElementById('es-tema'),t=document.getElementById('es-temas');function v(){t.hidden=f.actividad.value!=='clase'}f.addEventListener('change',v);v()})();</script>
<div class="rejilla-2col">
<section class="card" style="padding:18px">
  <h3 style="margin-top:0">Escanear</h3>
  <div class="es-cam" hidden><video id="es-video" playsinline muted></video></div>
  <div class="es-msg" id="es-msg" role="status" aria-live="assertive">Abre la cámara y acerca el QR del alumno.</div>
  <p style="margin:10px 0"><button class="btn btn-primario btn-bloque" type="button" id="es-camara">Abrir la cámara</button></p>
  <form id="es-teclear" style="display:flex;gap:8px;align-items:end"><label style="flex:1;margin:0">O escribe el código impreso bajo el QR<input type="text" id="es-codigo" maxlength="16" autocomplete="off" autocapitalize="characters" style="text-transform:uppercase"></label><button class="btn">Registrar</button></form>
</section>
<section class="card" style="padding:18px">
  <h3 style="margin-top:0">Lista a mano</h3>
  <form method="post" action="<?= url("herramientas/asistencia/$sid/lista") ?>" id="es-lista"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <p><button class="btn btn-mini" type="button" id="es-todos">Marcar a todos</button></p>
    <?php foreach ($alumnos as $a): $u = (int) $a['usuario_id']; ?><label class="es-al"><input type="checkbox" name="presente[]" value="<?= $u ?>"<?= isset($presentes[$u]) ? ' checked' : '' ?>><span><?= e($a['nombre']) ?><?= isset($justificados[$u]) ? ' <span class="chip estado-en_atencion">Justificado</span>' : '' ?></span></label><?php endforeach; ?>
    <div class="acciones-formulario"><button class="btn btn-primario">Guardar lista</button></div>
  </form>
</section>
</div>
<form method="post" action="<?= url("herramientas/asistencia/$sid/eliminar") ?>" onsubmit="return confirm('¿Eliminar esta sesión y sus asistencias? No se puede deshacer.')"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn btn-peligro btn-mini">Eliminar esta sesión</button></form>
<script src="<?= url('assets/js/lector-qr.js') ?>?v=1"></script>
<script>
(function(){
  var URLQ=<?= json_js(url("herramientas/asistencia/$sid/escanear")) ?>,T=<?= json_js(Auth::csrfToken()) ?>,msg=document.getElementById('es-msg'),caja=document.querySelector('.es-cam'),bot=document.getElementById('es-camara'),cam=null,ultimo='',cuando=0,ocupado=false,audio=null;
  function decir(cl,t,sub){msg.className='es-msg '+cl;msg.textContent='';var b=document.createElement('strong');b.textContent=t;msg.appendChild(b);if(sub)msg.appendChild(document.createTextNode(sub))}
  function sonar(ok){try{audio=audio||new (window.AudioContext||window.webkitAudioContext)();var o=audio.createOscillator(),g=audio.createGain();o.frequency.value=ok?880:220;g.gain.value=.12;o.connect(g);g.connect(audio.destination);o.start();o.stop(audio.currentTime+(ok?.12:.3))}catch(e){}if(navigator.vibrate)navigator.vibrate(ok?80:[80,60,80])}
  function leer(c){
    c=c.toUpperCase().replace(/[^A-Z0-9]/g,'');if(!c||ocupado||(c===ultimo&&Date.now()-cuando<3500))return;
    ultimo=c;cuando=Date.now();ocupado=true;
    fetch(URLQ,{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json'},body:new URLSearchParams({_csrf:T,codigo:c})}).then(function(r){return r.json()}).then(function(r){
      decir(r.ok?(r.nuevo?'ok':'ya'):'no',r.nombre||r.mensaje,r.nombre?r.mensaje:'');sonar(r.ok);
      if(r.ok){document.getElementById('es-total').textContent=r.total;var i=r.usuario_id&&document.querySelector('#es-lista input[value="'+r.usuario_id+'"]');if(i)i.checked=true}
    }).catch(function(){decir('no','Sin conexión: no se registró. Vuelve a escanear.');sonar(false);ultimo=''}).then(function(){ocupado=false;cuando=Date.now()});
  }
  function cerrar(){if(cam)cam.detener();cam=null;caja.hidden=true;bot.textContent='Abrir la cámara'}
  bot.onclick=function(){if(cam){cerrar();return}caja.hidden=false;bot.textContent='Cerrar la cámara';decir('','Acerca el QR del alumno al recuadro.');cam=LectorQr.camara({video:document.getElementById('es-video'),alLeer:leer,alFallar:function(m){cerrar();decir('no',m)}})};
  document.getElementById('es-teclear').onsubmit=function(e){e.preventDefault();var i=document.getElementById('es-codigo');ultimo='';leer(i.value);i.value='';i.focus()};
  document.getElementById('es-todos').onclick=function(){document.querySelectorAll('#es-lista [type=checkbox]').forEach(function(i){i.checked=true})};
  window.addEventListener('pagehide',cerrar);
})();
</script>
