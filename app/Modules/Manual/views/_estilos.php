<style>
.man-intro { max-width: 860px; }
.man-rejilla { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(260px,100%), 1fr)); gap: 12px; margin: 12px 0 26px; }
.man-tarjeta { display: block; padding: 14px 16px; border: 1px solid var(--gris-200, #e5e7eb); border-radius: 12px; background: #fff; text-decoration: none; color: inherit; }
.man-tarjeta:hover, .man-tarjeta:focus-visible { border-color: var(--verde-700, #3E7350); }
.man-tarjeta strong { display: block; margin-bottom: 4px; }
.man-tarjeta small { color: var(--gris-600, #4b5563); }
.man-funcion { padding: 12px 0; border-top: 1px solid var(--gris-200, #e5e7eb); max-width: 860px; }
.man-funcion h3 { margin: 0 0 2px; font-size: 16px; }
.man-menu { font-weight: 600; color: var(--verde-900, #2C5234); }
.man-donde { margin: 0 0 6px; font-size: 14px; color: var(--gris-600, #4b5563); }
.man-video { display: inline-flex; align-items: center; gap: 9px; padding: 9px 16px; border-radius: 10px; background: #FF0000; color: #fff; font-weight: 700; font-size: 16px; text-decoration: none; box-shadow: 0 3px 10px rgba(255,0,0,.28); }
.man-video:hover, .man-video:focus-visible { background: #cc0000; color: #fff; }
.man-video-ico { width: 28px; height: 20px; display: block; flex: 0 0 auto; }
.man-video-etq { background: #fff; color: #FF0000; font-size: 14px; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; padding: 2px 8px; border-radius: 6px; }
.man-nota { margin: 10px 0; padding: 10px 14px; border-left: 4px solid #CA9E52; background: #fbf6ec; border-radius: 0 8px 8px 0; }
.man-captura { margin: 12px 0 18px; }
.man-captura img { max-width: 100%; height: auto; border: 1px solid var(--gris-200, #e5e7eb); border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,.06); }
.man-captura figcaption { font-size: 14px; color: var(--gris-600, #4b5563); margin-top: 4px; }
.man-codigo { background: #111827; color: #f9fafb; padding: 12px 14px; border-radius: 10px; overflow-x: auto; font-size: 14px; }
.man-tabla { overflow-x: auto; }
.man-pasos { list-style: none; padding: 0; margin: 0; max-width: 900px; counter-reset: paso; }
.man-pasos > li { counter-increment: paso; padding: 14px 0 6px 46px; position: relative; border-top: 1px solid var(--gris-200, #e5e7eb); }
.man-pasos > li::before { content: counter(paso); position: absolute; left: 0; top: 12px; width: 32px; height: 32px; border-radius: 50%; background: var(--verde-900, #2C5234); color: #fff; display: grid; place-items: center; font-weight: 700; }
.man-tramo { margin: 26px 0 8px; }
.man-doc { max-width: 860px; }
.man-doc h2 { margin-top: 28px; }
@media print { .man-tarjeta, .man-funcion { break-inside: avoid; } }
</style>
