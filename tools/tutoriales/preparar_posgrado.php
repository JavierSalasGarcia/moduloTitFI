<?php
/**
 * Preparación de la base LOCAL para los tutoriales de obtención de grado en posgrado (videos 12 y 13-B;
 * docs/TUTORIALES_VIDEO.md). Mismas protecciones que preparar.php: solo línea de comandos, solo bases locales de pruebas y
 * solo cuentas ficticias con «ejemplo» en el correo. motor.py la usa para las acciones `pos_*` de `preparar:`.
 * Solo borra los trámites de posgrado de la cuenta indicada. Imprime un JSON en la última línea.
 *
 *   php tools/tutoriales/preparar_posgrado.php pos_personal <correo>
 *        concede a la cuenta la función «posgrado.personal» por un año (Auxiliar de Estudios Avanzados)
 *   php tools/tutoriales/preparar_posgrado.php pos_egresado <correo> <nombre> <género> <clave> <siglas del programa>
 *        egresado ficticio de ese programa de posgrado (p. ej. MCI), verificado y con contraseña
 *   php tools/tutoriales/preparar_posgrado.php pos_tramite <correo del egresado> <modo> <correo del director> <nombre del director> <grado>
 *        borra sus trámites de posgrado y deja uno nuevo con el examen previo registrado y los datos completos. Modos:
 *        requisitos  los PDF del momento 1 «En revisión» (los tres del previo ya validados), el voto, el formato de datos y la
 *                    constancia de no adeudo firmados y las fotografías recibidas: falta validar y cotejar
 *        voto        el voto aprobatorio pedido al director, sin firmar; devuelve {token} para abrir su enlace
 *                    (posgrado/firma/t/{token})
 *        visto_bueno requisitos validados y cotejados, oficio de cotejo firmado, sínodo propuesto con esa persona como
 *                    primer propietario (miembro del NAB; el director es otro profesor ficticio) y la solicitud firmada:
 *                    falta su visto bueno; devuelve {token} de su enlace
 *        acuse       como visto_bueno, pero con todos los vistos buenos firmados, el examen programado y las invitaciones
 *                    firmadas por la Coordinación: falta que esa persona acuse de recibido; devuelve {token}
 *   php tools/tutoriales/preparar_posgrado.php pos_completar <correo del egresado> <correo de la Auxiliar>
 *        valida y coteja (como la Auxiliar) lo que falte del momento 1; un documento devuelto se da por corregido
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
use App\Modules\Posgrado\Catalogo;
use App\Modules\Posgrado\Flujo;
use App\Modules\Posgrado\PosgradoRepository as R;
use App\Modules\Posgrado\Services\Firmas;

App::cargarConfiguracion();
$db = (string) App::config('db.nombre', '');
if (!in_array($db, ['plataforma_fi', 'fi_ux_test_20260909', 'titulacion'], true) || str_starts_with($db, 'u429286701')) {
    fwrite(STDERR, "Base «{$db}» no permitida: solo pruebas locales.\n");
    exit(1);
}
$accion = $argv[1] ?? '';
$correo = strtolower(trim((string) ($argv[2] ?? '')));
if (!str_contains($correo, 'ejemplo') || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Solo cuentas ficticias con «ejemplo» en el correo.\n");
    exit(1);
}

$r = AccessControl::internal(function () use ($accion, $correo, $argv): array {
    Database::ejecutar('DELETE FROM acceso_limites');
    $id = (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [$correo]);
    switch ($accion) {
        case 'pos_personal':
            if (!$id) {
                throw new RuntimeException('No existe la cuenta ficticia ' . $correo);
            }
            concesion($id, 'posgrado.personal');
            return ['personal' => $correo];

        case 'pos_egresado':
            [$nombre, $genero, $clave, $siglas] = array_map('strval', array_slice($argv, 3, 4));
            if (!str_contains($nombre, 'Ejemplo')) {
                throw new RuntimeException('Solo personas ficticias con «Ejemplo» en el nombre.');
            }
            $programa = (int) Database::valor("SELECT id FROM programas WHERE siglas = ? AND nivel = 'posgrado'", [$siglas]);
            if (!$programa) {
                throw new RuntimeException('Programa de posgrado desconocido: ' . $siglas);
            }
            $hash = password_hash($clave, PASSWORD_DEFAULT);
            if ($id) {
                Database::ejecutar("UPDATE usuarios SET nombre = ?, genero = ?, password_hash = ?, rol = 'alumno', activo = 1, programa_id = ?, departamento_id = NULL,
                    cargo = NULL, permite_contrasena = 1, logins_contrasena_restantes = 20, totp_secret = NULL WHERE id = ?", [$nombre, $genero, $hash, $programa, $id]);
            } else {
                $id = Database::ejecutar("INSERT INTO usuarios (nombre, genero, email, password_hash, rol, activo, programa_id, permite_contrasena, logins_contrasena_restantes)
                    VALUES (?, ?, ?, ?, 'alumno', 1, ?, 1, 20)", [$nombre, $genero, $correo, $hash, $programa]);
            }
            Database::ejecutar('DELETE FROM usuarios_biometria WHERE usuario_id = ?', [$id]);
            Database::ejecutar('REPLACE INTO cuenta_verificacion (usuario_id, creado_en, verificado_en) VALUES (?, NOW(), NOW())', [$id]);
            Database::ejecutar("INSERT IGNORE INTO usuario_correos (usuario_id, email, principal, origen) VALUES (?, ?, 1, 'cuenta')", [$id, $correo]);
            return ['usuario_id' => $id];

        case 'pos_tramite':
            if (!$id) {
                throw new RuntimeException('Primero crea al egresado con pos_egresado.');
            }
            [$modo, $dirCorreo, $dirNombre, $dirGrado] = array_map('strval', array_slice($argv, 3, 4));
            $dirCorreo = strtolower(trim($dirCorreo));
            if (!str_contains($dirCorreo, 'ejemplo') || !str_contains($dirNombre, 'Ejemplo')) {
                throw new RuntimeException('El director también debe ser ficticio («ejemplo»).');
            }
            return tramitePosgrado($id, $correo, $modo, $dirCorreo, $dirNombre, $dirGrado);

        case 'pos_completar':
            $aux = (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [strtolower(trim((string) ($argv[3] ?? '')))]);
            if (!$id || !$aux || !str_contains(strtolower((string) ($argv[3] ?? '')), 'ejemplo')) {
                throw new RuntimeException('Faltan las cuentas ficticias del egresado o de la Auxiliar.');
            }
            return completar($id, $aux);
    }
    throw new InvalidArgumentException('Acción desconocida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";

/** Concesión vigente por un año (docs/CONCESIONES_DE_ACCESO.md); si ya la tiene, no se duplica. */
function concesion(int $usuarioId, string $funcion): void
{
    if (Database::valor('SELECT 1 FROM acceso_concesiones WHERE usuario_id = ? AND funcion = ? AND recurso_id IS NULL AND revocado_en IS NULL AND vigente_hasta >= CURDATE()', [$usuarioId, $funcion])) {
        return;
    }
    $otorga = (int) (Database::valor("SELECT id FROM usuarios WHERE email = 'admin.ejemplo@uaemex.mx'") ?: $usuarioId);
    Database::ejecutar(
        "INSERT INTO acceso_concesiones (usuario_id, funcion, permiso, motivo, otorgado_por, vigente_desde, vigente_hasta)
         VALUES (?, ?, 'usar', 'Tutoriales en video (base local)', ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 YEAR))",
        [$usuarioId, $funcion, $otorga]
    );
}

