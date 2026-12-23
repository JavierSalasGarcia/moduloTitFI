<?php
/**
 * Prepara la base LOCAL para grabar un tutorial (docs/TUTORIALES_VIDEO.md). Solo línea de comandos y solo bases locales
 * de pruebas; solo toca cuentas ficticias cuyo correo contiene «ejemplo». Imprime un JSON en la última línea.
 *
 *   php tools/tutoriales/preparar.php limpiar <correo>                       borra la cuenta (para grabar el registro)
 *   php tools/tutoriales/preparar.php cuenta <correo> <nombre> <genero> <clave> <siglas> <semestre>
 *                                                                           alumno verificado, sin segundo factor
 *   php tools/tutoriales/preparar.php codigo_registro <correo> <codigo>      fija el código de verificación del correo
 *   php tools/tutoriales/preparar.php codigo_reset <correo> <codigo>         fija el código para restablecer la contraseña
 *
 * Los códigos se fijan porque la base local no envía correos: en el video se escribe el código que «llegó».
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\AccessControl;
use App\Core\App;
use App\Core\Database;

App::cargarConfiguracion();
$db = (string) App::config('db.nombre', '');
if (!in_array($db, ['plataforma_fi', 'fi_ux_test_20260909', 'titulacion'], true) || str_starts_with($db, 'u429286701')) {
    fwrite(STDERR, "Base «{$db}» no permitida: solo pruebas locales.\n");
    exit(1);
}
[$accion, $correo] = [$argv[1] ?? '', strtolower(trim($argv[2] ?? ''))];
// Las cuentas de prueba de quienes firman (Subdirección, Dirección, Jefatura) solo admiten la acción «autoridad».
$esAutoridad = $accion === 'autoridad' && isset(nombresAutoridades()[$correo]) && str_starts_with($correo, 'prueba.');
if ((!str_contains($correo, 'ejemplo') && !$esAutoridad) || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Solo cuentas ficticias con «ejemplo» en el correo.\n");
    exit(1);
}

$r = AccessControl::internal(function () use ($accion, $correo, $argv): array {
    // Grabar varias veces seguidas no debe topar con los límites de intentos de la base local.
    Database::ejecutar('DELETE FROM acceso_limites');
    $id = (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [$correo]);
    switch ($accion) {
        case 'limpiar':
            if ($id) {
                try {
                    Database::ejecutar('DELETE FROM usuarios WHERE id = ?', [$id]);
                } catch (Throwable) {
                    // Con historial que lo impide, se aparta la cuenta: queda inactiva con otro correo.
                    Database::ejecutar("UPDATE usuarios SET activo = 0, email = CONCAT('retirada', id, '.', email) WHERE id = ?", [$id]);
                }
                Database::ejecutar('DELETE FROM usuario_correos WHERE email = ?', [$correo]);
            }
            return ['limpia' => true];

        case 'cuenta':
            [$nombre, $genero, $clave, $siglas, $semestre] = array_slice($argv, 3, 5);
            $programa = (int) Database::valor("SELECT id FROM programas WHERE siglas = ? AND nivel = 'licenciatura'", [$siglas]);
            if ($id) {
                Database::ejecutar("UPDATE usuarios SET nombre = ?, genero = ?, password_hash = ?, rol = 'alumno', activo = 1, programa_id = ?, departamento_id = NULL,
                    cargo = NULL, permite_contrasena = 1, logins_contrasena_restantes = 20, totp_secret = NULL WHERE id = ?",
                    [$nombre, $genero, password_hash($clave, PASSWORD_DEFAULT), $programa ?: null, $id]);
            } else {
                $id = Database::ejecutar("INSERT INTO usuarios (nombre, genero, email, password_hash, rol, activo, programa_id, permite_contrasena, logins_contrasena_restantes)
                    VALUES (?, ?, ?, ?, 'alumno', 1, ?, 1, 20)", [$nombre, $genero, $correo, password_hash($clave, PASSWORD_DEFAULT), $programa ?: null]);
            }
            Database::ejecutar('DELETE FROM usuarios_biometria WHERE usuario_id = ?', [$id]);
            Database::ejecutar('REPLACE INTO cuenta_verificacion (usuario_id, creado_en, verificado_en) VALUES (?, NOW(), NOW())', [$id]);
            Database::ejecutar("INSERT IGNORE INTO usuario_correos (usuario_id, email, principal, origen) VALUES (?, ?, 1, 'cuenta')", [$id, $correo]);
            Database::ejecutar('REPLACE INTO aviso_preferencias (usuario_id, semestre, periodo, concluyo_estudios, temas, notificar, actualizado_en) VALUES (?, ?, ?, 0, \'\', 1, NOW())',
                [$id, (int) $semestre, \App\Modules\Eventos\Clasificacion::periodo()]);
            return ['usuario_id' => $id];

        case 'profesor':
            // profesor <correo> <nombre> <genero> <grado> [clave]: cuenta de profesor ficticia (asesoría, revisión, sínodo);
            // con clave, puede entrar con contraseña (videos del personal).
            [$nombre, $genero, $grado] = array_slice($argv, 3, 3);
            if ($id) {
                Database::ejecutar("UPDATE usuarios SET nombre = ?, genero = ?, grado = ?, rol = 'profesor', activo = 1 WHERE id = ?", [$nombre, $genero, $grado, $id]);
            } else {
                $id = Database::ejecutar("INSERT INTO usuarios (nombre, grado, genero, email, password_hash, rol, activo, permite_contrasena, logins_contrasena_restantes)
                    VALUES (?, ?, ?, ?, ?, 'profesor', 1, 1, 20)", [$nombre, $grado, $genero, $correo, password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT)]);
            }
            Database::ejecutar("INSERT IGNORE INTO usuario_correos (usuario_id, email, principal, origen) VALUES (?, ?, 1, 'cuenta')", [$id, $correo]);
            if (($argv[6] ?? '') !== '') {
                Database::ejecutar('UPDATE usuarios SET password_hash = ?, permite_contrasena = 1, logins_contrasena_restantes = 20, totp_secret = NULL WHERE id = ?',
                    [password_hash((string) $argv[6], PASSWORD_DEFAULT), $id]);
                Database::ejecutar('DELETE FROM usuarios_biometria WHERE usuario_id = ?', [$id]);
                Database::ejecutar('REPLACE INTO cuenta_verificacion (usuario_id, creado_en, verificado_en) VALUES (?, NOW(), NOW())', [$id]);
                // Datos de perfil que el sitio pide al profesorado antes de dejarlo pasar: SNII/PRODEP y programa en que imparte.
                \App\Modules\Perfil\Reconocimientos::guardar($id, ['snii' => ['tiene' => 'no', 'nivel' => '', 'inicio' => '', 'fin' => '', 'renueva' => ''],
                    'prodep' => ['tiene' => 'no', 'nivel' => '', 'inicio' => '', 'fin' => '', 'renueva' => '']]);
                $prog = (int) Database::valor("SELECT id FROM programas WHERE siglas = 'ICI' AND nivel = 'licenciatura'");
                if (!Database::valor('SELECT 1 FROM programa_profesores WHERE usuario_id = ? AND activo = 1', [$id])) {
                    Database::ejecutar("INSERT INTO programa_profesores (programa_id, usuario_id, tipo_vinculo, fecha_inicio, activo) VALUES (?, ?, 'docente', '2026-01-01', 1)", [$prog, $id]);
                }
            }
            return ['usuario_id' => $id];

        case 'autoridad':
            // autoridad <prueba.…@uaemex.mx> <clave>: la cuenta de prueba de quien firma (Subdirección, Dirección o Jefatura),
            // con su nombre de los videos y contraseña, para grabar lo que ella hace.
            $p = nombresAutoridades()[$correo];
            Database::ejecutar('UPDATE usuarios SET nombre = ?, grado = ?, genero = ?, password_hash = ?, permite_contrasena = 1, logins_contrasena_restantes = 20, totp_secret = NULL WHERE id = ?',
                [$p['nombre'], $p['grado'], $p['genero'], password_hash((string) ($argv[3] ?? ''), PASSWORD_DEFAULT), $id]);
            Database::ejecutar('DELETE FROM usuarios_biometria WHERE usuario_id = ?', [$id]);
            Database::ejecutar('REPLACE INTO cuenta_verificacion (usuario_id, creado_en, verificado_en) VALUES (?, NOW(), NOW())', [$id]);
            return ['usuario_id' => $id];

        case 'comite':
            // comite <encargada> <carrera> <miembro1,miembro2,…>: Comité de Revisión de Protocolos de esa licenciatura con
            // profesores ficticios, y la encargada como Coordinadora de Docencia del programa (quien ratifica el sínodo).
            // Nunca Computación: es la de los videos de alumnos, que deben poder grabarse al mismo tiempo.
            return comiteTutorial($id, $correo, (string) ($argv[3] ?? ''), array_filter(explode(',', strtolower((string) ($argv[4] ?? '')))));

        case 'personal':
            // personal <alumno> <escena> [correo]: deja listo, con el trámite (tesis) de ese alumno, lo que verá el personal:
            // en_comision (protocolo con la encargada del comité), revision <revisor> (asignada a ese revisor),
            // por_dictaminar (revisiones firmadas), sinodo_previo / sinodo_definitivo (por ratificar en la Coordinación),
            // oficio_sinodal <sinodal> (oficio firmado por la Subdirección, por firmar de recibido),
            // firmas_subdireccion, firmas_direccion o vobo_jefatura (documentos pendientes de cada autoridad).
            return escenaPersonal($id, $correo, (string) ($argv[3] ?? ''), strtolower((string) ($argv[4] ?? '')));

        case 'codigo_registro':
            Database::ejecutar('UPDATE cuenta_verificacion SET codigo_hash = ?, expira_en = DATE_ADD(NOW(), INTERVAL 10 MINUTE), intentos = 0 WHERE usuario_id = ?',
                [password_hash((string) $argv[3], PASSWORD_DEFAULT), $id]);
            return ['codigo' => (string) $argv[3]];

        case 'sin_tramite':
            return ['borrados' => borrarTramites($id)];

        case 'tramite':
            // tramite <correo> <modalidad> <etapa|fin> [modo] [variante]: deja un trámite de licenciatura en esa etapa.
            // [titulo]: título del trabajo escrito (el de la modalidad del video), para que el trámite muestre el mismo en todos los tramos.
            [$modalidad, $hasta, $modo, $variante] = [$argv[3] ?? '', $argv[4] ?? 'datos', $argv[5] ?? 'vacia', ($argv[6] ?? '') ?: null];
            return tramiteEnEtapa($id, $correo, $modalidad, $hasta, $modo, $variante, ($argv[7] ?? '') ?: null);

        case 'codigo_reset':
            Database::ejecutar('DELETE FROM usuarios_codigos_otp WHERE usuario_id = ?', [$id]);
            Database::ejecutar('INSERT INTO usuarios_codigos_otp (usuario_id, codigo, expira_en) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))',
                [$id, password_hash((string) $argv[3], PASSWORD_DEFAULT)]);
            return ['codigo' => (string) $argv[3]];
    }
    throw new InvalidArgumentException('Acción desconocida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE), PHP_EOL;

// ------------------------------------------------------------------------------------------- titulación

/**
 * Borra los trámites de licenciatura de la persona (y sus archivos de storage/titulacion/<id>). Con $vaciar, ese trámite no se
 * borra: se vacía (documentos, hitos, historial…) y conserva su id y su folio, para que los tramos de un video muestren el mismo.
 */
