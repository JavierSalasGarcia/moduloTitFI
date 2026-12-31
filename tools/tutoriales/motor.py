"""Motor de los tutoriales en video de Traza FI (docs/TUTORIALES_VIDEO.md).

Un video es una lista de pasos. Cada paso tiene una frase de narración y las acciones que se ven en pantalla. Primero se
sintetiza la voz de cada frase (Piper). Luego el navegador hace las acciones y se queda en el paso hasta que termina su
audio, así voz e imagen coinciden sin editar. Por último ffmpeg une las imágenes, la voz, la portada y el cierre, y se
escriben los subtítulos (.srt) y el texto para YouTube.

SOLO contra una base local con personas ficticias. Variables de entorno (sin rutas personales en el código):
  TUTORIALES_BASE    URL del sitio local                        (por omisión http://127.0.0.1:8090/)
  TUTORIALES_VOZ     modelo .onnx de Piper                      (por omisión ../trazafi-tutoriales-voces/es_MX-claude-high.onnx)
  TUTORIALES_SALIDA  carpeta de los videos para YouTube         (por omisión tutoriales_youtube/, no se versiona)
  TUTORIALES_PHP     php con pdo_mysql                          (por omisión C:/xampp/php/php.exe si existe; si no, php)
"""
import base64
import hashlib
import json
import pathlib
import os
import re
import shutil
import subprocess
import sys
import time
import wave

RAIZ = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
AQUI = os.path.dirname(os.path.abspath(__file__))
BASE = os.environ.get('TUTORIALES_BASE', 'http://127.0.0.1:8090/').rstrip('/') + '/'
VOCES = os.path.join(os.path.dirname(RAIZ), 'trazafi-tutoriales-voces')
VOZ = os.environ.get('TUTORIALES_VOZ', os.path.join(os.path.dirname(RAIZ), 'trazafi-tutoriales-voces', 'es_MX-claude-high.onnx'))
SALIDA = os.environ.get('TUTORIALES_SALIDA', os.path.join(RAIZ, 'tutoriales_youtube'))
TRABAJO = os.path.join(SALIDA, '_trabajo')
PHP = os.environ.get('TUTORIALES_PHP', 'C:/xampp/php/php.exe' if os.path.exists('C:/xampp/php/php.exe') else 'php')
FFMPEG = shutil.which('ffmpeg') or 'ffmpeg'

ANCHO, ALTO, ESCALA = 1280, 720, 1.5          # 1920 × 1080 en el video
VIDEO = (1920, 1080)
MOVIL = False
# Cada guion sale en dos versiones (decisión del Subdirector Académico, 2026-12-20): horizontal, con la vista de computadora,
# y vertical, con la vista de celular, para que el sitio muestre la que corresponde al
# dispositivo. La voz se genera una vez; solo la grabación de pantalla se repite.
FORMATOS = {
    'horizontal': {'ancho': 1280, 'alto': 720, 'escala': 1.5, 'movil': False, 'sufijo': '', 'video': (1920, 1080)},
    # Vertical para Reels de Instagram y Facebook: la pantalla del teléfono (414 de ancho) se captura más baja para que
    # quepa, con los avatares y los subtítulos, dentro de la zona segura (ZONA_SEGURA) del video de 1080 × 1920.
    # Ancho de 520 (decisión del Subdirector Académico, 2026-12-21): letras un 20 % más pequeñas para que quepa más de la
    # página; el recuadro que ocupa en el video y la zona segura no cambian.
    'vertical': {'ancho': 520, 'alto': 575, 'escala': 880 / 520, 'movil': True, 'sufijo': '_vertical', 'video': (1080, 1920)},
}
UA_MOVIL = ('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) '
            'Version/17.0 Mobile/15E148 Safari/604.1')


def usar_formato(nombre):
    """Fija el tamaño de pantalla y de video del formato (horizontal o vertical)."""
    global ANCHO, ALTO, ESCALA, MOVIL, VIDEO
    f = FORMATOS[nombre]
    ANCHO, ALTO, ESCALA, MOVIL, VIDEO = f['ancho'], f['alto'], f['escala'], f['movil'], f['video']
    return f


def _tam():
    """Tamaño del video en píxeles: 1920 × 1080 (horizontal) o 1080 × 1920 (vertical)."""
    return VIDEO


def _captura():
    """Tamaño en píxeles de cada cuadro de la pantalla grabada."""
    return round(ANCHO * ESCALA), round(ALTO * ESCALA)


# Zona segura del vertical en Reels de Instagram y Facebook (px del video 1080 × 1920): arriba el encabezado, abajo el
# nombre de la cuenta y el texto de la publicación, a la derecha los íconos (me gusta, comentar, compartir).
ZONA_SEGURA = {'arriba': 250, 'abajo': 320, 'izquierda': 60, 'derecha': 140}
FILA_AVATARES = 245       # alto del renglón de avatares (vertical), justo debajo de la franja libre de arriba
ALTO_SUBTITULOS = 130     # espacio de dos renglones de subtítulos, debajo de la captura (vertical)
FPS = 30
VERDE, VERDE_CLARO, ORO = (44, 82, 52), (238, 244, 239), (156, 132, 18)
FUENTE = os.path.join(RAIZ, 'lib', 'fpdf', 'font', 'unifont', 'DMSans-{}.ttf')
PAUSA = 0.45                                   # silencio entre frases (s)
LAMINA_MINIMO = 3.0                            # tiempo mínimo que se ve una lámina (s); más si su texto lo pide
LAMINA_LECTURA = 4.0                           # palabras por segundo para calcular ese tiempo
ACELERA_MAXIMO = 8                              # veces que puede acelerarse la pantalla para alcanzar a la voz
PAUSA_LAMINA = 1.2                             # respiro adicional tras un párrafo que muestra una lámina (s)
# Velocidad de la voz sin cambiar el tono (atempo de ffmpeg sobre cada frase guardada); 1.0 = como la genera el modelo.
VELOCIDAD = float(os.environ.get('TUTORIALES_VELOCIDAD', '1.0'))   # 1.0: el Subdirector Académico prefirió la voz sin acelerar (2026-12-21)

# Cómo debe leer la voz algunas palabras; el subtítulo conserva la escritura original.
PRONUNCIACION = [
    (r'\bTraza FI\b', 'Traza efe i'),
    (r'\bUAEMéx\b|\bUAEMEX\b|\bUAEM\b', 'uaem'),
    (r'\b2FA\b', 'verificación en dos pasos'),
    (r'\bPDF\b', 'pe de efe'),
    (r'\bFI\b', 'efe í'),
    (r'@', ' arroba '),
    (r'\bVo\. ?Bo\.', 'visto bueno'),
]


def para_voz(texto):
    for patron, voz in PRONUNCIACION:
        texto = re.sub(patron, voz, texto)
    return texto


# ----------------------------------------------------------------------------------------------------- voz

class Voz:
    def __init__(self):
        if not os.path.exists(VOZ):
            raise SystemExit('No encuentro la voz de Piper en ' + VOZ + ' (ver docs/TUTORIALES_VIDEO.md).')
        import warnings
        warnings.filterwarnings('ignore', category=DeprecationWarning)
        from piper import PiperVoice
        from piper.config import SynthesisConfig
        self.voz = PiperVoice.load(VOZ)
        self.cfg = SynthesisConfig(length_scale=1.06)
        self.cache = os.path.join(TRABAJO, 'voz')
        os.makedirs(self.cache, exist_ok=True)

    def frase(self, texto):
        """WAV de la frase (en caché por su texto) y su duración en segundos."""
        clave = hashlib.sha256((os.path.basename(VOZ) + '|' + texto).encode()).hexdigest()[:16]
        ruta = os.path.join(self.cache, clave + '.wav')
        if not os.path.exists(ruta):
            with wave.open(ruta + '.tmp', 'wb') as w:
                self.voz.synthesize_wav(para_voz(texto), w, syn_config=self.cfg)
            os.replace(ruta + '.tmp', ruta)
        with wave.open(ruta) as w:
            return ruta, w.getnframes() / w.getframerate()


# Muestra de la voz (decisión del Subdirector Académico, 2026-12-20): tramo de 11.8 s de su grabación nueva, con varias
# «r», elegido porque la voz que genera es la que menos errores tiene al verificarla con Whisper. La anterior era
# referencia_voz.wav. El nombre entra en la llave de la caché: al cambiar de muestra, toda la voz se vuelve a generar.
REFERENCIA = 'referencia_voz_nueva_a.wav'


class VozChatterbox:
    """Voz clonada con Chatterbox (español de México) en un proceso aparte con su propio entorno de Python."""

    def __init__(self):
        py = os.environ.get('TUTORIALES_CHATTERBOX_PY', os.path.join(VOCES, 'chatterbox_env', 'Scripts', 'python.exe'))
        env = dict(os.environ)
        env.setdefault('TUTORIALES_CHATTERBOX_MODELO', os.path.join(VOCES, 'modelo_es_mx'))
        env.setdefault('TUTORIALES_CHATTERBOX_REFERENCIA', os.path.join(VOCES, REFERENCIA))
        env['PYTHONIOENCODING'] = 'utf-8'
        self.id = 'chatterbox|' + os.path.basename(env['TUTORIALES_CHATTERBOX_REFERENCIA'])
        self.cache = os.path.join(TRABAJO, 'voz')
        os.makedirs(self.cache, exist_ok=True)
        self.env, self.py, self.proc, self.whisper = env, py, None, None

    def _proceso(self):
        if self.proc is None:
            self.proc = subprocess.Popen([self.py, os.path.join(AQUI, 'voz_chatterbox.py')], stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                                         stderr=subprocess.DEVNULL, text=True, encoding='utf-8', env=self.env)
            if 'listo' not in self._respuesta():
                raise RuntimeError('No arrancó la voz Chatterbox (' + self.py + ').')
        return self.proc

    def _verificador(self):
        """Proceso de Whisper (TUTORIALES_WHISPER_PY) que comprueba cada frase; None si no está disponible."""
        if self.whisper is None:
            py = os.environ.get('TUTORIALES_WHISPER_PY', os.path.expanduser(r'~\.conda\envs\audiovisual\python.exe'))
            if not os.path.exists(py):
                self.whisper = False
                return None
            self.whisper = subprocess.Popen([py, os.path.join(AQUI, 'verificar_voz.py')], stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                                            stderr=subprocess.DEVNULL, text=True, encoding='utf-8', env=self.env)
            self._leer(self.whisper)
        return self.whisper or None

    @staticmethod
    def _leer(proc):
        """Siguiente línea JSON del proceso; las bibliotecas también escriben avisos en la salida estándar."""
        for linea in proc.stdout:
            if linea.startswith('{'):
                return json.loads(linea)
        return {}

    def _respuesta(self):
        return json.dumps(self._leer(self.proc))

    def frase(self, texto):
        """Genera la frase y, con Whisper, comprueba que se dijo completa; si no, prueba otras semillas."""
        clave = hashlib.sha256((self.id + '|' + texto).encode()).hexdigest()[:16]
        ruta = os.path.join(self.cache, clave + '.wav')
        if not os.path.exists(ruta):
            p = self._proceso()
            mejor = (-1.0, None)
            for semilla in (7, 11, 23, 41):
                tmp = '%s.%d.tmp.wav' % (ruta, semilla)
                p.stdin.write(json.dumps({'texto': para_voz(texto), 'salida': tmp, 'semilla': semilla}) + '\n')
                p.stdin.flush()
                if 'duracion' not in self._respuesta():
                    raise RuntimeError('La voz no generó: ' + texto)
                v = self._verificador()
                if not v:
                    mejor = (1.0, tmp)
                    break
                v.stdin.write(json.dumps({'wav': tmp, 'textos': [texto, para_voz(texto)]}) + '\n')
                v.stdin.flush()
                r = self._leer(v)
                sim = float(r.get('similitud', 0))
                if sim > mejor[0]:
                    if mejor[1]:
                        os.remove(mejor[1])
                    mejor = (sim, tmp)
                else:
                    os.remove(tmp)
                if sim >= 0.85:
                    break
                print('  voz: %.2f «%s» se oyó «%s»; otra semilla' % (sim, texto[:50], r.get('oido', '')[:60]))
            if mejor[0] < 0.75:
                print('  AVISO voz: la mejor versión de «%s» coincide %.0f %%; revisar de oído' % (texto[:60], mejor[0] * 100))
            os.replace(mejor[1], ruta)
        ruta = acelerar(ruta)
        with wave.open(ruta) as w:
            return ruta, w.getnframes() / w.getframerate()


class VozQwen(VozChatterbox):
    """Voz clonada con Qwen3-TTS (voz_qwen.py, entorno qwen_env). Elegida por el Subdirector Académico el 2026-12-20:
    es la única que le suena a español de México; Chatterbox y las demás le sonaron con acento extranjero."""

    def __init__(self):
        super().__init__()
        self.py = os.environ.get('TUTORIALES_QWEN_PY', os.path.join(VOCES, 'qwen_env', 'Scripts', 'python.exe'))
        self.env.setdefault('TUTORIALES_QWEN_REFERENCIA', os.path.join(VOCES, 'referencia_qwen.wav'))
        self.env.setdefault('TUTORIALES_QWEN_TEXTO', os.path.join(VOCES, 'referencia_qwen.txt'))
        self.env.setdefault('HF_HUB_DISABLE_SYMLINKS_WARNING', '1')
        self.id = 'qwen06|' + os.path.basename(self.env['TUTORIALES_QWEN_REFERENCIA'])

    def _proceso(self):
        if self.proc is None:
            self.proc = subprocess.Popen([self.py, os.path.join(AQUI, 'voz_qwen.py')], stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                                         stderr=subprocess.DEVNULL, text=True, encoding='utf-8', env=self.env)
            if 'listo' not in self._respuesta():
                raise RuntimeError('No arrancó la voz Qwen (' + self.py + ').')
        return self.proc


def clave_voz(texto):
    """Clave de un párrafo de narración grabado por el Subdirector Académico: la misma en narraciones.json (lo que él lee
    en Traza FI) y aquí. Si el texto cambia, cambia la clave y hay que volver a grabarlo."""
    return hashlib.sha256(' '.join(str(texto).split()).encode('utf-8')).hexdigest()[:16]


# Voz grabada por el Subdirector Académico (decisión del 2026-12-21: no le gustó la pronunciación de la voz sintética).
# tools/tutoriales/voz_grabada.py baja sus tomas de Traza FI (/herramientas/voz-tutoriales) y deja aquí cada párrafo limpio:
# <clave>.wav, 48 kHz, mono, 16 bits.
VOZ_GRABADA = os.environ.get('TUTORIALES_VOZ_GRABADA', os.path.join(VOCES, 'grabada'))


class FaltaGrabacion(RuntimeError):
    pass


class VozGrabada:
    """La narración del video con la voz grabada del Subdirector Académico. Si falta un párrafo, el video no se graba."""

    def frase(self, texto):
        ruta = os.path.join(VOZ_GRABADA, clave_voz(texto) + '.wav')
        if not os.path.exists(ruta):
            raise FaltaGrabacion('Falta la grabación del párrafo «%s» (clave %s): grábalo en Traza FI, /herramientas/voz-tutoriales, y corre '
                                 'python tools/tutoriales/voz_grabada.py' % (texto[:80], clave_voz(texto)))
        with wave.open(ruta) as w:
            return ruta, w.getnframes() / w.getframerate()


