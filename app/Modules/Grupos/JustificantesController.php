<?php
declare(strict_types=1);

namespace App\Modules\Grupos;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\BuscadorPersonas;
use App\Modules\Grupos\Services\Grupos;
use App\Modules\Grupos\Services\Justificantes;
use App\Modules\Oficios\Services\OficiosSub;

/** Justificantes de inasistencia: solicitud del alumno («Mis asistencias») y revisión y emisión de la coordinación («Oficios → Justificantes»). */
final class JustificantesController extends Base
{
    private const RUTA_ALUMNO = 'herramientas/mis-asistencias';

    // ------------------------------------------------------------------ alumno

    private function mio(string $id): array
    {
        $j = Grupos::esAlumno() ? Justificantes::obtener((int) $id) : null;
        return $j && (int) $j['alumno_id'] === Auth::id() ? $j : $this->noEncontrado();
    }

    public function solicitud(): void
    {
        if (!Grupos::esAlumno()) {
            $this->noEncontrado();
        }
        $this->vista('solicitud', ['titulo' => 'Solicitar un justificante', 'area' => Justificantes::areaDe(Auth::id()), 'previo' => $_SESSION['justificante_previo'] ?? []]);
        unset($_SESSION['justificante_previo']);
    }

    public function solicitar(): void
    {
        if (!Grupos::esAlumno()) {
            $this->noEncontrado();
        }
        AccessControl::exigirCorreoVerificado('solicitar un justificante');
        $_SESSION['justificante_previo'] = array_intersect_key($_POST, array_flip(['caso', 'evento', 'inicio', 'fin', 'descripcion']));
        $id = $this->intentar(function (): int {
            if (AccessControl::limited('grupos_justificante:' . Auth::id(), 10, 3600)) {
                throw new \InvalidArgumentException('Demasiados intentos. Espera unos minutos.');
            }
            return Justificantes::solicitar(Auth::id(), $_POST);
        }, self::RUTA_ALUMNO . '/justificante');
        unset($_SESSION['justificante_previo']);
        Audit::record('justificantes::solicitar', 'correcto', 'Justificante #' . $id);
        flash('exito', 'Solicitud enviada a tu coordinación. Tiene una semana para responder.');
        redirigir(self::RUTA_ALUMNO . '/justificante/' . $id);
    }

    public function miJustificante(string $id): void
    {
        $j = $this->mio($id);
        header('Cache-Control: no-store, private');
        $this->vista('justificante_alumno', ['titulo' => 'Justificante', 'j' => $j]);
    }

    public function subsanar(string $id): void
    {
        $j = $this->mio($id);
        $this->intentar(fn() => Justificantes::subsanar($j, $_POST), self::RUTA_ALUMNO . '/justificante/' . $j['id']);
        Audit::record('justificantes::subsanar', 'correcto', 'Justificante #' . $j['id']);
        flash('exito', 'Corrección enviada. Tu coordinación tiene una semana para responder.');
        redirigir(self::RUTA_ALUMNO . '/justificante/' . $j['id']);
    }

    /** Lo hace llegar a los profesores de los grupos a los que el alumno se unió después de la aprobación. */
    public function enviar(string $id): void
    {
        $j = $this->mio($id);
        $n = Justificantes::enviarAProfesores((int) $j['id']);
        flash($n ? 'exito' : 'alerta', $n ? 'Enviado a ' . $n . ($n === 1 ? ' profesor.' : ' profesores.') : 'Tus profesores de esas fechas ya lo tienen.');
        redirigir(self::RUTA_ALUMNO . '/justificante/' . $j['id']);
    }

    // ------------------------------------------------------------------ coordinación y Subdirección

    private function resuelve(): void
    {
        if (!Justificantes::resuelve()) {
            $this->noEncontrado();
        }
    }

    /** @return array{0:array,1:array} justificante y área con la que resuelve */
    private function deMiArea(string $id): array
    {
        $this->resuelve();
        $j = Justificantes::obtener((int) $id);
        $a = $j ? Justificantes::areaPara($j) : null;
        return $a ? [$j, $a] : $this->noEncontrado();
    }

    public function index(): void
    {
        $this->resuelve();
        header('Cache-Control: no-store, private');
        $vista = in_array($_GET['ver'] ?? '', ['resueltos', 'espera'], true) ? (string) $_GET['ver'] : '';
        $this->vista('justificantes', ['titulo' => 'Justificantes de inasistencia', 'ver' => $vista, 'filas' => Justificantes::bandeja($vista), 'areas' => Justificantes::misAreas()]);
    }

    public function ver(string $id): void
    {
        [$j, $area] = $this->deMiArea($id);
        header('Cache-Control: no-store, private');
        $this->vista('justificante', ['titulo' => 'Justificante de ' . $j['alumno'], 'j' => $j, 'area' => $area]);
    }

