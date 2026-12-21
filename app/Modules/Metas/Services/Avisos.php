<?php
declare(strict_types=1);

namespace App\Modules\Metas\Services;

use App\Core\Database;
use App\Core\Despues;
use App\Modules\Notificaciones\Notificaciones;

/**
 * Avisos de las metas (notificación de Traza con push y correo), a quien ocupa el puesto:
 * - al iniciar cada trimestre, con lo que le toca ejecutar y registrar en sus dos primeros meses;
 * - al cerrar el 2.º mes (fecha límite) si una entrega sigue pendiente o con observaciones, y luego cada semana;
 * - desde dos semanas de atraso, con copia a quien supervisa el puesto.
 * No hay cron: se revisa con las visitas al sitio (una vez al día, a partir de las 7:00) y se envía después de responder.
 * Cada aviso se registra en pdm_avisos para no repetirlo.
 */
final class Avisos
{
    public static function revisar(): void
    {
        if ((int) date('G') < 7 || (int) date('Y') < Metas::INICIO) {
            return;
        }
        try {
            if (!self::una('revision|' . date('Y-m-d'), '-')) {
                return;   // ya se revisó hoy
            }
        } catch (\Throwable) {
            return;
        }
        Despues::agregar(static function (): void {
            try {
                self::enviarTodos();
            } catch (\Throwable $e) {
                error_log('Avisos de metas: ' . $e->getMessage());
            }
        });
    }

    public static function enviarTodos(?string $hoy = null): array
    {
        $hoy ??= date('Y-m-d');
        $anio = (int) substr($hoy, 0, 4);
        $tri = Metas::trimestre($hoy);
        $semana = date('o-W', strtotime($hoy));
        $porPersona = [];   // email => [clave, titulo, lineas[]]

        // Inicio de trimestre: todo lo programado en el trimestre en curso.
        foreach (Database::todas(
            "SELECT p.*, a.puesto, a.meta_id, a.actividades, m.texto FROM pdm_programacion p JOIN pdm_asignaciones a ON a.id = p.asignacion_id
               JOIN pdm_metas m ON m.id = a.meta_id WHERE p.anio = ? AND p.trimestre = ? AND p.estado IN ('pendiente','observaciones')
              ORDER BY a.meta_id", [$anio, $tri]) as $e) {
            $porPersona[$e['puesto']]['inicio'][] = $e;
        }
        // Atrasadas: pasó la fecha límite y no hay evidencia aceptada ni enviada.
        foreach (Database::todas(
            "SELECT p.*, a.puesto, a.meta_id, a.actividades, m.texto FROM pdm_programacion p JOIN pdm_asignaciones a ON a.id = p.asignacion_id
               JOIN pdm_metas m ON m.id = a.meta_id WHERE p.fecha_limite < ? AND p.estado IN ('pendiente','observaciones')
              ORDER BY p.fecha_limite, a.meta_id", [$hoy]) as $e) {
            $porPersona[$e['puesto']]['atraso'][] = $e;
        }

        $enviados = [];
        foreach ($porPersona as $puesto => $grupos) {
            $t = Puestos::titular($puesto);
            if (!$t || empty($t['email'])) {
                continue;
            }
            if (!empty($grupos['inicio'])) {
                $clave = 'inicio|' . $puesto . '|' . $anio . 'T' . $tri;
                if (self::una($clave, $t['email'])) {
                    $enviados[] = self::enviar($t['email'], 'Metas del Plan de Desarrollo: inicia el ' . $tri . '.º trimestre de ' . $anio,
                        'Al ' . Puestos::nombre($puesto) . ' le toca ejecutar y registrar ' . ($anio === 2027 && $tri === 1 ? 'a más tardar el 19 de marzo' : 'en los dos primeros meses del trimestre') . ", con su .zip de evidencias:\n\n"
                        . self::lista($grupos['inicio']));
                }
            }
            if (!empty($grupos['atraso'])) {
                // Al cerrar el 2.º mes (primer aviso de cada entrega) y después una vez por semana.
                $clave = 'atraso|' . $puesto . '|' . $semana;
                if (self::una($clave, $t['email'])) {
                    $texto = 'El ' . Puestos::nombre($puesto) . " tiene entregas cuya fecha límite ya pasó sin evidencia aceptada. La regla es ejecutar y registrar en los dos primeros meses del trimestre (en el 1.er trimestre de 2027, a más tardar el 19 de marzo):\n\n"
                        . self::lista($grupos['atraso']);
                    $enviados[] = self::enviar($t['email'], 'Metas del Plan de Desarrollo: entregas atrasadas', $texto);
                    // Copia al superior si alguna lleva dos semanas o más de atraso.
                    $graves = array_filter($grupos['atraso'], static fn(array $e): bool => strtotime($e['fecha_limite']) <= strtotime($hoy . ' -14 days'));
                    $ts = Puestos::supervisor($puesto);
                    if ($graves && $ts && !empty($ts['email']) && strtolower($ts['email']) !== strtolower($t['email'])
                        && self::una('copia|' . $puesto . '|' . $semana, $ts['email'])) {
                        $enviados[] = self::enviar($ts['email'], 'Metas del Plan de Desarrollo: atraso de ' . Puestos::nombre($puesto),
                            'Copia para quien supervisa: el ' . Puestos::nombre($puesto) . " lleva dos semanas o más de atraso en estas entregas:\n\n" . self::lista($graves));
                    }
                }
            }
        }
        return $enviados;
    }

    private static function una(string $clave, string $email): bool
    {
        try {
            $st = Database::pdo()->prepare('INSERT IGNORE INTO pdm_avisos (clave, email) VALUES (?, ?)');
            $st->execute([mb_substr($clave, 0, 120), strtolower($email)]);
            return $st->rowCount() > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function lista(array $entregas): string
    {
        // Una línea por tarea: las metas que comparten actividad y evidencia van juntas («PD02-03 · PD02-04»).
        $tareas = [];
        foreach ($entregas as $e) {
            $k = Metas::claveTarea($e);
            if (isset($tareas[$k])) {
                $tareas[$k]['meta_id'] .= ' · ' . $e['meta_id'];
            } else {
                $tareas[$k] = $e;
            }
        }
        $entregas = array_values($tareas);
        $l = [];
        foreach (array_slice($entregas, 0, 30) as $e) {
            $l[] = '- ' . $e['meta_id'] . ' (' . $e['anio'] . '-T' . $e['trimestre'] . ', fecha límite ' . date('d/m/Y', strtotime($e['fecha_limite'])) . '): '
                . mb_strimwidth((string) $e['texto'], 0, 140, '…');
        }
        if (count($entregas) > 30) {
            $l[] = '- y ' . (count($entregas) - 30) . ' más.';
        }
        return implode("\n", $l) . "\n\nRegístralas en Traza FI: Gestión de mi área → Metas del Plan de Desarrollo.";
    }

    private static function enviar(string $email, string $titulo, string $cuerpo): string
    {
        Notificaciones::crear($email, $titulo, $cuerpo, 'metas', 'metas');
        try {
            (new \App\Modules\Reuniones\Services\HostingerMailer())->enviarCompleto([$email], $titulo, $cuerpo . "\n\nTraza FI", '', []);
        } catch (\Throwable $e) {
            error_log('Avisos de metas (correo): ' . $e->getMessage());
        }
        return $email . ': ' . $titulo;
    }
}
