#!/usr/bin/env python3
"""Fichas del catálogo de comisiones de acreditación para el CONAIC (Marco de Referencia Integral 2024).

Mismo formato que catalogo_cacei.py: qué evalúa el organismo en el criterio, información de entrada, qué hace cada
participante y qué se entrega en cada corte. Redactado con palabras propias a partir del marco.
Uso: python3 tools/acreditaciones/catalogo_conaic.py
"""
import json
from pathlib import Path

def E(dato, fuente, cuando='Cada corte'):
    return {'dato': dato, 'fuente': fuente, 'cuando': cuando}

def C(ficha, para):
    return {'ficha': ficha, 'para': para}

def ficha(pide, entradas, responsable, colaborador, areas, a, b, evidencias, coordina, resultado, cedulas=()):
    return dict(pide=pide, entradas=entradas, responsable=responsable, colaborador=colaborador, areas=areas, cortes={'A': a, 'B': b}, evidencias=evidencias, coordina=coordina, resultado=resultado, cedulas=list(cedulas))

UNA = 'Una vez; se actualiza si cambia'
ANUAL = 'Una vez al año'
MAR = 'Corte de febrero'
F = {}

# ---------------------------------------------------------------- 1. Plan de estudios
F['1.1'] = ficha('Que el plan se sustente en un modelo educativo, sea congruente con la misión y visión de la institución y de la Facultad, y cuente con estudios de pertinencia que consideren a la sociedad, el mercado laboral, el avance tecnológico y la participación de los sectores productivos.',
 [E('Modelo educativo y proyecto curricular vigente', 'Coordinación de la carrera', UNA), E('Estudios de pertinencia, de empleadores y de mercado laboral', 'Extensión y Vinculación y el Comité de Currículo', ANUAL), E('Misión y visión institucional y de la Facultad', 'Planeación', UNA)],
 ['Mantiene el expediente de fundamentación del plan.', 'Redacta la congruencia de los objetivos del plan con las misiones.', 'Pide cada año la actualización de los estudios de pertinencia y anota qué cambió.'],
 ['Reúne los estudios y sus fuentes.'], ['Extensión y Vinculación aporta los estudios de empleadores.'],
 [], ['Estudios de pertinencia vigentes.', 'Documento de congruencia, si hubo cambios.'],
 ['Modelo educativo que sustenta el plan.', 'Congruencia con misión, visión y objetivos.', 'Estudios de pertinencia y relevancia.', 'Participación de los sectores productivos.'],
 [C('1.7', 'usar los mismos diagnósticos para la actualización del plan'), C('10.2', 'documentar la participación de los sectores productivos')],
 'Fundamentación vigente y estudios de pertinencia con no más de un año de antigüedad.')
F['1.2'] = ficha('Que el perfil de ingreso considere los conocimientos y habilidades que deben reunir los aspirantes en función del objetivo de la carrera.',
 [E('Perfil de ingreso publicado', 'Coordinación de la carrera', UNA), E('Resultados del examen de admisión y de diagnóstico de nuevo ingreso', 'Servicios Escolares', MAR)],
 ['Verifica que el perfil esté publicado y sea congruente con el objetivo de la carrera.', 'Contrasta cada año el perfil con el diagnóstico de los estudiantes que ingresan.'],
 ['Prepara la tabla del diagnóstico de nuevo ingreso.'], ['Servicios Escolares entrega los resultados de admisión.'],
 [], ['Perfil de ingreso vigente.', 'Contraste anual con el diagnóstico de nuevo ingreso.'],
 ['Perfil de ingreso con conocimientos y habilidades requeridos.'],
 [C('2.2', 'compartir la caracterización de nuevo ingreso')], 'Perfil vigente y un contraste anual con los estudiantes que ingresan.')
F['1.3'] = ficha('Normativa clara de permanencia, egreso, equivalencia y revalidación, difundida entre los estudiantes.',
 [E('Reglamentos de permanencia, egreso, equivalencia y revalidación', 'Servicios Escolares', UNA), E('Medios y actividades de difusión', 'Coordinación de la carrera', 'Cada corte')],
 ['Mantiene los enlaces a la normativa vigente.', 'Documenta su difusión en el curso de inducción y en la página de la carrera.'],
 ['Reúne la evidencia de difusión.'], ['Servicios Escolares informa cambios a la normativa.'],
 ['Difusión del semestre.'], ['Difusión del semestre.', 'Normativa vigente.'],
 ['Normativa de permanencia, egreso, equivalencia y revalidación.', 'Difusión entre la comunidad estudiantil.'],
 [C('2.2', 'usar el programa de inducción como medio de difusión')], 'Normativa localizable y difusión documentada en ambos semestres.')
F['1.4'] = ficha('Que los programas de asignatura cubran las unidades mínimas por área de conocimiento: 300 de ciencias sociales, humanidades y otras, 420 de matemáticas y ciencias básicas y 1,000 de informática y computación, estas últimas repartidas en ocho áreas según el perfil elegido. Una unidad equivale a una hora de teoría o a tres de práctica frente a grupo.',
 [E('Programa vigente de cada asignatura con horas de teoría y práctica', 'Academias', 'Una vez; se actualiza cuando cambia un programa'), E('Perfil del CONAIC con el que se acredita la carrera', 'Coordinación de la carrera', 'Una vez'), E('Clasificación de cada asignatura en las áreas de conocimiento', 'Academias', 'Una vez; se revisa cada año')],
 ['Calcula las unidades de cada asignatura y las suma por área general y por área de informática y computación.', 'Compara los totales con los mínimos del perfil elegido y señala los faltantes.', 'Verifica que cada programa tenga objetivo, contenido, metodología, evaluación, bibliografía y perfil del docente.'],
 ['Captura la tabla de unidades por asignatura.', 'Revisa los programas de su área de conocimiento.'], ['Las academias entregan los programas vigentes.'],
 ['Programas que cambiaron en el semestre.'], ['Tabla de unidades por área contra los mínimos.', 'Programas vigentes revisados.'],
 ['Unidades por área general de conocimiento.', 'Unidades por área de informática y computación según el perfil.', 'Elementos de cada programa de asignatura.', 'Revisión colegiada de los programas.'],
 [C('1.5', 'ubicar los contenidos transversales en los programas'), C('1.8', 'relacionar las asignaturas con las competencias de egreso')],
 'Tabla de unidades que demuestre los mínimos del perfil y todos los programas vigentes.')
