<?php
declare(strict_types=1);

namespace App\Modules\Titulacion;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Modules\Titulacion\Services\DocumentosGenerados;
use App\Modules\Titulacion\Services\Jurado;
use App\Modules\Titulacion\Services\SubdireccionFirma;
use InvalidArgumentException;
use Throwable;

/** Bandeja y validación para el personal del Departamento de Evaluación Profesional. */
final class GestionController extends TitulacionBase
{
    /** El personal consulta un trámite en pausa, pero no lo modifica: solo el pasante puede retomarlo. */
    private function noEnPausa(array $t): void
    {
        if ($t['estado'] === 'abandonado') {
            flash('error', 'Este trámite está en pausa: el pasante lo dejó. Se puede consultar, pero no modificar hasta que lo retome.');
            redirigir('titulacion/gestion/' . (int) $t['id']);
        }
    }

    private function soloPersonal(): void
    {
        if (!TitulacionAccess::esPersonal()) {
            $this->prohibido('Gestión de titulación');
        }
    }

    public function bandeja(): void
    {
        $this->privado();
        $this->soloPersonal();
        $filtros = [
            'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80),
            'estado' => array_key_exists((string) ($_GET['estado'] ?? ''), Catalogo::estadosTramite()) ? (string) $_GET['estado'] : '',
            'modalidad' => Catalogo::modalidad((string) ($_GET['modalidad'] ?? '')) ? (string) $_GET['modalidad'] : '',
            'pendientes' => !empty($_GET['pendientes']),
        ];
        $this->vista('gestion_bandeja', [
            'titulo' => 'Titulación · Validación de trámites',
            'filas' => TitulacionRepository::bandeja($filtros),
            'filtros' => $filtros,
            'resumen' => TitulacionRepository::resumenBandeja(),
            'modalidades' => Catalogo::modalidades(),
        ]);
    }

    public function ver(string $id): void
    {
        $this->privado();
        $t = $this->tramite($id, true);
        if (Flujo::tieneCoasesor($t) && Services\Coasesoria::solicitud((int) $t['id']) !== null) {
            Services\Coasesoria::sincronizar((int) $t['id']);   // respaldo: lo que pasó en los Consejos se refleja al abrirlo
            $t = $this->tramite($id, true);
        }
        [$flujo, $docs] = $this->evaluar($t);
        $this->vista('gestion_tramite', [
            'titulo' => 'Expediente ' . $t['folio'],
            't' => $t,
            'modalidad' => Catalogo::modalidad((string) $t['modalidad']),
            'flujo' => $flujo,
            'docs' => $docs,
            'eventos' => TitulacionRepository::eventos((int) $t['id'], false),
            'carreras' => Catalogo::carreras(),
            'sistemas' => Catalogo::sistemas(),
            'formatos' => Catalogo::formatos(),
        ]);
    }

