<?php
// Una columna por tipo de documento publicado, para que los iconos queden alineados entre asignaturas.
$plnTipos = [];
foreach ($indice['asignaturas'] as $x) { foreach ($x['d'] as $d) { $plnTipos[$d[0]] = true; } }
$plnTipos = array_values(array_intersect(array_keys(\App\Modules\Planes\Planes::TIPOS), array_keys($plnTipos)));
?>
<style>
.pln-buscador{margin-bottom:18px}
.pln-buscador label.pln-rotulo{display:block;font-weight:700;margin-bottom:6px}
.pln-buscador input[type=search]{width:100%;min-height:48px;font-size:17px;padding:10px 14px}
.pln-filtros{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px;align-items:center}
.pln-filtros>span{font-size:14px;color:var(--gris-600);min-width:74px}
.pln-chip{border:1px solid var(--borde-campo);background:var(--blanco);color:var(--texto);border-radius:20px;padding:6px 14px;min-height:36px;font:inherit;font-size:14px;cursor:pointer}
.pln-chip[aria-pressed=true]{background:var(--verde-900);border-color:var(--verde-900);color:#fff}
.pln-estado{margin:12px 0 0;color:var(--gris-600);font-size:14px}
.pln-resultado{background:var(--blanco);border:1px solid var(--gris-100);border-radius:var(--radio);padding:14px 16px;margin-bottom:12px}
.pln-resultado h2{font-size:18px;margin:0 0 2px}
.pln-resultado mark{background:var(--oro-050);color:inherit;box-shadow:0 0 0 2px var(--oro-050);border-radius:2px}
.pln-resultado>p{margin:0 0 8px;color:var(--gris-600);font-size:14px}
.pln-fila{display:flex;flex-wrap:wrap;align-items:center;gap:6px 14px;padding:8px 0;border-top:1px solid var(--gris-100)}
.pln-fila>div:first-child{flex:1 1 260px;min-width:0}
.pln-fila small{color:var(--gris-600);display:block}
.pln-docs{display:flex;flex-wrap:wrap;gap:6px}
.pln-doc{display:inline-flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;min-width:68px;min-height:48px;padding:5px 8px;border:1px solid var(--gris-100);border-radius:var(--radio);background:var(--verde-050);color:var(--verde-900);font-size:12px;line-height:1.2;text-decoration:none}
.pln-doc:hover,.pln-doc:focus-visible{background:var(--verde-900);border-color:var(--verde-900);color:#fff}
.pln-sin{color:var(--gris-600);font-size:14px}
.pln-carreras{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:14px}
.pln-carrera{display:flex;flex-direction:column;background:var(--blanco);border:1px solid var(--gris-100);border-top:4px solid var(--verde-900);border-radius:var(--radio);padding:16px;color:inherit;text-decoration:none}
.pln-carrera:hover,.pln-carrera:focus-visible{border-color:var(--verde-700)}
.pln-carrera b{font-size:17px;color:var(--verde-900)}
.pln-carrera span{color:var(--gris-600);font-size:14px;margin-top:4px}
.pln-plan{display:flex;flex-wrap:wrap;gap:12px;margin:0 0 20px}
.pln-plan a{display:flex;align-items:center;gap:12px;flex:1 1 260px;max-width:460px;padding:14px 16px;background:var(--blanco);border:1px solid var(--gris-100);border-left:4px solid var(--oro);border-radius:var(--radio);color:inherit;text-decoration:none}
.pln-plan a:hover,.pln-plan a:focus-visible{border-color:var(--oro)}
.pln-plan .icono{flex:none;color:var(--verde-900)}
.pln-plan small{display:block;color:var(--gris-600)}
.pln-periodo{margin:0 0 20px}
.pln-periodo h2{font-size:18px;margin:0 0 4px}
[hidden]{display:none!important}
@media (min-width:701px){
  .pln-docs{display:grid;grid-template-columns:repeat(<?= max(1, count($plnTipos)) ?>,78px)}
  .pln-sin{grid-column:1/-1}
<?php foreach ($plnTipos as $i => $t): ?>  .pln-doc[data-tipo=<?= $t ?>]{grid-column:<?= $i + 1 ?>}
<?php endforeach; ?>}
</style>