F['1.5'] = ficha('Que el plan incluya contenidos transversales, como ética, responsabilidad social, investigación, comunicación oral y escrita, segundo idioma, trabajo en equipo, cuidado del ambiente y educación para la paz, además de los contenidos propios de la disciplina.',
 [E('Asignaturas o temas donde se desarrolla cada contenido transversal', 'Academias', 'Una vez; se revisa cada año'), E('Actividades y productos de estudiantes que los evidencian', 'Docentes', 'Cada corte')],
 ['Elabora la matriz de contenidos transversales contra asignaturas.', 'Reúne cada semestre una muestra de productos que los evidencien.', 'Señala los contenidos sin cobertura.'],
 ['Reúne los productos por asignatura.'], [],
 ['Muestra de productos del semestre.'], ['Muestra de productos del semestre.', 'Matriz de contenidos transversales actualizada.'],
 ['Contenidos transversales ubicados en el currículo.', 'Contenidos específicos de la disciplina.'],
 [C('1.4', 'usar los programas de asignatura'), C('3.1', 'compartir las actividades de paz, género y sustentabilidad')], 'Matriz completa y productos de ambos semestres.')
F['1.6'] = ficha('Mecanismos de flexibilidad: optativas, salidas laterales, formación dual o acreditación parcial en empresas, y la posibilidad de que el estudiante construya su trayectoria.',
 [E('Optativas ofertadas y su demanda', 'Coordinación de la carrera', 'Cada corte'), E('Estudiantes en estancias o prácticas con valor curricular', 'Extensión y Vinculación', MAR), E('Normativa que permite la flexibilidad', 'Servicios Escolares', UNA)],
 ['Describe los mecanismos de flexibilidad vigentes.', 'Lleva el registro de optativas y de estancias con valor curricular.'],
 ['Prepara las tablas del año.'], ['Extensión y Vinculación informa las estancias.'],
 ['Optativas del semestre.'], ['Optativas del semestre.', 'Estancias del año.', 'Descripción vigente de la flexibilidad.'],
 ['Formación dual o acreditación en empresas.', 'Optativas y salidas laterales.', 'Marcos curriculares flexibles.'],
 [C('10.2', 'usar los convenios de prácticas y estancias')], 'Mecanismos descritos y con datos de uso del año.')
F['1.7'] = ficha('Una metodología ágil para actualizar el plan, a más tardar cada cinco años, con participación colegiada de los docentes y sustentada en diagnósticos de las demandas sociales, tecnológicas y laborales; incluye el impulso a modalidades y recursos tecnológicos.',
 [E('Fecha y alcance de la última actualización del plan', 'Coordinación de la carrera', 'Una vez'), E('Actas del Comité de Currículo y de academias', 'Presidentes de academia', 'Cada corte'), E('Diagnósticos y estudios prospectivos', 'Responsable de la ficha 1.1', ANUAL)],
 ['Lleva el calendario de evaluación y actualización del plan.', 'Reúne las actas donde se discuten cambios al plan.', 'Registra cada propuesta de cambio y su estado.'],
 ['Lleva el índice de actas y acuerdos.'], [],
 ['Actas del semestre.'], ['Actas del semestre.', 'Estado de las propuestas de cambio.', 'Calendario de actualización.'],
 ['Metodología de actualización y su periodicidad.', 'Participación colegiada de los docentes.', 'Diagnósticos que fundamentan la actualización.', 'Impulso a nuevas modalidades y recursos tecnológicos.'],
 [C('1.1', 'recibir los diagnósticos'), C('5.2', 'atender las recomendaciones de la acreditación anterior')], 'Calendario vigente y actas de ambos semestres. Este criterio alimenta directamente la reestructuración del plan.')
F['1.8'] = ficha('Que el perfil de egreso sea pertinente y congruente con los objetivos del plan, y que sus competencias se justifiquen contra las definidas por la ANIEI (Asociación Nacional de Instituciones de Educación en Tecnologías de la Información) para el perfil elegido, con una matriz que indique en qué asignaturas cada competencia se inicia, se desarrolla y se evalúa.',
 [E('Perfil de egreso y objetivos del plan', 'Coordinación de la carrera', UNA), E('Competencias de la ANIEI para el perfil elegido', 'Documentos del CONAIC', 'Una vez'), E('Asignaturas donde cada competencia se inicia, desarrolla y evalúa', 'Academias', 'Una vez; se revisa cada año')],
 ['Construye la matriz de competencias contra asignaturas con los tres niveles.', 'Justifica el perfil elegido y la congruencia con los objetivos del plan.', 'Revisa la matriz cuando cambia un programa.'],
 ['Captura la matriz.', 'Verifica con cada academia el nivel declarado.'], ['Las academias validan la matriz.'],
 [], ['Matriz de competencias vigente.', 'Justificación del perfil.'],
 ['Congruencia del perfil de egreso con los objetivos del plan.', 'Justificación contra referentes nacionales e internacionales.', 'Matriz de competencias con nivel de adquisición.'],
 [C('9.1', 'entregar las competencias cuyo logro se evalúa'), C('1.4', 'usar la clasificación de asignaturas')], 'Matriz de competencias completa y validada por las academias.', ['CT'])
F['1.9'] = ficha('Mecanismos de difusión del plan de estudios: actividades en instituciones de educación media superior, redes sociales, página web, medios y orientación a quien pide información.',
 [E('Actividades de difusión realizadas y su alcance', 'Coordinación de la carrera y Difusión', 'Cada corte'), E('Materiales de difusión vigentes', 'Difusión', ANUAL)],
 ['Lleva el registro de actividades de difusión con fecha, lugar y asistentes.', 'Verifica que los materiales coincidan con el plan vigente.'],
 ['Reúne fotografías, listas y materiales.'], ['Difusión Cultural aporta los materiales.'],
 ['Actividades del semestre.'], ['Actividades del semestre.', 'Materiales vigentes.'],
 ['Campañas y medios de difusión del plan.', 'Orientación a los interesados.'],
 [C('2.1', 'difundir también el proceso de selección')], 'Difusión documentada en ambos semestres.')

# ---------------------------------------------------------------- 2. Estudiantes
F['2.1'] = ficha('Normas y procesos transparentes de selección de estudiantes, con guías que orienten a los aspirantes sobre los trámites y el examen de admisión.',
 [E('Convocatoria, normas de selección y guías para aspirantes', 'Servicios Escolares', ANUAL), E('Estadística de aspirantes y aceptados', 'Servicios Escolares', MAR)],
 ['Reúne convocatoria y guías del año.', 'Analiza la relación de aspirantes y aceptados.'],
 ['Prepara la tabla de admisión.'], ['Servicios Escolares entrega la información.'],
 [], ['Convocatoria y guías del año.', 'Tabla de admisión con análisis.'],
 ['Normas y procesos de selección.', 'Guías para aspirantes.'],
 [C('1.2', 'contrastar con el perfil de ingreso')], 'Proceso de selección documentado cada año.')
