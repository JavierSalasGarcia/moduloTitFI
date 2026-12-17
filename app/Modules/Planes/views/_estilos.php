<?php
// Una columna por tipo de documento publicado, para que los iconos queden alineados entre asignaturas.
$plnTipos = [];
foreach ($indice['asignaturas'] as $x) { foreach ($x['d'] as $d) { $plnTipos[$d[0]] = true; } }
$plnTipos = array_values(array_intersect(array_keys(\App\Modules\Planes\Planes::TIPOS), array_keys($plnTipos)));
?>
<style>
.pln-buscador{margin-bottom:14px;padding:14px 16px}
.pln-buscador label.pln-rotulo{display:block;font-weight:700;margin-bottom:6px}
.pln-buscador input[type=search]{width:100%;min-height:44px;font-size:16px;padding:8px 12px}
.pln-filtros{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;align-items:center}
.pln-filtros>span{font-size:13px;color:var(--gris-600);min-width:56px}
.pln-chip{display:inline-flex;align-items:center;gap:5px;border:1px solid var(--borde-campo);background:var(--blanco);color:var(--texto);border-radius:20px;padding:4px 12px;min-height:32px;font:inherit;font-size:13px;cursor:pointer}
.pln-chip .icono{width:16px;height:16px}
.pln-chip[aria-pressed=true]{background:var(--verde-900);border-color:var(--verde-900);color:#fff}
.pln-estado{margin:8px 0 0;color:var(--gris-600);font-size:13px}
/* Semestres y resultados en columnas; cada asignatura en un renglón bajo con iconos pequeños. */
.pln-rejilla{display:grid;grid-template-columns:repeat(auto-fill,minmax(400px,1fr));gap:12px;align-items:start}
.pln-periodo,.pln-resultado{background:var(--blanco);border:1px solid var(--gris-100);border-radius:var(--radio);padding:8px 12px 4px}
.pln-periodo h2,.pln-resultado h2{font-size:15px;margin:2px 0 4px;color:var(--verde-900)}
.pln-resultado h2 small{font-weight:400;color:var(--gris-600);font-size:12px;margin-left:6px}
.pln-resultado mark{background:var(--oro-050);color:inherit;border-radius:2px}
.pln-fila{display:flex;align-items:center;gap:8px;min-height:36px;padding:2px 0;border-top:1px solid var(--gris-100);font-size:14px;line-height:1.25}
.pln-fila>:first-child{flex:1;min-width:0}
.pln-fila small{color:var(--gris-600);font-size:12px}
.pln-docs{display:flex;gap:4px;flex:none}
.pln-doc{display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border:1px solid transparent;border-radius:6px;background:var(--verde-050);color:var(--verde-900);text-decoration:none}
.pln-doc .icono{width:18px;height:18px}
.pln-doc[data-tipo=guia_evaluacion]{background:var(--oro-050);color:var(--oro-texto)}
.pln-doc:hover,.pln-doc:focus-visible{background:var(--verde-900);color:#fff}
.pln-sin{color:var(--gris-600);font-size:12px;white-space:nowrap}
.pln-carreras{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:12px}
.pln-carrera{display:flex;flex-direction:column;background:var(--blanco);border:1px solid var(--gris-100);border-top:4px solid var(--verde-900);border-radius:var(--radio);padding:12px 14px;color:inherit;text-decoration:none}
.pln-carrera:hover,.pln-carrera:focus-visible{border-color:var(--verde-700)}
.pln-carrera b{font-size:16px;color:var(--verde-900)}
.pln-carrera span{color:var(--gris-600);font-size:13px;margin-top:2px}
.pln-plan{display:flex;flex-wrap:wrap;gap:10px;margin:0 0 14px}
.pln-plan a{display:flex;align-items:center;gap:10px;flex:0 1 380px;padding:8px 14px;background:var(--blanco);border:1px solid var(--gris-100);border-left:4px solid var(--oro);border-radius:var(--radio);color:inherit;text-decoration:none}
.pln-plan a:hover,.pln-plan a:focus-visible{border-color:var(--oro)}
.pln-plan .icono{flex:none;color:var(--verde-900)}
.pln-plan small{display:block;color:var(--gris-600)}
[hidden]{display:none!important}
.pln-docs{display:grid;grid-template-columns:repeat(<?= max(1, count($plnTipos)) ?>,32px)}
.pln-sin{grid-column:1/-1;justify-self:end}
<?php foreach ($plnTipos as $i => $t): ?>.pln-doc[data-tipo=<?= $t ?>]{grid-column:<?= $i + 1 ?>}
<?php endforeach; ?>
@media (max-width:520px){.pln-rejilla{grid-template-columns:1fr}}
@media (pointer:coarse){
  .pln-fila{min-height:46px}
  .pln-docs{grid-template-columns:repeat(<?= max(1, count($plnTipos)) ?>,40px)}
  .pln-doc{width:40px;height:40px}
  .pln-chip{min-height:40px}
}
</style>
