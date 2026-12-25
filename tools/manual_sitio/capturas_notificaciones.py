#!/usr/bin/env python3
"""Capturas del tema «Recibir notificaciones» (public/assets/manual/notificaciones/): Android, iPhone y computadora.

Abre /notificaciones/app del sitio LOCAL con la cuenta ficticia de alumno, simulando cada dispositivo. Mismos requisitos que
pantallas.py (MANUAL_CLAVE, TUTORIALES_BASE); nunca contra producción. Volver a correrlo si cambia guia_app.php o push.js.
"""
import io
import os

import pantallas as P
from PIL import Image
from playwright.sync_api import sync_playwright
if '127.0.0.1' not in P.BASE and 'localhost' not in P.BASE:
    raise SystemExit('Solo contra el sitio local.')
DEST=os.path.join(P.RAIZ,'public','assets','manual','notificaciones'); os.makedirs(DEST,exist_ok=True)
COMUN="Object.defineProperty(Notification,'permission',{get:()=>'default'});"
INST="window.__trazaInstalar={prompt(){},userChoice:new Promise(()=>{})};document.dispatchEvent(new Event('traza-instalable'));"
def foto(pg,ancla):
    pg.evaluate("a=>{const e=document.querySelector(a);window.scrollTo(0,e.getBoundingClientRect().top+scrollY-90)}",ancla); pg.wait_for_timeout(500)
    return Image.open(io.BytesIO(pg.screenshot())).convert('RGB')
def juntar(a,b,n):
    m=40; im=Image.new('RGB',(a.width+b.width+3*m,a.height+2*m),(233,237,232)); im.paste(a,(m,m)); im.paste(b,(a.width+2*m,m))
    im=im.resize((1100,round(im.height*1100/im.width)),Image.LANCZOS); im.save(os.path.join(DEST,n+'.jpg'),quality=86)
with sync_playwright() as pw:
    try: nav=pw.chromium.launch()
    except Exception: nav=pw.chromium.launch(channel='chrome')
    def abrir(init,**k):
        c=nav.new_context(locale='es-MX',timezone_id='America/Mexico_City',**k); c.add_init_script(init); p=c.new_page()
        P.entrar(p,P.CUENTAS['alumno']); p.goto(P.BASE+'notificaciones/app',wait_until='networkidle'); p.wait_for_timeout(800)
        
        if P.es_error(p): print(p.url, p.inner_text('body')[:900]); raise SystemExit(1)
        return p
    tel=dict(viewport={'width':390,'height':500},device_scale_factor=2,is_mobile=True,has_touch=True)
    ua_i=pw.devices['iPhone 14']['user_agent']; ua_a=pw.devices['Pixel 7']['user_agent']
    p=abrir(COMUN,user_agent=ua_a,**tel); p.evaluate(INST); juntar(foto(p,'#instalar'),foto(p,'#activar-push'),'android')
    tel['viewport']={'width':390,'height':560}
    p=abrir("delete window.PushManager;",user_agent=ua_i,**tel); a=foto(p,'#instalar')
    p=abrir(COMUN+"Object.defineProperty(navigator,'standalone',{get:()=>true});",user_agent=ua_i,**tel); juntar(a,foto(p,'#activar-push'),'iphone')
    p=abrir(COMUN,viewport={'width':1280,'height':820}); p.evaluate(INST); p.wait_for_timeout(300)
    im=foto(p,'#instalar')
    # Solo las dos tarjetas: sin encabezado ni datos de la cuenta.
    r=p.evaluate("()=>{const a=document.querySelector('#instalar').getBoundingClientRect(),b=document.querySelector('#activar-push').getBoundingClientRect();return [a.left-16,a.top-12,a.right+16,b.bottom+12]}")
    im.crop([round(x) for x in r]).save(os.path.join(DEST,'computadora.jpg'),quality=88)
    nav.close()
print(os.listdir(DEST))
