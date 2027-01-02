<?php
declare(strict_types=1);
/**
 * «Ya lo hice» de los oficios por lote, contra la base LOCAL y un servidor local ya abierto (docs/OFICIOS.md).
 * Uso: php tools/prueba_confirmacion_oficios.php http://localhost:8090     Crea dos oficios de prueba y los borra al terminar.
 */
require dirname(__DIR__) . '/app/bootstrap.php';
\App\Core\App::cargarConfiguracion();

use App\Core\Database;
use App\Modules\Oficios\Services\Confirmacion;

$base = rtrim($argv[1] ?? '', '/');
if (!preg_match('#^http://(localhost|127\.0\.0\.1):\d+$#', $base) || !in_array(Database::valor('SELECT @@hostname'), [gethostname()], true)) {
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
$autor = (int) Database::valor('SELECT MIN(id) FROM usuarios');
$nuevo = static fn(string $fecha): int => Database::ejecutar("INSERT INTO ofs_oficios (serie, estado, plantilla, datos, asunto, cuerpo_html, destinatarios, numero_texto, fecha, creado_por)
    VALUES ('subdireccion', 'firmado', 'lote', '{\"lote\":\"prueba-confirmar\"}', 'ASUNTO <PRUEBA>', '<p>x</p>', ?, ?, ?, ?)", [json_encode([['nombre' => 'Dra. Ana Prueba']]), 'PRUEBA/' . $fecha, $fecha, $autor]);   // el folio no se repite
$ultimo = static fn(): int => (int) Database::valor("SELECT MAX(id) FROM ofs_oficios WHERE datos LIKE '%prueba-confirmar%'");   // la auditoría puede cambiar lastInsertId en consola
$nuevo(date('Y-m-d'));
$id = $ultimo();
$nuevo(date('Y-m-d', strtotime('+5 days')));
$futuro = $ultimo();
$ok('se crearon los oficios de prueba', $id > 0 && $futuro > $id);
try {
    $ruta = static fn(int $i): string => 'oficios/confirmar/' . basename(Confirmacion::enlace($i));
    [$c, $t] = $pide($ruta($id));
    $ok('abre sin sesión, con iniciales, sin el nombre y con el botón', $c === 200 && str_contains($t, '<strong>A. P.</strong>') && !str_contains($t, 'Ana') && str_contains($t, 'Ya lo hice') && str_contains($t, 'ASUNTO &lt;PRUEBA&gt;'));
    $ok('recomienda registrarse a quien no ha entrado', str_contains($t, 'Crear mi cuenta'));
    [$c, $t] = $pide('oficios/confirmar/muestra');
    $ok('la página de ejemplo abre y no se envía', $c === 200 && str_contains($t, 'Ejemplo.') && !str_contains($t, 'type="submit"'));
    $ok('abrirla no confirma', Confirmacion::de([$id]) === []);
    $ok('enlace alterado: no encontrado', $pide(substr($ruta($id), 0, -1) . (str_ends_with($ruta($id), '0') ? '1' : '0'))[0] === 404);
    $ok('el enlace de otro no sirve con este número', $pide('oficios/confirmar/' . $futuro . '-' . explode('-', basename(Confirmacion::enlace($id)))[1])[0] === 404);
    $ok('antes de la fecha del oficio no funciona', $pide($ruta($futuro))[0] === 404);
    $pide($ruta($id), ['_csrf' => 'x']);
    $ok('sin el código del formulario no confirma', Confirmacion::de([$id]) === []);
    preg_match('/name="_csrf" value="(\w+)"/', $pide($ruta($id))[1], $m);
    [$c, $t] = $pide($ruta($id), ['_csrf' => $m[1] ?? '']);
    $ok('el botón confirma y lo dice', $c === 200 && str_contains($t, 'Ya quedó registrado') && count(Confirmacion::de([$id])) === 1);
    $pide($ruta($id), ['_csrf' => $m[1] ?? '']);
    $ok('dos veces cuenta una', (int) Database::valor("SELECT COUNT(*) FROM ofs_historial WHERE oficio_id = ? AND accion = 'confirmado'", [$id]) === 1);
    $ok('se puede retirar a mano', Confirmacion::poner($id, false, 'prueba') && Confirmacion::de([$id]) === []);
} finally {
    Database::ejecutar('DELETE FROM ofs_oficios WHERE id IN (?, ?)', [$id, $futuro]);
    @unlink($galletas);
}
echo $fallas ? "\n$fallas fallas.\n" : "\nTodo bien.\n";
exit($fallas ? 1 : 0);
