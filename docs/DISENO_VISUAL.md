# Diseño visual del sitio («Verde profundo»)

Decidido por el responsable el 2026-12-29 y aplicado a todo el sitio. Estilos: `public/assets/css/traza.css` (se carga al final, después de `app.css` y `ux.css`).

## Las seis reglas

1. **Primero el dato.** Cada página abre con una portada que dice lo que la persona necesita saber («Te toca revisarla», «Jueves 15 de enero, 10:00 a 11:00 h»), y después el detalle.
2. **Cuadrícula de 8 puntos.** Espacios de 8, 16, 24, 32, 48, 64 y 96 px. Lo que se toca mide al menos 44 px de alto.
3. **Cuatro tamaños de letra:** 40, 24, 16 y 14 px. En celular el dato principal baja de 40 a 24. Pesos 400, 600 y 700. No se agregan otros tamaños.
4. **Portada de lado a lado con la ruta del trámite** en todas las páginas de un proceso con pasos.
5. **Vidrio en capas:** el contenido va en una hoja translúcida (`.tz-hoja`) que se encima en la portada.
6. **Luz ambiental:** la luz dorada cae sobre el paso en que va el proceso.

Fuente DM Sans servida desde `public/assets/fonts/`. Fondo `#14291B`, dorado `#E3C65B`. Los escudos y logotipos no se recolorean: sobre oscuro se usa su versión en negativo.

## Portada y ruta (`App\Core\Portada`)

Sin hacer nada, toda página muestra su título en la portada. Para poner el dato y la ruta, la vista incluye un parcial `_portada*.php`:

```php
<?php \App\Core\Portada::desde(__DIR__ . '/_portada.php', get_defined_vars()); ?>
```

`desde()` lo ejecuta aparte: sus variables no pisan las de la vista. El parcial llama a `Portada::poner()` con `sobre`, `dato`, `texto`, `boton`, `cifras` y `pasos`. Cada paso lleva `titulo`, `quien`, `estado` y, si sirve, `url`.

| Estado | Significa |
|---|---|
| `hecho` | terminado, y el código lo puede comprobar |
| `actual` | a alguien le toca ahora |
| `futuro` | todavía no empieza |
| `guia` y `aqui` | ruta sin trámite abierto; `aqui` es el paso que se hace en esa página (los pone `RutasProceso`) |
| `alto` | se detuvo (rechazo, cancelación, plazo vencido); no se dibujan los pasos que ya no van a ocurrir |

Reglas de la ruta:

- **Sale del flujo real del código**, no de cómo debería ser. Un paso cuyo resultado no se conoce no se marca `hecho`.
- **Dice quién.** «Tú» solo cuando la persona es quien lo hace; a quien no le toca, nunca se le pide.
- **No revela nada nuevo.** Las firmas y respuestas de varias personas van como conteo. En Titulación se respeta el doble ciego; de los Consejos no se muestran casos ni resultados; un alumno no ve datos de otro.
- **También antes de iniciar (regla del responsable, 2026-12-30):** la trazabilidad es la esencia del nombre «Traza». Toda página de un proceso muestra su ruta: al iniciarlo, en su bandeja y en su página principal. Si no hay un trámite abierto, la pone `App\Core\RutasProceso` según la dirección, con el paso que se hace en esa página y sin marcar nada como hecho. Un proceso nuevo se agrega ahí (`PROCESOS` y `PAGINAS`).
- Solo quedan sin ruta las pantallas que no son de un proceso: configuración, consulta y catálogos.

## Celular

Nada se corta, se sale de la pantalla ni se encima, a 320, 360 y 390 px. Lo resuelve la sección «Teléfono» de `traza.css`:

- **Tablas:** `ux.js` convierte toda tabla de datos (`thead` de un renglón, sin columnas unidas) en tarjetas `ux-tarjetas`, con el nombre de la columna a la izquierda y el contenido a la derecha; vale también para las que se llenan con JavaScript. Para dejar una tabla como está (un horario, por ejemplo): `data-horario`.
- **Filtros y campos:** uno por renglón, a todo el ancho. Pestañas: en varios renglones, sin deslizar.
- **Rejillas:** `minmax(min(260px,100%),1fr)`, nunca `minmax(260px,1fr)`, que se sale en pantallas angostas.
- **Avisos y eventos:** una tarjeta debajo de otra; se ven tres y «Ver las N» abre el resto.

Al revisar no basta con que la página no se desborde: hay que mirar también botones, campos y tarjetas por dentro. Y hay que **tocar**: abrir cada menú, ventanita y desplegable, y comprobar que nada lo tape (los dibujos llevan `pointer-events:none`) ni se salga de la pantalla.

## Cuidados

- `.tz-hoja` y `main` **no** llevan `transform`, `filter`, `backdrop-filter` ni `isolation`: las ventanas emergentes son `position:fixed` y quedarían atrapadas. El vidrio vive en `.tz-hoja::before`.
- Un solo `<h1>` por página: lo pone la portada. En la vista se empieza con `<h2>`.
- Hay equivalentes para menos movimiento, menos transparencia, más contraste e impresión.

**Cuadrículas con tablas dentro (2026-12-30):** una columna `1fr` crece con lo más ancho que contiene, y una tabla empuja toda la página en
celular aunque tenga su propio deslizamiento. Usa `minmax(0,1fr)` y `min-width:0`. El cronograma del protocolo (`.tit-crono`) muestra en
celular los 12 bimestres debajo de cada actividad, de seis en seis.
