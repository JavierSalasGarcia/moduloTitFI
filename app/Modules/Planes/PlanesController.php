<?php
declare(strict_types=1);

namespace App\Modules\Planes;

use App\Core\App;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\View;

/** Planes de estudio: se elige una carrera; su página trae buscador y semestres plegables. Los PDF se entregan solo con sesión. */
final class PlanesController extends Controller
{
    public function index(): void
    {
        $planes = Planes::lista() ? Planes::planes() : [];
        // La carrera de quien estudia una va primero.
        $mia = (int) (Auth::usuario()['programa_id'] ?? 0);
        usort($planes, static fn(array $a, array $b): int => ((int) $b['programa_id'] === $mia) <=> ((int) $a['programa_id'] === $mia));
        $this->vista('index', ['titulo' => 'Planes de estudio', 'planes' => $planes, 'mia' => $mia]);
    }

    public function carrera(string $siglas): void
    {
        $planes = Planes::lista() ? Planes::planes() : [];
        foreach ($planes as $p) {
            if (strcasecmp($p['siglas'], $siglas) === 0) {
                // ?plan=<año> elige un plan anterior; sin él (o con uno que no existe) se muestra el vigente.
                $deCarrera = Planes::planesDeCarrera((int) $p['programa_id']);
                $elegido = $deCarrera[0] ?? $p;
                foreach ($deCarrera as $c) {
                    if ((string) $c['anio'] === (string) ($_GET['plan'] ?? '')) {
                        $elegido = $c;
                    }
                }
                $plan = ['nombre' => $p['nombre'], 'siglas' => $p['siglas'], 'nombre_plan' => $elegido['nombre']] + $elegido;
                $this->vista('carrera', ['titulo' => $p['nombre'], 'plan' => $plan, 'asignaturas' => Planes::asignaturas((int) $elegido['id']),
                    'documentos' => Planes::documentosDelPlan((int) $elegido['id']), 'planes' => $planes, 'deCarrera' => $deCarrera, 'indice' => Planes::indice($planes)]);
                return;
            }
        }
        $this->noEncontrado();
    }

    public function archivo(string $id): void
    {
        $d = ctype_digit($id) && Planes::lista() ? Database::una(
            'SELECT d.titulo, d.archivo, d.tipo, p.siglas FROM plan_documentos d JOIN plan_estudios pl ON pl.id = d.plan_id
               JOIN programas p ON p.id = pl.programa_id WHERE d.id = ?', [(int) $id]) : null;
        $base = realpath((string) App::config('archivos.storage') . '/planes');
        $ruta = $d ? realpath((string) App::config('archivos.storage') . '/' . $d['archivo']) : false;
        if (!$d || $base === false || $ruta === false || !is_file($ruta) || !str_starts_with($ruta, $base . DIRECTORY_SEPARATOR)) {
            $this->noEncontrado();
        }
        $nombre = (Planes::TIPOS[$d['tipo']][0] ?? 'Documento') . ' - ' . $d['titulo'] . ' (' . $d['siglas'] . ').pdf';
        $ascii = preg_replace('/[^A-Za-z0-9._() -]+/', '', strtr($nombre, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N'])) ?: 'documento.pdf';
        // Sin esto, un PDF grande deja en espera las demás páginas que la persona abra mientras se descarga.
        session_write_close();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=86400');
        header('Content-Disposition: ' . (($_GET['descargar'] ?? '') === '1' ? 'attachment' : 'inline') . '; filename="' . $ascii . "\"; filename*=UTF-8''" . rawurlencode($nombre));
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
        exit;
    }

    private function noEncontrado(): never
    {
        http_response_code(404);
        View::render('errores/404', ['titulo' => 'Página no encontrada']);
        exit;
    }
}
