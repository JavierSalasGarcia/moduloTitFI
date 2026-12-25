#!/usr/bin/env python3
"""Fichas del catálogo de comisiones de acreditación para el CACEI (Marco de Referencia 2025).

Cada ficha dice, con palabras propias y a partir del manual del marco, qué pide el organismo en el criterio, qué
información de entrada se necesita y quién la entrega, qué hace cada participante y qué se entrega en cada corte.
Es contenido editable: se corrige aquí y se vuelve a generar app/Modules/Acreditaciones/catalogo/cacei-mr2025.json.
Uso: python3 tools/acreditaciones/catalogo_cacei.py
"""
import json
from pathlib import Path

def E(dato, fuente, cuando='Cada corte'):
    return {'dato': dato, 'fuente': fuente, 'cuando': cuando}

def C(ficha, para):
    return {'ficha': ficha, 'para': para}

F = {}

F['1.1'] = dict(
 pide='Un proceso de atracción, selección y admisión transparente y difundido, congruente con el perfil de ingreso y con la responsabilidad social de la institución, que se revise con sus resultados y tenga documentadas las excepciones.',
 entradas=[E('Convocatoria de ingreso, requisitos y perfil de ingreso vigentes', 'Servicios Escolares', 'Una vez al año, al publicarse'),
           E('Estadística de aspirantes, aceptados e inscritos por sexo y procedencia', 'Servicios Escolares', 'Corte de febrero'),
           E('Materiales de promoción de la carrera y quién los aprobó', 'Coordinación de la carrera y Difusión', 'Una vez al año'),
           E('Casos de excepción a los requisitos, si los hubo', 'Servicios Escolares', 'Corte de febrero')],
 responsable=['Reúne la convocatoria, los requisitos y el perfil de ingreso, y verifica que los materiales de promoción digan lo mismo que el perfil de egreso publicado.',
              'Analiza cada año la estadística de admisión y anota qué cambió respecto al año anterior.',
              'Registra como hallazgo cualquier diferencia entre el perfil de ingreso y lo que muestran los resultados de los primeros semestres.'],
 colaborador=['Ordena la estadística de aspirantes y aceptados en una tabla por cohorte.', 'Documenta cómo se capacita a quienes hacen la promoción.'],
 areas=['Servicios Escolares entrega la estadística y la normatividad de ingreso.'],
 cortes={'A': ['Materiales de promoción vigentes y su aprobación.'], 'B': ['Convocatoria y requisitos del ingreso del año.', 'Tabla de admisión por cohorte con análisis breve.', 'Excepciones documentadas o constancia de que no hubo.']},
 evidencias=['Políticas y procedimientos de admisión con el perfil de ingreso.', 'Materiales de promoción.', 'Descripción de cómo se evalúan las solicitudes y se decide.', 'Documentación de casos de excepción.'],
 coordina=[C('1.5', 'contrastar el perfil de ingreso con la reprobación de los primeros semestres'), C('7.2', 'llevar a mejora lo que se encuentre')],
 resultado='Proceso de admisión documentado y un análisis anual de sus resultados con al menos una acción derivada.')

F['1.2'] = dict(
 pide='Que exista y opere un proceso para revalidar, dar equivalencia y reconocer créditos de otras instituciones, programas o intercambios, y que su información esté al alcance de quien la necesite.',
 entradas=[E('Normatividad universitaria de revalidación, equivalencia y movilidad', 'Servicios Escolares', 'Una vez; se actualiza si cambia'),
           E('Casos atendidos en el año (revalidaciones, equivalencias, movilidad)', 'Servicios Escolares', 'Corte de febrero')],
 responsable=['Verifica que la normatividad esté publicada y con enlace vigente.', 'Reúne dos o tres casos reales del año, sin datos personales, que muestren que el proceso se aplica.'],
 colaborador=['Prepara la relación anual de casos por tipo.'],
 areas=['Servicios Escolares entrega la relación de casos y los dictámenes.'],
 cortes={'A': [], 'B': ['Normatividad publicada (enlace o documento).', 'Relación anual de casos y muestra de dictámenes sin datos personales.']},
 evidencias=['Documentos normativos publicados y difundidos.', 'Evidencia de que el proceso se cumple al aplicarse.'],
 coordina=[C('2.4', 'mostrar la movilidad como estrategia de flexibilidad')],
 resultado='Normatividad localizable y casos del año que prueban su aplicación.')

F['1.3'] = dict(
 pide='Procedimientos formales para proteger la privacidad de la información de los estudiantes conforme a la legislación de datos personales, y capacitación del personal que la maneja.',
 entradas=[E('Aviso de privacidad y procedimientos de protección de datos', 'Planeación o la instancia de transparencia', 'Una vez; se actualiza si cambia'),
           E('Constancias de capacitación del personal académico y administrativo en datos personales', 'Subdirección Administrativa', 'Corte de febrero')],
 responsable=['Reúne el aviso de privacidad y los procedimientos vigentes.', 'Lleva la lista de quienes tienen acceso a datos de estudiantes y de su capacitación.'],
 colaborador=['Integra las constancias de capacitación del año.'],
 areas=['Servicios Escolares describe cómo resguarda los expedientes.'],
 cortes={'A': [], 'B': ['Procedimientos vigentes.', 'Relación de capacitación del año.']},
 evidencias=['Descripción de los procedimientos de protección de la privacidad.', 'Programas y actividades de capacitación del personal.'],
 coordina=[C('1.5', 'compartir las medidas de seguridad de la información escolar')],
 resultado='Procedimientos vigentes y capacitación del año documentada.')

F['1.4'] = dict(
 pide='Declaraciones públicas sobre integridad académica, normatividad aplicable, difusión del comportamiento ético y mecanismos para prevenir, detectar y sancionar faltas. La verificación de identidad en cursos a distancia solo aplica si la carrera los ofrece.',
 entradas=[E('Código de ética y normatividad de integridad académica', 'Planeación o la Defensoría universitaria', 'Una vez; se actualiza si cambia'),
           E('Actividades de difusión del semestre (curso de inducción, pláticas)', 'Coordinación de la carrera', 'Cada corte'),
           E('Uso de herramientas de detección de similitud y casos atendidos', 'Titulación y academias', 'Corte de febrero')],
 responsable=['Mantiene el expediente de normatividad y su difusión.', 'Documenta cada semestre las actividades de fomento del comportamiento ético, con lista de asistencia o programa.', 'Reporta, sin nombres, los casos de faltas y cómo se resolvieron.'],
 colaborador=['Reúne programas y fotografías del curso de inducción.', 'Documenta qué herramienta de similitud se usa y en qué trámites.'],
 areas=['Titulación informa el uso de detección de similitud en trabajos escritos.'],
 cortes={'A': ['Actividades de difusión del semestre.'], 'B': ['Actividades de difusión del semestre.', 'Reporte anual de casos y sanciones, sin datos personales.', 'Evidencia de uso de herramientas de detección.']},
 evidencias=['Código de ética y su difusión.', 'Normatividad de integridad académica.', 'Programas de sensibilización.', 'Uso de herramientas tecnológicas de detección.', 'Mecanismos de prevención y sanciones proporcionales.'],
 coordina=[C('1.8', 'compartir la normatividad de comportamiento y las actividades de inducción')],
 resultado='Difusión documentada en los dos semestres y reporte anual de casos.')

