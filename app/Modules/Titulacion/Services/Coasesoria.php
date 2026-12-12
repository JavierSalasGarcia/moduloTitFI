<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\App;
use App\Core\Audit;
use App\Core\Database;
use App\Modules\Titulacion\TitulacionRepository;
use Throwable;

/**
 * Coasesor de licenciatura ante los H.H. Consejos Académico y de Gobierno (docs/TITULACION.md, «Coasesor en licenciatura»).
 *
 * En cuanto el asesor y el coasesor firman la solicitud de aval de coasesoría, la plataforma la deja en la cartera de casos de
 * la Subdirección Académica (`consejos_solicitudes`, con el trámite de origen): no pasa por la validación de Titulación porque
 * la plataforma la generó con los datos del trámite y las firmas se hicieron en línea. Lo que ocurre en los Consejos se refleja
 * en el trámite (`sincronizar`): cuando la Subdirección la ingresa como caso, cuando sesionan los Consejos y cuando se emite el
 * dictamen. Con el acuerdo favorable del Consejo de Gobierno el documento queda validado y se libera la solicitud de fecha del
 * examen previo; si no se aprueba, regresa al pasante con el acuerdo como razón.
 */
final class Coasesoria
{
    public const CLAVE = 'solicitud_coasesoria';

    /** Etiquetas del estado de la solicitud tal como lo ven el pasante, su asesoría y Titulación. */
    public const ESTADOS = [
        'cartera' => 'En la Subdirección Académica: espera la próxima reunión de los H.H. Consejos',
        'caso' => 'Ingresada como caso a los H.H. Consejos',
        'aprobada' => 'Aprobada por los H.H. Consejos Académico y de Gobierno',
        'no_aprobada' => 'No aprobada por los H.H. Consejos',
        'devuelta' => 'Devuelta por la Subdirección Académica',
    ];

    /** Solicitud vigente (la más reciente) del trámite en los Consejos, o null. */
    public static function solicitud(int $tramiteId): ?array
    {
        try {
            return Database::una("SELECT * FROM consejos_solicitudes WHERE tit_tramite_id = ? AND estado <> 'cancelada' ORDER BY id DESC LIMIT 1", [$tramiteId]);
        } catch (Throwable) {
            return null;   // sin el módulo Consejos instalado
        }
    }