    public function revisar(string $id, string $docId): void
    {
        $t = $this->tramite($id, true);
        $this->noEnPausa($t);
        $d = ctype_digit($docId) ? TitulacionRepository::documento((int) $docId) : null;
        if ($d === null || (int) $d['tramite_id'] !== (int) $t['id'] || $d['origen'] !== 'alumno' || in_array($d['estado'], ['reemplazado', 'borrador'], true)) {
            $this->noEncontrado();
        }
        $estado = $this->post('decision');
        $comentario = trim($this->post('comentario'));
        $volver = 'titulacion/gestion/' . $t['id'] . '#doc-' . $d['id'];
        if (!in_array($estado, ['aprobado', 'rechazado'], true)) {
            flash('error', 'Elige aprobar o devolver el documento.');
            redirigir($volver);
        }
        if ($estado === 'rechazado' && mb_strlen($comentario) < 5) {
            flash('error', 'Explica al pasante qué debe corregir (mínimo 5 caracteres).');
            redirigir($volver);
        }
        if (mb_strlen($comentario) > 900) {
            flash('error', 'El comentario excede 900 caracteres.');
            redirigir($volver);
        }
        if (!empty($d['pendiente_firmas'])) {
            flash('error', 'El documento aún espera la firma del asesor.');
            redirigir($volver);
        }
        if ($d['clave'] === Services\Coasesoria::CLAVE && (int) (Services\Coasesoria::estado((int) $t['id'])['documento_id'] ?? 0) === (int) $d['id']) {
            flash('error', 'Esta solicitud ya está en los H.H. Consejos: la resuelven ellos y su acuerdo se refleja aquí solo.');
            redirigir($volver);
        }
        $etapaDef = Catalogo::etapa((string) $t['modalidad'], $t['variante'] ?: null, (string) $d['etapa']);
        $defDoc = $etapaDef ? Catalogo::documentoDeEtapa($etapaDef, (string) $d['clave']) : null;
        if (($defDoc['validacion'] ?? '') === 'comision' && RevisionRepository::comisionConfigurada((string) ($t['datos']['datos']['carrera'] ?? ''))) {
            flash('error', 'Este documento lo valida la comisión de revisión de protocolos.');
            redirigir($volver);
        }
        $nombre = $this->nombreDocumento($t, (string) $d['etapa'], (string) $d['clave']);
        TitulacionRepository::revisarDocumento((int) $d['id'], $estado, $comentario !== '' ? $comentario : null, Auth::id());
        TitulacionRepository::evento(
            (int) $t['id'],
            Auth::id(),
            $estado === 'aprobado' ? 'validacion' : 'observacion',
            ($estado === 'aprobado' ? 'Formato correcto y legible: ' : 'Documento con observaciones: ') . $nombre . ($comentario !== '' ? ' — ' . $comentario : '')
        );
        if ($estado === 'aprobado' && $d['clave'] === 'solicitud_prorroga') {
            try {
                Services\Prorroga::aprobar($t, Auth::id());
            } catch (Throwable $e) {
                error_log('Titulación: no se generó el oficio de prórroga: ' . $e->getMessage());
            }
        }
        $tipoFirma = $estado === 'aprobado' && $defDoc ? SubdireccionFirma::tipoDeDocumento($defDoc) : null;
        if ($tipoFirma !== null) {
            $caja = DocumentosGenerados::caja($d, 'subdirector');
            if ($caja !== null) {
                SubdireccionFirma::solicitar($t, (int) $d['id'], $tipoFirma, (string) $defDoc['nombre'], $caja);
            }
        }
        Audit::record('titulacion::revisar', 'correcto', 'Documento ' . (int) $d['id'] . ' ' . $estado);
        if (!$t['responsable_id']) {
            Database::ejecutar('UPDATE tit_tramites SET responsable_id = ? WHERE id = ?', [Auth::id(), (int) $t['id']]);
        }
        if ($estado === 'rechazado') {
            self::avisarObservacion($t, $nombre, $comentario, 'titulacion/licenciatura/tramite/' . (int) $t['id'] . '?etapa=' . rawurlencode((string) $d['etapa']) . '#doc-' . rawurlencode((string) $d['clave']));
        }
        $this->sincronizar((int) $t['id']);
        flash('exito', $estado === 'aprobado' ? 'Documento validado.' : 'Documento devuelto al pasante con tus observaciones; le llegó un correo y una notificación de Traza FI.');
        redirigir($volver);
    }

    /**
     * Observación del personal de Titulación: llega al pasante por correo y como notificación de Traza FI, con la razón y el enlace
     * al paso; el pendiente sigue en su panel (y se le recuerda) hasta que lo subsane.
     */
    public static function avisarObservacion(array $t, string $que, string $razon, string $ruta): void
    {
        $nombre = (string) ($t['datos']['datos']['nombre'] ?? $t['alumno_nombre'] ?? '');
        try {
            Services\Correo::enviar((string) $t['alumno_email'], $nombre, 'Hay que corregir: ' . $que . ' · ' . $t['folio'],
                'El personal de Titulación revisó «' . $que . '» de tu trámite ' . $t['folio'] . ' y no lo aprobó por esta razón: «' . $razon . '». '
                . 'Qué hacer: abre el paso, atiende la observación y vuelve a enviarlo. Quedará en tus pendientes hasta que lo subsanes.',
                'Atender la observación', Services\Correo::enlace($ruta), 'observacion', (int) $t['id']);
        } catch (Throwable $e) {
            error_log('Titulación: no se avisó la observación: ' . $e->getMessage());
        }
    }

