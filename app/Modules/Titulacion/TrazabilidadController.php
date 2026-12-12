<?php
declare(strict_types=1);

namespace App\Modules\Titulacion;

use App\Modules\Titulacion\Services\Trazabilidad;

/** Trazabilidad conjunta con semáforos: dónde va cada trámite y quién se atoró (solo consulta). */
final class TrazabilidadController extends TitulacionBase
{
    public function index(): void
    {
        if (!TitulacionAccess::veTrazabilidad()) {
            $this->prohibido('Trazabilidad de titulación');
        }
        $this->privado();
        $visibles = TitulacionAccess::carrerasTrazabilidad();
        $ver = in_array($_GET['ver'] ?? '', ['pausa', 'concluidos'], true) ? (string) $_GET['ver'] : 'curso';
        $todas = Trazabilidad::filas($visibles, $ver);
        $identidad = TitulacionAccess::veIdentidadTrazabilidad();

        $carrera = (string) ($_GET['carrera'] ?? '');
        $sem = (string) ($_GET['sem'] ?? '');
        $q = mb_strtolower(mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80));
        $resumen = Trazabilidad::resumen($todas);   // el resumen cuenta todo lo visible, no solo lo filtrado
        $filas = array_values(array_filter($todas, static function (array $f) use ($carrera, $sem, $q, $identidad): bool {
            if ($carrera !== '' && $f['carrera'] !== $carrera) {
                return false;
            }
            if ($sem !== '' && $f['semaforo'] !== $sem) {
                return false;
            }
            $texto = mb_strtolower($f['folio'] . ' ' . ($identidad ? $f['alumno_nombre'] . ' ' . $f['titulo'] : ''));
            return $q === '' || str_contains($texto, $q);
        }));

        $todasCarreras = Catalogo::carreras();
        $this->vista('trazabilidad', [
            'titulo' => 'Titulación · Seguimiento y rezagos',
            'filas' => $filas, 'resumen' => $resumen, 'ver' => $ver, 'identidad' => $identidad,
            'carreras' => $visibles === null ? $todasCarreras : array_intersect_key($todasCarreras, array_flip($visibles)),
            'todasCarreras' => $todasCarreras,
            'carrera' => $carrera, 'sem' => $sem, 'q' => (string) ($_GET['q'] ?? ''),
            'umbrales' => Trazabilidad::umbrales(), 'modalidades' => Catalogo::modalidades(),
            'puedeRuta' => $identidad, 'esAdmin' => \App\Core\Auth::tieneRol('admin'), 'esPersonal' => TitulacionAccess::esPersonal(),
        ]);
    }
}