    /**
     * Ya firmaron el asesor y el coasesor: la solicitud pasa sola a la cartera de casos de la Subdirección Académica, que la
     * lleva a la siguiente reunión de los H.H. Consejos. @return int id de la solicitud en Consejos (0 si no se pudo)
     */
    public static function enviarAConsejos(array $t, array $doc, int $usuarioId): int
    {
        try {
            $previa = Database::una("SELECT id, folio FROM consejos_solicitudes WHERE tit_documento_id = ? AND estado <> 'cancelada'", [(int) $doc['id']]);
            if ($previa) {
                return (int) $previa['id'];
            }
            $x = FormatosOficiales::datos($t);
            $c = $t['datos']['adicional']['coasesoria'] ?? [];
            $coasesor = trim((string) ($c['coasesor'] ?? '')) !== '' ? trim((string) $c['coasesor']) : (string) $x['coasesor'];
            $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
            $razones = trim((string) ($c['razones'] ?? ''));
            $solicitud = '<p>' . $esc($x['asesor']) . ', asesor del trabajo escrito «' . $esc($x['titulo']) . '», en la modalidad de ' . $esc(mb_strtolower((string) $x['modalidad_nombre']))
                . ', que desarrolla el C. ' . $esc($x['nombre']) . ', pasante de la Licenciatura en ' . $esc((string) $x['licenciatura']) . ' con número de cuenta ' . $esc($x['cuenta'])
                . ', solicita a los H.H. Consejos Académico y de Gobierno el aval para que ' . $esc($coasesor) . ' participe como coasesor del trabajo escrito'
                . ($razones !== '' ? ', en virtud de que ' . $esc(rtrim(mb_strtolower(mb_substr($razones, 0, 1)) . mb_substr($razones, 1), '. ')) : '') . '.</p>';
            $fecha = (string) ($x['fecha_protocolo'] ?? '');
            $antecedentes = '<ul><li>Oficio de solicitud (formato «Solicitud para coasesorar trabajo escrito»), firmado en Traza FI por el asesor y el coasesor propuesto.</li>'
                . '<li>Protocolo aprobado' . ($fecha !== '' ? ' el ' . $esc(Hoja::fecha($fecha)) : '') . '; trámite de titulación ' . $esc((string) $t['folio']) . '.</li>'
                . '<li>De ser aprobada, el coasesor no forma parte del jurado en la revisión del trabajo escrito ni en la evaluación profesional.</li></ul>'
                . '<p><i>Solicitud generada por la plataforma desde el trámite de titulación ' . $esc((string) $t['folio']) . ' en cuanto la firmaron el asesor y el coasesor.</i></p>';
            $profesores = [];
            foreach (['asesor', 'coasesor'] as $rol) {
                $correo = strtolower(trim((string) ($t['datos']['protocolo'][$rol . '_correo'] ?? '')));
                if ($correo !== '' && ($uid = Database::valor('SELECT id FROM usuarios WHERE LOWER(email) = ? AND activo = 1', [$correo]))) {
                    $profesores[] = (int) $uid;   // por su correo verificado, nunca por el nombre
                }
            }
            $sid = Database::ejecutar(
                "INSERT INTO consejos_solicitudes (folio, solicitante_id, grupo, plantilla, solicitud_html, antecedentes_html, profesores, coordinador_id, coordinacion, estado, vobo_en, enviado_en, modo_solicitante, tit_tramite_id, tit_documento_id, tit_estado)
                 VALUES ('', ?, 'alumno', 'titulacion_coasesoria', ?, ?, ?, 0, ?, 'visto_bueno', NOW(), NOW(), 'interna', ?, ?, 'cartera')",
                [(int) $t['alumno_id'], $solicitud, $antecedentes, implode(',', array_unique($profesores)), 'Titulación · trámite ' . $t['folio'], (int) $t['id'], (int) $doc['id']]
            );
            $folio = \App\Modules\Consejos\Services\Solicitudes::folio((int) $sid);
            // El oficio firmado por el asesor y el coasesor es a la vez el oficio y su «escaneado» firmado.
            $rel = 'consejos/solicitudes/' . (int) $sid . '/oficio-coasesoria.pdf';
            $base = rtrim((string) App::config('archivos.storage'), '/\\');
            $origen = FirmaElectronica::almacen() . '/' . $doc['ruta'];
            if (!is_dir(dirname($base . '/' . $rel))) {
                mkdir(dirname($base . '/' . $rel), 0750, true);
            }
            $copiado = is_file($origen) && copy($origen, $base . '/' . $rel);
            Database::ejecutar('UPDATE consejos_solicitudes SET folio = ?, oficio_ruta = ?, escaneado_ruta = ?, escaneado_en = ? WHERE id = ?',
                [$folio, $copiado ? $rel : null, $copiado ? $rel : null, $copiado ? date('Y-m-d H:i:s') : null, (int) $sid]);
            TitulacionRepository::evento((int) $t['id'], $usuarioId, 'consejos', 'La solicitud de aval de coasesoría quedó firmada y se envió a la Subdirección Académica para ingresarla a los H.H. Consejos (folio ' . $folio . ').');
            Audit::record('titulacion::coasesoria', 'correcto', 'Cartera de Consejos ' . $folio . ' · ' . $t['folio']);
            foreach (\App\Modules\Consejos\Services\Solicitudes::destinatariosCartera() as $d) {
                \App\Modules\Consejos\Services\Solicitudes::avisar($d['id'], 'Nueva solicitud en cartera: ' . $folio,
                    'La plataforma de Titulación envió la solicitud de aval de coasesoría del trámite ' . $t['folio'] . ' (' . $x['nombre'] . '), firmada por el asesor y el coasesor. Ya está en la cartera de casos para el Consejo.',
                    'consejos/solicitudes/' . (int) $sid, 'Ver la solicitud');
            }
            self::avisar($t, 'Tu solicitud de coasesoría está en la Subdirección Académica',
                'Tu asesor y tu coasesor firmaron la solicitud de aval de coasesoría. La plataforma la envió a la Subdirección Académica (folio ' . $folio . '), que la ingresará como caso en la próxima reunión de los H.H. Consejos Académico y de Gobierno. Te avisaremos cuando se ingrese y cuando haya dictamen.');
            return (int) $sid;
        } catch (Throwable $e) {
            error_log('Titulación: no se pudo enviar la coasesoría a los Consejos: ' . $e->getMessage());
            return 0;
        }
    }