F['1.5'] = dict(
 pide='Seguimiento continuo del desempeño de los estudiantes por cohorte, con índices como reprobación, rezago, retención, abandono, eficiencia terminal y titulación, para al menos las tres últimas cohortes, y acciones derivadas del análisis. También pide resguardar la información escolar.',
 entradas=[E('Índices por cohorte: reprobación, rezago, retención, abandono, eficiencia terminal y titulación', 'Servicios Escolares', 'Cada corte, un mes después del cierre de calificaciones'),
           E('Reprobación por unidad de aprendizaje y por grupo', 'Servicios Escolares', 'Cada corte'),
           E('Resultados de exámenes integradores de egreso, si se aplican', 'Titulación', 'Corte de febrero'),
           E('Medidas de respaldo y seguridad de la información escolar', 'Servicios Escolares', 'Una vez; se actualiza si cambia')],
 responsable=['Convierte los datos de Servicios Escolares en una tabla por cohorte que conserve las tres últimas generaciones.', 'Presenta el análisis del semestre a las academias y anota los acuerdos.', 'Registra como hallazgo cada índice que empeore o no alcance su meta.', 'Da seguimiento a las estrategias acordadas y reporta su resultado en el corte siguiente.'],
 colaborador=['Calcula y grafica los índices del semestre.', 'Identifica las cinco unidades de aprendizaje con mayor reprobación.'],
 areas=['Servicios Escolares entrega los datos un mes después del cierre del semestre.', 'Tutoría académica recibe la lista de unidades con mayor reprobación.'],
 cortes={'A': ['Tabla de índices por cohorte del periodo febrero a julio.', 'Análisis con las academias y acuerdos.'], 'B': ['Tabla de índices por cohorte del periodo agosto a enero.', 'Análisis con las academias y acuerdos.', 'Resultado de las estrategias aplicadas en el año.']},
 evidencias=['Políticas de gobernanza y seguridad de la información de estudiantes.', 'Análisis del desempeño por cohorte para al menos tres generaciones.', 'Estrategias derivadas del análisis y sus resultados.', 'Capacitación del personal sobre confidencialidad.'],
 coordina=[C('1.6', 'dirigir tutoría y asesoría a las unidades con mayor reprobación'), C('1.7', 'compartir la eficiencia de titulación'), C('7.2', 'aportar los índices de rendimiento escolar al proceso de mejora')],
 resultado='Serie de índices al día para tres cohortes y al menos una estrategia con resultado medido.')

F['1.6'] = dict(
 pide='Programas de tutoría, asesoría académica y servicios médicos y psicológicos que operen, cuyos resultados se analicen periódicamente y se usen para mejorar la retención, la reprobación y la eficiencia terminal.',
 entradas=[E('Reporte del programa de tutoría: tutores, tutorados atendidos y canalizaciones', 'Tutoría académica', 'Cada corte'),
           E('Asesorías académicas impartidas por unidad de aprendizaje', 'Academias y tutoría', 'Cada corte'),
           E('Estadística de uso de servicios médicos y psicológicos por estudiantes de la carrera', 'El área que presta el servicio', 'Corte de febrero'),
           E('Lista de tutores y asesores con su formación y capacitación', 'Tutoría académica', 'Corte de febrero')],
 responsable=['Integra el reporte semestral de tutoría y asesoría de la carrera.', 'Cruza la atención con los índices de la ficha 1.5 para ver si las unidades con más reprobación recibieron asesoría.', 'Propone ajustes al programa cuando no hay efecto.'],
 colaborador=['Reúne una muestra de fichas de tutoría, sin datos personales.', 'Lleva la relación de capacitación de tutores.'],
 areas=['Tutoría académica entrega el reporte por cohorte.'],
 cortes={'A': ['Reporte de tutoría y asesoría del semestre.'], 'B': ['Reporte de tutoría y asesoría del semestre.', 'Análisis anual del efecto en retención y reprobación.', 'Relación de tutores con su capacitación.', 'Estadística de servicios médicos y psicológicos.']},
 evidencias=['Descripción del programa de tutorías y análisis de sus resultados.', 'Muestra de registros y reportes por cohorte.', 'Descripción del programa de asesorías y su efecto.', 'Servicios médicos y psicológicos con estadística de uso.', 'Lista de quienes dan asesoría y tutoría.'],
 coordina=[C('1.5', 'recibir los índices por cohorte y las unidades críticas'), C('7.2', 'registrar los ajustes al programa como acciones de mejora')],
 resultado='Dos reportes semestrales y un análisis anual que relacione la atención con los índices.')

F['1.7'] = dict(
 pide='Un proceso de egreso y titulación claro y difundido, que incluya el servicio social, con análisis de la eficacia de las opciones de titulación y estrategias para mejorar la eficiencia terminal y de titulación.',
 entradas=[E('Titulados por opción y por cohorte', 'Titulación (Traza FI ya lo registra)', 'Cada corte'),
           E('Normatividad de titulación y medios de difusión', 'Titulación', 'Una vez; se actualiza si cambia'),
           E('Cumplimiento y tipo de actividades de servicio social', 'Extensión y Vinculación', 'Corte de febrero')],
 responsable=['Analiza cada semestre cuántos se titulan por cada opción y cuánto tardan.', 'Documenta la difusión del proceso hacia los estudiantes de últimos semestres.', 'Propone estrategias cuando una cohorte se rezaga en titulación.'],
 colaborador=['Prepara la tabla de titulados por opción.', 'Describe dos o tres proyectos de servicio social con impacto social.'],
 areas=['Titulación entrega la estadística.', 'Extensión y Vinculación entrega el reporte de servicio social.'],
 cortes={'A': ['Titulados por opción del semestre.'], 'B': ['Titulados por opción del semestre.', 'Análisis anual de eficacia de las opciones.', 'Reporte de servicio social y buenas prácticas.']},
 evidencias=['Normatividad de egreso y titulación con su difusión.', 'Análisis de eficacia de las opciones de titulación.', 'Verificación del cumplimiento del servicio social.', 'Análisis de las actividades de servicio social y buenas prácticas.'],
 coordina=[C('1.5', 'aportar la eficiencia de titulación a los índices por cohorte'), C('3.2', 'compartir el contacto con egresados recientes')],
 resultado='Análisis anual por opción de titulación y al menos una estrategia aplicada.')

