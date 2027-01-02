<?php
declare(strict_types=1);
/**
 * Traslapes en altas y bajas: la regla, las cargas, la semana resultante y lo que impide enviar, contra la base LOCAL (docs/REINSCRIPCIONES.md, «Traslapes»).
 * Uso: php tools/prueba_traslapes.php [ruta de un CursosHorarios_*.xlsx real, solo para medir su lectura]
 * Usa un periodo y un alumno ficticios, no manda correo y borra todo al terminar.
 */
require dirname(__DIR__) . '/app/bootstrap.php';
\App\Core\App::cargarConfiguracion();

use App\Core\Database;
use App\Core\PadronAlumnos;
use App\Modules\Reinscripciones\Services\CargaHorarios;
use App\Modules\Reinscripciones\Services\Reinscripciones;
use App\Modules\Reinscripciones\Services\Traslapes;

if (PHP_SAPI !== 'cli' || !\App\Core\App::config('app.debug') || Database::valor('SELECT @@hostname') !== gethostname()) {
    exit("Solo corre en local, con app.debug y la base de esta computadora.\n");
}
$fallas = 0;
$ok = static function (string $que, bool $cumple) use (&$fallas): void {
    $fallas += (int) !$cumple;
    echo ($cumple ? '  ok   ' : '  MAL  ') . $que . "\n";
};
$falla = static function (callable $f): string {
    try {
        $f();
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }
    return '';
};
$tmp = sys_get_temp_dir() . '/trz' . bin2hex(random_bytes(4));
mkdir($tmp);
$libro = static function (array $hojas) use ($tmp): string {
    $ruta = $tmp . '/libro.xlsx';
    $z = new ZipArchive();
    $z->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('xl/workbook.xml', '<workbook/>');
    foreach ($hojas as $n => $filas) {
        $x = '';
        foreach ($filas as $r => $f) {
            $x .= '<row r="' . ($r + 1) . '">';
            foreach ($f as $c => $v) {
                $ref = chr(65 + $c) . ($r + 1);
                $x .= is_float($v) || is_int($v) ? "<c r=\"$ref\"><v>$v</v></c>" : "<c r=\"$ref\" t=\"inlineStr\"><is><t>" . htmlspecialchars((string) $v) . '</t></is></c>';
            }
            $x .= '</row>';
        }
        $z->addFromString('xl/worksheets/sheet' . ($n + 1) . '.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $x . '</sheetData></worksheet>');
    }
    $z->close();
    return $ruta;
};
$csv = static function (string $t) use ($tmp): string {
    file_put_contents($tmp . '/h.csv', "\xEF\xBB\xBF" . $t);
    return $tmp . '/h.csv';
};
$hoy = date('Y-m-d');
Database::ejecutar("INSERT INTO reins_periodos (clave, inicio, fin, activo) VALUES ('2099B', ?, ?, 0)", [$hoy, $hoy]);
$pid = (int) Database::valor("SELECT id FROM reins_periodos WHERE clave = '2099B'");
$periodo = ['id' => $pid, 'clave' => '2099B', 'inicio' => $hoy, 'fin' => $hoy, 'abierto' => true];
$uid = (int) Database::ejecutar("INSERT INTO usuarios (nombre, email, password_hash, departamento_id, rol, activo) VALUES ('Alumno Ficticio Traslapes', ?, 'x', (SELECT MIN(id) FROM departamentos), 'alumno', 1)",
    ['prueba.traslapes.' . bin2hex(random_bytes(3)) . '@example.com']);
$revisorInglesPrevio = Database::una("SELECT * FROM reins_revisores WHERE ambito = 'INGLES'");
$cuenta = '9900001';
$alumno = ['ok' => true, 'cuenta' => $cuenta, 'plan_version' => 'ICO-F19', 'siglas' => 'ICO', 'programa_id' => 1];
$mov = static fn(string $c, string $g = '', array $x = []): array => ['clave' => $c, 'nombre' => $c, 'grupo' => $g] + $x;
try {
    echo "La regla\n";
    $ok('sin configurar no se permite ni un minuto', Traslapes::maximo($pid, 'ICO-F19') === 0 && Traslapes::excede(1, 0) && !Traslapes::excede(0, 0));
    $ok('el límite exacto sí se permite; un minuto más, no', !Traslapes::excede(30, 30) && Traslapes::excede(31, 30));
    $ok('movilidad y planes toman la regla de su carrera', Traslapes::siglas('PMEICI-F3') === 'ICI' && Traslapes::siglas('ISES-F24') === 'ISES');
    Traslapes::guardarMaximos($pid, ['ICO' => '60', 'IME' => '45', 'XXX' => '30', 'IEL' => ['30']], $uid);
    $ok('solo guarda opciones de la lista y licenciaturas que existen', Traslapes::maximos($pid) === ['ICO' => 60]);

    echo "Sin datos cargados\n";
    $ok('no hay semana ni impedimento', Traslapes::semana($pid, 'ICO-F19', $cuenta, ['tipo' => 'movimientos', 'altas' => [$mov('LINC02', '01')], 'bajas' => []], []) === null && Traslapes::impedimento(null) === '');

    echo "Carga de grupos\n";
    $enc = ['claveEspacio', 'claveAsignatura', 'nombreAsignatura', 'grupo', 'dia', 'horaDeInicio', 'horaDeTermino'];
    $x = $libro([
        [$enc, ['A1', 'LINC02', 'ALGEBRA SUPERIOR', '01', 1, 9 / 24, 11 / 24], ['A1', 'LINC02', 'ALGEBRA SUPERIOR', '02', 2, '09:00', '11:00'], ['', 'LINC05', 'CALCULO III', 'O1', '', '', '']],
        [$enc, ['A1', 'LINC02', 'ALGEBRA SUPERIOR', '01', 3, 9 / 24, 11 / 24], ['A1', 'LINC02', 'ALGEBRA SUPERIOR', '01', 1, 9 / 24, 11 / 24], ['B', 'LINC03', 'CALCULO I', '03', 1, 10.5 / 24, 12 / 24],
            ['B', 'LINC04', 'CALCULO II', '04', 1, 9.5 / 24, 12 / 24], ['B', 'LMU209', 'INGLES 5', 'G1', 1, 9 / 24, 10 / 24], ['B', 'LINC07', 'X', '01', 9, 0.5, 0.6]],
    ]);
    $r = CargaHorarios::grupos($x, 'Cursos_2099B.xlsx', $hoy, $periodo, $uid);
    $ok('junta hojas, no repite y avisa del renglón malo', $r['grupos'] === 7 && $r['sin_horario'] === 2 && count($r['errores']) === 1);
    $g = Traslapes::grupos($pid, ['LINC02', 'LINC05']);
    $ok('lee horas como fracción y como texto', ($g['LINC02']['1']['bloques'] ?? null) === [[1, 540, 660], [3, 540, 660]] && $g['LINC02']['2']['texto'] === 'Mar 9:00–11:00');
    $ok('el texto junta los días con la misma hora', $g['LINC02']['1']['texto'] === 'Lun y Mié 9:00–11:00');
    $antes = Database::valor('SELECT COUNT(*) FROM reins_grupos WHERE periodo_id = ?', [$pid]);
    $ok('rechaza otro periodo, fecha futura, otra extensión y un archivo vacío', str_contains($falla(fn() => CargaHorarios::grupos($x, 'Cursos_2024A.xlsx', $hoy, $periodo, $uid)), '2024A')
        && $falla(fn() => CargaHorarios::grupos($x, 'c.xlsx', '2999-01-01', $periodo, $uid)) !== '' && $falla(fn() => CargaHorarios::grupos($x, 'c.csv', $hoy, $periodo, $uid)) !== ''
        && $falla(fn() => CargaHorarios::grupos($csv('x'), 'c.xlsx', $hoy, $periodo, $uid)) !== '' && Database::valor('SELECT COUNT(*) FROM reins_grupos WHERE periodo_id = ?', [$pid]) === $antes);

    echo "Carga de horarios\n";
    $cab = "cuenta,plan_version,asignatura,grupo,dia,hora_inicio,hora_termino,profesor\n";
    $r = CargaHorarios::horarios($csv($cab . "$cuenta,ICO-F19,LINC01 ALGEBRA LINEAL,01,LUNES,10:30,12:00,P\n$cuenta,ICO-F19,LINC01 ALGEBRA LINEAL,01,MIÉRCOLES,13:00,15:00,P\n$cuenta,ICO-F19,LXXX99 COMUNICACION Y RELACIONES HUMANAS,02,SÁBADO,07:00,09:00,P\n9900002,ICO-F19,LINC01 ALGEBRA LINEAL,01,LUNES,mal,12:00,P\n"), 'h.csv', $hoy, $periodo, $uid);
    $ok('carga al alumno completo y deja fuera al que trae un renglón malo', $r['alumnos'] === 1 && $r['fuera_padron'] === 1 && count($r['errores']) === 1 && Traslapes::horario($pid, '9900002') === null);
    $fila = Database::una('SELECT * FROM reins_horarios WHERE periodo_id = ?', [$pid]);
    $ok('la cuenta y las clases no quedan en claro', !str_contains(json_encode($fila), $cuenta) && !str_contains(json_encode($fila), 'LINC01') && $fila['cuenta_indice'] === PadronAlumnos::indice($cuenta));
    CargaHorarios::horarios($csv($cab . "9900003,ICO-F19,LINC01 ALGEBRA LINEAL,01,LUNES,10:30,12:00,P\n"), 'h.csv', $hoy, $periodo, $uid);
    $ok('otra carga no borra a quien no viene en ella', count(Traslapes::horario($pid, $cuenta)['clases']) === 2);

    echo "La semana\n";
    $sem = static fn(array $altas, array $bajas = [], array $otras = [], bool $rev = false, string $tipo = 'movimientos') => Traslapes::semana($pid, 'ICO-F19', $cuenta, ['tipo' => $tipo, 'altas' => $altas, 'bajas' => $bajas], $otras, $rev);
    $s = $sem([$mov('LINC02', '1')]);
    $ok('30 min dentro del máximo: se advierte y no detiene', count($s['cruces']) === 1 && $s['cruces'][0]['minutos'] === 30 && !$s['bloquea'] && Traslapes::impedimento($s) === '');
    $s = $sem([$mov('LINC03', '03')]);
    $ok('1 h 30 min con máximo de 1 h: detiene y dice por qué', $s['bloquea'] && str_contains(Traslapes::impedimento($s), 'LINC03') && str_contains(Traslapes::impedimento($s), '1 h 30 min'));
    $ok('con la baja de la que estorba ya se puede', !$sem([$mov('LINC03', '03')], [$mov('LINC01')])['cruces']);
    $ok('dos altas que se cruzan también cuentan', $sem([$mov('LINC02', '01'), $mov('LINC04', '04')], [$mov('LINC01')])['bloquea']);
    $s = $sem([$mov('LINC02', '77'), $mov('LINC05', 'O1'), $mov('LINC07')]);
    $ok('sin horario conocido solo advierte', !$s['bloquea'] && !$s['cruces'] && count($s['avisos']) === 3 && count($s['sin_horario']) === 3);
    $ok('una equivalencia se reconoce por el nombre', count($sem([], [['clave' => 'LINC06', 'nombre' => 'COMUNICACIÓN Y RELACIONES HUMANAS', 'grupo' => '']])['quitadas']) === 1);
    $ok('un alta ya inscrita es cambio de grupo', str_contains(implode($sem([$mov('LINC01', '9')])['avisos']), 'cambio de grupo'));
    $ok('la baja temporal vacía la semana', !array_filter($sem([], [], [], false, 'baja_temporal')['dias']));
    $otra = ['estado' => 'enviada', 'tipo' => 'movimientos', 'altas' => [$mov('LMU209', 'G1')], 'bajas' => []];
    $ok('cruza con otra solicitud ya enviada', count($sem([$mov('LINC02', '01')], [$mov('LINC01')], [$otra])['cruces']) === 1);
    $ok('un borrador se advierte sin detener, y el revisor no lo ve', ($b = $sem([$mov('LINC04', '04')], [$mov('LINC01')], [['estado' => 'borrador', 'altas' => [$mov('LINC02', '01')]] + $otra])) && $b['cruces'][0]['excede'] && !$b['bloquea']
        && !$sem([$mov('LINC04', '04')], [$mov('LINC01')], [['estado' => 'borrador'] + $otra], true)['cruces']);
    $ok('lo cancelado y lo que no procede no cuenta', !$sem([$mov('LINC03', '03', ['dictamen' => 'no_procede'])], [], [['estado' => 'cancelada'] + $otra])['cruces']);
    $ok('sin horario inscrito solo compara las altas', str_contains(implode(Traslapes::semana($pid, 'ICO-F19', '9900009', ['tipo' => 'movimientos', 'altas' => [$mov('LINC03', '03')], 'bajas' => []], [])['avisos']), 'aún no está cargado'));

    echo "Al enviar\n";
    $revisor = Reinscripciones::revisor('ICO');
    $ok('hay revisor local de ICO', $revisor !== null);
    $m = $falla(fn() => Reinscripciones::guardar($uid, $alumno, $periodo, 'ICO', 'movimientos', '', [$mov('LINC03', '03')], [], true));
    $d = Reinscripciones::delAlumno($pid, $uid)['ICO'] ?? [];
    $ok('el servidor no envía y conserva lo capturado', str_contains($m, 'quedó guardada sin enviarse') && ($d['estado'] ?? '') === 'borrador' && ($d['altas'][0]['clave'] ?? '') === 'LINC03');
    Traslapes::guardarMaximos($pid, ['ICO' => '90'], $uid);
    Reinscripciones::guardar($uid, $alumno, $periodo, 'ICO', 'movimientos', '', [$mov('LINC03', '03')], [], true);
    $ok('con 1.5 h permitidas sí se envía', Reinscripciones::delAlumno($pid, $uid)['ICO']['estado'] === 'enviada');
    Traslapes::guardarMaximos($pid, ['ICO' => '0'], $uid);
    $ok('bajar el máximo no altera lo enviado', Reinscripciones::delAlumno($pid, $uid)['ICO']['estado'] === 'enviada');
    Database::ejecutar("DELETE FROM reins_revisores WHERE ambito = 'INGLES'");
    if (Reinscripciones::revisor('INGLES') === null) {
        $m = $falla(fn() => Reinscripciones::guardar($uid, $alumno, $periodo, 'INGLES', 'movimientos', '', [$mov('LMU209', 'G1')], [], true));
        $ok('sin revisor designado también se conserva', str_contains($m, 'revisor') && (Reinscripciones::delAlumno($pid, $uid)['INGLES']['estado'] ?? '') === 'borrador');
    }

    if (!empty($argv[1])) {
        echo "Archivo real\n";
        $t = microtime(true);
        $r = CargaHorarios::grupos($argv[1], 'real.xlsx', $hoy, $periodo, $uid);
        printf("  %d grupos, %d sin horario, %d renglones con error, %.1f s, %d MB. Ejemplos de error: %s\n", $r['grupos'], $r['sin_horario'], count($r['errores']), microtime(true) - $t, memory_get_peak_usage(true) / 1048576, implode('; ', array_slice($r['errores'], 0, 3)));
        $ok('lee el archivo real', $r['grupos'] > 500);
    }
} finally {
    Database::ejecutar('DELETE m FROM reins_movimientos m JOIN reins_solicitudes s ON s.id = m.solicitud_id WHERE s.usuario_id = ?', [$uid]);
    Database::ejecutar('DELETE FROM reins_solicitudes WHERE usuario_id = ?', [$uid]);
    foreach (['reins_grupos', 'reins_horarios', 'reins_cargas', 'reins_traslapes'] as $t) {
        Database::ejecutar("DELETE FROM $t WHERE periodo_id = ?", [$pid]);
    }
    Database::ejecutar('DELETE FROM reins_periodos WHERE id = ?', [$pid]);
    if ($revisorInglesPrevio) {
        Database::ejecutar('REPLACE INTO reins_revisores (ambito, usuario_id, asignado_por) VALUES (?, ?, ?)', [$revisorInglesPrevio['ambito'], $revisorInglesPrevio['usuario_id'], $revisorInglesPrevio['asignado_por']]);
    }
    Database::ejecutar('DELETE FROM usuarios WHERE id = ?', [$uid]);
    array_map('unlink', glob($tmp . '/*') ?: []);
    rmdir($tmp);
}
echo $fallas ? "\n$fallas fallas\n" : "\nTodo bien\n";
exit($fallas ? 1 : 0);