F['2.2'] = ficha('Que se caracterice a los estudiantes de nuevo ingreso para prevenir reprobación y abandono, que haya un programa de inducción al que asista la totalidad y que existan programas de inclusión para grupos desfavorecidos.',
 [E('Diagnóstico o caracterización de nuevo ingreso', 'Tutoría académica y Servicios Escolares', MAR), E('Programa del curso de inducción y lista de asistencia', 'Coordinación de la carrera', MAR), E('Programas de inclusión y estudiantes atendidos', 'El área de apoyo al estudiante', MAR)],
 ['Integra la caracterización de la generación que ingresa.', 'Documenta la inducción y calcula el porcentaje de asistencia.', 'Entrega a tutoría la lista de estudiantes en riesgo.'],
 ['Reúne programa, listas y fotografías de la inducción.'], ['Tutoría académica aplica el diagnóstico.'],
 [], ['Caracterización de nuevo ingreso.', 'Inducción con porcentaje de asistencia.', 'Programas de inclusión del año.'],
 ['Caracterización de estudiantes de nuevo ingreso.', 'Programa de inducción con asistencia total.', 'Programas de inclusión.'],
 [C('7.1', 'entregar la lista de estudiantes en riesgo'), C('2.3', 'dar seguimiento a la generación')], 'Caracterización e inducción documentadas para cada generación.')
F['2.3'] = ficha('Un sistema de información de trayectoria escolar y su uso para acciones que reduzcan reprobación y deserción. Pide índices por cohorte: rezago, deserción, eficiencia terminal y titulación, de los últimos tres periodos o cinco años según el nivel de acreditación.',
 [E('Ingreso, bajas, egreso y titulación por cohorte', 'Servicios Escolares', 'Cada corte, un mes después del cierre de calificaciones'), E('Reprobación por asignatura', 'Servicios Escolares', 'Cada corte'), E('Acciones remediales aplicadas', 'Tutoría académica y academias', 'Cada corte')],
 ['Calcula por cohorte deserción, rezago, eficiencia terminal y titulación con las fórmulas del marco.', 'Presenta el análisis a las academias y registra los acuerdos.', 'Mide en el corte siguiente si las acciones remediales tuvieron efecto.'],
 ['Calcula y grafica los índices.', 'Identifica las asignaturas con mayor reprobación.'], ['Servicios Escolares entrega los datos un mes después del cierre del semestre.'],
 ['Índices por cohorte del periodo.', 'Análisis y acuerdos.'], ['Índices por cohorte del periodo.', 'Análisis y acuerdos.', 'Resultado de las acciones del año.'],
 ['Sistema de información de trayectoria escolar.', 'Índices de rezago, deserción, eficiencia terminal y titulación por cohorte.', 'Programas para disminuir rezago y deserción y su impacto.'],
 [C('2.4', 'compartir el índice de titulación'), C('7.1', 'dirigir la tutoría'), C('7.2', 'dirigir las asesorías'), C('5.1', 'aportar los índices al sistema interno de calidad')], 'Serie de índices al día y al menos una acción con efecto medido.')
F['2.4'] = ficha('Un sistema eficiente para la obtención del título, acorde con la propuesta institucional, que considere el impacto en el entorno y la calidad de los trabajos recepcionales, y acciones para reducir a los egresados sin título.',
 [E('Titulados por opción y por cohorte', 'Titulación (Traza FI ya lo registra)', 'Cada corte'), E('Normativa y opciones de titulación', 'Titulación', UNA), E('Egresados sin título por cohorte', 'Servicios Escolares y Titulación', MAR)],
 ['Analiza la titulación por opción y el tiempo que toma.', 'Propone acciones para los egresados sin título.'],
 ['Prepara las tablas por cohorte y opción.'], ['Titulación entrega la estadística.'],
 ['Titulados del semestre.'], ['Titulados del semestre.', 'Análisis anual y acciones para egresados sin título.'],
 ['Sistema de obtención del título.', 'Calidad e impacto de los trabajos recepcionales.', 'Programas para disminuir egresados no titulados.'],
 [C('2.3', 'aportar el índice de titulación'), C('10.5', 'compartir los trabajos recepcionales')], 'Análisis anual de titulación con una acción aplicada.')
F['2.5'] = ficha('Estrategias de movilidad internacional de estudiantes, presencial o virtual, y recepción de estudiantes extranjeros. Es obligatorio para los niveles consolidado e internacional.',
 [E('Estudiantes en movilidad internacional, presencial o virtual', 'El área de cooperación o movilidad', MAR), E('Convenios internacionales vigentes', 'Extensión y Vinculación', ANUAL), E('Estudiantes extranjeros recibidos', 'Servicios Escolares', MAR)],
 ['Lleva el registro de movilidad de la carrera.', 'Documenta las acciones para promoverla, incluidas las virtuales.'],
 ['Reúne constancias y convocatorias.'], ['Extensión y Vinculación informa los convenios.'],
 [], ['Registro anual de movilidad.', 'Convenios vigentes y acciones de promoción.'],
 ['Estrategias de movilidad de estudiantes al extranjero.', 'Recepción de estudiantes internacionales.', 'Cooperación entre instituciones.'],
 [C('6.7', 'compartir los convenios internacionales')], 'Registro anual y al menos una acción de promoción.')

# ---------------------------------------------------------------- 3. Formación integral
F['3.1'] = ficha('La operación de un programa institucional de formación en cultura de paz, equidad de género y sustentabilidad, con estrategias, personal formado, políticas y medición de su impacto.',
 [E('Actividades de paz, género y sustentabilidad con estudiantes de la carrera', 'Difusión Cultural y la instancia de género', 'Cada corte'), E('Políticas y reglamentos institucionales', 'Planeación', UNA), E('Participación de estudiantes por actividad', 'Traza FI ya registra los eventos de formación integral', 'Cada corte')],
 ['Integra el reporte semestral de actividades y participación.', 'Relaciona las actividades con los Objetivos de Desarrollo Sostenible que atienden.'],
 ['Reúne programas y listas.'], ['Difusión Cultural informa las actividades.'],
 ['Reporte del semestre.'], ['Reporte del semestre.', 'Medición anual de participación.'],
 ['Estrategias institucionales.', 'Grupos de profesionistas formados.', 'Políticas y reglamentos.', 'Medición del impacto.'],
 [C('3.2', 'entregar la participación para medir el impacto'), C('10.1', 'compartir las acciones de responsabilidad social')], 'Dos reportes semestrales y una medición anual.')
F['3.2'] = ficha('Medir el impacto de las actividades de formación integral en el estudiante, correlacionando los diagnósticos de rendimiento escolar con los resultados de esas actividades.',
 [E('Participación de cada estudiante en actividades de formación integral', 'Responsable de la ficha 3.1', 'Cada corte'), E('Indicadores de rendimiento escolar', 'Responsable de la ficha 2.3', 'Cada corte')],
 ['Cruza la participación con el rendimiento escolar, sin exhibir a personas.', 'Redacta el análisis anual y sus limitaciones.'],
 ['Prepara los datos para el cruce.'], [],
 [], ['Análisis anual de la relación entre participación y rendimiento.'],
 ['Diagnósticos de rendimiento escolar.', 'Resultados de las acciones de formación integral.', 'Correlación entre ambos.'],
 [C('3.1', 'recibir la participación'), C('2.3', 'recibir los índices')], 'Un análisis anual de impacto.')

