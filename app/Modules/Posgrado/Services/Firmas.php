<?php
declare(strict_types=1);

namespace App\Modules\Posgrado\Services;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\Database;
use App\Modules\Perfil\FirmaUaemex;
use App\Modules\Posgrado\Catalogo;
use App\Modules\Posgrado\Configuracion;
use App\Modules\Posgrado\Flujo;
use App\Modules\Posgrado\PosgradoRepository;
use App\Modules\Titulacion\Services\SelloPdf;
use RuntimeException;
use Throwable;

/**
 * Firmas en línea del trámite de evaluación de grado (como la titulación de licenciatura, Titulacion\Services\FirmasExternas).
 *
 * Cada documento firmable se genera UNA vez (Formatos::generarConCajas), se guarda en storage/posgrado/<id>/ y se registra
 * en pos_generados; por cada firmante se crea un renglón en pos_firmas con la «caja» donde va su sello. Director y
 * sinodales reciben por correo un enlace personal (token aleatorio de 256 bits; en la base solo su SHA-256) y firman sin
 * cuenta; quien tenga sesión con ese mismo correo también firma desde «Posgrado: firmas». La Coordinación de Estudios
 * Avanzados y el egresado firman con su sesión. Cada firma estampa su sello (SelloPdf, con la política vigente de rótulo)
 * sobre el archivo vigente y deja un archivo nuevo con su huella.
 *
 * Si los datos que alimentan un documento cambian antes de que firmen todos, el documento se regenera y sus firmas se
 * cancelan; firmado por todos, esos datos quedan bloqueados para el egresado.
 */
final class Firmas
{
    /** Documentos que dependen de lo que captura el egresado (se regeneran si cambian sus datos). */
    public const DEL_EGRESADO = ['voto', 'datos_interesado', 'solicitud', 'visto_bueno', 'solicitud_previo', 'vb_previo'];

    /** Quienes firman desde un enlace personal enviado a su correo. */
    public const POR_ENLACE = ['director', 'codirector', 'tutor', 'sinodal'];
    /** Dirección de tesis: su nombre y correo salen de los datos del interesado. */
    public const DE_TESIS = ['director', 'codirector', 'tutor'];

    /** Datos (de Formatos::datos) que alimentan cada documento del egresado; los correos no van en los documentos. */
    private const CAMPOS = [
        'voto' => ['nombre', 'cuenta', 'programa', 'fecha_previo', 'modalidad_nombre', 'titulo', 'director', 'codirector', 'tutor'],
        'datos_interesado' => ['nombre', 'cuenta', 'acentos', 'plan', 'programa', 'telefono', 'correo', 'ocupacion'],
        'solicitud' => ['nombre', 'cuenta', 'programa', 'modalidad_nombre', 'titulo', 'propuesta', 'miembros', 'director', 'modelo'],
        'visto_bueno' => ['programa', 'nombre', 'titulo', 'propuesta', 'miembros'],
        'solicitud_previo' => ['nombre', 'cuenta', 'programa', 'modalidad_nombre', 'titulo', 'propuesta', 'miembros', 'director'],
        'vb_previo' => ['programa', 'nombre', 'titulo', 'propuesta', 'miembros'],
    ];

    // ------------------------------------------------------------------ utilidades

    public static function nombreDocumento(string $doc): string
    {
        return Catalogo::firmables()[$doc]['nombre'] ?? $doc;
    }

    public static function etiquetaRol(array $f): string
    {
        return match ((string) $f['rol']) {
            'director' => 'Director(a) de tesis',
            'codirector' => 'Codirector(a) de tesis',
            'tutor' => 'Tutor(a)',
            'sinodal' => Catalogo::esDePrevio((string) ($f['documento'] ?? ''))
                ? 'Integrante ' . ((int) $f['orden'] + 1) . ' del sínodo del examen previo'
                : ((int) $f['orden'] < 5 ? 'Propietario ' . ((int) $f['orden'] + 1) : 'Suplente ' . ((int) $f['orden'] - 4)) . ' del sínodo',
            'coordinacion' => 'Coordinación de Estudios Avanzados',
            'direccion_fi' => 'Dirección de la Facultad de Ingeniería',
            'egresado' => 'Egresado(a)',
            default => 'Firmante',
        };
    }

    private static function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function enlace(string $token): string
    {
        return Aviso::enlace('posgrado/firma/t/' . $token);
    }

    private static function vence(): string
    {
        return date('Y-m-d 23:59:59', strtotime(\App\Core\CalendarioEscolar::inicioPlazo() . ' +' . Configuracion::diasToken() . ' days'));
    }

    /** SHA-256 de los datos que alimentan un documento del egresado. */
    public static function huellaDatos(string $doc, array $t, array $hitos): ?string
    {
        if (!isset(self::CAMPOS[$doc])) {
            return null;
        }
        $x = Formatos::datosPara($doc, $t, $hitos);
        $sub = array_intersect_key($x, array_flip(self::CAMPOS[$doc]));
        ksort($sub);
        return hash('sha256', json_encode($sub, JSON_UNESCAPED_UNICODE));
    }

    private static function decodificar(?string $json): array
    {
        $d = $json !== null && $json !== '' ? json_decode($json, true) : null;
        return is_array($d) ? $d : [];
    }

    /** Fecha + 1 mes ≤ vigencia: la regla de la vigencia de la firma electrónica UAEMéx frente a la fecha del examen. */
    public static function vigenciaAlcanza(?string $vigencia, string $fechaExamen): bool
    {
        return $vigencia !== null && FirmaUaemex::fechaValida($vigencia) && FirmaUaemex::fechaValida($fechaExamen)
            && FirmaUaemex::masUnMes($fechaExamen) <= $vigencia;
    }

    // ------------------------------------------------------------------ consultas

    public static function una(int $id): ?array
    {
        return Database::una('SELECT * FROM pos_firmas WHERE id = ?', [$id]);
    }

