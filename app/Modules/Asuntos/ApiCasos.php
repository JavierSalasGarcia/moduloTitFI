<?php
declare(strict_types=1);

namespace App\Modules\Asuntos;

use App\Core\{AccessControl, App, Cifrado, Database};
use App\Modules\Notificaciones\ApiResumen;
use App\Modules\Titulacion\Services\Calendario;

/**
 * Casos desde el asistente personal (docs/API_ASISTENTE.md): GET /api/asistente/casos (abiertos), GET …/casos/{n}
 * (con sus últimos avances), POST …/casos (abrir) y POST …/casos/{n}/avances (seguimiento). {n} es el número corto.
 * Un «ticket» (tipo=ticket) es el mismo expediente en la oficina OF: nace de un oficio recibido. Con compartir=1 se da
 * acceso a las cuentas del ajuste «api_asistente_comparte_<id del dueño>» (la secretaría).
 * Se atiende en App::run antes del router: sin sesión ni CSRF, solo la llave «Samy» de una persona gestora de la
 * oficina. POST …/casos/hoja guarda la foto de una hoja del cuaderno en el caso de su QR (campo «folio») y lo abre si no existe.
 * El caso queda visible únicamente para esa persona (y sus otras cuentas); la descripción se cifra como
 * cualquier avance y el archivo de la transcripción queda en la carpeta privada del expediente.
 */
