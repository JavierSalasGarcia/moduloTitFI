/* Plantillas de estilo para los videos conceptuales (promo.html y los que vengan). Cada una tiene nombre; el grabador la pide con
   --estilo "<nombre>". Para un estilo nuevo: copiar una entrada, cambiarle el nombre y los valores. Ver ESTILOS.md. */
window.ESTILOS = {
  /* El elegido por el Subdirector Académico el 2026-12-23: fondo oscuro, figuras con volumen y leyendas al triple. */
  'estilo oscuro': {
    descripcion: 'Fondo verde casi negro con piso cuadriculado en perspectiva, personas como peones con volumen y sombra, trazos amarillo verdoso con brillo suave, leyendas blancas muy grandes y el guion en una franja redondeada.',
    volumen: true,            // peones y hojas con sombreado, piso en perspectiva, brillo en los trazos
    texto: 3,                 // tamaño de las leyendas respecto al normal (68 px → 204 px)
    grosor: 2.7,              // multiplicador de todo trazo (pensado para proyector)
    escalaFiguras: 0.72,      // las figuras se encogen para dejar la franja inferior al texto
    anchoLeyenda: 1640,       // ninguna leyenda pasa de este ancho (140 px de margen por lado); si no cabe: dos líneas o letra menor
    guion: { tam: 92, peso: 700, color: '#FFFFFF', pildora: '#1A241D' },
    colores: { principal: '#E6ECD9', secundario: '#8FAE8B', acento: '#E3E07A', acentoSuave: '#B9B872', gris: '#3D4D42', grisFuerte: '#75877A',
      fondo: '#0F1611', alerta: '#FF9A4D', relleno: '#2B3B2F', leyenda: '#FFFFFF', piso: '#2C3F32', luz: '#3A5240' },
    tipografia: 'DM Sans (400 y 700)',
  },
  'oscuro texto normal': { volumen: true, texto: 1, grosor: 1.9, escalaFiguras: 1, anchoLeyenda: 1640, guion: { tam: 38, peso: 700, color: '#FFFFFF', pildora: '#1A241D' },
    colores: { principal: '#E6ECD9', secundario: '#8FAE8B', acento: '#E3E07A', acentoSuave: '#B9B872', gris: '#3D4D42', grisFuerte: '#75877A',
      fondo: '#0F1611', alerta: '#FF9A4D', relleno: '#2B3B2F', leyenda: '#FFFFFF', piso: '#2C3F32', luz: '#3A5240' } },
  /* Colores institucionales sobre fondo claro (verde #2C5234 y oro #9C8412). */
  'claro': { volumen: false, texto: 1, grosor: 1.9, escalaFiguras: 1, anchoLeyenda: 1640, guion: { tam: 38, peso: 400, color: '#4F5A53' },
    colores: { principal: '#2C5234', secundario: '#558766', acento: '#9C8412', acentoSuave: '#B29E52', gris: '#A9B3AC', grisFuerte: '#66726A',
      fondo: '#F5F5F2', alerta: '#B45309', relleno: '#FBF6E3', leyenda: '#2C5234' } },
  'claro texto grande': { volumen: false, texto: 3, grosor: 2.7, escalaFiguras: 0.72, anchoLeyenda: 1640, guion: { tam: 114, peso: 400, color: '#4F5A53' },
    colores: { principal: '#2C5234', secundario: '#558766', acento: '#9C8412', acentoSuave: '#B29E52', gris: '#A9B3AC', grisFuerte: '#66726A',
      fondo: '#F5F5F2', alerta: '#B45309', relleno: '#FBF6E3', leyenda: '#2C5234' } },
};