    /** Sincroniza los trámites cuyas solicitudes están en una reunión (lo llaman los Consejos al terminar sesiones o subir dictámenes). */
    public static function desdeReunion(int $reunionId): void
    {
        try {
            foreach (Database::todas('SELECT DISTINCT s.tit_tramite_id FROM consejos_solicitudes s JOIN consejos_asuntos a ON a.id = s.asunto_id WHERE a.reunion_id = ? AND s.tit_tramite_id IS NOT NULL', [$reunionId]) as $f) {
                self::sincronizar((int) $f['tit_tramite_id']);
            }
        } catch (Throwable $e) {
            error_log('Titulación: no se pudo reflejar la reunión de Consejos: ' . $e->getMessage());
        }
    }

    /** Sincroniza el trámite de una solicitud de Consejos (si viene de Titulación). */
    public static function desdeSolicitud(int $solicitudId): void
    {
        try {
            $tid = Database::valor('SELECT tit_tramite_id FROM consejos_solicitudes WHERE id = ?', [$solicitudId]);
            if ($tid) {
                self::sincronizar((int) $tid);
            }
        } catch (Throwable $e) {
            error_log('Titulación: no se pudo reflejar la solicitud de Consejos: ' . $e->getMessage());
        }
    }

    /**
     * Estado de la solicitud en los Consejos, con lo necesario para mostrarlo.
     * @return ?array{estado:string,etiqueta:string,folio:string,clave:?string,reunion:?string,academico_fecha:?string,gobierno_fecha:?string,
     *                aval:?string,aprob:?string,acuerdo:string,motivo:string,dictamen_doc:?int,dictamen_numero:?string,solicitud_id:int}
     */
    public static function estado(int $tramiteId): ?array
    {
        $s = self::solicitud($tramiteId);
        if ($s === null) {
            return null;
        }
        $r = [
            'estado' => 'cartera', 'folio' => (string) $s['folio'], 'clave' => null, 'reunion' => null, 'academico_fecha' => null, 'gobierno_fecha' => null,
            'aval' => null, 'aprob' => null, 'acuerdo' => '', 'motivo' => '', 'dictamen_doc' => null, 'dictamen_numero' => null, 'solicitud_id' => (int) $s['id'],
            'documento_id' => (int) $s['tit_documento_id'],
        ];
        if ($s['estado'] === 'devuelta') {
            $r['estado'] = 'devuelta';
            $r['motivo'] = (string) $s['comentario'];
        } elseif ($s['estado'] === 'incorporada' && $s['asunto_id']) {
            $a = Database::una('SELECT a.*, r.etiqueta, r.academico_fecha, r.gobierno_fecha, r.academico_fin, r.gobierno_fin FROM consejos_asuntos a JOIN consejos_reuniones r ON r.id = a.reunion_id WHERE a.id = ?', [(int) $s['asunto_id']]);
            if ($a) {
                $r['estado'] = 'caso';
                $r['clave'] = \App\Modules\Consejos\Services\Texto::clave((string) $a['grupo'], (int) $a['numero']);
                $r['reunion'] = (string) $a['etiqueta'];
                $r['academico_fecha'] = $a['academico_fecha'] ? (string) $a['academico_fecha'] : null;
                $r['gobierno_fecha'] = $a['gobierno_fecha'] ? (string) $a['gobierno_fecha'] : null;
                if (!empty($a['academico_fin']) && $a['aval_academico'] !== 'pendiente') {
                    $r['aval'] = (string) $a['aval_academico'];
                }
                if (!empty($a['gobierno_fin']) && $a['aprob_gobierno'] !== 'pendiente') {
                    $r['aprob'] = (string) $a['aprob_gobierno'];
                    $acuerdo = trim(strip_tags((string) $a['acuerdo_gobierno']) . ' ' . strip_tags((string) $a['nota_gobierno']));
                    $r['acuerdo'] = trim(trim(strip_tags((string) $a['acuerdo_academico'])) . ' ' . $acuerdo);
                    $r['estado'] = $a['aval_academico'] === 'avala' && $a['aprob_gobierno'] === 'aprueba' ? 'aprobada' : 'no_aprobada';
                    $r['motivo'] = $r['estado'] === 'no_aprobada' ? $r['acuerdo'] : '';
                }
                $of = Database::una("SELECT o.numero, f.id AS archivo_id, f.ruta FROM consejos_oficios o JOIN consejos_archivos f ON f.oficio_id = o.id AND f.tipo = 'dictamen' WHERE o.asunto_id = ? ORDER BY f.id DESC LIMIT 1", [(int) $a['id']]);
                if ($of) {
                    $r['dictamen_numero'] = (string) $of['numero'];
                    $d = Database::valor("SELECT id FROM tit_documentos WHERE tramite_id = ? AND clave = 'dictamen_coasesoria' AND estado <> 'reemplazado' ORDER BY id DESC LIMIT 1", [$tramiteId]);
                    $r['dictamen_doc'] = $d ? (int) $d : null;
                }
            }
        }
        $r['etiqueta'] = self::ESTADOS[$r['estado']];
        return $r;
    }

