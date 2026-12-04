<?php
/**
 * Prueba de los datos de perfil obligatorios y de quién ve Titulación, contra la base local. Todo ocurre en una
 * transacción que se revierte. Uso: php tools/prueba_perfil_titulacion.php   (migraciones 075 a 077 aplicadas)
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

define('APP_RAIZ', dirname(__DIR__) . '/app');
spl_autoload_register(function (string $c): void {
    if (str_starts_with($c, 'App\\')) { $r = APP_RAIZ . '/' . str_replace('\\', '/', substr($c, 4)) . '.php'; if (is_file($r)) require $r; }
});
require APP_RAIZ . '/Core/helpers.php';

use App\Core\{AccessControl, App, Database, ModuleManager};
use App\Modules\Eventos\Clasificacion;
use App\Modules\Perfil\Adscripciones;
use App\Modules\Perfil\Cambios;
use App\Modules\Perfil\CuerposAcademicos;
use App\Modules\Perfil\DatosRequeridos;
use App\Modules\Profesores\Services\CargaRrhh;
use App\Modules\Perfil\Reconocimientos;
use App\Modules\Titulacion\TitulacionAccess as T;

App::cargarConfiguracion();
$_SESSION = [];
$pdo = Database::pdo();
$pdo->beginTransaction();
$fallos = 0;
$ok = function (string $m, bool $c) use (&$fallos): void { echo ($c ? 'ok   ' : 'FALLA') . ' ' . $m . "\n"; $fallos += $c ? 0 : 1; };
$lanza = function (callable $f): bool { try { $f(); return false; } catch (\InvalidArgumentException) { return true; } };
$nueva = function (string $rol, string $correo): int {
    AccessControl::internal(fn() => Database::ejecutar("INSERT INTO usuarios (nombre,email,password_hash,rol,activo) VALUES ('Prueba',?, 'x', ?, 1)", [$correo, $rol]));
    return (int) Database::pdo()->lastInsertId();
};
$entrar = function (int $id): void { $_SESSION = ['usuario' => AccessControl::user($id)]; AccessControl::reset(); };
$rutas = function (): array {
    $r = [];
    foreach (ModuleManager::menu(\App\Core\Auth::roles()) as $s) foreach ($s['items'] as $i) if (str_starts_with($i['ruta'], 'titulacion')) $r[] = $i['ruta'];
    return $r;
};

try {
    $ico = (int) Database::valor("SELECT id FROM programas WHERE siglas='ICO'");
    $pos = (int) Database::valor("SELECT id FROM programas WHERE nivel='posgrado' LIMIT 1");

    $a = $nueva('alumno', 'zz.perfil.alumno@alumno.uaemex.mx');
    $entrar($a);
    $ok('alumno nuevo: se le piden género, programa y semestre', DatosRequeridos::faltantes('alumno') === ['genero', 'programa', 'semestre']);
    $ok('alumno nuevo: queda pendiente', DatosRequeridos::pendiente());
    $ok('sin datos no ve Titulación', !in_array('titulacion/licenciatura', $rutas(), true) && !T::veOpciones() && !T::puedeIniciar());
    $ok('exige semestre en licenciatura', $lanza(fn() => DatosRequeridos::guardar(['genero' => 'femenino', 'programa_id' => (string) $ico])));

    DatosRequeridos::guardar(['genero' => 'femenino', 'programa_id' => (string) $ico, 'semestre' => '6']);
    $ok('con datos ya no queda pendiente', !DatosRequeridos::pendiente());
    $ok('6.º semestre: no ve opciones ni puede iniciar', !in_array('titulacion/licenciatura', $rutas(), true) && !T::veOpciones() && !T::puedeIniciar());

    foreach (['7', '10', 'concluido'] as $s) {
        DatosRequeridos::guardar(['genero' => 'femenino', 'programa_id' => (string) $ico, 'semestre' => $s]);
        $ok("semestre $s: ve el menú y puede iniciar", in_array('titulacion/licenciatura', $rutas(), true) && T::veOpciones() && T::puedeIniciar() && !DatosRequeridos::pendiente());
    }
    Clasificacion::guardarPreferencias($a, null, [], true);
    $ok('guardar temas sin semestre conserva «concluí»', Clasificacion::preferencias($a)['concluido']);
    Clasificacion::guardarPreferencias($a, 5, [], true);
    $ok('declarar un semestre quita «concluí»', !Clasificacion::preferencias($a)['concluido'] && !T::puedeIniciar());

    Database::ejecutar("UPDATE aviso_preferencias SET semestre = 9, periodo = '2000A' WHERE usuario_id = ?", [$a]);
    $ok('semestre de otro periodo: se vuelve a pedir y no habilita', DatosRequeridos::faltantes('alumno') === ['semestre'] && !T::puedeIniciar());

    Database::ejecutar("INSERT INTO tit_tramites (folio, alumno_id, nivel, tipo, modalidad, estado, datos) VALUES ('ZZ-PRUEBA', ?, 'licenciatura', 'sin_trabajo', 'aprovechamiento', 'abierto', '{}')", [$a]);
    $ok('con trámite en curso no pierde el acceso', T::veOpciones() && T::puedeIniciar() && in_array('titulacion/licenciatura', $rutas(), true) && in_array('titulacion/estado', $rutas(), true));

    $ok('con trámite en curso no se le exige el semestre', !DatosRequeridos::pendiente());

    DatosRequeridos::guardar(['genero' => 'masculino', 'programa_id' => (string) $pos, 'semestre' => '8']);
    $x = Cambios::actuales($a);
    $ok('género y carrera solo se capturan una vez', $x['genero'] === 'femenino' && (int) $x['programa_id'] === $ico);
    $ok('el semestre sí se actualiza', Clasificacion::preferencias($a)['semestre'] === 8);

    $ok('pedir un cambio exige motivo', $lanza(fn() => Cambios::solicitar(['programa_id' => (string) $pos])));
    Cambios::solicitar(['genero' => 'femenino', 'programa_id' => (string) $pos, 'motivo' => 'Cambié de programa']);
    $sol = Cambios::pendienteDe($a);
    $ok('la solicitud guarda solo lo que cambia', $sol && $sol['datos'] === ['programa_id' => (string) $pos]);
    $ok('nada cambia antes de validar', (int) Cambios::actuales($a)['programa_id'] === $ico);
    $ok('solo una solicitud pendiente', $lanza(fn() => Cambios::solicitar(['genero' => 'masculino', 'motivo' => 'x'])));
    $ok('quien la pide no puede validarla', !Cambios::puedeValidar() && $lanza(fn() => Cambios::resolver((int) $sol['id'], true, '')));

    $admin = (int) Database::valor("SELECT id FROM usuarios WHERE rol='admin' AND activo=1 ORDER BY id LIMIT 1");
    $entrar($admin);
    $ok('administración puede validar y lo ve', Cambios::puedeValidar() && in_array('perfil/cambios', array_column(Cambios::pendientes(), 'enlace'), true));
    Cambios::resolver((int) $sol['id'], true, 'Correcto');
    $ok('aprobado: se aplica', (int) Cambios::actuales($a)['programa_id'] === $pos);
    $ok('no se resuelve dos veces', $lanza(fn() => Cambios::resolver((int) $sol['id'], true, '')));

    $correoSub = \App\Modules\Titulacion\Services\SubdireccionFirma::correoSubdirector();
    if ($correoSub !== '') {
        $s = (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [$correoSub]) ?: $nueva('titular', $correoSub);
        $entrar($s);
        $ok('el Subdirector Académico puede validar', Cambios::puedeValidar());
        $dir = \App\Modules\Profesores\ProfesoresController::class;
        $enMenu = fn() => (bool) array_filter(ModuleManager::menu(\App\Core\Auth::roles()), fn($sec) => in_array('profesores/rrhh', array_column($sec['items'], 'ruta'), true));
        $ok('el Subdirector confirma enlaces, sin subir archivos', $dir::puedeEnlazar() && !$dir::puedeCargar() && $enMenu());
        ob_start(); (new $dir('profesores'))->index(); $html = (string) ob_get_clean();
        $ok('su pantalla solo ofrece enlazar', str_contains($html, 'Cuentas que parecen') && !str_contains($html, 'profesores/rrhh/subir')
            && !str_contains($html, 'profesores/rrhh/correo') && !str_contains($html, 'profesores/rrhh/responsables'));
        $entrar($a);
        $ok('un alumno no ve ni usa el directorio', !$dir::puedeEnlazar() && !$enMenu());
    }
    $entrar($a);
    $ok('posgrado: no se le pide semestre', !DatosRequeridos::pendiente());

    $v = $nueva('alumno', 'zz.perfil.sinverificar@alumno.uaemex.mx');
    Database::ejecutar('INSERT INTO cuenta_verificacion (usuario_id,creado_en) VALUES (?,NOW())', [$v]);
    $entrar($v);
    $ok('correo sin verificar: no se le piden datos', DatosRequeridos::tipo() === null && !DatosRequeridos::pendiente());
    $ok('sin ver el aviso no corre el plazo', AccessControl::plazo() === null && !AccessControl::vencida());
    $fin = AccessControl::verAviso();
    $ok('al ver el aviso tiene 7 días', $fin !== null && abs($fin - time() - 7 * 86400) < 120 && !AccessControl::vencida());
    AccessControl::internal(fn() => Database::ejecutar('UPDATE cuenta_verificacion SET aviso_plazo_en = ? WHERE usuario_id = ?', [date('Y-m-d H:i:s', time() - 8 * 86400), $v]));
    $ok('ver otra vez el aviso no reinicia el plazo', AccessControl::verAviso() < time());
    $ok('pasados 7 días la cuenta queda detenida', AccessControl::vencida());
    AccessControl::internal(fn() => Database::ejecutar('UPDATE cuenta_verificacion SET verificado_en = NOW() WHERE usuario_id = ?', [$v]));
    $entrar($v);
    $ok('al verificar se levanta el bloqueo', !AccessControl::vencida() && !AccessControl::pending());
    AccessControl::internal(fn() => Database::ejecutar('UPDATE cuenta_verificacion SET verificado_en = NULL, aviso_plazo_en = NULL WHERE usuario_id = ?', [$v]));
    $entrar($v);

    $p = $nueva('profesor', 'zz.perfil.profesor@uaemex.mx');
    $entrar($p);
    $ok('profesor sin ficha: primero SNII y PRODEP', DatosRequeridos::faltantes('profesor') === ['snii', 'prodep', 'genero', 'programas']);
    $sn = ['snii_tiene' => 'no', 'prodep_tiene' => 'si', 'prodep_inicio' => '2024-01-01', 'prodep_fin' => '2027-01-01'];
    $ok('exige las fechas del nombramiento', $lanza(fn() => DatosRequeridos::guardar(['genero' => 'masculino', 'programas' => [(string) $ico], 'snii_tiene' => 'no', 'prodep_tiene' => 'si'])));
    $ok('exige al menos un programa', $lanza(fn() => DatosRequeridos::guardar($sn + ['genero' => 'masculino'])));
    DatosRequeridos::guardar($sn + ['genero' => 'masculino', 'programas' => [(string) $ico]]);
    $ok('profesor completo', !DatosRequeridos::pendiente());
    Reconocimientos::guardar($p, Reconocimientos::editar($p, ['snii_tiene' => 'si', 'snii_nivel' => '1', 'snii_inicio' => '2026-01-01', 'snii_fin' => '2030-12-31']));
    $r = Reconocimientos::de($p);
    $ok('el profesor actualiza su SNII sin validación y PRODEP queda igual', $r['snii']['fin'] === '2030-12-31' && $r['prodep']['fin'] === '2027-01-01');
    DatosRequeridos::guardar(['genero' => 'no_binario']);
    $ok('el profesor cambia su género sin validación', Cambios::actuales($p)['genero'] === 'no_binario');
    $ok('el profesor no genera solicitudes', $lanza(fn() => Cambios::solicitar(['genero' => 'femenino', 'motivo' => 'x'])) && !Cambios::pendienteDe($p));
    $ok('profesor sin papel en titulación no puede iniciar', !T::puedeIniciar());
    $mec = (int) Database::valor("SELECT id FROM programas WHERE siglas='IME'");
    $ok('exige al menos un programa', $lanza(fn() => Adscripciones::guardar($p, [])));
    Adscripciones::guardar($p, [(string) $mec]);
    $ok('el profesor cambia sus programas', array_keys(Adscripciones::vigentes($p)) === [$mec]);
    Adscripciones::guardar($p, [(string) $mec, (string) $ico]);
    Adscripciones::guardar($p, [(string) $mec]);
    $ok('puede volver a marcar y quitar el mismo día', array_keys(Adscripciones::vigentes($p)) === [$mec]);

    // Rechazo de una solicitud de alumno.
    $entrar($a);
    Cambios::solicitar(['genero' => 'masculino', 'motivo' => 'x']);
    $sol = Cambios::pendienteDe($a);
    $entrar($admin);
    $ok('el listado muestra actual y solicitado', count(Cambios::listado()[0]['lineas'] ?? []) === 1);
    Cambios::resolver((int) $sol['id'], false, 'No procede');
    $ok('rechazado: no cambia nada', Cambios::actuales($a)['genero'] === 'femenino');

    // Alta sin RFC desde padrones: al enlazarla Recursos Humanos, la cuenta entra a su Cuerpo Académico.
    $entrar($admin);
    $grupo = (int) Database::ejecutar("INSERT INTO firma_grupos (nombre, tipo) VALUES ('ZZ CA de prueba', 'cuerpo_academico')");
    $ficha = (int) Database::ejecutar("INSERT INTO profesores (rfc10, rfc, nombre, apellido1) VALUES ('SINRFC9999', 'SINRFC9999', 'Zz', 'Prueba')");
    Database::ejecutar('INSERT INTO ca_integrantes (grupo_id, profesor_id, nombre) VALUES (?, ?, ?)', [$grupo, $ficha, \App\Core\Cifrado::cifrar('Zz Prueba', CuerposAcademicos::contextoNombre($grupo))]);
    $n = $nueva('alumno', 'zz.perfil.nuevo@uaemex.mx');
    Database::ejecutar("INSERT INTO profesor_declaraciones (usuario_id, profesor_id) VALUES (?, ?)", [$n, $ficha]);
    $entrar($n);
    $ok('esperando enlace como profesor: no se le piden datos de alumno', DatosRequeridos::tipo() === null);
    $entrar($admin);
    Database::ejecutar('INSERT INTO cuenta_verificacion (usuario_id,creado_en) VALUES (?,NOW())', [$n]);
    $ok('sin verificar el correo no se enlaza como profesor', $lanza(fn() => CargaRrhh::enlazar($n, $ficha)));
    Database::ejecutar("INSERT INTO profesor_correos (profesor_id, email) VALUES (?, 'zz.perfil.nuevo@uaemex.mx')", [$ficha]);
    \App\Core\Identidad::vincularDatos($n, false);
    \App\Core\Profesores::rolProfesor($n);
    $ok('ni su correo del directorio le da funciones sin verificar', Database::valor('SELECT rol FROM usuarios WHERE id = ?', [$n]) === 'alumno'
        && !Database::valor('SELECT usuario_id FROM profesores WHERE id = ?', [$ficha]));
    Database::ejecutar('DELETE FROM profesor_correos WHERE profesor_id = ?', [$ficha]);
    Database::ejecutar('UPDATE cuenta_verificacion SET verificado_en = NOW() WHERE usuario_id = ?', [$n]);
    $al = $nueva('alumno', 'zz.perfil.falso@alumno.uaemex.mx');
    Database::ejecutar("INSERT INTO profesor_declaraciones (usuario_id, profesor_id) VALUES (?, ?)", [$al, $ficha]);
    $entrar($al);
    $ok('con correo de alumno se le piden datos de alumno aunque diga ser profesor', DatosRequeridos::tipo() === 'alumno');
    $entrar($admin);
    $ok('con correo de alumno no se enlaza como profesor', $lanza(fn() => CargaRrhh::enlazar($al, $ficha)));
    $avisos = fn() => array_filter(\App\Modules\Profesores\ProfesoresController::pendientes(), fn($i) => $i['enlace'] === 'profesores/rrhh');
    $libre = $nueva('alumno', 'zz.perfil.porenlazar@uaemex.mx');
    Database::ejecutar('INSERT INTO profesor_declaraciones (usuario_id, profesor_id) VALUES (?, ?)', [$libre, $ficha]);
    if (!empty($s)) {
        $entrar($s);
        $ok('el Subdirector ve en pendientes la cuenta por confirmar', (bool) $avisos());
    }
    $entrar($al);
    $ok('un alumno no recibe ese pendiente', !$avisos());
    Database::ejecutar('DELETE FROM profesor_declaraciones WHERE usuario_id = ?', [$libre]);
    $entrar($admin);
    CargaRrhh::enlazar($n, $ficha);
    $ok('al enlazar entra a su Cuerpo Académico', (bool) Database::valor('SELECT 1 FROM firma_grupo_miembros WHERE grupo_id = ? AND usuario_id = ?', [$grupo, $n]));
    $ok('y figura una sola vez como integrante', count(CuerposAcademicos::integrantes($grupo)) === 1);
    $entrar($n);
    $ok('ya enlazado se le piden los datos de profesor', DatosRequeridos::tipo() === 'profesor');

    $ad = (int) Database::valor("SELECT id FROM usuarios WHERE rol='admin' AND activo=1 ORDER BY id LIMIT 1");
    $entrar($ad);
    $ok('administración: no se le piden datos', !DatosRequeridos::pendiente());
    $faltan = array_diff(['titulacion/licenciatura', 'titulacion/estado', 'titulacion/pendientes', 'titulacion/revision', 'titulacion/comision',
        'titulacion/seguimiento', 'titulacion/gestion', 'titulacion/protocolos', 'titulacion/expedientes', 'titulacion/oficios', 'titulacion/estructura', 'titulacion/configuracion'], $rutas());
    $ok('administración ve todas las funciones de titulación' . ($faltan ? ' (faltan: ' . implode(', ', $faltan) . ')' : ''), !$faltan);
} finally {
    $pdo->rollBack();
}
echo $fallos ? "$fallos fallas\n" : "Todo bien\n";
exit($fallos ? 1 : 0);