def acelerar(ruta):
    """Copia de la frase a VELOCIDAD con el mismo tono (se guarda junto a la original y se reutiliza)."""
    if abs(VELOCIDAD - 1.0) < 0.001:
        return ruta
    rapida = '%s_x%.2f.wav' % (ruta[:-4], VELOCIDAD)
    if not os.path.exists(rapida):
        subprocess.run([FFMPEG, '-y', '-loglevel', 'error', '-i', ruta, '-af', 'atempo=%.3f' % VELOCIDAD, '-c:a', 'pcm_s16le', rapida],
                       check=True)
    return rapida


def nueva_voz():
    """Voz de los tutoriales: la grabada por el Subdirector Académico, párrafo por párrafo (decisión del 2026-12-21).
    TUTORIALES_MOTOR_VOZ=qwen usa la voz clonada (Qwen3-TTS), =chatterbox la anterior y =piper solo pruebas que no se
    publican."""
    motor_voz = os.environ.get('TUTORIALES_MOTOR_VOZ', 'grabada').lower()
    if motor_voz == 'piper':
        return Voz()
    if motor_voz == 'chatterbox':
        return VozChatterbox()
    return VozQwen() if motor_voz == 'qwen' else VozGrabada()


# ------------------------------------------------------------------------------------------------ preparar

def preparar(*args):
    """Ajusta la base local para el video (tools/tutoriales/preparar.php). Devuelve su JSON."""
    # Las acciones de Reuniones viven en su propio archivo (preparar_reuniones.php), con las mismas protecciones.
    script = 'preparar_reuniones.php' if args and args[0] in ('rol', 'reuniones_limpiar') else 'preparar.php'
    if args and str(args[0]).startswith('reins_'):
        script = 'preparar_reinscripcion.php'
    if args and str(args[0]).startswith('grado_'):
        script = 'preparar_grado.php'
    if args and str(args[0]).startswith('tit2_'):
        script = 'preparar_titulacion2.php'
    if args and str(args[0]).startswith('gui_'):
        script = 'preparar_guiones.php'
    if args and str(args[0]).startswith('pos_'):
        script = 'preparar_posgrado.php'
    if args and str(args[0]).startswith('acr_'):
        script = 'preparar_acreditaciones.php'
    if args and str(args[0]).startswith('gru_'):
        script = 'preparar_grupos.php'
    if args and str(args[0]).startswith('pex_'):
        script = 'preparar_pagos.php'
    if args and str(args[0]).split('_')[0] in ('esp', 'firma', 'aviso'):
        script = 'preparar_' + {'esp': 'espacios', 'firma': 'firmas', 'aviso': 'avisos'}[str(args[0]).split('_')[0]] + '.php'
    r = subprocess.run([PHP, os.path.join(AQUI, script), *map(str, args)], capture_output=True, text=True, encoding='utf-8', cwd=RAIZ)
    if r.returncode != 0:
        raise RuntimeError(script + ' ' + ' '.join(map(str, args)) + ': ' + (r.stdout + r.stderr).strip())
    try:
        return json.loads(r.stdout.strip().splitlines()[-1]) if r.stdout.strip() else {}
    except (ValueError, IndexError):
        return {}


# --------------------------------------------------------------------------------------------- grabación

CURSOR_JS = r"""
(() => { const instalar = () => {
  if (window.__cursorTutorial) return;
  window.__cursorTutorial = true;
  const css = document.createElement('style');
  css.textContent = `
    #tut-cursor{position:fixed;left:0;top:0;width:22px;height:22px;z-index:2147483647;pointer-events:none;
      transform:translate(-3px,-2px);transition:none}
    #tut-cursor svg{width:22px;height:22px;filter:drop-shadow(0 1px 2px rgba(0,0,0,.45))}
    .tut-onda{position:fixed;width:34px;height:34px;margin:-17px 0 0 -17px;border-radius:50%;z-index:2147483646;
      pointer-events:none;border:3px solid #9C8412;animation:tutOnda .55s ease-out forwards}
    @keyframes tutOnda{from{transform:scale(.3);opacity:1}to{transform:scale(1.6);opacity:0}}
    .tut-resalte{outline:4px solid #E0A800!important;outline-offset:4px!important;border-radius:6px;
      box-shadow:0 0 0 9999px rgba(0,0,0,.18)!important;position:relative;z-index:5}
    .seguridad-resumen{display:none!important}
    #tut-actor{position:fixed;left:390px;top:8px;z-index:2147483645;pointer-events:none;background:#1f2937;color:#fff;
      border-left:6px solid #9C8412;border-radius:8px;padding:6px 14px;font:600 17px/1.2 'DM Sans',system-ui,sans-serif;
      box-shadow:0 6px 18px rgba(0,0,0,.28)}
    #tut-actor small{display:block;font-weight:500;font-size:13px;color:#E5D9A0}
    @media(max-width:640px){#tut-actor{left:auto;right:6px;top:56px;padding:5px 11px;font-size:15px}
      #tut-actor small{font-size:12px}
      #tut-cursor{width:30px;height:30px;transform:translate(-15px,-15px);border-radius:50%;
        background:rgba(156,132,18,.35);border:2px solid rgba(255,255,255,.95);box-shadow:0 1px 4px rgba(0,0,0,.4)}
      #tut-cursor svg{display:none}}
    *{caret-color:transparent}`;
  document.documentElement.appendChild(css);
  const c = document.createElement('div');
  c.id = 'tut-cursor';
  c.innerHTML = '<svg viewBox="0 0 24 24"><path d="M3 2l7 19 2.6-7.4L20 11z" fill="#fff" stroke="#111" stroke-width="1.6" stroke-linejoin="round"/></svg>';
  const pos = JSON.parse(sessionStorage.getItem('tutCursor') || '[640,360]');
  c.style.left = pos[0] + 'px'; c.style.top = pos[1] + 'px';
  document.documentElement.appendChild(c);
  document.addEventListener('mousemove', e => { c.style.left = e.clientX + 'px'; c.style.top = e.clientY + 'px';
    sessionStorage.setItem('tutCursor', JSON.stringify([e.clientX, e.clientY])); }, true);
  document.addEventListener('mousedown', e => { const o = document.createElement('div'); o.className = 'tut-onda';
    o.style.left = e.clientX + 'px'; o.style.top = e.clientY + 'px'; document.documentElement.appendChild(o);
    setTimeout(() => o.remove(), 600); }, true);
    window.__tutActor = () => {           // rótulo de quien actúa (acción «actor»), se conserva al navegar
      document.getElementById('tut-actor')?.remove();
      const a = JSON.parse(sessionStorage.getItem('tutActor') || 'null');
      if (!a || window.top !== window) return;   // no sobre una lámina (va en un marco)
      const r = document.createElement('div'); r.id = 'tut-actor';
      r.textContent = a[0]; const s = document.createElement('small'); s.textContent = a[1]; r.appendChild(s);
      document.documentElement.appendChild(r);
    };
    window.__tutActor();
    // La copia local no envía correos: su aviso de «no pudimos confirmar el envío» no es parte del procedimiento real.
    document.querySelectorAll('.flash').forEach(f => { if (/no pudimos confirmar el envío/i.test(f.textContent)) f.remove(); });
  };
  if (document.body) instalar(); else document.addEventListener('DOMContentLoaded', instalar, {once: true});
})();
"""


