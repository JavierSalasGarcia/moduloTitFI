<?php
declare(strict_types=1);

namespace App\Modules\Asuntos;

use App\Core\{AccessControl, App, Audit, Auth, Cifrado, Database, Persona, PorHacer};
use App\Modules\Oficios\Services\FirmaAutografa;
use App\Modules\Titulacion\Services\{Autoridades, FirmaArea};
use InvalidArgumentException;
use RuntimeException;

/**
 * Oficio que envía la persona del caso desde el QR de la hoja del cuaderno (docs/CASOS_DEL_CUADERNO.md): llena la plantilla, revisa el PDF,
 * lo firma en pantalla (o sube uno ya firmado) y lo envía. Si la hoja aún no tenía caso, se abre con su oficio. Si ya lo tenía, solo ve lo
 * suyo hasta que la oficina confirme que es la persona del caso.
 */
final class OficioPersona
{
    private const MAX_POR_DIA = 5;

    /** ¿La sesión puede enviar su oficio con este folio? */
    public static function puede(array $oficina, string $folio, ?array $expediente, bool $retirado): bool
    {
        if (empty($oficina['recibe_oficios']) || $retirado || !Auth::usuario() || AsuntosAccess::esGestor($oficina)) {
            return false;
        }
        if (!$expediente) {
            return AsuntosAccess::folioImpreso((string) $oficina['codigo'], $folio);
        }
        return $expediente['estado'] !== 'cerrado' && AsuntosAccess::alcance($oficina, (int) $expediente['id']) !== 'invitada';
    }

    /** Campos de la plantilla, ya revisados. @return array{asunto:string,materia:string,hechos:string,gestiones:string,peticion:string} */
    private static function plantilla(): array
    {
        $d = [];
        foreach (['asunto' => [5, 200, 'de qué se trata'], 'materia' => [0, 200, 'la materia y el grupo'], 'hechos' => [20, 8000, 'qué pasó'],
            'gestiones' => [0, 3000, 'qué has hecho para resolverlo'], 'peticion' => [5, 3000, 'qué solicitas']] as $campo => [$min, $max, $que]) {
            $v = is_string($_POST[$campo] ?? null) ? trim(str_replace("\r\n", "\n", $_POST[$campo])) : '';
            if (in_array($campo, ['asunto', 'materia'], true)) {
                $v = trim((string) preg_replace('/\s+/u', ' ', $v));
            }
            if (mb_strlen($v) < $min) {
                throw new InvalidArgumentException('Escribe ' . $que . ($min > 5 ? ' con un poco más de detalle.' : '.'));
            }
            if (mb_strlen($v) > $max) {
                throw new InvalidArgumentException('El texto de «' . $que . '» admite hasta ' . $max . ' caracteres.');
            }
            $d[$campo] = $v;
        }
        return $d;
    }

    /** Datos de quien firma, tomados de su cuenta. @return array{nombre:string,email:string,detalle:string} */
    public static function firmante(): array
    {
        $u = Database::una('SELECT u.nombre, u.email, u.rol, p.nombre AS programa FROM usuarios u LEFT JOIN programas p ON p.id = u.programa_id WHERE u.id = ?', [Auth::id()]);
        if (!$u) {
            throw new RuntimeException('Tu sesión terminó. Vuelve a entrar.');
        }
        $rol = $u['rol'] === 'alumno' ? 'Estudiante' : ($u['rol'] === 'profesor' ? Persona::f(Persona::completar(['nombre' => $u['nombre'], 'genero' => null], (string) $u['email']), 'Profesor', 'Profesora') : '');
        return ['nombre' => (string) $u['nombre'], 'email' => strtolower((string) $u['email']),
            'detalle' => trim($rol . ($u['rol'] === 'alumno' && $u['programa'] ? ' de ' . $u['programa'] : ''))];
    }

    /** @return array{0:string,1:array} PDF sin firma y recuadro de la firma (puntos) */
    private static function pdf(array $d, string $folio, bool $previa): array
    {
        $s = Autoridades::subdirector();
        return OficioPersonaPdf::generar($d + [
            'folio' => $folio, 'fecha' => date('Y-m-d'), 'previa' => $previa, 'firmante' => self::firmante(),
            'destinatario' => $s ? Persona::conGrado($s['grado'], $s['nombre']) : 'A quien corresponda',
            'cargo' => $s ? Persona::f(Persona::completar($s, (string) $s['email']), 'Subdirector Académico', 'Subdirectora Académica') . ' de la Facultad de Ingeniería' : 'Subdirección Académica de la Facultad de Ingeniería',
        ]);
    }

