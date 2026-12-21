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
        if (!Horario::disponible($id)) {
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
            'cerrado' => Horario::cerrado(),
            'plaza' => Horario::plaza($id),
            'firmantes' => Horario::firmantes(),
        ]);
    }

    public function guardar(): void
    {
        $id = $this->ptc();
        if (Horario::cerrado()) {
            flash('error', 'La Subdirección Académica ya cerró el periodo ' . Horario::PERIODO . ': tu plan horario ya no se puede cambiar.');
            redirigir('plan-horario');
        }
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
        $this->vista('concentrado', ['titulo' => 'Plan horario de los profesores ' . Horario::PERIODO, 'lista' => Horario::lista(),
            'firmantes' => Horario::firmantes(), 'cerrado' => Horario::cerrado()]);
    }

    /** Concentrado en Excel: todos los profesores con plaza, capturado o no. */
    public function excel(): void
    {
        if (!Horario::veTodos()) {
            $this->noEncontrado();
        }
        $firmantes = Horario::firmantes();
        $filas = [['Plan horario ' . Horario::PERIODO . ' · Facultad de Ingeniería'],
            array_merge(['Profesor', 'Correo', 'Plaza', 'Estado', 'Edificio', 'No. cubículo', 'Firma como jefe del área académica'],
                array_map(static fn(string $c, string $n): string => $c . ' · ' . preg_replace('/^[IVX]+\. /', '', $n), array_keys(Horario::CATEGORIAS), Horario::CATEGORIAS),
                ['Total de horas', 'Última modificación'])];
        foreach (Horario::lista() as $f) {
            $t = $f['totales'];
            $filas[] = array_merge(
                [Horario::nombreConGrado($f), (string) $f['email'], \App\Core\Profesores::CATEGORIAS[(string) $f['plaza']] ?? '',
                 $f['celdas'] === null ? 'Sin capturar' : 'Capturado', (string) $f['edificio'], (string) $f['cubiculo'],
                 $firmantes[(string) $f['firmante']]['cargo'] ?? ''],
                array_map(static fn(float $h): string => Horario::horas($h), array_values($t['categorias'])),
                [$f['celdas'] === null ? '' : Horario::horas($t['total']), $f['actualizado_en'] ? date('d/m/Y H:i', strtotime((string) $f['actualizado_en'])) : '']
            );
        }
        $x = new \App\Modules\Formularios\XlsxEscritor();
        $x->hoja('Plan horario ' . Horario::PERIODO, $filas);
        $bin = $x->generar();
        Audit::record('plan_horario::excel', 'correcto', 'Concentrado del plan horario ' . Horario::PERIODO);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="Plan_horario_' . Horario::PERIODO . '.xlsx"');
        header('Cache-Control: private, no-store');
        echo $bin;
        exit;
    }

    /** La Subdirección cierra o reabre el periodo: cerrado, nadie cambia su plan (sí lo descarga). */
    public function periodo(): void
    {
        if (!Horario::veTodos()) {
            $this->noEncontrado();
        }
        $cerrar = ($_POST['accion'] ?? '') === 'cerrar';
        Horario::cerrar($cerrar);
        Audit::record('plan_horario::periodo', 'correcto', ($cerrar ? 'Cierra' : 'Reabre') . ' el periodo ' . Horario::PERIODO);
        flash('exito', $cerrar ? 'Periodo ' . Horario::PERIODO . ' cerrado: los profesores ya no pueden cambiar su plan horario.' : 'Periodo ' . Horario::PERIODO . ' abierto de nuevo.');
        redirigir('plan-horario/ptc');
    }

    public function pdfDe(string $id): void
    {
        if (!Horario::veTodos() || !ctype_digit($id) || !Horario::disponible((int) $id)) {
            $this->noEncontrado();
        }
        Audit::record('plan_horario::ver', 'correcto', 'PDF del plan horario de la cuenta ' . (int) $id);
        $this->enviarPdf((int) $id);
    }

    private function enviarPdf(int $usuarioId): never
    {
        $u = Database::una('SELECT id, nombre, grado FROM usuarios WHERE id = ?', [$usuarioId]) ?? $this->noEncontrado();
        $u['plaza'] = Horario::plaza($usuarioId);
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
