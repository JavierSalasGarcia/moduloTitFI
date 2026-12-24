<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\Audit;
use App\Core\Database;
use App\Modules\Titulacion\Catalogo;
use App\Modules\Titulacion\TitulacionRepository;
use RuntimeException;

/**
 * Firmas de los formatos con varios firmantes: el pasante, su asesor y coasesor y los revisores firman con su garabato y
 * delimitan en el PDF el área donde va su firma (Services\FirmaArea; la firma electrónica aparece deshabilitada mientras no
 * se autorice). Asesoría y revisores llegan por el enlace personal de su correo o, con sesión, desde la bandeja «Por firmar».
 * Cuando el pasante firma un formato que lleva el Vo. Bo. de su asesoría, esta espera su turno (estado «espera») y recibe el
 * correo en cuanto el pasante firma.
 */
final class FirmasExternas
{
    private const ROLES = ['pasante' => 'Pasante', 'asesor' => 'Asesor', 'coasesor' => 'Coasesor', 'revisor' => 'Revisor'];

    /**
     * Documentos que no necesitan la validación del Departamento: la plataforma los generó con los datos del trámite y las firmas
     * se hicieron en línea, así que quedan validados en cuanto firma el último (la solicitud de coasesoría va directo a los Consejos).
     * La carta de autorización del Repositorio Institucional también (la de excepción la revisa el personal junto con la evidencia).
     */
    public const VALIDADOS_AL_FIRMAR = ['revision_firmada', 'sustentacion_firmada', 'voto_aprobatorio'];

    /** Qué se firma, según la clave del documento del expediente. */
    public const DOCUMENTOS = [
        'protocolo_firmado' => ['el protocolo', 'Firma de protocolo'],
        'solicitud_firmada' => ['la solicitud de la opción de titulación', 'Firma de la solicitud'],
        'datos_titulo' => ['el formato de datos para la expedición del título', 'Firma del formato de datos'],
        'solicitud_eval' => ['la solicitud para presentar la evaluación profesional', 'Firma de la solicitud de evaluación'],
        'solicitud_prorroga' => ['la solicitud de prórroga del tema', 'Firma de la solicitud de prórroga'],
        'revision_firmada' => ['la solicitud de revisión del trabajo escrito', 'Vo. Bo. de la solicitud de revisión'],
        'sustentacion_firmada' => ['la solicitud de sustentación del trabajo escrito', 'Vo. Bo. de la solicitud de sustentación'],
        'voto_aprobatorio' => ['el voto aprobatorio del trabajo escrito', 'Firma del voto aprobatorio'],
        'solicitud_coasesoria' => ['la solicitud de aval de coasesoría para los H.H. Consejos Académico y de Gobierno', 'Firma de la solicitud de coasesoría'],
    ];

    public static function queSeFirma(string $clave): array
    {
        return self::DOCUMENTOS[$clave] ?? ['el documento', 'Firma de documento'];
    }

    public static function etiquetaRol(string $rol): string
    {
        return self::ROLES[preg_replace('/_\d+$/', '', $rol)] ?? 'Firmante';
    }

    private static function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function url(string $token): string
    {
        return Correo::enlace('titulacion/firma/t/' . $token);
    }

    private static function vence(): string
    {
        return date('Y-m-d', strtotime(\App\Core\CalendarioEscolar::inicioPlazo() . ' +' . max(1, (int) \ajuste('titulacion_token_gracia', '14')) . ' days'));
    }

