<?php
declare(strict_types=1);

namespace App\Modules\Oficios;

use App\Core\AccessControl;
use App\Core\App;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\CalendarioEscolar;
use App\Core\Controller;
use App\Core\Database;
use App\Modules\Notificaciones\Notificaciones;
use App\Modules\Oficios\Services\Areas;
use App\Modules\Oficios\Services\AvisoLote;
use App\Modules\Oficios\Services\Confirmacion;
use App\Modules\Oficios\Services\Cursos;
use App\Modules\Oficios\Services\Destinatarios;
use App\Modules\Oficios\Services\Lote;
use App\Modules\Oficios\Services\LoteEntrada;
use App\Modules\Oficios\Services\OficiosSub;
use RuntimeException;

/**
 * Oficios por lote a partir de una lista de profesores (docs/OFICIOS.md, «Oficios por lote»): muestra, borradores, avance y aviso dentro de
 * Traza FI. Lo usan los asistentes por el MCP (receta «oficio_lote»). Enviar a firma y firmar son las pantallas de siempre. Responde JSON.
 */
final class LoteController extends Controller
{
    private const PAGINA = 100;
    private const AVISOS = 60;

    private function redactar(): void
    {
        if (!OficiosAccess::puedeRedactar()) {
            Audit::record('oficios_sub', 'denegado');
            http_response_code(404);
            exit('No disponible.');
        }
    }

    private function json(array $datos, int $codigo = 200): never
    {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** Qué se haría, sin guardar nada. Con `muestra` = una situación, el PDF de ejemplo de su primera persona. */
    public function previa(): void
    {
        $this->redactar();
        try {
            $e = LoteEntrada::leer($_POST);
            $grupo = (string) $this->post('muestra');
            if ($grupo === '') {
                $f = OficiosSub::firmante($e['serie']);
                $this->json(['ok' => true, 'lote' => $e['lote'], 'area' => Areas::de($e['serie'])['nombre'], 'fecha' => $e['op']['fecha'], 'asunto' => $e['op']['asunto'],
                    'firma' => $f['nombre'], 'entrega' => $e['op']['entrega_externa'] ? 'externa' : 'plataforma', 'confirmar' => $e['op']['confirmar']] + $e['informe']);
            }
            $p = array_values(array_filter($e['personas'], static fn(array $x): bool => $x['grupo'] === $grupo))[0] ?? null;
            if ($p === null) {
                throw new RuntimeException('No hay nadie en la situación «' . $grupo . '».');
            }
            $bytes = OficiosSub::pdf(['id' => 0, 'serie' => $e['serie'], 'plantilla' => Lote::PLANTILLA, 'datos' => json_encode(Lote::opciones($e['lote'], $e['op'], $p)), 'codigo' => null, 'fecha' => null,
                'numero_texto' => null, 'asunto' => strtr($e['op']['asunto'], Lote::sustituciones($p)), 'cuerpo_html' => strtr($p['cuerpo'], Lote::sustituciones($p)), 'ccp' => null,
                'dest' => [['nombre' => Lote::nombre($p), 'cargo' => $e['op']['cargo'], 'dependencia' => '']]], true);
        } catch (RuntimeException | \InvalidArgumentException $x) {
            $this->json(['ok' => false, 'error' => $x->getMessage()], 422);
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="muestra-' . $e['lote'] . '.pdf"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, private');
        echo $bytes;
        exit;
    }

    public function crear(): void
    {
        $this->redactar();
        try {
            $e = LoteEntrada::leer($_POST);
            if ($e['informe']['ambiguos']) {
                throw new RuntimeException('No se creó nada: hay nombres que coinciden con más de un profesor. Indica el id de cada uno: '
                    . implode(', ', array_column($e['informe']['ambiguos'], 'nombre')) . '.');
            }
            @set_time_limit(180);
            $r = Lote::crear($e['lote'], $e['op'], $e['personas'], (int) Auth::id(), $e['serie']);
        } catch (RuntimeException | \InvalidArgumentException $x) {
            $this->json(['ok' => false, 'error' => $x->getMessage()], 422);
        }
        $this->json(['ok' => true, 'lote' => $e['lote'], 'creados' => count($r['creados']), 'actualizados' => $r['actualizados'], 'ya_existian' => $r['existentes'], 'estado' => 'borrador']);
    }

    /** Los oficios del lote que la persona puede ver, de 100 en 100. @return array<int,array> */
    private function delLote(string $clave): array
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{2,39}$/D', $clave)) {
            return [];
        }
        $r = [];
        foreach (Database::todas("SELECT * FROM ofs_oficios WHERE plantilla = ? AND datos LIKE ? AND estado <> 'cancelado' ORDER BY id", [Lote::PLANTILLA, '%"lote":"' . $clave . '"%']) as $o) {
            if ((Lote::datos($o)['lote'] ?? '') === $clave && OficiosAccess::puedeRedactarOficio($o)) {
                $r[] = $o;
            }
        }
        return $r;
    }

