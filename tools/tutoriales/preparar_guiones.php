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
    }
    throw new InvalidArgumentException('Acción desconocida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
