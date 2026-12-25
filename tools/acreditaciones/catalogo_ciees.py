#!/usr/bin/env python3
"""Fichas del catálogo de comisiones de acreditación para los CIEES (Marco General de Evaluación 2024, licenciatura escolarizada).

Una ficha por indicador. Los estándares de cada indicador se resumen con palabras propias.
Uso: python3 tools/acreditaciones/catalogo_ciees.py
"""
import json
from pathlib import Path

def E(dato, fuente, cuando='Cada corte'):
    return {'dato': dato, 'fuente': fuente, 'cuando': cuando}

def C(ficha, para):
    return {'ficha': ficha, 'para': para}

def ficha(pide, entradas, responsable, colaborador, areas, a, b, estandares, coordina, resultado):
    return dict(pide=pide, entradas=entradas, responsable=responsable, colaborador=colaborador, areas=areas, cortes={'A': a, 'B': b}, evidencias=estandares, coordina=coordina, resultado=resultado, cedulas=[])

UNA = 'Una vez; se actualiza si cambia'
ANUAL = 'Una vez al año'
MAR = 'Corte de febrero'
F = {}

F['1.1'] = ficha('Que la misión, la visión y los objetivos de la carrera sean claros, conocidos, aprobados en grupo colegiado y congruentes con los institucionales, y que un estudio de pertinencia muestre cómo la carrera responde a las necesidades de las partes interesadas y a las tendencias de la disciplina.',
 [E('Misión, visión y objetivos de la carrera con su acta de aprobación', 'Coordinación de la carrera', UNA), E('Estudio de pertinencia vigente', 'Comité de Currículo y Extensión y Vinculación', ANUAL), E('Misión y visión institucional y de la Facultad', 'Planeación', UNA)],
 ['Verifica que misión, visión y objetivos estén publicados y aprobados.', 'Redacta su congruencia con los institucionales y con los criterios orientadores del SEAES.', 'Pide cada año la actualización del estudio de pertinencia.'],
 ['Documenta la difusión entre estudiantes y profesores.'], ['Extensión y Vinculación aporta datos de empleadores y egresados.'],
 ['Difusión del semestre.'], ['Difusión del semestre.', 'Estudio de pertinencia actualizado.', 'Documento de congruencia, si hubo cambios.'],
 ['1.1.1 Misión y visión claras, conocidas y congruentes con las institucionales.', '1.1.2 Estudio de pertinencia con necesidades de las partes interesadas y tendencias de la disciplina.', '1.1.3 Objetivos claros y pertinentes para el contexto.'],
 [C('3.3', 'usar el estudio de pertinencia en la revisión del plan'), C('8.3', 'recibir la opinión de egresados y empleadores')], 'Misión, visión y objetivos vigentes y difundidos, y un estudio de pertinencia con no más de un año.')
F['2.1'] = ficha('Que la carrera opere conforme a su marco normativo y lo difunda, tenga un plan de trabajo anual con compromisos y acciones, use los resultados de su evaluación interna y externa para mejorar y difunda la instancia que defiende los derechos de estudiantes y profesores.',
 [E('Normativa aplicable y medios de difusión', 'Coordinación de la carrera', UNA), E('Plan de trabajo anual de la carrera y su avance', 'Coordinación de la carrera (Traza FI registra las metas del Plan de Desarrollo)', 'Cada corte'), E('Resultados de evaluaciones internas y externas y su atención', 'Coordinación de la carrera', MAR), E('Difusión de la Defensoría de los derechos universitarios', 'Coordinación de la carrera', 'Cada corte')],
 ['Elabora el plan de trabajo anual y reporta su avance en cada corte.', 'Lleva el seguimiento de las recomendaciones de la evaluación anterior.', 'Documenta la difusión de la normativa y de la Defensoría.'],
 ['Reúne la evidencia de difusión.', 'Captura el avance del plan de trabajo.'], ['Planeación entrega el avance de metas.'],
 ['Avance del plan de trabajo.', 'Difusión del semestre.'], ['Avance del plan de trabajo y cierre del año.', 'Atención a recomendaciones.', 'Plan de trabajo del año siguiente.'],
 ['2.1.1 Alineación al marco normativo, difundido y aplicado.', '2.1.2 Plan de trabajo anual con compromisos y acciones.', '2.1.3 Evaluación interna y externa cuyos resultados se usan para mejorar.', '2.1.4 Difusión de la instancia que defiende derechos de estudiantes y profesores.'],
 [C('2.2', 'ligar los recursos a las metas del plan de trabajo'), C('4.1', 'incorporar el plan de mejora de trayectoria')], 'Plan de trabajo anual con avance en ambos cortes y recomendaciones con seguimiento.')
