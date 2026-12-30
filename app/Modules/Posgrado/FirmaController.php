<?php
declare(strict_types=1);

namespace App\Modules\Posgrado;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\View;
use App\Modules\Firmas\Trazo;
use App\Modules\Titulacion\Services\FirmaArea;
use App\Modules\Titulacion\Services\Qr;
use App\Modules\Perfil\FirmaUaemex;
use App\Modules\Posgrado\Services\Firmas;
use RuntimeException;
use Throwable;

/**
 * Firma en línea de los documentos del trámite de evaluación de grado.
 *
 * - Por enlace (público, sin cuenta): /posgrado/firma/t/{token}. El token (256 bits) solo vive en el correo; en la base
 *   está su SHA-256. La página muestra únicamente lo necesario de ESE documento. Los POST llevan el token CSRF de la
 *   sesión anónima que abre la página (el Router lo exige en todo POST, igual que en los enlaces de Titulación).
 * - Con sesión del mismo correo: /posgrado/firma/mia/{id} y la lista «Posgrado: firmas».
 * - La Coordinación de Estudios Avanzados firma con su sesión en /posgrado/firmas.
 */
final class FirmaController extends PosgradoBase
{
    // ------------------------------------------------------------------ resolución

    private function desdeToken(string $token): array
    {
        // Con el módulo sin publicar los enlaces no operan, aunque haya sesión de administración.
        if (!PosgradoAccess::publicadoGlobal()) {
            $this->noEncontrado();
        }
        $this->privado();
        $f = Firmas::porToken($token);
        if ($f === null) {
            Audit::record('posgrado::token', 'denegado', 'Enlace de firma no válido, vencido o cancelado');
            if (AccessControl::ready() && AccessControl::limited('pos_token_fallo:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 30, 900)) {
                http_response_code(429);
                header('Retry-After: 900');
                exit('Demasiados intentos. Intenta de nuevo en unos minutos.');
            }
            http_response_code(404);
            View::render('posgrado:firma_enlace_invalido', ['titulo' => 'Enlace no disponible', 'seccion' => 'Posgrado'], 'publico');
            exit;
        }
        $this->siEnPausa((int) $f['tramite_id']);
        return $f;
    }

    /** Enlaces de un trámite que el egresado dejó en pausa: no permiten firmar ni descargar hasta que lo retome. */
    private function siEnPausa(int $tramiteId): void
    {
        $t = \App\Core\Database::una('SELECT folio, estado FROM pos_tramites WHERE id = ?', [$tramiteId]);
        if ($t === null || $t['estado'] !== 'abandonado') {
            return;
        }
        Audit::record('posgrado::enlace_en_pausa', 'denegado', 'Trámite ' . $tramiteId);
        View::render('posgrado:firma_en_pausa', ['titulo' => 'Trámite en pausa', 'seccion' => 'Posgrado', 'folio' => $t['folio']], Auth::usuario() ? 'app' : 'publico');
        exit;
    }

    /** Firma pedida al correo de la sesión (por id, sin token). */
    private function propia(string $id): array
    {
        $this->privado();
        $f = ctype_digit($id) && strlen($id) < 19 ? Firmas::una((int) $id) : null;
        // Lo que firma el propio egresado no lleva correo ni enlace: basta ser el dueño del trámite.
        if ($f === null || $f['estado'] === 'cancelada' || !$this->esDeLaSesion($f) || ($f['enviada_en'] === null && $f['rol'] !== 'egresado')) {
            $this->noEncontrado();
        }
        $this->siEnPausa((int) $f['tramite_id']);
        return $f;
    }

    private function esDeLaSesion(array $f): bool
    {
        if (Auth::usuario() === null) {
            return false;
        }
        if ($f['rol'] === 'egresado') {
            $t = PosgradoRepository::obtener((int) $f['tramite_id']);
            return $t !== null && PosgradoAccess::esDueno($t);
        }
        return in_array(strtolower((string) $f['email']), PosgradoAccess::correosSesion(), true);
    }

    // ------------------------------------------------------------------ página de firma

    private function mostrar(array $f, string $base, string $layout): void
    {
        $t = PosgradoRepository::obtener((int) $f['tramite_id']);
        $g = PosgradoRepository::generado((int) $f['generado_id']);
        if (!$t || !$g || ((int) $g['vigente'] !== 1 && $f['estado'] !== 'firmada')) {
            $this->noEncontrado();
        }
        $hitos = PosgradoRepository::hitos((int) $t['id']);
        $i = $t['datos']['interesado'] ?? [];
        $respuestas = json_decode((string) ($f['respuestas'] ?? ''), true) ?: [];
        $previo = Catalogo::esDePrevio((string) $f['documento']);
        $fechaExamen = $previo ? Firmas::fechaPrevio($t, $hitos) : Firmas::fechaExamen($t, $hitos);
        $sesion = $this->esDeLaSesion($f) ? Auth::id() : null;
        $vigencia = $f['documento'] === 'visto_bueno' ? Firmas::vigenciaConocida($f, $sesion) : null;
        $conSesion = str_contains($base, '/mia/') || str_starts_with($base, 'posgrado/firmas/');
        $this->vista('firma', [
            'sugerida' => Firmas::areaSugerida($f), 'ocupadas' => Firmas::areasOcupadas($f), 'conQr' => $conSesion,
            'titulo' => Firmas::nombreDocumento((string) $f['documento']) . ' · ' . $t['folio'],
            'seccion' => 'Posgrado',
            'f' => $f, 'base' => $base, 'firmasDoc' => Firmas::estado((int) $t['id']), 'hitosFirma' => $hitos,
            'documento' => Firmas::nombreDocumento((string) $f['documento']),
            'que' => Catalogo::firmables()[$f['documento']]['que'] ?? 'el documento',
            'comoQuien' => Firmas::etiquetaRol($f),
            'alumno' => trim((string) ($i['nombre'] ?? $t['alumno_nombre'])),
            'programa' => trim((string) ($i['programa'] ?? '')),
            'tituloTrabajo' => trim((string) ($i['titulo'] ?? $t['titulo'] ?? '')),
            'folio' => (string) $t['folio'],
            'abierto' => $t['estado'] === 'abierto' && (int) $g['vigente'] === 1,
            'respuestas' => $respuestas,
            'vigencia' => $vigencia,
            'pideIngreso' => $f['documento'] === 'visto_bueno' && !Services\Presidencia::externoUaemex($t['datos']['sinodo']['miembros'][(int) $f['orden']] ?? []),
            'fechaExamen' => $fechaExamen,
            'requerida' => FirmaUaemex::fechaValida($fechaExamen) ? FirmaUaemex::masUnMes($fechaExamen) : '',
            'alcanza' => $f['documento'] !== 'visto_bueno' || Firmas::vigenciaAlcanza($respuestas['vigencia'] ?? null, $fechaExamen),
            'conOficio' => in_array($f['documento'], ['acuse', 'acuse_previo'], true) && $f['rol'] === 'sinodal',
            'previo' => $previo,
            'enLinea' => $previo && (($hitos['programacion_previo']['datos']['modalidad'] ?? $t['datos']['previo']['modalidad'] ?? '') === 'en_linea'),
            'plataforma' => $previo ? (string) ($hitos['programacion_previo']['datos']['plataforma'] ?? $t['datos']['previo']['plataforma'] ?? '') : '',
        ], $layout);
    }

    private function entregarPdf(array $f): never
    {
        $g = PosgradoRepository::generado((int) $f['generado_id']);
        if (!$g) {
            $this->noEncontrado();
        }
        Audit::record('posgrado::firma_pdf', 'atendido', 'Firma ' . (int) $f['id']);
        $this->enviarArchivo((string) $g['ruta'], $f['documento'] . '.pdf', true);
    }

    private function entregarOficio(array $f): never
    {
        $bytes = null;
        try {
            $bytes = Firmas::paginaInvitacion($f);
        } catch (Throwable $e) {
            error_log('Posgrado: no se extrajo la invitación: ' . $e->getMessage());
        }
        if ($bytes === null) {
            $this->noEncontrado();
        }
        Audit::record('posgrado::firma_oficio', 'atendido', 'Firma ' . (int) $f['id']);
        $this->enviarBytes($bytes, 'Oficio_de_invitacion.pdf', 'application/pdf', true);
    }

    /** Área y garabato que envía la pantalla de firma (dibujado aquí o recibido del celular por QR). */
    private function areaYGarabato(array $f): array
    {
        $area = FirmaArea::area($_POST['area_p'] ?? null, $_POST['area_x'] ?? null, $_POST['area_y'] ?? null, $_POST['area_w'] ?? null, $_POST['area_h'] ?? null);
        $metodo = $this->post('metodo') === 'electronica' ? 'electronica' : 'autografa';
        $png = null;
        if ($metodo === 'autografa') {
            $trazoId = ctype_digit($this->post('trazo_id')) && Auth::usuario() ? (int) $this->post('trazo_id') : 0;
            $png = $trazoId > 0 ? Trazo::ver($trazoId, (int) $f['id'], (int) Auth::id(), 'posgrado')
                : (($_POST['trazo_png'] ?? '') !== '' ? Trazo::png((string) $_POST['trazo_png']) : null);
            if ($png === null) {
                throw new RuntimeException($trazoId > 0 ? 'La firma del celular venció o no ha llegado. Vuelve a capturarla.' : 'Dibuja tu firma (garabato) antes de firmar.');
            }
            if ($trazoId > 0) {
                Trazo::borrar($trazoId);
            }
        }
        return ['area' => $area, 'png' => $png, 'metodo' => $metodo];
    }

    private function firmarComo(array $f, string $volver, ?string $despues = null): never
    {
        if ($this->post('leido') !== '1') {
            flash('error', 'Marca «He leído el documento» para firmar.');
            redirigir($volver);
        }
        $respuestas = null;
        if (in_array($f['documento'], ['visto_bueno', 'vb_previo'], true)) {
            // El del previo no pide vigencia de la firma UAEMéx: el acta del previo se llena a mano en el Libro de Exámenes Previos.
            $respuestas = $f['documento'] === 'visto_bueno' ? ['vigencia' => trim($this->post('vigencia')), 'ingreso' => trim($this->post('ingreso'))] : [];
            foreach (array_keys(Catalogo::preguntasVistoBueno()) as $k) {
                $respuestas[$k] = $this->post('r_' . $k);
            }
        }
        try {
            $propia = $this->esDeLaSesion($f) || str_starts_with($volver, 'posgrado/firmas/');
            Firmas::firmar($f, ['usuario_id' => $propia ? Auth::id() : null, 'respuestas' => $respuestas] + $this->areaYGarabato($f));
            $this->sincronizar((int) $f['tramite_id']);
            $volver = $despues ?? $volver;
            $f = Firmas::una((int) $f['id']) ?? $f;
            $t = PosgradoRepository::obtener((int) $f['tramite_id']);
            $fecha = $t ? Firmas::fechaExamen($t, PosgradoRepository::hitos((int) $t['id'])) : '';
            if (isset($respuestas['vigencia']) && $fecha !== '' && !Firmas::vigenciaAlcanza($respuestas['vigencia'], $fecha)) {
                flash('error', 'Registramos tu visto bueno, pero tu firma electrónica UAEMéx no alcanza a cubrir la fecha del examen: renuévala en https://fise.uaemex.mx/ y vuelve a este enlace para actualizar la fecha.');
            } else {
                flash('exito', in_array($f['documento'], ['acuse', 'acuse_previo'], true) && $f['rol'] === 'sinodal' ? 'Acusaste de recibido tu invitación. ¡Gracias!' : 'Documento firmado. ¡Gracias!');
            }
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Posgrado: error al firmar: ' . $e->getMessage());
            flash('error', 'No se pudo firmar. Intenta de nuevo.');
        }
        redirigir($volver);
    }

    private function vigenciaComo(array $f, string $volver): never
    {
        try {
            Firmas::corregirVigencia($f, trim($this->post('vigencia')), $this->esDeLaSesion($f) ? Auth::id() : null);
            flash('exito', 'Actualizamos la vigencia de tu firma electrónica UAEMéx.');
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir($volver);
    }

    // ------------------------------------------------------------------ por enlace

    public function ver(string $token): void
    {
        $this->mostrar($this->desdeToken($token), 'posgrado/firma/t/' . $token, 'publico');
    }

    public function pdf(string $token): void
    {
        $this->entregarPdf($this->desdeToken($token));
    }

    public function oficio(string $token): void
    {
        $this->entregarOficio($this->desdeToken($token));
    }

    public function firmar(string $token): void
    {
        $this->firmarComo($this->desdeToken($token), 'posgrado/firma/t/' . $token);
    }

    public function vigencia(string $token): void
    {
        $this->vigenciaComo($this->desdeToken($token), 'posgrado/firma/t/' . $token);
    }

    // ------------------------------------------------------------------ con sesión (mismo correo)

    public function verPropia(string $id): void
    {
        $this->mostrar($this->propia($id), 'posgrado/firma/mia/' . (int) $id, 'app');
    }

    public function pdfPropia(string $id): void
    {
        $this->entregarPdf($this->propia($id));
    }

    public function oficioPropia(string $id): void
    {
        $this->entregarOficio($this->propia($id));
    }

    public function firmarPropia(string $id): void
    {
        $this->firmarComo($this->propia($id), 'posgrado/firma/mia/' . (int) $id);
    }

    public function vigenciaPropia(string $id): void
    {
        $this->vigenciaComo($this->propia($id), 'posgrado/firma/mia/' . (int) $id);
    }

    // ------------------------------------------------------------------ «Posgrado: firmas»

    public function index(): void
    {
        $this->privado();
        if (!PosgradoAccess::tieneFirmas()) {
            $this->noEncontrado();
        }
        $coord = PosgradoAccess::puedeFirmarCoordinacion();
        $ve = $coord || PosgradoAccess::esSupervision() || PosgradoAccess::esPersonal();
        $dir = PosgradoAccess::puedeFirmarDireccion();
        $this->vista('firmas', [
            'dir' => $dir,
            'pendientesDireccion' => $dir || $ve ? Firmas::pendientesCoordinacion('direccion_fi') : [],
            'firmadasDireccion' => $dir ? Firmas::firmadasCoordinacion(20, 'direccion_fi') : [],
            'titulo' => 'Posgrado: firmas',
            'propias' => Firmas::deCorreos(PosgradoAccess::correosSesion(), false),
            'coord' => $coord,
            'veCoordinacion' => $ve,
            'pendientes' => $ve ? Firmas::pendientesCoordinacion() : [],
            'firmadas' => $ve ? Firmas::firmadasCoordinacion() : [],
            'firmante' => Configuracion::firmante(),
            'cargo' => Configuracion::cargo(),
        ]);
    }

    /** PDF de un documento en firma de la Coordinación (para revisarlo antes de firmar). */
    public function pdfCoordinacion(string $id): void
    {
        $this->privado();
        $f = ctype_digit($id) && strlen($id) < 19 ? Firmas::una((int) $id) : null;
        $ve = PosgradoAccess::esPersonal() || match ($f['rol'] ?? '') {
            'coordinacion' => PosgradoAccess::puedeFirmarCoordinacion(),
            'direccion_fi' => PosgradoAccess::puedeFirmarDireccion(),
            default => false,
        };
        if ($f === null || !$ve || !in_array($f['rol'], ['coordinacion', 'direccion_fi'], true) || $f['estado'] === 'cancelada') {
            $this->noEncontrado();
        }
        $this->entregarPdf($f);
    }

    /** Documento que firma la Coordinación o la Dirección con su sesión. */
    private function deAutoridad(string $id): array
    {
        $this->privado();
        $f = ctype_digit($id) && strlen($id) < 19 ? Firmas::una((int) $id) : null;
        $puede = match ($f['rol'] ?? '') {
            'coordinacion' => PosgradoAccess::puedeFirmarCoordinacion(),
            'direccion_fi' => PosgradoAccess::puedeFirmarDireccion(),
            default => false,
        };
        if ($f === null || !$puede || $f['estado'] === 'cancelada') {
            $this->noEncontrado();
        }
        $this->siEnPausa((int) $f['tramite_id']);
        return $f;
    }

    public function verCoordinacion(string $id): void
    {
        $this->mostrar($this->deAutoridad($id), 'posgrado/firmas/' . (int) $id, 'app');
    }

    public function firmarCoordinacion(string $id): void
    {
        $this->firmarComo($this->deAutoridad($id), 'posgrado/firmas/' . (int) $id, 'posgrado/firmas');
    }

    // ------------------------------------------------------------------ garabato desde el celular (QR)

    private function paraTrazo(string $id): array
    {
        $f = ctype_digit($id) && strlen($id) < 19 ? Firmas::una((int) $id) : null;
        if ($f !== null && in_array($f['rol'], ['coordinacion', 'direccion_fi'], true)) {
            return $this->deAutoridad($id);
        }
        return $this->propia($id);
    }

    public function trazoEnlace(string $id): void
    {
        $f = $this->paraTrazo($id);
        if ($f['estado'] !== 'pendiente' || AccessControl::pending()) {
            $this->json(['ok' => false, 'error' => 'No tienes esta firma pendiente.'], 422);
        }
        if (AccessControl::limited('firma_trazo_enlace:' . (int) Auth::id(), 20, 600)) {
            $this->json(['ok' => false, 'error' => 'Demasiados intentos. Espera unos minutos.'], 429);
        }
        $t = Trazo::crear((int) $f['id'], (int) Auth::id(), 'posgrado');
        $m = Qr::matriz(rtrim((string) \App\Core\App::config('app.url_publica', 'https://fingenieria.mx'), '/') . '/firmas/trazo/' . $t['token']);
        $r = '';
        foreach ($m as $fi => $fila) {
            foreach ($fila as $c => $on) {
                if ($on) {
                    $r .= '<rect x="' . ($c + 2) . '" y="' . ($fi + 2) . '" width="1.02" height="1.02"/>';
                }
            }
        }
        $l = count($m) + 4;
        $this->json(['ok' => true, 'id' => $t['id'], 'segundos' => 600,
            'qr' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $l . ' ' . $l . '" shape-rendering="crispEdges" role="img" aria-label="Código QR para firmar desde el celular"><rect width="' . $l . '" height="' . $l . '" fill="#fff"/><g fill="#000">' . $r . '</g></svg>']);
    }

    public function trazoEstado(string $id): void
    {
        $f = $this->paraTrazo($id);
        $png = Trazo::entregar((int) ($_GET['t'] ?? 0), (int) $f['id'], (int) Auth::id(), 'posgrado');
        $this->json(['ok' => true, 'recibido' => $png !== null, 'png' => $png !== null ? 'data:image/png;base64,' . base64_encode($png) : null]);
    }

    private function json(array $datos, int $codigo = 200): never
    {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Proveedor `por_firmar` de la bandeja única (docs/FIRMAS_UNICA.md): lo que espera mi firma en Posgrado. */
    public static function porFirmar(): array
    {
        return array_values(array_filter(self::pendientesDeSesion(), static fn(array $i): bool => in_array($i['tipo'], ['Firma', 'Firmas'], true)));
    }

    /** Proveedor «pendientes» del módulo (Notificaciones y la insignia del menú). */
    public static function pendientesDeSesion(): array
    {
        if (!Auth::usuario() || !PosgradoAccess::publicado()) {
            return [];
        }
        $items = [];
        foreach (Firmas::deCorreos(PosgradoAccess::correosSesion()) as $f) {
            $items[] = ['tipo' => 'Firma', 'texto' => (in_array($f['documento'], ['acuse', 'acuse_previo'], true) ? 'Acusar de recibido tu invitación al sínodo' . ($f['documento'] === 'acuse_previo' ? ' del examen previo' : '') . ' de ' : 'Firmar ' . (Catalogo::firmables()[$f['documento']]['que'] ?? 'un documento') . ' de ') . $f['alumno_nombre'],
                'enlace' => 'posgrado/firma/mia/' . (int) $f['id'], 'fecha' => $f['enviada_en']];
        }
        // Documentos que la Auxiliar de Estudios Avanzados devolvió con observaciones: quedan pendientes hasta que el egresado los corrija.
        foreach (\App\Core\Database::todas(
            "SELECT d.clave, d.comentario, d.revisado_en, t.id AS tramite_id, t.folio FROM pos_documentos d JOIN pos_tramites t ON t.id = d.tramite_id
              WHERE t.alumno_id = ? AND t.estado = 'abierto' AND d.estado = 'devuelto' ORDER BY d.id", [(int) Auth::id()]) as $d) {
            $items[] = ['tipo' => 'Corregir', 'texto' => 'Atender la observación de «' . GestionController::nombreDocumento((string) $d['clave']) . '»' . ($d['comentario'] ? ': ' . mb_strimwidth((string) $d['comentario'], 0, 140, '…') : ''),
                'enlace' => 'posgrado/tramite/' . (int) $d['tramite_id'] . '#doc-' . $d['clave'], 'fecha' => $d['revisado_en']];
        }
        if (PosgradoAccess::puedeFirmarCoordinacion() && ($n = count(Firmas::pendientesCoordinacion())) > 0) {
            $items[] = ['tipo' => 'Firmas', 'texto' => $n === 1 ? '1 documento de posgrado espera la firma de la Coordinación' : $n . ' documentos de posgrado esperan la firma de la Coordinación', 'enlace' => 'posgrado/firmas', 'fecha' => null];
        }
        if (PosgradoAccess::puedeFirmarDireccion() && ($n = count(Firmas::pendientesCoordinacion('direccion_fi'))) > 0) {
            $items[] = ['tipo' => 'Firmas', 'texto' => ($n === 1 ? '1 documento de posgrado espera' : $n . ' documentos de posgrado esperan') . ' la firma de la Dirección (dirigidos a la Coordinación de Estudios Avanzados como integrante del sínodo)', 'enlace' => 'posgrado/firmas', 'fecha' => null];
        }
        return $items;
    }
}
