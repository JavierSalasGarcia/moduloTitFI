<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\AvisoFirma;
use App\Core\Database;
use App\Core\Persona;
use App\Modules\Titulacion\Services\NumeroOficio;
use RuntimeException;

/**
 * Quién firma un oficio redactado en la Subdirección Académica (docs/OFICIOS.md, «Quién firma»): el Subdirector, el Subdirector y otra
 * autoridad, o la Dirección. Como máximo son dos firmas y van en orden: la segunda persona lo recibe en «Por firmar» cuando ya firmó la primera.
 *
 * La primera firma es siempre la del área de la columna `serie`, que también da el número. El resto vive en `ofs_oficios.datos`, sin migración:
 *   firmas.de       «subdireccion» si la serie es otra (Dirección): la Subdirección lo redacta y lo sigue viendo
 *   firmas.segunda  serie del área de la segunda firma
 *   firmas.consejos true: el Subdirector firma como Secretario y el Director como Presidente de los H. H. Consejos
 *   firmas.tipo     «comision» o «constancia»: el número sale de su propia serie (SA/COM, SA/CONST) si firma primero la Subdirección
 *   firmas.lugar    {1|2: recuadro} lugar de la firma de cada persona, si se movió del que calcula el documento (puntos PDF, página desde 0)
 *   firmas.turno    2 cuando ya firmó la primera persona; firmas.primera guarda quién y cuándo
 */
final class Firmas
{
    private const DIRECCION = 'direccion';
    private const AVANZADOS = 'coordinacion_de_estudios_avanzados';

    /** Modo => [área que firma primero y da el número, segunda área o '', texto]. Áreas por clave de departamento. */
    private const MODOS = [
        'subdireccion'           => ['subdireccion_academica', '', 'Solo la Subdirección Académica'],
        'subdireccion_direccion' => ['subdireccion_academica', self::DIRECCION, 'La Subdirección Académica y la Dirección'],
        'direccion'              => [self::DIRECCION, '', 'Solo la Dirección (con folio de la Dirección)'],
        'subdireccion_avanzados' => ['subdireccion_academica', self::AVANZADOS, 'La Subdirección Académica y la Coordinación de Estudios Avanzados'],
        'direccion_avanzados'    => [self::DIRECCION, self::AVANZADOS, 'La Dirección y la Coordinación de Estudios Avanzados (con folio de la Dirección)'],
    ];

    /** Tipo de documento => [serie del número, texto]. */
    private const TIPOS = [
        'oficio'     => [Areas::SUBDIRECCION, 'Oficio'],
        'comision'   => ['sa_com', 'Comisión'],
        'constancia' => ['sa_const', 'Constancia'],
    ];

    /** SQL (alias `o`) de la segunda área y del turno de un oficio. */
    public const SQL_SEGUNDA = "JSON_UNQUOTE(JSON_EXTRACT(o.datos, '$.firmas.segunda'))";
    public const SQL_TURNO = "COALESCE(JSON_EXTRACT(o.datos, '$.firmas.turno'), 1)";
    public const SQL_TIPO = "COALESCE(JSON_UNQUOTE(JSON_EXTRACT(o.datos, '$.firmas.tipo')), 'oficio')";
    public const SQL_DE = "JSON_UNQUOTE(JSON_EXTRACT(o.datos, '$.firmas.de'))";

    // ------------------------------------------------------------------ lectura

    public static function datos(array $o): array
    {
        $d = json_decode((string) ($o['datos'] ?? ''), true);
        return is_array($d) && is_array($d['firmas'] ?? null) ? $d['firmas'] : [];
    }

    /** Serie del área de la segunda firma, o '' si solo firma una persona. */
    public static function segunda(array $o): string
    {
        return (string) (self::datos($o)['segunda'] ?? '');
    }

    public static function turno(array $o): int
    {
        return self::segunda($o) !== '' && (int) (self::datos($o)['turno'] ?? 1) === 2 ? 2 : 1;
    }

    public static function tipo(array $o): string
    {
        $t = (string) (self::datos($o)['tipo'] ?? '');
        return isset(self::TIPOS[$t]) ? $t : 'oficio';
    }

    /** Serie que da el número: la del área que firma primero; las comisiones y constancias de la Subdirección llevan la suya. */
    public static function serieNumero(array $o): string
    {
        return (string) $o['serie'] === Areas::SUBDIRECCION ? self::TIPOS[self::tipo($o)][0] : (string) $o['serie'];
    }