F['2.2'] = ficha('Que los recursos para operar la carrera sean suficientes y se ejerzan a tiempo para cumplir las metas del plan de trabajo anual.',
 [E('Presupuesto asignado y ejercido por rubro', 'Subdirección Administrativa', ANUAL), E('Metas del plan de trabajo que requieren recursos', 'Responsable de la ficha 2.1', ANUAL)],
 ['Relaciona el gasto con las metas del plan de trabajo.', 'Señala las metas que no se cumplieron por falta o retraso de recursos.'],
 ['Prepara la tabla de recursos contra metas.'], ['Subdirección Administrativa entrega el reporte.'],
 [], ['Tabla anual de recursos contra metas.'],
 ['2.2.1 Recursos suficientes y ejercidos oportunamente para las metas del plan anual.'],
 [C('2.1', 'recibir el plan de trabajo'), C('6.2', 'atender necesidades de infraestructura')], 'Reporte anual que ligue recursos y metas.')
F['2.3'] = ficha('Que la estructura organizacional permita lograr los objetivos de la carrera y que quienes la gestionan tengan el perfil adecuado.',
 [E('Organigrama y manual de organización', 'Planeación', UNA), E('Currículum del coordinador y del personal de gestión', 'Coordinación de la carrera', UNA)],
 ['Mantiene vigentes organigrama y funciones.', 'Reúne los currículum del personal de gestión.'],
 ['Reúne los documentos.'], [],
 [], ['Organigrama, funciones y currículum vigentes.'],
 ['2.3.1 Estructura organizacional que permite lograr objetivos y metas.', '2.3.2 Personal de gestión con el perfil adecuado.'],
 [C('2.1', 'sustentar la operación del plan de trabajo')], 'Documentos de organización vigentes.')
F['3.1'] = ficha('Que el perfil de egreso sea congruente con el modelo educativo y describa las competencias requeridas, que el diseño del plan conduzca a ese perfil y que se asegure la originalidad de trabajos de investigación, materiales y trabajos de titulación.',
 [E('Perfil de egreso y modelo educativo institucional', 'Coordinación de la carrera', UNA), E('Mapa curricular y su relación con el perfil de egreso', 'Academias', 'Una vez; se revisa cada año'), E('Uso de herramientas de detección de similitud en titulación', 'Titulación', MAR)],
 ['Redacta la congruencia del perfil con el modelo educativo.', 'Elabora la matriz de unidades de aprendizaje contra competencias del perfil.', 'Documenta cómo se verifica la originalidad.'],
 ['Captura la matriz.'], ['Titulación informa el procedimiento de verificación de originalidad.'],
 [], ['Matriz de plan contra perfil de egreso.', 'Procedimiento y reporte de verificación de originalidad.'],
 ['3.1.1 Perfil de egreso congruente con el modelo educativo y con competencias claras.', '3.1.2 Diseño del plan alineado al modelo, que conduce al perfil.', '3.1.3 Originalidad asegurada con tecnología y revisión manual.'],
 [C('8.1', 'entregar las competencias cuyo logro se evalúa'), C('3.3', 'revisar la pertinencia del plan')], 'Matriz vigente y verificación de originalidad documentada.')