class Grabador:
    """Navegador con grabación por CDP (Page.startScreencast): cuadros JPEG de alta calidad con su marca de tiempo."""

    def __init__(self, pw, carpeta):
        self.carpeta = carpeta
        shutil.rmtree(carpeta, ignore_errors=True)
        os.makedirs(carpeta)
        self.nav = None
        for canal in [os.environ.get('TUTORIALES_CANAL'), None, 'chrome', 'msedge']:   # Playwright, Chrome o Edge instalados
            try:
                self.nav = pw.chromium.launch(channel=canal) if canal else pw.chromium.launch()
                break
            except Exception:
                continue
        if self.nav is None:
            raise RuntimeError('No hay navegador para Playwright: instala Chrome o Edge, o ejecuta «playwright install chromium».')
        movil = {'is_mobile': True, 'has_touch': True, 'user_agent': UA_MOVIL} if MOVIL else {}
        self.ctx = self.nav.new_context(viewport={'width': ANCHO, 'height': ALTO}, device_scale_factor=ESCALA, locale='es-MX',
                                        timezone_id='America/Mexico_City', accept_downloads=True, **movil)
        self.ctx.add_init_script(CURSOR_JS)
        # La franja «Instala Traza FI» del inicio (celular) taparía la pantalla del video: se da por cerrada.
        self.ctx.add_init_script("try { localStorage.setItem('trazaAvisoInstalar', '1'); } catch (e) {}")
        self.ctx.route('**/__laminas/**', self._servir_lamina)
        self.pg = self.ctx.new_page()
        self.pg.set_default_timeout(20000)
        self.pg.on('dialog', lambda d: d.accept())
        self.cuadros = []          # (tiempo, archivo)
        self.lamina_hasta = 0.0    # segundo hasta el que debe seguir a la vista la lámina que está puesta
        self.lamina_visible = None # {'nombre','desde','minimo'} de la lámina puesta
        self.laminas = []          # cuánto se vio cada lámina, para el reporte de sincronía
        self.congelado = False     # la imagen grabada se queda en la lámina mientras la página cambia por detrás
        self.actor_pendiente = None
        self.actores = []          # (tiempo, nombre): quién actúa desde ese momento (panel de participantes)
        self.panel = False         # con dos o más participantes, el rótulo va en el panel y no sobre la página
        self.grabando = False
        self.cdp = None
        self.x, self.y = ANCHO / 2, ALTO / 2
        self.efecto = None        # segundo en que la última acción se vio en pantalla (clic, resalte, casilla, lista)
        self.t0 = time.monotonic()  # lo que corre antes de grabar (`antes`) también mide; iniciar() lo vuelve a poner en cero
        self.real = 0.0           # ese mismo segundo, sin descontar lo acelerado
        self.no_antes = None      # segundo en que la voz nombra la acción: su efecto nunca se ve antes (visto)
        self.voz_de = lambda t: None    # segundo en que la voz dice un texto antes de nombrar la acción en curso, o None
        self.previos = []         # pasos intermedios de la acción en curso (grupos del menú), para el reporte
        self.sonidos = []         # (segundo sin descontar lo acelerado, efecto de sonido)
        self.recortes = []        # (desde, hasta, factor): tramos de pantalla que se reproducen más rápido

    # -- grabación
    def _cuadro(self, ev):
        try:
            self.cdp.send('Page.screencastFrameAck', {'sessionId': ev['sessionId']})
        except Exception:
            pass
        if not self.grabando or self.congelado:
            return
        n = len(self.cuadros)
        ruta = os.path.join(self.carpeta, '%06d.jpg' % n)
        with open(ruta, 'wb') as f:
            f.write(base64.b64decode(ev['data']))
        self.cuadros.append((time.monotonic(), ruta))

    def iniciar(self):
        self.cdp = self.ctx.new_cdp_session(self.pg)
        self.cdp.on('Page.screencastFrame', self._cuadro)
        self.grabando = True
        self.cdp.send('Page.startScreencast', {'format': 'jpeg', 'quality': 92, 'maxWidth': _captura()[0],
                                               'maxHeight': _captura()[1], 'everyNthFrame': 1})
        self.t0 = time.monotonic()
        self.refrescar()

    def detener(self):
        self.refrescar()
        self.pausa(0.3)
        self.grabando = False
        try:
            self.cdp.send('Page.stopScreencast')
        except Exception:
            pass
        return self.ahora()

    @staticmethod
    def _recorrer(t, desde, hasta, factor):
        if t <= desde:
            return t
        return desde + (t - desde) * factor if t <= hasta else t - (hasta - desde) * (1 - factor)

    def en_video(self, t):
        """Segundo del video que corresponde a un segundo real de la grabación (descuenta lo acelerado)."""
        for corte in self.recortes:
            t = self._recorrer(t, *corte)
        return t

    def ahora(self):
        return self.en_video(time.monotonic() - self.t0)

    def visto(self, sonido=None):
        """Va justo antes del efecto visible de una acción (el clic, el resalte, el trazo). El cursor ya llegó; si la voz todavía no
        la nombra, espera. Así la pantalla nunca se adelanta, aunque el tiempo previsto para llegar (ADELANTO) sobre."""
        if self.no_antes is not None:
            falta = self.no_antes - self.ahora()
            if falta > 0:
                self.pausa(falta)
        self.efecto, self.real = self.ahora(), time.monotonic() - self.t0 if self.grabando else 0.0
        if sonido:
            self.sonar(sonido)

    def sonar(self, tipo, cuando=None):
        """Anota un efecto de sonido (efectos.py) en este instante de la grabación."""
        if self.grabando:
            self.sonidos.append((time.monotonic() - self.t0 if cuando is None else cuando - self.t0, tipo))

    def acelerar(self, desde, hasta, objetivo):
        """Reproduce más rápido la pantalla entre dos segundos para que la acción ocurra cuando la voz la nombra. Nunca toca
        una lámina (tiene su mínimo de lectura) ni pasa de ACELERA_MAXIMO veces."""
        if self.lamina_visible:
            return
        if self.laminas:
            desde = max(desde, self.laminas[-1]['desde'] + self.laminas[-1]['visible'] + 0.1)
        if hasta - desde < 0.2:
            return
        corte = (desde, hasta, min(1.0, max(1.0 / ACELERA_MAXIMO, (objetivo - desde) / (hasta - desde))))
        self.recortes.append(corte)
        self.actores = [(self._recorrer(t, *corte), quien) for t, quien in self.actores]
        self.efecto = self._recorrer(self.efecto, *corte)

    def cuadros_en_video(self):
        """Los cuadros con su segundo en el video; donde se aceleró, no más de los que el video puede mostrar."""
        salida = []
        for t, ruta in self.cuadros:
            t = self.en_video(t - self.t0)
            if self.recortes and salida and t < salida[-1][0] + 0.02:
                salida[-1] = (salida[-1][0], ruta)
            else:
                salida.append((t, ruta))
        return salida

    def pausa(self, s):
        """Espera dejando que lleguen cuadros (el screencast solo manda cuadros cuando algo cambia)."""
        fin = time.monotonic() + s
        while time.monotonic() < fin:
            self.pg.wait_for_timeout(min(120, max(1, int((fin - time.monotonic()) * 1000))))

    def refrescar(self):
        """Fuerza un cuadro nuevo aunque la página no cambie (mueve el cursor un píxel)."""
        self.pg.mouse.move(self.x + 0.5, self.y)
        self.pg.mouse.move(self.x, self.y)

    # -- acciones visibles
    def _centro(self, sel):
        loc = self.pg.locator(sel).first
        loc.wait_for(state='visible')
        loc.scroll_into_view_if_needed()
        self.pausa(0.15)
        b = loc.bounding_box()
        # Un enlace partido en dos renglones deja un hueco al centro: se usa su primer renglón.
        r = loc.evaluate("e => { const c = e.getClientRects(); return c.length > 1 && getComputedStyle(e).display === 'inline'"
                         " ? {x: c[0].x, y: c[0].y, width: c[0].width, height: c[0].height} : null; }")
        b = r or b
        return loc, b['x'] + b['width'] / 2, b['y'] + min(b['height'] / 2, 22)

    def arrastrar(self, desde, hasta, punto=None):
        """Presiona sobre un elemento y arrastra hasta otro (p. ej. marcar horas en Auditorios y salas). `punto` [fx, fy], de 0 a 1,
        es el lugar del destino donde se suelta; sin él, al centro."""
        _, x0, y0 = self._centro(desde)
        self.mover(x0, y0)
        self.visto('clic')
        self.pg.mouse.down()
        self.pausa(0.25)
        b = self.pg.locator(hasta).first.bounding_box()
        fx, fy = punto or (0.5, 0.5)
        self.mover(b['x'] + b['width'] * float(fx), b['y'] + b['height'] * float(fy), dur=0.9)
        self.pg.mouse.up()
        self.pausa(0.3)

    def mover(self, x, y, dur=0.55):
        pasos = max(8, int(dur * FPS))
        x0, y0 = self.x, self.y
        for i in range(1, pasos + 1):
            t = i / pasos
            t = t * t * (3 - 2 * t)                         # aceleración suave
            self.pg.mouse.move(x0 + (x - x0) * t, y0 + (y - y0) * t)
            self.pg.wait_for_timeout(int(dur * 1000 / pasos))
        self.x, self.y = x, y

    def clic(self, sel, rapido=False, despues=None):
        loc, x, y = self._centro(sel)
        self.mover(x, y, 0.25 if rapido else 0.55)
        self.pausa(0.08 if rapido else 0.15)
        self.visto('clic')
        self.pg.mouse.down()
        self.pg.mouse.up()
        self.pausa(despues if despues is not None else 0.2 if rapido else 0.35)

    def escribir(self, sel, texto, rapido=False):
        loc = self.pg.locator(sel).first
        loc.wait_for(state='visible')
        if loc.get_attribute('type') in ('date', 'time', 'datetime-local'):
            # Un campo de fecha angosto recibe el clic al centro en el segmento del mes o del año y lo tecleado queda
            # corrido; se hace clic al inicio del campo para empezar en el primer segmento.
            loc.scroll_into_view_if_needed()
            b = loc.bounding_box()
            self.mover(b['x'] + 14, b['y'] + b['height'] / 2)
            self.pausa(0.15)
            self.visto('clic')
            self.pg.mouse.down()
            self.pg.mouse.up()
            self.pausa(0.35)
        else:
            self.clic(sel)
        self.pg.locator(sel).first.fill('')
        t0 = time.monotonic()
        self.pg.locator(sel).first.press_sequentially(texto, delay=25 if rapido else 55)
        dura = time.monotonic() - t0
        teclas = min(len(texto), int(dura / 0.075) + 1)      # a ritmo de persona aunque se teclee más rápido
        for i in range(teclas):
            self.sonar('tecla', t0 + dura * i / teclas)
        self.pausa(0.25)

    def elegir(self, sel, valor):
        loc, x, y = self._centro(sel)
        self.mover(x, y)
        self.pausa(0.2)
        self.visto('clic')
        # Por su texto o por su valor, sin esperar a que falle uno: esa espera retrasaba lo que sigue.
        if loc.evaluate("(s, v) => [...s.options].some(o => o.label.trim() === v)", valor):
            loc.select_option(label=valor)
        else:
            loc.select_option(valor)
        self.pausa(0.4)

    def marcar(self, sel):
        loc, x, y = self._centro(sel)
        self.mover(x, y)
        self.visto('clic')
        loc.check()
        self.pausa(0.35)

    def resaltar(self, sel):
        loc, x, y = self._centro(sel)
        self.visto()
        loc.evaluate("e => (e.closest('.ux-combo') || e).classList.add('tut-resalte')")
        self.mover(x, y, 0.4)

    def quitar_resaltes(self):
        self.pg.evaluate("() => document.querySelectorAll('.tut-resalte').forEach(e => e.classList.remove('tut-resalte'))")

    def ir(self, ruta):
        self.pg.goto(BASE + ruta.lstrip('/'))
        self.pg.wait_for_load_state('networkidle')
        self.visto()
        self.pausa(0.3)

    def lamina(self, archivo, paso):
        """Lámina animada de tools/tutoriales/laminas/<archivo>.html en el paso «A-3» (lámina A, paso 3)."""
        nombre = archivo + ' ' + paso.split('-')[0]
        antes = self.lamina_visible
        # Un paso más de la misma lámina no quita lo anterior (salvo lo marcado con data-h); otra lámina sí lo tapa.
        if antes and (antes['nombre'] != nombre or self.pg.evaluate(
                """p => !!document.getElementById('tut-lamina')?.contentDocument.querySelector('.lamina.ver [data-h].on:not(.fin)') &&
                [...document.getElementById('tut-lamina').contentDocument.querySelectorAll('.lamina.ver [data-h].on:not(.fin)')].some(e => p > +e.dataset.h)""",
                int(paso.split('-')[1]))):
            self.soltar_lamina()
        # Va encima de la página, en un marco del mismo origen que el sitio: al quitarla, lo capturado sigue ahí.
        poner = """([src, paso]) => new Promise(listo => {
            let f = document.getElementById('tut-lamina');
            if (f && f.dataset.src === src) { f.contentWindow.location.hash = paso; listo(); return; }
            f && f.remove();
            f = document.createElement('iframe'); f.id = 'tut-lamina'; f.dataset.src = src;
            f.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;border:0;z-index:2147483647;background:#fff;opacity:0';   // en blanco hasta que carga: se muestra ya lista
            f.onload = () => { f.style.opacity = 1; listo(); }; f.src = src + '#' + paso;
            document.documentElement.appendChild(f);
        })"""
        datos = ['/__laminas/tools/tutoriales/laminas/%s.html' % archivo, paso]
        for intento in range(3):
            try:
                self.pg.evaluate(poner, datos)
                break
            except Exception:      # un clic anterior está cambiando de página: la lámina va sobre la nueva
                if intento == 2:
                    raise
                self.pg.wait_for_load_state('domcontentloaded')
                self.pg.wait_for_timeout(150)
        self.no_antes = None
        self.visto('aparece' if antes and antes['nombre'] == nombre else 'pagina')     # ya se ve: entra en el reporte de sincronía
        if self.lamina_visible is None:
            self.lamina_visible = {'nombre': nombre, 'desde': self.efecto, 'minimo': 0.0}
            self.lamina_hasta = 0.0
        minimo, entra = self._minimo_lamina(int(paso.split('-')[1]))
        self.lamina_visible['completa'] = self.efecto + entra + 0.2
        self.lamina_hasta = max(self.lamina_hasta, self.efecto + minimo)
        self.lamina_visible['minimo'] = round(self.lamina_hasta - self.lamina_visible['desde'], 2)
        self.pausa(0.9)

    def _minimo_lamina(self, paso):
        """Segundos que debe verse lo que entra en este paso: 3 como mínimo, lo que tarde en leerse su texto o 2 más después de
        que termine de entrar su última pieza (decisión del Subdirector Académico, 2026-12-23)."""
        palabras, entra = self.pg.evaluate("""paso => {
            const d = document.getElementById('tut-lamina')?.contentDocument, s = d?.querySelector('.lamina.ver');
            if (!s) return [0, 0];
            const quien = e => { const p = e.closest('[data-p]'); return p ? +p.dataset.p : 1; };
            const w = d.createTreeWalker(s, NodeFilter.SHOW_TEXT); let n = 0;
            while (w.nextNode()) {
                const e = w.currentNode.parentElement;
                if (e.closest('.pie,.identidad,svg,style') || quien(e) !== paso) continue;
                n += (w.currentNode.data.match(/[\\p{L}\\p{N}]+/gu) || []).length;
            }
            const fin = d.getAnimations().filter(a => s.contains(a.effect?.target)).map(a => a.effect.getComputedTiming().endTime).filter(Number.isFinite);
            return [n, Math.max(0, ...fin) / 1000];
        }""", paso)
        return max(LAMINA_MINIMO, 1.0 + palabras / LAMINA_LECTURA, entra + 2.0), entra

    def esperar_lamina(self):
        """Deja la lámina a la vista hasta cumplir su mínimo."""
        if self.lamina_visible and self.grabando:
            falta = self.lamina_hasta - self.ahora()
            if falta > 0:
                self.pausa(falta)

    def congelar_lamina(self):
        """Antes de un cambio de cuenta o de página: la grabación se queda con la lámina y lo de atrás no se ve."""
        if self.lamina_visible and self.grabando:
            falta = self.lamina_visible['completa'] - self.ahora()      # que termine de entrar antes de quedarse quieta
            if not self.congelado and falta > 0:
                self.pausa(falta)
            self.congelado = True

    def soltar_lamina(self):
        """Cumple el mínimo de la lámina, lo anota y vuelve a grabar la página."""
        if not self.lamina_visible:
            return
        self.esperar_lamina()
        v = self.lamina_visible
        self.laminas.append({'lamina': v['nombre'], 'desde': round(v['desde'], 2), 'visible': round(self.ahora() - v['desde'], 2), 'minimo': v['minimo']})
        self.lamina_visible = None
        if self.congelado:
            self.congelado = False
            if self.actor_pendiente is not None:
                self.actores.append((self.ahora(), self.actor_pendiente))
                self.actor_pendiente = None
            self.refrescar()

    def quitar_lamina(self):
        """Vuelve al sitio tras una lámina (acción `sitio`, o sola antes de la siguiente acción en la página)."""
        self.esperar_lamina()
        for intento in range(3):
            try:
                self.pg.evaluate("() => document.getElementById('tut-lamina')?.remove()")
                break
            except Exception:      # un clic anterior está cambiando de página: la lámina se va con ella
                if intento == 2:
                    raise
                self.pg.wait_for_load_state('domcontentloaded')
        self.soltar_lamina()
        if self.no_antes is None or self.no_antes <= self.ahora():     # si va antes de otra acción, lo que cuenta es el efecto de esa
            self.visto()

    def _servir_lamina(self, ruta):
        """Las láminas y sus imágenes se leen de esta copia y no del servidor (/__laminas/… no existe en el sitio)."""
        rel = ruta.request.url.split('/__laminas/', 1)[1].split('?')[0].split('#')[0]
        archivo = pathlib.Path(RAIZ, rel).resolve()
        if pathlib.Path(RAIZ).resolve() not in archivo.parents or not archivo.is_file():
            ruta.fulfill(status=404, body='')
        else:
            ruta.fulfill(path=str(archivo))

    def desplazar(self, sel):
        self.visto()
        self.pg.locator(sel).first.evaluate("e => e.scrollIntoView({behavior: 'smooth', block: 'center'})")
        self.pausa(0.8)

    def cerrar(self):
        self.nav.close()


# ----------------------------------------------------------------------------------------------- montaje

def _fuente(peso, tam):
    from PIL import ImageFont
    return ImageFont.truetype(FUENTE.format(peso), tam)


def _ajustar(draw, texto, fuente, ancho):
    lineas, actual = [], ''
    for palabra in texto.split():
        prueba = (actual + ' ' + palabra).strip()
        if draw.textlength(prueba, font=fuente) > ancho and actual:
            lineas.append(actual)
            actual = palabra
        else:
            actual = prueba
    return lineas + ([actual] if actual else [])


def tarjeta(ruta, titulo, subtitulo, serie, cierre=False):
    """Portada o cierre con la identidad gráfica (verde institucional, oro y DM Sans)."""
    from PIL import Image, ImageDraw
    W, H = _tam()
    im = Image.new('RGB', (W, H), VERDE)
    d = ImageDraw.Draw(im)
    d.rectangle([0, H - 18, W, H], fill=ORO)
    logo = os.path.join(RAIZ, 'public', 'assets', 'img', 'icono-512.png')
    vertical = H > W
    x0, yl = (100, 260) if vertical else (140, 140)
    if os.path.exists(logo):
        lg = Image.open(logo).convert('RGBA').resize((150, 150))
        im.paste(lg, (x0, yl), lg)
    d.text((x0 + 180, yl + 25), 'Traza FI', font=_fuente('Bold', 64), fill='white')
    d.text((x0, yl + 190) if vertical else (320, 245), 'Facultad de Ingeniería · UAEMéx', font=_fuente('Regular', 34), fill=(220, 232, 222))
    x0, y = (100, 820) if vertical else (140, 470)
    der = ZONA_SEGURA['derecha'] + 20 if vertical else x0
    rotulo = _ajustar(d, serie.upper(), _fuente('Bold', 30), W - x0 - der)      # si no cabe, crece hacia arriba
    for n, linea in enumerate(rotulo):
        d.text((x0, y - 70 - 40 * (len(rotulo) - 1 - n)), linea, font=_fuente('Bold', 30), fill=(232, 208, 110))
    for linea in _ajustar(d, titulo, _fuente('Bold', 76), W - x0 - der):
        d.text((x0, y), linea, font=_fuente('Bold', 76), fill='white')
        y += 92
    if subtitulo:
        for linea in _ajustar(d, subtitulo, _fuente('Regular', 38), W - x0 - der):
            d.text((x0, y + 24), linea, font=_fuente('Regular', 38), fill=(220, 232, 222))
            y += 50
    if cierre:
        d.text((x0, H - 120), 'Facultad de Ingeniería · UAEMéx', font=_fuente('Regular', 32), fill=(220, 232, 222))
    im.save(ruta, 'JPEG', quality=95)


