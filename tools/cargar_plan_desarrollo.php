<?php
// Carga el Anexo 1 del Plan de Desarrollo («Pilares y proyectos para la transformación universitaria») y la asignación de
// sus proyectos a las áreas de la Facultad (migración 120). Se ejecuta en producción con
//   python tools/subir/subir.py php tools/cargar_plan_desarrollo.php
// Reemplaza todo el contenido de las tablas pd_* en una transacción y lo registra en auditoría. Devuelve lo que había
// antes (respaldo) y lo que quedó. El texto del Anexo es público; aquí no hay datos de personas.

$pilares = [
    1 => 'Estudiantado con oportunidades para su pleno desarrollo personal',
    2 => 'Investigación y desarrollo académico de calidad y equidad',
    3 => 'Cultura y deporte para el desarrollo integral de la comunidad universitaria',
    4 => 'Dignificación del personal académico y administrativo',
    5 => 'Gestión y administración universitaria al servicio de la comunidad',
    6 => 'Incidencia y reconocimiento social',
];

// proyecto => [pilar, nombre, [apartado => [líneas]]]; apartado '' cuando el proyecto lista sus líneas sin apartado.
$anexo = [
    1 => [1, 'Excelencia educativa y equidad en el bachillerato', [
        'Cobertura de bachillerato' => ['Matrícula.', 'Modalidades.'],
        'Plan de estudios pertinente' => ['Modelo educativo.', 'Infraestructura académica (aulas, talleres, laboratorios, etc.).', 'Acervo bibliográfico.'],
        'Formación de estudiantes de bachillerato con conciencia social y constructores de una sociedad más justa y equitativa' => [
            'Eficiencia terminal (global, cohorte).', 'Índice de transición.', 'Índice de reprobación de exámenes finales.', 'Índice de abandono.',
            'Tutoría académica.', 'Asesoría disciplinar.', 'Fomento a la lectura.', 'Cultura digital.', 'Becas, becarios.', 'Alumnos con servicio médico.',
            'Participación en competencias o eventos estatales, nacionales o internacionales.', 'Seguimiento de egresados.', 'Certificaciones de alumnos.',
            'Producción de material digital.'],
    ]],
    2 => [1, 'Estudiantado con oportunidades para su pleno desarrollo y pertinencia en los estudios profesionales', [
        'Cobertura de estudios profesionales' => ['Matrícula.', 'Nuevo ingreso.', 'Modalidades.', 'Producción de material digital.'],
        'Plan de estudios pertinente' => ['Infraestructura académica (aulas, talleres, laboratorios, etc.).', 'Acervo bibliográfico.',
            'Programas educativos (Nuevos, Acreditados, Evaluables).', 'Planes de estudios nuevos o reestructurados (incorporación de criterios del SEAES).',
            'Programas educativos con doble titulación.'],
        'Internacionalización, multilingüismo e interculturalidad para la transformación universitaria y sociedad en general' => [
            'Movilidad académica (intrainstitucional, nacional e internacional).'],
        'Formación de estudiantes de estudios profesionales con conciencia social y constructores de una sociedad más justa y equitativa' => [
            'Eficiencia terminal (global, cohorte).', 'Índice de abandono.', 'Titulación (global, cohorte).', 'Titulados por EGEL.', 'Tutoría académica.',
            'Asesoría disciplinar.', 'Fomento de competencias profesionales.', 'Brigadas universitarias multidisciplinares.', 'Cultura digital.',
            'Becas, apoyos y estímulos.', 'Alumnos con servicio médico.', 'Servicio social.', 'Prácticas o estancias profesionales.',
            'Participación en competencias o eventos estatales, nacionales o internacionales.', 'Certificaciones de alumnos.'],
        'Educación continua' => ['Actividades de educación continua diversas modalidades.', 'Certificaciones.', 'Micro credenciales.'],
        'Acercamiento con el sector laboral' => ['Seguimiento de egresados.', 'Trayectorias de empleabilidad profesional.', 'Alumni.',
            'Promoción de la empleabilidad (Servicio universitario de empleo, OCC mundial, entre otros).'],
    ]],
    3 => [1, 'Estudios avanzados de excelencia y pertinencia social', [
        'Formación de estudiantes de estudios avanzados con conciencia social y constructores de una sociedad más justa y equitativa' => [
            'Personas egresadas.', 'Personas graduadas.', 'Alumnos en proyectos de investigación.', 'Tesis relacionadas con proyectos de investigación.'],
        'Oferta educativa de excelencia en los estudios avanzados' => ['Programas educativos de especialidad, maestría, doctorado.',
            'Programas registrados en el Sistema Nacional de Posgrados (SNP).', 'Evolución de la matrícula.'],
    ]],
    4 => [2, 'Investigación abierta, inclusiva, equitativa y de calidad', [
        'Ciencia abierta para la transformación social' => ['Cuerpos académicos.', 'Líneas de Generación y Aplicación del Conocimiento.',
            'Producción científica.', 'Recursos financieros asignados a proyectos de investigación.'],
    ]],
    5 => [2, 'Innovación, desarrollo tecnológico y transferencia sostenible y equitativa', [
        'Innovación y desarrollo tecnológico con equidad para la transformación social y productiva' => [
            'Proyectos de investigación por tipo (básica, aplicada).', 'Proyectos con enfoque de retribución social y acceso abierto.'],
        'Apoyo a la transferencia tecnológica' => ['Patentes.', 'Proyectos de desarrollo tecnológico (triple, cuádruple o penta hélice).',
            'Infraestructura para la investigación.', 'Apoyo financieros para la investigación.', 'Vinculación de la ciencia con la industria.'],
    ]],
    6 => [2, 'Difusión y divulgación de la ciencia abierta a través de bienes públicos del conocimiento', [
        'Difusión y divulgación en el marco de la ciencia abierta y el diálogo de saberes' => [
            'Producción intelectual, científica, académica, tecnológica y cultural en plataforma de acceso abierto.'],
        'Libros abiertos y las revistas científicas como bienes públicos digitales' => [
            'Procesos editoriales y tecnológicos para generar libros y revistas científicas como bienes públicos digitales.'],
    ]],
    7 => [3, 'Cultura para el desarrollo integral de la comunidad universitaria', [
        'Arte y cultura al alcance de todos' => ['Integrantes de la Red de Divulgadores del Conocimiento.', 'Programas culturales.', 'Infraestructura cultural.',
            'Oferta de actividades culturales (Presentaciones artísticas, talleres, etc.).', 'Capacitaciones en materia cultural.'],
        'Difusión y divulgación de la ciencia y la cultura con responsabilidad social' => ['Producción editorial y su difusión.'],
        'Innovación artística y cultural' => ['Proyectos culturales.', 'Innovación en el desarrollo de actividades artísticas y culturales.'],
        'Patrimonio cultural, científico y artístico' => ['Detección, documentación y registro de patrimonio cultural, científico y artístico.'],
        'Talento artístico universitario' => ['Detección y apoyo a talentos artísticos.'],
    ]],
    8 => [3, 'Deporte universitario', [
        'Cultura física como hábito de vida saludable' => ['Actividades de cultura física entre la comunidad universitaria.'],
        'Deporte universitario' => ['Disciplinas deportivas que se ofertan.', 'Participación en eventos deportivos.',
            'Participación en eventos estatales, nacionales e internacionales.'],
    ]],
    9 => [4, 'Fortalecimiento de la formación integral del docente', [
        'Formación y evaluación del docente como actor en la Nueva Escuela Mexicana' => [
            'Participación en capacitaciones de formación docente (disciplinar, didáctica, digital y transversal).', 'Certificación de una segunda lengua.'],
        'Habilitación de la planta docente' => ['Conformación de la planta docente por grado académico.',
            'Promoción laboral (Concurso de oposición, juicios de promoción, PROED).', 'Profesores de tiempo completo con perfil PROMEP.',
            'Profesores miembros del Sistema Nacional de Investigadoras e Investigadores.'],
    ]],
    10 => [4, 'Dignificación de las y los trabajadores universitarios', [
        'Mejora del perfil profesional del personal universitario' => ['Conformación del personal (académicos, administrativos).',
            'Capacitación del personal administrativo.'],
        'Gestión de distintivos institucionales en materia de bienestar laboral' => ['Reconocimientos otorgados a personal administrativo.'],
    ]],
    11 => [5, 'Gestión administrativa para responder al quehacer universitario', [
        'Mejora del clima laboral' => ['Acciones de mejora del clima laboral que se realizan o en las que participa.'],
        'Optimización y cuidado de la infraestructura y el equipamiento' => ['Infraestructura con que cuenta.', 'Servicios de mantenimiento.'],
        'Certificación de los sistemas de Gestión de Calidad y Ambiental' => ['Procesos certificados (ATR).'],
        'Proceso orgánico-funcional universitario' => ['Manuales de organización y de procedimientos.'],
        'Transporte Universitario' => ['Transporte escolar universitario (unidades, rutas).'],
    ]],
    12 => [5, 'Fortalecimiento tecnológico', [
        '' => ['Actualización de recursos tecnológicos.', 'Cultura digital para la comunidad universitaria.',
            'Modernización administrativa y académica con el uso de TIC.', 'Seguridad de la información.',
            'Mantenimiento de infraestructura académica y administrativa de TIC.'],
    ]],
    13 => [5, 'Gobernanza', [
        'Participación de los universitarios en los órganos de gobierno' => ['Órganos colegiados con que se cuenta, en los que participa.'],
        'Protocolos de seguridad y autocuidado' => ['Brigadas de protección universitaria.', 'Protocolos de seguridad que se siguen.'],
        'Identidad Universitaria fortalecida' => ['Actividades para fortalecer la identidad universitaria.'],
        'Atención cercana y oportuna a la comunidad estudiantil' => [],
    ]],
    14 => [5, 'Fortalecimiento del marco normativo', [
        'Certeza y seguridad jurídica' => ['Difusión de la normatividad aplicable.', 'Canalización y seguimiento a las denuncias de delitos.',
            'Reglamentos actualizados.', 'Cultura de la legalidad.'],
    ]],
    15 => [5, 'Planeación y evaluación que impulsan estratégicamente el desarrollo y fortalecimiento institucional', [
        '' => ['Instrumentos de planeación que orientan el quehacer del espacio académico.', 'Seguimiento y evaluación para la mejora continua.',
            'Participación en el Sistema de Evaluación y Acreditación de la Educación Superior.', 'Información estadística confiable y oportuna.',
            'Uso de sistemas digitales para la planeación, evaluación y estadística institucionales.'],
    ]],
    16 => [5, 'Manejo de recursos universitarios con integridad, transparencia y pulcritud', [
        '' => ['Racionalización de los recursos financieros.', 'Recursos extraordinarios alternos.', 'Transparencia del ejercicio de recursos.'],
    ]],
    17 => [5, 'Vigilancia y control preventivo de la gestión universitaria', [
        'Control eficiente de la gestión universitaria' => ['Cumplimiento de la normatividad.', 'Servicio Universitario Ético.'],
    ]],
    18 => [6, 'Reconocimiento de la diversidad social en la universidad', [
        'Favorecer la inclusión y el respeto a la diversidad' => ['Proyectos de investigación en materia de equidad de género.',
            'Capacitación a la comunidad en materia de igualdad, derechos humanos y no discriminación.', 'Protocolos de atención y actuación.',
            'Conformación de la comunidad universitaria por género.', 'Transversalidad de la perspectiva de género.'],
        'Incorporación de personas de grupos sociales en condición de vulnerabilidad' => ['Apoyo al estudiantado con necesidades educativas especiales.'],
        'Transversalización de la perspectiva de cuidados' => ['Programas de autocuidado.', 'Apoyos a personas que realizan cuidados primarios.'],
    ]],
    19 => [6, 'Construcción de una cultura de paz', [
        'Impulsar la cultura de paz' => ['Incorporación de la cultura de paz en los planes de estudio.', 'Comités de cultura de paz.',
            'Acciones para promover la cultura de paz.', 'Círculos de paz.'],
    ]],
    20 => [6, 'Retribución social a través de trabajos colaborativos con la sociedad mexiquense', [
        'Cultura de emprendimiento y atención empresarial' => ['Realización de acciones de emprendimiento vinculadas con los sectores de la sociedad.',
            'Desarrollo de habilidades para el impulso al emprendimiento en los estudiantes y grupos minoritarios.',
            'Fortalecimiento de la Red Universitaria de incubadoras de empresas.', 'Proyectos emprendedores.',
            'Vinculación con empresarios con proyectos enfocados a la innovación y desarrollo tecnológico.'],
        'Extensión con pertinencia social' => [
            'Contribución al desarrollo de programas de servicio comunitario que vinculen a estudiantes y docentes en proyectos colaborativos con la sociedad en general.'],
        'Vinculación para el desarrollo' => ['Gestión de convenios con empresas, gobiernos y organizaciones sociales para proyectos.',
            'Promoción el enlace con empresas para crear módulos formativos según necesidades emergentes de la industria.',
            'Vinculación de estudiantes y docentes con empresas para desarrollar y validar prototipos en entornos reales.',
            'Fortalecimiento de las relaciones de colaboración entre IES internacionales.',
            'Participación en políticas públicas que impacten en el progreso y desarrollo de las comunidades.',
            'Eventos de desarrollo de competencias complementarias.'],
        'Salud física, mental o social responsable' => ['Programas, eventos o actividades de salud física, mental.'],
    ]],
    21 => [6, 'Comunicación universitaria amplia y moderna', [
        'Comunicación activa y permanente' => ['Fortalecimiento del diálogo con la comunidad universitaria mediante canales de comunicación efectivos.',
            'Promoción oportuna del quehacer y logros universitarios.', 'Capacitación y coordinación efectiva con el personal responsable de la comunicación.',
            'Fortalecimiento de los mecanismos de comunicación (Encuesta de medios y aplicación de mejoras).',
            'Aprovechamiento de plataformas tecnológicas de vanguardia para la comunicación (UniRadio, UAEMéx TV, Redes sociales, entre otros).'],
    ]],
    22 => [6, 'Sostenibilidad ambiental y ética ecológica', [
        'Mitigación ambiental' => ['Manejo responsable de residuos sólidos.', 'Mantenimiento y rehabilitación de áreas verdes.',
            'Reducción del uso de papel en los procesos institucionales, promoviendo prácticas digitales.', 'Manejo adecuado de residuos peligrosos.',
            'Difusión y apoyo a la Política Ambiental Universitaria.'],
        'Uso eficiente de los recursos, agua y energía eléctrica' => ['Implementación de la movilidad sustentable.',
            'Fomento de la cultura del cuidado del agua.', 'Promoción de la educación ambiental para la comunidad universitaria.'],
    ]],
];

