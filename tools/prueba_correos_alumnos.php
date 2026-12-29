<?php
/**
 * Prueba del número de cuenta por correo verificado (docs/PADRON_ALUMNOS.md). Solo en la base local: crea alumnos ficticios y los borra.
 * Uso: php tools/prueba_correos_alumnos.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\AccessControl;
use App\Core\App;
use App\Core\Database;
use App\Core\PadronAlumnos;

App::cargarConfiguracion();
if (App::config('db.nombre', '') !== 'plataforma_fi') {
    fwrite(STDERR, "Solo en la base local.\n");
    exit(1);
}

$fallas = 0;
$ver = static function (string $que, mixed $esperado, mixed $real) use (&$fallas): void {
    $ok = $esperado === $real;
    $fallas += $ok ? 0 : 1;
    echo ($ok ? 'OK    ' : 'FALLA ') . $que . ($ok ? '' : ' · esperado ' . var_export($esperado, true) . ', salió ' . var_export($real, true)) . "\n";
};

AccessControl::internal(static function () use ($ver): void {
    $correos = ['prueba.uno.ejemplo@uaemex.mx', 'prueba.dos.ejemplo@uaemex.mx', 'prueba.tres.ejemplo@uaemex.mx', 'prueba.cuatro.ejemplo@uaemex.mx', 'prueba.cinco.ejemplo@uaemex.mx'];
    $cuentas = ['9981001', '9981002', '9981003', '9981004'];
    $limpiar = static function () use ($correos, $cuentas): void {
        foreach ($cuentas as $c) {
            Database::ejecutar('DELETE FROM alumnos_correos WHERE cuenta_indice = ?', [PadronAlumnos::indice($c)]);
            Database::ejecutar('DELETE FROM alumno_cuentas WHERE cuenta_indice = ?', [PadronAlumnos::indice($c)]);
            Database::ejecutar('DELETE FROM alumnos_padron WHERE cuenta_indice = ?', [PadronAlumnos::indice($c)]);
        }
        foreach ($correos as $e) {
            Database::ejecutar('DELETE FROM usuarios WHERE email = ?', [$e]);
        }
    };
    $alta = static function (string $correo, string $nombre, bool $verificado): int {
        $id = (int) Database::ejecutar("INSERT INTO usuarios (nombre, email, password_hash, rol, activo) VALUES (?, ?, '', 'alumno', 1)", [$nombre, $correo]);
        Database::ejecutar('INSERT INTO cuenta_verificacion (usuario_id, creado_en, verificado_en) VALUES (?, NOW(), ' . ($verificado ? 'NOW()' : 'NULL') . ')', [$id]);
        return $id;
    };
    $estado = static fn(int $id): ?string => PadronAlumnos::deUsuario($id)['estado'] ?? null;

    $limpiar();
    try {
        PadronAlumnos::cargarCsv("cuenta,apellido_paterno,apellido_materno,nombre,plan_version,periodo_inicio,periodo_termino,periodo_baja,fecha_baja\n"
            . "9981001,Ejemplo,Robles,Prueba Uno,ICO-F19,2024B,,,\n9981002,Ejemplo,Robles,Prueba Dos,ICO-F19,2024B,,,\n"
            . "9981003,Ejemplo,Robles,Prueba Tres,ICO-F19,2024B,,,\n9981004,Ejemplo,Robles,Prueba Cuatro,ICO-F19,2024B,,,\n", null);
        $uno = $alta($correos[0], 'Prueba Uno Ejemplo', true);          // falta el segundo apellido
        $sinVerificar = $alta($correos[1], 'Prueba Dos Ejemplo Robles', false);
        $otroNombre = $alta($correos[2], 'Persona Distinta', true);
        $cuatro = $alta($correos[3], 'Prueba Cuatro Ejemplo Robles', true);
        PadronAlumnos::declarar($cuatro, '9981999', 'Prueba Cuatro Ejemplo Robles');   // número mal escrito
        $ver('número mal escrito queda en revisión', 'pendiente', $estado($cuatro));

        $lista = [
            ['prueba.uno.ejemplo@alumno.uaemex.mx', '9981001', 'EJEMPLO ROBLES PRUEBA UNO'],
            [$correos[1], '9981002', 'EJEMPLO ROBLES PRUEBA DOS'],
            [$correos[2], '9981003', 'EJEMPLO ROBLES PRUEBA TRES'],
            [$correos[3], '9981004', 'EJEMPLO ROBLES PRUEBA CUATRO'],
            [$correos[4], '9981004', 'OTRO NOMBRE CUALQUIERA'],
            ['ajeno@gmail.com', '9981001', 'EJEMPLO ROBLES PRUEBA UNO'],
        ];
        $r = PadronAlumnos::cargarCorreos($lista);
        $ver('guarda solo lo que coincide con el padrón', [4, 1, 1], [$r['guardados'], $r['nombre_distinto'], $r['invalidos']]);
        $ver('verificado, con @alumno en la lista y @uaemex en la cuenta', 'validada', $estado($uno));
        $ver('sin verificar no recibe nada', null, $estado($sinVerificar));
        $ver('nombre que no se parece queda en revisión', 'pendiente', $estado($otroNombre));
        $ver('el número escrito que no es el de su correo no se sustituye', '9981999', PadronAlumnos::deUsuario($cuatro)['cuenta'] ?? null);
        $ver('y queda en revisión con su motivo', ['pendiente', 'correo_distinto'], [$estado($cuatro), PadronAlumnos::deUsuario($cuatro)['motivo'] ?? null]);
        $ver('quien valida ve el número de ese correo', '9981004', PadronAlumnos::cuentaPorCorreo($correos[3]));
        $casos = array_values(array_filter(PadronAlumnos::pendientesDeRevision(), static fn(array $f): bool => (int) $f['usuario_id'] === $cuatro));
        $d = \App\Modules\Padron\Services\Detalle::completar($casos[0]);
        $ver('y se le explica', true, str_contains($d['problema'], 'su correo') && str_contains($d['consejo'], '9981004'));
        $ver('al corregirlo queda validado', 'validada', PadronAlumnos::declarar($cuatro, '9981004', 'Prueba Cuatro Ejemplo Robles'));
        Database::ejecutar("DELETE FROM alumno_cuentas WHERE usuario_id = ?", [$cuatro]);
        PadronAlumnos::declarar($cuatro, '9981004', 'Prueba Cuatro Ejemplo');   // número correcto, sin segundo apellido
        $ver('número correcto con nombre incompleto se valida por el correo', 'validada', PadronAlumnos::asignarPorCorreo($cuatro));

        Database::ejecutar('UPDATE cuenta_verificacion SET verificado_en = NOW() WHERE usuario_id = ?', [$sinVerificar]);
        $ver('al verificar se registra solo', 'validada', PadronAlumnos::asignarPorCorreo($sinVerificar));
        $ver('repetir no cambia nada', null, PadronAlumnos::asignarPorCorreo($sinVerificar));
        Database::ejecutar("UPDATE alumno_cuentas SET estado = 'rechazada' WHERE usuario_id = ?", [$uno]);
        $ver('un número rechazado no se vuelve a poner', null, PadronAlumnos::asignarPorCorreo($uno));
        $r = PadronAlumnos::cargarCorreos([[$correos[4], '9981001', 'EJEMPLO ROBLES PRUEBA UNO'], [$correos[4], '9981002', 'EJEMPLO ROBLES PRUEBA DOS']]);
        $ver('un correo con dos números se omite', [0, 1], [$r['guardados'], $r['repetidos']]);
        $ver('un correo desconocido no recibe nada', null, PadronAlumnos::asignarPorCorreo($alta($correos[4], 'Prueba Cinco Ejemplo', true)));
    } finally {
        $limpiar();
    }
});
echo $fallas ? "\n$fallas fallas\n" : "\nTodo bien\n";
exit($fallas ? 1 : 0);
