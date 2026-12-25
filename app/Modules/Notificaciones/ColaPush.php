<?php
declare(strict_types=1);

namespace App\Modules\Notificaciones;

use App\Core\AccessControl;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Despues;
use App\Core\WebPush;

/**
 * Cola de notificaciones push (docs/COLA_DE_ENVIOS.md).
 *
 * Lo que se pide en una petición forma un lote. Si el lote llega a más personas suscritas que el ajuste
 * push_umbral_escalonar (500), se reparte en grupos por la inicial del apellido (A, B, C…) separados por
 * push_minutos_entre_grupos (5); si no, todo sale de inmediato. Se envía en segundo plano, después de responder, y lo
 * que quede lo toma la siguiente visita al sitio (como mucho una vez por minuto) o el cron de /notificaciones/envios/procesar.
 * Los fallos temporales se reintentan hasta 5 veces, cada vez más espaciados.
 */
final class ColaPush
{
    public const INTENTOS = 5;
    private const TANDA = 40;

    /** @param array<int,array{0:int[],1:string,2:string,3:string}> $envios [ids, título, cuerpo, url] */
    public static function encolar(array $envios): ?string
    {
        if (!$envios) {
            return null;
        }
        return AccessControl::internal(static function () use ($envios): ?string {
            $filas = [];
            foreach ($envios as [$ids, $titulo, $cuerpo, $url]) {
                foreach (array_chunk($ids, 500) as $parte) {
                    foreach (Database::todas('SELECT id, usuario_id FROM push_suscripciones WHERE usuario_id IN (' . implode(',', array_map('intval', $parte)) . ')') as $s) {
                        $filas[] = [(int) $s['id'], (int) $s['usuario_id'], $titulo, $cuerpo, $url];
                    }
                }
            }
            if (!$filas) {
                return null;
            }
            $personas = array_values(array_unique(array_column($filas, 1)));
            $umbral = max(1, (int) (self::ajuste('push_umbral_escalonar') ?? 500));
            $minutos = max(0, (int) (self::ajuste('push_minutos_entre_grupos') ?? 5));
            $grupo = [];
            $desfase = [];
            if (count($personas) > $umbral) {
                $grupo = self::iniciales($personas);
                $orden = array_values(array_unique($grupo));
                usort($orden, [self::class, 'compararInicial']);
                foreach ($orden as $i => $g) {
                    $desfase[$g] = $i * $minutos;
                }
            }
            $lote = date('YmdHis') . '-' . bin2hex(random_bytes(4));
            $ahora = time();
            foreach (array_chunk($filas, 200) as $parte) {
                $valores = [];
                $params = [];
                foreach ($parte as [$sid, $uid, $titulo, $cuerpo, $url]) {
                    $g = $grupo[$uid] ?? null;
                    $valores[] = '(?, ?, ?, ?, ?, ?, ?, ?)';
                    array_push($params, $lote, $sid, $uid, mb_substr($titulo, 0, 160), mb_substr($cuerpo, 0, 400), mb_substr($url, 0, 500), $g,
                        date('Y-m-d H:i:s', $ahora + 60 * ($g !== null ? ($desfase[$g] ?? 0) : 0)));
                }
                Database::ejecutar('INSERT INTO push_cola (lote, suscripcion_id, usuario_id, titulo, cuerpo, url, grupo, enviar_desde) VALUES ' . implode(', ', $valores), $params);
            }
            Audit::record('notificaciones::push_encolado', 'correcto', 'Lote ' . $lote . ': ' . count($filas) . ' dispositivo(s) de ' . count($personas) . ' persona(s)' . ($desfase ? ', en ' . count($desfase) . ' grupos por apellido' : ''));
            return $lote;
        });
    }

