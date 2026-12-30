<?php
declare(strict_types=1);

namespace App\Modules\Acreditaciones;

use App\Core\{Audit, Controller, View};

/** Lo anual de la carrera: comisión ante los HH. Consejos (oficio y constancia), cédulas capturadas como registros y consolidado. */
final class AnualController extends Controller
{
    public function __construct(string $modulo)
    {
        parent::__construct($modulo);
        if (!Seguimiento::puedeEntrar()) {
            $this->noExiste();
        }
    }

    private function noExiste(): never
    {
        http_response_code(404);
        View::render('errores/404', ['titulo' => 'Página no encontrada'], 'app');
        exit;
    }

    /** Carrera y organismo de la ruta, con el papel de la sesión en la carrera; 404 si no participa. @return array{0:array,1:array,2:string} */
    private function contexto(string $id, string $clave): array
    {
        $programa = Seguimiento::programa((int) $id);
        $perfil = Perfiles::uno($clave);
        if (!$programa || !$perfil || !in_array($clave, Seguimiento::perfilesDe($programa['id']), true)) {
            $this->noExiste();
        }
        $papel = Seguimiento::papel($programa);
        if ($papel === '') {
            $this->noExiste();
        }
        return [$programa, $perfil, $papel];
    }

    private function anio(): int
    {
        $anio = (int) ($_GET['anio'] ?? $_POST['anio'] ?? 0);
        $hoy = Seguimiento::anios();
        return $anio >= 2026 && $anio <= $hoy[1] ? $anio : $hoy[0];
    }

    private function periodo(): string
    {
        $periodo = (string) ($_GET['periodo'] ?? $_POST['periodo'] ?? '');
        return Seguimiento::valido($periodo) ? $periodo : Seguimiento::periodo();
    }

    private function enviarPdf(string $pdf, string $nombre): never
    {
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $nombre) . '.pdf"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }

    // ------------------------------------------------------------------ comisión anual
    public function comision(string $id, string $clave): void
    {
        [$programa, $perfil, $papel] = $this->contexto($id, $clave);
        $anio = $this->anio();
        $comision = Comisiones::de($programa['id'], $perfil['clave'], $anio);
        $this->vista('comision', [
            'titulo' => 'Comisión anual · ' . $programa['siglas'] . ' ' . $perfil['siglas'], 'programa' => $programa, 'perfil' => $perfil, 'anio' => $anio, 'papel' => $papel,
            'comision' => $comision, 'firmaConstancia' => empty($comision['firma_constancia_id']) ? '' : (string) \App\Core\Database::valor('SELECT estado FROM firma_solicitudes WHERE id = ?', [(int) $comision['firma_constancia_id']]),
            'criterios' => Comisiones::criterios($programa['id'], $perfil, $anio),
            'accion' => Comisiones::accion($programa, $perfil, $anio), 'anios' => Consolidado::anios($programa['id'], $perfil['clave']),
        ]);
    }

