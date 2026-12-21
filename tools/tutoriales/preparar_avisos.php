<?php
/**
 * Preparación de la base LOCAL para el tutorial «¿Cómo publicar un aviso o un evento?» (docs/TUTORIALES_VIDEO.md). Mismas
 * protecciones que preparar.php: solo línea de comandos, solo bases locales de pruebas y solo cuentas ficticias con
 * «ejemplo» en el correo. motor.py la usa para las acciones `aviso_*` de `preparar:`. Imprime un JSON en la última línea.
 *
 *   php tools/tutoriales/preparar_avisos.php aviso_publicador <correo> <nombre> <género> <clave> <clave del departamento>
 *        cuenta ficticia del personal (rol operativo) de un departamento que publica eventos y avisos oficiales (p. ej.
 *        coordinacion_de_difusion_cultural), verificada y sin segundo factor. Borra los eventos y avisos oficiales que esa
 *        cuenta publicó en ensayos anteriores, con sus archivos y las notificaciones que generaron.
 *   php tools/tutoriales/preparar_avisos.php aviso_cartel <correo> <archivo.png> <título>
 *        dibuja la imagen del post (PNG, DM Sans, marca «EJEMPLO») en tutoriales_youtube/_trabajo/archivos/<archivo.png>
 *        (o la carpeta de TUTORIALES_SALIDA), para que la acción `subir` la entregue al selector de archivos.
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
    $storage = rtrim((string) App::config('archivos')['storage'], '/\\');
    switch ($accion) {
        case 'aviso_publicador':
            [$nombre, $genero, $clave, $depto] = array_map('strval', array_slice($argv, 3, 4));
            if (!str_contains($nombre, 'Ejemplo')) {
                throw new RuntimeException('Solo personas ficticias con «Ejemplo» en el nombre.');
            }
            $deptoId = (int) Database::valor('SELECT id FROM departamentos WHERE clave = ?', [$depto]);
            if (!$deptoId) {
                throw new RuntimeException('No existe el departamento ' . $depto);
            }
            $hash = password_hash($clave, PASSWORD_DEFAULT);
            if ($id) {
                Database::ejecutar("UPDATE usuarios SET nombre = ?, genero = ?, password_hash = ?, rol = 'operativo', activo = 1, programa_id = NULL, departamento_id = ?,
                    permite_contrasena = 1, logins_contrasena_restantes = 20, totp_secret = NULL WHERE id = ?", [$nombre, $genero, $hash, $deptoId, $id]);
            } else {
                $id = Database::ejecutar("INSERT INTO usuarios (nombre, genero, email, password_hash, rol, activo, departamento_id, permite_contrasena, logins_contrasena_restantes)
                    VALUES (?, ?, ?, ?, 'operativo', 1, ?, 1, 20)", [$nombre, $genero, $correo, $hash, $deptoId]);
            }
            Database::ejecutar('DELETE FROM usuarios_biometria WHERE usuario_id = ?', [$id]);
            Database::ejecutar('REPLACE INTO cuenta_verificacion (usuario_id, creado_en, verificado_en) VALUES (?, NOW(), NOW())', [$id]);
            Database::ejecutar("INSERT IGNORE INTO usuario_correos (usuario_id, email, principal, origen) VALUES (?, ?, 1, 'cuenta')", [$id, $correo]);

            // Lo que dejó un ensayo anterior: solo lo que publicó esta cuenta ficticia.
            $borrados = 0;
            foreach (Database::todas('SELECT id, post_imagen FROM eventos WHERE autor_id = ?', [$id]) as $ev) {
                if (!empty($ev['post_imagen']) && str_starts_with((string) $ev['post_imagen'], 'eventos/') && is_file($storage . '/' . $ev['post_imagen'])) {
                    @unlink($storage . '/' . $ev['post_imagen']);
                }
                Database::ejecutar('DELETE FROM notificaciones WHERE enlace = ?', ['eventos/' . (int) $ev['id']]);
                Database::ejecutar('DELETE FROM eventos WHERE id = ?', [(int) $ev['id']]);
                $borrados++;
            }
            foreach (Database::todas('SELECT id, token FROM comunicados WHERE autor_id = ?', [$id]) as $c) {
                foreach (Database::todas('SELECT ruta FROM comunicado_adjuntos WHERE comunicado_id = ?', [(int) $c['id']]) as $a) {
                    if (!empty($a['ruta']) && !str_contains((string) $a['ruta'], '..') && is_file($storage . '/' . $a['ruta'])) {
                        @unlink($storage . '/' . $a['ruta']);
                    }
                }
                if (!empty($c['token'])) {
                    Database::ejecutar('DELETE FROM notificaciones WHERE enlace = ?', ['aviso/' . $c['token']]);
                }
                Database::ejecutar('DELETE FROM comunicados WHERE id = ?', [(int) $c['id']]);
                $borrados++;
            }
            // Fechas del video: el evento, un día hábil a 10 días o más, de 10:00 a 12:00; el aviso oficial vence 30 días después.
            // Lo que se teclea en los campos de fecha del navegador en es-MX: día, mes y año; en fecha y hora el año lleva 6
            // dígitos (002027) para pasar a la hora, y la hora va en 12 h con «a» o «p».
            $dia = new DateTimeImmutable('+10 days');
            while ((int) $dia->format('N') >= 6) {
                $dia = $dia->modify('+1 day');
            }
            $vence = $dia->modify('+30 days');
            $dmy = static fn(DateTimeImmutable $d): string => $d->format('dm') . '00' . $d->format('Y');
            return ['usuario_id' => $id, 'borrados' => $borrados, 'fecha_evento' => $dia->format('Y-m-d'),
                'inicio_tecla' => $dmy($dia) . '1000a', 'fin_tecla' => $dmy($dia) . '1200p', 'vence_tecla' => $vence->format('dmY')];

        case 'aviso_cartel':
            $nombre = basename((string) ($argv[3] ?? 'Cartel.png'));
            $titulo = (string) ($argv[4] ?? 'Evento');
            if (!str_ends_with(strtolower($nombre), '.png')) {
                throw new RuntimeException('El cartel debe ser .png');
            }
            $fuente = dirname(__DIR__, 2) . '/lib/fpdf/font/unifont/DMSans-Bold.ttf';
            $im = imagecreatetruecolor(1080, 1080);
            $verde = imagecolorallocate($im, 44, 82, 52);
            $oro = imagecolorallocate($im, 156, 132, 18);
            $blanco = imagecolorallocate($im, 255, 255, 255);
            $tenue = imagecolorallocatealpha($im, 255, 255, 255, 105);
            imagefilledrectangle($im, 0, 0, 1079, 1079, $verde);
            imagefilledrectangle($im, 0, 980, 1079, 1079, $oro);
            imagettftext($im, 150, 30, 120, 860, $tenue, $fuente, 'EJEMPLO');
            imagettftext($im, 38, 0, 80, 140, $blanco, $fuente, 'Facultad de Ingeniería');
            $lineas = explode("\n", wordwrap($titulo, 22, "\n", true));
            foreach ($lineas as $i => $l) {
                imagettftext($im, 64, 0, 80, 330 + $i * 92, $blanco, $fuente, $l);
            }
            imagettftext($im, 30, 0, 80, 1045, $blanco, $fuente, 'Cartel de ejemplo · datos ficticios');
            $salida = (getenv('TUTORIALES_SALIDA') ?: dirname(__DIR__, 2) . '/tutoriales_youtube') . '/_trabajo/archivos';
            if (!is_dir($salida)) {
                mkdir($salida, 0777, true);
            }
            imagepng($im, $salida . '/' . $nombre);
            imagedestroy($im);
            return ['cartel' => $nombre];
    }
    throw new RuntimeException('Acción desconocida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