F['3.2'] = ficha('Que los estudiantes conozcan desde el inicio el propósito de la carrera, el modelo educativo y cómo se les evaluará, y que las estrategias de enseñanza sean congruentes con el modelo y con la evaluación de cada unidad de aprendizaje.',
 [E('Programa del curso de inducción y encuadre de cada unidad de aprendizaje', 'Coordinación de la carrera y docentes', 'Cada corte'), E('Planeaciones didácticas e instrumentos de evaluación', 'Docentes', 'Cada corte')],
 ['Documenta la inducción y el encuadre de los cursos.', 'Revisa una muestra de planeaciones por área para verificar la congruencia entre estrategia y evaluación.'],
 ['Reúne la muestra de planeaciones e instrumentos.'], [],
 ['Inducción y muestra de planeaciones.'], ['Inducción y muestra de planeaciones.', 'Análisis anual de congruencia.'],
 ['3.2.1 Los estudiantes conocen propósito, modelo educativo y estrategias de evaluación.', '3.2.2 Estrategias de enseñanza congruentes con el modelo y con la evaluación.'],
 [C('8.1', 'usar los instrumentos de evaluación')], 'Muestra de ambos semestres y un análisis anual.')
F['3.3'] = ficha('Que el plan de estudios incorpore el contexto para mantenerse pertinente y actual en enfoques, metodologías y contenido, y que un grupo colegiado lo evalúe.',
 [E('Actas del Comité de Currículo y de academias', 'Presidentes de academia', 'Cada corte'), E('Estudio de pertinencia', 'Responsable de la ficha 1.1', ANUAL), E('Fecha y alcance de la última actualización', 'Coordinación de la carrera', 'Una vez')],
 ['Reúne las actas donde se evalúa el plan.', 'Registra cada propuesta de cambio y su estado.'],
 ['Lleva el índice de actas.'], [],
 ['Actas del semestre.'], ['Actas del semestre.', 'Estado de las propuestas de cambio.'],
 ['3.3.1 El plan integra el contexto y es evaluado por un grupo colegiado.'],
 [C('1.1', 'recibir el estudio de pertinencia'), C('8.3', 'considerar la opinión de egresados')], 'Evaluación colegiada documentada en ambos semestres. Este indicador alimenta la reestructuración del plan.')
F['3.4'] = ficha('Que el plan promueva y evalúe el desarrollo humano integral: pensamiento crítico, autoaprendizaje, autonomía, trabajo colaborativo, solución de problemas del entorno, respeto a la diversidad y cuidado del planeta; y que integre la enseñanza y evaluación de lenguas originarias o extranjeras.',
 [E('Actividades de formación integral y participación', 'Difusión Cultural (Traza FI registra los eventos)', 'Cada corte'), E('Unidades de aprendizaje y actividades que desarrollan esas competencias', 'Academias', 'Una vez; se revisa cada año'), E('Resultados de la enseñanza de lenguas', 'El área de lenguas', 'Cada corte')],
 ['Elabora la matriz de competencias de desarrollo integral contra cursos y actividades.', 'Integra el reporte semestral de participación y de lenguas.', 'Describe cómo se evalúan esas competencias.'],
 ['Reúne programas y listas.'], ['Difusión Cultural y el área de lenguas entregan sus reportes.'],
 ['Reporte del semestre.'], ['Reporte del semestre.', 'Matriz y procedimiento de evaluación.'],
 ['3.4.1 Actividades que promueven pensamiento crítico y autoaprendizaje.', '3.4.2 Procedimientos para evaluar el desarrollo humano integral.', '3.4.3 Enseñanza y evaluación de lenguas originarias o extranjeras.'],
 [C('6.4', 'usar los espacios para el desarrollo integral'), C('3.5', 'compartir las actividades con impacto social')], 'Dos reportes semestrales y la matriz vigente.')