F['1.8'] = dict(
 pide='Normatividad para promover comportamientos apropiados en la comunidad, con programas de equidad social, equidad de género e inclusión, protocolos de actuación y estadística de su aplicación.',
 entradas=[E('Normatividad y protocolos universitarios de actuación', 'La instancia universitaria de género o la Defensoría', 'Una vez; se actualiza si cambia'),
           E('Actividades de equidad e inclusión realizadas con estudiantes de la carrera', 'Coordinación de la carrera y Difusión', 'Cada corte'),
           E('Estadística de aplicación de los protocolos, sin datos personales', 'La instancia que los aplica', 'Corte de febrero')],
 responsable=['Mantiene el expediente de normatividad y protocolos.', 'Documenta las actividades del semestre con programa y asistencia.', 'Solicita la estadística anual de aplicación.'],
 colaborador=['Reúne la evidencia de cada actividad.'],
 areas=['Difusión Cultural informa las actividades realizadas.'],
 cortes={'A': ['Actividades del semestre.'], 'B': ['Actividades del semestre.', 'Estadística anual de aplicación de protocolos.']},
 evidencias=['Normatividad de comportamientos apropiados.', 'Programas de fomento a la equidad e inclusión y sus resultados.', 'Protocolos de manejo de situaciones.', 'Estadísticas de aplicación.'],
 coordina=[C('1.4', 'compartir la difusión del código de ética')],
 resultado='Actividades documentadas en los dos semestres y estadística anual.')

F['2.1'] = dict(
 pide='Que el plan de estudios cumpla las horas mínimas bajo conducción de un académico en cada eje: ciencias básicas 700, ciencias de la ingeniería 500, ingeniería aplicada y diseño 700 en conjunto (al menos 250 cada una), ciencias sociales y humanidades 200, económico administrativas 200 y cursos complementarios 100. Se reporta con las cédulas 2.1.1 (una por curso) y 2.1.2 (horas por eje).',
 entradas=[E('Programa vigente de cada unidad de aprendizaje', 'Academias', 'Una vez; se actualiza cuando cambia el programa'),
           E('Mapa curricular oficial y su registro', 'Coordinación de la carrera', 'Una vez'),
           E('Horas por curso y su clasificación por eje', 'Academias, con el proyecto curricular', 'Una vez; se revisa cada año'),
           E('Aportación de cada curso a los atributos de egreso', 'Responsable de la ficha 4.2', 'Una vez; se revisa cada año')],
 responsable=['Reparte las cédulas 2.1.1 por área curricular y fija la fecha de entrega.', 'Revisa que cada cédula tenga objetivos, contenido, horas por tipo, bibliografía y aportación a los atributos.', 'Verifica en la cédula 2.1.2 que cada eje alcance su mínimo de horas.', 'Redacta el análisis de fortalezas y debilidades del plan.'],
 colaborador=['Llena la cédula 2.1.1 de los cursos de su área curricular.', 'Captura en la cédula 2.1.2 las horas de sus cursos en el eje que corresponde.'],
 areas=['Las academias entregan los programas vigentes.'],
 cortes={'A': ['Cédulas 2.1.1 de los cursos impartidos en el semestre, si cambió su programa.'], 'B': ['Cédulas 2.1.1 completas y revisadas.', 'Cédula 2.1.2 con los totales por eje.', 'Análisis de congruencia con los ejes y de fortalezas y debilidades.']},
 evidencias=['Análisis de congruencia con los seis ejes y horas por eje, con las cédulas 2.1.1 y 2.1.2.', 'Mapa curricular oficial registrado.', 'Análisis de fortalezas y debilidades de los programas de curso.', 'Análisis de la consistencia de los contenidos con atributos y objetivos.'],
 cedulas=['2.1.1', '2.1.2'],
 coordina=[C('4.2', 'usar el mismo mapa de cursos contra atributos de egreso'), C('8.2', 'compartir los contenidos disciplinares'), C('5.5', 'documentar a las academias que revisan los programas')],
 resultado='Todas las cédulas 2.1.1 vigentes y la cédula 2.1.2 con los mínimos por eje verificados.')

F['2.2'] = dict(
 pide='Que el plan prepare a los estudiantes para identificar, formular y resolver problemas de ingeniería complejos, y que la carrera sepa cuáles características de esos problemas están presentes en lo que plantea a sus estudiantes.',
 entradas=[E('Cursos y actividades donde se resuelven problemas complejos', 'Academias de ingeniería aplicada y diseño', 'Una vez; se revisa cada año'),
           E('Enunciados de problemas o proyectos y trabajos de estudiantes', 'Docentes de esos cursos', 'Cada corte'),
           E('Características de los problemas complejos según el marco', 'Manual del marco, tabla 4.2', 'Una vez')],
 responsable=['Identifica con las academias qué actividades cumplen las características de problema complejo.', 'Pide a cada docente el enunciado y una muestra de trabajos por semestre.', 'Redacta por qué esas actividades abordan problemas complejos en la disciplina.'],
 colaborador=['Clasifica cada actividad contra las características del marco.', 'Reúne la muestra de trabajos, sin datos personales.'],
 areas=[],
 cortes={'A': ['Enunciados y muestra de trabajos del semestre.'], 'B': ['Enunciados y muestra de trabajos del semestre.', 'Relación de actividades con las características que cubre cada una.', 'Argumentación actualizada.']},
 evidencias=['Descripción de las actividades formativas que preparan para problemas complejos.', 'Actividades con incertidumbre e información incompleta.', 'Actividades donde se desarrollan modelos desde principios básicos.', 'Argumentación de por qué son problemas complejos en el área.'],
 coordina=[C('2.3', 'compartir el curso integrador como caso principal'), C('4.2', 'usar los mismos trabajos como evidencia de atributos')],
 resultado='Relación de actividades clasificadas y muestra de trabajos de los dos semestres.')

F['2.3'] = dict(
 pide='Una experiencia de diseño relevante, como un curso integrador, apoyada en los cursos previos y que incorpore normas de ingeniería y varias restricciones realistas.',
 entradas=[E('Programa del curso o cursos integradores', 'Docentes del curso', 'Una vez; se revisa cada año'),
           E('Proyectos realizados: enunciado, normas aplicadas y restricciones consideradas', 'Docentes del curso', 'Cada corte'),
           E('Productos de los estudiantes y su evaluación', 'Docentes del curso', 'Cada corte')],
 responsable=['Documenta cada semestre los proyectos de diseño con sus normas y restricciones.', 'Selecciona una muestra de productos con su rúbrica aplicada.', 'Verifica que los proyectos incluyan problemas complejos.'],
 colaborador=['Reúne los productos y las rúbricas del semestre.'],
 areas=[],
 cortes={'A': ['Proyectos del semestre y muestra de productos.'], 'B': ['Proyectos del semestre y muestra de productos.', 'Descripción actualizada de la experiencia de diseño.']},
 evidencias=['Descripción de las actividades de diseño que preparan para la práctica profesional.', 'Muestra de productos del aprendizaje que demuestran el criterio.'],
 coordina=[C('2.2', 'identificar los problemas complejos del curso integrador'), C('4.2', 'valorar atributos de egreso con los mismos productos')],
 resultado='Proyectos de diseño documentados en cada semestre, con normas y restricciones explícitas.')

