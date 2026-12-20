<?php
declare(strict_types=1);

namespace App\Modules\Espacios;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\View;
use PDOException;
use RuntimeException;

/** Administración del módulo: espacios, horarios, personas autorizadas y administradores. */
final class AdminController extends Controller
{
    private function soloAdmin(): void
    {
        if (!EspaciosAccess::esAdmin()) {
            Audit::record('espacios::admin', 'denegado', 'Administración de auditorios y salas');
            http_response_code(403);
            View::render('errores/403', ['titulo' => 'Acceso restringido']);
            exit;
        }
    }

    private function espacioPost(string $id): array
    {
        $this->soloAdmin();
        $e = ctype_digit($id) ? Agenda::espacio((int) $id) : null;
        if ($e === null) {
            http_response_code(404);
            View::render('errores/404', ['titulo' => 'No disponible']);
            exit;
        }
        return $e;
    }

    /** Cuenta activa elegida en el SelectorPersonas. */
    private function usuarioElegido(): ?array
    {
        $id = (int) $this->post('usuario_id');
        return $id > 0 ? Database::una('SELECT id, nombre, email FROM usuarios WHERE id = ? AND activo = 1', [$id]) : null;
    }

    /** La administración vive en la misma pantalla de la agenda; se conserva la dirección anterior. */
    public function index(): void
    {
        $this->soloAdmin();
        redirigir('espacios');
    }

    public function guardarEspacio(): void
    {
        $this->soloAdmin();
        $id = (int) $this->post('id');
        $nombre = mb_substr($this->post('nombre'), 0, 120);
        if (mb_strlen($nombre) < 3) {
            flash('error', 'Escribe el nombre del espacio.');
            redirigir('espacios');
        }
        $datos = [
            $nombre, mb_substr($this->post('ubicacion'), 0, 160) ?: null,
            ctype_digit($this->post('capacidad')) ? min(65000, (int) $this->post('capacidad')) : null,
            mb_substr($this->post('descripcion'), 0, 500) ?: null,
            $this->post('activo', '1') === '1' ? 1 : 0, max(0, min(9999, (int) $this->post('orden', '100'))),
        ];
        try {
            if ($id > 0) {
                $this->espacioPost((string) $id);
                Database::ejecutar('UPDATE esp_espacios SET nombre = ?, ubicacion = ?, capacidad = ?, descripcion = ?, activo = ?, orden = ? WHERE id = ?', [...$datos, $id]);
            } else {
                $id = Database::ejecutar('INSERT INTO esp_espacios (nombre, ubicacion, capacidad, descripcion, activo, orden) VALUES (?,?,?,?,?,?)', $datos);
                foreach ([1, 2, 3, 4, 5] as $dia) {
                    Database::ejecutar("INSERT INTO esp_horarios (espacio_id, dia, hora_inicio, hora_fin) VALUES (?, ?, '08:00:00', '20:00:00')", [$id, $dia]);
                }
            }
        } catch (PDOException) {
            flash('error', 'Ya existe un espacio con ese nombre.');
            redirigir('espacios');
        }
        Audit::record('espacios::espacio', 'correcto', 'Espacio ' . $id);
        flash('exito', 'Espacio guardado.');
        redirigir('espacios?s=' . $id);
    }

