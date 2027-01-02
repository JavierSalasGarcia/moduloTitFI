<?php
declare(strict_types=1);

namespace App\Modules\Oficios;

use App\Core\AccessControl;
use App\Core\App;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Modules\Oficios\Services\Areas;
use App\Modules\Oficios\Services\Borradores;
use App\Modules\Oficios\Services\Implicados;
use App\Modules\Oficios\Services\Plantillas;
use App\Modules\Oficios\Services\Cms;
use App\Modules\Oficios\Services\Destinatarios;
use App\Modules\Oficios\Services\Entrega;
use App\Modules\Oficios\Services\Entregas;
use App\Modules\Oficios\Services\FirmaAutografa;
use App\Modules\Oficios\Services\Firmas;
use App\Modules\Oficios\Services\Listado;
use App\Modules\Oficios\Services\OficiosSub;
use App\Modules\Oficios\Services\Pades;
use App\Modules\Oficios\Services\Rasterizador;
use App\Modules\Oficios\Services\Sello;
use App\Modules\Oficios\Services\Trazos;
use RuntimeException;

/**
 * Oficios de la Subdirección Académica: la asistente (o el titular) los redacta con destinatarios reutilizables y un lienzo de negritas y
 * cursivas, los envía a firma (aquí se reserva el número del contador único) y el titular los firma con su e.firma del SAT, que se procesa
 * únicamente en su navegador. Verificación pública por QR y kit de confianza del SAT.
 */
final class SubdireccionController extends Controller
{
    // ------------------------------------------------------------------ permisos y utilidades

    private function redactar(): void
    {
        if (!OficiosAccess::puedeRedactar()) {
            Audit::record('oficios_sub', 'denegado');
            http_response_code(404);
            exit('No disponible.');
        }
    }

    /** Solo quien firma los oficios de esa área (o, sin oficio, de alguna área). */
    private function titular(?array $o = null): void
    {
        if (!($o !== null ? OficiosAccess::puedeFirmarOficio($o) : OficiosAccess::puedeFirmar())) {
            Audit::record('oficios_sub_firma', 'denegado');
            http_response_code(404);
            exit('No disponible.');
        }
    }

    /** El oficio, solo si la persona puede redactar en su área; con $firma, solo si es quien lo firma; con $ver, también quienes lo firman. */
    private function oficio(string $id, bool $firma = false, bool $ver = false): array
    {
        $o = ctype_digit($id) ? OficiosSub::obtener((int) $id) : null;
        if (!$o || !($firma || $ver ? OficiosAccess::puedeVerOficio($o) : OficiosAccess::puedeRedactarOficio($o))) {
            http_response_code(404);
            exit('Oficio no encontrado.');
        }
        if ($firma) {
            $this->titular($o);
        }
        return $o;
    }

