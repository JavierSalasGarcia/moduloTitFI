<?php
/**
 * Preparación de la base LOCAL para los videos de Acuerdos de Evaluación, asistencia y justificantes (docs/TUTORIALES_VIDEO.md).
 * Mismas protecciones que preparar.php: solo línea de comandos, solo bases locales de pruebas y solo cuentas ficticias con
 * «ejemplo» en el correo. motor.py la usa para las acciones `gru_*` de `preparar:`. Imprime un JSON en la última línea.
 * Las cuentas de quien actúa se crean antes con `cuenta` y `profesor`; las de sus compañeros las crea este archivo.
 *
 *   php tools/tutoriales/preparar_grupos.php gru_limpiar <profesor>          borra sus grupos, acuerdos y sesiones de ensayos anteriores
 *   php tools/tutoriales/preparar_grupos.php gru_justificantes <alumno>      borra sus justificantes y los oficios que se armaron
 *   php tools/tutoriales/preparar_grupos.php gru_grupo <profesor> <materia> <grupo> <solicitudes|clases|alumnos> <prefijo> [alumna]
 *        crea el grupo de Ingeniería Mecánica en el semestre vigente. solicitudes: 8 alumnos aceptados, 3 por aceptar y 6 sesiones;
 *        clases: 11 aceptados y 20 sesiones, en las que la alumna faltó a 6 (dos de ellas hace 3 y 2 días); alumnos: 11 aceptados.
 *        Devuelve <prefijo>_id, <prefijo>_codigo, <prefijo>_qr1 a _qr4, inicio_tecla y fin_tecla (hace 3 días y hoy), justo_tecla
 *        (hace 2 días) y teams_csv (reporte de Teams de ayer).
 *   php tools/tutoriales/preparar_grupos.php gru_clases <profesor> <grupo> [etapas] [alumna]   «Mis clases» (etapas: sin_horario, parcial, disponible, calificacion; se unen con +): enlaza la asignatura, quita planeación propia,
 *        exámenes, evidencias y disponibilidad de ensayos, pone horario (lunes y miércoles de 9 a 11) y abre la disponibilidad. Devuelve c_id
 *   php tools/tutoriales/preparar_grupos.php gru_semestre <profesor> <grupo> <alumna>   semestre completo para las capturas del manual; al final, gru_semestre_fin <alumna>
 *   php tools/tutoriales/preparar_grupos.php gru_fechas <alumno>             inicio_tecla, justo_tecla y fin_tecla
 *   php tools/tutoriales/preparar_grupos.php gru_oficio <alumno>             oficio_codigo del último justificante firmado
 *   php tools/tutoriales/preparar_grupos.php gru_firmas <profesor> <grupo> <cuántos> [alumna]   firman los primeros alumnos, menos la alumna
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
putenv('TRAZAFI_MAIL_TOKEN=');
require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\AccessControl;
use App\Core\App;
use App\Core\CalendarioEscolar;
use App\Core\Database;
use App\Modules\Grupos\Services\Asistencias;
use App\Modules\Grupos\Services\Grupos;

App::cargarConfiguracion();
$db = (string) App::config('db.nombre', '');
if (!in_array($db, ['plataforma_fi', 'fi_ux_test_20260909', 'titulacion'], true) || str_starts_with($db, 'u429286701')) {
    fwrite(STDERR, "Base «{$db}» no permitida: solo pruebas locales.\n");
    exit(1);
}
$accion = $argv[1] ?? '';

$r = AccessControl::internal(function () use ($accion, $argv): array {
    Database::ejecutar('DELETE FROM acceso_limites');
    $cuenta = static function (string $c): array {
        $c = strtolower(trim($c));
        if (!str_contains($c, 'ejemplo') || !filter_var($c, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Solo cuentas ficticias con «ejemplo» en el correo.');
        }
        return Database::una('SELECT id, nombre, email FROM usuarios WHERE email = ?', [$c]) ?: throw new RuntimeException('Falta la cuenta ficticia ' . $c);
    };
    $quitarFirma = static function (int $sid): void {
        foreach (['firma_eventos', 'firma_operaciones', 'firma_firmantes', 'firma_documentos'] as $t) {
            Database::ejecutar("DELETE FROM $t WHERE solicitud_id = ?", [$sid]);
        }
        Database::ejecutar('DELETE FROM firma_solicitudes WHERE id = ?', [$sid]);
    };
    $yo = $cuenta((string) ($argv[2] ?? ''));
    $id = (int) $yo['id'];
    switch ($accion) {
        case 'gru_limpiar':
            foreach (array_column(Database::todas('SELECT id FROM gru_grupos WHERE profesor_id = ?', [$id]), 'id') as $g) {
                foreach (Database::todas('SELECT id, solicitud_id FROM gru_acuerdos WHERE grupo_id = ?', [$g]) as $a) {
                    Database::ejecutar('DELETE FROM gru_rubros WHERE acuerdo_id = ?', [$a['id']]);
                    Database::ejecutar('DELETE FROM gru_acuerdos WHERE id = ?', [$a['id']]);
                    if ($a['solicitud_id']) {
                        $quitarFirma((int) $a['solicitud_id']);
                    }
                }
                Database::ejecutar('DELETE a FROM gru_asistencias a JOIN gru_sesiones s ON s.id = a.sesion_id WHERE s.grupo_id = ?', [$g]);
                Database::ejecutar('DELETE FROM gru_sesiones WHERE grupo_id = ?', [$g]);
                Database::ejecutar('DELETE FROM gru_alumnos WHERE grupo_id = ?', [$g]);
                Database::ejecutar('DELETE FROM gru_grupos WHERE id = ?', [$g]);
            }
            Database::ejecutar('DELETE FROM notificaciones WHERE email = ?', [$yo['email']]);
            return ['limpio' => $id];

        case 'gru_justificantes':
            foreach (Database::todas('SELECT id, oficio_id FROM gru_justificantes WHERE alumno_id = ?', [$id]) as $j) {
                Database::ejecutar('DELETE FROM gru_justificante_avisos WHERE justificante_id = ?', [$j['id']]);
                Database::ejecutar('DELETE FROM gru_justificante_archivos WHERE justificante_id = ?', [$j['id']]);
                Database::ejecutar('DELETE FROM gru_justificantes WHERE id = ?', [$j['id']]);
                if ($j['oficio_id']) {
                    Database::ejecutar('DELETE FROM ofs_historial WHERE oficio_id = ?', [$j['oficio_id']]);
                    Database::ejecutar('DELETE FROM ofs_oficio_destinos WHERE oficio_id = ?', [$j['oficio_id']]);
                    Database::ejecutar('DELETE FROM ofs_oficios WHERE id = ?', [$j['oficio_id']]);
                }
            }
            Database::ejecutar('DELETE FROM notificaciones WHERE email = ?', [$yo['email']]);
            return ['alumno' => $id];

        case 'gru_grupo':
            [$materia, $grupo, $etapa, $pre] = array_map('strval', array_slice($argv, 3, 4));
            $alumna = ($argv[7] ?? '') !== '' ? $cuenta((string) $argv[7]) : null;
            $prog = (int) Database::valor("SELECT id FROM programas WHERE siglas = 'IME' AND nivel = 'licenciatura'");
            $periodo = CalendarioEscolar::vigente();
            $gid = Grupos::crear($id, ['periodo' => $periodo, 'programa' => 'IME', 'materia' => $materia, 'grupo' => $grupo]);
            // Compañeros ficticios: sin contraseña conocida, porque nunca entran.
            $al = $alumna ? [$alumna] : [];
            foreach (['Alan Ejemplo Bravo', 'Brenda Ejemplo Cruz', 'Darío Ejemplo Luna', 'Estela Ejemplo Mora', 'Fabián Ejemplo Nava', 'Gloria Ejemplo Ortiz', 'Héctor Ejemplo Peña',
                'Ingrid Ejemplo Ríos', 'Julián Ejemplo Sosa', 'Karina Ejemplo Tapia', 'Leonel Ejemplo Vera'] as $i => $n) {
                $c = sprintf('grupo%02d.ejemplo@uaemex.mx', $i + 1);
                if (!Database::valor('SELECT 1 FROM usuarios WHERE email = ?', [$c])) {
                    Database::ejecutar("INSERT INTO usuarios (nombre, genero, email, password_hash, rol, activo, programa_id) VALUES (?, ?, ?, ?, 'alumno', 1, ?)",
                        [$n, $i % 2 ? 'femenino' : 'masculino', $c, password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT), $prog]);
                }
                $al[] = $cuenta($c);
            }
            $al = array_slice($al, 0, 11);
            foreach ($al as $i => $a) {
                $pend = $etapa === 'solicitudes' && $i >= 8;
                Database::ejecutar('INSERT INTO gru_alumnos (grupo_id, usuario_id, estado, resuelto_en) VALUES (?, ?, ?, ?)', [$gid, $a['id'], $pend ? 'pendiente' : 'aceptado', $pend ? null : date('Y-m-d H:i:s')]);
            }
            $dias = $etapa === 'alumnos' ? [] : ($etapa === 'solicitudes' ? [20, 16, 13, 9, 6, 2] : [2, 3, 6, 7, 9, 10, 13, 14, 16, 17, 20, 21, 23, 24, 27, 28, 30, 31, 34, 35]);
            $faltas = $etapa === 'clases' ? [2, 3, 10, 17, 24, 31] : [];
            foreach ($dias as $k => $d) {
                $s = Database::ejecutar("INSERT INTO gru_sesiones (grupo_id, fecha, hora, tema, creado_por) VALUES (?, ?, '09:00:00', '', ?)", [$gid, date('Y-m-d', strtotime("-$d days")), $id]);
                foreach ($al as $i => $a) {
                    $falta = $alumna && $i === 0 ? in_array($d, $faltas, true) : ($i * 3 + $k) % 11 === 0;
                    if (!$falta && !($etapa === 'solicitudes' && $i >= 8)) {
                        Database::ejecutar("INSERT INTO gru_asistencias (sesion_id, usuario_id, metodo, registrado_por) VALUES (?, ?, 'qr', ?)", [$s, $a['id'], $id]);
                    }
                }
            }
            $ayer = strtotime('-1 day');
            $csv = "1. Summary\nMeeting title,Clase de $materia\nStart time,\"" . date('n/j/y', $ayer) . ", 9:00:12 AM\"\nAverage attendance time,1h 20m\n\n2. Participants\nName,First Join,Last Leave,In-Meeting Duration,Email,Participant ID (UPN),Role\n";
            foreach ($al as $i => $a) {
                if ($i !== 9) {       // una persona no aparece y otra estuvo poco tiempo
                    $csv .= $a['nombre'] . ',"' . date('n/j/y', $ayer) . ', 9:0' . ($i % 10) . ':00 AM","' . date('n/j/y', $ayer) . ', 10:30:00 AM",' . ($i === 6 ? '12m 40s' : '1h 2' . ($i % 10) . 'm') . ',' . $a['email'] . ',' . $a['email'] . ",Attendee\n";
                }
            }
            $g = Grupos::obtener($gid);
            $r = [$pre . '_id' => $gid, $pre . '_codigo' => $g['codigo'], 'inicio_tecla' => date('dmY', strtotime('-3 days')), 'fin_tecla' => date('dmY'), 'justo_tecla' => date('dmY', strtotime('-2 days')), 'teams_csv' => $csv];
            foreach ([1, 2, 3, 4] as $n) {
                $r[$pre . '_qr' . $n] = Asistencias::qr((int) $al[$n - 1]['id'], $periodo);
            }
            return $r;

        case 'gru_clases':
            // «Mis clases»: deja el grupo enlazado con su asignatura, sin planeación propia, exámenes, evidencias ni disponibilidad
            // de ensayos anteriores; con «horario» le pone lunes y miércoles de 9 a 11, y con una alumna, su parcial sin anotar.
            // Abre el registro de disponibilidad del próximo semestre (de hace 5 días a dentro de 20).
            [$grupo, $etapa] = array_map('strval', array_slice($argv, 3, 2) + ['', '']);
            $gid = (int) Database::valor('SELECT id FROM gru_grupos WHERE profesor_id = ? AND grupo = ? ORDER BY id DESC LIMIT 1', [$id, $grupo]) ?: throw new RuntimeException('Falta el grupo ' . $grupo);
            \App\Modules\Grupos\Services\ClasesAdmin::vincularPorNombre($id);
            Database::ejecutar('DELETE FROM cls_planeaciones WHERE profesor_id = ?', [$id]);
            Database::ejecutar('DELETE FROM cls_disponibilidad WHERE profesor_id = ?', [$id]);
            foreach (['cls_horarios', 'cls_examenes', 'cls_evidencias', 'cls_calificaciones'] as $t) {
                Database::ejecutar("DELETE FROM $t WHERE grupo_id = ?", [$gid]);
            }
            $periodo = CalendarioEscolar::vigente();
            Database::ejecutar('DELETE x FROM cls_examenes_asignatura x JOIN gru_grupos g ON g.asignatura_id = x.asignatura_id WHERE g.id = ? AND x.periodo = ?', [$gid, $periodo]);
            if (!str_contains($etapa, 'sin_horario')) {
                foreach ([1, 3] as $dia) {
                    Database::ejecutar("INSERT INTO cls_horarios (grupo_id, dia, inicio, fin, salon) VALUES (?, ?, '09:00:00', '11:00:00', 'A-12')", [$gid, $dia]);
                }
            }
            $prox = \App\Modules\Grupos\Services\Disponibilidad::siguiente($periodo);
            \App\Modules\Grupos\Services\Disponibilidad::fijarVentana($prox, date('Y-m-d', strtotime('-5 days')), date('Y-m-d', strtotime('+20 days')));
            $r = [];
            if (str_contains($etapa, 'parcial')) {         // el primer parcial ya fijado en la primera clase del periodo oficial
                $ops = array_keys(\App\Modules\Grupos\Services\Clases::clasesParaExamen(Grupos::obtener($gid), 'parcial1'));
                if ($ops) {
                    [$f, $h] = explode('|', $ops[0]);
                    Database::ejecutar("INSERT INTO cls_examenes (grupo_id, tipo, fecha, hora, salon, actualizado_por) VALUES (?, 'parcial1', ?, ?, 'A-12', ?)", [$gid, $f, $h, $id]);
                    $r['c_mes'] = substr($f, 0, 7);
                }
            }
            if (str_contains($etapa, 'disponible')) {      // el profesor ya envió su disponibilidad
                \App\Modules\Grupos\Services\Disponibilidad::guardar($id, $prox, ['asignaturas' => [(int) Database::valor('SELECT asignatura_id FROM gru_grupos WHERE id = ?', [$gid])],
                    'definitividad' => [], 'bloques' => ['1-07', '1-09', '3-07', '3-09', '2-17', '4-17']]);
            }
            if (str_contains($etapa, 'calificacion') && ($argv[5] ?? '') !== '') {   // la alumna ya anotó su primer parcial
                \App\Modules\Grupos\Services\Clases::registrarCalificacion($gid, (int) $cuenta((string) $argv[5])['id'], 'parcial1', '5.5');
            }
            return $r + ['c_id' => $gid, 'c_periodo' => $periodo, 'c_proximo' => $prox, 'c_cierre_tecla' => date('dmY', strtotime('+30 days')), 'c_examen_tecla' => date('dmY', strtotime('+40 days'))];

        case 'gru_semestre':
            // Un semestre completo para las capturas del manual (capturas_clases.py): una sesión por cada día de clase del calendario, con
            // su tema confirmado, menos la última; la alumna falta a una de cada cuatro y las fechas de los exámenes finales publicadas.
            [$grupo, $alumna] = [(string) ($argv[3] ?? ''), $cuenta((string) ($argv[4] ?? ''))];
            $gid = (int) Database::valor('SELECT id FROM gru_grupos WHERE profesor_id = ? AND grupo = ? ORDER BY id DESC LIMIT 1', [$id, $grupo]) ?: throw new RuntimeException('Falta el grupo ' . $grupo);
            $g = Grupos::obtener($gid);
            $C = \App\Modules\Grupos\Services\Clases::class;
            Database::ejecutar('DELETE x FROM cls_sesion_temas x JOIN gru_sesiones s ON s.id = x.sesion_id WHERE s.grupo_id = ?', [$gid]);
            Database::ejecutar('DELETE a FROM gru_asistencias a JOIN gru_sesiones s ON s.id = a.sesion_id WHERE s.grupo_id = ?', [$gid]);
            Database::ejecutar('DELETE FROM gru_sesiones WHERE grupo_id = ?', [$gid]);
            $cal = CalendarioEscolar::periodoDeClases((string) $g['periodo']) ?? [];
            foreach (['ordinario' => '09:00', 'extraordinario' => '09:00', 'titulo' => '11:00'] as $tipo => $h) {
                if (!empty($cal[$tipo])) {
                    $C::fijarExamenAsignatura((string) $g['periodo'], (int) $g['asignatura_id'], $tipo, (string) $cal[$tipo][0], $h);
                }
            }
            $parciales = array_filter(array_column($C::mapa($g)['parciales'], 'fecha'));
            $clases = array_filter($C::clasesDelGrupo($g), static fn(string $f): bool => $f <= date('Y-m-d'), ARRAY_FILTER_USE_KEY);
            ksort($clases);
            [$k, $previos, $ultima] = [0, [], array_key_last($clases)];
            foreach ($clases as $f => $h) {
                $s = (int) Database::ejecutar("INSERT INTO gru_sesiones (grupo_id, fecha, hora, tema, creado_por) VALUES (?, ?, ?, '', ?)", [$gid, $f, $h, $id]);
                foreach (Grupos::alumnos($gid) as $i => $a) {
                    if ((int) $a['usuario_id'] === (int) $alumna['id'] ? $k % 4 !== 1 : ($i * 5 + $k) % 13 !== 0) {
                        Database::ejecutar("INSERT INTO gru_asistencias (sesion_id, usuario_id, metodo, registrado_por) VALUES (?, ?, 'qr', ?)", [$s, $a['usuario_id'], $id]);
                    }
                }
                $temas = $C::temasPlaneados($g, $f);
                $usa = $k % 7 === 5 && $previos ? $previos : $temas;      // de vez en cuando se retoma lo de la clase anterior
                if ($f !== $ultima) {
                    $C::confirmarSesion($g, ['id' => $s], in_array($f, $parciales, true) ? 'examen' : ($usa ? 'clase' : 'revision'), $usa, $k === 5 ? 'Faltó tiempo para los ejercicios.' : '');
                }
                [$k, $previos] = [$k + 1, $temas ?: $previos];
            }
            // Un justificante aprobado, con un oficio firmado que ya existe en la base de pruebas.
            $oficio = (int) Database::valor("SELECT id FROM ofs_oficios WHERE estado = 'firmado' AND codigo IS NOT NULL ORDER BY id DESC LIMIT 1");
            Database::ejecutar("DELETE FROM gru_justificantes WHERE alumno_id = ? AND evento = 'Congreso de ejemplo'", [$alumna['id']]);
            $dia = array_keys($clases)[9] ?? $ultima;
            if ($oficio) {
                Database::ejecutar("INSERT INTO gru_justificantes (alumno_id, serie, origen, caso, evento, inicio, fin, estado, resuelto_en, oficio_id, creado_por) VALUES (?, '', 'emitido', 'externo', 'Congreso de ejemplo', ?, ?, 'aprobado', NOW(), ?, ?)", [$alumna['id'], $dia, $dia, $oficio, $id]);
            }
            return ['s_id' => (int) Database::valor('SELECT MAX(id) FROM gru_sesiones WHERE grupo_id = ?', [$gid]), 's_sesiones' => $k];

        case 'gru_semestre_fin':      // quita solo el justificante de ejemplo (gru_justificantes borraría el oficio prestado)
            Database::ejecutar("DELETE FROM gru_justificantes WHERE alumno_id = ? AND evento = 'Congreso de ejemplo'", [$id]);
            return ['alumno' => $id];

        case 'gru_fechas':
            return ['inicio_tecla' => date('dmY', strtotime('-3 days')), 'justo_tecla' => date('dmY', strtotime('-2 days')), 'fin_tecla' => date('dmY')];

        case 'gru_oficio':
            $o = Database::una("SELECT o.codigo FROM gru_justificantes j JOIN ofs_oficios o ON o.id = j.oficio_id WHERE j.alumno_id = ? AND o.estado = 'firmado' ORDER BY j.id DESC LIMIT 1", [$id]);
            return $o ? ['oficio_codigo' => $o['codigo']] : throw new RuntimeException('Aún no hay un oficio firmado.');

        case 'gru_firmas':
            $sid = (int) Database::valor('SELECT a.solicitud_id FROM gru_acuerdos a JOIN gru_grupos g ON g.id = a.grupo_id WHERE g.profesor_id = ? AND g.grupo = ? AND a.vigente = 1', [$id, (string) ($argv[3] ?? '')]);
            $menos = ($argv[5] ?? '') !== '' ? (int) $cuenta((string) $argv[5])['id'] : 0;
            Database::ejecutar("UPDATE firma_firmantes SET estado = 'firmado', respondido_en = NOW() WHERE solicitud_id = ? AND usuario_id NOT IN (?, ?) ORDER BY id LIMIT " . (int) ($argv[4] ?? 0), [$sid, $menos, $id]);
            return ['solicitud' => $sid];
    }
    throw new InvalidArgumentException('Acción desconocida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