    /** Vista previa: no guarda nada. */
    public static function previa(string $folio): never
    {
        try {
            [$pdf] = self::pdf(self::plantilla(), $folio, true);
        } catch (InvalidArgumentException $e) {
            self::json(422, ['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('Oficio de la persona, vista previa: ' . $e->getMessage());
            self::json(500, ['ok' => false, 'error' => 'No se pudo preparar el oficio. Vuelve a intentarlo.']);
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="oficio.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }

    public static function enviar(array $oficina, string $folio, ?array $expediente, string $ruta): never
    {
        $guardados = [];
        $pdo = Database::pdo();
        try {
            $firmadoAqui = ($_POST['modo'] ?? '') !== 'archivo';
            if ($firmadoAqui) {
                $d = self::plantilla();
                $trazo = is_string($_POST['trazo_png'] ?? null) ? $_POST['trazo_png'] : '';
                $png = preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#D', $trazo, $m) ? (string) base64_decode($m[1], true) : '';
                if ($png === '') {
                    throw new InvalidArgumentException('Falta tu firma: dibújala en el recuadro.');
                }
                try {
                    FirmaAutografa::limpiarTrazo($png);   // un garabato incompleto se avisa antes de contar el envío
                } catch (RuntimeException $e) {
                    throw new InvalidArgumentException($e->getMessage());
                }
            } else {
                $d = ['asunto' => trim((string) preg_replace('/\s+/u', ' ', is_string($_POST['asunto_archivo'] ?? null) ? $_POST['asunto_archivo'] : ''))];
                if (mb_strlen($d['asunto']) < 5 || mb_strlen($d['asunto']) > 200) {
                    throw new InvalidArgumentException('Escribe de qué se trata tu oficio (hasta 200 caracteres).');
                }
                if (($_FILES['oficio']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    throw new InvalidArgumentException('Elige el archivo de tu oficio firmado.');
                }
            }
            if (AccessControl::limited('asuntos:oficio:' . Auth::id(), self::MAX_POR_DIA, 86400)) {
                throw new InvalidArgumentException('Ya enviaste varios oficios hoy. Inténtalo de nuevo mañana.');
            }
            $yo = self::firmante();
            $carpeta = strtolower((string) $oficina['codigo']) . '/' . $folio;
            $base = rtrim((string) App::config('archivos.storage'), '/\\') . '/';
            if (!is_dir($base . $carpeta) && !mkdir($base . $carpeta, 0750, true) && !is_dir($base . $carpeta)) {
                throw new RuntimeException('No se pudo crear la carpeta del caso.');
            }
            if (!$firmadoAqui) {
                $nombre = (string) $_FILES['oficio']['name'];
                $guardados[] = ['nombre_original' => $nombre, 'ruta' => guardar_archivo('oficio', $carpeta, ['pdf', 'jpg', 'jpeg', 'png'])];
            }
            $pruebas = array_merge(guardar_archivos('archivos', $carpeta), guardar_archivos('fotos', $carpeta, ['jpg', 'jpeg', 'png']));
            array_push($guardados, ...$pruebas);

            $pdo->beginTransaction();
            $nuevo = !$expediente;
            $id = $nuevo ? self::abrir($oficina, $folio, $d['asunto'], $yo['nombre']) : (int) $expediente['id'];
            Database::ejecutar(
                'INSERT INTO asunto_expediente_personas (expediente_id, usuario_id, estado, resuelto_en) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id',
                [$id, Auth::id(), $nuevo ? 'confirmada' : 'por_confirmar', $nuevo ? date('Y-m-d H:i:s') : null]
            );
            // El texto queda en el caso (cifrado) para leerlo y buscarlo sin abrir el PDF.
            $texto = 'Oficio enviado por ' . $yo['nombre'] . ".\nAsunto: " . $d['asunto'];
            foreach (['materia' => 'Materia y grupo', 'hechos' => 'Qué pasó', 'gestiones' => 'Qué ha hecho para resolverlo', 'peticion' => 'Qué solicita'] as $k => $rotulo) {
                $texto .= ($d[$k] ?? '') !== '' ? "\n\n" . $rotulo . ":\n" . $d[$k] : '';
            }
            $avance = (int) Database::ejecutar(
                'INSERT INTO asunto_expediente_avances (expediente_id, usuario_id, fecha, texto) VALUES (?, ?, CURDATE(), ?)',
                [$id, Auth::id(), (string) Cifrado::cifrar($texto, 'asunto_avance.texto')]
            );
            if ($firmadoAqui) {
                $rel = $carpeta . '/oficio-' . bin2hex(random_bytes(4)) . '.pdf';
                $guardados[] = ['nombre_original' => 'Oficio firmado.pdf', 'ruta' => $rel];
                $archivoId = self::registrar($id, $avance, 'Oficio firmado.pdf', $rel);
                [$pdf, $area] = self::pdf($d, $folio, false);
                $tmp = (string) tempnam(sys_get_temp_dir(), 'ofp');
                try {
                    file_put_contents($tmp, $pdf);
                    FirmaArea::estampar($tmp, $base . $rel, $area, $png, [], 'Oficio de asunto', $archivoId, $archivoId, Auth::id(), $yo['nombre'], 'asuntos');
                } catch (RuntimeException $e) {
                    throw new InvalidArgumentException($e->getMessage());
                } finally {
                    @unlink($tmp);
                }
            } else {
                self::registrar($id, $avance, $guardados[0]['nombre_original'], $guardados[0]['ruta']);
            }
            foreach ($pruebas as $a) {
                self::registrar($id, $avance, (string) $a['nombre_original'], (string) $a['ruta']);
            }
            Database::ejecutar('UPDATE asunto_expedientes SET actualizado_por = ?, actualizado_en = NOW() WHERE id = ?', [Auth::id(), $id]);
            Database::ejecutar("INSERT INTO asunto_expediente_eventos (expediente_id, usuario_id, tipo, detalle) VALUES (?, ?, 'oficio', 'Oficio enviado desde el código QR')", [$id, Auth::id()]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($guardados as $a) {
                @unlink(rtrim((string) App::config('archivos.storage'), '/\\') . '/' . $a['ruta']);
            }
            if ($e instanceof InvalidArgumentException) {
                self::json(422, ['ok' => false, 'error' => $e->getMessage()]);
            }
            error_log('Oficio de la persona: ' . $e->getMessage());
            self::json(500, ['ok' => false, 'error' => 'No se pudo enviar tu oficio. No se guardó nada; vuelve a intentarlo.']);
        }
        Audit::record('asuntos::oficio', 'correcto', 'Caso ' . $id);
        PorHacer::avisar(PorHacer::deCorreos((array) ($oficina['gestores'] ?? [])), 'Llegó un oficio a un caso',
            'Llegó el oficio de una persona al caso ' . $id . ($nuevo ? ', que se abrió con él' : '; falta que confirmes si es la persona del caso') . '. Ábrelo para revisarlo.', $ruta, 'asuntos');
        unset($_SESSION['_pendientes']);
        flash('exito', 'Tu oficio se envió a la ' . $oficina['nombre'] . '. Aquí mismo podrás ver el seguimiento.');
        self::json(200, ['ok' => true, 'url' => url($ruta)]);
    }

    private static function abrir(array $oficina, string $folio, string $asunto, string $nombre): int
    {
        $id = (int) Database::ejecutar(
            "INSERT INTO asunto_expedientes (oficina, folio, asunto, personas_caso, fecha, estado, creado_por, actualizado_por) VALUES (?, ?, ?, ?, CURDATE(), 'abierto', ?, ?)",
            [$oficina['codigo'], $folio, $asunto, $nombre, Auth::id(), Auth::id()]
        );
        foreach (array_unique(array_map(static fn($c): string => strtolower(trim((string) $c)), (array) ($oficina['gestores'] ?? []))) as $correo) {
            Database::ejecutar('INSERT INTO asunto_expediente_accesos (expediente_id, email, creado_por) VALUES (?, ?, ?)', [$id, $correo, Auth::id()]);
        }
        Database::ejecutar("INSERT INTO asunto_expediente_eventos (expediente_id, usuario_id, tipo, detalle) VALUES (?, ?, 'creacion', 'Caso abierto con el oficio de la persona')", [$id, Auth::id()]);
        return $id;
    }

    private static function registrar(int $expediente, int $avance, string $nombre, string $ruta): int
    {
        return (int) Database::ejecutar(
            'INSERT INTO asunto_expediente_archivos (expediente_id, avance_id, subido_por, nombre_original, ruta) VALUES (?, ?, ?, ?, ?)',
            [$expediente, $avance, Auth::id(), mb_substr($nombre, 0, 255), $ruta]
        );
    }

    /** Novedad que la persona confirmada puede ver. El texto es genérico: se ve en la pantalla bloqueada. */
    public static function avisarNovedad(int $expedienteId, string $ruta, string $que = 'registró un avance en tu asunto'): void
    {
        $ids = array_column(Database::todas("SELECT usuario_id FROM asunto_expediente_personas WHERE expediente_id = ? AND estado = 'confirmada'", [$expedienteId]), 'usuario_id');
        PorHacer::avisar(array_map('intval', $ids), 'Hay una novedad en tu asunto', 'La Subdirección Académica ' . $que . '. Ábrelo para leerlo.', $ruta, 'asuntos');
    }

    private static function json(int $codigo, array $datos): never
    {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