    public function aprobar(string $id): void
    {
        [$j, $area] = $this->deMiArea($id);
        $oficio = $this->intentar(fn(): int => Justificantes::aprobar($j, $area), 'oficios-justificantes/' . $j['id']);
        Audit::record('justificantes::aprobar', 'correcto', 'Justificante #' . $j['id'] . ' · oficio #' . $oficio);
        flash('exito', 'Justificante aprobado: las faltas ya quedaron justificadas. Firma el oficio para que el alumno lo reciba.');
        redirigir('oficios/subdireccion/' . $oficio . '/firmar');
    }

    public function negar(string $id): void
    {
        [$j] = $this->deMiArea($id);
        $this->intentar(fn() => Justificantes::negar($j, $this->post('motivo')), 'oficios-justificantes/' . $j['id']);
        Audit::record('justificantes::negar', 'correcto', 'Justificante #' . $j['id']);
        flash('exito', $j['subsanado_en'] === null ? 'Negado. El alumno puede corregirlo una vez, en los próximos 7 días.' : 'Negado de forma definitiva.');
        redirigir('oficios-justificantes');
    }

    public function nuevo(): void
    {
        $this->resuelve();
        $this->vista('justificante_nuevo', ['titulo' => 'Emitir un justificante', 'areas' => Justificantes::misAreas(), 'previo' => $_SESSION['justificante_previo'] ?? []]);
        unset($_SESSION['justificante_previo']);
    }

    public function emitir(): void
    {
        $this->resuelve();
        $_SESSION['justificante_previo'] = array_intersect_key($_POST, array_flip(['caso', 'evento', 'inicio', 'fin', 'descripcion']));
        $n = $this->intentar(function (): int {
            $a = Justificantes::misAreas();
            $area = $a[$this->post('serie')] ?? (count($a) === 1 ? reset($a) : throw new \InvalidArgumentException('Elige el área que lo emite.'));
            return Justificantes::emitir($area, (array) ($_POST['alumnos'] ?? []), $_POST);
        }, 'oficios-justificantes/nuevo');
        unset($_SESSION['justificante_previo']);
        Audit::record('justificantes::emitir', 'correcto', $n . ' justificantes');
        flash('exito', ($n === 1 ? 'Justificante emitido: las faltas ya quedaron justificadas.' : $n . ' justificantes emitidos: las faltas ya quedaron justificadas.') . ' Falta firmar ' . ($n === 1 ? 'el oficio.' : 'los oficios.'));
        redirigir('firmas');
    }

    public function personas(): void
    {
        $this->resuelve();
        BuscadorPersonas::responder(['alumno']);
    }

    // ------------------------------------------------------------------ archivos

    /** Documento probatorio: solo el alumno y quien resuelve. */
    public function archivo(string $id, string $aid): void
    {
        $j = Justificantes::obtener((int) $id);
        if (!$j || !((int) $j['alumno_id'] === Auth::id() || Justificantes::areaPara($j))) {
            $this->noEncontrado();
        }
        foreach ($j['archivos'] as $a) {
            if ((int) $a['id'] === (int) $aid) {
                $bytes = Justificantes::contenido($a) ?? $this->noEncontrado();
                Audit::record('justificantes::documento', 'correcto', 'Justificante #' . $j['id'] . ' · documento #' . $a['id']);
                $this->enviarArchivo($bytes, (string) $a['tipo'], (string) $a['nombre']);
            }
        }
        $this->noEncontrado();
    }

    /** Oficio firmado: el alumno, quien resuelve y los profesores de sus grupos. */
    public function oficio(string $id): void
    {
        $j = Justificantes::obtener((int) $id);
        $puede = $j && ((int) $j['alumno_id'] === Auth::id() || Justificantes::areaPara($j)
            || (Grupos::esPersonal() && in_array(Auth::id(), array_map('intval', array_column(Grupos::deAlumno((int) $j['alumno_id']), 'profesor_id')), true)));
        $o = $puede && $j['oficio_id'] ? OficiosSub::obtener((int) $j['oficio_id']) : null;
        $f = $o && $o['estado'] === 'firmado' && $o['pdf_firmado'] ? Services\Acuerdos::storage() . '/oficios_sub/' . basename((string) $o['pdf_firmado']) : '';
        if ($f === '' || !is_file($f)) {
            $this->noEncontrado();
        }
        $this->enviarArchivo((string) file_get_contents($f), 'application/pdf', 'justificante-' . (int) $j['id'] . '.pdf');
    }

    private function enviarArchivo(string $bytes, string $tipo, string $nombre): never
    {
        header('Content-Type: ' . $tipo);
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $nombre) . '"');
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: no-store, private');
        echo $bytes;
        exit;
    }
}
