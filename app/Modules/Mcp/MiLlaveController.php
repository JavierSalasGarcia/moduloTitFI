<?php
declare(strict_types=1);

namespace App\Modules\Mcp;

use App\Core\{AccessControl, App, Audit, Auth, Controller, View};

/**
 * Herramientas → «Llave MCP» (docs/MCP.md): cada persona solicita, genera, cambia y revoca su propia llave. Vive en el módulo «seguridad», vedado
 * al MCP: con una llave no se obtiene otra. La llave solo se ve en la respuesta que la crea; en la base queda su huella.
 */
final class MiLlaveController extends Controller
{
    private const DIAS = 90;

    private function exigir(): void
    {
        if (!Solicitudes::disponible()) {
            http_response_code(404);
            View::render('errores/404', ['titulo' => 'Página no encontrada'], 'app');
            exit;
        }
    }

    public function index(): void
    {
        $this->exigir();
        $this->mostrar(null);
    }

    private function mostrar(?array $nueva): void
    {
        header('Cache-Control: no-store');
        $_SESSION['_mi_llave_mcp'] = bin2hex(random_bytes(16));      // un solo uso: recargar no crea otra
        $this->vista('mi_llave_mcp', [
            'titulo' => 'Llave MCP', 'permitida' => Llaves::permitida((string) Auth::usuario()['email']), 'solicitud' => Solicitudes::ultima((int) Auth::id()),
            'llave' => Llaves::vigenteDe((int) Auth::id()), 'nueva' => $nueva, 'dias' => self::DIAS, 'folio' => $_SESSION['_mi_llave_mcp'], 'reciente' => Auth::recienAutenticado(),
            'direccion' => rtrim((string) App::config('app.url_publica', ''), '/') . '/mcp',
        ]);
    }

    public function solicitar(): void
    {
        $this->exigir();
        try {
            Solicitudes::solicitar($this->post('motivo'));
            flash('exito', 'Solicitud enviada. Te llega una notificación cuando la respondan.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('seguridad/mi-llave-mcp');
    }

    public function generar(): void
    {
        $this->exigir();
        $folio = (string) ($_SESSION['_mi_llave_mcp'] ?? '');
        unset($_SESSION['_mi_llave_mcp']);
        $error = match (true) {
            $folio === '' || !hash_equals($folio, $this->post('folio')) => 'Ese formulario ya se usó. Si necesitas otra llave, genérala de nuevo.',
            !Auth::recienAutenticado() => 'Por seguridad, cierra sesión y vuelve a entrar antes de generar tu llave.',
            AccessControl::limited('mcp_generar:' . Auth::id(), 10, 86400) => 'Ya generaste varias llaves hoy. Intenta mañana.',
            default => null,
        };
        if ($error === null) {
            try {
                $nueva = Llaves::reemplazar((int) Auth::id(), self::DIAS);
            } catch (\InvalidArgumentException) {
                $error = 'Primero solicita tu llave y espera la respuesta.';
            }
        }
        if ($error !== null) {
            flash('error', $error);
            redirigir('seguridad/mi-llave-mcp');
        }
        Audit::record('mcp::llave_generada', 'correcto', 'Por su dueño, ' . self::DIAS . ' días');
        $this->mostrar($nueva);
    }

    public function revocar(): void
    {
        $this->exigir();
        Llaves::revocarDe((int) Auth::id());
        Audit::record('mcp::llave_revocada', 'correcto', 'Por su dueño');
        flash('exito', 'Llave revocada. El asistente que la usaba ya no puede entrar.');
        redirigir('seguridad/mi-llave-mcp');
    }
}
