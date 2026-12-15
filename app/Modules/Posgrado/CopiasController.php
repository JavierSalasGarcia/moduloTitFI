<?php

declare(strict_types=1);

namespace App\Modules\Posgrado;

use App\Core\Audit;
use App\Core\Auth;
use App\Modules\Posgrado\Services\Aviso;
use App\Modules\Titulacion\TitulacionAccess;
use InvalidArgumentException;
use Throwable;

/**
 * Copias con sello y firma de cotejo (certificados y cédulas) de posgrado: el egresado pasa con el responsable de
 * titulación y es ese personal quien sube la copia. Solo ve folio, nombre, programa y esos documentos.
 */
final class CopiasController extends PosgradoBase
{
    public function index(): void
    {
        $this->soloTitulacion();
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
        $filas = [];
        foreach (PosgradoRepository::bandeja($q !== '' ? ['q' => $q] : []) as $f) {
            if ($f['estado'] !== 'abierto') {
                continue;
            }
            $t = PosgradoRepository::obtener((int) $f['id']);
            [$ev] = $this->evaluar($t);
            $docs = array_filter($ev['requisitos'], static fn(array $r): bool => !empty($r['sello']));
            // Sin búsqueda, solo quienes ya subieron su escaneo y aún no tienen la copia con sello.
            if ($q === '' && !array_filter($docs, static fn(array $r): bool => $r['copia'] === null && !empty($r['doc']['ruta']))) {
                continue;
            }
            $filas[] = ['t' => $t, 'docs' => $docs];
        }
        $this->privado();
        $this->vista('copias', ['titulo' => 'Posgrado · Copias cotejadas', 'filas' => $filas, 'q' => $q,
            'maxMb' => max(1, (int) \ajuste('titulacion_max_mb', '5'))]);
    }

    public function subir(string $id, string $clave): void
    {
        // La copia sellada la escanea el responsable de titulación o el personal operativo de posgrado (Apoyo a Grado).
        if (!PosgradoAccess::esPersonalOperativo()) {
            $this->soloTitulacion();
        }
        $t = ctype_digit($id) && strlen($id) < 19 ? PosgradoRepository::obtener((int) $id) : null;
        // Quien egresa no sube su propia copia sellada, aunque además sea personal.
        if ($t === null || $t['estado'] !== 'abierto' || PosgradoAccess::esDueno($t)) {
            $this->noEncontrado();
        }
        [$ev] = $this->evaluar($t);
        $req = $ev['requisitos'][$clave] ?? null;
        if ($req === null || empty($req['sello']) || empty($req['doc']['ruta']) || ($req['doc']['estado'] ?? '') === 'borrador') {
            flash('error', 'El egresado aún no sube el escaneo de ese documento: la copia cotejada se agrega después de que lo suba.');
            redirigir($this->post('volver') === 'gestion' && PosgradoAccess::esPersonal() ? 'posgrado/gestion/' . (int) $t['id'] . '#req-' . $clave : 'posgrado/copias');
        }
        $volver = $this->post('volver') === 'gestion' && PosgradoAccess::esPersonal()
            ? 'posgrado/gestion/' . (int) $t['id'] . '#req-' . $clave : 'posgrado/copias?q=' . rawurlencode((string) $t['folio']);
        $maxMb = max(1, (int) \ajuste('titulacion_max_mb', '5'));
        if ((int) ($_FILES['archivo']['size'] ?? 0) > $maxMb * 1048576) {
            flash('error', 'El PDF excede ' . $maxMb . ' MB. Escanéalo con menor resolución.');
            redirigir($volver);
        }
        try {
            $ruta = guardar_archivo('archivo', 'posgrado/' . (int) $t['id'], ['pdf']);
        } catch (InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir($volver);
        } catch (Throwable $e) {
            error_log('Posgrado: error al guardar copia cotejada: ' . $e->getMessage());
            $ruta = null;
        }
        if ($ruta === null) {
            flash('error', 'Selecciona un archivo PDF.');
            redirigir($volver);
        }
        $completa = rtrim((string) \App\Core\App::config('archivos.storage'), '/\\') . '/' . $ruta;
        // La copia sellada es otro registro (clave@sello): el escaneo del egresado se conserva y queda cotejado.
        $docId = PosgradoRepository::registrarDocumento((int) $t['id'], $clave . '@sello', 'pdf', 'validado', $ruta,
            mb_substr((string) ($_FILES['archivo']['name'] ?? 'copia.pdf'), 0, 255), hash_file('sha256', $completa) ?: null, Auth::id());
        PosgradoRepository::marcarCopiaCotejada($docId, Auth::id());
        PosgradoRepository::cotejarDocumento((int) $req['doc']['id'], Auth::id());
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'cotejo', 'Se agregó la copia cotejada con sello: ' . $req['nombre']);
        Audit::record('posgrado::copia', 'correcto', 'Trámite ' . (int) $t['id'] . ' · ' . $clave);
        $t = $this->sincronizar((int) $t['id']);
        Aviso::egresado($t, 'Copia cotejada recibida', 'Ya está en tu trámite ' . $t['folio'] . ' el escaneo cotejado de «' . $req['nombre'] . '».', false);
        flash('exito', 'Copia registrada como cotejada: ' . $req['nombre'] . '.');
        redirigir($volver);
    }

    public function documento(string $id): void
    {
        $this->soloTitulacion();
        $d = ctype_digit($id) && strlen($id) < 19 ? PosgradoRepository::documento((int) $id) : null;
        if ($d === null || empty($d['ruta']) || !str_ends_with((string) $d['clave'], '@sello')) {
            $this->noEncontrado();
        }
        Audit::record('posgrado::copia', 'atendido', 'Documento ' . (int) $d['id']);
        $this->enviarArchivo((string) $d['ruta'], $d['clave'] . '_' . (int) $d['id'] . '.pdf', true);
    }

    private function soloTitulacion(): void
    {
        if (!TitulacionAccess::esPersonal()) {
            $this->noEncontrado();
        }
    }
}
