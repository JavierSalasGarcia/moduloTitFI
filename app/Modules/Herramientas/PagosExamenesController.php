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
        foreach ($periodos as &$p) {
            $cuadernos = PagosExamenes::cuadernos((string) $p['periodo'], (float) $p['costo_unitario']);
            foreach ($p['cortes'] as &$c) {
                $c['carreras'] = [];
                foreach ($cuadernos[(int) $c['numero']] ?? [] as $carrera => $renglones) {
                    $c['carreras'][$carrera] = ['renglones' => count($renglones), 'desde' => $renglones[0]['n'], 'hasta' => $renglones[count($renglones) - 1]['n'],
                        'paginas' => $renglones[0]['pagina'] . ($renglones[count($renglones) - 1]['pagina'] > $renglones[0]['pagina'] ? ' a ' . $renglones[count($renglones) - 1]['pagina'] : ''),
                        'examenes' => array_sum(array_column($renglones, 'cantidad')), 'importe' => array_sum(array_column($renglones, 'importe'))];
                }
            }
            unset($c);
        }
        unset($p);
        $this->vista('pagos_examenes', ['titulo' => 'Pagos de exámenes', 'periodos' => $periodos]);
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
        redirigir(self::RUTA . '#corte-' . $c['id']);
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