F['2.4'] = dict(
 pide='Al menos tres estrategias de flexibilidad curricular que respondan a las necesidades de formación, por ejemplo optativas, cursos en otros espacios de la universidad o en otras instituciones y distintas modalidades.',
 entradas=[E('Estructura curricular: seriación, optativas y trayectorias posibles', 'Coordinación de la carrera', 'Una vez; se actualiza si cambia'),
           E('Estudiantes en movilidad y cursos tomados fuera de la carrera', 'Servicios Escolares', 'Corte de febrero'),
           E('Optativas ofertadas y su demanda', 'Coordinación de la carrera', 'Cada corte')],
 responsable=['Describe las estrategias de flexibilidad vigentes y cómo se verifica que se cumplan.', 'Lleva el registro de optativas ofertadas y de movilidad.'],
 colaborador=['Prepara la tabla de optativas y movilidad del año.'],
 areas=['Servicios Escolares entrega los datos de movilidad.'],
 cortes={'A': ['Optativas ofertadas en el semestre.'], 'B': ['Optativas ofertadas en el semestre.', 'Movilidad del año.', 'Descripción vigente de la estructura curricular.']},
 evidencias=['Descripción de la estructura curricular con sus trayectorias y el proceso para verificar su cumplimiento.'],
 coordina=[C('1.2', 'usar los casos de equivalencia y movilidad')],
 resultado='Tres estrategias de flexibilidad descritas y con datos de uso del año.')

F['3.1'] = dict(
 pide='Objetivos educacionales definidos como logros esperados de los egresados a cinco años, congruentes con las misiones de la institución, la Facultad y la carrera, definidos con participación de los grupos de interés, difundidos y revisados periódicamente.',
 entradas=[E('Objetivos educacionales vigentes y dónde están publicados', 'Coordinación de la carrera', 'Una vez; se actualiza si cambian'),
           E('Misión institucional, de la Facultad y de la carrera', 'Planeación', 'Una vez'),
           E('Minutas con grupos de interés donde se revisaron los objetivos', 'Responsable de la ficha 7.1', 'Corte de febrero'),
           E('Actividades de difusión hacia estudiantes, profesores y externos', 'Coordinación de la carrera y Difusión', 'Cada corte')],
 responsable=['Verifica que los objetivos estén publicados y sean fáciles de encontrar.', 'Redacta la congruencia de cada objetivo con las tres misiones.', 'Lleva a revisión con los grupos de interés, al menos una vez al año, la vigencia de los objetivos.', 'Define los criterios de desempeño e indicadores de cada objetivo con la ficha 3.2.'],
 colaborador=['Documenta cada actividad de difusión.', 'Registra qué propuestas de los grupos de interés se incorporaron.'],
 areas=[],
 cortes={'A': ['Difusión del semestre.'], 'B': ['Difusión del semestre.', 'Minuta de revisión anual con grupos de interés.', 'Documento de congruencia con las misiones, si hubo cambios.']},
 evidencias=['Publicación accesible de los objetivos.', 'Actividades de difusión internas y externas.', 'Coherencia con las misiones.', 'Propuestas de los grupos de interés y cómo se consideraron.', 'Criterios de desempeño e indicadores de cada objetivo.'],
 coordina=[C('7.1', 'convocar a los representantes de los grupos de interés'), C('3.2', 'acordar criterios de desempeño e indicadores'), C('4.1', 'mantener la relación entre atributos y objetivos')],
 resultado='Objetivos publicados, difundidos en ambos semestres y revisados una vez con grupos de interés.')

F['3.2'] = dict(
 pide='Un proceso formal y periódico para valorar el logro de los objetivos educacionales, con criterios de desempeño, indicadores y metas, resultados de al menos un ciclo y su análisis colegiado con los grupos de interés. Se reporta en la cédula 3.2.1, una por objetivo.',
 entradas=[E('Encuesta de seguimiento de egresados con cinco años o más de egreso', 'Extensión y Vinculación', 'Una vez al año'),
           E('Encuesta a empleadores', 'Extensión y Vinculación', 'Una vez al año'),
           E('Criterios de desempeño, indicadores y metas de cada objetivo', 'Responsable de la ficha 3.1', 'Una vez; se revisa cada año'),
           E('Padrón de egresados con datos de contacto', 'Servicios Escolares y Titulación', 'Una vez al año')],
 responsable=['Mantiene el plan de valoración: qué instrumento mide cada indicador, cuándo y quién lo aplica.', 'Coordina la aplicación anual de las encuestas y calcula el resultado de cada indicador contra su meta.', 'Convoca la reunión de análisis con profesores y representantes de los grupos de interés.', 'Llena la cédula 3.2.1 de cada objetivo y registra los hallazgos para la ficha 7.2.'],
 colaborador=['Procesa las encuestas y prepara las tablas por indicador.', 'Captura en la cédula 3.2.1 herramienta, reactivo, periodo, resultado y meta.'],
 areas=['Extensión y Vinculación aplica las encuestas de egresados y empleadores.'],
 cortes={'A': ['Plan de valoración vigente e instrumentos.', 'Avance de aplicación de encuestas.'], 'B': ['Resultados por indicador contra meta.', 'Cédulas 3.2.1 actualizadas.', 'Minuta de la reunión de análisis con acuerdos.']},
 evidencias=['Estructura organizacional que sostiene la medición.', 'Plan de valoración de los objetivos.', 'Instrumentos de valoración para cada objetivo.', 'Resultados del logro de todos los objetivos en al menos un ciclo.', 'Análisis colegiado y minutas con acuerdos y acciones de mejora.'],
 cedulas=['3.2.1'],
 coordina=[C('3.1', 'recibir los criterios de desempeño e indicadores'), C('7.1', 'contar con los representantes de los grupos de interés'), C('7.2', 'convertir los resultados en hallazgos y acciones')],
 resultado='Un ciclo anual de valoración completo para todos los objetivos, con su análisis colegiado.')

F['4.1'] = dict(
 pide='Atributos de egreso definidos, publicados y difundidos, equivalentes a los atributos mínimos del organismo (cédula 4.1.b) y que contribuyan al logro de los objetivos educacionales (cédula 4.1.c).',
 entradas=[E('Atributos de egreso vigentes y dónde están publicados', 'Coordinación de la carrera', 'Una vez; se actualiza si cambian'),
           E('Atributos mínimos del organismo', 'Manual del marco, tabla 4.1', 'Una vez'),
           E('Objetivos educacionales vigentes', 'Responsable de la ficha 3.1', 'Una vez'),
           E('Actividades de difusión de los atributos', 'Coordinación de la carrera y docentes', 'Cada corte')],
 responsable=['Llena la cédula 4.1.b justificando la equivalencia de cada atributo con los del organismo.', 'Llena la cédula 4.1.c explicando cómo cada atributo aporta a los objetivos.', 'Asegura que los atributos estén publicados y que los docentes los presenten al inicio de sus cursos.'],
 colaborador=['Documenta la difusión de cada semestre: carteles, página, encuadre de cursos.'],
 areas=[],
 cortes={'A': ['Difusión del semestre.'], 'B': ['Difusión del semestre.', 'Cédulas 4.1.b y 4.1.c vigentes.']},
 evidencias=['Publicación accesible de los atributos.', 'Actividades de difusión internas y externas.', 'Argumentación de la equivalencia con los atributos del organismo, con la cédula 4.1.b.', 'Explicación de cómo contribuyen a los objetivos, con la cédula 4.1.c.'],
 cedulas=['4.1.b', '4.1.c'],
 coordina=[C('3.1', 'mantener congruentes atributos y objetivos'), C('4.2', 'entregar los atributos que se van a valorar')],
 resultado='Cédulas 4.1.b y 4.1.c vigentes y difusión documentada en ambos semestres.')

