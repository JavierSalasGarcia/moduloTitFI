<?php
/** Prueba de «Registros por fechas» (docs/REGISTROS.md). Solo en la base local: crea cuentas ficticias en 2020 y las borra. Uso: php tools/prueba_registros.php */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\AccessControl;
use App\Core\App;
use App\Core\Database;
use App\Modules\Registros\Services\Registros;

App::cargarConfiguracion();
if (App::config('db.nombre', '') !== 'plataforma_fi') {
    fwrite(STDERR, "Solo en la base local.\n");
    exit(1);
}
$fallas = 0;
$ver = static function (string $que, mixed $esperado, mixed $real) use (&$fallas): void {
    $ok = $esperado === $real;
    $fallas += $ok ? 0 : 1;
    echo ($ok ? 'OK    ' : 'FALLA ') . $que . ($ok ? '' : ' · esperado ' . json_encode($esperado) . ', salió ' . json_encode($real)) . "\n";
};
AccessControl::internal(static function () use ($ver): void {
    $limpiar = static function (): void {
        Database::ejecutar("DELETE FROM usuarios WHERE email LIKE 'registros.%.ejemplo@uaemex.mx'");
    };
    $alta = static function (int $n, string $rol, string $dia, bool $verificado, int $activo = 1): int {
        $id = (int) Database::ejecutar("INSERT INTO usuarios (nombre, email, password_hash, rol, activo) VALUES ('Registro Ejemplo', ?, '', ?, ?)", ["registros.$n.ejemplo@uaemex.mx", $rol, $activo]);
        Database::ejecutar('INSERT INTO cuenta_verificacion (usuario_id, creado_en, verificado_en) VALUES (?, ?, ?)', [$id, $dia . ' 23:30:00', $verificado ? $dia . ' 23:40:00' : null]);
        return $id;
    };
    $limpiar();
    try {
        [$a, $b] = [new DateTimeImmutable('2020-03-10'), new DateTimeImmutable('2020-03-12')];
        $alta(1, 'alumno', '2020-03-09', true);
        $alta(2, 'alumno', '2020-03-10', true);
        $alta(3, 'alumno', '2020-03-12', false);
        $alta(4, 'profesor', '2020-03-12', true);
        $alta(5, 'alumno', '2020-03-11', true, 0);
        $alta(6, 'operativo', '2020-03-11', true);
        $r = Registros::resumen($a, $b);
        $ver('alumnos del intervalo, sin inactivos', [2, 1, 3], [$r['alumno']['registrados'], $r['alumno']['verificados'], $r['alumno']['total']]);
        $ver('profesores del intervalo', [1, 1], [$r['profesor']['registrados'], $r['profesor']['verificados']]);
        $s = Registros::serie($a, $b, 'dia');
        $ver('un renglón por día, con ceros', [[1, 0], [0, 0], [1, 1]], array_map(static fn($x) => [$x['alumno'], $x['profesor']], $s));
        $ver('por mes suma lo mismo', [2, 1], [Registros::serie($a, $b, 'mes')[0]['alumno'], Registros::serie($a, $b, 'mes')[0]['profesor']]);
    } finally {
        $limpiar();
    }
});
echo $fallas ? "\n$fallas fallas\n" : "\nTodo bien\n";
exit($fallas ? 1 : 0);