    /** Manda lo que ya toca, hasta agotar el tiempo. @return int notificaciones atendidas */
    public static function procesar(int $segundos = 25): int
    {
        $hasta = microtime(true) + $segundos;
        self::marcarPaso();
        return AccessControl::internal(static function () use ($hasta): int {
            $n = 0;
            // Lo que quedó «enviando» de un proceso que se interrumpió vuelve a la fila.
            Database::ejecutar("UPDATE push_cola SET estado = 'pendiente', toma = NULL WHERE estado = 'enviando' AND tomado_en < NOW() - INTERVAL 10 MINUTE");
            while (microtime(true) < $hasta) {
                $toma = bin2hex(random_bytes(8));
                $st = Database::pdo()->prepare("UPDATE push_cola SET estado = 'enviando', toma = ?, tomado_en = NOW() WHERE estado = 'pendiente' AND enviar_desde <= NOW() ORDER BY enviar_desde, id LIMIT " . self::TANDA);
                $st->execute([$toma]);
                $tomadas = $st->rowCount();
                if ($tomadas < 1) {
                    break;
                }
                $filas = Database::todas('SELECT c.id, c.titulo, c.cuerpo, c.url, c.intentos, c.suscripcion_id, s.id AS sid, s.endpoint, s.p256dh, s.auth
                    FROM push_cola c LEFT JOIN push_suscripciones s ON s.id = c.suscripcion_id WHERE c.toma = ?', [$toma]);
                foreach ($filas as $f) {
                    $n++;
                    if ($f['sid'] === null) {   // la persona canceló o el navegador la dio de baja
                        Database::ejecutar("UPDATE push_cola SET estado = 'descartado', cuerpo = '', toma = NULL WHERE id = ?", [(int) $f['id']]);
                        continue;
                    }
                    try {
                        $c = WebPush::enviar(['endpoint' => $f['endpoint'], 'p256dh' => $f['p256dh'], 'auth' => $f['auth']], ['titulo' => $f['titulo'], 'cuerpo' => $f['cuerpo'], 'url' => $f['url']]);
                    } catch (\Throwable) {
                        $c = 0;
                    }
                    self::resultado($f, $c);
                }
            }
            if (random_int(1, 50) === 1) {
                Database::ejecutar("DELETE FROM push_cola WHERE estado IN ('enviado','descartado','fallido') AND creado_en < NOW() - INTERVAL 60 DAY");
            }
            return $n;
        });
    }

    private static function resultado(array $f, int $c): void
    {
        $id = (int) $f['id'];
        $sid = (int) $f['sid'];
        if ($c === 404 || $c === 410) {
            Database::ejecutar('DELETE FROM push_suscripciones WHERE id = ?', [$sid]);
            Database::ejecutar("UPDATE push_cola SET estado = 'descartado', ultimo_codigo = ?, cuerpo = '', toma = NULL WHERE id = ?", [$c, $id]);
        } elseif ($c >= 200 && $c < 300) {
            Database::ejecutar('UPDATE push_suscripciones SET ultimo_envio = NOW(), fallos = 0 WHERE id = ?', [$sid]);
            Database::ejecutar("UPDATE push_cola SET estado = 'enviado', ultimo_codigo = ?, cuerpo = '', toma = NULL, enviado_en = NOW() WHERE id = ?", [$c, $id]);
        } else {
            Database::ejecutar('UPDATE push_suscripciones SET fallos = fallos + 1 WHERE id = ?', [$sid]);
            $intentos = (int) $f['intentos'] + 1;
            if ($intentos >= self::INTENTOS) {
                Database::ejecutar("UPDATE push_cola SET estado = 'fallido', intentos = ?, ultimo_codigo = ?, cuerpo = '', toma = NULL WHERE id = ?", [$intentos, $c ?: null, $id]);
            } else {   // reintento a los 2, 4, 8 y 16 minutos
                Database::ejecutar("UPDATE push_cola SET estado = 'pendiente', intentos = ?, ultimo_codigo = ?, toma = NULL, enviar_desde = NOW() + INTERVAL " . (2 ** $intentos) . " MINUTE WHERE id = ?", [$intentos, $c ?: null, $id]);
            }
        }
    }

    /** En cada visita, como mucho una vez por minuto: si hay algo pendiente que ya toca, se manda después de responder. */
    public static function alPasar(): void
    {
        $marca = self::archivoPaso();
        $t = @filemtime($marca);
        if ($t !== false && $t > time() - 60) {
            return;
        }
        self::marcarPaso();
        Despues::agregar(static function (): void {
            try {
                $hay = AccessControl::internal(static fn() => Database::valor("SELECT 1 FROM push_cola WHERE estado = 'pendiente' AND enviar_desde <= NOW() LIMIT 1"));
            } catch (\Throwable) {
                return;   // sin la migración todavía
            }
            if ($hay) {
                self::procesar(25);
            }
        });
    }

    /** Avance de los envíos recientes, para el administrador. @return array<int,array<string,mixed>> */
    public static function avance(int $dias = 14): array
    {
        return AccessControl::internal(static fn(): array => Database::todas(
            "SELECT lote, MIN(titulo) AS titulo, MIN(creado_en) AS creado, COUNT(*) AS total, COUNT(DISTINCT usuario_id) AS personas,
                    SUM(estado = 'enviado') AS enviados, SUM(estado IN ('pendiente','enviando')) AS pendientes,
                    SUM(estado = 'fallido') AS fallidos, SUM(estado = 'descartado') AS descartados,
                    COUNT(DISTINCT grupo) AS grupos, MIN(CASE WHEN estado IN ('pendiente','enviando') THEN enviar_desde END) AS siguiente,
                    MAX(enviado_en) AS ultimo
               FROM push_cola WHERE creado_en >= NOW() - INTERVAL ? DAY GROUP BY lote ORDER BY creado DESC LIMIT 100",
            [$dias]
        ));
    }

    public static function compararInicial(string $a, string $b): int
    {
        $pos = static fn(string $l): int => ($p = mb_strpos('ABCDEFGHIJKLMNÑOPQRSTUVWXYZ', $l)) === false ? 99 : $p;
        return $pos($a) <=> $pos($b);
    }

    /**
     * Inicial del apellido paterno: la del directorio de profesores si la cuenta está ligada; si no, la del nombre de la
     * cuenta, que se registra como «Nombre(s) Apellido1 Apellido2» (penúltima palabra; con dos palabras, la última).
     * @param int[] $usuarios @return array<int,string>
     */
    private static function iniciales(array $usuarios): array
    {
        $r = [];
        foreach (array_chunk($usuarios, 500) as $parte) {
            $lista = implode(',', array_map('intval', $parte));
            $prof = [];
            foreach (Database::todas("SELECT usuario_id, apellido1 FROM profesores WHERE usuario_id IN ($lista)") as $p) {
                $prof[(int) $p['usuario_id']] = (string) $p['apellido1'];
            }
            foreach (Database::todas("SELECT id, nombre FROM usuarios WHERE id IN ($lista)") as $u) {
                $uid = (int) $u['id'];
                $apellido = $prof[$uid] ?? '';
                if (trim($apellido) === '') {
                    $palabras = preg_split('/\s+/u', trim((string) $u['nombre'])) ?: [];
                    $palabras = array_values(array_filter($palabras, static fn(string $w): bool => !in_array(mb_strtolower($w), ['de', 'del', 'la', 'las', 'los', 'y'], true)));
                    $n = count($palabras);
                    $apellido = $n >= 3 ? $palabras[$n - 2] : ($palabras[$n - 1] ?? '');
                }
                $r[$uid] = self::inicial($apellido);
            }
        }
        return $r;
    }

    private static function inicial(string $texto): string
    {
        $l = mb_strtoupper(mb_substr(trim($texto), 0, 1));
        $l = strtr($l, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
        return preg_match('/^[A-ZÑ]$/u', $l) ? $l : '#';
    }

    private static function ajuste(string $clave): ?string
    {
        try {
            $v = Database::valor('SELECT valor FROM ajustes WHERE clave = ?', [$clave]);
            return $v === null || $v === false ? null : (string) $v;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function archivoPaso(): string
    {
        return dirname(APP_RAIZ, 2) . '/storage/cache/cola_push.paso';
    }

    private static function marcarPaso(): void
    {
        $f = self::archivoPaso();
        if (!is_dir(dirname($f))) {
            @mkdir(dirname($f), 0750, true);
        }
        @touch($f);
    }
}