F['3.5'] = ficha('Que lo aprendido permita plantear soluciones a problemas locales desde la disciplina, y que los resultados de prácticas profesionales y servicio social estén alineados con el perfil de egreso y beneficien a la zona de influencia.',
 [E('Proyectos de estudiantes que atienden problemas locales', 'Docentes', 'Cada corte'), E('Prácticas profesionales y servicio social: lugar, actividad y evaluación', 'Extensión y Vinculación', 'Cada corte')],
 ['Selecciona cada semestre proyectos que atiendan problemas del entorno.', 'Relaciona las actividades de prácticas y servicio social con competencias del perfil.'],
 ['Reúne los proyectos y los reportes.'], ['Extensión y Vinculación entrega los reportes.'],
 ['Proyectos y reportes del semestre.'], ['Proyectos y reportes del semestre.', 'Análisis anual de alineación con el perfil.'],
 ['3.5.1 Conocimientos que permiten plantear soluciones a problemas locales.', '3.5.2 Prácticas y servicio social alineados al perfil y con beneficio social.'],
 [C('4.3', 'compartir las prácticas y estancias'), C('8.3', 'documentar la vinculación con el entorno')], 'Proyectos documentados en ambos semestres y un análisis anual.')
F['4.1'] = ficha('Un sistema de información escolar con datos de características y necesidades de los estudiantes, un seguimiento de trayectoria que detecte pronto los factores de reprobación para actuar, y la revisión periódica de los indicadores de ingreso, egreso y titulación dentro de un plan de mejora.',
 [E('Ingreso, bajas, reprobación, egreso y titulación por cohorte', 'Servicios Escolares', 'Cada corte, un mes después del cierre de calificaciones'), E('Caracterización de nuevo ingreso', 'Tutoría académica', MAR), E('Reprobación por unidad de aprendizaje', 'Servicios Escolares', 'Cada corte')],
 ['Construye la tabla de indicadores por cohorte.', 'Presenta el análisis a las academias y registra las acciones.', 'Mide en el corte siguiente si las acciones funcionaron.'],
 ['Calcula y grafica los indicadores.', 'Identifica las unidades de aprendizaje críticas.'], ['Servicios Escolares entrega los datos un mes después del cierre del semestre.'],
 ['Indicadores del periodo, análisis y acciones.'], ['Indicadores del periodo, análisis y acciones.', 'Resultado de las acciones del año.'],
 ['4.1.1 Sistema de información con características y necesidades de los estudiantes.', '4.1.2 Seguimiento que detecta factores de riesgo y permite actuar.', '4.1.3 Revisión periódica de ingreso, egreso y titulación en un plan de mejora.'],
 [C('4.2', 'dirigir tutoría y asesoría'), C('2.1', 'aportar al plan de trabajo anual'), C('7.1', 'usar el sistema de administración escolar')], 'Serie de indicadores al día y al menos una acción con efecto medido.')
F['4.2'] = ficha('Que haya medidas de apoyo para estudiantes en vulnerabilidad o rezago y estímulo a los sobresalientes, y que tutorías y asesorías tengan un efecto positivo en permanencia, egreso y titulación en tiempo.',
 [E('Reporte de tutoría y asesoría', 'Tutoría académica', 'Cada corte'), E('Apoyos a estudiantes en vulnerabilidad y a sobresalientes', 'El área de becas y la coordinación', 'Cada corte'), E('Indicadores por cohorte', 'Responsable de la ficha 4.1', 'Cada corte')],
 ['Integra el reporte semestral de tutoría, asesoría y apoyos.', 'Cruza la atención con los indicadores por cohorte.'],
 ['Reúne una muestra de registros sin datos personales.'], ['Tutoría académica entrega el reporte.'],
 ['Reporte del semestre.'], ['Reporte del semestre.', 'Análisis anual de impacto.'],
 ['4.2.1 Apoyo a estudiantes en vulnerabilidad o rezago y estímulo a sobresalientes.', '4.2.2 Tutorías y asesorías con impacto en permanencia, egreso y titulación.'],
 [C('4.1', 'recibir los indicadores'), C('7.3', 'compartir las becas'), C('8.2', 'identificar a los estudiantes sobresalientes')], 'Dos reportes y un análisis anual de impacto.')