function borrarTramites(int $alumnoId, ?int $vaciar = null): int
{
    $ids = array_map('intval', array_column(Database::todas('SELECT id FROM tit_tramites WHERE alumno_id = ?', [$alumnoId]), 'id'));
    $storage = rtrim((string) App::config('archivos.storage'), '/\\');
    $hijas = array_column(Database::todas("SELECT DISTINCT TABLE_NAME AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND COLUMN_NAME = 'tramite_id' AND (TABLE_NAME LIKE 'tit\\_%' OR TABLE_NAME IN ('notificaciones', 'esp_reservas'))"), 't');
    foreach ($ids as $t) {
        foreach ($hijas as $tabla) {
            try {
                Database::ejecutar("DELETE FROM `$tabla` WHERE tramite_id = ?", [$t]);
            } catch (Throwable) {
            }
        }
        if ($t !== $vaciar) {
            Database::ejecutar('DELETE FROM tit_tramites WHERE id = ?', [$t]);
        }
        $dir = $storage . '/titulacion/' . $t;
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }
            rmdir($dir);
        }
    }
    $correo = (string) Database::valor('SELECT email FROM usuarios WHERE id = ?', [$alumnoId]);
    Database::ejecutar("DELETE FROM notificaciones WHERE email = ? AND origen LIKE 'titulacion%'", [$correo]);
    return count($ids);
}

