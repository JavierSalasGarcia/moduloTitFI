<?php
// Cron (diario, p. ej. 08:00 en días hábiles): php tools/recordar_revisiones.php
// Envía el recordatorio (correo + bandeja, con copia al responsable del comité) a quien no ha terminado su revisión de protocolo.
if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
$n = App\Modules\Titulacion\Services\RevisionRecordatorios::procesar();
echo date('c') . " recordatorios de revisión enviados: $n\n";