# ---------------------------------------------------------------- 4. Gestión y operación
F['4.1'] = ficha('Una estructura organizacional y un marco normativo que permitan planear con agilidad para asegurar la calidad.',
 [E('Organigrama, manual de organización y normativa', 'Planeación', UNA), E('Plan de Desarrollo y su avance', 'Planeación (Traza FI ya lo registra)', 'Cada corte')],
 ['Mantiene los documentos de organización vigentes.', 'Resume el avance de las metas del Plan que tocan a la carrera.'],
 ['Prepara el resumen de avance.'], ['Planeación entrega el avance.'],
 ['Avance de metas.'], ['Avance de metas.', 'Documentos de organización vigentes.'],
 ['Estructura organizacional.', 'Marco normativo.', 'Planeación para el aseguramiento de la calidad.'],
 [C('5.1', 'mostrar que la planeación usa los resultados del sistema de calidad')], 'Documentos vigentes y avance del Plan en ambos cortes.')
F['4.2'] = ficha('Mecanismos de gestión administrativa y académica para acompañar y apoyar a estudiantes y profesores con servicios de calidad.',
 [E('Servicios y trámites para estudiantes y profesores, con tiempos de atención', 'Subdirección Administrativa y Servicios Escolares (Traza FI registra trámites y turnos)', 'Cada corte'), E('Encuestas de satisfacción con los servicios', 'Planeación', ANUAL)],
 ['Reúne los indicadores de atención de trámites del semestre.', 'Analiza la satisfacción y propone mejoras.'],
 ['Prepara las tablas de atención.'], ['Subdirección Administrativa entrega los indicadores.'],
 ['Indicadores de atención del semestre.'], ['Indicadores de atención del semestre.', 'Resultados de satisfacción y acciones.'],
 ['Mecanismos de gestión administrativa.', 'Mecanismos de gestión académica.', 'Calidad de los servicios.'],
 [C('5.1', 'registrar las mejoras a los servicios')], 'Indicadores de ambos semestres y una encuesta anual analizada.')
F['4.3'] = ficha('Recursos financieros que permitan operar con eficiencia, con políticas de transparencia y rendición de cuentas.',
 [E('Presupuesto ejercido por rubro', 'Subdirección Administrativa', ANUAL), E('Informes de rendición de cuentas', 'Dirección', ANUAL)],
 ['Solicita el reporte anual y construye la tendencia.', 'Relaciona el gasto con las necesidades de las fichas 8.1 y 8.2.'],
 ['Prepara la tabla de tendencia.'], ['Subdirección Administrativa entrega el reporte.'],
 [], ['Reporte anual por rubro.', 'Informe de rendición de cuentas.'],
 ['Suficiencia de recursos financieros.', 'Transparencia y rendición de cuentas.'],
 [C('8.1', 'atender necesidades de infraestructura'), C('8.2', 'atender necesidades de equipo')], 'Reporte anual con tendencia.')

# ---------------------------------------------------------------- 5. Sistema interno de calidad
F['5.1'] = ficha('Un sistema interno de calidad implantado y revisado periódicamente, que obtenga y analice de forma continua los resultados de la carrera: valoración de objetivos educacionales, logro del perfil de egreso e índices de rendimiento escolar, con participación de los grupos de interés.',
 [E('Logro del perfil de egreso', 'Responsable de la ficha 9.1', 'Cada corte'), E('Índices de rendimiento escolar', 'Responsable de la ficha 2.3', 'Cada corte'), E('Resultados de seguimiento de egresados y empleadores', 'Responsable de la ficha 10.3', MAR), E('Hallazgos de las demás fichas', 'Cada responsable, en su nota de corte', 'Cada corte')],
 ['Convoca la reunión de análisis del semestre y, una vez al año, con los grupos de interés.', 'Registra cada hallazgo con su dato, la acción acordada, su responsable y su fecha.', 'Verifica en el corte siguiente si la acción funcionó.', 'Describe cómo opera el sistema y quién vigila cada indicador.'],
 ['Lleva la bitácora de hallazgos y acciones.', 'Prepara las tendencias para la reunión.'], ['Cada área de servicio informa sus acciones de mejora.'],
 ['Minuta de análisis con acuerdos.', 'Bitácora de hallazgos actualizada.'], ['Minuta de análisis con grupos de interés.', 'Bitácora actualizada con ciclos cerrados.', 'Descripción vigente del sistema.'],
 ['Sistema interno de calidad implantado.', 'Revisión periódica.', 'Análisis continuo de resultados.', 'Participación de los grupos de interés.'],
 [C('9.1', 'recibir el logro del perfil de egreso'), C('2.3', 'recibir los índices'), C('10.3', 'recibir la opinión de egresados y empleadores'), C('5.2', 'dar seguimiento a las recomendaciones')], 'Dos reuniones de análisis al año y al menos un ciclo de mejora cerrado.')
F['5.2'] = ficha('Un proceso ágil de seguimiento, modificación y acreditación que garantice la mejora a partir de indicadores y de las recomendaciones de acreditaciones anteriores.',
 [E('Dictamen y recomendaciones de la acreditación anterior', 'Coordinación de la carrera', 'Una vez'), E('Avance de cada recomendación con su evidencia', 'Quien tenga asignada la recomendación', 'Cada corte')],
 ['Carga cada recomendación con responsable, acción y fecha.', 'Pide el avance en cada corte y reúne la evidencia.', 'Reporta las recomendaciones atendidas y las pendientes.'],
 ['Da seguimiento a los responsables de cada recomendación.'], [],
 ['Avance de recomendaciones.'], ['Avance de recomendaciones.', 'Reporte anual de atención.'],
 ['Proceso sistemático de evaluación.', 'Uso de resultados para definir estrategias y acciones.', 'Seguimiento a recomendaciones de acreditaciones anteriores.'],
 [C('5.1', 'integrar las recomendaciones a la bitácora de mejora'), C('1.7', 'llevar al plan de estudios las recomendaciones curriculares')], 'Todas las recomendaciones con responsable y avance documentado.')

# ---------------------------------------------------------------- 6. Personal académico
F['6.1'] = ficha('Reclutamiento abierto por convocatoria, selección que considere experiencia y grado, con examen de oposición o clase modelo y participación colegiada, atención a la equidad de género y estrategias de reemplazo que den continuidad.',
 [E('Convocatorias, concursos y actas del año', 'Subdirección Académica', MAR), E('Normativa de ingreso del personal académico', 'Subdirección Administrativa', UNA), E('Plan de reemplazo por jubilaciones', 'Coordinación de la carrera', ANUAL)],
 ['Documenta cada contratación con convocatoria y acta.', 'Identifica asignaturas en riesgo por jubilación y propone reemplazo.'],
 ['Reúne convocatorias y actas.'], ['Subdirección Administrativa informa la normativa.'],
 [], ['Contrataciones del año documentadas.', 'Plan de reemplazo.'],
 ['Reclutamiento abierto.', 'Selección por experiencia y grado.', 'Exámenes de oposición con participación colegiada.', 'Estrategias de reemplazo.'],
 [C('6.3', 'usar la tabla de la planta')], 'Contrataciones documentadas y plan de reemplazo vigente.')
