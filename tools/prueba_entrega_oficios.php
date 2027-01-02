<?php
declare(strict_types=1);
/**
 * Implicados de un oficio: correos de una lista de nombres, entrega a cada quien, reintentos y buzón, contra la base LOCAL (docs/OFICIOS.md).
 * Uso: php tools/prueba_entrega_oficios.php
 * Crea personas y oficios ficticios, no manda correo y borra todo al terminar (también regresa los contadores).
 */
require dirname(__DIR__) . '/app/bootstrap.php';
\App\Core\App::cargarConfiguracion();

use App\Core\Database;
use App\Modules\Oficios\Services\Borradores;
use App\Modules\Oficios\Services\Destinatarios;
use App\Modules\Oficios\Services\Entrega;
use App\Modules\Oficios\Services\Entregas;
use App\Modules\Oficios\Services\Externos;
use App\Modules\Oficios\Services\Firmas;
use App\Modules\Oficios\Services\Implicados;
use App\Modules\Oficios\Services\OficiosSub;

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
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
    return '';
};
\App\Core\AccessControl::ready();
$contadores = Database::todas('SELECT * FROM tit_oficio_series');
$titulares = array_column(Database::todas("SELECT r.id FROM departamento_responsables r JOIN departamentos d ON d.id = r.departamento_id WHERE r.activo = 1 AND r.cargo = 'titular'
    AND d.clave IN ('subdireccion_academica', 'direccion', 'coordinacion_de_estudios_avanzados')"), 'id');
$activar = static function (int $v) use ($titulares): void {
    foreach ($titulares as $i) {
        Database::ejecutar('UPDATE departamento_responsables SET activo = ? WHERE id = ?', [$v, $i]);
    }
};
$marca = 'zq' . bin2hex(random_bytes(3));
$personas = $ids = $profes = $archivos = [];
try {
    $activar(0);
    foreach (['sub' => ['Carlos Prueba Uno', 'subdireccion_academica', 'titular'], 'asi' => ['Ana Prueba Dos', 'subdireccion_academica', 'asistente'],
        'dir' => ['Roberto Prueba Tres', 'direccion', 'titular'], 'cea' => ['Laura Prueba Cuatro', 'coordinacion_de_estudios_avanzados', 'titular']] as $k => [$n, $d, $c]) {
        $depto = (int) Database::valor('SELECT id FROM departamentos WHERE clave = ?', [$d]);
        $personas[$k] = (int) Database::ejecutar("INSERT INTO usuarios (nombre, grado, genero, email, password_hash, departamento_id, rol, activo) VALUES (?, 'Doctorado', 'masculino', ?, 'x', ?, 'operativo', 1)", [$n, "prueba.$k.$marca@uaemex.mx", $depto]);
        Database::ejecutar('INSERT INTO departamento_responsables (departamento_id, usuario_id, cargo, fecha_inicio, activo) VALUES (?, ?, ?, CURDATE(), 1)', [$depto, $personas[$k], $c]);
    }
    $soy = static function (string $k) use ($personas): void {
        $_SESSION['usuario'] = \App\Core\Puestos::aplicar(Database::una('SELECT u.*, d.clave AS depto_clave FROM usuarios u JOIN departamentos d ON d.id = u.departamento_id WHERE u.id = ?', [$personas[$k]]));
    };
    $correos = [];
    $falla2 = '';
    Entrega::$prueba = static function (array $para, array $cc, string $asunto, string $texto, array $adjuntos, string $enlace = '') use (&$correos, &$falla2): bool {
        $correos[] = [$para, $cc, $asunto, $texto, count($adjuntos), $enlace];
        return !in_array($falla2, $para, true);
    };
    $m = static fn(string $k): string => "prueba.$k.$marca@uaemex.mx";
    $prof = static function (string $nombre, string $a1, string $a2, ?string $correo, ?int $usuario = null) use (&$profes): int {
        $id = (int) Database::ejecutar("INSERT INTO profesores (rfc10, nombre, apellido1, apellido2, grado, genero, usuario_id) VALUES (?, ?, ?, ?, 'Doctorado', 'femenino', ?)", [strtoupper('ZQ' . bin2hex(random_bytes(4))), $nombre, $a1, $a2, $usuario]);
        if ($correo !== null) {
            Database::ejecutar('INSERT INTO profesor_correos (profesor_id, email, principal) VALUES (?, ?, 1)', [$id, $correo]);
        }
        return $profes[] = $id;
    };
    $pa = $prof('Zulema', 'Quetzalli', 'Zarazúa', $m('dir'), $personas['dir']);
    $pb = $prof('Xiadani', 'Quetzalli', 'Zarazúa', $m('sincuenta'));
    $pc = $prof('Itzayana', 'Quetzalli', 'Zarazúa', null);
    $prof('Itzayana', 'Quetzalli', 'Zarazúa', $m('homonima'));

    echo "Correos de una lista de nombres\n";
    $b = array_column(Implicados::buscar(['DRA. EN C. ZULEMA QUETZALLI ZARAZÚA', 'Xiadani Quetzalli Zarazua', 'Itzayana Quetzalli Zarazúa', 'Xiadani Quetzalli', 'Nadie Conocido Zzyzx', 'Zulema', 'Dra. Xiadani Q. Zarazúa']), null, 'nombre');
    $z = $b['DRA. EN C. ZULEMA QUETZALLI ZARAZÚA'];
    $ok('con grado y mayúsculas, encuentra a la profesora con su cuenta', $z['estado'] === 'encontrada' && $z['opciones'][0]['correo'] === $m('dir') && $z['opciones'][0]['usuario'] === $personas['dir']);
    $ok('sin acentos, la encuentra en el directorio aunque no tenga cuenta', $b['Xiadani Quetzalli Zarazua']['estado'] === 'encontrada' && $b['Xiadani Quetzalli Zarazua']['opciones'][0]['correo'] === $m('sincuenta') && $b['Xiadani Quetzalli Zarazua']['opciones'][0]['usuario'] === 0);
    $ok('dos homónimas: no elige', $b['Itzayana Quetzalli Zarazúa']['estado'] === 'varias' && count($b['Itzayana Quetzalli Zarazúa']['opciones']) === 2);
    $ok('un nombre incompleto queda por confirmar', $b['Xiadani Quetzalli']['estado'] === 'por_confirmar');
    $ok('con una inicial, propone a la persona y queda por confirmar', $b['Dra. Xiadani Q. Zarazúa']['estado'] === 'por_confirmar' && $b['Dra. Xiadani Q. Zarazúa']['opciones'][0]['correo'] === $m('sincuenta'));
    $ok('quien no está, sin resultado', $b['Nadie Conocido Zzyzx']['estado'] === 'sin_resultado' && $b['Zulema']['estado'] === 'sin_resultado');

    echo "Implicados\n";
    $soy('asi');
    $ids[] = $a = OficiosSub::guardar(null, "Comisión $marca", '<p>Se integra la comisión.</p>', ['nombre' => 'A quien corresponda', 'cargo' => '', 'correo' => '']);
    Firmas::elegir($a, 'subdireccion_avanzados', true, 'comision');
    $lista = Implicados::leer(json_encode([['nombre' => 'Dra. Zulema', 'usuario' => $personas['dir']], ['nombre' => 'Dra. Xiadani', 'correo' => strtoupper($m('sincuenta'))], ['nombre' => 'Dra. Itzayana', 'profesor' => $pc],
        ['nombre' => 'Dra. Zulema otra vez', 'correo' => $m('dir')], ['nombre' => ' ']]));
    Implicados::poner($a, $lista);
    $o = OficiosSub::obtener($a);
    $i = Implicados::paraFormulario($o);
    $ok('toma el correo de la cuenta y no repite a nadie', count($i) === 3 && $i[0]['correo'] === $m('dir') && $i[1]['correo'] === $m('sincuenta') && $i[2]['correo'] === '');
    $ok('el correo queda cifrado', !str_contains((string) $o['datos'], $marca));
    $ok('sabe a quién le falta correo', Implicados::sinCorreo($o) === ['Dra. Itzayana']);
    $ok('un correo mal escrito se rechaza', $falla(static fn() => Implicados::poner($a, Implicados::leer([['nombre' => 'Dra. Mala', 'correo' => 'no-es-correo']]))) !== '');
    Borradores::ponerExtras($a, null, "Acta $marca", 'AG26');
    $ok('elegir firmas, acta o caso no borra la lista', count(Implicados::de(OficiosSub::obtener($a))) === 3);

    echo "Entrega\n";
    $firmar = static function (int $id): array {
        Database::ejecutar("UPDATE ofs_oficios SET estado = 'firmado', firmado_en = NOW(), pdf_firmado = 'no-existe.pdf', sha256 = ? WHERE id = ?", [bin2hex(random_bytes(32)), $id]);
        $o = OficiosSub::obtener($id);
        Destinatarios::indexar($id, Destinatarios::conCopias($o));
        return $o;
    };
    OficiosSub::enviarAFirma($a);
    $ok('mandarlo a firma no entrega nada', $correos === [] && !Database::valor('SELECT 1 FROM ofs_oficio_destinos WHERE oficio_id = ?', [$a]));
    $o = $firmar($a);
    $falla2 = $m('sincuenta');
    $ok('si falla uno, lo dice', Entrega::enviar($o) === 'fallo');
    $av = array_column(Entrega::avance($o), 'estado', 'nombre');
    $ok('y a los demás sí les llega', $av === ['Dra. Itzayana' => 'sin_correo', 'Dra. Xiadani' => 'fallo', 'Dra. Zulema' => 'enviado']);
    $a2 = array_values(array_filter($correos, static fn(array $c): bool => str_contains($c[3], 'le envía el oficio')));
    $ok('cada correo va a una sola persona y sin copias', count($a2) === 2 && count($a2[0][0]) === 1 && count($a2[1][0]) === 1 && $a2[0][1] === [] && !str_contains($a2[0][3], $m('sincuenta')));
    $ok('el área recibe un resumen', count($correos) === 3 && str_contains($correos[2][2], 'falta entregarlo a 2'));
    $n = count($correos);
    Entrega::enviar($o);
    $ok('repetir la entrega no manda nada otra vez', count($correos) === $n);
    $falla2 = '';
    $r = Entrega::reintentar($o);
    $ok('reintentar solo le manda a quien falló', $r['enviado'] === ['Dra. Xiadani'] && count($correos) === $n + 1 && $correos[$n][0] === [$m('sincuenta')]);
    Entrega::reintentar($o);
    $ok('y no dos veces', count($correos) === $n + 1);
    $ok('una notificación por persona', (int) Database::valor('SELECT COUNT(*) FROM notificaciones WHERE email IN (?, ?)', [$m('dir'), $m('sincuenta')]) === 2);

    echo "Buzón de Oficios\n";
    $ve = static fn(): bool => in_array($a, array_map('intval', array_column(Destinatarios::recibidos(), 'id')), true) && Destinatarios::leDirige($a);
    $soy('dir');
    $ok('lo ve quien tiene cuenta', $ve());
    $soy('cea');
    $ok('no lo ve quien no está en la lista', !$ve());
    Database::ejecutar('UPDATE profesores SET usuario_id = ? WHERE id = ?', [$personas['cea'], $pc]);
    $ok('lo ve quien solo estaba en el directorio, cuando se vincula su cuenta', $ve());

    echo "Personas externas\n";
    $soy('asi');
    $x1 = "Dra. Externa Uno $marca";
    $x2 = "Dr. Externo Dos $marca";
    $gm = static fn(string $k): string => "$k.$marca@example.com";
    $firmarPdf = static function (int $id) use ($firmar, &$archivos): array {
        $firmar($id);
        $dir = rtrim((string) \App\Core\App::config('archivos')['storage'], '/\\') . '/oficios_sub';
        is_dir($dir) || mkdir($dir, 0770, true);
        $archivos[] = $f = $dir . '/prueba_' . bin2hex(random_bytes(6)) . '.pdf';
        file_put_contents($f, '%PDF-1.4 prueba');
        Database::ejecutar('UPDATE ofs_oficios SET pdf_firmado = ? WHERE id = ?', [basename($f), $id]);
        return OficiosSub::obtener($id);
    };
    $externos = [];
    foreach ([1, 2] as $k) {
        $ids[] = $externos[] = $e = OficiosSub::guardar(null, "Externos $k $marca", '<p>Se integra la comisión.</p>', ['nombre' => 'A quien corresponda', 'cargo' => '', 'correo' => '']);
        Firmas::elegir($e, 'subdireccion_avanzados', true, 'comision');
        Implicados::poner($e, Implicados::leer([['nombre' => 'Dra. Zulema', 'usuario' => $personas['dir']], ['nombre' => $x1], ['nombre' => $x2]]));
        Borradores::ponerExtras($e, null, "Acta $marca", 'AG26');
        OficiosSub::enviarAFirma($e);
    }
    [$e1, $e2] = $externos;
    $k1 = 'n:' . hash('sha256', mb_strtolower($x1));
    $k2 = 'n:' . hash('sha256', mb_strtolower($x2));
    $n = count($correos);
    $p = Entregas::personas([OficiosSub::obtener($e1), OficiosSub::obtener($e2)]);
    $ok('antes de firmar junta a cada persona con todos sus oficios', array_keys($p) === [$k1, $k2] && count($p[$k1]['oficios']) === 2);
    $ok('un correo mal escrito se rechaza', $falla(static fn() => Entregas::ponerCorreo($e1, $k1, 'no-es')) !== '');
    $ok('el correo de otra persona del oficio se rechaza', str_contains($falla(static fn() => Entregas::ponerCorreo($e1, $k1, $m('dir'))), 'otra persona'));
    $ok('capturado antes de firmar, solo se guarda', Entregas::ponerCorreo($e1, $k1, $gm('uno')) === '' && count($correos) === $n && Implicados::sinCorreo(OficiosSub::obtener($e1)) === [$x2]);
    $ok('y queda en el catálogo, sin cuenta', array_column(Externos::catalogo(), 'correo', 'nombre')[$x1] === $gm('uno') && !Externos::tieneCuenta($gm('uno')));
    $ok('la búsqueda la reconoce la próxima vez', (Implicados::buscar([$x1])[0]['opciones'][0]['correo'] ?? '') === $gm('uno'));
    $o1 = $firmarPdf($e1);
    $o2 = $firmarPdf($e2);
    Entrega::enviar($o1);
    Entrega::enviar($o2);
    $de = static function (string $para) use (&$correos): array {
        return array_values(array_filter($correos, static fn(array $c): bool => $c[0] === [$para]));
    };
    $c = $de($gm('uno'));
    $token = basename((string) ($c[0][5] ?? ''));
    $ok('la persona externa recibe el PDF y su enlace, sin invitarla a registrarse', count($c) === 1 && $c[0][4] === 1 && str_contains($c[0][5], '/oficios/entrega/') && !str_contains($c[0][3], 'regístrese'));
    $ok('quien tiene cuenta entra a Traza, sin enlace personal', str_ends_with($de($m('dir'))[count($de($m('dir'))) - 1][5], '/eventos/oficios'));
    $ok('en la base no está el token', !Database::valor('SELECT 1 FROM ofs_enlaces WHERE token_hash = ?', [$token]) && Externos::porToken($token)['estado'] === 'vigente');
    $ok('un token inventado no abre nada', Externos::porToken(str_repeat('A', 43))['estado'] === 'no_existe' && Externos::porToken($token . "\n")['estado'] === 'no_existe');

    echo "Aviso a la Coordinación\n";
    $ok('su correo no va en el resumen de cada oficio', $de($m('cea')) === []);
    $ok('no sale mientras sigue firmando', Entregas::avisar(true) === 0 && $de($m('cea')) === []);
    $ok('al terminar sale uno solo, con todo lo pendiente', Entregas::avisar() === 3 && count($de($m('cea'))) === 1 && str_contains($de($m('cea'))[0][3], $x1) && str_contains($de($m('cea'))[0][3], $x2) && str_contains($de($m('cea'))[0][3], "Acta $marca"));
    $ok('y no se repite', Entregas::avisar() === 0 && count($de($m('cea'))) === 1);
    $soy('cea');
    $ok('se sabe quién es la Coordinación', Entregas::soyCoordinacion());
    $g = Entregas::grupos(Entregas::pendientes());
    $ok('ve lo pendiente por acta y persona', array_keys($g) === ["Acta $marca"] && count($g["Acta $marca"][$k2]['oficios']) === 2 && count($g["Acta $marca"][$k1]['oficios']) === 1);
    $ok('puede entregar, pero no editar el oficio', \App\Modules\Oficios\OficiosAccess::puedeEntregar($o1) && !\App\Modules\Oficios\OficiosAccess::puedeRedactarOficio($o1));
    $soy('dir');
    $ok('quien no lo firma ni lo redacta, no', !\App\Modules\Oficios\OficiosAccess::puedeEntregar($o1) && Entregas::pendientes() === []);
    $soy('cea');
    $n = count($correos);
    $ok('al escribir el correo se le envía solo a esa persona', Entregas::ponerCorreo($e1, $k2, $gm('dos')) === 'enviado' && count($correos) === $n + 1 && $correos[$n][0] === [$gm('dos')]);
    $ok('dos veces no se puede', $falla(static fn() => Entregas::ponerCorreo($e1, $k2, $gm('dos'))) !== '' && count($correos) === $n + 1);
    Entregas::otroMedio($o2, $k2, true);
    $ok('entregado por otro medio deja de estar pendiente', !isset(Entregas::grupos(Entregas::pendientes())["Acta $marca"][$k2]));
    Entregas::otroMedio($o2, $k2, false);
    $ok('y se puede regresar', isset(Entregas::grupos(Entregas::pendientes())["Acta $marca"][$k2]));
    $falla2 = $gm('uno');
    $antes = (int) Database::valor('SELECT COUNT(*) FROM ofs_enlaces WHERE oficio_id = ?', [$e2]);
    $ok('si el correo no sale, queda guardado, se avisa y no queda un enlace suelto', Entregas::ponerCorreo($e2, $k1, $gm('uno')) === 'fallo' && (int) Database::valor('SELECT COUNT(*) FROM ofs_enlaces WHERE oficio_id = ?', [$e2]) === $antes);
    $falla2 = '';

    echo "Enlace: reenviar, corregir, anular y otra versión\n";
    $h1 = Destinatarios::huellaCorreo($gm('uno'));
    Entregas::reenviar($o1, $h1);
    $t2 = basename($de($gm('uno'))[count($de($gm('uno'))) - 1][5]);
    $ok('reenviar manda un enlace nuevo y el anterior sigue', $t2 !== $token && Externos::porToken($t2)['estado'] === 'vigente' && Externos::porToken($token)['estado'] === 'vigente');
    Externos::contarDescarga(Externos::porToken($token)['enlace']);
    Externos::contarDescarga(Externos::porToken($token)['enlace']);
    $av = array_column(Entrega::avance(OficiosSub::obtener($e1)), null, 'nombre')[$x1];
    $ok('cuenta las descargas y lo anota una vez en el historial', (int) $av['descargas'] === 2 && (int) $av['vigentes'] === 2 && (int) Database::valor("SELECT COUNT(*) FROM ofs_historial WHERE oficio_id = ? AND accion = 'descarga_externa'", [$e1]) === 1);
    $ok('corregir el correo lo manda al nuevo y anula los enlaces del anterior', Entregas::ponerCorreo($e1, $h1, $gm('tres')) === 'enviado' && Externos::porToken($token)['estado'] === 'anulado' && Externos::porToken($t2)['estado'] === 'anulado');
    $t3 = basename($de($gm('tres'))[0][5]);
    $ok('el catálogo toma el corregido', array_column(Externos::catalogo(), 'correo', 'nombre')[$x1] === $gm('tres'));
    $ok('a quien tiene cuenta no se le cambia el correo', str_contains($falla(static fn() => Entregas::ponerCorreo($e1, Destinatarios::huellaCorreo($m('dir')), $gm('otro'))), 'tiene cuenta'));
    Database::ejecutar("UPDATE ofs_oficios SET estado = 'en_firma' WHERE id = ?", [$e1]);
    $ok('reabierto, el enlace ya no entrega el PDF', Externos::porToken($t3)['estado'] === 'otra_version');
    $firmarPdf($e1);
    $ok('firmado de nuevo, el enlace viejo tampoco', Externos::porToken($t3)['estado'] === 'otra_version');
    $o2 = OficiosSub::obtener($e2);
    Entregas::reenviar($o2, $h1);
    $t4 = basename($de($gm('uno'))[count($de($gm('uno'))) - 1][5]);
    $ok('anular lo apaga', Externos::porToken($t4)['estado'] === 'vigente' && Externos::anular($e2, $h1) === 1 && Externos::porToken($t4)['estado'] === 'anulado');

    echo "Oficios sin lista\n";
    $soy('asi');
    $ids[] = $b = OficiosSub::guardar(null, "Normal $marca", '<p>Texto.</p>', ['nombre' => 'Dra. Zulema', 'cargo' => '', 'correo' => $m('dir')]);
    OficiosSub::enviarAFirma($b);
    $n = count($correos);
    $o = $firmar($b);
    $ok('se entregan como siempre, al destinatario y con copia al área', Entrega::enviar($o) === 'enviado' && count($correos) === $n + 1 && $correos[$n][0] === [$m('dir')] && $correos[$n][1] !== [] && !Entrega::avance($o));
} finally {
    $activar(1);
    array_map('unlink', array_filter($archivos, 'is_file'));
    Database::ejecutar('DELETE FROM ofs_destinatarios WHERE nombre LIKE ?', ["%$marca%"]);
    foreach ($ids as $i) {
        Database::ejecutar('DELETE FROM ofs_oficios WHERE id = ?', [$i]);
    }
    Database::ejecutar('DELETE FROM notificaciones WHERE email LIKE ?', ["%.$marca@%"]);
    foreach ($profes as $i) {
        Database::ejecutar('DELETE FROM profesor_correos WHERE profesor_id = ?', [$i]);
        Database::ejecutar('DELETE FROM profesores WHERE id = ?', [$i]);
    }
    foreach ($personas as $i) {
        Database::ejecutar('DELETE FROM departamento_responsables WHERE usuario_id = ?', [$i]);
        Database::ejecutar('DELETE FROM notificaciones WHERE email = ?', [(string) Database::valor('SELECT email FROM usuarios WHERE id = ?', [$i])]);
        Database::ejecutar('DELETE FROM usuarios WHERE id = ?', [$i]);
    }
    Database::ejecutar('DELETE FROM tit_oficio_series');
    foreach ($contadores as $c) {
        Database::ejecutar('INSERT INTO tit_oficio_series (' . implode(',', array_keys($c)) . ') VALUES (' . implode(',', array_fill(0, count($c), '?')) . ')', array_values($c));
    }
}
echo $fallas ? "\n$fallas fallas\n" : "\nTodo bien\n";
exit($fallas ? 1 : 0);