    private function json(array $datos, int $codigo = 200): never
    {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private static function carpeta(): string
    {
        $d = rtrim((string) App::config('archivos')['storage'], '/\\') . '/oficios_sub';
        if (!is_dir($d) && !mkdir($d, 0750, true) && !is_dir($d)) {
            throw new RuntimeException('No se pudo crear la carpeta de oficios.');
        }
        return $d;
    }

    // ------------------------------------------------------------------ lista, captura, vista

    public function index(): void
    {
        $this->redactar();
        header('Cache-Control: no-store, private');
        $estado = (string) ($_GET['estado'] ?? '');
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
        $areas = Areas::disponibles();
        $serie = (string) ($_GET['area'] ?? '');
        $siguientes = [];
        foreach ($areas as $k => $a) {
            $siguientes[$k] = Areas::siguiente($k);
        }
        $orden = Listado::orden((string) ($_GET['orden'] ?? ''));
        $filas = OficiosSub::lista($estado, $q, $serie);
        $entradas = Listado::entradas($filas, $orden);
        $paginas = max(1, (int) ceil(count($entradas) / Listado::POR_PAGINA));
        $pagina = max(1, min($paginas, (int) ($_GET['pagina'] ?? 1)));
        $this->vista('sub_lista', ['titulo' => 'Oficios', 'entradas' => array_slice($entradas, ($pagina - 1) * Listado::POR_PAGINA, Listado::POR_PAGINA), 'total' => count($filas),
            'pagina' => $pagina, 'paginas' => $paginas, 'orden' => $orden, 'abrir' => (string) ($_GET['abrir'] ?? ''), 'estado' => $estado, 'q' => $q, 'areas' => $areas, 'serie' => isset($areas[$serie]) ? $serie : '',
            'conteos' => OficiosSub::conteos(), 'porEntregar' => count(Entregas::pendientes()), 'enLote' => OficiosAccess::puedeFirmarEnLote() ? count(self::colaLote()) : null, 'siguientes' => $siguientes]);
    }

    public function nuevo(): void
    {
        $this->redactar();
        $this->vista('sub_form', ['titulo' => 'Emitir oficio', 'o' => null, 'dest' => ['nombre' => '', 'cargo' => '', 'correo' => ''], 'copias' => [], 'areas' => Areas::disponibles(),
            'plantilla' => Plantillas::valida((string) ($_GET['plantilla'] ?? '')), 'datos' => [], 'anexos' => [], 'firmas' => isset(Areas::disponibles()[Areas::SUBDIRECCION]) ? Firmas::opciones() : [], 'firma' => 'subdireccion', 'consejos' => false, 'tipos' => Firmas::tipos(), 'tipo' => 'oficio']);
    }

    /** Oficio, comisión o constancia; null si el formulario no lo trae (se conserva el que tenía). */
    private function tipoPost(): ?string
    {
        return $this->post('tipo') !== '' ? $this->post('tipo') : null;
    }

    /** Implicados, solo si el formulario los trae. */
    private function implicadosPost(): ?array
    {
        return isset($_POST['implicados']) ? Implicados::leer($_POST['implicados']) : null;
    }

    /** Fecha fija, acta y caso, solo si el formulario los trae. @return array{0:?string,1:?string,2:?string} */
    private function extrasPost(): array
    {
        return array_map(fn(string $k): ?string => isset($_POST[$k]) ? $this->post($k) : null, ['fecha_oficio', 'acta', 'caso']);
    }

    /** El destinatario único del formulario: nombre, cargo y correo. */
    private function destinatarioPost(): array
    {
        return ['nombre' => (string) ($_POST['dest_nombre'] ?? ''), 'cargo' => (string) ($_POST['dest_cargo'] ?? ''), 'correo' => (string) ($_POST['dest_correo'] ?? '')];
    }

    public function crear(): void
    {
        $this->redactar();
        try {
            $serie = $this->post('serie') !== '' ? $this->post('serie') : Areas::SUBDIRECCION;
            if (!Areas::puedeRedactarEn($serie)) {
                throw new RuntimeException('Elige el área que emite el oficio.');
            }
            $plantilla = Plantillas::valida($this->post('plantilla'));
            $eligeFirma = isset($_POST['firmas']) && $serie === Areas::SUBDIRECCION && $plantilla === 'libre';
            if ($eligeFirma) {
                Firmas::validar($this->post('firmas'), null, $this->tipoPost());
            }
            if ($plantilla === 'libre') {
                Borradores::validarFecha($this->extrasPost()[0]);
                $this->implicadosPost();
            }
            $asunto = $this->post('asunto');
            $cuerpo = (string) ($_POST['cuerpo_html'] ?? '');
            $datos = null;
            if ($plantilla === Plantillas::JUSTIFICANTE) {
                $j = Plantillas::justificante($_POST);
                [$asunto, $cuerpo, $datos] = [$j['asunto'], $j['cuerpo'], $j['datos']];
            }
            $id = OficiosSub::guardar(null, $asunto, $cuerpo, $this->destinatarioPost(), (array) ($_POST['ccp'] ?? []), $serie, $plantilla, $datos);
            if ($eligeFirma) {
                Firmas::elegir($id, $this->post('firmas'), $this->post('firma_consejos') === '1', $this->tipoPost());
            }
            if ($plantilla === 'libre') {
                Borradores::ponerExtras($id, ...$this->extrasPost());
                Implicados::poner($id, $this->implicadosPost());
            }
            if ($plantilla === Plantillas::JUSTIFICANTE) {
                try {
                    $this->anexar($id);
                } catch (RuntimeException | \InvalidArgumentException $e) {
                    flash('error', $e->getMessage());
                    redirigir('oficios/subdireccion/' . $id . '/editar');
                }
            }
        } catch (RuntimeException | \InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir('oficios/subdireccion/nuevo' . (($_POST['plantilla'] ?? '') === Plantillas::JUSTIFICANTE ? '?plantilla=justificante' : ''));
        }
        Audit::record('oficios_sub', 'correcto', 'Crea oficio #' . $id);
        flash('exito', 'Borrador guardado. Revisa la vista previa y envíalo a firma cuando esté listo.');
        redirigir('oficios/subdireccion/' . $id);
    }

    public function editar(string $id): void
    {
        $this->redactar();
        $o = $this->oficio($id);
        if (!in_array($o['estado'], ['borrador', 'en_firma'], true)) {
            flash('error', 'Este oficio ya no se puede modificar.');
            redirigir('oficios/subdireccion/' . $o['id']);
        }
        $this->vista('sub_form', ['titulo' => 'Editar oficio', 'o' => $o, 'dest' => Destinatarios::paraFormulario($o['dest'][0] ?? []),
            'copias' => Destinatarios::copias($o['ccp'] ?? null), 'areas' => Areas::disponibles(), 'plantilla' => Plantillas::valida((string) ($o['plantilla'] ?? '')),
            'datos' => json_decode((string) ($o['datos'] ?? ''), true) ?: [], 'anexos' => Plantillas::anexos((int) $o['id']),
            'firmas' => Firmas::elegible($o) ? Firmas::opciones($o) : [], 'firma' => Firmas::modo($o), 'consejos' => !empty(Firmas::datos($o)['consejos']), 'tipos' => Firmas::tipos($o), 'tipo' => Firmas::tipo($o)]);
    }

    /**
     * Vista previa de un oficio que todavía no se guarda (lienzo del MCP, docs/MCP.md). No escribe nada. Con `oficio_id` parte de un borrador
     * existente y encima pone los campos recibidos; con `imagenes=1` agrega las páginas del PDF real en PNG. Admite campos vacíos.
     */
    public function previa(): void
    {
        $this->redactar();
        try {
            $o = null;
            if ($this->post('oficio_id') !== '') {
                $o = $this->oficio($this->post('oficio_id'));
                if ($o['estado'] !== 'borrador' || ($o['plantilla'] ?? 'libre') !== 'libre') {
                    throw new RuntimeException('En el lienzo solo se abren borradores de oficio libre; este se consulta en Traza FI.');
                }
            }
            $serie = $o ? (string) $o['serie'] : ($this->post('serie') ?: Areas::SUBDIRECCION);
            $area = $o || Areas::puedeRedactarEn($serie) ? Areas::de($serie) : null;
            if ($area === null) {
                throw new RuntimeException('Elige un área en la que puedas redactar oficios.');
            }
            $dest = $o ? Destinatarios::paraFormulario($o['dest'][0] ?? []) : ['nombre' => '', 'cargo' => '', 'correo' => ''];
            foreach (['nombre' => 160, 'cargo' => 900, 'correo' => 190] as $k => $max) {
                if (isset($_POST['dest_' . $k])) {
                    $dest[$k] = mb_substr($this->post('dest_' . $k), 0, $max);
                }
            }
            $asunto = isset($_POST['asunto']) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $this->post('asunto')) ?? ''), 0, 250) : (string) ($o['asunto'] ?? '');
            $cuerpo = isset($_POST['cuerpo_html']) ? OficiosSub::limpiarCuerpo((string) $_POST['cuerpo_html']) : (string) ($o['cuerpo_html'] ?? '');
            $ccp = isset($_POST['ccp']) ? Destinatarios::copiasDesde((array) $_POST['ccp']) : ($o['ccp'] ?? null);
            $firmante = Firmas::firmantes(['serie' => $serie, 'datos' => $o['datos'] ?? null])[0];
            unset($firmante['usuario'], $firmante['serie']);
            $r = ['ok' => true, 'oficio_id' => $o ? (int) $o['id'] : null, 'version' => $o ? (string) $o['actualizado_en'] : '', 'serie' => $serie, 'area' => $area['nombre'],
                'numero' => $o['numero_texto'] ?? null ?: str_replace(['{n}', '{AAAA}'], ['___', substr((string) (($o ? \App\Modules\Oficios\Services\Lote::fecha($o) : null) ?? date('Y')), 0, 4)], \App\Modules\Titulacion\Services\NumeroOficio::formato(Firmas::serieNumero(['serie' => $serie, 'datos' => $o['datos'] ?? null]))), 'fecha' => ($o ? \App\Modules\Oficios\Services\Lote::fecha($o) : null) ?? date('Y-m-d'),
                'asunto' => $asunto, 'cuerpo_html' => $cuerpo, 'dest_nombre' => $dest['nombre'], 'dest_cargo' => $dest['cargo'], 'dest_correo' => $dest['correo'],
                'ccp' => array_map(static fn(array $c): array => ['nombre' => (string) $c['nombre'], 'cargo' => (string) ($c['cargo'] ?? '')], Destinatarios::copias($ccp)),
                'firmante' => $firmante, 'observacion' => (string) ($o['observacion'] ?? ''), 'url' => rtrim((string) App::config('app.url_publica', ''), '/') . '/oficios/subdireccion' . ($o ? '/' . (int) $o['id'] : '')];
            if ($this->post('imagenes') === '1') {
                if (AccessControl::limited('ofs_previa:' . (int) Auth::id(), 60, 300)) {
                    $this->json(['ok' => false, 'error' => 'Demasiadas vistas previas seguidas. Espera unos minutos.'], 429);
                }
                $pdf = OficiosSub::pdf(['id' => 0, 'serie' => $serie, 'plantilla' => 'libre', 'datos' => $o['datos'] ?? null, 'codigo' => null, 'fecha' => null, 'numero_texto' => $o['numero_texto'] ?? null,
                    'asunto' => $asunto, 'cuerpo_html' => $cuerpo, 'ccp' => $ccp, 'dest' => [['nombre' => $dest['nombre'], 'cargo' => $dest['cargo'], 'dependencia' => '']]], true);
                $img = Rasterizador::renderizar($pdf, 110);
                try {
                    $r['paginas'] = count($img['archivos']);
                    $r['imagenes'] = array_map(static fn(string $f): string => base64_encode((string) file_get_contents($f)), array_slice($img['archivos'], 0, 8));
                } finally {
                    Rasterizador::limpiar($img['dir']);
                }
            }
        } catch (RuntimeException | \InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        $this->json($r);
    }

    /** Guarda los anexos subidos del justificante; si alguno no se puede incluir en el PDF, se quitan los recién subidos. */
    private function anexar(int $id): void
    {
        $antes = array_column(Plantillas::anexos($id), 'id');
        try {
            Plantillas::guardarAnexos($id, (int) Auth::id());
            $o = OficiosSub::obtener($id);
            OficiosSub::pdf($o, true);   // prueba que todos los anexos se pueden incluir
        } catch (\Throwable $e) {
            foreach (Plantillas::anexos($id) as $a) {
                if (!in_array((int) $a['id'], array_map('intval', $antes), true)) {
                    Plantillas::quitarAnexo($id, (int) $a['id']);
                }
            }
            throw $e instanceof \InvalidArgumentException || $e instanceof RuntimeException ? $e : new RuntimeException('No se pudieron incluir los anexos.');
        }
    }

    public function quitarAnexo(string $id, string $aid): void
    {
        $this->redactar();
        $o = $this->oficio($id);
        if (in_array($o['estado'], ['borrador', 'en_firma'], true) && ctype_digit($aid)) {
            Plantillas::quitarAnexo((int) $o['id'], (int) $aid);
        }
        redirigir('oficios/subdireccion/' . $o['id'] . '/editar');
    }

    public function actualizar(string $id): void
    {
        $this->redactar();
        $o = $this->oficio($id);
        try {
            // El lienzo del MCP manda la versión que abrió: si otra persona lo cambió mientras tanto, no se pisa su trabajo.
            if ($this->post('version') !== '' && $this->post('version') !== (string) $o['actualizado_en']) {
                throw new RuntimeException('Otra persona cambió este oficio mientras lo editabas. No se guardó nada: vuelve a abrirlo para ver su versión.');
            }
            $eligeFirma = isset($_POST['firmas']) && Firmas::elegible($o);
            if ($eligeFirma) {
                Firmas::validar($this->post('firmas'), $o, $this->tipoPost());
            }
            $extras = ($o['plantilla'] ?? 'libre') === 'libre' ? $this->extrasPost() : [null, null, null];
            Borradores::validarFecha($extras[0], $o);
            $asunto = $this->post('asunto');
            $cuerpo = (string) ($_POST['cuerpo_html'] ?? '');
            $datos = null;
            if (($o['plantilla'] ?? 'libre') === Plantillas::JUSTIFICANTE) {
                $j = Plantillas::justificante($_POST);
                [$asunto, $cuerpo, $datos] = [$j['asunto'], $j['cuerpo'], $j['datos']];
            }
            OficiosSub::guardar((int) $o['id'], $asunto, $cuerpo, $this->destinatarioPost(), (array) ($_POST['ccp'] ?? []), (string) $o['serie'], (string) ($o['plantilla'] ?? 'libre'), $datos);
            if ($eligeFirma) {
                Firmas::elegir((int) $o['id'], $this->post('firmas'), $this->post('firma_consejos') === '1', $this->tipoPost());
            }
            Borradores::ponerExtras((int) $o['id'], ...$extras);
            Implicados::poner((int) $o['id'], $this->implicadosPost());
            if ($datos !== null) {
                $this->anexar((int) $o['id']);
            }
        } catch (RuntimeException | \InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir('oficios/subdireccion/' . $o['id'] . '/editar');
        }
        Audit::record('oficios_sub', 'correcto', 'Edita oficio #' . $o['id']);
        $ahora = OficiosSub::obtener((int) $o['id']);
        flash('exito', 'Cambios guardados.');
        redirigir('oficios/subdireccion/' . $o['id'] . ($ahora && $ahora['estado'] === 'en_firma' && OficiosAccess::puedeFirmarOficio($ahora) ? '/firmar' : ''));
    }

    public function ver(string $id): void
    {
        $this->redactar();
        header('Cache-Control: no-store, private');
        $o = $this->oficio($id, false, true);
        $this->vista('sub_ver', ['titulo' => $o['numero_texto'] ?: 'Oficio (borrador)', 'o' => $o, 'historial' => OficiosSub::historial((int) $o['id']),
            'adjuntos' => Database::todas('SELECT id, nombre, bytes FROM ofs_adjuntos WHERE oficio_id = ? ORDER BY id', [(int) $o['id']]),
            'puedeFirmar' => OficiosAccess::puedeFirmarOficio($o), 'puedeEditar' => OficiosAccess::puedeRedactarOficio($o), 'mueveFirmas' => Firmas::mueve($o), 'entregado' => $o['estado'] === 'firmado' && OficiosSub::entregado($o),
            'faltaAviso' => OficiosSub::sustitucionSinAviso((int) $o['id']), 'area' => Areas::de((string) $o['serie'])]);
    }

    /** PDF: el firmado si ya se firmó; si no, la vista previa. */
    public function pdf(string $id): void
    {
        $this->redactar();
        $o = $this->oficio($id, false, true);
        $base = ($_GET['base'] ?? '') === '1' && OficiosAccess::puedeFirmarOficio($o);   // el oficio sin firma, para elegir el lugar de la firma
        if (!$base && $o['estado'] === 'firmado' && $o['pdf_firmado']) {
            $f = self::carpeta() . '/' . basename((string) $o['pdf_firmado']);
            if (!is_file($f)) {
                http_response_code(404);
                exit('Archivo no encontrado.');
            }
            Audit::record('oficios_sub', 'correcto', 'Descarga oficio #' . $o['id']);
            $bytes = (string) file_get_contents($f);
        } else {
            $marcas = null;
            $bytes = OficiosSub::pdf($o, true, null, $marcas);
            header('X-Firma-Caja: ' . json_encode(OficiosSub::cajaFirma($o, (array) $marcas)));   // dónde irá el garabato (miniaturas del lote)
        }
        $nombre = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) ($o['numero_texto'] ?: 'oficio-' . $o['id'])) . ($o['estado'] === 'firmado' ? '' : '-vista-previa') . '.pdf';
        // La vista previa de «Firmar» lo muestra dentro de la propia plataforma: solo se permite enmarcarlo desde este mismo sitio.
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: frame-ancestors 'self'");
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $nombre . '"');
        header('Content-Length: ' . strlen($bytes));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, private');
        echo $bytes;
        exit;
    }

    /** Descarga un anexo del oficio (anexos subidos con la API; no forman parte del PDF firmado). */
    public function adjunto(string $id, string $aid): void
    {
        $this->redactar();
        $o = $this->oficio($id, false, true);
        $a = ctype_digit($aid) ? Database::una('SELECT nombre, ruta FROM ofs_adjuntos WHERE id = ? AND oficio_id = ?', [(int) $aid, (int) $o['id']]) : null;
        $base = realpath((string) App::config('archivos')['storage']);
        $f = ($a && $base) ? realpath($base . '/' . $a['ruta']) : false;
        if (!$f || !is_file($f) || !str_starts_with($f, $base . DIRECTORY_SEPARATOR)) {
            http_response_code(404);
            exit('Archivo no encontrado.');
        }
        Audit::record('oficios_sub', 'correcto', 'Descarga anexo #' . (int) $aid . ' del oficio #' . $o['id']);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $a['nombre']) . '"');
        header('Content-Length: ' . filesize($f));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, private');
        readfile($f);
        exit;
    }

    // ------------------------------------------------------------------ destinatarios (JSON)

    public function buscarDestinatarios(): void
    {
        $this->redactar();
        $this->json(['destinatarios' => Destinatarios::buscar((string) ($_GET['q'] ?? ''))]);
    }

    /** Buscador del SelectorPersonas: cuentas activas (también alumnado) por nombre o correo. */
    public function personas(): void
    {
        $this->redactar();
        if (AccessControl::limited('ofs_personas:' . (int) Auth::id(), 120, 300)) {
            $this->json(['personas' => []], 429);
        }
        \App\Core\BuscadorPersonas::responder([], true);
    }

    /** Nombre con grado y cargo probable de una cuenta elegida en el SelectorPersonas. */
    public function sugerenciaDestinatario(string $usuario): void
    {
        $this->redactar();
        $s = ctype_digit($usuario) ? Destinatarios::sugerencia((int) $usuario) : null;
        $this->json(['ok' => $s !== null] + ($s ?? []));
    }

    public function crearDestinatario(): void
    {
        $this->redactar();
        try {
            $usuario = ctype_digit($this->post('usuario_id')) && $this->post('usuario_id') !== '' ? (int) $this->post('usuario_id') : null;
            $profesor = ctype_digit($this->post('profesor_id')) && $this->post('profesor_id') !== '' ? (int) $this->post('profesor_id') : null;
            $this->json(['ok' => true, 'destinatario' => Destinatarios::crear($this->post('nombre'), $this->post('cargo'), $this->post('dependencia'), $profesor, $usuario, $this->post('correo') ?: null)]);
        } catch (RuntimeException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /** Correos de una lista de nombres: directorio y cuentas, con las dudas a la vista. No guarda nada. */
    public function buscarImplicados(): void
    {
        $this->redactar();
        header('Cache-Control: no-store, private');
        if (AccessControl::limited('ofs_implicados:' . (int) Auth::id(), 30, 300)) {
            $this->json(['ok' => false, 'error' => 'Demasiadas búsquedas. Espera unos minutos.'], 429);
        }
        $v = $_POST['nombres'] ?? null;
        $v = is_string($v) ? json_decode($v, true, 3) : $v;
        $n = is_array($v) ? array_values(array_unique(array_filter(array_map(static fn($x): string => is_string($x) ? mb_substr(trim($x), 0, 160) : '', $v)))) : [];
        if (!$n || count($n) > Implicados::MAXIMO_BUSQUEDA) {
            $this->json(['ok' => false, 'error' => 'Envía «nombres»: una lista de 1 a ' . Implicados::MAXIMO_BUSQUEDA . ' nombres completos.'], 422);
        }
        $r = Implicados::buscar($n);
        Audit::record('oficios_sub', 'correcto', 'Busca los correos de ' . count($n) . ' personas implicadas');
        $this->json(['ok' => true, 'resumen' => array_count_values(array_column($r, 'estado')), 'personas' => $r]);
    }

    /** Vuelve a intentar el correo solo con quienes fallaron. */
    public function reintentarEntrega(string $id): void
    {
        $this->redactar();
        $o = $this->oficio($id);
        $r = Entrega::reintentar($o);
        flash($r['fallo'] ? 'error' : 'exito', $r['fallo'] ? 'Todavía no se pudo enviar a: ' . implode(', ', $r['fallo']) . '.' : ($r['enviado'] ? 'Enviado a: ' . implode(', ', $r['enviado']) . '.' : 'No había envíos por reintentar.'));
        Audit::record('oficios_sub', 'correcto', 'Reintenta la entrega del oficio #' . $o['id']);
        redirigir('oficios/subdireccion/' . $o['id']);
    }

    // ------------------------------------------------------------------ flujo

    public function enviar(string $id): void
    {
        $this->redactar();
        $o = $this->oficio($id);
        try {
            $o = OficiosSub::enviarAFirma((int) $o['id']);
            Audit::record('oficios_sub', 'correcto', 'Envía a firma oficio #' . $o['id'] . ' · ' . $o['numero_texto']);
            flash('exito', 'Oficio ' . $o['numero_texto'] . ' enviado a firma' . (Firmas::segunda($o) !== '' ? ': firman, en orden, ' . implode(' y ', array_column(Firmas::firmantes($o), 'nombre')) . '.' : ' del titular.')
                . (($sin = Implicados::sinCorreo($o)) ? ' Sin correo, así que no les llegará por ese medio: ' . implode(', ', $sin) . '.' : ''));
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir($this->post('volver') === 'borradores' ? 'oficios/subdireccion/borradores?id=' . $o['id'] : 'oficios/subdireccion/' . $o['id']);
    }

    /** Envía a firma varios borradores a la vez (cada uno recibe el siguiente número consecutivo, en orden de creación). */
    public function enviarLote(): void
    {
        $this->redactar();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), static fn($i) => $i > 0)));
        sort($ids);
        $ok = 0;
        $fallas = 0;
        foreach (array_slice($ids, 0, 500) as $id) {
            try {
                $de = OficiosSub::obtener($id);
                if (!$de || !OficiosAccess::puedeRedactarOficio($de)) {
                    throw new RuntimeException('Sin permiso.');
                }
                OficiosSub::enviarAFirma($id);
                $ok++;
            } catch (RuntimeException) {
                $fallas++;
            }
        }
        Audit::record('oficios_sub', 'correcto', 'Envía a firma en lote: ' . $ok . ' oficio(s)');
        flash($ok > 0 ? 'exito' : 'error', $ok . ' oficio(s) enviado(s) a firma' . ($fallas ? '; ' . $fallas . ' no se pudieron enviar (¿ya no eran borrador?).' : '.'));
        redirigir('oficios/subdireccion' . ($ok > 0 ? '?estado=en_firma' : ''));
    }

    public function devolver(string $id): void
    {
        $o = $this->oficio($id, true);
        $nota = trim($this->post('observacion'));
        if (mb_strlen($nota) < 5) {
            flash('error', 'Escribe qué se debe corregir.');
            redirigir('oficios/subdireccion/' . $o['id'] . '/firmar');
        }
        try {
            OficiosSub::devolver((int) $o['id'], $nota);
            Audit::record('oficios_sub', 'correcto', 'Devuelve oficio #' . $o['id']);
            flash('exito', 'Oficio devuelto a quien lo redactó, con tu observación.');
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('oficios/subdireccion');
    }

    /** El titular reabre un oficio firmado para corregirlo y volver a firmarlo (mismo número). */
    public function reabrir(string $id): void
    {
        $o = $this->oficio($id, true);
        try {
            OficiosSub::reabrir((int) $o['id'], $this->post('motivo') ?: 'Reabierto para corregir');
            Audit::record('oficios_sub', 'correcto', 'Reabre oficio #' . $o['id'] . ' · ' . $o['numero_texto']);
            flash('exito', 'Oficio reabierto: edítalo y vuelve a firmarlo. Conserva su número.');
            redirigir('oficios/subdireccion/' . $o['id']);
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
            redirigir('oficios/subdireccion/' . $o['id']);
        }
    }

    public function cancelar(string $id): void
    {
        $this->redactar();
        $o = $this->oficio($id);
        try {
            OficiosSub::cancelar((int) $o['id'], $this->post('motivo') ?: 'Cancelado');
            Audit::record('oficios_sub', 'correcto', 'Cancela oficio #' . $o['id'] . ($o['numero_texto'] ? ' · ' . $o['numero_texto'] : ''));
            flash('exito', 'Oficio cancelado.' . ($o['numero_texto'] ? ' Su número queda registrado como cancelado.' : ''));
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('oficios/subdireccion');
    }

    // ------------------------------------------------------------------ firma con e.firma (el navegador firma; aquí solo se prepara y se verifica)

    public function firmar(string $id): void
    {
        header('Cache-Control: no-store, private');
        $o = $this->oficio($id, true);
        if ($o['estado'] !== 'en_firma') {
            flash('error', 'Este oficio no está esperando tu firma.');
            redirigir('oficios/subdireccion/' . $o['id']);
        }
        $firmantes = Firmas::firmantes($o);
        $this->vista('sub_firmar', ['firmantes' => $firmantes, 'turno' => Firmas::turno($o), 'enLote' => OficiosAccess::puedeFirmarEnLote($o) ? count(self::colaLote()) : 0, 'sinCorreo' => Entregas::personas([$o]), 'puedeEditar' => OficiosAccess::puedeRedactarOficio($o), 'titulo' => 'Firmar ' . $o['numero_texto'], 'o' => $o, 'rfcRegistrado' => OficiosSub::rfcTitular() !== '',
            'certificadosSat' => count(OficiosSub::certificadosPem()), 'selloListo' => $o['serie'] !== Areas::SUBDIRECCION || Sello::existe(), 'gsListo' => Rasterizador::ejecutable() !== null]);
    }

    /** Oficios por firmar que la persona puede firmar en lote. */
    private static function colaLote(): array
    {
        return array_values(array_filter(OficiosSub::enFirma(), static fn(array $f): bool => OficiosAccess::puedeFirmarEnLote($f)));
    }

    /** Cola de oficios por firmar en lote: se eligen todos o algunos y cada uno se firma en el lugar que le da el documento. */
    public function firmarLote(): void
    {
        $this->titular();
        if (!OficiosAccess::puedeFirmarEnLote()) {
            Audit::record('oficios_sub_firma', 'denegado');
            http_response_code(404);
            exit('No disponible.');
        }
        header('Cache-Control: no-store, private');
        $cola = self::colaLote();
        $grupos = Listado::entradas($cola, 'numero_asc');
        // Con un solo lote pendiente llega marcado; si hay de varios tipos, la persona elige qué firmar.
        $lote = (string) ($_GET['lote'] ?? '');
        if (!in_array($lote, array_filter(array_column($grupos, 'clave')), true)) {
            $lote = count($grupos) === 1 ? $grupos[0]['clave'] : '';
        }
        $this->vista('sub_firmar_lote', ['titulo' => 'Firmar oficios en lote', 'cola' => $cola, 'sinCorreo' => Entregas::personas($cola), 'grupos' => $grupos, 'lote' => $lote, 'rfcRegistrado' => OficiosSub::rfcTitular() !== '',
            'certificadosSat' => count(OficiosSub::certificadosPem()), 'selloListo' => !in_array(Areas::SUBDIRECCION, array_column($cola, 'serie'), true) || Sello::existe(), 'gsListo' => Rasterizador::ejecutable() !== null]);
    }

    /** ¿La firma viene de «Firmar en lote»? A quien no firma en lote se le rechaza aquí. */
    private function enLote(array $o): bool
    {
        if (($_POST['lote'] ?? '') !== '1') {
            return false;
        }
        if (!OficiosAccess::puedeFirmarEnLote($o)) {
            Audit::record('oficios_sub_firma', 'denegado', 'Firma en lote del oficio #' . $o['id']);
            $this->json(['ok' => false, 'error' => 'Este oficio se firma por separado, no en lote.'], 403);
        }
        return true;
    }

    /** Recibe SOLO el certificado público (.cer) y devuelve el PDF preparado para que el navegador lo firme. */
    public function firmaPreparar(string $id): void
    {
        $o = $this->oficio($id, true);
        if (Firmas::segunda($o) !== '') {
            $this->json(['ok' => false, 'error' => 'Los oficios con dos firmas se firman con garabato.'], 403);
        }
        if (!\App\Core\FirmaElectronica::autorizada() || $o['serie'] !== Areas::SUBDIRECCION) {
            $this->json(['ok' => false, 'error' => $o['serie'] !== Areas::SUBDIRECCION ? 'La e.firma del SAT solo está habilitada para la Subdirección Académica. Firma con tu garabato.' : 'La firma electrónica aún no está autorizada. Firma con tu garabato.'], 403);
        }
        // En lote (hasta cientos de oficios con una sola e.firma) el límite es mayor; sigue acotado por hora.
        $lote = $this->enLote($o);
        if ($lote ? AccessControl::limited('ofs_firma_lote:' . (int) Auth::id(), 1500, 3600) : AccessControl::limited('ofs_firma:' . (int) Auth::id(), 20, 300)) {
            $this->json(['ok' => false, 'error' => 'Demasiados intentos. Espera unos minutos.'], 429);
        }
        try {
            if ($o['estado'] !== 'en_firma') {
                throw new RuntimeException('Este oficio no está esperando tu firma.');
            }
            $der = base64_decode((string) ($_POST['certificado'] ?? ''), true);
            if ($der === false || $der === '') {
                throw new RuntimeException('No se recibió el certificado.');
            }
            $cert = Cms::certificado($der);
            $this->validarCertificado($cert);
            $ahora = time();
            $sello = [
                'Firmado electrónicamente con e.firma (SAT)',
                'Certificado No. ' . $cert['serie'] . ' · ' . date('d/m/Y H:i', $ahora) . ' h',
                'Verifique la firma con el código QR de esta hoja',
            ];
            $pdf = OficiosSub::pdf($o, false, $sello);
            $firmante = OficiosSub::firmante((string) $o['serie']);
            $p = Pades::preparar($pdf, $firmante['nombre'], 'Firma del oficio ' . $o['numero_texto'], $ahora);
            $ruta = 'prep-' . (int) $o['id'] . '-' . bin2hex(random_bytes(6)) . '.pdf';
            file_put_contents(self::carpeta() . '/' . $ruta, $p['pdf']);
            Database::ejecutar(
                'UPDATE ofs_oficios SET pdf_preparado = ?, cert_serie = ?, cert_nombre = ?, cert_emisor = ?, cert_vigencia = ? WHERE id = ?',
                [$ruta, $cert['serie'], mb_substr($cert['nombre'], 0, 190), mb_substr($cert['emisor'], 0, 255), date('Y-m-d', $cert['desde']) . ' a ' . date('Y-m-d', $cert['hasta']), (int) $o['id']]
            );
            [$a, $b, $c, $d] = Pades::rango($p['pdf']);
            $this->json(['ok' => true, 'pdf' => base64_encode($p['pdf']), 'rango' => [$a, $b, $c, $d],
                'resumen' => ['nombre' => $cert['nombre'], 'serie' => $cert['serie'], 'emisor' => $cert['emisor'], 'vigencia' => date('d/m/Y', $cert['desde']) . ' al ' . date('d/m/Y', $cert['hasta'])]]);
        } catch (RuntimeException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /** Recibe la firma (CMS en hexadecimal), la verifica contra el PDF que se preparó y guarda el oficio firmado. */
    public function firmaGuardar(string $id): void
    {
        $o = $this->oficio($id, true);
        $this->enLote($o);
        if (!\App\Core\FirmaElectronica::autorizada() || $o['serie'] !== Areas::SUBDIRECCION || Firmas::segunda($o) !== '') {
            $this->json(['ok' => false, 'error' => 'La firma electrónica no está habilitada para este oficio. Firma con tu garabato.'], 403);
        }
        try {
            if ($o['estado'] !== 'en_firma' || !$o['pdf_preparado']) {
                throw new RuntimeException('Primero prepara la firma del oficio.');
            }
            $f = self::carpeta() . '/' . basename((string) $o['pdf_preparado']);
            if (!is_file($f)) {
                throw new RuntimeException('El PDF preparado ya no existe; vuelve a firmar.');
            }
            $final = Pades::incrustar((string) file_get_contents($f), (string) ($_POST['firma'] ?? ''));
            $v = Cms::verificar(Pades::firmaDe($final), Pades::contenido($final));
            if (!$v['ok']) {
                throw new RuntimeException('La firma no es válida: ' . $v['error']);
            }
            $cert = Cms::certificado((string) $v['certificado']);
            if ($cert['serie'] !== $o['cert_serie']) {
                throw new RuntimeException('La firma no corresponde al certificado con el que se preparó el oficio.');
            }
            $this->validarCertificado($cert);
            $cadena = Cms::cadena((string) $v['certificado'], OficiosSub::certificadosPem());
            $nombre = ($o['codigo'] ?: bin2hex(random_bytes(8))) . '.pdf';
            file_put_contents(self::carpeta() . '/' . $nombre, $final);
            @unlink($f);
            Database::ejecutar(
                "UPDATE ofs_oficios SET estado = 'firmado', firmado_por = ?, firmado_en = NOW(), pdf_firmado = ?, pdf_preparado = NULL, sha256 = ?, cadena_estado = ? WHERE id = ? AND estado = 'en_firma'",
                [(int) Auth::id(), $nombre, hash('sha256', $final), $cadena['detalle'], (int) $o['id']]
            );
            \App\Core\FirmaAusencia::registrar('oficio', (int) $o['id'], Auth::id(), hash('sha256', $final));
            OficiosSub::anotar((int) $o['id'], 'firmado', 'Certificado No. ' . $cert['serie']);
            try {
                Destinatarios::indexar((int) $o['id'], Destinatarios::conCopias($o));   // queda en «Avisos y eventos → Oficios» de sus destinatarios
                Entrega::enviar($o);
            } catch (\Throwable $e) {
                Audit::record('oficios_sub', 'error', 'No se pudo registrar a los destinatarios del oficio #' . $o['id'] . ': ' . $e->getMessage());
            }
            Audit::record('oficios_sub_firma', 'correcto', 'Firma oficio #' . $o['id'] . ' · ' . $o['numero_texto'] . ' · cert ' . $cert['serie']);
            $this->json(['ok' => true, 'cadena' => $cadena['detalle'], 'url' => url('oficios/subdireccion/' . $o['id'])]);
        } catch (RuntimeException $e) {
            Audit::record('oficios_sub_firma', 'error', 'Oficio #' . $o['id'] . ': ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    // ------------------------------------------------------------------ firma autógrafa (garabato + sello quemados en el PDF)

    /** Crea el enlace de un solo uso para dibujar la firma en el celular y devuelve su QR. */
    public function trazoEnlace(string $id): void
    {
        $o = $this->oficio($id, true);
        if (AccessControl::limited('ofs_trazo_enlace:' . (int) Auth::id(), 20, 600)) {
            $this->json(['ok' => false, 'error' => 'Demasiados intentos. Espera unos minutos.'], 429);
        }
        if ($o['estado'] !== 'en_firma') {
            $this->json(['ok' => false, 'error' => 'Este oficio no está esperando tu firma.'], 422);
        }
        $t = Trazos::crear((int) $o['id'], (int) Auth::id());
        $enlace = rtrim((string) App::config('app.url_publica', 'https://fingenieria.mx'), '/') . '/oficios/trazo/' . $t['token'];
        $this->json(['ok' => true, 'id' => $t['id'], 'enlace' => $enlace, 'qr' => self::qrSvg($enlace), 'segundos' => 600]);
    }

    /** ¿Ya llegó el trazo del celular? Devuelve la imagen (solo a quien la pidió) para que el titular la confirme. */
    public function trazoEstado(string $id): void
    {
        $o = $this->oficio($id, true);
        $png = Trazos::consumir((int) ($_GET['t'] ?? 0), (int) $o['id'], (int) Auth::id());
        $this->json(['ok' => true, 'recibido' => $png !== null, 'png' => $png !== null ? 'data:image/png;base64,' . base64_encode($png) : null]);
    }

    /** Estampa firma + sello + trama, guarda el PDF quemado y deja el oficio firmado. */
    public function firmaAutografa(string $id): void
    {
        $o = $this->oficio($id, true);
        $lote = $this->enLote($o);
        if ($lote ? AccessControl::limited('ofs_firma_auto_lote:' . (int) Auth::id(), 600, 3600) : AccessControl::limited('ofs_firma_auto:' . (int) Auth::id(), 15, 300)) {
            $this->json(['ok' => false, 'error' => 'Demasiados intentos. Espera unos minutos.'], 429);
        }
        if ($lote && $this->post('confirma_lote') !== '1') {
            $this->json(['ok' => false, 'error' => 'Confirma que revisaste los oficios y el lugar de tu firma en cada uno. Recarga la página si no ves la casilla.'], 422);
        }
        @set_time_limit(180);
        try {
            if ($o['estado'] !== 'en_firma') {
                throw new RuntimeException('Este oficio no está esperando tu firma.');
            }
            if ($o['serie'] === Areas::SUBDIRECCION && (!Sello::existe() || Sello::cargar() === null)) {
                throw new RuntimeException('Falta cargar el sello de la Subdirección en Configuración.');
            }
            $trazoId = ctype_digit($this->post('trazo_id')) && $this->post('trazo_id') !== '' ? (int) $this->post('trazo_id') : 0;
            $png = $trazoId > 0 ? Trazos::ver($trazoId, (int) $o['id'], (int) Auth::id()) : Trazos::png((string) ($_POST['trazo_png'] ?? ''));
            if ($png === null) {
                throw new RuntimeException('El trazo del celular venció o no ha llegado. Vuelve a capturarlo.');
            }
            if (Firmas::segunda($o) !== '' && Firmas::turno($o) === 1) {   // primera de dos firmas: el PDF se arma cuando firme la segunda persona
                $sigue = Firmas::primera($o, FirmaAutografa::limpiarTrazo($png));
                Audit::record('oficios_sub_firma', 'correcto', 'Primera firma autógrafa del oficio #' . $o['id'] . ' · ' . $o['numero_texto']);
                $this->json(['ok' => true, 'sigue' => $sigue, 'url' => url('oficios/subdireccion/' . $o['id'])]);
            }
            $pdf = OficiosSub::pdfAutografa($o, FirmaAutografa::limpiarTrazo($png));
            if ($pdf === '') {
                throw new RuntimeException('No se pudo generar el PDF.');
            }
            $nombre = ($o['codigo'] ?: bin2hex(random_bytes(8))) . '.pdf';
            file_put_contents(self::carpeta() . '/' . $nombre, $pdf);
            Database::ejecutar(
                "UPDATE ofs_oficios SET estado = 'firmado', tipo_firma = 'autografa', firmado_por = ?, firmado_en = NOW(), pdf_firmado = ?, pdf_preparado = NULL, sha256 = ?,
                        cert_serie = NULL, cert_nombre = NULL, cert_emisor = NULL, cert_vigencia = NULL,
                        cadena_estado = 'Firma autógrafa digitalizada, con sello y trama de seguridad (sin certificado)' WHERE id = ? AND estado = 'en_firma'",
                [(int) Auth::id(), $nombre, hash('sha256', $pdf), (int) $o['id']]
            );
            if ($trazoId > 0) {
                Database::ejecutar('DELETE FROM ofs_trazos WHERE id = ?', [$trazoId]);
            }
            if (Firmas::segunda($o) !== '') {
                Trazos::borrarFirmas((int) $o['id']);
            }
            \App\Core\FirmaAusencia::registrar('oficio', (int) $o['id'], Auth::id(), hash('sha256', $pdf));
            OficiosSub::anotar((int) $o['id'], 'firmado', 'Firma autógrafa');
            try {
                Destinatarios::indexar((int) $o['id'], Destinatarios::conCopias($o));
                Entrega::enviar($o);
            } catch (\Throwable $e) {
                Audit::record('oficios_sub', 'error', 'No se pudo registrar a los destinatarios del oficio #' . $o['id'] . ': ' . $e->getMessage());
            }
            Audit::record('oficios_sub_firma', 'correcto', 'Firma autógrafa del oficio #' . $o['id'] . ' · ' . $o['numero_texto']);
            $this->json(['ok' => true, 'url' => url('oficios/subdireccion/' . $o['id'])]);
        } catch (RuntimeException $e) {
            Audit::record('oficios_sub_firma', 'error', 'Firma autógrafa del oficio #' . $o['id'] . ': ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    // ------------------------------------------------------------------ lugar de cada firma, antes de firmar

    public function lugarFirma(string $id): void
    {
        $this->redactar();
        header('Cache-Control: no-store, private');
        $o = $this->oficio($id, false, true);
        $mueve = Firmas::mueve($o);
        if (!$mueve) {
            redirigir('oficios/subdireccion/' . $o['id']);
        }
        $cual = (int) ($_GET['firma'] ?? 0);
        $cual = in_array($cual, $mueve, true) ? $cual : $mueve[0];
        $marcas = null;
        OficiosSub::pdf($o, true, null, $marcas);
        $firmantes = Firmas::firmantes($o);
        $otras = [];
        foreach ($firmantes as $i => $f) {
            if ($i + 1 !== $cual) {
                $otras[] = OficiosSub::cajaFirma($o, (array) $marcas, $i + 1) + ['texto' => 'Firma de ' . $f['nombre']];
            }
        }
        $this->vista('sub_lugar_firma', ['titulo' => 'Lugar de la firma · ' . ($o['numero_texto'] ?: 'borrador'), 'o' => $o, 'cual' => $cual, 'mueve' => $mueve, 'firmantes' => $firmantes, 'otras' => $otras,
            'caja' => OficiosSub::cajaFirma($o, (array) $marcas, $cual), 'movida' => Firmas::lugar($o, $cual) !== null]);
    }

    public function guardarLugarFirma(string $id): void
    {
        $this->redactar();
        $o = $this->oficio($id, false, true);
        $cual = (int) $this->post('firma');
        try {
            $caja = null;
            if ($this->post('automatico') !== '1') {
                $caja = \App\Modules\Titulacion\Services\FirmaArea::area($_POST['area_p'] ?? null, $_POST['area_x'] ?? null, $_POST['area_y'] ?? null, $_POST['area_w'] ?? null, $_POST['area_h'] ?? null);
                $marcas = null;
                OficiosSub::pdf($o, true, null, $marcas);
                $k = 72 / 25.4;
                if ($caja['p'] >= (int) $marcas['paginas'] || $caja['x'] + $caja['w'] > $marcas['ancho'] * $k + 1 || $caja['y'] + $caja['h'] > $marcas['alto'] * $k + 1) {
                    throw new RuntimeException('El recuadro debe quedar dentro de las hojas del oficio.');
                }
            }
            Firmas::guardarLugar((int) $o['id'], $cual, $caja, $this->post('version'));
            Audit::record('oficios_sub', 'correcto', 'Lugar de la firma ' . $cual . ' del oficio #' . $o['id']);
            flash('exito', $caja === null ? 'La firma vuelve a su lugar automático.' : 'Lugar guardado. Al firmar, solo o en lote, la firma irá ahí.');
            $this->json(['ok' => true, 'url' => url('oficios/subdireccion/' . $o['id'])]);
        } catch (RuntimeException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    // ------------------------------------------------------------------ corregir la firma de un oficio firmado

    public function corregirFirma(string $id): void
    {
        header('Cache-Control: no-store, private');
        $o = $this->oficio($id, true);
        if ($o['estado'] !== 'firmado' || $o['tipo_firma'] !== 'autografa' || Firmas::segunda($o) !== '') {
            flash('error', 'Solo se corrige la firma de un oficio firmado con garabato.');
            redirigir('oficios/subdireccion/' . $o['id']);
        }
        $marcas = null;
        OficiosSub::pdf($o, true, null, $marcas);
        $this->vista('sub_corregir_firma', ['titulo' => 'Corregir firma de ' . $o['numero_texto'], 'o' => $o, 'entregado' => OficiosSub::entregado($o), 'caja' => OficiosSub::cajaFirma($o, (array) $marcas),
            'selloListo' => $o['serie'] !== Areas::SUBDIRECCION || Sello::existe(), 'gsListo' => Rasterizador::ejecutable() !== null]);
    }

    public function firmaCorregir(string $id): void
    {
        $o = $this->oficio($id, true);
        if (AccessControl::limited('ofs_firma_auto:' . (int) Auth::id(), 15, 300)) {
            $this->json(['ok' => false, 'error' => 'Demasiados intentos. Espera unos minutos.'], 429);
        }
        @set_time_limit(180);
        try {
            if ($this->post('sha') !== (string) $o['sha256'] || ($this->post('sustituye') === '1') !== OficiosSub::entregado($o)) {
                throw new RuntimeException('El oficio cambió desde que abriste esta página. Recárgala.');
            }
            if ($o['serie'] === Areas::SUBDIRECCION && (!Sello::existe() || Sello::cargar() === null)) {
                throw new RuntimeException('Falta cargar el sello de la Subdirección en Configuración.');
            }
            $caja = \App\Modules\Titulacion\Services\FirmaArea::area($_POST['area_p'] ?? null, $_POST['area_x'] ?? null, $_POST['area_y'] ?? null, $_POST['area_w'] ?? null, $_POST['area_h'] ?? null);
            $sha = OficiosSub::corregirFirma($o, FirmaAutografa::limpiarTrazo(Trazos::png((string) ($_POST['trazo_png'] ?? ''))), $caja, $this->post('motivo'), self::carpeta());
            \App\Core\FirmaAusencia::registrar('oficio', (int) $o['id'], Auth::id(), $sha);
            Audit::record('oficios_sub_firma', 'correcto', 'Corrige la firma del oficio #' . $o['id'] . ' · ' . $o['numero_texto'] . ' · anula ' . substr((string) $o['sha256'], 0, 16));
            flash('exito', 'Oficio firmado de nuevo con el mismo número. La versión anterior quedó anulada.');
            $this->json(['ok' => true, 'url' => url('oficios/subdireccion/' . $o['id'])]);
        } catch (RuntimeException $e) {
            Audit::record('oficios_sub_firma', 'error', 'Corregir firma del oficio #' . $o['id'] . ': ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /** Aviso de la sustitución al destinatario: solo cuando lo pide quien firma. */
    public function avisarSustitucion(string $id): void
    {
        $o = $this->oficio($id, true);
        if ($o['estado'] !== 'firmado' || !OficiosSub::sustitucionSinAviso((int) $o['id'])) {
            flash('error', 'Este oficio no tiene un aviso pendiente.');
        } elseif (\App\Modules\Oficios\Services\Lote::entregaExterna($o)) {
            // Su correo sale por fuera de la plataforma: aquí solo se deja la notificación en su bandeja.
            $correo = $o['dest'] ? strtolower(Destinatarios::correoDe($o['dest'][0])) : '';
            if ($correo !== '') {
                \App\Modules\Notificaciones\Notificaciones::crear($correo, 'Oficio ' . $o['numero_texto'] . ' sustituido', 'Se emitió de nuevo el oficio ' . $o['numero_texto'] . ': ' . $o['asunto'] . '. La versión anterior queda sin efecto.', rtrim((string) App::config('app.url_publica', ''), '/') . '/eventos/oficios', 'oficios', null);
            }
            OficiosSub::anotar((int) $o['id'], 'aviso_sustitucion', $correo !== '' ? 'Notificación en su bandeja. El correo se envía por fuera de la plataforma.' : 'Sin correo del destinatario: avisarle por otro medio.');
            flash('exito', $correo !== '' ? 'Se dejó la notificación en su bandeja. El correo de este oficio se envía por fuera de la plataforma.' : 'El destinatario no tiene correo registrado: avísale por otro medio.');
        } else {
            $r = Entrega::enviar($o);
            flash($r === 'enviado' ? 'exito' : 'error', $r === 'enviado' ? 'Se avisó al destinatario y se le envió la versión nueva.' : 'No se pudo enviar el correo: hazle llegar el oficio por otro medio.');
            if ($r !== 'enviado') {
                OficiosSub::anotar((int) $o['id'], 'aviso_sustitucion', 'No salió por correo: hacérselo llegar por otro medio.');
            }
        }
        Audit::record('oficios_sub', 'correcto', 'Aviso de sustitución del oficio #' . $o['id']);
        redirigir('oficios/subdireccion/' . $o['id']);
    }

    /** Página del celular (sin sesión): se llega con el enlace de un solo uso del QR. */
    public function trazoPagina(string $token): void
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (AccessControl::limited('ofs_trazo|' . $ip, 40, 600)) {
            http_response_code(429);
            exit('Demasiados intentos. Intenta de nuevo en unos minutos.');
        }
        header('Cache-Control: no-store, private');
        header('X-Robots-Tag: noindex');
        $t = Trazos::porToken($token);
        if (!$t) {
            http_response_code(404);
        }
        $this->vista('sub_trazo', ['titulo' => 'Firma del oficio', 'numero' => $t['numero_texto'] ?? null, 'token' => $token], 'publico');
    }

    public function trazoRecibir(string $token): void
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (AccessControl::limited('ofs_trazo|' . $ip, 40, 600)) {
            $this->json(['ok' => false, 'error' => 'Demasiados intentos.'], 429);
        }
        try {
            Trazos::recibir($token, (string) ($_POST['trazo_png'] ?? ''));
            $this->json(['ok' => true]);
        } catch (RuntimeException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /** QR como SVG (para mostrarlo en pantalla). */
    private static function qrSvg(string $texto): string
    {
        $m = \App\Modules\Titulacion\Services\Qr::matriz($texto);
        $n = count($m);
        $r = '';
        foreach ($m as $f => $fila) {
            foreach ($fila as $c => $on) {
                if ($on) {
                    $r .= '<rect x="' . ($c + 2) . '" y="' . ($f + 2) . '" width="1.02" height="1.02"/>';
                }
            }
        }
        $l = $n + 4;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $l . ' ' . $l . '" shape-rendering="crispEdges" role="img" aria-label="Código QR para firmar desde el celular"><rect width="' . $l . '" height="' . $l . '" fill="#fff"/><g fill="#000">' . $r . '</g></svg>';
    }

    /** Reglas del certificado: vigente, para firmar, emitido por el SAT y del titular (por RFC, que nunca se muestra). */
    private function validarCertificado(array $c): void
    {
        $ahora = time();
        if ($c['desde'] > $ahora || $c['hasta'] < $ahora) {
            throw new RuntimeException('El certificado no está vigente.');
        }
        if (!$c['firma_digital']) {
            throw new RuntimeException('Este certificado no sirve para firmar documentos (¿es el de sellos digitales?).');
        }
        if (!$c['sat']) {
            throw new RuntimeException('El certificado no fue emitido por el SAT.');
        }
        $registrado = OficiosSub::rfcTitular();
        if ($registrado === '') {
            throw new RuntimeException('Falta registrar el RFC del titular en Oficios de la Subdirección → Configuración.');
        }
        if ($c['rfc'] === '' || !hash_equals($registrado, $c['rfc'])) {
            throw new RuntimeException('La e.firma no corresponde al titular de la Subdirección Académica.');
        }
    }

    /** Proveedor `por_firmar` de la bandeja única: los oficios que esperan la e.firma del titular. */
    public static function porFirmar(): array
    {
        if (!OficiosAccess::puedeFirmar()) {
            return [];
        }
        $r = [];
        foreach (Listado::entradas(OficiosSub::enFirma(), 'numero_asc') as $g) {
            $o = $g['filas'][0];
            if ($g['clave'] !== '' && OficiosAccess::puedeFirmarEnLote($o)) {
                // Un lote es un solo renglón: abre la firma en lote con sus oficios ya elegidos.
                $n = count($g['filas']);
                $r[] = ['tipo' => 'Oficio', 'texto' => 'Lote de ' . $n . ($n === 1 ? ' oficio' : ' oficios') . ' · ' . Listado::resumen($g['filas'])['asunto'] . ' · ' . $g['lote'],
                    'enlace' => 'oficios/subdireccion/firmar-lote?lote=' . rawurlencode($g['clave']), 'fecha' => min(array_column($g['filas'], 'enviado_en'))];
                continue;
            }
            foreach ($g['filas'] as $o) {
                $r[] = ['tipo' => 'Oficio', 'texto' => 'Oficio ' . $o['numero_texto'] . ' · ' . $o['asunto'],
                    'enlace' => 'oficios/subdireccion/' . (int) $o['id'] . '/firmar', 'fecha' => $o['enviado_en']];
            }
        }
        return $r;
    }

    // ------------------------------------------------------------------ configuración

    public function configuracion(): void
    {
        if (!OficiosAccess::puedeConfigurar()) {
            http_response_code(404);
            exit('No disponible.');
        }
        header('Cache-Control: no-store, private');
        $this->vista('sub_config', ['titulo' => 'Configuración de los oficios', 'rfc' => OficiosSub::rfcTitular() !== '',
            'certificados' => Database::todas('SELECT id, nombre, huella, creado_en FROM ofs_confianza ORDER BY id'),
            'sello' => Sello::existe(), 'selloVista' => Sello::existe() ? 'data:image/png;base64,' . base64_encode((string) Sello::cargar()) : null,
            'gs' => Rasterizador::ejecutable() !== null]);
    }

    public function guardarConfiguracion(): void
    {
        if (!OficiosAccess::puedeConfigurar()) {
            http_response_code(404);
            exit('No disponible.');
        }
        try {
            if (trim($this->post('rfc')) !== '') {
                OficiosSub::guardarRfcTitular($this->post('rfc'));
                flash('exito', 'RFC del titular registrado (cifrado; no se vuelve a mostrar).');
            }
            if ($this->post('quitar_sello') === '1') {
                Sello::quitar();
                flash('exito', 'Sello retirado.');
            }
            $fs = $_FILES['sello'] ?? null;
            if (is_array($fs) && ($fs['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file((string) $fs['tmp_name'])) {
                Sello::guardar((string) file_get_contents((string) $fs['tmp_name']));
                flash('exito', 'Sello cargado: se quitó el fondo y se guardó cifrado.');
            }
            foreach (['certificado' => $_FILES['certificado'] ?? null] as $f) {
                if (is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file((string) $f['tmp_name'])) {
                    OficiosSub::agregarCertificado((string) file_get_contents((string) $f['tmp_name']), (string) $f['name']);
                    flash('exito', 'Certificado agregado al kit de confianza.');
                }
            }
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('oficios/subdireccion/configuracion');
    }

    public function quitarCertificado(string $id): void
    {
        if (!OficiosAccess::puedeConfigurar() || !ctype_digit($id)) {
            http_response_code(404);
            exit('No disponible.');
        }
        Database::ejecutar('DELETE FROM ofs_confianza WHERE id = ?', [(int) $id]);
        Audit::record('oficios_config', 'correcto', 'Quita un certificado del kit de confianza');
        redirigir('oficios/subdireccion/configuracion');
    }

    // ------------------------------------------------------------------ páginas públicas

    public function verificar(string $codigo): void
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (AccessControl::limited('ofs_verificar|' . $ip, 60, 600)) {
            http_response_code(429);
            exit('Demasiadas consultas. Intenta de nuevo en unos minutos.');
        }
        header('Cache-Control: no-store, private');
        $codigo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo) ?? '');
        $o = OficiosSub::porCodigo($codigo);
        $comprobacion = null;
        if ($o && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($_GET['sha'])) {
            $comprobacion = hash_equals((string) $o['sha256'], strtolower(preg_replace('/[^0-9a-f]/i', '', (string) $_GET['sha']) ?? ''));
        }
        if ($o === null) {
            http_response_code(404);
        }
        $this->vista('sub_verificar', ['titulo' => 'Verificación de oficios', 'o' => $o, 'codigo' => $codigo, 'comprobacion' => $comprobacion, 'firmantes' => $o ? Firmas::firmantes($o) : []],
            Auth::usuario() ? 'app' : 'publico');
    }

    public function confianza(): void
    {
        $this->vista('sub_confianza', ['titulo' => 'Kit de confianza del SAT', 'certificados' => Database::todas('SELECT id, nombre, huella FROM ofs_confianza ORDER BY id')],
            Auth::usuario() ? 'app' : 'publico');
    }

    /** Descarga un certificado del kit en formato .cer (DER). */
    public function descargarCertificado(string $id): void
    {
        $c = ctype_digit($id) ? Database::una('SELECT nombre, pem FROM ofs_confianza WHERE id = ?', [(int) $id]) : null;
        if (!$c) {
            http_response_code(404);
            exit('No encontrado.');
        }
        $der = base64_decode((string) preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', (string) $c['pem']), true);
        header('Content-Type: application/pkix-cert');
        header('Content-Disposition: attachment; filename="' . (preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $c['nombre']) ?: 'certificado') . '.cer"');
        header('Content-Length: ' . strlen((string) $der));
        echo $der;
        exit;
    }
}
