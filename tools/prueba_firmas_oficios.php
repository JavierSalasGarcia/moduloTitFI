<?php
declare(strict_types=1);
/**
 * Quién firma los oficios de la Subdirección, segunda firma, lugar de cada firma, folios de la Dirección y series de comisiones y constancias, contra la base LOCAL (docs/OFICIOS.md).
 * Uso: php tools/prueba_firmas_oficios.php [carpeta donde dejar los PDF]
 * Crea personas y oficios ficticios, no manda correo y borra todo al terminar (también regresa los contadores).
 */
require dirname(__DIR__) . '/app/bootstrap.php';
\App\Core\App::cargarConfiguracion();

use App\Core\Database;
use App\Modules\Oficios\OficiosAccess;
use App\Modules\Oficios\Services\Areas;
use App\Modules\Oficios\Services\FirmaAutografa;
use App\Modules\Oficios\Services\Firmas;
use App\Modules\Oficios\Services\OficiosSub;
use App\Modules\Titulacion\Services\NumeroOficio;

if (PHP_SAPI !== 'cli' || !\App\Core\App::config('app.debug') || Database::valor('SELECT @@hostname') !== gethostname()) {
    exit("Solo corre en local, con app.debug y la base de esta computadora.\n");
}
$carpeta = rtrim($argv[1] ?? '', '/\\');
$fallas = 0;
$ok = static function (string $que, bool $cumple) use (&$fallas): void {
    $fallas += (int) !$cumple;
    echo ($cumple ? '  ok   ' : '  MAL  ') . $que . "\n";
};
$falla = static function (callable $f): string {
    try {
        $f();
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
    return '';
};
\App\Core\AccessControl::ready();   // su primera consulta borra el último id insertado
$contadores = Database::todas('SELECT * FROM tit_oficio_series');
$titulares = array_column(Database::todas("SELECT r.id FROM departamento_responsables r JOIN departamentos d ON d.id = r.departamento_id WHERE r.activo = 1 AND r.cargo = 'titular'
    AND d.clave IN ('subdireccion_academica', 'direccion', 'coordinacion_de_estudios_avanzados', 'departamento_de_servicios_escolares')"), 'id');
$activar = static function (int $v) use ($titulares): void {   // los titulares de la base local se apartan mientras corre la prueba
    foreach ($titulares as $i) {
        Database::ejecutar('UPDATE departamento_responsables SET activo = ? WHERE id = ?', [$v, $i]);
    }
};
$activar(0);
$marca = bin2hex(random_bytes(3));
$personas = [];
foreach (['sub' => ['Carlos Prueba Uno', 'masculino', 'subdireccion_academica', 'titular'], 'asi' => ['Ana Prueba Dos', 'femenino', 'subdireccion_academica', 'asistente'],
    'dir' => ['Roberto Alejandro Prueba Martínez', 'masculino', 'direccion', 'titular'], 'cea' => ['Laura Prueba Hernández', 'femenino', 'coordinacion_de_estudios_avanzados', 'titular'],
    'otro' => ['Pedro Prueba Ajeno', 'masculino', 'departamento_de_servicios_escolares', 'titular']] as $k => [$n, $g, $d, $c]) {
    $depto = (int) Database::valor('SELECT id FROM departamentos WHERE clave = ?', [$d]);
    $id = (int) Database::ejecutar("INSERT INTO usuarios (nombre, grado, genero, email, password_hash, departamento_id, rol, activo) VALUES (?, 'Doctorado', ?, ?, 'x', ?, 'operativo', 1)", [$n, $g, "prueba.$k.$marca@uaemex.mx", $depto]);
    Database::ejecutar('INSERT INTO departamento_responsables (departamento_id, usuario_id, cargo, fecha_inicio, activo) VALUES (?, ?, ?, CURDATE(), 1)', [$depto, $id, $c]);
    $personas[$k] = $id;
}
$soy = static function (string $k) use ($personas): void {
    $_SESSION['usuario'] = \App\Core\Puestos::aplicar(Database::una('SELECT u.*, d.clave AS depto_clave FROM usuarios u JOIN departamentos d ON d.id = u.departamento_id WHERE u.id = ?', [$personas[$k]]));
};
$img = imagecreatetruecolor(500, 180);
imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
imagesetthickness($img, 5);
for ($x = 20; $x < 470; $x += 10) {
    imageline($img, $x, (int) (90 + 60 * sin($x / 25)), $x + 10, (int) (90 + 60 * sin(($x + 10) / 25)), imagecolorallocate($img, 10, 10, 10));
}
ob_start();
imagepng($img);
$trazo = FirmaAutografa::limpiarTrazo((string) ob_get_clean());
$ids = [];
$nuevo = static function (string $modo, bool $consejos = false, ?string $tipo = null) use (&$ids, $marca): int {
    $id = OficiosSub::guardar(null, 'Oficio de prueba ' . $marca, '<p>Texto de prueba del oficio.</p>', ['nombre' => 'Dra. Persona Externa', 'cargo' => 'Otra institución', 'correo' => '']);
    Firmas::elegir($id, $modo, $consejos, $tipo);
    return $ids[] = $id;
};
$pdf = static function (string $n, string $b) use ($carpeta): void {
    if ($carpeta !== '') {
        file_put_contents($carpeta . '/' . $n . '.pdf', $b);
    }
};
try {
    $dir = '';
    foreach (Areas::todas() as $s => $a) {
        $dir = $a['clave'] === 'direccion' ? $s : $dir;
    }
    Database::ejecutar('DELETE FROM tit_oficio_series WHERE serie = ?', [$dir]);
    $anio = (int) date('Y');
    $uno = 100;
    while (NumeroOficio::usado("FI/DIR/$uno/$anio")) {
        $uno++;
    }
    $soy('asi');
    $ok('la asistente ve las cinco opciones', count(Firmas::opciones()) === 5);

    // Solo la Dirección
    $a = $nuevo('direccion', true);
    $o = OficiosSub::obtener($a);
    $ok('solo la Dirección: serie de la Dirección y la asistente lo sigue editando', $o['serie'] === $dir && OficiosAccess::puedeRedactarOficio($o) && in_array($a, array_map('intval', array_column(OficiosSub::lista(), 'id')), true));
    $ok('firma como Presidente de los H. H. Consejos', Firmas::firmantes($o)[0]['cargo'][0] === 'PRESIDENTE DE LOS H. H. CONSEJOS ACADÉMICO Y DE GOBIERNO');
    $o = OficiosSub::enviarAFirma($a);
    $ok('el folio de la Dirección empieza en 100: ' . $o['numero_texto'], $o['numero_texto'] === "FI/DIR/$uno/$anio");
    $soy('sub');
    $ok('no aparece en «Por firmar» del Subdirector', !in_array($a, array_map('intval', array_column(OficiosSub::enFirma(), 'id')), true) && !OficiosAccess::puedeFirmarOficio($o));
    $soy('dir');
    $ok('aparece en «Por firmar» del Director', in_array($a, array_map('intval', array_column(OficiosSub::enFirma(), 'id')), true) && OficiosAccess::puedeFirmarOficio($o));
    $pdf('solo_director', OficiosSub::pdfAutografa($o, $trazo));
    $soy('asi');
    $ok('con número ya no cambia de serie', str_contains($falla(static fn() => Firmas::elegir($a, 'subdireccion', false)), 'ya tiene el número') && OficiosSub::obtener($a)['serie'] === $dir);
    OficiosSub::cancelar($a, 'prueba');
    $ok('un número cancelado no se repite', OficiosSub::enviarAFirma($b = $nuevo('direccion_avanzados'))['numero_texto'] === 'FI/DIR/' . ($uno + 1) . "/$anio");

    // Subdirección y Dirección
    $soy('asi');
    $c = $nuevo('subdireccion_direccion', true);
    $o = OficiosSub::enviarAFirma($c);
    $ok('dos firmas: folio de la Subdirección', str_starts_with((string) $o['numero_texto'], 'ACAD/FI/'));
    $soy('dir');
    $ok('el Director lo puede ver, pero todavía no firmar ni editar', OficiosAccess::puedeVerOficio($o) && !OficiosAccess::puedeFirmarOficio($o) && !OficiosAccess::puedeRedactarOficio($o));
    $ok('todavía no está en su «Por firmar»', !in_array($c, array_map('intval', array_column(OficiosSub::enFirma(), 'id')), true));
    $soy('sub');
    $ok('primero le toca al Subdirector', OficiosAccess::puedeFirmarOficio($o));
    Firmas::primera($o, $trazo);
    $o = OficiosSub::obtener($c);
    $ok('después de la primera firma sigue en firma y ya no le toca', $o['estado'] === 'en_firma' && Firmas::turno($o) === 2 && !OficiosAccess::puedeFirmarOficio($o));
    $ok('no se puede dar dos veces la primera firma', $falla(static fn() => Firmas::primera($o, $trazo)) !== '');
    $soy('otro');
    $ok('otra área no lo ve', !OficiosAccess::puedeVerOficio($o) && OficiosSub::enFirma() === []);
    $soy('dir');
    $ok('ahora le toca al Director', OficiosAccess::puedeFirmarOficio($o) && in_array($c, array_map('intval', array_column(OficiosSub::enFirma(), 'id')), true) && in_array($c, array_map('intval', array_column(OficiosSub::lista(), 'id')), true));
    $b2 = OficiosSub::pdfAutografa($o, $trazo);
    $pdf('dos_firmas', $b2);
    $ok('arma el PDF con las dos firmas', str_starts_with($b2, '%PDF'));
    $soy('asi');
    OficiosSub::guardar($c, 'Oficio corregido ' . $marca, '<p>Otro texto.</p>', ['nombre' => 'Dra. Persona Externa', 'cargo' => '', 'correo' => '']);
    $d = OficiosSub::obtener($c);
    $ok('si se edita, la primera firma queda sin efecto y conserva número y firmantes', $d['estado'] === 'borrador' && Firmas::turno($d) === 1 && Firmas::segunda($d) === $dir && $d['numero_texto'] === $o['numero_texto'] && (int) Database::valor('SELECT COUNT(*) FROM ofs_trazos WHERE oficio_id = ?', [$c]) === 0);
    OficiosSub::enviarAFirma($c);
    $soy('sub');
    Firmas::primera(OficiosSub::obtener($c), $trazo);
    $soy('dir');
    OficiosSub::devolver($c, 'Corregir el nombre');
    $ok('si el Director lo devuelve, se firma de nuevo desde el principio', Firmas::turno(OficiosSub::obtener($c)) === 1);

    // Comisiones y constancias: serie propia, sin repetir el número aunque coincida con el de ACAD/FI
    $soy('asi');
    foreach (['comision' => ['sa_com', 'SA/COM/'], 'constancia' => ['sa_const', 'SA/CONST/']] as $tipo => [$serie, $pre]) {
        Database::ejecutar('DELETE FROM tit_oficio_series WHERE serie = ?', [$serie]);
        $acad = NumeroOficio::siguiente('subdireccion');
        $n = NumeroOficio::siguiente($serie);
        $x = OficiosSub::enviarAFirma($i1 = $nuevo('subdireccion_direccion', true, $tipo));
        $ok("$tipo: folio " . $x['numero_texto'] . ' y serie de firma de la Subdirección', $x['numero_texto'] === $pre . sprintf('%03d', $n) . "/$anio" && $x['serie'] === 'subdireccion' && NumeroOficio::siguiente('subdireccion') === $acad);
        $ok("$tipo: con número no cambia de tipo", str_contains($falla(static fn() => Firmas::elegir($i1, 'subdireccion', false, 'oficio')), 'Ya tiene el número') && array_keys(Firmas::tipos($x)) === [$tipo]);
        OficiosSub::cancelar($i1, 'prueba');
        $ok("$tipo: el número cancelado no se reutiliza", (int) OficiosSub::enviarAFirma($nuevo('subdireccion', false, $tipo))['numero'] === $n + 1);
    }
    $ok('comisión que firma primero el Director: folio FI/DIR', str_starts_with((string) OficiosSub::enviarAFirma($nuevo('direccion', true, 'comision'))['numero_texto'], 'FI/DIR/'));
    $mismo = OficiosSub::enviarAFirma($nuevo('subdireccion'));
    NumeroOficio::adelantar('sa_com', $anio, (int) $mismo['numero'] - 1);
    $ok('el mismo número puede existir en ACAD/FI y en SA/COM', (int) OficiosSub::enviarAFirma($nuevo('subdireccion', false, 'comision'))['numero'] >= (int) $mismo['numero']);
    $ok('si se edita sin indicar el tipo, se conserva', (static function () use ($nuevo): bool {
        $i = $nuevo('subdireccion', false, 'constancia');
        Firmas::elegir($i, 'subdireccion_direccion', true);
        return Firmas::tipo(OficiosSub::obtener($i)) === 'constancia';
    })());

    // Lugar de cada firma
    $l = $nuevo('subdireccion_direccion', true, 'comision');
    $o = OficiosSub::enviarAFirma($l);
    $marcas = null;
    OficiosSub::pdf($o, true, null, $marcas);
    $auto = [OficiosSub::cajaFirma($o, $marcas, 1), OficiosSub::cajaFirma($o, $marcas, 2)];
    $caja = ['p' => 0, 'x' => 380.0, 'y' => 250.0, 'w' => 150.0, 'h' => 60.0];
    $soy('asi');
    $ok('quien redacta no coloca firmas ajenas', Firmas::mueve($o) === [] && Firmas::mueve(OficiosSub::obtener($nuevo('subdireccion_avanzados'))) === []);
    $ok('cada firma ya tiene su lugar por diseño, una al lado de la otra', $auto[0]['p'] === $auto[1]['p'] && $auto[0]['x'] + $auto[0]['w'] <= $auto[1]['x']);
    $ok('si no se encuentra el lugar, no se firma', str_contains($falla(static fn() => OficiosSub::cajaAutomatica(['dos' => true])), 'lugar de la firma'));
    $soy('dir');
    $ok('el Director no mueve nada mientras no le toca', Firmas::mueve($o) === []);
    $soy('sub');
    $ok('el Subdirector mueve solo la suya', Firmas::mueve($o) === [1]);
    Firmas::primera($o, $trazo);
    $o = OficiosSub::obtener($l);
    $ok('ya firmada, no mueve la del Director', Firmas::mueve($o) === []);
    $soy('otro');
    $ok('otra área no mueve nada', Firmas::mueve($o) === []);
    $soy('dir');
    $ok('con otra versión del oficio no guarda', $falla(static fn() => Firmas::guardarLugar($l, 2, $caja, '2000-01-01 00:00:00')) !== '');
    Firmas::guardarLugar($l, 2, $caja, (string) $o['actualizado_en']);
    $o = OficiosSub::obtener($l);
    $ok('en su turno mueve la suya y la primera no cambia', OficiosSub::cajaFirma($o, $marcas, 2) == $caja && OficiosSub::cajaFirma($o, $marcas, 1) === $auto[0]);
    $ok('en el lote, a la segunda persona le toca su propio lugar', OficiosSub::cajaFirma(array_values(array_filter(OficiosSub::enFirma(), static fn(array $f): bool => (int) $f['id'] === $l))[0], $marcas) == $caja);
    $pdf('lugar_movido', OficiosSub::pdfAutografa($o, $trazo));
    Firmas::guardarLugar($l, 2, null, (string) $o['actualizado_en']);
    $o = OficiosSub::obtener($l);
    $ok('puede volver al lugar automático sin perder la primera firma', OficiosSub::cajaFirma($o, $marcas, 2) === $auto[1] && Firmas::turno($o) === 2 && Firmas::tipo($o) === 'comision');
    Firmas::guardarLugar($l, 2, $caja, (string) $o['actualizado_en']);
    $soy('asi');
    OficiosSub::guardar($l, 'Oficio corregido ' . $marca, '<p>Otro texto.</p>', ['nombre' => 'Dra. Persona Externa', 'cargo' => '', 'correo' => '']);
    $o = OficiosSub::obtener($l);
    $ok('al cambiar el texto la firma vuelve a su lugar automático y conserva el tipo', Firmas::lugar($o, 2) === null && Firmas::tipo($o) === 'comision');

    // Firma en lote
    $av = $nuevo('subdireccion_avanzados', true, 'comision');
    $o = OficiosSub::enviarAFirma($av);
    $puede = static function (string $k, ?array $x = null) use ($soy): bool {
        $soy($k);
        return OficiosAccess::puedeFirmarEnLote($x);
    };
    $ok('firman en lote la Subdirección, la Dirección y Estudios Avanzados', $puede('sub') && $puede('dir') && $puede('cea'));
    $ok('nadie más, aunque firme oficios de su área', !$puede('asi') && !$puede('otro'));
    $ok('solo cuando les toca', $puede('sub', $o) && !$puede('cea', $o) && !$puede('dir', $o));
    $soy('sub');
    Firmas::primera($o, $trazo);
    $o = OficiosSub::obtener($av);
    $ok('Estudios Avanzados, en segundo turno y en su lugar de diseño', $puede('cea', $o) && !$puede('sub', $o) && Firmas::lugar($o, 2) === null);
    $soy('cea');
    $pdf('avanzados_lote', OficiosSub::pdfAutografa($o, $trazo));

    // Oficio normal
    $soy('sub');
    $e = $nuevo('subdireccion');
    $o = OficiosSub::obtener($e);
    $ok('sin elegir nada, todo queda como antes', $o['datos'] === null && Firmas::firmantes($o)[0]['cargo'][0] === 'SUBDIRECTOR ACADÉMICO' && Firmas::modo($o) === 'subdireccion');
    $pdf('normal', OficiosSub::pdfAutografa(OficiosSub::enviarAFirma($e), $trazo));

    // Contador
    $n = NumeroOficio::siguiente('subdireccion');
    NumeroOficio::adelantar('subdireccion', $anio, 3);
    $ok('un número inicial menor no regresa el contador', NumeroOficio::siguiente('subdireccion') === $n);
    Database::ejecutar('UPDATE ofs_oficios SET numero_texto = ? WHERE id = ?', [NumeroOficio::texto('subdireccion', $n, $anio), $e]);
    $ok('un número capturado a mano se salta', NumeroOficio::reservar('subdireccion')[0] === $n + 1);
} finally {
    foreach ($ids as $i) {
        Database::ejecutar('DELETE FROM ofs_historial WHERE oficio_id = ?', [$i]);
        Database::ejecutar('DELETE FROM ofs_oficios WHERE id = ?', [$i]);
    }
    foreach ($personas as $i) {
        Database::ejecutar('DELETE FROM departamento_responsables WHERE usuario_id = ?', [$i]);
        Database::ejecutar('DELETE FROM usuarios WHERE id = ?', [$i]);
    }
    Database::ejecutar('DELETE FROM tit_oficio_series');
    foreach ($contadores as $s) {
        Database::ejecutar('INSERT INTO tit_oficio_series (' . implode(', ', array_keys($s)) . ') VALUES (' . implode(', ', array_fill(0, count($s), '?')) . ')', array_values($s));
    }
    $activar(1);
    unset($_SESSION['usuario']);
}
echo $fallas ? "$fallas falla(s)\n" : "Todo bien\n";
exit($fallas ? 1 : 0);
