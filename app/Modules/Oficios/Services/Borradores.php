<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\Database;
use RuntimeException;

/**
 * Pantalla de borradores (docs/OFICIOS.md, «Borradores»): quien redacta y quien firma editan el mismo oficio en la hoja, se guarda solo y nadie
 * pisa lo que escribió la otra persona. Aquí solo se editan los que siguen en borrador.
 */
final class Borradores
{
    /** Fecha fija, acta y caso de un oficio libre (`datos.fecha`, `datos.acta`, `datos.caso`). @return array{fecha:string,acta:string,caso:string} */
    public static function extras(array $o): array
    {
        $d = json_decode((string) ($o['datos'] ?? ''), true) ?: [];
        return ['fecha' => (string) (Lote::fecha($o) ?? ''), 'acta' => is_string($d['acta'] ?? null) ? $d['acta'] : '', 'caso' => is_string($d['caso'] ?? null) ? $d['caso'] : ''];
    }

    /**
     * Guarda la fecha fija, el acta y el caso; null deja el que tenía y '' lo quita. La fecha decide la leyenda del año y el año del folio, así
     * que con número asignado no puede pasar a otro año.
     */
    public static function ponerExtras(int $id, ?string $fecha, ?string $acta, ?string $caso): void
    {
        $o = OficiosSub::obtener($id);
        if (!$o || ($fecha === null && $acta === null && $caso === null)) {
            return;
        }
        self::validarFecha($fecha, $o);
        $d = json_decode((string) ($o['datos'] ?? ''), true) ?: [];
        $limpio = static fn(string $s, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ', $s) ?? ''), 0, $max);
        foreach (['fecha' => $fecha, 'acta' => $acta === null ? null : $limpio($acta, 120), 'caso' => $caso === null ? null : $limpio($caso, 40)] as $k => $v) {
            if ($v !== null) {
                $d[$k] = $v;
                if ($v === '') {
                    unset($d[$k]);
                }
            }
        }
        $json = $d ? json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null;
        if ($json === $o['datos']) {
            return;
        }
        // La fecha definitiva se pone al enviarlo a firma; si ya está en firma, la nueva entra de una vez.
        Database::ejecutar("UPDATE ofs_oficios SET datos = ?, fecha = CASE WHEN ? IS NULL THEN fecha WHEN estado = 'borrador' THEN NULL ELSE COALESCE(NULLIF(?, ''), fecha) END WHERE id = ?", [$json, $fecha, $fecha, $id]);
        Versiones::registrar($id);
    }

    public static function validarFecha(?string $fecha, ?array $o = null): void
    {
        if ($fecha === null || ($o !== null && $fecha === self::extras($o)['fecha'])) {
            return;
        }
        if ($o !== null && ($o['plantilla'] ?? 'libre') !== 'libre') {
            throw new RuntimeException('La fecha de este oficio no se cambia aquí.');
        }
        if ($fecha !== '' && (!Lote::fechaValida($fecha) || abs((int) substr($fecha, 0, 4) - (int) date('Y')) > 1)) {
            throw new RuntimeException('La fecha del oficio no es válida: solo del año pasado, de este o del siguiente.');
        }
        if (!empty($o['numero']) && (int) substr($fecha ?: date('Y-m-d'), 0, 4) !== (int) $o['anio']) {
            throw new RuntimeException('Ya tiene el número ' . $o['numero_texto'] . ': la fecha debe ser de ' . $o['anio'] . '.');
        }
    }

    /** ¿Se edita en la hoja? El justificante se captura en su formulario. */
    public static function editable(array $o): bool
    {
        return $o['estado'] === 'borrador' && ($o['plantilla'] ?? 'libre') !== Plantillas::JUSTIFICANTE;
    }

    /**
     * Guarda lo escrito si el oficio sigue como lo tenía a la vista la persona.
     * @param array<string,mixed> $c asunto, nombre, cargo, correo, cuerpo, copias, modo, consejos, tipo, fecha, acta, caso, implicados
     * @return array{conflicto:bool,oficio:array}
     */
    public static function guardar(int $id, array $c, string $token): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::una('SELECT id FROM ofs_oficios WHERE id = ? FOR UPDATE', [$id]);
            $o = OficiosSub::obtener($id);
            if (!$o || Versiones::token($o) !== $token) {
                $pdo->rollBack();
                return ['conflicto' => true, 'oficio' => $o ?? []];
            }
            if (!self::editable($o)) {
                throw new RuntimeException('Este oficio ya no es un borrador.');
            }
            $elige = Firmas::elegible($o) && $c['modo'] !== '';
            if ($elige) {
                Firmas::validar($c['modo'], $o, $c['tipo']);
            }
            self::validarFecha($c['fecha'], $o);
            OficiosSub::guardar($id, $c['asunto'], $c['cuerpo'], ['nombre' => $c['nombre'], 'cargo' => $c['cargo'], 'correo' => $c['correo']], $c['copias'], (string) $o['serie'], (string) ($o['plantilla'] ?? 'libre'), null, true);
            if ($elige) {
                Firmas::elegir($id, $c['modo'], $c['consejos'], $c['tipo']);
            }
            self::ponerExtras($id, $c['fecha'], $c['acta'], $c['caso']);
            Implicados::poner($id, $c['implicados'] ?? null);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        Versiones::visto($id);
        return ['conflicto' => false, 'oficio' => OficiosSub::obtener($id) ?? []];
    }

    /** Un oficio en firma vuelve a borrador para corregirlo: conserva su número y se firma otra vez desde la primera persona. */
    public static function regresar(int $id): void
    {
        $o = OficiosSub::obtener($id);
        if (!$o || $o['estado'] !== 'en_firma') {
            throw new RuntimeException('Este oficio no está en firma.');
        }
        Firmas::reiniciar($id);
        Firmas::olvidarLugar($id);
        Database::ejecutar("UPDATE ofs_oficios SET estado = 'borrador', pdf_preparado = NULL WHERE id = ? AND estado = 'en_firma'", [$id]);
        OficiosSub::anotar($id, 'a_borrador');
    }
}
