<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\App;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Cifrado;
use App\Core\Database;
use App\Core\Persona;
use App\Modules\Consejos\Services\Html;
use App\Modules\Titulacion\Services\Autoridades;
use App\Modules\Titulacion\Services\NumeroOficio;
use App\Modules\Titulacion\Services\Verificacion;
use RuntimeException;

/**
 * Oficios de las áreas (tablas ofs_*; Subdirección Académica, Coordinaciones, Departamentos): borrador → en firma → firmado. El número sale del
 * contador de la serie del área (columna `serie`) al enviarlo a firma; el titular firma con firma autógrafa o, solo en la Subdirección, con su e.firma
 * del SAT en el navegador (la llave nunca llega aquí).
 */
final class OficiosSub
{
    public const SERIE = 'subdireccion';
    public const ESTADOS = ['borrador' => 'Borrador', 'en_firma' => 'En firma', 'firmado' => 'Firmado', 'cancelado' => 'Cancelado'];
    private const AJUSTE_RFC = 'oficios_rfc_titular';

    /** Persona que actúa cuando no hay sesión (API con token); null = la de la sesión. */
    private static ?int $actor = null;

    /** Ejecuta $fn con $usuarioId como autor de los registros (historial, creado_por), sin tocar la sesión. */
    public static function comoActor(int $usuarioId, callable $fn): mixed
    {
        $antes = self::$actor;
        self::$actor = $usuarioId;
        try {
            return $fn();
        } finally {
            self::$actor = $antes;
        }
    }

    public static function actorId(): int
    {
        return self::$actor ?? (int) Auth::id();
    }

    // ------------------------------------------------------------------ lectura