    public function comisionAccion(string $id, string $clave): void
    {
        [$programa, $perfil] = $this->contexto($id, $clave);
        $anio = $this->anio();
        $accion = $this->post('accion');
        if ($accion === '' || $accion !== Comisiones::accion($programa, $perfil, $anio)) {
            $this->noExiste();
        }
        try {
            $mensaje = match ($accion) {
                'enviar' => Comisiones::enviar($programa, $perfil, $anio),
                'aprobar' => Comisiones::aprobar($programa, $perfil, $anio),
                'cumplimiento' => Comisiones::solicitarConstancia($programa, $perfil, $anio),
                'constancia' => Comisiones::emitirConstancia($programa, $perfil, $anio),
            };
            Audit::record('acreditaciones.comision', 'correcto', $accion . ' ' . $programa['siglas'] . ' ' . $perfil['clave'] . ' ' . $anio);
            flash('exito', $mensaje);
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('acreditaciones/comision/' . $programa['id'] . '/' . $perfil['clave'] . '?anio=' . $anio);
    }

    // ------------------------------------------------------------------ consolidado
    public function consolidado(string $id, string $clave): void
    {
        [$programa, $perfil] = $this->contexto($id, $clave);
        $todos = Consolidado::anios($programa['id'], $perfil['clave']);
        $ciclo = ($_GET['anio'] ?? '') === 'ciclo';
        $anios = $ciclo ? $todos : [$this->anio()];
        try {
            $pdf = Consolidado::pdf($programa, $perfil, $anios);
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir('acreditaciones/comision/' . $programa['id'] . '/' . $perfil['clave']);
        }
        Audit::record('acreditaciones.consolidado', 'correcto', $programa['siglas'] . ' ' . $perfil['clave'] . ' ' . ($ciclo ? 'ciclo' : $anios[0]));
        $this->enviarPdf($pdf, 'Consolidado_' . $programa['siglas'] . '_' . $perfil['siglas'] . '_' . ($ciclo ? 'ciclo' : $anios[0]));
    }

    // ------------------------------------------------------------------ cédulas
    public function cedulas(string $id, string $clave): void
    {
        [$programa, $perfil, $papel] = $this->contexto($id, $clave);
        $periodo = $this->periodo();
        $this->vista('cedulas', [
            'titulo' => 'Cédulas · ' . $programa['siglas'] . ' ' . $perfil['siglas'], 'programa' => $programa, 'perfil' => $perfil, 'periodo' => $periodo, 'papel' => $papel,
            'cedulas' => Cedulas::delPerfil($perfil), 'resumen' => Cedulas::resumen($programa['id'], $perfil['clave'], $periodo),
        ]);
    }

    /** @return array{0:array,1:array,2:array,3:string,4:string,5:?array} carrera, organismo, definición, periodo, papel en la cédula y captura */
    private function deCedula(string $id, string $clave, string $cedula): array
    {
        [$programa, $perfil] = $this->contexto($id, $clave);
        $def = Cedulas::delPerfil($perfil)[str_replace('-', '.', $cedula)] ?? null;
        if (!$def) {
            $this->noExiste();
        }
        $periodo = $this->periodo();
        $papel = Cedulas::papel($programa, $perfil, $def, $periodo);
        return [$programa, $perfil, $def, $periodo, $papel !== '' ? $papel : 'consulta', Cedulas::una($programa['id'], $perfil['clave'], $def['clave'], $periodo)];
    }

    public function cedula(string $id, string $clave, string $cedula): void
    {
        [$programa, $perfil, $def, $periodo, $papel, $c] = $this->deCedula($id, $clave, $cedula);
        $antes = Cedulas::una($programa['id'], $perfil['clave'], $def['clave'], Seguimiento::anterior($periodo));
        $this->vista('cedula', [
            'titulo' => 'Cédula ' . $def['clave'] . ' · ' . $def['nombre'], 'programa' => $programa, 'perfil' => $perfil, 'def' => $def, 'periodo' => $periodo, 'papel' => $papel, 'cedula' => $c,
            'captura' => Cedulas::puedeCapturar($papel, $c), 'valida' => Cedulas::puedeValidar($papel, $c), 'hayAnterior' => !empty($antes['registros']),
        ]);
    }

    public function cedulaPdf(string $id, string $clave, string $cedula): void
    {
        [$programa, $perfil, $def, , , $c] = $this->deCedula($id, $clave, $cedula);
        if (!$c || !$c['registros']) {
            $this->noExiste();
        }
        $this->enviarPdf(Cedulas::pdf($programa, $perfil, $def, $c), 'Cedula_' . $def['clave'] . '_' . $programa['siglas'] . '_' . $c['periodo']);
    }

    public function cedulaAccion(string $id, string $clave, string $cedula): void
    {
        [$programa, $perfil, $def, $periodo, $papel, $c] = $this->deCedula($id, $clave, $cedula);
        $accion = $this->post('accion');
        $revision = in_array($accion, ['validar', 'observar'], true);
        if ($revision ? !Cedulas::puedeValidar($papel, $c) : !Cedulas::puedeCapturar($papel, $c)) {
            $this->noExiste();
        }
        try {
            switch ($accion) {
                case 'registro':
                    $indice = ($_POST['indice'] ?? '') === '' ? null : (int) $_POST['indice'];
                    Cedulas::registro($programa, $perfil, $def, $periodo, is_array($_POST['campo'] ?? null) ? $_POST['campo'] : [], $indice, $papel);
                    flash('exito', $indice === null ? 'Registro agregado.' : 'Registro guardado.');
                    break;
                case 'quitar':
                    Cedulas::quitar($programa, $perfil, $def, $periodo, (int) ($_POST['indice'] ?? -1), $papel);
                    flash('exito', 'Registro quitado.');
                    break;
                case 'copiar':
                    flash('exito', 'Se copiaron ' . Cedulas::copiarAnterior($programa, $perfil, $def, $periodo, $papel) . ' registros del periodo anterior. Actualiza lo que cambió.');
                    break;
                case 'cerrar':
                    Cedulas::cerrar($programa, $perfil, $def, $periodo, $papel);
                    flash('exito', 'Cédula cerrada. La valida otra persona.');
                    break;
                case 'validar':
                case 'observar':
                    Cedulas::revisar($c, $accion === 'validar', $this->post('observacion'), $papel);
                    flash('exito', $accion === 'validar' ? 'Cédula validada.' : 'Cédula devuelta con observaciones.');
                    break;
                default:
                    $this->noExiste();
            }
            Audit::record('acreditaciones.cedula', 'correcto', $accion . ' ' . $programa['siglas'] . ' ' . $perfil['clave'] . ' ' . $def['clave'] . ' ' . $periodo);
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('acreditaciones/cedulas/' . $programa['id'] . '/' . $perfil['clave'] . '/' . str_replace('.', '-', $def['clave']) . '?periodo=' . $periodo);
    }
}
