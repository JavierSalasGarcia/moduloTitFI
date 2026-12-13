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
if (!str_contains($correo, 'ejemplo') || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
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

        case 'codigo_registro':
            Database::ejecutar('UPDATE cuenta_verificacion SET codigo_hash = ?, expira_en = DATE_ADD(NOW(), INTERVAL 10 MINUTE), intentos = 0 WHERE usuario_id = ?',
                [password_hash((string) $argv[3], PASSWORD_DEFAULT), $id]);
            return ['codigo' => (string) $argv[3]];

        case 'codigo_reset':
            Database::ejecutar('DELETE FROM usuarios_codigos_otp WHERE usuario_id = ?', [$id]);
            Database::ejecutar('INSERT INTO usuarios_codigos_otp (usuario_id, codigo, expira_en) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))',
                [$id, password_hash((string) $argv[3], PASSWORD_DEFAULT)]);
            return ['codigo' => (string) $argv[3]];
    }
    throw new InvalidArgumentException('Acción desconocida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE), PHP_EOL;
