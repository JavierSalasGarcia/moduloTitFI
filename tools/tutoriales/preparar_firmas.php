<?php
/**
 * Preparación de la base LOCAL para el tutorial «¿Cómo firmar documentos y verificar un PDF firmado?»
 * (docs/TUTORIALES_VIDEO.md). Mismas protecciones que preparar.php: solo línea de comandos, solo bases locales de pruebas y
 * solo cuentas ficticias con «ejemplo» en el correo. motor.py la usa para las acciones `firma_*` de `preparar:`.
 * Imprime un JSON en la última línea.
 *
 *   php tools/tutoriales/preparar_firmas.php firma_solicitud <firmante> <solicitante> <título> <documento.pdf>
 *        borra las solicitudes con ese título que la cuenta solicitante dejó en ensayos anteriores (con sus archivos y su
 *        registro de firmas) y crea una nueva, en paralelo, con un PDF de ejemplo (archivo_ejemplo.php) que espera la firma
 *        de la cuenta firmante. Devuelve {solicitud, folio}.
 *   php tools/tutoriales/preparar_firmas.php firma_limpiar <solicitante> <título>
 *        solo borra lo que esa cuenta dejó en ensayos anteriores con ese título (la solicitud se crea en pantalla).
 *   php tools/tutoriales/preparar_firmas.php firma_copiar <solicitante> <título> <archivo.pdf>
 *        copia el PDF ya firmado de la última solicitud con ese título a tutoriales_youtube/_trabajo/archivos/<archivo.pdf>
 *        (o la carpeta de TUTORIALES_SALIDA), para que la acción `subir` lo entregue «tal como se recibió».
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
$correos = $accion === 'firma_solicitud' ? [$argv[2] ?? '', $argv[3] ?? ''] : [$argv[2] ?? ''];
foreach ($correos as $c) {
    $c = strtolower(trim((string) $c));
    if (!str_contains($c, 'ejemplo') || !filter_var($c, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDERR, "Solo cuentas ficticias con «ejemplo» en el correo.\n");
        exit(1);
    }
}

$r = AccessControl::internal(function () use ($accion, $argv): array {
    Database::ejecutar('DELETE FROM acceso_limites');
    $usuario = static function (string $correo): int {
        $id = (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [strtolower(trim($correo))]);
        if (!$id) {
            throw new RuntimeException('No existe la cuenta ficticia ' . $correo);
        }
        return $id;
    };
    $storage = rtrim((string) App::config('archivos')['storage'], '/\\');
    switch ($accion) {
        case 'firma_limpiar':     // <creador> <título>: solo quita lo de un ensayo anterior
        case 'firma_solicitud':
            $limpiar = $accion === 'firma_limpiar';
            $firmante = $limpiar ? 0 : $usuario((string) $argv[2]);
            $creador = $usuario((string) $argv[$limpiar ? 2 : 3]);
            $titulo = (string) ($argv[$limpiar ? 3 : 4] ?? 'Documento de ejemplo');
            $nombre = basename((string) ($argv[5] ?? 'Documento.pdf'));
            if (!str_ends_with(strtolower($nombre), '.pdf')) {
                throw new RuntimeException('El documento debe ser .pdf');
            }
            // Lo que dejó un ensayo anterior: solo solicitudes de la cuenta ficticia con ese mismo título.
            $viejas = array_map('intval', array_column(Database::todas('SELECT id FROM firma_solicitudes WHERE creador_id = ? AND titulo = ?', [$creador, $titulo]), 'id'));
            foreach ($viejas as $sid) {
                foreach (Database::todas('SELECT archivo, archivo_firmado FROM firma_documentos WHERE solicitud_id = ?', [$sid]) as $d) {
                    foreach ([$d['archivo'], $d['archivo_firmado']] as $rel) {
                        if ($rel && str_starts_with((string) $rel, 'firmas/') && is_file($storage . '/' . $rel)) {
                            @unlink($storage . '/' . $rel);
                        }
                    }
                }
                Database::ejecutar('DELETE FROM firma_autografas WHERE solicitud_id = ? AND contexto IS NULL', [$sid]);
                Database::ejecutar('DELETE FROM firma_trazos WHERE solicitud_id = ? AND contexto IS NULL', [$sid]);
                Database::ejecutar('DELETE FROM firma_estampas WHERE documento_id IN (SELECT id FROM firma_documentos WHERE solicitud_id = ?)', [$sid]);
                Database::ejecutar('DELETE FROM firma_operaciones WHERE solicitud_id = ?', [$sid]);
                Database::ejecutar('DELETE FROM firma_eventos WHERE solicitud_id = ?', [$sid]);
                Database::ejecutar('DELETE FROM firma_firmantes WHERE solicitud_id = ?', [$sid]);
                Database::ejecutar('DELETE FROM firma_documentos WHERE solicitud_id = ?', [$sid]);
                Database::ejecutar('DELETE FROM firma_solicitudes WHERE id = ?', [$sid]);
            }
            if ($limpiar) {
                return ['borradas' => count($viejas)];
            }
            // PDF de ejemplo (DM Sans, marca «EJEMPLO», datos ficticios).
            $rel = 'firmas/tutoriales/' . bin2hex(random_bytes(6)) . '_' . $nombre;
            $salida = $storage . '/' . $rel;
            $persona = (string) Database::valor('SELECT nombre FROM usuarios WHERE id = ?', [$creador]);
            $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/archivo_ejemplo.php') . ' ' . escapeshellarg($salida)
                . ' ' . escapeshellarg($titulo) . ' ' . escapeshellarg($persona);
            exec($cmd, $sal, $codigo);
            if ($codigo !== 0 || !is_file($salida)) {
                throw new RuntimeException('No se pudo generar el PDF de ejemplo.');
            }
            $pdo = Database::pdo();
            $pdo->beginTransaction();
            try {
                $sid = Database::ejecutar("INSERT INTO firma_solicitudes (folio, creador_id, titulo, mensaje, modo) VALUES ('', ?, ?, ?, 'paralela')",
                    [$creador, $titulo, 'Te pido tu firma en la constancia. Gracias.']);
                $folio = sprintf('FD-%s-%04d', date('Y'), $sid);
                Database::ejecutar('UPDATE firma_solicitudes SET folio = ? WHERE id = ?', [$folio, $sid]);
                Database::ejecutar("INSERT INTO firma_documentos (solicitud_id, usuario_id, tipo, nombre, archivo, estampable) VALUES (?, ?, 'original', ?, ?, ?)",
                    [$sid, $creador, $nombre, $rel, \App\Modules\Firmas\PdfFirmador::esEstampable($salida) ? 1 : 0]);
                Database::ejecutar('INSERT INTO firma_firmantes (solicitud_id, usuario_id, orden) VALUES (?, ?, 1)', [$sid, $firmante]);
                Database::ejecutar("INSERT INTO firma_eventos (solicitud_id, usuario_id, tipo, contenido) VALUES (?, ?, 'creacion', ?)",
                    [$sid, $creador, 'Solicitud creada (paralela, 1 documento(s), 1 firmante(s)).']);
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                @unlink($salida);
                throw $e;
            }
            return ['solicitud' => $sid, 'folio' => $folio];

        case 'firma_copiar':
            $creador = $usuario((string) $argv[2]);
            $titulo = (string) ($argv[3] ?? '');
            $nombre = basename((string) ($argv[4] ?? 'Documento_firmado.pdf'));
            $rel = (string) Database::valor(
                "SELECT d.archivo_firmado FROM firma_documentos d JOIN firma_solicitudes s ON s.id = d.solicitud_id
                  WHERE s.creador_id = ? AND s.titulo = ? AND d.tipo = 'original' AND d.archivo_firmado IS NOT NULL ORDER BY s.id DESC, d.id LIMIT 1",
                [$creador, $titulo]
            );
            if ($rel === '' || !is_file($storage . '/' . $rel)) {
                throw new RuntimeException('Aún no hay un PDF firmado de «' . $titulo . '».');
            }
            $salida = (getenv('TUTORIALES_SALIDA') ?: dirname(__DIR__, 2) . '/tutoriales_youtube') . '/_trabajo/archivos';
            if (!is_dir($salida)) {
                mkdir($salida, 0777, true);
            }
            if (!copy($storage . '/' . $rel, $salida . '/' . $nombre)) {
                throw new RuntimeException('No se pudo copiar el PDF firmado.');
            }
            return ['archivo_firmado' => $nombre];
    }
    throw new RuntimeException('Acción desconocida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
