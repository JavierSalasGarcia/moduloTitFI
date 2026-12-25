<?php /** @var array $g @var ?array $asignatura @var array $temas @var array $horario @var array $programa @var array $planes @var ?array $reporte */
use App\Core\Auth;
use App\Modules\Grupos\Services\Clases;
$id = (int) $g['id'];
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$plan = $programa['planeacion'];
$ex = $programa['examenes'];
$mapa = $programa['mapa'];
$origen = ['propia' => 'Esta es tu planeación.', 'facultad' => 'Esta es la planeación que propone la Facultad. Si la cambias y guardas, se crea la tuya; la de la Facultad y la de otros profesores no se tocan.',
    'reparto' => 'Esta asignatura aún no tiene planeación de la Facultad: repartimos los temas por partes iguales para que tengas de dónde empezar.'][$plan['origen']];
$estados = ['a tiempo' => 'estado-resuelto', 'adelantado' => 'estado-en_atencion', 'atrasado' => 'estado-pendiente', 'no visto' => 'estado-cerrado', 'pendiente' => '', 'sin planear' => ''];
?>
<style>
.pl-sec{padding:20px;margin-bottom:18px}.pl-sec>h2{margin-top:0;font-size:18px}.pl-paso{border-left:4px solid var(--oro);}
.pl-ex{background:#FEF9C3;border-radius:6px;padding:2px 8px;font-weight:600;display:inline-block}
.pl-hor{display:grid;grid-template-columns:1.3fr 1fr 1fr;gap:8px;margin-bottom:8px}
@media(max-width:620px){.pl-hor{grid-template-columns:1fr 1fr 1fr}}
.pl-des{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:10px;align-items:center;margin-bottom:10px}.pl-fl{font-size:22px;padding:4px 14px}
#pl-barra{width:100%;accent-color:var(--verde-700)}
.pl-tablero{display:flex;gap:10px;overflow-x:auto;padding:4px 2px 12px;align-items:stretch;scroll-snap-type:x proximity}
.pl-col{flex:0 0 250px;scroll-snap-align:start;display:flex;flex-direction:column;gap:8px;border:2px solid var(--gris-100);border-radius:14px;padding:10px;background:var(--gris-bg);min-height:230px}
.pl-col-c{display:flex;flex-direction:column;padding:2px 4px 6px;border-bottom:1px solid var(--gris-100)}.pl-col-c strong{color:var(--verde-900)}.pl-col-c span{font-size:13px;color:var(--gris-600,#555)}
.pl-col.hoy{border-color:var(--oro,#b08d2e)}.pl-col.pl-t-examen{background:#FEF9C3}.pl-col.pl-t-libre{opacity:.75}.pl-col.pl-fuera{background:#FEE2E2;border-color:#F87171}
.pl-col.sobre{border-color:var(--verde-700);background:#DCFCE7;box-shadow:0 0 0 3px rgba(46,107,68,.18)}
.pl-vacia{margin:auto 0;text-align:center;color:var(--gris-600,#555);border:2px dashed var(--gris-100);border-radius:10px;padding:18px 8px;font-size:14px}
.pl-tar{position:relative;background:#fff;border:1px solid var(--gris-100);border-radius:10px;padding:9px 10px 9px 30px;cursor:grab;user-select:none;box-shadow:0 1px 2px rgba(0,0,0,.06);font-size:14px}
.pl-tar b{color:var(--verde-900)}.pl-tar.sigue{cursor:default;opacity:.6;padding-left:10px;border-style:dashed}.pl-tar.sigue .pl-asa{display:none}
.pl-tar.elegida{border-color:var(--verde-700);background:#DCFCE7;box-shadow:0 0 0 3px rgba(46,107,68,.18)}.pl-tar.yendo{opacity:.35}
.pl-asa{position:absolute;left:4px;top:6px;width:24px;height:32px;display:flex;align-items:center;justify-content:center;color:var(--gris-600,#555);font-size:18px;touch-action:none;cursor:grab}
.pl-tar-p{display:flex;gap:8px;align-items:center;margin-top:8px;font-size:13px}.pl-tar-p .btn{min-width:32px;height:30px;padding:0;margin:0;display:inline-flex;align-items:center;justify-content:center}
.pl-fant{position:fixed;z-index:1000;pointer-events:none;transform:rotate(2deg);box-shadow:0 10px 24px rgba(0,0,0,.25);opacity:.95}
.pl-barra-acc{display:flex;gap:8px;flex-wrap:wrap;margin-top:4px}.pl-aqui{width:100%;margin:0}.pl-elegido{background:#DCFCE7;border:1px solid var(--verde-700);border-radius:10px;padding:8px 12px;margin:0 0 10px}
.pl-clases{display:flex;gap:8px;flex-wrap:wrap;margin-top:6px}.pl-clase{margin:0!important;font-weight:400!important;cursor:pointer}.pl-clase input{position:absolute;opacity:0}
.pl-clase span{display:block;border:1px solid var(--gris-100);border-radius:999px;padding:7px 14px;background:#fff}.pl-clase input:checked+span{background:#DCFCE7;border-color:var(--verde-700);font-weight:600}.pl-clase input:focus-visible+span{outline:2px solid var(--verde-700)}
@media(max-width:620px){.pl-col{flex-basis:44vw;padding:6px;min-height:200px}.pl-tablero{gap:6px}.pl-tar{font-size:13px;padding:8px 6px 8px 26px}.pl-asa{left:1px}.pl-tar-p{gap:4px;font-size:12px}.pl-col-c span{font-size:12px}.pl-vacia{padding:12px 4px;font-size:13px}}
</style>
<p><strong><?= e($g['materia']) ?></strong> · Grupo <?= e($g['grupo']) ?> · <?= e($g['periodo']) ?><?= (int) $g['profesor_id'] !== Auth::id() ? ' · ' . e($g['profesor']) : '' ?><?= $horario ? '<br><span class="texto-suave">' . e(Clases::horarioTexto($horario)) . '</span>' : '' ?></p>

<?php if (!$asignatura): ?>
<section class="card pl-sec pl-paso" id="asignatura">
  <h2>Paso 1 de 2 · Elige tu asignatura</h2>
  <p>Al elegirla se cargan solos los temas del programa de estudios, ya repartidos por semana. Después podrás moverlos.</p>
  <form method="post" action="<?= url("clases/$id/asignatura") ?>" class="formulario"><?= $csrf ?>
    <div class="form-rejilla">
      <label>Carrera<select id="pl-carrera" required data-sin-filtro><option value="">Elige la carrera…</option></select></label>
      <label>Plan de estudios<select id="pl-plan" required data-sin-filtro disabled><option value="">Primero la carrera…</option></select></label>
      <label>Asignatura<select name="asignatura_id" id="pl-asignatura" required disabled><option value="">Primero el plan…</option></select></label>
    </div>
    <div class="acciones-formulario"><button class="btn btn-primario">Cargar los temas del programa</button></div>
  </form>
</section>
<script>
(function(){
  var P=<?= json_js($planes) ?>,c=document.getElementById('pl-carrera'),p=document.getElementById('pl-plan'),a=document.getElementById('pl-asignatura'),sig=<?= json_js((string) $g['programa']) ?>;
  function op(s,v,t){var o=document.createElement('option');o.value=v;o.textContent=t;s.appendChild(o)}
  function vaciar(s,t){s.innerHTML='';op(s,'',t)}
  var vistas={};P.forEach(function(x){if(!vistas[x.siglas]){vistas[x.siglas]=1;op(c,x.siglas,x.programa)}});
  c.onchange=function(){vaciar(p,'Elige el plan…');vaciar(a,'Primero el plan…');a.disabled=true;a.dispatchEvent(new Event('change'));
    P.filter(function(x){return x.siglas===c.value}).forEach(function(x){op(p,x.id,'Plan '+x.anio+(x.vigente?' (vigente)':''))});p.disabled=!c.value;
    if(p.options.length===2){p.selectedIndex=1;p.onchange()}};
  p.onchange=function(){vaciar(a,'Elige la asignatura…');var x=P.filter(function(y){return String(y.id)===p.value})[0];
    (x?x.asignaturas:[]).forEach(function(m){op(a,m.id,m.nombre+(m.temas?'':' (sin temas cargados)'))});a.disabled=!x;a.dispatchEvent(new Event('change'))};
  if(vistas[sig]){c.value=sig;c.onchange()}
})();
</script>
<?php else: ?>

<?php if (!$horario): ?>
<section class="card pl-sec pl-paso" id="horario">
  <h2>Paso 2 de 2 · Captura tu horario de clase</h2>
  <p>Con tus días y horas calculamos en qué fecha cae cada tema, sin contar días festivos ni vacaciones.</p>
  <?php $filasHorario = array_fill(0, 3, ['dia' => 0, 'inicio' => '', 'fin' => '', 'salon' => '']); require __DIR__ . '/_horario.php'; ?>
</section>
<?php endif; ?>

<?php
// Deslizador de la planeación: una celda por semana del calendario (de clase, de parcial o libre), en orden.
$plInv = array_flip($mapa['tema']);
$plCeldas = [];
foreach ($programa['filas'] as $n => $f) {
    if ($n >= 1000) { continue; }
    $k = $plInv[$n] ?? null;
    $plCeldas[] = ['k' => $f['examen'] ? null : $k, 'tipo' => $f['examen'] ? 'examen' : ($k !== null ? 'clase' : 'libre'), 'fechas' => (string) $f['fechas'],
        'examen' => $f['examen'] ? Clases::EXAMENES[$f['examen']] . ($mapa['parciales'][$f['examen']]['fijado'] ? ': ' . Clases::momento($mapa['parciales'][$f['examen']]['fecha'], $mapa['parciales'][$f['examen']]['hora']) : ' (fecha por fijar)') : ''];
}
// Solo las semanas del calendario escolar, de la primera a la última de clases; sin calendario cargado, las semanas van sin fechas.
while ($plCeldas && $plCeldas[0]['tipo'] === 'libre') { array_shift($plCeldas); }
while ($plCeldas && $plCeldas[count($plCeldas) - 1]['tipo'] === 'libre') { array_pop($plCeldas); }
if (!$mapa['tema']) {
    for ($k = 1; $k <= Clases::SEMANAS; $k++) { $plCeldas[] = ['k' => $k, 'tipo' => 'clase', 'fechas' => '', 'examen' => '']; }
}
$plTemas = [];
foreach ($temas as $t) {
    $p = $plan['temas'][(int) $t['id']] ?? ['semana' => 1, 'hasta' => 1];
    $plTemas[] = ['id' => (int) $t['id'], 'clave' => (string) $t['clave'], 'titulo' => (string) $t['titulo'], 'unidad' => (int) $t['unidad'], 's' => (int) $p['semana'], 'h' => (int) $p['hasta']];
}
$plFin = $mapa['semanas'] ? Clases::momento((string) end($mapa['semanas'])['fin'], null) : '';
$plHoy = null;
foreach ($mapa['semanas'] as $n => $sm) { if (date('Y-m-d') >= $sm['lunes'] && date('Y-m-d') <= $sm['fin']) { $plHoy = $n; } }
?>
<section class="card pl-sec" id="planeacion">
  <h2>Temas por semana</h2>
  <p class="texto-suave" style="margin-top:0"><?= e($asignatura['nombre']) ?> · <?= e($asignatura['siglas']) ?>, plan <?= (int) $asignatura['anio'] ?>. <?= e($origen) ?></p>
  <?php if (!$temas): ?><p class="flash flash-alerta" role="note">El programa de esta asignatura todavía no tiene sus temas cargados. Avisa a la Subdirección Académica para que los agregue.</p>
  <?php else: ?>
  <p class="flash flash-alerta" id="pl-aviso" role="alert" hidden></p>
  <form method="post" action="<?= url("clases/$id/planeacion") ?>" id="pl-form"><?= $csrf ?>
    <div id="pl-campos"></div>
    <p class="pl-elegido" id="pl-elegido" role="status" hidden></p>
    <div class="pl-des">
      <button type="button" class="btn pl-fl" id="pl-ant" aria-label="Semana anterior">‹</button>
      <input type="range" id="pl-barra" min="0" max="<?= max(0, count($plCeldas) - 1) ?>" step="1" value="0" aria-label="Recorrer las semanas">
      <button type="button" class="btn pl-fl" id="pl-sig" aria-label="Semana siguiente">›</button>
    </div>
    <div class="pl-tablero" id="pl-tablero" aria-label="Temas por semana"></div>
    <div class="pl-barra-acc"><button type="button" class="btn" id="pl-deshacer" disabled>Deshacer</button><button type="button" class="btn" id="pl-restablecer" disabled>Restablecer</button></div>
    <div class="pl-guardar" id="pl-guardar" hidden><span>Cambiaste tu planeación.</span><button class="btn btn-primario">Guardar mi planeación</button></div>
  </form>
  <p class="texto-suave" style="margin:12px 0 0">Cada columna es una semana de clases. <strong>Arrastra un tema a la semana en que lo vas a ver</strong> (en el celular, tómalo del asa ⠿). También puedes tocar el tema y después «Pasar aquí» en la semana. Con «−» y «+» eliges cuántas semanas dura. «Deshacer» regresa el último cambio y «Restablecer» deja todo como estaba antes de tus cambios sin guardar.<?= $mapa['semanas'] ? ' Las fechas ya descuentan días festivos y vacaciones.' : ' El calendario escolar de ' . e($g['periodo']) . ' todavía no está cargado, por eso no hay fechas.' ?></p>
  <?php if ($plan['origen'] === 'propia'): ?>
  <form method="post" action="<?= url("clases/$id/planeacion/restaurar") ?>" style="margin-top:10px"><?= $csrf ?><button class="btn btn-mini" data-confirmar="¿Descartar tu planeación y volver a la de la Facultad? Se pierden tus cambios.">Volver a la planeación de la Facultad</button></form>
  <?php endif; ?>
  <?php endif; ?>
</section>
<?php if ($temas): ?>
<script>
(function(){
  var C=<?= json_js($plCeldas) ?>,T=<?= json_js($plTemas) ?>,ULT=<?= (int) ($mapa['tema'] ? max(array_keys($mapa['tema'])) : 0) ?>,FIN=<?= json_js($plFin) ?>,HOY=<?= json_js($plHoy !== null ? array_search($plHoy, array_keys(array_filter($programa['filas'], static fn($f, $n) => $n < 1000, ARRAY_FILTER_USE_BOTH)), true) : false) ?>,MAX=ULT||<?= (int) Clases::SEMANAS ?>;
  var tab=document.getElementById('pl-tablero'),barra=document.getElementById('pl-barra'),campos=document.getElementById('pl-campos'),guardar=document.getElementById('pl-guardar'),aviso=document.getElementById('pl-aviso'),ayuda=document.getElementById('pl-elegido'),cambio=false,elegido=null,arr=null;
  function el(t,c,x){var e=document.createElement(t);if(c)e.className=c;if(x!==undefined)e.textContent=x;return e}
  function inputs(){campos.textContent='';T.forEach(function(t){[['semana',t.s],['hasta',t.h]].forEach(function(p){var i=el('input');i.type='hidden';i.name=p[0]+'['+t.id+']';i.value=p[1];campos.appendChild(i)})})}
  function avisar(){var f=T.filter(function(x){return x.h>MAX});aviso.hidden=!f.length;
    if(f.length)aviso.textContent=(f.length===1?'1 tema se pasa':f.length+' temas se pasan')+' del último día de clases'+(FIN?' ('+FIN+')':'')+'. Están en la columna «Sin acomodar», al final: arrástralos a una semana.'}
  var INI=JSON.stringify(T.map(function(t){return [t.s,t.h]})),pila=[],bd=document.getElementById('pl-deshacer'),br=document.getElementById('pl-restablecer');
  function foto(){return JSON.stringify(T.map(function(t){return [t.s,t.h]}))}
  function poner(f){JSON.parse(f).forEach(function(p,i){T[i].s=p[0];T[i].h=p[1]});elegido=null;estado();pintar()}
  function antes(){pila.push(foto())}                               // se llama antes de cada cambio
  function estado(){cambio=foto()!==INI;guardar.hidden=!cambio;bd.disabled=!pila.length;br.disabled=!cambio;inputs();avisar()}
  bd.addEventListener('click',function(){if(pila.length)poner(pila.pop())});
  br.addEventListener('click',function(){if(foto()!==INI){antes();poner(INI)}});
  function marcar(){estado()}
  function mover(t,k){antes();var d=Math.min(t.h,MAX)-Math.min(t.s,MAX);t.s=k;t.h=Math.min(MAX,k+Math.max(0,d));elegido=null;marcar();pintar()}
  function tarjeta(t,k){
    var d=t.h-t.s+1,sigue=k!==null&&k>t.s,c=el('div','pl-tar'+(sigue?' sigue':'')+(elegido===t?' elegida':''));c.dataset.id=t.id;
    var asa=el('span','pl-asa','⠿');asa.setAttribute('aria-hidden','true');c.appendChild(asa);
    var tx=el('div','pl-tar-t');tx.appendChild(el('b','',t.clave));tx.appendChild(document.createTextNode(' '+t.titulo));c.appendChild(tx);
    if(sigue){c.appendChild(el('small','texto-suave','Continúa de la semana '+t.s));return c}
    var pie=el('div','pl-tar-p'),me=el('button','btn btn-mini','−'),ma=el('button','btn btn-mini','+');me.type=ma.type='button';
    me.setAttribute('aria-label','Que el tema '+t.clave+' dure una semana menos');ma.setAttribute('aria-label','Que el tema '+t.clave+' dure una semana más');
    me.disabled=d<=1;ma.disabled=t.h>=MAX||t.s>MAX;
    me.addEventListener('click',function(){antes();t.h--;marcar();pintar()});ma.addEventListener('click',function(){antes();t.h++;marcar();pintar()});
    pie.appendChild(me);pie.appendChild(el('span','',d===1?'1 semana':d+' semanas'));pie.appendChild(ma);c.appendChild(pie);
    c.addEventListener('pointerdown',function(e){if(e.target.closest('button'))return;if(e.pointerType!=='mouse'&&!e.target.closest('.pl-asa'))return;empezar(e,t,c)});
    c.addEventListener('click',function(e){if(e.target.closest('button')||arr&&arr.movio)return;elegido=elegido===t?null:t;pintar()});
    c.tabIndex=0;c.addEventListener('keydown',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();elegido=elegido===t?null:t;pintar()}});
    return c;
  }
  function pintar(){
    var x=tab.scrollLeft;tab.textContent='';
    C.forEach(function(c,i){
      var col=el('div','pl-col pl-t-'+c.tipo+(i===HOY?' hoy':''));col.dataset.i=i;if(c.tipo==='clase')col.dataset.k=c.k;
      var cab=el('div','pl-col-c');cab.appendChild(el('strong','',c.tipo==='examen'?'Semana de parcial':(c.tipo==='libre'?'Sin clase':'Semana '+c.k)));cab.appendChild(el('span','',c.fechas+(i===HOY?' · esta semana':'')));col.appendChild(cab);
      if(c.tipo==='examen'){col.appendChild(el('p','pl-ex',c.examen));col.appendChild(el('p','texto-suave','Parcial y su revisión. No lleva temas.'))}
      else if(c.tipo==='clase'){
        if(elegido&&elegido.s!==c.k){var b=el('button','btn btn-primario pl-aqui','Pasar aquí');b.type='button';b.addEventListener('click',function(){mover(elegido,c.k)});col.appendChild(b)}
        var L=T.filter(function(t){return t.s<=c.k&&c.k<=t.h});L.forEach(function(t){col.appendChild(tarjeta(t,c.k))});
        if(!L.length)col.appendChild(el('p','pl-vacia','Arrastra aquí un tema'))}
      tab.appendChild(col)});
    var fuera=T.filter(function(t){return t.s>MAX});
    if(fuera.length){var col=el('div','pl-col pl-fuera');col.appendChild(el('div','pl-col-c')).appendChild(el('strong','','Sin acomodar'));col.appendChild(el('p','texto-suave','Se pasan del último día de clases. Arrástralos a una semana.'));fuera.forEach(function(t){col.appendChild(tarjeta(t,null))});tab.appendChild(col)}
    tab.scrollLeft=x;ayuda.hidden=!elegido;if(elegido)ayuda.textContent='Elegiste «'+elegido.clave+' '+elegido.titulo+'». Ve a la semana que quieras y presiona «Pasar aquí», o toca el tema otra vez para soltarlo.';
  }
  // Arrastre con ratón o con el dedo (desde el asa ⠿): la tarjeta sigue al puntero y se suelta sobre la columna de una semana.
  function colEn(x,y){var e=document.elementFromPoint(x,y);e=e&&e.closest('.pl-col');return e&&e.dataset.k?e:null}
  function empezar(e,t,c){arr={t:t,c:c,x:e.clientX,y:e.clientY,movio:false,fant:null,dir:0};c.setPointerCapture(e.pointerId);
    c.addEventListener('pointermove',seguir);c.addEventListener('pointerup',soltar);c.addEventListener('pointercancel',soltar);if(e.pointerType!=='mouse')e.preventDefault()}
  function seguir(e){if(!arr)return;
    if(!arr.movio){if(Math.abs(e.clientX-arr.x)+Math.abs(e.clientY-arr.y)<8)return;arr.movio=true;var r=arr.c.getBoundingClientRect();arr.fant=arr.c.cloneNode(true);arr.fant.className='pl-tar pl-fant';arr.fant.style.width=r.width+'px';document.body.appendChild(arr.fant);arr.c.classList.add('yendo');
      arr.reloj=setInterval(function(){if(arr&&arr.dir)tab.scrollLeft+=arr.dir*14},16)}
    arr.fant.style.left=(e.clientX-20)+'px';arr.fant.style.top=(e.clientY-18)+'px';
    var r=tab.getBoundingClientRect();arr.dir=e.clientX<r.left+50?-1:(e.clientX>r.right-50?1:0);
    tab.querySelectorAll('.pl-col.sobre').forEach(function(x){x.classList.remove('sobre')});var col=colEn(e.clientX,e.clientY);if(col)col.classList.add('sobre')}
  function soltar(e){if(!arr)return;var a=arr;a.c.removeEventListener('pointermove',seguir);a.c.removeEventListener('pointerup',soltar);a.c.removeEventListener('pointercancel',soltar);clearInterval(a.reloj);
    if(a.fant)a.fant.remove();a.c.classList.remove('yendo');var col=a.movio&&e.type==='pointerup'?colEn(e.clientX,e.clientY):null;
    setTimeout(function(){arr=null},0);
    if(col&&+col.dataset.k!==a.t.s){mover(a.t,+col.dataset.k)}else if(a.movio){pintar()}}
  function ancho(){var c=tab.querySelector('.pl-col');return c?c.getBoundingClientRect().width+10:1}
  function ir(i){tab.scrollTo({left:Math.max(0,i)*ancho(),behavior:'smooth'})}
  barra.addEventListener('input',function(){tab.scrollLeft=(+barra.value)*ancho()});
  tab.addEventListener('scroll',function(){barra.value=Math.round(tab.scrollLeft/ancho())});
  document.getElementById('pl-ant').addEventListener('click',function(){ir(Math.round(tab.scrollLeft/ancho())-1)});
  document.getElementById('pl-sig').addEventListener('click',function(){ir(Math.round(tab.scrollLeft/ancho())+1)});
  window.addEventListener('beforeunload',function(e){if(cambio){e.preventDefault();e.returnValue=''}});
  document.getElementById('pl-form').addEventListener('submit',function(){cambio=false});
  inputs();avisar();pintar();if(HOY!==false)tab.scrollLeft=HOY*ancho();
})();
</script>
<?php endif; ?>

<section class="card pl-sec" id="examenes">
  <h2>Exámenes</h2>
  <p class="texto-suave" style="margin-top:0">Elige en cuál de tus clases aplicarás cada parcial, dentro del periodo que marca el calendario escolar. Cada vez que guardes o cambies una fecha, tus alumnos reciben un aviso en Traza y la ven en su calendario.</p>
  <?php foreach (Clases::PARCIALES as $tipo): $x = $mapa['parciales'][$tipo]; $clases = Clases::clasesParaExamen($g, $tipo); $sel = $x['fecha'] !== null && $x['hora'] !== null ? $x['fecha'] . '|' . $x['hora'] : ''; ?>
  <form method="post" action="<?= url("clases/$id/examen") ?>" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-bottom:12px"><?= $csrf ?><input type="hidden" name="tipo" value="<?= $tipo ?>">
    <div style="flex:1 1 100%"><strong><?= e(Clases::EXAMENES[$tipo]) ?></strong> <span class="texto-suave"><?= $x['periodo'] ? '(periodo oficial: ' . e(Clases::rango($x['periodo'][0], $x['periodo'][count($x['periodo']) - 1])) . ')' : '' ?><?= $x['fijado'] ? '' : ' · sin fijar' ?></span>
      <div class="pl-clases" role="radiogroup" aria-label="Clase en que aplicas el <?= e(mb_strtolower(Clases::EXAMENES[$tipo])) ?>"><?php foreach ($clases as $k => $txt): ?><label class="pl-clase"><input type="radio" name="clase" value="<?= e($k) ?>" required<?= $k === $sel ? ' checked' : '' ?>><span><?= e($txt) ?></span></label><?php endforeach; ?></div></div>
    <button class="btn <?= $x['fijado'] ? '' : 'btn-primario' ?>"<?= $clases ? '' : ' disabled' ?>><?= $x['fijado'] ? 'Cambiar fecha y avisar' : 'Fijar fecha y avisar' ?></button>
  </form>
  <?php endforeach; ?>
  <?php if (!$horario): ?><p class="flash flash-alerta" role="note">Para fijar los parciales primero captura el horario del grupo.</p><?php endif; ?>
  <h3 style="font-size:15px;margin-bottom:6px">Ordinario, extraordinario y título de suficiencia</h3>
  <p class="texto-suave" style="margin-top:0">Estas fechas las publica la Subdirección Académica: son las mismas para todos los grupos de la asignatura.</p>
  <ul style="margin:0;padding-left:18px"><?php foreach (array_diff(array_keys(Clases::EXAMENES), Clases::PARCIALES) as $tipo): $x = $ex[$tipo] ?? null; ?>
    <li><strong><?= e(Clases::EXAMENES[$tipo]) ?>:</strong> <?= $x ? e(Clases::momento((string) $x['fecha'], (string) $x['hora']) . ($x['salon'] !== '' ? ', ' . $x['salon'] : '')) : '<span class="texto-suave">por publicarse</span>' ?></li><?php endforeach; ?></ul>
</section>
<?php if ($temas): ?>
<section class="card pl-sec" id="avance">
  <h2>Planeado contra lo que has visto</h2>
  <p class="texto-suave" style="margin-top:0">Se llena solo cada vez que pasas lista y confirmas el tema. Sesiones registradas: <?= (int) $reporte['sesiones']['total'] ?><?= $reporte['sesiones']['sin_confirmar'] ? ' (' . (int) $reporte['sesiones']['sin_confirmar'] . ' sin confirmar tema)' : '' ?>.</p>
  <details><summary style="cursor:pointer;font-weight:600;padding:6px 0">Ver el avance tema por tema</summary>
  <div class="tabla-contenedor"><table class="tabla" data-no-tools data-no-cards><thead><tr><th>Tema</th><th>Planeado</th><th>Visto</th><th>Resultado</th></tr></thead><tbody>
  <?php foreach ($reporte['temas'] as $t): ?><tr><td><?= e($t['clave'] . ' ' . $t['titulo']) ?></td><td><?= e($t['planeado']) ?></td><td><?= e($t['visto']) ?></td><td><?= $estados[$t['estado']] !== '' ? '<span class="chip ' . $estados[$t['estado']] . '">' . e(ucfirst($t['estado'])) . '</span>' : '<span class="texto-suave">' . e(ucfirst($t['estado'])) . '</span>' ?></td></tr><?php endforeach; ?>
  </tbody></table></div></details>
  <p style="margin-bottom:0"><a class="btn" href="<?= url("clases/$id/reporte") ?>"><?= icono('descargar') ?> Descargar planeado contra ejecutado</a></p>
</section>

<?php endif; ?>

<?php endif; ?>

<script>document.querySelectorAll('[data-confirmar]').forEach(function(b){b.addEventListener('click',function(e){if(!confirm(b.dataset.confirmar))e.preventDefault()})});</script>
