<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Modules\Firmas\PdfFirmador;
use App\Modules\Notificaciones\Notificaciones;
use InvalidArgumentException;

/** Acuerdo de evaluación de un grupo: archivo libre o documento que firman los alumnos en Firmas, con plazo (docs/ACUERDOS_DE_EVALUACION.md). */
final class Acuerdos
{
    public const MODOS = ['plataforma' => 'Armarlo aquí y enviarlo a firma', 'pdf' => 'Subir mi PDF y enviarlo a firma', 'libre' => 'Subir acuerdo ya firmado por mis alumnos'];
    /** Los alumnos firman en menos de 8 días a partir de que se genera; después se cierra y quien no firmó queda así. */
    public const DIAS_FIRMA = 8;
    public const MAX_RUBROS = 20;
    /** El PDF se vuelve a guardar con cada firma: uno pesado, por cuarenta alumnos, llenaría el servidor. */
    public const MAX_PDF_FIRMA = 3145728;

    public static function storage(): string
    {
        return rtrim((string) App::config('archivos')['storage'], '/\\');
    }

    public static function valor(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    public static function vigente(int $grupoId): ?array
    {
        $a = Database::una('SELECT a.*, s.estado AS firma_estado, s.vence_en, s.folio FROM gru_acuerdos a LEFT JOIN firma_solicitudes s ON s.id = a.solicitud_id
            WHERE a.grupo_id = ? AND a.vigente = 1 ORDER BY a.version DESC LIMIT 1', [$grupoId]);
        if (!$a) {
            return null;
        }
        $a['rubros'] = Database::todas('SELECT rubro, descripcion, valor FROM gru_rubros WHERE acuerdo_id = ? ORDER BY orden', [$a['id']]);
        $a['firmantes'] = $a['solicitud_id'] ? Database::todas('SELECT f.usuario_id, f.usuario_id = s.creador_id AS profesor, f.estado, f.respondido_en, u.nombre FROM firma_firmantes f JOIN firma_solicitudes s ON s.id = f.solicitud_id JOIN usuarios u ON u.id = f.usuario_id WHERE f.solicitud_id = ? ORDER BY f.id', [$a['solicitud_id']]) : [];
        // El profesor también firma, en el primer recuadro; «firmantes» son solo los alumnos.
        $a['firma_profesor'] = array_values(array_filter($a['firmantes'], static fn(array $f): bool => (bool) $f['profesor']))[0]['estado'] ?? null;
        $a['firmantes'] = array_values(array_filter($a['firmantes'], static fn(array $f): bool => !$f['profesor']));
        $a['abierto'] = $a['solicitud_id'] && $a['firma_estado'] === 'en_ruta' && strtotime((string) $a['vence_en']) > time();
        return $a;
    }

    /** Rubros del formulario; deben sumar 100. @return array<int,array{rubro:string,descripcion:string,valor:float}> */
    public static function rubros(array $post, bool $obligatorios): array
    {
        $r = [];
        $limpio = static fn($v, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ', is_string($v) ? $v : '') ?? ''), 0, $max);
        foreach ((array) ($post['rubro'] ?? []) as $i => $nombre) {
            $nombre = $limpio($nombre, 120);
            $desc = $limpio($post['descripcion'][$i] ?? '', 600);
            $v = str_replace([',', '%', ' '], ['.', '', ''], $limpio($post['valor'][$i] ?? '', 10));
            if ($nombre === '' && $desc === '' && $v === '') {
                continue;
            }
            if ($nombre === '' || !is_numeric($v) || (float) $v <= 0 || (float) $v > 100) {
                throw new InvalidArgumentException('Cada rubro necesita su nombre y un valor mayor que 0 y hasta 100.');
            }
            $r[] = ['rubro' => $nombre, 'descripcion' => $desc, 'valor' => round((float) $v, 2)];
        }
        if (count($r) > self::MAX_RUBROS) {
            throw new InvalidArgumentException('Máximo ' . self::MAX_RUBROS . ' rubros.');
        }
        if (!$r) {
            if ($obligatorios) {
                throw new InvalidArgumentException('Escribe los rubros con los que evalúas.');
            }
            return [];
        }
        $suma = array_sum(array_column($r, 'valor'));
        if (abs($suma - 100) > 0.001) {
            throw new InvalidArgumentException('Los valores deben sumar 100. Ahora suman ' . self::valor($suma) . '.');
        }
        return $r;
    }

    /**
     * Guarda una versión nueva del acuerdo; la anterior se conserva y, si estaba en firma, se cancela.
     * @param ?array $archivo elemento de $_FILES
     */
    public static function guardar(array $g, string $modo, array $post, ?array $archivo): int
    {
        if (!isset(self::MODOS[$modo])) {
            throw new InvalidArgumentException('Elige cómo quieres entregar el acuerdo.');
        }
        // Los rubros y las notas son del formulario que arma el PDF; con un documento adjunto, las reglas son las del documento.
        $rubros = $modo === 'plataforma' ? self::rubros($post, true) : [];
        $notas = $modo === 'plataforma' ? mb_substr(trim((string) ($post['notas'] ?? '')), 0, 3000) : '';
        $alumnos = $modo === 'libre' ? [] : Grupos::alumnos((int) $g['id']);
        if ($modo !== 'libre' && !$alumnos) {
            throw new InvalidArgumentException('Para enviarlo a firma necesitas al menos un alumno aceptado en el grupo.');
        }
        $ruta = $nombre = null;
        if ($modo !== 'plataforma') {
            if (!$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new InvalidArgumentException('Selecciona el archivo del acuerdo.');
            }
            $ruta = guardar_archivo_datos($archivo, 'grupos/acuerdos', $modo === 'libre' ? ['pdf', 'zip'] : ['pdf'], $modo === 'libre' ? null : self::MAX_PDF_FIRMA);
            $nombre = mb_substr(basename(str_replace('\\', '/', (string) $archivo['name'])), 0, 200);
        }
        $vence = (new \DateTimeImmutable((string) Database::valor('SELECT NOW()')))->modify('+' . self::DIAS_FIRMA . ' days');
        try {
            $pdf = $modo === 'libre' ? null : AcuerdoPdf::generar($g, $rubros, $notas, array_column($alumnos, 'nombre'),
                $vence->format('d/m/Y') . ' a las ' . $vence->format('H:i') . ' h', $ruta !== null ? self::storage() . '/' . $ruta : null);
        } catch (\Throwable $e) {
            if ($ruta !== null) {
                @unlink(self::storage() . '/' . $ruta);
            }
            throw $e;
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $anterior = Database::una('SELECT id, solicitud_id, version FROM gru_acuerdos WHERE grupo_id = ? ORDER BY version DESC LIMIT 1 FOR UPDATE', [$g['id']]);
            if ($anterior && $anterior['solicitud_id']) {
                Database::ejecutar("UPDATE firma_solicitudes SET estado = 'cancelada' WHERE id = ? AND estado = 'en_ruta'", [$anterior['solicitud_id']]);
            }
            Database::ejecutar('UPDATE gru_acuerdos SET vigente = 0 WHERE grupo_id = ?', [$g['id']]);
            $solicitud = $pdf ? self::enviarAFirma($g, $pdf, $alumnos, $vence->format('Y-m-d H:i:s')) : null;
            $id = Database::ejecutar('INSERT INTO gru_acuerdos (grupo_id, version, modo, notas, archivo, nombre_archivo, solicitud_id, recuadros, creado_por) VALUES (?,?,?,?,?,?,?,?,?)',
                [$g['id'], (int) ($anterior['version'] ?? 0) + 1, $modo, $notas !== '' ? $notas : null, $ruta, $nombre, $solicitud, $pdf ? count($pdf['areas']) : 0, Auth::id()]);
            foreach ($rubros as $i => $r) {
                Database::ejecutar('INSERT INTO gru_rubros (acuerdo_id, orden, rubro, descripcion, valor) VALUES (?,?,?,?,?)', [$id, $i + 1, $r['rubro'], $r['descripcion'], $r['valor']]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            if ($ruta !== null) {
                @unlink(self::storage() . '/' . $ruta);
            }
            throw $e;
        }
        if ($solicitud && (int) $g['profesor_id'] !== Auth::id()) {
            Notificaciones::crear((string) $g['profesor_email'], 'Firma el acuerdo de evaluación de ' . $g['materia'], 'La Subdirección Académica envió a firma el acuerdo de evaluación de ' . $g['materia'] . ', grupo ' . $g['grupo'] . '. Falta tu firma.', 'firmas/' . $solicitud, 'grupos');
        }
        if ($solicitud) {
            \App\Core\AvisoFirma::solicitud((int) $solicitud, false);   // además, correo a cada firmante
        }
        foreach ($modo === 'libre' ? Grupos::alumnos((int) $g['id']) : $alumnos as $a) {
            self::avisar($g, (string) $a['email'], $solicitud, $vence);
        }
        return $id;
    }

    private static function avisar(array $g, string $correo, ?int $solicitud, \DateTimeImmutable $vence): void
    {
        $solicitud
            ? Notificaciones::crear($correo, 'Firma el acuerdo de evaluación de ' . $g['materia'], 'Tu profesor envió el acuerdo de evaluación de ' . $g['materia'] . ', grupo ' . $g['grupo'] . '. Revísalo y fírmalo antes del ' . $vence->format('d/m/Y') . ' a las ' . $vence->format('H:i') . ' h.', 'firmas/' . $solicitud, 'grupos')
            : Notificaciones::crear($correo, 'Acuerdo de evaluación de ' . $g['materia'], 'Tu profesor publicó el acuerdo de evaluación de ' . $g['materia'] . ', grupo ' . $g['grupo'] . '.', 'acuerdos-evaluacion/materia/' . (int) $g['id'], 'grupos');
    }

    /** @param array{bytes:string,areas:string[]} $pdf */
    private static function enviarAFirma(array $g, array $pdf, array $alumnos, string $vence): int
    {
        $creador = (int) $g['profesor_id'];
        $titulo = mb_strimwidth('Acuerdo de evaluación · ' . $g['materia'] . ' · ' . $g['grupo'], 0, 180, '…');
        $id = Database::ejecutar("INSERT INTO firma_solicitudes (folio, creador_id, titulo, mensaje, modo, vence_en) VALUES (?, ?, ?, ?, 'paralela', ?)",
            ['tmp' . bin2hex(random_bytes(6)), $creador, $titulo, 'Lee el acuerdo y firma en tu recuadro. Quien no firme dentro del plazo queda registrado sin firma.', $vence]);
        Database::ejecutar('UPDATE firma_solicitudes SET folio = ? WHERE id = ?', [sprintf('FD-%s-%04d', date('Y'), $id), $id]);
        $dir = self::storage() . '/firmas';
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $rel = 'firmas/acuerdo-' . $id . '-' . bin2hex(random_bytes(5)) . '.pdf';
        if (file_put_contents(self::storage() . '/' . $rel, $pdf['bytes']) === false) {
            throw new \RuntimeException('No se pudo guardar el PDF del acuerdo.');
        }
        Database::ejecutar("INSERT INTO firma_documentos (solicitud_id, usuario_id, tipo, nombre, archivo, estampable) VALUES (?, ?, 'original', ?, ?, ?)",
            [$id, $creador, mb_strimwidth('Acuerdo de evaluación ' . $g['materia'] . ' ' . $g['grupo'], 0, 150, '…') . '.pdf', $rel, PdfFirmador::esEstampable(self::storage() . '/' . $rel) ? 1 : 0]);
        foreach (array_merge([$creador], array_column($alumnos, 'usuario_id')) as $i => $u) {      // el primer recuadro es del profesor
            Database::ejecutar('INSERT INTO firma_firmantes (solicitud_id, usuario_id, orden, area) VALUES (?, ?, 1, ?)', [$id, $u, $pdf['areas'][$i] ?? null]);
        }
        Database::ejecutar("INSERT INTO firma_eventos (solicitud_id, usuario_id, tipo, contenido) VALUES (?, ?, 'creacion', ?)",
            [$id, Auth::id(), 'Acuerdo de evaluación enviado a firma del profesor y de ' . count($alumnos) . ' alumno(s). Plazo: ' . $vence . '.']);
        return $id;
    }

    /** Quien se acepta con el plazo abierto también firma, en el siguiente recuadro libre. */
    public static function agregarFirmante(array $g, int $usuarioId): void
    {
        $a = self::vigente((int) $g['id']);
        // Si ya habían respondido todos, la solicitud se reabre mientras dure el plazo.
        $enPlazo = $a && $a['solicitud_id'] && in_array($a['firma_estado'], ['en_ruta', 'completada', 'rechazada'], true) && strtotime((string) $a['vence_en']) > time();
        if (!$enPlazo || in_array($usuarioId, array_map('intval', array_column($a['firmantes'], 'usuario_id')), true)) {
            return;
        }
        $areas = array_column(Database::todas('SELECT area FROM firma_firmantes WHERE solicitud_id = ? ORDER BY id', [$a['solicitud_id']]), 'area');
        Database::ejecutar('INSERT INTO firma_firmantes (solicitud_id, usuario_id, orden, area) VALUES (?, ?, 1, ?)', [$a['solicitud_id'], $usuarioId, AcuerdoPdf::siguiente($areas, (int) $a['recuadros'])]);
        Database::ejecutar("UPDATE firma_solicitudes SET estado = 'en_ruta' WHERE id = ?", [$a['solicitud_id']]);
        \App\Core\AvisoFirma::pedir($usuarioId, 'firmas', 'Acuerdo de evaluación · ' . $g['materia'] . ' · ' . $g['grupo'], 'firmas/' . (int) $a['solicitud_id'], false, (string) ($g['profesor'] ?? ''));
        self::avisar($g, (string) Database::valor('SELECT email FROM usuarios WHERE id = ?', [$usuarioId]), (int) $a['solicitud_id'], new \DateTimeImmutable((string) $a['vence_en']));
    }
}