F['6.2'] = ficha('Mecanismos permanentes de formación y actualización docente en lo pedagógico, lo disciplinar y el uso de tecnologías, basados en la detección de necesidades y con medición de su impacto en la práctica docente y en el aprendizaje.',
 [E('Cursos tomados por la planta, por tipo', 'Educación Continua y cada profesor', 'Cada corte'), E('Detección de necesidades de formación', 'Academias y evaluación docente', ANUAL), E('Programa anual de formación', 'Subdirección Académica', ANUAL)],
 ['Lleva el registro de formación por profesor.', 'Relaciona la formación con las necesidades detectadas.', 'Mide el efecto con la evaluación docente posterior.'],
 ['Captura el registro de cursos.'], ['Educación Continua entrega cursos y asistentes.'],
 ['Formación del semestre.'], ['Formación del semestre.', 'Programa anual y análisis de impacto.'],
 ['Formación pedagógica, disciplinar y tecnológica.', 'Programas permanentes basados en necesidades.', 'Impacto en la práctica docente.'],
 [C('6.5', 'recibir la evaluación docente'), C('6.8', 'compartir la formación en competencias digitales')], 'Registro de ambos semestres y un análisis anual de impacto.')
F['6.3'] = ficha('Equilibrio entre profesores de tiempo completo y de asignatura conforme al plan, con preparación afín a lo que imparten. Pide una tabla de docentes por tipo de contratación, sustentada en la normativa de categorías.',
 [E('Planta del año por categoría, dedicación y grado', 'Subdirección Administrativa y la coordinación', ANUAL), E('Asignaturas que imparte cada profesor', 'Plan horario (Traza FI ya lo registra)', 'Cada corte'), E('Currículum resumido de cada profesor', 'Cada profesor', ANUAL)],
 ['Integra la tabla de la planta por categoría y grado.', 'Verifica la afinidad entre formación y asignaturas.', 'Pide a cada profesor su currículum resumido.'],
 ['Da seguimiento a los currículum faltantes.'], ['Subdirección Administrativa entrega categorías y contratación.'],
 ['Planta del semestre.'], ['Tabla anual de la planta.', 'Currículum resumidos.', 'Análisis de afinidad.'],
 ['Equilibrio entre tiempo completo y asignatura.', 'Afinidad de la formación.', 'Normativa de categorías.'],
 [C('6.4', 'compartir la planta de tiempo completo'), C('6.1', 'sustentar necesidades de contratación')], 'Tabla anual completa con currículum de toda la planta.', ['CV'])
F['6.4'] = ficha('La distribución del tiempo de los profesores de tiempo completo entre docencia, investigación y vinculación o extensión, expresada en horas y porcentajes.',
 [E('Programa e informe semestral de actividades de cada profesor de tiempo completo', 'Cada profesor', 'Cada corte'), E('Horas frente a grupo', 'Plan horario', 'Cada corte')],
 ['Calcula las horas totales de la planta y su reparto porcentual por actividad.', 'Señala desequilibrios.'],
 ['Captura la tabla de distribución.'], [],
 ['Tabla de distribución del semestre.'], ['Tabla de distribución del semestre.', 'Análisis anual.'],
 ['Horas dedicadas a docencia, investigación y vinculación.', 'Participación porcentual.'],
 [C('6.3', 'usar la misma planta')], 'Distribución documentada en ambos semestres.')
F['6.5'] = ficha('Reglamentos y procedimientos transparentes de evaluación del desempeño y estímulos, con participación de estudiantes y cuerpos colegiados, que consideren todas las actividades del profesor y se difundan oportunamente.',
 [E('Resultados de la evaluación docente por estudiantes', 'Subdirección Académica', 'Cada corte'), E('Reglamento y convocatorias de estímulos', 'Subdirección Administrativa', ANUAL), E('Profesores beneficiados con estímulos', 'Subdirección Administrativa', MAR)],
 ['Integra los resultados de evaluación a nivel carrera, sin exhibir nombres.', 'Documenta la difusión de convocatorias y los beneficiados.'],
 ['Prepara las tablas de resultados.'], ['Subdirección Administrativa informa los estímulos.'],
 ['Evaluación docente del semestre.'], ['Evaluación docente del semestre.', 'Convocatorias y beneficiados del año.'],
 ['Reglamentos de estímulos.', 'Instrumentos con participación de estudiantes y cuerpos colegiados.', 'Difusión de normativa y convocatorias.'],
 [C('6.2', 'orientar la formación docente')], 'Evaluación de ambos semestres y reporte anual de estímulos.')
F['6.6'] = ficha('Reglamentos y mecanismos de promoción del personal docente con participación colegiada, que consideren las actividades sustantivas y de apoyo y la experiencia laboral, y que se difundan.',
 [E('Reglamento de promoción y sus convocatorias', 'Subdirección Administrativa', ANUAL), E('Promociones obtenidas por la planta', 'Subdirección Administrativa', MAR)],
 ['Mantiene la normativa vigente.', 'Reporta las promociones del año.'],
 ['Reúne convocatorias.'], ['Subdirección Administrativa entrega la relación.'],
 [], ['Normativa y convocatorias.', 'Promociones del año.'],
 ['Reglamentos de promoción.', 'Participación de cuerpos colegiados.', 'Difusión.'],
 [C('6.5', 'compartir la normativa de estímulos')], 'Normativa vigente y promociones del año documentadas.')
F['6.7'] = ficha('Estrategias de movilidad internacional del personal académico, presencial o virtual, y recepción de pares extranjeros. Se requiere para los niveles consolidado e internacional.',
 [E('Estancias, sabáticos y ponencias internacionales de la planta', 'Cada profesor y la Coordinación de Investigación', MAR), E('Profesores visitantes recibidos', 'Coordinación de la carrera', MAR)],
 ['Lleva el registro anual de movilidad de profesores.', 'Documenta la colaboración derivada: proyectos y publicaciones conjuntas.'],
 ['Reúne constancias.'], [],
 [], ['Registro anual de movilidad y sus productos.'],
 ['Movilidad del personal académico al extranjero.', 'Recepción de pares internacionales.', 'Cooperación entre instituciones.'],
 [C('2.5', 'compartir los convenios internacionales')], 'Registro anual con sus productos.')
F['6.8'] = ficha('Que la planta cuente con competencias digitales, de preferencia certificadas, en cuatro dimensiones: manejo de información y colaboración, creación de contenido digital, seguridad, y software y equipo especializado.',
 [E('Certificaciones y cursos en competencias digitales por profesor', 'Cada profesor y Educación Continua', ANUAL), E('Uso de la plataforma educativa por asignatura', 'El área de cómputo', 'Cada corte')],
 ['Lleva la relación de certificaciones por profesor y dimensión.', 'Identifica a quienes faltan y propone su formación.'],
 ['Captura la relación.'], ['Educación Continua informa los cursos.'],
 [], ['Relación anual de competencias digitales.', 'Plan para cubrir faltantes.'],
 ['Certificación de profesores en competencias digitales.', 'Cobertura de las cuatro dimensiones.'],
 [C('6.2', 'incluir estas competencias en el programa de formación'), C('7.7', 'sustentar el modelo híbrido')], 'Relación anual con el porcentaje de la planta certificada.')

