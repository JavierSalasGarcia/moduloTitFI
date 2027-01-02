<?php
declare(strict_types=1);
/**
 * Borradores compartidos de oficios: versiones, conflictos, qué cambió, búsqueda, fecha fija y regreso a borrador, contra la base LOCAL (docs/OFICIOS.md).
 * Uso: php tools/prueba_borradores_oficios.php
 * Crea personas y oficios ficticios, no manda correo y borra todo al terminar (también regresa los contadores).
 */
require dirname(__DIR__) . '/app/bootstrap.php';
\App\Core\App::cargarConfiguracion();

use App\Core\Database;
use App\Modules\Oficios\Services\Borradores;
use App\Modules\Oficios\Services\Firmas;
use App\Modules\Oficios\Services\OficiosSub;
use App\Modules\Oficios\Services\Versiones;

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
$personas = $ids = [];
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
    $versiones = static fn(int $id): int => count(Versiones::lista($id));
    /** Guarda como lo hace la pantalla: con lo que la persona tiene a la vista y solo lo que cambió. */
    $guardar = static function (int $id, array $cambios, ?string $token = null): array {
        $o = OficiosSub::obtener($id);
        return Borradores::guardar($id, $cambios + Versiones::contenido($o), $token ?? Versiones::token($o));
    };
    $avisos = (int) Database::valor('SELECT COUNT(*) FROM notificaciones');

    echo "Versiones\n";
    $soy('asi');
    $ids[] = $a = OficiosSub::guardar(null, "Comisión $marca", '<p>Primer párrafo.</p><p>Se integra la comisión con dos personas.</p>', ['nombre' => 'Dra. Persona Externa', 'cargo' => 'Otra institución', 'correo' => '']);
    Firmas::elegir($a, 'subdireccion_avanzados', true, 'comision');
    Borradores::ponerExtras($a, date('Y') - 1 . '-12-18', "Acta $marca", 'AG26');
    $ok('un oficio que nadie ha editado no tiene versiones', $versiones($a) === 0);
    Versiones::visto($a);
    $guardar($a, ['cuerpo' => '<p>Primer párrafo.</p><p>Se integra la comisión con tres personas.</p>']);
    $ok('el primer cambio deja la original y la nueva', $versiones($a) === 2);
    $guardar($a, ['asunto' => "Comisión $marca corregida"]);
    $ok('los guardados seguidos de la misma persona son una sola versión', $versiones($a) === 2);
    $ok('y un solo renglón en el historial', (int) Database::valor("SELECT COUNT(*) FROM ofs_historial WHERE oficio_id = ? AND accion = 'editado'", [$a]) === 1);
    $ok('guardar sin cambios no crea versión', $guardar($a, [])['conflicto'] === false && $versiones($a) === 2);
    $ok('el contenido de las versiones está cifrado', !str_contains((string) Database::valor('SELECT GROUP_CONCAT(contenido) FROM ofs_versiones WHERE oficio_id = ?', [$a]), $marca));

    echo "Dos personas\n";
    $soy('sub');
    $ok('la otra persona ve que cambió', Versiones::novedades([$a])[$a]['nuevo'] === true && Versiones::novedades([$a])[$a]['nombre'] === 'Ana Prueba Dos');
    $tSub = Versiones::token(OficiosSub::obtener($a));
    Versiones::visto($a);
    $ok('al abrirlo deja de estar como nuevo', Versiones::novedades([$a])[$a]['nuevo'] === false);
    $soy('asi');
    $ok('cada quien sabe que la otra persona lo tiene abierto', Versiones::presentes($a) === ['Carlos Prueba Uno']);
    $guardar($a, ['cuerpo' => '<p>Primer párrafo.</p><p>Se integra la comisión con cuatro personas.</p>']);
    $ok('si la otra persona ya la vio, lo siguiente es otra versión', $versiones($a) === 3);
    $soy('sub');
    $r = $guardar($a, ['asunto' => 'Pisar'], $tSub);
    $ok('con una versión atrasada no se guarda nada', $r['conflicto'] && OficiosSub::obtener($a)['asunto'] === "Comisión $marca corregida" && $versiones($a) === 3);
    $v = Versiones::lista($a);
    $d = Versiones::comparar(Versiones::de($a, (int) $v[1]['id']), Versiones::de($a, (int) $v[0]['id']));
    $ok('la comparación marca solo la palabra que cambió', str_contains($d, '<del>tres </del><ins>cuatro </ins>') && !str_contains($d, 'Primer') && !str_contains($d, 'Asunto'));
    $x = Versiones::contenido(OficiosSub::obtener($a));
    $ok('lo escrito por las personas se muestra escapado', str_contains(Versiones::comparar($x, ['asunto' => '<img src=x>'] + $x), '&lt;img') && !str_contains(Versiones::comparar($x, ['asunto' => '<img src=x>'] + $x), '<img'));
    $ok('no se crean notificaciones por editar', (int) Database::valor('SELECT COUNT(*) FROM notificaciones') === $avisos);

    echo "Tablas\n";
    $t = '<table><tbody><tr><td colspan="2">Integrantes</td></tr><tr><td rowspan="2">Grupo</td><td>Uno</td></tr><tr><td>Dos</td></tr></tbody></table>';
    $guardar($a, ['cuerpo' => '<p>Con tabla.</p>' . $t]);
    $h = (string) OficiosSub::obtener($a)['cuerpo_html'];
    $ok('se conservan las celdas combinadas', str_contains($h, 'colspan="2"') && str_contains($h, 'rowspan="2"'));
    $ok('y el PDF se genera', str_starts_with(OficiosSub::pdf(OficiosSub::obtener($a), true), '%PDF'));

    echo "Búsqueda y conteos\n";
    $esta = static fn(string $q, string $e = ''): bool => in_array($a, array_map('intval', array_column(OficiosSub::lista($e, $q), 'id')), true);
    $ok('por destinatario, asunto, texto, acta y caso', $esta("externa $marca") && $esta("integrantes $marca") && $esta("AG26 $marca") && $esta("Acta $marca", 'borrador'));
    $ok('todas las palabras deben estar', !$esta("$marca inexistente") && !$esta("$marca", 'firmado'));
    $ok('un comodín se busca tal cual', !$esta("$marca %zz"));
    $n = OficiosSub::conteos();
    $ok('los conteos coinciden con la lista', $n['borrador'] === count(OficiosSub::lista('borrador')) && $n['firmado'] === count(OficiosSub::lista('firmado')));

    echo "Fecha fija\n";
    $anio = (int) date('Y') - 1;
    $ok('una fecha de hace años se rechaza', $falla(static fn() => $guardar($a, ['fecha' => '1999-01-01'])) !== '');
    OficiosSub::enviarAFirma($a);
    $o = OficiosSub::obtener($a);
    $ok("toma folio y fecha de $anio: {$o['numero_texto']}", (int) $o['anio'] === $anio && str_ends_with((string) $o['numero_texto'], "/$anio") && $o['fecha'] === "$anio-12-18");
    $ok('en firma no se edita aquí', $falla(static fn() => $guardar($a, ['asunto' => 'X'])) !== '');
    $num = $o['numero_texto'];
    Borradores::regresar($a);
    $o = OficiosSub::obtener($a);
    $ok('al regresarlo a borrador conserva el número', $o['estado'] === 'borrador' && $o['numero_texto'] === $num);
    $ok('con número, la fecha no cambia de año', str_contains($falla(static fn() => $guardar($a, ['fecha' => date('Y') . '-01-08'])), (string) $anio));
    $guardar($a, ['fecha' => "$anio-12-17"]);
    OficiosSub::enviarAFirma($a);
    $o = OficiosSub::obtener($a);
    $ok('dentro del año sí, y no toma otro número', $o['fecha'] === "$anio-12-17" && $o['numero_texto'] === $num);
    $ids[] = $b = OficiosSub::guardar(null, "Sin fecha $marca", '<p>Texto.</p>', ['nombre' => 'Dra. Persona Externa', 'cargo' => '', 'correo' => '']);
    Firmas::elegir($b, 'subdireccion_avanzados', false, 'constancia');
    OficiosSub::enviarAFirma($b);
    $ok('sin fecha fija usa la de hoy', OficiosSub::obtener($b)['fecha'] === date('Y-m-d'));
} finally {
    $activar(1);
    foreach ($ids as $i) {
        Database::ejecutar('DELETE FROM ofs_oficios WHERE id = ?', [$i]);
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
