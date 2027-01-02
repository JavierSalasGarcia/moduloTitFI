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
    /** Clave del lote de un oficio (NULL si no es de un lote); requiere el alias `o`. */
    private const SQL_LOTE = "(CASE WHEN o.plantilla = 'lote' THEN JSON_UNQUOTE(JSON_EXTRACT(o.datos, '$.lote')) END)";
    private const SQL_ACTA = "JSON_UNQUOTE(JSON_EXTRACT(o.datos, '$.acta'))";
    private const SQL_CASO = "JSON_UNQUOTE(JSON_EXTRACT(o.datos, '$.caso'))";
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

    /** Condición de los oficios que ve la persona en sesión (alias `o`), o null si no redacta en ningún área. @return ?array{0:string,1:array} */
    private static function alcance(string $serie = ''): ?array
    {
        $propias = array_keys(Areas::disponibles());
        if (!$propias) {
            return null;
        }
        $series = $serie !== '' && in_array($serie, $propias, true) ? [$serie] : $propias;
        $sql = '(o.serie IN (' . implode(',', array_fill(0, count($series), '?')) . ')'
            . (in_array(Areas::SUBDIRECCION, $series, true) ? ' OR ' . Firmas::SQL_DE . " = 'subdireccion'" : ''); // los que redactó la Subdirección con folio de la Dirección
        $p = $series;
        $firma = array_values(array_intersect($series, Areas::queFirma()));   // los que ya le tocó firmar en segundo lugar
        if ($firma) {
            $sql .= " OR (o.estado IN ('en_firma', 'firmado') AND " . Firmas::SQL_TURNO . ' = 2 AND ' . Firmas::SQL_SEGUNDA . ' IN (' . implode(',', array_fill(0, count($firma), '?')) . '))';
            array_push($p, ...$firma);
        }
        return [$sql . ')', $p];
    }

    /** Cada palabra buscada debe aparecer en el número, el asunto, el destinatario, el texto, el lote, el acta o el caso. */
    public static function lista(string $estado = '', string $q = '', string $serie = ''): array
    {
        $a = self::alcance($serie);
        if ($a === null) {
            return [];
        }
        [$donde, $p] = [[$a[0]], $a[1]];
        if (isset(self::ESTADOS[$estado])) {
            $donde[] = 'o.estado = ?';
            $p[] = $estado;
        }
        foreach (array_slice(preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 8) as $palabra) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $palabra) . '%';
            $donde[] = '(o.numero_texto LIKE ? OR o.asunto LIKE ? OR o.destinatarios LIKE ? OR o.cuerpo_html LIKE ? OR ' . self::SQL_LOTE . ' LIKE ? OR ' . self::SQL_ACTA . ' LIKE ? OR ' . self::SQL_CASO . ' LIKE ?)';
            array_push($p, $like, $like, $like, htmlspecialchars($like, ENT_NOQUOTES), $like, $like, $like);
        }
        return Database::todas(
            'SELECT o.id, o.estado, o.serie, o.plantilla, o.anio, o.numero, o.numero_texto, o.fecha, o.asunto, o.destinatarios, o.observacion, o.creado_por, o.creado_en, o.actualizado_en, u.nombre AS autor, ' . self::SQL_LOTE . ' AS lote, '
            . self::SQL_ACTA . ' AS acta, ' . self::SQL_CASO . ' AS caso, ' . Firmas::SQL_TIPO . ' AS tipo, (o.plantilla = \'lote\' AND o.datos LIKE \'%"cursos":[{%\') AS con_cursos
               FROM ofs_oficios o JOIN usuarios u ON u.id = o.creado_por
              WHERE ' . implode(' AND ', $donde) . ' ORDER BY o.creado_en DESC, o.id DESC',
            $p
        );
    }

    /** Cuántos hay de cada estado. @return array<string,int> */
    public static function conteos(): array
    {
        $r = array_fill_keys(array_keys(self::ESTADOS), 0);
        $a = self::alcance();
        foreach ($a === null ? [] : Database::todas('SELECT o.estado, COUNT(*) AS n FROM ofs_oficios o WHERE ' . $a[0] . ' GROUP BY o.estado', $a[1]) as $f) {
            $r[$f['estado']] = (int) $f['n'];
        }
        return $r;
    }

    /** Cambia cuando alguien crea, edita o mueve un oficio que ve la persona (para actualizar la lista abierta). */
    public static function huella(): string
    {
        $a = self::alcance();
        return $a === null ? '' : substr(hash('sha256', json_encode(Database::una('SELECT COUNT(*) AS n, MAX(o.actualizado_en) AS m, MAX(o.id) AS i FROM ofs_oficios o WHERE ' . $a[0], $a[1]))), 0, 16);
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
        return Database::todas('SELECT o.id, o.estado, o.serie, o.anio, o.numero, o.numero_texto, o.fecha, o.asunto, o.destinatarios, o.datos, o.enviado_en, o.creado_en, ' . self::SQL_LOTE . " AS lote
               FROM ofs_oficios o WHERE o.estado = 'en_firma' AND ((" . Firmas::SQL_TURNO . ' = 1 AND o.serie IN (' . ($m = implode(',', array_fill(0, count($mias), '?'))) . ')) OR ('
            . Firmas::SQL_TURNO . ' = 2 AND ' . Firmas::SQL_SEGUNDA . " IN ($m))) ORDER BY o.serie, o.numero, o.id", [...$mias, ...$mias]);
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
     * @param bool $solo guardado automático: los seguidos de una misma persona dejan un solo renglón en el historial y no borran lo que pidió corregir quien firma
     * @return int id del oficio
     */
    public static function guardar(?int $id, string $asunto, string $cuerpoHtml, array $destinatario, array $copias = [], string $serie = Areas::SUBDIRECCION, string $plantilla = 'libre', ?array $datos = null, bool $solo = false): int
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
            Versiones::inicial($o);
            Database::ejecutar('UPDATE ofs_oficios SET asunto = ?, destinatarios = ?, cuerpo_html = ?, ccp = ?, datos = COALESCE(?, datos), observacion = IF(?, observacion, NULL) WHERE id = ?',
                [$asunto, $json, $cuerpo, $ccp, $datos !== null ? json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null, (int) $solo, $id]);
            // Si ya estaba en firma y lo edita otra persona, vuelve a borrador para que el titular revise lo nuevo.
            // Si lo corrige el propio titular (quien firma), sigue en firma con su mismo número.
            // Con dos firmas, si ya firmó la primera persona cualquier cambio la deja sin efecto.
            $sinEfecto = Firmas::turno($o) === 2;
            Firmas::reiniciar($id);
            Firmas::olvidarLugar($id);
            if ($o['estado'] === 'en_firma' && ($sinEfecto || !\App\Modules\Oficios\OficiosAccess::puedeFirmarOficio($o))) {
                Database::ejecutar("UPDATE ofs_oficios SET estado = 'borrador', pdf_preparado = NULL WHERE id = ?", [$id]);
            } elseif ($o['estado'] === 'en_firma') {
                Database::ejecutar('UPDATE ofs_oficios SET pdf_preparado = NULL WHERE id = ?', [$id]);
            }
            Versiones::registrar($id);
            if (!$solo || !Database::valor("SELECT 1 FROM (SELECT accion, usuario_id, creado_en FROM ofs_historial WHERE oficio_id = ? ORDER BY id DESC LIMIT 1) h
                    WHERE h.accion = 'editado' AND h.usuario_id = ? AND h.creado_en > NOW() - INTERVAL 60 MINUTE", [$id, self::actorId()])) {
                self::anotar($id, 'editado');
            }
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
        Firmas::comprobar($o);
        Firmas::reiniciar($id);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            // Los oficios por lote pueden llevar una fecha fija posterior (Lote): el número sale del contador de ese año.
            $fecha = Lote::fecha($o) ?? date('Y-m-d');
            if ($o['numero'] === null) {
                $anio = (int) substr($fecha, 0, 4);
                [$n, $texto] = NumeroOficio::reservar(Firmas::serieNumero($o), $anio);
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
        $o = self::obtener($id) ?? [];
        $titular = Areas::de((string) ($o['serie'] ?? ''))['firmante'] ?? null;
        if (!empty($titular['id'])) {
            \App\Core\AvisoFirma::pedir((int) $titular['id'], 'oficios', trim('Oficio ' . $o['numero_texto'] . ' · ' . $o['asunto']), 'oficios/subdireccion/' . $id);
        }
        return $o;
    }

    public static function devolver(int $id, string $nota): void
    {
        $o = self::obtener($id);
        if (!$o || $o['estado'] !== 'en_firma') {
            throw new RuntimeException('Este oficio no está esperando firma.');
        }
        Database::ejecutar("UPDATE ofs_oficios SET estado = 'borrador', observacion = ?, pdf_preparado = NULL WHERE id = ?", [mb_substr(trim($nota), 0, 500), $id]);
        Firmas::reiniciar($id);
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
        if (Firmas::segunda($o) !== '') {   // se firma otra vez desde la primera persona
            Firmas::reiniciar($id);
            \App\Core\AvisoFirma::pedir((int) (Areas::de((string) $o['serie'])['firmante']['id'] ?? 0), 'oficios', trim('Oficio ' . $o['numero_texto'] . ' · ' . $o['asunto']), 'oficios/subdireccion/' . $id);
        }
    }

    /** ¿El destinatario ya lo recibió? Por correo o porque ya aparece en su bandeja de Oficios. */
    public static function entregado(array $o): bool
    {
        return (bool) Database::valor("SELECT 1 FROM ofs_historial WHERE oficio_id = ? AND accion = 'correo' LIMIT 1", [(int) $o['id']])
            || (($o['fecha'] === null || (string) $o['fecha'] <= date('Y-m-d')) && (bool) Database::valor('SELECT 1 FROM ofs_oficio_destinos WHERE oficio_id = ? LIMIT 1', [(int) $o['id']]));
    }

    /** Se emitió de nuevo en sustitución y falta avisar al destinatario. */
    public static function sustitucionSinAviso(int $id): bool
    {
        return Database::valor("SELECT accion FROM ofs_historial WHERE oficio_id = ? AND accion IN ('sustituido','correo','aviso_sustitucion') ORDER BY id DESC LIMIT 1", [$id]) === 'sustituido';
    }

    /** Versiones anuladas de un oficio firmado (para la página de verificación). */
    public static function anuladas(int $id): int
    {
        return (int) Database::valor("SELECT COUNT(*) FROM ofs_historial WHERE oficio_id = ? AND accion IN ('firma_corregida','sustituido')", [$id]);
    }

    /**
     * Vuelve a estampar un oficio firmado con garabato, con el recuadro elegido: mismo número, contenido y código. El PDF anterior se conserva
     * en storage pero queda anulado en el historial, y la verificación solo reconoce el nuevo. No envía correos ni notificaciones.
     * @param array{p:int,x:float,y:float,w:float,h:float} $caja
     */
    public static function corregirFirma(array $o, string $trazoPng, array $caja, string $motivo, string $carpeta): string
    {
        $id = (int) $o['id'];
        if ($o['estado'] !== 'firmado' || ($o['tipo_firma'] ?? '') !== 'autografa' || !$o['pdf_firmado']) {
            throw new RuntimeException('Solo se corrige la firma de un oficio firmado con garabato.');
        }
        if (Firmas::segunda($o) !== '') {
            throw new RuntimeException('Un oficio con dos firmas se reabre para firmarlo de nuevo.');
        }
        $o['firma_caja'] = json_encode($caja);
        $pdf = self::pdfAutografa($o, $trazoPng);
        if ($pdf === '') {
            throw new RuntimeException('No se pudo generar el PDF.');
        }
        $sha = hash('sha256', $pdf);
        $nombre = ($o['codigo'] ?: bin2hex(random_bytes(8))) . '-' . substr($sha, 0, 10) . '.pdf';
        if (file_put_contents($carpeta . '/' . $nombre, $pdf) === false) {
            throw new RuntimeException('No se pudo guardar el PDF.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $act = Database::una('SELECT estado, sha256 FROM ofs_oficios WHERE id = ? FOR UPDATE', [$id]);
            if (!$act || $act['estado'] !== 'firmado' || $act['sha256'] !== $o['sha256']) {
                throw new RuntimeException('El oficio cambió mientras lo corregías. Recarga la página.');
            }
            $entregado = self::entregado($o);
            Database::ejecutar('UPDATE ofs_oficios SET firma_caja = ?, pdf_firmado = ?, sha256 = ?, firmado_por = ?, firmado_en = NOW() WHERE id = ?', [$o['firma_caja'], $nombre, $sha, self::actorId(), $id]);
            self::anotar($id, $entregado ? 'sustituido' : 'firma_corregida', mb_substr(trim($motivo) ?: 'Lugar de la firma', 0, 150) . '. Versión anterior anulada: firmada el ' . date('d/m/Y H:i', strtotime((string) $o['firmado_en'])) . ', huella ' . $o['sha256'] . ', archivo ' . $o['pdf_firmado'] . '.');
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            @unlink($carpeta . '/' . $nombre);
            throw $e;
        }
        return $sha;
    }

    /** Cancela; si ya tenía número, el número queda registrado como cancelado y no se reutiliza. */
    public static function cancelar(int $id, string $motivo): void
    {
        $o = self::obtener($id);
        if (!$o || !in_array($o['estado'], ['borrador', 'en_firma'], true)) {
            throw new RuntimeException('Este oficio ya no se puede cancelar.');
        }
        Database::ejecutar("UPDATE ofs_oficios SET estado = 'cancelado', motivo_cancelacion = ?, pdf_preparado = NULL WHERE id = ?", [mb_substr(trim($motivo), 0, 255), $id]);
        Firmas::reiniciar($id);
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
        [$firmante, $segundo] = Firmas::firmantes($o) + [1 => null];
        $lote = Lote::datos($o);
        $fecha = (string) ($o['fecha'] ?: (Lote::fecha($o) ?? date('Y-m-d')));
        if (!$borrador) {
            if ($segundo !== null) {   // la primera firma ya se dio; quien firma ahora es la segunda persona
                $segundo['nombre'] = \App\Core\FirmaAusencia::nombre($segundo['nombre'], (int) ($segundo['usuario']['id'] ?? 0));
                $firmante['nombre'] = empty(Firmas::datos($o)['primera']['ausente']) ? $firmante['nombre'] : \App\Core\FirmaAusencia::conPunto($firmante['nombre']);
            } else {
                $firmante['nombre'] = \App\Core\FirmaAusencia::nombre($firmante['nombre'], (int) ($firmante['usuario']['id'] ?? 0));
            }
        }
        $hoja = [
            'numero_texto' => $o['numero_texto'], 'numero_borrador' => str_replace(['{n}', '{AAAA}'], ['___', substr($fecha, 0, 4)], NumeroOficio::formato(Firmas::serieNumero($o))), 'fecha' => $fecha, 'asunto' => $o['asunto'], 'destinatarios' => $o['dest'],
            'cuerpo_html' => $o['cuerpo_html'], 'ccp' => (string) ($o['ccp'] ?? ''), 'codigo' => $codigo, 'url' => self::urlVerificacion($codigo), 'borrador' => $borrador,
            'firmante' => $firmante, 'firmante2' => $segundo, 'sello' => $sello, 'compacto' => !empty($lote['compacto']), 'tabla_pesos' => (array) ($lote['tabla_pesos'] ?? []),
            'codigos' => array_values(array_filter([(array) ($lote['qr'] ?? []),
                empty($lote['confirmar']) ? [] : ['url' => Confirmacion::enlace((int) $o['id']), 'texto' => empty($lote['cursos']) ? Confirmacion::LEYENDA : Cursos::LEYENDA, 'firma' => !empty($lote['cursos']) && !empty($lote['compacto'])]])),
        ];
        $base = OficioPdf::generar($hoja, $marcas);
        // Comisiones y constancias: si las firmas se irían solas a otra hoja y con el formato compacto cabe en una, se usa ese.
        if ($marcas['paginas'] > 1 && empty($hoja['compacto']) && Firmas::tipo($o) !== 'oficio') {
            $ajustado = OficioPdf::generar(['compacto' => true] + $hoja, $otras);
            if ($otras['paginas'] === 1) {
                [$base, $marcas] = [$ajustado, $otras];
            }
        }
        // El justificante lleva sus anexos (PDF o imagen) al final del mismo PDF.
        return ($o['plantilla'] ?? 'libre') === Plantillas::JUSTIFICANTE ? Plantillas::unirAnexos($base, (int) $o['id']) : $base;
    }

    /**
     * Recuadro del garabato de quien firma ahora o, con dos firmas, el de $cual (1 o 2): el que se eligió al corregir la firma, el que se guardó
     * antes de firmar (Firmas::lugar) o el automático, sobre su nombre. Puntos PDF, página desde 0.
     */
    public static function cajaFirma(array $o, array $marcas, ?int $cual = null): array
    {
        $cual = empty($marcas['dos']) ? 1 : ($cual ?? Firmas::turno($o));
        $c = empty($marcas['dos']) ? json_decode((string) ($o['firma_caja'] ?? ''), true) : null;
        return is_array($c) ? $c : (Firmas::lugar($o, $cual) ?? self::cajaAutomatica($marcas, $cual));
    }

    /** Lugar que calcula el documento: centrado sobre el nombre o, con dos firmas, en la columna de $cual. */
    public static function cajaAutomatica(array $marcas, int $cual = 1): array
    {
        if (!isset($marcas['pagina'], $marcas['y_nombre'], $marcas['ancho'], $marcas['margen'])) {   // nunca se estampa en un lugar adivinado
            throw new RuntimeException('No se encontró el lugar de la firma en este oficio. No se firmó; revísalo antes de intentarlo otra vez.');
        }
        if (!empty($marcas['dos'])) {
            $k = 72 / 25.4;
            $m = (float) $marcas['margen'];
            $centro = $cual === 2 ? 0.75 : 0.25;
            return ['p' => (int) $marcas['pagina'] - 1, 'x' => round(($m + ((float) $marcas['ancho'] - 2 * $m) * $centro + ($centro < 0.5 ? -1.5 : 1.5) - 28) * $k, 1), 'y' => round(((float) $marcas['y_nombre'] - 20) * $k, 1), 'w' => round(56 * $k, 1), 'h' => round(22 * $k, 1)];
        }
        $alto = !empty($marcas['compacto']) ? 21.0 : 26.0;     // en el formato de una página el garabato no debe tapar la leyenda del año
        $k = 72 / 25.4;
        return ['p' => (int) $marcas['pagina'] - 1, 'x' => round(((float) $marcas['ancho'] / 2 - 33) * $k, 1), 'y' => round(((float) $marcas['y_nombre'] + 2 - $alto) * $k, 1), 'w' => round(66 * $k, 1), 'h' => round($alto * $k, 1)];
    }

    /**
     * PDF con firma autógrafa: el oficio sin sello de e.firma, con el garabato del titular, el sello de la Subdirección y una trama
     * antialteración quemados en la imagen de cada página (FirmaAutografa). El QR del pie ya viene en el PDF. Con dos firmas, $trazoPng es la
     * segunda y la primera es la que quedó guardada.
     */
    public static function pdfAutografa(array $o, string $trazoPng): string
    {
        $marcas = null;
        $base = self::pdf($o, false, null, $marcas);
        $yn = (float) $marcas['y_nombre'];
        $ancho = (float) $marcas['ancho'];
        $mm = 25.4 / 72;
        $de = self::cajaAutomatica($marcas);
        $c = self::cajaFirma($o, $marcas);
        $otra = null;
        if (!empty($marcas['dos'])) {
            $otra = Firmas::trazoPrimera($o);
            $c = self::cajaFirma($o, $marcas, 2);
            $c1 = self::cajaFirma($o, $marcas, 1);
        }
        // El sello acompaña al garabato: se mueve lo mismo que el centro inferior del recuadro.
        $dx = ($c['x'] + $c['w'] / 2 - $de['x'] - $de['w'] / 2) * $mm;
        $dy = ($c['y'] + $c['h'] - $de['y'] - $de['h']) * $mm;
        if ($otra !== null) {   // entre las dos firmas, al centro de la hoja
            [$dx, $dy] = [-32.5, 0.0];
        }
        return FirmaAutografa::estampar($base, [
            'semilla' => (string) ($o['numero_texto'] ?: ('oficio-' . $o['id'])) . '|' . (string) $o['codigo'],
            'pagina_firma' => (int) $c['p'] + 1,
            'firma' => $trazoPng,
            'otra_firma' => $otra,
            'otra_pagina' => $otra !== null ? (int) $c1['p'] + 1 : null,
            'sello_pagina' => $otra !== null ? (int) $marcas['pagina'] : null,
            'otra_caja' => $otra !== null ? ['x' => $c1['x'] * $mm, 'y' => $c1['y'] * $mm, 'w' => $c1['w'] * $mm, 'h' => $c1['h'] * $mm] : null,
            'firma_caja' => ['x' => $c['x'] * $mm, 'y' => $c['y'] * $mm, 'w' => $c['w'] * $mm, 'h' => $c['h'] * $mm],
            // El sello de la Subdirección solo se estampa en sus oficios; las demás áreas aún no tienen sello propio.
            'sello' => $o['serie'] === Areas::SUBDIRECCION ? Sello::cargar() : null,
            // El sello se estampa a medias sobre el garabato y a medias sobre la leyenda del año, como un sello de goma real.
            'sello_caja' => ['x' => $ancho / 2 + 13.81 + $dx, 'y' => $yn - 41.67 + $dy, 'w' => 37.38, 'h' => 46.35],   // 1.3 × 1.15 del tamaño original, con el mismo centro
            'sello_giro' => -4.0,
            'enlaces' => $marcas['enlaces'],      // la hoja queda como imagen: sin esto los códigos se escanean pero no se pulsan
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