/** PDF de ejemplo (marca «EJEMPLO», DM Sans) guardado en storage/titulacion/<id>/; devuelve la ruta relativa. */
function pdfEjemplo(int $tramiteId, string $clave, string $titulo, string $persona): string
{
    $rel = 'titulacion/' . $tramiteId . '/' . $clave . '_ejemplo.pdf';
    $abs = rtrim((string) App::config('archivos.storage'), '/\\') . '/' . $rel;
    @mkdir(dirname($abs), 0770, true);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/archivo_ejemplo.php') . ' ' . escapeshellarg($abs) . ' '
        . escapeshellarg($titulo) . ' ' . escapeshellarg($persona), $o, $rc);
    if ($rc !== 0 || !is_file($abs)) {
        throw new RuntimeException('No se pudo generar el PDF de ejemplo de ' . $clave);
    }
    return $rel;
}

/** Nombre legible del PDF que «subió» la persona: «Acta de nacimiento» → Acta_de_nacimiento.pdf. */
function nombreArchivo(string $nombre): string
{
    $n = trim(preg_replace('/\s*[(:].*$/u', '', $nombre));
    $n = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $n);
    return trim(preg_replace('/[^A-Za-z0-9]+/', '_', $n), '_') . '.pdf';
}

/** Valor ficticio y válido para un campo del catálogo. */
/** Protocolo verosímil para las modalidades con trabajo escrito (el asesor es la cuenta ficticia raul.ejemplo). */
function protocoloEjemplo(): array
{
    return array_merge([
    'titulo' => 'Sistema de visión por computadora para clasificar residuos reciclables',
    'asesor' => 'Raúl Ejemplo Medina', 'asesor_correo' => 'raul.ejemplo@uaemex.mx', 'asesor_grado' => 'Dr.', 'asesor_genero' => 'masculino',
    'coasesor' => '', 'coasesor_correo' => '', 'coasesor_grado' => '', 'coasesor_genero' => '',
    'area' => 'Inteligencia artificial',
    'planteamiento' => 'Los centros de acopio separan los residuos a mano.',
    'justificacion' => 'Clasificar automáticamente reduce costos y errores.',
    'hipotesis' => 'Una red neuronal clasifica los residuos con más del 90 % de exactitud.',
    'objetivo' => 'Desarrollar un sistema de visión por computadora que clasifique residuos reciclables.',
    'metodologia' => 'Recolección de imágenes, entrenamiento y validación del modelo.',
    'referencias' => 'Goodfellow, I., Bengio, Y. y Courville, A. (2016). Deep Learning. MIT Press.',
    'capitulado' => "Introducción\nMarco teórico\nDesarrollo del sistema\nResultados\nConclusiones",
    ], $GLOBALS['tutorial_protocolo'] ?? []);
}

/**
 * Quienes firman los formatos: nombres ficticios que se notan como tales («Ejemplo»), salvo
 * las autoridades que autorizaron usar su nombre en los videos. Esos nombres van en tools/tutoriales/autoridades.local.json
 * ({"correo de prueba": {"nombre", "grado", "genero"}}), que no se versiona: el repositorio es público.
 */
function nombresAutoridades(): array
{
    $n = [
        'prueba.subdirector.academico@uaemex.mx' => ['nombre' => 'Dr. Ernesto Ejemplo Díaz', 'grado' => 'Dr.', 'genero' => 'masculino'],
        'prueba.director@uaemex.mx' => ['nombre' => 'Dra. Verónica Ejemplo Ibarra', 'grado' => 'Dra.', 'genero' => 'femenino'],
        'prueba.jefatura.titulacion@uaemex.mx' => ['nombre' => 'Mtra. Rosa Elena Ejemplo Vera', 'grado' => 'Mtra.', 'genero' => 'femenino'],
        'prueba.encargada.comision@uaemex.mx' => ['nombre' => 'Dra. Marta Ejemplo Cano', 'grado' => 'Dra.', 'genero' => 'femenino'],
    ];
    $archivo = __DIR__ . '/autoridades.local.json';
    foreach ((is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) : null) ?: [] as $c => $p) {
        if (isset($n[$c]) && is_array($p) && !empty($p['nombre'])) {
            $n[$c] = array_intersect_key($p, $n[$c]) + $n[$c];
        }
    }
    return $n;
}

// ------------------------------------------------------------------------------- videos del personal

/** Datos de asesoría que el protocolo del alumno de los videos del personal lleva en lugar de los de los videos de alumnos. */
function protocoloEjemploPersonal(): array
{
    return ['titulo' => 'Monitoreo estructural de puentes con sensores de bajo costo', 'area' => 'Estructuras',
        'asesor' => 'Gerardo Ejemplo Pineda', 'asesor_correo' => 'gerardo.ejemplo@uaemex.mx', 'asesor_grado' => 'Dr.', 'asesor_genero' => 'masculino',
        'planteamiento' => 'Muchos puentes vehiculares no se inspeccionan con la frecuencia necesaria.',
        'justificacion' => 'Un monitoreo continuo y barato permite detectar daños antes de que sean graves.',
        'hipotesis' => 'Sensores de bajo costo detectan cambios de rigidez comparables a los de equipo comercial.',
        'objetivo' => 'Diseñar un sistema de monitoreo estructural de puentes con sensores de bajo costo.',
        'metodologia' => 'Instrumentación de un modelo a escala, pruebas de carga y comparación con equipo comercial.',
        'referencias' => 'Farrar, C. y Worden, K. (2013). Structural Health Monitoring. Wiley.'];
}

