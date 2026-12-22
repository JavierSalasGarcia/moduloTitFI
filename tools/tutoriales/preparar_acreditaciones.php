<?php
/**
 * Preparación de la base LOCAL para los videos de Acreditaciones (docs/TUTORIALES_VIDEO.md). Mismas protecciones que
 * preparar.php: solo línea de comandos, solo bases locales de pruebas y solo cuentas ficticias con «ejemplo» en el correo.
 * motor.py la usa para las acciones `acr_*` de `preparar:`. Imprime un JSON en la última línea.
 *
 *   php tools/tutoriales/preparar_acreditaciones.php acr_escenario <coordinación> <responsable> <colaboradora> <etapa> [criterio]
 *        deja el criterio (por omisión 1.5) de Ingeniería Mecánica con el CACEI, comisión 2027, en la etapa pedida:
 *          libre        sin postulaciones ni encargados, postulación abierta
 *          comision     responsable y colaboradora encargados, postulación cerrada y una evidencia ya validada (2027A)
 *          por_validar  lo anterior y una evidencia de la colaboradora en espera de revisión
 *        Las tres cuentas deben existir (preparar.php profesor …) y la primera coordinar la carrera (gui_coordina … IME).
 *        Devuelve programa, perfil, criterio_ruta (1-5), codigo (el de la ficha) y periodo.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
putenv('TRAZAFI_MAIL_TOKEN=');
require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\AccessControl;
use App\Core\App;
use App\Core\Database;
use App\Modules\Acreditaciones\Catalogo;
use App\Modules\Acreditaciones\Perfiles;

App::cargarConfiguracion();
$db = (string) App::config('db.nombre', '');
if (!in_array($db, ['plataforma_fi', 'fi_ux_test_20260909', 'titulacion'], true) || str_starts_with($db, 'u429286701')) {
    fwrite(STDERR, "Base «{$db}» no permitida: solo pruebas locales.\n");
    exit(1);
}
$accion = $argv[1] ?? '';
$correos = array_map(static fn ($c) => strtolower(trim((string) $c)), array_slice($argv, 2, 3));
foreach ($correos as $c) {
    if (!str_contains($c, 'ejemplo') || !filter_var($c, FILTER_VALIDATE_EMAIL)) {
        fwrite(STDERR, "Solo cuentas ficticias con «ejemplo» en el correo.\n");
        exit(1);
    }
}

$r = AccessControl::internal(function () use ($accion, $correos, $argv): array {
    if ($accion !== 'acr_escenario' || count($correos) < 3) {
        throw new RuntimeException('Uso: acr_escenario <coordinación> <responsable> <colaboradora> <etapa> [criterio]');
    }
    $etapa = (string) ($argv[5] ?? 'libre');
    $criterio = (string) ($argv[6] ?? '1.5');
    $perfil = 'cacei-mr2025';
    $anio = 2027;
    $periodo = '2027A';
    $prog = (int) Database::valor("SELECT id FROM programas WHERE siglas = 'IME' AND nivel = 'licenciatura'");
    [$coord, $resp, $colab] = array_map(static fn ($c) => (int) Database::valor('SELECT id FROM usuarios WHERE email = ?', [$c]), $correos);
    if (!$prog || !$coord || !$resp || !$colab) {
        throw new RuntimeException('Falta el programa IME o alguna de las tres cuentas.');
    }
    // Las tablas del módulo, por si la base local no tiene aún las migraciones 127 y 128 (son CREATE TABLE IF NOT EXISTS).
    foreach (['127_acreditaciones.sql', '128_acreditaciones_postulaciones.sql'] as $m) {
        $sql = preg_replace('/^--.*$/m', '', (string) file_get_contents(dirname(__DIR__, 2) . '/database/migrations/' . $m));
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $orden) {
            Database::ejecutar($orden);
        }
    }
    Perfiles::asignar($prog, $perfil, [], '2027-12');
    foreach (['acr_encargos', 'acr_evidencias', 'acr_cortes', 'acr_postulaciones', 'acr_cierres'] as $t) {
        Database::ejecutar("DELETE FROM {$t} WHERE programa_id = ?", [$prog]);
    }
    if (in_array($etapa, ['comision', 'por_validar'], true)) {
        Database::ejecutar("INSERT INTO acr_encargos (programa_id, perfil, criterio, aspecto, usuario_id, papel, anio, estado, asignado_por) VALUES (?, ?, ?, '', ?, 'responsable', ?, 'propuesto', ?)", [$prog, $perfil, $criterio, $resp, $anio, $coord]);
        Database::ejecutar("INSERT INTO acr_encargos (programa_id, perfil, criterio, aspecto, usuario_id, papel, anio, estado, asignado_por) VALUES (?, ?, ?, '', ?, 'colaborador', ?, 'propuesto', ?)", [$prog, $perfil, $criterio, $colab, $anio, $resp]);
        Database::ejecutar('INSERT INTO acr_cierres (programa_id, perfil, criterio, anio, cerrada_por, cerrada_en) VALUES (?, ?, ?, ?, ?, NOW())', [$prog, $perfil, $criterio, $anio, $coord]);
        $evidencia = static function (string $titulo, string $nombre, string $estado) use ($prog, $perfil, $criterio, $periodo, $colab, $resp): void {
            Database::ejecutar(
                "INSERT INTO acr_evidencias (programa_id, perfil, criterio, aspecto, periodo, titulo, archivo, nombre_original, bytes, subida_por, papel, subida_en, extemporanea, estado, revisada_por, revisada_en) VALUES (?, ?, ?, '', ?, ?, ?, ?, 184320, ?, 'colaborador', NOW(), 0, ?, ?, ?)",
                [$prog, $perfil, $criterio, $periodo, $titulo, bin2hex(random_bytes(12)) . '.pdf', $nombre, $colab, $estado, $estado === 'validada' ? $resp : null, $estado === 'validada' ? date('Y-m-d H:i:s') : null]
            );
        };
        $evidencia('Acta de la reunión de academia del periodo', 'IME_1-5_Acta_academia_2027A.pdf', 'validada');
        if ($etapa === 'por_validar') {
            $evidencia('Indicadores de trayectoria escolar del periodo', 'IME_1-5_Indicadores_2027A.pdf', 'subida');
        }
    }
    return ['programa' => $prog, 'perfil' => $perfil, 'criterio_ruta' => str_replace('.', '-', $criterio), 'codigo' => Catalogo::codigo($prog, $perfil, $criterio), 'periodo' => $periodo];
});
echo json_encode($r, JSON_UNESCAPED_UNICODE), "\n";
