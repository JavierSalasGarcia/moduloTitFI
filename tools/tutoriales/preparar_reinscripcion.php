<?php
/**
 * Preparación de la base LOCAL para los tutoriales de reinscripción (docs/TUTORIALES_VIDEO.md). Mismas protecciones que
 * preparar.php: solo línea de comandos, solo bases locales de pruebas, solo cuentas ficticias con «ejemplo» en el correo y
 * solo alumnos ficticios con «Ejemplo» en el nombre. motor.py la usa para las acciones `reins_*` de `preparar:`.
 * Imprime un JSON en la última línea.
 *
 *   php tools/tutoriales/preparar_reinscripcion.php reins_alumno <correo> <cuenta> <nombre> <ap_paterno> <ap_materno> <plan_version>
 *        deja al alumno ficticio en el padrón de Servicios Escolares y borra lo que tenga de reinscripción (número de cuenta
 *        declarado, fecha y hora, solicitudes de datos y de movimientos), para empezar el video desde cero; si la cuenta
 *        ficticia ya existe, le vuelve a declarar el número de cuenta (validado contra el padrón)
 *   php tools/tutoriales/preparar_reinscripcion.php reins_cita <correo> <cuenta> <+días> <hora>
 *        publica su fecha y hora de reinscripción (días contados desde hoy), como lo haría el archivo de la Subdirección
 *   php tools/tutoriales/preparar_reinscripcion.php reins_periodo <correo>
 *        abre la captura de movimientos del periodo activo desde ayer y por 30 días (solo en la base local)
 *   php tools/tutoriales/preparar_reinscripcion.php reins_revisor <correo> <ámbito>
 *   php tools/tutoriales/preparar_reinscripcion.php reins_autoriza <correo del alumno> <correo de quien revisa>
 *        la solicitud enviada queda autorizada, con todos sus movimientos procedentes y su formato firmado
 *        designa a la cuenta ficticia como revisora del ámbito (siglas de la licenciatura, INGLES o PROPE)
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
use App\Core\PadronAlumnos;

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
    $periodo = Database::una('SELECT * FROM reins_periodos WHERE activo = 1 ORDER BY id DESC LIMIT 1');
    switch ($accion) {
        case 'reins_alumno':
            [$cuenta, $nombre, $paterno, $materno, $plan] = array_map('strval', array_slice($argv, 3, 5));
            if (!str_contains($nombre . ' ' . $paterno . ' ' . $materno, 'Ejemplo')) {
                throw new RuntimeException('Solo alumnos ficticios con «Ejemplo» en el nombre.');
            }
            $indice = PadronAlumnos::indice($cuenta);
            Database::ejecutar('DELETE FROM reins_citas WHERE cuenta_indice = ?', [$indice]);
            Database::ejecutar('DELETE FROM alumno_cuentas WHERE cuenta_indice = ?' . ($id ? ' OR usuario_id = ' . $id : ''), [$indice]);
            if ($id) {
                Database::ejecutar('DELETE m FROM reins_movimientos m JOIN reins_solicitudes s ON s.id = m.solicitud_id WHERE s.usuario_id = ?', [$id]);
                Database::ejecutar('DELETE FROM reins_solicitudes WHERE usuario_id = ?', [$id]);
                Database::ejecutar('DELETE FROM reins_revisiones WHERE usuario_id = ?', [$id]);
            }
            $csv = "cuenta,apellido_paterno,apellido_materno,nombre,plan_version,periodo_inicio,periodo_termino,periodo_baja,fecha_baja\n"
                . implode(',', [$cuenta, $paterno, $materno, $nombre, $plan, '2024B', '', '', '']) . "\n";
            PadronAlumnos::cargarCsv($csv, null);
            // Su correo queda en la relación de correos: al verificarlo, el número de cuenta se registra solo.
            PadronAlumnos::cargarCorreos([[(string) ($argv[2] ?? ''), $cuenta, $nombre . ' ' . $paterno . ' ' . $materno]]);
            // Si la cuenta ficticia ya existe, queda con su número de cuenta declarado y validado contra el padrón.
            $estado = $id ? (PadronAlumnos::deUsuario($id)['estado'] ?? null) ?? PadronAlumnos::declarar($id, $cuenta, (string) Database::valor('SELECT nombre FROM usuarios WHERE id = ?', [$id])) : '';
            return ['cuenta' => $cuenta, 'plan' => $plan, 'estado' => $estado];

        case 'reins_cita':
            $cuenta = (string) ($argv[3] ?? '');
            $dias = (int) ltrim((string) ($argv[4] ?? '+7'), '+');
            $hora = (string) ($argv[5] ?? '10:00');
            $fecha = date('Y-m-d', strtotime('+' . $dias . ' days'));
            Database::ejecutar(
                'INSERT INTO reins_citas (periodo_id, cuenta_indice, fecha_hora) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE fecha_hora = VALUES(fecha_hora)',
                [(int) $periodo['id'], PadronAlumnos::indice($cuenta), $fecha . ' ' . $hora . ':00']
            );
            return ['cita' => $fecha . ' ' . $hora];

        case 'reins_periodo':
            Database::ejecutar(
                'UPDATE reins_periodos SET inicio = DATE_SUB(CURDATE(), INTERVAL 1 DAY), fin = DATE_ADD(CURDATE(), INTERVAL 30 DAY) WHERE id = ?',
                [(int) $periodo['id']]
            );
            return ['periodo' => $periodo['clave']];

        case 'reins_revisor':
            if (!$id) {
                throw new RuntimeException('No existe la cuenta ficticia ' . $correo);
            }
            Database::ejecutar(
                'INSERT INTO reins_revisores (ambito, usuario_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE usuario_id = VALUES(usuario_id)',
                [strtoupper((string) ($argv[3] ?? '')), $id]
            );
            return ['revisor' => $correo];

        case 'reins_autoriza':
            $R = \App\Modules\Reinscripciones\Services\Reinscripciones::class;
            $revisa = strtolower(trim((string) ($argv[3] ?? '')));
            $rid = str_contains($revisa, 'ejemplo') ? (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [$revisa]) : 0;
            $sid = (int) Database::valor("SELECT id FROM reins_solicitudes WHERE usuario_id = ? AND estado IN ('enviada','reenviada') ORDER BY id DESC LIMIT 1", [$id]);
            if (!$rid || !$sid) {
                throw new RuntimeException('Falta quien revisa o la solicitud enviada.');
            }
            $mov = [];
            foreach (Database::todas('SELECT id FROM reins_movimientos WHERE solicitud_id = ?', [$sid]) as $m) {
                $mov[(int) $m['id']] = ['dictamen' => 'procede', 'nota' => ''];
            }
            // Garabato de ejemplo: una onda sencilla sobre fondo transparente.
            $im = imagecreatetruecolor(600, 200);
            imagesavealpha($im, true);
            imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
            $tinta = imagecolorallocate($im, 20, 30, 90);
            for ($x = 60; $x < 540; $x++) {
                imagefilledellipse($im, $x, (int) (100 + 55 * sin($x / 26) * cos($x / 90)), 7, 7, $tinta);
            }
            ob_start();
            imagepng($im);
            $R::resolver($R::solicitud($sid), $rid, '', $mov, 'procede', (string) ob_get_clean());
            return ['solicitud' => $sid];
    }
    throw new RuntimeException('Acción desconocida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