F['4.3'] = ficha('Que visitas, prácticas y estancias contribuyan al perfil de egreso, con reglamento y convenio, y que exista un sistema de seguimiento, supervisión y evaluación que verifique su impacto.',
 [E('Convenios vigentes y reglamento de prácticas', 'Extensión y Vinculación', ANUAL), E('Estudiantes en visitas, prácticas y estancias, con su evaluación', 'Extensión y Vinculación y docentes', 'Cada corte')],
 ['Lleva la relación de visitas, prácticas y estancias con su convenio.', 'Reúne las evaluaciones del supervisor externo y del docente.'],
 ['Reúne convenios y evaluaciones.'], ['Extensión y Vinculación entrega la relación.'],
 ['Actividades del semestre con su evaluación.'], ['Actividades del semestre con su evaluación.', 'Convenios vigentes.', 'Análisis anual de impacto.'],
 ['4.3.1 Visitas, prácticas y estancias con reglamento y convenio, que aportan al perfil.', '4.3.2 Seguimiento, supervisión y evaluación de su impacto.'],
 [C('3.5', 'compartir los resultados de prácticas'), C('8.3', 'documentar la vinculación')], 'Actividades documentadas en ambos semestres con su evaluación.')
F['5.1'] = ficha('Que la composición y el perfil de la planta permitan lograr las competencias del perfil de egreso, y que se promueva su desarrollo disciplinar, pedagógico y de investigación.',
 [E('Planta del año por categoría, grado y área', 'Subdirección Administrativa y la coordinación', ANUAL), E('Asignaturas que imparte cada profesor', 'Plan horario (Traza FI ya lo registra)', 'Cada corte'), E('Cursos de formación tomados por la planta', 'Educación Continua y cada profesor', 'Cada corte')],
 ['Integra la tabla de la planta y verifica la afinidad con lo que imparte.', 'Lleva el registro de formación por profesor.'],
 ['Captura tabla y registro.'], ['Subdirección Administrativa y Educación Continua entregan sus datos.'],
 ['Planta y formación del semestre.'], ['Planta y formación del semestre.', 'Análisis anual del perfil de la planta.'],
 ['5.1.1 Composición y perfil de la planta adecuados al modelo y a la disciplina.', '5.1.2 Promoción del desarrollo profesional del personal académico.'],
 [C('5.2', 'entregar la planta para su evaluación')], 'Tabla anual de la planta y registro de formación de ambos semestres.')
F['5.2'] = ficha('Que la evaluación del desarrollo profesional sea periódica y colegiada y genere mejoras, que la evaluación del desempeño siga criterios publicados y retroalimente al profesor, y que la selección y continuidad de la planta respondan a las necesidades de la carrera.',
 [E('Resultados de la evaluación docente', 'Subdirección Académica', 'Cada corte'), E('Criterios de evaluación publicados', 'Subdirección Académica', UNA), E('Contrataciones y concursos del año', 'Subdirección Académica', MAR)],
 ['Integra los resultados a nivel carrera, sin exhibir nombres.', 'Documenta la retroalimentación a los profesores.', 'Relaciona la evaluación con la formación ofrecida.'],
 ['Prepara las tablas de resultados.'], ['Subdirección Académica entrega los resultados.'],
 ['Evaluación del semestre.'], ['Evaluación del semestre.', 'Acciones derivadas y contrataciones del año.'],
 ['5.2.1 Evaluación periódica y colegiada del desarrollo profesional.', '5.2.2 Evaluación del desempeño con criterios publicados y retroalimentación.', '5.2.3 Selección, continuidad y suficiencia de la planta.'],
 [C('5.1', 'orientar la formación de la planta')], 'Evaluación de ambos semestres con acciones derivadas.')
F['6.1'] = ficha('Que las actividades se realicen en un ambiente saludable y seguro, con instalaciones y protocolos suficientes para toda la comunidad, incluidas personas con discapacidad y eventos imprevistos, y que se aplique el protocolo contra el acoso y la violencia de género.',
 [E('Programa de protección civil, simulacros y condiciones de seguridad', 'Protección civil', ANUAL), E('Adecuaciones de accesibilidad', 'Subdirección Administrativa', ANUAL), E('Aplicación del protocolo contra la violencia de género, sin datos personales', 'La instancia que lo aplica', MAR)],
 ['Integra el reporte anual de seguridad y accesibilidad.', 'Documenta la difusión del protocolo en cada semestre.'],
 ['Reúne constancias de simulacros y de difusión.'], ['Protección civil entrega su programa.'],
 ['Difusión del protocolo.'], ['Difusión del protocolo.', 'Reporte anual de seguridad, accesibilidad y aplicación del protocolo.'],
 ['6.1.1 Ambiente saludable y espacios seguros.', '6.1.2 Instalaciones y protocolos para toda la comunidad y para imprevistos.', '6.1.3 Protocolo contra el acoso y la violencia de género aplicado.'],
 [C('7.3', 'compartir los servicios de bienestar'), C('6.2', 'usar el inventario de espacios')], 'Reporte anual y difusión documentada en ambos semestres.')
