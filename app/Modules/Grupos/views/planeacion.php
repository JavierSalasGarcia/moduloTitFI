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
.pl-col.hoy{border-color:var(--oro,#b08d2e)}.pl-col.pl-t-examen{background:#FEF9C3}.pl-col.pl-fuera{background:#FEE2E2;border-color:#F87171}
.pl-col.sobre{border-color:var(--verde-700);background:#DCFCE7;box-shadow:0 0 0 3px rgba(46,107,68,.18)}
.pl-vacia{margin:auto 0;text-align:center;color:var(--gris-600,#555);border:2px dashed var(--gris-100);border-radius:10px;padding:18px 8px;font-size:14px}
.pl-tar{position:relative;background:#fff;border:1px solid var(--gris-100);border-radius:10px;padding:9px 10px 9px 30px;cursor:grab;user-select:none;box-shadow:0 1px 2px rgba(0,0,0,.06);font-size:14px}
.pl-tar b{color:var(--verde-900)}.pl-tar.sigue{cursor:default;opacity:.6;padding-left:10px;border-style:dashed}.pl-tar.sigue .pl-asa{display:none}
.pl-tar.elegida{border-color:var(--verde-700);background:#DCFCE7;box-shadow:0 0 0 3px rgba(46,107,68,.18)}.pl-tar.yendo{opacity:.35}
.pl-asa{position:absolute;left:4px;top:6px;width:24px;height:32px;display:flex;align-items:center;justify-content:center;color:var(--gris-600,#555);font-size:18px;touch-action:none;cursor:grab}
.pl-tar-p{display:flex;gap:8px;align-items:center;margin-top:8px;font-size:13px}.pl-tar-p .btn{min-width:32px;height:30px;padding:0;margin:0;display:inline-flex;align-items:center;justify-content:center}
.pl-fant{position:fixed;z-index:1000;pointer-events:none;transform:rotate(2deg);box-shadow:0 10px 24px rgba(0,0,0,.25);opacity:.95}
.pl-parciales{display:flex;gap:8px 12px;flex-wrap:wrap;align-items:center;margin:0 0 12px;padding:10px 12px;border:1px solid var(--gris-100);border-radius:12px;background:#FFFBEB}
.pl-cuenta{display:inline-flex;gap:8px;align-items:center}.pl-cuenta b{min-width:18px;text-align:center;font-size:18px}.pl-cuenta .btn{min-width:34px;height:32px;padding:0;margin:0}
.pl-exa{background:#FDE68A;border-color:#D97706}.pl-exa.fija{cursor:default;padding-left:10px}.pl-exa small{display:block;margin-top:2px}.pl-fuera-t{color:#B91C1C;font-weight:600}
.pl-dias{display:flex;gap:4px;flex-wrap:wrap;margin-top:6px}.pl-dias .btn{margin:0}.pl-nota{font-size:13px;margin:0}
.pl-desc{display:flex;gap:10px;flex-wrap:wrap}.pl-desc .btn{flex:1 1 140px;justify-content:center;text-align:center;margin:0;padding:10px 14px;font-weight:600;background:#EEF4EF;color:var(--verde,#1f4d36);border:1px solid #9DBBA6}.pl-desc .btn:hover{background:#E0EBE2}
.pl-barra-acc{display:flex;gap:8px;flex-wrap:wrap;margin-top:4px}.pl-aqui{width:100%;margin:0}.pl-elegido{background:#DCFCE7;border:1px solid var(--verde-700);border-radius:10px;padding:8px 12px;margin:0 0 10px}
@media(max-width:620px){.pl-col{flex-basis:44vw;padding:6px;min-height:200px}.pl-tablero{gap:6px}.pl-tar{font-size:13px;padding:8px 6px 8px 26px}.pl-asa{left:1px}.pl-tar-p{gap:4px;font-size:12px}.pl-col-c span{font-size:12px}.pl-vacia{padding:12px 4px;font-size:13px}}
</style>
<div class="barra-acciones"><p><strong><?= e($g['materia']) ?></strong> · Grupo <?= e($g['grupo']) ?> · <?= e($g['periodo']) ?><?= (int) $g['profesor_id'] !== Auth::id() ? ' · ' . e($g['profesor']) : '' ?><?= $horario ? '<br><span class="texto-suave">' . e(Clases::horarioTexto($horario)) . '</span>' : '' ?></p>
  <?php if ($asignatura && $temas): ?><div class="pl-desc"><a class="btn" target="_blank" href="<?= url("clases/$id/planeacion/pdf") ?>" title="Descargar la planeación en PDF"><?= icono('descargar') ?> Planeación (PDF)</a>
    <a class="btn" target="_blank" href="<?= url("clases/$id/reporte") ?>" title="Descargar planeado contra ejecutado en PDF"><?= icono('descargar') ?> Avance (PDF)</a></div><?php endif; ?></div>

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
// Tablero de la planeación: una columna por semana real de clases; los parciales ocupan una semana y los temas, en orden, las demás.
$plR = [];
foreach ($mapa['semanas'] as $n => $sm) {
    $dias = [];
    foreach ($sm['sesiones'] as $c) {
        $dias[$c['fecha']] ??= ['f' => $c['fecha'], 't' => Clases::momento($c['fecha'], $c['inicio']), 'c' => mb_substr(Clases::DIAS[(int) date('N', (int) strtotime($c['fecha']))] ?? '', 0, 3) . ' ' . (int) date('j', (int) strtotime($c['fecha']))];
    }
    $plR[] = ['n' => (int) $n, 'fechas' => Clases::rango($sm['lunes'], $sm['fin']), 'dias' => array_values($dias)];
}
$plX = [];
foreach (Clases::parciales($g) as $tipo) {
    $x = $mapa['parciales'][$tipo];
    $plX[] = ['tipo' => $tipo, 'nombre' => Clases::nombreExamen($tipo), 'n' => $x['semana'], 'f' => $x['fecha']];
}
$plOficial = static function (string $clave) use ($g): ?array {
    $d = (\App\Core\CalendarioEscolar::periodoDeClases((string) $g['periodo']) ?? [])[$clave] ?? [];
    return $d ? ['dias' => array_values($d), 'txt' => Clases::rango($d[0], $d[count($d) - 1])] : null;
};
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
    <?php if ($mapa['semanas'] && $horario): ?>
    <div class="pl-parciales"><strong>Exámenes parciales:</strong>
      <span class="pl-cuenta"><button type="button" class="btn btn-mini" id="pl-menos" aria-label="Un parcial menos">−</button><b id="pl-np" aria-live="polite"><?= count($plX) ?></b><button type="button" class="btn btn-mini" id="pl-mas" aria-label="Un parcial más">+</button></span>
      <button type="button" class="btn" id="pl-repartir">Redistribuir</button>
      <span class="texto-suave">Se reparten a intervalos iguales, cada uno al terminar su parte del semestre; después puedes arrastrarlos a otra semana (no a la primera).</span></div>
    <?php endif; ?>
    <p class="pl-elegido" id="pl-elegido" role="status" hidden></p>
    <div class="pl-des">
      <button type="button" class="btn pl-fl" id="pl-ant" aria-label="Semana anterior">‹</button>
      <input type="range" id="pl-barra" min="0" max="<?= max(0, count($plR) - 1) ?>" step="1" value="0" aria-label="Recorrer las semanas">
      <button type="button" class="btn pl-fl" id="pl-sig" aria-label="Semana siguiente">›</button>
    </div>
    <div class="pl-tablero" id="pl-tablero" aria-label="Temas por semana"></div>
    <div class="pl-barra-acc"><button type="button" class="btn" id="pl-deshacer" disabled>Deshacer</button><button type="button" class="btn" id="pl-restablecer" disabled>Restablecer</button></div>
    <div class="pl-guardar" id="pl-guardar" hidden style="margin-top:12px"><span style="margin-right:12px">Cambiaste tu planeación.</span><button class="btn btn-primario">Guardar mi planeación</button></div>
  </form>
  <p class="texto-suave" style="margin:12px 0 0">Cada columna es una semana de clases. <strong>Arrastra un tema o un parcial a la semana que le toca</strong> (en el celular, tómalo del asa ⠿), o tócalo y después presiona «Pasar aquí» en la semana. Con «−» y «+» eliges cuántas semanas dura un tema. La hora de un parcial es la de tu clase de ese día. Al guardar, tus alumnos reciben en Traza el aviso de los parciales que cambiaron de fecha.<?= $mapa['semanas'] ? '' : ' El calendario escolar de ' . e($g['periodo']) . ' todavía no está cargado, por eso no hay fechas.' ?></p>
  <?php if ($plan['origen'] === 'propia'): ?>
  <form method="post" action="<?= url("clases/$id/planeacion/restaurar") ?>" style="margin-top:10px"><?= $csrf ?><button class="btn btn-mini" data-confirmar="¿Descartar tu planeación y volver a la de la Facultad? Se pierden tus cambios.">Volver a la planeación de la Facultad</button></form>
  <?php endif; ?>
  <?php endif; ?>
</section>
<?php if ($temas): ?>
<script>
(function(){
  var R=<?= json_js($plR) ?>,X=<?= json_js($plX) ?>,T=<?= json_js($plTemas) ?>,P1=<?= json_js($plOficial('parcial1')) ?>,P2=<?= json_js($plOficial('parcial2')) ?>,HOR=<?= $horario ? 'true' : 'false' ?>,FIN=<?= json_js($plFin) ?>,HOYN=<?= json_js($plHoy) ?>,MAXP=<?= (int) Clases::MAX_PARCIALES ?>,ORD=['Primer','Segundo','Tercer','Cuarto','Quinto','Sexto'];
  var CAL=R.length>0;if(!CAL){for(var q=1;q<=<?= (int) Clases::SEMANAS ?>;q++)R.push({n:q,fechas:'',dias:[]});X=[]}
  var tab=document.getElementById('pl-tablero'),barra=document.getElementById('pl-barra'),campos=document.getElementById('pl-campos'),guardar=document.getElementById('pl-guardar'),aviso=document.getElementById('pl-aviso'),ayuda=document.getElementById('pl-elegido'),
      bd=document.getElementById('pl-deshacer'),br=document.getElementById('pl-restablecer'),nP=document.getElementById('pl-np'),elegido=null,arr=null,cambio=false,pila=[];
  function el(t,c,x){var e=document.createElement(t);if(c)e.className=c;if(x!==undefined)e.textContent=x;return e}
  function exEn(n){for(var i=0;i<X.length;i++)if(X[i].n===n)return X[i];return null}
  function cols(){var k=0;return R.map(function(r){var ex=exEn(r.n);return {r:r,ex:ex,k:ex?null:++k}})}
  function max(){return cols().filter(function(c){return !c.ex}).length}
  function oficial(x){var i=X.indexOf(x);return i===0?P1:(i===X.length-1?P2:null)}
  function fuera(x){var o=oficial(x);return !!(o&&o.dias.length&&x.f&&o.dias.indexOf(x.f)<0)}
  function foto(){return JSON.stringify({t:T.map(function(t){return [t.s,t.h]}),x:X.map(function(x){return [x.n,x.f]})})}
  var INI=foto();
  function poner(f){var o=JSON.parse(f);o.t.forEach(function(p,i){T[i].s=p[0];T[i].h=p[1]});X=o.x.map(function(p,i){return {tipo:'parcial'+(i+1),nombre:ORD[i]+' parcial',n:p[0],f:p[1]}});elegido=null;estado();pintar()}
  function antes(){pila.push(foto())}
  function inputs(){campos.textContent='';function h(n,v){var i=el('input');i.type='hidden';i.name=n;i.value=v;campos.appendChild(i)}
    T.forEach(function(t){h('semana['+t.id+']',t.s);h('hasta['+t.id+']',t.h)});
    if(CAL&&HOR){h('parciales',X.length);X.forEach(function(x){if(x.f)h('examen['+x.tipo+']',x.f)})}}
  function avisar(){var M=max(),f=T.filter(function(x){return x.h>M}),m=[];
    if(f.length)m.push((f.length===1?'1 tema se pasa':f.length+' temas se pasan')+' del último día de clases'+(FIN?' ('+FIN+')':'')+'. Los que ya no caben están en la columna «Sin acomodar», al final: arrástralos a una semana.');
    X.filter(fuera).forEach(function(x){m.push('El '+x.nombre.toLowerCase()+' queda fuera del periodo que marca el calendario escolar ('+oficial(x).txt+').')});
    aviso.hidden=!m.length;aviso.textContent=m.join(' ')}
  function estado(){cambio=foto()!==INI;guardar.hidden=!cambio;bd.disabled=!pila.length;br.disabled=!cambio;if(nP)nP.textContent=X.length;inputs();avisar();
    var a=document.getElementById('pl-menos'),b=document.getElementById('pl-mas');if(a){a.disabled=X.length<=1;b.disabled=X.length>=MAXP}}
  function diaDe(r){return r.dias.length?r.dias[0].f:null}
  function moverTema(t,k){antes();var M=max(),d=Math.min(t.h,M)-Math.min(t.s,M);t.s=k;t.h=Math.min(M,k+Math.max(0,d));elegido=null;estado();pintar()}
  function moverExamen(x,r){antes();x.n=r.n;x.f=diaDe(r);elegido=null;estado();pintar()}
  function soltarEn(o,c){if(!c||c.ex)return false;if(o.tipo){if(!c.r.dias.length||o.n===c.r.n||c.r===R[0])return false;moverExamen(o,c.r)}else{if(o.s===c.k)return false;moverTema(o,c.k)}return true}
  function repartir(){var W=R.length,u={};X.forEach(function(x,i){var w=Math.max(2,Math.min(W,Math.round((i+1)*W/X.length)));while((u[w]||!R[w-1].dias.length)&&w>2)w--;u[w]=1;x.n=R[w-1].n;x.f=diaDe(R[w-1])})}
  function asir(c,o){
    c.addEventListener('pointerdown',function(e){if(e.target.closest('button'))return;if(e.pointerType!=='mouse'&&!e.target.closest('.pl-asa'))return;empezar(e,o,c)});
    c.addEventListener('click',function(e){if(e.target.closest('button')||arr&&arr.movio)return;elegido=elegido===o?null:o;pintar()});
    c.tabIndex=0;c.addEventListener('keydown',function(e){if(e.target===c&&(e.key==='Enter'||e.key===' ')){e.preventDefault();elegido=elegido===o?null:o;pintar()}})}
  function asa(c){var a=el('span','pl-asa','⠿');a.setAttribute('aria-hidden','true');c.appendChild(a)}
  function tarjeta(t,k,M){
    var d=t.h-t.s+1,sigue=k!==null&&k>t.s,c=el('div','pl-tar'+(sigue?' sigue':'')+(elegido===t?' elegida':''));asa(c);
    var tx=el('div','pl-tar-t');tx.appendChild(el('b','',t.clave));tx.appendChild(document.createTextNode(' '+t.titulo));c.appendChild(tx);
    if(sigue){c.appendChild(el('small','texto-suave','Continúa de la semana '+t.s));return c}
    var pie=el('div','pl-tar-p'),me=el('button','btn btn-mini','−'),ma=el('button','btn btn-mini','+');me.type=ma.type='button';
    me.setAttribute('aria-label','Que el tema '+t.clave+' dure una semana menos');ma.setAttribute('aria-label','Que el tema '+t.clave+' dure una semana más');
    me.disabled=d<=1;ma.disabled=t.h>=M||t.s>M;
    me.addEventListener('click',function(){antes();t.h--;estado();pintar()});ma.addEventListener('click',function(){antes();t.h++;estado();pintar()});
    pie.appendChild(me);pie.appendChild(el('span','',d===1?'1 semana':d+' semanas'));pie.appendChild(ma);c.appendChild(pie);asir(c,t);return c}
  function examen(x,r){
    var c=el('div','pl-tar pl-exa'+(elegido===x?' elegida':'')+(HOR?'':' fija'));if(HOR)asa(c);
    var tx=el('div','pl-tar-t');tx.appendChild(el('b','',x.nombre));c.appendChild(tx);
    var dia=r.dias.filter(function(d){return d.f===x.f})[0];c.appendChild(el('small','',dia?dia.t:(x.f?'':'Captura tu horario para ponerle día')));
    if(HOR&&r.dias.length>1){var ds=el('div','pl-dias');r.dias.forEach(function(d){var b=el('button','btn btn-mini'+(d.f===x.f?' btn-primario':''),d.c);b.type='button';b.setAttribute('aria-label','Aplicar el '+x.nombre.toLowerCase()+' el '+d.t);b.addEventListener('click',function(){if(d.f!==x.f){antes();x.f=d.f;estado();pintar()}});ds.appendChild(b)});c.appendChild(ds)}
    if(fuera(x))c.appendChild(el('small','pl-fuera-t','Fuera del periodo del calendario ('+oficial(x).txt+')'));
    if(HOR)asir(c,x);return c}
  function pintar(){
    var x0=tab.scrollLeft,cs=cols(),M=max();tab.textContent='';
    cs.forEach(function(c,i){
      var col=el('div','pl-col'+(c.ex?' pl-t-examen':'')+(c.r.n===HOYN?' hoy':''));col.dataset.i=i;
      var cab=el('div','pl-col-c');cab.appendChild(el('strong','',c.ex?'Semana de parcial':'Semana '+c.k));cab.appendChild(el('span','',c.r.fechas+(c.r.n===HOYN?' · esta semana':'')));col.appendChild(cab);
      if(c.ex){col.appendChild(examen(c.ex,c.r));col.appendChild(el('p','texto-suave pl-nota','Parcial y su revisión. Esta semana no lleva temas.'))}
      else{
        if(elegido&&(elegido.tipo?c.r.dias.length>0&&c.r!==R[0]:elegido.s!==c.k)){var b=el('button','btn btn-primario pl-aqui','Pasar aquí');b.type='button';b.addEventListener('click',function(){soltarEn(elegido,c)});col.appendChild(b)}
        var L=T.filter(function(t){return t.s<=c.k&&c.k<=t.h});L.forEach(function(t){col.appendChild(tarjeta(t,c.k,M))});
        if(!L.length)col.appendChild(el('p','pl-vacia','Arrastra aquí un tema'))}
      tab.appendChild(col)});
    var f=T.filter(function(t){return t.s>M});
    if(f.length){var col=el('div','pl-col pl-fuera');col.appendChild(el('div','pl-col-c')).appendChild(el('strong','','Sin acomodar'));col.appendChild(el('p','texto-suave','Se pasan del último día de clases. Arrástralos a una semana.'));f.forEach(function(t){col.appendChild(tarjeta(t,null,M))});tab.appendChild(col)}
    barra.max=Math.max(0,tab.children.length-1);tab.scrollLeft=x0;ayuda.hidden=!elegido;
    if(elegido)ayuda.textContent='Elegiste «'+(elegido.tipo?elegido.nombre:elegido.clave+' '+elegido.titulo)+'». Ve a la semana que quieras y presiona «Pasar aquí», o tócalo otra vez para soltarlo.'}
  // Arrastre con ratón o con el dedo (desde el asa ⠿): la tarjeta sigue al puntero y se suelta sobre la columna de una semana.
  function colEn(x,y){var e=document.elementFromPoint(x,y);e=e&&e.closest('.pl-col');return e&&e.dataset.i!==undefined?e:null}
  function empezar(e,o,c){arr={o:o,c:c,x:e.clientX,y:e.clientY,movio:false,fant:null,dir:0};c.setPointerCapture(e.pointerId);
    c.addEventListener('pointermove',seguir);c.addEventListener('pointerup',soltar);c.addEventListener('pointercancel',soltar);if(e.pointerType!=='mouse')e.preventDefault()}
  function seguir(e){if(!arr)return;
    if(!arr.movio){if(Math.abs(e.clientX-arr.x)+Math.abs(e.clientY-arr.y)<8)return;arr.movio=true;var r=arr.c.getBoundingClientRect();arr.fant=arr.c.cloneNode(true);arr.fant.className=arr.c.className+' pl-fant';arr.fant.style.width=r.width+'px';document.body.appendChild(arr.fant);arr.c.classList.add('yendo');
      arr.reloj=setInterval(function(){if(arr&&arr.dir)tab.scrollLeft+=arr.dir*14},16)}
    arr.fant.style.left=(e.clientX-20)+'px';arr.fant.style.top=(e.clientY-18)+'px';
    var r=tab.getBoundingClientRect();arr.dir=e.clientX<r.left+50?-1:(e.clientX>r.right-50?1:0);
    tab.querySelectorAll('.pl-col.sobre').forEach(function(x){x.classList.remove('sobre')});var col=colEn(e.clientX,e.clientY);if(col&&!col.classList.contains('pl-t-examen'))col.classList.add('sobre')}
  function soltar(e){if(!arr)return;var a=arr;a.c.removeEventListener('pointermove',seguir);a.c.removeEventListener('pointerup',soltar);a.c.removeEventListener('pointercancel',soltar);clearInterval(a.reloj);
    if(a.fant)a.fant.remove();a.c.classList.remove('yendo');var col=a.movio&&e.type==='pointerup'?colEn(e.clientX,e.clientY):null;
    setTimeout(function(){arr=null},0);
    if(!(col&&soltarEn(a.o,cols()[+col.dataset.i]))&&a.movio)pintar()}
  function ancho(){var c=tab.querySelector('.pl-col');return c?c.getBoundingClientRect().width+parseFloat(getComputedStyle(tab).columnGap||10):1}
  function ir(i){tab.scrollTo({left:Math.max(0,i)*ancho(),behavior:'smooth'})}
  barra.addEventListener('input',function(){tab.scrollLeft=(+barra.value)*ancho()});
  tab.addEventListener('scroll',function(){barra.value=Math.round(tab.scrollLeft/ancho())});
  document.getElementById('pl-ant').addEventListener('click',function(){ir(Math.round(tab.scrollLeft/ancho())-1)});
  document.getElementById('pl-sig').addEventListener('click',function(){ir(Math.round(tab.scrollLeft/ancho())+1)});
  bd.addEventListener('click',function(){if(pila.length)poner(pila.pop())});
  br.addEventListener('click',function(){if(foto()!==INI){antes();poner(INI)}});
  function cuantos(n){if(n<1||n>MAXP||n===X.length)return;antes();X=[];for(var i=0;i<n;i++)X.push({tipo:'parcial'+(i+1),nombre:ORD[i]+' parcial',n:null,f:null});repartir();elegido=null;estado();pintar()}
  if(nP){document.getElementById('pl-menos').addEventListener('click',function(){cuantos(X.length-1)});document.getElementById('pl-mas').addEventListener('click',function(){cuantos(X.length+1)});
    document.getElementById('pl-repartir').addEventListener('click',function(){antes();repartir();elegido=null;estado();pintar()})}
  window.addEventListener('beforeunload',function(e){if(cambio){e.preventDefault();e.returnValue=''}});
  document.getElementById('pl-form').addEventListener('submit',function(){cambio=false});
  estado();pintar();var h=cols().map(function(c){return c.r.n}).indexOf(HOYN);if(h>0)tab.scrollLeft=h*ancho();
})();
</script>
<?php endif; ?>

<section class="card pl-sec" id="examenes">
  <h2>Ordinario, extraordinario y título de suficiencia</h2>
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
</section>

<?php endif; ?>

<?php if ($horario): ?>
<section class="card pl-sec" id="horario">
  <details><summary style="cursor:pointer;font-weight:600">Cambiar el horario del grupo</summary>
    <p class="texto-suave">Si cambias de días, las fechas de la planeación se recalculan. La hora de cada parcial es la de la clase de ese día; un parcial ya guardado conserva su fecha hasta que lo muevas.</p>
    <?php $filasHorario = array_merge($horario, [['dia' => 0, 'inicio' => '', 'fin' => '', 'salon' => '']]); require __DIR__ . '/_horario.php'; ?>
  </details>
</section>
<?php endif; ?>
<?php endif; ?>

<script>document.querySelectorAll('[data-confirmar]').forEach(function(b){b.addEventListener('click',function(e){if(!confirm(b.dataset.confirmar))e.preventDefault()})});</script>