    /** Firma por token del enlace: solo si no está cancelada ni vencida. */
    public static function porToken(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/D', $token)) {
            return null;
        }
        $f = Database::una('SELECT * FROM pos_firmas WHERE token_hash = ?', [hash('sha256', $token)]);
        return $f && $f['estado'] !== 'cancelada' && (string) $f['vence'] >= date('Y-m-d H:i:s') ? $f : null;
    }

    /**
     * Firmas vigentes (no canceladas) de un trámite, por documento, con su emisión.
     * @return array<string,array{generado:array,firmas:array<int,array>,completo:bool,pendientes:int}>
     */
    public static function estado(int $tramiteId): array
    {
        $r = [];
        foreach (Database::todas(
            "SELECT f.*, g.clave AS g_clave, g.generado_en AS g_en FROM pos_firmas f JOIN pos_generados g ON g.id = f.generado_id AND g.vigente = 1
              WHERE f.tramite_id = ? AND f.estado <> 'cancelada' ORDER BY f.documento, FIELD(f.rol, 'egresado', 'director', 'codirector', 'tutor', 'coordinacion', 'direccion_fi', 'sinodal'), f.orden, f.id",
            [$tramiteId]
        ) as $f) {
            $f['respuestas'] = self::decodificar($f['respuestas']);
            $doc = (string) $f['documento'];
            $r[$doc] ??= ['generado_id' => (int) $f['generado_id'], 'firmas' => [], 'completo' => true, 'pendientes' => 0];
            $r[$doc]['firmas'][] = $f;
            if ($f['estado'] !== 'firmada') {
                $r[$doc]['completo'] = false;
                $r[$doc]['pendientes']++;
            }
        }
        return $r;
    }

    /** ¿Firmaron todos los de este rol en el documento? (false si no hay firmas de ese rol) */
    public static function rolCompleto(array $estado, string $doc, string $rol): bool
    {
        $f = array_filter($estado[$doc]['firmas'] ?? [], static fn(array $x): bool => $x['rol'] === $rol);
        return $f !== [] && !array_filter($f, static fn(array $x): bool => $x['estado'] !== 'firmada');
    }

    /** Firmas pedidas a estos correos (enviadas): pendientes de trámites abiertos y, si se piden, también las ya hechas. */
    public static function deCorreos(array $correos, bool $soloPendientes = true): array
    {
        $correos = array_values(array_filter($correos));
        if (!$correos) {
            return [];
        }
        return Database::todas(
            "SELECT f.id, f.documento, f.rol, f.orden, f.nombre, f.estado, f.enviada_en, f.firmada_en, f.creado_en, t.folio, t.titulo, u.nombre AS alumno_nombre
               FROM pos_firmas f JOIN pos_tramites t ON t.id = f.tramite_id JOIN usuarios u ON u.id = t.alumno_id JOIN pos_generados g ON g.id = f.generado_id AND g.vigente = 1
              WHERE f.email IN (" . implode(',', array_fill(0, count($correos), '?')) . ") AND f.enviada_en IS NOT NULL
                AND " . ($soloPendientes ? "f.estado = 'pendiente' AND t.estado = 'abierto'" : "(f.estado = 'firmada' OR (f.estado = 'pendiente' AND t.estado = 'abierto'))") . '
              ORDER BY f.estado = \'pendiente\' DESC, f.id DESC LIMIT 100',
            $correos
        );
    }

    public static function hayDeCorreo(array $correos): bool
    {
        return self::deCorreos($correos, false) !== [];
    }

    /** Lo que espera la firma de la Coordinación (o, con $rol = 'direccion_fi', de la Dirección de la Facultad). */
    public static function pendientesCoordinacion(string $rol = 'coordinacion'): array
    {
        return Database::todas(
            "SELECT f.id, f.tramite_id, f.documento, f.creado_en, t.folio, t.nivel, u.nombre AS alumno_nombre, g.nombre AS g_nombre
               FROM pos_firmas f JOIN pos_tramites t ON t.id = f.tramite_id JOIN usuarios u ON u.id = t.alumno_id JOIN pos_generados g ON g.id = f.generado_id AND g.vigente = 1
              WHERE f.rol = ? AND f.estado = 'pendiente' AND t.estado = 'abierto'
              ORDER BY f.id",
            [$rol === 'direccion_fi' ? 'direccion_fi' : 'coordinacion']
        );
    }

    /** Firmadas recientemente por la Coordinación (para la pantalla de firmas). */
    public static function firmadasCoordinacion(int $limite = 20, string $rol = 'coordinacion'): array
    {
        return Database::todas(
            "SELECT f.id, f.documento, f.firmada_en, f.generado_id, t.folio, u.nombre AS alumno_nombre, s.nombre AS firmo
               FROM pos_firmas f JOIN pos_tramites t ON t.id = f.tramite_id JOIN usuarios u ON u.id = t.alumno_id LEFT JOIN usuarios s ON s.id = f.firmante_id
              WHERE f.rol = ? AND f.estado = 'firmada' ORDER BY f.firmada_en DESC LIMIT " . max(1, $limite),
            [$rol === 'direccion_fi' ? 'direccion_fi' : 'coordinacion']
        );
    }

    /**
     * Sinodales cuya vigencia declarada no llega a un mes después de la fecha del examen.
     * @return array<int,array{nombre:string,vigencia:string,orden:int}>
     */
    public static function vigenciasInsuficientes(array $estado, string $fechaExamen): array
    {
        $r = [];
        foreach ($estado['visto_bueno']['firmas'] ?? [] as $f) {
            $v = (string) ($f['respuestas']['vigencia'] ?? '');
            if ($f['estado'] === 'firmada' && !self::vigenciaAlcanza($v !== '' ? $v : null, $fechaExamen)) {
                $r[] = ['nombre' => (string) $f['nombre'], 'vigencia' => $v, 'orden' => (int) $f['orden']];
            }
        }
        return $r;
    }

    /** Integrantes que contestaron «No» a alguna pregunta del visto bueno. @return array<int,array{nombre:string,preguntas:string[]}> */
    public static function respuestasNo(array $estado, string $doc = 'visto_bueno'): array
    {
        $r = [];
        foreach ($estado[$doc]['firmas'] ?? [] as $f) {
            $no = [];
            foreach (Catalogo::preguntasVistoBueno() as $k => $p) {
                if (($f['respuestas'][$k] ?? '') === 'no') {
                    $no[] = $p;
                }
            }
            if ($f['estado'] === 'firmada' && $no) {
                $r[] = ['nombre' => (string) $f['nombre'], 'preguntas' => $no];
            }
        }
        return $r;
    }

    /** Vigencia que se precarga en la página del sinodal: la que ya declaró en este u otro trámite, o la de su cuenta. */
    public static function vigenciaConocida(array $f, ?int $usuarioSesion = null): ?string
    {
        $r = self::decodificar(is_array($f['respuestas'] ?? null) ? json_encode($f['respuestas']) : ($f['respuestas'] ?? null));
        if (!empty($r['vigencia'])) {
            return (string) $r['vigencia'];
        }
        if ($usuarioSesion) {
            $v = FirmaUaemex::deUsuario($usuarioSesion);
            if ($v !== null) {
                return $v;
            }
        }
        $email = strtolower((string) ($f['email'] ?? ''));
        if ($email === '') {
            return null;
        }
        $previa = Database::valor(
            "SELECT JSON_UNQUOTE(JSON_EXTRACT(respuestas, '$.vigencia')) FROM pos_firmas
              WHERE email = ? AND documento = 'visto_bueno' AND estado = 'firmada' AND JSON_EXTRACT(respuestas, '$.vigencia') IS NOT NULL ORDER BY firmada_en DESC LIMIT 1",
            [$email]
        );
        if (is_string($previa) && FirmaUaemex::fechaValida($previa)) {
            return $previa;
        }
        return FirmaUaemex::cuentaDe($email)['fise_vigencia'] ?? null;
    }

    // ------------------------------------------------------------------ emisión

    /** Quiénes firman cada documento, con nombre y correo tomados del trámite. */
    private static function firmantes(string $doc, array $t): array
    {
        $i = $t['datos']['interesado'] ?? [];
        $x = Formatos::datos($t, []);
        $director = ['rol' => 'director', 'orden' => null, 'nombre' => $x['director'], 'email' => strtolower(trim((string) ($i['director_correo'] ?? ''))), 'caja' => 'director'];
        $coordinacion = ['rol' => 'coordinacion', 'orden' => null, 'nombre' => Configuracion::firmante(), 'email' => null, 'caja' => 'coordinacion'];
        // Solo firma si el documento le dejó caja: hojas dirigidas a quien firma por la Coordinación (Formatos::porDireccion).
        $direccionFi = ['rol' => 'direccion_fi', 'orden' => null, 'nombre' => Formatos::nombreDirector(), 'email' => null, 'caja' => 'direccion_fi'];
        $sinodales = [];
        $origen = Catalogo::esDePrevio($doc) ? ($t['datos']['previo']['miembros'] ?? []) : ($t['datos']['sinodo']['miembros'] ?? []);
        foreach (array_slice(array_values($origen), 0, 7) as $n => $m) {
            if (trim((string) ($m['nombre'] ?? '')) !== '') {
                $sinodales[] = ['rol' => 'sinodal', 'orden' => $n, 'nombre' => trim((string) $m['nombre']), 'email' => strtolower(trim((string) ($m['correo'] ?? ''))), 'caja' => 'sinodal_' . $n];
            }
        }
        // Art. 64, fracción III del REA: además del director, dan su voto aprobatorio el codirector y el tutor, si los hay.
        $voto = [$director];
        foreach (['codirector', 'tutor'] as $rol) {
            if ($x[$rol] !== '') {
                $voto[] = ['rol' => $rol, 'orden' => null, 'nombre' => $x[$rol], 'email' => strtolower(trim((string) ($i[$rol . '_correo'] ?? ''))), 'caja' => $rol];
            }
        }
        return match ($doc) {
            'voto' => $voto,
            'solicitud', 'solicitud_previo' => [$director],
            'datos_interesado' => [['rol' => 'egresado', 'orden' => null, 'nombre' => trim((string) ($i['nombre'] ?? $t['alumno_nombre'] ?? '')), 'email' => null, 'caja' => 'egresado']],
            'visto_bueno', 'vb_previo' => $sinodales,
            'acuse', 'acuse_previo' => array_merge([$coordinacion], $sinodales),
            'invitaciones', 'invitaciones_previo', 'constancias_revisores', 'constancias_direccion' => [$coordinacion, $direccionFi],
            default => [$coordinacion],
        };
    }

    /**
     * Genera el documento una sola vez, lo guarda y pide las firmas. La emisión anterior y sus firmas (pendientes y
     * hechas) quedan canceladas. Los enlaces al director y al sínodo se envían de inmediato, salvo el acuse del sínodo,
     * que sale cuando la Coordinación firma las invitaciones y el acuse.
     * @return int id en pos_generados
     */
    public static function emitir(array $t, string $doc, int $usuarioId, string $motivo = ''): int
    {
        if (!isset(Catalogo::firmables()[$doc])) {
            throw new RuntimeException('Documento desconocido.');
        }
        $hitos = PosgradoRepository::hitos((int) $t['id']);
        [$bytes, , $cajas] = Formatos::generarConCajas($doc, $t, $hitos);
        $anteriores = self::cancelarDocumento((int) $t['id'], $doc, $usuarioId, $motivo, false);
        $gid = Expediente::guardar($t, $doc, self::nombreDocumento($doc), $bytes, $usuarioId, self::huellaDatos($doc, $t, $hitos));
        $nombres = [];
        foreach (self::firmantes($doc, $t) as $p) {
            $caja = $cajas[$p['caja']] ?? null;
            if (!is_array($caja) || empty($caja['sellos'])) {
                continue;
            }
            if (in_array($doc, ['invitaciones', 'invitaciones_previo'], true) && $p['rol'] === 'coordinacion') {
                $caja['paginas'] = $cajas['paginas'] ?? [];
            }
            $id = Database::ejecutar(
                'INSERT INTO pos_firmas (tramite_id, documento, generado_id, rol, orden, nombre, email, caja) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [(int) $t['id'], $doc, $gid, $p['rol'], $p['orden'], mb_substr($p['nombre'] !== '' ? $p['nombre'] : self::etiquetaRol($p), 0, 160), $p['email'] ?: null, json_encode($caja)]
            );
            $nombres[] = $p['nombre'];
            if (in_array($p['rol'], self::POR_ENLACE, true) && !in_array($doc, ['acuse', 'acuse_previo'], true)) {
                self::enviar($id);
            }
        }
        PosgradoRepository::evento((int) $t['id'], $usuarioId, 'firma', ($anteriores ? 'Se regeneró ' : 'Se generó ') . mb_strtolower(self::nombreDocumento($doc)) . ' y se pidió la firma en línea de: ' . implode(', ', array_slice($nombres, 0, 8)) . '.');
        Audit::record('posgrado::emitir_firma', 'correcto', 'Trámite ' . (int) $t['id'] . ' · ' . $doc . ' · generado ' . $gid);
        return $gid;
    }

    /**
     * Retira la emisión vigente de un documento y cancela sus firmas (pendientes y hechas).
     * @return int firmas canceladas
     */
    public static function cancelarDocumento(int $tramiteId, string $doc, int $usuarioId, string $motivo = '', bool $retirar = true): int
    {
        $n = (int) Database::valor(
            "SELECT COUNT(*) FROM pos_firmas f JOIN pos_generados g ON g.id = f.generado_id AND g.vigente = 1 WHERE f.tramite_id = ? AND f.documento = ? AND f.estado <> 'cancelada'",
            [$tramiteId, $doc]
        );
        Database::ejecutar(
            "UPDATE pos_firmas SET estado = 'cancelada', cancelada_en = NOW(), token_hash = NULL WHERE tramite_id = ? AND documento = ? AND estado <> 'cancelada'",
            [$tramiteId, $doc]
        );
        if ($retirar) {
            PosgradoRepository::retirarGenerado($tramiteId, $doc);
        }
        if ($n > 0) {
            PosgradoRepository::evento($tramiteId, $usuarioId, 'firma', 'Se cancelaron las firmas de ' . mb_strtolower(self::nombreDocumento($doc)) . ($motivo !== '' ? ': ' . $motivo : '.'), true);
        }
        return $n;
    }

    // ------------------------------------------------------------------ correos

    /** Envía (o reenvía) el enlace personal: token nuevo, el anterior deja de servir. */
    public static function enviar(int $firmaId, bool $recordatorio = false): bool
    {
        $f = self::una($firmaId);
        if (!$f || !filter_var((string) $f['email'], FILTER_VALIDATE_EMAIL) || !in_array($f['rol'], self::POR_ENLACE, true)) {
            return false;
        }
        $t = PosgradoRepository::obtener((int) $f['tramite_id']);
        if (!$t) {
            return false;
        }
        $token = self::token();
        Database::ejecutar('UPDATE pos_firmas SET token_hash = ?, vence = ?, enviada_en = NOW() WHERE id = ?', [hash('sha256', $token), self::vence(), $firmaId]);
        $i = $t['datos']['interesado'] ?? [];
        $alumno = trim((string) ($i['nombre'] ?? $t['alumno_nombre'] ?? ''));
        $titulo = trim((string) ($i['titulo'] ?? ''));
        $programa = trim((string) ($i['programa'] ?? ''));
        $comoQuien = mb_strtolower(self::etiquetaRol($f));
        $vence = date('d/m/Y', strtotime((string) self::vence()));
        $previo = self::datosPrevioCorreo($t);
        if ($f['documento'] === 'acuse_previo') {
            $asunto = 'Invitación al sínodo del examen previo · ' . $alumno;
            $texto = "La Coordinación de Estudios Avanzados de la Facultad de Ingeniería le invita a integrar, como $comoQuien, el sínodo del examen previo (evaluación previa) de $alumno ($programa), trabajo «{$titulo}», que se realizará el {$previo}.\n\n"
                . "En el enlace encontrará su oficio de invitación firmado. Léalo y pulse «Acusar de recibido» para dejar constancia de que recibió su oficio y la tesis (o trabajo terminal de grado), que le entregará el egresado. No necesita cuenta en Traza FI ni imprimir nada.";
            $boton = 'Ver mi invitación y acusar de recibido';
        } elseif ($f['documento'] === 'vb_previo') {
            $asunto = 'Visto bueno para examen previo · ' . $alumno;
            $texto = "Se le propone como $comoQuien para el examen previo (evaluación previa) de $alumno ($programa), trabajo «{$titulo}», propuesto para el {$previo}.\n\n"
                . "En el enlace contestará tres preguntas (tesis concluida, tesis entregada a usted y revisión en el periodo solicitado) y firmará en línea su visto bueno. No necesita cuenta en Traza FI ni imprimir nada.";
            $boton = 'Revisar y firmar';
        } elseif ($f['documento'] === 'acuse') {
            $asunto = 'Invitación al sínodo de evaluación de grado · ' . $alumno;
            $texto = "La Coordinación de Estudios Avanzados de la Facultad de Ingeniería le invita a integrar, como $comoQuien, el sínodo de la evaluación de grado de $alumno ($programa), trabajo «{$titulo}».\n\n"
                . "En el enlace encontrará su oficio de invitación firmado. Léalo y pulse «Acusar de recibido»: así queda su acuse en línea. No necesita cuenta en Traza FI ni imprimir nada.";
            $boton = 'Ver mi invitación y acusar de recibido';
        } elseif ($f['documento'] === 'visto_bueno') {
            $asunto = 'Visto bueno para evaluación de grado · ' . $alumno;
            $texto = "Se le pide, como $comoQuien propuesto, su visto bueno para la evaluación de grado de $alumno ($programa), trabajo «{$titulo}».\n\n"
                . "En el enlace contestará tres preguntas (tesis concluida, tesis entregada a usted y revisión en el periodo solicitado), declarará la fecha de vigencia de su firma electrónica UAEMéx (la consulta en " . FirmaUaemex::URL . ") y firmará en línea. No necesita cuenta en Traza FI ni imprimir nada.";
            $boton = 'Revisar y firmar';
        } else {
            $que = Catalogo::firmables()[$f['documento']]['que'] ?? 'el documento';
            $asunto = Catalogo::firmables()[$f['documento']]['nombre'] . ' · ' . $alumno;
            $texto = "Se le pide firmar en línea, como $comoQuien, $que de $alumno ($programa), trabajo «{$titulo}».\n\n"
                . 'Abra el enlace, lea el documento y pulse «Firmar». No necesita cuenta en Traza FI ni imprimir nada.';
            $boton = 'Revisar y firmar';
        }
        $texto .= "\n\nEl enlace es personal y vence el $vence; no lo comparta. Si tiene cuenta en Traza FI con este mismo correo, también lo encontrará en «Posgrado: firmas».";
        Aviso::firmante((string) $f['email'], (string) $f['nombre'], ($recordatorio ? 'Recordatorio · ' : '') . $asunto, $texto, self::enlace($token), $boton);
        Audit::record('posgrado::firma_enviada', 'correcto', 'Firma ' . $firmaId . ($recordatorio ? ' (reenvío)' : ''));
        return true;
    }

    /** Reenvío: solo a quien no ha firmado, o al sinodal que debe actualizar la vigencia de su firma UAEMéx. */
    public static function reenviar(array $f, array $t, int $usuarioId): void
    {
        if ($f['estado'] === 'cancelada' || !in_array($f['rol'], self::POR_ENLACE, true)) {
            throw new RuntimeException('Ese enlace ya no se puede reenviar.');
        }
        $respuestas = self::decodificar($f['respuestas']);
        $fecha = (string) ($t['datos']['sinodo']['fecha'] ?? '');
        $corregir = $f['estado'] === 'firmada' && $f['documento'] === 'visto_bueno' && $fecha !== '' && !self::vigenciaAlcanza($respuestas['vigencia'] ?? null, $fecha);
        if ($f['estado'] === 'firmada' && !$corregir) {
            throw new RuntimeException($f['nombre'] . ' ya firmó; no hace falta reenviar.');
        }
        if (in_array($f['documento'], ['acuse', 'acuse_previo'], true) && $f['enviada_en'] === null) {
            throw new RuntimeException('La invitación se enviará cuando la Coordinación la firme.');
        }
        if (!self::enviar((int) $f['id'], true)) {
            throw new RuntimeException('No hay un correo válido para ' . $f['nombre'] . '.');
        }
        PosgradoRepository::evento((int) $t['id'], $usuarioId, 'firma', 'Se reenvió a ' . $f['nombre'] . ' el enlace de ' . mb_strtolower(self::nombreDocumento((string) $f['documento'])) . '; el anterior dejó de servir.');
        Audit::record('posgrado::firma_reenvio', 'correcto', 'Firma ' . (int) $f['id']);
    }

    /** Corrige el correo de un firmante que no ha firmado (y en los datos del trámite); si ya se envió, sale un enlace nuevo. */
    public static function corregirCorreo(array $f, array $t, string $email, int $usuarioId): void
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
            throw new RuntimeException('Escribe un correo válido.');
        }
        if ($f['estado'] !== 'pendiente' || !in_array($f['rol'], self::POR_ENLACE, true)) {
            throw new RuntimeException('Solo se corrige el correo de quien aún no firma.');
        }
        $datos = $t['datos'];
        $grupo = Catalogo::esDePrevio((string) $f['documento']) ? 'previo' : 'sinodo';
        if (in_array($f['rol'], self::DE_TESIS, true)) {
            $datos['interesado'][$f['rol'] . '_correo'] = $email;
        } elseif (isset($datos[$grupo]['miembros'][(int) $f['orden']])) {
            $datos[$grupo]['miembros'][(int) $f['orden']]['correo'] = $email;
        }
        PosgradoRepository::guardarDatos((int) $t['id'], $datos);
        // El mismo firmante en otros documentos aún sin firmar recibe el correo corregido. Un sinodal se identifica por su
        // posición dentro de SU sínodo: el del previo y el del definitivo son listas distintas.
        $docsGrupo = in_array($f['rol'], self::DE_TESIS, true) ? array_keys(Catalogo::firmables()) : ($grupo === 'previo' ? Catalogo::DOCS_PREVIO : ['visto_bueno', 'acuse']);
        $mismos = Database::todas(
            "SELECT id, enviada_en FROM pos_firmas WHERE tramite_id = ? AND rol = ? AND estado = 'pendiente' AND documento IN (" . implode(',', array_fill(0, count($docsGrupo), '?')) . ') AND ' . ($f['rol'] === 'sinodal' ? 'orden = ?' : '1 = ?'),
            array_merge([(int) $t['id'], $f['rol']], $docsGrupo, [$f['rol'] === 'sinodal' ? (int) $f['orden'] : 1])
        );
        foreach ($mismos as $m) {
            Database::ejecutar('UPDATE pos_firmas SET email = ?, token_hash = NULL WHERE id = ?', [$email, (int) $m['id']]);
            if ($m['enviada_en'] !== null) {
                self::enviar((int) $m['id']);
            }
        }
        PosgradoRepository::evento((int) $t['id'], $usuarioId, 'firma', 'Se corrigió el correo de ' . $f['nombre'] . ' y se le envió un enlace nuevo.');
        Audit::record('posgrado::firma_correo', 'correcto', 'Firma ' . (int) $f['id']);
    }

    // ------------------------------------------------------------------ datos del egresado

    /**
     * Documentos firmados por todos cuyos datos cambiarían con $tNuevo: esos datos están bloqueados.
     * @return string[] nombres de documento
     */
    public static function bloqueos(array $tNuevo, array $hitos): array
    {
        $estado = self::estado((int) $tNuevo['id']);
        $vig = PosgradoRepository::generadosVigentes((int) $tNuevo['id']);
        $r = [];
        foreach (self::DEL_EGRESADO as $doc) {
            if (!empty($estado[$doc]['completo']) && isset($vig[$doc]) && (string) $vig[$doc]['huella_datos'] !== (string) self::huellaDatos($doc, $tNuevo, $hitos)) {
                $r[] = self::nombreDocumento($doc);
            }
        }
        return $r;
    }

    /**
     * Tras guardar datos del egresado: los documentos en firma cuyos datos cambiaron se regeneran (sus firmas se cancelan
     * y salen enlaces nuevos); si solo cambió el correo de un firmante que no ha firmado, se le envía el enlace al nuevo.
     * @return string[] documentos regenerados
     */
    public static function sincronizarDatos(int $tramiteId, int $usuarioId): array
    {
        $t = PosgradoRepository::obtener($tramiteId);
        if (!$t) {
            return [];
        }
        $hitos = PosgradoRepository::hitos($tramiteId);
        $estado = self::estado($tramiteId);
        $vig = PosgradoRepository::generadosVigentes($tramiteId);
        $regenerados = [];
        foreach (self::DEL_EGRESADO as $doc) {
            if (!isset($vig[$doc], $estado[$doc]) || $estado[$doc]['completo']) {
                continue;
            }
            if ((string) $vig[$doc]['huella_datos'] !== (string) self::huellaDatos($doc, $t, $hitos)) {
                if (Formatos::impedimento($doc, $t, $hitos) !== null) {
                    self::cancelarDocumento($tramiteId, $doc, $usuarioId, 'cambiaron los datos y el formato quedó incompleto');
                } else {
                    self::emitir($t, $doc, $usuarioId, 'cambiaron los datos');
                    PosgradoRepository::evento($tramiteId, $usuarioId, 'firma', 'Cambiaron los datos de ' . mb_strtolower(self::nombreDocumento($doc)) . ': se regeneró y sus firmas anteriores se cancelaron.');
                }
                $regenerados[] = self::nombreDocumento($doc);
                continue;
            }
            // Mismo documento: ¿cambió el correo de alguien que no ha firmado?
            $i = $t['datos']['interesado'] ?? [];
            foreach ($estado[$doc]['firmas'] as $f) {
                if ($f['estado'] !== 'pendiente' || !in_array($f['rol'], self::POR_ENLACE, true)) {
                    continue;
                }
                $grupo = Catalogo::esDePrevio($doc) ? 'previo' : 'sinodo';
                $actual = in_array($f['rol'], self::DE_TESIS, true) ? (string) ($i[$f['rol'] . '_correo'] ?? '') : (string) ($t['datos'][$grupo]['miembros'][(int) $f['orden']]['correo'] ?? '');
                $actual = strtolower(trim($actual));
                if ($actual !== '' && $actual !== strtolower((string) $f['email'])) {
                    Database::ejecutar('UPDATE pos_firmas SET email = ?, token_hash = NULL WHERE id = ?', [$actual, (int) $f['id']]);
                    self::enviar((int) $f['id']);
                    PosgradoRepository::evento($tramiteId, $usuarioId, 'firma', 'Cambió el correo de ' . $f['nombre'] . ': se le envió un enlace nuevo de ' . mb_strtolower(self::nombreDocumento($doc)) . '.');
                }
            }
        }
        return $regenerados;
    }

    // ------------------------------------------------------------------ firma

    /**
     * Estampa el sello del firmante en su caja sobre el archivo vigente y registra la firma.
     * @param array{usuario_id:?int,area:array,png:?string,metodo?:string,respuestas?:?array} $ctx
     */
    public static function firmar(array $f, array $ctx): array
    {
        $lock = 'pos_firma_' . (int) $f['generado_id'];
        Database::valor('SELECT GET_LOCK(?, 15)', [$lock]);
        try {
            return self::firmarBloqueado((int) $f['id'], $ctx);
        } finally {
            Database::valor('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private static function firmarBloqueado(int $firmaId, array $ctx): array
    {
        $f = self::una($firmaId);
        if (!$f || $f['estado'] === 'cancelada') {
            throw new RuntimeException('Esta solicitud de firma ya no está vigente.');
        }
        if ($f['estado'] === 'firmada') {
            throw new RuntimeException('Este documento ya tiene tu firma.');
        }
        if (in_array($f['rol'], self::POR_ENLACE, true) && $f['enviada_en'] === null) {
            throw new RuntimeException('Esta solicitud aún no se ha enviado.');
        }
        $g = PosgradoRepository::generado((int) $f['generado_id']);
        $t = PosgradoRepository::obtener((int) $f['tramite_id']);
        if ($t && $t['estado'] === 'abandonado') {
            throw new RuntimeException('Este trámite está en pausa: no se puede firmar hasta que el egresado lo retome.');
        }
        if (!$g || (int) $g['vigente'] !== 1 || !$t || $t['estado'] !== 'abierto') {
            throw new RuntimeException('El documento ya no está vigente.');
        }
        $caja = self::decodificar($f['caja']);
        $respuestas = null;
        if (in_array($f['documento'], ['visto_bueno', 'vb_previo'], true)) {
            $respuestas = $ctx['respuestas'] ?? null;
            foreach (array_keys(Catalogo::preguntasVistoBueno()) as $k) {
                if (!in_array($respuestas[$k] ?? '', ['si', 'no'], true)) {
                    throw new RuntimeException('Contesta Sí o No a las tres preguntas.');
                }
            }
            // La vigencia de la firma electrónica UAEMéx solo importa para el examen definitivo (el acta se firma en el SICDE).
            if ($f['documento'] === 'visto_bueno' && !FirmaUaemex::fechaValida((string) ($respuestas['vigencia'] ?? ''))) {
                throw new RuntimeException('Escribe la fecha de vigencia de tu firma electrónica UAEMéx.');
            }
            // Art. 65 del REA: la presidencia y la secretaría del sínodo se asignan por antigüedad en la Universidad.
            if ($f['documento'] === 'visto_bueno' && !Presidencia::externoUaemex($t['datos']['sinodo']['miembros'][(int) $f['orden']] ?? [])
                && !Presidencia::fechaValida((string) ($respuestas['ingreso'] ?? ''))) {
                throw new RuntimeException('Escribe la fecha en que ingresaste a trabajar en la UAEMéx.');
            }
            $respuestas = array_intersect_key($respuestas, array_flip($f['documento'] === 'visto_bueno' ? ['concluida', 'entregada', 'periodo', 'vigencia', 'ingreso'] : ['concluida', 'entregada', 'periodo']));
        }
        $origen = Expediente::absoluta((string) $g['ruta']);
        $metodo = ($ctx['metodo'] ?? '') === 'electronica' ? 'electronica' : 'autografa';
        if ($metodo === 'electronica' && !\App\Core\FirmaElectronica::autorizada()) {
            throw new RuntimeException(\App\Core\FirmaElectronica::AVISO);
        }
        $area = $ctx['area'] ?? null;
        if (!is_array($area) || ($metodo === 'autografa' && empty($ctx['png']))) {
            throw new RuntimeException('Marca en el documento el área de tu firma y dibuja tu garabato.');
        }
        if (!is_file($origen) || empty($caja['sellos'])) {
            throw new RuntimeException('No se encontró el documento.');
        }
        $relativa = Expediente::nuevaRuta((int) $t['id'], (string) $f['documento']);
        $destino = Expediente::absoluta($relativa);
        $temporales = [];
        $actual = $origen;
        if ($respuestas !== null && !empty($caja['marcas'])) {
            $tmp = $destino . '.m.pdf';
            self::marcar($actual, $tmp, $caja['marcas'], $respuestas);
            $temporales[] = $tmp;
            $actual = $tmp;
        }
        $ahora = date('Y-m-d H:i:s');
        [$cabecera, $lineas] = self::textoSello($f, $t, $ahora);
        $firmante = (int) ($ctx['usuario_id'] ?? 0);
        $lineas[0] = \App\Core\FirmaAusencia::nombre((string) $lineas[0], $firmante);
        // Si el documento repite la firma en varias hojas, el recuadro marcado se usa en todas ellas.
        $paginas = array_values(array_unique(array_map(static fn(array $s): int => (int) $s['p'], $caja['sellos'])));
        if (count($paginas) > 1) {
            $area['paginas'] = $paginas;
        }
        if ($metodo === 'autografa') {
            $renglones = [(string) $lineas[0], self::etiquetaRol($f) . ' · ' . $t['folio']];
            \App\Modules\Titulacion\Services\FirmaArea::estampar($actual, $destino, $area, (string) $ctx['png'], $renglones, (string) $t['folio'],
                (int) $g['id'], (int) $f['id'], (int) ($ctx['usuario_id'] ?? 0), (string) $lineas[0], 'posgrado');
        } else {
            $mm = 25.4 / 72;
            foreach ($area['paginas'] ?? [$area['p']] as $n => $p) {
                $salida = $destino . '.' . $n . '.pdf';
                SelloPdf::estampar($actual, $salida, (int) $p, ($area['x'] + $area['w'] / 2) * $mm, ($area['y'] + $area['h']) * $mm, $cabecera, $lineas);
                $temporales[] = $salida;
                $actual = $salida;
            }
            copy($actual, $destino);
        }
        $caja['area'] = $area;
        Database::ejecutar('UPDATE pos_firmas SET caja = ? WHERE id = ?', [json_encode($caja), (int) $f['id']]);
        foreach ($temporales as $tmp) {
            @unlink($tmp);
        }
        $hash = (string) hash_file('sha256', $destino);
        PosgradoRepository::actualizarArchivoGenerado((int) $g['id'], $relativa, $hash);
        Database::ejecutar(
            "UPDATE pos_firmas SET estado = 'firmada', firmada_en = ?, firmante_id = ?, ip = ?, agente = ?, hash_firmado = ?, respuestas = ?,
                    vence = IF(documento = 'visto_bueno', GREATEST(COALESCE(vence, ?), ?), vence) WHERE id = ?",
            [$ahora, $ctx['usuario_id'] ?? null, mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45), mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), $hash,
                $respuestas !== null ? json_encode($respuestas) : null, $ahora, self::venceVistoBueno($t), (int) $f['id']]
        );
        \App\Core\FirmaAusencia::registrar('posgrado_firma', (int) $f['id'], $firmante, $hash);
        $nombreDoc = self::nombreDocumento((string) $f['documento']);
        $accion = in_array($f['documento'], ['acuse', 'acuse_previo'], true) && $f['rol'] === 'sinodal' ? 'acusó de recibido' : 'firmó';
        PosgradoRepository::evento((int) $t['id'], (int) ($ctx['usuario_id'] ?? 0) ?: (int) $t['alumno_id'], 'firma',
            $nombreDoc . ': ' . $accion . ' ' . $f['nombre'] . ' (' . mb_strtolower(self::etiquetaRol($f)) . ')' . ($ctx['usuario_id'] ?? null ? ' con su sesión' : ' desde su enlace personal') . '.');
        Audit::record('posgrado::firma', 'correcto', 'Firma ' . (int) $f['id'] . ' · ' . $f['documento'] . ' · ' . $f['rol'] . ' · ' . $t['folio'] . ' · ' . substr($hash, 0, 16));

        if ($respuestas !== null) {
            if (isset($respuestas['vigencia'])) {
                self::actualizarCuenta((string) $f['email'], (string) $respuestas['vigencia'], 'Visto bueno ' . $t['folio']);
            }
            if (array_filter(array_intersect_key($respuestas, Catalogo::preguntasVistoBueno()), static fn($v): bool => $v === 'no')) {
                PosgradoRepository::evento((int) $t['id'], (int) $t['alumno_id'], 'atencion', 'Visto bueno: ' . $f['nombre'] . ' contestó «No» a alguna pregunta; la Auxiliar de Estudios Avanzados revisará la propuesta.');
            }
        }
        self::alCompletar((int) $t['id'], (string) $f['documento']);
        return self::una((int) $f['id']) ?? $f;
    }

    /** Un sinodal que firmó el visto bueno conserva su enlace hasta el examen (para corregir su vigencia). */
    private static function venceVistoBueno(array $t): string
    {
        $fecha = (string) ($t['datos']['sinodo']['fecha'] ?? '');
        return FirmaUaemex::fechaValida($fecha) ? $fecha . ' 23:59:59' : date('Y-m-d H:i:s');
    }

    /** Recuadro que se le sugiere a quien firma: sobre su línea o celda del formato (en puntos, desde arriba). */
    public static function areaSugerida(array $f): ?array
    {
        $caja = self::decodificar($f['caja']);
        $s = $caja['sellos'][0] ?? null;
        if (!is_array($s)) {
            return null;
        }
        $pt = 72 / 25.4;
        [$w, $h] = $f['rol'] === 'sinodal' ? [120.0, 34.0] : [180.0, 58.0];
        return ['p' => (int) $s['p'], 'x' => round(max(0.0, (float) $s['x'] * $pt - $w / 2), 1), 'y' => round(max(0.0, (float) $s['y'] * $pt - $h), 1), 'w' => $w, 'h' => $h];
    }

    /** Recuadros que ya usaron otras firmas del mismo documento, para no encimarse. */
    public static function areasOcupadas(array $f): array
    {
        $r = [];
        foreach (Database::todas("SELECT nombre, caja FROM pos_firmas WHERE generado_id = ? AND estado = 'firmada' AND id <> ?", [(int) $f['generado_id'], (int) $f['id']]) as $o) {
            $a = self::decodificar($o['caja'])['area'] ?? null;
            if (is_array($a)) {
                $r[] = $a + ['nombre' => (string) $o['nombre']];
            }
        }
        return $r;
    }

    /** Cabecera y renglones del sello. @return array{0:string,1:string[]} */
    private static function textoSello(array $f, array $t, string $ahora): array
    {
        $cuando = 'Firmado el ' . date('d/m/Y H:i', strtotime($ahora)) . ' · ' . $t['folio'];
        return match ((string) $f['rol']) {
            'coordinacion' => ['FIRMA ELECTRÓNICA · COORD. DE ESTUDIOS AVANZADOS', [mb_strtoupper(Configuracion::firmante()), Configuracion::cargo(), $cuando]],
            'direccion_fi' => ['FIRMA ELECTRÓNICA · DIRECCIÓN DE LA FACULTAD', [mb_strtoupper(Formatos::nombreDirector()), Formatos::cargoDirector(), $cuando]],
            'director' => ['FIRMA ELECTRÓNICA · DIRECTOR(A) DE TESIS', [mb_strtoupper((string) $f['nombre']), $cuando]],
            'codirector' => ['FIRMA ELECTRÓNICA · CODIRECTOR(A) DE TESIS', [mb_strtoupper((string) $f['nombre']), $cuando]],
            'tutor' => ['FIRMA ELECTRÓNICA · TUTOR(A)', [mb_strtoupper((string) $f['nombre']), $cuando]],
            'egresado' => ['FIRMA ELECTRÓNICA · INTERESADO(A)', [mb_strtoupper((string) $f['nombre']), $cuando]],
            default => in_array($f['documento'], ['acuse', 'acuse_previo'], true)
                ? ['FIRMA ELECTRÓNICA · ACUSE DE RECIBIDO', [mb_strtoupper((string) $f['nombre']), 'Recibido el ' . date('d/m/Y H:i', strtotime($ahora)) . ' · ' . $t['folio']]]
                : ['FIRMA ELECTRÓNICA · VISTO BUENO DEL SÍNODO', [mb_strtoupper((string) $f['nombre']), $cuando]],
        };
    }

    /** Marca con una X las respuestas Sí/No del integrante en su renglón del visto bueno. */
    private static function marcar(string $origen, string $salida, array $marcas, array $respuestas): void
    {
        $lib = dirname(APP_RAIZ) . '/lib';
        if (!defined('FPDF_FONTPATH')) {
            define('FPDF_FONTPATH', $lib . '/fpdf/font/');
        }
        require_once $lib . '/fpdf/fpdf.php';
        require_once $lib . '/fpdi/autoload.php';
        $pdf = new \setasign\Fpdi\Fpdi();
        $pdf->SetAutoPageBreak(false);
        $total = $pdf->setSourceFile($origen);
        $claves = array_keys(Catalogo::preguntasVistoBueno());
        for ($i = 0; $i < $total; $i++) {
            $tpl = $pdf->importPage($i + 1);
            $dim = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($dim['orientation'], [$dim['width'], $dim['height']]);
            $pdf->useTemplate($tpl);
            foreach ($marcas as $m) {
                if ((int) $m['p'] !== $i) {
                    continue;
                }
                $pdf->SetFont('Helvetica', 'B', 12);
                $pdf->SetTextColor(44, 82, 52);
                foreach ($claves as $k => $clave) {
                    $x = ($respuestas[$clave] ?? '') === 'si' ? ($m['si'][$k] ?? null) : ($m['no'][$k] ?? null);
                    if ($x === null) {
                        continue;
                    }
                    $pdf->SetXY((float) $x - 4, (float) $m['y'] - 3);
                    $pdf->Cell(8, 6, 'X', 0, 0, 'C');
                }
            }
        }
        $pdf->Output('F', $salida);
    }

    /** Si existe una cuenta activa con ese correo, su vigencia de la firma UAEMéx queda como la declarada. */
    private static function actualizarCuenta(string $email, string $vigencia, string $origen): void
    {
        try {
            $cuenta = AccessControl::internal(static fn() => FirmaUaemex::cuentaDe($email));
            if ($cuenta !== null && $cuenta['fise_vigencia'] !== $vigencia) {
                FirmaUaemex::guardar($cuenta['id'], $vigencia, $origen, true);
            }
        } catch (Throwable $e) {
            error_log('Posgrado: no se actualizó la vigencia de la cuenta: ' . $e->getMessage());
        }
    }

    /**
     * Corrige la vigencia declarada en un visto bueno ya firmado (sin volver a firmar). El renglón del PDF no cambia:
     * la vigencia vive en el registro de la firma y la plataforma la reevalúa contra la fecha del examen.
     */
    public static function corregirVigencia(array $f, string $vigencia, ?int $usuarioId): void
    {
        if ($f['documento'] !== 'visto_bueno' || $f['estado'] !== 'firmada') {
            throw new RuntimeException('Primero firma el visto bueno.');
        }
        if (!FirmaUaemex::fechaValida($vigencia)) {
            throw new RuntimeException('Escribe una fecha válida.');
        }
        $r = self::decodificar($f['respuestas']);
        $anterior = (string) ($r['vigencia'] ?? '');
        $r['vigencia'] = $vigencia;
        Database::ejecutar('UPDATE pos_firmas SET respuestas = ? WHERE id = ?', [json_encode($r), (int) $f['id']]);
        $t = PosgradoRepository::obtener((int) $f['tramite_id']);
        PosgradoRepository::evento((int) $f['tramite_id'], $usuarioId ?: (int) ($t['alumno_id'] ?? 0), 'firma',
            $f['nombre'] . ' actualizó la vigencia de su firma electrónica UAEMéx: ' . FirmaUaemex::fechaLarga($vigencia) . '.');
        Audit::record('posgrado::fise_vigencia', 'correcto', 'Firma ' . (int) $f['id'] . ' · ' . ($anterior ?: '—') . ' → ' . $vigencia);
        self::actualizarCuenta((string) $f['email'], $vigencia, 'Visto bueno (corrección)');
    }

    /** Al quedar un documento firmado por todos: bitácora, aviso al egresado y lo que sigue (acuse del sínodo). */
    private static function alCompletar(int $tramiteId, string $doc): void
    {
        $estado = self::estado($tramiteId);
        $t = PosgradoRepository::obtener($tramiteId);
        if (!$t) {
            return;
        }
        if ($doc === 'invitaciones' || $doc === 'acuse') {
            self::enviarAcuses($t, $estado);
        }
        if ($doc === 'invitaciones_previo' || $doc === 'acuse_previo') {
            self::enviarAcuses($t, $estado, true);
        }
        if (empty($estado[$doc]['completo'])) {
            return;
        }
        $nombre = self::nombreDocumento($doc);
        PosgradoRepository::evento($tramiteId, (int) $t['alumno_id'], 'firma', $nombre . ': firmado por todos.');
        $texto = match ($doc) {
            'voto' => 'Tu director firmó tu voto aprobatorio: el requisito quedó cumplido.',
            'datos_interesado' => '',
            'solicitud', 'visto_bueno', 'solicitud_previo', 'vb_previo' => 'Ya firmaron todos ' . mb_strtolower($nombre) . '.',
            'acuse' => 'Todo tu sínodo acusó de recibido su invitación.',
            'acuse_previo' => 'Todo tu sínodo del examen previo acusó de recibido su invitación y tu tesis.',
            default => 'La Coordinación de Estudios Avanzados firmó «' . $nombre . '». Ya puedes consultarlo en tu trámite.',
        };
        if ($texto !== '') {
            Aviso::egresado($t, $nombre . ' firmado', $texto . ' Trámite ' . $t['folio'] . '.', in_array($doc, ['voto', 'cotejo', 'acuse', 'acuse_previo'], true));
            Aviso::direccion($t, $nombre . ' firmado', $texto . ' Trámite ' . $t['folio'] . ' de ' . trim((string) ($t['datos']['interesado']['nombre'] ?? $t['alumno_nombre'] ?? '')) . '.');
        }
        // Propuesta del previo completa: la Auxiliar de Estudios Avanzados ya puede revisar y programar.
        if (in_array($doc, ['solicitud_previo', 'vb_previo'], true) && !empty($estado['solicitud_previo']['completo']) && !empty($estado['vb_previo']['completo'])) {
            Aviso::apoyo($t, 'Examen previo listo para revisar · ' . $t['folio'], 'Ya firmaron el director y todo el sínodo la propuesta del examen previo del trámite ' . $t['folio'] . '. Revisa los requisitos y prográmalo (mínimo ' . Catalogo::PREVIO_DIAS_MINIMOS . ' días hábiles desde la recepción total).');
        }
    }

    /** Cuando la Coordinación firmó las invitaciones y el acuse, sale a cada integrante su invitación con enlace de acuse. */
    private static function enviarAcuses(array $t, array $estado, bool $previo = false): void
    {
        $inv = $previo ? 'invitaciones_previo' : 'invitaciones';
        $acu = $previo ? 'acuse_previo' : 'acuse';
        if (empty($estado[$inv]['completo']) || !self::rolCompleto($estado, $acu, 'coordinacion')) {
            return;
        }
        $enviados = [];
        foreach ($estado[$acu]['firmas'] ?? [] as $f) {
            if ($f['rol'] === 'sinodal' && $f['estado'] === 'pendiente' && $f['enviada_en'] === null && self::enviar((int) $f['id'])) {
                $enviados[] = $f['nombre'];
            }
        }
        if ($enviados && $previo) {
            PosgradoRepository::evento((int) $t['id'], (int) $t['alumno_id'], 'firma', 'Se envió a cada integrante del sínodo del examen previo su invitación con el enlace para acusar de recibido.');
            $texto = 'La Coordinación firmó los oficios de invitación a tu examen previo y cada integrante del sínodo los recibió por correo para acusar de recibido en línea. Entrégales tu tesis (o trabajo terminal de grado); los acuses deben quedar al menos ' . Catalogo::PREVIO_ACUSE_DIAS_ANTES . ' días antes del examen. Trámite ' . $t['folio'] . '.';
            Aviso::egresado($t, 'Tu sínodo del examen previo recibió sus invitaciones', $texto);
            Aviso::direccion($t, 'Invitaciones al examen previo enviadas · ' . $t['folio'], $texto);
        } elseif ($enviados) {
            PosgradoRepository::evento((int) $t['id'], (int) $t['alumno_id'], 'firma', 'Se envió a cada integrante del sínodo su invitación con el enlace para acusar de recibido.');
            Aviso::egresado($t, 'Tu sínodo recibió sus invitaciones', 'La Coordinación firmó tus oficios de invitación y cada integrante de tu sínodo los recibió por correo para acusar de recibido en línea. Entrégales tu trabajo final. Trámite ' . $t['folio'] . '.');
        }
    }

    /** Página del oficio de invitación de un integrante (solo esa hoja), ya firmada por la Coordinación. */
    public static function paginaInvitacion(array $f): ?string
    {
        if ($f['rol'] !== 'sinodal' || !in_array($f['documento'], ['acuse', 'acuse_previo'], true)) {
            return null;
        }
        $fila = Database::una(
            "SELECT g.ruta, f.caja FROM pos_generados g JOIN pos_firmas f ON f.generado_id = g.id AND f.rol = 'coordinacion' AND f.estado = 'firmada'
              WHERE g.tramite_id = ? AND g.clave = ? AND g.vigente = 1 LIMIT 1",
            [(int) $f['tramite_id'], $f['documento'] === 'acuse_previo' ? 'invitaciones_previo' : 'invitaciones']
        );
        $pagina = $fila ? (self::decodificar($fila['caja'])['paginas'][(int) $f['orden']] ?? null) : null;
        $ruta = $fila ? Expediente::absoluta((string) $fila['ruta']) : '';
        if ($pagina === null || !is_file($ruta)) {
            return null;
        }
        $lib = dirname(APP_RAIZ) . '/lib';
        if (!defined('FPDF_FONTPATH')) {
            define('FPDF_FONTPATH', $lib . '/fpdf/font/');
        }
        require_once $lib . '/fpdf/fpdf.php';
        require_once $lib . '/fpdi/autoload.php';
        $pdf = new \setasign\Fpdi\Fpdi();
        $pdf->setSourceFile($ruta);
        $tpl = $pdf->importPage((int) $pagina + 1);
        $dim = $pdf->getTemplateSize($tpl);
        $pdf->AddPage($dim['orientation'], [$dim['width'], $dim['height']]);
        $pdf->useTemplate($tpl);
        return $pdf->Output('S');
    }

    /** Texto de una línea para mostrar dónde va la espera: «Esperando la firma de X (enviada el …)». */
    public static function espera(array $f): string
    {
        $env = $f['enviada_en'] ? ' (enviada el ' . date('d/m/Y', strtotime((string) $f['enviada_en'])) . ')' : '';
        return match ($f['rol']) {
            'coordinacion' => 'En firma de la Coordinación de Estudios Avanzados',
            'direccion_fi' => 'En firma de la Dirección de la Facultad de Ingeniería',
            default => 'Esperando la firma de ' . $f['nombre'] . $env,
        };
    }

    /** Fecha del examen previo: la programada o, si aún no, la propuesta. */
    public static function fechaPrevio(array $t, array $hitos): string
    {
        return (string) ($hitos['programacion_previo']['datos']['fecha'] ?? $t['datos']['previo']['fecha'] ?? '');
    }

    /** «viernes 2 de octubre de 2026 a las 10:00 horas» del previo, para los correos. */
    private static function datosPrevioCorreo(array $t): string
    {
        $hitos = PosgradoRepository::hitos((int) $t['id']);
        $prog = $hitos['programacion_previo']['datos'] ?? null;
        $fecha = (string) ($prog['fecha'] ?? $t['datos']['previo']['fecha'] ?? '');
        $hora = (string) ($prog['hora'] ?? $t['datos']['previo']['hora'] ?? '');
        $modalidad = (string) ($prog['modalidad'] ?? $t['datos']['previo']['modalidad'] ?? '');
        $donde = $modalidad === 'en_linea' ? ', en línea (' . (string) ($prog['plataforma'] ?? $t['datos']['previo']['plataforma'] ?? '') . ')' : (($prog['lugar'] ?? '') !== '' ? ', en ' . $prog['lugar'] : '');
        return Flujo::fechaLarga($fecha) . ($hora !== '' ? ' a las ' . $hora . ' horas' : '') . $donde;
    }

    /** Fecha del examen contra la que se evalúa la vigencia: la programada o, si aún no, la propuesta. */
    public static function fechaExamen(array $t, array $hitos): string
    {
        return (string) ($hitos['programacion']['datos']['fecha'] ?? $t['datos']['sinodo']['fecha'] ?? '');
    }

    /** Resumen legible de la regla: «Firma UAEMéx de X vence el …: debe renovarla». @return string[] */
    public static function avisosVigencia(array $estado, string $fechaExamen): array
    {
        if (!FirmaUaemex::fechaValida($fechaExamen)) {
            return [];
        }
        return array_map(static fn(array $v): string => 'Firma UAEMéx de ' . $v['nombre'] . ' vence el ' . FirmaUaemex::fechaLarga($v['vigencia'])
            . ': debe renovarla (debe estar vigente al menos hasta el ' . FirmaUaemex::fechaLarga(FirmaUaemex::masUnMes($fechaExamen)) . ').', self::vigenciasInsuficientes($estado, $fechaExamen));
    }

    /** ¿Flujo::fechaLarga disponible para las vistas? (atajo) */
    public static function fecha(string $iso): string
    {
        return Flujo::fechaLarga($iso);
    }
}