/** Borra los trámites de posgrado de la persona, sus archivos y sus avisos de posgrado. */
function borrarPosgrado(int $alumnoId, string $correo): void
{
    $base = rtrim((string) App::config('archivos.storage'), '/\\');
    foreach (array_column(Database::todas('SELECT id FROM pos_tramites WHERE alumno_id = ?', [$alumnoId]), 'id') as $t) {
        foreach (['pos_firmas', 'pos_generados', 'pos_documentos', 'pos_hitos', 'pos_eventos'] as $tabla) {
            Database::ejecutar("DELETE FROM `$tabla` WHERE tramite_id = ?", [(int) $t]);
        }
        Database::ejecutar('DELETE FROM pos_tramites WHERE id = ?', [(int) $t]);
        $dir = $base . '/posgrado/' . (int) $t;
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }
            rmdir($dir);
        }
    }
    Database::ejecutar("DELETE FROM notificaciones WHERE email = ? AND origen = 'posgrado'", [$correo]);
}

/** PDF de ejemplo (marca «EJEMPLO», DM Sans) en storage/posgrado/<id>/; devuelve [ruta relativa, huella]. */
function pdfPosgrado(int $tramiteId, string $clave, string $titulo, string $persona): array
{
    $rel = 'posgrado/' . $tramiteId . '/' . $clave . '_ejemplo.pdf';
    $abs = rtrim((string) App::config('archivos.storage'), '/\\') . '/' . $rel;
    @mkdir(dirname($abs), 0770, true);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/archivo_ejemplo.php') . ' ' . escapeshellarg($abs) . ' '
        . escapeshellarg($titulo) . ' ' . escapeshellarg($persona), $o, $rc);
    if ($rc !== 0 || !is_file($abs)) {
        throw new RuntimeException('No se pudo generar el PDF de ejemplo de ' . $clave);
    }
    return [$rel, (string) hash_file('sha256', $abs)];
}

