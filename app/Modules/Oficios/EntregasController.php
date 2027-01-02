<?php
declare(strict_types=1);

namespace App\Modules\Oficios;

use App\Core\AccessControl;
use App\Core\App;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Despues;
use App\Modules\Oficios\Services\Confirmacion;
use App\Modules\Oficios\Services\Entregas;
use App\Modules\Oficios\Services\Externos;
use App\Modules\Oficios\Services\OficiosSub;
use RuntimeException;

/**
 * Entrega de un oficio a quien no tiene correo en Traza FI (docs/OFICIOS.md, «Personas externas»): lo atienden quien lo redacta y quienes lo firman, sin
 * poder editar nada más. También la página pública del enlace personal.
 */
final class EntregasController extends Controller
{
    private const MAXIMO = 60;

    private function permitir(): void
    {
        if (!OficiosAccess::puedeRedactar() && !OficiosAccess::puedeFirmar()) {
            Audit::record('oficios_sub', 'denegado');
            http_response_code(404);
            exit('No disponible.');
        }
        header('Cache-Control: no-store, private');
    }

    public function index(): void
    {
        $this->permitir();
        $this->vista('sub_entregas', ['titulo' => 'Entregas pendientes', 'grupos' => Entregas::grupos(Entregas::pendientes())]);
    }

    /** accion: correo | otro_medio | pendiente | reenviar | anular, para una persona en uno o varios oficios. */
    public function guardar(): void
    {
        $this->permitir();
        $accion = $this->post('accion');
        $clave = $this->post('clave');
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), static fn(int $i): bool => $i > 0)));
        $hechos = [];
        $errores = [];
        if (!in_array($accion, ['correo', 'otro_medio', 'pendiente', 'reenviar', 'anular'], true) || $clave === '' || !$ids || count($ids) > self::MAXIMO) {
            $errores[] = 'Elige a la persona y de 1 a ' . self::MAXIMO . ' oficios.';
        } elseif (AccessControl::limited('ofs_entregas:' . (int) Auth::id(), 150, 3600)) {
            $errores[] = 'Demasiados cambios seguidos. Espera unos minutos.';
        } else {
            @set_time_limit(180);
            foreach ($ids as $id) {
                $o = OficiosSub::obtener($id);
                try {
                    if (!$o || !OficiosAccess::puedeEntregar($o)) {
                        throw new RuntimeException('Oficio no encontrado.');
                    }
                    $r = '';
                    switch ($accion) {
                        case 'correo':
                            $r = Entregas::ponerCorreo($id, $clave, $this->post('correo'));
                            break;
                        case 'reenviar':
                            $r = Entregas::reenviar($o, $clave);
                            break;
                        case 'anular':
                            if (!Externos::anular($id, $clave)) {
                                throw new RuntimeException('Esa persona ya no tiene enlaces vigentes.');
                            }
                            OficiosSub::anotar($id, 'enlace_anulado');
                            break;
                        default:
                            Entregas::otroMedio($o, $clave, $accion === 'otro_medio');
                    }
                    Audit::record('oficios_sub', 'correcto', 'Entrega del oficio #' . $id . ': ' . $accion);
                    if ($r === 'fallo') {
                        $errores[] = 'El correo está guardado, pero no salió el envío de ' . $o['numero_texto'] . '. Reenvíalo desde el oficio.';
                    } else {
                        $hechos[] = $o['estado'];
                    }
                } catch (RuntimeException $e) {
                    $errores[] = $e->getMessage();
                }
            }
        }
        $errores = array_values(array_unique($errores));
        $n = count($hechos);
        $mensaje = !$n ? '' : match ($accion) {
            'correo' => in_array('firmado', $hechos, true) ? 'Correo guardado y ' . ($n === 1 ? 'documento enviado.' : $n . ' documentos enviados.') : 'Correo guardado. Se le enviará con la última firma.',
            'otro_medio' => 'Marcado como entregado por otro medio.',
            'pendiente' => 'Regresó a pendiente.',
            'reenviar' => 'Enviado otra vez.',
            'anular' => 'Enlace anulado: ya no descarga el documento.',
        };
        if ($this->post('json') === '1') {
            http_response_code($errores && !$n ? 422 : 200);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            echo json_encode(['ok' => !$errores, 'mensaje' => trim($mensaje . ' ' . implode(' ', $errores))], JSON_UNESCAPED_UNICODE);
            exit;
        }
        flash($errores ? 'error' : 'exito', trim($mensaje . ' ' . implode(' ', $errores)));
        $volver = (int) $this->post('volver');
        redirigir($volver > 0 ? 'oficios/subdireccion/' . $volver : 'oficios/subdireccion/entregas');
    }

    /** Terminó una firma en lote: sale de una vez el aviso agrupado a la Coordinación. */
    public function avisar(): void
    {
        $this->permitir();
        if (OficiosAccess::puedeFirmarEnLote()) {
            // Si quien terminó fue otra persona, la Coordinación puede seguir firmando: se espera como siempre.
            $esperar = !Entregas::soyCoordinacion();
            Despues::agregar(static fn() => AccessControl::internal(static fn() => Entregas::avisar($esperar)));
        }
        header('Content-Type: application/json; charset=utf-8');
        $personas = array_merge([], ...array_map('array_keys', array_values(Entregas::grupos(Entregas::pendientes()))));
        echo json_encode(['ok' => true, 'personas' => count(array_unique($personas))]);
        exit;
    }

    // ------------------------------------------------------------------ enlace personal, sin sesión

    private function publico(): void
    {
        if (AccessControl::limited('ofs_entrega|' . (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 60, 600)) {
            http_response_code(429);
            exit('Demasiadas consultas. Intenta de nuevo en unos minutos.');
        }
        header('Cache-Control: no-store, private');
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: same-origin');      // la dirección lleva el enlace: no sale a otros sitios
    }

    public function pagina(string $token): void
    {
        $this->publico();
        $this->mostrar($token, Externos::porToken($token));
    }

    private function mostrar(string $token, array $r): void
    {
        if ($r['estado'] !== 'vigente') {
            http_response_code($r['estado'] === 'no_existe' ? 404 : 410);
        }
        $this->vista('sub_entrega', ['titulo' => 'Descargar documento', 'estado' => $r['estado'], 'o' => $r['oficio'], 'token' => $token,
            'iniciales' => $r['enlace'] ? Confirmacion::iniciales((string) $r['enlace']['nombre']) : ''], 'publico');
    }

    public function descargar(string $token): void
    {
        $this->publico();
        $r = Externos::porToken($token);
        $f = $r['estado'] === 'vigente' ? rtrim((string) App::config('archivos')['storage'], '/\\') . '/oficios_sub/' . basename((string) $r['oficio']['pdf_firmado']) : '';
        $bytes = $f !== '' && is_file($f) ? file_get_contents($f) : false;
        if ($bytes === false) {
            $this->mostrar($token, $r['estado'] === 'vigente' ? ['estado' => 'otra_version'] + $r : $r);
            return;
        }
        Externos::contarDescarga($r['enlace']);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $r['oficio']['numero_texto']) . '.pdf"');
        header('Content-Length: ' . strlen($bytes));
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
        exit;
    }
}