F['6.2'] = ficha('Que la infraestructura académica e informática y los servicios técnicos sean suficientes y pertinentes para la enseñanza y se actualicen periódicamente.',
 [E('Inventario de aulas, laboratorios y equipo', 'Subdirección Administrativa y jefes de laboratorio', ANUAL), E('Bitácoras de uso y mantenimiento', 'Jefes de laboratorio', 'Cada corte'), E('Software, licencias y red', 'El área de cómputo', ANUAL)],
 ['Relaciona la infraestructura con la matrícula y con las prácticas de cada curso.', 'Reúne las bitácoras y señala lo que falta.'],
 ['Reúne inventarios y bitácoras.'], ['Laboratorios y cómputo entregan sus inventarios.'],
 ['Bitácoras del semestre.'], ['Bitácoras del semestre.', 'Inventario anual y análisis de suficiencia.'],
 ['6.2.1 Infraestructura académica e informática suficiente, pertinente y actualizada.'],
 [C('2.2', 'sustentar la inversión')], 'Inventario anual y bitácoras de ambos semestres.')
F['6.3'] = ficha('Que la biblioteca o centro de información ofrezca formación de usuarios, servicios y horarios pertinentes para la carrera.',
 [E('Servicios, horarios y cursos de formación de usuarios', 'Biblioteca', ANUAL), E('Estadística de uso por estudiantes de la carrera', 'Biblioteca', ANUAL)],
 ['Solicita el reporte anual y lo contrasta con la bibliografía de los programas.'],
 ['Prepara el contraste.'], ['Biblioteca entrega el reporte.'],
 [], ['Reporte anual de biblioteca y contraste con la bibliografía.'],
 ['6.3.1 Biblioteca con formación de usuarios, servicios y horarios pertinentes.'],
 [C('6.2', 'compartir los recursos informáticos')], 'Reporte anual.')
F['6.4'] = ficha('Que la infraestructura sea adecuada para ofrecer actividades que contribuyan al desarrollo humano integral.',
 [E('Espacios deportivos, culturales y de convivencia y su uso', 'Difusión Cultural y Subdirección Administrativa', ANUAL)],
 ['Describe los espacios y su uso por estudiantes de la carrera.'],
 ['Reúne la información.'], ['Difusión Cultural informa el uso.'],
 [], ['Descripción y uso anual de los espacios.'],
 ['6.4.1 Infraestructura adecuada para actividades de desarrollo humano integral.'],
 [C('3.4', 'sustentar las actividades de formación integral')], 'Descripción anual con datos de uso.')
F['7.1'] = ficha('Que el sistema de administración escolar gestione con eficacia y oportunidad inscripción, pagos, expedición de documentos y titulación.',
 [E('Trámites atendidos y tiempos de respuesta', 'Servicios Escolares y Titulación (Traza FI registra trámites y turnos)', 'Cada corte'), E('Satisfacción de los estudiantes con los trámites', 'Planeación', ANUAL)],
 ['Reúne los indicadores de atención del semestre.', 'Analiza la satisfacción y propone mejoras.'],
 ['Prepara las tablas.'], ['Servicios Escolares entrega los indicadores.'],
 ['Indicadores del semestre.'], ['Indicadores del semestre.', 'Encuesta de satisfacción y acciones.'],
 ['7.1.1 Administración escolar eficaz y oportuna.'],
 [C('4.1', 'compartir el sistema de información escolar')], 'Indicadores de ambos semestres y una encuesta anual.')
