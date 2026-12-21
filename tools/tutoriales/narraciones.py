"""Exporta la narración de los videos aprobados para que el Subdirector Académico la grabe con su voz (docs/TUTORIALES_VIDEO.md).

Escribe app/Modules/VozTutoriales/narraciones.json: por video, cada párrafo en el orden en que se oye (la pregunta inicial,
el título de cada tramo y el «decir» de cada paso, con sus {datos} ya puestos). La clave de cada párrafo es la misma que
usa el motor (motor.clave_voz): si el texto cambia, cambia la clave y la toma anterior deja de servir.
Después de cambiar un guion: python tools/tutoriales/narraciones.py, commit y publicar.
"""
import json
import os
import sys

import yaml

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import motor  # noqa: E402

# Orden y número de los videos aprobados (docs/TUTORIALES_VIDEO.md, «Generación limpia»); el 13 son dos videos.
VIDEOS = [
    ('1', 'alumno/reinscripcion/01_activar_tu_cuenta'),
    ('2', 'alumno/reinscripcion/02_consultar_tu_fecha_y_tu_plan'),
    ('3', 'alumno/reinscripcion/03_solicitar_altas_y_bajas'),
    ('4', 'todos/reuniones/01_convocar_una_reunion'),
    ('5', 'coordinacion/reuniones/01_convocar_varias_reuniones_con_presidente'),
    ('6', 'profesor/espacios/01_apartar_un_auditorio_o_una_sala'),
    ('7', 'todos/firmas/01_firmar_y_verificar_un_pdf'),
    ('8', 'personal/avisos/01_publicar_un_aviso_o_un_evento'),
    ('9', 'alumno/titulacion/01_titularte_con_trabajo_escrito'),
    ('10', 'alumno/titulacion/02_titularte_sin_trabajo_escrito'),
    ('11', 'posgrado_alumno/grado/01_obtener_el_grado'),
    ('12', 'profesor/titulacion/01_revisor_asesor_y_sinodal'),
    ('13-A', 'personal/titulacion/01_validar_y_cotejar_documentos'),
    ('13-B', 'personal/posgrado/01_validar_y_cotejar_documentos'),
    # Segunda tanda, pedida por el Subdirector Académico el 2026-12-21, en orden de urgencia.
    ('14', 'profesor/primeros_pasos/01_activar_tu_cuenta_y_ver_tus_oficios'),
    ('15', 'coordinacion/reinscripcion/01_revisar_altas_y_bajas'),
    ('16', 'coordinacion/titulacion/01_protocolos_y_sinodos'),
]
SALIDA = os.path.join(motor.RAIZ, 'app', 'Modules', 'VozTutoriales', 'narraciones.json')


def parrafos(ruta):
    """Lo que se dice en el video, en orden, igual que en motor.generar."""
    guion = yaml.safe_load(open(ruta, encoding='utf-8'))
    motor.completar_guion(guion, ruta)
    compuesto = 'tramos' in guion
    textos = [('Pregunta inicial', motor.pregunta_inicial(guion))]
    for parte in motor.partes_del_video(guion):
        if compuesto:
            textos.append(('Capítulo', parte['titulo_tramo'] + '.'))
        for p in parte['pasos']:
            if p.get('decir'):
                textos.append(('', motor._con_datos(p['decir'], parte['datos']).strip()))
    return guion, textos


def main():
    videos = []
    for numero, rel in VIDEOS:
        guion, textos = parrafos(os.path.join(motor.AQUI, 'guiones', rel + '.yaml'))
        videos.append({'numero': numero, 'guion': rel, 'titulo': motor.pregunta_inicial(guion),
                       'parrafos': [{'clave': motor.clave_voz(t), 'tipo': tipo, 'texto': t} for tipo, t in textos]})
    with open(SALIDA, 'w', encoding='utf-8') as f:
        json.dump({'videos': videos}, f, ensure_ascii=False, indent=1)
    print('%d videos, %d párrafos (%d distintos) → %s' % (len(videos), sum(len(v['parrafos']) for v in videos),
          len({p['clave'] for v in videos for p in v['parrafos']}), os.path.relpath(SALIDA, motor.RAIZ)))


if __name__ == '__main__':
    main()
