<?php
declare(strict_types=1);

namespace App\Modules\Acreditaciones;

use App\Core\{Audit, Auth, BuscadorPersonas, Controller, View};

/** Seguimiento continuo: «Me toca», tablero de la carrera y página de cada criterio (encargados, evidencias y corte). */
final class SeguimientoController extends Controller
{
    public function __construct(string $modulo)
    {
        parent::__construct($modulo);
        // Lo ve todo el profesorado; el alumnado no (Seguimiento::puedeEntrar).
        if (!Seguimiento::puedeEntrar()) {
            http_response_code(404);
            View::render('errores/404', ['titulo' => 'Página no encontrada'], 'app');
            exit;
        }
    }

    private function noExiste(): never
    {
        http_response_code(404);
        View::render('errores/404', ['titulo' => 'Página no encontrada'], 'app');
        exit;
    }

    /** Carrera, perfil y criterio de la ruta, con el papel de la sesión; 404 si algo no existe o la sesión no participa. */
    private function contexto(string $id, string $clave, string $num): array
    {
        $programa = Seguimiento::programa((int) $id);
        $perfil = Perfiles::uno($clave);
        if (!$programa || !$perfil || !in_array($clave, Seguimiento::perfilesDe($programa['id']), true)) {
            $this->noExiste();
        }
        $criterio = Seguimiento::criterio($perfil, str_replace('-', '.', $num));
        if (!$criterio) {
            $this->noExiste();
        }
        $periodo = (string) ($_GET['periodo'] ?? $_POST['periodo'] ?? '');
        if (!Seguimiento::valido($periodo)) {
            $periodo = Seguimiento::periodo();
        }
        $anio = (int) ($_GET['anio'] ?? $_POST['anio'] ?? 0);
        if (!in_array($anio, Seguimiento::anios(), true)) {
            $anio = Seguimiento::anioDe($periodo);
        }
        $papel = Seguimiento::papel($programa, $clave, $criterio['num']);
        if ($papel === '' || ($papel === 'consulta' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET')) {
            $this->noExiste();
        }
        return [$programa, $perfil, $criterio, $periodo, $anio, $papel];
    }

    private function volver(array $programa, array $perfil, array $criterio, string $periodo, int $anio = 0): never
    {
        redirigir('acreditaciones/programa/' . $programa['id'] . '/' . $perfil['clave'] . '/' . str_replace('.', '-', $criterio['num']) . '?periodo=' . $periodo . ($anio ? '&anio=' . $anio : ''));
    }

    public function mis(): void
    {
        $porRevisar = [];
        foreach (Seguimiento::programasVisibles() as $p) {
            foreach (Seguimiento::perfilesDe($p['id']) as $clave) {
                foreach ([Seguimiento::periodo(), Seguimiento::anterior(Seguimiento::periodo())] as $periodo) {
                    foreach (Seguimiento::tablero($p['id'], Perfiles::uno($clave), $periodo) as $num => $t) {
                        if ($t['pendientes'] > 0 || $t['corte'] === 'cerrado') {
                            $papel = Seguimiento::papel($p, $clave, $num);
                            if (Seguimiento::rango($papel) >= 2) {
                                $porRevisar[] = ['programa' => $p, 'perfil' => $clave, 'criterio' => $num, 'periodo' => $periodo, 'pendientes' => $t['pendientes'], 'corte' => $t['corte']];
                            }
                        }
                    }
                }
            }
        }
        $this->vista('mis', ['titulo' => 'Me toca', 'encargos' => Seguimiento::mios(), 'porRevisar' => $porRevisar, 'programas' => Seguimiento::programasVisibles(), 'perfiles' => Perfiles::todos()]);
    }

    /** Avance de todas las carreras: para Planeación, Subdirección Académica y Dirección. */
    public function tablero(): void
    {
        if (!\App\Modules\Metas\Services\Puestos::veTablero()) {
            $this->noExiste();
        }
        $periodo = (string) ($_GET['periodo'] ?? '');
        if (!Seguimiento::valido($periodo)) {
            $periodo = Seguimiento::periodo();
        }
        $this->vista('tablero', ['titulo' => 'Tablero de Acreditaciones', 'periodo' => $periodo, 'carreras' => Seguimiento::general($periodo)]);
    }

    public function programa(string $id): void
    {
        $programa = Seguimiento::programa((int) $id);
        if (!$programa || !in_array($programa['id'], array_column(Seguimiento::programasVisibles(), 'id'), true)) {
            $this->noExiste();
        }
        $claves = Seguimiento::perfilesDe($programa['id']);
        $clave = (string) ($_GET['perfil'] ?? ($claves[0] ?? ''));
        if (!in_array($clave, $claves, true)) {
            $clave = $claves[0] ?? '';
        }
        $periodo = (string) ($_GET['periodo'] ?? '');
        if (!Seguimiento::valido($periodo)) {
            $periodo = Seguimiento::periodo();
        }
        $perfil = $clave !== '' ? Perfiles::uno($clave) : null;
        $this->vista('programa', [
            'titulo' => $programa['nombre'], 'programa' => $programa, 'claves' => $claves, 'perfil' => $perfil, 'periodo' => $periodo,
            'tablero' => $perfil ? Seguimiento::tablero($programa['id'], $perfil, $periodo) : [], 'perfiles' => Perfiles::todos(),
        ]);
    }

    public function criterio(string $id, string $clave, string $num): void
    {
        [$programa, $perfil, $criterio, $periodo, $anio, $papel] = $this->contexto($id, $clave, $num);
        $this->vista('criterio', [
            'titulo' => $criterio['num'] . ' ' . $criterio['nombre'], 'programa' => $programa, 'perfil' => $perfil, 'criterio' => $criterio, 'periodo' => $periodo, 'anio' => $anio, 'papel' => $papel,
            'encargados' => Seguimiento::encargos($programa['id'], $perfil['clave'], $anio)[$criterio['num']] ?? [],
            'evidencias' => Seguimiento::evidencias($programa['id'], $perfil['clave'], $criterio['num'], $periodo),
            'corte' => Seguimiento::corte($programa['id'], $perfil['clave'], $criterio['num'], $periodo),
        ]);
    }

    public function personas(): void
    {
        if (!Seguimiento::programasVisibles()) {
            $this->noExiste();
        }
        BuscadorPersonas::responder(['titular', 'operativo', 'coordinador', 'profesor']);
    }

    public function encargar(string $id, string $clave, string $num): void
    {
        [$programa, $perfil, $criterio, $periodo, $anio, $papel] = $this->contexto($id, $clave, $num);
        $como = $this->post('papel') === 'responsable' ? 'responsable' : 'colaborador';
        // Al responsable lo asigna la coordinación; el responsable puede sumar colaboradores.
        if (Seguimiento::rango($papel) < ($como === 'responsable' ? 3 : 2)) {
            $this->noExiste();
        }
        $aspecto = $this->post('aspecto');
        if (!in_array($aspecto, array_merge([''], $criterio['formatos']), true)) {
            $aspecto = '';
        }
        try {
            $ids = array_filter(array_map('intval', (array) ($_POST['usuario_id'] ?? [])));
            if (!$ids) {
                throw new \InvalidArgumentException('Busca y elige a la persona.');
            }
            foreach ($ids as $u) {
                Seguimiento::encargar($programa['id'], $perfil['clave'], $criterio['num'], $aspecto, $u, $como, $anio);
            }
            Audit::record('acreditaciones.encargar', 'correcto', $programa['siglas'] . ' ' . $perfil['clave'] . ' ' . $criterio['num'] . ' ' . $como . ' ' . $anio);
            \App\Core\PorHacer::avisar($ids, 'Te encargaron un criterio de acreditación', $programa['siglas'] . ', criterio ' . $criterio['num'] . ': participas como ' . $como . ' en ' . $anio . '. Ábrelo para ver qué evidencia se necesita.',
                'acreditaciones/programa/' . $programa['id'] . '/' . $perfil['clave'] . '/' . str_replace('.', '-', (string) $criterio['num']) . '?periodo=' . $periodo . '&anio=' . $anio, 'acreditaciones');
            flash('exito', $como === 'responsable' ? 'Responsable asignado.' : 'Colaboración registrada.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        $this->volver($programa, $perfil, $criterio, $periodo, $anio);
    }

    public function quitar(string $id, string $clave, string $num): void
    {
        [$programa, $perfil, $criterio, $periodo, $anio, $papel] = $this->contexto($id, $clave, $num);
        $e = \App\Core\Database::una('SELECT * FROM acr_encargos WHERE id = ? AND programa_id = ? AND perfil = ? AND criterio = ?', [(int) $this->post('encargo_id'), $programa['id'], $perfil['clave'], $criterio['num']]);
        if (!$e || Seguimiento::rango($papel) < ($e['papel'] === 'responsable' ? 3 : 2)) {
            $this->noExiste();
        }
        \App\Core\Database::ejecutar('DELETE FROM acr_encargos WHERE id = ?', [$e['id']]);
        Audit::record('acreditaciones.quitar', 'correcto', $programa['siglas'] . ' ' . $criterio['num'] . ' usuario ' . $e['usuario_id']);
        flash('exito', 'Encargo retirado.');
        $this->volver($programa, $perfil, $criterio, $periodo, $anio);
    }

    public function subir(string $id, string $clave, string $num): void
    {
        [$programa, $perfil, $criterio, $periodo, $anio, $papel] = $this->contexto($id, $clave, $num);
        $aspecto = $this->post('aspecto');
        if (!in_array($aspecto, array_merge([''], $criterio['formatos']), true)) {
            $aspecto = '';
        }
        try {
            $c = Seguimiento::corte($programa['id'], $perfil['clave'], $criterio['num'], $periodo);
            if ($c && $c['estado'] === 'validado') {
                throw new \InvalidArgumentException('El corte de este periodo ya fue validado; la evidencia nueva va en el periodo en curso.');
            }
            Seguimiento::subir($programa, $perfil, $criterio['num'], $aspecto, $periodo, $this->post('titulo'), $_FILES['archivo'] ?? [], $papel);
            Audit::record('acreditaciones.subir', 'correcto', $programa['siglas'] . ' ' . $perfil['clave'] . ' ' . $criterio['num'] . ' ' . $periodo);
            \App\Core\PorHacer::avisar(Seguimiento::quienesRevisan($programa, $perfil['clave'], $criterio['num'], Seguimiento::anioDe($periodo), $papel, (int) \App\Core\Auth::id()),
                'Evidencia de acreditación por validar', $programa['siglas'] . ', criterio ' . $criterio['num'] . ': subieron evidencia que te toca revisar.', 'acreditaciones/programa/' . $programa['id'] . '/' . $perfil['clave'] . '/' . str_replace('.', '-', (string) $criterio['num']) . '?periodo=' . $periodo, 'acreditaciones');
            flash('exito', 'Evidencia recibida. La valida otra persona.');
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        $this->volver($programa, $perfil, $criterio, $periodo);
    }

    /** Evidencia de la ruta con su contexto; 404 si la sesión no participa en su criterio. */
    private function deEvidencia(string $id): array
    {
        $ev = Seguimiento::evidencia((int) $id);
        $programa = $ev ? Seguimiento::programa((int) $ev['programa_id']) : null;
        $perfil = $ev ? Perfiles::uno((string) $ev['perfil']) : null;
        if (!$ev || !$programa || !$perfil) {
            $this->noExiste();
        }
        $papel = Seguimiento::papel($programa, (string) $ev['perfil'], (string) $ev['criterio']);
        if ($papel === '') {
            $this->noExiste();
        }
        return [$ev, $programa, $perfil, $papel];
    }

    public function descargar(string $id): void
    {
        [$ev] = $this->deEvidencia($id);
        $ruta = Seguimiento::ruta($ev);
        if (!$ruta) {
            $this->noExiste();
        }
        $nombre = preg_replace('/[^\w.\- ]+/u', '_', (string) $ev['nombre_original']);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
        exit;
    }

    public function revisar(string $id): void
    {
        [$ev, $programa, $perfil, $papel] = $this->deEvidencia($id);
        if (!Seguimiento::puedeRevisar($papel, (string) $ev['papel'], (int) $ev['subida_por'])) {
            $this->noExiste();
        }
        try {
            Seguimiento::revisar($ev, $this->post('accion') === 'validar', $this->post('observacion'));
            Audit::record('acreditaciones.revisar', 'correcto', 'evidencia ' . $ev['id'] . ' ' . $this->post('accion'));
            $valida = $this->post('accion') === 'validar';
            \App\Core\PorHacer::avisar((int) $ev['subida_por'], $valida ? 'Validaron tu evidencia de acreditación' : 'Tu evidencia de acreditación tiene observaciones',
                $programa['siglas'] . ', criterio ' . $ev['criterio'] . ($valida ? '.' : ': ábrela para leer qué debe corregirse.'), 'acreditaciones/programa/' . $programa['id'] . '/' . $perfil['clave'] . '/' . str_replace('.', '-', (string) $ev['criterio']) . '?periodo=' . $ev['periodo'], 'acreditaciones');
            flash('exito', $this->post('accion') === 'validar' ? 'Evidencia validada.' : 'Evidencia devuelta con observaciones.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('acreditaciones/programa/' . $programa['id'] . '/' . $perfil['clave'] . '/' . str_replace('.', '-', (string) $ev['criterio']) . '?periodo=' . $ev['periodo']);
    }

    public function corte(string $id, string $clave, string $num): void
    {
        [$programa, $perfil, $criterio, $periodo, , $papel] = $this->contexto($id, $clave, $num);
        if (Seguimiento::rango($papel) < 2) {
            $this->noExiste();
        }
        try {
            Seguimiento::cerrarCorte($programa['id'], $perfil['clave'], $criterio['num'], $periodo, $this->post('nota'), $papel);
            Audit::record('acreditaciones.corte', 'correcto', $programa['siglas'] . ' ' . $perfil['clave'] . ' ' . $criterio['num'] . ' ' . $periodo);
            \App\Core\PorHacer::avisar(Seguimiento::quienesRevisan($programa, $perfil['clave'], $criterio['num'], Seguimiento::anioDe($periodo), $papel, (int) \App\Core\Auth::id()),
                'Corte de acreditación por validar', $programa['siglas'] . ', criterio ' . $criterio['num'] . ': cerraron el corte del periodo y te toca revisarlo.', 'acreditaciones/programa/' . $programa['id'] . '/' . $perfil['clave'] . '/' . str_replace('.', '-', (string) $criterio['num']) . '?periodo=' . $periodo, 'acreditaciones');
            flash('exito', 'Corte cerrado. Lo valida otra persona.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        $this->volver($programa, $perfil, $criterio, $periodo);
    }

    public function revisarCorte(string $id, string $clave, string $num): void
    {
        [$programa, $perfil, $criterio, $periodo, , $papel] = $this->contexto($id, $clave, $num);
        $c = Seguimiento::corte($programa['id'], $perfil['clave'], $criterio['num'], $periodo);
        if (!$c || $c['estado'] !== 'cerrado' || !Seguimiento::puedeRevisar($papel, (string) $c['cerrado_papel'], (int) $c['cerrado_por'])) {
            $this->noExiste();
        }
        try {
            Seguimiento::revisarCorte($c, $this->post('accion') === 'validar', $this->post('observacion'));
            Audit::record('acreditaciones.corte.revisar', 'correcto', $programa['siglas'] . ' ' . $criterio['num'] . ' ' . $periodo . ' ' . $this->post('accion'));
            $valida = $this->post('accion') === 'validar';
            \App\Core\PorHacer::avisar((int) $c['cerrado_por'], $valida ? 'Validaron tu corte de acreditación' : 'Tu corte de acreditación tiene observaciones',
                $programa['siglas'] . ', criterio ' . $criterio['num'] . ($valida ? '.' : ': ábrelo para leer qué debe corregirse.'), 'acreditaciones/programa/' . $programa['id'] . '/' . $perfil['clave'] . '/' . str_replace('.', '-', (string) $criterio['num']) . '?periodo=' . $periodo, 'acreditaciones');
            flash('exito', $this->post('accion') === 'validar' ? 'Corte validado.' : 'Corte devuelto con observaciones.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        $this->volver($programa, $perfil, $criterio, $periodo);
    }
}
