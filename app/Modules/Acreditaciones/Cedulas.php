<?php
declare(strict_types=1);

namespace App\Modules\Acreditaciones;

use App\Core\Auth;
use App\Core\Database;
use App\Modules\Titulacion\Services\Hoja;

/**
 * Cédulas del organismo capturadas como registros (etapa 2b): cada cédula es una tabla con los campos que el organismo pide
 * (`perfil.formatos[].campos`) y se llena por periodo. Captura quien tiene el criterio de la cédula o un nivel superior; al
 * cerrarla la valida un nivel superior, nunca quien la capturó.
 */
final class Cedulas
{
    public const ESTADOS = ['' => 'Sin capturar', 'borrador' => 'En captura', 'cerrada' => 'Cerrada, por validar', 'validada' => 'Validada', 'observada' => 'Observada'];
    private const MAX_REGISTROS = 400;
    private const MAX_VALOR = 2000;

    /** Cédulas del perfil que se capturan aquí: las que traen campos. @return array<string,array{clave:string,nombre:string,criterio:string,campos:string[]}> */
    public static function delPerfil(array $perfil): array
    {
        $r = [];
        foreach ($perfil['formatos'] ?? [] as $f) {
            if (!empty($f['campos'])) {
                $r[(string) $f['clave']] = ['clave' => (string) $f['clave'], 'nombre' => (string) $f['nombre'], 'criterio' => (string) ($f['criterio'] ?? ''), 'tipo' => (string) ($f['tipo'] ?? ''), 'campos' => array_values(array_map('strval', $f['campos']))];
            }
        }
        return $r;
    }