    /** Asesor y, si lo hay, coasesor del protocolo, como firmantes. @return array<int,array<string,mixed>> */
    public static function asesores(array $tramite, bool $conCoasesor = true): array
    {
        $r = $tramite['datos']['protocolo'] ?? [];
        $salida = [];
        foreach ($conCoasesor ? ['asesor', 'coasesor'] : ['asesor'] as $rol) {
            $email = strtolower(trim((string) ($r[$rol . '_correo'] ?? '')));
            $nombre = trim((string) ($r[$rol] ?? ''));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $nombre === '' || mb_strtolower($nombre) === 'no aplica') {
                continue;
            }
            $grado = mb_substr(trim((string) ($r[$rol . '_grado'] ?? '')), 0, 30);
            $salida[] = ['rol' => $rol, 'nombre' => $nombre, 'grado' => $grado !== '' ? $grado : null,
                'genero' => in_array(($r[$rol . '_genero'] ?? ''), ['masculino', 'femenino'], true) ? $r[$rol . '_genero'] : null, 'email' => $email];
        }
        return $salida;
    }

    /**
     * Pide por correo la firma de cada persona sobre un documento ya generado.
     * @param array<int,array{rol:string,nombre:string,grado?:?string,genero?:?string,email:string,caja:?array}> $firmantes
     */
    public static function solicitar(array $tramite, int $docId, array $firmantes, bool $conPasante = false, ?array $cajaPasante = null): int
    {
        Database::ejecutar("UPDATE tit_firmas_externas SET estado = 'cancelada' WHERE documento_id = ? AND estado IN ('pendiente','espera')", [$docId]);
        $doc = TitulacionRepository::documento($docId);
        $pasanteId = 0;
        if ($conPasante) {
            // El pasante firma primero, en la plataforma (sin correo); su asesoría espera su turno.
            $p = $tramite['datos']['datos'] ?? [];
            $pasanteId = Database::ejecutar(
                "INSERT INTO tit_firmas_externas (tramite_id, documento_id, rol, nombre, genero, email, token_hash, vence, caja, estado) VALUES (?, ?, 'pasante', ?, ?, ?, ?, ?, ?, 'pendiente')",
                [(int) $tramite['id'], $docId, mb_substr((string) ($p['nombre'] ?? $tramite['alumno_nombre'] ?? ''), 0, 160), null, strtolower((string) $tramite['alumno_email']), hash('sha256', self::token()), self::vence(), $cajaPasante ? json_encode($cajaPasante) : null]
            );
        }
        foreach ($firmantes as $f) {
            if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL) || empty($f['caja'])) {
                continue;
            }
            $token = self::token();
            Database::ejecutar(
                'INSERT INTO tit_firmas_externas (tramite_id, documento_id, rol, nombre, grado, genero, email, token_hash, vence, caja, estado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [(int) $tramite['id'], $docId, $f['rol'], mb_substr($f['nombre'], 0, 160), $f['grado'] ?? null, $f['genero'] ?? null, strtolower($f['email']), hash('sha256', $token), self::vence(), json_encode($f['caja']), $conPasante ? 'espera' : 'pendiente']
            );
            if (!$conPasante) {
                self::correo($tramite, $f, strtolower($f['email']), $token, false, (string) $f['rol'], (string) ($doc['clave'] ?? ''));
            }
        }
        Database::ejecutar('UPDATE tit_documentos SET pendiente_firmas = 1 WHERE id = ?', [$docId]);
        if ($firmantes) {
            TitulacionRepository::evento((int) $tramite['id'], (int) $tramite['alumno_id'], 'firma', ($conPasante ? 'Al firmar el pasante se pedirá por correo la firma de ' : 'Se pidió por correo la firma de ') . self::queSeFirma((string) ($doc['clave'] ?? ''))[0] . ' a: ' . implode(', ', array_map(static fn(array $f): string => $f['nombre'], $firmantes)) . '.', true);
        }
        return (int) $pasanteId;
    }

    /** Asesor y coasesor del protocolo con su caja: en el protocolo el coasesor comparte la línea del asesor y se le sugiere a la izquierda. */
    public static function firmantesProtocolo(array $tramite, array $cajas): array
    {
        $r = [];
        foreach (self::asesores($tramite) as $f) {
            $caja = $cajas[$f['rol']] ?? $cajas['asesor'] ?? null;
            if ($f['rol'] === 'coasesor' && !isset($cajas['coasesor']) && is_array($caja)) {
                $caja['x'] = max(20.0, (float) $caja['x'] - 200.0);
            }
            $r[] = $f + ['caja' => $caja];
        }
        return $r;
    }

    /** Ya firmó el pasante: su asesoría recibe ahora el correo con su enlace. */
    private static function activarEspera(int $docId): void
    {
        $doc = TitulacionRepository::documento($docId);
        foreach (Database::todas("SELECT * FROM tit_firmas_externas WHERE documento_id = ? AND estado = 'espera' ORDER BY id", [$docId]) as $f) {
            $t = TitulacionRepository::obtener((int) $f['tramite_id']);
            if (!$t) {
                continue;
            }
            $token = self::token();
            Database::ejecutar("UPDATE tit_firmas_externas SET estado = 'pendiente', token_hash = ?, vence = ? WHERE id = ?", [hash('sha256', $token), self::vence(), (int) $f['id']]);
            self::correo($t, ['nombre' => $f['nombre'], 'grado' => $f['grado'], 'genero' => $f['genero']], (string) $f['email'], $token, false, (string) $f['rol'], (string) ($doc['clave'] ?? ''));
        }
    }

    private static function correo(array $tramite, array $persona, string $email, string $token, bool $recordatorio, string $rol, string $docClave): void
    {
        $alumno = (string) ($tramite['datos']['datos']['nombre'] ?? '');
        $titulo = (string) ($tramite['titulo'] ?: ($tramite['datos']['protocolo']['titulo'] ?? ''));
        [$que, $asunto] = self::queSeFirma($docClave);
        $comoRol = \App\Core\Persona::f(\App\Core\Persona::completar($persona, $email), mb_strtolower(self::etiquetaRol($rol)), mb_strtolower(self::etiquetaRol($rol)) . 'a');
        Correo::enviar(
            $email, ['nombre' => $persona['nombre'], 'grado' => $persona['grado'] ?? null, 'genero' => $persona['genero'] ?? null],
            ($recordatorio ? 'Recordatorio · ' : '') . $asunto . ' · ' . $tramite['folio'],
            ($recordatorio ? 'Recordatorio: ' : '') . "Se le pide firmar, como $comoRol, $que de $alumno (trabajo «{$titulo}»).\n\nQué debe hacer: abra el enlace, lea el documento, marque en él el área donde va su firma, dibuje su firma (garabato) y pulse «Firmar». No necesita imprimir, descargar ni subir nada. Para firmar se requiere una cuenta verificada con este mismo correo ($email); si aún no tiene cuenta, el enlace le lleva a crearla. También lo encontrará en Traza FI, en «Mis pendientes».\n\nEl enlace es personal; no lo comparta.",
            'Revisar y firmar', self::url($token), $recordatorio ? 'recordatorio_firma' : 'firma_externa', (int) $tramite['id']
        );
    }

    public static function pendientesDe(int $docId): array
    {
        return Database::todas('SELECT * FROM tit_firmas_externas WHERE documento_id = ? AND estado <> \'cancelada\' ORDER BY id', [$docId]);
    }

    public static function porToken(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{40,50}$/D', $token)) {
            return null;
        }
        $f = Database::una('SELECT * FROM tit_firmas_externas WHERE token_hash = ?', [hash('sha256', $token)]);
        return $f && $f['estado'] !== 'cancelada' && $f['vence'] >= date('Y-m-d') ? $f : null;
    }

    /** Nuevo enlace para quien no ha firmado (el anterior deja de servir). */
    public static function reenviar(int $docId): int
    {
        $n = 0;
        foreach (self::pendientesDe($docId) as $f) {
            if ($f['estado'] !== 'pendiente' || $f['rol'] === 'pasante') {
                continue;
            }
            $t = TitulacionRepository::obtener((int) $f['tramite_id']);
            if (!$t) {
                continue;
            }
            $token = self::token();
            Database::ejecutar('UPDATE tit_firmas_externas SET token_hash = ?, vence = ? WHERE id = ?', [hash('sha256', $token), self::vence(), (int) $f['id']]);
            $doc = TitulacionRepository::documento((int) $f['documento_id']);
            self::correo($t, ['nombre' => $f['nombre'], 'grado' => $f['grado'], 'genero' => $f['genero']], (string) $f['email'], $token, true, (string) $f['rol'], (string) ($doc['clave'] ?? ''));
            $n++;
        }
        return $n;
    }

    /**
     * Firma de una persona: su garabato dentro del área que delimitó en el PDF (o, cuando se autorice, la firma electrónica en esa
     * área). Si ya firmaron todos, el documento sigue su camino: el protocolo va al comité, la coasesoría a los Consejos, los
     * formatos que no requieren revisión quedan validados y los demás pasan a validación de Titulación.
     * @param array{metodo:string,area:array,png:?string} $entrada
     */
    public static function firmar(array $f, array $usuario, array $entrada): void
    {
        if ($f['estado'] !== 'pendiente') {
            throw new RuntimeException($f['estado'] === 'espera' ? 'Aún no es tu turno: primero firma el pasante.' : 'Esta firma ya se registró.');
        }
        if (strtolower((string) $usuario['email']) !== strtolower((string) $f['email'])) {
            throw new RuntimeException('Tu sesión no corresponde al correo al que se envió la solicitud.');
        }
        $metodo = ($entrada['metodo'] ?? '') === 'electronica' ? 'electronica' : 'autografa';
        if ($metodo === 'electronica' && !\App\Core\FirmaElectronica::autorizada()) {
            throw new RuntimeException(\App\Core\FirmaElectronica::AVISO);
        }
        $area = $entrada['area'] ?? null;
        if (!is_array($area)) {
            throw new RuntimeException('Marca en el documento el área donde va tu firma.');
        }
        if ($metodo === 'autografa' && empty($entrada['png'])) {
            throw new RuntimeException('Dibuja tu firma (garabato) antes de firmar.');
        }
        $candado = 'tit_doc_' . (int) $f['documento_id'];
        Database::valor('SELECT GET_LOCK(?, 15)', [$candado]);
        try {
            self::firmarBloqueado($f, $usuario, $metodo, $area, (string) ($entrada['png'] ?? ''));
        } finally {
            Database::valor('SELECT RELEASE_LOCK(?)', [$candado]);
        }
    }

    private static function firmarBloqueado(array $f, array $usuario, string $metodo, array $area, string $png): void
    {
        $f = Database::una('SELECT * FROM tit_firmas_externas WHERE id = ?', [(int) $f['id']]) ?? $f;
        if ($f['estado'] !== 'pendiente') {
            throw new RuntimeException('Esta firma ya se registró.');
        }
        $doc = TitulacionRepository::documento((int) $f['documento_id']);
        $t = TitulacionRepository::obtener((int) $f['tramite_id']);
        if (!$doc || !$t || $doc['estado'] === 'reemplazado' || empty($doc['ruta'])) {
            throw new RuntimeException('El documento ya no está vigente.');
        }
        if ($t['estado'] === 'abandonado') {
            throw new RuntimeException('Este trámite está en pausa: no se puede firmar hasta que el pasante lo retome.');
        }
        $origen = FirmaElectronica::almacen() . '/' . $doc['ruta'];
        if (!is_file($origen)) {
            throw new RuntimeException('No se encontró el documento.');
        }
        $relativa = 'titulacion/' . (int) $t['id'] . '/' . preg_replace('/[^a-z_]/', '', (string) $doc['clave']) . '_' . bin2hex(random_bytes(8)) . '.pdf';
        $destino = FirmaElectronica::almacen() . '/' . $relativa;
        $persona = mb_strtoupper(\App\Core\Persona::tratamiento(\App\Core\Persona::completar(['nombre' => $f['nombre'], 'grado' => $f['grado'], 'genero' => $f['genero']], (string) $f['email'])));
        $persona = \App\Core\FirmaAusencia::nombre($persona, (int) $usuario['id']);
        $rol = \App\Core\Persona::f(['genero' => $f['genero']], self::etiquetaRol((string) $f['rol']), self::etiquetaRol((string) $f['rol']) . 'a');
        $codigo = null;
        if ($metodo === 'autografa') {
            $copia = DocumentosGenerados::caja($doc, (string) $f['rol'] . '_copia');
            if ($copia !== null && ($sugerida = FirmaArea::sugerida($copia)) !== null) {
                $area['copia'] = $sugerida;
            }
            $codigo = FirmaArea::estampar($origen, $destino, $area, $png, [$persona, $rol . ' · ' . $t['folio']], (string) $t['folio'], (int) $doc['id'], (int) $f['id'], (int) $usuario['id'], \App\Core\FirmaAusencia::nombre((string) $f['nombre'], (int) $usuario['id']));
        } else {
            $mm = 25.4 / 72;
            SelloPdf::estampar($origen, $destino, (int) $area['p'], ((float) $area['x'] + (float) $area['w'] / 2) * $mm, ((float) $area['y'] + (float) $area['h']) * $mm,
                'FIRMA ELECTRÓNICA · ' . mb_strtoupper(self::etiquetaRol((string) $f['rol'])), [$persona, 'Firmado el ' . date('d/m/Y H:i') . ' · ' . $t['folio']]);
        }
        $hash = hash_file('sha256', $destino) ?: '';
        Database::ejecutar('UPDATE tit_documentos SET ruta = ? WHERE id = ?', [$relativa, (int) $doc['id']]);
        Database::ejecutar("UPDATE tit_firmas_externas SET estado = 'firmada', firmada_en = ?, firmante_id = ?, hash_firmado = ?, area = ?, metodo = ?, codigo = ? WHERE id = ?",
            [date('Y-m-d H:i:s'), (int) $usuario['id'], $hash, json_encode($area), $metodo, $codigo, (int) $f['id']]);
        \App\Core\FirmaAusencia::registrar('titulacion_firma', (int) $f['id'], (int) $usuario['id'], $hash);
        TitulacionRepository::evento((int) $t['id'], (int) $usuario['id'], 'firma', ucfirst(self::queSeFirma((string) $doc['clave'])[0]) . ': firmó ' . mb_strtolower(self::etiquetaRol((string) $f['rol'])) . ' ' . $f['nombre'] . ($metodo === 'autografa' ? ' (firma autógrafa, código ' . $codigo . ')' : ''), true);
        Audit::record('titulacion::firma_externa', 'correcto', $f['rol'] . ' · ' . $metodo . ' · ' . $t['folio'] . ' · ' . substr($hash, 0, 12));
        if ($f['rol'] === 'pasante') {
            self::activarEspera((int) $doc['id']);
        }
        $quedan = (int) Database::valor("SELECT COUNT(*) FROM tit_firmas_externas WHERE documento_id = ? AND estado IN ('pendiente','espera')", [(int) $doc['id']]);
        if ($quedan > 0) {
            return;
        }
        Database::ejecutar('UPDATE tit_documentos SET pendiente_firmas = 0 WHERE id = ?', [(int) $doc['id']]);
        $doc = TitulacionRepository::documento((int) $doc['id']);
        if ($doc['clave'] === 'protocolo_firmado') {
            RevisionProtocolo::nuevaRonda($t, (int) $doc['id']);
        } elseif ($doc['clave'] === Coasesoria::CLAVE) {
            Coasesoria::enviarAConsejos($t, $doc, (int) $usuario['id']);
        } elseif (in_array($doc['clave'], self::VALIDADOS_AL_FIRMAR, true) || ($doc['clave'] === 'carta_ri' && ($t['datos']['ri_tipo'] ?? '') !== 'excepcion')) {
            // La plataforma lo generó con los datos del trámite y todos firmaron en línea: no hay nada que revisar a mano.
            Database::ejecutar("UPDATE tit_documentos SET estado = 'aprobado', comentario = ?, revisado_por = NULL, revisado_en = NOW() WHERE id = ? AND estado = 'en_revision'",
                ['Validado por la plataforma: lo generó con los datos del trámite y todos firmaron en línea.', (int) $doc['id']]);
            TitulacionRepository::evento((int) $t['id'], (int) $usuario['id'], 'validacion', 'Ya firmaron todos ' . self::queSeFirma((string) $doc['clave'])[0] . '; queda validado sin revisión manual (lo generó la plataforma).', true);
            // Si además lleva la firma de la Subdirección, entra a su bandeja igual que al validarlo a mano.
            $etapaDef = \App\Modules\Titulacion\Catalogo::etapa((string) $t['modalidad'], $t['variante'] ?: null, (string) $doc['etapa']);
            $defDoc = $etapaDef ? \App\Modules\Titulacion\Catalogo::documentoDeEtapa($etapaDef, (string) $doc['clave']) : null;
            $tipoFirma = $defDoc ? SubdireccionFirma::tipoDeDocumento($defDoc) : null;
            $cajaSub = $tipoFirma !== null ? DocumentosGenerados::caja($doc, 'subdirector') : null;
            if ($cajaSub !== null) {
                SubdireccionFirma::solicitar($t, (int) $doc['id'], $tipoFirma, (string) $defDoc['nombre'], $cajaSub);
            }
        } else {
            TitulacionRepository::evento((int) $t['id'], (int) $usuario['id'], 'firma', 'Ya firmaron todos ' . self::queSeFirma((string) $doc['clave'])[0] . '; pasa a validación del Departamento de Evaluación Profesional.', true);
        }
        SubdireccionFirma::sincronizar((int) $t['id']);
    }
}
