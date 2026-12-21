<?php
/**
 * Preparación de la base LOCAL para el tutorial «¿Cómo apartar un auditorio o una sala?» (docs/TUTORIALES_VIDEO.md).
 * Mismas protecciones que preparar.php: solo línea de comandos, solo bases locales de pruebas y solo cuentas ficticias con
 * «ejemplo» en el correo. motor.py la usa para las acciones `esp_*` de `preparar:`. Imprime un JSON en la última línea.
 *
 *   php tools/tutoriales/preparar_espacios.php esp_autorizar <correo> <nombre del espacio>
 *        autoriza a la cuenta ficticia a apartar ese espacio, borra las ocupaciones que ella registró en él de hoy en
 *        adelante (lo que dejó un ensayo anterior) y elige la fecha del video: el primer día hábil del mes siguiente que no
 *        sea día sin labores y en que el espacio esté libre todo el día. Devuelve {espacio, espacio_nombre, fecha}.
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
use App\Modules\Espacios\Agenda;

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
    if (!$id) {
        throw new RuntimeException('No existe la cuenta ficticia ' . $correo);
    }
    switch ($accion) {
        case 'esp_autorizar':
            $nombre = (string) ($argv[3] ?? '');
            $espacio = Database::una('SELECT id, nombre FROM esp_espacios WHERE nombre = ? AND activo = 1', [$nombre]);
            if (!$espacio) {
                throw new RuntimeException('No existe el espacio activo «' . $nombre . '».');
            }
            $eid = (int) $espacio['id'];
            Database::ejecutar('INSERT IGNORE INTO esp_autorizados (espacio_id, usuario_id) VALUES (?, ?)', [$eid, $id]);
            // Lo que dejó un ensayo anterior: solo las ocupaciones manuales que registró la cuenta ficticia en ese espacio.
            Database::ejecutar(
                "DELETE FROM esp_reservas WHERE espacio_id = ? AND registrado_por = ? AND origen = 'manual' AND fecha >= CURDATE()",
                [$eid, $id]
            );
            $sinLabores = \App\Core\CalendarioEscolar::sinLabores();
            $dia = (new DateTimeImmutable('today'))->modify('first day of next month');
            $fin = $dia->modify('last day of this month');
            $fecha = null;
            for (; $dia <= $fin; $dia = $dia->modify('+1 day')) {
                $f = $dia->format('Y-m-d');
                if ((int) $dia->format('N') >= 6 || isset($sinLabores[$f]) || $f > Agenda::fechaLimite('examen')) {
                    continue;
                }
                if (!Database::valor("SELECT 1 FROM esp_reservas WHERE espacio_id = ? AND fecha = ? AND estado = 'activa'", [$eid, $f])) {
                    $fecha = $f;
                    break;
                }
            }
            if ($fecha === null) {
                throw new RuntimeException('No hay un día hábil libre el mes siguiente en ' . $nombre . '.');
            }
            return ['espacio' => $eid, 'espacio_nombre' => $espacio['nombre'], 'fecha' => $fecha];
    }
    throw new RuntimeException('Acción desconocida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