/** «Acta de nacimiento» → Acta_de_nacimiento.pdf */
function nombrePdf(string $nombre): string
{
    $n = trim(preg_replace('/\s*[(:].*$/u', '', $nombre));
    $n = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $n);
    return trim(preg_replace('/[^A-Za-z0-9]+/', '_', $n), '_') . '.pdf';
}

/** Recalcula el momento del trámite como lo hace el controlador al guardar. */
function sincronizar(int $tramiteId): array
{
    $t = R::obtener($tramiteId);
    $ev = Flujo::evaluar($t, R::documentosVigentes($tramiteId), R::hitos($tramiteId), R::generadosVigentes($tramiteId), Firmas::estado($tramiteId));
    R::actualizarAvance($tramiteId, Flujo::momentoGuardado($ev), $ev['completo'] ? 'concluido' : 'abierto', null);
    return $ev;
}

/** Firma, como si ya la hubieran hecho, las firmas pendientes del documento (sin estampar: nadie las abre en el video). */
function firmado(int $tramiteId, string $doc): void
{
    Database::ejecutar(
        "UPDATE pos_firmas f JOIN pos_generados g ON g.id = f.generado_id AND g.vigente = 1
            SET f.estado = 'firmada', f.firmada_en = NOW(), f.enviada_en = COALESCE(f.enviada_en, NOW()), f.token_hash = NULL
          WHERE f.tramite_id = ? AND f.documento = ? AND f.estado = 'pendiente'",
        [$tramiteId, $doc]
    );
}