    /**
     * Refleja en el trámite lo que pasó en los Consejos y avisa al pasante, a su asesor y a su coasesor una vez por cambio:
     * caso ingresado, acuerdo de los Consejos (valida o devuelve el documento) y dictamen emitido (lo agrega al expediente).
     */
    public static function sincronizar(int $tramiteId): void
    {
        $s = self::solicitud($tramiteId);
        if ($s === null) {
            return;
        }
        $e = self::estado($tramiteId);
        $t = TitulacionRepository::obtener($tramiteId);
        if ($e === null || !$t) {
            return;
        }
        $doc = $s['tit_documento_id'] ? TitulacionRepository::documento((int) $s['tit_documento_id']) : null;
        $previo = (string) ($s['tit_estado'] ?? '');
        $nuevo = $e['estado'];
        $sistema = (int) ($t['alumno_id'] ?? 0);
        if ($nuevo !== $previo) {
            Database::ejecutar('UPDATE consejos_solicitudes SET tit_estado = ? WHERE id = ?', [$nuevo, (int) $s['id']]);
            $donde = $e['clave'] ? 'caso ' . $e['clave'] . ' de la reunión ' . $e['reunion'] : 'folio ' . $e['folio'];
            switch ($nuevo) {
                case 'caso':
                    if ($doc && in_array($doc['estado'], ['aprobado', 'rechazado'], true) && $doc['estado'] !== 'reemplazado') {
                        // Se reabrió una sesión: el acuerdo puede cambiar.
                        Database::ejecutar("UPDATE tit_documentos SET estado = 'en_revision', comentario = NULL, revisado_por = NULL, revisado_en = NULL WHERE id = ?", [(int) $doc['id']]);
                    }
                    TitulacionRepository::evento($tramiteId, $sistema, 'consejos', 'La Subdirección Académica ingresó la solicitud de aval de coasesoría como ' . $donde . '.');
                    self::avisar($t, 'Tu solicitud de coasesoría ya es un caso de los H.H. Consejos',
                        'La Subdirección Académica ingresó tu solicitud de aval de coasesoría como ' . $donde . '.'
                        . ($e['academico_fecha'] ? ' El H. Consejo Académico sesiona el ' . Hoja::fecha((string) $e['academico_fecha']) . '.' : '')
                        . ' Te avisaremos del acuerdo y del dictamen.');
                    break;
                case 'aprobada':
                    if ($doc && $doc['estado'] !== 'reemplazado') {
                        self::marcar((int) $doc['id'], 'aprobado', mb_substr('Aprobada por los H.H. Consejos (' . $donde . ')' . ($e['acuerdo'] !== '' ? ': ' . $e['acuerdo'] : '.'), 0, 1000));
                    }
                    TitulacionRepository::evento($tramiteId, $sistema, 'consejos', 'Los H.H. Consejos Académico y de Gobierno aprobaron la coasesoría (' . $donde . '). Ya puedes solicitar la fecha de tu examen previo.');
                    self::avisar($t, 'Los H.H. Consejos aprobaron la coasesoría',
                        'Los H.H. Consejos Académico y de Gobierno aprobaron la participación del coasesor en tu trabajo escrito (' . $donde . ').'
                        . ($e['acuerdo'] !== '' ? "\n\nAcuerdo: " . $e['acuerdo'] : '') . "\n\nYa puedes continuar con la solicitud de revisión del trabajo escrito (examen previo). El dictamen aparecerá en tu expediente cuando se emita.");
                    break;
                case 'no_aprobada':
                case 'devuelta':
                    $razon = $nuevo === 'devuelta' ? 'La Subdirección Académica devolvió la solicitud: ' . $e['motivo'] : 'No se aprobó en los H.H. Consejos (' . $donde . '): ' . ($e['motivo'] !== '' ? $e['motivo'] : 'sin acuerdo registrado.');
                    if ($doc && $doc['estado'] !== 'reemplazado') {
                        self::marcar((int) $doc['id'], 'rechazado', mb_substr($razon, 0, 1000));
                    }
                    TitulacionRepository::evento($tramiteId, $sistema, 'observacion', $razon);
                    self::avisar($t, 'Atiende tu solicitud de coasesoría', $razon
                        . "\n\nQué hacer: si el acuerdo pide corregir la solicitud, captura de nuevo la justificación en «Solicitudes y formatos adicionales» y vuelve a generarla para que tu asesor y tu coasesor la firmen. Si no habrá coasesor, retíralo de tu protocolo con la «Solicitud de cambios al protocolo». Hasta resolverlo no podrás solicitar la fecha de tu examen previo.");
                    break;
            }
            SubdireccionFirma::sincronizar($tramiteId);
        }
        // Dictamen emitido (escaneado subido por la Subdirección): se agrega al expediente del trámite una sola vez.
        if ($e['dictamen_numero'] !== null && $e['dictamen_doc'] === null) {
            self::agregarDictamen($t, (int) $s['asunto_id'], $e, $sistema);
        }
    }

