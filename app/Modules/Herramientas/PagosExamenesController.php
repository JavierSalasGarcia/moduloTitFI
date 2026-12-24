<?php
declare(strict_types=1);

namespace App\Modules\Herramientas;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\View;

/** Pagos de exámenes extraordinarios: carga del reporte de Control Escolar por cortes y documentos para el pago (docs/PAGOS_EXAMENES.md). */
final class PagosExamenesController extends Controller
{
    private const RUTA = 'herramientas/pagos-examenes';

    /** Solo las Subdirecciones Académica y Administrativa y la administración; a los demás la página no les existe. */
    private function acceso(): void
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        if (!PagosExamenes::puedeEntrar()) {
            Audit::record('pagos_examenes::acceso', 'denegado', 'Pagos de exámenes');
            http_response_code(403);
            View::render('errores/403');
            exit;
        }
    }

    private function corte(string $id): array
    {
        $c = ctype_digit($id) ? PagosExamenes::corte((int) $id) : null;
        if (!$c) {
            http_response_code(404);
            View::render('errores/404');
            exit;
        }
        return $c;
    }

    public function index(): void
    {
        $this->acceso();
        $periodos = PagosExamenes::periodos();
        $pedido = (string) ($_GET['corte'] ?? '');
        $sel = null;
        foreach ($periodos as $p) {
            foreach ($p['cortes'] as $c) {
                if ($sel === null || (string) $c['id'] === $pedido) {
                    $sel = $c + ['costo_unitario' => $p['costo_unitario'], 'centro_costo' => $p['centro_costo'], 'proyecto' => $p['proyecto'],
                        'elaboro' => $p['elaboro'], 'autorizo' => $p['autorizo'], 'cotejo' => $p['cotejo'], 'ultimo' => $p['cortes'][0]['numero'], 'cortes' => count($p['cortes'])];
                }
            }
        }
        $carreras = $sel ? array_keys(PagosExamenes::cuadernos((string) $sel['periodo'], (float) $sel['costo_unitario'])[(int) $sel['numero']] ?? []) : [];
        $this->vista('pagos_examenes', ['titulo' => 'Pagos de exámenes', 'periodos' => $periodos, 'sel' => $sel, 'carreras' => $carreras]);
    }

    /** Carpeta comprimida con lo elegido de un corte: cuadernos por carrera en Excel y PDF, etiquetas y concentrado. */
    public function paquete(): void
    {
        $this->acceso();
        $c = $this->corte((string) ($_GET['corte'] ?? ''));
        $cuadernos = PagosExamenes::cuadernos((string) $c['periodo'], (float) $c['costo_unitario'])[(int) $c['numero']] ?? [];
        $carreras = array_values(array_intersect(array_keys($cuadernos), array_map('strval', (array) ($_GET['carreras'] ?? []))));
        $docs = array_values(array_intersect(['excel', 'pdf', 'etiquetas', 'concentrado'], array_map('strval', (array) ($_GET['docs'] ?? []))));
        $porCarrera = array_intersect($docs, ['excel', 'pdf']);
        if (!$docs || ($porCarrera && !$carreras) || (!$porCarrera && !array_intersect($docs, ['etiquetas', 'concentrado']))) {
            flash('error', 'Elige al menos una carrera y un tipo de archivo.');
            redirigir(self::RUTA . '?corte=' . $c['id']);
        }
        $base = 'Extraordinarios_' . $c['periodo'] . '_corte' . $c['numero'];
        $titulo = 'Pago de exámenes extraordinarios · Periodo ' . $c['periodo'] . ' · Corte ' . $c['numero'];
        $sub = 'Costo por examen: ' . PagosExamenes::dinero((float) $c['costo_unitario']) . ' · Fecha: ' . date('d/m/Y', (int) strtotime(PagosExamenesDocs::fecha($c))) . ' · «Cuaderno» es la carrera; renglón y página son los del cuaderno en PDF.';
        $tmp = (string) tempnam(sys_get_temp_dir(), 'pex');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            flash('error', 'No se pudo preparar la carpeta comprimida.');
            redirigir(self::RUTA . '?corte=' . $c['id']);
        }
        foreach ($carreras as $k) {
            if (in_array('excel', $docs, true)) {
                $zip->addFromString($base . '/' . $base . '_' . $k . '.xlsx', PagosExamenesDocs::excelFormato($c, $k, $cuadernos[$k]));
            }
            if (in_array('pdf', $docs, true)) {
                $zip->addFromString($base . '/' . $base . '_' . $k . '.pdf', PagosExamenesDocs::pdfCuadernos($c, [$k => $cuadernos[$k]]));
            }
        }
        if (array_intersect($docs, ['etiquetas', 'concentrado'])) {
            $conc = PagosExamenes::concentrado([(int) $c['numero'] => $cuadernos]);          // siempre de todos los profesores del corte
            if (in_array('etiquetas', $docs, true)) {
                $zip->addFromString($base . '/' . $base . '_etiquetas.pdf', PagosExamenesDocs::pdfEtiquetas($c, $conc));
            }
            if (in_array('concentrado', $docs, true)) {
                $zip->addFromString($base . '/' . $base . '_concentrado.pdf', PagosExamenesDocs::pdfConcentrado($titulo, $sub, $conc, false));
                $zip->addFromString($base . '/' . $base . '_concentrado.xlsx', PagosExamenesDocs::excelConcentrado($titulo, (float) $c['costo_unitario'], $conc));
            }
        }
        $zip->close();
        Audit::record('pagos_examenes::descargar', 'correcto', $base . '.zip (' . implode(', ', array_merge($porCarrera ? $carreras : [], $docs)) . ')');
        header('Content-Type: application/zip');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . $base . '.zip"');
        header('Content-Length: ' . (int) filesize($tmp));
        readfile($tmp);
        @unlink($tmp);
        exit;
    }

    /** Recibe el libro del reporte y abre un corte por cada periodo que traiga pagos nuevos. El archivo no se guarda. */
    public function cargar(): void
    {
        $this->acceso();
        $f = $_FILES['archivo'] ?? null;
        try {
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
                throw new \RuntimeException('Elige el archivo datos.xlsx que descargaste del reporte.');
            }
            $leido = PagosExamenes::leerExcel((string) $f['tmp_name'], (string) $f['name']);
            ksort($leido);
            $partes = [];
            $nuevos = 0;
            foreach ($leido as $periodo => $datos) {
                $r = PagosExamenes::guardar((string) $periodo, $datos, (int) (Auth::usuario()['id'] ?? 0) ?: null);
                $nuevos += $r['nuevos'];
                $avisos = array_filter([
                    $r['repetidos'] ? $r['repetidos'] . ' ya en un corte anterior' : '',
                    $datos['sin_profesor'] ? $datos['sin_profesor'] . ' sin profesor en el reporte, que entrarán en un corte posterior cuando lo tengan' : '',
                    $datos['otros'] ? $datos['otros'] . ' de otro tipo de examen' : '',
                ]);
                $partes[] = $periodo . ': ' . ($r['nuevos'] ? 'corte ' . $r['numero'] . ' con ' . $r['nuevos'] . ($r['nuevos'] === 1 ? ' examen nuevo' : ' exámenes nuevos') : 'sin exámenes nuevos') . ($avisos ? ' (además, ' . implode('; ', $avisos) . ')' : '');
            }
            Audit::record('pagos_examenes::cargar', 'correcto', implode(' | ', $partes));
            flash($nuevos ? 'exito' : 'info', implode('. ', $partes) . '.');
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
        } catch (\Throwable $e) {
            error_log('Pagos de exámenes, carga: ' . $e->getMessage());
            flash('error', 'No fue posible leer el archivo.');
        }
        redirigir(self::RUTA);
    }

    public function datos(string $id): void
    {
        $this->acceso();
        $c = $this->corte($id);
        try {
            PagosExamenes::ajustar($c, $_POST);
            Audit::record('pagos_examenes::datos', 'correcto', $c['periodo'] . ' corte ' . $c['numero']);
            flash('exito', 'Datos del formato guardados.');
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir(self::RUTA . '?corte=' . $c['id']);
    }

    public function eliminar(string $id): void
    {
        $this->acceso();
        $c = $this->corte($id);
        try {
            PagosExamenes::eliminar($c);
            Audit::record('pagos_examenes::eliminar', 'correcto', $c['periodo'] . ' corte ' . $c['numero'] . ' (' . $c['examenes'] . ' exámenes)');
            flash('exito', 'Se retiró el corte ' . $c['numero'] . ' de ' . $c['periodo'] . '. Sus pagos vuelven a estar pendientes de incluir.');
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir(self::RUTA);
    }

    /** Documentos de un corte: excel-ICI, pdf-ICI, cuadernos, concentrado-pdf, concentrado-excel y etiquetas. */
    public function documento(string $id, string $documento): void
    {
        $this->acceso();
        $c = $this->corte($id);
        $cuadernos = PagosExamenes::cuadernos((string) $c['periodo'], (float) $c['costo_unitario'])[(int) $c['numero']] ?? [];
        $base = 'Extraordinarios_' . $c['periodo'] . '_corte' . $c['numero'];
        $titulo = 'Pago de exámenes extraordinarios · Periodo ' . $c['periodo'] . ' · Corte ' . $c['numero'];
        $sub = 'Costo por examen: ' . PagosExamenes::dinero((float) $c['costo_unitario']) . ' · Fecha: ' . date('d/m/Y', (int) strtotime(PagosExamenesDocs::fecha($c))) . ' · «Cuaderno» es la carrera; renglón y página son los del cuaderno en PDF.';
        $conc = PagosExamenes::concentrado([(int) $c['numero'] => $cuadernos]);
        if (preg_match('/^(excel|pdf)-([A-Z]{3,4})$/D', $documento, $m) && isset($cuadernos[$m[2]])) {
            $m[1] === 'excel'
                ? $this->enviar(PagosExamenesDocs::excelFormato($c, $m[2], $cuadernos[$m[2]]), $base . '_' . $m[2] . '.xlsx')
                : $this->enviar(PagosExamenesDocs::pdfCuadernos($c, [$m[2] => $cuadernos[$m[2]]]), $base . '_' . $m[2] . '.pdf');
        }
        match ($documento) {
            'cuadernos' => $this->enviar(PagosExamenesDocs::pdfCuadernos($c, $cuadernos), $base . '_cuadernos.pdf'),
            'concentrado-pdf' => $this->enviar(PagosExamenesDocs::pdfConcentrado($titulo, $sub, $conc, false), $base . '_concentrado.pdf'),
            'concentrado-excel' => $this->enviar(PagosExamenesDocs::excelConcentrado($titulo, (float) $c['costo_unitario'], $conc), $base . '_concentrado.xlsx'),
            'etiquetas' => $this->enviar(PagosExamenesDocs::pdfEtiquetas($c, $conc), $base . '_etiquetas.pdf'),
            default => null,
        };
        http_response_code(404);
        View::render('errores/404');
    }

    /** Concentrado de todo el periodo (todos sus cortes): concentrado-pdf o concentrado-excel. */
    public function periodo(string $periodo, string $documento): void
    {
        $this->acceso();
        $p = PagosExamenes::periodo($periodo);
        if (!$p || !in_array($documento, ['concentrado-pdf', 'concentrado-excel'], true)) {
            http_response_code(404);
            View::render('errores/404');
            return;
        }
        $conc = PagosExamenes::concentrado(PagosExamenes::cuadernos($periodo, (float) $p['costo_unitario']));
        $titulo = 'Pago de exámenes extraordinarios · Periodo ' . $periodo . ' · Todos los cortes';
        $sub = 'Costo por examen: ' . PagosExamenes::dinero((float) $p['costo_unitario']) . ' · «Cuaderno» es la carrera; renglón y página son los del cuaderno en PDF.';
        $documento === 'concentrado-pdf'
            ? $this->enviar(PagosExamenesDocs::pdfConcentrado($titulo, $sub, $conc, true), 'Extraordinarios_' . $periodo . '_concentrado.pdf')
            : $this->enviar(PagosExamenesDocs::excelConcentrado($titulo, (float) $p['costo_unitario'], $conc), 'Extraordinarios_' . $periodo . '_concentrado.xlsx');
    }

    private function enviar(string $bin, string $nombre): never
    {
        Audit::record('pagos_examenes::descargar', 'correcto', $nombre);
        header('Content-Type: ' . (str_ends_with($nombre, '.pdf') ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: ' . (str_ends_with($nombre, '.pdf') ? 'inline' : 'attachment') . '; filename="' . $nombre . '"');
        header('Content-Length: ' . strlen($bin));
        echo $bin;
        exit;
    }
}