function tramitePosgrado(int $alumnoId, string $correo, string $modo, string $dirCorreo, string $dirNombre, string $dirGrado): array
{
    if (!in_array($modo, ['requisitos', 'voto', 'visto_bueno', 'acuse'], true)) {
        throw new InvalidArgumentException('Modo desconocido: ' . $modo);
    }
    borrarPosgrado($alumnoId, $correo);
    $sinodal = null;
    if ($modo === 'visto_bueno' || $modo === 'acuse') {
        // La persona indicada es sinodal; dirige la tesis otro profesor ficticio.
        $sinodal = ['nombre' => $dirGrado . ' ' . $dirNombre, 'correo' => $dirCorreo];
        [$dirCorreo, $dirNombre, $dirGrado] = ['rafael.ejemplo@uaemex.mx', 'Rafael Ejemplo Soto', 'Dr.'];
    }
    $u = Database::una('SELECT u.nombre, p.id AS programa_id, p.siglas, p.nombre AS programa FROM usuarios u LEFT JOIN programas p ON p.id = u.programa_id WHERE u.id = ?', [$alumnoId]);
    if (empty($u['programa_id'])) {
        throw new RuntimeException('El egresado no tiene programa de posgrado (pos_egresado).');
    }
    $personal = (int) (Database::valor("SELECT id FROM usuarios WHERE email = 'prueba.jefatura.titulacion@uaemex.mx'") ?: $alumnoId);
    $previo = date('Y-m-d', strtotime('-40 days'));
    $interesado = [
        'nombre' => (string) $u['nombre'], 'acentos' => 'no', 'cuenta' => '2412345', 'programa_id' => (int) $u['programa_id'],
        'programa' => (string) $u['programa'], 'programa_siglas' => (string) $u['siglas'],
        'nivel' => preg_match('/^Doctorado/iu', (string) $u['programa']) ? 'doctorado' : 'maestria', 'plan' => $u['siglas'] . '-2020',
        'telefono' => '7220000000', 'correo' => str_replace('@uaemex.mx', '@gmail.com', $correo), 'ocupacion' => 'Ingeniero de proyectos',
        'periodo_inicio' => '2024B', 'titulo' => 'Modelo de predicción de demanda de transporte público con aprendizaje automático',
        'modalidad' => 'tesis', 'fecha_previo' => $previo,
        'director_grado' => $dirGrado, 'director_nombre' => $dirNombre, 'director_correo' => $dirCorreo,
        'codirector_grado' => '', 'codirector_nombre' => '', 'codirector_correo' => '', 'tutor_grado' => '', 'tutor_nombre' => '', 'tutor_correo' => '',
        'ultima_calificacion' => date('Y-m-d', strtotime('-2 months')),
    ];
    $id = R::crear($alumnoId, (string) $interesado['nivel'], ['interesado' => $interesado]);
    R::guardarDatos($id, ['interesado' => $interesado]);
    R::evento($id, $alumnoId, 'creacion', 'Trámite de evaluación de grado iniciado.');
    $t = R::obtener($id);

    // Examen previo: sus tres requisitos validados (cuentan también para el definitivo) y el resultado registrado.
    foreach (['registro_protocolo', 'certificado_autenticidad', 'folio_egresados'] as $clave) {
        [$ruta, $huella] = pdfPosgrado($id, $clave, Catalogo::nombreDocumento($clave), (string) $u['nombre']);
        $doc = R::registrarDocumento($id, $clave, 'pdf', 'validado', $ruta, nombrePdf(Catalogo::nombreDocumento($clave)), $huella, $alumnoId);
        R::revisarDocumento($doc, 'validado', null, $personal);
    }
    R::guardarHito($id, 'resultado_previo', ['fecha' => $previo, 'libro' => 1, 'observaciones' => '', 'externo' => 1,
        'justificacion' => 'Caso de ejemplo para los tutoriales en video.'], $personal);
    R::evento($id, $personal, 'resultado', 'Examen previo realizado el ' . Flujo::fechaLarga($previo) . '. Sigue el examen definitivo.');

    if ($modo === 'voto') {
        Firmas::emitir($t, 'voto', $alumnoId);
        $token = enlacePropio($id, 'voto', $dirCorreo);
        sincronizar($id);
        return ['tramite_pos' => $id, 'folio_pos' => $t['folio'], 'token' => $token];
    }

    // Formatos firmados en línea (voto y datos del interesado) y la constancia de no adeudo que firma la Coordinación.
    foreach (['voto', 'datos_interesado', 'no_adeudo'] as $doc) {
        Firmas::emitir(R::obtener($id), $doc, $doc === 'no_adeudo' ? $personal : $alumnoId);
        firmado($id, $doc);
    }
    foreach (['fotos_ovalo', 'fotos_semititulo'] as $clave) {
        R::registrarDocumento($id, $clave, 'fisico', 'recibido', null, null, null, $personal);
    }
    // Los demás PDF del momento 1, enviados a validación.
    $ev = sincronizar($id);
    foreach ($ev['requisitos'] as $clave => $req) {
        if ($req['tipo'] !== 'pdf' || $req['doc'] !== null) {
            continue;
        }
        [$ruta, $huella] = pdfPosgrado($id, $clave, (string) $req['nombre'], (string) $u['nombre']);
        R::registrarDocumento($id, $clave, 'pdf', 'subido', $ruta, nombrePdf((string) $req['nombre']), $huella, $alumnoId);
    }
    R::evento($id, $alumnoId, 'documento', 'Enviados a validación los documentos del examen definitivo.');
    $ev = sincronizar($id);
    if ($modo === 'requisitos') {
        return ['tramite_pos' => $id, 'folio_pos' => $t['folio'], 'por_validar' => $ev['enRevision']];
    }

    // visto_bueno: cotejo registrado y su oficio firmado, sínodo propuesto y la solicitud del director firmada.
    completar($alumnoId, $personal);
    R::guardarHito($id, 'cotejo', ['fecha' => date('Y-m-d', strtotime('-3 days')), 'hora' => '10:00'], $personal);
    Firmas::emitir(R::obtener($id), 'cotejo', $personal);
    firmado($id, 'cotejo');
    $fecha = \App\Modules\Titulacion\Services\Calendario::agregarHabiles(new DateTimeImmutable('today'), Catalogo::DIAS_SUGERIDOS)->format('Y-m-d');
    $otros = [['Dra. Sonia Ejemplo Arce', 'sonia'], ['Dr. Hugo Ejemplo Leal', 'hugo.sinodal'], ['Mtra. Inés Ejemplo Paz', 'ines'],
        ['Dr. Tomás Ejemplo Vela', 'tomas.sinodal'], ['Dra. Olga Ejemplo Ruiz', 'olga'], ['Dr. Félix Ejemplo Mora', 'felix']];
    $miembros = [['nombre' => $sinodal['nombre'], 'tipo' => 'nab', 'correo' => $sinodal['correo'], 'externo' => 0]];
    foreach ($otros as [$n, $c]) {
        $miembros[] = ['nombre' => $n, 'tipo' => 'nab', 'correo' => $c . '.ejemplo@uaemex.mx', 'externo' => 0];
    }
    $datos = R::obtener($id)['datos'];
    $datos['sinodo'] = ['miembros' => $miembros, 'fecha' => $fecha, 'hora' => '11:00', 'modalidad' => 'presencial', 'modelo' => 'tradicional'];
    R::guardarDatos($id, $datos);
    Firmas::emitir(R::obtener($id), 'solicitud', $alumnoId);
    firmado($id, 'solicitud');
    Firmas::emitir(R::obtener($id), 'visto_bueno', $alumnoId);
    // Los demás sinodales ya dieron su visto bueno; falta el de la persona del video.
    Database::ejecutar(
        "UPDATE pos_firmas f JOIN pos_generados g ON g.id = f.generado_id AND g.vigente = 1
            SET f.estado = 'firmada', f.firmada_en = NOW(), f.enviada_en = COALESCE(f.enviada_en, NOW()), f.token_hash = NULL,
                f.respuestas = '{\"concluida\":\"si\",\"entregada\":\"si\",\"periodo\":\"si\"}'
          WHERE f.tramite_id = ? AND f.documento = 'visto_bueno' AND f.estado = 'pendiente' AND (f.email IS NULL OR f.email <> ?)",
        [$id, $sinodal['correo']]
    );
    if ($modo === 'visto_bueno') {
        $token = enlacePropio($id, 'visto_bueno', $sinodal['correo']);
        sincronizar($id);
        return ['tramite_pos' => $id, 'folio_pos' => $t['folio'], 'token' => $token];
    }
    // acuse: su visto bueno también firmado (con su antigüedad), el examen programado y las invitaciones firmadas.
    firmado($id, 'visto_bueno');
    $ingreso = [];
    foreach ($miembros as $n => $m) {
        $ingreso[$n] = sprintf('%d-08-16', 1995 + $n * 2);
    }
    $cargos = \App\Modules\Posgrado\Services\Presidencia::asignar($miembros, $ingreso, range(0, Catalogo::SINODO_PROPIETARIOS - 1));
    R::guardarHito($id, 'programacion', ['fecha' => $fecha, 'hora' => '11:00', 'lugar' => 'Sala de exámenes de grado, edificio de Estudios Avanzados',
        'modalidad' => 'presencial', 'ingreso' => $ingreso] + $cargos, $personal);
    Firmas::emitir(R::obtener($id), 'invitaciones', $personal);
    firmado($id, 'invitaciones');
    Firmas::emitir(R::obtener($id), 'acuse', $personal);
    Database::ejecutar(
        "UPDATE pos_firmas f JOIN pos_generados g ON g.id = f.generado_id AND g.vigente = 1
            SET f.estado = 'firmada', f.firmada_en = NOW(), f.enviada_en = COALESCE(f.enviada_en, NOW()), f.token_hash = NULL
          WHERE f.tramite_id = ? AND f.documento = 'acuse' AND f.estado = 'pendiente' AND (f.email IS NULL OR f.email <> ?)",
        [$id, $sinodal['correo']]
    );
    $token = enlacePropio($id, 'acuse', $sinodal['correo']);
    sincronizar($id);
    return ['tramite_pos' => $id, 'folio_pos' => $t['folio'], 'token' => $token];
}
/** Enlace personal de un firmante con un token propio, para abrirlo en el video (el que va por correo no se conoce). */
function enlacePropio(int $tramiteId, string $doc, string $email): string
{
    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    Database::ejecutar(
        "UPDATE pos_firmas f JOIN pos_generados g ON g.id = f.generado_id AND g.vigente = 1
            SET f.token_hash = ?, f.enviada_en = NOW(), f.vence = DATE_ADD(NOW(), INTERVAL 15 DAY)
          WHERE f.tramite_id = ? AND f.documento = ? AND f.email = ? AND f.estado = 'pendiente'",
        [hash('sha256', $token), $tramiteId, $doc, $email]
    );
    if (!Database::valor('SELECT COUNT(*) FROM pos_firmas WHERE token_hash = ?', [hash('sha256', $token)])) {
        throw new RuntimeException('No hay firma pendiente de ' . $email . ' en ' . $doc);
    }
    return $token;
}

