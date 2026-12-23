<?php
/**
 * Preparación de la base LOCAL para los guiones de la segunda tanda (docs/TUTORIALES_VIDEO.md). Mismas protecciones que
 * preparar.php: solo línea de comandos, solo bases locales de pruebas y solo cuentas ficticias con «ejemplo» en el correo.
 * motor.py la usa para las acciones `gui_*` de `preparar:`. Imprime un JSON en la última línea.
 *
 *   php tools/tutoriales/preparar_guiones.php gui_directorio <correo> <nombre> <apellido1> <apellido2> <género> <grado> <plaza>
 *        deja a la persona ficticia en el directorio de profesores con ese correo, enlazada a su cuenta si ya la tiene
 *   php tools/tutoriales/preparar_guiones.php gui_oficio <correo> <número de oficio> <asunto>
 *        un oficio firmado (PDF de ejemplo) dirigido a esa ficha del directorio
 *   php tools/tutoriales/preparar_guiones.php gui_reins_solicitud <correo> <movimientos|baja_temporal> <motivo>
 *        el alumno ficticio (ya preparado con reins_alumno) envía su solicitud de altas y bajas o de baja temporal
 *   php tools/tutoriales/preparar_guiones.php gui_coordina <correo> <siglas>
 *        esa cuenta queda como la única que coordina la licenciatura (programa_responsables)
 *   php tools/tutoriales/preparar_guiones.php gui_asistente <correo> <clave del departamento>
 *        cuenta operativa con puesto de asistente en el departamento: redacta oficios y pide constancias
 *   php tools/tutoriales/preparar_guiones.php gui_comision <Responsable> <meta> <libre|postulados|aprobada> <colaborador,…>
 *        deja la comisión 2027 de esa meta de Ingeniería Civil en la etapa pedida; devuelve codigo_ficha, tarea y entrega
 *   php tools/tutoriales/preparar_guiones.php gui_comision_invitar <correo> <meta> <papel>   la coordinación la invita
 *   php tools/tutoriales/preparar_guiones.php gui_comision_aceptar <correo> <meta>      esa persona acepta su invitación
 *   php tools/tutoriales/preparar_guiones.php gui_comision_regresar <correo> <meta> <observaciones>   regresa la evidencia
 *   php tools/tutoriales/preparar_guiones.php gui_consejo_limpiar <correo>              borra sus solicitudes a los Consejos
 *   php tools/tutoriales/preparar_guiones.php gui_consejo_acuerdo <correo> <texto de la solicitud>
 *        una sesión ya cerrada con un caso avalado que la menciona y su dictamen de ejemplo
 *   php tools/tutoriales/preparar_guiones.php gui_sin <correo> <garabato|plan|constancias|oficios>      quita lo de un ensayo anterior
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
    $ficha = (int) Database::valor('SELECT profesor_id FROM profesor_correos WHERE email = ?', [$correo]);
    $storage = rtrim((string) App::config('archivos')['storage'], '/\\');
    $deCorreo = static function (string $c): int {
        $c = strtolower(trim($c));
        if (!str_contains($c, 'ejemplo')) {
            throw new RuntimeException('Solo cuentas ficticias con «ejemplo» en el correo.');
        }
        return (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [$c]) ?: throw new RuntimeException('Falta la cuenta ficticia ' . $c);
    };
    // Primera entrega de 2027 de esa meta en la Coordinación de Ingeniería Civil.
    $entrega = static function (string $meta): array {
        foreach (\App\Modules\Metas\Services\Fichas::catalogo('ICI') as $e) {
            if ($e['meta_id'] === $meta && $e['puesto'] === 'ICI') {
                return \App\Modules\Metas\Services\Metas::entrega((int) $e['id']);
            }
        }
        throw new RuntimeException('No hay ficha de la meta ' . $meta . ' (carga antes tools/cargar_metas_plan.php en la base local).');
    };
    switch ($accion) {
        case 'gui_directorio':
            [$nombre, $ap1, $ap2, $genero, $grado, $plaza] = array_map('strval', array_slice($argv, 3, 6));
            if (!str_contains($nombre . ' ' . $ap1 . ' ' . $ap2, 'Ejemplo')) {
                throw new RuntimeException('Solo personas ficticias con «Ejemplo» en el nombre.');
            }
            if (!$ficha) {
                $rfc = 'EJ' . strtoupper(substr(md5($correo), 0, 8));
                $ficha = Database::ejecutar('INSERT INTO profesores (rfc10, rfc, nombre, apellido1) VALUES (?, ?, ?, ?)', [$rfc, $rfc, $nombre, $ap1]);
                Database::ejecutar('INSERT INTO profesor_correos (profesor_id, email, principal) VALUES (?, ?, 1)', [$ficha, $correo]);
            }
            Database::ejecutar('UPDATE profesores SET usuario_id = NULL WHERE usuario_id = ? AND id <> ?', [$id ?: 0, $ficha]);
            Database::ejecutar('UPDATE profesores SET nombre = ?, apellido1 = ?, apellido2 = ?, genero = ?, grado = ?, categoria = ?, usuario_id = ? WHERE id = ?',
                [$nombre, $ap1, $ap2, $genero, $grado, $plaza !== '' ? $plaza : null, $id ?: null, $ficha]);
            if ($id) {   // sin número de empleado el sitio lo manda primero a «Completa tu perfil»
                Database::ejecutar("UPDATE profesores SET num_empleado = COALESCE(NULLIF(num_empleado, ''), ?) WHERE id = ?", ['99' . $ficha, $ficha]);
            }
            return ['ficha' => $ficha];

        case 'gui_oficio':
            if (!$ficha) {
                throw new RuntimeException('Primero crea la ficha con gui_directorio.');
            }
            $numero = (string) ($argv[3] ?? '');
            $asunto = (string) ($argv[4] ?? 'Oficio de ejemplo');
            $archivo = 'tutorial_' . substr(sha1($correo . $numero), 0, 12) . '.pdf';
            if (!is_dir($storage . '/oficios_sub')) {
                mkdir($storage . '/oficios_sub', 0777, true);
            }
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/archivo_ejemplo.php') . ' ' . escapeshellarg($storage . '/oficios_sub/' . $archivo)
                . ' ' . escapeshellarg('Oficio ' . $numero . '. ' . $asunto) . ' ' . escapeshellarg((string) Database::valor("SELECT CONCAT_WS(' ', nombre, apellido1, apellido2) FROM profesores WHERE id = ?", [$ficha])), $sal, $codigo);
            if ($codigo !== 0) {
                throw new RuntimeException('No se pudo generar el PDF de ejemplo.');
            }
            $of = (int) Database::valor('SELECT id FROM ofs_oficios WHERE pdf_firmado = ?', [$archivo]);
            if (!$of) {
                $creador = (int) Database::valor("SELECT id FROM usuarios WHERE email = 'prueba.subdirector.academico@uaemex.mx'") ?: 1;
                $of = Database::ejecutar("INSERT INTO ofs_oficios (estado, numero_texto, asunto, destinatarios, cuerpo_html, creado_por, pdf_firmado, tipo_firma) VALUES ('firmado', ?, ?, '', '', ?, ?, 'autografa')",
                    [$numero, $asunto, $creador, $archivo]);
            }
            Database::ejecutar('UPDATE ofs_oficios SET asunto = ?, fecha = CURDATE(), firmado_en = NOW() WHERE id = ?', [$asunto, $of]);
            Database::ejecutar("INSERT IGNORE INTO ofs_oficio_destinos (oficio_id, tipo, ref) VALUES (?, 'profesor', ?)", [$of, (string) $ficha]);
            return ['oficio' => $of];

        case 'gui_reins_solicitud':
            $R = \App\Modules\Reinscripciones\Services\Reinscripciones::class;
            $alumno = $R::alumno($id);
            if (!$alumno['ok']) {
                throw new RuntimeException('El alumno no tiene su número de cuenta validado: usa antes reins_alumno (' . $alumno['motivo'] . ').');
            }
            $tipo = (string) ($argv[3] ?? 'movimientos');
            $claves = array_keys($R::catalogo($alumno['plan_version']));
            $fila = static fn(int $i, string $g): array => ['clave' => (string) $claves[$i], 'grupo' => $g];
            $sid = $R::guardar($id, $alumno, $R::periodo(), $alumno['siglas'], $tipo, (string) ($argv[4] ?? ''),
                $tipo === 'baja_temporal' ? [] : [$fila(20, 'C1'), $fila(21, 'C2')], [$fila(24, 'C1')], true);
            return ['solicitud' => $sid];
        case 'gui_coordina':
            $prog = (int) Database::valor("SELECT id FROM programas WHERE siglas = ? AND nivel = 'licenciatura'", [(string) ($argv[3] ?? '')]);
            if (!$id || !$prog) {
                throw new RuntimeException('Falta la cuenta o el programa.');
            }
            Database::ejecutar("UPDATE programa_responsables SET activo = 0 WHERE programa_id = ? AND cargo = 'coordinador' AND usuario_id <> ?", [$prog, $id]);
            if (!Database::valor("SELECT 1 FROM programa_responsables WHERE programa_id = ? AND usuario_id = ? AND cargo = 'coordinador' AND activo = 1", [$prog, $id])) {
                Database::ejecutar("INSERT INTO programa_responsables (programa_id, usuario_id, cargo, fecha_inicio, activo, observaciones) VALUES (?, ?, 'coordinador', '2026-01-01', 1, 'Tutoriales en video') ON DUPLICATE KEY UPDATE activo = 1", [$prog, $id]);
            }
            return ['programa' => $prog];

        case 'gui_asistente':
            $dep = (int) Database::valor('SELECT id FROM departamentos WHERE clave = ?', [(string) ($argv[3] ?? '')]);
            if (!$id || !$dep) {
                throw new RuntimeException('Falta la cuenta o el departamento.');
            }
            Database::ejecutar("UPDATE usuarios SET rol = 'operativo', departamento_id = ? WHERE id = ?", [$dep, $id]);
            if (!Database::valor("SELECT 1 FROM departamento_responsables WHERE departamento_id = ? AND usuario_id = ? AND activo = 1", [$dep, $id])) {
                Database::ejecutar("INSERT INTO departamento_responsables (departamento_id, usuario_id, cargo, fecha_inicio, activo, observaciones) VALUES (?, ?, 'asistente', '2026-01-01', 1, 'Tutoriales en video')", [$dep, $id]);
            }
            return ['departamento' => $dep];

        case 'gui_comision':
            $C = \App\Modules\Metas\Services\Comisiones::class;
            $e = $entrega((string) ($argv[3] ?? ''));
            $etapa = (string) ($argv[4] ?? 'libre');
            $clave = $C::clave($e);
            $cid = (int) Database::valor('SELECT id FROM pdm_comisiones WHERE tarea = ?', [$clave]);
            if ($cid) {
                Database::ejecutar('DELETE FROM pdm_comision_miembros WHERE comision_id = ?', [$cid]);
                Database::ejecutar('DELETE FROM pdm_comisiones WHERE id = ?', [$cid]);
            }
            Database::ejecutar('DELETE FROM pdm_propuestas WHERE tarea = ?', [$clave]);
            foreach (\App\Modules\Metas\Services\Metas::delAnio($e) as $p) {
                Database::ejecutar("UPDATE pdm_programacion SET estado = 'pendiente', logrado = NULL, nota_envio = '', evidencia_archivo = NULL, evidencia_nombre = NULL,
                    evidencia_tamano = NULL, enviada_por = NULL, enviada_en = NULL, revisada_por = NULL, revisada_en = NULL, observaciones = '' WHERE id = ?", [(int) $p['id']]);
                Database::ejecutar('DELETE FROM pdm_bitacora WHERE programacion_id = ?', [(int) $p['id']]);
            }
            if ($etapa !== 'libre') {
                $gente = [$id => 'responsable'];
                foreach (array_filter(explode(',', (string) ($argv[5] ?? ''))) as $c) {
                    $gente[$deCorreo($c)] = 'colaborador';
                }
                foreach ($gente as $u => $papel) {
                    $C::proponer($e, $u, false, $papel);
                    if ($etapa === 'aprobada') {
                        $C::invitar($e, [$u], $papel);
                        $C::responder($e, $u, true);
                    }
                }
                if ($etapa === 'aprobada') {
                    $C::cerrar($e);
                    Database::ejecutar("UPDATE pdm_comisiones SET estado = 'aprobada', enviada_en = NOW(), aprobada_en = NOW() WHERE tarea = ?", [$clave]);
                }
            }
            return ['codigo_ficha' => \App\Modules\Metas\Services\Fichas::codigo($e), 'tarea' => (int) $e['id'], 'entrega' => (int) $e['id']];

        case 'gui_comision_invitar':
            \App\Modules\Metas\Services\Comisiones::invitar($entrega((string) ($argv[3] ?? '')), [$id], (string) ($argv[4] ?? 'colaborador'));
            return ['invita' => $id];

        case 'gui_comision_aceptar':
            \App\Modules\Metas\Services\Comisiones::responder($entrega((string) ($argv[3] ?? '')), $id, true);
            return ['acepta' => $id];

        case 'gui_comision_regresar':
            $e = $entrega((string) ($argv[3] ?? ''));
            Database::ejecutar("UPDATE pdm_programacion SET estado = 'observaciones', observaciones = ?, revisada_en = NOW() WHERE id = ?", [(string) ($argv[4] ?? ''), (int) $e['id']]);
            return ['regresada' => (int) $e['id']];

        case 'gui_consejo_limpiar':
            foreach (array_column(Database::todas('SELECT id FROM consejos_solicitudes WHERE solicitante_id = ?', [$id ?: 0]), 'id') as $sid) {
                Database::ejecutar('DELETE FROM consejos_solicitud_obs WHERE solicitud_id = ?', [(int) $sid]);
                Database::ejecutar('DELETE FROM consejos_solicitudes WHERE id = ?', [(int) $sid]);
            }
            return ['limpio' => true];

        case 'gui_consejo_acuerdo':
            $etiqueta = 'Tutorial (ejemplo) enero 2027';
            foreach (array_column(Database::todas('SELECT id FROM consejos_reuniones WHERE etiqueta = ?', [$etiqueta]), 'id') as $rid) {
                Database::ejecutar('DELETE p FROM consejos_asunto_profesores p JOIN consejos_asuntos a ON a.id = p.asunto_id WHERE a.reunion_id = ?', [(int) $rid]);
                Database::ejecutar('DELETE FROM consejos_archivos WHERE reunion_id = ?', [(int) $rid]);
                Database::ejecutar('DELETE FROM consejos_asuntos WHERE reunion_id = ?', [(int) $rid]);
                Database::ejecutar('DELETE FROM consejos_reuniones WHERE id = ?', [(int) $rid]);
            }
            $rid = (int) Database::ejecutar("INSERT INTO consejos_reuniones (etiqueta, academico_fecha, gobierno_fecha, academico_fin, gobierno_fin, estado) VALUES (?, '2027-01-28', '2027-01-29', NOW(), NOW(), 'cerrada')", [$etiqueta]);
            $aid = (int) Database::ejecutar("INSERT INTO consejos_asuntos (reunion_id, grupo, numero, solicitud_html, aval_academico, acuerdo_academico, aprob_gobierno, acuerdo_gobierno)
                VALUES (?, 'general', 1, ?, 'avala', 'Se avala la solicitud.', 'aprueba', 'Se aprueba la solicitud.')", [$rid, '<p>' . htmlspecialchars((string) ($argv[3] ?? ''), ENT_QUOTES, 'UTF-8') . '</p>']);
            Database::ejecutar('INSERT INTO consejos_asunto_profesores (asunto_id, usuario_id) VALUES (?, ?)', [$aid, $id]);
            Database::ejecutar("INSERT INTO consejos_archivos (reunion_id, asunto_id, tipo, nombre, ruta) VALUES (?, ?, 'dictamen', 'Dictamen_ejemplo.pdf', 'consejos/tutorial_ejemplo.pdf')", [$rid, $aid]);
            return ['reunion_consejo' => $rid];

        case 'gui_sin':
            $que = (string) ($argv[3] ?? '');
            if ($que === 'garabato') {
                Database::ejecutar('DELETE FROM usuario_garabatos WHERE usuario_id = ?', [$id]);
            } elseif ($que === 'plan') {
                Database::ejecutar('DELETE FROM plan_horario WHERE usuario_id = ?', [$id]);
            } elseif ($que === 'constancias') {
                foreach (array_column(Database::todas('SELECT id FROM cst_solicitudes WHERE solicitante_id = ?', [$id ?: 0]), 'id') as $sid) {
                    Database::ejecutar('DELETE FROM cst_historial WHERE solicitud_id = ?', [(int) $sid]);
                    Database::ejecutar('DELETE FROM cst_solicitudes WHERE id = ?', [(int) $sid]);
                }
            } elseif ($que === 'oficios') {
                foreach (array_column(Database::todas('SELECT id FROM ofs_oficios WHERE creado_por = ?', [$id ?: 0]), 'id') as $oid) {
                    Database::ejecutar('DELETE FROM ofs_historial WHERE oficio_id = ?', [(int) $oid]);
                    Database::ejecutar('DELETE FROM ofs_oficio_destinos WHERE oficio_id = ?', [(int) $oid]);
                    Database::ejecutar('DELETE FROM ofs_oficios WHERE id = ?', [(int) $oid]);
                }
            }
            return ['sin' => $que];
    }
    throw new InvalidArgumentException('Acción desconocida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