# ---------------------------------------------------------------- 7. Servicios de apoyo
F['7.1'] = ficha('La operación del programa institucional de tutorías: capacitación de tutores, participación de los profesores de tiempo completo y evaluación del programa por los estudiantes y por su efecto en deserción, reprobación, eficiencia terminal y titulación.',
 [E('Tutores, tutorados y sesiones del semestre', 'Tutoría académica', 'Cada corte'), E('Capacitación de tutores', 'Tutoría académica', MAR), E('Evaluación del programa por los estudiantes', 'Tutoría académica', MAR)],
 ['Integra el reporte semestral de tutoría.', 'Cruza la atención con los índices de la ficha 2.3.', 'Propone ajustes cuando no hay efecto.'],
 ['Reúne una muestra de registros sin datos personales.'], ['Tutoría académica entrega el reporte.'],
 ['Reporte del semestre.'], ['Reporte del semestre.', 'Evaluación por estudiantes.', 'Análisis anual de impacto.'],
 ['Capacitación de tutores.', 'Participación de profesores de tiempo completo.', 'Evaluación del programa y su impacto.'],
 [C('2.3', 'recibir los índices por cohorte'), C('2.2', 'recibir a los estudiantes en riesgo')], 'Dos reportes y un análisis anual de impacto.')
F['7.2'] = ficha('Mecanismos de asesoría académica para resolver problemas de aprendizaje y medición de su impacto en la reprobación.',
 [E('Asesorías impartidas por asignatura y profesor', 'Academias', 'Cada corte'), E('Reprobación por asignatura', 'Responsable de la ficha 2.3', 'Cada corte')],
 ['Lleva el registro de asesorías del semestre.', 'Compara la reprobación de las asignaturas con y sin asesoría.'],
 ['Captura el registro.'], [],
 ['Registro del semestre.'], ['Registro del semestre.', 'Análisis anual de impacto.'],
 ['Mecanismos de asesoría académica.', 'Impacto en los índices de reprobación.'],
 [C('2.3', 'recibir las asignaturas críticas')], 'Registro de ambos semestres y su efecto medido.')
F['7.3'] = ficha('La calidad de los servicios bibliotecarios, con prioridad a los acervos digitales: suficiencia del acervo frente a los programas, programa de adquisiciones con participación colegiada, suscripciones, servicios digitales, accesibilidad y opinión de los usuarios.',
 [E('Acervo por asignatura, bases de datos y suscripciones', 'Biblioteca', ANUAL), E('Estadística de uso y encuesta a usuarios', 'Biblioteca', ANUAL), E('Bibliografía de los programas de asignatura', 'Academias', ANUAL)],
 ['Contrasta la bibliografía de los programas con el acervo disponible.', 'Lleva a las academias la solicitud de adquisiciones.'],
 ['Prepara el contraste por asignatura.'], ['Biblioteca entrega acervo y estadística.'],
 [], ['Contraste de bibliografía contra acervo.', 'Solicitud de adquisiciones.', 'Estadística y encuesta de usuarios.'],
 ['Acervo suficiente y actualizado.', 'Programa de adquisiciones.', 'Servicios digitales.', 'Adaptaciones de accesibilidad.', 'Opinión de los usuarios.'],
 [C('1.4', 'usar la bibliografía de los programas')], 'Contraste anual y solicitud de adquisiciones documentada.')
F['7.4'] = ficha('La plataforma tecnológica de aprendizaje con la que se crean, administran y da seguimiento a contenidos y actividades. Es indispensable para programas a distancia o mixtos y para los niveles consolidado e internacional.',
 [E('Plataforma en uso, funciones y asignaturas que la usan', 'El área de cómputo', 'Cada corte'), E('Soporte, disponibilidad e incidentes', 'El área de cómputo', ANUAL)],
 ['Lleva la relación de asignaturas que usan la plataforma.', 'Documenta sus funciones y su disponibilidad.'],
 ['Reúne capturas y reportes de uso.'], ['El área de cómputo entrega los reportes.'],
 ['Uso del semestre.'], ['Uso del semestre.', 'Reporte anual de disponibilidad.'],
 ['Gestión de usuarios, contenidos y actividades.', 'Seguimiento y evaluación en la plataforma.'],
 [C('7.5', 'compartir los materiales alojados')], 'Uso documentado en ambos semestres.')
F['7.5'] = ficha('Que el material y los recursos de aprendizaje tengan una estructura didáctica funcional, apoyen el aprendizaje autónomo y permitan interacción.',
 [E('Materiales digitales por asignatura', 'Docentes', 'Cada corte'), E('Criterios institucionales de diseño de materiales', 'Subdirección Académica', UNA)],
 ['Reúne una muestra de materiales por área de conocimiento.', 'Verifica su estructura didáctica.'],
 ['Clasifica los materiales por asignatura.'], [],
 ['Muestra del semestre.'], ['Muestra del semestre.', 'Inventario de materiales.'],
 ['Estructura didáctica de los materiales.', 'Apoyo al aprendizaje autónomo.'],
 [C('7.4', 'usar la plataforma')], 'Muestra de ambos semestres e inventario anual.')
F['7.6'] = ficha('El perfil y la actuación de quienes intervienen en el aprendizaje con tecnología: profesores, tutores, estudiantes y personal de soporte de la plataforma.',
 [E('Roles definidos y personal de soporte', 'El área de cómputo', ANUAL), E('Capacitación de cada actor en la plataforma', 'Educación Continua', ANUAL)],
 ['Describe los roles y su capacitación.'], ['Reúne las constancias.'], ['El área de cómputo describe el soporte.'],
 [], ['Descripción de roles y capacitación del año.'],
 ['Perfil de los actores del aprendizaje.', 'Soporte técnico de la plataforma.'],
 [C('6.8', 'usar la relación de competencias digitales')], 'Roles descritos y capacitación documentada.')
F['7.7'] = ficha('La agenda digital y el modelo híbrido: ancho de banda, cursos virtuales, repositorios de recursos, metodologías innovadoras, certificación docente, seguridad de la infraestructura y sistemas de gestión del aprendizaje.',
 [E('Ancho de banda y cobertura de red', 'El área de cómputo', ANUAL), E('Cursos en modalidad virtual o híbrida', 'Coordinación de la carrera', 'Cada corte'), E('Repositorios y licencias vigentes', 'El área de cómputo', ANUAL)],
 ['Integra el estado anual de la agenda digital.', 'Lleva la relación de cursos virtuales o híbridos.'],
 ['Reúne los datos de red y licencias.'], ['El área de cómputo entrega los datos.'],
 ['Cursos virtuales o híbridos del semestre.'], ['Cursos virtuales o híbridos del semestre.', 'Estado anual de la agenda digital.'],
 ['Conectividad.', 'Cursos virtuales.', 'Repositorios.', 'Metodologías innovadoras.', 'Seguridad y licencias.'],
 [C('6.8', 'recibir la certificación docente'), C('8.2', 'compartir el inventario de equipo y red')], 'Estado anual documentado.')
