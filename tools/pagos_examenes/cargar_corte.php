<?php
/**
 * Abre un corte de «Pagos de exámenes» con datos ya sumados, cuando se sacaron del reporte sin pasar por datos.xlsx.
 * Se ejecuta en producción con `python tools/subir/subir.py php tools/pagos_examenes/cargar_corte.php` (o en local con
 * php -r) y lee la variable $carga = ['periodo' => '2026B', 'renglones' => "ICI|PROFESOR|MATERIA|n\n…", 'huellas' => "h1,h2\n…"].
 * Cada línea de huellas corresponde a la misma línea de renglones. Igual que la carga desde la página: no repite pagos.
 */
use App\Modules\Herramientas\PagosExamenes;

return (static function (array $carga): array {
    $r = explode("\n", trim($carga['renglones']));
    $h = explode("\n", trim($carga['huellas']));
    if (count($r) !== count($h)) {
        throw new RuntimeException('Renglones y huellas no coinciden.');
    }
    $pagos = [];
    foreach ($r as $i => $linea) {
        [$carrera, $profesor, $materia, $n] = explode('|', trim($linea));
        $huellas = explode(',', trim($h[$i]));
        if (count($huellas) !== (int) $n) {
            throw new RuntimeException('La línea ' . ($i + 1) . ' no trae una huella por examen.');
        }
        foreach ($huellas as $x) {
            if (!preg_match('/^[0-9a-f]{16}$/D', $x) || isset($pagos[$x])) {
                throw new RuntimeException('Huella repetida o mal escrita en la línea ' . ($i + 1) . '.');
            }
            $pagos[$x] = $carrera . '|' . $profesor . '|' . $materia;
        }
    }
    return PagosExamenes::guardar((string) $carga['periodo'], ['pagos' => $pagos, 'otros' => (int) ($carga['otros'] ?? 0), 'sin_profesor' => (int) ($carga['sin_profesor'] ?? 0)], null);
});
