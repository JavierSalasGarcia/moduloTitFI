<?php
declare(strict_types=1);

namespace App\Modules\Libros;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\BuscadorPersonas;
use App\Core\Cifrado;
use App\Core\Controller;
use App\Core\Database;
use App\Core\View;
use App\Modules\Libros\Services\Libros;

/** Listas de libros para donación. El Router exige sesión y CSRF; cada acción comprueba además quién puede. */
final class LibrosController extends Controller
{
    public function index(): void
    {
        $this->exigir(LibrosAccess::puedeVer());
        $programas = LibrosAccess::programas();
        $visibles = LibrosAccess::programasVisibles();
        $gestiona = LibrosAccess::programasQueGestiona();
        $pedido = (int) ($_GET['programa'] ?? 0);
        $programa = in_array($pedido, $visibles, true) ? $pedido
            : (array_values(array_intersect($gestiona, $visibles))[0] ?? $visibles[0] ?? 0);
        $this->exigir(isset($programas[$programa]));

        $edita = in_array($programa, $gestiona, true);
        $filtro = in_array($_GET['ver'] ?? '', ['faltan', 'sin', 'todos'], true) ? (string) $_GET['ver'] : ($edita ? 'todos' : 'faltan');
        $q = trim((string) ($_GET['q'] ?? ''));
        $this->vista('index', [
            'titulo' => 'Libros para donación',
            'programas' => array_intersect_key($programas, array_flip($visibles)),
            'programa' => $programa,
            'lista' => Libros::lista($programa, $filtro, $q, (int) ($_GET['p'] ?? 1), $edita && $filtro === 'todos'),
            'filtro' => $filtro,
            'q' => $q,
            'edita' => $edita,
            'biblioteca' => LibrosAccess::esBiblioteca(),
            'personal' => LibrosAccess::esPersonal(),
            'misDonaciones' => Libros::deUsuario(Auth::id()),
        ]);
    }

    /** Ficha de un libro: la Biblioteca registra donaciones y la coordinación que corresponde lo edita. */
    public function ver(string $id): void
    {
        $libro = $this->libro($id);
        $biblioteca = LibrosAccess::esBiblioteca();
        $edita = LibrosAccess::gestiona((int) $libro['programa_id']);
        $this->exigir($biblioteca || $edita);
        $this->vista('ver', [
            'titulo' => 'Ficha del libro',
            'libro' => $libro,
            'programa' => LibrosAccess::programas()[(int) $libro['programa_id']],
            'biblioteca' => $biblioteca,
            'edita' => $edita,
            'donaciones' => $biblioteca ? Libros::donaciones(0, (int) $libro['id']) : [],
            'programas' => LibrosAccess::programas(),
        ]);
    }

    public function crear(): void
    {
        $programa = (int) $this->post('programa');
        $this->exigir(LibrosAccess::gestiona($programa));
        $d = $this->datos('titulacion/libros?programa=' . $programa);
        $huella = Libros::huella($d['isbn'], $d['titulo'], $d['autor'], $d['edicion']);
        $existente = Database::valor('SELECT id FROM lib_titulos WHERE programa_id = ? AND huella = ?', [$programa, $huella]);
        if ($existente) {
            flash('alerta', 'Ese libro ya está en la lista. Aquí puedes cambiar cuántos ejemplares se requieren.');
            redirigir('titulacion/libros/' . (int) $existente);
        }
        Database::ejecutar(
            'INSERT INTO lib_titulos (programa_id, titulo, autor, editorial, isbn, edicion, anio, unidades, importacion, requeridos, huella, creado_por)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$programa, $d['titulo'], $d['autor'], $d['editorial'], $d['isbn'], $d['edicion'], $d['anio'], $d['unidades'], $d['importacion'], $d['requeridos'], $huella, Auth::id()]
        );
        Audit::record('libros::titulo_nuevo', 'correcto', 'Programa #' . $programa . ': ' . mb_substr($d['titulo'], 0, 120));
        flash('success', 'Libro agregado a la lista.');
        redirigir('titulacion/libros?programa=' . $programa);
    }

    public function guardar(string $id): void
    {
        $libro = $this->libro($id);
        $this->exigir(LibrosAccess::gestiona((int) $libro['programa_id']));
        $d = $this->datos('titulacion/libros/' . (int) $libro['id']);
        $huella = Libros::huella($d['isbn'], $d['titulo'], $d['autor'], $d['edicion']);
        if (Database::valor('SELECT 1 FROM lib_titulos WHERE programa_id = ? AND huella = ? AND id <> ?', [$libro['programa_id'], $huella, $libro['id']])) {
            flash('error', 'Ya hay otro libro igual en esta lista.');
            redirigir('titulacion/libros/' . (int) $libro['id']);
        }
        Database::ejecutar(
            'UPDATE lib_titulos SET titulo = ?, autor = ?, editorial = ?, isbn = ?, edicion = ?, anio = ?, unidades = ?, importacion = ?, requeridos = ?, activo = ?, huella = ? WHERE id = ?',
            [$d['titulo'], $d['autor'], $d['editorial'], $d['isbn'], $d['edicion'], $d['anio'], $d['unidades'], $d['importacion'], $d['requeridos'], isset($_POST['retirado']) ? 0 : 1, $huella, $libro['id']]
        );
        Audit::record('libros::titulo_editado', 'correcto', 'Libro #' . $libro['id'] . ': requeridos ' . $d['requeridos'] . (isset($_POST['retirado']) ? ', retirado' : ''));
        flash('success', 'Cambios guardados.');
        redirigir('titulacion/libros?programa=' . (int) $libro['programa_id']);
    }

