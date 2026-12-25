<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Core\Cifrado;
use App\Core\Database;
use App\Modules\Notificaciones\Notificaciones;

/**
 * Alerta temprana de asistencia (docs/MIS_CLASES.md, «Alerta temprana»): quién va abajo del mínimo, cuántas faltas le quedan, el aviso
 * al alumno y el cruce con los parciales que anotó, para tutoría. No guarda porcentajes: todo se calcula con Asistencias::cuentas.
 */
final class Riesgo
{
    /**
     * Asistencia mínima para tener derecho a evaluación ordinaria final: 80 % de las clases impartidas (artículo 108, fracción II, del
     * Reglamento de Facultades y Escuelas Profesionales de la UAEM). En posgrado no se marca riesgo.
     */
    public const MINIMO = 80.0;
    /** Mínimo para evaluación extraordinaria: 60 % (artículo 110, fracción II, del mismo reglamento). */
    public const EXTRAORDINARIA = 60.0;
    /** Mínimo para evaluación a título de suficiencia: 30 % (artículo 111, fracción II). */
    public const TITULO = 30.0;
    public const FUNDAMENTO = 'artículos 108, 110 y 111 del Reglamento de Facultades y Escuelas Profesionales de la UAEM';
    /** Antes de este número de sesiones no se avisa ni se marca a nadie: una falta en la primera semana no es una tendencia. */
    public const MIN_SESIONES = 5;
    /** Parcial anotado por el alumno que se considera reprobatorio. */
    public const PARCIAL_MINIMO = 6.0;

    public static function aplica(array $g): bool
    {
        return ($g['nivel'] ?? '') !== 'posgrado';
    }

    /** Evaluación a la que alcanza un porcentaje de asistencia, por reglamento. */
    public static function derecho(float $porcentaje): string
    {
        return $porcentaje >= self::MINIMO ? 'Ordinaria' : ($porcentaje >= self::EXTRAORDINARIA ? 'Extraordinaria' : ($porcentaje >= self::TITULO ? 'Título de suficiencia' : 'Ninguna'));
    }

    /** Lo que el reglamento dice de un porcentaje abajo del mínimo, para el alumno; cadena vacía si no aplica. */
    public static function consecuencia(array $g, ?array $c): string
    {
        if (!self::aplica($g) || !self::bajo($c)) {
            return '';
        }
        $p = (float) $c['porcentaje'];
        return 'Para la evaluación ordinaria final se necesita 80 % de asistencia. '
            . ($p >= self::EXTRAORDINARIA ? 'Con lo que llevas alcanzas la extraordinaria (mínimo 60 %).' : ($p >= self::TITULO ? 'Con lo que llevas solo alcanzas la de título de suficiencia (mínimo 30 %; la extraordinaria pide 60 %).' : 'Con menos de 30 % no se alcanza ninguna evaluación.'))
            . ' Fundamento: ' . self::FUNDAMENTO . '.';
    }

    /** ¿Esa cuenta (Asistencias::cuentas) está abajo del mínimo, con sesiones suficientes para decirlo? */
    public static function bajo(?array $c): bool
    {
        return $c !== null && $c['porcentaje'] !== null && (int) $c['total'] >= self::MIN_SESIONES && (float) $c['porcentaje'] < self::MINIMO;
    }

    /**
     * Lo que el alumno necesita saber de su margen, con solo las sesiones registradas (sin suponer cuántas clases faltan):
     * - abajo del mínimo: cuántas clases seguidas debe asistir para volver a él;
     * - arriba: cuántas faltas seguidas aguanta hoy sin bajar del mínimo.
     * @return array{bajo:bool,recuperar:int,faltas:int}|null null si todavía no hay sesiones
     */
    public static function margen(?array $c): ?array
    {
        if ($c === null || (int) $c['total'] === 0) {
            return null;
        }
        $n = (int) $c['total'];
        $ok = (int) $c['presentes'] + (int) $c['justificadas'];
        $m = self::MINIMO / 100;
        if ($ok < $m * $n) {
            // (ok + k) / (n + k) >= m  →  k >= (m·n − ok) / (1 − m)
            return ['bajo' => true, 'recuperar' => (int) ceil(($m * $n - $ok) / (1 - $m) - 1e-9), 'faltas' => 0];
        }
        // ok / (n + f) >= m  →  f <= ok / m − n
        return ['bajo' => false, 'recuperar' => 0, 'faltas' => max(0, (int) floor($ok / $m - $n + 1e-9))];
    }

