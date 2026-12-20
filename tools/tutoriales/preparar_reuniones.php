<?php
/**
 * Preparación de la base LOCAL para los tutoriales de Reuniones (docs/TUTORIALES_VIDEO.md). Mismas protecciones que
 * preparar.php: solo línea de comandos, solo bases locales de pruebas y solo cuentas ficticias con «ejemplo» en el correo.
 * motor.py la usa para las acciones `rol` y `reuniones_limpiar` de `preparar:`. Imprime un JSON en la última línea.
 *
 *   php tools/tutoriales/preparar_reuniones.php rol <correo> coordinador
 *        da a la cuenta ficticia el rol adicional de coordinación (puede designar presidente y convocar en tabla)
 *   php tools/tutoriales/preparar_reuniones.php reuniones_limpiar <correo> [<correo> …] <+días inicio> <+días fin>
 *        borra las reuniones en que participan esas cuentas y devuelve {fecha_inicio, fecha_fin}: días hábiles contados
 *        desde hoy (p. ej. +7 y +11), para que la cuadrícula siempre caiga en fechas futuras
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
$args = array_slice($argv, 2);
$correos = array_values(array_filter(array_map(static fn ($a) => strtolower(trim((string) $a)), $args), static fn ($a) => str_contains($a, '@')));
foreach ($correos as $c) {
    if (!str_contains($c, 'ejemplo') || !filter_var($c, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDERR, "Solo cuentas ficticias con «ejemplo» en el correo.\n");
        exit(1);
    }
}
if (!$correos) {
    fwrite(STDERR, "Falta el correo de una cuenta ficticia.\n");
    exit(1);
}

$r = AccessControl::internal(function () use ($accion, $args, $correos): array {
    Database::ejecutar('DELETE FROM acceso_limites');
    $ids = [];
    foreach ($correos as $c) {
        $id = (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [$c]);
        if (!$id) throw new InvalidArgumentException("La cuenta ficticia {$c} no existe: créala antes con preparar.php profesor.");
        $ids[] = $id;
    }
    switch ($accion) {
        case 'rol':
            $rol = (string) ($args[1] ?? '');
            if ($rol !== 'coordinador') throw new InvalidArgumentException('Solo se admite el rol «coordinador».');
            Database::ejecutar('INSERT IGNORE INTO usuario_roles (usuario_id, rol) VALUES (?, ?)', [$ids[0], $rol]);
            return ['rol' => $rol];

        case 'reuniones_limpiar':
            $marca = implode(',', array_fill(0, count($ids), '?'));
            $reuniones = Database::todas("SELECT DISTINCT r.id FROM reuniones r LEFT JOIN reuniones_participantes p ON p.reunion_id = r.id
                WHERE r.creador_id IN ($marca) OR r.organizador_id IN ($marca) OR p.usuario_id IN ($marca)", array_merge($ids, $ids, $ids));
            foreach ($reuniones as $x) Database::ejecutar('DELETE FROM reuniones WHERE id = ?', [(int) $x['id']]);
            $dias = array_values(array_filter($args, static fn ($a) => preg_match('/^\+\d{1,2}$/D', (string) $a)));
            $habil = static function (int $n): string {
                $d = new DateTimeImmutable('today');
                for ($k = 0; $k < $n; ) { $d = $d->modify('+1 day'); if ((int) $d->format('N') < 6) $k++; }
                return $d->format('Y-m-d');
            };
            $ini = $habil((int) ($dias[0] ?? '+7'));
            $fin = $habil((int) ($dias[1] ?? '+11'));
            // El campo de fecha del navegador en es-MX se teclea día, mes y año: «_tecla» trae esos dígitos.
            $tecla = static fn (string $f): string => substr($f, 8, 2) . substr($f, 5, 2) . substr($f, 0, 4);
            return ['borradas' => count($reuniones), 'fecha_inicio' => $ini, 'fecha_fin' => $fin,
                'fecha_inicio_tecla' => $tecla($ini), 'fecha_fin_tecla' => $tecla($fin)];
    }
    throw new InvalidArgumentException('Acción no válida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE) . PHP_EOL;
