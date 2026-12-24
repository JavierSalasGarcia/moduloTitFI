<?php
/**
 * Preparación de la base LOCAL para el video de «Pagos de exámenes» (docs/TUTORIALES_VIDEO.md). Mismas protecciones que
 * preparar.php: solo línea de comandos y solo bases locales de pruebas. motor.py la usa para las acciones `pex_*` de `preparar:`.
 * Todo es ficticio: profesores «Ejemplo», costos redondos y firmantes de ejemplo, en un periodo aparte (2090A) que es el que la
 * página muestra primero. No toca ningún otro periodo.
 *
 *   php tools/tutoriales/preparar_pagos.php pex_escena     deja el periodo con un primer reporte cargado y escribe
 *        tutoriales_youtube/_trabajo/archivos/datos.xlsx con esos pagos y los de la semana siguiente. Devuelve pex_periodo,
 *        pex_nuevo (el que se añade en el video), pex_desde_tecla y pex_hasta_tecla (la segunda semana)
 *   php tools/tutoriales/preparar_pagos.php pex_limpiar    quita los periodos ficticios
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
use App\Modules\Herramientas\PagosExamenes;

App::cargarConfiguracion();
$db = (string) App::config('db.nombre', '');
if (!in_array($db, ['plataforma_fi', 'fi_ux_test_20260909', 'titulacion'], true) || str_starts_with($db, 'u429286701')) {
    fwrite(STDERR, "Base «{$db}» no permitida: solo pruebas locales.\n");
    exit(1);
}
$accion = $argv[1] ?? '';

$r = AccessControl::internal(static function () use ($accion): array {
    $periodo = '2090A';
    $nuevo = '2090B';
    $limpiar = static function (): void {
        foreach (['pex_pagos', 'pex_cortes', 'pex_periodos'] as $t) {
            Database::ejecutar("DELETE FROM $t WHERE periodo LIKE '20%' AND periodo >= '2089A'");
        }
    };
    if (!in_array($accion, ['pex_escena', 'pex_limpiar'], true)) {
        throw new RuntimeException('Acción desconocida.');
    }
    $limpiar();
    if ($accion === 'pex_limpiar') {
        return ['limpio' => true];
    }
    // 2089A y 2089B solo ocupan lugar en «Configuración», para que en pantalla no asome un periodo real de la copia local.
    foreach (['2089A', '2089B', $periodo] as $p) {
        Database::ejecutar('INSERT INTO pex_periodos (periodo, costo_unitario, costo_titulo, costo_segundo, centro_costo, proyecto, elaboro, autorizo, cotejo) VALUES (?, 80, 90, 100, ?, ?, ?, ?, ?)',
            [$p, '00000', 'EJEMPLO', 'Lic. Renata Ejemplo', 'Dr. Aurelio Ejemplo', 'Mtra. Celia Ejemplo']);
    }

    // Los renglones del reporte: dos semanas de pagos. Ninguna columna trae datos de alumnos reales.
    $clases = [['ICI', 'INGENIERIA CIVIL', 'EJEMPLO ROJAS GABRIEL', 'ESTATICA'], ['ICI', 'INGENIERIA CIVIL', 'EJEMPLO LUNA IRENE', 'HIDRAULICA'],
        ['IME', 'INGENIERIA MECANICA', 'EJEMPLO ROJAS GABRIEL', 'TERMODINAMICA'], ['ICO', 'INGENIERIA EN COMPUTACION', 'EJEMPLO VEGA TOMAS', 'PROGRAMACION'],
        ['ICO', 'INGENIERIA EN COMPUTACION', 'EJEMPLO SOTO LAURA', 'BASES DE DATOS']];
    $filas = [['REFERENCIA', 'PERIODO', 'CONCEPTO', 'CLAVE_PLAN', 'PLAN_DE_ESTUDIOS', 'MATERIA', 'PROFESOR', 'FECHA_DE_PAGO']];
    for ($i = 0; $i < 84; $i++) {
        [$clave, $plan, $profesor, $materia] = $clases[$i % 5];
        $dia = $i < 48 ? 12 + $i % 5 : 19 + $i % 5;           // 12 al 16 y 19 al 23 de junio
        $concepto = $i % 12 === 7 ? 'EXAMEN A TITULO DE SUFICIENCIA' : 'EXAMEN EXTRAORDINARIO';
        $filas[] = ['EJEMPLO' . (1000 + $i), $periodo, $concepto, $clave, $plan, $materia, $profesor, sprintf('%02d/06/2090', $dia)];
    }
    $libro = static function (array $filas, string $ruta): void {
        $x = '';
        foreach ($filas as $n => $f) {
            $x .= '<row r="' . ($n + 1) . '">';
            foreach ($f as $c => $v) {
                $x .= '<c r="' . chr(65 + $c) . ($n + 1) . '" t="inlineStr"><is><t>' . htmlspecialchars($v, ENT_XML1) . '</t></is></c>';
            }
            $x .= '</row>';
        }
        $zip = new ZipArchive();
        if ($zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo escribir ' . basename($ruta));
        }
        $cab = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $zip->addFromString('[Content_Types].xml', $cab . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', $cab . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $cab . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="datos" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $cab . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $cab . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $x . '</sheetData></worksheet>');
        $zip->close();
    };
    $dir = dirname(__DIR__, 2) . '/tutoriales_youtube/_trabajo/archivos';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $libro(array_slice($filas, 0, 49), $dir . '/datos_primero.xlsx');      // el primer reporte, ya cargado
    foreach (PagosExamenes::leerExcel($dir . '/datos_primero.xlsx', 'datos.xlsx') as $p => $datos) {
        PagosExamenes::guardar((string) $p, $datos, null);
    }
    unlink($dir . '/datos_primero.xlsx');
    $libro($filas, $dir . '/datos.xlsx');                                 // el que se sube en el video: trae los de antes y los nuevos
    return ['pex_periodo' => $periodo, 'pex_nuevo' => $nuevo, 'pex_desde_tecla' => '19062090', 'pex_hasta_tecla' => '23062090'];
});
echo json_encode($r, JSON_UNESCAPED_UNICODE), "\n";
