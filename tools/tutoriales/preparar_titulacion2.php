<?php
/**
 * Preparación de la base LOCAL para los tutoriales del personal y del profesorado de titulación de licenciatura
 * (videos 12 y 13-A; docs/TUTORIALES_VIDEO.md). Mismas protecciones que preparar.php: solo línea de comandos, solo bases
 * locales de pruebas y solo cuentas ficticias con «ejemplo» en el correo. motor.py la usa para las acciones `tit2_*` de
 * `preparar:`. Complementa a preparar.php (que deja el trámite en una etapa con `tramite`) y no borra trámites ajenos:
 * solo toca el trámite más reciente de la cuenta indicada. Imprime un JSON en la última línea.
 *
 *   php tools/tutoriales/preparar_titulacion2.php tit2_personal <correo>
 *        concede a la cuenta la función «titulacion.personal» por un año (valida y coteja en «Validar trámites»)
 *   php tools/tutoriales/preparar_titulacion2.php tit2_sin_responsable <correo del pasante>
 *        quita el responsable de su trámite, para mostrar «Asignarme»
 *   php tools/tutoriales/preparar_titulacion2.php tit2_sinodal <correo del pasante> <correo del profesor>
 *        después de `personal <pasante> sinodo_previo` (preparar.php): el profesor entra al sínodo en lugar del primer
 *        propietario propuesto, el Coordinador de Docencia ratifica y la Subdirección firma los oficios; queda el oficio del
 *        profesor por firmar de recibido
 *   php tools/tutoriales/preparar_titulacion2.php tit2_fuera_comite <correo del profesor>
 *        lo da de baja del Comité de Revisión de Protocolos de Mecánica (el del video del profesor), para que su menú sea
 *        el de un profesor que no es revisor
 *   php tools/tutoriales/preparar_titulacion2.php tit2_vigencia <correo> <AAAA-MM-DD|vacia>
 *        fija (o borra) la vigencia de la firma electrónica UAEMéx registrada en el perfil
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

App::cargarConfiguracion();
$db = (string) App::config('db.nombre', '');
if (!in_array($db, ['plataforma_fi', 'fi_ux_test_20260909', 'titulacion'], true) || str_starts_with($db, 'u429286701')) {
    fwrite(STDERR, "Base «{$db}» no permitida: solo pruebas locales.\n");
    exit(1);
}
$accion = $argv[1] ?? '';
$correo = strtolower(trim((string) ($argv[2] ?? '')));
if (!str_contains($correo, 'ejemplo') || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Solo cuentas ficticias con «ejemplo» en el correo.\n");
    exit(1);
}

$r = AccessControl::internal(function () use ($accion, $correo, $argv): array {
    Database::ejecutar('DELETE FROM acceso_limites');
    $id = (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [$correo]);
    if (!$id) {
        throw new RuntimeException('No existe la cuenta ficticia ' . $correo);
    }
    // El trámite de licenciatura más reciente de la persona (el que dejó `tramite` de preparar.php).
    $tramite = static function () use ($id): int {
        $t = (int) Database::valor("SELECT id FROM tit_tramites WHERE alumno_id = ? AND estado = 'abierto' ORDER BY id DESC LIMIT 1", [$id]);
        if (!$t) {
            throw new RuntimeException('La cuenta no tiene un trámite abierto (usa primero «tramite» de preparar.php).');
        }
        return $t;
    };
    switch ($accion) {
        case 'tit2_personal':
            concesion($id, 'titulacion.personal');
            return ['personal' => $correo];

        case 'tit2_sin_responsable':
            $t = $tramite();
            Database::ejecutar('UPDATE tit_tramites SET responsable_id = NULL WHERE id = ?', [$t]);
            return ['tramite' => $t];

        case 'tit2_sinodal':
            $t = $tramite();
            $prof = Database::una('SELECT nombre, grado, genero, email FROM usuarios WHERE email = ?', [strtolower(trim((string) ($argv[3] ?? '')))]);
            if (!$prof || !str_contains((string) $prof['email'], 'ejemplo')) {
                throw new RuntimeException('Primero crea la cuenta ficticia del profesor con «profesor».');
            }
            $a = Database::una("SELECT * FROM tit_asignaciones_jurado WHERE tramite_id = ? AND estado = 'solicitada' ORDER BY id DESC LIMIT 1", [$t]);
            if (!$a) {
                throw new RuntimeException('No hay sínodo por ratificar (usa antes «personal <pasante> sinodo_previo»).');
            }
            $propuesta = json_decode((string) $a['propuesta'], true) ?: [];
            if (!in_array($prof['email'], array_column($propuesta, 'email'), true)) {
                $propuesta[0] = array_merge($propuesta[0], ['nombre' => $prof['nombre'], 'grado' => $prof['grado'], 'genero' => $prof['genero'], 'email' => $prof['email']]);
            }
            Database::ejecutar('UPDATE tit_asignaciones_jurado SET propuesta = ? WHERE id = ?', [json_encode($propuesta, JSON_UNESCAPED_UNICODE), (int) $a['id']]);
            $a = Database::una('SELECT * FROM tit_asignaciones_jurado WHERE id = ?', [(int) $a['id']]);
            $coord = Database::una('SELECT id, nombre, email, grado, genero FROM usuarios WHERE email = ?', [(string) $a['coord_email']])
                ?? throw new RuntimeException('Falta la cuenta del Coordinador de Docencia ' . $a['coord_email']);
            \App\Modules\Titulacion\Services\Jurado::firmarAsignacion($a, $coord, $propuesta);
            $sub = (int) (Database::valor("SELECT id FROM usuarios WHERE email = 'prueba.subdirector.academico@uaemex.mx'") ?: $id);
            foreach (Database::todas("SELECT id FROM tit_firmas_subdireccion WHERE tramite_id = ? AND estado = 'pendiente' AND formato = 'oficio_sinodal'", [$t]) as $f) {
                \App\Modules\Titulacion\Services\SubdireccionFirma::firmar((int) $f['id'], 'personal', $sub);
            }
            return ['tramite' => $t, 'sinodal' => (int) Database::valor('SELECT id FROM tit_sinodales WHERE asignacion_id = ? AND email = ?', [(int) $a['id'], $prof['email']])];

        case 'tit2_fuera_comite':
            Database::ejecutar("UPDATE tit_comision_miembros SET activo = 0 WHERE email = ? AND carrera = 'mecanica'", [$correo]);
            return ['fuera_comite' => $correo];

        case 'tit2_vigencia':
            $v = (string) ($argv[3] ?? '');
            Database::ejecutar('UPDATE usuarios SET fise_vigencia = ? WHERE id = ?', [$v === 'vacia' || $v === '' ? null : $v, $id]);
            return ['vigencia' => $v];
    }
    throw new InvalidArgumentException('Acción desconocida: ' . $accion);
});
echo json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";

/** Concesión vigente por un año (docs/CONCESIONES_DE_ACCESO.md); si ya la tiene, no se duplica. */
function concesion(int $usuarioId, string $funcion): void
{
    if (Database::valor('SELECT 1 FROM acceso_concesiones WHERE usuario_id = ? AND funcion = ? AND recurso_id IS NULL AND revocado_en IS NULL AND vigente_hasta >= CURDATE()', [$usuarioId, $funcion])) {
        return;
    }
    $otorga = (int) (Database::valor("SELECT id FROM usuarios WHERE email = 'admin.ejemplo@uaemex.mx'") ?: $usuarioId);
    Database::ejecutar(
        "INSERT INTO acceso_concesiones (usuario_id, funcion, permiso, motivo, otorgado_por, vigente_desde, vigente_hasta)
         VALUES (?, ?, 'usar', 'Tutoriales en video (base local)', ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 YEAR))",
        [$usuarioId, $funcion, $otorga]
    );
}
