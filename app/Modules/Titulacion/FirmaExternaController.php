<?php
declare(strict_types=1);

namespace App\Modules\Titulacion;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Modules\Titulacion\Services\FirmasExternas;
use RuntimeException;
use Throwable;

/**
 * Pasante, asesores, coasesores y revisores firman los formatos con varias firmas (protocolo, solicitudes con Vo. Bo., voto
 * aprobatorio, coasesoría): desde el enlace personal de su correo o, con sesión, desde la bandeja «Por firmar». Cada quien
 * delimita en el PDF el área de su firma y dibuja su garabato (aquí o en el celular, con el QR).
 */
final class FirmaExternaController extends TitulacionBase
{
    private function desdeToken(string $token): array
    {
        $f = FirmasExternas::porToken($token);
        if ($f === null) {
            Audit::record('titulacion::token', 'denegado', 'Enlace de firma no válido o vencido');
            if (AccessControl::ready() && AccessControl::limited('tit_token_fallo:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 30, 900)) {
                http_response_code(429);
                header('Retry-After: 900');
                exit('Demasiados intentos. Intenta de nuevo en unos minutos.');
            }
            http_response_code(404);
            View::render('titulacion:revisor_enlace_invalido', ['titulo' => 'Enlace no disponible'], 'publico');
            exit;
        }
        $this->siEnPausa((int) $f['tramite_id']);
        // Con sesión de la persona a quien se pidió la firma, se firma en la vista normal (allí están el área y el garabato).
        $u = Auth::usuario();
        if ($u && strtolower((string) $u['email']) === strtolower((string) $f['email']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !str_ends_with((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/documento')) {
            redirigir('titulacion/firma/mia/' . (int) $f['id']);
        }
        return $f;
    }

    /** Solicitud de firma de la persona con sesión (por id, sin token). */
    private function propia(string $id): array
    {
        $f = ctype_digit($id) ? Database::una("SELECT * FROM tit_firmas_externas WHERE id = ? AND estado <> 'cancelada'", [(int) $id]) : null;
        if ($f === null || strtolower((string) $f['email']) !== TitulacionAccess::correoSesion()) {
            $this->noEncontrado();
        }
        $this->siEnPausa((int) $f['tramite_id']);
        return $f;
    }

    private function mostrar(array $f, string $base): void
    {
        $this->privado();
        $t = TitulacionRepository::obtener((int) $f['tramite_id']);
        $doc = TitulacionRepository::documento((int) $f['documento_id']);
        if (!$t || !$doc) {
            $this->noEncontrado();
        }
        $correo = TitulacionAccess::correoSesion();
        $propia = Auth::usuario() !== null && $correo === strtolower((string) $f['email']);
        $banner = null;
        if (!$propia) {
            $existe = (int) Database::valor('SELECT COUNT(*) FROM usuarios WHERE email = ? AND activo = 1', [strtolower((string) $f['email'])]) > 0;
            $banner = ['tipo' => Auth::usuario() ? 'otra' : ($existe ? 'login' : 'registro'), 'email' => $f['email']];
            $_SESSION['_registro_email'] = (string) $f['email'];
        } elseif (AccessControl::pending()) {
            $banner = ['tipo' => 'verificar', 'email' => $f['email']];
        }
        [$que, $asunto] = FirmasExternas::queSeFirma((string) $doc['clave']);
        $sugerida = Services\FirmaArea::sugerida(json_decode((string) $f['caja'], true) ?: null);
        // Áreas que ya ocuparon otras firmas del documento, para no encimarse.
        $ocupadas = [];
        foreach (Database::todas("SELECT nombre, area FROM tit_firmas_externas WHERE documento_id = ? AND estado = 'firmada' AND area IS NOT NULL AND id <> ?", [(int) $f['documento_id'], (int) $f['id']]) as $o) {
            $a = json_decode((string) $o['area'], true);
            if (is_array($a)) {
                $ocupadas[] = $a + ['nombre' => (string) $o['nombre']];
            }
        }
        $this->vista('firma_externa', [
            'sugerida' => $sugerida, 'ocupadas' => $ocupadas, 'pdfUrl' => $propia ? url(Services\Archivos::url('firma_mia', (int) $f['id'])) : null,
            'titulo' => $asunto . ' · ' . $t['folio'],
            'f' => $f, 'base' => $base, 'banner' => $banner, 'que' => $que, 'asunto' => $asunto,
            'puedeFirmar' => $propia && !AccessControl::pending() && $f['estado'] === 'pendiente',
            'enEspera' => $f['estado'] === 'espera',
            'alumno' => (string) ($t['datos']['datos']['nombre'] ?? ''),
            'tema' => (string) ($t['titulo'] ?: ($t['datos']['protocolo']['titulo'] ?? '')),
            'folio' => $t['folio'], 'tramiteId' => (int) $t['id'],
            'firmantesDoc' => FirmasExternas::pendientesDe((int) $f['documento_id']), 'docClave' => (string) $doc['clave'],
        ], Auth::usuario() ? 'app' : 'publico');
    }

    private function entregar(array $f): never
    {
        $d = TitulacionRepository::documento((int) $f['documento_id']);
        if (!$d || empty($d['ruta'])) {
            $this->noEncontrado();
        }
        Audit::record('titulacion::firma_externa_descarga', 'atendido', 'Firma externa ' . (int) $f['id']);
        $this->enviarArchivo((string) $d['ruta'], $d['clave'] . '.pdf', true);
    }

    private function firmarComo(array $f, string $volver): never
    {
        $this->privado();
        $usuario = Auth::usuario();
        if (!$usuario || strtolower((string) $usuario['email']) !== strtolower((string) $f['email'])) {
            Auth::recordarDestino($volver);
            flash('error', 'Para firmar necesitas una cuenta verificada con ' . $f['email'] . '.');
            redirigir($volver);
        }
        try {
            if (AccessControl::pending()) {
                throw new RuntimeException('Verifica tu correo para poder firmar.');
            }
            if (AccessControl::limited('tit_firma:' . (int) $usuario['id'], 30, 300)) {
                throw new RuntimeException('Demasiados intentos. Espera unos minutos.');
            }
            $area = Services\FirmaArea::area($_POST['area_p'] ?? null, $_POST['area_x'] ?? null, $_POST['area_y'] ?? null, $_POST['area_w'] ?? null, $_POST['area_h'] ?? null);
            $metodo = $this->post('metodo') === 'electronica' ? 'electronica' : 'autografa';
            $png = null;
            if ($metodo === 'autografa') {
                $trazoId = ctype_digit($this->post('trazo_id')) ? (int) $this->post('trazo_id') : 0;
                $png = $trazoId > 0 ? \App\Modules\Firmas\Trazo::ver($trazoId, (int) $f['id'], (int) $usuario['id'], 'titulacion') : (($_POST['trazo_png'] ?? '') !== '' ? \App\Modules\Firmas\Trazo::png((string) $_POST['trazo_png']) : null);
                if ($png === null) {
                    throw new RuntimeException($trazoId > 0 ? 'La firma del celular venció o no ha llegado. Vuelve a capturarla.' : 'Dibuja tu firma (garabato) antes de firmar.');
                }
                if ($trazoId > 0) {
                    \App\Modules\Firmas\Trazo::borrar($trazoId);
                }
            }
            FirmasExternas::firmar($f, $usuario, ['metodo' => $metodo, 'area' => $area, 'png' => $png]);
            flash('exito', $f['rol'] === 'pasante' ? 'Documento firmado. Si lleva la firma de tu asesoría, ya le llegó el correo para firmarlo.' : 'Documento firmado. ¡Gracias!');
            if ($f['rol'] === 'pasante') {
                redirigir('titulacion/licenciatura/tramite/' . (int) $f['tramite_id']);
            }
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Titulación: error en firma externa: ' . $e->getMessage());
            flash('error', 'No se pudo firmar. Intenta de nuevo.');
        }
        redirigir($volver);
    }

    // ------------------------------------------------------------------ por enlace

    public function ver(string $token): void
    {
        $this->mostrar($this->desdeToken($token), 'titulacion/firma/t/' . $token);
    }

    public function documento(string $token): void
    {
        $this->entregar($this->desdeToken($token));
    }

    public function firmar(string $token): void
    {
        $this->firmarComo($this->desdeToken($token), 'titulacion/firma/t/' . $token);
    }

    // ------------------------------------------------------------------ con sesión

    public function verPropia(string $id): void
    {
        $this->mostrar($this->propia($id), 'titulacion/firma/mia/' . (int) $id);
    }

    public function documentoPropio(string $id): void
    {
        $this->entregar($this->propia($id));
    }

    public function firmarPropia(string $id): void
    {
        $this->firmarComo($this->propia($id), 'titulacion/firma/mia/' . (int) $id);
    }

    // ------------------------------------------------------------------ garabato desde el celular (QR)

    /** Enlace de un solo uso para dibujar el garabato en el celular (mismo relevo que el módulo Firmas). */
    public function trazoEnlace(string $id): void
    {
        $f = $this->propia($id);
        if ($f['estado'] !== 'pendiente' || AccessControl::pending()) {
            $this->json(['ok' => false, 'error' => 'No tienes esta firma pendiente.'], 422);
        }
        if (AccessControl::limited('firma_trazo_enlace:' . (int) Auth::id(), 20, 600)) {
            $this->json(['ok' => false, 'error' => 'Demasiados intentos. Espera unos minutos.'], 429);
        }
        $t = \App\Modules\Firmas\Trazo::crear((int) $f['id'], (int) Auth::id(), 'titulacion');
        $enlace = rtrim((string) \App\Core\App::config('app.url_publica', 'https://fingenieria.mx'), '/') . '/firmas/trazo/' . $t['token'];
        $m = Services\Qr::matriz($enlace);
        $r = '';
        foreach ($m as $fi => $fila) {
            foreach ($fila as $c => $on) {
                if ($on) {
                    $r .= '<rect x="' . ($c + 2) . '" y="' . ($fi + 2) . '" width="1.02" height="1.02"/>';
                }
            }
        }
        $l = count($m) + 4;
        $qr = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $l . ' ' . $l . '" shape-rendering="crispEdges" role="img" aria-label="Código QR para firmar desde el celular"><rect width="' . $l . '" height="' . $l . '" fill="#fff"/><g fill="#000">' . $r . '</g></svg>';
        $this->json(['ok' => true, 'id' => $t['id'], 'qr' => $qr, 'segundos' => 600]);
    }

    public function trazoEstado(string $id): void
    {
        $f = $this->propia($id);
        $png = \App\Modules\Firmas\Trazo::entregar((int) ($_GET['t'] ?? 0), (int) $f['id'], (int) Auth::id(), 'titulacion');
        $this->json(['ok' => true, 'recibido' => $png !== null, 'png' => $png !== null ? 'data:image/png;base64,' . base64_encode($png) : null]);
    }

    private function json(array $datos, int $codigo = 200): never
    {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
