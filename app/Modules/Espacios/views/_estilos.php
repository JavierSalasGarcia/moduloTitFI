<style>
.esp{--esp-examen:#9C8412;--esp-evento:#1f6fb2;--esp-coloquio:#7a3fa0;--esp-clase:#2C5234;--esp-otro:#6b7280}
.esp .t-examen{--c:var(--esp-examen)}.esp .t-evento{--c:var(--esp-evento)}.esp .t-coloquio{--c:var(--esp-coloquio)}.esp .t-clase{--c:var(--esp-clase)}.esp .t-otro{--c:var(--esp-otro)}
.esp-barra{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;margin-bottom:12px}
.esp-barra label{display:block;font-weight:600;min-width:min(340px,100%)}
.esp-barra select{display:block;width:100%;min-height:44px;font-size:16px;margin-top:4px}
.esp-leyenda{display:flex;flex-wrap:wrap;gap:6px 14px;list-style:none;padding:0;margin:0 0 12px;font-size:14px}
.esp-leyenda li{display:flex;align-items:center;gap:6px}
.esp-leyenda i{width:12px;height:12px;border-radius:3px;background:var(--c);display:inline-block}
.esp-leyenda li.libre i{background:#fff;border:1px solid #9ca3af}
.esp-rejilla{display:grid;grid-template-columns:minmax(280px,360px) minmax(0,1fr);gap:16px;align-items:start}
@media (max-width:900px){.esp-rejilla{grid-template-columns:1fr}}
.esp-mes-cab{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px}
.esp-mes-cab h2{margin:0;font-size:16px}
.esp-mes{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:2px;text-align:center}
.esp-mes b{font-size:14px;color:var(--gris-600,#4b5563);padding:2px 0}
.esp-mes a{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:44px;border-radius:8px;border:1px solid transparent;text-decoration:none;color:inherit}
.esp-mes a:hover{background:#eef5ef}
.esp-mes a.hoy{border-color:#2C5234}
.esp-mes a.sel{background:#2C5234;color:#fff}
.esp-mes a.pasado{opacity:.5}
.esp-mes a.sin-labores{background:#e5e7eb;color:#4b5563;text-decoration:line-through}
.esp-mes a.sin-labores.sel{background:#4b5563;color:#fff}
.esp-leyenda li.sin-labores i{background:#e5e7eb;border:1px solid #9ca3af}
.esp-linea.esp-sin-labores .esp-libre{background:repeating-linear-gradient(135deg,#f3f4f6 0 6px,#e5e7eb 6px 12px);cursor:not-allowed}
.esp-sin-labores-aviso{margin:0 0 8px;padding:8px 12px;border-radius:8px;background:#f3f4f6;border-left:5px solid #4b5563;font-weight:600}
.esp-sin-labores-aviso.destello{animation:esp-destello .9s ease}
@keyframes esp-destello{0%,60%{background:#fde68a}100%{background:#f3f4f6}}
@media (prefers-reduced-motion:reduce){.esp-sin-labores-aviso.destello{animation:none}}
.esp-puntos{display:flex;gap:2px;height:7px;margin-top:2px}
.esp-puntos i{width:7px;height:7px;border-radius:50%;background:var(--c)}
.esp-mes a.sel .esp-puntos i{box-shadow:0 0 0 1px #fff}
.esp-linea{display:grid;grid-template-columns:52px minmax(0,1fr);grid-auto-rows:34px;padding-top:8px;user-select:none;-webkit-user-select:none}
.esp-hora{grid-column:1;font-size:14px;color:var(--gris-600,#4b5563);transform:translateY(-8px)}
.esp-libre{grid-column:2;border-top:1px dashed #e5e7eb;background:#fff}
.esp-libre.en-punto{border-top-style:solid}
.esp-bloque{grid-column:2;z-index:1;margin:1px 0;border-radius:6px;border-left:5px solid var(--c);background:color-mix(in srgb,var(--c) 14%,#fff);padding:2px 8px;overflow:hidden;font-size:14px;line-height:1.25;cursor:pointer}
.esp-bloque b{margin-left:6px}
.esp-tipo{display:inline-block;background:var(--c);color:#fff;border:0;border-radius:999px;padding:2px 10px;font-size:14px;font-weight:600;line-height:1.4;font-family:inherit;cursor:pointer;touch-action:manipulation}
.esp-editable .esp-libre{cursor:crosshair}
.esp-editable .esp-libre,.esp-editable .esp-bloque.mio{-webkit-touch-callout:none}
.esp-marca{position:relative;grid-column:2;z-index:2;pointer-events:none;border-radius:6px;border:2px solid #2C5234;background:rgba(44,82,52,.22);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px}
.esp-quitar{pointer-events:auto;position:absolute;right:0;top:0;width:44px;height:100%;max-height:44px;border:0;background:none;color:inherit;font-size:24px;line-height:1;font-weight:700;cursor:pointer;touch-action:manipulation}
.esp-marca.liberar{border-color:#b91c1c;background:rgba(185,28,28,.2);color:#7f1d1d}
.esp-liberar-barra{position:sticky;bottom:8px;z-index:3;display:flex;gap:8px;flex-wrap:wrap;align-items:center;background:#fff;border:2px solid #b91c1c;border-radius:10px;padding:10px 12px;margin-top:8px;box-shadow:0 6px 20px rgba(0,0,0,.18)}
.esp-liberar-barra[hidden]{display:none}
.esp-campos{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:12px}
.esp-campos .ancho{grid-column:1/-1}
.esp-campos [hidden]{display:none}
.esp dialog{border:0;border-radius:14px;padding:18px;max-width:min(560px,94vw);width:100%;box-shadow:0 20px 60px rgba(0,0,0,.35)}
.esp dialog::backdrop{background:rgba(0,0,0,.45)}
.esp dialog h3{margin:8px 0 4px;font-size:16px}
.esp dialog .acciones{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px;align-items:center}
.esp-quien{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:4px 0}
</style>
