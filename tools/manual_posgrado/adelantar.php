<?php
/** Solo para las capturas de los manuales: pone en hoy la fecha de una programación, para poder registrar el examen sin esperar.
 *  Corre únicamente sobre la base «plataforma_fi_manuales». Uso: php adelantar.php <trámite> <programacion_previo|programacion>
 *  Carga el sitio de la carpeta actual (la copia local), para usar su configuración. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require getcwd() . '/app/bootstrap.php';
use App\Core\App;
use App\Modules\Posgrado\PosgradoRepository;
$config = require APP_RAIZ . '/config.php';
(new ReflectionProperty(App::class, 'config'))->setValue(null, $config);
[$id, $hito] = [(int) ($argv[1] ?? 0), (string) ($argv[2] ?? '')];
if (($config['db']['nombre'] ?? '') !== 'plataforma_fi_manuales' || !in_array($hito, ['programacion_previo', 'programacion'], true)) {
    fwrite(STDERR, "Solo la base plataforma_fi_manuales.\n");
    exit(1);
}
\App\Core\AccessControl::internal(function () use ($id, $hito): void {
    $h = PosgradoRepository::hitos($id)[$hito] ?? null;
    if ($h === null) {
        fwrite(STDERR, "Sin ese hito.\n");
        exit(1);
    }
    PosgradoRepository::guardarHito($id, $hito, ['fecha' => date('Y-m-d')] + $h['datos'], (int) $h['completado_por']);
});