    /** Aviso al pasante de que su evaluación quedó aplazada y qué sigue. */
    private static function avisarAplazamiento(array $t): void
    {
        $nombre = (string) ($t['datos']['datos']['nombre'] ?? $t['alumno_nombre'] ?? '');
        $conTrabajo = ($t['tipo'] ?? '') === 'con_trabajo';
        try {
            Services\Correo::enviar((string) $t['alumno_email'], $nombre, 'Evaluación aplazada · ' . $t['folio'],
                'Titulación registró tu evaluación como aplazada. Tu trámite ' . $t['folio'] . ' sigue abierto: se conservan tus documentos validados y cotejados. '
                . ($conTrabajo
                    ? 'Qué hacer: abre tu trámite y elige la fecha de tu nuevo examen definitivo; tu sínodo anterior aparece como propuesta y puedes ajustarlo.'
                    : 'Titulación te citará de nuevo para la toma de protesta.'),
                'Abrir mi trámite', Services\Correo::enlace('titulacion/licenciatura/tramite/' . (int) $t['id']), 'aplazado', (int) $t['id']);
        } catch (Throwable $e) {
            error_log('Titulación: no se avisó el aplazamiento: ' . $e->getMessage());
        }
    }

    /** Segunda validación: el personal comparó el PDF con el original. No depende de la de formato y no estampa nada en el PDF. */
    public function cotejo(string $id, string $docId): void
    {
        $t = $this->tramite($id, true);
        $this->noEnPausa($t);
        $d = ctype_digit($docId) ? TitulacionRepository::documento((int) $docId) : null;
        if ($d === null || (int) $d['tramite_id'] !== (int) $t['id'] || $d['origen'] !== 'alumno' || !in_array($d['estado'], ['en_revision', 'aprobado'], true) || empty($d['ruta'])) {
            $this->noEncontrado();
        }
        $volver = 'titulacion/gestion/' . $t['id'] . '#doc-' . $d['id'];
        $etapa = Catalogo::etapa((string) $t['modalidad'], $t['variante'] ?: null, (string) $d['etapa']);
        $def = $etapa ? Catalogo::documentoDeEtapa($etapa, (string) $d['clave']) : null;
        if ($def === null || empty($def['cotejo'])) {
            flash('error', 'Este documento no requiere cotejo del original.');
            redirigir($volver);
        }
        if ($this->post('accion') === 'quitar') {
            if (isset(TitulacionRepository::hitos((int) $t['id'])['fecha'])) {
                flash('error', 'El examen o la toma de protesta ya tiene fecha: reabre primero esa etapa.');
                redirigir($volver);
            }
            TitulacionRepository::quitarCotejo((int) $d['id']);
            TitulacionRepository::evento((int) $t['id'], Auth::id(), 'cotejo', 'Cotejo retirado: ' . $def['nombre']);
            $this->sincronizar((int) $t['id']);
            flash('exito', 'Cotejo retirado.');
            redirigir($volver);
        }
        if (!empty($d['cotejo_en'])) {
            flash('error', 'Ese documento ya está cotejado.');
            redirigir($volver);
        }
        try {
            $hash = Services\Cotejo::huella($d);
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
            redirigir($volver);
        }
        TitulacionRepository::registrarCotejo((int) $d['id'], Auth::id(), $hash);
        \App\Core\FirmaAusencia::registrar('titulacion_cotejo', (int) $d['id'], Auth::id(), $hash);
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'cotejo', 'Cotejado con el original: ' . $def['nombre']);
        Audit::record('titulacion::cotejo', 'correcto', 'Documento ' . (int) $d['id']);
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Cotejo con el original registrado.');
        redirigir($volver);
    }

    private function nombreDocumento(array $t, string $etapa, string $clave): string
    {
        $e = Catalogo::etapa((string) $t['modalidad'], $t['variante'] ?: null, $etapa);
        $def = $e ? Catalogo::documentoDeEtapa($e, $clave) : null;
        return $def['nombre'] ?? $clave;
    }

    public function hito(string $id, string $etapaClave): void
    {
        $t = $this->tramite($id, true);
        $volver = 'titulacion/gestion/' . $t['id'] . '#etapa-' . $etapaClave;
        if ($t['estado'] !== 'abierto') {
            flash('error', 'El trámite ya no está abierto.');
            redirigir($volver);
        }
        [$flujo, $docs] = $this->evaluar($t);
        $etapa = null;
        foreach ($flujo['etapas'] as $e) {
            if ($e['clave'] === $etapaClave) {
                $etapa = $e;
            }
        }
        if ($etapa === null || !isset($etapa['personal'])) {
            $this->noEncontrado();
        }
        if ($etapa['situacion'] !== 'actual') {
            flash('error', 'Esa etapa no está en turno: debe estar al corriente la etapa anterior.');
            redirigir($volver);
        }
        if (!empty($etapa['agenda'])) {
            flash('error', 'Esta solicitud la envía el pasante al elegir fecha, hora y sínodo.');
            redirigir($volver);
        }
        if (!$etapa['propia_ok'] || !$etapa['docs_ok']) {
            flash('error', 'Antes de completar esta etapa, el pasante debe terminar su captura y todos sus documentos deben estar validados.');
            redirigir($volver);
        }
        if ($etapa['sin_cotejo']) {
            flash('error', Flujo::textoSinCotejo($etapa));
            redirigir($volver);
        }
        $entrada = $_POST['h'] ?? [];
        $entrada = is_array($entrada) ? $entrada : [];
        $datos = [];
        $errores = [];
        foreach ($etapa['personal']['campos'] ?? [] as $campo) {
            $bruto = $entrada[$campo['k']] ?? '';
            $valor = is_string($bruto) ? trim($bruto) : '';
            $valor = mb_substr($valor, 0, (int) ($campo['max'] ?? 1500));
            if (($campo['tipo'] ?? '') === 'select' && !array_key_exists($valor, $campo['opciones'] ?? [])) {
                $valor = '';
            }
            $error = Flujo::errorCampo($campo, $valor);
            if ($error !== null) {
                $errores[] = $error;
            }
            $datos[$campo['k']] = $valor;
        }
        $entrega = $etapa['personal']['entrega'] ?? null;
        if ($etapaClave === 'resultado' && ($datos['acta'] ?? '') !== '' && ($otro = Services\Actas::ocupada($t, (string) $datos['acta'], ($datos['resultado'] ?? '') === 'aplazado'))) {
            $errores[] = 'El acta ' . $datos['acta'] . ' ya está registrada para ' . $otro . '.';
        }
        if ($errores) {
            flash('error', implode(' ', array_slice($errores, 0, 3)));
            redirigir($volver);
        }
        if ($entrega !== null && !empty($entrega['asignacion'])) {
            try {
                Jurado::solicitar($t, $etapaClave, (string) $entrega['asignacion'], $datos, Auth::id());
            } catch (\RuntimeException $e) {
                flash('error', $e->getMessage());
                redirigir($volver);
            } catch (Throwable $e) {
                error_log('Titulación: no se pudo solicitar la asignación: ' . $e->getMessage());
                flash('error', 'No se pudo enviar la solicitud al Coordinador. Intenta de nuevo.');
                redirigir($volver);
            }
        }
        if ($entrega !== null && $entrega['clave'] === 'oficio_aprobacion_tema') {
            // Respaldo manual (licenciatura sin comité en la plataforma): mismo oficio y firmas que al aprobar el comité.
            $datos['observaciones'] = $datos['observaciones'] !== '' ? $datos['observaciones'] : Services\Oficios::observacionesAprobacion($t);
            try {
                Services\AprobacionTema::emitir($t, $datos['fecha'], $datos['observaciones'], Auth::id());
            } catch (Throwable $e) {
                error_log('Titulación: no se pudo emitir el oficio de aprobación: ' . $e->getMessage());
                flash('error', 'No se pudo generar el oficio. Intenta de nuevo.');
                redirigir($volver);
            }
        } elseif ($entrega !== null && !empty($entrega['oficio'])) {
            try {
                [$ruta, $caja] = DocumentosGenerados::guardarOficio($t, (string) $entrega['clave'], $datos);
            } catch (Throwable $e) {
                error_log('Titulación: no se pudo generar el oficio: ' . $e->getMessage());
                flash('error', 'No se pudo generar el oficio. Intenta de nuevo.');
                redirigir($volver);
            }
            $docId = TitulacionRepository::registrarDocumento((int) $t['id'], $etapaClave, $entrega['clave'], 'personal', 'aprobado', $ruta, $entrega['clave'] . '_' . $t['folio'] . '.pdf', Auth::id());
            SubdireccionFirma::solicitar($t, $docId, (string) $entrega['clave'], (string) $entrega['nombre'], $caja);
        }
        foreach ($etapa['personal']['extras'] ?? [] as $extra) {
            if (empty($extra['oficio'])) {
                continue;
            }
            try {
                [$rutaX, $cajaX] = DocumentosGenerados::guardarOficio($t, (string) $extra['clave'], $datos);
            } catch (Throwable $e) {
                error_log('Titulación: no se pudo generar el oficio ' . $extra['clave'] . ': ' . $e->getMessage());
                flash('error', 'No se pudo generar «' . $extra['nombre'] . '». Intenta de nuevo.');
                redirigir($volver);
            }
            $idX = TitulacionRepository::registrarDocumento((int) $t['id'], $etapaClave, $extra['clave'], 'personal', 'aprobado', $rutaX, $extra['clave'] . '_' . $t['folio'] . '.pdf', Auth::id());
            SubdireccionFirma::solicitar($t, $idX, (string) $extra['clave'], (string) $extra['nombre'], $cajaX);
        }
        if ($etapaClave === 'resultado' && ($datos['resultado'] ?? '') === 'aplazado') {
            // Aplazado no concluye el trámite: queda el acta y el trámite regresa a programar un nuevo examen.
            Services\Actas::registrar($t, (string) ($datos['acta'] ?? ''), true, (string) ($datos['fecha'] ?? ''));
            Services\Aplazamiento::registrar($t, $datos, Auth::id());
            Audit::record('titulacion::aplazado', 'correcto', 'Trámite ' . $t['id']);
            $this->sincronizar((int) $t['id']);
            self::avisarAplazamiento($t);
            flash('exito', 'Evaluación aplazada registrada. El trámite regresó a la programación de un nuevo examen; se conservan los documentos validados y cotejados.');
            redirigir('titulacion/gestion/' . $t['id']);
        }
        TitulacionRepository::guardarHito((int) $t['id'], $etapaClave, $datos, Auth::id());
        if ($etapaClave === 'resultado') {
            Services\Actas::registrar($t, (string) ($datos['acta'] ?? ''), ($datos['resultado'] ?? '') === 'aplazado', (string) ($datos['fecha'] ?? ''));
        }
        if ($etapaClave === 'resultado' && $t['tipo'] === 'con_trabajo' && ($datos['resultado'] ?? '') !== 'aplazado' && ($datos['fecha'] ?? '') !== '') {
            try {
                Services\Constancias::resultado($t, (string) $datos['fecha'], Auth::id());
            } catch (Throwable $e) {
                error_log('Titulación: no se generaron las constancias del resultado: ' . $e->getMessage());
            }
        }
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'hito', 'Etapa completada por el departamento: ' . ($etapa['personal']['titulo'] ?? $etapa['titulo']) . $this->resumenHito($datos, $etapa));
        Audit::record('titulacion::hito', 'correcto', 'Trámite ' . $t['id'] . ' · ' . $etapaClave);
        if (!$t['responsable_id']) {
            Database::ejecutar('UPDATE tit_tramites SET responsable_id = ? WHERE id = ?', [Auth::id(), (int) $t['id']]);
        }
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Etapa registrada.');
        redirigir('titulacion/gestion/' . $t['id']);
    }

    private function resumenHito(array $datos, array $etapa): string
    {
        $partes = [];
        foreach ($etapa['personal']['campos'] ?? [] as $c) {
            $v = (string) ($datos[$c['k']] ?? '');
            if ($v === '' || ($c['tipo'] ?? '') === 'area') {
                continue;
            }
            if (($c['tipo'] ?? '') === 'select') {
                $v = (string) ($c['opciones'][$v] ?? $v);
            }
            $partes[] = $c['label'] . ': ' . $v;
        }
        return $partes ? ' (' . implode('; ', $partes) . ')' : '';
    }

    public function reenviarCoordinador(string $id, string $asig): void
    {
        $t = $this->tramite($id, true);
        $this->noEnPausa($t);
        $ok = ctype_digit($asig) && (int) Database::valor('SELECT COUNT(*) FROM tit_asignaciones_jurado WHERE id = ? AND tramite_id = ?', [(int) $asig, (int) $t['id']]) > 0
            && Jurado::reenviarCoordinador((int) $asig);
        flash($ok ? 'exito' : 'error', $ok ? 'Se reenvió el correo al Coordinador con un enlace nuevo.' : 'No hay una solicitud pendiente.');
        redirigir('titulacion/gestion/' . $t['id']);
    }

    /** Expediente completo para auditoría: todos los PDF vigentes del trámite, en orden, con índice y huellas. */
    public function expediente(string $id): void
    {
        $t = $this->tramite($id, true);
        $base = rtrim((string) \App\Core\App::config('archivos.storage'), '/\\');
        $zip = new \ZipArchive();
        $tmp = tempnam(sys_get_temp_dir(), 'exp');
        if ($tmp === false || $zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            flash('error', 'No se pudo armar el expediente.');
            redirigir('titulacion/gestion/' . $t['id']);
        }
        $orden = array_flip(array_column(Catalogo::etapas((string) $t['modalidad'], $t['variante'] ?: null), 'clave'));
        $docs = array_values(array_filter(TitulacionRepository::documentosVigentes((int) $t['id']), static fn(array $d): bool => $d['estado'] !== 'borrador'));
        usort($docs, static fn(array $a, array $b): int => [$orden[$a['etapa']] ?? 99, (int) $a['id']] <=> [$orden[$b['etapa']] ?? 99, (int) $b['id']]);
        $indice = "Expediente de titulación {$t['folio']}\nGenerado el " . date('d/m/Y H:i') . "\n\n";
        $n = 0;
        $agregar = static function (string $ruta, string $nombre, string $detalle) use ($base, $zip, &$indice, &$n): void {
            $abs = realpath($base . '/' . $ruta);
            if ($abs === false || !is_file($abs) || !str_starts_with($abs, realpath($base) . DIRECTORY_SEPARATOR)) {
                return;
            }
            $n++;
            $archivo = sprintf('%02d_%s.pdf', $n, preg_replace('/[^A-Za-z0-9_-]+/', '_', $nombre));
            $zip->addFile($abs, $archivo);
            $indice .= $archivo . "\n  " . $detalle . "\n  SHA-256: " . hash_file('sha256', $abs) . "\n\n";
        };
        foreach ($docs as $d) {
            if (empty($d['ruta']) || $d['estado'] === 'no_aplica') {
                continue;
            }
            $detalle = 'Estado: ' . $d['estado'] . ' · subido ' . $d['creado_en'] . ' por ' . $d['subido_nombre']
                . ($d['revisor_nombre'] ? ' · validado por ' . $d['revisor_nombre'] : '')
                . ($d['subdir_en'] ? ' · firmado por la Subdirección el ' . $d['subdir_en'] . ' (' . $d['subdir_capacidad'] . ')' : '')
                . ($d['cotejo_en'] ? ' · original cotejado el ' . $d['cotejo_en'] : '');
            foreach (Services\FirmasExternas::pendientesDe((int) $d['id']) as $x) {
                $detalle .= ' · firma de ' . $x['rol'] . ' ' . $x['nombre'] . ' <' . $x['email'] . '>: ' . ($x['estado'] === 'firmada' ? 'firmada el ' . $x['firmada_en'] : 'pendiente');
            }
            $agregar((string) ($d['subdir_ruta'] ?: $d['ruta']), $d['etapa'] . '_' . $d['clave'], $detalle);
            if (!empty($d['cotejo_ruta'])) {
                $agregar((string) $d['cotejo_ruta'], $d['etapa'] . '_' . $d['clave'] . '_cotejo', 'Copia con sello de cotejo');
            }
        }
        foreach (RevisionRepository::rondasDeTramite((int) $t['id']) as $r) {
            if (!empty($r['dictamen_ruta'])) {
                $agregar((string) $r['dictamen_ruta'], 'dictamen_protocolo_ronda' . $r['numero'], 'Dictamen consolidado de la comisión · ' . ($r['dictaminado_en'] ?? ''));
            }
        }
        $zip->addFromString('00_indice.txt', $indice);
        $zip->close();
        Audit::record('titulacion::expediente', 'atendido', 'Trámite ' . $t['id']);
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);
        $this->enviarBytes($bytes, 'Expediente_' . $t['folio'] . '.zip', 'application/zip');
    }

    public function reabrir(string $id, string $etapaClave): void
    {
        $t = $this->tramite($id, true);
        $this->noEnPausa($t);
        $hitos = TitulacionRepository::hitos((int) $t['id']);
        if (!isset($hitos[$etapaClave])) {
            $this->noEncontrado();
        }
        TitulacionRepository::borrarHito((int) $t['id'], $etapaClave);
        $etapaDef = Catalogo::etapa((string) $t['modalidad'], $t['variante'] ?: null, $etapaClave);
        if (!empty($etapaDef['personal']['entrega']['asignacion'])) {
            Database::ejecutar("UPDATE tit_asignaciones_jurado SET estado = 'cancelada' WHERE tramite_id = ? AND etapa = ? AND estado = 'solicitada'", [(int) $t['id'], $etapaClave]);
        }
        if (!empty($etapaDef['agenda'])) {
            // Se libera el auditorio apartado: el pasante podrá elegir otra fecha.
            \App\Modules\Espacios\Agenda::cancelarExamen((int) $t['id'], (string) $etapaDef['agenda'], Auth::id());
        }
        foreach ($etapaDef['personal']['extras'] ?? [] as $x) {
            Database::ejecutar("UPDATE tit_firmas_subdireccion SET estado = 'cancelado' WHERE tramite_id = ? AND formato = ? AND estado = 'pendiente'", [(int) $t['id'], $x['clave']]);
        }
        if (!empty($etapaDef['personal']['entrega']['oficio'])) {
            Database::ejecutar("UPDATE tit_firmas_subdireccion SET estado = 'cancelado' WHERE tramite_id = ? AND formato = ? AND estado = 'pendiente'", [(int) $t['id'], $etapaDef['personal']['entrega']['clave']]);
        }
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'hito', 'Etapa reabierta por el departamento: ' . $etapaClave);
        Audit::record('titulacion::reabrir', 'correcto', 'Trámite ' . $t['id'] . ' · ' . $etapaClave);
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Etapa reabierta.');
        redirigir('titulacion/gestion/' . $t['id']);
    }

    /**
     * Aplica al trámite un cambio de asesor o la incorporación o baja del coasesor, ya autorizado por el Comité o los Consejos
     * (la solicitud del pasante solo genera el formato). Las constancias de director y codirector salen de estos datos.
     */
    public function profesor(string $id, string $rol): void
    {
        $t = $this->tramite($id, true);
        $this->noEnPausa($t);
        if (!in_array($rol, ['asesor', 'coasesor'], true) || $t['tipo'] !== 'con_trabajo') {
            $this->noEncontrado();
        }
        $nombre = mb_substr(trim($this->post('nombre')), 0, 160);
        $correo = strtolower(mb_substr(trim($this->post('correo')), 0, 120));
        $grado = mb_substr(trim($this->post('grado')), 0, 30);
        $genero = in_array($this->post('genero'), ['masculino', 'femenino'], true) ? $this->post('genero') : '';
        $quitar = $rol === 'coasesor' && $nombre === '';
        if (!$quitar && ($nombre === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL) || $grado === '' || $genero === '')) {
            flash('error', 'Captura nombre, correo válido, grado y género de la persona.');
            redirigir('titulacion/gestion/' . $t['id']);
        }
        $datos = $t['datos'];
        $antes = trim((string) ($datos['protocolo'][$rol] ?? ''));
        foreach ([$rol, $rol . '_correo', $rol . '_grado', $rol . '_genero'] as $k) {
            $datos['protocolo'][$k] = '';
        }
        if (!$quitar) {
            $datos['protocolo'][$rol] = $nombre;
            $datos['protocolo'][$rol . '_correo'] = $correo;
            $datos['protocolo'][$rol . '_grado'] = $grado;
            $datos['protocolo'][$rol . '_genero'] = $genero;
        }
        $datos['cambios_profesor'][] = ['rol' => $rol, 'antes' => $antes, 'despues' => $quitar ? '' : $nombre, 'fecha' => date('Y-m-d H:i'), 'por' => Auth::id()];
        TitulacionRepository::guardarDatos((int) $t['id'], $datos);
        $detalle = ($rol === 'asesor' ? 'Cambio de asesor' : ($quitar ? 'Baja del coasesor' : 'Coasesor')) . ': ' . ($antes !== '' ? $antes : '—') . ' → ' . ($quitar ? '—' : $nombre);
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'hito', $detalle . ' (registrado por el departamento).', true);
        Audit::record('titulacion::profesor', 'correcto', 'Trámite ' . $t['id'] . ' · ' . $detalle);
        $texto = 'Se registró: ' . $detalle . '.';
        // Si el resultado ya se registró, las constancias de director y codirector se rehacen con la persona correcta.
        $res = TitulacionRepository::hitos((int) $t['id'])['resultado']['datos'] ?? null;
        if ($res && ($res['resultado'] ?? '') !== 'aplazado' && ($res['fecha'] ?? '') !== '') {
            try {
                $t = TitulacionRepository::obtener((int) $t['id']) ?? $t;
                if ($quitar) {
                    foreach (Database::todas("SELECT * FROM tit_constancias WHERE tramite_id = ? AND rol = 'codirector'", [(int) $t['id']]) as $c) {
                        Services\Constancias::anular($c);
                    }
                }
                Services\Constancias::resultado($t, (string) $res['fecha'], Auth::id());
                $texto .= ' Las constancias de director y codirector se actualizaron y vuelven a firma.';
            } catch (Throwable $e) {
                error_log('Titulación: no se rehicieron las constancias tras el cambio de profesor: ' . $e->getMessage());
                $texto .= ' No se pudieron rehacer las constancias; avisa a un administrador.';
            }
        }
        flash('exito', $texto);
        redirigir('titulacion/gestion/' . $t['id']);
    }

    public function mensaje(string $id): void
    {
        $t = $this->tramite($id, true);
        $texto = trim($this->post('mensaje'));
        $visible = $this->post('visible') === '1';
        if ($texto === '' || mb_strlen($texto) > 480) {
            flash('error', 'Escribe un mensaje de hasta 480 caracteres.');
            redirigir('titulacion/gestion/' . $t['id']);
        }
        TitulacionRepository::evento((int) $t['id'], Auth::id(), $visible ? 'mensaje' : 'nota', $texto, $visible);
        if ($visible) {
            $id = Services\Mensajes::enviar((int) $t['id'], null, Auth::id(), (string) (Auth::usuario()['nombre'] ?? 'Titulación') . ' · Evaluación Profesional', 'Mensaje del Departamento de Evaluación Profesional', $texto);
            Services\Correo::enviar((string) $t['alumno_email'], (string) ($t['datos']['datos']['nombre'] ?? $t['alumno_nombre']), 'Nuevo mensaje de Titulación · ' . $t['folio'],
                'Tienes un mensaje nuevo del Departamento de Evaluación Profesional en tus Notificaciones.', 'Leer el mensaje', Services\Correo::enlace('notificaciones/' . $id), 'mensaje', (int) $t['id'], false);
        }
        flash('exito', $visible ? 'Mensaje enviado al pasante.' : 'Nota interna guardada.');
        redirigir('titulacion/gestion/' . $t['id']);
    }

    public function tomar(string $id): void
    {
        $t = $this->tramite($id, true);
        Database::ejecutar('UPDATE tit_tramites SET responsable_id = ? WHERE id = ?', [Auth::id(), (int) $t['id']]);
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'asignacion', 'Trámite asignado a ' . (Auth::usuario()['nombre'] ?? 'personal'), false);
        redirigir('titulacion/gestion/' . $t['id']);
    }
}
