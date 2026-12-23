<?php
declare(strict_types=1);

namespace App\Modules\Mcp;

use App\Core\{App, Audit, Auth, Controller, Database, View};

/**
 * Llaves MCP para la administración (docs/MCP.md): generar, ver y revocar. Sus rutas viven en el módulo «seguridad», que
 * el servidor MCP tiene vedado: con una llave no se pueden crear ni revocar otras.
 */
final class LlavesController extends Controller
{
    private const DIAS = 90;

    private function admin(): void
    {
        // Ni otras cuentas ni quien entró «como otra persona»: para ellas la página no existe.
        if (!Auth::tieneRol('admin') || isset($_SESSION['impersonador'])) {
            http_response_code(404);
            View::render('errores/404', ['titulo' => 'Página no encontrada'], 'app');
            exit;
        }
    }

    public function index(): void
    {
        $this->admin();
        $this->mostrar(null);
    }

    private function mostrar(?array $nueva): void
    {
        header('Cache-Control: no-store');
        // Un solo uso: recargar la página después de generar no crea otra llave.
        $_SESSION['_llave_mcp'] = bin2hex(random_bytes(16));
        $this->vista('llaves_mcp', [
            'titulo' => 'Llaves MCP', 'llaves' => Llaves::listar(), 'cuentas' => Llaves::cuentas(), 'nueva' => $nueva, 'dias' => self::DIAS,
            'direccion' => rtrim((string) App::config('app.url_publica', ''), '/') . '/mcp', 'folio' => $_SESSION['_llave_mcp'], 'reciente' => Auth::recienAutenticado(),
        ]);
    }

    public function crear(): void
    {
        $this->admin();
        $folio = (string) ($_SESSION['_llave_mcp'] ?? '');
        unset($_SESSION['_llave_mcp']);
        if ($folio === '' || !hash_equals($folio, $this->post('folio'))) {
            flash('error', 'Ese formulario ya se usó. Si necesitas otra llave, genérala de nuevo.');
            redirigir('seguridad/llaves-mcp');
        }
        if (!Auth::recienAutenticado()) {
            flash('error', 'Por seguridad, cierra sesión y vuelve a entrar antes de generar una llave.');
            redirigir('seguridad/llaves-mcp');
        }
        $id = (int) $this->post('usuario_id');
        if (!in_array($id, array_map('intval', array_column(Llaves::cuentas(), 'id')), true)) {
            flash('error', 'Elige una cuenta de la lista.');
            redirigir('seguridad/llaves-mcp');
        }
        try {
            $nueva = Llaves::crear($id, self::DIAS);
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir('seguridad/llaves-mcp');
        }
        Audit::record('mcp::llave_generada', 'correcto', 'Para la cuenta ' . $id . ', ' . self::DIAS . ' días');
        $this->mostrar($nueva);      // se muestra en esta respuesta y no se guarda en ningún lado
    }

    public function revocar(string $id): void
    {
        $this->admin();
        $l = Database::una('SELECT id, revocado_en FROM oficios_api_tokens WHERE id = ? AND nombre = ?', [(int) $id, Llaves::NOMBRE]);
        if (!$l) {
            flash('error', 'Esa llave no existe.');
        } elseif ($l['revocado_en'] !== null) {
            flash('exito', 'Esa llave ya estaba revocada.');
        } else {
            Llaves::revocar((int) $l['id']);
            Audit::record('mcp::llave_revocada', 'correcto', 'Llave ' . $l['id']);
            flash('exito', 'Llave revocada. El asistente que la usaba ya no puede entrar.');
        }
        redirigir('seguridad/llaves-mcp');
    }
}
