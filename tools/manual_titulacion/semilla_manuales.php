<?php
/**
 * Prepara una COPIA LOCAL del sitio para tomar las capturas de los manuales (licenciatura y posgrado). Es destructiva: vacía
 * todos los trámites tit_* y pos_* (conserva la configuración: documentos, textos, plantillas, reglas de sínodo), sus archivos
 * y las cuentas de ejemplo. Por eso solo corre sobre la base «plataforma_fi_manuales», nunca sobre la de trabajo.
 *
 *  1. Crea una base «plataforma_fi_manuales» con la estructura de database/ y solo las tablas de configuración (sin personas).
 *  2. Copia app/, public/, lib/ y tools/manual_* a otra carpeta, con su propio app/config.local.php (esa base, sin token de
 *     correo, app.debug = true, titulacion.recepcion_protocolos_siempre = true) y su propio storage/.
 *  3. En esa copia: MANUAL_CLAVE=... php tools/manual_titulacion/semilla_manuales.php
 *
 * Crea las cuentas de ejemplo (todas se apellidan «Ejemplo») con la contraseña de MANUAL_CLAVE, su perfil completo, la comisión
 * de protocolos y la coordinación de Computación, el NAB de los programas de posgrado y los ajustes de Posgrado que salen en los
 * oficios. Las capturas (recorrido.py) entran con esa misma contraseña por la pantalla de inicio de sesión.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\AccessControl;
use App\Core\App;
use App\Core\Database;

$config = require APP_RAIZ . '/config.php';
(new ReflectionProperty(App::class, 'config'))->setValue(null, $config);
$db = (string) ($config['db']['nombre'] ?? '');
if ($db !== 'plataforma_fi_manuales') {
    exit("Base «{$db}» no permitida: la semilla borra trámites y solo corre sobre «plataforma_fi_manuales».\n");
}
$clave = (string) getenv('MANUAL_CLAVE');
if (strlen($clave) < 10) {
    exit("Define MANUAL_CLAVE: la contraseña de prueba (10 caracteres o más) de las cuentas de ejemplo.\n");
}
$storage = (string) $config['archivos']['storage'];

$ajustes = [
    'titulacion_examen_espacio' => '1,6',   // dos lugares, para que se vea que el pasante elige
    'posgrado_coordinador_nombre' => 'Dra. Rocío Ejemplo Luna',
    'posgrado_coordinador_cargo' => 'Coordinadora de Estudios Avanzados F.I.',
    'posgrado_coordinador_correo' => 'rocio.ejemplo@uaemex.mx',
    'posgrado_apoyo_nombre' => 'Mtra. Marisol Ejemplo Castañeda',
    'posgrado_apoyo_correos' => 'marisol.ejemplo@uaemex.mx',
    'posgrado_apoyo_telefono' => '722 000 00 00 extensión 0000',
];

// [correo, nombre, grado, género, rol, clave de dependencia o null, siglas del programa o null]
$cuentas = [
    ['prueba.jefatura.titulacion@uaemex.mx', 'Mtra. Rosa Ejemplo Galindo', 'Mtra.', 'femenino', 'titular', 'departamento_de_evaluacion_profesional_y_grado', null],
    ['prueba.apoyo.titulacion@uaemex.mx', 'Lic. Mario Ejemplo Ruiz', 'Lic.', 'masculino', 'operativo', 'departamento_de_evaluacion_profesional_y_grado', null],
    ['apoyo.titulacion@uaemex.mx', 'Lic. Norma Ejemplo Sosa', 'Lic.', 'femenino', 'operativo', 'departamento_de_evaluacion_profesional_y_grado', null],
    ['prueba.subdirector.academico@uaemex.mx', 'Dr. Ernesto Ejemplo Díaz', 'Dr.', 'masculino', 'titular', 'subdireccion_academica', null],
    ['prueba.director@uaemex.mx', 'Dra. Verónica Ejemplo Ibarra', 'Dra.', 'femenino', 'titular', 'direccion', null],
    ['prueba.coordinador.computacion@uaemex.mx', 'Dr. Luis Ejemplo Arriaga', 'Dr.', 'masculino', 'profesor', null, null],
    ['prueba.encargada.comision@uaemex.mx', 'Dra. Marta Ejemplo Robles', 'Dra.', 'femenino', 'profesor', null, null],
    ['prueba.evaluador1@uaemex.mx', 'Dr. Pablo Ejemplo Andrade', 'Dr.', 'masculino', 'profesor', null, null],
    ['prueba.evaluador2@uaemex.mx', 'M. en C. Ana Ejemplo Ferrer', 'M. en C.', 'femenino', 'profesor', null, null],
    ['prueba.evaluador3@uaemex.mx', 'Dra. Irene Ejemplo Vargas', 'Dra.', 'femenino', 'profesor', null, null],
    ['prueba.asesor@uaemex.mx', 'Dr. Raúl Ejemplo Medina', 'Dr.', 'masculino', 'profesor', null, null],
    ['prueba.coasesor@uaemex.mx', 'Dra. Julia Ejemplo Paredes', 'Dra.', 'femenino', 'profesor', null, null],
    ['prueba.sinodal1@uaemex.mx', 'Dr. Sergio Ejemplo Cárdenas', 'Dr.', 'masculino', 'profesor', null, null],
    ['prueba.sinodal2@uaemex.mx', 'Dra. Laura Ejemplo Quintero', 'Dra.', 'femenino', 'profesor', null, null],
    ['prueba.sinodal3@uaemex.mx', 'M. en I. Tomás Ejemplo Rendón', 'M. en I.', 'masculino', 'profesor', null, null],
    ['admin.local@uaemex.mx', 'Ing. Adrián Ejemplo Prieto', 'Ing.', 'masculino', 'admin', 'direccion', null],
    // Pasantes de licenciatura: uno por opción y uno para borrar, pausar y retomar.
    ['prueba.pasante.aprovechamiento@alumno.uaemex.mx', 'Alicia Ejemplo Morales', '', 'femenino', 'alumno', null, 'ICO'],
    ['prueba.pasante.egel@alumno.uaemex.mx', 'Eduardo Ejemplo Rangel', '', 'masculino', 'alumno', null, 'ICO'],
    ['prueba.pasante.creditos@alumno.uaemex.mx', 'Carla Ejemplo Benítez', '', 'femenino', 'alumno', null, 'ICO'],
    ['prueba.pasante.articulo@alumno.uaemex.mx', 'Arturo Ejemplo Delgado', '', 'masculino', 'alumno', null, 'ICO'],
    ['prueba.pasante.ensayo@alumno.uaemex.mx', 'Elisa Ejemplo Navarro', '', 'femenino', 'alumno', null, 'ICO'],
    ['prueba.pasante.memoria@alumno.uaemex.mx', 'Mateo Ejemplo Guerrero', '', 'masculino', 'alumno', null, 'ICO'],
    ['prueba.pasante.aplicacion@alumno.uaemex.mx', 'Andrea Ejemplo Campos', '', 'femenino', 'alumno', null, 'ICO'],
    ['prueba.pasante.autoempleo@alumno.uaemex.mx', 'Aurelio Ejemplo Sandoval', '', 'masculino', 'alumno', null, 'ICO'],
    ['prueba.pasante.residencia@alumno.uaemex.mx', 'Regina Ejemplo Montiel', '', 'femenino', 'alumno', null, 'ICO'],
    ['prueba.pasante.tesina@alumno.uaemex.mx', 'Tadeo Ejemplo Estrada', '', 'masculino', 'alumno', null, 'ICO'],
    ['prueba.pasante.tesis@alumno.uaemex.mx', 'Teresa Ejemplo Hinojosa', '', 'femenino', 'alumno', null, 'ICO'],
    ['licenciatura@alumno.uaemex.mx', 'Lucía Ejemplo Herrera', '', 'femenino', 'alumno', null, 'ICO'],
    // Posgrado: Coordinación, Auxiliar, coordinación del programa, dirección de tesis y sínodo.
    ['rocio.ejemplo@uaemex.mx', 'Dra. Rocío Ejemplo Luna', 'Dra.', 'femenino', 'titular', 'coordinacion_de_estudios_avanzados', null],
    ['marisol.ejemplo@uaemex.mx', 'Mtra. Marisol Ejemplo Castañeda', 'Mtra.', 'femenino', 'operativo', 'apoyo_a_grado', null],
    ['dario.ejemplo@uaemex.mx', 'Dr. Darío Ejemplo Ponce', 'Dr.', 'masculino', 'profesor', null, null],
    ['celia.ejemplo@uaemex.mx', 'Dra. Celia Ejemplo Ríos', 'Dra.', 'femenino', 'profesor', null, null],
    ['saul.ejemplo@uaemex.mx', 'Dr. Saúl Ejemplo Bravo', 'Dr.', 'masculino', 'profesor', null, null],
    ['ines.ejemplo@uaemex.mx', 'Dra. Inés Ejemplo Gil', 'Dra.', 'femenino', 'profesor', null, null],
    ['tobias.ejemplo@uaemex.mx', 'Dr. Tobías Ejemplo Aguilar', 'Dr.', 'masculino', 'profesor', null, null],
    ['paulina.ejemplo@uaemex.mx', 'Dra. Paulina Ejemplo Soto', 'Dra.', 'femenino', 'profesor', null, null],
    ['abel.ejemplo@uaemex.mx', 'Dr. Abel Ejemplo Montes', 'Dr.', 'masculino', 'profesor', null, null],
    // Egresados de posgrado: uno por modalidad (el de artículos, de doctorado) y uno para borrar, pausar y retomar.
    ['marco.ejemplo@alumno.uaemex.mx', 'Marco Ejemplo Juárez', '', 'masculino', 'alumno', null, 'MMT'],
    ['dora.ejemplo@alumno.uaemex.mx', 'Dora Ejemplo Valdés', '', 'femenino', 'alumno', null, 'DCI'],
    ['ivan.ejemplo@alumno.uaemex.mx', 'Iván Ejemplo Ledesma', '', 'masculino', 'alumno', null, 'MMT'],
    ['paula.ejemplo@alumno.uaemex.mx', 'Paula Ejemplo Sierra', '', 'femenino', 'alumno', null, 'MMT'],
    ['hugo.ejemplo@alumno.uaemex.mx', 'Hugo Ejemplo Barrera', '', 'masculino', 'alumno', null, 'MMT'],
    ['ruben.ejemplo@alumno.uaemex.mx', 'Rubén Ejemplo Toledo', '', 'masculino', 'alumno', null, 'DCI'],
    // Sin trámite: para probar que descargar manuales no crea registros.
    ['prueba.pasante.nuevo@alumno.uaemex.mx', 'Sofía Ejemplo Ibarra', '', 'femenino', 'alumno', null, 'ICO'],
];

AccessControl::internal(function () use ($cuentas, $ajustes, $storage, $clave): void {
    // 1. Datos de trámites (no la configuración).
    $conservar = ['tit_docs_cfg', 'tit_constancia_textos', 'tit_plantillas_mensaje', 'tit_asistentes', 'tit_piloto', 'tit_config_bitacora', 'tit_comision_miembros'];
    Database::ejecutar('SET FOREIGN_KEY_CHECKS = 0');
    foreach (Database::todas("SHOW TABLES LIKE 'tit\\_%'") as $r) {
        $t = (string) array_values($r)[0];
        if (!in_array($t, $conservar, true)) {
            Database::ejecutar("TRUNCATE TABLE `$t`");
        }
    }
    foreach (Database::todas("SHOW TABLES LIKE 'pos\\_%'") as $r) {
        Database::ejecutar('TRUNCATE TABLE `' . array_values($r)[0] . '`');
    }
    Database::ejecutar('SET FOREIGN_KEY_CHECKS = 1');
    foreach (['consejos_solicitudes', 'consejos_asuntos', 'consejos_reuniones'] as $t) {
        Database::ejecutar("DELETE FROM `$t`");
    }
    Database::ejecutar("DELETE FROM esp_reservas WHERE origen = 'titulacion'");
    foreach (['notificaciones', 'acceso_limites', 'firma_autografas', 'usuario_garabatos'] as $t) {
        Database::ejecutar("DELETE FROM `$t`");
    }
    foreach (['titulacion', 'posgrado'] as $carpeta) {
        $base = $storage . '/' . $carpeta;
        foreach (glob($base . '/*', GLOB_ONLYDIR) ?: [] as $d) {
            if (preg_match('#/\d+$#', $d)) {
                exec('rm -rf ' . escapeshellarg($d));
            }
        }
    }
    foreach (['titulacion-correos.log', 'posgrado-correos.log'] as $l) {
        @file_put_contents($storage . '/logs/' . $l, '');
    }

    // 2. Cuentas.
    $depto = static fn(?string $c): int => $c ? (int) Database::valor('SELECT id FROM departamentos WHERE clave = ?', [$c]) : 0;
    $prog = static fn(?string $s): ?int => $s ? ((int) Database::valor('SELECT id FROM programas WHERE siglas = ?', [$s]) ?: null) : null;
    $numeros = ['marco.ejemplo@alumno.uaemex.mx' => '1820456', 'ivan.ejemplo@alumno.uaemex.mx' => '1820511', 'paula.ejemplo@alumno.uaemex.mx' => '1820533',
        'dora.ejemplo@alumno.uaemex.mx' => '1620117', 'hugo.ejemplo@alumno.uaemex.mx' => '1820599', 'licenciatura@alumno.uaemex.mx' => '2011020'];
    // Los pasantes de licenciatura, con el número de cuenta que capturan en su trámite (recorrido.py).
    foreach (['aprovechamiento' => 1, 'egel' => 2, 'creditos' => 3, 'articulo' => 4, 'ensayo' => 5, 'memoria' => 6, 'aplicacion' => 7, 'autoempleo' => 8, 'tesis' => 9, 'residencia' => 10, 'tesina' => 11] as $op => $n) {
        $numeros["prueba.pasante.$op@alumno.uaemex.mx"] = (string) (2011000 + $n);
    }
    foreach ($cuentas as [$email, $nombre, $grado, $genero, $rol, $dep, $siglas]) {
        $id = Database::valor('SELECT id FROM usuarios WHERE email = ?', [$email]);
        // «permite_contrasena» y un número alto de ingresos: el recorrido entra con contraseña, sin segundo factor.
        $datos = [$nombre, $grado, $genero, $rol, $depto($dep), $prog($siglas), password_hash($clave, PASSWORD_DEFAULT)];
        if ($id) {
            Database::ejecutar('UPDATE usuarios SET nombre = ?, grado = ?, genero = ?, rol = ?, departamento_id = ?, programa_id = ?, password_hash = ?, activo = 1, permite_contrasena = 1, logins_contrasena_restantes = 200, totp_secret = NULL, fise_vigencia = NULL, fise_avisada = NULL WHERE id = ?',
                [...$datos, $id]);
        } else {
            $id = Database::ejecutar('INSERT INTO usuarios (nombre, grado, genero, rol, departamento_id, programa_id, password_hash, email, activo, permite_contrasena, logins_contrasena_restantes) VALUES (?,?,?,?,?,?,?,?,1,1,200)',
                [...$datos, $email]);
        }
        $id = (int) $id;
        Database::ejecutar('REPLACE INTO cuenta_verificacion (usuario_id, creado_en, verificado_en) VALUES (?, NOW(), NOW())', [$id]);
        Database::ejecutar("INSERT IGNORE INTO usuario_correos (usuario_id, email, principal, origen) VALUES (?, ?, 1, 'cuenta')", [$id, $email]);
        // Perfil completo: sin esto el sitio manda primero a «Completa tu perfil».
        if ($rol === 'alumno') {
            Database::ejecutar("REPLACE INTO aviso_preferencias (usuario_id, semestre, periodo, concluyo_estudios, temas, notificar, actualizado_en) VALUES (?, NULL, ?, 1, '', 1, NOW())",
                [$id, \App\Modules\Eventos\Clasificacion::periodo()]);
            // Número de cuenta ya validado (el que usan los recorridos): sin él, cada página lo pide en una franja.
            if (\App\Core\PadronAlumnos::deUsuario($id) === null) {
                \App\Core\PadronAlumnos::declarar($id, $numeros[$email] ?? '17' . str_pad((string) $id, 5, '0', STR_PAD_LEFT), $nombre);
                \App\Core\PadronAlumnos::resolver($id, true, $id);
            }
        } elseif ($rol === 'profesor') {
            $nada = ['tiene' => 'no', 'nivel' => '', 'inicio' => '', 'fin' => '', 'renueva' => ''];
            \App\Modules\Perfil\Reconocimientos::guardar($id, ['snii' => $nada, 'prodep' => $nada]);
            if (!Database::valor('SELECT 1 FROM programa_profesores WHERE usuario_id = ? AND activo = 1', [$id])) {
                Database::ejecutar("INSERT INTO programa_profesores (programa_id, usuario_id, tipo_vinculo, fecha_inicio, activo) VALUES (?, ?, 'docente', '2026-01-01', 1)", [$prog('ICO'), $id]);
            }
        }
    }
    // El pie del menú muestra la dependencia: la de la Auxiliar, con su nombre vigente.
    Database::ejecutar("UPDATE departamentos SET nombre = 'Auxiliar de Estudios Avanzados' WHERE clave = 'apoyo_a_grado'");
    // Titulares de su dependencia: de ahí sale quién es hoy Director, Subdirector o jefatura.
    Database::ejecutar('DELETE FROM departamento_responsables');
    Database::ejecutar("INSERT INTO departamento_responsables (departamento_id, usuario_id, cargo, fecha_inicio, activo) SELECT departamento_id, id, 'titular', '2026-01-01', 1 FROM usuarios WHERE rol = 'titular' AND departamento_id > 0 AND activo = 1");
    // Núcleo Académico Básico de los programas de posgrado de los recorridos.
    foreach (['MMT', 'DCI'] as $siglas) {
        $organo = (int) Database::valor("SELECT id FROM programa_organos WHERE programa_id = ? AND tipo = 'NAB' AND activo = 1", [$prog($siglas)]);
        Database::ejecutar('DELETE FROM programa_organo_miembros WHERE organo_id = ?', [$organo]);
        foreach (['dario', 'celia', 'saul', 'ines', 'paulina', 'abel'] as $quien) {
            Database::ejecutar("INSERT INTO programa_organo_miembros (organo_id, usuario_id, fecha_inicio, activo) SELECT ?, id, '2026-01-01', 1 FROM usuarios WHERE email = ?", [$organo, $quien . '.ejemplo@uaemex.mx']);
        }
    }
    // Reglas de sínodo de cada programa como las deja la migración 101.
    Database::ejecutar('DELETE FROM pos_programa_sinodo');
    Database::ejecutar("INSERT INTO pos_programa_sinodo (programa_id, solo_uno_director) SELECT id, siglas IN ('MCI', 'DCI', 'DCTBC', 'MIAA') FROM programas WHERE nivel = 'posgrado' AND siglas IN ('MCI', 'DCI', 'DCTBC', 'MIAA', 'MICS', 'MMT')");
    // Comisión de revisión de protocolos de Computación y Coordinador de Docencia de Ingeniería en Computación.
    Database::ejecutar("DELETE FROM tit_comision_miembros WHERE carrera = 'computacion' AND email LIKE 'prueba.%'");
    foreach ([['prueba.encargada.comision@uaemex.mx', 'encargado'], ['prueba.evaluador1@uaemex.mx', 'miembro'], ['prueba.evaluador2@uaemex.mx', 'miembro'], ['prueba.evaluador3@uaemex.mx', 'miembro']] as [$c, $r]) {
        Database::ejecutar("INSERT INTO tit_comision_miembros (carrera, nombre, email, rol) SELECT 'computacion', nombre, email, ? FROM usuarios WHERE email = ?", [$r, $c]);
    }
    $ico = (int) Database::valor("SELECT id FROM programas WHERE siglas = 'ICO'");
    $coord = (int) Database::valor("SELECT id FROM usuarios WHERE email = 'prueba.coordinador.computacion@uaemex.mx'");
    Database::ejecutar("UPDATE programa_responsables SET activo = 0 WHERE programa_id = ? AND cargo = 'coordinador' AND usuario_id <> ?", [$ico, $coord]);
    if (!Database::valor("SELECT id FROM programa_responsables WHERE programa_id = ? AND usuario_id = ? AND cargo = 'coordinador'", [$ico, $coord])) {
        Database::ejecutar("INSERT INTO programa_responsables (programa_id, usuario_id, cargo, fecha_inicio, activo) VALUES (?, ?, 'coordinador', '2026-01-01', 1)", [$ico, $coord]);
    } else {
        Database::ejecutar("UPDATE programa_responsables SET activo = 1, fecha_fin = NULL WHERE programa_id = ? AND usuario_id = ? AND cargo = 'coordinador'", [$ico, $coord]);
    }

    // 3. Ajustes de Posgrado que aparecen en los oficios.
    foreach ($ajustes as $k => $v) {
        Database::ejecutar('INSERT INTO ajustes (clave, valor, descripcion) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$k, $v, 'Datos ficticios de pruebas']);
    }
});
echo "Listo: tablas tit_*/pos_* vacías, " . count($cuentas) . " cuentas con nombres ficticios y ajustes de Posgrado de prueba.\n";
