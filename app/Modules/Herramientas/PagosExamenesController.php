<?php
declare(strict_types=1);

namespace App\Modules\Herramientas;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\View;

/** Pagos de exámenes extraordinarios: carga del reporte de Servicios Escolares y documentos para el pago (docs/PAGOS_EXAMENES.md). */
final class PagosExamenesController extends Controller
{
    private const RUTA = 'herramientas/pagos-examenes';

    /** Solo el Director, los dos Subdirectores y Contabilidad; a los demás la página no les existe. */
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

    private function noExiste(): never
    {
        http_response_code(404);
        View::render('errores/404');
        exit;
    }

    /**
     * Lo pedido en la dirección: periodo y, si se escribió, el intervalo de fechas de pago (inclusive). Sin periodo, el más
     * reciente con pagos. @return ?array los datos del periodo con desde, hasta, intervalo, fecha y folio; null si no hay pagos
     */
    private function seleccion(): ?array
    {
        $pedido = (string) ($_GET['periodo'] ?? '');
        $sel = null;
        foreach (PagosExamenes::periodos() as $p) {
            if ($p['cargas'] && ($pedido === '' || $p['periodo'] === $pedido)) {
                $sel = $p;
                break;
            }
        }
        if (!$sel) {
            return $pedido === '' ? null : $this->noExiste();
        }
        $f = [];
        foreach (['desde', 'hasta', 'fecha'] as $k) {
            $v = trim((string) ($_GET[$k] ?? ''));
            if ($v !== '' && !PagosExamenes::fechaValida($v)) {
                flash('error', 'Una de las fechas no es válida.');
                redirigir(self::RUTA . '?periodo=' . $sel['periodo']);
            }
            $f[$k] = $v !== '' ? $v : null;
        }
        if ($f['desde'] !== null && $f['hasta'] !== null && $f['desde'] > $f['hasta']) {
            flash('error', 'La fecha «Desde» debe ser anterior o igual a «Hasta».');
            redirigir(self::RUTA . '?periodo=' . $sel['periodo']);
        }
        return $f + ['intervalo' => PagosExamenes::intervalo($f['desde'], $f['hasta']),
            'folio' => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($_GET['folio'] ?? '')) ?? ''), 0, 40)] + $sel;
    }

    public function index(): void
    {
        $this->acceso();
        $sel = $this->seleccion();
        $carreras = [];
        $tipos = [];
        $profesores = [];
        $importe = 0.0;
        if ($sel) {
            foreach (array_keys(PagosExamenes::cuadernos((string) $sel['periodo'])) as $k) {     // las carreras del periodo completo
                $carreras[PagosExamenes::partes((string) $k)[0]] = true;
            }
            foreach (PagosExamenes::cuadernos((string) $sel['periodo'], $sel['desde'], $sel['hasta']) as $k => $renglones) {
                $tipo = PagosExamenes::partes((string) $k)[1];
                $tipos[$tipo] = ($tipos[$tipo] ?? 0) + array_sum(array_column($renglones, 'cantidad'));
                $importe += array_sum(array_column($renglones, 'importe'));
                $profesores += array_flip(array_column($renglones, 'profesor'));
            }
            $sel += ['examenes' => array_sum($tipos), 'profesores' => count($profesores), 'importe' => $importe, 'sin_fecha' => PagosExamenes::fechas((string) $sel['periodo'])['sin_fecha']];
        }
        $this->vista('pagos_examenes', ['titulo' => 'Pagos de exámenes', 'sel' => $sel,
            'periodos' => array_column(array_filter(PagosExamenes::periodos(), static fn(array $p): bool => (bool) $p['cargas']), 'periodo'),
            'carreras' => array_keys(array_intersect_key(PagosExamenes::CARRERAS, $carreras)), 'tipos' => PagosExamenes::TIPOS, 'porTipo' => $tipos]);
    }

    /** Lo elegido del periodo o del intervalo: cuadernos por carrera en Excel y PDF, etiquetas y concentrado. */
    public function paquete(): void
    {
        $this->acceso();
        $sel = $this->seleccion() ?? $this->noExiste();
        $volver = self::RUTA . '?' . http_build_query(array_filter(['periodo' => $sel['periodo'], 'desde' => $sel['desde'], 'hasta' => $sel['hasta']]));
        $cuadernos = PagosExamenes::cuadernos((string) $sel['periodo'], $sel['desde'], $sel['hasta']);
        if (!$cuadernos) {
            flash('error', 'No hay exámenes pagados ' . $sel['intervalo'] . ' en ' . $sel['periodo'] . '.');
            redirigir($volver);
        }
        $pedidas = array_map('strval', (array) ($_GET['carreras'] ?? []));
        $tipos = array_map('strval', (array) ($_GET['tipos'] ?? []));
        $elegidos = array_filter($cuadernos, static function (string $k) use ($pedidas, $tipos): bool {
            [$carrera, $tipo] = PagosExamenes::partes($k);
            return in_array($carrera, $pedidas, true) && in_array($tipo, $tipos, true);
        }, ARRAY_FILTER_USE_KEY);
        $docs = array_values(array_intersect(['excel', 'pdf', 'etiquetas', 'concentrado'], array_map('strval', (array) ($_GET['docs'] ?? []))));
        if (!$docs || (array_intersect($docs, ['excel', 'pdf']) && !$elegidos)) {
            flash('error', $docs ? 'No hay exámenes de las carreras y los tipos que marcaste.' : 'Elige al menos un tipo de archivo.');
            redirigir($volver);
        }
        $base = 'PagoExamenes_' . $sel['periodo'] . ($sel['desde'] !== null ? '_desde_' . $sel['desde'] : '') . ($sel['hasta'] !== null ? '_hasta_' . $sel['hasta'] : '');
        $archivos = [];
        foreach ($elegidos as $k => $renglones) {
            [$carrera, $tipo] = PagosExamenes::partes((string) $k);
            $archivo = $base . '_' . $carrera . PagosExamenes::TIPOS[$tipo][2];
            if (in_array('excel', $docs, true)) {
                $archivos[$archivo . '.xlsx'] = PagosExamenesDocs::excelFormato($sel, (string) $k, $renglones);
            }
            if (in_array('pdf', $docs, true)) {
                $archivos[$archivo . '.pdf'] = PagosExamenesDocs::pdfCuadernos($sel, [$k => $renglones]);
            }
        }
        if (array_intersect($docs, ['etiquetas', 'concentrado'])) {
            $conc = PagosExamenes::concentrado($cuadernos);         // siempre de todos los profesores
            if (in_array('etiquetas', $docs, true)) {
                $archivos[$base . '_etiquetas.pdf'] = PagosExamenesDocs::pdfEtiquetas($sel, $conc);
            }
            if (in_array('concentrado', $docs, true)) {
                $titulo = 'Pago de exámenes · Periodo ' . $sel['periodo'] . ($sel['intervalo'] !== '' ? ' · ' . $sel['intervalo'] : '');
                $archivos[$base . '_concentrado.pdf'] = PagosExamenesDocs::pdfConcentrado($titulo, PagosExamenes::costosTexto($sel), $conc);
                $archivos[$base . '_concentrado.xlsx'] = PagosExamenesDocs::excelConcentrado($titulo, $conc);
            }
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

    /** Recibe el libro del reporte y agrega los pagos nuevos de cada periodo. El archivo no se guarda. */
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
                    $r['repetidos'] ? $r['repetidos'] . ' ya estaban' : '',
                    $r['completados'] ? 'se completó el nombre del alumno en ' . $r['completados'] : '',
                    $datos['sin_profesor'] ? $datos['sin_profesor'] . ' sin profesor en el reporte, que entrarán cuando lo tengan y vuelvas a subirlo' : '',
                    $datos['otros'] ? $datos['otros'] . ' de otro tipo de examen' : '',
                ]);
                $partes[] = $periodo . ': ' . ($r['nuevos'] ? $r['nuevos'] . ($r['nuevos'] === 1 ? ' examen nuevo' : ' exámenes nuevos') : 'sin exámenes nuevos') . ($avisos ? ' (además, ' . implode('; ', $avisos) . ')' : '');
                if ($r['atrasados']) {
                    $partes[] = 'De los nuevos, ' . $r['atrasados'] . ' se pagaron el ' . date('d/m/Y', (int) strtotime((string) $r['hasta'])) . ' o antes: si ya emitiste un intervalo con esas fechas, no salieron en él';
                }
                if ($r['estrena']) {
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

    /** Página con los costos, firmantes y reportes subidos de cada periodo. */
    public function configuracion(): void
    {
        $this->acceso();
        $this->vista('pagos_examenes_config', ['titulo' => 'Configuración de pagos de exámenes', 'periodos' => PagosExamenes::periodos(), 'siguiente' => PagosExamenes::periodoSiguiente(), 'nombres' => PagosProfesor::nombres(),
            'autoriza' => PagosExamenes::puedeAutorizar(), 'autorizado' => PagosProfesor::autorizado()]);
    }

    /** Muestra u oculta los pagos a todo el profesorado. Solo el Director y los Subdirectores. */
    public function autorizarProfesores(): void
    {
        $this->acceso();
        if (!PagosExamenes::puedeAutorizar()) {
            Audit::record('pagos_examenes::autorizar', 'denegado');
            $this->noExiste();
        }
        $this->configurar(static function (): array {
            $ver = (string) ($_POST['ver'] ?? '');
            if (!in_array($ver, ['0', '1'], true)) {
                throw new \RuntimeException('Elige si los profesores ven o no sus pagos.');
            }
            PagosProfesor::autorizar($ver === '1');
            return ['autorizar', $ver === '1' ? 'visible para el profesorado' : 'oculto para el profesorado',
                $ver === '1' ? 'Listo: los profesores confirmados ya ven sus pagos.' : 'Listo: ningún profesor ve sus pagos.', 'autorizacion'];
        }, 'autorizacion');
    }

    /** Lo que ve cada profesor: solo sus propios pagos, por periodo, con los alumnos que pagaron. */
    public function misPagos(): void
    {
        header('Cache-Control: no-store, private, max-age=0');
        $pagos = PagosProfesor::tiene() ? PagosProfesor::de((int) Auth::id()) : $this->noExiste();
        $pedido = (string) ($_GET['periodo'] ?? '');
        $periodo = $pedido === '' ? (string) array_key_first($pagos) : $pedido;
        if (!isset($pagos[$periodo])) {
            $this->noExiste();
        }
        $this->vista('mis_pagos_examenes', ['titulo' => 'Mis pagos de exámenes', 'periodos' => array_map('strval', array_keys($pagos)), 'periodo' => $periodo, 'pago' => $pagos[$periodo]]);
    }

    /** Confirma las coincidencias marcadas entre los nombres del reporte y el directorio de profesores. */
    public function confirmarProfesores(): void
    {
        $this->acceso();
        $this->configurar(static function (): array {
            $n = PagosProfesor::confirmar(array_map('strval', (array) ($_POST['pares'] ?? [])), (int) Auth::id());
            if (!$n) {
                throw new \RuntimeException('Deja marcado al menos un profesor.');
            }
            return ['confirmar_profesores', (string) $n, 'Listo: ' . $n . ($n === 1 ? ' profesor confirmado' : ' profesores confirmados') . (PagosProfesor::autorizado() ? '; ya ven sus pagos al entrar con su cuenta.' : '. No verán sus pagos hasta que se autorice.'), 'profesores'];
        }, 'profesores');
    }

    public function asignarProfesor(): void
    {
        $this->acceso();
        $this->configurar(static function (): array {
            $nombre = trim((string) ($_POST['nombre'] ?? ''));
            $id = (int) ($_POST['profesor_id'] ?? 0);
            PagosProfesor::asignar($nombre, $id, (int) Auth::id());
            return ['asignar_profesor', $nombre . ' · ficha ' . $id, 'Se guardó quién es ' . $nombre . '.', 'profesores'];
        }, 'profesores');
    }

    public function quitarProfesor(): void
    {
        $this->acceso();
        $this->configurar(static function (): array {
            $nombre = trim((string) ($_POST['nombre'] ?? ''));
            PagosProfesor::quitar($nombre);
            return ['quitar_profesor', $nombre, $nombre . ' ya no está confirmado y dejó de ver esos pagos.', 'profesores'];
        }, 'profesores');
    }

    public function buscarProfesor(): void
    {
        $this->acceso();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['personas' => PagosProfesor::buscar((string) ($_GET['q'] ?? ''))], JSON_UNESCAPED_UNICODE);
        exit;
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

    private function periodoExistente(string $periodo): void
    {
        if (!PagosExamenes::periodoValido($periodo) || !PagosExamenes::periodo($periodo)) {
            $this->noExiste();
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
        redirigir(self::RUTA . '/configuracion' . ($ancla === '' ? '' : '#' . (PagosExamenes::periodoValido($ancla) ? 'p' : '') . $ancla));
    }

    /** Deshace la última carga de un periodo. */
    public function deshacer(string $id): void
    {
        $this->acceso();
        $c = (ctype_digit($id) ? PagosExamenes::carga((int) $id) : null) ?? $this->noExiste();
        $this->configurar(static function () use ($c): array {
            PagosExamenes::deshacer($c);
            return ['deshacer_carga', $c['periodo'] . ' carga ' . $c['numero'] . ' (' . $c['examenes'] . ' exámenes)',
                'Se deshizo la última carga de ' . $c['periodo'] . ': salieron ' . number_format((int) $c['examenes']) . ' exámenes. Volverán a entrar si subes otra vez ese reporte.', (string) $c['periodo']];
        }, (string) $c['periodo']);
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
