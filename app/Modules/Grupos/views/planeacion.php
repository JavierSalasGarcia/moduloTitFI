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
.pl-hor{display:grid;grid-template-columns:1.3fr 1fr 1fr 1.2fr;gap:8px;margin-bottom:8px}
@media(max-width:620px){.pl-hor{grid-template-columns:1fr 1fr}}
.pl-des{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:8px;align-items:stretch}
.pl-fl{font-size:22px;padding:0 14px}
.pl-tira{display:flex;gap:8px;overflow-x:auto;scroll-snap-type:x proximity;padding:4px 2px 8px}
.pl-cel{flex:0 0 112px;scroll-snap-align:center;display:flex;flex-direction:column;gap:3px;align-items:flex-start;text-align:left;border:2px solid var(--gris-100);border-radius:12px;padding:9px 10px;background:#fff;cursor:pointer;font:inherit;color:inherit;min-height:84px}
.pl-cel-t{font-weight:700;font-size:14px}.pl-cel-f{font-size:12px;color:var(--gris-600,#555)}
.pl-cel.pl-t-examen{background:#FEF9C3}.pl-cel.pl-t-libre{background:var(--gris-bg);opacity:.8}
.pl-cel.hoy{border-color:var(--oro,#b08d2e)}.pl-cel.activa{border-color:var(--verde-700);box-shadow:0 0 0 3px rgba(46,107,68,.18)}
.pl-puntos{display:flex;gap:3px;flex-wrap:wrap;margin-top:auto}.pl-puntos i{width:12px;height:12px;border-radius:50%;border:1px solid rgba(0,0,0,.28)}.pl-puntos em{font-size:11px;font-style:normal;color:#b45309}
#pl-barra{width:100%;margin:6px 0 14px;accent-color:var(--verde-700)}
.pl-panel{border:1px solid var(--gris-100);border-radius:14px;padding:16px;background:var(--gris-bg);min-height:120px}
.pl-tit{margin:0 0 10px;font-size:17px;color:var(--verde-900)}
.pl-ficha{display:flex;gap:10px 16px;flex-wrap:wrap;justify-content:space-between;align-items:center;background:#fff;border:1px solid var(--gris-100);border-radius:12px;padding:12px 14px;margin-bottom:8px}
.pl-ficha-t{flex:1 1 260px}.pl-ficha-t small{display:block}.pl-clave{font-weight:700;color:var(--verde-900)}
.pl-ficha-a{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.pl-ficha-a .btn,.pl-ficha-a .btn:hover,.pl-ficha-a .btn:active{transform:none}.pl-ficha-a .btn{height:38px;display:inline-flex;align-items:center;justify-content:center;margin:0;background:#fff}.pl-guardar{position:sticky;bottom:10px;display:flex;gap:12px;justify-content:space-between;align-items:center;flex-wrap:wrap;margin-top:12px;padding:10px 14px;border-radius:12px;background:#fff;border:2px solid var(--oro,#b08d2e);box-shadow:0 6px 18px rgba(0,0,0,.12)}
.pl-clases{display:flex;gap:8px;flex-wrap:wrap;margin-top:6px}.pl-clase{margin:0!important;font-weight:400!important;cursor:pointer}.pl-clase input{position:absolute;opacity:0}
.pl-clase span{display:block;border:1px solid var(--gris-100);border-radius:999px;padding:7px 14px;background:#fff}.pl-clase input:checked+span{background:#DCFCE7;border-color:var(--verde-700);font-weight:600}.pl-clase input:focus-visible+span{outline:2px solid var(--verde-700)}
@media(max-width:620px){.pl-fl{display:none}.pl-des{grid-template-columns:minmax(0,1fr)}.pl-cel{flex-basis:98px}}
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
    <div class="pl-des">
      <button type="button" class="btn pl-fl" id="pl-ant" aria-label="Semana anterior">‹</button>
      <div class="pl-tira" id="pl-tira" role="tablist" aria-label="Semanas del semestre"></div>
      <button type="button" class="btn pl-fl" id="pl-sig" aria-label="Semana siguiente">›</button>
    </div>
    <input type="range" id="pl-barra" min="0" max="<?= max(0, count($plCeldas) - 1) ?>" step="1" value="0" aria-label="Recorrer las semanas">
    <div class="pl-panel" id="pl-panel" aria-live="polite"></div>
    <div class="pl-guardar" id="pl-guardar" hidden><span>Cambiaste tu planeación.</span><button class="btn btn-primario">Guardar mi planeación</button></div>
  </form>
  <p class="texto-suave" style="margin:12px 0 0">Recorre las semanas con el deslizador. «Alargar» le da al tema una semana más y «Acortar» se la quita; los temas que siguen se recorren. «Juntar» pone dos temas en la misma semana. Cada tema tiene un color: es el mismo de su punto en las semanas.<?= $mapa['semanas'] ? ' Las fechas ya descuentan días festivos y vacaciones.' : ' El calendario escolar de ' . e($g['periodo']) . ' todavía no está cargado, por eso no hay fechas.' ?></p>
  <?php if ($plan['origen'] === 'propia'): ?>
  <form method="post" action="<?= url("clases/$id/planeacion/restaurar") ?>" style="margin-top:10px"><?= $csrf ?><button class="btn btn-mini" data-confirmar="¿Descartar tu planeación y volver a la de la Facultad? Se pierden tus cambios.">Volver a la planeación de la Facultad</button></form>
  <?php endif; ?>
  <?php endif; ?>
</section>
<?php if ($temas): ?>
<script>
(function(){
  var C=<?= json_js($plCeldas) ?>,T=<?= json_js($plTemas) ?>,MAX=<?= (int) Clases::SEMANAS ?>,hoy=<?= json_js($plHoy !== null ? array_search($plHoy, array_keys(array_filter($programa['filas'], static fn($f, $n) => $n < 1000, ARRAY_FILTER_USE_BOTH)), true) : false) ?>;
  var tira=document.getElementById('pl-tira'),panel=document.getElementById('pl-panel'),barra=document.getElementById('pl-barra'),campos=document.getElementById('pl-campos'),guardar=document.getElementById('pl-guardar'),aviso=document.getElementById('pl-aviso'),ULT=<?= (int) ($mapa['tema'] ? max(array_keys($mapa['tema'])) : 0) ?>,FIN=<?= json_js($plFin) ?>,sel=hoy===false?0:hoy,cambio=false;
  function el(t,c,x){var e=document.createElement(t);if(c)e.className=c;if(x!==undefined)e.textContent=x;return e}
  function de(k){return T.filter(function(t){return t.s<=k&&k<=t.h})}
  function celdaDe(k){for(var i=0;i<C.length;i++)if(C[i].k===k)return i;return sel}
  function inputs(){campos.textContent='';T.forEach(function(t){[['semana',t.s],['hasta',t.h]].forEach(function(p){var i=el('input');i.type='hidden';i.name=p[0]+'['+t.id+']';i.value=p[1];campos.appendChild(i)})})}
  function marcar(){cambio=true;guardar.hidden=false;inputs();avisar()}
  // Los temas van en el orden del programa. Alargar, acortar, juntar o separar un tema recorre igual a todos los que vienen después,
  // así se conserva lo que ya estaba junto en una misma semana.
  function recorrer(t,d){var i=T.indexOf(t);T.forEach(function(x,k){if(k>i){x.s=Math.max(1,Math.min(MAX,x.s+d));x.h=Math.max(x.s,Math.min(MAX,x.h+d))}})}
  function alargar(t){t.h++;recorrer(t,1)}
  function acortar(t){t.h--;recorrer(t,-1)}
  var PALETA=['#BFE3C6','#F9D8A7','#BCD7F5','#F5C2C7','#D9C8F0','#F3E79B','#B8E6E0','#E8C9A9','#C9D6A3','#F2BFE0'];
  function color(t){return PALETA[T.indexOf(t)%PALETA.length]}
  function previo(t){var i=T.indexOf(t);return i>0?T[i-1]:null}
  function juntar(t){var a=previo(t),d=a.h-t.s;t.s+=d;t.h+=d;recorrer(t,d)}          // empieza en la misma semana en que termina el anterior
  function separar(t){t.s++;t.h++;recorrer(t,1)}                                      // empieza la semana siguiente
  function avisar(){var fuera=T.filter(function(x){return x.h>ULT});aviso.hidden=!ULT||!fuera.length;
    if(!aviso.hidden)aviso.textContent=(fuera.length===1?'1 tema se pasa':fuera.length+' temas se pasan')+' del último día de clases'+(FIN?' ('+FIN+')':'')+': '+fuera.slice(0,4).map(function(x){return x.clave}).join(', ')+(fuera.length>4?' y '+(fuera.length-4)+' más':'')+'. Acorta algún tema para que todos quepan en el semestre.'}
  function boton(txt,aria,fn,off){var b=el('button','btn btn-mini',txt);b.type='button';b.setAttribute('aria-label',aria);b.disabled=!!off;b.addEventListener('click',fn);return b}
  function pintarTira(){
    tira.textContent='';
    C.forEach(function(c,i){
      var b=el('button','pl-cel pl-t-'+c.tipo+(i===sel?' activa':'')+(i===hoy?' hoy':''));b.type='button';b.setAttribute('role','tab');b.setAttribute('aria-selected',i===sel?'true':'false');
      b.appendChild(el('span','pl-cel-t',c.tipo==='examen'?'Parcial':(c.tipo==='libre'?'Sin clase':'Semana '+c.k)));
      b.appendChild(el('span','pl-cel-f',c.fechas));
      if(c.tipo==='clase'){var L=de(c.k),p=el('span','pl-puntos');L.forEach(function(t){var o=el('i');o.style.background=color(t);o.title=t.clave+' '+t.titulo;p.appendChild(o)});if(!L.length)p.appendChild(el('em','', 'sin tema'));b.appendChild(p)}
      b.addEventListener('click',function(){ir(i)});tira.appendChild(b)});
    var a=tira.children[sel];if(a)tira.scrollTo({left:a.offsetLeft-tira.clientWidth/2+a.clientWidth/2,behavior:'smooth'});
  }
  function pintarPanel(){
    var c=C[sel];panel.textContent='';
    panel.appendChild(el('h3','pl-tit',(c.tipo==='examen'?'Semana de parcial':(c.tipo==='libre'?'Semana sin clase':'Semana '+c.k))+(c.fechas?' · '+c.fechas:'')+(sel===hoy?' · esta semana':'')));
    if(c.tipo==='examen'){panel.appendChild(el('p','pl-ex',c.examen));panel.appendChild(el('p','texto-suave','Esta semana es del parcial y su revisión. La fecha se fija abajo, en «Exámenes».'));return}
    if(c.tipo==='libre'){panel.appendChild(el('p','texto-suave','En esta semana no hay temas: no tienes clase o el calendario la deja libre.'));return}
    
    var lista=de(c.k);if(!lista.length){panel.appendChild(el('p','texto-suave','Sin tema planeado para esta semana.'));return}
    lista.forEach(function(t){
      var f=el('div','pl-ficha'),d=t.h-t.s+1;
      var tx=el('div','pl-ficha-t');tx.appendChild(el('span','pl-clave',t.clave));tx.appendChild(document.createTextNode(' '+t.titulo));
      tx.appendChild(el('small','texto-suave',' Unidad '+t.unidad+' · '+(d===1?'dura 1 semana (la '+t.s+')':'dura '+d+' semanas (de la '+t.s+' a la '+t.h+')')));f.appendChild(tx);
      var ac=el('div','pl-ficha-a'),a=previo(t),n=T[T.indexOf(t)+1]||null;f.style.background=color(t);
      ac.appendChild(boton('Acortar','Acortar el tema '+t.clave+' una semana',function(){acortar(t);marcar();ir(celdaDe(Math.min(c.k,t.h)))},d<=1));
      ac.appendChild(boton('Alargar','Alargar el tema '+t.clave+' una semana',function(){alargar(t);marcar();ir(sel)},t.h>=MAX));
      if(a)ac.appendChild(t.s>a.h?boton('Juntar con anterior','Que el tema '+t.clave+' empiece en la misma semana que el '+a.clave,function(){juntar(t);marcar();ir(celdaDe(t.s))})
        :boton('Separar del anterior','Que el tema '+t.clave+' empiece una semana después que el '+a.clave,function(){separar(t);marcar();ir(celdaDe(t.s))},t.h>=MAX));
      if(n)ac.appendChild(n.s>t.h?boton('Juntar con siguiente','Que el tema '+n.clave+' empiece en la misma semana que el '+t.clave,function(){juntar(n);marcar();ir(sel)})
        :boton('Separar del siguiente','Que el tema '+n.clave+' empiece una semana después que el '+t.clave,function(){separar(n);marcar();ir(sel)},n.h>=MAX));
      f.appendChild(ac);panel.appendChild(f)});
  }
  function ir(i){sel=Math.max(0,Math.min(C.length-1,i));barra.value=sel;pintarTira();pintarPanel()}
  barra.addEventListener('input',function(){ir(+barra.value)});
  document.getElementById('pl-ant').addEventListener('click',function(){ir(sel-1)});
  document.getElementById('pl-sig').addEventListener('click',function(){ir(sel+1)});
  tira.addEventListener('keydown',function(e){if(e.key==='ArrowLeft'){ir(sel-1);e.preventDefault()}if(e.key==='ArrowRight'){ir(sel+1);e.preventDefault()}});
  window.addEventListener('beforeunload',function(e){if(cambio){e.preventDefault();e.returnValue=''}});
  document.getElementById('pl-form').addEventListener('submit',function(){cambio=false});
  inputs();avisar();ir(sel);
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
    <label style="flex:1 1 140px;margin:0">Salón (opcional)<input type="text" name="salon" maxlength="60" value="<?= e($x['salon']) ?>"></label>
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

<?php if ($horario): ?>
<section class="card pl-sec" id="horario">
  <details><summary style="cursor:pointer;font-weight:600">Cambiar el horario del grupo</summary>
    <p class="texto-suave">Si cambias de días, las fechas de la planeación se recalculan. Un parcial ya fijado conserva su fecha hasta que la cambies.</p>
    <?php $filasHorario = array_merge($horario, [['dia' => 0, 'inicio' => '', 'fin' => '', 'salon' => '']]); require __DIR__ . '/_horario.php'; ?>
  </details>
</section>
<?php endif; ?>
<?php endif; ?>

<script>document.querySelectorAll('[data-confirmar]').forEach(function(b){b.addEventListener('click',function(e){if(!confirm(b.dataset.confirmar))e.preventDefault()})});</script>
