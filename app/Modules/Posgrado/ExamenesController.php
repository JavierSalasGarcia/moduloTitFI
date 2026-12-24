<?php
declare(strict_types=1);

namespace App\Modules\Posgrado;

use App\Core\Audit;
use App\Core\Auth;
use App\Modules\Titulacion\Services\ReglasExamen;
use RuntimeException;

/** «Periodo y modalidad de exámenes» de Obtención de grado: la misma página que en Titulación, con los trámites de posgrado. */
final class ExamenesController extends \App\Modules\Titulacion\ExamenesController
{
    protected const NIVEL = 'posgrado';
    protected const RUTA = 'posgrado/configuracion/examenes';

    protected function privado(): void
    {
        parent::privado();
        if (!PosgradoAccess::publicado()) {
            $this->noEncontrado();
        }
    }

    /** Un vocal del examen de grado participa a distancia; el examen sigue siendo presencial (Art. 67 Bis del REA). */
    public function vocal(): void
    {
        $this->entrar();
        try {
            $v = ReglasExamen::autorizarVocal($this->post('vocal'), $this->post('plataforma'), $this->post('solicitado_el'), $this->post('motivo'), Auth::id());
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
            redirigir(static::RUTA . '#vocal');
        }
        $que = $v['nombre'] . ' participará a distancia, por ' . $v['plataforma'] . ', en el examen definitivo';
        $this->anotar($v['tramite'], 'Se autorizó que ' . $que . ' (Art. 67 Bis del REA).');
        Audit::record('examenes::vocal_a_distancia', 'correcto', $v['folio']);
        $this->avisar($v['tramite'], 'Un vocal de tu sínodo participará a distancia', 'Se autorizó que ' . $que . ' de tu trámite ' . $v['folio'] . '. El examen sigue siendo presencial para ti y para los demás integrantes; acuerda con tu director la conexión de la sala.');
        flash('exito', 'Autorizado: ' . $que . ' de ' . $v['egresado'] . '. Se le avisó a quien se gradúa. Si las invitaciones ya se emitieron, emítelas otra vez para que lo digan.');
        redirigir(static::RUTA . '#vocal');
    }

    protected function anotar(int $tramiteId, string $texto): void
    {
        PosgradoRepository::evento($tramiteId, Auth::id(), 'configuracion', $texto);
    }

    protected function avisar(int $tramiteId, string $asunto, string $texto): void
    {
        $t = PosgradoRepository::obtener($tramiteId);
        if ($t) {
            Services\Aviso::egresado($t, $asunto, $texto);
        }
    }
}
