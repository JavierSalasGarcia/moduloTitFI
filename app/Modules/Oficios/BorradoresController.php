<?php
declare(strict_types=1);

namespace App\Modules\Oficios;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\LemaAnual;
use App\Modules\Oficios\Services\Areas;
use App\Modules\Oficios\Services\Borradores;
use App\Modules\Oficios\Services\Firmas;
use App\Modules\Oficios\Services\Implicados;
use App\Modules\Oficios\Services\Listado;
use App\Modules\Oficios\Services\Lote;
use App\Modules\Oficios\Services\OficiosSub;
use App\Modules\Oficios\Services\Versiones;
use App\Modules\Titulacion\Services\NumeroOficio;
use RuntimeException;

/**
 * Borradores compartidos (docs/OFICIOS.md, «Borradores»): la lista a un lado y el oficio en la hoja al otro. Lo usan quien redacta y quien firma
 * en el área; cada quien ve lo que cambió la otra persona.
 */
final class BorradoresController extends Controller
{
    private function permiso(): void
    {
        if (!OficiosAccess::puedeRedactar()) {
            Audit::record('oficios_sub', 'denegado');
            http_response_code(404);
            exit('No disponible.');
        }
        header('Cache-Control: no-store, private');
    }

    private function oficio(string $id): array
    {
        $this->permiso();
        $o = ctype_digit($id) ? OficiosSub::obtener((int) $id) : null;
        if (!$o || !OficiosAccess::puedeRedactarOficio($o)) {
            http_response_code(404);
            exit('Oficio no encontrado.');
        }
        return $o;
    }