    /** Frase para el alumno; cadena vacía si no hay nada que decir. */
    public static function frase(array $g, ?array $c): string
    {
        $m = self::aplica($g) ? self::margen($c) : null;
        if ($m === null) {
            return '';
        }
        $min = rtrim(rtrim(number_format(self::MINIMO, 1), '0'), '.');
        if ($m['bajo']) {
            return 'Estás abajo del ' . $min . ' % de asistencia. Para recuperarlo necesitas asistir a ' . ($m['recuperar'] === 1 ? 'la próxima clase' : 'las próximas ' . $m['recuperar'] . ' clases') . ' sin faltar.';
        }
        if ($m['faltas'] === 0) {
            return 'Estás en el límite: con una falta más bajas del ' . $min . ' % de asistencia.';
        }
        return 'Con lo registrado hasta hoy, ' . ($m['faltas'] === 1 ? 'te queda 1 falta' : 'te quedan ' . $m['faltas'] . ' faltas') . ' antes de bajar del ' . $min . ' % de asistencia.';
    }

    /**
     * Alumnos del grupo abajo del mínimo, del porcentaje más bajo al más alto.
     * @return array<int,array{usuario_id:int,nombre:string,email:string,porcentaje:float,faltas:int,total:int}>
     */
    public static function delGrupo(array $g, ?array $cuentas = null): array
    {
        if (!self::aplica($g)) {
            return [];
        }
        $cuentas ??= Asistencias::cuentas((int) $g['id']);
        $r = [];
        foreach (Grupos::alumnos((int) $g['id']) as $a) {
            $c = $cuentas[(int) $a['usuario_id']] ?? null;
            if (self::bajo($c)) {
                $r[] = ['usuario_id' => (int) $a['usuario_id'], 'nombre' => (string) $a['nombre'], 'email' => (string) $a['email'], 'porcentaje' => (float) $c['porcentaje'], 'faltas' => (int) $c['faltas'], 'total' => (int) $c['total']];
            }
        }
        usort($r, static fn(array $a, array $b): int => $a['porcentaje'] <=> $b['porcentaje']);
        return $r;
    }

    /**
     * Avisa dentro de Traza FI a cada alumno la primera vez que baja del mínimo; si se recupera, la marca se quita y un nuevo descenso
     * vuelve a avisar. Sin correo ni push. Se llama cuando una lista ya quedó completa (a mano, por Teams, en bloque) y, para el QR,
     * al abrir la siguiente sesión, antes de crearla. @return int avisos enviados
     */
    public static function avisar(array $g): int
    {
        if (!self::aplica($g)) {
            return 0;
        }
        $cuentas = Asistencias::cuentas((int) $g['id']);
        $n = 0;
        foreach (Database::todas("SELECT al.id, al.usuario_id, al.aviso_asistencia, u.email FROM gru_alumnos al JOIN usuarios u ON u.id = al.usuario_id WHERE al.grupo_id = ? AND al.estado = 'aceptado'", [$g['id']]) as $a) {
            $c = $cuentas[(int) $a['usuario_id']] ?? null;
            $bajo = self::bajo($c);
            if ($bajo === (bool) $a['aviso_asistencia']) {
                continue;
            }
            Database::ejecutar('UPDATE gru_alumnos SET aviso_asistencia = ? WHERE id = ?', [$bajo ? 1 : 0, $a['id']]);
            if ($bajo) {
                Notificaciones::crear((string) $a['email'], 'Tu asistencia en ' . $g['materia'] . ' bajó a ' . $c['porcentaje'] . ' %',
                    'Llevas ' . (int) $c['faltas'] . ((int) $c['faltas'] === 1 ? ' falta' : ' faltas') . ' en ' . (int) $c['total'] . ' sesiones de ' . $g['materia'] . ', grupo ' . $g['grupo'] . '. '
                    . self::frase($g, $c) . ' Si tus faltas tienen motivo, solicita un justificante en «Mis asistencias».', 'acuerdos-evaluacion/materia/' . (int) $g['id'], 'grupos');
                $n++;
            }
        }
        return $n;
    }