    /** Tipos del selector; con número asignado, solo los que lo conservan. @return array<string,string> */
    public static function tipos(?array $o = null): array
    {
        $r = [];
        foreach (self::TIPOS as $t => [$serie, $texto]) {
            if (empty($o['numero']) || (string) $o['serie'] !== Areas::SUBDIRECCION || $serie === self::serieNumero($o)) {
                $r[$t] = $texto . ' (' . str_replace(['{n}', '{AAAA}'], ['___', date('Y')], NumeroOficio::formato($serie)) . ')';
            }
        }
        return $r;
    }

    /** Serie del área que tiene que firmar ahora. */
    public static function serieEnTurno(array $o): string
    {
        return self::turno($o) === 2 ? self::segunda($o) : (string) $o['serie'];
    }

    /** ¿Lo redactó la Subdirección aunque el número sea de otra área? */
    public static function deSubdireccion(array $o): bool
    {
        return (string) $o['serie'] === Areas::SUBDIRECCION || (self::datos($o)['de'] ?? '') === Areas::SUBDIRECCION;
    }

    /** Quiénes firman, en orden: [serie, nombre y cargo para el documento, cuenta]. @return array<int,array{serie:string,nombre:string,cargo:string[],usuario:?array}> */
    public static function firmantes(array $o): array
    {
        $consejos = !empty(self::datos($o)['consejos']);
        $r = [];
        foreach (array_filter([(string) $o['serie'], self::segunda($o)]) as $serie) {
            $f = OficiosSub::firmante($serie);
            $a = Areas::de($serie);
            if ($consejos && ($c = self::cargoConsejos((string) ($a['clave'] ?? ''), $a['firmante'] ?? null)) !== '') {
                $f['cargo'] = [$c, 'DE LA FACULTAD DE INGENIERÍA'];
            }
            $r[] = ['serie' => $serie, 'nombre' => $f['nombre'], 'cargo' => $f['cargo'], 'usuario' => $a['firmante'] ?? null];
        }
        return $r;
    }

    private static function cargoConsejos(string $clave, ?array $p): string
    {
        $g = static fn(string $m, string $f): string => $p ? Persona::f($p, $m, $f) : $m;
        $c = match ($clave) { 'subdireccion_academica' => $g('SECRETARIO', 'SECRETARIA'), self::DIRECCION => $g('PRESIDENTE', 'PRESIDENTA'), default => '' };
        return $c === '' ? '' : $c . ' DE LOS H. H. CONSEJOS ACADÉMICO Y DE GOBIERNO';
    }

    // ------------------------------------------------------------------ elección

    private static function serieDe(string $clave): string
    {
        foreach (Areas::todas() as $a) {
            if ($a['clave'] === $clave && $a['firmante'] !== null) {
                return $a['serie'];
            }
        }
        return '';
    }

    /** Modo => texto, tengan titular o no. @return array<string,string> */
    public static function textos(): array
    {
        return array_map(static fn(array $m): string => $m[2], self::MODOS);
    }

    /** Opciones del selector: solo áreas con titular vigente y, si el oficio ya tiene número, solo las que lo conservan. @return array<string,string> */
    public static function opciones(?array $o = null): array
    {
        $r = [];
        foreach (self::MODOS as $modo => [$primera, $segunda, $texto]) {
            $s1 = self::serieDe($primera);
            $s2 = $segunda !== '' ? self::serieDe($segunda) : '';
            if ($modo === 'subdireccion') {
                $s1 = Areas::SUBDIRECCION;
            }
            if ($s1 === '' || ($segunda !== '' && $s2 === '') || (!empty($o['numero']) && $s1 !== (string) $o['serie'])) {
                continue;
            }
            $r[$modo] = $texto;
        }
        return $r;
    }

    public static function modo(?array $o): string
    {
        foreach ($o ? self::MODOS : [] as $modo => [$primera, $segunda]) {
            $s1 = $primera === 'subdireccion_academica' ? Areas::SUBDIRECCION : self::serieDe($primera);
            if ($s1 === (string) $o['serie'] && ($segunda !== '' ? self::serieDe($segunda) : '') === self::segunda($o)) {
                return $modo;
            }
        }
        return 'subdireccion';
    }

    /** ¿Se puede elegir quién firma? Solo en oficios libres que redacta la Subdirección. */
    public static function elegible(array $o): bool
    {
        return ($o['plantilla'] ?? 'libre') === 'libre' && self::deSubdireccion($o);
    }

