<?php

declare(strict_types=1);

namespace App\Modules\Posgrado;

use App\Core\Audit;
use App\Core\Auth;
use App\Modules\Posgrado\Services\Comites;
use InvalidArgumentException;
use Throwable;

/**
 * Comités de tesis y protocolos registrados: solo la Coordinación de posgrado (Estudios Avanzados y la coordinación de cada
 * programa). Se registra, por programa, el número de cuenta, el nombre del egresado y su comité (asesor, coasesor y, si lo hay,
 * tutor); el protocolo registrado ante la Secretaría de Ciencias que se sube aquí ya no se le pide al egresado.
 */
final class ComitesController extends PosgradoBase
{
    private function coordinacion(): array
    {
        $this->privado();
        $ids = Comites::programasDeLaSesion();
        if (!$ids) {
            $this->noEncontrado();
        }
        return $ids;
    }

    private function delPrograma(int $id, array $permitidos): array
    {
        $c = Comites::obtener($id);
        if ($c === null || !in_array((int) $c['programa_id'], $permitidos, true)) {
            $this->noEncontrado();
        }
        return $c;
    }

    public function index(): void
    {
        $ids = $this->coordinacion();
        $editar = ctype_digit((string) ($_GET['editar'] ?? '')) ? Comites::obtener((int) $_GET['editar']) : null;
        if ($editar && !in_array((int) $editar['programa_id'], $ids, true)) {
            $editar = null;
        }
        $programas = array_values(array_filter(Comites::programas(), static fn(array $p): bool => in_array($p['id'], $ids, true)));
        $this->vista('comites', [
            'titulo' => 'Posgrado · Comités y protocolos',
            'programas' => $programas,
            'filas' => Comites::lista($ids),
            'editar' => $editar,
            'personas' => ['asesor' => $editar['asesor'] ?? null, 'coasesor' => $editar['coasesor'] ?? null, 'tutor' => $editar['tutor'] ?? null],
        ]);
    }

    public function guardar(): void
    {
        $ids = $this->coordinacion();
        $id = ctype_digit((string) ($_POST['id'] ?? '')) ? (int) $_POST['id'] : 0;
        if ($id) {
            $this->delPrograma($id, $ids);
        }
        $volver = 'posgrado/comites' . ($id ? '?editar=' . $id : '');
        $programa = (int) ($_POST['programa_id'] ?? 0);
        $cuenta = preg_replace('/\D+/', '', (string) ($_POST['cuenta'] ?? '')) ?? '';
        $nombre = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($_POST['nombre'] ?? '')) ?? ''), 0, 150);
        $asesor = Comites::profesorPorCorreo((string) ($_POST['asesor'] ?? ''));
        $coasesor = Comites::profesorPorCorreo((string) ($_POST['coasesor'] ?? ''));
        $tutor = Comites::profesorPorCorreo((string) ($_POST['tutor'] ?? ''));
        $mismos = array_filter([$asesor['usuario_id'] ?? null, $coasesor['usuario_id'] ?? null, $tutor['usuario_id'] ?? null]);
        $error = match (true) {
            !in_array($programa, $ids, true) || Comites::programa($programa) === null => 'Elige un programa de los que coordinas.',
            !preg_match('/^\d{6,9}$/D', $cuenta) => 'El número de cuenta debe tener de 6 a 9 dígitos.',
            mb_strlen($nombre) < 5 => 'Escribe el nombre completo del egresado.',
            $asesor === null => 'Elige al director de la lista (profesores con cuenta en la plataforma).',
            trim((string) ($_POST['coasesor'] ?? '')) !== '' && $coasesor === null => 'No encontramos al codirector: elígelo de la lista.',
            trim((string) ($_POST['tutor'] ?? '')) !== '' && $tutor === null => 'No encontramos al tutor: elígelo de la lista.',
            count($mismos) !== count(array_unique($mismos)) => 'El director, el codirector y el tutor deben ser personas distintas.',
            default => '',
        };
        if ($error !== '') {
            flash('error', $error);
            redirigir($volver);
        }
        $otro = Comites::porCuenta($programa, $cuenta);
        if ($otro && (int) $otro['id'] !== $id) {
            flash('error', 'Ya hay un comité registrado para ese número de cuenta en el programa: edítalo en lugar de crear otro.');
            redirigir($volver);
        }
        try {
            $id = Comites::guardar($id ?: null, $programa, $cuenta, $nombre, ['asesor' => $asesor, 'coasesor' => $coasesor, 'tutor' => $tutor]);
        } catch (Throwable $e) {
            error_log('Posgrado: no se guardó el comité: ' . $e->getMessage());
            flash('error', 'No se pudo guardar el comité. Intenta de nuevo.');
            redirigir($volver);
        }
        Audit::record('posgrado::comite', 'correcto', 'Comité ' . $id . ' · programa ' . $programa);
        $guardado = Comites::obtener($id);
        if ($guardado) {
            Comites::sincronizarTramitesDe($guardado, (int) Auth::id());
        }
        flash('exito', 'Comité guardado. El egresado lo verá en sus datos cuando capture su número de cuenta y su programa.');
        redirigir('posgrado/comites');
    }

    public function borrar(string $id): void
    {
        $c = $this->delPrograma((int) $id, $this->coordinacion());
        Comites::borrar((int) $c['id']);
        Audit::record('posgrado::comite', 'correcto', 'Comité ' . (int) $c['id'] . ' eliminado');
        flash('exito', 'Registro eliminado.');
        redirigir('posgrado/comites');
    }

    public function protocolo(string $id): void
    {
        $c = $this->delPrograma((int) $id, $this->coordinacion());
        try {
            $ruta = guardar_archivo('archivo', 'posgrado/protocolos/' . (int) $c['programa_id'], ['pdf']);
        } catch (InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir('posgrado/comites');
        } catch (Throwable $e) {
            error_log('Posgrado: no se guardó el protocolo: ' . $e->getMessage());
            flash('error', 'No se pudo guardar el archivo. Intenta de nuevo.');
            redirigir('posgrado/comites');
        }
        if ($ruta === null) {
            flash('error', 'Selecciona el PDF del protocolo registrado ante la Secretaría de Ciencias.');
            redirigir('posgrado/comites');
        }
        $absoluta = rtrim((string) \App\Core\App::config('archivos.storage'), '/\\') . '/' . $ruta;
        Comites::guardarProtocolo((int) $c['id'], $ruta, is_file($absoluta) ? (string) hash_file('sha256', $absoluta) : null, (int) Auth::id());
        $c = Comites::obtener((int) $c['id']) ?? $c;
        $n = Comites::sincronizarTramitesDe($c, (int) Auth::id());
        Audit::record('posgrado::comite', 'correcto', 'Protocolo del comité ' . (int) $c['id']);
        flash('exito', 'Protocolo guardado.' . ($n ? ' Ya cuenta como requisito del examen previo del egresado: no se le pide.' : ' Cuando el egresado capture su cuenta y su programa, ya no se le pedirá.'));
        redirigir('posgrado/comites');
    }

    public function verProtocolo(string $id): void
    {
        $c = $this->delPrograma((int) $id, $this->coordinacion());
        if (empty($c['protocolo_ruta'])) {
            $this->noEncontrado();
        }
        Audit::record('posgrado::comite', 'atendido', 'Protocolo ' . (int) $c['id']);
        $this->enviarArchivo((string) $c['protocolo_ruta'], 'protocolo_' . $c['cuenta'] . '.pdf', true);
    }
}