// Asignación decidida por el Subdirector Académico (21/12/2026): sus marcas sobre el Anexo 1 como guía, cruzadas con las
// funciones del Manual de Organización («Funciones de mi área»). Acad = área 2, Invest = área 3, Admin = área 5,
// DF = área 1 (Dirección), Ext = depto. 13, Difus = depto. 5, EdCont = depto. 17 (Educación Continua); los tres
// departamentos también los ve el titular de Difusión Cultural, Extensión y Vinculación (depto. 26).
// Cada asignación lleva su sustento (departamento.función); vacío = el manual no da una función clara (hueco).
// El proyecto 1 (bachillerato) no aplica a la Facultad.
$siglas = ['Acad' => ['area' => 2], 'Invest' => ['area' => 3], 'Admin' => ['area' => 5], 'DF' => ['area' => 1],
    'Ext' => ['deptos' => [13, 26]], 'Difus' => ['deptos' => [5, 26]], 'EdCont' => ['deptos' => [17, 26]]];
$asignacion = [
    2 => ['Acad' => '24.6, 24.11, 24.17 (planes, matrícula, acreditación); 22.3 (tutoría); 19.5 (abandono); 18.4 (titulación)',
          'Ext' => '13.4 (seguro de salud), 13.6, 13.8, 13.10 (servicio social y prácticas), 13.9 (brigadas), 13.12 (becas), 13.13 (movilidad), 13.14 a 13.17 (egresados y empleabilidad)',
          'EdCont' => '17.4 a 17.7 (educación continua)'],
    3 => ['Invest' => '12.6 a 12.13 (planes, evaluadores externos, movilidad, ingreso y egreso, grado)', 'Acad' => '18.6, 18.13 (registro de tesis y actas de grado)'],
    4 => ['Invest' => '14.6, 14.9 a 14.11, 14.13, 14.20 (proyectos, cuerpos académicos, líneas, financiamiento)'],
    5 => ['Invest' => '14.6, 14.16, 14.17 (proyectos y recursos externos)', 'Ext' => '13.5 (convenios con los sectores, para la vinculación con la industria)'],
    6 => ['Invest' => '14.22, 14.23 (publicaciones y repositorio institucional)'],
    7 => ['Difus' => '5.3 a 5.6 (actividades culturales y patrimonio), 5.12 (crónica)'],
    8 => ['Difus' => '5.3 (actividades deportivas); 26.4 (titular: educación física y deporte)', 'Ext' => ''],
    9 => ['Acad' => '24.19 a 24.21 (capacitación docente y PROED), 24.24 (concursos y juicios de promoción)', 'Invest' => '14.5 (perfil PROMEP)'],
    10 => ['Admin' => '25.6, 25.9 (personal), 25.12 (capacitación del personal administrativo)', 'DF' => '23.29, 23.30 (recategorización y Nota al Servicio)'],
    11 => ['Admin' => '25.13, 25.16 (infraestructura e inventario), 25.17 (transporte); 15.9 (Planeación: manuales de organización)'],
    12 => ['Admin' => '21.3 a 21.11 (Departamento de TIC)'],
    13 => ['DF' => '23.1 a 23.4 (Consejos), 23.31 (atención a la comunidad)', 'Acad' => '24.3 a 24.5 (secretaría de los Consejos)',
           'Admin' => '25.20 (seguridad y protección universitaria)', 'Difus' => '5.8, 5.12 (identidad universitaria), 5.11 (difusión de la seguridad)'],
    14 => ['DF' => ''],
    15 => ['Admin' => '15.2 a 15.11 (Coordinación de Planeación: plan, seguimiento, estadística, rankings e informe)'],
    16 => ['Admin' => '25.3, 25.4 (presupuesto), 25.19 (recursos alternos)', 'DF' => '23.7 (fuentes alternas de financiamiento), 23.33 (transparencia)'],
    17 => ['DF' => '23.34 (auditorías; sin función sobre el Servicio Universitario Ético)'],
    18 => ['Acad' => '22.11 (Tutoría: seguimiento a estudiantes; sin función sobre género ni necesidades educativas especiales)', 'DF' => ''],
    19 => ['Acad' => '', 'DF' => '23.32 (ambiente propicio; sin función sobre cultura de paz)'],
    20 => ['Ext' => '13.5, 13.6 (convenios), 13.9 (servicio comunitario y brigadas); 13.4 (salud: solo el seguro estudiantil)',
           'EdCont' => '17.3, 17.13 (programas con instituciones y empresas)'],
    21 => ['DF' => '23.31 (comunicación con la comunidad)', 'Difus' => '5.7, 5.9 (difusión de las actividades de las áreas)', 'Admin' => '21.6 (TIC: página web)'],
    22 => ['Admin' => '25.20 (protección al ambiente; sin función sobre residuos, agua ni energía)', 'Difus' => '5.11 (difusión de las actividades al ambiente)'],
];