F['4.2'] = dict(
 pide='Un proceso continuo de valoración de los atributos de egreso basado en trabajo académico de los estudiantes: estructura que lo sostenga, mapa de cursos contra atributos (cédula 4.2.1), criterios de desempeño e indicadores por atributo y herramientas de valoración por curso (cédula 4.2.2, una por atributo).',
 entradas=[E('Mapa de cursos contra atributos y nivel de aportación', 'Academias', 'Una vez; se revisa cada año'),
           E('Criterios de desempeño e indicadores de cada atributo', 'Comité de atributos de egreso', 'Una vez; se revisa cada año'),
           E('Rúbrica o instrumento aplicado en cada curso que valora', 'Docente del curso', 'Cada corte'),
           E('Resultados por indicador y grupo, con muestra de trabajos de cada nivel de desempeño', 'Docente del curso', 'Cada corte, al cierre de calificaciones'),
           E('Calificaciones del curso para contrastar', 'Servicios Escolares', 'Cada corte')],
 responsable=['Publica al inicio del semestre qué cursos valoran qué atributo, con qué instrumento y quién reporta.', 'Recoge de cada docente el resultado y la muestra de trabajos al cierre del semestre.', 'Verifica que cada atributo se valore en más de un curso y que ninguno dependa de un solo grupo.', 'Mantiene las cédulas 4.2.1 y 4.2.2 y convoca la reunión de análisis.'],
 colaborador=['A cargo de un atributo: reúne los resultados de sus cursos y llena su cédula 4.2.2.', 'Revisa que la rúbrica distinga niveles de desempeño y que haya al menos un trabajo por nivel.', 'A cargo del mapa: actualiza la cédula 4.2.1 cuando cambia un programa.'],
 areas=['Los docentes de los cursos que valoran entregan instrumento, resultados y muestra.'],
 cortes={'A': ['Resultados por indicador de los cursos del semestre, con muestra de trabajos.', 'Cédulas 4.2.2 actualizadas con el periodo.'], 'B': ['Resultados por indicador de los cursos del semestre, con muestra de trabajos.', 'Cédulas 4.2.1 y 4.2.2 actualizadas.', 'Plan de valoración del año siguiente.']},
 evidencias=['Estructura organizacional que sostiene la medición.', 'Participación de los profesores: actas, reportes y trabajos valorados.', 'Mapa de cursos contra atributos (cédula 4.2.1) y mapa por atributo.', 'Criterios de desempeño e indicadores (cédula 4.2.2).', 'Herramientas de valoración por curso.', 'Muestra de trabajos valorados.', 'Plan de valoración por curso para cada ciclo.'],
 cedulas=['4.2.1', '4.2.2'],
 coordina=[C('4.3', 'entregar los resultados para su análisis colegiado'), C('2.1', 'compartir el mapa de cursos'), C('2.3', 'usar los productos del curso integrador'), C('7.2', 'llevar los atributos por debajo de la meta al plan de mejora')],
 resultado='Todos los atributos valorados en el año con evidencia de trabajos y sus cédulas al día.')

F['4.3'] = dict(
 pide='Resultados documentados de la valoración de todos los atributos en al menos un ciclo, que muestren que los egresados los logran, y su análisis colegiado en cada ciclo.',
 entradas=[E('Resultados por atributo, criterio de desempeño e indicador', 'Responsable de la ficha 4.2', 'Cada corte'),
           E('Metas de logro de cada atributo', 'Comité de atributos de egreso', 'Una vez; se revisa cada año'),
           E('Asistencia y acuerdos de la reunión de análisis', 'Coordinación de la carrera', 'Cada corte')],
 responsable=['Consolida los resultados en una tabla por atributo contra su meta.', 'Conduce la reunión de análisis con profesores y dirección de la carrera.', 'Redacta el reporte de logro y señala los atributos que no alcanzan la meta.', 'Entrega los hallazgos a la ficha 7.2.'],
 colaborador=['Prepara tablas y gráficas de tendencia por atributo.', 'Levanta la minuta de la reunión.'],
 areas=[],
 cortes={'A': ['Tabla de logro por atributo del semestre.', 'Minuta de análisis.'], 'B': ['Tabla de logro por atributo del semestre y acumulada del año.', 'Minuta de análisis.', 'Reporte anual de logro de atributos.']},
 evidencias=['Resultados de todos los atributos en al menos un ciclo.', 'Análisis colegiado de los resultados como insumo de mejora.', 'Participación de profesores y dirección en el análisis.'],
 coordina=[C('4.2', 'recibir los resultados'), C('7.2', 'registrar los hallazgos y dar seguimiento a las acciones')],
 resultado='Reporte anual de logro de todos los atributos con su análisis colegiado.')

F['5.1'] = dict(
 pide='Que la planta académica, en conjunto, tenga la formación, diversidad, experiencia docente y de diseño, productividad, vinculación profesional y compromiso con la carrera adecuados. Se reporta con la cédula 5.1.0 (currículum sintético por profesor) y la 5.1.1 (resumen de la planta).',
 entradas=[E('Planta docente que impartió en la carrera en el año', 'Coordinación de la carrera, con el plan horario', 'Cada corte'),
           E('Currículum de cada profesor: formación, capacitación, productos y experiencia profesional', 'Cada profesor', 'Una vez al año'),
           E('Edad, antigüedad, tipo de contratación y dedicación', 'Subdirección Administrativa', 'Una vez al año'),
           E('Resultados de la evaluación docente', 'Responsable de la ficha 5.4', 'Cada corte')],
 responsable=['Pide a cada profesor su cédula 5.1.0 actualizada y la revisa: máximo tres cuartillas y datos de los últimos cinco años.', 'Integra la cédula 5.1.1 con toda la planta.', 'Analiza el equilibrio de edad, antigüedad y origen de los grados académicos.'],
 colaborador=['Da seguimiento a los profesores que faltan de entregar.', 'Captura la cédula 5.1.1.'],
 areas=['Subdirección Administrativa entrega los datos de contratación.'],
 cortes={'A': ['Lista de la planta del semestre.'], 'B': ['Cédulas 5.1.0 actualizadas de toda la planta.', 'Cédula 5.1.1 completa.', 'Análisis del perfil de la planta.']},
 evidencias=['Cédula 5.1.0 de cada integrante con sus características académicas y profesionales.', 'Cédula 5.1.1 con antigüedad y edad.'],
 cedulas=['5.1.0', '5.1.1'],
 coordina=[C('5.2', 'usar la misma tabla de la planta'), C('5.4', 'recibir evaluación y capacitación docente')],
 resultado='Cédulas 5.1.0 de toda la planta y cédula 5.1.1 actualizadas una vez al año.')