    /** Igual que avisar(), pero un error aquí nunca impide guardar la asistencia. */
    public static function avisarSinFallar(array $g): void
    {
        try {
            self::avisar($g);
        } catch (\Throwable $e) {
            error_log('Grupos, aviso de asistencia: ' . $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ Subdirección Académica

    /**
     * Alerta temprana para tutoría: un renglón por alumno y materia con su asistencia y los parciales que anotó, solo de quienes van
     * abajo del mínimo de asistencia o anotaron un parcial reprobatorio. Primero quien reúne las dos señales.
     */
    public static function alerta(string $periodo): array
    {
        $notas = [];
        foreach (Database::todas('SELECT c.grupo_id, c.usuario_id, c.tipo, c.calificacion FROM cls_calificaciones c JOIN gru_grupos g ON g.id = c.grupo_id AND g.periodo = ?', [$periodo]) as $c) {
            try {
                $notas[$c['grupo_id'] . '-' . $c['usuario_id']][$c['tipo']] = (string) Cifrado::descifrar((string) $c['calificacion'], 'cls_calificaciones.calificacion');
            } catch (\Throwable) {
                // una nota ilegible no detiene el reporte
            }
        }
        $r = [];
        foreach (Database::todas("SELECT g.*, p.nombre AS profesor FROM gru_grupos g JOIN usuarios p ON p.id = g.profesor_id WHERE g.periodo = ? AND g.activo = 1", [$periodo]) as $g) {
            $cuentas = Asistencias::cuentas((int) $g['id']);
            foreach (Grupos::alumnos((int) $g['id']) as $a) {
                $c = $cuentas[(int) $a['usuario_id']] ?? null;
                $n = $notas[$g['id'] . '-' . $a['usuario_id']] ?? [];
                $bajaAsistencia = self::aplica($g) && self::bajo($c);
                $reprobado = (bool) array_filter($n, static fn(string $v): bool => $v !== '' && (float) $v < self::PARCIAL_MINIMO);
                if (!$bajaAsistencia && !$reprobado) {
                    continue;
                }
                $r[] = ['alumno' => (string) $a['nombre'], 'email' => (string) $a['email'], 'programa' => (string) $g['programa'], 'materia' => (string) $g['materia'], 'grupo' => (string) $g['grupo'],
                    'profesor' => (string) $g['profesor'], 'porcentaje' => $c['porcentaje'] ?? null, 'faltas' => (int) ($c['faltas'] ?? 0), 'sesiones' => (int) ($c['total'] ?? 0),
                    'parcial1' => $n['parcial1'] ?? '', 'parcial2' => $n['parcial2'] ?? '', 'baja_asistencia' => $bajaAsistencia, 'reprobado' => $reprobado];
            }
        }
        $orden = static fn(array $x): array => [$x['baja_asistencia'] && $x['reprobado'] ? 0 : 1, $x['porcentaje'] ?? 101.0, $x['alumno']];
        usort($r, static fn(array $a, array $b): int => $orden($a) <=> $orden($b));
        return $r;
    }

    /**
     * Uso del pase de lista en el semestre: por grupo, cuántas sesiones lleva y cuándo fue la última.
     * @return array{grupos:array,con_lista:int,recientes:int,total:int}
     */
    public static function uso(string $periodo): array
    {
        $grupos = Database::todas("SELECT g.id, g.programa, g.materia, g.grupo, u.nombre AS profesor,
              (SELECT COUNT(*) FROM gru_alumnos al WHERE al.grupo_id = g.id AND al.estado = 'aceptado') AS alumnos,
              (SELECT COUNT(*) FROM gru_sesiones s WHERE s.grupo_id = g.id) AS sesiones,
              (SELECT MAX(s.fecha) FROM gru_sesiones s WHERE s.grupo_id = g.id) AS ultima
            FROM gru_grupos g JOIN usuarios u ON u.id = g.profesor_id WHERE g.periodo = ? AND g.activo = 1 ORDER BY g.programa, g.materia, u.nombre, g.grupo", [$periodo]);
        $hace = date('Y-m-d', strtotime('-14 days'));
        $con = $rec = 0;
        foreach ($grupos as &$g) {
            $g['estado'] = (int) $g['sesiones'] === 0 ? 'nunca' : ((string) $g['ultima'] >= $hace ? 'reciente' : 'sin_actividad');
            $con += (int) $g['sesiones'] > 0 ? 1 : 0;
            $rec += $g['estado'] === 'reciente' ? 1 : 0;
        }
        unset($g);
        return ['grupos' => $grupos, 'con_lista' => $con, 'recientes' => $rec, 'total' => count($grupos)];
    }
}
