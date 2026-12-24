# Plantillas de estilo de los videos conceptuales

Los videos conceptuales (sin menús ni pantallas del sitio; el primero es «¿Para qué existe Traza FI?») toman su aspecto de una
plantilla con nombre definida en `estilos.js`. El grabador la pide con `--estilo "<nombre>"`; si no se indica, usa **«estilo oscuro»**.

    python tools/tutoriales/promocionales/animacion/render.py                      borrador mudo en «estilo oscuro»
    python tools/tutoriales/promocionales/animacion/render.py --estilo claro       otra plantilla
    python tools/tutoriales/promocionales/animacion/render.py --voz <carpeta>      con la voz grabada
    python tools/tutoriales/promocionales/animacion/render.py --fotos              una imagen por escena, para revisar

## «estilo oscuro» (el elegido, 2026-12-23)

Lo eligió el Subdirector Académico después de comparar tres versiones: quiso el aspecto de la versión oscura con el texto de la
versión de letra grande. Úsalo para todo video conceptual o promocional nuevo salvo que pida otro.

| Rasgo | Valor |
|---|---|
| Fondo | Verde casi negro `#0F1611`, con un piso cuadriculado en perspectiva (`#2C3F32`) y una luz tenue al centro |
| Personas | Peones con volumen (cuerpo y cabeza sombreados) y sombra en el piso; nunca caras ni fotos |
| Trazos | Claros `#E6ECD9`; el acento, amarillo verdoso `#E3E07A`, con brillo suave; grosor ×2.7 para que se lea en proyector |
| Leyendas | Blancas, DM Sans 700, al triple del tamaño normal (204 px); una idea por escena |
| Guion en pantalla | Solo en el borrador mudo: blanco, 92 px, en una franja redondeada `#1A241D`. Con voz no se muestra |
| Márgenes | Ninguna leyenda pasa de 1640 px de ancho; si no cabe va en dos líneas o con letra menor. El grabador lo mide e informa |
| Figuras | Al 72 % y arriba, para dejarle la franja inferior al texto |
| Contenido | Conceptual: líneas, puntos, peones y hojas que ilustran lo que se dice. Sin menús, sin capturas del sitio |
| Formato | 1920 × 1080, 30 cuadros por segundo |

El volumen es sombreado sobre dibujo plano (SVG), no un modelo 3D: no hay cámara que gire ni reflejos reales.

## «estilo editorial» (2026-12-23)

Segunda plantilla, a partir de capturas que mandó el Subdirector Académico, con verde y oro institucionales en lugar del coral.

| Rasgo | Valor |
|---|---|
| Fondo | Papel crema `#F2EEE2` con una luz suave |
| Encabezado | Rótulo de la escena en letra de máquina («04 · ESTUDIANTES»), contador a la derecha y un filete debajo. Los rótulos son del video, no del estilo: `ROTULOS` en `promo.html` |
| Figuras | Planas, en verde `#2C5234` y oro `#9C8412`, dentro de una tarjeta blanca; al 60 % |
| Idea de la escena | Sello inclinado con borde de oro, en mayúsculas, sobre la esquina de la tarjeta |
| Guion | Grande (82 px, DM Sans 700) bajo la tarjeta; lo dicho en oscuro y lo que falta en gris, palabra por palabra |
| Avance | Fila de casillas: las escenas pasadas con ✓, la actual en oro |
| Márgenes | Los mismos: nada pasa de 1640 px de ancho |

## Otras plantillas

- `claro`: verde `#2C5234` y oro `#9C8412` institucionales sobre fondo claro, trazos planos (la primera versión).
- `claro texto grande`: la anterior con las leyendas al triple.
- `oscuro texto normal`: el oscuro con leyendas de tamaño normal y las figuras a todo el cuadro.

## Un estilo nuevo

Copia una entrada de `estilos.js`, ponle nombre y cambia sus valores (colores, `volumen`, `texto`, `grosor`, `escalaFiguras`,
`anchoLeyenda`, `guion`). Lo que una plantilla no puede cambiar (otra forma de dibujar a las personas, otro fondo) se agrega en
`promo.html` junto a `persona()`, `hoja()` y `fondo()`. Después: `render.py --estilo "<nombre>" --fotos` y revisar que «Márgenes»
diga «fuera: ninguno».