F['5.2'] = dict(
 pide='Personal académico suficiente y pertinente para atender todas las áreas curriculares, con las competencias académicas, profesionales y didácticas que su categoría requiere.',
 entradas=[E('Matrícula por semestre y grupos abiertos', 'Servicios Escolares', 'Cada corte'),
           E('Profesores por área curricular y horas frente a grupo', 'Coordinación de la carrera, con el plan horario', 'Cada corte'),
           E('Formación y experiencia de la planta', 'Responsable de la ficha 5.1', 'Una vez al año')],
 responsable=['Calcula la relación de estudiantes por profesor y por área curricular.', 'Señala las áreas curriculares con un solo profesor o sin perfil afín.', 'Redacta el análisis anual de suficiencia y pertinencia.'],
 colaborador=['Prepara la tabla de cursos, grupos y profesores del semestre.'],
 areas=['Servicios Escolares entrega la matrícula.'],
 cortes={'A': ['Tabla de cursos, grupos y profesores del semestre.'], 'B': ['Tabla de cursos, grupos y profesores del semestre.', 'Análisis anual de suficiencia y pertinencia.']},
 evidencias=['Análisis de suficiencia con estadística de población atendida y resumen de la planta.', 'Análisis de pertinencia con formación y experiencia de los profesores.'],
 coordina=[C('5.1', 'recibir el resumen de la planta'), C('6.3', 'sustentar necesidades de contratación')],
 resultado='Análisis anual que identifique áreas curriculares en riesgo.')

F['5.3'] = dict(
 pide='Que las actividades sustantivas (docencia, investigación, tutoría, gestión) se distribuyan adecuadamente entre los profesores a cargo de la carrera, con un procedimiento para verificarlas y evaluar sus resultados.',
 entradas=[E('Programa de actividades de cada profesor de tiempo completo', 'Cada profesor', 'Cada corte, al inicio del semestre'),
           E('Informe de actividades de cada profesor de tiempo completo', 'Cada profesor', 'Cada corte, al cierre del semestre'),
           E('Procedimiento institucional de verificación', 'Subdirección Académica', 'Una vez')],
 responsable=['Reúne programas e informes semestrales de los profesores de tiempo completo.', 'Elabora la tabla de distribución de horas por tipo de actividad y por eje del plan.', 'Señala desequilibrios, por ejemplo docencia concentrada en pocos profesores.'],
 colaborador=['Captura la tabla de distribución.'],
 areas=[],
 cortes={'A': ['Programas e informes del semestre.', 'Tabla de distribución.'], 'B': ['Programas e informes del semestre.', 'Tabla de distribución y análisis anual.']},
 evidencias=['Documento con las actividades sustantivas de los profesores por eje del plan.', 'Procedimiento para verificarlas y evidencia de cómo se evalúan sus resultados.'],
 coordina=[C('5.1', 'compartir la planta'), C('1.6', 'contar las horas de tutoría')],
 resultado='Distribución documentada en ambos semestres con su análisis.')

F['5.4'] = dict(
 pide='Un sistema integral y continuo de evaluación de los académicos, con participación de estudiantes, pares y autoridades, vinculado a decisiones de desarrollo docente y profesional, con retroalimentación al profesor.',
 entradas=[E('Resultados de la evaluación docente por estudiantes', 'Subdirección Académica', 'Cada corte'),
           E('Evaluación por pares o por la academia', 'Academias', 'Corte de febrero'),
           E('Cursos de formación docente y disciplinar tomados por la planta', 'Educación Continua y cada profesor', 'Cada corte'),
           E('Programa anual de desarrollo del personal académico', 'Subdirección Académica', 'Una vez al año')],
 responsable=['Integra los resultados de evaluación del semestre a nivel carrera, sin exhibir nombres.', 'Documenta cómo se retroalimentó a los profesores.', 'Relaciona los resultados con los cursos de formación ofrecidos y tomados.'],
 colaborador=['Lleva el registro de capacitación docente y disciplinar por profesor.'],
 areas=['Educación Continua entrega la relación de cursos y asistentes.'],
 cortes={'A': ['Resultados de evaluación del semestre.', 'Capacitación tomada.'], 'B': ['Resultados de evaluación del semestre.', 'Capacitación tomada.', 'Programa anual de desarrollo y análisis de su relación con la evaluación.']},
 evidencias=['Sistema integral de evaluación, sus instrumentos y un reporte de muestra.', 'Programa anual de desarrollo con análisis del impacto de la evaluación.', 'Políticas del programa y su difusión.'],
 coordina=[C('5.1', 'actualizar la capacitación en la cédula 5.1.0'), C('7.2', 'registrar las acciones de formación como mejora')],
 resultado='Evaluación de ambos semestres analizada y ligada al programa de desarrollo.')

F['5.5'] = dict(
 pide='Instancias colegiadas de profesores que, de manera habitual y junto con la autoridad, decidan sobre creación, modificación y evaluación de cursos y sobre la definición y revisión de atributos y objetivos, con registro de reuniones y efecto en la carrera.',
 entradas=[E('Actas y agendas de academias y áreas curriculares', 'Presidentes de academia', 'Cada corte'),
           E('Acuerdos de los Consejos que afectan a la carrera', 'Subdirección Académica (Traza FI ya los registra)', 'Cada corte'),
           E('Integración y vigencia de cada instancia', 'Coordinación de la carrera', 'Una vez al año')],
 responsable=['Reúne las actas del semestre y extrae los acuerdos sobre cursos, atributos y objetivos.', 'Da seguimiento a los acuerdos y anota cuáles se cumplieron y qué efecto tuvieron.'],
 colaborador=['Lleva el índice de actas por instancia y fecha.'],
 areas=[],
 cortes={'A': ['Actas del semestre e índice de acuerdos.'], 'B': ['Actas del semestre e índice de acuerdos.', 'Relación anual de acuerdos cumplidos y su efecto.', 'Integración vigente de las instancias.']},
 evidencias=['Participación y responsabilidades de las instancias académicas y su vigencia.', 'Actas con agenda y acuerdos.', 'Actas que muestren el impacto de las decisiones en cursos, atributos, objetivos y resultados del estudiante.'],
 coordina=[C('7.2', 'aportar las actas como evidencia de participación de profesores'), C('2.1', 'documentar cambios a programas de curso')],
 resultado='Actas de ambos semestres con seguimiento de acuerdos.')

F['5.6'] = dict(
 pide='Un proceso institucional transparente de selección y permanencia de profesores, con participación de pares y que considere formación y experiencia, además de mecanismos para retener a quienes tienen buen desempeño.',
 entradas=[E('Normatividad de ingreso, permanencia y promoción del personal académico', 'Subdirección Administrativa', 'Una vez; se actualiza si cambia'),
           E('Convocatorias, concursos de oposición y sus actas', 'Subdirección Académica', 'Corte de febrero'),
           E('Programas de estímulos y promociones obtenidas por la planta', 'Subdirección Administrativa', 'Corte de febrero')],
 responsable=['Mantiene el expediente normativo.', 'Documenta cada concurso o contratación del año con su convocatoria y acta.', 'Reporta cuántos profesores recibieron estímulos o promoción.'],
 colaborador=['Reúne convocatorias y actas.'],
 areas=['Subdirección Administrativa entrega la relación de estímulos.'],
 cortes={'A': [], 'B': ['Convocatorias y actas del año.', 'Relación de estímulos y promociones.']},
 evidencias=['Documentos del proceso de selección y su difusión.', 'Convocatorias con el perfil requerido.', 'Actas de oposición o clase muestra con criterios de evaluación.', 'Mecanismos y resultados del programa de retención.'],
 coordina=[C('5.2', 'atender las áreas curriculares en riesgo'), C('6.3', 'sustentar los recursos para contratación')],
 resultado='Procesos de selección del año documentados y dato de retención.')