    public static function validar(string $modo, ?array $o = null, ?string $tipo = null): void
    {
        if ($tipo !== null && !isset(self::TIPOS[$tipo])) {
            throw new RuntimeException('Elige si es oficio, comisión o constancia.');
        }
        if ($tipo !== null && !isset(self::tipos($o)[$tipo])) {
            throw new RuntimeException('Ya tiene el número ' . $o['numero_texto'] . ': para cambiar el tipo de documento, cancélalo y emite uno nuevo.');
        }
        if (!isset(self::MODOS[$modo])) {
            throw new RuntimeException('Elige quién firma el oficio.');
        }
        if (!isset(self::opciones($o)[$modo])) {
            throw new RuntimeException(!empty($o['numero']) ? 'El oficio ya tiene el número ' . $o['numero_texto'] . ': para que lo firme otra área, cancélalo y emite uno nuevo.' : 'Falta registrar a quien firma en una de esas áreas (Puestos y relevos).');
        }
    }

    /** Guarda quién firma. Se llama después de OficiosSub::guardar, que ya dejó sin efecto cualquier primera firma. */
    public static function elegir(int $id, string $modo, bool $consejos, ?string $tipo = null): void
    {
        $o = OficiosSub::obtener($id);
        if (!$o || !self::elegible($o) || !in_array($o['estado'], ['borrador', 'en_firma'], true)) {
            throw new RuntimeException('En este oficio no se puede elegir quién firma.');
        }
        self::validar($modo, $o, $tipo);
        $tipo ??= self::tipo($o);
        [$primera, $segunda] = self::MODOS[$modo];
        $serie = $primera === 'subdireccion_academica' ? Areas::SUBDIRECCION : self::serieDe($primera);
        $f = array_filter(['de' => $serie !== Areas::SUBDIRECCION ? Areas::SUBDIRECCION : '', 'segunda' => $segunda !== '' ? self::serieDe($segunda) : '', 'consejos' => $consejos, 'tipo' => $tipo !== 'oficio' ? $tipo : '']);
        self::poner($id, (string) ($o['datos'] ?? ''), $f);
        Database::ejecutar('UPDATE ofs_oficios SET serie = ? WHERE id = ?', [$serie, $id]);
        Versiones::registrar($id);
    }

    private static function poner(int $id, string $datos, array $firmas): void
    {
        $d = json_decode($datos, true) ?: [];
        unset($d['firmas']);
        if ($firmas) {
            $d['firmas'] = $firmas;
        }
        Database::ejecutar('UPDATE ofs_oficios SET datos = ? WHERE id = ?', [$d ? json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null, $id]);
    }

    // ------------------------------------------------------------------ lugar de cada firma

    /** Recuadro que se eligió para la firma 1 o 2, o null si va en el lugar que calcula el documento. */
    public static function lugar(array $o, int $cual): ?array
    {
        $c = self::datos($o)['lugar'][$cual] ?? null;
        return is_array($c) && isset($c['p'], $c['x'], $c['y'], $c['w'], $c['h']) ? $c : null;
    }

    /** Firmas cuyo lugar puede mover la persona: las que faltan, si redacta el oficio, o solo la suya. @return int[] */
    public static function mueve(array $o): array
    {
        if (!in_array($o['estado'] ?? '', ['borrador', 'en_firma'], true)) {
            return [];
        }
        $redacta = \App\Modules\Oficios\OficiosAccess::puedeRedactarOficio($o);
        $r = [];
        foreach (array_filter([1 => (string) $o['serie'], 2 => self::segunda($o)]) as $cual => $serie) {
            if ($cual >= self::turno($o) && ($redacta || Areas::firma($serie))) {
                $r[] = $cual;
            }
        }
        return $r;
    }

