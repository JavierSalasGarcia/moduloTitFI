<?php
declare(strict_types=1);
/** Prueba del lector del reporte de asistencia de Teams con personas ficticias: inglés y español, tabulador, coma y punto y coma, UTF-8 y UTF-16. No usa la base. Uso: php tools/prueba_reporte_teams.php */
require __DIR__ . '/../app/bootstrap.php';
use App\Modules\Grupos\Services\ReporteTeams;

$en = "1. Summary\nMeeting title\tClase de prueba\nAttended participants\t4\nStart time\t12/14/26, 12:57:14 PM\nEnd time\t12/14/26, 2:30:10 PM\nMeeting duration\t1h 32m 56s\nAverage attendance time\t1h\n\n"
    . "2. Participants\nName\tFirst Join\tLast Leave\tIn-Meeting Duration\tEmail\tParticipant ID (UPN)\tRole\n"
    . "Docente Ejemplo\t12/14/26, 12:57:14 PM\t12/14/26, 2:30:10 PM\t1h 32m 56s\tdocente.ejemplo@uaemex.mx\tdocente.ejemplo@uaemex.mx\tOrganizer\n"
    . "Ana Ñandú, Ejemplo\t12/14/26, 1:00:00 PM\t12/14/26, 2:00:00 PM\t1h 20m 28s\tana.ejemplo@alumno.uaemex.mx\tana.ejemplo@alumno.uaemex.mx\tPresenter\n"
    . "Beto Ejemplo\t12/14/26, 1:00:00 PM\t12/14/26, 1:30:00 PM\t30m\tbeto.ejemplo@alumno.uaemex.mx\tbeto.ejemplo@alumno.uaemex.mx\tAttendee\n"
    . "Caro Ejemplo\t12/14/26, 1:00:00 PM\t12/14/26, 1:00:30 PM\t30s\tcaro.ejemplo@alumno.uaemex.mx\tcaro.ejemplo@alumno.uaemex.mx\tAttendee\n\n"
    . "3. In-Meeting Activities\nName\tJoin Time\tLeave Time\tDuration\tEmail\tRole\nCaro Ejemplo\t12/14/26, 1:00:00 PM\t12/14/26, 1:00:30 PM\t30s\tcaro.ejemplo@alumno.uaemex.mx\tAttendee\n";
$es = "1. Resumen\nTítulo de la reunión\tClase de prueba\nParticipantes que asistieron\t4\nHora de inicio\t14/12/26, 12:57:14\nHora de finalización\t14/12/26, 14:30:10\nDuración de la reunión\t1 h 32 min 56 s\nTiempo medio de asistencia\t1 h\n\n"
    . "2. Participantes\nNombre\tPrimera unión\tÚltima salida\tDuración en la reunión\tCorreo electrónico\tId. de participante (UPN)\tRol\n"
    . "Docente Ejemplo\t14/12/26, 12:57:14\t14/12/26, 14:30:10\t1 h 32 min 56 s\tdocente.ejemplo@uaemex.mx\tdocente.ejemplo@uaemex.mx\tOrganizador\n"
    . "Ana Ñandú, Ejemplo\t14/12/26, 13:00:00\t14/12/26, 14:00:00\t1 h 20 min 28 s\tana.ejemplo@alumno.uaemex.mx\tana.ejemplo@alumno.uaemex.mx\tModerador\n"
    . "Beto Ejemplo\t14/12/26, 13:00:00\t14/12/26, 13:30:00\t30 min\tbeto.ejemplo@alumno.uaemex.mx\tbeto.ejemplo@alumno.uaemex.mx\tAsistente\n"
    . "Caro Ejemplo\t14/12/26, 13:00:00\t14/12/26, 13:00:30\t30 s\tcaro.ejemplo@alumno.uaemex.mx\tcaro.ejemplo@alumno.uaemex.mx\tAsistente\n";
$cambia = static function (string $t, string $sep): string {
    return implode("\n", array_map(static fn(string $l): string => implode($sep, array_map(static fn(string $c): string => strpbrk($c, ',;"') !== false ? '"' . $c . '"' : $c, explode("\t", $l))), explode("\n", $t)));
};
$casos = ['inglés' => $en, 'inglés con BOM' => "\xEF\xBB\xBF" . $en, 'inglés UTF-16' => "\xFF\xFE" . mb_convert_encoding($en, 'UTF-16LE', 'UTF-8'), 'inglés con comas' => $cambia($en, ','), 'inglés CRLF' => str_replace("\n", "\r\n", $en),
    'español' => $es, 'español UTF-16' => "\xFF\xFE" . mb_convert_encoding($es, 'UTF-16LE', 'UTF-8'), 'español con punto y coma' => $cambia($es, ';')];
$mal = 0;
$ok = static function (string $n, bool $v, mixed $x = '') use (&$mal): void { $mal += $v ? 0 : 1; echo ($v ? 'ok    ' : 'FALLA ') . $n . ($v ? '' : ' → ' . json_encode($x, JSON_UNESCAPED_UNICODE)) . PHP_EOL; };
foreach ($casos as $n => $t) {
    try {
        $r = ReporteTeams::leer($t, false);
        $p = array_column($r['personas'], null, 'nombre');
        $ok($n, $r['fecha'] === '2026-12-14' && substr($r['hora'], 0, 5) === '12:57' && (int) $r['promedio'] === 3600 && (float) $r['minimo'] === 1800.0 && count($p) === 4
            && $p['Docente Ejemplo']['organiza'] && !$p['Beto Ejemplo']['organiza'] && $p['Ana Ñandú, Ejemplo']['segundos'] === 4828 && $p['Beto Ejemplo']['segundos'] === 1800 && $p['Caro Ejemplo']['segundos'] === 30
            && in_array('ana.ejemplo@alumno.uaemex.mx', $p['Ana Ñandú, Ejemplo']['correos'], true), $r);
    } catch (Throwable $e) { $ok($n, false, $e->getMessage()); }
}
$r = ReporteTeams::leer(preg_replace('/Average attendance time.*\n/', '', $en), false);
$ok('sin promedio: se calcula', $r['calculado'] && $r['promedio'] > 0, $r);
try { ReporteTeams::leer("Nombre,Edad\nAna,3\n", false); $ok('archivo ajeno', false); } catch (InvalidArgumentException $e) { $ok('archivo ajeno se rechaza', true); }
exit($mal ? 1 : 0);
