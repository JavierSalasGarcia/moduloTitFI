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
    ('17', 'profesor/comisiones/01_postularte_a_una_comision'),
    ('18', 'profesor/comisiones/02_subir_la_evidencia_de_tu_comision'),
    ('19', 'coordinacion/comisiones/01_formar_y_cerrar_una_comision'),
    ('20', 'profesor/horario/01_capturar_tu_plan_horario'),
    ('21', 'todos/firmas/02_guardar_tu_garabato'),
    ('22', 'todos/telefono/01_traza_fi_en_tu_telefono'),
    ('23', 'todos/constancias/01_pedir_y_consultar_constancias'),
    ('24', 'profesor/posgrado/01_seguir_y_firmar_el_tramite_de_grado'),
    ('25', 'coordinacion/consejos/01_presentar_un_asunto_a_los_consejos'),
    ('26', 'personal/oficios/01_emitir_firmar_y_seguir_un_oficio'),
    ('27', 'coordinacion/acreditaciones/01_trabajar_la_acreditacion_entre_todos'),
    ('28', 'coordinacion/acreditaciones/02_revisar_el_catalogo_de_tu_carrera'),
    # Módulo Grupos, pedida por el Subdirector Académico el 2026-12-23.
    ('29', 'profesor/grupos/01_pasar_lista_con_codigo_qr'),
    ('30', 'profesor/grupos/02_justificantes_sin_pasar_lista'),
    ('31', 'profesor/grupos/03_justificantes_si_pasas_lista'),
    ('32', 'profesor/grupos/04_acuerdo_de_evaluacion'),
    # «Mis clases», pedida por el Subdirector Académico el 2026-12-23.
    ('33', 'profesor/grupos/05_planeacion_didactica'),
    ('34', 'profesor/grupos/06_evidencias_del_curso'),
    ('35', 'profesor/grupos/07_disponibilidad_proximo_semestre'),
    ('36', 'alumno/clases/01_temas_examenes_y_parciales'),
    ('37', 'personal/clases/01_administrar_las_clases'),
    # Pedida por el Subdirector Académico el 2026-12-24.
    ('38', 'personal/pagos/01_pagar_los_examenes'),
    ('39', 'profesor/firmas/01_mandar_un_pdf_a_firma'),
    # Pedida por el Subdirector Académico el 2026-12-27.
    ('40', 'profesor/pagos/01_consultar_tus_pagos_de_examenes'),
]
# Promocionales: solo voz, sin guion de pantalla. Un archivo de texto en tools/tutoriales/promocionales/: la primera línea es el
# título y cada bloque separado por una línea en blanco es un párrafo a grabar. Llevan «solo_voz» para que el manual no los tome por guía.
PROMOCIONALES = [
    ('P1', 'promocionales/01_para_que_existe_traza_fi'),
]
SALIDA = os.path.join(motor.RAIZ, 'app', 'Modules', 'VozTutoriales', 'narraciones.json')


def parrafos(ruta):
    """Lo que se dice en el video, en orden, igual que en motor.generar."""
    guion = yaml.safe_load(open(ruta, encoding='utf-8'))
    motor.completar_guion(guion, ruta)
    textos = [('Pregunta inicial', motor.pregunta_inicial(guion))]
    for parte in motor.partes_del_video(guion):
        if parte['titulo_tramo']:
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
    for numero, rel in PROMOCIONALES:
        bloques = [' '.join(b.split()) for b in open(os.path.join(motor.AQUI, rel + '.txt'), encoding='utf-8').read().split('\n\n') if b.strip()]
        videos.append({'numero': numero, 'guion': rel, 'titulo': bloques[0], 'solo_voz': True,
                       'parrafos': [{'clave': motor.clave_voz(t), 'tipo': 'Título' if i == 0 else '', 'texto': t} for i, t in enumerate(bloques)]})
    with open(SALIDA, 'w', encoding='utf-8') as f:
        json.dump({'videos': videos}, f, ensure_ascii=False, indent=1)
    print('%d videos, %d párrafos (%d distintos) → %s' % (len(videos), sum(len(v['parrafos']) for v in videos),
          len({p['clave'] for v in videos for p in v['parrafos']}), os.path.relpath(SALIDA, motor.RAIZ)))


if __name__ == '__main__':
    main()