    public function donar(string $id): void
    {
        $this->exigir(LibrosAccess::esBiblioteca());
        $libro = $this->libro($id);
        $volver = 'titulacion/libros/' . (int) $libro['id'];
        $persona = (int) $this->post('donante');
        if ($persona <= 0 || !Database::valor('SELECT 1 FROM usuarios WHERE id = ? AND activo = 1', [$persona])) {
            flash('error', 'Elige en la lista a quien hizo la donación (debe tener cuenta en Traza FI).');
            redirigir($volver);
        }
        $fecha = $this->post('fecha', date('Y-m-d'));
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if (!$f || $f->format('Y-m-d') !== $fecha || $fecha > date('Y-m-d')) {
            flash('error', 'La fecha de la donación no es válida.');
            redirigir($volver);
        }
        // Número de cuenta, nombre y programa de estudios para el que se hace la donación (la de licenciatura no cuenta para el grado).
        $cuenta = preg_replace('/\D/', '', $this->post('cuenta')) ?? '';
        if (strlen($cuenta) < 5 || strlen($cuenta) > 12) {
            flash('error', 'Escribe el número de cuenta del estudiante (solo dígitos).');
            redirigir($volver);
        }
        $nombre = mb_substr(trim(preg_replace('/\s+/u', ' ', $this->post('nombre')) ?? ''), 0, 200);
        if ($nombre === '') {
            $nombre = (string) Database::valor('SELECT nombre FROM usuarios WHERE id = ?', [$persona]);
        }
        $programa = (int) $this->post('programa', (string) $libro['programa_id']);
        if (!isset(LibrosAccess::programas()[$programa])) {
            flash('error', 'Elige el programa de estudios para el que se hace la donación.');
            redirigir($volver);
        }
        if (Database::valor('SELECT 1 FROM lib_donaciones WHERE titulo_id = ? AND usuario_id = ? AND COALESCE(programa_id, 0) = ? AND anulado_en IS NULL', [$libro['id'], $persona, $programa])) {
            flash('alerta', 'La donación de ese libro por esa persona para ese programa ya estaba registrada.');
            redirigir($volver);
        }
        Database::ejecutar(
            'INSERT INTO lib_donaciones (titulo_id, usuario_id, programa_id, cuenta, nombre, fecha, registrado_por) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$libro['id'], $persona, $programa, Cifrado::cifrar($cuenta, 'lib_donaciones.cuenta'), Cifrado::cifrar($nombre, 'lib_donaciones.nombre'), $fecha, Auth::id()]
        );
        Audit::record('libros::donacion', 'correcto', 'Libro #' . $libro['id'] . ' de la persona #' . $persona . ' para el programa #' . $programa);
        flash('success', 'Donación registrada. Entrega a la persona el documento de la Biblioteca para que lo suba a su trámite.');
        redirigir($volver);
    }

    /** Anula un registro equivocado: se conserva, pero deja de contar. */
    public function anular(string $id): void
    {
        $this->exigir(LibrosAccess::esBiblioteca());
        $d = Database::una('SELECT id, titulo_id FROM lib_donaciones WHERE id = ? AND anulado_en IS NULL', [(int) $id]);
        $this->exigir($d !== null);
        Database::ejecutar('UPDATE lib_donaciones SET anulado_en = NOW(), anulado_por = ? WHERE id = ?', [Auth::id(), $d['id']]);
        Audit::record('libros::donacion_anulada', 'correcto', 'Donación #' . $d['id']);
        flash('success', 'Registro anulado.');
        redirigir('titulacion/libros/' . (int) $d['titulo_id']);
    }

    public function donaciones(): void
    {
        $this->exigir(LibrosAccess::esBiblioteca());
        $programas = LibrosAccess::programas();
        $programa = (int) ($_GET['programa'] ?? 0);
        $this->vista('donaciones', [
            'titulo' => 'Donaciones registradas',
            'programas' => $programas,
            'programa' => isset($programas[$programa]) ? $programa : 0,
            'donaciones' => Libros::donaciones(isset($programas[$programa]) ? $programa : 0),
        ]);
    }

    /** Buscador de SelectorPersonas: solo la Biblioteca, que anota quién donó. */
    public function personas(): void
    {
        $this->exigir(LibrosAccess::esBiblioteca());
        BuscadorPersonas::responder([], true);
    }

    private function libro(string $id): array
    {
        $libro = Libros::titulo((int) $id);
        $this->exigir($libro !== null);
        return $libro;
    }

    private function exigir(bool $puede): void
    {
        if (!$puede) {
            Audit::record('libros::acceso', 'denegado');
            http_response_code(403);
            View::render('errores/403', ['titulo' => 'Acceso restringido']);
            exit;
        }
    }

    /** Datos capturados de un libro, validados. */
    private function datos(string $volver): array
    {
        $txt = fn(string $campo, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ', $this->post($campo)) ?? ''), 0, $max);
        $titulo = $txt('titulo', 500);
        $requeridos = $this->post('requeridos', '2');
        $anio = $this->post('anio');
        if ($titulo === '') {
            flash('error', 'Escribe el título del libro.');
            redirigir($volver);
        }
        if (!ctype_digit($requeridos) || (int) $requeridos > 999) {
            flash('error', 'Los ejemplares requeridos deben ser un número entre 0 y 999.');
            redirigir($volver);
        }
        return [
            'titulo' => $titulo,
            'autor' => $txt('autor', 300),
            'editorial' => $txt('editorial', 150),
            'isbn' => $txt('isbn', 60),
            'edicion' => $txt('edicion', 30),
            'anio' => ctype_digit($anio) && (int) $anio >= 1800 && (int) $anio <= (int) date('Y') + 1 ? (int) $anio : null,
            'unidades' => $txt('unidades', 1000),
            'importacion' => isset($_POST['importacion']) ? 1 : 0,
            'requeridos' => (int) $requeridos,
        ];
    }
}