$db = \App\Core\Database::class;
$antes = [];
foreach (['pd_proyectos', 'pd_apartados', 'pd_lineas', 'pd_asignaciones'] as $t) {
    $antes[$t] = $db::todas("SELECT * FROM {$t}");
}
$pdo = $db::pdo();
$pdo->beginTransaction();
try {
    foreach (['pd_asignaciones', 'pd_lineas', 'pd_apartados', 'pd_proyectos'] as $t) {
        $db::ejecutar("DELETE FROM {$t}");
    }
    $idAp = 0; $idLi = 0; $apartadoId = [];
    foreach ($anexo as $p => [$pilar, $nombre, $apartados]) {
        $db::ejecutar('INSERT INTO pd_proyectos (id, pilar, pilar_nombre, nombre) VALUES (?, ?, ?, ?)', [$p, $pilar, $pilares[$pilar], $nombre]);
        $o = 0;
        foreach ($apartados as $ap => $lineas) {
            $idAp++; $o++;
            $db::ejecutar('INSERT INTO pd_apartados (id, proyecto_id, orden, nombre) VALUES (?, ?, ?, ?)', [$idAp, $p, $o, (string) $ap]);
            $apartadoId[$p][(string) $ap] = $idAp;
            foreach (array_values($lineas) as $i => $l) {
                $db::ejecutar('INSERT INTO pd_lineas (id, apartado_id, orden, texto) VALUES (?, ?, ?, ?)', [++$idLi, $idAp, $i + 1, $l]);
            }
        }
    }
    $asignar = static function (int $p, string $s, string $sustento) use ($db, $siglas): void {
        $d = $siglas[$s];
        if (isset($d['area'])) {
            $db::ejecutar('INSERT INTO pd_asignaciones (proyecto_id, area_id, sustento) VALUES (?, ?, ?)', [$p, $d['area'], $sustento]);
        }
        foreach ($d['deptos'] ?? [] as $dep) {
            $db::ejecutar('INSERT INTO pd_asignaciones (proyecto_id, departamento_id, sustento) VALUES (?, ?, ?)', [$p, $dep, $sustento]);
        }
    };
    foreach ($asignacion as $p => $ss) {
        foreach ($ss as $s => $sustento) { $asignar($p, $s, $sustento); }
    }
    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    return ['error' => $e->getMessage()];
}
\App\Core\Audit::record('funciones::plan_desarrollo', 'correcto',
    'Carga del Anexo 1 del Plan de Desarrollo (22 proyectos) y su asignación a las áreas con sustento en el Manual de Organización, por indicación del Subdirector Académico');
return ['antes' => $antes, 'despues' => [
    'proyectos' => (int) $db::valor('SELECT COUNT(*) FROM pd_proyectos'),
    'apartados' => (int) $db::valor('SELECT COUNT(*) FROM pd_apartados'),
    'lineas' => (int) $db::valor('SELECT COUNT(*) FROM pd_lineas'),
    'asignaciones' => (int) $db::valor('SELECT COUNT(*) FROM pd_asignaciones'),
]];