    private static function agregarDictamen(array $t, int $asuntoId, array $e, int $sistema): void
    {
        $f = Database::una("SELECT f.ruta FROM consejos_oficios o JOIN consejos_archivos f ON f.oficio_id = o.id AND f.tipo = 'dictamen' WHERE o.asunto_id = ? ORDER BY f.id DESC LIMIT 1", [$asuntoId]);
        $origen = $f ? \App\Modules\Consejos\ConsejosBase::rutaAbsoluta((string) $f['ruta']) : null;
        if ($origen === null) {
            return;
        }
        $rel = 'titulacion/' . (int) $t['id'] . '/dictamen_coasesoria_' . bin2hex(random_bytes(6)) . '.pdf';
        $abs = FirmaElectronica::almacen() . '/' . $rel;
        if (!is_dir(dirname($abs))) {
            mkdir(dirname($abs), 0755, true);
        }
        if (!copy($origen, $abs)) {
            return;
        }
        TitulacionRepository::registrarDocumento((int) $t['id'], 'desarrollo', 'dictamen_coasesoria', 'personal', 'aprobado', $rel, 'dictamen_coasesoria_' . $t['folio'] . '.pdf', $sistema);
        TitulacionRepository::evento((int) $t['id'], $sistema, 'consejos', 'Se emitió el dictamen de los H.H. Consejos sobre la coasesoría (oficio ' . $e['dictamen_numero'] . '); quedó en el expediente.');
        self::avisar($t, 'Ya está el dictamen de los H.H. Consejos sobre tu coasesoría',
            'Se emitió el dictamen ' . $e['dictamen_numero'] . ' de los H.H. Consejos Académico y de Gobierno sobre la coasesoría de tu trabajo escrito (' . $e['etiqueta'] . '). Lo encuentras en tu expediente, en «Desarrollo del trabajo escrito».');
    }

    /** Lo valida o lo devuelve la plataforma con el acuerdo de los Consejos (sin persona revisora). */
    private static function marcar(int $docId, string $estado, string $comentario): void
    {
        Database::ejecutar('UPDATE tit_documentos SET estado = ?, comentario = ?, revisado_por = NULL, revisado_en = NOW() WHERE id = ?', [$estado, $comentario, $docId]);
    }

    /** Aviso por correo y en Notificaciones al pasante, a su asesor y a su coasesor. */
    private static function avisar(array $t, string $asunto, string $texto): void
    {
        $pr = $t['datos']['protocolo'] ?? [];
        $destinos = [[(string) ($t['alumno_email'] ?? ''), (string) ($t['datos']['datos']['nombre'] ?? $t['alumno_nombre'] ?? ''), 'titulacion/licenciatura/tramite/' . (int) $t['id'] . '?etapa=desarrollo']];
        foreach (['asesor', 'coasesor'] as $rol) {
            $correo = strtolower(trim((string) ($pr[$rol . '_correo'] ?? '')));
            if (filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                $destinos[] = [$correo, ['nombre' => (string) ($pr[$rol] ?? ''), 'grado' => $pr[$rol . '_grado'] ?? null, 'genero' => $pr[$rol . '_genero'] ?? null], 'titulacion/licenciatura/tramite/' . (int) $t['id'] . '?etapa=desarrollo'];
            }
        }
        $vistos = [];
        foreach ($destinos as [$correo, $nombre, $ruta]) {
            $correo = strtolower($correo);
            if ($correo === '' || isset($vistos[$correo])) {
                continue;
            }
            $vistos[$correo] = true;
            try {
                Correo::enviar($correo, $nombre, $asunto . ' · ' . $t['folio'], $texto, 'Ver el trámite', Correo::enlace($ruta), 'consejos', (int) $t['id']);
            } catch (Throwable $e) {
                error_log('Titulación: aviso de coasesoría no enviado: ' . $e->getMessage());
            }
        }
    }
}
