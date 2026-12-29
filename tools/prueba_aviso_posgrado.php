<?php
/**
 * Prueba LOCAL: el aviso de fecha de reinscripción es solo para licenciatura (Citas::esDePosgrado, docs/REINSCRIPCIONES.md).
 * Usa cuentas y registros ficticios y los borra al terminar.  php tools/prueba_aviso_posgrado.php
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
use App\Modules\Reinscripciones\Services\Citas;

App::cargarConfiguracion();
if (!in_array((string) App::config('db.nombre', ''), ['plataforma_fi', 'fi_ux_test_20260909'], true)) {
    fwrite(STDERR, "Solo en la base local de pruebas.\n");
    exit(1);
}
$fallas = 0;
AccessControl::internal(static function () use (&$fallas): void {
    $lic = (int) Database::valor("SELECT id FROM programas WHERE nivel = 'licenciatura' LIMIT 1");
    $pos = (int) Database::valor("SELECT id FROM programas WHERE nivel = 'posgrado' LIMIT 1");
    // nombre => [número o '', planes (plan, término), programa del perfil, esperado]
    $casos = [
        'licenciatura' => ['9982001', [['ICO-F19', '']], null, false],
        'maestría' => ['9982002', [['MSCING-02', '']], null, true],
        'terminó la licenciatura y cursa maestría' => ['9982003', [['ICO-F19', '2024B'], ['MSCING-02', '']], $lic, true],
        'terminó un posgrado y cursa licenciatura' => ['9982004', [['MSCING-02', '2020B'], ['ICO-F19', '']], $pos, false],
        'movilidad' => ['9982005', [['PMEICO-01', '']], null, false],
        'sin número, perfil de posgrado' => ['', [], $pos, true],
        'sin número, perfil de licenciatura' => ['', [], $lic, false],
        'sin número ni programa' => ['', [], null, false],
    ];
    $limpiar = static function () use ($casos): void {
        foreach ($casos as [$n]) {
            if ($n !== '') {
                Database::ejecutar('DELETE FROM alumno_cuentas WHERE cuenta_indice = ?', [PadronAlumnos::indice($n)]);
                Database::ejecutar('DELETE FROM alumnos_padron WHERE cuenta_indice = ?', [PadronAlumnos::indice($n)]);
            }
        }
        Database::ejecutar("DELETE FROM usuarios WHERE email LIKE 'prueba.aviso.%.ejemplo@uaemex.mx'");
    };
    $limpiar();
    try {
        $i = 0;
        foreach ($casos as $que => [$n, $planes, $programa, $esperado]) {
            $i++;
            $csv = "cuenta,apellido_paterno,apellido_materno,nombre,plan_version,periodo_inicio,periodo_termino,periodo_baja,fecha_baja\n";
            foreach ($planes as [$plan, $termino]) {
                $csv .= "$n,Ejemplo,Robles,Aviso,$plan,2019B,$termino,,\n";
            }
            if ($planes) {
                PadronAlumnos::cargarCsv($csv, null);
            }
            $id = (int) Database::ejecutar("INSERT INTO usuarios (nombre, email, password_hash, rol, activo, programa_id) VALUES ('Aviso Ejemplo Robles', ?, '', 'alumno', 1, ?)", ["prueba.aviso.$i.ejemplo@uaemex.mx", $programa]);
            if ($n !== '') {
                PadronAlumnos::declarar($id, $n, 'Aviso Ejemplo Robles');
            }
            $ok = Citas::esDePosgrado($id) === $esperado;
            $fallas += $ok ? 0 : 1;
            echo ($ok ? 'OK    ' : 'FALLA ') . $que . ($esperado ? ': sin aviso' : ': con aviso') . "\n";
        }
    } finally {
        $limpiar();
    }
});
echo $fallas ? "\n$fallas fallas\n" : "\nTodo bien\n";
exit($fallas ? 1 : 0);