    public static function lista(string $estado = '', string $q = '', string $serie = ''): array
    {
        $propias = array_keys(Areas::disponibles());
        if (!$propias) {
            return [];
        }
        $series = $serie !== '' && in_array($serie, $propias, true) ? [$serie] : $propias;
        $donde = ['o.serie IN (' . implode(',', array_fill(0, count($series), '?')) . ')'];
        $p = $series;
        if (isset(self::ESTADOS[$estado])) {
            $donde[] = 'o.estado = ?';
            $p[] = $estado;
        }
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $donde[] = '(o.numero_texto LIKE ? OR o.asunto LIKE ? OR o.destinatarios LIKE ?)';
            array_push($p, $like, $like, $like);
        }
        return Database::todas(
            'SELECT o.id, o.estado, o.serie, o.plantilla, o.numero_texto, o.fecha, o.asunto, o.destinatarios, o.firmado_en, o.actualizado_en, u.nombre AS autor
               FROM ofs_oficios o JOIN usuarios u ON u.id = o.creado_por
              WHERE ' . implode(' AND ', $donde) . ' ORDER BY o.actualizado_en DESC, o.id DESC LIMIT 300',
            $p
        );
    }

    public static function obtener(int $id): ?array
    {
        $o = Database::una('SELECT o.*, u.nombre AS autor FROM ofs_oficios o JOIN usuarios u ON u.id = o.creado_por WHERE o.id = ?', [$id]);
        if ($o) {
            $o['dest'] = json_decode((string) $o['destinatarios'], true) ?: [];
        }
        return $o;
    }

    public static function porCodigo(string $codigo): ?array
    {
        return preg_match('/^[A-Z0-9]{8,32}$/', $codigo) ? Database::una("SELECT * FROM ofs_oficios WHERE codigo = ? AND estado = 'firmado'", [$codigo]) : null;
    }

    public static function historial(int $id): array
    {
        return Database::todas('SELECT h.*, u.nombre FROM ofs_historial h LEFT JOIN usuarios u ON u.id = h.usuario_id WHERE h.oficio_id = ? ORDER BY h.id', [$id]);
    }

    public static function anotar(int $id, string $accion, ?string $nota = null): void
    {
        Database::ejecutar('INSERT INTO ofs_historial (oficio_id, accion, usuario_id, nota) VALUES (?, ?, ?, ?)', [$id, $accion, self::actorId(), $nota !== null ? mb_substr($nota, 0, 500) : null]);
    }

    /** Oficios que esperan la firma del titular (proveedor `por_firmar`). */
    public static function enFirma(): array
    {
        $mias = Areas::queFirma();
        if (!$mias) {
            return [];
        }
        return Database::todas("SELECT id, serie, numero_texto, asunto, destinatarios, enviado_en FROM ofs_oficios WHERE estado = 'en_firma' AND serie IN (" . implode(',', array_fill(0, count($mias), '?')) . ') ORDER BY serie, numero, id', $mias);
    }

    // ------------------------------------------------------------------ captura

    /** Limpia el HTML del lienzo: solo párrafos, saltos, negritas, cursivas y tablas. */
    public static function limpiarCuerpo(string $html): string
    {
        $h = Html::limpiar($html);
        $h = preg_replace('~</?u>~i', '', $h) ?? $h;
        return trim($h);
    }

    /**
     * @param array{nombre:string,cargo:string,correo:string} $destinatario el único destinatario del oficio
     * @param array<int,array> $copias c.c.p. posteadas (nombre y cargo)
     * @return int id del oficio
     */
    public static function guardar(?int $id, string $asunto, string $cuerpoHtml, array $destinatario, array $copias = [], string $serie = Areas::SUBDIRECCION, string $plantilla = 'libre', ?array $datos = null): int
    {
        $asunto = mb_substr(trim(preg_replace('/\s+/u', ' ', $asunto) ?? ''), 0, 250);
        if ($asunto === '') {
            throw new RuntimeException('Escribe el asunto del oficio.');
        }
        $cuerpo = self::limpiarCuerpo($cuerpoHtml);
        if (trim(Html::texto($cuerpo)) === '') {
            throw new RuntimeException('Escribe el contenido del oficio.');
        }
        $ccp = Destinatarios::copiasDesde($copias);
        $dest = [Destinatarios::desdeFormulario((string) ($destinatario['nombre'] ?? ''), (string) ($destinatario['cargo'] ?? ''), (string) ($destinatario['correo'] ?? ''))];
        $json = json_encode($dest, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if ($id === null) {
            $id = Database::ejecutar('INSERT INTO ofs_oficios (serie, plantilla, datos, asunto, destinatarios, cuerpo_html, ccp, creado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$serie, $plantilla, $datos !== null ? json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null, $asunto, $json, $cuerpo, $ccp, self::actorId()]);
            self::anotar($id, 'creado');
        } else {
            $o = self::obtener($id);
            if (!$o || !in_array($o['estado'], ['borrador', 'en_firma'], true)) {
                throw new RuntimeException('Este oficio ya no se puede modificar.');
            }
            Database::ejecutar('UPDATE ofs_oficios SET asunto = ?, destinatarios = ?, cuerpo_html = ?, ccp = ?, datos = COALESCE(?, datos), observacion = NULL WHERE id = ?',
                [$asunto, $json, $cuerpo, $ccp, $datos !== null ? json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null, $id]);
            // Si ya estaba en firma y lo edita otra persona, vuelve a borrador para que el titular revise lo nuevo.
            // Si lo corrige el propio titular (quien firma), sigue en firma con su mismo número.
            if ($o['estado'] === 'en_firma' && !\App\Modules\Oficios\OficiosAccess::puedeFirmarOficio($o)) {
                Database::ejecutar("UPDATE ofs_oficios SET estado = 'borrador', pdf_preparado = NULL WHERE id = ?", [$id]);
            } elseif ($o['estado'] === 'en_firma') {
                Database::ejecutar('UPDATE ofs_oficios SET pdf_preparado = NULL WHERE id = ?', [$id]);
            }
            self::anotar($id, 'editado');
        }
        return $id;
    }

    // ------------------------------------------------------------------ flujo

    /** Reserva el número (solo la primera vez) y deja el oficio en firma. */
    public static function enviarAFirma(int $id): array
    {
        $o = self::obtener($id);
        if (!$o || $o['estado'] !== 'borrador') {
            throw new RuntimeException('Solo se envían a firma los oficios en borrador.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            // Los oficios por lote pueden llevar una fecha fija posterior (Lote): el número sale del contador de ese año.
            $fecha = Lote::fecha($o) ?? date('Y-m-d');
            if ($o['numero'] === null) {
                $anio = (int) substr($fecha, 0, 4);
                [$n, $texto] = NumeroOficio::reservar((string) $o['serie'], $anio);
                Database::ejecutar('UPDATE ofs_oficios SET anio = ?, numero = ?, numero_texto = ? WHERE id = ?', [$anio, $n, $texto, $id]);
            }
            Database::ejecutar(
                "UPDATE ofs_oficios SET estado = 'en_firma', enviado_en = NOW(), fecha = ?, codigo = COALESCE(codigo, ?), observacion = NULL WHERE id = ?",
                [$fecha, Verificacion::nuevoCodigo(), $id]
            );
            self::anotar($id, 'enviado');
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return self::obtener($id) ?? [];
    }

    public static function devolver(int $id, string $nota): void
    {
        $o = self::obtener($id);
        if (!$o || $o['estado'] !== 'en_firma') {
            throw new RuntimeException('Este oficio no está esperando firma.');
        }
        Database::ejecutar("UPDATE ofs_oficios SET estado = 'borrador', observacion = ?, pdf_preparado = NULL WHERE id = ?", [mb_substr(trim($nota), 0, 500), $id]);
        self::anotar($id, 'devuelto', $nota);
    }

    /**
     * El titular reabre un oficio ya firmado para corregirlo: vuelve a «en firma» con el mismo número y debe firmarse otra vez.
     * Mientras tanto deja de verse como firmado (también en la bandeja del destinatario). Se anota la huella de la versión anterior.
     */
    public static function reabrir(int $id, string $motivo): void
    {
        $o = self::obtener($id);
        if (!$o || $o['estado'] !== 'firmado') {
            throw new RuntimeException('Solo se puede reabrir un oficio firmado.');
        }
        Database::ejecutar("UPDATE ofs_oficios SET estado = 'en_firma', pdf_preparado = NULL, observacion = NULL, firmado_por = NULL, firmado_en = NULL, sha256 = NULL, cert_serie = NULL, cert_nombre = NULL, cert_emisor = NULL, cert_vigencia = NULL, cadena_estado = NULL WHERE id = ? AND estado = 'firmado'", [$id]);
        self::anotar($id, 'reabierto', mb_substr(trim($motivo) . ' (firma anterior: ' . substr((string) $o['sha256'], 0, 16) . ')', 0, 250));
    }

    /** Cancela; si ya tenía número, el número queda registrado como cancelado y no se reutiliza. */
    public static function cancelar(int $id, string $motivo): void
    {
        $o = self::obtener($id);
        if (!$o || !in_array($o['estado'], ['borrador', 'en_firma'], true)) {
            throw new RuntimeException('Este oficio ya no se puede cancelar.');
        }
        Database::ejecutar("UPDATE ofs_oficios SET estado = 'cancelado', motivo_cancelacion = ?, pdf_preparado = NULL WHERE id = ?", [mb_substr(trim($motivo), 0, 255), $id]);
        self::anotar($id, 'cancelado', $motivo);
    }

    // ------------------------------------------------------------------ PDF

    /** Datos de quien firma el oficio de esa serie: nombre en mayúsculas y cargo en mayúsculas «DE LA FACULTAD DE INGENIERÍA». */
    public static function firmante(string $serie = Areas::SUBDIRECCION): array
    {
        $a = Areas::de($serie);
        $t = $a['firmante'] ?? null;
        if ($a === null) {
            return ['nombre' => 'SUBDIRECTOR ACADÉMICO', 'cargo' => ['SUBDIRECTOR ACADÉMICO', 'DE LA FACULTAD DE INGENIERÍA']];
        }
        return ['nombre' => $t ? Persona::tratamiento($t, true) : mb_strtoupper($a['cargo'][0]), 'cargo' => $a['cargo']];
    }

    public static function urlVerificacion(string $codigo): string
    {
        return rtrim((string) App::config('app.url_publica', 'https://fingenieria.mx'), '/') . '/oficios/verificar/' . $codigo;
    }

    /** PDF del oficio. $sello: líneas visibles de la e.firma (solo al preparar la firma). */
    public static function pdf(array $o, bool $borrador, ?array $sello = null, ?array &$marcas = null): string
    {
        $codigo = (string) ($o['codigo'] ?: 'SINCODIGO');
        $firmante = self::firmante((string) $o['serie']);
        $lote = Lote::datos($o);
        $fecha = (string) ($o['fecha'] ?: (Lote::fecha($o) ?? date('Y-m-d')));
        if (!$borrador) {
            $firmante['nombre'] = \App\Core\FirmaAusencia::nombre($firmante['nombre'], (int) (Areas::de((string) $o['serie'])['firmante']['id'] ?? 0));
        }
        $base = OficioPdf::generar([
            'numero_texto' => $o['numero_texto'], 'numero_borrador' => str_replace(['{n}', '{AAAA}'], ['___', substr($fecha, 0, 4)], Areas::de((string) $o['serie'])['formato'] ?? 'ACAD/FI/{n}/{AAAA}'), 'fecha' => $fecha, 'asunto' => $o['asunto'], 'destinatarios' => $o['dest'],
            'cuerpo_html' => $o['cuerpo_html'], 'ccp' => (string) ($o['ccp'] ?? ''), 'codigo' => $codigo, 'url' => self::urlVerificacion($codigo), 'borrador' => $borrador,
            'firmante' => $firmante, 'sello' => $sello, 'compacto' => !empty($lote['compacto']), 'tabla_pesos' => (array) ($lote['tabla_pesos'] ?? []),
        ], $marcas);
        // El justificante lleva sus anexos (PDF o imagen) al final del mismo PDF.
        return ($o['plantilla'] ?? 'libre') === Plantillas::JUSTIFICANTE ? Plantillas::unirAnexos($base, (int) $o['id']) : $base;
    }

    /**
     * PDF con firma autógrafa: el oficio sin sello de e.firma, con el garabato del titular, el sello de la Subdirección y una trama
     * antialteración quemados en la imagen de cada página (FirmaAutografa). El QR del pie ya viene en el PDF.
     */
    public static function pdfAutografa(array $o, string $trazoPng): string
    {
        $marcas = null;
        $base = self::pdf($o, false, null, $marcas);
        $yn = (float) $marcas['y_nombre'];
        $ancho = (float) $marcas['ancho'];
        $alto = !empty($marcas['compacto']) ? 21.0 : 26.0;     // en el formato de una página el garabato no debe tapar la leyenda del año
        return FirmaAutografa::estampar($base, [
            'semilla' => (string) ($o['numero_texto'] ?: ('oficio-' . $o['id'])) . '|' . (string) $o['codigo'],
            'pagina_firma' => (int) $marcas['pagina'],
            'firma' => $trazoPng,
            'firma_caja' => ['x' => $ancho / 2 - 33, 'y' => $yn + 2 - $alto, 'w' => 66.0, 'h' => $alto],
            // El sello de la Subdirección solo se estampa en sus oficios; las demás áreas aún no tienen sello propio.
            'sello' => $o['serie'] === Areas::SUBDIRECCION ? Sello::cargar() : null,
            // El sello se estampa a medias sobre el garabato y a medias sobre la leyenda del año, como un sello de goma real.
            'sello_caja' => ['x' => $ancho / 2 + 13.81, 'y' => $yn - 41.67, 'w' => 37.38, 'h' => 46.35],   // 1.3 × 1.15 del tamaño original, con el mismo centro
            'sello_giro' => -4.0,
            'titulo' => 'Oficio ' . $o['numero_texto'],
            'autor' => self::firmante((string) $o['serie'])['nombre'],
        ]);
    }

    // ------------------------------------------------------------------ configuración (RFC del titular y certificados del SAT)

    /** RFC registrado del titular (descifrado); nunca se muestra en pantalla ni en el PDF. */
    public static function rfcTitular(): string
    {
        $v = Database::valor('SELECT valor FROM ajustes WHERE clave = ?', [self::AJUSTE_RFC]);
        if ($v === false || $v === null || $v === '') {
            return '';
        }
        return strtoupper(trim((string) (Cifrado::descifrar((string) $v, 'ajustes.' . self::AJUSTE_RFC) ?? '')));
    }

    public static function guardarRfcTitular(string $rfc): void
    {
        $rfc = strtoupper(trim($rfc));
        if (!preg_match('/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u', $rfc)) {
            throw new RuntimeException('El RFC no tiene un formato válido (por ejemplo, ABCD800101XYZ).');
        }
        $cif = Cifrado::cifrar($rfc, 'ajustes.' . self::AJUSTE_RFC);
        Database::ejecutar(
            'INSERT INTO ajustes (clave, valor, descripcion) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)',
            [self::AJUSTE_RFC, $cif, 'RFC del titular de la Subdirección Académica (cifrado): sirve para comprobar que la e.firma con la que se firma es la suya. Nunca se muestra.']
        );
        Audit::record('oficios_config', 'correcto', 'Registra el RFC del titular');
    }

    /** @return string[] certificados PEM del SAT cargados */
    public static function certificadosPem(): array
    {
        return array_column(Database::todas('SELECT pem FROM ofs_confianza ORDER BY id'), 'pem');
    }

    public static function agregarCertificado(string $contenido, string $nombreArchivo): void
    {
        $pem = str_contains($contenido, '-----BEGIN CERTIFICATE-----') ? $contenido : Cms::pem($contenido);
        if (preg_match('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $pem, $m)) {
            $pem = $m[0] . "\n";
        }
        $x = @openssl_x509_parse($pem, true);
        if (!is_array($x)) {
            throw new RuntimeException('El archivo no es un certificado (.cer, .crt o .pem).');
        }
        $der = base64_decode((string) preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $pem), true);
        $huella = hash('sha256', (string) $der);
        $nombre = trim((string) ((is_array($x['subject']['CN'] ?? null) ? $x['subject']['CN'][0] : ($x['subject']['CN'] ?? '')) ?: ($x['subject']['O'] ?? $nombreArchivo)));
        Database::ejecutar('INSERT IGNORE INTO ofs_confianza (nombre, pem, huella, subido_por) VALUES (?, ?, ?, ?)', [mb_substr($nombre, 0, 190), $pem, $huella, Auth::id()]);
        Audit::record('oficios_config', 'correcto', 'Carga un certificado de la cadena del SAT');
    }
}