def _srt_tiempo(s):
    ms = int(round(s * 1000))
    return '%02d:%02d:%02d,%03d' % (ms // 3600000, ms // 60000 % 60, ms // 1000 % 60, ms % 1000)


def _subtitulos(texto, maximo=84):
    """Parte una frase larga en trozos de hasta `maximo` caracteres (dos renglones de subtítulo): primero en los signos
    de puntuación y, si un tramo sigue siendo largo, entre palabras."""
    trozos = []
    for trozo in re.split(r'(?<=[,.;:])\s+', texto):
        while len(trozo) > maximo:
            corte = trozo.rfind(' ', 0, maximo)
            corte = corte if corte > 0 else maximo
            trozos.append(trozo[:corte])
            trozo = trozo[corte:].strip()
        trozos.append(trozo)
    partes, actual = [], ''
    for trozo in trozos:
        if len(actual) + len(trozo) + 1 <= maximo:
            actual = (actual + ' ' + trozo).strip()
        else:
            if actual:
                partes.append(actual)
            actual = trozo
    return partes + ([actual] if actual else [])


# Terminaciones de infinitivo, con o sin pronombre: registrar, revisarla, inscribirte, consultarlos…
_INFINITIVO = re.compile(r'^[a-záéíóúñ]+(ar|er|ir|ír)(te|se|me|lo|la|los|las|le|les|nos)?$')


def pregunta_inicial(guion):
    """El video empieza con la pregunta que resuelve: «¿Cómo registrar una reunión?», sin «En este video…».
    Se toma `pregunta` del guion; si no la trae y el título empieza con un verbo en infinitivo, se arma con él."""
    if guion.get('pregunta'):
        return guion['pregunta'].strip()
    titulo = guion['titulo'].strip()
    if _INFINITIVO.match(titulo.split()[0].lower()):
        return '¿Cómo ' + titulo[0].lower() + titulo[1:].rstrip('.') + '?'
    raise ValueError('El guion %s necesita «pregunta:» (su título no empieza con un verbo): p. ej. «¿Cómo consultar tu agenda?»' % guion.get('id', titulo))


def limpiar_voz(datos, tasa, umbral_db=-45.0, pausa_min=0.12, rampa=0.015):
    """Quita el ruido que la voz clonada deja en las pausas (soplidos, zumbidos, respiraciones) y en los bordes.

    Cada pausa de al menos `pausa_min` s por debajo de `umbral_db` (respecto a escala completa) se vuelve silencio digital,
    con rampas cortas para no dar chasquidos; también el principio y el final de la frase. La voz no se toca. Se aplica al
    montar, así la voz en caché no se vuelve a sintetizar.
    """
    import numpy as np
    x = np.frombuffer(datos, dtype='<i2').astype(np.float32)
    paso = max(1, int(tasa * 0.01))
    n = len(x) // paso
    if n < 3:
        return datos
    nivel = 10 * np.log10(((x[: n * paso].reshape(n, paso) / 32768.0) ** 2).mean(1) + 1e-12)
    voz = nivel > umbral_db
    ganancia = np.ones(n, dtype=np.float32)
    i = 0
    while i < n:
        if voz[i]:
            i += 1
            continue
        j = i
        while j < n and not voz[j]:
            j += 1
        if (j - i) * 0.01 >= pausa_min or i == 0 or j == n:   # huecos cortos dentro de una palabra se respetan
            ganancia[i:j] = 0.0
        i = j
    g = np.repeat(ganancia, paso)
    g = np.concatenate([g, np.full(len(x) - len(g), ganancia[-1], dtype=np.float32)])
    r = max(1, int(tasa * rampa))
    g = np.convolve(g, np.ones(r, dtype=np.float32) / r, mode='same')     # rampas suaves en cada corte
    return np.clip(x * g, -32768, 32767).astype('<i2').tobytes()


def _voz_util(ruta, umbral_db=-45.0):
    """(segundos de silencio al inicio, segundos entre la primera y la última voz) de una toma."""
    import numpy as np
    with wave.open(ruta) as w:
        tasa = w.getframerate()
        x = np.frombuffer(w.readframes(w.getnframes()), dtype='<i2').astype(np.float32) / 32768.0
    paso = max(1, int(tasa * 0.01))
    n = len(x) // paso
    voz = np.nonzero(10 * np.log10((x[: n * paso].reshape(n, paso) ** 2).mean(1) + 1e-12) > umbral_db)[0] if n else []
    if not len(voz):
        return 0.0, len(x) / tasa
    antes = max(0.0, voz[0] * 0.01 - 0.1)
    return antes, min(len(x) / tasa, voz[-1] * 0.01 + 0.3) - antes


def _tramos_subtitulo(frases, maximo):
    """(inicio, fin, texto) de cada subtítulo: la frase se reparte en trozos según su número de letras, entre la primera y
    la última voz de la toma (el silencio que se agrega antes de un párrafo no adelanta sus subtítulos)."""
    tramos = []
    for inicio, ruta, texto in frases:
        antes, dur = _voz_util(ruta)
        inicio += antes
        partes = _subtitulos(texto, maximo)
        letras = sum(len(p) for p in partes) or 1
        t = inicio
        for p in partes:
            d = dur * len(p) / letras
            tramos.append((t, t + d, p))
            t += d
    return tramos


def _ass_tiempo(s):
    cs = int(round(s * 100))
    return '%d:%02d:%02d.%02d' % (cs // 360000, cs // 6000 % 60, cs // 100 % 60, cs % 100)


def subtitulos_en_imagen(ruta, frases):
    """Subtítulos para quemar en el video (formato ASS): DM Sans, letra grande, fondo semitransparente y dos renglones como
    máximo, legibles en un celular. El .srt aparte sigue sirviendo para YouTube."""
    W, H = _tam()
    vertical = H > W
    if vertical:   # debajo de la captura, dentro de la zona segura de Reels
        z = ZONA_SEGURA
        tam, izq, der, abajo, maximo = 44, z['izquierda'], z['derecha'], z['abajo'], 64
    else:
        tam, izq, der, abajo, maximo = 46, 170, 170, 48, 84
    with open(ruta, 'w', encoding='utf-8') as f:
        f.write('[Script Info]\nScriptType: v4.00+\nPlayResX: %d\nPlayResY: %d\nWrapStyle: 0\nScaledBorderAndShadow: yes\n\n' % (W, H))
        f.write('[V4+ Styles]\nFormat: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, '
                'Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, '
                'MarginR, MarginV, Encoding\n')
        # BorderStyle 3: caja detrás del texto con OutlineColour (&H50 = ~70 % opaca); Outline es el relleno de la caja.
        f.write('Style: Default,DM Sans,%d,&H00FFFFFF,&H00FFFFFF,&H50101810,&H50101810,-1,0,0,0,100,100,0,0,3,14,0,2,%d,%d,%d,1\n\n'
                % (tam, izq, der, abajo))
        f.write('[Events]\nFormat: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text\n')
        for t0, t1, texto in _tramos_subtitulo(frases, maximo):
            f.write('Dialogue: 0,%s,%s,Default,,0,0,0,,%s\n' % (_ass_tiempo(t0), _ass_tiempo(t1), texto.replace('\n', ' ')))


# ------------------------------------------------------------------------------------------------- panel de participantes

COLORES_AVATAR = ['#2563EB', '#DB2777', '#059669', '#D97706', '#7C3AED', '#0891B2']
PANEL = 250        # franja (px del video) reservada a los avatares: columna derecha (horizontal) o renglón superior (vertical)


FEMENINOS = {'mary', 'rocío', 'rocio', 'regina', 'laura', 'claudia', 'ana', 'sofía', 'lucía', 'elena', 'tania'}
PIELES = ['#F2C9A0', '#D9A273', '#B97E52', '#E8B98E', '#8D5A3B', '#F5D3B3']
PELOS = ['#3B2416', '#121212', '#7A4A21', '#C98B2E', '#5B3A29', '#2E2E3A']


def es_femenino(guion, nombre):
    """Por el «preparar» del guion (… nombre, femenino …) o, si no aparece, por el nombre de pila."""
    hallado = []
    def recorrer(x):
        if isinstance(x, list):
            if nombre in [str(v) for v in x] and any(str(v) in ('femenino', 'masculino') for v in x):
                hallado.append('femenino' in [str(v) for v in x])
            for v in x:
                recorrer(v)
        elif isinstance(x, dict):
            for v in x.values():
                recorrer(v)
    recorrer(guion)
    return hallado[0] if hallado else nombre.split()[0].lower() in FEMENINOS


def icono_personaje(lado, i, femenino, activo):
    """Retrato plano estilo ícono de videojuego (sin imágenes externas): marco redondeado, fondo de color, busto con
    rostro, peinado y ropa distintos por participante. Inactivo: en gris y apagado."""
    from PIL import Image, ImageDraw, ImageOps
    k = 4
    L = lado * k
    im = Image.new('RGBA', (L, L), (0, 0, 0, 0))
    d = ImageDraw.Draw(im)
    fondo = COLORES_AVATAR[i % len(COLORES_AVATAR)]
    piel, pelo = PIELES[i % len(PIELES)], PELOS[(i * 2 + 1) % len(PELOS)]
    ropa = ['#1F2937', '#F9FAFB', '#2C5234', '#7C2D12', '#1E3A8A', '#9C8412'][i % 6]
    radio = L * 0.22
    d.rounded_rectangle([0, 0, L - 1, L - 1], radius=radio, fill=fondo)
    d.rounded_rectangle([0, L * 0.62, L - 1, L - 1], radius=radio, fill=tuple(int(int(fondo[k:k + 2], 16) * 0.78) for k in (1, 3, 5)))
    cx = L / 2
    # pelo largo por detrás
    if femenino:
        d.rounded_rectangle([cx - L * 0.25, L * 0.20, cx + L * 0.25, L * 0.74], radius=L * 0.12, fill=pelo)
    # hombros y cuello
    d.rounded_rectangle([cx - L * 0.36, L * 0.70, cx + L * 0.36, L * 1.10], radius=L * 0.16, fill=ropa)
    d.rectangle([cx - L * 0.07, L * 0.58, cx + L * 0.07, L * 0.74], fill=piel)
    d.polygon([(cx - L * 0.09, L * 0.70), (cx + L * 0.09, L * 0.70), (cx, L * 0.80)], fill=piel)
    # cabeza
    d.ellipse([cx - L * 0.19, L * 0.22, cx + L * 0.19, L * 0.66], fill=piel)
    d.ellipse([cx - L * 0.225, L * 0.40, cx - L * 0.16, L * 0.50], fill=piel)
    d.ellipse([cx + L * 0.16, L * 0.40, cx + L * 0.225, L * 0.50], fill=piel)
    # peinado (copete)
    d.chord([cx - L * 0.21, L * 0.16, cx + L * 0.21, L * 0.50], 180, 360, fill=pelo)
    if femenino:
        d.pieslice([cx - L * 0.24, L * 0.18, cx + L * 0.06, L * 0.48], 180, 300, fill=pelo)
    else:
        d.rectangle([cx - L * 0.21, L * 0.30, cx - L * 0.17, L * 0.42], fill=pelo)
        d.rectangle([cx + L * 0.17, L * 0.30, cx + L * 0.21, L * 0.42], fill=pelo)
    # ojos, cejas, mejillas y sonrisa
    for s_ in (-1, 1):
        ox = cx + s_ * L * 0.075
        d.ellipse([ox - L * 0.024, L * 0.415, ox + L * 0.024, L * 0.465], fill='#1B1B1B')
        d.ellipse([ox - L * 0.008, L * 0.420, ox + L * 0.004, L * 0.434], fill='#FFFFFF')
        d.line([ox - L * 0.035, L * 0.385, ox + L * 0.03, L * 0.378 if s_ < 0 else L * 0.385], fill=pelo, width=max(2, int(L * 0.014)))
        d.ellipse([ox + s_ * L * 0.03 - L * 0.025, L * 0.49, ox + s_ * L * 0.03 + L * 0.025, L * 0.52], fill='#F08F8F')
    d.arc([cx - L * 0.06, L * 0.47, cx + L * 0.06, L * 0.56], 20, 160, fill='#7A2E2E', width=max(2, int(L * 0.018)))
    # recorte al marco redondeado
    mascara = Image.new('L', (L, L), 0)
    ImageDraw.Draw(mascara).rounded_rectangle([0, 0, L - 1, L - 1], radius=radio, fill=255)
    im.putalpha(mascara)
    if not activo:
        gris = ImageOps.grayscale(im.convert('RGB')).point(lambda v: int(v * 0.55 + 30)).convert('RGB')
        gris.putalpha(mascara)
        im = gris
    return im.resize((lado, lado), Image.LANCZOS)


def participantes(guion):
    """[(nombre, papel, femenino)] en orden de aparición, de todas las acciones «actor» del guion (y de sus tramos)."""
    vistos = {}
    def recorrer(x):
        if isinstance(x, dict):
            if 'actor' in x and isinstance(x['actor'], list) and len(x['actor']) >= 2:
                vistos.setdefault(str(x['actor'][0]), str(x['actor'][1]))
            for v in x.values():
                recorrer(v)
        elif isinstance(x, list):
            for v in x:
                recorrer(v)
    recorrer(guion)
    return [(n, p, es_femenino(guion, n)) for n, p in vistos.items()]


def zona_pantalla():
    """(x, y, ancho, alto) de la captura reducida dentro del cuadro, dejando la franja de los avatares."""
    W, H = _tam()
    if H > W:
        z = ZONA_SEGURA
        ancho = W - z['izquierda'] - z['derecha']
        alto = round(ancho * ALTO / ANCHO / 2) * 2
        return z['izquierda'], z['arriba'] + FILA_AVATARES, ancho, alto
    ancho = W - PANEL
    alto = round(H * ancho / W / 2) * 2
    return 0, (H - alto) // 2, ancho, alto


def dibujar_panel(ruta, gente, activo):
    """Fondo del cuadro con los avatares: quien actúa en color y resaltado; los demás en gris."""
    from PIL import Image, ImageDraw
    W, H = _tam()
    vertical = H > W
    img = Image.new('RGB', (W, H), '#000000')   # negro: el verde cansaba la vista
    d = ImageDraw.Draw(img)
    z = ZONA_SEGURA
    if vertical:
        # Franjas fuera de la zona segura: solo identidad (si la plataforma las tapa no se pierde nada).
        d.rectangle([0, H - 14, W, H], fill=ORO)
        d.text((z['izquierda'], z['arriba'] - 95), 'Traza FI · Facultad de Ingeniería', font=_fuente('Bold', 34), fill=(232, 208, 110))
    n = max(1, len(gente))
    for i, (nombre, papel, femenino) in enumerate(gente):
        es = nombre == activo
        if vertical:
            util = W - z['izquierda'] - z['derecha']
            celda = util / n
            cx, cy = z['izquierda'] + celda * i + celda / 2, z['arriba'] + 60
            ancho_txt = celda - 10
        else:
            celda = min(210, H / n)
            cx, cy = W - PANEL / 2, (H - celda * n) / 2 + celda * i + 62
            ancho_txt = PANEL - 16
        r = (56 if es else 46) if vertical else (58 if es else 46)
        color = COLORES_AVATAR[i % len(COLORES_AVATAR)] if es else ('#5B6B5E' if vertical else '#374151')
        if es:
            d.rounded_rectangle((cx - r - 7, cy - r - 7, cx + r + 7, cy + r + 7), radius=int(r * 0.55), fill='#E0A800')
        icono = icono_personaje(int(2 * r), i, femenino, es)
        img.paste(icono, (int(cx - r), int(cy - r)), icono)
        # Texto con buen contraste también en gris: en vertical, nombre de pila grande y el papel en hasta dos renglones.
        gris = ('#C9D3CB', '#B7C4BA') if vertical else ('#C3C8D0', '#A8AFBA')
        y = cy + r + (12 if es else 10) if not vertical else cy + 56 + 10
        renglones = [(nombre.split()[0] if vertical else nombre, 'Bold', 40 if vertical else 32, '#FFFFFF' if es else gris[0])]
        fu_p = _fuente('Regular', 28 if vertical else 25)
        for parte in (_ajustar(d, papel, fu_p, ancho_txt)[:2] if vertical else [papel]):
            renglones.append((parte, 'Regular', 28 if vertical else 25, '#F0DC8C' if es else gris[1]))
        for texto, peso, tam, col in renglones:
            fu = _fuente(peso, tam)
            while d.textlength(texto, font=fu) > ancho_txt and tam > 22:
                tam -= 1
                fu = _fuente(peso, tam)
            d.text((cx, y), texto, font=fu, fill=col, anchor='ma')
            y += tam + (4 if vertical else 6)
    img.save(ruta)


def lista_panel(nombre, gente, linea, duracion):
    """Archivo concat de ffmpeg con un fondo de avatares por cada cambio de quién actúa."""
    tramos, actual = [], ''
    for t, quien in sorted(linea):
        if tramos and abs(tramos[-1][0] - t) < 1e-3:
            tramos[-1] = (t, quien)
        elif quien != actual or not tramos:
            tramos.append((max(0.0, t), quien))
        actual = quien
    if not tramos or tramos[0][0] > 0:
        tramos.insert(0, (0.0, ''))
    lista = os.path.join(TRABAJO, os.path.basename(nombre) + '_panel.txt')
    hechos = {}
    with open(lista, 'w', encoding='utf-8') as f:
        for i, (t, quien) in enumerate(tramos):
            if quien not in hechos:
                hechos[quien] = os.path.join(TRABAJO, '%s_panel%d.png' % (os.path.basename(nombre), len(hechos)))
                dibujar_panel(hechos[quien], gente, quien)
            fin = tramos[i + 1][0] if i + 1 < len(tramos) else duracion
            f.write("file '%s'\nduration %.3f\n" % (hechos[quien].replace('\\', '/'), max(0.001, fin - t)))
        f.write("file '%s'\n" % hechos[tramos[-1][1]].replace('\\', '/'))
    return lista


EFECTOS = '--sin-efectos' not in sys.argv     # sonido de clics, tecleo y láminas (efectos.py)


def montar(nombre, cuadros, frases, duracion, portada, cierre, t_portada, t_cierre, panel=None, sonidos=()):
    """Une portada + pantalla + cierre (video) con la voz colocada en su tiempo y los subtítulos en la imagen; escribe
    el .srt."""
    lista = os.path.join(TRABAJO, os.path.basename(nombre) + '_cuadros.txt')
    with open(lista, 'w', encoding='utf-8') as f:
        for i, (t, ruta) in enumerate(cuadros):
            fin = cuadros[i + 1][0] if i + 1 < len(cuadros) else duracion
            f.write("file '%s'\nduration %.3f\n" % (ruta.replace('\\', '/'), max(0.001, fin - t)))
        f.write("file '%s'\n" % cuadros[-1][1].replace('\\', '/'))
    # Pista de voz: cada frase en su segundo exacto. Dos párrafos nunca se enciman.
    previo = None
    for inicio, ruta, _texto in sorted(frases):
        with wave.open(ruta) as w:
            largo = w.getnframes() / w.getframerate()
        if previo and inicio < previo[0] + previo[1] - 0.01:
            raise RuntimeError('Dos párrafos de la voz se enciman en %.2f s («%s…»)' % (inicio, _texto[:50]))
        previo = (inicio, largo)
    total = t_portada + duracion + t_cierre
    tasa = None
    muestras = bytearray()
    for inicio, ruta, _texto in frases:
        with wave.open(ruta) as w:
            tasa = tasa or w.getframerate()
            datos = limpiar_voz(w.readframes(w.getnframes()), w.getframerate())
        pos = int(inicio * tasa) * 2
        if len(muestras) < pos:
            muestras.extend(b'\0' * (pos - len(muestras)))
        muestras[pos:pos + len(datos)] = datos
    tasa = tasa or 22050
    fin = int(total * tasa) * 2
    muestras.extend(b'\0' * max(0, fin - len(muestras)))
    if sonidos:
        import efectos
        muestras = efectos.mezclar(muestras[:fin], tasa, sonidos)
    voz = os.path.join(TRABAJO, os.path.basename(nombre) + '_voz.wav')
    with wave.open(voz, 'wb') as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(tasa)
        w.writeframes(bytes(muestras[:fin]))
    salida = os.path.join(SALIDA, nombre + '.mp4')
    os.makedirs(os.path.dirname(salida), exist_ok=True)
    # Portada, pantalla y cierre como tres tramos que se normalizan por separado (sus JPEG no tienen el mismo formato).
    norma = 'scale=%d:%d:flags=lanczos,setsar=1,fps=%d,format=yuv420p' % (_tam() + (FPS,))
    # Los subtítulos se queman con rutas relativas a _trabajo/ (el filtro de ffmpeg no acepta bien «D:» en Windows).
    ass = os.path.basename(nombre) + '_sub.ass'
    subtitulos_en_imagen(os.path.join(TRABAJO, ass), frases)
    fuentes = os.path.relpath(os.path.dirname(FUENTE), TRABAJO).replace('\\', '/')
    filtro = ('[0:v]%s,trim=duration=%.3f[a];[1:v]%s,trim=duration=%.3f,setpts=PTS-STARTPTS[b];[2:v]%s,trim=duration=%.3f[c];'
              '[a][b][c]concat=n=3:v=1:a=0[v0];[v0]ass=%s:fontsdir=%s[v]') % (norma, t_portada, norma, duracion, norma, t_cierre,
                                                                         ass, fuentes)
    extra = []
    if panel:
        # Captura reducida sobre el fondo de avatares: el panel no tapa ningún menú de la pantalla.
        x, y, an, al = zona_pantalla()
        filtro = filtro.replace('[1:v]%s,trim=duration=%.3f,setpts=PTS-STARTPTS[b]' % (norma, duracion),
                                '[1:v]scale=%d:%d:flags=lanczos,setsar=1,fps=%d,format=yuv420p,trim=duration=%.3f,setpts=PTS-STARTPTS[b0];'
                                '[4:v]%s,trim=duration=%.3f,setpts=PTS-STARTPTS[p];[p][b0]overlay=%d:%d[b]'
                                % (an, al, FPS, duracion, norma, duracion, x, y))
        extra = ['-f', 'concat', '-safe', '0', '-i', lista_panel(nombre, panel[0], panel[1], duracion)]
    cmd = [FFMPEG, '-y', '-loglevel', 'error', '-loop', '1', '-t', '%.3f' % t_portada, '-i', portada,
           '-f', 'concat', '-safe', '0', '-i', lista, '-loop', '1', '-t', '%.3f' % t_cierre, '-i', cierre, '-i', voz, *extra,
           '-filter_complex', filtro, '-map', '[v]', '-map', '3:a',
           '-c:v', 'libx264', '-preset', 'medium', '-crf', '20', '-c:a', 'aac', '-b:a', '128k', '-ar', '48000',
           '-movflags', '+faststart', '-shortest', salida]
    subprocess.run(cmd, check=True, cwd=TRABAJO)
    # Subtítulos aparte (YouTube los acepta tal cual).
    with open(os.path.join(SALIDA, nombre + '.srt'), 'w', encoding='utf-8') as f:
        for n, (t0, t1, p) in enumerate(_tramos_subtitulo(frases, 84), 1):
            f.write('%d\n%s --> %s\n%s\n\n' % (n, _srt_tiempo(t0), _srt_tiempo(t1), p))
    return salida


# ------------------------------------------------------------------------------------------------- guion

# Todo importe de la página se ve como «$XX.00» (convención del Subdirector Académico, 2026-12-27). Solo en la grabación y las
# capturas: el sitio no cambia. Vale desde la siguiente página que se abra.
OCULTAR_IMPORTES_JS = r"""document.addEventListener('DOMContentLoaded', () => {
  const w = document.createTreeWalker(document.querySelector('main') || document.body, NodeFilter.SHOW_TEXT);
  while (w.nextNode()) w.currentNode.data = w.currentNode.data.replace(/\$\s?[\d,]+(\.\d+)?/g, '$$XX.00');
});"""

ACCIONES = {
    'ir': lambda g, v: g.ir(v),
    'lamina': lambda g, v: g.lamina(v[0], v[1]),
    'sitio': lambda g, v: g.quitar_lamina(),      # quita la lámina; su valor es la palabra de la voz con la que ocurre
    'clic': lambda g, v: g.clic(v),
    'escribir': lambda g, v: g.escribir(v[0], v[1]),
    'elegir': lambda g, v: g.elegir(v[0], v[1]),
    # La primera opción con valor (p. ej. la primera hora libre del auditorio, que depende de las reservas de la base).
    'elegir_primera': lambda g, v: g.elegir(v, g.pg.locator(v).first.evaluate("s => [...s.options].find(o => o.value).textContent")),
    'marcar': lambda g, v: g.marcar(v),
    'resaltar': lambda g, v: g.resaltar(v),
    'quitar_resaltes': lambda g, v: g.quitar_resaltes(),
    'desplazar': lambda g, v: g.desplazar(v),
    'esperar': lambda g, v: g.pausa(float(v)),
    'esperar_a': lambda g, v: (g.pg.locator(v).first.wait_for(state='visible'), g.pausa(0.3)),
    'cargar': lambda g, v: (g.pg.wait_for_load_state('networkidle'), g.pausa(0.3)),
    'menu': lambda g, v: menu(g, v if isinstance(v, list) else [v]),
    'subir': lambda g, v: subir(g, v),
    'texto': lambda g, v: g.clic('main :is(a,button,summary,label,[role=tab]):has-text("%s") >> visible=true' % v),
    'garabato': lambda g, v: garabato(g, v or '#pad-firma'),
    'actor': lambda g, v: actor(g, v),
    'camara': lambda g, v: camara(g, v),
    'arrastrar': lambda g, v: g.arrastrar(*v),
    'ocultar_importes': lambda g, v: g.ctx.add_init_script(OCULTAR_IMPORTES_JS),   # va en `antes`, después de `sesion`
}


def actor(g, v):
    """Rótulo fijo arriba, en la barra superior, con el nombre ficticio y el papel de quien actúa: [«Juan Ejemplo», «Coordinador»].
    Se conserva al cambiar de página; con un valor vacío se quita. En flujos de varias personas va justo después de `sesion`."""
    if g.congelado:      # se cambia de persona cuando la lámina termina de verse
        g.actor_pendiente = str(v[0]) if v else ''
    else:
        g.actores.append((g.ahora() if g.grabando else 0.0, str(v[0]) if v else ''))
    dato = json.dumps([str(v[0]), str(v[1])], ensure_ascii=False) if v and not g.panel else ''
    g.pg.evaluate('d => { d ? sessionStorage.setItem("tutActor", d) : sessionStorage.removeItem("tutActor"); window.__tutActor && window.__tutActor(); }', dato)
    g.pausa(0.2)


CAMARA_JS = r"""(codigos) => {
  // Imagen simulada: una mano acerca, uno tras otro, los QR impresos. La página los lee con su lector de siempre.
  const l = document.createElement('canvas'); l.width = 960; l.height = 720;
  const x = l.getContext('2d'), CADA = 3000, dibujos = codigos.map(c => {
    const q = qrcode(1, 'Q'); q.addData(c, 'Alphanumeric'); q.make(); return q;
  });
  let t0 = null;
  const pinta = () => {
    if (t0 === null) t0 = performance.now();
    const t = performance.now() - t0 - 500, n = Math.max(0, Math.floor(t / CADA)), f = Math.max(0, t - n * CADA) / CADA;
    x.fillStyle = '#7d8a80'; x.fillRect(0, 0, 960, 720);
    x.fillStyle = '#6b776e'; x.fillRect(0, 560, 960, 160);
    if (t > 0 && n < dibujos.length) {
      const suave = v => 1 - Math.pow(1 - Math.min(1, v), 3);
      const dx = f < .2 ? (1 - suave(f / .2)) * 900 : (f > .85 ? -suave((f - .85) / .15) * 900 : 0);
      const q = dibujos[n], m = q.getModuleCount(), u = 14, lado = (m + 8) * u, cx = 480 - lado / 2 + dx, cy = 330 - lado / 2;
      x.fillStyle = '#fff'; x.fillRect(cx - 10, cy - 30, lado + 20, lado + 80);
      x.fillStyle = '#111';
      for (let a = 0; a < m; a++) for (let b = 0; b < m; b++) if (q.isDark(a, b)) x.fillRect(cx + (b + 4) * u, cy + (a + 4) * u, u, u);
      x.fillStyle = '#fde7cf'; x.beginPath(); x.ellipse(cx + lado - 30, cy + lado + 60, 48, 70, -.3, 0, 7); x.fill();
    }
    requestAnimationFrame(pinta);
  };
  navigator.mediaDevices.getUserMedia = async () => { pinta(); return l.captureStream(25); };
}"""


def camara(g, codigos):
    """Prepara una cámara simulada para «Pasar asistencia»: mostrará los QR de esos códigos, uno cada 3 s, al abrirse."""
    if not g.pg.evaluate("() => typeof qrcode === 'function'"):
        g.pg.add_script_tag(url=BASE + 'assets/vendor/qrcode/qrcode.js')
    g.pg.evaluate(CAMARA_JS, codigos if isinstance(codigos, list) else [codigos])


def garabato(g, sel):
    """Dibuja con el ratón una firma ficticia (dos trazos) sobre el lienzo de firma autógrafa."""
    import math
    # En la pantalla de firma, «Firmar» no hace nada hasta que el visor abre el PDF y marca el área: se espera a que lo haga.
    try:
        g.pg.wait_for_function("() => { const a = document.querySelector('#area-estado'); return !a || a.textContent.trim() !== ''; }", timeout=20000)
    except Exception:  # noqa: BLE001
        pass
    loc, _, _ = g._centro(sel)
    g.pausa(0.4)                 # que termine el desplazamiento antes de medir el lienzo
    b = loc.bounding_box()
    x0, y0, w, h = b['x'] + b['width'] * 0.18, b['y'] + b['height'] * 0.55, b['width'] * 0.55, b['height'] * 0.28
    trazos = [
        [(x0 + w * t, y0 - h * math.sin(t * math.pi * 5) * (1 - t * 0.4) + h * 0.3 * t) for t in [i / 60 for i in range(61)]],
        [(x0 + w * (0.1 + 0.85 * t), y0 + h * 0.75 - h * 0.15 * t) for t in [i / 12 for i in range(13)]],
    ]
    for trazo in trazos:
        g.mover(*trazo[0], dur=0.35)
        if trazo is trazos[0]:
            g.visto()
        g.pg.mouse.down()
        for x, y in trazo[1:]:
            g.pg.mouse.move(x, y)
            g.pg.wait_for_timeout(16)
        g.pg.mouse.up()
        g.x, g.y = trazo[-1]
        g.pausa(0.15)
    g.pausa(0.4)


EXPLORADOR_JS = r"""([nombre, tam]) => {
  const v = document.createElement('div');
  v.id = 'tut-explorador';
  v.innerHTML = `
   <div style="position:fixed;inset:0;background:rgba(0,0,0,.25);z-index:2147483000"></div>
   <div style="position:fixed;left:50%;top:50%;transform:translate(-50%,-50%);width:min(640px,94vw);background:#fff;border-radius:10px;
        box-shadow:0 20px 60px rgba(0,0,0,.35);font:14px 'Segoe UI',system-ui,sans-serif;color:#222;z-index:2147483001;overflow:hidden">
    <div style="padding:10px 16px;background:#f3f3f3;border-bottom:1px solid #ddd;font-weight:600">Abrir</div>
    <div style="display:flex;height:230px">
     <div style="${innerWidth < 700 ? 'display:none;' : ''}width:150px;background:#fafafa;border-right:1px solid #eee;padding:12px;line-height:2;color:#555">
      Escritorio<br><b style="color:#222">Documentos</b><br>Descargas</div>
     <div style="flex:1;padding:8px 0">
      <div style="display:flex;padding:4px 16px;color:#888;font-size:12px"><span style="flex:1">Nombre</span><span>Tamaño</span></div>
      <div id="tut-archivo" style="display:flex;align-items:center;gap:10px;padding:8px 16px">
       <span style="background:#d93025;color:#fff;font:700 10px sans-serif;padding:3px 4px;border-radius:3px">${nombre.split('.').pop().toUpperCase()}</span>
       <span style="flex:1;min-width:0;overflow-wrap:anywhere">${nombre}</span><span style="color:#888">${tam}</span></div>
     </div>
    </div>
    <div style="display:flex;gap:10px;align-items:center;padding:12px 16px;border-top:1px solid #eee">
     <span style="color:#666">Nombre:</span>
     <span id="tut-nombre" style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;border:1px solid #ccc;border-radius:4px;padding:6px 8px;min-height:18px"></span>
     <span id="tut-abrir" style="background:#2C5234;color:#fff;padding:7px 18px;border-radius:4px">Abrir</span>
     <span style="border:1px solid #ccc;padding:6px 14px;border-radius:4px">Cancelar</span>
    </div>
   </div>`;
  document.body.appendChild(v);
}"""


def subir(g, valor):
    """Sube un PDF de ejemplo: [elemento que abre el selector, nombre.pdf, título del documento, persona ficticia], o un
    CSV: [elemento que abre el selector, nombre.csv, contenido del archivo].

    Muestra un explorador de archivos simulado con el MISMO nombre del archivo que se sube (si no coincidiera,
    confundiría en lugar de ilustrar) y entrega ese archivo al selector real del navegador.
    """
    disparador, nombre = valor[0], valor[1]
    titulo = valor[2] if len(valor) > 2 else os.path.splitext(nombre)[0].replace('_', ' ')
    persona = valor[3] if len(valor) > 3 else 'Persona Ejemplo'
    ruta = os.path.join(TRABAJO, 'archivos', nombre)
    if nombre.lower().endswith('.csv'):
        # CSV de ejemplo: el tercer valor es su contenido (con datos ficticios), escrito tal cual.
        os.makedirs(os.path.dirname(ruta), exist_ok=True)
        with open(ruta, 'w', encoding='utf-8', newline='') as f:
            f.write(str(valor[2]))
    elif nombre.lower().endswith('.zip'):
        # .zip de ejemplo con un PDF ficticio dentro (evidencias de una comisión).
        import zipfile
        pdf = os.path.splitext(ruta)[0] + '.pdf'
        r = subprocess.run([PHP, os.path.join(AQUI, 'archivo_ejemplo.php'), pdf, titulo, persona], capture_output=True, text=True, encoding='utf-8', cwd=RAIZ)
        if r.returncode != 0:
            raise RuntimeError('archivo_ejemplo.php: ' + (r.stdout + r.stderr).strip())
        with zipfile.ZipFile(ruta, 'w') as z:
            z.write(pdf, os.path.basename(pdf))
    elif not os.path.exists(ruta):
        r = subprocess.run([PHP, os.path.join(AQUI, 'archivo_ejemplo.php'), ruta, titulo, persona], capture_output=True, text=True, encoding='utf-8', cwd=RAIZ)
        if r.returncode != 0:
            raise RuntimeError('archivo_ejemplo.php: ' + (r.stdout + r.stderr).strip())
    with g.pg.expect_file_chooser() as elegido:
        g.clic(disparador)
    abierto = g.efecto, g.real      # la voz nombra el campo: cuenta cuando se abre, no cuando se elige el archivo
    tam = '%d KB' % max(1, os.path.getsize(ruta) // 1024)
    g.pg.evaluate(EXPLORADOR_JS, [nombre, tam])
    g.pausa(0.6)
    g.clic('#tut-archivo')
    g.pg.evaluate("n => { document.getElementById('tut-archivo').style.background = '#dbe9df'; document.getElementById('tut-nombre').textContent = n; }", nombre)
    g.pausa(0.5)
    g.clic('#tut-abrir')
    g.pg.evaluate("() => document.getElementById('tut-explorador')?.remove()")
    elegido.value.set_files(ruta)
    g.efecto, g.real = abierto
    g.pausa(0.8)


def menu(g, etiquetas):
    """Navega por el menú lateral como lo haría una persona: [grupo, …, opción] por su texto visible. Con voz, cada paso espera
    a que se le nombre («abre el menú», el grupo, la opción); el que no se nombra ocurre justo antes del siguiente."""
    final = g.no_antes
    def paso(sel, dice, texto, margen, **kw):
        """Clic en un paso previo a la opción: cuando la voz dice `dice` o, si no lo dice, `margen` s antes del siguiente."""
        nombrado = g.voz_de(dice) if final is not None else None
        g.no_antes = nombrado if nombrado is not None else (final - margen if final is not None else None)
        objetivo = g.no_antes
        g.clic(sel, rapido=True, **kw)
        g.previos.append((texto, nombrado, objetivo, g.real))
    grupos = etiquetas[:-1]
    # Con el menú plegado, se abre con su botón (si ya está abierto, otro clic lo cerraría).
    boton = g.pg.locator('#btn-menu-movil')
    if boton.is_visible() and boton.get_attribute('aria-expanded') != 'true':
        primero = next((v for v in (g.voz_de(t) for t in grupos) if v is not None), None) if final is not None else None
        margen = final - primero + 0.6 if primero is not None else 0.3 + 0.6 * max(1, len(grupos))
        paso('#btn-menu-movil', 'menú', 'botón del menú', margen)
    for i, t in enumerate(etiquetas):
        sel = '#menu-lateral :is(summary,a):has-text("%s") >> visible=true' % t
        es_grupo = g.pg.locator(sel).first.evaluate('e => e.tagName') == 'SUMMARY'
        if es_grupo and g.pg.locator(sel).first.evaluate('e => e.parentElement.open'):
            continue        # el grupo ya está abierto: un clic lo cerraría
        if i < len(etiquetas) - 1:
            paso(sel, t, t, 0.3 + 0.55 * (len(etiquetas) - 2 - i), despues=0.05)
            continue
        g.no_antes = final
        g.clic(sel, rapido=True)
        if not es_grupo:
            g.pg.wait_for_load_state('networkidle')
            g.pausa(0.3)


def ejecutar(g, acciones, contexto):
    for accion in acciones:
        try:
            _ejecutar_una(g, accion, contexto)
        except Exception as e:
            try:   # captura de la pantalla en el momento de la falla, para diagnosticarla sin volver a grabar
                g.pg.screenshot(path=os.path.join(TRABAJO, 'falla.png'), full_page=True)
            except Exception:
                pass
            raise RuntimeError('%s → %s' % (json.dumps(accion, ensure_ascii=False), str(e).splitlines()[0])) from None


# ------------------------------------------------------------------------------------- pantalla al ritmo de la voz
# Decisión del Subdirector Académico (2026-12-21): la pantalla iba adelantada a su voz porque cada paso hacía todas sus
# acciones al empezar el párrafo. Ahora cada acción espera a que la voz mencione su botón o su opción (tiempos por
# palabra de Whisper sobre la toma, palabras_voz.py); las acciones sin nombre se reparten entre las que sí lo tienen.
# La pantalla espera a la voz, nunca al revés.
VISIBLES = {'clic', 'texto', 'menu', 'resaltar', 'marcar', 'escribir', 'elegir', 'elegir_primera', 'subir', 'garabato',
            'arrastrar', 'desplazar', 'ir', 'lamina', 'sitio'}
# Segundos entre que empieza la acción y que se ve su efecto (el cursor viaja antes del clic).
ADELANTO = {'clic': 0.95, 'texto': 0.95, 'menu': 0.7, 'escribir': 0.95, 'marcar': 0.6, 'elegir': 1.0, 'elegir_primera': 1.0,
            'resaltar': 0.15, 'subir': 0.7, 'garabato': 0.7, 'arrastrar': 0.7, 'desplazar': 0.1, 'ir': 0.0, 'lamina': 0.0, 'sitio': 0.0}
TOLERANCIA_SYNC = float(os.environ.get('TUTORIALES_TOLERANCIA_SYNC', '0.3'))


def _norm(t):
    import unicodedata
    t = unicodedata.normalize('NFD', str(t).lower())
    t = ''.join(c for c in t if unicodedata.category(c) != 'Mn')
    return re.findall(r'[a-z0-9]+', t)


# Silencio antes de un párrafo cuando la pantalla no alcanza a tiempo una de sus menciones (cargas de página, cambio de
# sesión, escritura): {clave del párrafo: {"0": segundos}}. Regla del Subdirector Académico (2026-12-21): la voz nunca se
# corta dentro de un párrafo; las pausas van solo entre un párrafo y otro. Se aprenden de la medición de una grabación y
# se aplican en la siguiente; generar() repite la grabación hasta que el desfase queda en tolerancia.
PAUSAS_VOZ = os.path.join(TRABAJO, 'sincronia_pausas.json')


def _pausas():
    return json.load(open(PAUSAS_VOZ, encoding='utf-8')) if os.path.exists(PAUSAS_VOZ) else {}


def voz_con_pausas(wav, dur):
    """La toma con los silencios aprendidos insertados entre palabras (nunca dentro de una) y sus tiempos por palabra
    corridos; sin pausas, la toma original."""
    clave = os.path.splitext(os.path.basename(wav))[0]
    pausas = {int(k): float(v) for k, v in _pausas().get(clave, {}).items() if float(v) > 0 and int(k) == 0}
    palabras = palabras_de(wav)
    if not pausas or not palabras:
        return wav, dur
    destino = os.path.join(TRABAJO, 'voz_sync')
    os.makedirs(destino, exist_ok=True)
    firma = hashlib.sha256(json.dumps(sorted(pausas.items())).encode()).hexdigest()[:8]
    ruta = os.path.join(destino, '%s_%s.wav' % (clave, firma))
    with wave.open(wav) as w:
        tasa, datos = w.getframerate(), w.readframes(w.getnframes())
    cortes = []
    for k, seg in sorted(pausas.items()):
        corte = 0.0                                     # siempre antes del párrafo, nunca entre sus palabras
        cortes.append((corte, seg, k))
    salida, previo, nuevas, extra = bytearray(), 0, [dict(p) for p in palabras], 0.0
    for corte, seg, k in cortes:
        pos = int(corte * tasa) * 2
        salida += datos[previo:pos] + b'\0' * (int(seg * tasa) * 2)
        previo = pos
        for p in nuevas[k:]:
            p['i'] += seg
            p['f'] += seg
        extra += seg
    salida += datos[previo:]
    with wave.open(ruta, 'wb') as w:                    # siempre se reescribe: la toma pudo limpiarse de nuevo
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(tasa)
        w.writeframes(bytes(salida))
    with open(os.path.splitext(ruta)[0] + '.palabras.json', 'w', encoding='utf-8') as f:
        json.dump([{'p': p['p'], 'i': round(p['i'], 3), 'f': round(p['f'], 3)} for p in nuevas], f, ensure_ascii=False)
    return ruta, dur + extra


def aprender_pausas(mediciones):
    """Suma, a las pausas de cada párrafo, el retraso medido de la pantalla frente a la voz. Devuelve si cambió algo."""
    pausas, cambio = _pausas(), False
    retraso, previa, vistas = {}, None, set()
    for m in (x for x in mediciones if x['palabra'] is not None):
        # Una lámina que espera el tiempo mínimo de la anterior del mismo párrafo no mejora con silencio al inicio.
        encadenada = m['accion'] == 'lamina' and previa is not None and previa['accion'] == 'lamina' and previa['clave'] == m['clave']
        previa = m
        # Solo sirve para la primera mención del párrafo: las siguientes esperan a su palabra y se retrasarían igual.
        primera = m['clave'] not in vistas
        vistas.add(m['clave'])
        if primera and m['desfase'] > TOLERANCIA_SYNC and not encadenada:
            retraso[m['clave']] = m['desfase']
    for clave, r in retraso.items():
        d = pausas.setdefault(clave, {})
        d['0'] = round(float(d.get('0', 0.0)) + r + 0.1, 2)
        cambio = True
    if cambio:
        with open(PAUSAS_VOZ, 'w', encoding='utf-8') as f:
            json.dump(pausas, f, ensure_ascii=False, indent=1)
    return cambio


def revisar_bordes(wavs):
    """Comprueba que ninguna toma esté cortada: la primera palabra empieza al menos 0.1 s después del inicio y la última
    termina al menos 0.2 s antes del final (tiempos de Whisper). Si alguna falla, el video no se graba."""
    malas = []
    for wav in wavs:
        palabras = palabras_de(wav)
        if not palabras:
            continue
        import numpy as np
        with wave.open(wav) as w:
            tasa = w.getframerate()
            x = np.frombuffer(w.readframes(w.getnframes()), dtype='<i2').astype(np.float32) / 32768.0
        dur = len(x) / tasa
        # Whisper pone la primera palabra en 0 s aunque haya silencio; el inicio se mide por la energía.
        paso = max(1, int(tasa * 0.01))
        nivel = 10 * np.log10((x[: len(x) // paso * paso].reshape(-1, paso) ** 2).mean(1) + 1e-12)
        # La voz se separa del ruido de fondo de la toma: cuenta desde 14 dB por debajo de sus partes más fuertes.
        voz = np.nonzero(nivel > max(-40.0, float(np.percentile(nivel, 90)) - 14))[0]
        inicio = voz[0] * 0.01 if len(voz) else 0.0
        if inicio < 0.1 or dur - palabras[-1]['f'] < 0.2:
            malas.append('%s (la voz empieza en %.2f s; la última palabra «%s» acaba a %.2f s del final)'
                         % (os.path.basename(wav), inicio, palabras[-1]['p'], dur - palabras[-1]['f']))
    if malas:
        raise RuntimeError('Tomas posiblemente cortadas en el borde: ' + '; '.join(malas))


def palabras_de(wav):
    ruta = os.path.splitext(wav)[0] + '.palabras.json'
    if not os.path.exists(ruta):
        return None
    return [dict(w, n=(_norm(w['p']) or [''])[0]) for w in json.load(open(ruta, encoding='utf-8'))]


def preparar_palabras(wavs):
    """Calcula con Whisper los tiempos por palabra de las tomas que aún no los tienen (una sola vez por toma)."""
    faltan = sorted({w for w in wavs if w and not os.path.exists(os.path.splitext(w)[0] + '.palabras.json')})
    if not faltan:
        return
    py = os.environ.get('TUTORIALES_WHISPER_PY', os.path.expanduser(r'~\.conda\envs\audiovisual\python.exe'))
    if not os.path.exists(py):
        raise RuntimeError('Para sincronizar la pantalla con la voz hace falta Whisper (TUTORIALES_WHISPER_PY).')
    subprocess.run([py, os.path.join(AQUI, 'palabras_voz.py'), *faltan], check=True,
                   env=dict(os.environ, PYTHONIOENCODING='utf-8'), stdout=subprocess.DEVNULL)


def etiqueta(accion, contexto):
    """Texto visible que la voz nombra al pedir la acción: el de has-text(…), el de `texto`, la opción elegida o la
    última opción del menú. None si la acción no lo tiene. `voz: "palabra"` junto a la acción lo dice expresamente."""
    clave, valor = next(iter(accion.items()))
    if accion.get('voz'):
        return str(accion['voz']).format(**contexto)
    if clave == 'menu':
        valor = valor if isinstance(valor, list) else [valor]
        return str(valor[-1]).format(**contexto)
    if clave in ('texto', 'sitio'):
        return str(valor).format(**contexto)
    if clave in ('elegir',) and isinstance(valor, list):
        return str(valor[1]).format(**contexto)
    if clave == 'lamina':   # tercer dato opcional: la palabra de la voz con la que entra ese paso de la lámina
        return str(valor[2]).format(**contexto) if isinstance(valor, list) and len(valor) > 2 else None
    sel = valor[0] if isinstance(valor, list) and valor else valor
    m = re.search(r"has-text\((['\"])(.+?)\1\)", str(sel))
    return m.group(2).format(**contexto) if m else None


def nombre_en_pantalla(g, accion, contexto):
    """Cómo se llama en la página lo que la acción toca, cuando el guion solo da su selector: el texto del botón o enlace, o la
    etiqueta del campo. Así también espera a que la voz lo diga. '' si no está en la página o no tiene nombre."""
    clave, valor = next(iter(accion.items()))
    if clave in ('menu', 'texto', 'sitio', 'lamina', 'ir'):
        return ''
    sel = str(valor[0] if isinstance(valor, list) and valor else valor).format(**contexto)
    try:
        e = g.pg.locator(sel)
        return e.first.evaluate("""e => {
            const t = x => (x ? (x.innerText || x.textContent || '') : '').replace(/\\s+/g, ' ').replace(/\\(.*?\\)|\\*/g, '').trim();
            const b = e.closest('button,a,summary,[role=button],input[type=submit]');
            if (b) return (t(b) || b.value || b.getAttribute('aria-label') || '').slice(0, 80);
            const c = e.matches('input,select,textarea,[contenteditable]') ? e : e.querySelector('input,select,textarea');
            const l = (e.id && document.querySelector('label[for="' + CSS.escape(e.id) + '"]')) || (c && c.id && document.querySelector('label[for="' + CSS.escape(c.id) + '"]')) || e.closest('label');
            if (l) return t(l).slice(0, 80);
            for (let p = e, n = 0; p && n < 3; p = p.parentElement, n++) for (let h = p.previousElementSibling, m = 0; h && m < 3; h = h.previousElementSibling, m++)
                if (h.matches('label,legend,h2,h3,h4')) return t(h).slice(0, 80);
            return (e.getAttribute('aria-label') || '').slice(0, 80); }""") if e.count() else ''
    except Exception:
        return ''


def _buscar(palabras, texto, desde):
    """Índice de la palabra donde la voz empieza a decir `texto` (a partir de `desde`), o None."""
    import difflib
    objetivo = [t for t in _norm(texto) if len(t) > 2] or _norm(texto)
    if not objetivo or not palabras:
        return None
    # Las palabras de hasta tres letras deben ser iguales: «No» no es «año» ni «con».
    parecido = lambda a, b: a == b or min(len(a), len(b)) > 3 and difflib.SequenceMatcher(None, a, b).ratio() >= 0.8
    mejor = None
    for k in range(desde, len(palabras)):
        if not parecido(palabras[k]['n'], objetivo[0]):
            continue
        # Las siguientes palabras significativas de la etiqueta deben aparecer poco después.
        resto, j, ok, iguales = objetivo[1:3], k + 1, True, 0
        for t in resto:
            while j < len(palabras) and j < k + 6 and not parecido(palabras[j]['n'], t):
                j += 1
            if j >= len(palabras) or j >= k + 6:
                ok = False
                break
            j += 1
            iguales += 1
        if ok:
            return k
        # Mención parcial: sirve solo si coinciden al menos dos palabras de la etiqueta («Examen profesional (…)»);
        # una sola palabra parecida («salas» por «Sala Multimedia») ancla la acción donde no se menciona.
        if mejor is None and (iguales >= 1 or len(objetivo) == 1):
            mejor = k
    return mejor


def programar(acciones, palabras, dur, contexto):
    """Segundo del párrafo en que debe VERSE cada acción visible (None para las demás) y cuáles están ancladas a una
    mención de la voz."""
    n = len(acciones)
    t = [None] * n
    ancla = [None] * n         # índice de la palabra de la voz a la que quedó anclada (None: sin mención)
    cursor = 0
    for i, a in enumerate(acciones):
        clave = next(iter(a))
        if clave not in VISIBLES:
            continue
        e = etiqueta(a, contexto)
        k = _buscar(palabras, e, cursor) if e and palabras else None
        if k is not None and clave == 'menu' and isinstance(a['menu'], list) and not a.get('voz'):
            # «Avisos y agenda» → «Mi agenda»: la opción se busca después del nombre de sus grupos, no dentro de él.
            desde = cursor
            for grupo in a['menu'][:-1]:
                kg = _buscar(palabras, str(grupo).format(**contexto), desde)
                if kg is not None:
                    desde = kg + len(_norm(str(grupo).format(**contexto)))
            k2 = _buscar(palabras, e, desde) if desde > cursor else None
            k = k if k2 is None else k2
        if k is not None:
            t[i], ancla[i], cursor = palabras[k]['i'], k, k + 1
    vis = [i for i, a in enumerate(acciones) if next(iter(a)) in VISIBLES]
    # Las visibles sin mención se reparten entre la anterior anclada (o el inicio) y la siguiente (o el final de la voz).
    fin = max(0.0, dur - 0.4)
    j = 0
    while j < len(vis):
        if t[vis[j]] is not None:
            j += 1
            continue
        k = j
        while k < len(vis) and t[vis[k]] is None:
            k += 1
        a0 = t[vis[j - 1]] if j > 0 else None
        b0 = t[vis[k]] if k < len(vis) else fin
        hueco = k - j
        for m in range(hueco):
            if a0 is None:
                t[vis[j + m]] = (b0 * m / hueco) if k < len(vis) else (b0 * m / max(1, hueco))
            else:
                t[vis[j + m]] = a0 + (b0 - a0) * (m + 1) / (hueco + 1)
        j = k
    # Nunca hacia atrás en el tiempo.
    ultimo = 0.0
    for i in vis:
        t[i] = max(t[i], ultimo)
        ultimo = t[i]
    return t, ancla


def _ejecutar_una(g, accion, contexto):
    for _ in (0,):
        clave, valor = next(iter(accion.items()))
        if isinstance(valor, str):
            valor = valor.format(**contexto)
        elif isinstance(valor, list):
            valor = [x.format(**contexto) if isinstance(x, str) else x for x in valor]
        if clave in ('sesion', 'ir', 'cargar'):
            g.congelar_lamina()
        if clave == 'preparar':
            contexto.update(preparar(*valor) or {})
        elif clave == 'leer':
            contexto[valor[1]] = g.pg.locator(valor[0]).first.inner_text().strip().replace(' ', '')
        elif clave == 'sesion':
            # Inicia sesión fuera de cámara con el formulario real: [correo, clave]. Cada guion entra por su cuenta; si ya
            # había otra sesión (un tramo que prepara con una cuenta y graba con otra), se cierra antes.
            g.pg.context.clear_cookies()
            g.pg.goto(BASE + 'login')
            g.pg.fill('#email-login', valor[0])
            g.pg.click('#btn-correo')
            g.pg.fill('#clave-login', valor[1])
            g.pg.click('#btn-clave')
            g.pg.wait_for_url(lambda u: '/login' not in u, timeout=20000)
        elif clave == 'codigo_totp':
            import pyotp
            contexto['totp'] = pyotp.TOTP(contexto[valor]).now()
        elif clave == 'rellenar':
            rellenar(g, valor, contexto.get('campos') or {}, contexto)
        elif clave == 'cronograma':
            cronograma(g, valor, contexto.get('actividades') or [])
        else:
            if clave in VISIBLES - {'lamina', 'sitio', 'ir'}:
                g.quitar_lamina()
            ACCIONES[clave](g, valor)
            if clave == 'ir':       # la página ya cargó por detrás: se muestra al cumplirse el tiempo de la lámina
                g.soltar_lamina()


def rellenar(g, form, campos, contexto):
    """Llena los campos c[...] del formulario que existan con los valores del dato `campos` (los que la modalidad no pide se
    omiten, así un mismo tramo sirve a protocolos con apartados distintos). Teclea el inicio y completa el resto al instante."""
    for k, val in campos.items():
        sel = "%s [name='c[%s]']" % (form, k)
        loc = g.pg.locator(sel)
        if not loc.count() or not loc.first.is_visible():
            continue
        val = _con_datos(str(val), contexto)
        if loc.first.evaluate('e => e.tagName') == 'SELECT':
            g.elegir(sel, val)
            continue
        if loc.first.get_attribute('type') == 'date':
            g.escribir(sel, val)
            continue
        g.clic(sel)
        loc.first.fill('')
        corto = val if len(val) <= 40 else val[:28]
        loc.first.press_sequentially(corto, delay=25)
        if corto != val:
            loc.first.fill(val)
        g.pausa(0.2)


def cronograma(g, form, actividades):
    """Cronograma de actividades: [[actividad, [bimestres]], ...]."""
    for i, (actividad, meses) in enumerate(actividades):
        g.escribir("%s input[name='crono_a[%d]']" % (form, i), actividad, rapido=True)
        for m in meses:
            g.marcar("%s input[name='crono_b[%d][]'][value='%d']" % (form, i, m))


TRAMOS = os.path.join(AQUI, 'tramos')


def _con_datos(texto, contexto):
    """Sustituye {variable} por su valor del contexto; deja intacto lo que no es una variable conocida."""
    return re.sub(r'\{(\w+)\}', lambda m: str(contexto[m.group(1)]) if m.group(1) in contexto else m.group(0), texto)


def partes_del_video(guion):
    """Un video es un guion simple (antes + pasos) o una lista de tramos (tools/tutoriales/tramos/<ruta>.yaml).

    Cada tramo es independiente: prepara su propio estado (antes) y se graba aparte; el video los une con una tarjeta de
    capítulo entre uno y otro. Datos: los del tramo, luego los del video y luego los de la entrada del tramo en el video.
    """
    import yaml
    if 'tramos' not in guion:
        datos = dict(guion.get('datos', {}))
        datos = {k: _con_datos(v, datos) if isinstance(v, str) else v for k, v in datos.items()}
        return [dict(guion, datos=datos, titulo_tramo=None)]
    partes = []
    if guion.get('panorama'):      # pasos antes del primer capítulo, sin tarjeta ni voz de capítulo
        datos = {k: _con_datos(v, guion['datos']) if isinstance(v, str) else v for k, v in guion.get('datos', {}).items()}
        partes.append({'datos': datos, 'antes': [{'ir': 'login'}], 'pasos': guion['panorama'], 'id_tramo': 'panorama',
                       'titulo_tramo': None})
    for entrada in guion['tramos']:
        entrada = {'tramo': entrada} if isinstance(entrada, str) else dict(entrada)
        ruta = os.path.join(TRAMOS, entrada['tramo'] + '.yaml')
        t = yaml.safe_load(open(ruta, encoding='utf-8'))
        datos = {**t.get('datos', {}), **guion.get('datos', {}), **entrada.get('datos', {})}
        datos = {k: _con_datos(v, datos) if isinstance(v, str) else v for k, v in datos.items()}
        # Un paso con «solo_si: dato» solo entra si ese dato es verdadero (así un tramo sirve a varias modalidades).
        pasos = [p for p in t['pasos'] if not p.get('solo_si') or datos.get(p['solo_si'])]
        partes.append({'datos': datos, 'antes': t.get('antes', []), 'pasos': pasos, 'id_tramo': entrada['tramo'],
                       'titulo_tramo': _con_datos(entrada.get('titulo') or t['titulo'], datos)})
    return partes


def capitulo(ruta, numero, titulo, serie, tam=None):
    """Tarjeta de capítulo entre tramos, del mismo tamaño y formato que los cuadros de la pantalla (tam): ffmpeg se atora
    si el tamaño de las imágenes cambia a media lista."""
    from PIL import Image, ImageDraw
    W, H = _tam()
    if tam:                         # la proporción es la de los cuadros: en vertical no es la del video y las letras se estirarían
        H = round(W * tam[1] / tam[0])
    im = Image.new('RGB', (W, H), VERDE_CLARO)
    d = ImageDraw.Draw(im)
    d.rectangle([0, 0, 28, H], fill=VERDE)
    x0, y = (100, round(H * 0.42)) if H > W else (160, 400)
    d.text((x0, y - 70), (serie + ' · parte %d' % numero).upper(), font=_fuente('Bold', 30), fill=ORO)
    for linea in _ajustar(d, titulo, _fuente('Bold', 80), W - 2 * x0):
        d.text((x0, y), linea, font=_fuente('Bold', 80), fill=VERDE)
        y += 96
    if tam and tuple(tam) != im.size:
        im = im.resize(tuple(tam), Image.LANCZOS)
    im.save(ruta, 'JPEG', quality=92, subsampling=2)


# Los videos nunca nombran el dominio del sitio: está en prueba y puede cambiar (decisión del Subdirector Académico, 2026-12-21).
PROHIBIDO = re.compile(r'fingenieria', re.I)


def revisar_texto_prohibido(guion):
    """Falla si la narración, la pregunta, los títulos o la descripción mencionan el dominio del sitio."""
    malos = []
    def recorrer(x, ruta):
        if isinstance(x, str) and PROHIBIDO.search(x):
            malos.append(ruta)
        elif isinstance(x, dict):
            for k, v in x.items():
                if k not in ('datos', 'antes', 'hacer'):
                    recorrer(v, ruta + '.' + str(k))
        elif isinstance(x, list):
            for i, v in enumerate(x):
                recorrer(v, '%s[%d]' % (ruta, i))
    recorrer(guion, 'guion')
    if malos:
        raise RuntimeError('El guion menciona el dominio del sitio (nunca debe decirse en los videos): ' + ', '.join(malos))


def avisar_dominio_en_pantalla(g, paso):
    """Avisa si el texto visible de la página muestra el dominio del sitio."""
    try:
        if PROHIBIDO.search(g.pg.evaluate('() => document.body ? document.body.innerText : ""')):
            print('  AVISO: la pantalla muestra el dominio del sitio en el paso «%s…»' % paso[:50], flush=True)
    except Exception:
        pass


def generar(ruta_guion, solo_voz=False, formatos=('horizontal', 'vertical')):
    """Genera los videos de un guion YAML (simple o compuesto por tramos), uno por formato: horizontal (nombre.mp4) y
    vertical (nombre_vertical.mp4). La voz se sintetiza una sola vez. Devuelve las rutas de los .mp4."""
    import yaml
    from playwright.sync_api import sync_playwright
    guion = yaml.safe_load(open(ruta_guion, encoding='utf-8'))
    completar_guion(guion, ruta_guion)
    revisar_texto_prohibido(guion)
    nombre = guion['serie_carpeta'] + '/' + guion['id']
    voz = nueva_voz()
    partes = partes_del_video(guion)
    compuesto = 'tramos' in guion
    for parte in partes:
        parte['audios'] = [voz.frase(_con_datos(p['decir'], parte['datos'])) if p.get('decir') else (None, 0.0) for p in parte['pasos']]
        parte['a_titulo'] = voz.frase(parte['titulo_tramo'] + '.') if parte['titulo_tramo'] else None
    if isinstance(voz, VozGrabada):
        preparar_palabras([w for parte in partes for w, _ in parte['audios']])
        revisar_bordes([w for parte in partes for w, _ in parte['audios'] if w])
        originales = [list(parte['audios']) for parte in partes]
        for parte, orig in zip(partes, originales):
            parte['audios'] = [voz_con_pausas(w, d) if w else (w, d) for w, d in orig]
    sin_frase_de_cierre(guion)
    intro = pregunta_inicial(guion)
    a_intro = voz.frase(intro)
    if solo_voz:
        return None
    os.makedirs(os.path.join(SALIDA, guion['serie_carpeta']), exist_ok=True)
    salidas = []
    intentos = int(os.environ.get('TUTORIALES_INTENTOS_SYNC', '3'))
    for formato in formatos:
        sufijo = usar_formato(formato)['sufijo']
        try:
            for intento in range(intentos):
                salida = _grabar_y_montar(guion, nombre + sufijo, partes, compuesto, intro, a_intro, formato)
                medido = json.load(open(os.path.join(SALIDA, nombre + sufijo + '_sincronia.json'), encoding='utf-8'))
                # La pantalla no alcanzó alguna mención: se agrega silencio antes de ella y se vuelve a grabar.
                if not isinstance(voz, VozGrabada) or intento == intentos - 1 or not aprender_pausas(medido):
                    break
                print('  sincronía: agrego pausas en la voz y vuelvo a grabar (%s, intento %d)' % (formato, intento + 2), flush=True)
                for parte, orig in zip(partes, originales):
                    parte['audios'] = [voz_con_pausas(w, d) if w else (w, d) for w, d in orig]
            salidas.append(salida)
        finally:
            usar_formato('horizontal')
    meta = os.path.join(SALIDA, nombre + '.json')
    if os.path.exists(meta):
        d = json.load(open(meta, encoding='utf-8'))
        d['formatos'] = {f: os.path.relpath(r, SALIDA).replace('\\', '/') for f, r in zip(formatos, salidas)}
        with open(meta, 'w', encoding='utf-8') as f:
            json.dump(d, f, ensure_ascii=False, indent=1)
    return salidas


def _grabar_y_montar(guion, nombre, partes, compuesto, intro, a_intro, formato):
    """Graba la pantalla en el formato vigente (usar_formato) y monta el video con la voz ya generada."""
    from playwright.sync_api import sync_playwright
    portada = os.path.join(TRABAJO, guion['id'] + '_' + formato + '_portada.jpg')
    cierre = os.path.join(TRABAJO, guion['id'] + '_' + formato + '_cierre.jpg')
    tarjeta(portada, guion['titulo'], guion.get('subtitulo', ''), guion['serie'])
    tarjeta(cierre, guion['titulo'], '', guion['serie'], cierre=True)
    t_portada = a_intro[1] + 1.2
    t_cierre = 2.5                  # tarjeta final sin voz: el video termina con el último paso
    frases = [(0.6, a_intro[0], intro)]
    cuadros, capitulos, desfase = [], [], 0.0
    gente = participantes(guion)
    con_panel = len(gente) >= 2 or formato == 'vertical'   # en vertical la captura siempre va reducida a la zona segura
    linea = []                      # (segundo del tramo de pantalla, quién actúa)
    sonidos = []                    # efectos de sonido (segundo del video, tipo)
    laminas = []                    # cuánto se vio cada lámina (segundo del video)
    sincronia, sincronia_pasos = [], []     # desfase entre la mención en la voz y la acción en pantalla
    with sync_playwright() as pw:
        for n, parte in enumerate(partes, 1):
            contexto = parte['datos']
            if parte['titulo_tramo']:
                # Tarjeta de capítulo: se ve mientras la voz dice el nombre del tramo.
                img = os.path.join(TRABAJO, '%s_%s_capitulo%d.jpg' % (guion['id'], formato, n))   # se dibuja al terminar el tramo
                capitulos.append((t_portada + desfase, parte['titulo_tramo']))
                frases.append((t_portada + desfase + 0.4, parte['a_titulo'][0], parte['titulo_tramo'] + '.'))
                cuadros.append((desfase, img))
                sonidos.append((t_portada + desfase, 'pagina'))
                desfase += parte['a_titulo'][1] + 1.3
            g = Grabador(pw, os.path.join(TRABAJO, '%s_%s_cuadros%d' % (guion['id'], formato, n)))
            g.panel = con_panel
            try:
                ejecutar(g, parte.get('antes', []), contexto)     # sin grabar: datos, sesión y página inicial
                g.iniciar()
                g.pausa(0.6)
                for paso, (wav, dur) in zip(parte['pasos'], parte['audios']):
                    inicio = g.ahora()
                    if wav:
                        frases.append((t_portada + desfase + inicio, wav, _con_datos(paso['decir'], contexto)))
                    acciones = paso.get('hacer', []) or []
                    tiempos, ancla = programar(acciones, palabras_de(wav) if wav else None, dur, contexto)
                    palabras, previa = palabras_de(wav) if wav else None, 0
                    propias = []                        # (entrada del reporte, segundo real del efecto)
                    libre = inicio                      # desde aquí la pantalla puede acelerarse sin tocar una mención ya vista
                    minimo = 0.0                        # ninguna acción se adelanta a la anterior
                    for i, (accion, objetivo, anclada) in enumerate(zip(acciones, tiempos, ancla)):
                        clave = next(iter(accion))
                        nombre_visto = ''
                        if objetivo is not None and anclada is None and palabras:      # el guion no dice su nombre: se lee en la página
                            nombre_visto = nombre_en_pantalla(g, accion, contexto)
                            k = _buscar(palabras[:next((x for x in ancla[i + 1:] if x is not None), len(palabras))], nombre_visto, previa) if nombre_visto else None
                            if k is not None:
                                objetivo, anclada = palabras[k]['i'], k
                        if objetivo is not None:
                            objetivo = minimo = max(objetivo, minimo)
                        # Lo que dice la voz entre la mención anterior y esta: ahí se buscan los pasos previos (grupos del menú).
                        tramo = palabras[previa:anclada] if palabras and anclada is not None else []
                        def voz_de(texto, tramo=tramo):
                            k = _buscar(tramo, texto, 0)
                            return None if k is None else inicio + tramo[k]['i']
                        g.voz_de, g.previos = voz_de, []
                        g.no_antes = inicio + objetivo if objetivo is not None else None
                        if objetivo is not None:
                            adelanto = ADELANTO.get(clave, 0.0)
                            if clave == 'menu':     # abre el menú y cada grupo antes de llegar a la opción nombrada
                                v = accion['menu']
                                adelanto = 0.75 * len(v if isinstance(v, list) else [v]) + 1.05
                                dichos = [x for x in map(voz_de, ['menú', *(v[:-1] if isinstance(v, list) else [])]) if x is not None]
                                if dichos:
                                    adelanto = max(adelanto, g.no_antes - min(dichos) + 0.7)
                            espera = objetivo - adelanto - (g.ahora() - inicio)
                            if espera > 0:
                                g.pausa(espera)
                        g.efecto = None
                        ejecutar(g, [accion], contexto)
                        g.no_antes = None
                        base = {'paso': len(sincronia_pasos), 'clave': os.path.basename(wav).split('_')[0][:16] if wav else ''}
                        for texto, nombrado, previsto, real in g.previos:
                            propias.append((dict(base, palabra=0 if nombrado is not None else None, accion=clave + ' (paso previo)',
                                                 etiqueta=texto, voz=round(previsto - inicio, 2)), real))
                        if objetivo is not None and g.efecto is not None:
                            propias.append((dict(base, palabra=anclada, accion=clave, etiqueta=etiqueta(accion, contexto) or (nombre_visto if anclada is not None else '') or str(accion[clave])[:70],
                                                 voz=round(objetivo, 2)), g.real))
                        if anclada is not None and g.efecto is not None:
                            for _, nombrado, _, real in g.previos:      # lo ya nombrado queda donde está
                                if nombrado is not None:
                                    libre = max(libre, g.en_video(real) + 0.1)
                            if clave != 'lamina' and g.efecto - inicio - objetivo > 0.1:
                                g.acelerar(libre, g.efecto, inicio + objetivo)
                            libre = g.efecto + 0.4
                            previa = anclada + 1
                    # Se mide al final del párrafo, ya con lo acelerado. «palabra» vacía: la voz no nombra la acción; no cuenta en el máximo.
                    for x, real in propias:
                        x['pantalla'] = round(g.en_video(real) - inicio, 2)
                        x['desfase'] = round(x['pantalla'] - x['voz'], 2)
                        sincronia.append(x)
                    sincronia_pasos.append(1)
                    avisar_dominio_en_pantalla(g, paso.get('decir') or '')
                    resto = dur - (g.ahora() - inicio)
                    if resto > 0:
                        g.pausa(resto)
                    # Tras un párrafo con lámina se deja un respiro para terminar de leerla (o lo que diga `pausa:` en el paso).
                    con_lamina = any('lamina' in a for a in paso.get('hacer', []))
                    g.pausa(PAUSA + float(paso.get('pausa', PAUSA_LAMINA if con_lamina else 0)))
                    if paso.get('quitar_resaltes', True):
                        g.quitar_resaltes()
                g.soltar_lamina()
                laminas += [dict(x, desde=round(t_portada + desfase + x['desde'], 2)) for x in g.laminas]
                g.pausa(0.8)
                duracion = g.detener()
                if parte['titulo_tramo']:
                    from PIL import Image
                    capitulo(img, sum(1 for p in partes[:n] if p['titulo_tramo']), parte['titulo_tramo'], guion.get('modulo_titulo', guion['serie']),
                             Image.open(g.cuadros[0][1]).size if g.cuadros else None)
                cuadros += [(desfase + t, r) for t, r in g.cuadros_en_video()]
                linea += [(desfase + max(0.0, t), quien) for t, quien in g.actores]
                sonidos += [(t_portada + desfase + g.en_video(t), tipo) for t, tipo in g.sonidos]
                desfase += duracion
            except Exception as e:
                raise RuntimeError(('tramo %s: ' % parte['id_tramo'] if compuesto else '') + str(e)) from None
            finally:
                g.cerrar()
    with open(os.path.join(SALIDA, nombre + '_sincronia.json'), 'w', encoding='utf-8') as f:
        json.dump(sincronia, f, ensure_ascii=False, indent=1)
    nombradas = [x for x in sincronia if x['palabra'] is not None]
    peor = max([abs(x['desfase']) for x in nombradas] or [0.0])
    print('  sincronía %s: %d acciones ancladas a la voz, desfase máximo %.2f s%s' % (
        formato, len(nombradas), peor, '' if peor <= TOLERANCIA_SYNC else '  (REVISAR: mayor que %.1f s)' % TOLERANCIA_SYNC), flush=True)
    for x in nombradas:
        if abs(x['desfase']) > TOLERANCIA_SYNC:
            print('    fuera de tolerancia: %s «%s», voz %.2f s, pantalla %.2f s (%+.2f)' % (x['accion'], x['etiqueta'], x['voz'], x['pantalla'], x['desfase']), flush=True)
    for x in laminas:
        print('  lámina %-18s a los %6.1f s: %4.1f s a la vista (mínimo %.1f)%s' % (
            x['lamina'], x['desde'], x['visible'], x['minimo'], '' if x['visible'] >= x['minimo'] - 0.05 else '  REVISAR'), flush=True)
    salida = montar(nombre, cuadros, frases, desfase, portada, cierre, t_portada, t_cierre,
                    (gente, linea) if con_panel else None, sonidos if EFECTOS and guion.get('efectos', True) else ())
    if formato == 'horizontal':
        escribir_descripcion(guion, nombre, t_portada, capitulos)
    return salida


# Carpeta de primer nivel de guiones/ → nombre visible del actor (portada, catálogo y listas de reproducción).
ACTORES = {
    'todos': 'Para todos', 'alumno': 'Alumnos', 'egresado': 'Egresados', 'profesor': 'Profesores',
    'asesor': 'Asesoría y revisión de tesis', 'coordinacion': 'Coordinaciones de carrera',
    'titulacion': 'Departamento de Titulación', 'subdireccion': 'Subdirección Académica', 'direccion': 'Dirección',
    'posgrado_alumno': 'Alumnos de posgrado', 'posgrado_tutor': 'Tutores de posgrado',
    'posgrado_coordinacion': 'Coordinación de Estudios Avanzados', 'personal': 'Personal administrativo',
    'consejos': 'HH. Consejos', 'administracion': 'Administración de Traza FI',
}


def completar_guion(guion, ruta):
    """Actor, módulo y función salen de la ruta guiones/<actor>/<modulo>/<NN_funcion>.yaml (ver docs/TUTORIALES_VIDEO.md)."""
    partes = os.path.relpath(os.path.abspath(ruta), os.path.join(AQUI, 'guiones')).replace('\\', '/').split('/')
    actor, modulo = (partes + ['', ''])[:2] if len(partes) >= 3 else ('general', partes[0] if len(partes) == 2 else 'general')
    guion.setdefault('actor', actor)
    guion.setdefault('modulo', modulo)
    guion.setdefault('id', os.path.splitext(partes[-1])[0])
    guion.setdefault('serie_carpeta', actor + '/' + modulo)
    guion.setdefault('actor_titulo', ACTORES.get(actor, actor.replace('_', ' ').capitalize()))
    guion.setdefault('modulo_titulo', modulo.replace('_', ' ').capitalize())
    guion.setdefault('serie', guion['actor_titulo'] + ' · ' + guion['modulo_titulo'])


def sin_frase_de_cierre(guion):
    """Regla del Subdirector Académico (2026-12-20): ningún video termina con «Listo, ya sabes…» ni otra frase de cierre."""
    if guion.get('cierre'):
        raise ValueError('El guion trae «cierre:»; los videos no llevan frase de cierre (docs/TUTORIALES_VIDEO.md).')
    pasos = guion.get('pasos') or []
    ultimo = str((pasos[-1] or {}).get('decir', '')) if pasos else ''
    if re.match(r'\s*(¡?listo\b|ya sabes\b)', ultimo, re.I) or re.search(r'\bya sabes c[oó]mo\b', ultimo, re.I):
        raise ValueError('El último paso termina con una frase de cierre («Listo», «Ya sabes…»); quítala.')


def escribir_descripcion(guion, nombre, t_portada, capitulos=()):
    """Título y descripción para pegar en YouTube (con capítulos cuando el video une varios tramos)."""
    with open(os.path.join(SALIDA, nombre + '.txt'), 'w', encoding='utf-8') as f:
        f.write('TÍTULO\n%s · Traza FI\n\nDESCRIPCIÓN\n' % guion['titulo'])
        f.write(guion.get('descripcion', guion.get('subtitulo', '')).strip() + '\n\n')
        if capitulos:
            # YouTube exige que el primer capítulo empiece en 0:00 y que cada uno dure al menos 10 s: la introducción (unos
            # segundos) se une al primer tramo.
            f.write('Capítulos\n')
            for i, (t, titulo) in enumerate(capitulos):
                t = 0 if i == 0 else int(t)
                f.write('%d:%02d %s\n' % (t // 60, t % 60, titulo))
            f.write('\n')
        f.write('Serie: %s.\n' % guion['serie'])
        f.write('Traza FI, plataforma de la Facultad de Ingeniería de la UAEMéx.\n')
        f.write('Las personas y los datos que aparecen en el video son ficticios.\n')
    meta = {k: guion.get(k, '') for k in ('actor', 'actor_titulo', 'modulo', 'modulo_titulo', 'id', 'titulo', 'subtitulo', 'cursos', 'aviso')}
    with open(os.path.join(SALIDA, nombre + '.json'), 'w', encoding='utf-8') as f:
        json.dump(meta, f, ensure_ascii=False, indent=1)
