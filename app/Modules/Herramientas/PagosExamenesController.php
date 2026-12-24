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

    /** Solo la Dirección, las Subdirecciones Académica y Administrativa, Contabilidad y la administración; a los demás la página no les existe. */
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
            if (!$p['cortes']) {
                continue;
            }
            $del = array_intersect_key($p, array_flip(['costo_unitario', 'costo_titulo', 'costo_segundo', 'centro_costo', 'proyecto', 'elaboro', 'autorizo', 'cotejo']))
                + ['ultimo' => $p['cortes'][0]['numero'], 'cortes' => count($p['cortes']), 'todo' => false];
            if ($sel === null || $p['periodo'] === $pedido) {     // todo el periodo; se apoya en su último corte
                $sel = ['todo' => count($p['cortes']) > 1] + $p['cortes'][0] + $del;
            }
            foreach ($p['cortes'] as $c) {
                if ((string) $c['id'] === $pedido) {
                    $sel = $c + $del;
                }
            }
        }
        $carreras = [];
        $tipos = [];
        $profesores = [];
        foreach ($sel ? PagosExamenes::cuadernos((string) $sel['periodo']) : [] as $numero => $cuadernos) {
            if (!$sel['todo'] && (int) $numero !== (int) $sel['numero']) {
                continue;
            }
            foreach ($cuadernos as $cuaderno => $renglones) {
                [$carrera, $tipo] = PagosExamenes::partes((string) $cuaderno);
                $carreras[$carrera] = true;
                $tipos[$tipo] = ($tipos[$tipo] ?? 0) + array_sum(array_column($renglones, 'cantidad'));
                $sel['importe'] = ($sel['importe'] ?? 0) + array_sum(array_column($renglones, 'importe'));
                $profesores += array_flip(array_column($renglones, 'profesor'));
            }
        }
        if ($sel) {
            $sel['examenes'] = array_sum($tipos);
            $sel['profesores'] = count($profesores);
        }
        $this->vista('pagos_examenes', ['titulo' => 'Pagos de exámenes', 'periodos' => $periodos, 'sel' => $sel,
            'carreras' => array_keys(array_intersect_key(PagosExamenes::CARRERAS, $carreras)), 'tipos' => PagosExamenes::TIPOS, 'porTipo' => $tipos]);
    }

    /** Lo elegido de un corte (corte=id) o de todo el periodo (corte=2026A): cuadernos por carrera en Excel y PDF, etiquetas y concentrado. */
    public function paquete(): void
    {
        $this->acceso();
        $pedido = (string) ($_GET['corte'] ?? '');
        $todo = PagosExamenes::periodoValido($pedido);
        if ($todo) {
            $cortes = [];
            foreach (PagosExamenes::periodos() as $p) {
                foreach ($p['periodo'] === $pedido ? $p['cortes'] : [] as $x) {
                    $cortes[] = $this->corte((string) $x['id']);
                }
            }
            $c = $cortes[0] ?? $this->corte('');                  // el último corte; sin cortes, 404
            $cortes = array_reverse($cortes);
        } else {
            $c = $this->corte($pedido);
            $cortes = [$c];
        }
        $volver = self::RUTA . '?corte=' . ($todo ? $pedido : $c['id']);
        $porCorte = array_intersect_key(PagosExamenes::cuadernos((string) $c['periodo']), array_flip(array_map(static fn(array $x): int => (int) $x['numero'], $cortes)));
        $pedidas = array_map('strval', (array) ($_GET['carreras'] ?? []));
        $tipos = array_map('strval', (array) ($_GET['tipos'] ?? array_keys(PagosExamenes::TIPOS)));
        $elegidos = [];                                          // [corte, clave del cuaderno]
        foreach ($cortes as $x) {
            foreach (array_keys($porCorte[(int) $x['numero']] ?? []) as $k) {
                [$carrera, $tipo] = PagosExamenes::partes((string) $k);
                if (in_array($carrera, $pedidas, true) && in_array($tipo, $tipos, true)) {
                    $elegidos[] = [$x, (string) $k];
                }
            }
        }
        $docs = array_values(array_intersect(['excel', 'pdf', 'etiquetas', 'concentrado'], array_map('strval', (array) ($_GET['docs'] ?? []))));
        $porCarrera = array_intersect($docs, ['excel', 'pdf']);
        if (!$docs || ($porCarrera && !$elegidos) || (!$porCarrera && !array_intersect($docs, ['etiquetas', 'concentrado']))) {
            flash('error', 'Elige al menos una carrera, un tipo de examen y un tipo de archivo.');
            redirigir($volver);
        }
        $base = 'PagoExamenes_' . $c['periodo'] . ($todo ? '' : '_corte' . $c['numero']);
        $titulo = 'Pago de exámenes · Periodo ' . $c['periodo'] . ($todo ? '' : ' · Corte ' . $c['numero']);
        $sub = PagosExamenes::costosTexto($c) . ' · Fecha: ' . date('d/m/Y', (int) strtotime(PagosExamenesDocs::fecha($c))) . ' · «Cuaderno» es la carrera (con -T o -S si es de título de suficiencia o de segundo curso); renglón y página son los del cuaderno en PDF.';
        $archivos = [];
        foreach ($elegidos as [$x, $k]) {
            $renglones = $porCorte[(int) $x['numero']][$k];
            [$carrera, $tipo] = PagosExamenes::partes($k);
            $archivo = 'PagoExamenes_' . $x['periodo'] . '_corte' . $x['numero'] . '_' . $carrera . PagosExamenes::TIPOS[$tipo][2];
            if (in_array('excel', $docs, true)) {
                $archivos[$archivo . '.xlsx'] = PagosExamenesDocs::excelFormato($x, $k, $renglones);
            }
            if (in_array('pdf', $docs, true)) {
                $archivos[$archivo . '.pdf'] = PagosExamenesDocs::pdfCuadernos($x, [$k => $renglones]);
            }
        }
        if (array_intersect($docs, ['etiquetas', 'concentrado'])) {
            $conc = PagosExamenes::concentrado($porCorte);          // siempre de todos los profesores
            if (in_array('etiquetas', $docs, true)) {
                $archivos[$base . '_etiquetas.pdf'] = PagosExamenesDocs::pdfEtiquetas($c, $conc, $todo);
            }
            if (in_array('concentrado', $docs, true)) {
                $archivos[$base . '_concentrado.pdf'] = PagosExamenesDocs::pdfConcentrado($titulo, $sub, $conc, $todo);
                $archivos[$base . '_concentrado.xlsx'] = PagosExamenesDocs::excelConcentrado($titulo, (float) $c['costo_unitario'], $conc);
            }
        }
        if (!$archivos) {
            flash('error', 'No hay archivos con lo que elegiste.');
            redirigir($volver);
        }
        if (count($archivos) === 1) {                             // uno solo baja tal cual; dos o más, en carpeta comprimida
            $this->enviar((string) reset($archivos), (string) array_key_first($archivos), true);
        }
        $tmp = (string) tempnam(sys_get_temp_dir(), 'pex');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            flash('error', 'No se pudo preparar la carpeta comprimida.');
            redirigir($volver);
        }
        foreach ($archivos as $nombre => $bin) {
            $zip->addFromString($base . '/' . $nombre, $bin);
        }
        $zip->close();
        Audit::record('pagos_examenes::descargar', 'correcto', $base . '.zip (' . count($archivos) . ' archivos)');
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
                if (!empty($r['estrena'])) {
                    $partes[] = $periodo . ' empieza con los costos del último periodo: revísalos en «Configuración»';
                }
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

    /** Página con los costos, firmantes y cortes de cada periodo. */
    public function configuracion(): void
    {
        $this->acceso();
        $this->vista('pagos_examenes_config', ['titulo' => 'Configuración de pagos de exámenes', 'periodos' => PagosExamenes::periodos(), 'siguiente' => PagosExamenes::periodoSiguiente()]);
    }

    public function agregarPeriodo(): void
    {
        $this->acceso();
        $this->configurar(static function (): array {
            $p = PagosExamenes::agregarPeriodo((string) ($_POST['periodo'] ?? ''));
            return ['agregar_periodo', $p, 'Se añadió ' . $p . ' con los costos y firmantes del último periodo. Revísalos y guarda.', $p];
        });
    }

    public function guardarPeriodo(string $periodo): void
    {
        $this->acceso();
        $this->periodoExistente($periodo);
        $this->configurar(static function () use ($periodo): array {
            PagosExamenes::ajustarPeriodo($periodo, $_POST);
            return ['configurar', $periodo, 'Se guardó ' . $periodo . '. Sus descargas ya salen con estos costos y firmantes.', $periodo];
        }, $periodo);
    }

    public function quitarPeriodo(string $periodo): void
    {
        $this->acceso();
        $this->periodoExistente($periodo);
        $this->configurar(static function () use ($periodo): array {
            PagosExamenes::quitarPeriodo($periodo);
            return ['quitar_periodo', $periodo, 'Se quitó el periodo ' . $periodo . '.', ''];
        }, $periodo);
    }

    /** Fecha y folio de un corte. */
    public function datos(string $id): void
    {
        $this->acceso();
        $c = $this->corte($id);
        $this->configurar(static function () use ($c): array {
            PagosExamenes::ajustarCorte($c, $_POST);
            return ['datos', $c['periodo'] . ' corte ' . $c['numero'], 'Se guardaron la fecha y el folio del corte ' . $c['numero'] . ' de ' . $c['periodo'] . '.', (string) $c['periodo']];
        }, (string) $c['periodo']);
    }

    private function periodoExistente(string $periodo): void
    {
        if (!PagosExamenes::periodoValido($periodo) || !PagosExamenes::periodo($periodo)) {
            $this->corte('');                                     // responde «Página no encontrada»
        }
    }

    /** Ejecuta un cambio de configuración, lo audita y regresa a la página, en el periodo tocado. @param callable():array{0:string,1:string,2:string,3:string} $hacer */
    private function configurar(callable $hacer, string $ancla = ''): void
    {
        try {
            [$accion, $detalle, $aviso, $ancla] = $hacer();
            Audit::record('pagos_examenes::' . $accion, 'correcto', $detalle);
            flash('exito', $aviso);
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir(self::RUTA . '/configuracion' . ($ancla !== '' ? '#p' . $ancla : ''));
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
        redirigir(self::RUTA . '/configuracion#p' . $c['periodo']);
    }

    /** Documentos de un corte: excel-ICI, pdf-ICI, cuadernos, concentrado-pdf, concentrado-excel y etiquetas. */
    public function documento(string $id, string $documento): void
    {
        $this->acceso();
        $c = $this->corte($id);
        $cuadernos = PagosExamenes::cuadernos((string) $c['periodo'], (float) $c['costo_unitario'])[(int) $c['numero']] ?? [];
        $base = 'PagoExamenes_' . $c['periodo'] . '_corte' . $c['numero'];
        $titulo = 'Pago de exámenes · Periodo ' . $c['periodo'] . ' · Corte ' . $c['numero'];
        $sub = PagosExamenes::costosTexto($c) . ' · Fecha: ' . date('d/m/Y', (int) strtotime(PagosExamenesDocs::fecha($c))) . ' · «Cuaderno» es la carrera (con -T o -S si es de título de suficiencia o de segundo curso); renglón y página son los del cuaderno en PDF.';
        $conc = PagosExamenes::concentrado([(int) $c['numero'] => $cuadernos]);
        if (preg_match('/^(excel|pdf)-([A-Z]{3,4}(?:-[TS])?)$/D', $documento, $m) && isset($cuadernos[$m[2]])) {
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
        $titulo = 'Pago de exámenes · Periodo ' . $periodo . ' · Todos los cortes';
        $sub = PagosExamenes::costosTexto($p) . ' · «Cuaderno» es la carrera (con -T o -S si es de título de suficiencia o de segundo curso); renglón y página son los del cuaderno en PDF.';
        $documento === 'concentrado-pdf'
            ? $this->enviar(PagosExamenesDocs::pdfConcentrado($titulo, $sub, $conc, true), 'PagoExamenes_' . $periodo . '_concentrado.pdf')
            : $this->enviar(PagosExamenesDocs::excelConcentrado($titulo, (float) $p['costo_unitario'], $conc), 'PagoExamenes_' . $periodo . '_concentrado.xlsx');
    }

    private function enviar(string $bin, string $nombre, bool $adjunto = false): never
    {
        Audit::record('pagos_examenes::descargar', 'correcto', $nombre);
        header('Content-Type: ' . (str_ends_with($nombre, '.pdf') ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: ' . (str_ends_with($nombre, '.pdf') && !$adjunto ? 'inline' : 'attachment') . '; filename="' . $nombre . '"');
        header('Content-Length: ' . strlen($bin));
        echo $bin;
        exit;
    }
}