/** Lo que la Auxiliar de Estudios Avanzados haría fuera de cámara: validar y cotejar todo lo pendiente del momento 1. */
function completar(int $alumnoId, int $auxiliar): array
{
    $id = (int) Database::valor("SELECT id FROM pos_tramites WHERE alumno_id = ? AND estado = 'abierto' ORDER BY id DESC LIMIT 1", [$alumnoId]);
    if (!$id) {
        throw new RuntimeException('El egresado no tiene trámite de posgrado abierto.');
    }
    $nombre = (string) Database::valor('SELECT nombre FROM usuarios WHERE id = ?', [$alumnoId]);
    $ev = sincronizar($id);
    foreach ($ev['requisitos'] as $clave => $req) {
        if ($req['tipo'] !== 'pdf') {
            continue;
        }
        $doc = $req['doc'];
        if ($doc === null || $doc['estado'] === 'devuelto') {
            // El egresado subió el corregido.
            [$ruta, $huella] = pdfPosgrado($id, $clave . '_v2', (string) $req['nombre'], $nombre);
            $nuevo = R::registrarDocumento($id, $clave, 'pdf', 'subido', $ruta, nombrePdf((string) $req['nombre']), $huella, $alumnoId);
            $doc = R::documento($nuevo);
        }
        if ($doc['estado'] !== 'validado') {
            R::revisarDocumento((int) $doc['id'], 'validado', null, $auxiliar);
        }
        if (!empty($req['cotejo']) && empty($doc['cotejado_en'])) {
            R::cotejarDocumento((int) $doc['id'], $auxiliar);
        }
    }
    $ev = sincronizar($id);
    return ['tramite_pos' => $id, 'completos' => $ev['requisitosCompletos']];
}
