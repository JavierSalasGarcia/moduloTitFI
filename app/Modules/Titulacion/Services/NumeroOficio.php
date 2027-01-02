<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\Auth;
use App\Core\Database;

/**
 * Número de oficio: consecutivo anual por quien firma. Lo que firma la Subdirección (o la Dirección) usa la serie
 * «subdireccion» (ACAD/FI/###/AAAA) y lo que firma la Jefatura de Evaluación Profesional y Grado, la serie «jefatura».
 * El número se aparta al generar el oficio y queda en la bitácora con el destinatario y el asunto; sustituye a los
 * controles de oficios en Excel.
 */
final class NumeroOficio
{
    public const SERIES = ['subdireccion' => 'Subdirección Académica', 'jefatura' => 'Evaluación Profesional y Grado'];
    public const FORMATOS = ['subdireccion' => 'ACAD/FI/{n}/{AAAA}', 'jefatura' => 'FI/DEPyG/{n}/{AAAA}',
        'sa_com' => 'SA/COM/{n}/{AAAA}', 'sa_const' => 'SA/CONST/{n}/{AAAA}'];   // comisiones y constancias de la Subdirección (Oficios\Services\Firmas)

    public static function formato(string $serie): string
    {
        if (str_starts_with($serie, 'dep_')) {   // áreas de Oficios (Coordinaciones, Departamentos): formato propio de cada una
            return \App\Modules\Oficios\Services\Areas::formato($serie);
        }
        return (string) \ajuste('titulacion_oficio_formato_' . $serie, self::FORMATOS[$serie] ?? '{n}/{AAAA}');
    }

    public static function texto(string $serie, int $numero, int $anio): string
    {
        return strtr(self::formato($serie), ['{n}' => str_pad((string) $numero, 3, '0', STR_PAD_LEFT), '{AAAA}' => (string) $anio]);
    }

    /** Número que tomaría el siguiente oficio de la serie en el año en curso. */
    public static function siguiente(string $serie, ?int $anio = null): int
    {
        $anio ??= (int) date('Y');
        $ultimo = Database::valor('SELECT ultimo FROM tit_oficio_series WHERE serie = ? AND anio = ?', [$serie, $anio]);
        $n = max((int) $ultimo, self::piso($serie)) + 1;
        while (self::usado(self::texto($serie, $n, $anio))) {
            $n++;
        }
        return $n;
    }

    /** Último número que no da la plataforma cada año: en la Dirección, del 1 al 99 se reservan para papel (ajuste `titulacion_oficio_inicio_<serie>`). */
    private static function piso(string $serie): int
    {
        $direccion = str_starts_with($serie, 'dep_') && (\App\Modules\Oficios\Services\Areas::de($serie)['clave'] ?? '') === 'direccion';
        return max(1, (int) \ajuste('titulacion_oficio_inicio_' . $serie, $direccion ? '100' : '1')) - 1;
    }

    /** ¿Ya lleva ese número algún oficio de las áreas, de Titulación o de los Consejos (aunque esté cancelado)? */
    public static function usado(string $texto): bool
    {
        return (bool) Database::valor('SELECT 1 FROM ofs_oficios WHERE numero_texto = ? UNION ALL SELECT 1 FROM tit_oficios WHERE texto = ? UNION ALL SELECT 1 FROM consejos_oficios WHERE numero = ? LIMIT 1', [$texto, $texto, $texto]);
    }

