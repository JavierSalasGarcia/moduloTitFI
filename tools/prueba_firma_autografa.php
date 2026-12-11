<?php
declare(strict_types=1);

/**
 * Prueba de la firma autógrafa quemada (docs/FIRMA_AUTOGRAFA.md), sin base de datos ni sesión:
 *
 *   php tools/prueba_firma_autografa.php <oficio.pdf> <trazo.png> <sello.(png|jpg)> <salida.pdf> [semilla] [--firma=x,y,w,h] [--sello=x,y,w,h] [--qr=url] [--pagina=n]
 *
 * Las cajas van en mm desde la esquina superior izquierda de la página. Necesita Ghostscript (`gs`) o la variable TRAZAFI_GS.
 */
define('APP_RAIZ', dirname(__DIR__) . '/app');
spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'App\\')) {
        $f = APP_RAIZ . '/' . str_replace('\\', '/', substr($c, 4)) . '.php';
        if (is_file($f)) {
            require $f;
        }
    }
});

use App\Modules\Oficios\Services\FirmaAutografa;
use App\Modules\Oficios\Services\Sello;

$pos = array_values(array_filter($argv, static fn($a) => !str_starts_with($a, '--')));
$opc = [];
foreach ($argv as $a) {
    if (preg_match('/^--(\w+)=(.+)$/', $a, $m)) {
        $opc[$m[1]] = $m[2];
    }
}
if (count($pos) < 5) {
    fwrite(STDERR, "Uso: php tools/prueba_firma_autografa.php oficio.pdf trazo.png sello.png salida.pdf [semilla] [--firma=x,y,w,h] [--sello=x,y,w,h] [--qr=url]\n");
    exit(1);
}
$caja = static function (string $v): array {
    [$x, $y, $w, $h] = array_map('floatval', explode(',', $v));
    return ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
};
$semilla = $pos[5] ?? 'ACAD/FI/PRUEBA/' . date('Y');
$t = microtime(true);
$pdf = FirmaAutografa::estampar((string) file_get_contents($pos[1]), [
    'semilla' => $semilla,
    'pagina_firma' => (int) ($opc['pagina'] ?? 0),
    'firma' => FirmaAutografa::limpiarTrazo((string) file_get_contents($pos[2])),
    'firma_caja' => $caja($opc['firma'] ?? '78,106,62,21'),
    'sello' => Sello::normalizar((string) file_get_contents($pos[3])),
    'sello_caja' => $caja($opc['sello'] ?? '165,110,24,30'),
    'sello_giro' => -4.0,
    'qr' => isset($opc['qr']) ? ['url' => $opc['qr'], 'x' => 190.9, 'y' => 257.4, 'lado' => 17.0,
        'leyenda' => ['Verifique este documento con el código QR', $semilla . ' · Página {p}']] : null,
    'titulo' => 'Oficio ' . $semilla,
    'autor' => 'Prueba',
]);
file_put_contents($pos[4], $pdf);
printf("%s: %s KB en %.1f s\n", $pos[4], number_format(strlen($pdf) / 1024, 0), microtime(true) - $t);
