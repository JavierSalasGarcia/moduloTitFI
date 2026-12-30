<?php
// Una columna por tipo de documento publicado, para que los iconos queden alineados entre asignaturas.
$plnTipos = [];
foreach ($indice['asignaturas'] ?? [] as $x) { foreach ($x['d'] as $d) { $plnTipos[$d[0]] = true; } }
$plnTipos = array_values(array_intersect(array_keys(\App\Modules\Planes\Planes::TIPOS), array_keys($plnTipos)));
?>
<style>
.pln-buscador{margin-bottom:10px;padding:8px 12px}
.pln-rotulo{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.pln-buscador input[type=search]{width:100%;min-height:38px;font-size:16px;padding:5px 10px}
.pln-barra{display:flex;gap:6px;align-items:center}
.pln-barra input[type=search]{flex:1;min-width:0}
.pln-todos{flex:none;border:1px solid var(--borde-campo);background:var(--blanco);color:var(--texto);border-radius:var(--radio);padding:0 10px;min-height:38px;font:inherit;font-size:14px;cursor:pointer}
.pln-todos:hover,.pln-todos:focus-visible{border-color:var(--verde-700);color:var(--verde-900)}
.pln-selector{display:flex;flex-wrap:wrap;gap:4px;margin:-4px 0 8px}
.pln-selector a{padding:4px 14px;min-height:30px;display:inline-flex;align-items:center;border:1px solid var(--borde-campo);border-radius:20px;background:var(--blanco);color:var(--texto);font-size:14px;font-weight:600;text-decoration:none}
.pln-selector a:hover,.pln-selector a:focus-visible{border-color:var(--verde-700);color:var(--verde-900)}
.pln-selector a[aria-current=page]{background:var(--verde-900);border-color:var(--verde-900);color:#fff}
.pln-planes{margin-top:-2px}
.pln-planes a{font-weight:500;font-size:14px;border-style:dashed}
.pln-planes a[aria-current=page]{border-style:solid}
.pln-aviso{margin:0 0 8px;padding:6px 10px;border-left:3px solid var(--oro);background:var(--oro-050);font-size:14px}
.pln-periodo>summary{display:flex;align-items:center;gap:8px;min-height:32px;cursor:pointer;list-style:none;font-size:14px;font-weight:700;color:var(--verde-900);user-select:none}
.pln-periodo>summary::-webkit-details-marker{display:none}
.pln-periodo>summary::before{content:"";flex:none;width:7px;height:7px;border-right:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(-45deg);transition:transform .15s;margin:0 3px 0 2px}
.pln-periodo[open]>summary::before{transform:rotate(45deg)}
.pln-periodo>summary small{margin-left:auto;font-weight:400;font-size:14px;color:var(--gris-600)}
.pln-periodo>summary:focus-visible{outline:2px solid var(--verde-700);outline-offset:2px;border-radius:4px}
.pln-tambien{margin:0 0 4px 12px;padding-left:8px;border-left:2px solid var(--oro-arena)}
.pln-tambien>span{display:block;font-size:14px;color:var(--gris-600);margin-top:2px}
.pln-tambien .pln-fila{border-top:0;min-height:24px}
.pln-estado{margin:4px 0 0;color:var(--gris-600);font-size:14px}
/* Semestres y resultados en columnas; cada asignatura en un renglón bajo con iconos pequeños. */
.pln-rejilla{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(290px,100%),1fr));gap:8px;align-items:start}
.pln-periodo,.pln-resultado{background:var(--blanco);border:1px solid var(--gris-100);border-radius:var(--radio);padding:4px 8px 2px}
.pln-periodo h2,.pln-resultado h2{font-size:14px;margin:2px 0;color:var(--verde-900)}
.pln-resultado h2 small{font-weight:400;color:var(--gris-600);font-size:14px;margin-left:6px}
.pln-resultado mark,.pln-fila mark{background:var(--oro-050);color:inherit;border-radius:2px}
.pln-fila{display:flex;align-items:center;gap:6px;min-height:26px;padding:1px 0;border-top:1px solid var(--gris-100);font-size:14px;line-height:1.2}
.pln-fila>:first-child{flex:1;min-width:0}
.pln-fila small{color:var(--gris-600);font-size:14px}
.pln-docs{display:flex;gap:3px;flex:none}
.pln-doc{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border:1px solid transparent;border-radius:5px;background:var(--verde-050);color:var(--verde-900);text-decoration:none}
.pln-doc .icono{width:15px;height:15px}
.pln-doc[data-tipo=guia_evaluacion]{background:var(--oro-050);color:var(--oro-texto)}
.pln-doc:hover,.pln-doc:focus-visible{background:var(--verde-900);color:#fff}
.pln-sin{color:var(--gris-600);font-size:14px;white-space:nowrap}
.pln-carreras{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(240px,100%),1fr));gap:8px}
.pln-carrera{display:flex;flex-direction:column;background:var(--blanco);border:1px solid var(--gris-100);border-top:4px solid var(--verde-900);border-radius:var(--radio);padding:8px 12px;color:inherit;text-decoration:none}
.pln-carrera:hover,.pln-carrera:focus-visible{border-color:var(--verde-700)}
.pln-carrera b{font-size:14px;color:var(--verde-900)}
.pln-carrera span{color:var(--gris-600);font-size:14px;margin-top:1px}
.pln-plan{display:flex;flex-wrap:wrap;align-items:center;gap:4px 12px;margin:0 0 8px;font-size:14px;color:var(--gris-600)}
.pln-plan a.pln-pdf{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;background:var(--oro-050);border:1px solid var(--oro-arena);border-radius:20px;color:var(--texto);font-weight:600;text-decoration:none}
.pln-plan a.pln-pdf:hover,.pln-plan a.pln-pdf:focus-visible{border-color:var(--oro);background:var(--blanco)}
.pln-plan .icono{flex:none;color:var(--verde-900)}
.pln-plan small{color:var(--gris-600);font-weight:400}
[hidden]{display:none!important}
.pln-docs{display:grid;grid-template-columns:repeat(<?= max(1, count($plnTipos)) ?>,24px)}
.pln-sin{grid-column:1/-1;justify-self:end}
<?php foreach ($plnTipos as $i => $t): ?>.pln-doc[data-tipo=<?= $t ?>]{grid-column:<?= $i + 1 ?>}
<?php endforeach; ?>
@media (max-width:520px){.pln-rejilla{grid-template-columns:1fr}}
@media (pointer:coarse){
  .pln-fila{min-height:38px;font-size:14px}
  .pln-docs{grid-template-columns:repeat(<?= max(1, count($plnTipos)) ?>,36px)}
  .pln-doc{width:36px;height:36px}
  .pln-doc .icono{width:18px;height:18px}
  .pln-periodo>summary{min-height:44px;font-size:14px}
  .pln-selector a{min-height:38px}
}
</style>
