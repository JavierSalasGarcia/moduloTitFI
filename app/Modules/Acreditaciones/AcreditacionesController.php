<?php
declare(strict_types=1);

namespace App\Modules\Acreditaciones;

use App\Core\{Audit, Controller, View};

/** Acreditaciones: perfiles de organismos, alineación con el SEAES y organismo de cada carrera. */
final class AcreditacionesController extends Controller
{
    public function __construct(string $modulo)
    {
        parent::__construct($modulo);
        // El profesorado sin encargo todavía no ve el módulo (Seguimiento::puedeEntrar).
        if (!Seguimiento::puedeEntrar()) {
            http_response_code(404);
            View::render('errores/404', ['titulo' => 'Página no encontrada'], 'app');
            exit;
        }
    }

    public function index(): void
    {
        $this->vista('index', [
            'titulo' => 'Acreditaciones',
            'programas' => Perfiles::programas(),
            'asignaciones' => Perfiles::asignaciones(),
            'perfiles' => Perfiles::todos(),
            'puede' => Perfiles::puedeAsignar(),
            'visibles' => array_column(Seguimiento::programasVisibles(), 'id'),
        ]);
    }

    public function asignar(): void
    {
        $id = (int) $this->post('programa_id');
        $programa = null;
        foreach (Perfiles::programas() as $p) {
            if ($p['id'] === $id) {
                $programa = $p;
            }
        }
        if (!Perfiles::puedeAsignar() || !$programa) {
            http_response_code(404);
            View::render('errores/404', ['titulo' => 'Página no encontrada'], 'app');
            return;
        }
        $prep = array_map('strval', (array) ($_POST['preparacion'] ?? []));
        Perfiles::asignar($id, $this->post('vigente'), $prep, $this->post('vence'));
        Audit::record('acreditaciones.asignar', 'correcto', 'programa ' . $id . ': ' . $this->post('vigente') . ' | ' . implode(',', $prep) . ' | ' . $this->post('vence'));
        flash('exito', 'Se guardó el organismo de ' . $programa['nombre'] . '.');
        redirigir('acreditaciones');
    }

    public function marcos(): void
    {
        $this->vista('marcos', ['titulo' => 'Marcos de referencia', 'perfiles' => Perfiles::todos()]);
    }

    public function perfil(string $clave): void
    {
        $p = Perfiles::uno($clave);
        if (!$p) {
            http_response_code(404);
            View::render('errores/404', ['titulo' => 'Página no encontrada'], 'app');
            return;
        }
        $this->vista('perfil', ['titulo' => $p['siglas'] . ' · ' . $p['marco'], 'p' => $p]);
    }

    public function seaes(): void
    {
        $this->vista('seaes', ['titulo' => 'Alineación con el SEAES', 'perfiles' => Perfiles::todos()]);
    }
}