F['7.2'] = ficha('Un programa de movilidad de estudiantes y egresados con propósitos ligados al perfil de egreso, criterios flexibles de reconocimiento de créditos y movilidad del personal académico con programas afines.',
 [E('Estudiantes y profesores en movilidad nacional e internacional', 'El área de movilidad y cada profesor', MAR), E('Criterios de reconocimiento de créditos', 'Servicios Escolares', UNA), E('Convenios vigentes', 'Extensión y Vinculación', ANUAL)],
 ['Lleva el registro anual de movilidad.', 'Documenta el reconocimiento de créditos de cada caso.'],
 ['Reúne constancias.'], ['Servicios Escolares informa las equivalencias.'],
 [], ['Registro anual de movilidad y reconocimiento de créditos.'],
 ['7.2.1 Movilidad de estudiantes y egresados ligada al perfil de egreso.', '7.2.2 Criterios diversos y flexibles de reconocimiento de créditos.', '7.2.3 Movilidad del personal académico con programas afines.'],
 [C('5.1', 'registrar la movilidad como desarrollo de la planta')], 'Registro anual con sus casos documentados.')
F['7.3'] = ficha('Servicios de apoyo suficientes para la seguridad e integridad física y psicológica de los estudiantes, áreas adecuadas de convivencia, estudio y alimentación, y un programa de becas eficiente que dé seguimiento a los becarios.',
 [E('Servicios médicos y psicológicos y su uso', 'El área que presta el servicio', MAR), E('Becas otorgadas y desempeño de los becarios', 'El área de becas', 'Cada corte'), E('Áreas de convivencia, estudio y alimentación', 'Subdirección Administrativa', ANUAL)],
 ['Integra el reporte de servicios de bienestar.', 'Cruza las becas con la permanencia y el desempeño de los becarios, sin exhibir a personas.'],
 ['Reúne los datos de cada área.'], ['El área de becas entrega la estadística.'],
 ['Becas del semestre.'], ['Becas del semestre.', 'Reporte anual de bienestar y seguimiento de becarios.'],
 ['7.3.1 Servicios para la seguridad e integridad física y psicológica.', '7.3.2 Áreas de convivencia, estudio y alimentación adecuadas.', '7.3.3 Programa de becas eficiente con seguimiento.'],
 [C('4.2', 'apoyar a estudiantes en vulnerabilidad'), C('6.1', 'compartir las condiciones de seguridad')], 'Reporte anual y seguimiento de becarios en ambos semestres.')
F['8.1'] = ficha('Que el cumplimiento del perfil de egreso se evalúe sistemáticamente a lo largo de la trayectoria y sus resultados se usen para mejorar, que el perfil se retroalimente con la opinión de las partes interesadas y que se promueva la certificación de conocimientos y competencias.',
 [E('Competencias del perfil y unidades donde se evalúan', 'Responsable de la ficha 3.1', 'Una vez; se revisa cada año'), E('Instrumento, resultados y muestra de trabajos por unidad que evalúa', 'Docentes', 'Cada corte, al cierre de calificaciones'), E('Opinión de egresados y empleadores', 'Responsable de la ficha 8.3', MAR), E('Certificaciones obtenidas por estudiantes', 'Educación Continua y docentes', MAR)],
 ['Publica al inicio del semestre qué unidades evalúan qué competencia y con qué instrumento.', 'Recoge resultados y muestras al cierre.', 'Consolida el logro por competencia y lo lleva a análisis colegiado.', 'Registra los hallazgos y las acciones de mejora.'],
 ['A cargo de una o más competencias: reúne los resultados de sus unidades.', 'Lleva la relación de certificaciones.'], ['Los docentes entregan instrumento, resultados y muestra.'],
 ['Resultados por competencia del semestre con muestra.'], ['Resultados por competencia del semestre con muestra.', 'Reporte anual de logro del perfil, minuta de análisis y acciones.', 'Certificaciones del año.'],
 ['8.1.1 Logro del perfil evaluado sistemáticamente y usado para mejorar.', '8.1.2 Perfil retroalimentado con la satisfacción y observaciones de las partes interesadas.', '8.1.3 Certificación de conocimientos y competencias.'],
 [C('3.1', 'recibir la matriz del perfil'), C('8.3', 'recibir la opinión de egresados y empleadores'), C('2.1', 'aportar los hallazgos al plan de trabajo')], 'Todas las competencias evaluadas en el año, con análisis colegiado y al menos una acción de mejora cerrada.')
