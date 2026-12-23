<style>
/* El tablero usa todo el ancho del monitor; el resto del sitio conserva su ancho de lectura. */
.contenido:has(.tb){max-width:none!important}
.tb{--v:#2f8f4e;--a:#d99a1c;--r:#c0392b;--g:#9ca3af;--linea:#e3e8e3;--suave:#55645a;font-variant-numeric:tabular-nums}
.tb *{box-sizing:border-box}
.tb-verde{--c:var(--v)}.tb-amarillo{--c:var(--a)}.tb-rojo{--c:var(--r)}.tb-gris{--c:var(--g)}
.tb-ruta{font-size:14px;margin:0 0 10px;color:var(--suave)}
.tb-intro{color:var(--suave);max-width:900px;margin:0 0 14px}
.tb-resumen{display:grid;grid-template-columns:minmax(240px,1fr) minmax(320px,2fr);gap:14px;margin:0 0 16px}
.tb-panel{background:#fff;border:1px solid var(--linea);border-radius:12px;padding:16px 18px;min-width:0}
.tb-grande{font-size:44px;line-height:1;font-weight:700;color:#1f3b27;margin:4px 0 8px}
.tb-panel h2,.tb-panel h3{margin:0 0 6px}
.tb-panel small,.tb-dato{color:var(--suave);font-size:13px}
.tb-luces{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
.tb-luz{display:block;border:1px solid var(--linea);border-left:5px solid var(--c);border-radius:10px;padding:10px 12px;text-decoration:none;color:inherit;background:#fff}
a.tb-luz:hover,a.tb-luz:focus-visible,.tb-luz.activa{background:#f3f7f3}
.tb-luz b{display:block;font-size:26px;line-height:1.1}.tb-luz span{display:block;font-weight:600;font-size:14px}.tb-luz small{display:block}
.tb-nav{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 16px;align-items:center}
.tb-ejes{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,430px),1fr));gap:14px;align-items:start}
.tb-cab{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}
.tb-cab h2,.tb-cab h3{font-size:17px;line-height:1.3}
.tb-pct{display:inline-flex;align-items:center;gap:6px;white-space:nowrap;font-weight:700}
.tb-pct i{width:12px;height:12px;border-radius:50%;background:var(--c);flex:none}
.tb-barra{position:relative;height:8px;border-radius:4px;background:#e8ece8;overflow:hidden;margin:6px 0}
.tb-barra span{display:block;height:100%;background:var(--c);border-radius:4px}
.tb-reparto{display:flex;gap:2px;height:8px;border-radius:4px;overflow:hidden;background:#fff;margin:8px 0 4px}.tb-reparto span{background:var(--c)}
.tb-fila{display:block;padding:10px 8px;margin:0 -8px;border-top:1px solid var(--linea);text-decoration:none;color:inherit;border-radius:6px}
a.tb-fila:hover,a.tb-fila:focus-visible{background:#f3f7f3}
.tb-fila .tb-cab{font-size:15px}
.tb-tabla{width:100%;border-collapse:collapse;font-size:14px;background:#fff}
.tb-tabla th,.tb-tabla td{padding:9px 10px;border-bottom:1px solid var(--linea);text-align:left;vertical-align:top}
.tb-tabla th{font-size:12.5px;color:var(--suave);font-weight:600}
.tb-tabla .n{text-align:right;white-space:nowrap}
.tb-tabla a{color:#1f5a30}
.tb-graf{display:flex;align-items:flex-end;gap:6px;height:170px;margin:14px 0 4px;border-bottom:1px solid #b9c4bc}
.tb-graf div{flex:1;min-width:0;height:100%;display:flex;align-items:flex-end;justify-content:center;gap:2px}
.tb-graf span{width:42%;max-width:20px;border-radius:3px 3px 0 0;min-height:1px}
.tb-prog{background:#b9cfbf}.tb-logr{background:#2f6b3a}
.tb-ejex{display:flex;gap:6px;font-size:11.5px;color:var(--suave)}.tb-ejex span{flex:1;text-align:center;min-width:0}
.tb-ley{font-size:13px;color:var(--suave)}.tb-ley i{display:inline-block;width:12px;height:12px;border-radius:3px;margin:0 5px 0 12px;vertical-align:-2px}.tb-ley i:first-child{margin-left:0}
.tb-dos{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:14px;margin:0 0 14px;align-items:start}
.tb-det{border-top:1px solid var(--linea);padding:8px 0}.tb-det summary{cursor:pointer}
.tb-det summary .tb-pct{float:right}
.tb-estado{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px;background:#f0f1ee;white-space:nowrap}
.tb-estado.aceptada{background:#e5f3e8}.tb-estado.enviada{background:#e6eefb}.tb-estado.observaciones{background:#fdf0dc}
@media (max-width:1000px){.tb-resumen,.tb-dos{grid-template-columns:minmax(0,1fr)}}
@media (max-width:700px){
  .tb-luces{grid-template-columns:repeat(2,minmax(0,1fr))}
  .tb-panel{padding:14px}
  .tb-tabla thead{display:none}
  .tb-tabla tr{display:block;border:1px solid var(--linea);border-radius:10px;padding:8px 12px;margin:0 0 10px}
  .tb-tabla td{display:flex;justify-content:space-between;gap:12px;border:0;padding:4px 0;text-align:right}
  .tb-tabla td:first-child{display:block;text-align:left;font-weight:600}
  .tb-tabla td[data-t]::before{content:attr(data-t);color:var(--suave);font-weight:400;text-align:left}
  .tb-ejex span:nth-child(even){visibility:hidden}
}
</style>
<?php
use App\Modules\Metas\Services\Tablero;
$pct = static fn(?int $n, string $c): string => '<span class="tb-pct tb-' . $c . '"><i></i>' . ($n === null ? e(Tablero::COLORES['gris']['nombre']) : $n . ' %<span class="sr-only"> ' . e(Tablero::COLORES[$c]['nombre']) . '</span>') . '</span>';
$barra = static fn(?int $n, string $c): string => '<div class="tb-barra tb-' . $c . '" aria-hidden="true"><span style="width:' . min(100, max(0, (int) $n)) . '%"></span></div>';
$reparto = static function (array $colores): string {
    $h = '';
    foreach ($colores as $c => $n) {
        $h .= $n ? '<span class="tb-' . $c . '" style="flex:' . $n . '"></span>' : '';
    }
    return '<div class="tb-reparto" aria-hidden="true">' . $h . '</div>';
};
?>
