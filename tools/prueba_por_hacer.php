<?php
declare(strict_types=1);
/**
 * Regla «a quien le toca hacer algo, le llega una notificación» (App\Core\PorHacer), contra la base LOCAL.
 * Uso: php tools/prueba_por_hacer.php     Crea registros de prueba y los borra al terminar. No manda correo a personas: exige que esta copia no tenga llave de correo.
 */
require dirname(__DIR__) . '/app/bootstrap.php';
\App\Core\App::cargarConfiguracion();

use App\Core\Database;
use App\Core\Despues;
use App\Core\PorHacer;

if (Database::valor('SELECT @@hostname') !== gethostname()) {
    exit("Solo corre con la base de esta computadora.\n");
}
$sesion = static function (int $id): void {
    unset($_SESSION['usuario']);
    $_SESSION['usuario'] = Database::una('SELECT u.id, u.nombre, u.email, u.rol, u.departamento_id, u.programa_id, d.clave AS depto_clave FROM usuarios u LEFT JOIN departamentos d ON d.id = u.departamento_id WHERE u.id = ?', [$id]);
};
// Modo interno: una acción de un controlador en su propio proceso, porque termina con una redirección.
if (($argv[1] ?? '') === '--accion') {
    [$uid, $clase, $modulo, $metodo, $args, $post] = json_decode(base64_decode($argv[2]), true);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = $post;
    $sesion($uid);
    (new $clase($modulo))->$metodo(...$args);
    exit;
}
$accion = static function (int $uid, string $clase, string $modulo, string $metodo, array $args, array $post): void {
    $salida = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --accion ' . base64_encode((string) json_encode([$uid, $clase, $modulo, $metodo, $args, $post])) . ' 2>&1', $salida);
    if (trim(implode('', $salida)) !== '') {
        echo '       ' . $metodo . ': ' . mb_substr(implode(' ', $salida), 0, 400) . "\n";
    }
};
$fallas = 0;
$ok = static function (string $que, bool $cumple) use (&$fallas): void {
    $fallas += (int) !$cumple;
    echo ($cumple ? '  ok   ' : '  MAL  ') . $que . "\n";
};
$inicio = $desde = (int) Database::valor('SELECT COALESCE(MAX(id), 0) FROM notificaciones');
/** Avisos nuevos: id de cuenta => títulos. */
$nuevas = static function () use (&$desde): array {
    Despues::ejecutar();
    $r = [];
    foreach (Database::todas('SELECT titulo, email FROM notificaciones WHERE id > ? ORDER BY id', [$desde]) as $f) {
        $r[PorHacer::deCorreos([$f['email']])[0]][] = $f['titulo'];
    }
    $desde = (int) Database::valor('SELECT COALESCE(MAX(id), 0) FROM notificaciones');
    return $r;
};
$profes = array_map('intval', array_column(Database::todas("SELECT id FROM usuarios WHERE activo = 1 AND rol = 'profesor' AND email <> '' ORDER BY id LIMIT 3"), 'id'));
$titular = Database::una("SELECT id, departamento_id FROM usuarios WHERE activo = 1 AND rol = 'titular' AND departamento_id IS NOT NULL ORDER BY id DESC LIMIT 1");
if (count($profes) < 3 || !$titular) {
    exit("Se necesitan tres profesores y un titular activos en la base local.\n");
}
[$p1, $p2, $p3] = $profes;
$jefe = (int) $titular['id'];
$marca = 'PRB-' . bin2hex(random_bytes(4));
try {
    $sesion($p1);
    PorHacer::avisar([$p1, $p2, $p2, 0], $marca, 'x', 'perfil', 'prueba');
    PorHacer::avisar($p2, $marca, 'x', 'perfil', 'prueba');
    $n = $nuevas();
    $ok('llega una sola vez y nunca a quien hizo la acción', array_keys($n) === [$p2] && count($n[$p2]) === 1);
    Database::ejecutar('UPDATE notificaciones SET leida_en = NOW() WHERE titulo = ?', [$marca]);
    PorHacer::avisar($p2, $marca, 'x', 'perfil', 'prueba');
    $ok('si ya la leyó y vuelve a pasar, llega otra', isset($nuevas()[$p2]));

    $t = \App\Modules\Tickets\TicketsController::class;
    $accion($p1, $t, 'tickets', 'crear', [], ['asunto' => $marca, 'descripcion' => 'x', 'para_type' => ['departamento'], 'para_id' => [(string) $titular['departamento_id']]]);
    $tk = (int) Database::valor('SELECT id FROM tickets WHERE asunto = ?', [$marca]);
    $n = $nuevas();
    $ok('ticket nuevo: avisa a quien atiende el departamento', isset($n[$jefe]) && !isset($n[$p1]));
    $accion($p1, $t, 'tickets', 'comentar', [(string) $tk], ['contenido' => 'x']);
    $n = $nuevas();
    $ok('comentario de quien lo pidió: avisa a quien atiende', isset($n[$jefe]) && !isset($n[$p1]));
    $accion($jefe, $t, 'tickets', 'comentar', [(string) $tk], ['contenido' => 'x']);
    $ok('comentario de quien atiende: avisa a quien lo pidió', array_keys($nuevas()) === [$p1]);
    $accion($jefe, $t, 'tickets', 'cambiarEstado', [(string) $tk], ['estado' => 'en_atencion', 'nota' => '']);
    $ok('cambio de estado: avisa a quien lo pidió', array_keys($nuevas()) === [$p1]);
    $accion($jefe, $t, 'tickets', 'rechazar', [(string) $tk], ['motivo' => 'x']);
    $ok('rechazo: avisa a quien lo pidió', array_keys($nuevas()) === [$p1]);

    // Correo que acompaña: solo se comprueba si esta copia no tiene la llave de correo (queda en storage/logs/avisos-correos.log).
    if ((string) \App\Core\App::config('correo.api_token', '') === '' && \App\Core\App::config('app.debug')) {
        $estado = static fn(string $titulo): array => array_column(Database::todas('SELECT a.estado FROM avisos_correo a JOIN notificaciones n ON n.id = a.notificacion_id WHERE n.titulo = ? ORDER BY a.id', [$titulo]), 'estado');
        Database::ejecutar("UPDATE avisos_correo a JOIN notificaciones n ON n.id = a.notificacion_id SET a.estado = 'omitido' WHERE n.id > ?", [$inicio]);
        $sesion($p1);
        PorHacer::avisar([$p2, $p3], $marca . '-C', 'x', 'perfil', 'prueba');
        PorHacer::avisar([$p2], $marca . '-S', 'x', 'perfil', 'prueba', false);
        $nuevas();
        $ok('correo: sale en el momento, también en vacaciones', $estado($marca . '-C') === ['enviado', 'enviado']);
        Database::ejecutar("UPDATE avisos_correo a JOIN notificaciones n ON n.id = a.notificacion_id SET a.estado = 'pendiente' WHERE n.titulo = ?", [$marca . '-C']);
        $ok('correo: no se encola si el módulo ya manda el suyo', $estado($marca . '-S') === []);
        $antes = Database::una("SELECT enviados FROM correos_conteo WHERE hora = DATE_FORMAT(NOW(), '%Y-%m-%d %H:00:00')");
        \App\Core\CorreoAviso::contar(\App\Core\CorreoAviso::TOPE);
        $ok('correo: al llegar al tope no sale y queda en espera', \App\Core\CorreoAviso::enviar() === 0 && $estado($marca . '-C') === ['pendiente', 'pendiente']);
        Database::ejecutar("UPDATE correos_conteo SET enviados = ? WHERE hora = DATE_FORMAT(NOW(), '%Y-%m-%d %H:00:00')", [(int) ($antes['enviados'] ?? 0)]);
        Database::ejecutar('UPDATE notificaciones SET leida_en = NOW() WHERE titulo = ? AND email = ?', [$marca . '-C', strtolower((string) Database::valor('SELECT email FROM usuarios WHERE id = ?', [$p2]))]);
        \App\Core\CorreoAviso::enviar();
        $e = $estado($marca . '-C');
        sort($e);
        $ok('correo: sale a quien no lo ha leído y se omite lo ya leído', $e === ['enviado', 'omitido']);
        $muchos = array_map('intval', array_column(Database::todas("SELECT id FROM usuarios WHERE activo = 1 AND email LIKE '%@%' ORDER BY id LIMIT 40"), 'id'));
        PorHacer::avisar($muchos, $marca . '-M', 'x', 'perfil', 'prueba');
        $nuevas();
        $ok('correo: un envío a más de 30 personas solo deja la notificación', count($muchos) > 31 && $estado($marca . '-M') === []);
    } else {
        echo "  --   correo: no se probó, esta copia tiene llave de correo\n";
    }

    $accion($p1, $t, 'tickets', 'crear', [], ['asunto' => $marca, 'descripcion' => 'dirigida', 'para_type' => ['departamento', 'usuario'], 'para_id' => [(string) $titular['departamento_id'], (string) $p2]]);
    $tk2 = (string) Database::valor("SELECT id FROM tickets WHERE asunto = ? AND descripcion = 'dirigida'", [$marca]);
    $n = $nuevas();
    $ok('ticket dirigido a una persona: también le avisa', isset($n[$p2], $n[$jefe]) && count($n[$p2]) === 1);
    $accion($p2, $t, 'tickets', 'comentar', [$tk2], ['contenido' => 'x']);
    $n = $nuevas();
    $ok('la persona elegida puede abrirlo y responder', isset($n[$p1], $n[$jefe]) && !isset($n[$p2]));
    $sesion($p2);
    $dirigidas = static fn(): int => count(array_filter(\App\Modules\Tickets\PendientesTickets::de(), static fn(array $x): bool => str_contains($x['enlace'], 'dirigidos')));
    $correo2 = (string) Database::valor('SELECT email FROM usuarios WHERE id = ?', [$p2]);
    $sinLeer = static fn(): int => (int) Database::valor('SELECT COUNT(*) FROM notificaciones WHERE id > ? AND email = ? AND enlace = ? AND leida_en IS NULL', [$inicio, $correo2, 'tickets/' . $tk2]);
    $ok('un comentario no quita el pendiente a la persona elegida', $dirigidas() === 1 && $sinLeer() === 1);
    \App\Modules\Notificaciones\Notificaciones::marcarVista($correo2, '/tickets/' . $tk2 . '0');
    $ok('abrir otra página no da por leída la notificación', $sinLeer() === 1);
    \App\Modules\Notificaciones\Notificaciones::marcarVista($correo2, '/tickets/' . $tk2);
    $ok('abrir el ticket da por leída su notificación', $sinLeer() === 0);
    $accion($p1, $t, 'tickets', 'comentar', [$tk2], ['contenido' => 'x', 'atendida' => '1']);
    $ok('quien la pidió no puede marcarla como atendida', Database::valor('SELECT estado FROM tickets WHERE id = ?', [(int) $tk2]) === 'abierto');
    $accion($p2, $t, 'tickets', 'comentar', [$tk2], ['contenido' => 'x', 'atendida' => '1']);
    $ok('la persona elegida la marca como atendida y sale de sus pendientes', Database::valor('SELECT estado FROM tickets WHERE id = ?', [(int) $tk2]) === 'resuelto' && $dirigidas() === 0);
    $nuevas();
    $antes = (int) Database::valor('SELECT COUNT(*) FROM ticket_eventos WHERE ticket_id = ?', [(int) $tk2]);
    @$accion($p3, $t, 'tickets', 'comentar', [$tk2], ['contenido' => 'x']);
    $ok('quien no fue elegido sigue sin verlo', (int) Database::valor('SELECT COUNT(*) FROM ticket_eventos WHERE ticket_id = ?', [(int) $tk2]) === $antes);
    $nuevas();

    $c = \App\Modules\Comisiones\ComisionesController::class;
    $accion($jefe, $c, 'comisiones', 'crear', [], ['titulo' => $marca, 'descripcion' => 'x', 'depto' => (string) $titular['departamento_id'], 'profesores' => [$p1, $p2]]);
    $com = (int) Database::valor('SELECT id FROM comisiones WHERE titulo = ?', [$marca]);
    $n = $nuevas();
    $ok('comisión: avisa a los profesores invitados', isset($n[$p1], $n[$p2]) && !isset($n[$p3]));
    $accion($p1, $c, 'comisiones', 'responder', [(string) $com], ['respuesta' => 'aceptar']);
    $ok('comisión: avisa a quien invitó cuando responden', array_keys($nuevas()) === [$jefe]);
    $accion($jefe, $c, 'comisiones', 'compromiso', [(string) $com], ['compromiso' => 'x', 'fecha' => date('Y-m-d')]);
    $ok('comisión: el compromiso avisa solo a quien aceptó', array_keys($nuevas()) === [$p1]);

    $sesion($p1);
    Database::ejecutar("INSERT INTO reuniones (asunto, descripcion, creador_id, organizador_id, estado, rango_inicio, rango_fin) VALUES (?, '', ?, ?, 'convocada', CURDATE(), CURDATE())", [$marca, $p1, $p1]);
    $reu = (int) Database::valor('SELECT id FROM reuniones WHERE asunto = ?', [$marca]);
    foreach ([$p2, $p3] as $x) {
        Database::ejecutar("INSERT INTO reuniones_participantes (reunion_id, usuario_id, correo, tipo) VALUES (?, ?, ?, 'invitado')", [$reu, $x, "p$x@prueba.invalid"]);
    }
    $sesion($p2);
    Database::ejecutar('UPDATE reuniones_participantes SET respondio_en = NOW() WHERE reunion_id = ? AND usuario_id = ?', [$reu, $p2]);
    \App\Modules\Reuniones\Services\ConvocatoriaService::alResponder($reu);
    $ok('reunión: si falta alguien por responder, aún no se avisa', $nuevas() === []);
    Database::ejecutar('UPDATE reuniones_participantes SET respondio_en = NOW() WHERE reunion_id = ?', [$reu]);
    \App\Modules\Reuniones\Services\ConvocatoriaService::alResponder($reu);
    $ok('reunión: al responder todos, avisa a quien preside', array_keys($nuevas()) === [$p1]);

    $prog = Database::una("SELECT id, siglas, nombre FROM programas WHERE siglas = 'ICO'");
    if ($prog && ($coord = (int) (\App\Modules\Metas\Services\Puestos::titular('ICO')['id'] ?? 0))) {
        $r = \App\Modules\Acreditaciones\Seguimiento::quienesRevisan($prog, 'prueba', '9.9', 2099, 'colaborador', $p1);
        $ok('acreditación: sin responsable, lo de un colaborador lo revisa la coordinación', $r === [$coord]);
        $sa = (int) (\App\Modules\Metas\Services\Puestos::titular('SA')['id'] ?? 0);
        $ok('acreditación: lo de la coordinación lo revisa la Subdirección', $coord === $sa || \App\Modules\Acreditaciones\Seguimiento::quienesRevisan($prog, 'prueba', '9.9', 2099, 'coordinador', $coord) === array_values(array_filter([$sa])));
    }

    // Módulos con «pendientes» o «por firmar» en su manifiesto: alguno de sus archivos debe crear la notificación.
    $desdeOtro = ['Padron' => 'App\Core\PadronAlumnos', 'Profesores' => 'Auth, al verificar el correo', 'Seguridad' => 'Mcp\Solicitudes', 'Encuestas' => 'abiertas a todas las cuentas: solo «Pendientes» (docs/DIRECTIVAS_DEL_RESPONSABLE.md)'];
    foreach (glob(dirname(__DIR__) . '/app/Modules/*/module.*') ?: [] as $m) {
        if (!preg_match('/["\'](pendientes|por_firmar)["\']\s*(:|=>)/', (string) file_get_contents($m))) {
            continue;
        }
        $codigo = '';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname($m), FilesystemIterator::SKIP_DOTS)) as $a) {
            $codigo .= $a->getExtension() === 'php' ? file_get_contents((string) $a) : '';
        }
        $ok('«' . basename(dirname($m)) . '» tiene pendientes y notifica', (bool) preg_match('/PorHacer::avisar|Notificaciones::crear|AvisoFirma::|Aviso::enviar|Correo::enviar/', $codigo) || isset($desdeOtro[basename(dirname($m))]));
    }
} finally {
    Database::ejecutar('DELETE e FROM ticket_eventos e JOIN tickets t ON t.id = e.ticket_id WHERE t.asunto = ?', [$marca]);
    Database::ejecutar('DELETE d FROM ticket_destinatarios d JOIN tickets t ON t.id = d.ticket_id WHERE t.asunto = ?', [$marca]);
    Database::ejecutar('DELETE FROM tickets WHERE asunto = ?', [$marca]);
    if (!empty($com)) {
        Database::ejecutar('DELETE FROM comision_bitacora WHERE comision_id = ?', [$com]);
        Database::ejecutar('DELETE FROM comision_miembros WHERE comision_id = ?', [$com]);
        Database::ejecutar('DELETE FROM comisiones WHERE id = ?', [$com]);
        Database::ejecutar('DELETE FROM ajustes WHERE clave = ?', ['comision_plan_' . $com]);
    }
    if (!empty($reu)) {
        Database::ejecutar('DELETE FROM reuniones_participantes WHERE reunion_id = ?', [$reu]);
        Database::ejecutar('DELETE FROM reuniones WHERE id = ?', [$reu]);
    }
    Database::ejecutar("DELETE a FROM avisos_correo a JOIN notificaciones n ON n.id = a.notificacion_id WHERE n.id > ?", [$inicio]);
    Database::ejecutar("DELETE FROM notificaciones WHERE id > ? AND origen IN ('prueba', 'tickets', 'comisiones', 'reuniones')", [$inicio]);
}
echo $fallas ? "\n$fallas falla(s).\n" : "\nTodo bien.\n";
exit($fallas ? 1 : 0);