    public function autorizar(string $id): void
    {
        $e = $this->espacioPost($id);
        $u = $this->usuarioElegido();
        $correo = \App\Core\Identidad::normalizar($this->post('correo'));
        if ($u === null && $correo !== '') {
            $u = Database::una('SELECT id, nombre, email FROM usuarios WHERE email = ? AND activo = 1', [$correo]);
        }
        if ($u === null && $correo !== '') {
            try {
                Permisos::agregarCorreo((int) $e['id'], $correo, Auth::id());
                Audit::record('espacios::autorizar', 'correcto', 'Espacio ' . (int) $e['id'] . ' · correo sin cuenta');
                flash('exito', 'Anotado: podrá apartar ' . $e['nombre'] . ' cuando entre con ese correo y lo verifique.');
            } catch (RuntimeException $x) {
                flash('error', $x instanceof PDOException ? 'No se pudo guardar. Intenta de nuevo.' : $x->getMessage());
            }
        } elseif ($u === null) {
            flash('error', 'Elige a la persona en la lista del buscador.');
        } elseif (Permisos::excluida(\App\Core\AccessControl::user((int) $u['id']) ?? [])) {
            flash('error', 'Las cuentas de alumnos y egresados no apartan espacios.');
        } else {
            Database::ejecutar('INSERT IGNORE INTO esp_autorizados (espacio_id, usuario_id, creado_por) VALUES (?, ?, ?)', [(int) $e['id'], (int) $u['id'], Auth::id()]);
            Audit::record('espacios::autorizar', 'correcto', 'Espacio ' . (int) $e['id'] . ' · usuario ' . (int) $u['id']);
            flash('exito', $u['nombre'] . ' ya puede registrar la ocupación de ' . $e['nombre'] . '.');
        }
        redirigir('espacios?s=' . (int) $e['id']);
    }

    public function quitarAutorizado(string $id, string $usuario): void
    {
        $e = $this->espacioPost($id);
        Database::ejecutar('DELETE FROM esp_autorizados WHERE espacio_id = ? AND usuario_id = ?', [(int) $e['id'], (int) $usuario]);
        Audit::record('espacios::autorizar', 'retirado', 'Espacio ' . (int) $e['id'] . ' · usuario ' . (int) $usuario);
        flash('exito', 'Autorización retirada.');
        redirigir('espacios?s=' . (int) $e['id']);
    }

    /** Permiso por función: todo el personal de una dependencia, su titular o la coordinación de un programa. */
    public function autorizarFuncion(string $id): void
    {
        $e = $this->espacioPost($id);
        $clave = $this->post('funcion');
        try {
            Permisos::agregarFuncion((int) $e['id'], $clave, Auth::id());
            Audit::record('espacios::autorizar', 'correcto', 'Espacio ' . (int) $e['id'] . ' · función ' . $clave);
            flash('exito', 'Permiso por función guardado; lo hereda quien ocupe el puesto.');
        } catch (RuntimeException $x) {
            flash('error', $x instanceof PDOException ? 'No se pudo guardar. Intenta de nuevo.' : $x->getMessage());
        }
        redirigir('espacios?s=' . (int) $e['id']);
    }

    public function quitarPermiso(string $id, string $permiso): void
    {
        $e = $this->espacioPost($id);
        Permisos::quitar((int) $e['id'], (int) $permiso);
        Audit::record('espacios::autorizar', 'retirado', 'Espacio ' . (int) $e['id'] . ' · permiso ' . (int) $permiso);
        flash('exito', 'Permiso retirado.');
        redirigir('espacios?s=' . (int) $e['id']);
    }

    public function agregarAdministrador(): void
    {
        $this->soloAdminGeneral();
        $u = $this->usuarioElegido();
        if ($u === null) {
            flash('error', 'Elige a la persona en la lista del buscador.');
        } else {
            Database::ejecutar('INSERT IGNORE INTO esp_administradores (usuario_id, creado_por) VALUES (?, ?)', [(int) $u['id'], Auth::id()]);
            Audit::record('espacios::administrador', 'correcto', 'Usuario ' . (int) $u['id']);
            flash('exito', $u['nombre'] . ' ahora administra Auditorios y salas.');
        }
        redirigir('espacios');
    }

    public function quitarAdministrador(string $usuario): void
    {
        $this->soloAdminGeneral();
        Database::ejecutar('DELETE FROM esp_administradores WHERE usuario_id = ?', [(int) $usuario]);
        Audit::record('espacios::administrador', 'retirado', 'Usuario ' . (int) $usuario);
        flash('exito', 'Administrador retirado.');
        redirigir('espacios');
    }

    private function soloAdminGeneral(): void
    {
        if (!EspaciosAccess::esAdminGeneral()) {
            Audit::record('espacios::administrador', 'denegado', 'Reservado al administrador general');
            http_response_code(403);
            View::render('errores/403', ['titulo' => 'Acceso restringido']);
            exit;
        }
    }
}
