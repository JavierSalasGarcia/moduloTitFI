<?php
declare(strict_types=1);

namespace App\Modules\Herramientas;

use App\Core\App;
use App\Core\Auth;
use App\Core\Controller;

/** Herramientas para todas las cuentas. Trabajan en el navegador: lo que se captura no se envía ni se guarda (docs/HERRAMIENTAS.md). */
final class HerramientasController extends Controller
{
    public function index(): void
    {
        // La cuenta de egresado no usa páginas de sección.
        redirigir(empty(Auth::usuario()['egresado_externo']) ? 'seccion/herramientas' : 'herramientas/qr');
    }

    public function qr(): void
    {
        $u = Auth::usuario() ?? [];
        $this->vista('qr', ['titulo' => 'Generador de QR', 'misDatos' => [
            'nombre' => (string) ($u['nombre'] ?? ''),
            'correo' => (string) ($u['email'] ?? ''),
            'org' => 'Facultad de Ingeniería, UAEMéx',
        ]]);
    }

    /** Observatorio de vacantes: estadísticas de anuncios de trabajo de ingeniería. Solo lee el archivo que publica el recolector (docs/OBSERVATORIO_VACANTES.md). */
    public function vacantes(): void
    {
        $d = self::datosVacantes();
        $resumen = [];
        $dic = ['estados' => [], 'carreras' => [], 'requisitos' => [], 'niveles' => [], 'experiencias' => []];
        if ($d && !empty($d['v'])) {
            $resumen = ['clasificadas' => count($d['v']), 'unicas' => (int) ($d['totales']['unicas'] ?? 0), 'ultima_captura' => (string) ($d['ultima_captura'] ?? $d['generado'] ?? '')];
            foreach ((array) ($d['estados'] ?? []) as $clave => $e) {
                $dic['estados'][(string) $clave] = (string) ($e[0] ?? $clave);
            }
            asort($dic['estados'], SORT_LOCALE_STRING);
            $dic['carreras'] = array_map('strval', (array) ($d['carreras'] ?? []));
            foreach ((array) ($d['requisitos'] ?? []) as $i => $r) {
                $dic['requisitos'][] = ['i' => (int) $i, 'tipo' => (string) ($r[0] ?? ''), 'nombre' => (string) ($r[1] ?? '')];
            }
            usort($dic['requisitos'], static fn(array $a, array $b): int => strcasecmp($a['nombre'], $b['nombre']));
            $dic['niveles'] = array_map('strval', (array) ($d['dic']['niveles'] ?? []));
            $dic['experiencias'] = array_map('strval', (array) ($d['dic']['experiencias'] ?? []));
        }
        $this->vista('vacantes', ['titulo' => 'Observatorio de vacantes', 'resumen' => $resumen, 'dic' => $dic]);
    }

    /** Los datos del visor, tal como los publicó el recolector. No llevan empresas ni texto de anuncios. */
    public function vacantesDatos(): void
    {
        $ruta = self::rutaVacantes();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, max-age=600');
        if (!is_file($ruta)) {
            echo '{"v":[]}';
            return;
        }
        header('Content-Length: ' . (string) filesize($ruta));
        readfile($ruta);
    }

    private static function rutaVacantes(): string
    {
        return rtrim((string) App::config('archivos')['storage'], '/\\') . '/empleos/visor.json';
    }

    private static function datosVacantes(): ?array
    {
        $ruta = self::rutaVacantes();
        $d = is_file($ruta) ? json_decode((string) file_get_contents($ruta), true) : null;

        return is_array($d) ? $d : null;
    }
}
