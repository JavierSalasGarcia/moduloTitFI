<?php
declare(strict_types=1);
/**
 * Notificación en Traza FI a los implicados cuando se cierra una solicitud de Firmas o se resuelve una de reinscripción, contra la base LOCAL.
 * Uso: php tools/prueba_avisos_firma.php     Crea registros de prueba y los borra al terminar. No manda correo.
 */
require dirname(__DIR__) . '/app/bootstrap.php';
\App\Core\App::cargarConfiguracion();

use App\Core\Database;
use App\Core\Despues;
use App\Modules\Firmas\FirmasController;
use App\Modules\Reinscripciones\Services\Reinscripciones;

if (Database::valor('SELECT @@hostname') !== gethostname()) {
    exit("Solo corre con la base de esta computadora.\n");
}
$fallas = 0;
$ok = static function (string $que, bool $cumple) use (&$fallas): void {
    $fallas += (int) !$cumple;
    echo ($cumple ? '  ok   ' : '  MAL  ') . $que . "\n";
};
$desde = (int) Database::valor('SELECT COALESCE(MAX(id), 0) FROM notificaciones');
$u = Database::todas("SELECT id, nombre, email FROM usuarios WHERE activo = 1 AND email <> '' ORDER BY id LIMIT 3");
if (count($u) < 3) {
    exit("Se necesitan tres cuentas activas en la base local.\n");
}
[$creador, $f1, $f2] = $u;
$como = static function (array $p): void { $_SESSION['usuario'] = ['id' => (int) $p['id'], 'nombre' => $p['nombre'], 'email' => $p['email'], 'rol' => 'profesor']; };
$nuevas = static function (string $email, string $origen) use (&$desde): array {
    Despues::ejecutar();
    $r = Database::todas('SELECT titulo, cuerpo, enlace FROM notificaciones WHERE id > ? AND email = ? AND origen = ? ORDER BY id', [$desde, strtolower($email), $origen]);
    $desde = (int) Database::valor('SELECT COALESCE(MAX(id), 0) FROM notificaciones');
    return $r;
};
$inicio = $desde;
$firmas = $reins = [];
$periodo = 0;
$control = (new ReflectionClass(FirmasController::class))->newInstanceWithoutConstructor();
$avanza = new ReflectionMethod(FirmasController::class, 'avanzarRuta');
$solicitud = static function (string $modo) use (&$firmas, $creador, $f1, $f2): array {
    // El id se busca: desde la consola, la auditoría inserta en medio y cambia el último id.
    $folio = 'PRB-' . bin2hex(random_bytes(4));
    Database::ejecutar('INSERT INTO firma_solicitudes (folio, creador_id, titulo, modo) VALUES (?, ?, ?, ?)', [$folio, $creador['id'], 'Documento de prueba', $modo]);
    $firmas[] = $id = (int) Database::valor('SELECT id FROM firma_solicitudes WHERE folio = ?', [$folio]);
    foreach ([$f1, $f2] as $i => $f) {
        Database::ejecutar('INSERT INTO firma_firmantes (solicitud_id, usuario_id, orden) VALUES (?, ?, ?)', [$id, $f['id'], $i + 1]);
    }
    return Database::una('SELECT * FROM firma_solicitudes WHERE id = ?', [$id]);
};
$responde = static fn(array $s, array $f, string $estado) => Database::ejecutar('UPDATE firma_firmantes SET estado = ? WHERE solicitud_id = ? AND usuario_id = ?', [$estado, $s['id'], $f['id']]);
try {
    foreach (['paralela', 'secuencial'] as $modo) {
        $s = $solicitud($modo);
        $como($f1);
        $responde($s, $f1, 'firmado');
        $avanza->invoke($control, $s);
        $ok("$modo: con una firma pendiente no se avisa a quien envió", $nuevas($creador['email'], 'firmas') === []);
        $s = Database::una('SELECT * FROM firma_solicitudes WHERE id = ?', [$s['id']]);
        $como($f2);
        $responde($s, $f2, 'firmado');
        $avanza->invoke($control, $s);
        $avanza->invoke($control, $s);
        $n = $nuevas($creador['email'], 'firmas');
        $ok("$modo: al firmar todos llega una sola vez, con enlace a la solicitud", count($n) === 1 && str_starts_with($n[0]['titulo'], 'Ya firmaron todos') && $n[0]['enlace'] === 'firmas/' . $s['id']);
    }
    $s = $solicitud('paralela');
    $como($f1);
    $responde($s, $f1, 'rechazado');
    $avanza->invoke($control, $s);
    \App\Core\AvisoFirma::aCreador((int) $s['id'], true);
    $n = $nuevas($creador['email'], 'firmas');
    $ok('rechazo: llega a quien envió y dice quién', count($n) === 1 && str_contains($n[0]['cuerpo'], $f1['nombre'] . ' rechazó'));
    $como($f2);
    $responde($s, $f2, 'firmado');
    $avanza->invoke($control, $s);
    $ok('con un rechazo nunca dice que firmaron todos', $nuevas($creador['email'], 'firmas') === []);
    $como($creador);
    $ok('si lo cierra quien lo envió, no se avisa a sí mismo', !\App\Core\AvisoFirma::aCreador((int) $s['id'], false));

    Database::ejecutar("INSERT INTO reins_periodos (clave, inicio, fin, activo) VALUES ('PRB', CURDATE(), CURDATE(), 0)");
    $periodo = (int) Database::valor("SELECT id FROM reins_periodos WHERE clave = 'PRB'");
    $crea = static function (string $ambito) use (&$reins, $periodo, $f1): array {
        Database::ejecutar("INSERT INTO reins_solicitudes (periodo_id, usuario_id, ambito, tipo, estado, cuenta) VALUES (?, ?, ?, 'baja_temporal', 'enviada', '')", [$periodo, $f1['id'], $ambito]);
        $reins[] = $id = (int) Database::valor('SELECT id FROM reins_solicitudes WHERE periodo_id = ? AND ambito = ?', [$periodo, $ambito]);
        return Reinscripciones::solicitud($id);
    };
    $como($f2);
    $s = $crea('ingles');
    Reinscripciones::devolver($s, (int) $f2['id'], 'Texto reservado de prueba', []);
    $n = $nuevas($f1['email'], 'reinscripciones');
    $ok('reinscripción devuelta: avisa al alumno sin copiar las observaciones', count($n) === 1 && str_contains($n[0]['titulo'], 'observaciones') && !str_contains($n[0]['cuerpo'], 'reservado') && $n[0]['enlace'] === 'reinscripciones/solicitudes/' . $s['id']);
    Database::ejecutar("UPDATE reins_solicitudes SET estado = 'reenviada' WHERE id = ?", [$s['id']]);
    Reinscripciones::resolver(Reinscripciones::solicitud((int) $s['id']), (int) $f2['id'], '', [], 'no_procede', null);
    $n = $nuevas($f1['email'], 'reinscripciones');
    $ok('reinscripción no autorizada: avisa al alumno', count($n) === 1 && str_contains($n[0]['titulo'], 'no se autorizó'));
    (new ReflectionMethod(Reinscripciones::class, 'avisar'))->invoke(null, $s, 'autorizada');
    $n = $nuevas($f1['email'], 'reinscripciones');
    $ok('reinscripción firmada: avisa al alumno', count($n) === 1 && str_contains($n[0]['titulo'], 'ya está firmada'));
} finally {
    foreach ($firmas as $id) {
        Database::ejecutar('DELETE FROM firma_firmantes WHERE solicitud_id = ?', [$id]);
        Database::ejecutar('DELETE FROM firma_solicitudes WHERE id = ?', [$id]);
    }
    foreach ($reins as $id) {
        Database::ejecutar('DELETE FROM reins_solicitudes WHERE id = ?', [$id]);
    }
    if ($periodo) {
        Database::ejecutar('DELETE FROM reins_periodos WHERE id = ?', [$periodo]);
    }
    Database::ejecutar("DELETE FROM notificaciones WHERE id > ? AND origen IN ('firmas', 'reinscripciones')", [$inicio]);
}
echo $fallas ? "\n$fallas falla(s).\n" : "\nTodo bien.\n";
exit($fallas ? 1 : 0);
