<?php
declare(strict_types=1);

namespace App\Modules\Perfil;

use App\Core\Controller;
use App\Core\RecordatoriosPerfil;
use App\Core\View;

/** Botón «Enviar recordatorio» de las pantallas del personal de Titulación y Posgrado (App\Core\RecordatoriosPerfil). */
final class RecordatorioController extends Controller
{
    public function enviar(): void
    {
        if (!RecordatoriosPerfil::puedeEnviar()) {
            View::render('errores/403', ['titulo' => 'Página no encontrada']);
            return;
        }
        $volver = (string) ($_POST['volver'] ?? '');
        if (!preg_match('#^(posgrado|titulacion)/gestion/[0-9]{1,18}(\#[a-z0-9-]{1,40})?$#D', $volver)) {
            $volver = 'inicio';
        }
        $email = strtolower(trim($this->post('email')));
        $nombre = mb_substr(trim($this->post('nombre')), 0, 160);
        try {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new \InvalidArgumentException('Correo no válido.');
            }
            RecordatoriosPerfil::enviar($email, $nombre, str_starts_with($volver, 'posgrado') ? 'posgrado' : 'titulacion');
            flash('exito', 'Recordatorio enviado a ' . ($nombre !== '' ? $nombre : $email) . ' por correo y en sus notificaciones de Traza FI.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir($volver);
    }
}
