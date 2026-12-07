<?php
declare(strict_types=1);

namespace App\Modules\Enlaces;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\View;

/** Otros recursos: lista personal de enlaces con descripción y buscador. Cada persona ve solo los suyos. */
final class EnlacesController extends Controller
{
    public function index(): void
    {
        $u = Auth::usuario();
        $enlaces = Database::todas(
            'SELECT id, categoria, titulo, url, descripcion FROM enlaces_recursos WHERE usuario_id = ? ORDER BY categoria, titulo',
            [$u['id']]
        );
        View::render('enlaces:index', ['titulo' => 'Otros recursos', 'enlaces' => $enlaces]);
    }

    public function crear(): void
    {
        [$cat, $titulo, $url, $desc] = $this->datos();
        $u = Auth::usuario();
        Database::ejecutar(
            'INSERT INTO enlaces_recursos (usuario_id, categoria, titulo, url, descripcion) VALUES (?, ?, ?, ?, ?)',
            [$u['id'], $cat, $titulo, $url, $desc]
        );
        flash('success', 'Enlace agregado.');
        redirigir('enlaces');
    }

    public function editar(string $id): void
    {
        [$cat, $titulo, $url, $desc] = $this->datos();
        $u = Auth::usuario();
        Database::ejecutar(
            'UPDATE enlaces_recursos SET categoria = ?, titulo = ?, url = ?, descripcion = ? WHERE id = ? AND usuario_id = ?',
            [$cat, $titulo, $url, $desc, (int) $id, $u['id']]
        );
        flash('success', 'Enlace actualizado.');
        redirigir('enlaces');
    }

    public function eliminar(string $id): void
    {
        $u = Auth::usuario();
        Database::ejecutar('DELETE FROM enlaces_recursos WHERE id = ? AND usuario_id = ?', [(int) $id, $u['id']]);
        flash('success', 'Enlace eliminado.');
        redirigir('enlaces');
    }

    /** @return array{0:string,1:string,2:string,3:?string} */
    private function datos(): array
    {
        $cat = mb_substr(trim((string) ($_POST['categoria'] ?? '')), 0, 80);
        $titulo = mb_substr(trim((string) ($_POST['titulo'] ?? '')), 0, 160);
        $url = trim((string) ($_POST['url'] ?? ''));
        $desc = mb_substr(trim((string) ($_POST['descripcion'] ?? '')), 0, 2000);
        if ($titulo === '' || strlen($url) > 1000 || !preg_match('#^https?://[^\s"\'<>\\]+$#iD', $url)) {
            flash('danger', 'Escribe un título y una dirección completa que empiece con http:// o https://.');
            redirigir('enlaces');
        }
        return [$cat, $titulo, $url, $desc !== '' ? $desc : null];
    }
}
