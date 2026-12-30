<style>
.acr-intro { max-width: 860px; }
.acr-rejilla { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(270px,100%), 1fr)); gap: 12px; margin: 12px 0 24px; }
.acr-tarjeta { display: block; padding: 14px 16px; border: 1px solid var(--gris-200, #e5e7eb); border-radius: 12px; background: #fff; text-decoration: none; color: inherit; }
a.acr-tarjeta:hover, a.acr-tarjeta:focus-visible { border-color: var(--verde-700, #3E7350); }
.acr-tarjeta strong { display: block; font-size: 16px; }
.acr-tarjeta small { display: block; color: var(--gris-600, #4b5563); margin-top: 4px; }
.acr-tabla { width: 100%; border-collapse: collapse; font-size: 14px; }
.acr-tabla th, .acr-tabla td { text-align: left; vertical-align: top; padding: 8px 10px; border-bottom: 1px solid var(--gris-200, #e5e7eb); }
.acr-tabla th { font-size: 14px; text-transform: uppercase; letter-spacing: .03em; color: var(--gris-600, #4b5563); }
.acr-num { white-space: nowrap; font-weight: 600; color: var(--verde-900, #2C5234); }
.acr-chip { display: inline-block; padding: 1px 7px; margin: 0 3px 3px 0; border-radius: 999px; font-size: 14px; font-weight: 600; background: #eef5f0; color: #2C5234; border: 1px solid #cfe1d5; }
.acr-chip.prep { background: #fbf6ec; color: #7a5a17; border-color: #ead9b3; }
.acr-chip.gris { background: #f3f4f6; color: #4b5563; border-color: #e5e7eb; }
.acr-nota { margin: 10px 0; padding: 10px 14px; border-left: 4px solid #CA9E52; background: #fbf6ec; border-radius: 0 8px 8px 0; max-width: 860px; }
.acr-cat { margin: 22px 0 6px; font-size: 16px; }
.acr-grupo { margin: 26px 0 0; font-size: 14px; text-transform: uppercase; letter-spacing: .04em; color: var(--gris-600, #4b5563); }
.acr-lista { max-width: 860px; }
.acr-form { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: flex-end; margin-top: 8px; }
.acr-form label { display: block; font-size: 14px; color: var(--gris-600, #4b5563); }
.acr-desliza { overflow-x: auto; }
</style>
<style>
.acr-sem { display: inline-block; width: 12px; height: 12px; border-radius: 50%; margin-right: 6px; vertical-align: -1px; background: #9ca3af; }
.acr-sem.verde { background: #2f8f4e; } .acr-sem.azul { background: #2563eb; } .acr-sem.ambar { background: #d99a1c; } .acr-sem.rojo { background: #c0392b; }
.acr-chip.rojo { background: #fdecea; color: #8a1f14; border-color: #f5c6c0; }
.acr-chip.azul { background: #e8f0fe; color: #1e40af; border-color: #c7d7fb; }
.acr-caja { max-width: 860px; padding: 14px 16px; margin: 12px 0; border: 1px solid var(--gris-200, #e5e7eb); border-radius: 12px; background: #fff; }
.acr-caja h3 { margin: 0 0 8px; font-size: 16px; }
.acr-campo { display: grid; gap: 4px; margin-bottom: 10px; max-width: 560px; }
.acr-campo label { font-size: 14px; color: var(--gris-600, #4b5563); }
.acr-campo input[type=text], .acr-campo textarea, .acr-campo select { width: 100%; }
.acr-linea { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; }
.acr-leyenda { font-size: 14px; color: var(--gris-600, #4b5563); margin: 8px 0 14px; }
.acr-leyenda span { margin-right: 14px; white-space: nowrap; }
</style>
