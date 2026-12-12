<?php
declare(strict_types=1);

namespace App\Modules\Titulacion;

use App\Modules\Titulacion\Services\Asesorias;

/**
 * «Mis asesorados»: cómo va cada estudiante de licenciatura que la sesión asesora o coasesora (por su correo en el protocolo):
 * etapa, lo que falta del expediente y su siguiente paso. Desde aquí se abre su expediente para ayudarle a llenarlo.
 * Doble ciego: nada de esta página dice quién revisa o revisó el protocolo.
 */
final class AsesoradosController extends TitulacionBase
{
    public function index(): void
    {
        $this->privado();
        $tramites = Asesorias::tramites();
        if ($tramites === []) {
            $this->noEncontrado();
        }
        $filas = [];
        foreach ($tramites as $t) {
            [$flujo] = $this->evaluar($t);
            $etapas = $flujo['etapas'];
            $act = null;
            foreach ($etapas as $e) {
                if ($e['situacion'] === 'actual') {
                    $act = $e;
                    break;
                }
            }
            $faltan = $observados = [];
            if ($act !== null) {
                foreach ($act['docs_estado'] ?? [] as $d) {
                    if ($d['ok'] || ($d['def']['origen'] ?? '') !== 'alumno') {
                        continue;
                    }
                    if ($d['estado'] === 'rechazado') {
                        $observados[] = (string) $d['def']['nombre'];
                    } elseif ($d['estado'] === 'pendiente') {
                        $faltan[] = (string) $d['def']['nombre'];
                    }
                }
            }
            $filas[] = [
                't' => $t,
                'rol' => Asesorias::rol($t),
                'etapa' => $act,
                'hechas' => count(array_filter($etapas, static fn(array $e): bool => $e['situacion'] === 'completa')),
                'total' => count($etapas),
                'faltanDatos' => $act !== null && $act['tipo'] !== 'confirmacion' && !$act['captura_ok'],
                'faltan' => $faltan,
                'observados' => $observados,
            ];
        }
        $this->vista('asesorados', [
            'titulo' => 'Mis asesorados',
            'filas' => $filas,
            'modalidades' => Catalogo::modalidades(),
        ]);
    }
}
