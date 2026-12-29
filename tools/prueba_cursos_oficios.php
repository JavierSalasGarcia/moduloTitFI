<?php
declare(strict_types=1);
/**
 * Recibido y elección de cursos de los oficios por lote, contra la base LOCAL y un servidor local ya abierto (docs/OFICIOS.md).
 * Uso: php tools/prueba_cursos_oficios.php http://localhost:8090     Crea un oficio y una notificación de prueba y los borra al terminar. No manda correo.
 */
require dirname(__DIR__) . '/app/bootstrap.php';
\App\Core\App::cargarConfiguracion();

use App\Core\Database;
use App\Modules\Oficios\Services\Confirmacion;
use App\Modules\Oficios\Services\Cursos;
use App\Modules\Oficios\Services\Destinatarios;

$base = rtrim($argv[1] ?? '', '/');
if (!preg_match('#^http://(localhost|127\.0\.0\.1):\d+$#', $base) || Database::valor('SELECT @@hostname') !== gethostname()) {
    exit("Solo corre en local: indica http://localhost:PUERTO y usa la base de esta computadora.\n");
}
$fallas = 0;
$ok = static function (string $que, bool $cumple) use (&$fallas): void {
    $fallas += (int) !$cumple;
    echo ($cumple ? '  ok   ' : '  MAL  ') . $que . "\n";
};
$galletas = tempnam(sys_get_temp_dir(), 'g');
$pide = static function (string $ruta, ?array $post = null) use ($base, $galletas): array {
    $c = curl_init($base . '/' . $ruta);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_COOKIEJAR => $galletas, CURLOPT_COOKIEFILE => $galletas]);
    if ($post !== null) {
        curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $t = (string) curl_exec($c);
    $codigo = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    unset($c);
    return [$codigo, $t];
};
$curso = static fn(string $k, string $linea, string $ini, array $ses = []): array => ['clave' => $k, 'titulo' => 'Curso ' . $k . ', prueba', 'linea' => $linea, 'modalidad' => 'En línea', 'inicio' => $ini, 'fin' => '2027-06-25', 'horario' => 'Mayormente asíncrono', 'sesiones' => $ses];
$datos = ['lote' => 'prueba-cursos', 'inscripcion' => 'https://didepa.uaemex.mx/SIGAD/', 'cursos' => [$curso('DIG', 'Digital', '2027-02-10'), $curso('DID', 'Didáctica', '2027-02-11', [['2027-02-11', '09:00', '15:15']]), $curso('DIS', 'Disciplinar', '2027-03-10')]];
$correo = 'prueba.cursos.' . bin2hex(random_bytes(4)) . '@uaemex.mx';
$dest = ['nombre' => 'Dra. Ana Prueba', 'correo_cifrado' => \App\Core\Cifrado::cifrar($correo, (new ReflectionClassConstant(Destinatarios::class, 'CTX_CORREO'))->getValue())];
Database::ejecutar("INSERT INTO ofs_oficios (serie, estado, plantilla, datos, asunto, cuerpo_html, destinatarios, numero_texto, fecha, creado_por)
    VALUES ('subdireccion', 'firmado', 'lote', ?, 'ASUNTO <PRUEBA>', '<p>x</p>', ?, 'PRUEBA/1', ?, ?)", [json_encode($datos), json_encode([$dest]), date('Y-m-d'), (int) Database::valor('SELECT MIN(id) FROM usuarios')]);
$id = (int) Database::valor("SELECT MAX(id) FROM ofs_oficios WHERE datos LIKE '%prueba-cursos%'");
try {
    $r = 'oficios/confirmar/' . basename(Confirmacion::enlace($id));
    [$c, $t] = $pide($r);
    $ok('abre sin sesión con sus cursos, iniciales y sin el nombre', $c === 200 && substr_count($t, 'type="checkbox" name="cursos[]"') === 3 && str_contains($t, 'A. P.') && !str_contains($t, 'Ana') && str_contains($t, 'ASUNTO &lt;PRUEBA&gt;'));
    preg_match('/name="_csrf" value="(\w+)"/', $t, $m);
    $csrf = ['_csrf' => $m[1] ?? ''];
    $ok('abrirla no registra', Confirmacion::de([$id]) === [] && Cursos::elegidos([$id]) === []);
    [$c, $t] = $pide($r, $csrf + ['solo_recibido' => '1']);
    $ok('se puede solo dar por recibido', $c === 200 && str_contains($t, 'Confirmaste de recibido') && isset(Confirmacion::de([$id])[$id]) && Cursos::elegidos([$id]) === []);
    [$c, $t] = $pide($r, $csrf + ['cursos' => ['DIG', 'DID']]);
    $ok('dos de la misma línea: lo explica, conserva lo marcado y no guarda', $c === 422 && str_contains($t, 'role="alert"') && substr_count($t, ' checked') === 2 && Cursos::elegidos([$id]) === []);
    $pide($r, $csrf + ['cursos' => ['DIG', 'OTRO']]);
    $ok('un curso que no es de su oficio no cuenta', Cursos::elegidos([$id]) === []);
    $ok('sin elegir no hay calendario', !str_contains($pide($r . '/calendario')[1], 'BEGIN:VCALENDAR'));
    [$c, $t] = $pide($r, $csrf + ['cursos' => ['DIS', 'DID', 'DIG']]);
    $ok('guarda la elección y ofrece el calendario', $c === 200 && Cursos::elegidos([$id])[$id] === ['DIG', 'DID', 'DIS'] && str_contains($t, 'Agregar a mi calendario') && str_contains($t, 'Falta inscribirte'));
    $pide($r, $csrf + ['cursos' => ['DIG', 'DID', 'DIS']]);
    $ok('guardar lo mismo no se repite', (int) Database::valor("SELECT COUNT(*) FROM ofs_historial WHERE oficio_id = ? AND accion = 'cursos'", [$id]) === 1);
    $ics = $pide($r . '/calendario')[1];
    $ok('calendario: la sesión con hora de México y los demás por día', substr_count($ics, 'BEGIN:VEVENT') === 5 && str_contains($ics, 'DTSTART:20270211T150000Z') && str_contains($ics, 'DTSTART;VALUE=DATE:20270210') && str_contains($ics, 'Curso DIG\\, prueba') && max(array_map('strlen', explode("\r\n", $ics))) <= 75);
    $ok('enlace alterado: no encontrado', $pide(substr($r, 0, -1) . (str_ends_with($r, '0') ? '1' : '0'))[0] === 404);
    $sale = [];
    $manda = static function (string $a, string $x, string $y) use (&$sale): bool { $sale[] = [$a, $x, $y]; return true; };
    Cursos::recordar('2027-02-06', $manda);
    $ok('cuatro días antes no recuerda', $sale === []);
    Cursos::recordar('2027-02-08', $manda);
    $ok('recuerda en un solo aviso los dos que inician, por correo si no tiene cuenta', count($sale) === 1 && $sale[0][0] === $correo && str_contains($sale[0][2], 'Curso DIG') && str_contains($sale[0][2], 'Curso DID') && !str_contains($sale[0][2], 'Curso DIS'));
    $ok('también queda en su bandeja', (int) Database::valor('SELECT COUNT(*) FROM notificaciones WHERE email = ?', [$correo]) === 1);
    Cursos::recordar('2027-02-09', $manda);
    $ok('no lo repite', count($sale) === 1);
    Cursos::recordar('2027-03-08', static fn(): bool => false);
    Cursos::recordar('2027-03-09', $manda);
    $ok('si falló, lo intenta al día siguiente', count($sale) === 2 && str_contains($sale[1][2], 'Curso DIS'));
    echo "\n" . $sale[0][1] . "\n" . $sale[0][2] . "\n";
    $aviso = static fn(string $fecha, bool $pide = true): bool => \App\Modules\Oficios\Services\AvisoLote::avisar(['id' => $id, 'serie' => 'subdireccion', 'plantilla' => 'lote', 'estado' => 'firmado', 'numero_texto' => 'PRUEBA/1', 'asunto' => 'A',
        'fecha' => $fecha, 'datos' => json_encode($datos + ($pide ? ['avisar' => true] : [])), 'destinatarios' => json_encode([$dest])]);
    $antes = (int) Database::valor('SELECT COUNT(*) FROM notificaciones WHERE email = ?', [$correo]);
    $ok('la notificación del oficio no sale antes de su fecha ni si el lote no la pide', !$aviso(date('Y-m-d', strtotime('+2 days'))) && !$aviso(date('Y-m-d'), false));
    Database::ejecutar('UPDATE ofs_oficios SET datos = ? WHERE id = ?', [json_encode($datos + ['avisar' => true]), $id]);
    \App\Modules\Oficios\Services\AvisoLote::enviar();
    \App\Modules\Oficios\Services\AvisoLote::enviar();
    $ok('sale una sola vez al llegar la fecha', (int) Database::valor('SELECT COUNT(*) FROM notificaciones WHERE email = ?', [$correo]) === $antes + 1);
    $ok('la página de ejemplo abre y no se envía', ($x = $pide('oficios/confirmar/' . Cursos::MUESTRA)) && $x[0] === 200 && str_contains($x[1], 'Ejemplo.') && !str_contains($x[1], 'type="submit"'));
} finally {
    Database::ejecutar('DELETE FROM ofs_historial WHERE oficio_id = ?', [$id]);
    Database::ejecutar('DELETE FROM ofs_oficios WHERE id = ?', [$id]);
    Database::ejecutar('DELETE FROM notificaciones WHERE email = ?', [$correo]);
    @unlink($galletas);
}
echo $fallas ? "\n$fallas fallas.\n" : "\nTodo bien.\n";
exit($fallas ? 1 : 0);
