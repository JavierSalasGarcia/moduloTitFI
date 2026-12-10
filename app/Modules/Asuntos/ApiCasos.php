<?php
declare(strict_types=1);

namespace App\Modules\Asuntos;

use App\Core\{AccessControl, App, Cifrado, Database};
use App\Modules\Notificaciones\ApiResumen;

/**
 * Casos desde el asistente personal (docs/API_ASISTENTE.md): GET /api/asistente/casos (abiertos), GET …/casos/{n}
 * (con sus últimos avances), POST …/casos (abrir) y POST …/casos/{n}/avances (seguimiento). {n} es el número corto.
 * Se atiende en App::run antes del router: sin sesión ni CSRF, solo la llave «Samy» de una persona gestora de la
 * oficina. El caso queda visible únicamente para esa persona (y sus otras cuentas); la descripción se cifra como
 * cualquier avance y el archivo de la transcripción queda en la carpeta privada del expediente.
 */
final class ApiCasos
{
    private const RUTA = '#^/api/asistente/casos(?:/(\d{1,10})(/avances)?)?$#D';
    private const OFICINA = 'SA';

    public static function dispatch(): bool
    {
        $base = rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/\\');
        $ruta = '/' . trim(rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)), '/');
        if ($base !== '' && str_starts_with($ruta, $base)) {
            $ruta = '/' . trim(substr($ruta, strlen($base)), '/');
        }
        if (!preg_match(self::RUTA, $ruta, $m)) {
            return false;
        }
        $numero = (int) ($m[1] ?? 0);
        $avances = isset($m[2]);
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        $metodo = (string) ($_SERVER['REQUEST_METHOD'] ?? '');
        $permitidos = $numero === 0 ? ['GET', 'POST'] : [$avances ? 'POST' : 'GET'];
        if (!in_array($metodo, $permitidos, true)) {
            header('Allow: ' . implode(', ', $permitidos));
            return self::responder(405, ['error' => 'Método no permitido.']);
        }
        try {
            $u = ApiResumen::autenticar();
            if (!$u) {
                usleep(400000); // frena la adivinanza de llaves
                header('WWW-Authenticate: Bearer');
                return self::responder(401, ['error' => 'Llave ausente, vencida o revocada.']);
            }
            $oficina = ((array) App::config('asuntos.oficinas', []))[self::OFICINA] ?? null;
            $gestores = array_map(static fn($g): string => strtolower(trim((string) $g)), (array) ($oficina['gestores'] ?? []));
            if (!$oficina || !in_array(strtolower(trim((string) $u['email'])), $gestores, true)) {
                self::auditar($u, 'denegado', 'La cuenta no gestiona expedientes de la oficina');
                return self::responder(403, ['error' => 'Esta cuenta no puede abrir casos de la oficina.']);
            }
            if ($metodo === 'GET') {
                return $numero ? self::uno($u, $oficina, $numero) : self::lista($u, $oficina);
            }
            return $numero ? self::avance($u, $numero) : self::crear($u, $oficina);
        } catch (\InvalidArgumentException $e) {
            return self::responder(422, ['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('API de casos: ' . $e->getMessage());
            return self::responder(500, ['error' => 'No se pudo completar la operación.']);
        }
    }

    /** Casos de la oficina visibles para el dueño de la llave (alguna de sus cuentas está en la lista de acceso). */
    private static function visibles(array $u, string $condicion, array $datos): array
    {
        $correos = ApiResumen::correos((int) $u['id'], strtolower(trim((string) $u['email'])));
        return Database::todas(
            'SELECT e.id AS numero, e.folio, e.asunto, e.personas_caso, e.fecha, e.estado, e.proximo_seguimiento AS proximo,
                    (SELECT MAX(v.fecha) FROM asunto_expediente_avances v WHERE v.expediente_id = e.id) AS ultimo_avance
               FROM asunto_expedientes e
              WHERE e.oficina = ? AND EXISTS (SELECT 1 FROM asunto_expediente_accesos a WHERE a.expediente_id = e.id
                    AND a.email IN (' . implode(',', array_fill(0, count($correos), '?')) . ')) AND ' . $condicion,
            array_merge([self::OFICINA], $correos, $datos)
        );
    }

    private static function ficha(array $c, array $oficina): array
    {
        $c['url'] = url('fila/' . $oficina['ruta'] . '/reg.php?' . $c['folio']);
        $c['personas'] = array_values(array_filter(explode("\n", (string) $c['personas_caso'])));
        unset($c['personas_caso'], $c['folio']);
        $c['numero'] = (int) $c['numero'];
        return $c;
    }

    private static function lista(array $u, array $oficina): bool
    {
        $casos = self::visibles($u, "e.estado <> 'cerrado' ORDER BY e.proximo_seguimiento IS NULL, e.proximo_seguimiento, e.id DESC LIMIT 100", []);
        self::auditar($u, 'correcto', 'Consulta de ' . count($casos) . ' caso(s)');
        return self::responder(200, ['ok' => true, 'hoy' => date('Y-m-d'), 'casos' => array_map(static fn(array $c): array => self::ficha($c, $oficina), $casos)]);
    }

    private static function uno(array $u, array $oficina, int $numero): bool
    {
        $c = self::visibles($u, 'e.id = ?', [$numero])[0] ?? null;
        if (!$c) {
            self::auditar($u, 'denegado', 'Caso no disponible');
            return self::responder(404, ['error' => 'No hay un caso con ese número.']);
        }
        $avances = Database::todas('SELECT fecha, texto FROM asunto_expediente_avances WHERE expediente_id = ? ORDER BY fecha DESC, id DESC LIMIT 4', [$numero]);
        foreach ($avances as &$a) {
            $a['texto'] = mb_substr((string) Cifrado::descifrar($a['texto'], 'asunto_avance.texto'), 0, 1500);
        }
        unset($a);
        self::auditar($u, 'correcto', 'Consulta del caso ' . $numero);
        return self::responder(200, ['ok' => true, 'caso' => self::ficha($c, $oficina) + ['avances' => $avances]]);
    }

    /** Mismas reglas que el avance de la ficha web: caso abierto, fecha futura y la vencida queda atendida. */
    private static function avance(array $u, int $numero): bool
    {
        $c = self::visibles($u, 'e.id = ?', [$numero])[0] ?? null;
        if (!$c) {
            return self::responder(404, ['error' => 'No hay un caso con ese número.']);
        }
        if ($c['estado'] === 'cerrado') {
            throw new \InvalidArgumentException('El caso está cerrado. Reábrelo en Traza FI para registrar avances.');
        }
        $texto = is_string($_POST['texto'] ?? null) ? trim($_POST['texto']) : '';
        $proximo = is_string($_POST['proximo'] ?? null) ? trim($_POST['proximo']) : '';
        if (mb_strlen($texto) > 20000) {
            throw new \InvalidArgumentException('El avance admite hasta 20 000 caracteres.');
        }
        if ($proximo !== '' && !self::fechaValida($proximo)) {
            throw new \InvalidArgumentException('La fecha de seguimiento debe ser de hoy en adelante (AAAA-MM-DD).');
        }
        if ($texto === '') {
            if ($proximo === '') {
                throw new \InvalidArgumentException('Indica el avance o la nueva fecha de seguimiento.');
            }
            $texto = 'Se programó seguimiento para el ' . date('d/m/Y', strtotime($proximo)) . '.';
        }
        AccessControl::internal(function () use ($u, $c, $numero, $texto, $proximo): void {
            $pdo = Database::pdo();
            $pdo->beginTransaction();
            try {
                Database::ejecutar(
                    'INSERT INTO asunto_expediente_avances (expediente_id, usuario_id, fecha, texto) VALUES (?, ?, CURDATE(), ?)',
                    [$numero, $u['id'], (string) Cifrado::cifrar($texto, 'asunto_avance.texto')]
                );
                if ($proximo !== '' || (!empty($c['proximo']) && $c['proximo'] <= date('Y-m-d'))) {
                    Database::ejecutar(
                        'UPDATE asunto_expedientes SET proximo_seguimiento = ?, proximo_por = ?, proximo_avisado = NULL WHERE id = ?',
                        [$proximo !== '' ? $proximo : null, $proximo !== '' ? $u['id'] : null, $numero]
                    );
                }
                Database::ejecutar('UPDATE asunto_expedientes SET actualizado_por = ?, actualizado_en = NOW() WHERE id = ?', [$u['id'], $numero]);
                Database::ejecutar(
                    "INSERT INTO asunto_expediente_eventos (expediente_id, usuario_id, tipo, detalle) VALUES (?, ?, 'avance', 'Avance registrado desde el asistente personal')",
                    [$numero, $u['id']]
                );
                $pdo->commit();
            } catch (\Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        });
        self::auditar($u, 'correcto', 'Avance en el caso ' . $numero);
        return self::responder(201, ['ok' => true, 'numero' => $numero]);
    }

    private static function fechaValida(string $fecha): bool
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        return $f !== false && $f->format('Y-m-d') === $fecha && $fecha >= date('Y-m-d');
    }

    /** @param array<string,mixed> $u @param array<string,mixed> $oficina */
    private static function crear(array $u, array $oficina): bool
    {
        $campo = static fn(string $c): string => is_string($_POST[$c] ?? null) ? trim($_POST[$c]) : '';
        $asunto = trim((string) preg_replace('/\s+/u', ' ', $campo('asunto')));
        $descripcion = $campo('descripcion');
        $proximo = $campo('proximo');
        $personas = json_decode($campo('personas') ?: '[]', true);
        if ($asunto === '' || mb_strlen($asunto) > 500) {
            throw new \InvalidArgumentException('Indica el asunto (máximo 500 caracteres).');
        }
        if ($descripcion === '' || mb_strlen($descripcion) > 2000) {
            throw new \InvalidArgumentException('Indica la descripción (máximo 2000 caracteres).');
        }
        if (!is_array($personas) || count($personas) > 20 || array_filter($personas, static fn($p): bool => !is_string($p))) {
            throw new \InvalidArgumentException('La lista de personas no es válida (máximo 20 nombres).');
        }
        $personas = implode("\n", array_values(array_unique(array_filter(array_map(
            static fn(string $p): string => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $p)), 0, 190),
            $personas
        )))));
        if ($proximo !== '' && !self::fechaValida($proximo)) {
            throw new \InvalidArgumentException('La fecha de seguimiento debe ser de hoy en adelante (AAAA-MM-DD).');
        }

        // Folio propio con el mismo formato que los impresos; la aleatoriedad hace imposible chocar con una hoja.
        $alfabeto = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $bloque = static function (int $n) use ($alfabeto): string {
            $r = '';
            for ($i = 0; $i < $n; $i++) {
                $r .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }
            return $r;
        };
        $folio = self::OFICINA . '-' . $bloque(5) . '-' . $bloque(5) . '-' . $bloque(5) . '-' . $bloque(5) . '-' . $bloque(6);

        $carpeta = strtolower(self::OFICINA) . '/' . $folio;
        $archivo = null;
        $subido = $_FILES['archivo'] ?? null;
        if (is_array($subido) && is_string($subido['name'] ?? null) && $subido['error'] !== UPLOAD_ERR_NO_FILE) {
            $archivo = ['nombre' => mb_substr($subido['name'], 0, 255), 'ruta' => guardar_archivo_datos($subido, $carpeta, ['pdf', 'docx'])];
        }

        try {
            AccessControl::internal(function () use ($u, $folio, $asunto, $personas, $descripcion, $proximo, $archivo): void {
                $pdo = Database::pdo();
                $pdo->beginTransaction();
                try {
                    $id = (int) Database::ejecutar(
                        "INSERT INTO asunto_expedientes (oficina, folio, asunto, personas_caso, fecha, estado, creado_por, actualizado_por, proximo_seguimiento, proximo_por)
                         VALUES (?, ?, ?, ?, CURDATE(), 'abierto', ?, ?, ?, ?)",
                        [self::OFICINA, $folio, $asunto, $personas, $u['id'], $u['id'], $proximo !== '' ? $proximo : null, $proximo !== '' ? $u['id'] : null]
                    );
                    foreach (ApiResumen::correos((int) $u['id'], strtolower(trim((string) $u['email']))) as $email) {
                        if (AsuntosAccess::emailInstitucional($email)) {
                            Database::ejecutar('INSERT INTO asunto_expediente_accesos (expediente_id, email, creado_por) VALUES (?, ?, ?)', [$id, $email, $u['id']]);
                        }
                    }
                    $avance = (int) Database::ejecutar(
                        'INSERT INTO asunto_expediente_avances (expediente_id, usuario_id, fecha, texto) VALUES (?, ?, CURDATE(), ?)',
                        [$id, $u['id'], (string) Cifrado::cifrar($descripcion, 'asunto_avance.texto')]
                    );
                    if ($archivo) {
                        Database::ejecutar(
                            'INSERT INTO asunto_expediente_archivos (expediente_id, avance_id, subido_por, nombre_original, ruta) VALUES (?, ?, ?, ?, ?)',
                            [$id, $avance, $u['id'], $archivo['nombre'], $archivo['ruta']]
                        );
                    }
                    Database::ejecutar(
                        "INSERT INTO asunto_expediente_eventos (expediente_id, usuario_id, tipo, detalle) VALUES (?, ?, 'creacion', 'Entrada abierta desde el asistente personal')",
                        [$id, $u['id']]
                    );
                    $pdo->commit();
                } catch (\Throwable $e) {
                    $pdo->rollBack();
                    throw $e;
                }
            });
        } catch (\Throwable $e) {
            if ($archivo) {
                @unlink(rtrim((string) App::config('archivos.storage'), '/\\') . '/' . $archivo['ruta']);
            }
            throw $e;
        }
        self::auditar($u, 'correcto', $folio);
        $numero = (int) Database::valor('SELECT id FROM asunto_expedientes WHERE oficina = ? AND folio = ?', [self::OFICINA, $folio]);
        return self::responder(201, ['ok' => true, 'numero' => $numero, 'folio' => $folio, 'url' => url('fila/' . $oficina['ruta'] . '/reg.php?' . $folio)]);
    }

    /** @param array<string,mixed> $u */
    private static function auditar(array $u, string $resultado, string $detalle): void
    {
        try {
            AccessControl::internal(fn () => Database::ejecutar(
                'INSERT INTO auditoria_acciones (actor_id,actor_email,usuario_id,usuario_email,accion,resultado,detalle,creado_en) VALUES (?,?,?,?,?,?,?,NOW())',
                [$u['id'], $u['email'], $u['id'], $u['email'], 'api_asistente_caso', $resultado, mb_substr($detalle, 0, 500)]
            ));
        } catch (\Throwable) {
        }
    }

    private static function responder(int $codigo, array $cuerpo): bool
    {
        http_response_code($codigo);
        echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return true;
    }
}