    public static function una(int $programaId, string $perfil, string $cedula, string $periodo): ?array
    {
        $c = Database::una('SELECT c.*, u.nombre AS autor, r.nombre AS revisor FROM acr_cedulas c JOIN usuarios u ON u.id = c.capturada_por LEFT JOIN usuarios r ON r.id = c.revisada_por
            WHERE c.programa_id = ? AND c.perfil = ? AND c.cedula = ? AND c.periodo = ?', [$programaId, $perfil, $cedula, $periodo]);
        if ($c) {
            $c['registros'] = json_decode((string) $c['datos'], true) ?: [];
        }
        return $c ?: null;
    }

    /** Estado y número de registros de cada cédula en el periodo. @return array<string,array{estado:string,registros:int}> */
    public static function resumen(int $programaId, string $perfil, string $periodo): array
    {
        $r = [];
        foreach (Database::todas('SELECT cedula, estado, datos FROM acr_cedulas WHERE programa_id = ? AND perfil = ? AND periodo = ?', [$programaId, $perfil, $periodo]) as $c) {
            $r[(string) $c['cedula']] = ['estado' => (string) $c['estado'], 'registros' => count(json_decode((string) $c['datos'], true) ?: [])];
        }
        return $r;
    }

    /** Papel de la sesión para la cédula: el del criterio al que pertenece. */
    public static function papel(array $programa, array $perfil, array $def, string $periodo): string
    {
        return Seguimiento::papel($programa, $perfil['clave'], $def['criterio'], Seguimiento::anioDe($periodo));
    }

    public static function puedeCapturar(string $papel, ?array $c): bool
    {
        return Seguimiento::rango($papel) >= 1 && (!$c || in_array($c['estado'], ['borrador', 'observada'], true));
    }

    private static function guardar(array $programa, array $perfil, array $def, string $periodo, array $registros, string $papel): void
    {
        Database::ejecutar(
            'INSERT INTO acr_cedulas (programa_id, perfil, cedula, periodo, datos, estado, capturada_por, capturada_papel) VALUES (?,?,?,?,?,"borrador",?,?)
             ON DUPLICATE KEY UPDATE datos = VALUES(datos), estado = "borrador", capturada_por = VALUES(capturada_por), capturada_papel = VALUES(capturada_papel)',
            [$programa['id'], $perfil['clave'], $def['clave'], $periodo, json_encode(array_values($registros), JSON_UNESCAPED_UNICODE), Auth::id(), $papel]
        );
    }

    /** Agrega un registro o cambia el que ya existe (índice desde 0). @param array<int,mixed> $valores uno por campo */
    public static function registro(array $programa, array $perfil, array $def, string $periodo, array $valores, ?int $indice, string $papel): void
    {
        $c = self::una($programa['id'], $perfil['clave'], $def['clave'], $periodo);
        if (!self::puedeCapturar($papel, $c)) {
            throw new \InvalidArgumentException('Esta cédula ya está cerrada; solo se cambia si la regresan con observaciones.');
        }
        $fila = [];
        foreach ($def['campos'] as $i => $campo) {
            $fila[] = mb_substr(trim((string) ($valores[$i] ?? '')), 0, self::MAX_VALOR);
        }
        if (!array_filter($fila, static fn(string $v): bool => $v !== '')) {
            throw new \InvalidArgumentException('Llena al menos un campo del registro.');
        }
        $reg = $c['registros'] ?? [];
        if ($indice !== null && isset($reg[$indice])) {
            $reg[$indice] = $fila;
        } elseif (count($reg) >= self::MAX_REGISTROS) {
            throw new \InvalidArgumentException('La cédula admite hasta ' . self::MAX_REGISTROS . ' registros por periodo.');
        } else {
            $reg[] = $fila;
        }
        self::guardar($programa, $perfil, $def, $periodo, $reg, $papel);
    }

    public static function quitar(array $programa, array $perfil, array $def, string $periodo, int $indice, string $papel): void
    {
        $c = self::una($programa['id'], $perfil['clave'], $def['clave'], $periodo);
        if (!$c || !self::puedeCapturar($papel, $c) || !isset($c['registros'][$indice])) {
            throw new \InvalidArgumentException('Ese registro ya no se puede quitar.');
        }
        unset($c['registros'][$indice]);
        self::guardar($programa, $perfil, $def, $periodo, $c['registros'], $papel);
    }

    /** Copia a un periodo vacío los registros del periodo anterior, para actualizarlos en lugar de capturar todo otra vez. */
    public static function copiarAnterior(array $programa, array $perfil, array $def, string $periodo, string $papel): int
    {
        $c = self::una($programa['id'], $perfil['clave'], $def['clave'], $periodo);
        $antes = self::una($programa['id'], $perfil['clave'], $def['clave'], Seguimiento::anterior($periodo));
        if (!self::puedeCapturar($papel, $c) || !empty($c['registros']) || empty($antes['registros'])) {
            throw new \InvalidArgumentException('Solo se copia a una cédula vacía, cuando la del periodo anterior tiene registros.');
        }
        self::guardar($programa, $perfil, $def, $periodo, $antes['registros'], $papel);
        return count($antes['registros']);
    }

    public static function cerrar(array $programa, array $perfil, array $def, string $periodo, string $papel): void
    {
        $c = self::una($programa['id'], $perfil['clave'], $def['clave'], $periodo);
        if (!$c || !self::puedeCapturar($papel, $c) || !$c['registros']) {
            throw new \InvalidArgumentException('Para cerrar la cédula captura al menos un registro.');
        }
        Database::ejecutar('UPDATE acr_cedulas SET estado = "cerrada", capturada_por = ?, capturada_papel = ?, cerrada_en = NOW(), revisada_por = NULL, revisada_en = NULL, observacion = "" WHERE id = ?', [Auth::id(), $papel, (int) $c['id']]);
    }

    public static function puedeValidar(string $papel, ?array $c): bool
    {
        return $c && $c['estado'] === 'cerrada' && Seguimiento::puedeRevisar($papel, (string) $c['capturada_papel'], (int) $c['capturada_por']);
    }

    public static function revisar(array $c, bool $aceptar, string $observacion, string $papel): void
    {
        $observacion = trim($observacion);
        if (!self::puedeValidar($papel, $c)) {
            throw new \InvalidArgumentException('La cédula la valida un nivel superior al de quien la capturó.');
        }
        if (!$aceptar && mb_strlen($observacion) < 5) {
            throw new \InvalidArgumentException('Escribe qué debe corregirse.');
        }
        Database::ejecutar('UPDATE acr_cedulas SET estado = ?, revisada_por = ?, revisada_en = NOW(), observacion = ? WHERE id = ?', [$aceptar ? 'validada' : 'observada', Auth::id(), mb_substr($observacion, 0, 500), (int) $c['id']]);
    }

    /** Dibuja la cédula en un PDF ya abierto: cada registro como una ficha con sus campos. */
    public static function dibujar(Hoja $pdf, array $def, array $registros): void
    {
        foreach ($registros as $n => $fila) {
            if ($pdf->GetY() > 235) {
                $pdf->AddPage();
            }
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $pdf->SetFillColor(232, 240, 233);
            $pdf->Cell(0, 5.5, Hoja::l1('Registro ' . ($n + 1)), 1, 1, 'L', true);
            foreach ($def['campos'] as $i => $campo) {
                $valor = (string) ($fila[$i] ?? '');
                if ($valor === '') {
                    continue;
                }
                $pdf->texto($campo . ': ' . $valor, '', 8.5, 'L', 4.2);
            }
            $pdf->Ln(2);
        }
    }

    public static function pdf(array $programa, array $perfil, array $def, array $c): string
    {
        $pdf = Hoja::nueva('', true);
        $pdf->setPrintFooter(false);
        $pdf->titulo('CÉDULA ' . $def['clave'], mb_strtoupper($def['nombre']));
        $pdf->datos([
            ['Programa', (string) $programa['nombre']],
            ['Organismo', $perfil['siglas'] . ' · ' . $perfil['marco']],
            ['Periodo', $c['periodo'] . ' (' . Seguimiento::nombrePeriodo((string) $c['periodo']) . ')'],
            ['Estado', self::ESTADOS[$c['estado']] . ($c['revisor'] ? ' por ' . $c['revisor'] : '')],
            ['Capturó', (string) $c['autor']],
            ['Fecha de emisión', Hoja::fecha()],
        ]);
        $pdf->Ln(3);
        self::dibujar($pdf, $def, $c['registros']);
        return $pdf->Output('S');
    }
}