F['6.1'] = dict(
 pide='Infraestructura y equipamiento suficientes y adecuados: espacios para profesores y estudiantes, recursos informáticos, software y bibliográficos, laboratorios de ciencias básicas y de la especialidad, con manuales de uso seguro, mantenimiento y personal de atención.',
 entradas=[E('Inventario de aulas, cubículos y espacios de asesoría', 'Subdirección Administrativa', 'Una vez al año'),
           E('Inventario de laboratorios, equipo, prácticas que atienden y mantenimiento', 'Jefes de laboratorio', 'Cada corte'),
           E('Software y licencias vigentes', 'El área de cómputo', 'Una vez al año'),
           E('Acervo, bases de datos y estadística de uso', 'Biblioteca', 'Una vez al año'),
           E('Manuales de seguridad y protocolos de emergencia', 'Protección civil y laboratorios', 'Una vez; se actualiza si cambia')],
 responsable=['Integra el inventario anual por tipo de espacio y lo relaciona con la matrícula.', 'Pide a cada laboratorio la bitácora de mantenimiento y de uso del semestre.', 'Argumenta la suficiencia y señala lo que falta.'],
 colaborador=['A cargo de laboratorios: reúne bitácoras y manuales.', 'A cargo de cómputo y biblioteca: reúne licencias y estadística de uso.'],
 areas=['Biblioteca, cómputo y laboratorios entregan sus inventarios.'],
 cortes={'A': ['Bitácoras de uso y mantenimiento de laboratorios del semestre.'], 'B': ['Bitácoras de uso y mantenimiento del semestre.', 'Inventarios anuales.', 'Análisis de suficiencia y necesidades.']},
 evidencias=['Descripción de espacios de trabajo de profesores y de interacción con estudiantes.', 'Recursos de información y su suficiencia.', 'Recursos informáticos y software disponibles.', 'Laboratorios de ciencias básicas y especializados, con argumentación de su suficiencia.'],
 coordina=[C('8.1', 'compartir los laboratorios y prácticas de la especialidad'), C('6.3', 'sustentar las necesidades de inversión')],
 resultado='Inventarios anuales al día y bitácoras de ambos semestres.')

F['6.2'] = dict(
 pide='Estructura organizacional, normatividad vigente y documentos de planeación que den certidumbre y permitan dar seguimiento al desarrollo de la carrera, encabezada por un académico con formación y experiencia de gestión adecuadas.',
 entradas=[E('Organigrama y manual de organización', 'Planeación', 'Una vez; se actualiza si cambia'),
           E('Plan de Desarrollo y su avance', 'Planeación (Traza FI ya lo registra)', 'Cada corte'),
           E('Currículum del coordinador con documentos probatorios', 'Coordinación de la carrera', 'Una vez; se actualiza si cambia el titular')],
 responsable=['Mantiene organigrama y manual vigentes.', 'Resume cada semestre el avance de las metas del Plan de Desarrollo que tocan a la carrera.'],
 colaborador=['Prepara el resumen de avance de metas.'],
 areas=['Planeación entrega el avance del Plan de Desarrollo.'],
 cortes={'A': ['Avance de metas del Plan de Desarrollo.'], 'B': ['Avance de metas del Plan de Desarrollo.', 'Organigrama, manual y currículum vigentes.']},
 evidencias=['Estructura organizacional y narrativa de su funcionamiento.', 'Documento con funciones, derechos y obligaciones por puesto.', 'Planes de acción o desarrollo.', 'Currículum en extenso del responsable de la carrera.'],
 coordina=[C('7.2', 'mostrar que la planeación usa los resultados de la evaluación')],
 resultado='Documentos de organización vigentes y avance del Plan de Desarrollo en ambos cortes.')

F['6.3'] = dict(
 pide='Recursos financieros suficientes para contratar y retener personal académico y de apoyo, y para adquirir, mantener y renovar infraestructura y equipo especializado.',
 entradas=[E('Presupuesto ejercido en la carrera o la Facultad por rubro', 'Subdirección Administrativa', 'Una vez al año'),
           E('Recursos adicionales: proyectos, convenios, servicios externos', 'Subdirección Administrativa y Extensión y Vinculación', 'Una vez al año'),
           E('Inversión en equipo y mantenimiento de laboratorios', 'Subdirección Administrativa', 'Una vez al año')],
 responsable=['Solicita el reporte anual por rubro y construye la tendencia de los últimos años.', 'Relaciona la inversión con las necesidades detectadas en las fichas 6.1 y 5.2.'],
 colaborador=['Prepara la tabla de tendencia.'],
 areas=['Subdirección Administrativa entrega el reporte financiero.'],
 cortes={'A': [], 'B': ['Reporte anual por rubro y tendencia.', 'Recursos adicionales y su uso.']},
 evidencias=['Argumentación y evidencia de la suficiencia de recursos.', 'Disponibilidad y origen de recursos adicionales, su uso y su tendencia.'],
 coordina=[C('6.1', 'atender las necesidades de infraestructura'), C('5.2', 'atender las necesidades de personal')],
 resultado='Reporte anual con tendencia y su relación con las necesidades detectadas.')

F['7.1'] = dict(
 pide='Grupos de interés de la carrera definidos y justificados, incluido el sector social, con representantes designados, reuniones con acuerdos y propuestas relevantes identificadas.',
 entradas=[E('Lista de grupos de interés y sus representantes, con nombramiento o invitación', 'Coordinación de la carrera', 'Una vez al año'),
           E('Minutas de reuniones con representantes', 'Coordinación de la carrera', 'Cada corte'),
           E('Contactos de empleadores, egresados, colegios y sector social', 'Extensión y Vinculación', 'Una vez al año')],
 responsable=['Mantiene el directorio de representantes y renueva los nombramientos.', 'Convoca al menos una reunión por semestre y levanta minuta con acuerdos.', 'Registra las propuestas de los representantes y a qué ficha se turnan.'],
 colaborador=['Prepara convocatorias, listas de asistencia y minutas.'],
 areas=['Extensión y Vinculación aporta los contactos.'],
 cortes={'A': ['Minuta de la reunión del semestre.'], 'B': ['Minuta de la reunión del semestre.', 'Directorio y nombramientos vigentes.', 'Relación de propuestas y su atención.']},
 evidencias=['Definición y justificación de los grupos de interés.', 'Designación de representantes.', 'Participación de grupos colegiados y representantes en la evaluación.', 'Registro de propuestas de los grupos de interés.'],
 coordina=[C('3.1', 'revisar los objetivos educacionales'), C('3.2', 'analizar los resultados de su valoración'), C('7.2', 'participar en el proceso de mejora')],
 resultado='Dos reuniones documentadas al año y propuestas con seguimiento.')

