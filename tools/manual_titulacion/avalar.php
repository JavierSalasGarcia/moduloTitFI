<?php
/** Solo para las capturas de los manuales: registra como caso de los Consejos la solicitud de aval de coasesoría de un trámite y la
 *  aprueba, para no esperar la sesión. Corre únicamente sobre la base «plataforma_fi_manuales». Uso: php avalar.php <trámite>
 *  Carga el sitio de la carpeta actual (la copia local), para usar su configuración. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require getcwd() . '/app/bootstrap.php';
use App\Core\App;
use App\Core\Database;
use App\Modules\Titulacion\Services\Coasesoria;
$config = require APP_RAIZ . '/config.php';
(new ReflectionProperty(App::class, 'config'))->setValue(null, $config);
$id = (int) ($argv[1] ?? 0);
if (($config['db']['nombre'] ?? '') !== 'plataforma_fi_manuales') {
    fwrite(STDERR, "Solo la base plataforma_fi_manuales.\n");
    exit(1);
}
\App\Core\AccessControl::internal(function () use ($id): void {
    $s = Coasesoria::solicitud($id);
    if ($s === null) {
        fwrite(STDERR, "Sin solicitud de coasesoría.\n");
        exit(1);
    }
    $r = Database::ejecutar("INSERT INTO consejos_reuniones (etiqueta, academico_fecha, academico_fin, gobierno_fecha, gobierno_fin, estado) VALUES ('Sesión de ejemplo', CURDATE(), NOW(), CURDATE(), NOW(), 'cerrada')");
    $a = Database::ejecutar("INSERT INTO consejos_asuntos (reunion_id, grupo, numero, origen, solicitud_id, solicitud_html, aval_academico, aprob_gobierno) VALUES (?, 'alumno', 1, 'academico', ?, ?, 'avala', 'aprueba')", [$r, (int) $s['id'], (string) $s['solicitud_html']]);
    Database::ejecutar("UPDATE consejos_solicitudes SET estado = 'incorporada', reunion_id = ?, asunto_id = ? WHERE id = ?", [$r, $a, (int) $s['id']]);
    Coasesoria::sincronizar($id);
});
