<?php
declare(strict_types=1);

namespace App\Modules\Posgrado;

use App\Core\Audit;
use App\Core\Auth;
use App\Modules\Posgrado\Services\Aviso;
use App\Modules\Posgrado\Services\Firmas;
use App\Modules\Posgrado\Services\Formatos;
use App\Modules\Titulacion\Services\ReglasExamen;
use Throwable;

/** Bandeja y validación para la Auxiliar de Estudios Avanzados (Coordinación de Estudios Avanzados). */
final class GestionController extends PosgradoBase
{
    public function bandeja(): void
    {
        $this->privado();
        $this->soloPersonal();
        $filtros = [
            'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80),
            'estado' => array_key_exists((string) ($_GET['estado'] ?? ''), Catalogo::estados()) ? (string) $_GET['estado'] : '',
            // -1 = todos; 0 = examen previo.
            'momento' => isset($_GET['momento']) && $_GET['momento'] !== '' && in_array((int) $_GET['momento'], [0, 1, 2, 3, 4], true) ? (int) $_GET['momento'] : -1,
            'nivel' => array_key_exists((string) ($_GET['nivel'] ?? ''), Catalogo::niveles()) ? (string) $_GET['nivel'] : '',
            'pendientes' => !empty($_GET['pendientes']),
        ];
        $this->vista('gestion_bandeja', [
            'titulo' => 'Posgrado: validar trámites',
            'filas' => PosgradoRepository::bandeja($filtros),
            'filtros' => $filtros,
            'resumen' => PosgradoRepository::resumen(),
        ]);
    }

