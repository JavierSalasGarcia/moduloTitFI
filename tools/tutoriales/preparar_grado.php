<?php
/**
 * Preparación de la base LOCAL para los tutoriales de titulación con trabajo escrito, sin trabajo escrito y obtención de
 * grado en posgrado (docs/TUTORIALES_VIDEO.md, videos 9, 10 y 11). Mismas protecciones que preparar.php: solo línea de
 * comandos, solo bases locales de pruebas y solo cuentas ficticias con «ejemplo» en el correo. motor.py la usa para las
 * acciones `grado_*` de `preparar:`. Imprime un JSON en la última línea. Solo toca trámites de la persona indicada.
 *
 * Personal y papeles (aditivo: no quita a nadie de otro papel ni borra datos de otros videos):
 *   grado_titulacion_personal <correo>     concesión «titulacion.personal» (valida y coteja en «Validar trámites»)
 *   grado_personal <correo>                concesión «posgrado.personal» (Auxiliar de Estudios Avanzados)
 *   grado_coordinacion <correo> <nombre> <auxiliar>
 *        quien firma por la Coordinación de Estudios Avanzados (ajustes posgrado_coordinador_*) y el nombre de la Auxiliar
 *
 * Licenciatura (el trámite lo deja preparar.php «tramite»; esto solo ajusta lo que esa acción fija):
 *   grado_lic_asesor <alumno> <asesor>     el protocolo del trámite vigente queda con ese asesor (cuenta ficticia)
 *   grado_lic_revisor <alumno> <revisor>   protocolo enviado: vuelta de revisión abierta y asignada a ese revisor, que se
 *                                          agrega al comité de la licenciatura si no está (nadie sale del comité)
 *   grado_lic_validar <alumno> <doc1,doc2,…> [cotejar]
 *                                          esos documentos (de cualquier etapa) quedan subidos y validados; con «cotejar»,
 *                                          además cotejados con el original
 *   grado_lic_fecha <alumno> [días]        fecha libre para el examen (fecha_examen, ddmmaaaa) desde la fecha mínima de la agenda
 *   grado_lic_ratificar <alumno> [sinodal] el Coordinador firma sin cambios el sínodo solicitado y la Subdirección, los oficios
 *   grado_lic_aplazado <alumno> [c1,…,c5]  examen definitivo registrado como «Aplazado» (vuelve a «Elegir fecha y hora»);
 *                                          con correos, ese queda como el sínodo anterior propuesto
 *
 * Posgrado (egresada de un programa de posgrado; el trámite se arma con los mismos servicios del módulo):
 *   grado_egresada <correo> <nombre> <siglas>   la cuenta queda como alumna de ese posgrado (MCI, MIAA…)
 *   grado_sin_tramite <correo>                  borra sus trámites de grado y sus archivos
 *   grado_tramite <correo> <hasta> <director> <s1,s2,s3,s4,s5,s6,s7>
 *        deja el trámite de grado de la persona en un punto del flujo, con todo lo anterior hecho como en la plataforma:
 *        inicio | datos | previo_requisitos | previo_validado | previo_propuesta | previo_firmado | previo_programado |
 *        previo_acusado | previo_hecho | requisitos | requisitos_validados | cotejo | cotejo_firmado | sinodo |
 *        sinodo_firmado | revision | programado | invitaciones | acuses | resultado | folio | concluido
 *        (antes: grado_personal y grado_coordinacion; el director y los sinodales, cuentas ficticias con contraseña)
 *   grado_firmar <correo> <documento> [rol] [excepto]
 *        firma, como lo haría cada quien, lo pendiente de ese documento (menos la firma del correo «excepto»)
 *   grado_actual <correo>                       id, folio y fechas (ddmmaaaa) del trámite de grado vigente
 *   grado_validar <correo>                      la Auxiliar valida y coteja lo enviado, recibe las entregas en físico y
 *                                               emite la constancia de no adeudo, que firma la Coordinación (rápido: en proceso)
 *   grado_enlace <correo> <documento> <firmante>
 *        enlace personal de firma del firmante (posgrado/firma/t/…, como el del correo, sin enviarlo): enlace y firma_id
 *   grado_subir <correo> [excepto c1,c2]        sube, por enviar, los PDF que faltan del examen definitivo, menos esos
 *   grado_emitir <correo> <c1,c2,…>             la Auxiliar emite esos oficios (quedan en firma de la Coordinación)
 *   grado_nab <correo> <c1,c2,…>                esos profesores ficticios quedan en el NAB del programa de la persona
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// Nada de lo que se prepare aquí manda correos: sin la llave del proveedor, los avisos solo quedan en la plataforma.
putenv('TRAZAFI_MAIL_TOKEN=');
require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\AccessControl;
use App\Core\App;
use App\Core\Database;

/** Etapas de grado_tramite, en orden: cada una deja hecho lo de las anteriores. */
const GRADO_ETAPAS = ['inicio', 'datos', 'previo_requisitos', 'previo_validado', 'previo_propuesta', 'previo_firmado', 'previo_programado',
    'previo_acusado', 'previo_hecho', 'requisitos', 'requisitos_validados', 'cotejo', 'cotejo_firmado', 'sinodo', 'sinodo_firmado',
    'revision', 'programado', 'invitaciones', 'acuses', 'resultado', 'folio', 'concluido'];

App::cargarConfiguracion();
$db = (string) App::config('db.nombre', '');
if (!in_array($db, ['plataforma_fi', 'fi_ux_test_20260909', 'titulacion'], true) || str_starts_with($db, 'u429286701')) {
    fwrite(STDERR, "Base «{$db}» no permitida: solo pruebas locales.\n");
    exit(1);
}
$accion = $argv[1] ?? '';
$correo = strtolower(trim((string) ($argv[2] ?? '')));
if (!str_starts_with($accion, 'grado_') || !str_contains($correo, 'ejemplo') || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Solo acciones grado_* y cuentas ficticias con «ejemplo» en el correo.\n");
    exit(1);
}
foreach (array_slice($argv, 3) as $otro) {
    // Cualquier otro correo que se pase también debe ser ficticio.
    foreach (preg_split('/,/', (string) $otro) as $c) {
        if (str_contains($c, '@') && !str_contains(strtolower($c), 'ejemplo')) {
            fwrite(STDERR, "Solo cuentas ficticias con «ejemplo» en el correo.\n");
            exit(1);
        }
    }
}

if ($accion === 'grado__llamar') {
    llamarHijo($argv);
    exit;
}