    public function estado(string $clave): void
    {
        $this->redactar();
        $todos = $this->delLote($clave);
        if (!$todos) {
            $this->json(['ok' => false, 'error' => 'No hay ningún lote con esa clave.'], 404);
        }
        $avisados = array_flip(array_map('intval', array_column(Database::todas("SELECT DISTINCT h.oficio_id FROM ofs_historial h JOIN ofs_oficios o ON o.id = h.oficio_id
            WHERE h.accion = 'correo' AND o.plantilla = ?", [Lote::PLANTILLA]), 'oficio_id')));
        $confirmados = Confirmacion::de(array_map('intval', array_column($todos, 'id')));
        $elegidos = Cursos::elegidos(array_map('intval', array_column($todos, 'id')));
        $desde = max(0, (int) ($_GET['desde'] ?? 0));
        $filas = [];
        foreach (array_slice($todos, $desde, self::PAGINA) as $o) {
            $d = (json_decode((string) $o['destinatarios'], true) ?: [])[0] ?? [];
            $filas[] = ['id' => (int) $o['id'], 'estado' => $o['estado'], 'numero' => (string) $o['numero_texto'], 'nombre' => (string) ($d['nombre'] ?? ''),
                'correo' => Destinatarios::correoDe($d), 'grupo' => (string) (Lote::datos($o)['grupo'] ?? ''), 'avisado' => isset($avisados[(int) $o['id']]),
                'enlace' => $o['estado'] === 'firmado' ? Confirmacion::enlace((int) $o['id']) : '', 'confirmado' => $confirmados[(int) $o['id']] ?? null]
                + (Cursos::de($o) ? ['cursos_elegidos' => $elegidos[(int) $o['id']] ?? []] : []);
        }
        $sig = $desde + self::PAGINA;
        $this->json(['ok' => true, 'lote' => $clave, 'fecha' => Lote::fecha($todos[0]), 'asunto' => $todos[0]['asunto'], 'total' => count($todos), 'por_estado' => array_count_values(array_column($todos, 'estado')),
            'confirmados' => count($confirmados), 'vacaciones' => CalendarioEscolar::enVacaciones(),
            'oficios' => $filas, 'siguiente' => $sig < count($todos) ? $sig : null]);
    }

    /** Quién dio por recibido su oficio y a cuáles cursos asistirá, en los lotes que proponen cursos. */
    public function cursos(string $clave): void
    {
        $this->redactar();
        $todos = array_values(array_filter($this->delLote($clave), static fn(array $o): bool => Cursos::de($o) !== []));
        if (!$todos) {
            http_response_code(404);
            \App\Core\View::render('errores/403', ['titulo' => 'Página no encontrada']);
            return;
        }
        $ids = array_map('intval', array_column($todos, 'id'));
        $hechos = Confirmacion::de($ids);
        $elegidos = Cursos::elegidos($ids);
        $r = ['total' => count($todos), 'firmados' => 0, 'recibidos' => count($hechos), 'eligieron' => count($elegidos), 'cursos' => [], 'sin_elegir' => [], 'sin_recibir' => []];
        foreach ($todos as $o) {
            $id = (int) $o['id'];
            $nombre = (string) ((json_decode((string) $o['destinatarios'], true) ?: [])[0]['nombre'] ?? '');
            $r['firmados'] += (int) ($o['estado'] === 'firmado');
            foreach (Cursos::de($o) as $k => $c) {
                $r['cursos'][$k] ??= $c + ['personas' => []];
                if (in_array((string) $k, $elegidos[$id] ?? [], true)) {
                    $r['cursos'][$k]['personas'][$id] = $nombre;
                }
            }
            if (!isset($hechos[$id])) {
                $r['sin_recibir'][$id] = $nombre;
            } elseif (!isset($elegidos[$id])) {
                $r['sin_elegir'][$id] = $nombre;
            }
        }
        uasort($r['cursos'], static fn(array $a, array $b): int => [$a['inicio'], $a['titulo']] <=> [$b['inicio'], $b['titulo']]);
        $this->vista('sub_lote_cursos', ['titulo' => 'Recibidos y cursos elegidos', 'clave' => $clave, 'asunto' => (string) $todos[0]['asunto'], 'r' => $r]);
    }

    /** Marca (o, con `quitar`, desmarca) a mano a quien avisó por otro medio que ya lo hizo. */
    public function confirmarAMano(string $clave): void
    {
        $this->redactar();
        $ids = array_values(array_unique(array_map('intval', (array) ($_POST['ids'] ?? []))));
        $suyos = array_column($this->delLote($clave), null, 'id');
        if (!$ids || count($ids) > self::PAGINA || array_diff($ids, array_keys($suyos))) {
            $this->json(['ok' => false, 'error' => 'Indica de 1 a ' . self::PAGINA . ' oficios de este lote.'], 422);
        }
        $quitar = $this->post('quitar') === '1';
        $n = 0;
        foreach ($ids as $id) {
            if ($suyos[$id]['estado'] === 'firmado') {
                $n += (int) Confirmacion::poner($id, !$quitar, 'Registrado por el área que emite.');
            }
        }
        $this->json(['ok' => true, 'cambiados' => $n]);
    }

    private function tope(): void
    {
        if (AccessControl::limited('ofs_confirmar|' . (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 300, 600)) {   // el campus sale por pocas direcciones
            http_response_code(429);
            exit('Demasiadas consultas. Intenta de nuevo en unos minutos.');
        }
        header('Cache-Control: no-store, private');
        header('X-Robots-Tag: noindex');
        header('Referrer-Policy: same-origin');
    }

    /** Página del enlace personal. Abrirla no registra nada: algunos correos abren solos los enlaces. */
    public function confirmarPagina(string $token): void
    {
        $this->tope();
        if ($token === Cursos::MUESTRA || (($c = Confirmacion::porToken($token)) && Cursos::de($c))) {
            $this->paginaCursos($token, $c ?? null);
            return;
        }
        $muestra = $token === Confirmacion::MUESTRA;
        $o = $muestra ? ['id' => 0, 'serie' => Areas::SUBDIRECCION, 'numero_texto' => 'de ejemplo', 'asunto' => 'Asunto del oficio',
            'destinatarios' => json_encode([['nombre' => 'Nombre Apellido Apellido']])] : Confirmacion::porToken($token);
        if (!$o) {
            http_response_code(404);
        }
        $this->vista('sub_confirmar', ['titulo' => $o ? 'Avisar que ya lo hice' : 'Página no encontrada', 'o' => $o, 'token' => $token, 'muestra' => $muestra,
            'iniciales' => $o ? Confirmacion::iniciales((string) ((json_decode((string) $o['destinatarios'], true) ?: [])[0]['nombre'] ?? '')) : '',
            'hecho' => $o && Confirmacion::de([(int) $o['id']]) !== [], 'invitar' => $o && !Auth::id(),
            'pagos' => $o && !Auth::id() ? \App\Modules\Herramientas\PagosProfesor::anuncio() : ''], 'publico');
    }

    /** Página de un oficio que propone cursos. Sin oficio, el ejemplo. @param ?string[] $marcados lo que se acaba de enviar, si hubo un error */
    private function paginaCursos(string $token, ?array $o, ?array $marcados = null, string $error = ''): void
    {
        $muestra = $o === null;
        $o ??= ['id' => 0, 'serie' => Areas::SUBDIRECCION, 'plantilla' => Lote::PLANTILLA, 'numero_texto' => 'de ejemplo', 'asunto' => 'Asunto del oficio', 'destinatarios' => json_encode([['nombre' => 'Nombre Apellido Apellido']]),
            'datos' => json_encode(['inscripcion' => 'https://didepa.uaemex.mx/SIGAD/', 'cursos' => [
                ['clave' => 'A', 'titulo' => 'Curso de ejemplo en línea', 'linea' => 'Digital', 'modalidad' => 'En línea', 'inicio' => date('Y') . '-02-10', 'fin' => date('Y') . '-06-25', 'horario' => 'Mayormente asíncrono'],
                ['clave' => 'B', 'titulo' => 'Curso de ejemplo presencial', 'linea' => 'Transversal', 'modalidad' => 'Presencial', 'inicio' => date('Y') . '-06-01', 'fin' => date('Y') . '-06-05', 'horario' => 'Lunes a viernes, de 9:00 a 14:00 h']]])];
        $id = (int) $o['id'];
        $cursos = Cursos::de($o);
        $elegidos = array_values(array_intersect(Cursos::elegidos([$id])[$id] ?? [], array_map('strval', array_keys($cursos))));
        $this->vista('sub_cursos', ['titulo' => 'Confirmar de recibido', 'o' => $o, 'token' => $token, 'muestra' => $muestra, 'cursos' => $cursos, 'elegidos' => $elegidos, 'marcados' => $marcados ?? $elegidos,
            'error' => $error, 'hecho' => Confirmacion::de([$id])[$id] ?? '', 'invitar' => !Auth::id(), 'pagos' => Auth::id() ? '' : \App\Modules\Herramientas\PagosProfesor::anuncio(),
            'iniciales' => Confirmacion::iniciales((string) ((json_decode((string) $o['destinatarios'], true) ?: [])[0]['nombre'] ?? ''))], 'publico');
    }

    /** Archivo de calendario con los cursos que eligió quien tiene ese enlace. */
    public function calendario(string $token): void
    {
        $this->tope();
        $o = Confirmacion::porToken($token);
        $suyos = $o ? array_intersect_key(Cursos::de($o), array_flip(Cursos::elegidos([(int) $o['id']])[(int) $o['id']] ?? [])) : [];
        if (!$suyos) {
            redirigir('oficios/confirmar/' . ($o ? $token : 'no'));
        }
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="mis-cursos.ics"');
        header('X-Content-Type-Options: nosniff');
        echo Cursos::ics($o, $suyos);
        exit;
    }

    public function confirmarRecibir(string $token): void
    {
        $this->tope();
        $o = Confirmacion::porToken($token);
        $cursos = $o ? Cursos::de($o) : [];
        if ($cursos && $this->post('solo_recibido') !== '1') {
            $claves = array_values(array_intersect(array_map('strval', array_keys($cursos)), array_filter((array) ($_POST['cursos'] ?? []), 'is_string')));
            $falta = Cursos::falta($cursos, $claves);
            if ($falta !== '') {
                http_response_code(422);
                $this->paginaCursos($token, $o, $claves, $falta);
                return;
            }
            Cursos::elegir($o, $claves);
        } elseif ($cursos) {
            Confirmacion::poner((int) $o['id'], true, 'El destinatario confirmó de recibido en su enlace.');
        } elseif ($o) {
            Confirmacion::poner((int) $o['id'], true, 'El destinatario pulsó «Ya lo hice» en su enlace.');
        }
        redirigir('oficios/confirmar/' . ($o ? $token : 'no'));
    }

    /** Aviso dentro de Traza FI a quienes ya se les mandó su oficio por fuera. Repetible: a nadie se le avisa dos veces. No manda correo. */
    public function avisar(string $clave): void
    {
        $this->redactar();
        $ids = array_values(array_unique(array_map('intval', (array) ($_POST['ids'] ?? []))));
        if (!$ids || count($ids) > self::AVISOS) {
            $this->json(['ok' => false, 'error' => 'Indica de 1 a ' . self::AVISOS . ' oficios por vez.'], 422);
        }
        $r = ['ok' => true, 'avisados' => 0, 'ya_avisados' => 0, 'omitidos' => []];
        $suyos = array_column($this->delLote($clave), null, 'id');
        foreach ($ids as $id) {
            $o = $suyos[$id] ?? null;
            if (!$o || $o['estado'] !== 'firmado' || !Lote::entregaExterna($o) || (string) $o['fecha'] > date('Y-m-d')) {
                $r['omitidos'][] = $id;
                continue;
            }
            if (Database::valor("SELECT 1 FROM ofs_historial WHERE oficio_id = ? AND accion = 'correo' LIMIT 1", [$id])) {
                $r['ya_avisados']++;
                continue;
            }
            $correo = Destinatarios::correoDe((json_decode((string) $o['destinatarios'], true) ?: [])[0] ?? []);
            if ($correo === '' || (!AvisoLote::avisado($id) && !Notificaciones::crear($correo, 'Oficio ' . $o['numero_texto'] . ' de la ' . (Areas::de((string) $o['serie'])['nombre'] ?? 'Facultad de Ingeniería'),
                'Se le envió por correo el oficio «' . $o['asunto'] . '». También puede verlo en su bandeja de Oficios.', rtrim((string) App::config('app.url_publica', ''), '/') . '/eventos/oficios', 'oficios', null))) {
                $r['omitidos'][] = $id;
                continue;
            }
            OficiosSub::anotar($id, 'correo', 'Enviado por fuera de la plataforma, con notificación en Traza FI.');
            $r['avisados']++;
        }
        Audit::record('oficios_sub', 'correcto', 'Lote «' . $clave . '»: ' . $r['avisados'] . ' aviso(s) de entrega');
        $this->json($r);
    }
}