    /** Guarda el lugar de una firma; null lo regresa al que calcula el documento. @param ?array{p:int,x:float,y:float,w:float,h:float} $caja */
    public static function guardarLugar(int $id, int $cual, ?array $caja, string $version): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $o = Database::una('SELECT id, estado, serie, datos, actualizado_en FROM ofs_oficios WHERE id = ? FOR UPDATE', [$id]);
            if (!$o || (string) $o['actualizado_en'] !== $version || !in_array($cual, self::mueve($o), true)) {
                throw new RuntimeException('El oficio cambió desde que abriste esta página. Recárgala.');
            }
            $f = self::datos($o);
            $f['lugar'][$cual] = $caja;
            $f['lugar'] = array_filter($f['lugar']);
            self::poner($id, (string) $o['datos'], array_filter($f));
            OficiosSub::anotar($id, 'lugar_firma', $caja === null ? 'Lugar automático' : 'Página ' . ($caja['p'] + 1));
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Al cambiar el texto, el documento se acomoda de nuevo: las firmas vuelven a su lugar automático. */
    public static function olvidarLugar(int $id): void
    {
        $o = Database::una('SELECT datos FROM ofs_oficios WHERE id = ?', [$id]);
        $f = $o ? self::datos($o) : [];
        if (isset($f['lugar'])) {
            unset($f['lugar']);
            self::poner($id, (string) $o['datos'], $f);
        }
    }

    // ------------------------------------------------------------------ turnos

    /** Antes de enviar a firma: las dos áreas deben tener titular y no puede ser la misma persona. */
    public static function comprobar(array $o): void
    {
        if (self::segunda($o) === '') {
            return;
        }
        $ids = array_map(static fn(array $f): int => (int) ($f['usuario']['id'] ?? 0), self::firmantes($o));
        if (in_array(0, $ids, true)) {
            throw new RuntimeException('Falta registrar a quien firma en una de las áreas (Puestos y relevos).');
        }
        if (count(array_unique($ids)) < 2) {
            throw new RuntimeException('Las dos firmas serían de la misma persona: elige una sola.');
        }
    }

    /**
     * Registra la primera de dos firmas: el garabato queda cifrado hasta que firme la segunda persona, que es cuando se arma el PDF.
     * @return string nombre de quien sigue
     */
    public static function primera(array $o, string $trazoPng): string
    {
        $id = (int) $o['id'];
        $yo = OficiosSub::actorId();
        $sigue = self::firmantes($o)[1];
        if (empty($sigue['usuario']['id'])) {
            throw new RuntimeException('Falta registrar a quien da la segunda firma (Puestos y relevos).');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $act = Database::una('SELECT estado, serie, datos, actualizado_en FROM ofs_oficios WHERE id = ? FOR UPDATE', [$id]);
            if (!$act || $act['estado'] !== 'en_firma' || self::turno($act) !== 1 || $act['actualizado_en'] !== $o['actualizado_en']) {
                throw new RuntimeException('El oficio cambió mientras lo firmabas. Recarga la página.');
            }
            Trazos::guardarFirma($id, $yo, $trazoPng);
            self::poner($id, (string) $act['datos'], ['turno' => 2, 'primera' => ['por' => $yo, 'en' => date('Y-m-d H:i:s'), 'ausente' => \App\Core\FirmaAusencia::activa($yo)]] + self::datos($act));
            OficiosSub::anotar($id, 'primera_firma', 'Falta la firma de ' . $sigue['nombre']);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        \App\Core\FirmaAusencia::registrar('oficio', $id, $yo);
        AvisoFirma::pedir((int) $sigue['usuario']['id'], 'oficios', trim('Oficio ' . $o['numero_texto'] . ' · ' . $o['asunto']), 'oficios/subdireccion/' . $id);
        return $sigue['nombre'];
    }

    /** Garabato de la primera firma, para armar el PDF con las dos. */
    public static function trazoPrimera(array $o): string
    {
        $p = (array) (self::datos($o)['primera'] ?? []);
        if ((int) ($p['por'] ?? 0) !== (int) (self::firmantes($o)[0]['usuario']['id'] ?? 0)) {
            throw new RuntimeException('Cambió el titular que dio la primera firma: devuelve el oficio para que se firme de nuevo.');
        }
        $png = Trazos::firmaGuardada((int) $o['id'], (int) $p['por']);
        if ($png === null) {
            throw new RuntimeException('No se encontró la primera firma: devuelve el oficio para que se firme de nuevo.');
        }
        return $png;
    }

    /** Vuelve al primer turno y borra el garabato guardado (edición, devolución, reapertura o cancelación). */
    public static function reiniciar(int $id): void
    {
        $o = Database::una('SELECT datos FROM ofs_oficios WHERE id = ?', [$id]);
        if (!$o || self::segunda($o) === '') {
            return;
        }
        $f = self::datos($o);
        unset($f['turno'], $f['primera']);
        self::poner($id, (string) $o['datos'], $f);
        Trazos::borrarFirmas($id);
    }
}