F['8.2'] = ficha('Que se promueva, reconozca y difunda el desempeño sobresaliente de los estudiantes en actividades científicas, tecnológicas, sociales o académicas, y que los destacados participen en experiencias que los preparen para estudios superiores.',
 [E('Premios, concursos y reconocimientos de estudiantes', 'Coordinación de la carrera y docentes', 'Cada corte'), E('Estudiantes en veranos de investigación, proyectos o ayudantías', 'Coordinación de Investigación y docentes', MAR)],
 ['Lleva el registro de logros y de su difusión.', 'Documenta la participación en investigación y docencia.'],
 ['Reúne constancias y publicaciones.'], [],
 ['Logros del semestre.'], ['Logros del semestre.', 'Participación anual en investigación.'],
 ['8.2.1 Desempeño sobresaliente promovido, reconocido y difundido.', '8.2.2 Estudiantes destacados en experiencias extracurriculares.'],
 [C('4.2', 'identificar a los estudiantes sobresalientes')], 'Registro de ambos semestres.')
F['8.3'] = ficha('Un seguimiento de egresados eficiente que evalúe su desempeño profesional y social y retroalimente la pertinencia de la carrera, el sentido de pertenencia de los estudiantes y una vinculación con el entorno cuya efectividad se demuestre con la participación constante de actores externos.',
 [E('Padrón de egresados y encuestas a egresados y empleadores', 'Extensión y Vinculación', ANUAL), E('Actividades con actores externos: consejos, conferencias, proyectos', 'Coordinación de la carrera', 'Cada corte'), E('Encuesta de identidad o pertenencia de estudiantes', 'Planeación', ANUAL)],
 ['Coordina la aplicación anual de las encuestas y redacta su análisis.', 'Registra la participación de actores externos.', 'Entrega los resultados a quienes revisan el plan y el perfil.'],
 ['Procesa las encuestas.', 'Mantiene el padrón.'], ['Extensión y Vinculación aplica las encuestas.'],
 ['Actividades con actores externos.'], ['Actividades con actores externos.', 'Resultados y análisis de las encuestas.', 'Padrón actualizado.'],
 ['8.3.1 Seguimiento de egresados que retroalimenta la pertinencia.', '8.3.2 Sentido de pertenencia de los estudiantes.', '8.3.3 Vinculación efectiva con participación constante de actores externos.'],
 [C('1.1', 'actualizar el estudio de pertinencia'), C('8.1', 'retroalimentar el perfil de egreso'), C('3.3', 'sustentar la revisión del plan')], 'Encuestas aplicadas y analizadas una vez al año y vinculación documentada en ambos semestres.')

raiz = Path(__file__).resolve().parents[2]
perfil = json.loads((raiz / 'app/Modules/Acreditaciones/perfiles/ciees-mge2024.json').read_text(encoding='utf-8'))
nums = [h['num'] for c in perfil['estructura'] for h in c['hijos']]
faltan = [n for n in nums if n not in F]; sobran = [n for n in F if n not in nums]
assert not faltan and not sobran, (faltan, sobran)
est = {h['num']: h['estandares'] for c in perfil['estructura'] for h in c['hijos']}
for n, f in F.items():
    assert len(f['evidencias']) == est[n], (n, len(f['evidencias']), est[n])
    for c in f['coordina']:
        assert c['ficha'] in F, (n, c)
dst = raiz / 'app/Modules/Acreditaciones/catalogo/ciees-mge2024.json'
dst.write_text(json.dumps({'perfil': 'ciees-mge2024', 'metas_plan': ['PD02-03', 'PD02-04'], 'rotulo_evidencias': 'Estándares que el organismo valora en el indicador', 'fichas': {n: F[n] for n in nums}}, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
print(len(nums), 'fichas ->', dst.name, dst.stat().st_size // 1024, 'KB')