    private function json(array $d, int $codigo = 200): never
    {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($d, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function index(): void
    {
        $this->permiso();
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
        $acta = mb_substr(trim((string) ($_GET['acta'] ?? '')), 0, 120);
        $soloNuevos = ($_GET['ver'] ?? '') === 'cambios';
        $id = (string) ($_GET['id'] ?? '');
        $o = ctype_digit($id) ? OficiosSub::obtener((int) $id) : null;
        $o = $o && OficiosAccess::puedeVerOficio($o) ? $o : null;
        $estado = (string) ($_GET['estado'] ?? ($o['estado'] ?? 'borrador'));
        $estado = isset(OficiosSub::ESTADOS[$estado]) ? $estado : 'borrador';

        $todos = OficiosSub::lista('', $q);
        $actas = array_values(array_unique(array_filter(array_column($todos, 'acta'))));
        if ($acta !== '') {
            $todos = array_values(array_filter($todos, static fn(array $f): bool => (string) $f['acta'] === $acta));
        }
        $conteos = array_count_values(array_column($todos, 'estado'));
        $filas = array_values(array_filter($todos, static fn(array $f): bool => $f['estado'] === $estado));
        // Antes de marcar este como visto, para que la lista todavía diga que cambió al abrirlo.
        $novedades = Versiones::novedades(array_column($filas, 'id'));
        $nuevos = count(array_filter($novedades, static fn(array $n): bool => $n['nuevo']));
        if ($soloNuevos) {
            $filas = array_values(array_filter($filas, static fn(array $f): bool => !empty($novedades[(int) $f['id']]['nuevo']) || ($o && (int) $f['id'] === (int) $o['id'])));
        }
        $ids = array_map('intval', array_column($filas, 'id'));
        $lugar = $o ? array_search((int) $o['id'], $ids, true) : false;
        $paginas = max(1, (int) ceil(count($filas) / Listado::POR_PAGINA));
        $pagina = isset($_GET['pagina']) ? (int) $_GET['pagina'] : ($lugar === false ? 1 : intdiv($lugar, Listado::POR_PAGINA) + 1);
        $pagina = max(1, min($paginas, $pagina));

        $d = ['titulo' => 'Borradores de oficios', 'estado' => $estado, 'q' => $q, 'acta' => $acta, 'actas' => $actas, 'soloNuevos' => $soloNuevos, 'nuevos' => $nuevos, 'conteos' => $conteos,
            'filas' => array_slice($filas, ($pagina - 1) * Listado::POR_PAGINA, Listado::POR_PAGINA), 'novedades' => $novedades, 'total' => count($filas), 'pagina' => $pagina, 'paginas' => $paginas,
            'huella' => OficiosSub::huella(), 'o' => $o, 'lugar' => $lugar === false ? 0 : $lugar + 1, 'antes' => $lugar ? $ids[$lugar - 1] : null, 'despues' => $lugar !== false && isset($ids[$lugar + 1]) ? $ids[$lugar + 1] : null];
        if ($o) {
            $c = Versiones::contenido($o);
            $visto = Versiones::visto((int) $o['id']);
            $d += ['c' => $c, 'token' => Versiones::token($o), 'redacta' => OficiosAccess::puedeRedactarOficio($o), 'editable' => Borradores::editable($o) && OficiosAccess::puedeRedactarOficio($o),
                'desde' => $visto['antes'] !== null && !empty($novedades[(int) $o['id']]['nuevo']) ? Versiones::comparar(($visto['antes'] ? Versiones::de((int) $o['id'], $visto['antes']) : Versiones::original((int) $o['id'])) ?? $c, $c) : '',
                'ultimo' => $novedades[(int) $o['id']] ?? null, 'hoja' => self::hoja($o), 'firmas' => Firmas::elegible($o) ? Firmas::opciones($o) : [], 'tipos' => Firmas::tipos($o),
                'esLibre' => ($o['plantilla'] ?? 'libre') === 'libre'];
        }
        $this->vista('sub_borradores', $d);
    }

    /** Lo que la hoja muestra sin que se edite ahí: lugar y fecha, número, leyenda del año y quién firma. */
    private static function hoja(array $o): array
    {
        $fecha = (string) ($o['fecha'] ?: (Lote::fecha($o) ?? date('Y-m-d')));
        $anio = substr($fecha, 0, 4);
        $meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return ['fecha' => 'Toluca, Estado de México, a ' . (int) substr($fecha, 8, 2) . ' de ' . $meses[(int) substr($fecha, 5, 2)] . ' de ' . $anio,
            'numero' => (string) ($o['numero_texto'] ?: str_replace(['{n}', '{AAAA}'], ['___', $anio], NumeroOficio::formato(Firmas::serieNumero($o)))),
            'lema' => implode(' ', LemaAnual::lineas((int) $anio)),
            'firmantes' => array_map(static fn(array $f): array => ['nombre' => $f['nombre'], 'cargo' => implode(' ', $f['cargo'])], Firmas::firmantes($o))];
    }

    /** Sondeo de la pantalla abierta: conteos, si cambió la lista, si otra persona cambió este oficio y quién más lo tiene abierto. */
    public function estado(): void
    {
        $this->permiso();
        $r = ['ok' => true, 'huella' => OficiosSub::huella()];
        $id = (string) ($_GET['id'] ?? '');
        $o = ctype_digit($id) ? OficiosSub::obtener((int) $id) : null;
        if ($o && OficiosAccess::puedeVerOficio($o)) {
            $n = Versiones::novedades([(int) $o['id']])[(int) $o['id']] ?? null;
            $r += ['token' => Versiones::token($o), 'presentes' => Versiones::presentes((int) $o['id']), 'quien' => $n && $n['nuevo'] ? $n['nombre'] : ''];
        }
        $this->json($r);
    }

    private function contenidoPost(): array
    {
        return ['asunto' => $this->post('asunto'), 'cuerpo' => (string) ($_POST['cuerpo_html'] ?? ''), 'nombre' => $this->post('dest_nombre'), 'cargo' => (string) ($_POST['dest_cargo'] ?? ''), 'correo' => $this->post('dest_correo'),
            'copias' => (array) ($_POST['ccp'] ?? []), 'modo' => $this->post('firmas'), 'consejos' => $this->post('firma_consejos') === '1', 'tipo' => $this->post('tipo') !== '' ? $this->post('tipo') : null,
            'fecha' => isset($_POST['fecha_oficio']) ? $this->post('fecha_oficio') : null, 'acta' => isset($_POST['acta']) ? $this->post('acta') : null, 'caso' => isset($_POST['caso']) ? $this->post('caso') : null,
            'implicados' => isset($_POST['implicados']) ? Implicados::leer($_POST['implicados']) : null];
    }

    /** Guardado automático. Si otra persona lo cambió mientras tanto no guarda nada: responde 409 con la comparación. */
    public function guardar(string $id): void
    {
        $o = $this->oficio($id);
        try {
            $mio = $this->contenidoPost();
        } catch (RuntimeException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        $this->responder((int) $o['id'], $mio, $this->post('token'));
    }

    private function responder(int $id, array $c, string $token): never
    {
        try {
            $r = Borradores::guardar($id, $c, $token);
        } catch (RuntimeException | \InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        $o = $r['oficio'];
        if ($r['conflicto']) {
            if (!$o) {
                $this->json(['ok' => false, 'error' => 'Este oficio ya no existe.'], 404);
            }
            $c['cuerpo'] = OficiosSub::limpiarCuerpo($c['cuerpo']);
            $c['copias'] = array_values(array_filter($c['copias'], static fn($x): bool => is_array($x) && trim((string) ($x['nombre'] ?? '')) !== ''));
            $actual = Versiones::contenido($o);
            $this->json(['ok' => false, 'conflicto' => true, 'token' => Versiones::token($o), 'editable' => Borradores::editable($o), 'quien' => Versiones::novedades([$id])[$id]['nombre'] ?? 'Otra persona',
                'diferencia' => Versiones::comparar($actual, array_filter($c, static fn($v): bool => $v !== null) + $actual), 'error' => 'Otra persona cambió este oficio mientras lo editabas.'], 409);
        }
        $this->json(['ok' => true, 'token' => Versiones::token($o), 'hora' => date('H:i'), 'hoja' => self::hoja($o)]);
    }

    /** Versiones del oficio y lo que cambió en una de ellas respecto a la anterior. */
    public function cambios(string $id): void
    {
        $o = $this->oficio($id);
        $oid = (int) $o['id'];
        $lista = Versiones::lista($oid);
        $ids = array_map('intval', array_column($lista, 'id'));
        $v = (int) ($_GET['v'] ?? ($ids[0] ?? 0));
        $i = array_search($v, $ids, true);
        $previa = $i !== false && isset($ids[$i + 1]) ? Versiones::de($oid, $ids[$i + 1]) : null;
        $this->json(['ok' => true, 'version' => $i === false ? 0 : $v, 'actual' => $i === 0,
            'versiones' => array_map(static fn(array $x, int $k): array => ['id' => (int) $x['id'], 'quien' => (string) ($x['nombre'] ?? ''), 'en' => date('d/m/Y H:i', strtotime((string) $x['actualizado_en'])), 'original' => $k === count($lista) - 1], $lista, array_keys($lista)),
            'html' => $previa !== null ? Versiones::comparar($previa, Versiones::de($oid, $v) ?? $previa) : '']);
    }

    /** Vuelve a poner en el borrador lo que decía una versión anterior; lo actual queda como versión. */
    public function recuperar(string $id): void
    {
        $o = $this->oficio($id);
        $c = Versiones::de((int) $o['id'], (int) $this->post('v'));
        if ($c === null) {
            $this->json(['ok' => false, 'error' => 'No se encontró esa versión.'], 404);
        }
        // Lo que ya no se puede cambiar (área o tipo de un oficio con número) se queda como está.
        if (!isset(Firmas::opciones($o)[$c['modo']]) || !isset(Firmas::tipos($o)[$c['tipo']])) {
            $c['modo'] = '';
        }
        $this->responder((int) $o['id'], $c, $this->post('token'));
    }

    public function regresar(string $id): void
    {
        $o = $this->oficio($id);
        try {
            Borradores::regresar((int) $o['id']);
            Audit::record('oficios_sub', 'correcto', 'Regresa a borrador el oficio #' . $o['id'] . ' · ' . $o['numero_texto']);
            flash('exito', 'El oficio ' . $o['numero_texto'] . ' volvió a borrador y conserva su número. Cuando lo termines, envíalo otra vez a firma.');
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('oficios/subdireccion/borradores?id=' . $o['id']);
    }
}