$r = AccessControl::internal(function () use ($accion, $correo, $argv): array {
    Database::ejecutar('DELETE FROM acceso_limites');
    $id = (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [$correo]);
    if (!$id) {
        throw new RuntimeException('Falta la cuenta ficticia ' . $correo . ' (créala antes con preparar.php).');
    }
    switch ($accion) {
        case 'grado_titulacion_personal':
            return ['concesion' => concesion($id, 'titulacion.personal')];

        case 'grado_personal':
            return ['concesion' => concesion($id, 'posgrado.personal')];

        case 'grado_coordinacion':
            $ajustes = ['posgrado_coordinador_correo' => $correo, 'posgrado_coordinador_nombre' => (string) ($argv[3] ?? ''),
                'posgrado_coordinador_cargo' => 'Coordinadora de Estudios Avanzados F.I.', 'posgrado_apoyo_nombre' => (string) ($argv[4] ?? '')];
            foreach ($ajustes as $k => $v) {
                if ($v !== '' && !str_contains($v, 'Ejemplo') && $k !== 'posgrado_coordinador_correo' && $k !== 'posgrado_coordinador_cargo') {
                    throw new InvalidArgumentException('Solo nombres ficticios con «Ejemplo».');
                }
                Database::ejecutar('INSERT INTO ajustes (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$k, $v]);
            }
            return ['coordinacion' => $correo];

        case 'grado_lic_asesor':
            return licAsesor($id, strtolower((string) ($argv[3] ?? '')));

        case 'grado_lic_revisor':
            return licRevisor($id, strtolower((string) ($argv[3] ?? '')));

        case 'grado_lic_validar':
            return licValidar($id, array_filter(explode(',', (string) ($argv[3] ?? ''))), ($argv[4] ?? '') === 'cotejar');

        case 'grado_lic_fecha':
            return licFecha((int) ($argv[3] ?? 0));

        case 'grado_lic_ratificar':
            return licRatificar($id, strtolower((string) ($argv[3] ?? '')));

        case 'grado_lic_aplazado':
            return licAplazado($id, array_filter(explode(',', strtolower((string) ($argv[3] ?? '')))));

        case 'grado_egresada':
            $nombre = (string) ($argv[3] ?? '');
            if (!str_contains($nombre, 'Ejemplo')) {
                throw new InvalidArgumentException('Solo nombres ficticios con «Ejemplo».');
            }
            $programa = (int) Database::valor("SELECT id FROM programas WHERE siglas = ? AND nivel = 'posgrado'", [(string) ($argv[4] ?? '')]);
            if (!$programa) {
                throw new InvalidArgumentException('Programa de posgrado desconocido.');
            }
            Database::ejecutar("UPDATE usuarios SET nombre = ?, rol = 'alumno', activo = 1, programa_id = ? WHERE id = ?", [$nombre, $programa, $id]);
            return ['usuario_id' => $id, 'programa_id' => $programa];

        case 'grado_sin_tramite':
            return ['borrados' => borrarGrado($id)];

        case 'grado_tramite':
            return gradoTramite($id, (string) ($argv[3] ?? 'datos'), strtolower((string) ($argv[4] ?? '')), array_filter(explode(',', strtolower((string) ($argv[5] ?? '')))));

        case 'grado_nab':
            return gradoNab($id, array_filter(explode(',', strtolower((string) ($argv[3] ?? '')))));

        case 'grado_firmar':
            $t = tramiteGrado($id);
            return ['firmadas' => firmarPendientes($t, (string) ($argv[3] ?? ''), ($argv[4] ?? '') ?: null, strtolower((string) ($argv[5] ?? '')))];

        case 'grado_actual':
            return datosGrado(tramiteGrado($id));

        case 'grado_validar':
            return gradoValidar(tramiteGrado($id));

        case 'grado_pedir_voto':
            // La egresada pide el voto aprobatorio y queda pendiente de la firma de su director.
            $t = tramiteGrado($id);
            $c = (array) ($t['datos']['interesado'] ?? []);
            llamar($correo, 'Tramite', 'datos', [(string) $t['id']], ['c' => ['ultima_calificacion' => date('Y-m-d', strtotime('-2 months'))] + $c]);
            llamar($correo, 'Tramite', 'pedirVoto', [(string) $t['id']]);
            return ['tramite' => (int) $t['id']];

        case 'grado_enlace':
            return gradoEnlace(tramiteGrado($id), (string) ($argv[3] ?? ''), strtolower((string) ($argv[4] ?? '')));

        case 'grado_subir':
            return ['subidos' => gradoSubir(tramiteGrado($id), array_filter(explode(',', (string) ($argv[3] ?? ''))))];

        case 'grado_emitir':
            $t = tramiteGrado($id);
            $aux = auxiliarGrado();
            foreach (array_filter(explode(',', (string) ($argv[3] ?? ''))) as $k) {
                llamar($aux, 'Gestion', 'emitir', [(string) $t['id'], $k]);
            }
            return ['tramite' => (int) $t['id']];
    }
    throw new InvalidArgumentException('Acción desconocida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE), PHP_EOL;

// ------------------------------------------------------------------------------------------------ comunes

/** Concesión de acceso vigente por un año (Acceso::puede); repetible. */
function concesion(int $usuarioId, string $funcion): int
{
    $ya = (int) Database::valor("SELECT id FROM acceso_concesiones WHERE usuario_id = ? AND funcion = ? AND permiso = 'usar' AND revocado_en IS NULL
        AND vigente_hasta >= CURDATE() AND recurso_id IS NULL LIMIT 1", [$usuarioId, $funcion]);
    if ($ya) {
        return $ya;
    }
    $otorga = (int) (Database::valor("SELECT id FROM usuarios WHERE rol = 'admin' AND id <> ? ORDER BY id LIMIT 1", [$usuarioId]) ?: $usuarioId);
    return Database::ejecutar("INSERT INTO acceso_concesiones (usuario_id, funcion, recurso_id, departamento_id, permiso, motivo, otorgado_por, vigente_desde, vigente_hasta)
        VALUES (?, ?, NULL, NULL, 'usar', 'Tutoriales en video (base local)', ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 YEAR))", [$usuarioId, $funcion, $otorga]);
}

/** PDF de ejemplo (marca «EJEMPLO», DM Sans) en storage/<rel>; devuelve la ruta relativa. */
function pdfEjemplo(string $rel, string $titulo, string $persona): string
{
    $abs = rtrim((string) App::config('archivos.storage'), '/\\') . '/' . $rel;
    @mkdir(dirname($abs), 0770, true);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/archivo_ejemplo.php') . ' ' . escapeshellarg($abs) . ' '
        . escapeshellarg($titulo) . ' ' . escapeshellarg($persona), $o, $rc);
    if ($rc !== 0 || !is_file($abs)) {
        throw new RuntimeException('No se pudo generar el PDF de ejemplo ' . $rel);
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

function personal(): int
{
    return (int) (Database::valor("SELECT id FROM usuarios WHERE email = 'prueba.jefatura.titulacion@uaemex.mx'")
        ?: Database::valor("SELECT id FROM usuarios WHERE rol = 'admin' ORDER BY id LIMIT 1"));
}

// ----------------------------------------------------------------------------------------- licenciatura

function tramiteLic(int $alumnoId): array
{
    $id = (int) Database::valor("SELECT id FROM tit_tramites WHERE alumno_id = ? AND estado IN ('abierto','concluido') ORDER BY id DESC LIMIT 1", [$alumnoId]);
    $t = $id ? \App\Modules\Titulacion\TitulacionRepository::obtener($id) : null;
    if (!$t) {
        throw new RuntimeException('La persona no tiene trámite de licenciatura (prepáralo con preparar.php «tramite»).');
    }
    return $t;
}

/** Recalcula la etapa actual del trámite de licenciatura, como lo hace el flujo después de cada cambio. */
function avanzarLic(int $id): array
{
    $R = \App\Modules\Titulacion\TitulacionRepository::class;
    $t = $R::obtener($id);
    $f = \App\Modules\Titulacion\Flujo::evaluar($t, $R::documentosVigentes($id), $R::hitos($id));
    $claves = array_column($f['etapas'], 'clave');
    $R::actualizarAvance($id, $f['actual'] ?? end($claves), $f['completo'] ? 'concluido' : 'abierto', $f['completo'] ? ($t['resultado'] ?: null) : null);
    return ['tramite' => $id, 'folio' => $t['folio'], 'etapa' => $f['actual'] ?? 'concluido'];
}

function licAsesor(int $alumnoId, string $asesor): array
{
    $u = Database::una('SELECT nombre, grado, genero, email FROM usuarios WHERE email = ?', [$asesor]);
    if (!$u || !str_contains($asesor, 'ejemplo')) {
        throw new InvalidArgumentException('Primero crea la cuenta ficticia del asesor con «profesor».');
    }
    $t = tramiteLic($alumnoId);
    $datos = $t['datos'];
    if (!isset($datos['protocolo'])) {
        return ['tramite' => (int) $t['id'], 'asesor_nombre_protocolo' => 'sin protocolo'];
    }
    $datos['protocolo']['asesor'] = $u['nombre'];
    $datos['protocolo']['asesor_correo'] = $u['email'];
    $datos['protocolo']['asesor_grado'] = (string) $u['grado'];
    $datos['protocolo']['asesor_genero'] = (string) $u['genero'];
    \App\Modules\Titulacion\TitulacionRepository::guardarDatos((int) $t['id'], $datos);
    return ['tramite' => (int) $t['id'], 'asesor_nombre_protocolo' => $u['nombre']];
}

function licRevisor(int $alumnoId, string $revisor): array
{
    $R = \App\Modules\Titulacion\TitulacionRepository::class;
    $Repo = \App\Modules\Titulacion\RevisionRepository::class;
    $Rev = \App\Modules\Titulacion\Services\RevisionProtocolo::class;
    $u = Database::una('SELECT id, nombre, grado FROM usuarios WHERE email = ?', [$revisor]);
    if (!$u || !str_contains($revisor, 'ejemplo')) {
        throw new InvalidArgumentException('Primero crea la cuenta ficticia del revisor con «profesor».');
    }
    $t = tramiteLic($alumnoId);
    $carrera = (string) ($t['datos']['datos']['carrera'] ?? 'computacion');
    if ($Repo::encargados($carrera) === []) {
        throw new RuntimeException('El comité de la licenciatura no tiene responsable.');
    }
    $fila = (int) Database::valor('SELECT id FROM tit_comision_miembros WHERE carrera = ? AND email = ?', [$carrera, $revisor]);
    $nombre = trim(($u['grado'] ?? '') . ' ' . $u['nombre']);
    if ($fila) {
        Database::ejecutar("UPDATE tit_comision_miembros SET activo = 1 WHERE id = ? AND rol = 'miembro'", [$fila]);
    } else {
        $fila = Database::ejecutar("INSERT INTO tit_comision_miembros (carrera, nombre, email, rol, activo) VALUES (?, ?, ?, 'miembro', 1)", [$carrera, $nombre, $revisor]);
    }
    $doc = 0;
    foreach ($R::documentosVigentes((int) $t['id']) as $d) {
        if ($d['clave'] === 'protocolo_firmado') {
            $doc = (int) $d['id'];
        }
    }
    if (!$doc) {
        throw new RuntimeException('El trámite no tiene protocolo enviado (usa «tramite … protocolo enviados»).');
    }
    $ronda = $Repo::rondaAbierta((int) $t['id']) ?: null;
    if (!$ronda) {
        $Rev::nuevaRonda($t, $doc);
        $ronda = $Repo::rondaAbierta((int) $t['id']);
    }
    $encargada = Database::una('SELECT id, nombre, email, grado, genero FROM usuarios WHERE email = ?', [(string) $Repo::encargados($carrera)[0]['email']]);
    $Rev::asignar($Repo::ronda((int) $ronda['id']), [$fila], (int) ($encargada['id'] ?? personal()));
    $asignada = (int) Database::valor('SELECT id FROM tit_revision_asignaciones WHERE revision_id = ? AND miembro_id = ? ORDER BY id DESC LIMIT 1', [(int) $ronda['id'], $fila]);
    return ['tramite' => (int) $t['id'], 'ronda' => (int) $ronda['id'], 'asignada' => $asignada];
}

function licValidar(int $alumnoId, array $claves, bool $cotejar): array
{
    $R = \App\Modules\Titulacion\TitulacionRepository::class;
    $t = tramiteLic($alumnoId);
    $id = (int) $t['id'];
    $personal = personal();
    $nombre = (string) ($t['datos']['datos']['nombre'] ?? $t['alumno_nombre']);
    $hechos = [];
    foreach (\App\Modules\Titulacion\Catalogo::etapas((string) $t['modalidad'], $t['variante'] ?? null) as $e) {
        foreach ($e['documentos'] ?? [] as $d) {
            if (!in_array($d['clave'], $claves, true)) {
                continue;
            }
            $ruta = 'titulacion/' . $id . '/' . $d['clave'] . '_ejemplo.pdf';
            pdfEjemplo($ruta, $d['nombre'], $nombre);
            $doc = $R::registrarDocumento($id, $e['clave'], $d['clave'], 'alumno', 'aprobado', $ruta, nombreArchivo($d['nombre']), $alumnoId);
            $R::revisarDocumento($doc, 'aprobado', null, $personal);
            if ($cotejar && !empty($d['cotejo'])) {
                Database::ejecutar('UPDATE tit_documentos SET cotejo_en = NOW(), cotejo_por = ? WHERE id = ?', [$personal, $doc]);
            }
            $hechos[] = $d['clave'];
        }
    }
    return avanzarLic($id) + ['validados' => $hechos];
}

/** El departamento registra «Aplazado»: se conserva el sínodo y el trámite vuelve a pedir la fecha del examen definitivo. */
function licAplazado(int $alumnoId, array $sinodo = []): array
{
    // Como GestionController al registrar «Aplazado»: acta del aplazamiento y regreso a «Elegir fecha y hora».
    $t = tramiteLic($alumnoId);
    $datos = ['fecha' => date('Y-m-d'), 'acta' => '6' . $t['id'], 'resultado' => 'aplazado'];
    \App\Modules\Titulacion\Services\Actas::registrar($t, $datos['acta'], true, $datos['fecha']);
    \App\Modules\Titulacion\Services\Aplazamiento::registrar($t, $datos, personal());
    if ($sinodo) {
        // El sínodo que el video mostró al solicitar el definitivo (preparar.php «tramite» usa otro jurado de ejemplo).
        $propuesta = [];
        foreach ($sinodo as $correo) {
            $p = Database::una('SELECT nombre, grado, genero, email FROM usuarios WHERE email = ?', [$correo]);
            if (!$p || !str_contains($correo, 'ejemplo')) {
                throw new InvalidArgumentException('Falta la cuenta ficticia ' . $correo);
            }
            $propuesta[] = $p;
        }
        $t = \App\Modules\Titulacion\TitulacionRepository::obtener((int) $t['id']);
        $d = $t['datos'];
        $d['_sinodo_propuesto'] = \App\Modules\Titulacion\Services\AgendaExamen::sinodo($propuesta);
        \App\Modules\Titulacion\TitulacionRepository::guardarDatos((int) $t['id'], $d);
    }
    return avanzarLic((int) $t['id']);
}

/**
 * Fecha libre para el examen (formato que se teclea, ddmmaaaa): el primer día hábil desde la fecha mínima de la agenda
 * (10 días hábiles, sin inhábiles) más $extra días, con horario libre en algún espacio de exámenes.
 */
function licFecha(int $extra): array
{
    $A = \App\Modules\Titulacion\Services\AgendaExamen::class;
    $d = $A::fechaMinima()->modify('+' . max(0, $extra) . ' days');
    for ($i = 0; $i < 60; $i++, $d = $d->modify('+1 day')) {
        $f = $d->format('Y-m-d');
        if ($A::errorFecha($f) === null && array_filter(array_column($A::horarios($f), 'horas'))) {
            return ['fecha_examen' => $d->format('dmY'), 'fecha_iso' => $f, 'fecha_hoy' => date('dmY')];
        }
    }
    throw new RuntimeException('No hay fechas libres en la agenda de exámenes.');
}

/**
 * El Coordinador de Docencia firma, sin cambios, la asignación que el pasante solicitó en «Elegir fecha y hora» y la
 * Subdirección firma los oficios de los sinodales (como preparar.php «personal … oficio_sinodal»).
 */
function licRatificar(int $alumnoId, string $sinodal = ''): array
{
    $t = tramiteLic($alumnoId);
    $a = Database::una("SELECT * FROM tit_asignaciones_jurado WHERE tramite_id = ? AND estado = 'solicitada' ORDER BY id DESC LIMIT 1", [(int) $t['id']]);
    if (!$a) {
        throw new RuntimeException('No hay una solicitud de sínodo por ratificar.');
    }
    $coord = Database::una('SELECT id, nombre, email, grado, genero FROM usuarios WHERE email = ?', [(string) $a['coord_email']]);
    if (!$coord) {
        throw new RuntimeException('Falta la cuenta del Coordinador de Docencia.');
    }
    // Con los documentos de la etapa ya validados, como en la plataforma (el sínodo se propone después de validarlos).
    Database::ejecutar("UPDATE tit_documentos SET estado = 'aprobado' WHERE tramite_id = ? AND etapa = 'revision' AND estado = 'en_revision'", [(int) $t['id']]);
    $J = \App\Modules\Titulacion\Services\Jurado::class;
    $J::firmarAsignacion($a, $coord, $J::propuesta($a));
    // La etapa queda completada con la fecha del examen, como al solicitar el sínodo desde «Elegir fecha y hora».
    $Rep = \App\Modules\Titulacion\TitulacionRepository::class;
    if (!isset($Rep::hitos((int) $t['id'])[$a['etapa']])) {
        $Rep::guardarHito((int) $t['id'], (string) $a['etapa'], ['fecha' => $a['fecha'], 'hora' => $a['hora'], 'lugar' => $a['lugar'], 'sinodo' => $J::propuesta($a)], $alumnoId);
    }
    $sub = (int) (Database::valor("SELECT id FROM usuarios WHERE email = 'prueba.subdirector.academico@uaemex.mx'") ?: personal());
    foreach (Database::todas("SELECT * FROM tit_firmas_subdireccion WHERE tramite_id = ? AND estado = 'pendiente' AND formato = 'oficio_sinodal'", [(int) $t['id']]) as $f) {
        \App\Modules\Titulacion\Services\SubdireccionFirma::firmar((int) $f['id'], 'personal', $sub);
    }
    // Id del oficio del sinodal indicado, para abrir justo su notificación (puede haber otras de pruebas anteriores).
    $sid = $sinodal !== '' ? (int) Database::valor('SELECT id FROM tit_sinodales WHERE asignacion_id = ? AND email = ?', [(int) $a['id'], $sinodal]) : 0;
    return ['tramite' => (int) $t['id'], 'asignacion' => (int) $a['id'], 'sinodal_id' => $sid];
}

// ---------------------------------------------------------------------------------------------- posgrado

function borrarGrado(int $alumnoId): int
{
    $ids = array_map('intval', array_column(Database::todas('SELECT id FROM pos_tramites WHERE alumno_id = ?', [$alumnoId]), 'id'));
    $storage = rtrim((string) App::config('archivos.storage'), '/\\');
    foreach ($ids as $t) {
        foreach (['pos_firmas', 'pos_eventos', 'pos_hitos', 'pos_documentos', 'pos_generados'] as $tabla) {
            Database::ejecutar("DELETE FROM `$tabla` WHERE tramite_id = ?", [$t]);
        }
        // Los avisos de Posgrado no guardan el trámite: se reconocen por su folio (y los de la egresada, por su correo).
        $folio = (string) Database::valor('SELECT folio FROM pos_tramites WHERE id = ?', [$t]);
        Database::ejecutar("DELETE FROM notificaciones WHERE origen LIKE 'posgrado%' AND (tramite_id = ? OR (? <> '' AND (titulo LIKE ? OR cuerpo LIKE ?)))",
            [$t, $folio, '%' . $folio . '%', '%' . $folio . '%']);
        Database::ejecutar('DELETE FROM pos_tramites WHERE id = ?', [$t]);
        $dir = $storage . '/posgrado/' . $t;
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }
            rmdir($dir);
        }
    }
    $correo = (string) Database::valor('SELECT email FROM usuarios WHERE id = ?', [$alumnoId]);
    Database::ejecutar("DELETE FROM notificaciones WHERE origen LIKE 'posgrado%' AND email = ?", [$correo]);
    return count($ids);
}

function tramiteGrado(int $alumnoId): array
{
    $id = (int) Database::valor("SELECT id FROM pos_tramites WHERE alumno_id = ? ORDER BY id DESC LIMIT 1", [$alumnoId]);
    $t = $id ? \App\Modules\Posgrado\PosgradoRepository::obtener($id) : null;
    if (!$t) {
        throw new RuntimeException('La persona no tiene trámite de grado.');
    }
    return $t;
}

/**
 * Ejecuta una acción de la plataforma como lo haría esa persona con su sesión: abre un proceso aparte (los controladores
 * terminan con redirigir()) con la sesión de la cuenta y el POST indicado. Devuelve el mensaje flash que dejó.
 */
function llamar(string $correo, string $controlador, string $metodo, array $args = [], array $post = []): array
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' grado__llamar ' . escapeshellarg($correo) . ' ' . escapeshellarg($controlador)
        . ' ' . escapeshellarg($metodo) . ' ' . base64_encode(json_encode($args)) . ' ' . base64_encode(json_encode($post, JSON_UNESCAPED_UNICODE)) . ' 2>&1';   // base64: en Windows escapeshellarg quita las comillas
    exec($cmd, $salida, $rc);
    $flash = null;
    foreach ($salida as $l) {
        if (str_starts_with($l, 'FLASH:')) {
            $flash = json_decode(substr($l, 6), true);
        }
    }
    if ($flash === null || ($flash['tipo'] ?? '') === 'error') {
        throw new RuntimeException($controlador . '::' . $metodo . ' no se completó: ' . ($flash['mensaje'] ?? implode(' ', array_slice($salida, -5))));
    }
    return $flash;
}

/** Proceso hijo de llamar(): sesión de la cuenta ficticia, POST y el método del controlador de Posgrado. */
function llamarHijo(array $argv): void
{
    [, , $correo, $controlador, $metodo, $args, $post] = $argv;
    $id = (int) AccessControl::internal(fn() => Database::valor('SELECT id FROM usuarios WHERE email = ?', [$correo]));
    $u = AccessControl::internal(fn() => AccessControl::user($id));
    if (!$u) {
        fwrite(STDERR, "Falta la cuenta $correo\n");
        exit(1);
    }
    ob_start();
    session_start();
    $_SESSION['usuario'] = $u;
    $_SESSION['_ultima_actividad'] = $_SESSION['_autenticado_en'] = time();
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_POST = (array) json_decode((string) base64_decode($post), true);
    register_shutdown_function(static function (): void {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        echo PHP_EOL, 'FLASH:', json_encode($_SESSION['_flash'] ?? null, JSON_UNESCAPED_UNICODE), PHP_EOL;
    });
    $clase = 'App\\Modules\\Posgrado\\' . $controlador . 'Controller';
    $c = new $clase('Posgrado');
    $c->$metodo(...(array) json_decode((string) base64_decode($args), true));
}

function personaPorCorreo(string $correo): array
{
    $u = Database::una('SELECT id, nombre, grado, email FROM usuarios WHERE email = ?', [$correo]);
    if (!$u || !str_contains($correo, 'ejemplo')) {
        throw new RuntimeException('Falta la cuenta ficticia ' . $correo);
    }
    return $u + ['completo' => trim($u['grado'] . ' ' . $u['nombre'])];
}

/** Recalcula momento y estado del trámite de grado (como PosgradoBase::sincronizar). */
function evaluarGrado(int $id): array
{
    $R = \App\Modules\Posgrado\PosgradoRepository::class;
    $t = $R::obtener($id);
    $ev = \App\Modules\Posgrado\Flujo::evaluar($t, $R::documentosVigentes($id), $R::hitos($id), $R::generadosVigentes($id), \App\Modules\Posgrado\Services\Firmas::estado($id));
    $resultado = $ev['hitos']['resultado']['datos']['resultado'] ?? (!empty($t['datos']['aplazamientos']) ? 'aplazado' : null);
    $R::actualizarAvance($id, \App\Modules\Posgrado\Flujo::momentoGuardado($ev), $ev['completo'] ? 'concluido' : 'abierto', $resultado);
    return [$R::obtener($id), $ev];
}

/** El PDF «subido» por la persona, aún por enviar (como al pulsar «Subir PDF»). */
function subirGrado(array $t, string $clave): void
{
    $req = \App\Modules\Posgrado\Catalogo::requisitos()[$clave];
    $persona = (string) ($t['datos']['interesado']['nombre'] ?? '');
    $rel = pdfEjemplo('posgrado/' . (int) $t['id'] . '/' . $clave . '_' . bin2hex(random_bytes(4)) . '.pdf', $req['nombre'], $persona);
    $abs = rtrim((string) App::config('archivos.storage'), '/\\') . '/' . $rel;
    \App\Modules\Posgrado\PosgradoRepository::registrarDocumento((int) $t['id'], $clave, 'pdf', 'borrador', $rel, nombreArchivo($req['nombre']), (string) hash_file('sha256', $abs), (int) $t['alumno_id']);
}

/** Garabato de ejemplo (PNG) para las firmas autógrafas que se hacen fuera de cámara. */
function garabato(): string
{
    $im = imagecreatetruecolor(360, 120);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
    $tinta = imagecolorallocate($im, 20, 40, 110);
    imagesetthickness($im, 4);
    $px = 20;
    $py = 70;
    for ($x = 20; $x <= 340; $x += 6) {
        $y = (int) (70 + 32 * sin($x / 17) * cos($x / 53));
        imageline($im, $px, $py, $x, $y, $tinta);
        [$px, $py] = [$x, $y];
    }
    ob_start();
    imagepng($im);
    imagedestroy($im);
    return (string) ob_get_clean();
}

/**
 * Firma, como lo haría cada quien (sesión o enlace), lo pendiente de un documento: Coordinación con la cuenta configurada,
 * el egresado con la suya y director y sínodo desde su enlace. En el visto bueno contestan «Sí» a todo.
 */
function firmarPendientes(array $t, string $doc, ?string $rol, string $excepto = ''): int
{
    $F = \App\Modules\Posgrado\Services\Firmas::class;
    $coord = (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [(string) \ajuste('posgrado_coordinador_correo', '')]);
    $png = garabato();
    $hechas = 0;
    for ($vuelta = 0; $vuelta < 20; $vuelta++) {
        $pend = Database::todas("SELECT f.* FROM pos_firmas f JOIN pos_generados g ON g.id = f.generado_id AND g.vigente = 1
            WHERE f.tramite_id = ? AND f.documento = ? AND f.estado = 'pendiente'" . ($rol ? ' AND f.rol = ?' : '') . ' ORDER BY f.id',
            array_merge([(int) $t['id'], $doc], $rol ? [$rol] : []));
        if (!$pend) {
            break;
        }
        $avance = 0;
        foreach ($pend as $f) {
            if ($excepto !== '' && strtolower((string) $f['email']) === $excepto) {
                continue;
            }
            if (in_array($f['rol'], $F::POR_ENLACE, true) && $f['enviada_en'] === null) {
                Database::ejecutar('UPDATE pos_firmas SET enviada_en = NOW(), vence = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id = ?', [(int) $f['id']]);
            }
            $usuario = match ($f['rol']) {
                'coordinacion' => $coord ?: null,
                'egresado' => (int) $t['alumno_id'],
                default => (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [(string) $f['email']]) ?: null,
            };
            $respuestas = ['concluida' => 'si', 'entregada' => 'si', 'periodo' => 'si', 'vigencia' => date('Y-m-d', strtotime('+1 year')), 'ingreso' => '2008-08-18'];
            try {
                $F::firmar($f, ['usuario_id' => $usuario, 'area' => $F::areaSugerida($f), 'png' => $png, 'metodo' => 'autografa', 'respuestas' => $respuestas]);
                $hechas++;
                $avance++;
            } catch (RuntimeException $e) {
                if (str_contains($e->getMessage(), 'vigente') || str_contains($e->getMessage(), 'ya tiene')) {
                    continue;
                }
                throw $e;
            }
        }
        if ($avance === 0) {
            break;
        }
    }
    evaluarGrado((int) $t['id']);
    return $hechas;
}

/** Siete renglones del sínodo: el director con ese tipo; los del NAB del programa como «nab»; el resto, profesores de la UAEMéx. */
function miembrosGrado(array $t, string $director, array $sinodales): array
{
    $nab = array_column(\App\Modules\Posgrado\Services\Comites::nab((int) ($t['datos']['interesado']['programa_id'] ?? 0)), 'email');
    $m = [];
    foreach (array_slice($sinodales, 0, 7) as $n => $c) {
        $p = personaPorCorreo($c);
        $m[$n] = ['tipo' => $c === $director ? 'director' : (in_array($c, $nab, true) ? 'nab' : 'profesor'), 'nombre' => $p['completo'], 'correo' => $c];
    }
    return $m;
}

function diaHabil(int $dias): string
{
    return \App\Modules\Titulacion\Services\Calendario::agregarHabiles(new DateTimeImmutable('today'), $dias)->format('Y-m-d');
}

/**
 * Deja el trámite de grado de la persona en el punto pedido, recorriendo el flujo desde cero con las mismas acciones de la
 * plataforma (egresada, Auxiliar de Estudios Avanzados con concesión posgrado.personal, Coordinación configurada).
 */
function gradoTramite(int $alumnoId, string $hasta, string $director, array $sinodales): array
{
    $fin = array_search($hasta, GRADO_ETAPAS, true);
    if ($fin === false) {
        throw new InvalidArgumentException('Etapa desconocida: ' . $hasta . ' (usa ' . implode(', ', GRADO_ETAPAS) . ').');
    }
    $alumno = (string) Database::valor('SELECT email FROM usuarios WHERE id = ?', [$alumnoId]);
    $u = personaPorCorreo($alumno);
    $aux = auxiliarGrado();
    $dir = personaPorCorreo($director);
    [$dGrado, $dNombre] = [$dir['grado'], $dir['nombre']];
    $c = ['nombre' => $u['nombre'], 'acentos' => 'si', 'cuenta' => '1912345', 'programa_id' => (string) Database::valor('SELECT programa_id FROM usuarios WHERE id = ?', [$alumnoId]),
        'plan' => 'Plan de estudios 2019', 'periodo_inicio' => '2024B', 'telefono' => '7221234567', 'correo' => $alumno, 'ocupacion' => 'Ingeniera de tránsito',
        'titulo' => 'Modelo de demanda de transporte público para la zona metropolitana de Toluca', 'modalidad' => 'tesis',
        'director_grado' => $dGrado, 'director_nombre' => $dNombre, 'director_correo' => $director, 'ultima_calificacion' => ''];
    $t = null;
    $id = 0;
    $previo = ['fecha' => diaHabil(\App\Modules\Posgrado\Catalogo::PREVIO_DIAS_MINIMOS + 1), 'hora' => '10:00'];
    $examen = ['fecha' => diaHabil(\App\Modules\Posgrado\Catalogo::DIAS_MINIMOS + 2), 'hora' => '11:00'];
    $paso = static function (string $etapa) use (&$t, &$id, $alumno, $alumnoId, $aux, $c, $director, $sinodales, $previo, $examen): void {
        $R = \App\Modules\Posgrado\PosgradoRepository::class;
        $docsPor = static fn(string $estado): array => array_filter($R::documentosVigentes($id), static fn(array $d): bool => $d['estado'] === $estado);
        switch ($etapa) {
            case 'inicio':
                borrarGrado($alumnoId);
                llamar($alumno, 'Tramite', 'iniciar', [], ['acepto' => '1']);
                $id = (int) Database::valor('SELECT id FROM pos_tramites WHERE alumno_id = ? ORDER BY id DESC LIMIT 1', [$alumnoId]);
                break;
            case 'datos':
                llamar($alumno, 'Tramite', 'datos', [(string) $id], ['c' => $c]);
                break;
            case 'previo_requisitos':
                foreach (['registro_protocolo', 'certificado_autenticidad', 'folio_egresados'] as $k) {
                    subirGrado($t, $k);
                }
                llamar($alumno, 'Tramite', 'enviar', [(string) $id]);
                break;
            case 'previo_validado':
            case 'requisitos_validados':
                foreach ($docsPor('subido') as $d) {
                    llamar($aux, 'Gestion', 'revisar', [(string) $id, (string) $d['id']], ['decision' => 'validado', 'qr' => '1']);
                }
                if ($etapa === 'requisitos_validados') {
                    foreach ($R::documentosVigentes($id) as $d) {
                        if (!empty(\App\Modules\Posgrado\Catalogo::requisitos()[$d['clave']]['cotejo']) && empty($d['cotejado_en'])) {
                            llamar($aux, 'Gestion', 'revisar', [(string) $id, (string) $d['id']], ['decision' => 'cotejado']);
                        }
                    }
                    foreach (['fotos_ovalo', 'fotos_semititulo'] as $k) {
                        llamar($aux, 'Gestion', 'fisico', [(string) $id, $k], ['accion' => 'marcar']);
                    }
                    llamar($aux, 'Gestion', 'emitir', [(string) $id, 'no_adeudo']);
                    firmarPendientes($t, 'no_adeudo', null);
                }
                break;
            case 'previo_propuesta':
                llamar($alumno, 'Tramite', 'previo', [(string) $id], ['m' => miembrosGrado($t, $director, $sinodales), 'fecha' => $previo['fecha'], 'hora' => $previo['hora'],
                    'modelo' => 'tradicional', 'modalidad' => 'presencial', 'enviar' => '1']);
                break;
            case 'previo_firmado':
                firmarPendientes($t, 'solicitud_previo', null);
                firmarPendientes($t, 'vb_previo', null);
                break;
            case 'previo_programado':
                llamar($aux, 'Gestion', 'previoProgramar', [(string) $id], ['fecha' => $previo['fecha'], 'hora' => $previo['hora'], 'modalidad' => 'presencial',
                    'lugar' => 'la Sala de Usos Múltiples de la Coordinación de Estudios Avanzados']);
                break;
            case 'previo_acusado':
                firmarPendientes($t, 'invitaciones_previo', null);
                firmarPendientes($t, 'acuse_previo', null);
                break;
            case 'previo_hecho':
                llamar($aux, 'Gestion', 'previoResultado', [(string) $id], ['fecha' => date('Y-m-d'), 'libro' => '1']);
                break;
            case 'requisitos':
                llamar($alumno, 'Tramite', 'datos', [(string) $id], ['c' => ['ultima_calificacion' => date('Y-m-d', strtotime('-2 months'))] + $c]);
                llamar($alumno, 'Tramite', 'pedirVoto', [(string) $id]);
                firmarPendientes($t, 'voto', null);
                \App\Modules\Posgrado\Services\Firmas::emitir($R::obtener($id), 'datos_interesado', $alumnoId);
                firmarPendientes($t, 'datos_interesado', null);
                [, $ev] = evaluarGrado($id);
                foreach ($ev['porSubir'] as $k) {
                    subirGrado($t, $k);
                }
                llamar($alumno, 'Tramite', 'enviar', [(string) $id]);
                break;
            case 'cotejo':
                llamar($aux, 'Gestion', 'cotejo', [(string) $id], ['ultima_calificacion' => date('Y-m-d', strtotime('-2 months')), 'fecha' => date('Y-m-d'), 'hora' => '10:00']);
                break;
            case 'cotejo_firmado':
                firmarPendientes($t, 'cotejo', null);
                break;
            case 'sinodo':
                llamar($alumno, 'Tramite', 'sinodo', [(string) $id], ['m' => miembrosGrado($t, $director, $sinodales), 'fecha' => $examen['fecha'], 'hora' => $examen['hora'],
                    'modalidad' => 'presencial', 'modelo' => 'tradicional', 'enviar' => '1']);
                break;
            case 'sinodo_firmado':
                firmarPendientes($t, 'solicitud', null);
                firmarPendientes($t, 'visto_bueno', null);
                break;
            case 'revision':
                llamar($aux, 'Gestion', 'revision', [(string) $id], ['casilla' => array_fill_keys(\App\Modules\Posgrado\Catalogo::casillasRevision(), '1')]);
                firmarPendientes($t, 'revision', null);
                break;
            case 'programado':
                $ingreso = [];
                foreach (array_keys($t['datos']['sinodo']['miembros'] ?? []) as $n) {
                    $ingreso[$n] = date('Y-m-d', strtotime('2004-08-16 +' . ($n * 400) . ' days'));
                }
                llamar($aux, 'Gestion', 'programacion', [(string) $id], ['fecha' => $examen['fecha'], 'hora' => $examen['hora'], 'lugar' => 'el Auditorio 120 de la Facultad de Ingeniería',
                    'modalidad' => 'presencial', 'ingreso' => $ingreso]);
                break;
            case 'invitaciones':
                foreach (['invitaciones', 'acuse', 'notificacion'] as $k) {
                    llamar($aux, 'Gestion', 'emitir', [(string) $id, $k]);
                }
                foreach (['invitaciones', 'notificacion'] as $k) {
                    firmarPendientes($t, $k, null);
                }
                firmarPendientes($t, 'acuse', 'coordinacion');
                break;
            case 'acuses':
                firmarPendientes($t, 'acuse', null);
                break;
            case 'resultado':
                llamar($aux, 'Gestion', 'resultado', [(string) $id], ['resultado' => 'unanimidad', 'fecha' => date('Y-m-d'), 'definitivo' => ['0', '1', '2', '3', '4']]);
                break;
            case 'folio':
                llamar($alumno, 'Tramite', 'sicde', [(string) $id], ['folio_sicde' => 'SICDE-2026-0412']);
                break;
            case 'concluido':
                foreach (['constancias_revisores', 'constancias_direccion', 'integracion'] as $k) {
                    llamar($aux, 'Gestion', 'emitir', [(string) $id, $k]);
                    firmarPendientes($t, $k, null);
                }
                llamar($aux, 'Gestion', 'expediente', [(string) $id]);
                break;
        }
        [$t] = evaluarGrado($id);
    };
    foreach (array_slice(GRADO_ETAPAS, 0, $fin + 1) as $etapa) {
        $paso($etapa);
    }
    return datosGrado($t);
}

/** Lo que el guion necesita del trámite: id, folio, paso y las fechas (ddmmaaaa, como se teclean en el campo de fecha). */
function datosGrado(array $t): array
{
    [$t, $ev] = evaluarGrado((int) $t['id']);
    $previo = (string) ($t['datos']['previo']['fecha'] ?? '') ?: diaHabil(\App\Modules\Posgrado\Catalogo::PREVIO_DIAS_MINIMOS + 1);
    $examen = (string) ($t['datos']['sinodo']['fecha'] ?? '') ?: diaHabil(\App\Modules\Posgrado\Catalogo::DIAS_MINIMOS + 2);
    return ['tramite' => (int) $t['id'], 'folio' => $t['folio'], 'momento' => (int) $t['momento'], 'estado' => $t['estado'], 'paso' => (string) ($ev['paso']['titulo'] ?? ''),
        'fecha_previo' => $previo, 'fecha_previo_dmy' => date('dmY', strtotime($previo)),
        'fecha_examen' => $examen, 'fecha_examen_dmy' => date('dmY', strtotime($examen)), 'fecha_hoy_dmy' => date('dmY'),
        'fecha_ultima_dmy' => date('dmY', strtotime('-2 months'))];
}

/** Integrantes del NAB del programa de la persona (aditivo; solo cuentas ficticias). */
function gradoNab(int $alumnoId, array $correos): array
{
    $prog = (int) Database::valor('SELECT programa_id FROM usuarios WHERE id = ?', [$alumnoId]);
    $organo = (int) Database::valor("SELECT id FROM programa_organos WHERE programa_id = ? AND tipo = 'NAB' AND activo = 1 ORDER BY id LIMIT 1", [$prog]);
    if (!$organo) {
        throw new RuntimeException('El programa no tiene NAB.');
    }
    $n = 0;
    foreach ($correos as $c) {
        $p = personaPorCorreo($c);
        if (!Database::valor('SELECT id FROM programa_organo_miembros WHERE organo_id = ? AND usuario_id = ? AND activo = 1', [$organo, (int) $p['id']])) {
            Database::ejecutar("INSERT INTO programa_organo_miembros (organo_id, usuario_id, cargo, fecha_inicio, activo, observaciones) VALUES (?, ?, 'miembro', CURDATE(), 1, 'Tutoriales en video (base local)')",
                [$organo, (int) $p['id']]);
            $n++;
        }
    }
    return ['nab' => $organo, 'agregados' => $n];
}

/** Cuenta ficticia con la concesión posgrado.personal (la Auxiliar de Estudios Avanzados del video). */
function auxiliarGrado(): string
{
    $aux = (string) Database::valor("SELECT u.email FROM acceso_concesiones c JOIN usuarios u ON u.id = c.usuario_id WHERE c.funcion = 'posgrado.personal'
        AND c.revocado_en IS NULL AND c.vigente_hasta >= CURDATE() AND u.email LIKE '%ejemplo@uaemex.mx' ORDER BY c.id DESC LIMIT 1");
    if ($aux === '' || (string) \ajuste('posgrado_coordinador_correo', '') === '') {
        throw new RuntimeException('Antes: grado_personal (Auxiliar) y grado_coordinacion (Coordinación).');
    }
    return $aux;
}

/** Enlace personal de firma de esa persona para ese documento (como el del correo, sin enviarlo): ruta y id de la firma. */
function gradoEnlace(array $t, string $doc, string $correo): array
{
    $f = Database::una("SELECT f.* FROM pos_firmas f JOIN pos_generados g ON g.id = f.generado_id AND g.vigente = 1
        WHERE f.tramite_id = ? AND f.documento = ? AND f.email = ? AND f.estado = 'pendiente' ORDER BY f.id DESC LIMIT 1", [(int) $t['id'], $doc, $correo]);
    if (!$f) {
        throw new RuntimeException('No hay firma pendiente de ' . $correo . ' en ' . $doc);
    }
    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    Database::ejecutar('UPDATE pos_firmas SET token_hash = ?, vence = DATE_ADD(NOW(), INTERVAL 30 DAY), enviada_en = COALESCE(enviada_en, NOW()) WHERE id = ?',
        [hash('sha256', $token), (int) $f['id']]);
    return ['tramite' => (int) $t['id'], 'firma_id' => (int) $f['id'], 'enlace' => 'posgrado/firma/t/' . $token];
}

/** Sube, por enviar, los PDF que faltan del examen definitivo, menos los indicados (esos se suben en pantalla). */
function gradoSubir(array $t, array $excepto): int
{
    [, $ev] = evaluarGrado((int) $t['id']);
    $n = 0;
    foreach ($ev['porSubir'] as $k) {
        if (!in_array($k, $excepto, true)) {
            subirGrado($t, $k);
            $n++;
        }
    }
    evaluarGrado((int) $t['id']);
    return $n;
}

/** Lo que haría la Auxiliar en «Validar trámites de grado» con todo lo enviado del examen definitivo, sin abrir procesos. */
function gradoValidar(array $t): array
{
    $R = \App\Modules\Posgrado\PosgradoRepository::class;
    $C = \App\Modules\Posgrado\Catalogo::class;
    $id = (int) $t['id'];
    $aux = (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [auxiliarGrado()]);
    $n = 0;
    foreach ($R::documentosVigentes($id) as $d) {
        $req = $C::requisitos()[$d['clave']] ?? null;
        if ($req === null || $req['tipo'] !== 'pdf') {
            continue;
        }
        if ($d['estado'] === 'subido') {
            $R::revisarDocumento((int) $d['id'], 'validado', null, $aux);
            $R::evento($id, $aux, 'validacion', 'Formato correcto y legible: ' . $req['nombre']);
            $n++;
        }
        if (!empty($req['cotejo']) && empty($d['cotejado_en']) && in_array($d['estado'], ['subido', 'validado'], true)) {
            $R::cotejarDocumento((int) $d['id'], $aux);
            $R::evento($id, $aux, 'cotejo', 'Documento cotejado con su original: ' . $req['nombre']);
        }
    }
    foreach ($C::requisitos() as $k => $req) {
        if ($req['tipo'] === 'fisico') {
            $R::registrarDocumento($id, $k, 'fisico', 'recibido', null, null, null, $aux);
            $R::evento($id, $aux, 'fisico', 'Recibido en físico: ' . $req['nombre']);
        }
    }
    $R::asignarResponsable($id, $aux);
    if (!isset($R::generadosVigentes($id)['no_adeudo'])) {
        \App\Modules\Posgrado\Services\Firmas::emitir($R::obtener($id), 'no_adeudo', $aux);
        firmarPendientes($t, 'no_adeudo', null);
    }
    evaluarGrado($id);
    return ['validados' => $n];
}
