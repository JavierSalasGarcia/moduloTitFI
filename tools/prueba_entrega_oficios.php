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
$personas = $ids = $profes = [];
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
    Entrega::$prueba = static function (array $para, array $cc, string $asunto, string $texto, array $adjuntos) use (&$correos, &$falla2): bool {
        $correos[] = [$para, $cc, $asunto, $texto, count($adjuntos)];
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

    echo "Oficios sin lista\n";
    $soy('asi');
    $ids[] = $b = OficiosSub::guardar(null, "Normal $marca", '<p>Texto.</p>', ['nombre' => 'Dra. Zulema', 'cargo' => '', 'correo' => $m('dir')]);
    OficiosSub::enviarAFirma($b);
    $n = count($correos);
    $o = $firmar($b);
    $ok('se entregan como siempre, al destinatario y con copia al área', Entrega::enviar($o) === 'enviado' && count($correos) === $n + 1 && $correos[$n][0] === [$m('dir')] && $correos[$n][1] !== [] && !Entrega::avance($o));
} finally {
    $activar(1);
    foreach ($ids as $i) {
        Database::ejecutar('DELETE FROM ofs_oficios WHERE id = ?', [$i]);
    }
    Database::ejecutar('DELETE FROM notificaciones WHERE email LIKE ?', ["prueba.%.$marca@uaemex.mx"]);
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
