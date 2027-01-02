<?php
declare(strict_types=1);
/**
 * Asignaturas sugeridas en altas y bajas: carga del historial, seriación, horario, optativas y lo que no se sabe, contra la base LOCAL
 * (docs/REINSCRIPCIONES.md, «Asignaturas sugeridas»). Uso: php tools/prueba_recomendacion.php
 * Usa un periodo y alumnos ficticios sobre el catálogo de Civil 2019, no manda correo y borra todo al terminar.
 */
require dirname(__DIR__) . '/app/bootstrap.php';
\App\Core\App::cargarConfiguracion();

use App\Core\Database;
use App\Core\PadronAlumnos;
use App\Modules\Reinscripciones\Services\CargaHorarios;
use App\Modules\Reinscripciones\Services\Recomendacion;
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
$hoy = date('Y-m-d');
$tmp = tempnam(sys_get_temp_dir(), 'rec');
$cuentas = ['9900011', '9900012', '9900013'];
$cuenta = $cuentas[0];
$plan = 'ICI-F19';
$catalogo = Reinscripciones::catalogo($plan);
$planPrevio = Database::una('SELECT * FROM reins_planes WHERE plan_version = ?', [$plan]);
$hayDatos = array_filter($cuentas, static fn($c) => Database::valor('SELECT 1 FROM reins_historial WHERE cuenta_indice = ?', [PadronAlumnos::indice($c)]));
if ($hayDatos || !$catalogo) {
    exit("Falta el catálogo de $plan o las cuentas ficticias ya tienen historial: no se hizo nada.\n");
}
Database::ejecutar("INSERT INTO reins_periodos (clave, inicio, fin, activo) VALUES ('2099B', ?, ?, 0)", [$hoy, $hoy]);
$pid = (int) Database::valor("SELECT id FROM reins_periodos WHERE clave = '2099B'");
$periodo = ['id' => $pid, 'clave' => '2099B'];
$cab = "cuenta,plan_version,periodo_inicio,estado,clave,nombre,bloque,caracter,creditos,nucleo,periodo_ideal,periodo_evaluacion,evaluacion,calificacion\n";
$csv = static function (string $cta, array $estados, string $extra = '') use ($catalogo, $plan): string {
    $t = '';
    foreach ($catalogo as $c => $u) {
        $t .= implode(',', [$cta, $plan, '2098A', $estados[$c] ?? 'Pendiente', $c, '"' . $u['nombre'] . '"', '01', $u['caracter'], '7', $u['nucleo'], $u['periodo_ideal'], '2099A', 'ORD', '9.7']) . "\n";
    }
    return $t . $extra;
};
$cargar = static function (string $t, string $nombre = 'historial.csv') use ($tmp, $cab, $hoy): array {
    file_put_contents($tmp, "\xEF\xBB\xBF" . $cab . $t);
    return CargaHorarios::historial($tmp, $nombre, $hoy);
};
$para = static function (array $altas = [], array $otras = [], bool $rev = false, string $tipo = 'movimientos', string $ambito = 'ICI', string $cta = '9900011') use ($periodo, $pid, $plan): ?array {
    $propia = ['tipo' => $tipo, 'altas' => array_map(static fn($c) => ['clave' => $c[0], 'nombre' => $c[0], 'grupo' => $c[1] ?? ''], $altas), 'bajas' => []];
    return Recomendacion::para($periodo, $plan, $cta, $ambito, $propia, $otras, Traslapes::semana($pid, $plan, $cta, $propia, $otras, $rev), $rev);
};
$claves = static fn(array $l): array => array_column($l, 'clave');
$motivo = static fn(array $r, string $c): string => array_column($r['despues'], 'impide', 'clave')[$c] ?? '';
$grupo = static fn(string $c, string $g, int $d, int $i, int $f) => Database::ejecutar('INSERT INTO reins_grupos (periodo_id, clave, grupo, dia, inicio, fin) VALUES (?, ?, ?, ?, ?, ?)', [$pid, $c, $g, $d, $i, $f]);
try {
    echo "Carga del historial\n";
    $ok('sin historial no hay sugerencias', $para() === null);
    $base = ['LINC02' => 'Aprobada', 'LINC12' => 'Aprobada', 'LINC03' => 'Reprobada', 'LMEC02' => 'Inscrita'];
    $r = $cargar($csv($cuenta, $base) . $csv('9900012', [], "9900012,$plan,2098A,Rara,LINC02,X,01,OBL,7,B,1,,,10\n"), 'historial_2099A.csv');
    $ok('carga al completo y deja fuera al que trae un renglón malo', $r['alumnos'] === 1 && count($r['errores']) === 1 && Recomendacion::historial('9900012', $plan) === null);
    $h = Recomendacion::historial($cuenta, $plan);
    $fila = Database::una('SELECT * FROM reins_historial WHERE cuenta_indice = ?', [PadronAlumnos::indice($cuenta)]);
    $ok('ni calificación, ni tipo de evaluación, ni periodo en que se evaluó', !preg_match('/9\.7|ORD|2099A/', json_encode($h)) && !str_contains(implode($r['errores']), '9.7'));
    $ok('nada queda en claro', !str_contains(json_encode($fila), $cuenta) && !str_contains(json_encode($fila), 'LINC02'));
    $ok('rechaza fecha futura, otra extensión y columnas incompletas', $falla(fn() => CargaHorarios::historial($tmp, 'h.csv', '2999-01-01')) !== '' && $falla(fn() => CargaHorarios::historial($tmp, 'h.xlsx', $hoy)) !== ''
        && str_contains($falla(function () use ($tmp, $hoy) { file_put_contents($tmp, "cuenta,estado\n1,2\n"); CargaHorarios::historial($tmp, 'h.csv', $hoy); }), 'plan_version'));
    $cargar($csv('9900013', ['LINC02' => 'Aprobada'], "9900013,$plan,2098A,Reprobada,LINC02,X,01,OBL,7,B,1,,,5\n"));
    $ok('repetida: vale la más avanzada, y otra carga no borra a los demás', Recomendacion::historial('9900013', $plan)['ua']['LINC02'][0] === 'A' && Recomendacion::historial($cuenta, $plan) !== null);

    echo "Orden y seriación\n";
    $ok('semestre que cursaría', Recomendacion::semestre('2024B', '2027A') === 6 && Recomendacion::semestre('2027A', '2027A') === 1 && Recomendacion::semestre('', '2027A') === null);
    $r = $para();
    $s = $claves($r['sugeridas']);
    $ordenes = array_column($r['sugeridas'], 'orden');
    $ord = $ordenes;
    sort($ord);
    $ok('reprobada primero, luego atrasadas y luego las que siguen', $s[0] === 'LINC03' && $ordenes === $ord && array_values(array_unique($ord)) === [1, 2, 3]);
    $ok('de las que siguen, solo un periodo', count(array_unique(array_column(array_filter($r['sugeridas'], fn($c) => $c['orden'] === 3), 'ideal'))) === 1);
    $ok('la seriación cumplida se sugiere (Álgebra lineal)', in_array('LINC01', $s, true));
    $ok('la no cumplida dice qué falta (Cálculo II y Ecuaciones)', !in_array('LINC04', $s, true) && str_contains($motivo($r, 'LINC04'), 'CALCULO I') && $motivo($r, 'LINC07') !== '');
    $ok('antecedente en curso todavía no cuenta (Dinámica)', str_contains($motivo($r, 'LICI06'), '(en curso)'));
    $ok('lo aprobado y lo inscrito no se sugiere', !array_intersect(['LINC02', 'LINC12', 'LMEC02'], $s) && str_contains(implode($r['en_curso']), 'LMEC02'));
    $ok('sin grupos cargados se sabe que no se comprobó el horario', $r['grupos'] === false);
    $ok('baja temporal: no aparece', $para([], [], false, 'baja_temporal') === null);
    $ok('en Inglés solo salen las de Inglés', !array_diff($claves($para([], [], false, 'movimientos', 'INGLES')['sugeridas']), array_keys(Reinscripciones::catalogo('INGLES'))));

    echo "Lo que ya pidió\n";
    $ok('no repite un alta de esta solicitud', !in_array('LINC01', $claves($para([['LINC01']])['sugeridas']), true));
    $otra = ['estado' => 'borrador', 'tipo' => 'movimientos', 'altas' => [['clave' => 'LINC01', 'nombre' => 'X', 'grupo' => '']], 'bajas' => []];
    $ok('ni de otra; el revisor no se entera del borrador', !in_array('LINC01', $claves($para([], [$otra])['sugeridas']), true) && in_array('LINC01', $claves($para([], [$otra], true)['sugeridas']), true));

    echo "Optativas y planes sin confirmar\n";
    Database::ejecutar('REPLACE INTO reins_planes (plan_version, seriacion_completa, optativas) VALUES (?, 1, NULL)', [$plan]);
    $r = $para();
    $opt = array_keys(array_filter($catalogo, static fn($u) => $u['caracter'] === 'OPT'));
    $ok('van aparte y sin número mientras no se confirme', $r['seriacion'] && $r['optativas']['faltan'] === null && !array_intersect($opt, $claves($r['sugeridas']), $claves($r['despues'])));
    $ok('no se listan antes de su periodo', $r['optativas']['lista'] === []);
    Database::ejecutar('REPLACE INTO reins_planes (plan_version, seriacion_completa, optativas) VALUES (?, 1, 2)', [$plan]);
    $ok('confirmado, dice cuántas faltan', $para()['optativas']['faltan'] === 2);
    $cargar($csv($cuenta, $base + [$opt[0] => 'Aprobada', $opt[1] => 'Inscrita']));
    $ok('las acreditadas y en curso descuentan', $para()['optativas'] === ['acreditadas' => 1, 'en_curso' => 1, 'faltan' => 0, 'lista' => []]);
    Database::ejecutar('DELETE FROM reins_planes WHERE plan_version = ?', [$plan]);
    $r = $para();
    $ok('sin confirmar el plan, lo dice', $r['seriacion'] === false && $r['optativas']['faltan'] === null);

    echo "Horario\n";
    $grupo('LINC03', '01', 1, 540, 660);
    $grupo('LINC03', '02', 2, 540, 660);
    $grupo('LINC01', '01', 1, 600, 720);
    $grupo('LINC08', '05', 0, 0, 0);
    Database::ejecutar("INSERT INTO reins_cargas (periodo_id, tipo, fecha_dato, registros, cargado_en) VALUES (?, 'grupos', ?, 4, NOW())", [$pid, $hoy]);
    $r = $para();
    $x = array_column($r['sugeridas'], null, 'clave');
    $ok('dice en qué grupos cabe', count($x['LINC03']['grupos']) === 2 && count($x['LINC01']['grupos']) === 1);
    $ok('grupo sin horario: se sugiere diciendo que no se comprobó', str_contains($x['LINC08']['nota'] ?? '', 'no se pudo comprobar'));
    $ok('sin grupo en la oferta no se sugiere', str_contains(implode(array_column($r['despues'], 'impide')), 'No tiene grupo'));
    $r = $para([['LINC03', '01']]);
    $ok('la que no cabe con lo ya pedido deja de sugerirse', str_contains($motivo($r, 'LINC01'), 'cabe en la semana'));
    Traslapes::guardarMaximos($pid, ['ICI' => '60'], 1);
    $x = array_column($para([['LINC03', '01']])['sugeridas'], null, 'clave');
    $ok('dentro del traslape permitido sí cabe y lo dice', str_contains($x['LINC01']['grupos'][0] ?? '', 'se cruza 1 h, permitido'));
    Traslapes::ponerHorario($pid, $cuenta, [['clave' => 'LINC01', 'nombre' => 'ALGEBRA LINEAL', 'grupo' => '01', 'bloques' => [[1, 600, 720]]]], $hoy);
    $ok('lo ya inscrito en el periodo no se sugiere', !in_array('LINC01', $claves($para()['sugeridas']), true));
} finally {
    Database::ejecutar('DELETE FROM reins_planes WHERE plan_version = ?', [$plan]);
    if ($planPrevio) {
        Database::ejecutar('INSERT INTO reins_planes (plan_version, seriacion_completa, optativas) VALUES (?, ?, ?)', [$planPrevio['plan_version'], $planPrevio['seriacion_completa'], $planPrevio['optativas']]);
    }
    foreach ($cuentas as $c) {
        Database::ejecutar('DELETE FROM reins_historial WHERE cuenta_indice = ?', [PadronAlumnos::indice($c)]);
    }
    foreach (['reins_grupos', 'reins_horarios', 'reins_cargas', 'reins_traslapes'] as $t) {
        Database::ejecutar("DELETE FROM $t WHERE periodo_id = ?", [$pid]);
    }
    Database::ejecutar('DELETE FROM reins_periodos WHERE id = ?', [$pid]);
    unlink($tmp);
}
echo $fallas ? "\n$fallas fallas\n" : "\nTodo bien\n";
exit($fallas ? 1 : 0);