F['7.8'] = ficha('Estrategias para garantizar el acceso al aprendizaje a todas las poblaciones: prevención del abandono, certificación de competencias, proyectos de servicio a la comunidad, inclusión de personas con discapacidad y proyectos sociales con beneficio para estudiantes y entorno.',
 [E('Becas y apoyos por tipo', 'El área de becas', MAR), E('Estudiantes con discapacidad atendidos y adecuaciones', 'El área de apoyo al estudiante', MAR), E('Proyectos de servicio a la comunidad', 'Extensión y Vinculación', MAR)],
 ['Integra el reporte anual de inclusión y acceso.', 'Señala las adecuaciones pendientes.'],
 ['Reúne los datos de cada área.'], ['El área de becas y Extensión y Vinculación entregan sus reportes.'],
 [], ['Reporte anual de inclusión, apoyos y proyectos sociales.'],
 ['Prevención del abandono.', 'Certificación de competencias.', 'Proyectos de servicio a la comunidad.', 'Inclusión de personas con discapacidad.'],
 [C('9.2', 'compartir las becas'), C('10.1', 'compartir los proyectos sociales')], 'Reporte anual con adecuaciones atendidas.')

# ---------------------------------------------------------------- 8. Infraestructura y equipamiento
F['8.1'] = ficha('Suficiencia y uso eficiente de aulas, laboratorios, talleres y cubículos según la matrícula, con accesibilidad, mantenimiento preventivo y correctivo y programas de seguridad, higiene y protección civil.',
 [E('Inventario de espacios y su capacidad', 'Subdirección Administrativa', ANUAL), E('Bitácoras de mantenimiento', 'Jefes de laboratorio y servicios generales', 'Cada corte'), E('Programa de protección civil y simulacros', 'Protección civil', ANUAL)],
 ['Relaciona los espacios con la matrícula y los horarios.', 'Reúne las bitácoras de mantenimiento.', 'Señala lo que falta.'],
 ['Reúne bitácoras y programas.'], ['Subdirección Administrativa entrega el inventario.'],
 ['Bitácoras del semestre.'], ['Bitácoras del semestre.', 'Inventario anual y análisis de suficiencia.', 'Programa de protección civil.'],
 ['Aulas, laboratorios y talleres suficientes.', 'Cubículos para el profesorado.', 'Accesibilidad.', 'Mantenimiento.', 'Seguridad e higiene.'],
 [C('8.2', 'compartir el inventario de equipo'), C('4.3', 'sustentar la inversión')], 'Inventario anual y bitácoras de ambos semestres.')
F['8.2'] = ficha('Equipo de cómputo, audiovisual y de comunicaciones adecuado para estudiantes, profesores y personal, red en los espacios de estudio, software con licencia vigente o libre y mantenimiento que mantenga los equipos en servicio.',
 [E('Inventario de equipo de cómputo por laboratorio y su antigüedad', 'El área de cómputo', ANUAL), E('Software y licencias', 'El área de cómputo', ANUAL), E('Mantenimiento y equipos fuera de servicio', 'El área de cómputo', 'Cada corte')],
 ['Calcula la relación de estudiantes por equipo.', 'Contrasta el software disponible con el que piden los programas.', 'Reporta el porcentaje de equipos en servicio.'],
 ['Reúne inventarios y licencias.'], ['El área de cómputo entrega los inventarios.'],
 ['Equipos en servicio en el semestre.'], ['Equipos en servicio en el semestre.', 'Inventario anual, licencias y análisis.'],
 ['Equipo de cómputo adecuado.', 'Equipo audiovisual.', 'Red e internet.', 'Software con licencia.', 'Mantenimiento.'],
 [C('8.1', 'compartir los espacios'), C('7.7', 'aportar a la agenda digital')], 'Inventario anual y porcentaje de equipos en servicio en cada corte.')

# ---------------------------------------------------------------- 9. Resultados de aprendizaje
F['9.1'] = ficha('Un proceso sistemático para evaluar el logro del perfil de egreso durante la trayectoria, con competencias genéricas y específicas, la opinión de los grupos de interés y acciones de mejora basadas en sus resultados.',
 [E('Competencias de egreso y asignaturas donde se evalúan', 'Responsable de la ficha 1.8', 'Una vez; se revisa cada año'), E('Instrumento y resultados por asignatura que evalúa', 'Docentes', 'Cada corte, al cierre de calificaciones'), E('Muestra de trabajos de estudiantes por nivel de desempeño', 'Docentes', 'Cada corte'), E('Opinión de egresados y empleadores sobre las competencias', 'Responsable de la ficha 10.3', MAR)],
 ['Publica al inicio del semestre qué asignaturas evalúan qué competencia y con qué instrumento.', 'Recoge resultados y muestras al cierre del semestre.', 'Consolida el logro por competencia contra su meta y lo lleva a análisis colegiado.', 'Entrega los hallazgos al sistema interno de calidad.'],
 ['A cargo de una o más competencias: reúne los resultados de sus asignaturas.', 'Revisa que las rúbricas distingan niveles de desempeño.'], ['Los docentes entregan instrumento, resultados y muestra.'],
 ['Resultados por competencia del semestre con muestra de trabajos.'], ['Resultados por competencia del semestre con muestra de trabajos.', 'Reporte anual de logro del perfil de egreso.', 'Minuta de análisis.'],
 ['Evaluación del logro del perfil de egreso.', 'Opinión de los grupos de interés.', 'Pertinencia de las intervenciones de mejora.'],
 [C('1.8', 'recibir la matriz de competencias'), C('5.1', 'entregar los hallazgos'), C('10.3', 'recibir la opinión de egresados y empleadores')], 'Todas las competencias evaluadas en el año y su análisis colegiado.')
F['9.2'] = ficha('Estrategias de apoyo al desempeño: becas para alto rendimiento y para estudiantes de escasos recursos, difusión de becas externas, reconocimientos y difusión de los procedimientos.',
 [E('Becas otorgadas por tipo y estudiantes beneficiados', 'El área de becas', 'Cada corte'), E('Reconocimientos y premiaciones', 'Coordinación de la carrera', MAR), E('Difusión de convocatorias', 'El área de becas y Difusión', 'Cada corte')],
 ['Lleva el registro de becas y reconocimientos.', 'Documenta la difusión de convocatorias.'],
 ['Reúne convocatorias y listas, sin datos personales.'], ['El área de becas entrega la estadística.'],
 ['Becas y difusión del semestre.'], ['Becas y difusión del semestre.', 'Reconocimientos del año.'],
 ['Programas de becas.', 'Difusión de becas externas.', 'Estímulos y reconocimientos.'],
 [C('7.8', 'aportar a la prevención del abandono')], 'Registro de ambos semestres.')

