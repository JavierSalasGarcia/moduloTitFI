<?php
declare(strict_types=1);

namespace App\Modules\Comunicados;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;

/**
 * Comunicados granulares para alumnos: todos, por nivel (licenciatura/
 * posgrado) o por programa específico. Emiten: coordinaciones de
 * docencia, Estudios Avanzados, Servicios Escolares (control escolar)
 * y Difusión Cultural (además de la administración de la plataforma).
 */
final class ComunicadosController extends Controller
{
    /** Los avisos oficiales se consultan en «Avisos y eventos»; esta dirección solo redirige. */
    public function index(): void
    {
        redirigir('eventos');
    }

    public function actualizarCategoria(string $id): void
    {
        if (!$this->puedeEmitir()) {
            flash('error', 'No se encontró el elemento.');
            redirigir('eventos');
        }
        $c = Database::una('SELECT * FROM comunicados WHERE id = ?', [(int) $id]);
        $puede = $c && (Auth::tieneRol('admin') || in_array((int) $c['depto_id'], Auth::departamentoIds(), true));
        if (!$puede) {
            flash('error', 'Solo el departamento emisor puede editar este comunicado.');
            redirigir('eventos');
        }

        $cat = $this->post('categoria');
        if (!in_array($cat, ['General', 'Importantes', 'Ocultar'], true)) {
            flash('error', 'Categoría no válida.');
            redirigir('eventos');
        }

        $vence = $this->post('vence_en');
        if ($vence !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $vence) || date('Y-m-d', strtotime($vence)) !== $vence)) {
            flash('error','La fecha de vigencia no es válida.'); redirigir('eventos');
        }
        Database::ejecutar('UPDATE comunicados SET categoria = ? WHERE id = ?', [$cat, $c['id']]);
        Database::ejecutar('INSERT INTO ajustes (clave,valor,descripcion) VALUES (?,?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)', ['comunicado_vence_'.$c['id'], $vence, 'Vigencia del aviso']);
        flash('exito', 'Categoría del comunicado actualizada.');
        redirigir('eventos');
    }

    public function nuevo(): void
    {
        redirigir('eventos');
    }

    public function crear(): void
    {
        if (!Avisos::puedeEmitir()) {
            flash('error', 'Tu cuenta no está autorizada para emitir comunicados.');
            redirigir('eventos');
        }
        try {
            $id = Avisos::publicar([
                'titulo' => $this->post('titulo'), 'contenido' => $this->post('contenido'), 'alcance' => $this->post('alcance'),
                'destinatarios' => $this->post('destinatarios') ?: 'todos', 'programas' => $_POST['programas'] ?? [],
                'vence_en' => $this->post('vence_en'), 'depto_id' => (int) $this->post('depto_id'),
                'semestre_min' => $this->post('semestre_min'), 'semestre_max' => $this->post('semestre_max'),
            ]);
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir('eventos');
        }
        // Tipo de aviso, consulta sin sesión y borrador (para revisarlo y adjuntar archivos antes de publicarlo).
        $clase = in_array($this->post('clase'), ['aviso', 'convocatoria', 'examenes'], true) ? $this->post('clase') : 'aviso';
        $borrador = $this->post('borrador') === '1';
        try {
            Database::ejecutar('UPDATE comunicados SET clase = ?, publico = ?, categoria = IF(?, \'Ocultar\', categoria) WHERE id = ?',
                [$clase, $this->post('publico') === '1' ? 1 : 0, $borrador ? 1 : 0, $id]);
        } catch (\Throwable) {
        }
        if ($borrador) {
            flash('exito', 'Borrador guardado: revísalo y agrega sus archivos antes de publicarlo.');
            redirigir(\App\Modules\Eventos\AvisoController::ruta((int) $id));
        }
        \App\Modules\Eventos\AvisoController::notificar((int) $id);
        flash('exito', 'Comunicado publicado.');
        redirigir('eventos');
    }

    public function eliminar(string $id): void
    {
        $c = Database::una('SELECT * FROM comunicados WHERE id = ?', [(int) $id]);
        $puede = $c && (Auth::tieneRol('admin') || in_array((int) $c['depto_id'], Auth::departamentoIds(), true));
        if (!$puede) {
            flash('error', 'Solo el departamento emisor puede retirar el comunicado.');
        } else {
            Database::ejecutar('DELETE FROM comunicados WHERE id = ?', [$c['id']]);
            // Sus ajustes (vigencia y semestres) se retiran con él.
            Database::ejecutar('DELETE FROM ajustes WHERE clave IN (?, ?)', ['comunicado_vence_' . $c['id'], 'comunicado_semestres_' . $c['id']]);
            flash('exito', 'Comunicado retirado.');
        }
        redirigir('eventos');
    }

    /** Coordinaciones de docencia, Estudios Avanzados, Escolares, Difusión, Subdirección Académica o admin. */
    private function puedeEmitir(): bool
    {
        return Avisos::puedeEmitir();
    }
}
