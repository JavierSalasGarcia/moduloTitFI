<?php
declare(strict_types=1);

namespace App\Modules\VozTutoriales;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\View;
use App\Modules\VozTutoriales\Services\Voz;

/** Página para que el Subdirector Académico grabe, párrafo por párrafo, la narración de los videos tutoriales. */
final class VozController extends Controller
{
    private function guardia(): void
    {
        if (!Voz::puede()) {
            http_response_code(404);
            View::render('errores/403', ['titulo' => 'Página no encontrada']);
            exit;
        }
    }

    /** El sitio niega el micrófono a todas sus páginas (App::enviarCabecerasSeguras); las de esta herramienta son las únicas que lo usan. */
    private function microfono(): void
    {
        header('Permissions-Policy: camera=(), microphone=(self), geolocation=(), payment=(), usb=(), publickey-credentials-get=(self), publickey-credentials-create=(self)');
    }

    public function index(): void
    {
        $this->guardia();
        Voz::depurar();
        $tomas = Voz::tomas();
        $this->microfono();
        $this->vista('index', ['titulo' => 'Grabar la voz de los tutoriales', 'videos' => Voz::videos(), 'tomas' => $tomas, 'pendientes' => Voz::porRegrabar($tomas)]);
    }

    public function video(string $n): void
    {
        $this->guardia();
        $videos = Voz::videos();
        if (!ctype_digit($n) || !isset($videos[(int) $n])) {
            http_response_code(404);
            View::render('errores/403', ['titulo' => 'Página no encontrada']);
            exit;
        }
        $v = $videos[(int) $n];
        Voz::depurar();
        $tomas = Voz::tomas();
        $this->microfono();
        $this->vista('video', ['titulo' => 'Video ' . $v['numero'] . ': ' . $v['titulo'], 'video' => $v, 'n' => (int) $n,
            'total' => count($videos), 'tomas' => $tomas, 'estados' => Voz::estados($v, $tomas)]);
    }

    public function grabar(): void
    {
        $this->guardia();
        $clave = (string) ($_POST['clave'] ?? '');
        try {
            $m = Voz::guardar($clave, $_FILES['audio'] ?? []);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e instanceof \InvalidArgumentException ? $e->getMessage() : 'No se pudo guardar la grabación.'], 422);
        }
        Audit::record('voztutoriales::grabar', 'correcto', 'Toma del párrafo ' . $clave . ' (' . $m['guion'] . ')');
        $this->json(['ok' => true, 'fecha' => $m['fecha']]);
    }

    public function audio(string $clave): void
    {
        $this->guardia();
        $a = Voz::archivo($clave);
        if (!$a || !is_file($a[0])) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . ($a[1] === 'm4a' ? 'audio/mp4' : 'audio/' . $a[1]));
        header('Content-Length: ' . filesize($a[0]));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($a[0]);
        exit;
    }

    private function json(array $datos, int $codigo = 200): never
    {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