    /** Seguimiento de todos los trámites de grado con semáforo, para detectar a quién se le atoró (solo consulta). */
    public function seguimiento(): void
    {
        $this->privado();
        $this->soloPersonal();
        $ver = in_array($_GET['ver'] ?? '', ['pausa', 'concluidos'], true) ? (string) $_GET['ver'] : 'curso';
        $todas = Services\Rezagos::filas(match ($ver) { 'pausa' => 'abandonado', 'concluidos' => 'concluido', default => 'abierto' });
        $sem = in_array($_GET['sem'] ?? '', ['rojo', 'ambar', 'verde'], true) ? (string) $_GET['sem'] : '';
        $nivel = array_key_exists((string) ($_GET['nivel'] ?? ''), Catalogo::niveles()) ? (string) $_GET['nivel'] : '';
        $q = mb_strtolower(mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80));
        $filas = array_values(array_filter($todas, static fn(array $f): bool => ($sem === '' || $f['semaforo'] === $sem)
            && ($nivel === '' || $f['nivel'] === $nivel)
            && ($q === '' || str_contains(mb_strtolower($f['folio'] . ' ' . $f['nombre'] . ' ' . $f['programa'] . ' ' . $f['director']), $q))));
        $this->vista('gestion_seguimiento', [
            'titulo' => 'Obtención de grado · Seguimiento y rezagos',
            'filas' => $filas, 'resumen' => Services\Rezagos::resumen($todas), 'umbrales' => Services\Rezagos::umbrales(),
            'ver' => $ver, 'sem' => $sem, 'nivel' => $nivel, 'q' => (string) ($_GET['q'] ?? ''),
            'momentos' => Catalogo::momentos(), 'niveles' => Catalogo::niveles(),
        ]);
    }

    public function ver(string $id): void
    {
        $this->privado();
        $t = $this->tramite($id, true);
        [$ev] = $this->evaluar($t);
        $hoy = new \DateTimeImmutable('today');
        $this->vista('gestion_tramite', [
            'titulo' => 'Expediente de grado ' . $t['folio'],
            't' => $t,
            'ev' => $ev,
            'recordatorios' => Services\Recordatorios::pendientes($t, $ev, 'personal'),
            'previoMinima' => $ev['previo']['fechaMinima'] !== '' ? $ev['previo']['fechaMinima'] : \App\Modules\Titulacion\Services\Calendario::agregarHabiles($hoy, Catalogo::PREVIO_DIAS_MINIMOS)->format('Y-m-d'),
            'eventos' => PosgradoRepository::eventos((int) $t['id'], false),
        ]);
    }

    private function volver(array $t, string $ancla = ''): string
    {
        return 'posgrado/gestion/' . (int) $t['id'] . ($ancla !== '' ? '#' . $ancla : '');
    }

    private function abierto(array $t): void
    {
        if ($t['estado'] !== 'abierto') {
            flash('error', 'El trámite ya no está abierto.');
            redirigir($this->volver($t));
        }
    }

    /**
     * Revisa la vigencia de la firma UAEMéx (FISE) de cada sinodal del definitivo a la fecha del examen y avisa con urgencia a
     * quien no la tenga vigente (Perfil\FirmaUaemex). Queda en la bitácora del personal y se avisa al director, que es quien
     * debe verificarlo según la guía de la Coordinación. @return string[] textos para el personal
     */
    private static function revisarFise(array $t, string $fecha): array
    {
        try {
            $vb = [];
            foreach (Firmas::estado((int) $t['id'])['visto_bueno']['firmas'] ?? [] as $f) {
                $vb[strtolower((string) $f['email'])] = is_array($f['respuestas']) ? ($f['respuestas']['vigencia'] ?? null) : null;
            }
            $personas = [];
            foreach ($t['datos']['sinodo']['miembros'] ?? [] as $m) {
                $correo = strtolower(trim((string) ($m['correo'] ?? '')));
                if ($correo !== '') {
                    $personas[] = ['nombre' => (string) ($m['nombre'] ?? ''), 'email' => $correo, 'vigencia' => $vb[$correo] ?? null];
                }
            }
            $alumno = trim((string) ($t['datos']['interesado']['nombre'] ?? $t['alumno_nombre'] ?? ''));
            $fuera = \App\Modules\Perfil\FirmaUaemex::revisarParaExamen($personas, $fecha, $alumno, 'examen de grado (definitivo)');
        } catch (Throwable $e) {
            error_log('Posgrado: no se revisó la vigencia FISE: ' . $e->getMessage());
            return [];
        }
        $textos = array_map([\App\Modules\Perfil\FirmaUaemex::class, 'textoNoVigente'], $fuera);
        if ($textos) {
            PosgradoRepository::evento((int) $t['id'], Auth::id(), 'fise', 'Vigencia de la firma UAEMéx al programar: ' . implode(' ', $textos), false);
            Aviso::direccion($t, 'Firma UAEMéx de su sínodo por renovar · ' . $t['folio'], 'Al programar el examen definitivo del ' . Flujo::fechaLarga($fecha) . ' se detectó que estos integrantes del sínodo no tienen su firma electrónica UAEMéx vigente a esa fecha. Ya recibieron un aviso urgente; como director(a), le pedimos dar seguimiento: ' . implode(' ', $textos));
        }
        return $textos;
    }

    /** Nombre legible de un documento por su clave. */
    public static function nombreDocumento(string $clave): string
    {
        return Catalogo::nombreDocumento($clave);
    }

    // ------------------------------------------------------------------ examen previo

    /**
     * Programa el examen previo. Exige el total de requisitos validados, la solicitud del director y el visto bueno de todo el
     * sínodo, sin respuestas «No», y al menos 10 días hábiles entre la recepción total y la fecha; no hay salvedades. Al programar se emiten las invitaciones y el acuse, que quedan en firma de la
     * Coordinación; al firmarlos, cada sinodal recibe su invitación para acusar de recibido en línea.
     */
    public function previoProgramar(string $id): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $volver = $this->volver($t, 'momento-0');
        [$ev] = $this->evaluar($t);
        $pv = $ev['previo'];
        if ($pv['hecho'] || !$pv['propuestaEnviada']) {
            flash('error', $pv['hecho'] ? 'El examen previo ya quedó registrado.' : 'Primero el egresado o su director deben enviar a firma la propuesta del previo.');
            redirigir($volver);
        }
        $fecha = self::linea($_POST['fecha'] ?? '', 10);
        $hora = self::linea($_POST['hora'] ?? '', 5);
        $modalidad = in_array($_POST['modalidad'] ?? '', ['presencial', 'en_linea'], true) ? (string) $_POST['modalidad'] : 'presencial';
        // La propuesta que ya se envió o programó en línea se conserva aunque después se retire la opción.
        if ($modalidad === 'en_linea' && !ReglasExamen::enLinea('posgrado', 'previo', (int) $t['id']) && !in_array('en_linea', [$t['datos']['previo']['modalidad'] ?? '', $pv['prog']['modalidad'] ?? ''], true)) {
            flash('error', ReglasExamen::errorEnLinea('posgrado') . ' Se habilita en «Periodo y modalidad de exámenes».');
            redirigir($volver);
        }
        $lugar = $modalidad === 'presencial' ? self::linea($_POST['lugar'] ?? '', 200) : '';
        $plataforma = $modalidad === 'en_linea' ? self::linea($_POST['plataforma'] ?? '', 80) : '';
        if (!self::fechaValida($fecha) || $fecha < date('Y-m-d') || !self::horaValida($hora) || ($modalidad === 'presencial' ? $lugar === '' : $plataforma === '')) {
            flash('error', 'Indica fecha (hoy o posterior), hora y ' . ($modalidad === 'presencial' ? 'lugar' : 'plataforma') . ' del examen previo.');
            redirigir($volver);
        }
        $faltas = [];
        if (!$pv['requisitosOk']) {
            $faltas[] = 'faltan requisitos del previo por validar';
        }
        if (!$pv['firmasOk']) {
            $faltas[] = 'aún no firman el director y todo el sínodo';
        }
        foreach ($pv['respuestasNo'] as $r) {
            $faltas[] = $r['nombre'] . ' contestó «No» (' . implode(', ', $r['preguntas']) . ')';
        }
        $minima = $pv['fechaMinima'] !== '' ? $pv['fechaMinima'] : \App\Modules\Titulacion\Services\Calendario::agregarHabiles(new \DateTimeImmutable('today'), Catalogo::PREVIO_DIAS_MINIMOS)->format('Y-m-d');
        if ($fecha < $minima) {
            $faltas[] = 'la fecha queda a menos de ' . Catalogo::PREVIO_DIAS_MINIMOS . ' días hábiles de la validación de los requisitos (mínimo: ' . Flujo::fechaLarga($minima) . ')';
        }
        if ($faltas) {
            flash('error', 'No se puede programar: ' . implode('; ', array_slice($faltas, 0, 4)) . '.');
            redirigir($volver);
        }
        $reprograma = $pv['programado'];
        PosgradoRepository::guardarHito((int) $t['id'], 'programacion_previo', ['fecha' => $fecha, 'hora' => $hora, 'modalidad' => $modalidad, 'lugar' => $lugar, 'plataforma' => $plataforma], Auth::id());
        PosgradoRepository::borrarHito((int) $t['id'], 'acuse_previo_cierre');
        PosgradoRepository::asignarResponsable((int) $t['id'], Auth::id());
        $donde = $modalidad === 'en_linea' ? 'en línea (' . $plataforma . ')' : 'en ' . $lugar;
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'programacion', ($reprograma ? 'Examen previo reprogramado' : 'Examen previo programado') . ' para el ' . Flujo::fechaLarga($fecha) . ' a las ' . $hora . ' horas, ' . $donde . '.');
        Audit::record('posgrado::programacion_previo', 'correcto', 'Trámite ' . (int) $t['id']);
        $t = PosgradoRepository::obtener((int) $t['id']);
        $ok = $this->emitirClave($t, 'invitaciones_previo') && $this->emitirClave($t, 'acuse_previo');
        $t = $this->sincronizar((int) $t['id']);
        $texto = 'La Auxiliar de Estudios Avanzados ' . ($reprograma ? 'reprogramó' : 'programó') . ' el examen previo para el ' . Flujo::fechaLarga($fecha) . ' a las ' . $hora . ' horas, ' . $donde
            . '. La Coordinación firmará los oficios de invitación y cada integrante del sínodo recibirá el suyo por correo para acusar de recibido en línea. El egresado entrega a cada uno su tesis; los acuses deben quedar al menos ' . Catalogo::PREVIO_ACUSE_DIAS_ANTES . ' días antes del examen.'
            . ($modalidad === 'en_linea' ? ' Por ser en línea, el director programa la reunión en la plataforma y la envía al sínodo, graba el examen en una USB y entrega el reporte final de observaciones firmado por el sínodo a más tardar ' . Catalogo::PREVIO_REPORTE_DIAS . ' días hábiles después.' : '')
            . ' Trámite ' . $t['folio'] . '.';
        Aviso::egresado($t, 'Tu examen previo está programado', $texto);
        Aviso::direccion($t, 'Examen previo programado · ' . $t['folio'], $texto);
        Aviso::coordinacion('Por firmar: invitaciones al examen previo · ' . $t['folio'], 'La Auxiliar de Estudios Avanzados emitió los oficios de invitación y el acuse del examen previo del trámite ' . $t['folio'] . '. Esperan su firma en «Posgrado: firmas» o en «Firmas → Por firmar».');
        flash($ok ? 'exito' : 'error', $ok ? 'Examen previo programado. Las invitaciones y el acuse quedaron en firma de la Coordinación.' : 'Se programó el examen previo, pero no se pudieron emitir las invitaciones; emítelas de nuevo.');
        redirigir($volver);
    }

    /** Devuelve la propuesta del previo (p. ej. por un «No» en el visto bueno): se cancelan la solicitud, el visto bueno y sus firmas. */
    public function previoDevolver(string $id): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $volver = $this->volver($t, 'momento-0');
        [$ev] = $this->evaluar($t);
        $comentario = trim((string) preg_replace('/\s+/u', ' ', $this->post('comentario')));
        if ($ev['previo']['programado'] || !$ev['previo']['propuestaEnviada']) {
            flash('error', 'No hay una propuesta del previo en firma que devolver.');
            redirigir($volver);
        }
        if (mb_strlen($comentario) < 10) {
            flash('error', 'Explica qué deben ajustar (mínimo 10 caracteres).');
            redirigir($volver);
        }
        foreach (['solicitud_previo', 'vb_previo'] as $doc) {
            Firmas::cancelarDocumento((int) $t['id'], $doc, Auth::id(), 'La Auxiliar de Estudios Avanzados devolvió la propuesta del examen previo');
        }
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'observacion', 'Propuesta del examen previo devuelta: ' . mb_substr($comentario, 0, 400));
        Audit::record('posgrado::devolver_previo', 'correcto', 'Trámite ' . (int) $t['id']);
        $t = $this->sincronizar((int) $t['id']);
        $texto = "La Auxiliar de Estudios Avanzados devolvió la propuesta del examen previo con esta observación:\n\n" . $comentario . "\n\nAjústenla y envíenla de nuevo a firma en el trámite " . $t['folio'] . '.';
        Aviso::egresado($t, 'Ajusta la propuesta de tu examen previo', $texto);
        Aviso::direccion($t, 'Propuesta del examen previo devuelta · ' . $t['folio'], $texto);
        flash('exito', 'Propuesta devuelta; se cancelaron sus firmas.');
        redirigir($volver);
    }

    /** Cierra las invitaciones del previo sin todos los acuses, con justificación escrita en la bitácora. */
    public function previoCerrarAcuse(string $id): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $volver = $this->volver($t, 'momento-0');
        [$ev] = $this->evaluar($t);
        $justificacion = trim((string) preg_replace('/\s+/u', ' ', $this->post('justificacion')));
        if (!$ev['previo']['invitacionesFirmadas'] || $ev['previo']['acusesOk']) {
            flash('error', 'Se cierra después de que la Coordinación firme las invitaciones y mientras falten acuses.');
            redirigir($volver);
        }
        if (mb_strlen($justificacion) < 15) {
            flash('error', 'Escribe la justificación para cerrar sin todos los acuses (mínimo 15 caracteres).');
            redirigir($volver);
        }
        PosgradoRepository::guardarHito((int) $t['id'], 'acuse_previo_cierre', ['justificacion' => mb_substr($justificacion, 0, 900)], Auth::id());
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'justificacion', 'Invitaciones del examen previo cerradas sin todos los acuses. Justificación: ' . $justificacion, false);
        Audit::record('posgrado::cerrar_acuse_previo', 'correcto', 'Trámite ' . (int) $t['id']);
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Invitaciones del previo cerradas.');
        redirigir($volver);
    }

    /**
     * Registra que el examen previo se realizó (fecha y revisión del Libro de Exámenes Previos). Su fecha queda como la del
     * previo en los datos del interesado (va en el voto aprobatorio) y el trámite pasa al examen definitivo.
     */
    public function previoResultado(string $id): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $volver = $this->volver($t, 'momento-0');
        [$ev] = $this->evaluar($t);
        $pv = $ev['previo'];
        $fecha = self::linea($_POST['fecha'] ?? '', 10);
        $externo = $this->post('externo') === '1';
        $justificacion = trim((string) preg_replace('/\s+/u', ' ', $this->post('justificacion')));
        if ($pv['hecho'] || (!$externo && !$pv['programado']) || ($externo && $pv['programado'])) {
            flash('error', $pv['hecho'] ? 'El examen previo ya quedó registrado.' : ($externo ? 'Ese previo ya está programado en la plataforma: regístralo ahí.' : 'Primero programa el examen previo.'));
            redirigir($volver);
        }
        if ($externo && (!$pv['requisitosOk'] || $this->post('expediente') !== '1' || mb_strlen($justificacion) < 15)) {
            flash('error', !$pv['requisitosOk'] ? 'Primero valida los requisitos del examen previo que subió el egresado.'
                : 'Confirma que tienes el oficio del director y el visto bueno firmado, y anota de dónde consta el examen (mínimo 15 caracteres).');
            redirigir($volver);
        }
        if (!$externo && !$pv['acusesOk']) {
            flash('error', 'Faltan acuses de recibido del sínodo (o cerrarlos con justificación).');
            redirigir($volver);
        }
        if (!self::fechaValida($fecha) || $fecha > date('Y-m-d')) {
            flash('error', 'Indica la fecha en que se realizó el examen previo (hoy o anterior).');
            redirigir($volver);
        }
        if ($this->post('libro') !== '1') {
            flash('error', 'Confirma que revisaste el llenado del Libro de Exámenes Previos.');
            redirigir($volver);
        }
        if (!$externo && $pv['enLinea'] && !$pv['reporteOk']) {
            flash('error', 'Por ser en línea, primero valida el reporte final de observaciones firmado por el sínodo.');
            redirigir($volver);
        }
        $obs = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $this->post('observaciones'))), 0, 900);
        PosgradoRepository::guardarHito((int) $t['id'], 'resultado_previo', ['fecha' => $fecha, 'libro' => 1, 'observaciones' => $obs]
            + ($externo ? ['externo' => 1, 'justificacion' => mb_substr($justificacion, 0, 900)] : []), Auth::id());
        if ($externo) {
            PosgradoRepository::evento((int) $t['id'], Auth::id(), 'justificacion', 'Examen previo presentado antes de Traza FI, registrado por la Auxiliar de Estudios Avanzados. ' . $justificacion, false);
        }
        $datos = $t['datos'];
        $datos['interesado']['fecha_previo'] = $fecha;
        PosgradoRepository::guardarDatos((int) $t['id'], $datos);
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'resultado', 'Examen previo realizado el ' . Flujo::fechaLarga($fecha) . '; la Auxiliar de Estudios Avanzados revisó el Libro de Exámenes Previos. Sigue el examen definitivo.');
        Audit::record('posgrado::resultado_previo', 'correcto', 'Trámite ' . (int) $t['id']);
        Firmas::sincronizarDatos((int) $t['id'], Auth::id());
        $t = $this->sincronizar((int) $t['id']);
        $texto = 'Quedó registrado el examen previo del ' . Flujo::fechaLarga($fecha) . '. Atiende las observaciones del sínodo con tu director; después reúne los requisitos de tu examen definitivo (momento 1): tu director firmará en línea el voto aprobatorio. Trámite ' . $t['folio'] . '.';
        Aviso::egresado($t, 'Examen previo registrado: sigue tu examen definitivo', $texto);
        Aviso::direccion($t, 'Examen previo registrado · ' . $t['folio'], $texto);
        flash('exito', 'Examen previo registrado. El trámite pasó a los requisitos del examen definitivo.');
        redirigir($this->volver($t, 'momento-1'));
    }

    // ------------------------------------------------------------------ documentos

    /** Relación de pago de sinodales (EXREC001) para imprimir y recabar firmas. */
    public function pagoSinodales(string $id): void
    {
        $t = $this->tramite($id, true);
        try {
            $bytes = Services\Formatos::pagoSinodales($t, PosgradoRepository::hitos((int) $t['id']),
                self::linea($_GET['folio'] ?? '', 10), (string) (Auth::usuario()['nombre'] ?? ''));
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
            redirigir($this->volver($t, 'momento-3'));
        }
        Audit::record('posgrado::pago', 'atendido', 'Trámite ' . (int) $t['id']);
        $this->privado();
        header('Content-Type: application/pdf');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="Pago_sinodales_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $t['folio']) . '.pdf"');
        echo $bytes;
        exit;
    }

    public function revisar(string $id, string $docId): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $d = ctype_digit($docId) && strlen($docId) < 19 ? PosgradoRepository::documento((int) $docId) : null;
        if ($d === null || (int) $d['tramite_id'] !== (int) $t['id'] || $d['tipo'] !== 'pdf' || $d['estado'] === 'reemplazado') {
            $this->noEncontrado();
        }
        $decision = $this->post('decision');
        $comentario = trim((string) preg_replace('/\r\n?/', "\n", $this->post('comentario')));
        $volver = $this->volver($t, 'doc-' . $d['clave']);
        if ($d['estado'] === 'borrador') {
            $this->noEncontrado();
        }
        if (!in_array($decision, ['validado', 'devuelto', 'cotejado', 'quitar_cotejo'], true)) {
            flash('error', 'Elige validar, cotejar o devolver el documento.');
            redirigir($volver);
        }
        if (in_array($decision, ['cotejado', 'quitar_cotejo'], true)
            && (empty(Catalogo::requisitos()[$d['clave']]['cotejo']) || !in_array($d['estado'], ['subido', 'validado'], true))) {
            flash('error', 'Ese documento no se puede cotejar: no lleva cotejo o se devolvió y falta que suban el corregido.');
            redirigir($volver);
        }
        if ($decision === 'validado' && $d['clave'] === 'acta_nacimiento' && $this->post('qr') !== '1') {
            flash('error', 'Confirma que el acta de nacimiento tiene código QR; si no lo tiene, devuélvela.');
            redirigir($volver);
        }
        if ($decision === 'devuelto' && mb_strlen($comentario) < 5) {
            flash('error', 'Explica al egresado qué debe corregir (mínimo 5 caracteres).');
            redirigir($volver);
        }
        if (mb_strlen($comentario) > 900) {
            flash('error', 'La observación excede 900 caracteres.');
            redirigir($volver);
        }
        $hitos = PosgradoRepository::hitos((int) $t['id']);
        if (isset(Catalogo::requisitos()[$d['clave']]) && isset($hitos['cotejo']) && !str_starts_with(Catalogo::requisitos()[$d['clave']]['aplica'], 'art53')) {
            flash('error', 'Los requisitos ya se cotejaron; no se pueden cambiar.');
            redirigir($volver);
        }
        $nombre = self::nombreDocumento((string) $d['clave']);
        if ($decision === 'cotejado') {
            PosgradoRepository::cotejarDocumento((int) $d['id'], Auth::id());
            PosgradoRepository::asignarResponsable((int) $t['id'], Auth::id());
            PosgradoRepository::evento((int) $t['id'], Auth::id(), 'cotejo', 'Documento cotejado con su original: ' . $nombre);
            Audit::record('posgrado::cotejar', 'correcto', 'Documento ' . (int) $d['id']);
            $this->sincronizar((int) $t['id']);
            flash('exito', 'Cotejo del documento registrado.');
            redirigir($volver);
        }
        if ($decision === 'quitar_cotejo') {
            PosgradoRepository::quitarCotejo((int) $d['id']);
            PosgradoRepository::evento((int) $t['id'], Auth::id(), 'cotejo', 'Cotejo retirado: ' . $nombre);
            Audit::record('posgrado::cotejar', 'correcto', 'Documento ' . (int) $d['id'] . ' retirado');
            $this->sincronizar((int) $t['id']);
            flash('exito', 'Cotejo retirado.');
            redirigir($volver);
        }
        PosgradoRepository::revisarDocumento((int) $d['id'], $decision, $comentario !== '' ? mb_substr($comentario, 0, 900) : null, Auth::id());
        PosgradoRepository::asignarResponsable((int) $t['id'], Auth::id());
        PosgradoRepository::evento((int) $t['id'], Auth::id(), $decision === 'validado' ? 'validacion' : 'observacion',
            ($decision === 'validado' ? 'Formato correcto y legible: ' : 'Documento devuelto con observaciones: ') . $nombre . ($comentario !== '' ? ' — ' . $comentario : ''));
        Audit::record('posgrado::revisar', 'correcto', 'Documento ' . (int) $d['id'] . ' ' . $decision);
        $t = $this->sincronizar((int) $t['id']);
        Aviso::egresado($t, $decision === 'validado' ? 'Documento validado: ' . $nombre : 'Corrige tu documento: ' . $nombre,
            $decision === 'validado'
                ? 'La Auxiliar de Estudios Avanzados validó «' . $nombre . '» en tu trámite de evaluación de grado ' . $t['folio'] . '.'
                : 'La Auxiliar de Estudios Avanzados te devolvió «' . $nombre . "» con esta observación:\n\n" . $comentario . "\n\n" . 'Corrígelo, súbelo de nuevo en tu trámite ' . $t['folio'] . ' y pulsa «Enviar a validación».',
            $decision === 'devuelto');
        flash('exito', $decision === 'validado' ? 'Documento validado.' : 'Documento devuelto al egresado con tu observación.');
        redirigir($volver);
    }

    /** Marca o desmarca una entrega en físico (USB, fotografías, resumen, formato de revisión). */
    public function fisico(string $id, string $clave): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $req = Catalogo::requisitos()[$clave] ?? null;
        if ($req === null || $req['tipo'] !== 'fisico') {
            $this->noEncontrado();
        }
        $volver = $this->volver($t, 'req-' . $clave);
        if (isset(PosgradoRepository::hitos((int) $t['id'])['cotejo'])) {
            flash('error', 'Los requisitos ya se cotejaron; no se pueden cambiar.');
            redirigir($volver);
        }
        if ($this->post('accion') === 'quitar') {
            PosgradoRepository::retirarDocumento((int) $t['id'], $clave);
            PosgradoRepository::evento((int) $t['id'], Auth::id(), 'fisico', 'Entrega en físico desmarcada: ' . $req['nombre'], false);
        } else {
            PosgradoRepository::registrarDocumento((int) $t['id'], $clave, 'fisico', 'recibido', null, null, null, Auth::id());
            PosgradoRepository::evento((int) $t['id'], Auth::id(), 'fisico', 'Recibido en físico: ' . $req['nombre']);
        }
        PosgradoRepository::asignarResponsable((int) $t['id'], Auth::id());
        Audit::record('posgrado::fisico', 'correcto', 'Trámite ' . (int) $t['id'] . ' · ' . $clave);
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Listo.');
        redirigir($volver);
    }

    // ------------------------------------------------------------------- hitos

    /** Cotejo de originales: cierra el primer momento y emite el oficio de cotejo dirigido al director. */
    public function cotejo(string $id): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $volver = $this->volver($t, 'momento-1');
        [$ev] = $this->evaluar($t);
        if (isset($ev['hitos']['cotejo'])) {
            flash('error', 'El cotejo ya está registrado.');
            redirigir($volver);
        }
        if (!$ev['hecho'][0]) {
            flash('error', 'Primero debe quedar registrado el examen previo.');
            redirigir($this->volver($t, 'momento-0'));
        }
        if (!$ev['requisitosCompletos']) {
            $faltan = array_map(static fn(string $c): string => $ev['requisitos'][$c]['nombre'], array_merge($ev['porSubir'], $ev['porEnviar'], $ev['devueltos'], $ev['fisicosPend'], $ev['sinGenerar']));
            $porValidar = $ev['enRevision'] > 0 ? ' Hay ' . $ev['enRevision'] . ' documento(s) por validar.' : '';
            if ($ev['porCotejar']) {
                $porValidar .= ' Falta cotejar con el original: ' . implode('; ', array_map(static fn(string $c): string => $ev['requisitos'][$c]['nombre'], $ev['porCotejar'])) . '.';
            }
            flash('error', 'Aún no se puede emitir el oficio de cotejo.' . ($ev['faltanDatos'] ? ' Faltan datos del interesado.' : '') . $porValidar . ($faltan ? ' Pendiente: ' . implode('; ', array_slice($faltan, 0, 5)) . (count($faltan) > 5 ? '…' : '') . '.' : ''));
            redirigir($volver);
        }
        // La Auxiliar de Estudios Avanzados confirma contra el certificado la fecha de la que dependen los plazos del Art. 53.
        $ultima = self::linea($_POST['ultima_calificacion'] ?? '', 10);
        if (!self::fechaValida($ultima) || $ultima > date('Y-m-d')) {
            flash('error', 'Confirma la fecha de registro de la última calificación que consta en el certificado.');
            redirigir($volver);
        }
        if ($ultima !== (string) ($t['datos']['interesado']['ultima_calificacion'] ?? '')) {
            $datos = $t['datos'];
            $datos['interesado']['ultima_calificacion'] = $ultima;
            PosgradoRepository::guardarDatos((int) $t['id'], $datos);
            PosgradoRepository::evento((int) $t['id'], Auth::id(), 'captura', 'La Auxiliar de Estudios Avanzados corrigió la fecha de la última calificación: ' . Flujo::fechaLarga($ultima) . '.');
            $t = $this->sincronizar((int) $t['id']);
            [$ev] = $this->evaluar($t);
            if ($ev['art53'] !== 3 && !$ev['requisitosCompletos']) {
                flash('error', 'Guardamos la fecha. Con ella cambian los requisitos del Art. 53 del REA y hay documentos sin validar.');
                redirigir($volver);
            }
        }
        if ($ev['art53'] === 3) {
            flash('error', 'Ya vencieron todos los plazos del Art. 53 del REA: no se puede cotejar.');
            redirigir($volver);
        }
        $fecha = self::linea($_POST['fecha'] ?? '', 10);
        $hora = self::linea($_POST['hora'] ?? '', 5);
        if (!self::fechaValida($fecha) || $fecha > date('Y-m-d') || !self::horaValida($hora)) {
            flash('error', 'Indica la fecha (hoy o anterior) y la hora en que recibiste el total de requisitos.');
            redirigir($volver);
        }
        PosgradoRepository::guardarHito((int) $t['id'], 'cotejo', ['fecha' => $fecha, 'hora' => $hora], Auth::id());
        PosgradoRepository::asignarResponsable((int) $t['id'], Auth::id());
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'cotejo', 'Cotejo de originales registrado.');
        Audit::record('posgrado::cotejo', 'correcto', 'Trámite ' . (int) $t['id']);
        $emitido = $this->emitirClave($t, 'cotejo');
        $t = $this->sincronizar((int) $t['id']);
        Aviso::egresado($t, 'Cotejo realizado', 'La Auxiliar de Estudios Avanzados cotejó tus originales y emitió el oficio de cotejo para tu director. En cuanto lo firme la Coordinación de Estudios Avanzados podrás proponer tu sínodo y la fecha de tu examen en tu trámite ' . $t['folio'] . '.');
        flash($emitido ? 'exito' : 'error', $emitido ? 'Cotejo registrado. El oficio de cotejo quedó en firma de la Coordinación.' : 'Cotejo registrado, pero no se pudo emitir el oficio; intenta emitirlo de nuevo.');
        redirigir($volver);
    }

    /** Renglón «externos dados de alta en Servicios Escolares». */
    public function externos(string $id): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        if ($this->post('accion') === 'quitar') {
            PosgradoRepository::borrarHito((int) $t['id'], 'externos');
            PosgradoRepository::evento((int) $t['id'], Auth::id(), 'externos', 'Se desmarcó el alta de sinodales externos.', false);
        } else {
            PosgradoRepository::guardarHito((int) $t['id'], 'externos', ['fecha' => date('Y-m-d')], Auth::id());
            PosgradoRepository::evento((int) $t['id'], Auth::id(), 'externos', 'Sinodales externos verificados en Servicios Escolares.');
        }
        Audit::record('posgrado::externos', 'correcto', 'Trámite ' . (int) $t['id']);
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Listo.');
        redirigir($this->volver($t, 'momento-2'));
    }

    /**
     * Programación del examen: cierra el segundo momento. Requiere que hayan firmado el director y los siete integrantes,
     * sin respuestas «No» ni vigencias de firma UAEMéx insuficientes; cualquiera de esas faltas solo se salva con una
     * justificación escrita que queda en la bitácora.
     */
    public function programacion(string $id): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $volver = $this->volver($t, 'momento-2');
        [$ev] = $this->evaluar($t);
        if (!$ev['hecho'][1] || $ev['faltanSinodo'] || !$ev['propuestaEnviada'] || ($ev['externos'] && !$ev['externosAlta'])) {
            flash('error', 'Para programar se necesita el cotejo, la propuesta completa y enviada a firma' . ($ev['externos'] ? ' y el alta de los sinodales externos' : '') . '.');
            redirigir($volver);
        }
        $fecha = self::linea($_POST['fecha'] ?? '', 10);
        $hora = self::linea($_POST['hora'] ?? '', 5);
        $lugar = self::linea($_POST['lugar'] ?? '', 200);
        $modalidad = in_array($_POST['modalidad'] ?? '', ['presencial', 'virtual'], true) ? (string) $_POST['modalidad'] : 'presencial';
        // La propuesta que ya se envió o programó en línea se conserva aunque después se retire la opción.
        if ($modalidad === 'virtual' && !ReglasExamen::enLinea('posgrado', 'definitivo', (int) $t['id']) && !in_array('virtual', [$t['datos']['sinodo']['modalidad'] ?? '', $ev['hitos']['programacion']['datos']['modalidad'] ?? ''], true)) {
            flash('error', ReglasExamen::errorEnLinea('posgrado') . ' Se habilita en «Periodo y modalidad de exámenes».');
            redirigir($volver);
        }
        if (!self::fechaValida($fecha) || $fecha < date('Y-m-d') || !self::horaValida($hora) || $lugar === '') {
            flash('error', 'Indica fecha (hoy o posterior), hora y lugar del examen.');
            redirigir($volver);
        }
        $faltas = [];
        if (!$ev['firmasM2']) {
            $faltas[] = 'aún no firman todos (director y siete integrantes)';
        }
        foreach ($ev['respuestasNo'] as $r) {
            $faltas[] = $r['nombre'] . ' contestó «No» (' . implode(', ', $r['preguntas']) . ')';
        }
        // Comprobación final: entre la validación de la documentación y el examen caben los días para que el sínodo analice la tesis.
        $trasValidar = Flujo::fechaTrasValidacion(PosgradoRepository::documentosVigentes((int) $t['id']), Catalogo::DIAS_MINIMOS);
        if ($trasValidar !== '' && $fecha < $trasValidar) {
            $faltas[] = 'entre la validación de la documentación y el examen deben quedar ' . Catalogo::DIAS_MINIMOS . ' días hábiles (mínimo: ' . Flujo::fechaLarga($trasValidar) . ')';
        }
        // Art. 66 del REA: el sínodo se notifica cuando menos 10 días hábiles antes; se puede conservar una fecha ya notificada.
        $minima = \App\Modules\Titulacion\Services\Calendario::agregarHabiles(new \DateTimeImmutable('today'), Catalogo::DIAS_MINIMOS)->format('Y-m-d');
        if ($fecha < $minima && $fecha !== (string) ($ev['hitos']['programacion']['datos']['fecha'] ?? '')) {
            $faltas[] = 'la fecha queda a menos de ' . Catalogo::DIAS_MINIMOS . ' días hábiles (Art. 66 del REA; mínimo: ' . Flujo::fechaLarga($minima) . ')';
        }
        if (Flujo::art53($t, [], $fecha) === 3) {
            $faltas[] = 'la fecha queda fuera de los plazos del Art. 53 del REA';
        } elseif ($pend = Flujo::art53Pendiente($t, PosgradoRepository::documentosVigentes((int) $t['id']), $fecha)) {
            $faltas[] = 'para esa fecha el Art. 53 del REA pide validar: ' . implode(' y ', $pend);
        }
        // Art. 65 del REA: antigüedad de cada integrante (la declara en su visto bueno; la Auxiliar de Estudios Avanzados la confirma).
        $miembros = $t['datos']['sinodo']['miembros'] ?? [];
        $ingreso = [];
        foreach ($miembros as $n => $m) {
            if (Services\Presidencia::externoUaemex($m)) {
                continue;
            }
            $v = self::linea($_POST['ingreso'][$n] ?? '', 10);
            if (!Services\Presidencia::fechaValida($v)) {
                $faltas[] = 'falta la fecha de ingreso a la UAEMéx de ' . $m['nombre'] . ' (Art. 65 del REA)';
                break;
            }
            $ingreso[$n] = $v;
        }
        $cargos = Services\Presidencia::asignar($miembros, $ingreso, range(0, Catalogo::SINODO_PROPIETARIOS - 1));
        array_push($faltas, ...($modalidad === 'virtual' ? [] : ReglasExamen::problemasVocal((int) $t['id'], $miembros, $cargos, $fecha)));
        // Formato 26 de Servicios Escolares: «De faltar cualquiera de los puntos anteriores, la evaluación no puede ser programada».
        $marcas = (array) ($ev['hitos']['revision']['datos']['marcas'] ?? []);
        if (array_diff(Catalogo::casillasRevision(), array_keys(array_filter($marcas))) || Flujo::estadoFirma($ev['firmas'], 'revision') !== 'firmado') {
            $faltas[] = 'el formato de revisión para autorización de evaluación de grado (26) debe tener todas sus casillas marcadas y estar firmado';
        }
        // La vigencia de la firma UAEMéx (FISE) no impide programar: abajo se avisa con urgencia a quien no la tenga vigente.
        if ($faltas) {
            flash('error', 'No se puede programar todavía: ' . implode('; ', array_map(static fn(string $x): string => rtrim($x, '.'), array_slice($faltas, 0, 4))) . '.');
            redirigir($volver);
        }
        PosgradoRepository::guardarHito((int) $t['id'], 'programacion', ['fecha' => $fecha, 'hora' => $hora, 'lugar' => $lugar, 'modalidad' => $modalidad, 'ingreso' => $ingreso] + $cargos, Auth::id());
        PosgradoRepository::asignarResponsable((int) $t['id'], Auth::id());
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'programacion', 'Examen programado para el ' . Flujo::fechaLarga($fecha) . ' a las ' . $hora . ' horas. ' . Services\Presidencia::texto($miembros, $cargos));
        Audit::record('posgrado::programacion', 'correcto', 'Trámite ' . (int) $t['id']);
        $t = $this->sincronizar((int) $t['id']);
        Aviso::egresado($t, 'Tu examen definitivo está programado', 'La Auxiliar de Estudios Avanzados programó tu examen definitivo (examen de grado) para el ' . Flujo::fechaLarga($fecha) . ' a las ' . $hora . ' horas, ' . ($modalidad === 'virtual' ? 'en modalidad virtual' : 'en ' . $lugar) . '. Después la Coordinación firmará tus invitaciones y cada integrante de tu sínodo recibirá la suya por correo. Trámite ' . $t['folio'] . '.');
        $fise = self::revisarFise($t, $fecha);
        flash('exito', 'Examen programado. Ahora emite las invitaciones, el acuse y la notificación al director; quedan en firma de la Coordinación.'
            . ($fise ? ' Firma UAEMéx no vigente a la fecha del examen: ' . implode(' ', $fise) : ''));
        redirigir($this->volver($t, 'momento-3'));
    }

    /** Devuelve la propuesta al egresado (p. ej. por una respuesta «No»): se cancelan la solicitud, el visto bueno y sus firmas. */
    public function devolver(string $id): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $volver = $this->volver($t, 'momento-2');
        [$ev] = $this->evaluar($t);
        $comentario = trim((string) preg_replace('/\s+/u', ' ', $this->post('comentario')));
        if ($ev['hecho'][2] || !$ev['propuestaEnviada']) {
            flash('error', 'No hay una propuesta en firma que devolver.');
            redirigir($volver);
        }
        if (mb_strlen($comentario) < 10) {
            flash('error', 'Explica al egresado qué debe ajustar (mínimo 10 caracteres).');
            redirigir($volver);
        }
        foreach (['solicitud', 'visto_bueno'] as $doc) {
            Firmas::cancelarDocumento((int) $t['id'], $doc, Auth::id(), 'La Auxiliar de Estudios Avanzados devolvió la propuesta');
        }
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'observacion', 'Propuesta de sínodo y fecha devuelta: ' . mb_substr($comentario, 0, 400));
        Audit::record('posgrado::devolver', 'correcto', 'Trámite ' . (int) $t['id']);
        $t = $this->sincronizar((int) $t['id']);
        Aviso::egresado($t, 'Ajusta tu propuesta de sínodo y fecha', "La Auxiliar de Estudios Avanzados te devolvió tu propuesta con esta observación:\n\n" . $comentario . "\n\nAjústala y envíala de nuevo a firma en tu trámite " . $t['folio'] . '.');
        flash('exito', 'Propuesta devuelta al egresado; se cancelaron las firmas pendientes y hechas.');
        redirigir($volver);
    }

    /** Anula un documento del egresado ya firmado (voto o formato de datos) para que corrija sus datos antes del cotejo. */
    public function anular(string $id, string $doc): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $volver = $this->volver($t, 'momento-1');
        if (!in_array($doc, ['voto', 'datos_interesado'], true)) {
            $this->noEncontrado();
        }
        $justificacion = trim((string) preg_replace('/\s+/u', ' ', $this->post('justificacion')));
        if (isset(PosgradoRepository::hitos((int) $t['id'])['cotejo'])) {
            flash('error', 'Después del cotejo ya no se anulan estos documentos.');
            redirigir($volver);
        }
        if (mb_strlen($justificacion) < 10) {
            flash('error', 'Escribe por qué se anula (mínimo 10 caracteres).');
            redirigir($volver);
        }
        Firmas::cancelarDocumento((int) $t['id'], $doc, Auth::id(), 'anulado por la Auxiliar de Estudios Avanzados: ' . mb_substr($justificacion, 0, 300));
        Audit::record('posgrado::anular', 'correcto', 'Trámite ' . (int) $t['id'] . ' · ' . $doc);
        $t = $this->sincronizar((int) $t['id']);
        Aviso::egresado($t, 'Puedes corregir tus datos', 'La Auxiliar de Estudios Avanzados anuló «' . Firmas::nombreDocumento($doc) . '» para que corrijas tus datos: ' . $justificacion . ' Después vuelve a pedir la firma en tu trámite ' . $t['folio'] . '.');
        flash('exito', 'Documento anulado; el egresado puede corregir sus datos y pedir de nuevo la firma.');
        redirigir($volver);
    }

    /** Cierra las invitaciones sin todos los acuses, con justificación escrita en la bitácora. */
    public function cerrarAcuse(string $id): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $volver = $this->volver($t, 'momento-3');
        [$ev] = $this->evaluar($t);
        $justificacion = trim((string) preg_replace('/\s+/u', ' ', $this->post('justificacion')));
        if (!$ev['hecho'][2] || $ev['hecho'][3] || !$ev['invitacionesFirmadas']) {
            flash('error', 'Se cierra después de que la Coordinación firme las invitaciones y el acuse.');
            redirigir($volver);
        }
        if (mb_strlen($justificacion) < 15) {
            flash('error', 'Escribe la justificación para cerrar sin todos los acuses (mínimo 15 caracteres).');
            redirigir($volver);
        }
        PosgradoRepository::guardarHito((int) $t['id'], 'acuse_cierre', ['justificacion' => mb_substr($justificacion, 0, 900)], Auth::id());
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'justificacion', 'Invitaciones cerradas sin todos los acuses. Justificación: ' . $justificacion, false);
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'acuse', 'La Auxiliar de Estudios Avanzados cerró las invitaciones al sínodo.');
        Audit::record('posgrado::cerrar_acuse', 'correcto', 'Trámite ' . (int) $t['id']);
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Invitaciones cerradas.');
        redirigir($this->volver($t, 'momento-4'));
    }

    /** Resultado del examen; «aplazado» reabre el segundo momento para reprogramar. */
    public function resultado(string $id): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $volver = $this->volver($t, 'momento-4');
        [$ev] = $this->evaluar($t);
        if (!$ev['hecho'][3]) {
            flash('error', 'El resultado se registra después de que el sínodo acuse de recibido sus invitaciones (o de cerrarlas con justificación).');
            redirigir($volver);
        }
        $resultado = array_key_exists($this->post('resultado'), Catalogo::resultados()) ? $this->post('resultado') : '';
        $fecha = self::linea($_POST['fecha'] ?? '', 10);
        if ($resultado === '' || !self::fechaValida($fecha) || $fecha > date('Y-m-d')) {
            flash('error', 'Elige el resultado e indica la fecha del examen (hoy o anterior).');
            redirigir($volver);
        }
        $definitivo = [];
        foreach ((array) ($_POST['definitivo'] ?? []) as $n) {
            if (is_string($n) && ctype_digit($n) && (int) $n < 7 && trim((string) ($t['datos']['sinodo']['miembros'][(int) $n]['nombre'] ?? '')) !== '') {
                $definitivo[(int) $n] = (int) $n;
            }
        }
        ksort($definitivo);
        if ($resultado !== 'aplazado' && count($definitivo) !== 5) {
            flash('error', 'Marca a los cinco integrantes que conformaron el sínodo definitivo.');
            redirigir($volver);
        }
        if ($resultado === 'aplazado') {
            // Se conserva el antecedente y se abre una nueva programación.
            $datos = $t['datos'];
            $datos['aplazamientos'][] = ['fecha' => $fecha, 'programacion' => $ev['hitos']['programacion']['datos'] ?? [], 'registrado' => date('Y-m-d H:i:s')];
            $datos['sinodo']['fecha'] = '';
            $datos['sinodo']['hora'] = '';
            PosgradoRepository::guardarDatos((int) $t['id'], $datos);
            PosgradoRepository::borrarHito((int) $t['id'], 'programacion');
            PosgradoRepository::borrarHito((int) $t['id'], 'resultado');
            PosgradoRepository::borrarHito((int) $t['id'], 'acuse_cierre');
            foreach (['solicitud', 'visto_bueno', 'invitaciones', 'acuse', 'notificacion'] as $doc) {
                Firmas::cancelarDocumento((int) $t['id'], $doc, Auth::id(), 'examen aplazado');
            }
            PosgradoRepository::evento((int) $t['id'], Auth::id(), 'resultado', 'Examen aplazado (' . Flujo::fechaLarga($fecha) . '). El trámite vuelve a «Propón sínodo y fecha».');
            Audit::record('posgrado::resultado', 'correcto', 'Trámite ' . (int) $t['id'] . ' aplazado');
            $t = $this->sincronizar((int) $t['id']);
            Aviso::egresado($t, 'Tu examen definitivo quedó aplazado', 'Tu trámite ' . $t['folio'] . ' sigue abierto. Cuando estés listo, propón de nuevo la fecha de tu examen y envíala a firma: tu director y tu sínodo firmarán otra vez en línea.');
            flash('exito', 'Resultado registrado: aplazado. El trámite volvió al momento 2 para reprogramar.');
            redirigir($this->volver($t, 'momento-2'));
        }
        // Con los cinco que integraron el sínodo se vuelve a determinar quién presidió y quién fue secretario (Art. 65).
        $cargos = Services\Presidencia::asignar($t['datos']['sinodo']['miembros'] ?? [], (array) ($ev['hitos']['programacion']['datos']['ingreso'] ?? []), array_values($definitivo));
        PosgradoRepository::guardarHito((int) $t['id'], 'resultado', ['resultado' => $resultado, 'fecha' => $fecha, 'definitivo' => array_values($definitivo)] + $cargos, Auth::id());
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'resultado', 'Resultado del examen: ' . Catalogo::resultados()[$resultado] . '.');
        Audit::record('posgrado::resultado', 'correcto', 'Trámite ' . (int) $t['id'] . ' ' . $resultado);
        $t = $this->sincronizar((int) $t['id']);
        Aviso::egresado($t, '¡Felicidades! Aprobaste tu examen definitivo', 'Recuerda registrar tu grado electrónico en el portal de alumnos de Servicios Escolares en máximo 48 horas y capturar el folio de seguimiento del SICDE en tu trámite ' . $t['folio'] . '.');
        flash('exito', 'Resultado registrado.');
        redirigir($volver);
    }

    /** Expediente integrado: concluye el trámite. */
    public function expediente(string $id): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $volver = $this->volver($t, 'momento-4');
        [$ev] = $this->evaluar($t);
        if (!$ev['aprobado'] || $ev['folioSicde'] === '' || Flujo::estadoFirma($ev['firmas'], 'integracion') !== 'firmado') {
            flash('error', 'Para integrar el expediente se necesita el resultado aprobatorio, el folio del SICDE del egresado y el formato de integración firmado por la Coordinación.');
            redirigir($volver);
        }
        PosgradoRepository::guardarHito((int) $t['id'], 'expediente', ['fecha' => date('Y-m-d')], Auth::id());
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'expediente', 'Expediente integrado. Trámite concluido.');
        Audit::record('posgrado::expediente', 'correcto', 'Trámite ' . (int) $t['id']);
        $t = $this->sincronizar((int) $t['id']);
        Aviso::egresado($t, 'Tu trámite de evaluación de grado concluyó', 'La Auxiliar de Estudios Avanzados integró tu expediente (' . $t['folio'] . '). ¡Felicidades por tu grado!');
        flash('exito', 'Expediente integrado: el trámite quedó concluido.');
        redirigir($volver);
    }

    // ----------------------------------------------------------------- oficios

    public function emitir(string $id, string $clave): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $def = Catalogo::emitibles()[$clave] ?? null;
        if ($def === null) {
            $this->noEncontrado();
        }
        $volver = $this->volver($t, 'momento-' . $def['momento']);
        $hitos = PosgradoRepository::hitos((int) $t['id']);
        $falta = Formatos::impedimento($clave, $t, $hitos);
        if ($falta !== null) {
            flash('error', $falta);
            redirigir($volver);
        }
        if ($clave === 'no_adeudo' && isset($hitos['cotejo']) && isset(PosgradoRepository::generadosVigentes((int) $t['id'])['no_adeudo'])) {
            // Ya se entregó y se cotejó: se permite reemitir, solo se deja constancia.
            PosgradoRepository::evento((int) $t['id'], Auth::id(), 'oficio', 'Reemisión de la constancia de no adeudo después del cotejo.', false);
        }
        $ok = $this->emitirClave($t, $clave);
        $t = $this->sincronizar((int) $t['id']);
        flash($ok ? 'exito' : 'error', $ok ? '«' . $def['nombre'] . '» emitido: quedó en firma de la Coordinación de Estudios Avanzados.' : 'No se pudo emitir el documento. Intenta de nuevo.');
        redirigir($volver);
    }

    /**
     * Formato 26: guarda las casillas que marcó la Auxiliar de Estudios Avanzados y lo emite para la firma en línea de la Coordinación.
     * Puede llenarse con casillas pendientes (se vuelve a emitir al completarlas), pero sin todas no se programa el examen.
     */
    public function revision(string $id): void
    {
        $t = $this->tramite($id, true);
        $this->abierto($t);
        $volver = $this->volver($t, 'req-formato_revision');
        $marcas = [];
        foreach (Catalogo::casillasRevision() as $k) {
            if (!empty($_POST['casilla'][$k])) {
                $marcas[$k] = true;
            }
        }
        PosgradoRepository::guardarHito((int) $t['id'], 'revision', ['marcas' => $marcas], Auth::id());
        $total = count(Catalogo::casillasRevision());
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'revision', 'Formato de revisión para autorización de evaluación de grado: ' . count($marcas) . ' de ' . $total . ' casillas marcadas.', false);
        $ok = $this->emitirClave(PosgradoRepository::obtener((int) $t['id']) ?? $t, 'revision');
        $this->sincronizar((int) $t['id']);
        flash($ok ? 'exito' : 'error', $ok
            ? 'Formato de revisión emitido: quedó en firma de la Coordinación de Estudios Avanzados.' . (count($marcas) < $total ? ' Faltan ' . ($total - count($marcas)) . ' casillas: sin todas no se puede programar el examen.' : '')
            : 'No se pudo emitir el formato. Intenta de nuevo.');
        redirigir($volver);
    }

    /** Genera, guarda y deja en firma de la Coordinación un oficio (la emisión anterior y sus firmas se cancelan). */
    private function emitirClave(array $t, string $clave): bool
    {
        try {
            Firmas::emitir($t, $clave, Auth::id());
        } catch (Throwable $e) {
            error_log('Posgrado: no se pudo emitir ' . $clave . ': ' . $e->getMessage());
            return false;
        }
        return true;
    }
}