# ---------------------------------------------------------------- 10. Resultados de gestión
F['10.1'] = ficha('Una definición y estrategia institucional de responsabilidad social universitaria aplicada en la carrera, con resultados medibles.',
 [E('Política institucional de responsabilidad social', 'Planeación', UNA), E('Proyectos y acciones de la carrera con impacto social', 'Extensión y Vinculación y docentes', 'Cada corte')],
 ['Lleva el registro de acciones con su beneficiario y resultado.', 'Relaciona cada acción con la estrategia institucional.'],
 ['Reúne la evidencia de cada acción.'], ['Extensión y Vinculación informa los proyectos.'],
 ['Acciones del semestre.'], ['Acciones del semestre.', 'Resultados medibles del año.'],
 ['Definición y estrategia de responsabilidad social.', 'Aplicación en la carrera.', 'Resultados medibles.'],
 [C('3.1', 'compartir las acciones de sustentabilidad'), C('7.8', 'compartir los proyectos sociales')], 'Acciones documentadas en ambos semestres con sus resultados.')
F['10.2'] = ficha('Convenios con los sectores productivo y social para visitas, prácticas y estadías, con normativa, becas de empresas, un consejo de vinculación que participe en la actualización del plan y medición del alcance de la vinculación.',
 [E('Convenios vigentes y actividades realizadas', 'Extensión y Vinculación', 'Cada corte'), E('Estudiantes y profesores en visitas, prácticas y estadías', 'Extensión y Vinculación', 'Cada corte'), E('Actas del consejo de vinculación o su equivalente', 'Coordinación de la carrera', MAR)],
 ['Lleva la relación de convenios con sus actividades y productos.', 'Convoca al consejo de vinculación y registra sus aportaciones al plan.'],
 ['Reúne convenios y constancias.'], ['Extensión y Vinculación entrega la relación.'],
 ['Actividades de vinculación del semestre.'], ['Actividades de vinculación del semestre.', 'Convenios vigentes.', 'Acta del consejo de vinculación.'],
 ['Convenios y su aprovechamiento.', 'Normativa de prácticas y estadías.', 'Becas de empresas.', 'Consejo de vinculación.', 'Medición del alcance.'],
 [C('1.1', 'aportar la participación de los sectores productivos'), C('1.6', 'sustentar la flexibilidad'), C('10.5', 'vincular los trabajos recepcionales')], 'Convenios vigentes con actividad documentada y una sesión anual del consejo.')
F['10.3'] = ficha('Bases de datos actualizadas de egresados, encuestas periódicas a egresados y empleadores, análisis de sus resultados y su uso para actualizar el plan; además, participación de los egresados en la mejora de la carrera.',
 [E('Padrón de egresados con datos de contacto', 'Servicios Escolares y Titulación', ANUAL), E('Encuestas a egresados y a empleadores', 'Extensión y Vinculación', ANUAL), E('Actividades con egresados: conferencias, cursos', 'Coordinación de la carrera', 'Cada corte')],
 ['Coordina la aplicación anual de las encuestas.', 'Redacta el análisis y lo entrega al Comité de Currículo.', 'Documenta la participación de egresados.'],
 ['Procesa las encuestas.', 'Mantiene el padrón.'], ['Extensión y Vinculación aplica las encuestas.'],
 ['Actividades con egresados.'], ['Actividades con egresados.', 'Resultados y análisis de las encuestas.', 'Padrón actualizado.'],
 ['Base de datos de egresados.', 'Encuestas a empleadores y egresados.', 'Análisis y uso para actualizar el plan.', 'Participación de egresados.'],
 [C('5.1', 'entregar los resultados al sistema interno de calidad'), C('9.1', 'aportar la opinión sobre competencias'), C('1.7', 'sustentar la actualización del plan')], 'Encuestas aplicadas y analizadas una vez al año.')
F['10.4'] = ficha('La operación de un área de bolsa de trabajo: su lugar en el organigrama, quién la opera, estudiantes y egresados atendidos y empresas con las que se mantiene relación.',
 [E('Estudiantes y egresados atendidos y vacantes difundidas', 'Extensión y Vinculación', 'Cada corte'), E('Empresas con relación vigente', 'Extensión y Vinculación', ANUAL)],
 ['Integra el reporte de la bolsa de trabajo para la carrera.'], ['Reúne las listas.'], ['Extensión y Vinculación entrega el reporte.'],
 ['Atención del semestre.'], ['Atención del semestre.', 'Empresas vigentes y colocación del año.'],
 ['Área de bolsa de trabajo.', 'Estudiantes y egresados atendidos.', 'Empresas vinculadas.'],
 [C('10.3', 'compartir el padrón de egresados')], 'Reporte de ambos semestres.')
F['10.5'] = ficha('La calidad e impacto de los trabajos recepcionales: su vinculación con empresas e instituciones, con áreas prioritarias y con el plan de estudios, y el fomento de proyectos conjuntos con los sectores productivo y social.',
 [E('Trabajos recepcionales concluidos, su modalidad y su vínculo externo', 'Titulación (Traza FI ya lo registra)', 'Cada corte'), E('Proyectos con empresas o instituciones', 'Extensión y Vinculación y asesores', MAR)],
 ['Clasifica los trabajos por vínculo externo y área prioritaria.', 'Selecciona ejemplos con impacto demostrable.'],
 ['Prepara la tabla de trabajos del año.'], ['Titulación entrega la relación.'],
 ['Trabajos del semestre.'], ['Trabajos del semestre.', 'Análisis anual de vinculación e impacto.'],
 ['Vinculación de los trabajos con empresas.', 'Relación con áreas prioritarias y con el plan.', 'Proyectos conjuntos con el sector productivo y social.'],
 [C('2.4', 'compartir la titulación por opción'), C('10.2', 'usar los convenios')], 'Análisis anual con ejemplos de impacto.')

raiz = Path(__file__).resolve().parents[2]
perfil = json.loads((raiz / 'app/Modules/Acreditaciones/perfiles/conaic-mri2024.json').read_text(encoding='utf-8'))
nums = [h['num'] for c in perfil['estructura'] for h in c['hijos']]
faltan = [n for n in nums if n not in F]
sobran = [n for n in F if n not in nums]
assert not faltan and not sobran, (faltan, sobran)
for n, f in F.items():
    for c in f['coordina']:
        assert c['ficha'] in F, (n, c)
orden = {n: F[n] for n in nums}
dst = raiz / 'app/Modules/Acreditaciones/catalogo/conaic-mri2024.json'
dst.write_text(json.dumps({'perfil': 'conaic-mri2024', 'metas_plan': ['PD02-03', 'PD02-04'], 'rotulo_evidencias': 'Lo que el organismo evalúa en el criterio', 'fichas': orden}, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
print(len(orden), 'fichas ->', dst.name, dst.stat().st_size // 1024, 'KB')
