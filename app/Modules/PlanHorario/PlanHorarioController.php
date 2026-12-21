<?php
declare(strict_types=1);

namespace App\Modules\PlanHorario;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\View;
use App\Modules\PlanHorario\Services\FormatoPdf;
use App\Modules\PlanHorario\Services\Horario;

/** Plan horario de los PTC (docs/PLAN_HORARIO.md): captura, PDF para firmar en papel y concentrado de la Subdirección. */
final class PlanHorarioController extends Controller
{
    private function noEncontrado(): never
    {
        http_response_code(404);
        View::render('errores/403', ['titulo' => 'Página no encontrada']);
        exit;
    }

    private function ptc(): int
    {
        $id = (int) Auth::id();
        if (!Horario::esPtc($id)) {
            $this->noEncontrado();
        }
        return $id;
    }

    public function index(): void
    {
        $id = $this->ptc();
        $this->vista('captura', [
            'titulo' => 'Plan horario ' . Horario::PERIODO,
            'plan' => Horario::obtener($id),
            'firmantes' => Horario::firmantes(),
        ]);
    }

    public function guardar(): void
    {
        $id = $this->ptc();
        $celdas = json_decode((string) ($_POST['celdas'] ?? '{}'), true);
        try {
            Horario::guardar($id, $this->post('edificio'), $this->post('cubiculo'), $this->post('firmante'), is_array($celdas) ? $celdas : [], $this->post('nota'));
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir('plan-horario');
        }
        Audit::record('plan_horario::guardar', 'correcto', 'Plan horario ' . Horario::PERIODO);
        if (($_POST['accion'] ?? '') === 'pdf') {
            redirigir('plan-horario/pdf');
        }
        flash('exito', 'Plan horario guardado.');
        redirigir('plan-horario');
    }

    public function pdf(): void
    {
        $id = $this->ptc();
        $this->enviarPdf($id);
    }

    public function concentrado(): void
    {
        if (!Horario::veTodos()) {
            $this->noEncontrado();
        }
        $this->vista('concentrado', ['titulo' => 'Plan horario de PTC ' . Horario::PERIODO, 'lista' => Horario::lista(), 'firmantes' => Horario::firmantes()]);
    }

    public function pdfDe(string $id): void
    {
        if (!Horario::veTodos() || !ctype_digit($id) || !Horario::esPtc((int) $id)) {
            $this->noEncontrado();
        }
        Audit::record('plan_horario::ver', 'correcto', 'PDF del plan horario de la cuenta ' . (int) $id);
        $this->enviarPdf((int) $id);
    }

    private function enviarPdf(int $usuarioId): never
    {
        $u = Database::una('SELECT id, nombre, grado FROM usuarios WHERE id = ?', [$usuarioId]) ?? $this->noEncontrado();
        $bin = FormatoPdf::generar($u, Horario::obtener($usuarioId));
        $nombre = 'Plan_horario_' . Horario::PERIODO . '_' . preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT', (string) $u['nombre']) ?: 'profesor') . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $nombre . '"');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . strlen($bin));
        echo $bin;
        exit;
    }
}