/** Caso separado para los videos de autoridades; no comparte personas con las otras series. */
function protocoloEjemploAutoridades(): array
{
    return ['titulo' => 'Sistema electrónico para supervisar el consumo de energía en laboratorios', 'area' => 'Electrónica y energía',
        'asesor' => 'Alberto Capacitación Ejemplo Mora', 'asesor_correo' => 'alberto.capacitacion.ejemplo@uaemex.mx', 'asesor_grado' => 'Dr.', 'asesor_genero' => 'masculino',
        'planteamiento' => 'Los laboratorios no cuentan con medición continua de su consumo eléctrico.',
        'justificacion' => 'Medir el consumo permite detectar desperdicios y planear acciones de ahorro.',
        'hipotesis' => 'Un sistema de medición distribuida identifica los periodos de mayor consumo.',
        'objetivo' => 'Desarrollar un sistema electrónico para supervisar el consumo de energía en laboratorios.',
        'metodologia' => 'Diseño de sensores, adquisición de datos y validación en un laboratorio de ejemplo.',
        'referencias' => 'Boylestad, R. (2018). Introducción al análisis de circuitos. Pearson.'];
}

function comiteTutorial(int $encargadaId, string $encargada, string $carrera, array $miembros): array
{
    $carreras = \App\Modules\Titulacion\Catalogo::carreras();
    if ($carrera === 'computacion' || !isset($carreras[$carrera])) {
        throw new InvalidArgumentException('Elige una licenciatura distinta de Computación (la de los videos de alumnos).');
    }
    Database::ejecutar('UPDATE tit_comision_miembros SET activo = 0 WHERE carrera = ?', [$carrera]);
    foreach (array_merge([[$encargada, 'encargado']], array_map(static fn(string $m): array => [$m, 'miembro'], $miembros)) as [$c, $rol]) {
        $u = Database::una('SELECT nombre, grado FROM usuarios WHERE email = ?', [$c]);
        if (!$u || !str_contains($c, 'ejemplo')) {
            throw new InvalidArgumentException('Primero crea la cuenta ficticia ' . $c . ' con «profesor».');
        }
        $nombre = trim(($u['grado'] ?? '') . ' ' . $u['nombre']);
        $fila = (int) Database::valor('SELECT id FROM tit_comision_miembros WHERE carrera = ? AND email = ?', [$carrera, $c]);
        if ($fila) {
            Database::ejecutar('UPDATE tit_comision_miembros SET nombre = ?, rol = ?, activo = 1, invitado = 0 WHERE id = ?', [$nombre, $rol, $fila]);
        } else {
            Database::ejecutar('INSERT INTO tit_comision_miembros (carrera, nombre, email, rol, activo) VALUES (?, ?, ?, ?, 1)', [$carrera, $nombre, $c, $rol]);
        }
    }
    $programa = (int) Database::valor("SELECT id FROM programas WHERE siglas = ? AND nivel = 'licenciatura'", [$carreras[$carrera]['siglas'][0]]);
    Database::ejecutar("UPDATE programa_responsables SET activo = 0 WHERE programa_id = ? AND cargo = 'coordinador' AND usuario_id <> ?", [$programa, $encargadaId]);
    Database::ejecutar("INSERT INTO programa_responsables (programa_id, usuario_id, cargo, fecha_inicio, activo, observaciones) VALUES (?, ?, 'coordinador', '2026-01-01', 1, 'Tutoriales en video')
        ON DUPLICATE KEY UPDATE activo = 1, fecha_fin = NULL", [$programa, $encargadaId]);
    return ['carrera' => $carrera, 'miembros' => count($miembros)];
}

function escenaPersonal(int $alumnoId, string $correo, string $escena, string $otro): array
{
    $R = \App\Modules\Titulacion\TitulacionRepository::class;
    $Rev = \App\Modules\Titulacion\Services\RevisionProtocolo::class;
    $Repo = \App\Modules\Titulacion\RevisionRepository::class;
    $J = \App\Modules\Titulacion\Services\Jurado::class;
    $usuario = static fn(string $email): array => Database::una('SELECT id, nombre, email, grado, genero FROM usuarios WHERE email = ?', [$email])
        ?? throw new RuntimeException('Falta la cuenta ' . $email);
    $casoAutoridades = in_array($escena, ['firmas_direccion', 'vobo_jefatura'], true);
    $GLOBALS['tutorial_protocolo'] = $casoAutoridades ? protocoloEjemploAutoridades() : protocoloEjemploPersonal();
    $GLOBALS['tutorial_encargado'] = $casoAutoridades ? 'carla.capacitacion.ejemplo@uaemex.mx' : null;
    $titulo = $GLOBALS['tutorial_protocolo']['titulo'];
    $conTitulo = static function (array $r) use ($titulo): array {
        Database::ejecutar('UPDATE tit_tramites SET titulo = ? WHERE id = ?', [$titulo, $r['tramite']]);
        return $r;
    };

    if ($escena === 'vobo_jefatura') {
        $r = $conTitulo(tramiteEnEtapa($alumnoId, $correo, 'tesis', 'protocolo', 'aprobado', null, $titulo));
        $t = $R::obtener($r['tramite']);
        $jefatura = $usuario('prueba.jefatura.titulacion@uaemex.mx');
        \App\Modules\Titulacion\Services\AprobacionTema::emitir($t, date('Y-m-d'), 'Ninguna.', (int) $jefatura['id']);
        return $r;
    }

    if (in_array($escena, ['en_comision', 'revision', 'por_dictaminar'], true)) {
        $r = $conTitulo(tramiteEnEtapa($alumnoId, $correo, 'tesis', 'protocolo', 'enviados', null, $titulo));
        $t = $R::obtener($r['tramite']);
        if ($Repo::encargados((string) $t['datos']['datos']['carrera']) === []) {
            throw new RuntimeException('El comité de la licenciatura del alumno no está configurado (acción «comite»).');
        }
        $doc = 0;
        foreach ($R::documentosVigentes($r['tramite']) as $fila) {
            if ($fila['clave'] === 'protocolo_firmado') {
                $doc = (int) $fila['id'];
            }
        }
        $Rev::nuevaRonda($t, $doc);
        $ronda = $Repo::rondaAbierta($r['tramite']);
        $r['ronda'] = (int) $ronda['id'];
        if ($escena === 'en_comision') {
            return $r;
        }
        $encargada = $usuario((string) $Repo::encargados((string) $t['datos']['datos']['carrera'])[0]['email']);
        $miembros = Database::todas("SELECT id, email FROM tit_comision_miembros WHERE carrera = ? AND rol = 'miembro' AND activo = 1 ORDER BY id", [(string) $ronda['carrera']]);
        $elegidos = $escena === 'revision'
            ? array_column(array_filter($miembros, static fn(array $m): bool => $m['email'] === $otro), 'id')
            : array_slice(array_column($miembros, 'id'), 0, $Rev::revisoresPorProtocolo());
        if (!$elegidos) {
            throw new RuntimeException('Ese revisor no es integrante del comité.');
        }
        $Rev::asignar($Repo::ronda($r['ronda']), array_map('intval', $elegidos), (int) $encargada['id']);
        if ($escena === 'revision') {
            return $r;
        }
        $textos = [
            ['aprobado', 'no', 'Uniforma el formato de las referencias (APA, 7.ª edición).', 'El planteamiento es claro y el objetivo es alcanzable.'],
            ['aprobado', 'no', 'Numera las tablas y las figuras.', 'Precisa cuántas pruebas de carga harás y con qué equipo comercial compararás.'],
            ['aprobado', 'no', '', 'La metodología es adecuada para el objetivo.'],
        ];
        foreach ($Repo::asignaciones($r['ronda']) as $i => $a) {
            [$prop, $coord, $forma, $fondo] = $textos[$i % 3];
            $Rev::guardar($a, ['propuesta' => $prop, 'requiere_coord' => $coord, 'forma' => $forma, 'fondo' => $fondo]);
            $a = Database::una('SELECT a.*, m.nombre AS miembro_nombre FROM tit_revision_asignaciones a JOIN tit_comision_miembros m ON m.id = a.miembro_id WHERE a.id = ?', [(int) $a['id']]);
            $Rev::firmar($a, $Repo::ronda($r['ronda']), $usuario((string) Database::valor('SELECT email FROM tit_comision_miembros WHERE id = ?', [(int) $a['miembro_id']])), '');
        }
        return $r;
    }

    if (in_array($escena, ['sinodo_previo', 'sinodo_definitivo', 'oficio_sinodal', 'firmas_subdireccion', 'firmas_direccion'], true)) {
        $tipo = $escena === 'sinodo_definitivo' ? 'definitivo' : 'previo';
        $etapa = $tipo === 'definitivo' ? 'fecha' : 'revision';
        $r = $conTitulo(tramiteEnEtapa($alumnoId, $correo, 'tesis', $etapa, 'enviados', null, $titulo));
        $t = $R::obtener($r['tramite']);
        $propuesta = [];
        $correosSinodo = $escena === 'firmas_direccion'
            ? ['prueba.subdirector.academico@uaemex.mx', 'beatriz.capacitacion.ejemplo@uaemex.mx', 'cesar.capacitacion.ejemplo@uaemex.mx', 'diana.capacitacion.ejemplo@uaemex.mx', 'esteban.capacitacion.ejemplo@uaemex.mx']
            : array_map(static fn(string $n): string => $n . '.ejemplo@uaemex.mx', ['victor', 'irene', 'mauricio', 'noemi', 'oscar']);
        foreach ($correosSinodo as $emailSinodal) {
            $p = $usuario($emailSinodal);
            $propuesta[] = ['nombre' => $p['nombre'], 'grado' => $p['grado'], 'genero' => $p['genero'], 'email' => $p['email']];
        }
        $sinodo = \App\Modules\Titulacion\Services\AgendaExamen::sinodo($propuesta);
        // Sin apartar auditorio: los videos de alumnos eligen sus horarios en la misma base.
        $fecha = (new DateTimeImmutable($tipo === 'definitivo' ? '+63 days' : '+49 days'))->modify('next tuesday')->format('Y-m-d');
        $J::solicitar($t, $etapa, $tipo, ['fecha' => $fecha, 'hora' => '12:00', 'lugar' => 'Sala de exámenes profesionales, edificio A', 'propuesta' => $sinodo], $alumnoId);
        $r['asignacion'] = (int) Database::valor("SELECT id FROM tit_asignaciones_jurado WHERE tramite_id = ? AND estado = 'solicitada' ORDER BY id DESC LIMIT 1", [$r['tramite']]);
        if (!in_array($escena, ['oficio_sinodal', 'firmas_subdireccion', 'firmas_direccion'], true)) {
            return $r;
        }
        $a = Database::una('SELECT * FROM tit_asignaciones_jurado WHERE id = ?', [$r['asignacion']]);
        $J::firmarAsignacion($a, $usuario((string) $a['coord_email']), $sinodo);
        if (in_array($escena, ['firmas_subdireccion', 'firmas_direccion'], true)) {
            return $r;   // los oficios esperan la firma de la autoridad que corresponde a cada destinatario
        }
        $sub = (int) (Database::valor("SELECT id FROM usuarios WHERE email = 'prueba.subdirector.academico@uaemex.mx'") ?: $alumnoId);
        foreach (Database::todas("SELECT * FROM tit_firmas_subdireccion WHERE tramite_id = ? AND estado = 'pendiente' AND formato = 'oficio_sinodal'", [$r['tramite']]) as $f) {
            \App\Modules\Titulacion\Services\SubdireccionFirma::firmar((int) $f['id'], 'personal', $sub);
        }
        $r['sinodal'] = (int) Database::valor("SELECT id FROM tit_sinodales WHERE asignacion_id = ? AND email = ?", [$r['asignacion'], $otro]);
        return $r;
    }
    throw new InvalidArgumentException('Escena desconocida: ' . $escena);
}

/**
 * El comité ya resolvió la primera vuelta del protocolo (enviado y firmado por pasante y asesor): con observaciones (el
 * protocolo vuelve al pasante y le llega el mensaje del comité a Notificaciones) o aprobado.
 */
function protocoloDictaminado(int $id, int $alumnoId, bool $aprobado): void
{
    $R = \App\Modules\Titulacion\TitulacionRepository::class;
    $doc = null;
    foreach ($R::documentosVigentes($id) as $fila) {
        if ($fila['clave'] === 'protocolo_firmado') {
            $doc = (int) $fila['id'];
        }
    }
    if ($doc === null) {
        $doc = $R::registrarDocumento($id, 'protocolo', 'protocolo_firmado', 'alumno', 'en_revision',
            pdfEjemplo($id, 'protocolo_firmado', 'Solicitud y protocolo firmados', ''), 'protocolo.pdf', $alumnoId);
    }
    $t = $R::obtener($id);
    $correoEncargado = (string) ($GLOBALS['tutorial_encargado'] ?? 'prueba.encargada.comision@uaemex.mx');
    $encargado = (int) (Database::valor('SELECT id FROM usuarios WHERE email = ?', [$correoEncargado]) ?: $alumnoId);
    $ronda = \App\Modules\Titulacion\RevisionRepository::crearRonda($id, (string) ($t['datos']['datos']['carrera'] ?? 'computacion'), $doc);
    $obs = "Revisor 1:\nAgrega datos que muestren la relevancia del problema que atiende tu trabajo (cuántos residuos se procesan y con qué errores).\n\n"
        . "Revisor 2:\nPrecisa cómo medirás los resultados: cuántas imágenes usarás y cómo medirás la exactitud del modelo.";
    $p = Database::una('SELECT nombre, genero FROM usuarios WHERE id = ?', [$alumnoId]);
    $mensaje = ($p['genero'] === 'femenino' ? 'Estimada ' : 'Estimado ') . strtok((string) $p['nombre'], ' ') . ":\n\nConcluyó la primera vuelta de revisión de tu protocolo. Para aprobarlo, atiende estas observaciones:\n\n" . $obs
        . "\n\nCorrige tu protocolo en Traza FI y vuelve a firmarlo para enviarlo.\n\nAtentamente\nResponsable del Comité de Revisión de Protocolos";
    \App\Modules\Titulacion\RevisionRepository::actualizarRonda($ronda, [
        'estado' => 'dictaminada', 'dictamen' => $aprobado ? 'aprobado' : 'no_aprobado', 'requiere_coord' => 0, 'observaciones' => $obs,
        'mensaje' => $mensaje, 'dictaminado_por' => $encargado, 'dictaminado_en' => date('Y-m-d H:i:s'), 'firma_tipo' => 'autografa',
        'dictamen_ruta' => pdfEjemplo($id, 'dictamen', 'Dictamen del Comité de Revisión de Protocolos', ''),
    ]);
    $R::revisarDocumento($doc, $aprobado ? 'aprobado' : 'rechazado', $aprobado ? 'Aprobado por el Comité de Revisión de Protocolos.'
        : 'Atiende las observaciones de la primera vuelta (ver Notificaciones) y envía la versión corregida.', $encargado);
    $R::evento($id, $encargado, 'revision', $aprobado ? 'El comité aprobó tu protocolo. El oficio de aprobación del tema está en proceso de firmas.'
        : 'Concluyó la primera vuelta de revisión: atiende las observaciones (ver Notificaciones) y envía tu protocolo corregido.');
    if (!$aprobado) {
        \App\Modules\Titulacion\Services\Mensajes::enviar($id, $ronda, $encargado, 'Comité de Revisión de Protocolos', 'Observaciones a tu protocolo', $mensaje);
    }
}

/**
 * El Coordinador de Docencia ya ratificó el sínodo (examen previo) o el jurado (definitivo): asignación firmada con los
 * profesores ficticios de los tutoriales. Con ella el pasante puede generar el voto aprobatorio.
 */
function juradoFirmado(int $id, string $etapa, string $tipo, ?int $docId, int $personal, string $cuando): void
{
    $carrera = (string) (\App\Modules\Titulacion\TitulacionRepository::obtener($id)['datos']['datos']['carrera'] ?? 'computacion');
    $asig = Database::ejecutar('INSERT INTO tit_asignaciones_jurado (tramite_id, tipo, etapa, carrera, fecha, hora, lugar, coord_nombre, coord_genero, coord_email,
        token_hash, vence, estado, creado_por, firmada_en, firmante_id, documento_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,\'firmada\',?,NOW(),?,?)',
        [$id, $tipo, $etapa, $carrera, date('Y-m-d', strtotime($cuando)), '10:00', 'Auditorio 120-A', 'Mtro. Jorge Ejemplo Salinas', 'masculino',
            'jorge.ejemplo@uaemex.mx', hash('sha256', random_bytes(16)), date('Y-m-d', strtotime('+30 days')), $personal, $personal, $docId]);
    $sinodales = [['Raúl Ejemplo Medina', 'Dr.', 'masculino', 'raul.ejemplo'], ['Laura Ejemplo Quintero', 'Dra.', 'femenino', 'laura.ejemplo'],
        ['Sergio Ejemplo Cárdenas', 'Dr.', 'masculino', 'sergio.ejemplo'], ['Tomás Ejemplo Rendón', 'M. en I.', 'masculino', 'tomas.ejemplo'],
        ['Ana Ejemplo Ferrer', 'M. en C.', 'femenino', 'ana.ejemplo']];
    foreach ($sinodales as $i => [$n, $g, $gen, $c]) {
        $prop = $i < 3;
        Database::ejecutar('INSERT INTO tit_sinodales (asignacion_id, tramite_id, calidad, funcion, orden, nombre, grado, genero, email, estado, enviado_en, acuse_en)
            VALUES (?,?,?,?,?,?,?,?,?,\'acuse\',NOW(),NOW())',
            [$asig, $id, $prop ? 'propietario' : 'suplente', $prop ? ['presidente', 'secretario', 'vocal'][$i] : null, $i + 1, $n, $g, $gen, $c . '@uaemex.mx']);
    }
}

function valorCampo(array $c, array $fijos): mixed
{
    if (array_key_exists($c['k'], $fijos)) {
        return $fijos[$c['k']];
    }
    return match ($c['tipo'] ?? 'texto') {
        'select' => (string) array_key_first($c['opciones'] ?? ['' => '']),
        'fecha' => date('Y-m-d', strtotime('-10 days')),
        'hora' => '11:00',
        'email' => 'ejemplo@uaemex.mx',
        'tel' => '7220000000',
        'cronograma' => [['a' => 'Revisión bibliográfica', 'b' => [1 => 1, 2 => 2]], ['a' => 'Desarrollo del sistema', 'b' => [3 => 3, 4 => 4, 5 => 5]],
            ['a' => 'Redacción del trabajo escrito', 'b' => [5 => 5, 6 => 6]]],
        'area' => mb_substr('Texto de ejemplo para el tutorial de Traza FI.', 0, (int) ($c['max'] ?? 400)),
        default => !empty($c['patron']) ? '2026' : mb_substr('Ejemplo', 0, (int) ($c['max'] ?? 40)),
    };
}

/**
 * Crea el trámite y completa, como si ya hubieran pasado, todas las etapas anteriores a $hasta («fin»: todas).
 * Modos de la etapa $hasta: vacia (nada hecho) · capturada (sus datos capturados) · enviados (documentos en revisión) ·
 * observado (documentos enviados; el primero devuelto con observaciones, con aviso al pasante) · validados (todo validado;
 * falta lo del departamento) · con:doc1,doc2 (datos capturados y solo esos documentos validados). En protocolo, además:
 * observado (el comité devolvió el protocolo con observaciones) y aprobado.
 */
function tramiteEnEtapa(int $alumnoId, string $correo, string $modalidad, string $hasta, string $modo, ?string $variante, ?string $titulo = null): array
{
    $m = \App\Modules\Titulacion\Catalogo::modalidad($modalidad);
    if ($m === null) {
        throw new InvalidArgumentException('Modalidad desconocida: ' . $modalidad);
    }
    if (isset($m['variantes']) && $variante === null) {
        $variante = (string) array_key_first($m['variantes']);
    }
    $mismo = (int) Database::valor('SELECT id FROM tit_tramites WHERE alumno_id = ? AND modalidad = ? ORDER BY id DESC LIMIT 1', [$alumnoId, $modalidad]);
    borrarTramites($alumnoId, $mismo ?: null);
    foreach (nombresAutoridades() as $c => $p) {
        Database::ejecutar('UPDATE usuarios SET nombre = ?, grado = ?, genero = ? WHERE email = ?', [$p['nombre'], $p['grado'], $p['genero'], $c]);
    }
    $u = Database::una('SELECT u.nombre, p.siglas FROM usuarios u LEFT JOIN programas p ON p.id = u.programa_id WHERE u.id = ?', [$alumnoId]);
    $nombre = (string) $u['nombre'];
    $personal = (int) (Database::valor("SELECT id FROM usuarios WHERE email = 'prueba.jefatura.titulacion@uaemex.mx'") ?: $alumnoId);
    $R = \App\Modules\Titulacion\TitulacionRepository::class;
    if ($mismo) {
        $id = $mismo;
        Database::ejecutar("UPDATE tit_tramites SET variante = ?, estado = 'abierto', abandonado_en = NULL, etapa_actual = 'datos', titulo = NULL,
            datos = '{}', resultado = NULL, responsable_id = NULL WHERE id = ?", [$variante, $id]);
    } else {
        $id = $R::crear($alumnoId, $m['tipo'], $modalidad, $variante, []);
    }
    $R::evento($id, $alumnoId, 'creacion', 'Trámite iniciado: ' . $m['nombre']);
    $fijos = [
        'nombre' => $nombre, 'cuenta' => '2012345', 'carrera' => \App\Modules\Titulacion\Catalogo::carreraPorSiglas($u['siglas'] ?? 'ICO'),
        'sistema' => 'fi', 'plan' => 'ICO-F19', 'incorporada' => '', 'anio_ingreso' => '2021', 'anio_egreso' => '2026',
        'telefono' => '7220000000', 'correo_inst' => $correo, 'correo_pers' => str_replace('@uaemex.mx', '@gmail.com', $correo),
        'ocupacion' => '', 'fecha_nacimiento' => '2003-04-21', 'acentos' => 'No', 'vez' => 'primera',
        'lugar' => 'Sala de exámenes profesionales, edificio A', 'resultado' => $m['tipo'] === 'sin_trabajo' ? 'aprobado' : 'unanimidad', 'acta' => '1234',
    ] + ($titulo !== null ? ['titulo' => $titulo] : []) + protocoloEjemplo();
    $datos = [];
    $etapas = \App\Modules\Titulacion\Catalogo::etapas($modalidad, $variante);
    $claves = array_column($etapas, 'clave');
    if ($hasta !== 'fin' && !in_array($hasta, $claves, true)) {
        throw new InvalidArgumentException('Etapa desconocida: ' . $hasta . ' (hay: ' . implode(', ', $claves) . ')');
    }
    $docsDe = static fn(array $e): array => array_merge($e['documentos'] ?? []);
    $primeroObservado = null;
    foreach ($etapas as $e) {
        $esDestino = $e['clave'] === $hasta;
        if ($esDestino && $modo === 'vacia') {
            break;
        }
        foreach ($e['campos'] ?? [] as $c) {
            $datos[$e['clave']][$c['k']] = valorCampo($c, $fijos);
        }
        if ($e['tipo'] === 'confirmacion') {
            $datos['_confirmacion'][$e['clave']] = date('Y-m-d H:i:s');
        }
        $R::guardarDatos($id, $datos);
        if ($esDestino && str_starts_with($modo, 'con:')) {
            // con:doc1,doc2 → datos capturados y solo esos documentos ya validados (p. ej. el voto aprobatorio firmado).
            foreach ($docsDe($e) as $d) {
                if (in_array($d['clave'], explode(',', substr($modo, 4)), true)) {
                    $doc = $R::registrarDocumento($id, $e['clave'], $d['clave'], 'alumno', 'aprobado', pdfEjemplo($id, $d['clave'], $d['nombre'], $nombre), nombreArchivo($d['nombre']), $alumnoId);
                    $R::revisarDocumento($doc, 'aprobado', null, $personal);
                }
            }
            break;
        }
        if ($esDestino && $modo === 'capturada') {
            break;
        }
        foreach ($docsDe($e) as $d) {
            if (!empty($d['solo_si'])) {
                continue;
            }
            if ($d['condicion'] !== null) {
                $R::registrarDocumento($id, $e['clave'], $d['clave'], 'alumno', 'no_aplica', null, null, $alumnoId);
                continue;
            }
            $estado = $esDestino && $modo !== 'validados' ? 'en_revision' : 'aprobado';
            $ruta = pdfEjemplo($id, $d['clave'], $d['nombre'], $nombre);
            $doc = $R::registrarDocumento($id, $e['clave'], $d['clave'], 'alumno', $estado, $ruta, nombreArchivo($d['nombre']), $alumnoId);
            if ($estado === 'aprobado') {
                $R::revisarDocumento($doc, 'aprobado', null, $personal);
                Database::ejecutar('UPDATE tit_documentos SET subdir_en = NOW(), cotejo_en = IF(?, NOW(), NULL), cotejo_por = IF(?, ?, NULL), cotejo_tipo = IF(?, \'sello\', NULL) WHERE id = ?',
                    [!empty($d['cotejo']), !empty($d['cotejo']), $personal, !empty($d['cotejo']), $doc]);
            } elseif ($modo === 'observado' && $primeroObservado === null && empty($d['generado'])) {
                $primeroObservado = [$doc, $d];
            }
        }
        if ($esDestino) {
            break;
        }
        if ($e['clave'] === 'protocolo') {
            protocoloDictaminado($id, $alumnoId, true);
        }
        if (isset($e['personal'])) {
            $hito = [];
            foreach ($e['personal']['campos'] ?? [] as $c) {
                // La toma de protesta o el examen: dentro de 15 días si aún no ocurre; si el trámite ya concluyó, hace 5 días (y ese día es el resultado).
                $hito[$c['k']] = $c['k'] === 'fecha' && in_array($e['clave'], ['fecha', 'resultado'], true)
                    ? date('Y-m-d', strtotime($hasta === 'fin' ? '-5 days' : '+15 days')) : valorCampo($c, $fijos);
            }
            $R::guardarHito($id, $e['clave'], $hito, $personal);
            $entregaId = null;
            foreach (array_filter([$e['personal']['entrega'] ?? null, ...($e['personal']['extras'] ?? [])]) as $of) {
                $ruta = pdfEjemplo($id, $of['clave'], $of['nombre'], $nombre);
                $doc = $R::registrarDocumento($id, $e['clave'], $of['clave'], 'personal', 'aprobado', $ruta, $of['clave'] . '.pdf', $personal);
                Database::ejecutar('UPDATE tit_documentos SET subdir_en = NOW() WHERE id = ?', [$doc]);
                $entregaId ??= $doc;
            }
            if (!empty($e['agenda'])) {
                juradoFirmado($id, $e['clave'], $e['agenda'], $entregaId, $personal, $hasta === 'fin' ? '-5 days' : '-20 days');
            }
        }
    }
    // Las otras etapas del alumno (datos con campos) quedan capturadas; el resto de la ruta, tal como la deja el flujo.
    $t = $R::obtener($id);
    $f = \App\Modules\Titulacion\Flujo::evaluar($t, $R::documentosVigentes($id), $R::hitos($id));
    if ($primeroObservado !== null) {
        [$doc, $d] = $primeroObservado;
        $razon = 'El documento no se lee completo: escanéalo de nuevo, a color y con todas sus páginas.';
        foreach ($R::documentosVigentes($id) as $fila) {
            if ($fila['estado'] === 'en_revision' && (int) $fila['id'] !== $doc && $fila['etapa'] === $hasta) {
                $R::revisarDocumento((int) $fila['id'], 'aprobado', null, $personal);
            }
        }
        $R::revisarDocumento($doc, 'rechazado', $razon, $personal);
        $R::evento($id, $personal, 'observacion', 'Documento con observaciones: ' . $d['nombre'] . ' — ' . $razon);
        \App\Modules\Titulacion\GestionController::avisarObservacion($t, $d['nombre'], $razon,
            'titulacion/licenciatura/tramite/' . $id . '?etapa=' . rawurlencode($hasta) . '#doc-' . rawurlencode($d['clave']));
        $f = \App\Modules\Titulacion\Flujo::evaluar($t, $R::documentosVigentes($id), $R::hitos($id));
    }
    if ($hasta === 'protocolo' && in_array($modo, ['observado', 'aprobado'], true)) {
        protocoloDictaminado($id, $alumnoId, $modo === 'aprobado');
        $f = \App\Modules\Titulacion\Flujo::evaluar($t, $R::documentosVigentes($id), $R::hitos($id));
    }
    $ultima = $claves[array_key_last($claves)];
    $R::actualizarAvance($id, $f['actual'] ?? $ultima, $f['completo'] ? 'concluido' : 'abierto', $f['completo'] ? ($fijos['resultado']) : null);
    // Fecha libre para el examen: un lunes a más de tres semanas (la agenda pide 10 días hábiles), en el formato que se teclea.
    $lunes = new DateTimeImmutable($hasta === 'fecha' ? '+35 days' : '+21 days');   // el definitivo, otro día que el previo
    $lunes = $lunes->modify('+' . ((8 - (int) $lunes->format('N')) % 7) . ' days');
    return ['tramite' => $id, 'folio' => $t['folio'], 'etapa' => $f['actual'] ?? 'concluido', 'fecha_examen' => $lunes->format('dmY')];
}