    /**
     * Aparta el siguiente número y lo registra en la bitácora. Si el folio no es de un trámite (vista previa), no
     * aparta nada y devuelve el número con guiones.
     */
    public static function apartar(string $serie, string $folio, string $asunto, string $dirigidoA, ?string $codigo): string
    {
        $anio = (int) date('Y');
        $tid = $folio !== '' ? Database::valor('SELECT id FROM tit_tramites WHERE folio = ?', [strtok($folio, ' ')]) : null;
        if (!$tid || !isset(self::SERIES[$serie])) {
            return strtr(self::formato($serie), ['{n}' => '___', '{AAAA}' => (string) $anio]);
        }
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) {
            $pdo->beginTransaction();
        }
        try {
            Database::ejecutar('INSERT IGNORE INTO tit_oficio_series (serie, anio, ultimo) VALUES (?, ?, 0)', [$serie, $anio]);
            $n = self::libre($serie, $anio);
            Database::ejecutar('UPDATE tit_oficio_series SET ultimo = ? WHERE serie = ? AND anio = ?', [$n, $serie, $anio]);
            $texto = self::texto($serie, $n, $anio);
            Database::ejecutar(
                'INSERT INTO tit_oficios (serie, anio, numero, texto, tramite_id, asunto, dirigido_a, verificacion, generado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$serie, $anio, $n, $texto, (int) $tid, mb_substr($asunto, 0, 250), mb_substr($dirigidoA, 0, 250), $codigo, Auth::id() ?: null]
            );
            if ($propia) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return $texto;
    }

    /**
     * Reserva el siguiente número de la serie en el año (contador único de la Subdirección Académica: lo usan Titulación, los dictámenes
     * de los Consejos y los oficios de la Subdirección). Debe llamarse dentro de una transacción si el llamador ya abrió una.
     * @return array{0:int,1:string} número y texto completo (p. ej. «ACAD/FI/447/2026»)
     */
    public static function reservar(string $serie = 'subdireccion', ?int $anio = null): array
    {
        $anio ??= (int) date('Y');
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) {
            $pdo->beginTransaction();
        }
        try {
            Database::ejecutar('INSERT IGNORE INTO tit_oficio_series (serie, anio, ultimo) VALUES (?, ?, 0)', [$serie, $anio]);
            $n = self::libre($serie, $anio);
            Database::ejecutar('UPDATE tit_oficio_series SET ultimo = ? WHERE serie = ? AND anio = ?', [$n, $serie, $anio]);
            if ($propia) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return [$n, self::texto($serie, $n, $anio)];
    }

    /** Siguiente número sin usar, con el contador ya bloqueado para esta transacción. */
    private static function libre(string $serie, int $anio): int
    {
        Database::valor('SELECT ultimo FROM tit_oficio_series WHERE serie = ? AND anio = ? FOR UPDATE', [$serie, $anio]);
        return self::siguiente($serie, $anio);
    }

    /** Adelanta el contador; nunca lo regresa, para no repetir números ya usados. */
    public static function adelantar(string $serie, int $anio, int $ultimo): void
    {
        Database::ejecutar('INSERT INTO tit_oficio_series (serie, anio, ultimo) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE ultimo = GREATEST(ultimo, VALUES(ultimo))', [$serie, $anio, $ultimo]);
    }

    /** Fija el último número usado de la serie en el año (para continuar la numeración de los controles anteriores). */
    public static function fijarUltimo(string $serie, int $anio, int $ultimo): void
    {
        Database::ejecutar('INSERT INTO tit_oficio_series (serie, anio, ultimo) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE ultimo = VALUES(ultimo)', [$serie, $anio, $ultimo]);
    }

    /** Bitácora de oficios con el documento al que quedó ligado cada número (por su código de verificación). */
    public static function bitacora(?int $anio, ?string $serie, string $q = ''): array
    {
        $donde = ['1 = 1'];
        $p = [];
        if ($anio) {
            $donde[] = 'o.anio = ?';
            $p[] = $anio;
        }
        if ($serie && isset(self::SERIES[$serie])) {
            $donde[] = 'o.serie = ?';
            $p[] = $serie;
        }
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $donde[] = '(o.texto LIKE ? OR o.asunto LIKE ? OR o.dirigido_a LIKE ? OR t.folio LIKE ?)';
            array_push($p, $like, $like, $like, $like);
        }
        return Database::todas(
            'SELECT o.*, t.folio, u.nombre AS generado_nombre, v.documento_id, v.ruta AS guardado, v.revision_id
             FROM tit_oficios o JOIN tit_tramites t ON t.id = o.tramite_id
             LEFT JOIN usuarios u ON u.id = o.generado_por
             LEFT JOIN tit_verificaciones v ON v.codigo = o.verificacion
             WHERE ' . implode(' AND ', $donde) . ' ORDER BY o.anio DESC, o.serie, o.numero DESC LIMIT 500',
            $p
        );
    }
}
