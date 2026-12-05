<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Peticiones salientes hacia direcciones que escribió una persona (calendarios ICS, suscripciones push).
 * Solo https hacia direcciones públicas: nunca la propia máquina, la red interna ni los servicios de metadatos.
 */
final class RedSegura
{
    /**
     * @return array{host:string,puerto:int,ips:string[]}|null null si la dirección no es https o apunta a una red no pública.
     */
    public static function destino(string $url): ?array
    {
        $p = parse_url($url);
        if (!$p || strtolower($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['pass'])
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return null;
        }
        $host = strtolower(trim($p['host'], '[]'));
        $puerto = (int) ($p['port'] ?? 443);
        if ($puerto !== 443) {
            return null;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            if (!preg_match('/^(?:[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?\.)+[a-z]{2,}$/D', $host)) {
                return null;
            }
            $ips = gethostbynamel($host) ?: [];
        }
        if (!$ips) {
            return null;
        }
        foreach ($ips as $ip) {
            if (!self::ipPublica($ip)) {
                return null;
            }
        }
        return ['host' => $host, 'puerto' => $puerto, 'ips' => $ips];
    }

    public static function ipPublica(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        // Rangos que el filtro de PHP no considera privados ni reservados.
        $n = ip2long($ip);
        if ($n !== false) {
            foreach ([['100.64.0.0', 10], ['192.0.0.0', 24], ['198.18.0.0', 15], ['224.0.0.0', 4]] as [$red, $bits]) {
                $mascara = -1 << (32 - $bits);
                if (($n & $mascara) === (ip2long($red) & $mascara)) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Descarga con verificación TLS, IP fijada (evita cambiar el DNS entre la comprobación y la conexión),
     * redirecciones revisadas una por una y tamaño máximo. Devuelve null si algo no cumple.
     */
    public static function descargar(string $url, int $maxBytes = 5_242_880, int $segundos = 15): ?string
    {
        for ($salto = 0; $salto <= 4; $salto++) {
            $d = self::destino($url);
            if ($d === null) {
                return null;
            }
            $cuerpo = '';
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT        => $segundos,
                CURLOPT_RESOLVE        => [$d['host'] . ':' . $d['puerto'] . ':' . $d['ips'][0]],
                CURLOPT_WRITEFUNCTION  => static function ($c, string $trozo) use (&$cuerpo, $maxBytes): int {
                    if (strlen($cuerpo) + strlen($trozo) > $maxBytes) {
                        return 0;
                    }
                    $cuerpo .= $trozo;
                    return strlen($trozo);
                },
            ]);
            $ok = curl_exec($ch);
            $estado = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $siguiente = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);
            if ($estado >= 300 && $estado < 400 && $siguiente !== '') {
                $url = $siguiente;
                continue;
            }
            return $ok !== false && $estado === 200 && $cuerpo !== '' ? $cuerpo : null;
        }
        return null;
    }
}