final class ApiCasos
{
    private const RUTA = '#^/api/asistente/casos(?:/(\d{1,10})(/avances)?|/(hoja))?$#D';
    private const OFICINAS = ['caso' => 'SA', 'ticket' => 'OF'];
    private const ESTADOS = ['en_seguimiento', 'en_espera', 'cerrado'];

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
        $avances = ($m[2] ?? '') !== '';
        $hoja = ($m[3] ?? '') !== '';
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        $metodo = (string) ($_SERVER['REQUEST_METHOD'] ?? '');
        $permitidos = $hoja ? ['POST'] : ($numero === 0 ? ['GET', 'POST'] : [$avances ? 'POST' : 'GET']);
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
            $oficina = ((array) App::config('asuntos.oficinas', []))[self::OFICINAS['caso']] ?? null;
            if (!$oficina || !AsuntosAccess::esGestorDeCuenta($oficina, (int) $u['id'], (string) $u['email'])) {
                self::auditar($u, 'denegado', 'La cuenta no gestiona expedientes de la oficina');
                return self::responder(403, ['error' => 'Esta cuenta no puede abrir casos de la oficina.']);
            }
            if ($metodo === 'GET') {
                return $numero ? self::uno($u, $numero) : self::lista($u);
            }
            return $hoja ? self::hoja($u) : ($numero ? self::avance($u, $numero) : self::crear($u));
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
            'SELECT e.id AS numero, e.oficina, e.folio, e.asunto, e.personas_caso, e.fecha, e.estado, e.proximo_seguimiento AS proximo,
                    (SELECT MAX(v.fecha) FROM asunto_expediente_avances v WHERE v.expediente_id = e.id) AS ultimo_avance,
                    (SELECT MAX(o.id) FROM asunto_expediente_eventos o WHERE o.expediente_id = e.id AND o.tipo = "oficio") AS oficio,
                    (SELECT COUNT(*) FROM asunto_expediente_personas p WHERE p.expediente_id = e.id AND p.estado = "por_confirmar") AS por_confirmar
               FROM asunto_expedientes e
              WHERE e.oficina IN (?, ?) AND EXISTS (SELECT 1 FROM asunto_expediente_accesos a WHERE a.expediente_id = e.id
                    AND a.email IN (' . implode(',', array_fill(0, count($correos), '?')) . ')) AND ' . $condicion,
            array_merge(array_values(self::OFICINAS), $correos, $datos)
        );
    }

    private static function ficha(array $c): array
    {
        $c['tipo'] = (string) array_search($c['oficina'], self::OFICINAS, true);
        $c['url'] = url('fila/' . strtolower((string) $c['oficina']) . '/reg.php?' . $c['folio']);
        $c['personas'] = array_values(array_filter(explode("\n", (string) $c['personas_caso'])));
        $c['hoja'] = AsuntosAccess::folioImpreso((string) $c['oficina'], (string) $c['folio']);
        unset($c['personas_caso'], $c['folio'], $c['oficina']);
        $c['numero'] = (int) $c['numero'];
        $c['por_confirmar'] = (int) $c['por_confirmar'];
        $c['oficio'] = $c['oficio'] === null ? null : (int) $c['oficio'];   // número del último oficio que envió la persona; cambia con cada uno
        $c['habiles_abierto'] = max(0, -Calendario::restantes(new \DateTimeImmutable('today'), new \DateTimeImmutable((string) $c['fecha'])));
        return $c;
    }

    private static function lista(array $u): bool
    {
        $casos = self::visibles($u, "e.estado <> 'cerrado' ORDER BY e.proximo_seguimiento IS NULL, e.proximo_seguimiento, e.id DESC LIMIT 100", []);
        self::auditar($u, 'correcto', 'Consulta de ' . count($casos) . ' caso(s)');
        return self::responder(200, ['ok' => true, 'hoy' => date('Y-m-d'), 'casos' => array_map(static fn(array $c): array => self::ficha($c), $casos)]);
    }

    private static function uno(array $u, int $numero): bool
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
        $archivos = array_column(Database::todas('SELECT nombre_original FROM asunto_expediente_archivos WHERE expediente_id = ? ORDER BY id', [$numero]), 'nombre_original');
        return self::responder(200, ['ok' => true, 'caso' => self::ficha($c) + ['avances' => $avances, 'archivos' => $archivos]]);
    }

    /** Foto de una hoja del cuaderno: va al caso de su código QR, que se abre si la hoja aún no tenía uno. */
    private static function hoja(array $u): bool
    {
        $folio = strtoupper(is_string($_POST['folio'] ?? null) ? trim($_POST['folio']) : '');
        $codigo = self::OFICINAS['caso'];
        if (!preg_match('/^' . $codigo . '-' . AsuntosAccess::CUERPO_FOLIO . '$/D', $folio)) {
            throw new \InvalidArgumentException('El código QR no es de una hoja del cuaderno.');
        }
        $e = Database::una('SELECT id, estado FROM asunto_expedientes WHERE oficina = ? AND folio = ?', [$codigo, $folio]);
        if (!$e && (Database::valor('SELECT 1 FROM asunto_folios_retirados WHERE oficina = ? AND folio = ?', [$codigo, $folio]) || !AsuntosAccess::folioImpreso($codigo, $folio))) {
            throw new \InvalidArgumentException('Esa hoja no se puede usar: su caso se eliminó o el código no salió del cuaderno.');
        }
        if ($e && !self::visibles($u, 'e.id = ?', [$e['id']])) {
            self::auditar($u, 'denegado', 'Caso no disponible');
            return self::responder(404, ['error' => 'No tienes acceso al caso de esa hoja.']);
        }
        if (!is_array($_FILES['archivo'] ?? null) || ($_FILES['archivo']['error'] ?? 1) !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException('Falta la foto de la hoja.');
        }
        $numero = (int) ($e['id'] ?? 0);
        if (!$numero) {
            AccessControl::internal(function () use ($u, $codigo, $folio, &$numero): void {
                $pdo = Database::pdo();
                $pdo->beginTransaction();
                try {
                    $numero = (int) Database::ejecutar(
                        "INSERT INTO asunto_expedientes (oficina, folio, asunto, personas_caso, fecha, estado, creado_por, actualizado_por) VALUES (?, ?, '', '', CURDATE(), 'abierto', ?, ?)",
                        [$codigo, $folio, $u['id'], $u['id']]
                    );
                    foreach (array_filter(ApiResumen::correos((int) $u['id'], strtolower(trim((string) $u['email']))), [AsuntosAccess::class, 'emailInstitucional']) as $email) {
                        Database::ejecutar('INSERT INTO asunto_expediente_accesos (expediente_id, email, creado_por) VALUES (?, ?, ?)', [$numero, $email, $u['id']]);
                    }
                    Database::ejecutar("INSERT INTO asunto_expediente_eventos (expediente_id, usuario_id, tipo, detalle) VALUES (?, ?, 'creacion', 'Entrada abierta con la foto de su hoja')", [$numero, $u['id']]);
                    $pdo->commit();
                } catch (\Throwable $x) {
                    $pdo->rollBack();
                    throw $x;
                }
            });
        }
        if (trim((string) (is_string($_POST['texto'] ?? null) ? $_POST['texto'] : '')) === '') {
            $_POST['texto'] = 'Foto de la hoja del cuaderno.';
        }
        unset($_POST['estado'], $_POST['compartir']);
        return self::avance($u, $numero);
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
        $estado = is_string($_POST['estado'] ?? null) ? trim($_POST['estado']) : '';
        if ($estado !== '' && !in_array($estado, self::ESTADOS, true)) {
            throw new \InvalidArgumentException('El estado no es válido.');
        }
        if (mb_strlen($texto) > 20000) {
            throw new \InvalidArgumentException('El avance admite hasta 20 000 caracteres.');
        }
        if ($proximo !== '' && !self::fechaValida($proximo)) {
            throw new \InvalidArgumentException('La fecha de seguimiento debe ser de hoy en adelante (AAAA-MM-DD).');
        }
        if ($texto === '' && $estado === '') {
            if ($proximo === '') {
                throw new \InvalidArgumentException('Indica el avance o la nueva fecha de seguimiento.');
            }
            $texto = 'Se programó seguimiento para el ' . date('d/m/Y', strtotime($proximo)) . '.';
        }
        if ($texto === '') {
            $texto = $estado === 'cerrado' ? 'Se cerró el expediente.' : 'Cambió el estado del expediente.';
        }
        $reservada = ($_POST['reservada'] ?? '') === '1';   // solo para la oficina: la persona del caso no la ve
        $archivos = self::guardarArchivos((string) $c['oficina'], (string) $c['folio']);
        self::conArchivos($archivos, fn () => AccessControl::internal(function () use ($u, $c, $numero, $texto, $proximo, $estado, $archivos, $reservada): void {
            $pdo = Database::pdo();
            $pdo->beginTransaction();
            try {
                Database::ejecutar(
                    'INSERT INTO asunto_expediente_avances (expediente_id, usuario_id, fecha, texto, reservada) VALUES (?, ?, CURDATE(), ?, ?)',
                    [$numero, $u['id'], (string) Cifrado::cifrar($texto, 'asunto_avance.texto'), (int) $reservada]
                );
                self::registrarArchivos($numero, (int) Database::valor('SELECT MAX(id) FROM asunto_expediente_avances WHERE expediente_id = ?', [$numero]), (int) $u['id'], $archivos);
                if (($_POST['compartir'] ?? '') === '1') {
                    self::dar($numero, self::compartidos((int) $u['id']), (int) $u['id']);
                }
                if ($estado !== '') {
                    Database::ejecutar('UPDATE asunto_expedientes SET estado = ? WHERE id = ?', [$estado, $numero]);
                }
                if ($proximo !== '' || $estado === 'cerrado' || (!empty($c['proximo']) && $c['proximo'] <= date('Y-m-d'))) {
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
        }));
        self::auditar($u, 'correcto', 'Avance en el caso ' . $numero);
        if (!$reservada && $c['oficina'] === 'SA') {
            OficioPersona::avisarNovedad($numero, 'fila/sa/reg.php?' . $c['folio']);
        }
        return self::responder(201, ['ok' => true, 'numero' => $numero, 'asunto' => $c['asunto'], 'visible' => !$reservada
            && (bool) Database::valor("SELECT 1 FROM asunto_expediente_personas WHERE expediente_id = ? AND estado = 'confirmada' LIMIT 1", [$numero])]);
    }

    /** Cuentas con las que el dueño comparte al pedirlo (ids en el ajuste; solo activas). @return string[] */
    private static function compartidos(int $duenoId): array
    {
        $extra = (string) Database::valor('SELECT valor FROM ajustes WHERE clave = ?', ['api_asistente_comparte_' . $duenoId]);
        $ids = array_values(array_map('intval', array_filter(array_map('trim', explode(',', $extra)), 'ctype_digit')));
        return $ids ? array_map(static fn(array $f): string => strtolower(trim((string) $f['email'])),
            Database::todas('SELECT email FROM usuarios WHERE activo = 1 AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids)) : [];
    }

    /** @param string[] $correos */
    private static function dar(int $expedienteId, array $correos, int $por): void
    {
        foreach ($correos as $email) {
            if (AsuntosAccess::emailInstitucional($email) && !Database::valor('SELECT 1 FROM asunto_expediente_accesos WHERE expediente_id = ? AND email = ?', [$expedienteId, $email])) {
                Database::ejecutar('INSERT INTO asunto_expediente_accesos (expediente_id, email, creado_por) VALUES (?, ?, ?)', [$expedienteId, $email, $por]);
            }
        }
    }

    /** Guarda «archivo» y «archivos[]» en la carpeta privada del expediente, con las mismas validaciones del sitio. */
    private static function guardarArchivos(string $oficina, string $folio): array
    {
        $lote = [];
        if (is_array($_FILES['archivo'] ?? null) && is_string($_FILES['archivo']['name'] ?? null)) {
            $lote[] = $_FILES['archivo'];
        }
        foreach ((array) ($_FILES['archivos']['name'] ?? []) as $i => $nombre) {
            $lote[] = ['name' => $nombre, 'type' => $_FILES['archivos']['type'][$i], 'tmp_name' => $_FILES['archivos']['tmp_name'][$i],
                'error' => $_FILES['archivos']['error'][$i], 'size' => $_FILES['archivos']['size'][$i]];
        }
        $lote = array_values(array_filter($lote, static fn(array $f): bool => $f['error'] !== UPLOAD_ERR_NO_FILE));
        if (count($lote) > 15) {
            throw new \InvalidArgumentException('Se admiten hasta 15 archivos por envío.');
        }
        $guardados = [];
        try {
            foreach ($lote as $f) {
                $guardados[] = ['nombre' => mb_substr((string) $f['name'], 0, 255), 'ruta' => guardar_archivo_datos($f, strtolower($oficina) . '/' . $folio)];
            }
        } catch (\Throwable $e) {
            self::borrar($guardados);
            throw $e;
        }
        return $guardados;
    }

    private static function conArchivos(array $archivos, callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            self::borrar($archivos);
            throw $e;
        }
    }

    private static function borrar(array $archivos): void
    {
        foreach ($archivos as $a) {
            @unlink(rtrim((string) App::config('archivos.storage'), '/\\') . '/' . $a['ruta']);
        }
    }

    private static function registrarArchivos(int $expedienteId, int $avanceId, int $por, array $archivos): void
    {
        foreach ($archivos as $a) {
            Database::ejecutar('INSERT INTO asunto_expediente_archivos (expediente_id, avance_id, subido_por, nombre_original, ruta) VALUES (?, ?, ?, ?, ?)',
                [$expedienteId, $avanceId, $por, $a['nombre'], $a['ruta']]);
        }
    }

    private static function fechaValida(string $fecha): bool
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        return $f !== false && $f->format('Y-m-d') === $fecha && $fecha >= date('Y-m-d');
    }

    /** @param array<string,mixed> $u */
    private static function crear(array $u): bool
    {
        $campo = static fn(string $c): string => is_string($_POST[$c] ?? null) ? trim($_POST[$c]) : '';
        $codigo = self::OFICINAS[$campo('tipo') ?: 'caso'] ?? throw new \InvalidArgumentException('El tipo no es válido.');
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
        $folio = $codigo . '-' . $bloque(5) . '-' . $bloque(5) . '-' . $bloque(5) . '-' . $bloque(5) . '-' . $bloque(6);

        $archivos = self::guardarArchivos($codigo, $folio);

        try {
            AccessControl::internal(function () use ($u, $codigo, $folio, $asunto, $personas, $descripcion, $proximo, $archivos): void {
                $pdo = Database::pdo();
                $pdo->beginTransaction();
                try {
                    $id = (int) Database::ejecutar(
                        "INSERT INTO asunto_expedientes (oficina, folio, asunto, personas_caso, fecha, estado, creado_por, actualizado_por, proximo_seguimiento, proximo_por)
                         VALUES (?, ?, ?, ?, CURDATE(), 'abierto', ?, ?, ?, ?)",
                        [$codigo, $folio, $asunto, $personas, $u['id'], $u['id'], $proximo !== '' ? $proximo : null, $proximo !== '' ? $u['id'] : null]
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
                    self::registrarArchivos($id, $avance, (int) $u['id'], $archivos);
                    if (($_POST['compartir'] ?? '') === '1') {
                        self::dar($id, self::compartidos((int) $u['id']), (int) $u['id']);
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
            self::borrar($archivos);
            throw $e;
        }
        self::auditar($u, 'correcto', $folio);
        $numero = (int) Database::valor('SELECT id FROM asunto_expedientes WHERE oficina = ? AND folio = ?', [$codigo, $folio]);
        return self::responder(201, ['ok' => true, 'numero' => $numero, 'folio' => $folio, 'url' => url('fila/' . strtolower($codigo) . '/reg.php?' . $folio)]);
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