F['7.2'] = dict(
 pide='Un proceso formal y sistemático de revisión de resultados que use la valoración de atributos y objetivos, los índices de rendimiento escolar y otros indicadores de todo el ciclo del estudiante, con participación de profesores y grupos de interés, y que demuestre al menos un ciclo de mejora cerrado. Las acciones se reportan en la cédula 7.2.1.',
 entradas=[E('Resultados de logro de atributos de egreso', 'Responsable de la ficha 4.3', 'Cada corte'),
           E('Resultados de valoración de objetivos educacionales', 'Responsable de la ficha 3.2', 'Corte de febrero'),
           E('Índices de rendimiento escolar por cohorte', 'Responsable de la ficha 1.5', 'Cada corte'),
           E('Acuerdos con grupos de interés', 'Responsable de la ficha 7.1', 'Cada corte'),
           E('Hallazgos de las demás fichas del catálogo', 'Cada responsable, en su nota de corte', 'Cada corte'),
           E('Recomendaciones del dictamen anterior', 'Coordinación de la carrera', 'Una vez')],
 responsable=['Convoca la reunión de análisis del semestre con profesores y, una vez al año, con representantes de los grupos de interés.', 'Registra cada hallazgo con su dato de origen y lo liga al atributo de egreso que corresponde.', 'Acuerda para cada hallazgo acción, resultado esperado, meta, fecha y responsable.', 'En el corte siguiente verifica con una nueva medición si la acción funcionó y cierra el ciclo.'],
 colaborador=['Captura la cédula 7.2.1 y la mantiene al día.', 'Da seguimiento a las acciones abiertas y pide su evidencia a cada responsable.', 'Prepara la tendencia de indicadores para la reunión.'],
 areas=['Cada área de servicio informa las acciones de mejora que aplicó a estudiantes de la carrera.'],
 cortes={'A': ['Minuta de la reunión de análisis con acuerdos.', 'Cédula 7.2.1 actualizada.', 'Evidencia de acciones concluidas.'], 'B': ['Minuta de la reunión de análisis con grupos de interés.', 'Cédula 7.2.1 actualizada.', 'Evidencia de acciones concluidas y de ciclos cerrados.', 'Descripción vigente del proceso de mejora y de quién vigila cada indicador.']},
 evidencias=['Participación de grupos colegiados y representantes de grupos de interés.', 'Descripción del proceso de evaluación periódica.', 'Minutas con acuerdos y acciones específicas.', 'Seguimiento a todos los indicadores y sus instancias responsables.', 'Tendencias de índices de rendimiento escolar.', 'Cédula 7.2.1 completa.', 'Resultados de al menos un ciclo cerrado de mejora.'],
 cedulas=['7.2.1'],
 coordina=[C('4.3', 'recibir el logro de atributos'), C('3.2', 'recibir la valoración de objetivos'), C('1.5', 'recibir los índices por cohorte'), C('7.1', 'convocar a los grupos de interés')],
 resultado='Al menos un ciclo de mejora cerrado y documentado, y ningún hallazgo sin acción asignada.')

F['8.1'] = dict(
 pide='Experiencias de experimentación en ciencias naturales, ciencias de la ingeniería y en el área de la carrera, acordes con su nombre, con la infraestructura para realizarlas.',
 entradas=[E('Prácticas de laboratorio por curso: manual, equipo y normas de seguridad', 'Docentes y jefes de laboratorio', 'Una vez; se actualiza si cambian'),
           E('Prácticas realizadas en el semestre y reportes de estudiantes', 'Docentes de los cursos con laboratorio', 'Cada corte'),
           E('Criterios específicos de la disciplina', 'Manual del marco, categoría 8', 'Una vez')],
 responsable=['Relaciona cada práctica con el tema disciplinar que pide el marco para la carrera.', 'Reúne cada semestre la lista de prácticas realizadas y una muestra de reportes.', 'Señala las áreas disciplinares sin experimentación.'],
 colaborador=['Reúne manuales de prácticas y muestra de reportes, sin datos personales.'],
 areas=['Los laboratorios entregan la bitácora de prácticas.'],
 cortes={'A': ['Prácticas realizadas y muestra de reportes.'], 'B': ['Prácticas realizadas y muestra de reportes.', 'Relación de prácticas contra temas disciplinares.']},
 evidencias=['Actividades experimentales por área, con su infraestructura y productos de los estudiantes.'],
 coordina=[C('6.1', 'usar el inventario de laboratorios'), C('8.2', 'cubrir los mismos temas disciplinares')],
 resultado='Cada tema disciplinar con al menos una práctica documentada en el año.')

F['8.2'] = dict(
 pide='Que el plan de estudios dé amplitud y profundidad a los temas de la disciplina implícita en el nombre de la carrera, según los criterios específicos que el marco define para ella.',
 entradas=[E('Criterios específicos de la disciplina', 'Manual del marco, categoría 8', 'Una vez'),
           E('Programas de los cursos disciplinares', 'Academias', 'Una vez; se actualiza cuando cambia un programa'),
           E('Productos escolares representativos por curso', 'Docentes', 'Cada corte')],
 responsable=['Elabora la tabla de temas disciplinares que pide el marco contra los cursos que los cubren.', 'Reúne cada semestre productos representativos de esos cursos.', 'Señala temas sin cobertura o cubiertos solo en optativas.'],
 colaborador=['Reúne los productos por curso con un nombre que identifique curso y periodo.'],
 areas=[],
 cortes={'A': ['Productos representativos del semestre.'], 'B': ['Productos representativos del semestre.', 'Tabla de temas disciplinares contra cursos.']},
 evidencias=['Contenidos del plan que cubren los temas de la disciplina y productos de los estudiantes.'],
 coordina=[C('2.1', 'usar las cédulas 2.1.1 de los cursos disciplinares'), C('8.1', 'relacionar los temas con su experimentación')],
 resultado='Todos los temas disciplinares cubiertos por cursos obligatorios y con productos del año.')

perfil = json.loads((Path(__file__).resolve().parents[2] / 'app/Modules/Acreditaciones/perfiles/cacei-mr2025.json').read_text(encoding='utf-8'))
nums = [h['num'] for c in perfil['estructura'] for h in c['hijos']]
faltan = [n for n in nums if n not in F]
assert not faltan and len(F) == len(nums), faltan
for n, f in F.items():
    f.setdefault('cedulas', [])
    for c in f['coordina']:
        assert c['ficha'] in F, (n, c)
salida = {'perfil': 'cacei-mr2025', 'metas_plan': ['PD02-03', 'PD02-04'], 'fichas': F}
dst = Path(__file__).resolve().parents[2] / 'app/Modules/Acreditaciones/catalogo/cacei-mr2025.json'
dst.write_text(json.dumps(salida, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
print(len(F), 'fichas ->', dst.name, dst.stat().st_size // 1024, 'KB')
