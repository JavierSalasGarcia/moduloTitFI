<?php
declare(strict_types=1);

namespace App\Modules\Asuntos;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Cifrado;
use App\Core\Controller;
use App\Core\AccessControl;
use App\Core\Database;
use App\Core\Identidad;
use App\Core\View;

final class AsuntosController extends Controller
{
    /** El expediente se abre bajo fila/ (QR impresos) pero en el menú pertenece a Gestión → Seguimiento de casos. */
    private const UBICACION = ['rutaMenu' => 'asuntos/expediente', 'migaPadre' => ['ruta' => 'asuntos', 'texto' => 'Seguimiento de casos']];

    public function index(string $oficinaRuta): void
    {
        $this->cabecerasPrivadas();
        $oficina = AsuntosAccess::oficinaPorRuta($oficinaRuta);
        $folio = $oficina ? AsuntosAccess::folioSolicitud((string) $oficina['codigo']) : '';
        if ($folio === '') {
            $this->noEncontrado();
        }
        if (!Auth::usuario()) {
            Auth::recordarDestino($this->rutaRegistro($oficina, $folio));
            redirigir('login');
        }
        AsuntosAccess::limitarConsulta();

        $expediente = $this->buscar((string) $oficina['codigo'], $folio);
        $alcance = $expediente ? AsuntosAccess::alcance($oficina, (int) $expediente['id']) : '';
        $puedeEnviar = OficioPersona::puede($oficina, $folio, $expediente, !$expediente && $this->retirado((string) $oficina['codigo'], $folio));
        if ($alcance === '' && $puedeEnviar) {
            // La misma pantalla con caso o sin él: quien escanea no se entera de si la hoja ya tiene uno.
            if (AccessControl::pending()) {
                Auth::recordarDestino($this->rutaRegistro($oficina, $folio));
                flash('alerta', 'Verifica tu correo para enviar tu oficio. Después vuelve a escanear el código de tu hoja.');
                redirigir('cuenta/verificar');
            }
            $this->vista('oficio', ['titulo' => 'Enviar un oficio', 'folio' => $folio, 'oficina' => $oficina] + self::UBICACION);
            return;
        }
        if (!$expediente) {
            if (!AsuntosAccess::esGestor($oficina)) {
                Audit::record('asuntos::consulta', 'denegado', 'Folio no disponible');
                $this->noEncontrado();
            }
            $retirado = $this->retirado((string) $oficina['codigo'], $folio);
            $this->vista('abrir', ['titulo' => $retirado ? 'Folio dado de baja' : 'Abrir entrada', 'folio' => $folio, 'oficina' => $oficina, 'retirado' => $retirado] + self::UBICACION);
            return;
        }
        if ($alcance === '') {
            Audit::record('asuntos::consulta', 'denegado', 'Sin acceso al expediente');
            $this->noEncontrado();
        }
        $this->marcarVista($folio);
        $this->mostrar($expediente, $folio, $oficina, $alcance, $puedeEnviar);
    }

    public function procesar(string $oficinaRuta): void
    {
        $this->cabecerasPrivadas();
        $oficina = AsuntosAccess::oficinaPorRuta($oficinaRuta);
        $folio = $oficina ? AsuntosAccess::folioSolicitud((string) $oficina['codigo']) : '';
        if ($folio === '' || !Auth::usuario()) {
            $this->noEncontrado();
        }
        AsuntosAccess::limitarConsulta();
        $accion = $this->post('accion');
        if ($accion === 'oficio' || $accion === 'oficio_previa') {
            $expediente = $this->buscar((string) $oficina['codigo'], $folio);
            if (!OficioPersona::puede($oficina, $folio, $expediente, !$expediente && $this->retirado((string) $oficina['codigo'], $folio))) {
                $this->noEncontrado();
            }
            $accion === 'oficio' ? OficioPersona::enviar($oficina, $folio, $expediente, $this->rutaRegistro($oficina, $folio)) : OficioPersona::previa($folio);
        }
        if ($accion === 'persona') {
            $this->persona($folio, $oficina);
        }
        if ($accion === 'reservar') {
            $this->reservar($folio, $oficina);
        }
        if ($accion === 'crear') {
            $this->crear($folio, $oficina);
        }
        if ($accion === 'guardar') {
            $this->guardar($folio, $oficina);
        }
        if ($accion === 'avance') {
            $this->avance($folio, $oficina);
        }
        if ($accion === 'eliminar') {
            $this->eliminar($folio, $oficina);
        }
        if ($accion === 'cerrar' || $accion === 'reabrir') {
            $this->cambiarCierre($folio, $oficina, $accion === 'cerrar');
        }
        $this->noEncontrado();
    }

    public function descargar(string $oficinaRuta, string $id): never
    {
        $this->cabecerasPrivadas();
        $oficina = AsuntosAccess::oficinaPorRuta($oficinaRuta);
        $archivo = ctype_digit($id) ? Database::una(
            'SELECT a.*, e.oficina, GREATEST(a.reservada, COALESCE(v.reservada, 0)) AS reservada, p.id AS de_persona
               FROM asunto_expediente_archivos a JOIN asunto_expedientes e ON e.id = a.expediente_id
               LEFT JOIN asunto_expediente_avances v ON v.id = a.avance_id
               LEFT JOIN asunto_expediente_personas p ON p.expediente_id = a.expediente_id AND p.usuario_id = a.subido_por
              WHERE a.id = ?',
            [(int) $id]
        ) : null;
        if (!$oficina || !$archivo || $archivo['oficina'] !== $oficina['codigo']
            || !AsuntosAccess::visible(AsuntosAccess::alcance($oficina, (int) $archivo['expediente_id']), (bool) $archivo['reservada'], (int) $archivo['subido_por'], $archivo['de_persona'] !== null)) {
            Audit::record('asuntos::archivo', 'denegado', 'Archivo no disponible');
            $this->noEncontrado();
        }
        Audit::record('asuntos::archivo', 'atendido', 'Archivo ' . (int) $archivo['id']);
        $tipo = self::tipoImagen((string) $archivo['ruta']);
        if (isset($_GET['ver']) && $tipo !== '') {
            $this->mostrarImagen((string) $archivo['ruta'], $tipo);
        }
        descargar_archivo((string) $archivo['ruta']);
    }

    /** Buscador de SelectorPersonas para el expediente: solo quien gestiona expedientes. */
    public function personas(): void
    {
        if (!AsuntosAccess::esGestorDeAlguna()) {
            $this->noEncontrado();
        }
        \App\Core\BuscadorPersonas::responder([], true);
    }

    /** Valores de un campo de SelectorPersonas: textos sin saltos de línea ni repetidos. @return string[] */
    private static function lista(string $campo): array
    {
        $valores = array_filter((array) ($_POST[$campo] ?? []), 'is_string');
        return array_values(array_unique(array_filter(array_map(
            static fn(string $v): string => trim((string) preg_replace('/\s+/u', ' ', $v)),
            $valores
        ), static fn(string $v): bool => $v !== '')));
    }

    /** Listado «Seguimiento»: los casos cuya lista de acceso incluye el correo de la sesión y aquellos en los que es persona del caso. */
    public function seguimiento(): void
    {
        $this->cabecerasPrivadas();
        $email = strtolower(trim((string) (Auth::usuario()['email'] ?? '')));
        $casos = Database::todas(
            'SELECT e.id, e.oficina, e.folio, e.asunto, e.fecha, e.estado, e.proximo_seguimiento,
                    (SELECT MAX(v.fecha) FROM asunto_expediente_avances v WHERE v.expediente_id = e.id) AS ultimo_avance,
                    (SELECT COUNT(*) FROM asunto_expediente_archivos f WHERE f.expediente_id = e.id) AS archivos,
                    (SELECT MAX(o.creado_en) FROM asunto_expediente_eventos o WHERE o.expediente_id = e.id AND o.tipo = \'oficio\') AS oficio,
                    (SELECT COUNT(*) FROM asunto_expediente_personas s WHERE s.expediente_id = e.id AND s.estado = \'por_confirmar\') AS por_confirmar
               FROM asunto_expedientes e
               JOIN asunto_expediente_accesos a ON a.expediente_id = e.id AND a.email = ?
              ORDER BY (e.estado = \'cerrado\'), COALESCE(ultimo_avance, e.fecha) DESC, e.id DESC',
            [$email]
        );
        $rutas = [];
        foreach ((array) \App\Core\App::config('asuntos.oficinas', []) as $codigo => $o) {
            $rutas[strtoupper((string) $codigo)] = (string) $o['ruta'];
        }
        foreach ($casos as &$caso) {
            $caso['url'] = isset($rutas[$caso['oficina']]) ? 'fila/' . $rutas[$caso['oficina']] . '/reg.php?' . $caso['folio'] : '';
        }
        unset($caso);
        // Como persona del caso: solo su asunto y su estado; con «Entrar como…» se ve lo mismo que ve ella.
        $propios = Database::todas(
            "SELECT e.oficina, e.folio, e.asunto, e.estado, p.estado AS situacion, p.creado_en FROM asunto_expediente_personas p JOIN asunto_expedientes e ON e.id = p.expediente_id
              WHERE p.usuario_id = ? AND p.estado <> 'descartada' AND NOT EXISTS (SELECT 1 FROM asunto_expediente_accesos a WHERE a.expediente_id = e.id AND a.email = ?) ORDER BY p.id DESC",
            [Auth::id(), $email]
        );
        foreach ($propios as &$p) {
            $p['url'] = 'fila/' . ($rutas[$p['oficina']] ?? strtolower((string) $p['oficina'])) . '/reg.php?' . $p['folio'];
        }
        unset($p);
        if (!$casos && !$propios && !AsuntosAccess::esGestorDeAlguna()) {
            $this->noEncontrado();
        }
        $this->vista('seguimiento', ['titulo' => 'Seguimiento', 'casos' => $casos, 'propios' => $propios, 'gestiona' => AsuntosAccess::esGestorDeAlguna()]);
    }

    private function avance(string $folio, array $oficina): never
    {
        $expediente = $this->editable($folio, $oficina);
        $ruta = $this->rutaRegistro($oficina, $folio);
        if ($expediente['estado'] === 'cerrado') {
            flash('error', 'El caso está cerrado. Reábrelo para registrar avances.');
            redirigir($ruta);
        }
        $texto = $this->post('texto');
        $fecha = $this->post('fecha');
        $fechaObj = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if (!$fechaObj || $fechaObj->format('Y-m-d') !== $fecha || $fecha > date('Y-m-d')) {
            flash('error', 'La fecha del avance no es válida o está en el futuro.');
            redirigir($ruta);
        }
        if (mb_strlen($texto) > 20000) {
            flash('error', 'El avance admite hasta 20 000 caracteres.');
            redirigir($ruta);
        }
        $proximo = $this->post('proximo');
        if ($proximo !== '' && !self::fechaFutura($proximo)) {
            flash('error', 'La próxima fecha de seguimiento debe ser de hoy en adelante.');
            redirigir($ruta);
        }
        if ($texto === '' && !$this->hayAdjuntos()) {
            if ($proximo === '') {
                flash('error', 'Escribe el avance, anexa una foto o archivo, o programa el próximo seguimiento.');
                redirigir($ruta);
            }
            $texto = 'Se programó seguimiento para el ' . date('d/m/Y', strtotime($proximo)) . '.';
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $reservada = $this->post('reservada') === '1';
            $avanceId = (int) Database::ejecutar(
                'INSERT INTO asunto_expediente_avances (expediente_id, usuario_id, fecha, texto, reservada) VALUES (?, ?, ?, ?, ?)',
                [$expediente['id'], Auth::id(), $fecha, (string) Cifrado::cifrar($texto, 'asunto_avance.texto'), (int) $reservada]
            );
            $this->adjuntar((int) $expediente['id'], $oficina, $folio, $avanceId);
            // Sin fecha nueva, la que ya venció queda atendida con este avance; una futura se conserva.
            if ($proximo !== '') {
                $this->programar((int) $expediente['id'], $proximo);
            } elseif (!empty($expediente['proximo_seguimiento']) && $expediente['proximo_seguimiento'] <= date('Y-m-d')) {
                $this->programar((int) $expediente['id'], '');
            }
            Database::ejecutar('UPDATE asunto_expedientes SET actualizado_por = ?, actualizado_en = NOW() WHERE id = ?', [Auth::id(), $expediente['id']]);
            $this->evento((int) $expediente['id'], 'avance', 'Avance de seguimiento del ' . $fecha);
            $pdo->commit();
        } catch (\Throwable $error) {
            $this->fallo($error, 'No se pudo guardar el avance. Vuelve a intentarlo.', $ruta);
        }
        Audit::record('asuntos::avance', 'correcto', $folio);
        if (!$reservada) {
            OficioPersona::avisarNovedad((int) $expediente['id'], $ruta);
        }
        flash('exito', 'Avance registrado.');
        redirigir($ruta);
    }

    private function cambiarCierre(string $folio, array $oficina, bool $cerrar): never
    {
        $expediente = $this->editable($folio, $oficina);
        $estado = $cerrar ? 'cerrado' : 'en_seguimiento';
        Database::ejecutar('UPDATE asunto_expedientes SET estado = ?, actualizado_por = ?, actualizado_en = NOW() WHERE id = ?', [$estado, Auth::id(), $expediente['id']]);
        if ($cerrar) {
            $this->programar((int) $expediente['id'], '');
        }
        $this->evento((int) $expediente['id'], $cerrar ? 'cierre' : 'reapertura', $cerrar ? 'Caso cerrado' : 'Caso reabierto');
        Audit::record('asuntos::' . ($cerrar ? 'cerrar' : 'reabrir'), 'correcto', $folio);
        OficioPersona::avisarNovedad((int) $expediente['id'], $this->rutaRegistro($oficina, $folio), $cerrar ? 'cerró tu asunto' : 'reabrió tu asunto');
        flash('exito', $cerrar ? 'Caso cerrado.' : 'Caso reabierto.');
        redirigir($this->rutaRegistro($oficina, $folio));
    }

    /** Confirma, descarta o agrega a la persona del caso (la que ve el seguimiento desde el QR). */
    private function persona(string $folio, array $oficina): never
    {
        $expediente = $this->editable($folio, $oficina);
        $ruta = $this->rutaRegistro($oficina, $folio);
        $id = (int) $this->post('persona');
        $estado = $this->post('estado');
        $u = Database::una('SELECT id, nombre, email FROM usuarios WHERE id = ? AND activo = 1', [$id]);
        $actual = Database::valor('SELECT estado FROM asunto_expediente_personas WHERE expediente_id = ? AND usuario_id = ?', [$expediente['id'], $id]);
        if (empty($oficina['recibe_oficios']) || !$u || !in_array($estado, ['confirmada', 'descartada'], true) || ($estado === 'descartada' && !$actual)) {
            flash('error', 'Elige a la persona de las coincidencias.');
            redirigir($ruta);
        }
        if (Database::valor('SELECT 1 FROM asunto_expediente_accesos WHERE expediente_id = ? AND email = ?', [$expediente['id'], strtolower((string) $u['email'])])) {
            flash('error', 'Esa cuenta ya está en «Personas con acceso» y ve el expediente. Quítala de ahí para agregarla como persona del caso.');
            redirigir($ruta);
        }
        Database::ejecutar(
            'INSERT INTO asunto_expediente_personas (expediente_id, usuario_id, estado, resuelto_por, resuelto_en) VALUES (?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE estado = VALUES(estado), resuelto_por = VALUES(resuelto_por), resuelto_en = NOW()',
            [$expediente['id'], $id, $estado, Auth::id()]
        );
        $this->evento((int) $expediente['id'], 'persona', ($estado === 'confirmada' ? 'Ve el seguimiento: ' : 'Ya no ve el seguimiento: ') . $u['nombre']);
        Audit::record('asuntos::persona', 'correcto', $folio . ' · cuenta ' . $id . ' · ' . $estado);
        if ($estado === 'confirmada' && $actual !== 'confirmada') {
            \App\Core\PorHacer::avisar($id, 'Ya puedes ver el seguimiento de tu asunto', 'La ' . $oficina['nombre'] . ' te dio acceso al seguimiento de un asunto tuyo. Ábrelo para leerlo.', $ruta, 'asuntos');
        }
        flash('exito', $estado === 'confirmada' ? $u['nombre'] . ' ya ve el seguimiento del caso.' : $u['nombre'] . ' ya no ve el seguimiento.');
        redirigir($ruta);
    }

    /** Deja una nota (con sus archivos) o un archivo suelto solo para la oficina, o lo vuelve a mostrar a la persona del caso. */
    private function reservar(string $folio, array $oficina): never
    {
        $expediente = $this->editable($folio, $oficina);
        $reservada = $this->post('reservada') === '1' ? 1 : 0;
        $avance = (int) $this->post('avance');
        Database::ejecutar(
            'UPDATE ' . ($avance ? 'asunto_expediente_avances' : 'asunto_expediente_archivos') . ' SET reservada = ? WHERE id = ? AND expediente_id = ?',
            [$reservada, $avance ?: (int) $this->post('archivo'), $expediente['id']]
        );
        $this->evento((int) $expediente['id'], 'reserva', $reservada ? 'Nota o archivo solo para la oficina' : 'Nota o archivo visible para la persona del caso');
        Audit::record('asuntos::reservar', 'correcto', $folio);
        flash('exito', $reservada ? 'Queda solo para la Subdirección.' : 'La persona del caso ya puede verlo.');
        redirigir($this->rutaRegistro($oficina, $folio));
    }

    /** Abrir el caso da por leídas sus notificaciones (la ruta es pública, así que el Router no lo hace). */
    private function marcarVista(string $folio): void
    {
        if (isset($_SESSION['impersonador']) || !empty($_SERVER['TRAZAFI_MCP']) || !Auth::esNavegacion()) {
            return;
        }
        $correos = array_values(array_unique([...Identidad::correosDeUsuario(Auth::id()), strtolower((string) Auth::usuario()['email'])]));
        Database::ejecutar('UPDATE notificaciones SET leida_en = NOW() WHERE leida_en IS NULL AND enlace LIKE ? AND email IN (' . implode(',', array_fill(0, count($correos), '?')) . ')', ['%/reg.php?' . $folio, ...$correos]);
    }

    private static function fechaFutura(string $fecha): bool
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        return $f !== false && $f->format('Y-m-d') === $fecha && $fecha >= date('Y-m-d');
    }

    /** Fija (o quita, con '') la próxima fecha de seguimiento; el aviso llegará a quien la programa. */
    private function programar(int $expedienteId, string $fecha): void
    {
        Database::ejecutar(
            'UPDATE asunto_expedientes SET proximo_seguimiento = ?, proximo_por = ?, proximo_avisado = NULL WHERE id = ?',
            [$fecha !== '' ? $fecha : null, $fecha !== '' ? Auth::id() : null, $expedienteId]
        );
        unset($_SESSION['_pendientes']);
    }

    /** Borrado definitivo del caso: filas (en cascada) y su carpeta privada. Queda la bitácora de auditoría. */
    private function eliminar(string $folio, array $oficina): never
    {
        $expediente = $this->editable($folio, $oficina);
        if ($this->post('confirmar') !== 'si') {
            flash('error', 'No se eliminó el caso: falta la confirmación.');
            redirigir($this->rutaRegistro($oficina, $folio));
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::ejecutar('INSERT INTO asunto_folios_retirados (oficina, folio, retirado_por) VALUES (?, ?, ?)', [$oficina['codigo'], $folio, Auth::id()]);
            Database::ejecutar('DELETE FROM asunto_expedientes WHERE id = ?', [$expediente['id']]);
            $pdo->commit();
        } catch (\Throwable $error) {
            $this->fallo($error, 'No se pudo eliminar el caso. Vuelve a intentarlo.', $this->rutaRegistro($oficina, $folio));
        }
        // El folio ya está validado contra su formato, así que la carpeta no puede salir de storage/.
        $carpeta = rtrim((string) \App\Core\App::config('archivos.storage'), '/\\') . DIRECTORY_SEPARATOR . strtolower((string) $oficina['codigo']) . DIRECTORY_SEPARATOR . $folio;
        if (is_dir($carpeta)) {
            foreach (array_diff(scandir($carpeta) ?: [], ['.', '..']) as $nombre) {
                if (!unlink($carpeta . DIRECTORY_SEPARATOR . $nombre)) {
                    error_log('Expediente eliminado: no se pudo borrar un archivo de ' . $folio);
                }
            }
            @rmdir($carpeta);
        }
        unset($_SESSION['_pendientes']);
        Audit::record('asuntos::eliminar', 'correcto', $folio);
        flash('exito', 'Caso eliminado con sus avances y archivos.');
        redirigir('asuntos');
    }

    /** Expediente que la sesión puede modificar; si no, la misma respuesta que un folio inexistente. */
    private function editable(string $folio, array $oficina): array
    {
        $expediente = $this->buscar((string) $oficina['codigo'], $folio);
        if (!$expediente || !AsuntosAccess::puedeVer((int) $expediente['id']) || !AsuntosAccess::esGestor($oficina)) {
            $this->noEncontrado();
        }
        return $expediente;
    }

    private function hayAdjuntos(): bool
    {
        foreach (['archivos', 'fotos'] as $campo) {
            foreach ((array) ($_FILES[$campo]['error'] ?? []) as $codigo) {
                if ($codigo !== UPLOAD_ERR_NO_FILE) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Guarda los archivos y las fotos de la cámara en la carpeta privada del expediente. */
    private function adjuntar(int $expedienteId, array $oficina, string $folio, ?int $avanceId = null): void
    {
        $carpeta = strtolower((string) $oficina['codigo']) . '/' . $folio;
        foreach ([...guardar_archivos('archivos', $carpeta), ...guardar_archivos('fotos', $carpeta, ['jpg', 'jpeg', 'png'])] as $archivo) {
            Database::ejecutar(
                'INSERT INTO asunto_expediente_archivos (expediente_id, avance_id, subido_por, nombre_original, ruta) VALUES (?, ?, ?, ?, ?)',
                [$expedienteId, $avanceId, Auth::id(), mb_substr((string) $archivo['nombre_original'], 0, 255), $archivo['ruta']]
            );
        }
    }

    private function evento(int $expedienteId, string $tipo, string $detalle): void
    {
        Database::ejecutar(
            'INSERT INTO asunto_expediente_eventos (expediente_id, usuario_id, tipo, detalle) VALUES (?, ?, ?, ?)',
            [$expedienteId, Auth::id(), $tipo, $detalle]
        );
    }

    private function fallo(\Throwable $error, string $mensaje, string $ruta): never
    {
        if (Database::pdo()->inTransaction()) {
            Database::pdo()->rollBack();
        }
        if ($error instanceof \InvalidArgumentException) {
            flash('error', $error->getMessage());
        } else {
            error_log('Expediente de asuntos: ' . $error->getMessage());
            flash('error', $mensaje);
        }
        redirigir($ruta);
    }

    public static function tipoImagen(string $ruta): string
    {
        return ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][strtolower(pathinfo($ruta, PATHINFO_EXTENSION))] ?? '';
    }

    private function mostrarImagen(string $rutaRelativa, string $tipo): never
    {
        $base = realpath((string) \App\Core\App::config('archivos.storage'));
        $ruta = $base === false ? false : realpath($base . '/' . $rutaRelativa);
        if ($ruta === false || !is_file($ruta) || !str_starts_with($ruta, rtrim($base, '/\\') . DIRECTORY_SEPARATOR)) {
            $this->noEncontrado();
        }
        header('Content-Type: ' . $tipo);
        header('Content-Disposition: inline');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
        exit;
    }

    private function crear(string $folio, array $oficina): never
    {
        if (!AsuntosAccess::esGestor($oficina) || $this->buscar((string) $oficina['codigo'], $folio) || $this->retirado((string) $oficina['codigo'], $folio)) {
            $this->noEncontrado();
        }
        $u = Auth::usuario();
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $id = Database::ejecutar(
                "INSERT INTO asunto_expedientes (oficina, folio, asunto, personas_caso, fecha, estado, creado_por, actualizado_por) VALUES (?, ?, '', '', CURDATE(), 'abierto', ?, ?)",
                [$oficina['codigo'], $folio, $u['id'], $u['id']]
            );
            Database::ejecutar(
                'INSERT INTO asunto_expediente_accesos (expediente_id, email, creado_por) VALUES (?, ?, ?)',
                [$id, strtolower((string) $u['email']), $u['id']]
            );
            Database::ejecutar(
                "INSERT INTO asunto_expediente_eventos (expediente_id, usuario_id, tipo, detalle) VALUES (?, ?, 'creacion', 'Entrada abierta desde código QR')",
                [$id, $u['id']]
            );
            $carpeta = rtrim((string) \App\Core\App::config('archivos.storage'), '/\\') . DIRECTORY_SEPARATOR . strtolower((string) $oficina['codigo']) . DIRECTORY_SEPARATOR . $folio;
            if (!is_dir($carpeta) && !mkdir($carpeta, 0750, true)) {
                throw new \RuntimeException('No se pudo crear la carpeta del expediente.');
            }
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('No se pudo abrir el expediente de asuntos: ' . $error->getMessage());
            flash('error', 'No se pudo abrir la entrada. Intenta de nuevo.');
            redirigir($this->rutaRegistro($oficina, $folio));
        }
        Audit::record('asuntos::crear', 'correcto', $folio);
        flash('exito', 'Entrada abierta. Completa el expediente y su lista de acceso.');
        redirigir($this->rutaRegistro($oficina, $folio));
    }

    private function guardar(string $folio, array $oficina): never
    {
        $expediente = $this->editable($folio, $oficina);

        $asunto = $this->post('asunto');
        $personasCaso = implode("\n", self::lista('personas_caso'));
        $fecha = $this->post('fecha');
        $estado = $this->post('estado');
        if ($asunto === '' || mb_strlen($asunto) > 500 || mb_strlen($personasCaso) > 5000) {
            flash('error', 'Indica el asunto y respeta la longitud máxima de los campos.');
            redirigir($this->rutaRegistro($oficina, $folio));
        }
        $fechaObj = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if (!$fechaObj || $fechaObj->format('Y-m-d') !== $fecha) {
            flash('error', 'La fecha no es válida.');
            redirigir($this->rutaRegistro($oficina, $folio));
        }
        $estados = ['abierto', 'en_seguimiento', 'en_espera', 'atendido', 'cerrado'];
        if (!in_array($estado, $estados, true)) {
            flash('error', 'El estado no es válido.');
            redirigir($this->rutaRegistro($oficina, $folio));
        }

        $proximo = $estado === 'cerrado' ? '' : $this->post('proximo');
        $cambiaProximo = $proximo !== (string) ($expediente['proximo_seguimiento'] ?? '');
        if ($cambiaProximo && $proximo !== '' && !self::fechaFutura($proximo)) {
            flash('error', 'La próxima fecha de seguimiento debe ser de hoy en adelante.');
            redirigir($this->rutaRegistro($oficina, $folio));
        }

        $correosTexto = str_replace([',', ';'], "\n", implode("\n", self::lista('correos_acceso')));
        $correos = array_values(array_unique(array_filter(array_map(
            static fn(string $email): string => strtolower(trim($email)),
            explode("\n", $correosTexto)
        ))));
        $correoActual = strtolower((string) Auth::usuario()['email']);
        if (!in_array($correoActual, $correos, true)) {
            $correos[] = $correoActual;
        }
        if (count($correos) > 50 || array_filter($correos, static fn(string $email): bool => !AsuntosAccess::emailInstitucional($email))) {
            flash('error', 'Las personas con acceso deben tener correo institucional válido (máximo 50).');
            redirigir($this->rutaRegistro($oficina, $folio));
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            Database::ejecutar(
                'UPDATE asunto_expedientes SET asunto = ?, personas_caso = ?, fecha = ?, estado = ?, actualizado_por = ?, actualizado_en = NOW() WHERE id = ?',
                [$asunto, $personasCaso, $fecha, $estado, Auth::id(), $expediente['id']]
            );
            Database::ejecutar('DELETE FROM asunto_expediente_accesos WHERE expediente_id = ?', [$expediente['id']]);
            foreach ($correos as $email) {
                Database::ejecutar(
                    'INSERT INTO asunto_expediente_accesos (expediente_id, email, creado_por) VALUES (?, ?, ?)',
                    [$expediente['id'], $email, Auth::id()]
                );
            }
            $this->adjuntar((int) $expediente['id'], $oficina, $folio);
            if ($cambiaProximo) {
                $this->programar((int) $expediente['id'], $proximo);
            }
            $this->evento((int) $expediente['id'], 'actualizacion', 'Expediente actualizado; estado: ' . $estado);
            $pdo->commit();
        } catch (\Throwable $error) {
            $this->fallo($error, 'No se pudo guardar el expediente. Revisa los datos y vuelve a intentarlo.', $this->rutaRegistro($oficina, $folio));
        }
        Audit::record('asuntos::guardar', 'correcto', $folio);
        flash('exito', 'Expediente actualizado.');
        redirigir($this->rutaRegistro($oficina, $folio));
    }

    private function mostrar(array $expediente, string $folio, array $oficina, string $alcance, bool $puedeEnviar): void
    {
        $accesos = Database::todas(
            'SELECT a.email, u.nombre FROM asunto_expediente_accesos a LEFT JOIN usuarios u ON LOWER(u.email) COLLATE utf8mb4_unicode_ci = LOWER(a.email) COLLATE utf8mb4_unicode_ci AND u.activo = 1 WHERE a.expediente_id = ? ORDER BY COALESCE(u.nombre, a.email) COLLATE utf8mb4_unicode_ci',
            [$expediente['id']]
        );
        $archivos = Database::todas(
            'SELECT a.*, u.nombre AS autor FROM asunto_expediente_archivos a JOIN usuarios u ON u.id = a.subido_por WHERE a.expediente_id = ? ORDER BY a.creado_en DESC, a.id DESC',
            [$expediente['id']]
        );
        $avances = Database::todas(
            'SELECT v.*, u.nombre AS autor FROM asunto_expediente_avances v JOIN usuarios u ON u.id = v.usuario_id WHERE v.expediente_id = ? ORDER BY v.fecha DESC, v.id DESC',
            [$expediente['id']]
        );
        foreach ($avances as &$avance) {
            $avance['texto'] = (string) Cifrado::descifrar($avance['texto'], 'asunto_avance.texto');
        }
        unset($avance);
        $personas = Database::todas('SELECT p.usuario_id, p.estado, p.creado_en, u.nombre, u.email FROM asunto_expediente_personas p JOIN usuarios u ON u.id = p.usuario_id WHERE p.expediente_id = ? ORDER BY p.id', [$expediente['id']]);
        $idsPersonas = array_map('intval', array_column($personas, 'usuario_id'));
        // Los archivos de una nota reservada también lo son; después se quita lo que esta sesión no debe ver.
        $reservadas = array_column(array_filter($avances, static fn(array $v): bool => (bool) $v['reservada']), 'id');
        foreach ($archivos as &$archivo) {
            $archivo['reservada'] = (int) ((bool) $archivo['reservada'] || in_array($archivo['avance_id'], $reservadas));
        }
        unset($archivo);
        $archivos = array_values(array_filter($archivos, static fn(array $a): bool => AsuntosAccess::visible($alcance, (bool) $a['reservada'], (int) $a['subido_por'], in_array((int) $a['subido_por'], $idsPersonas, true))));
        $avances = array_values(array_filter($avances, static fn(array $v): bool => AsuntosAccess::visible($alcance, (bool) $v['reservada'], (int) $v['usuario_id'], in_array((int) $v['usuario_id'], $idsPersonas, true))));
        if (in_array($alcance, ['persona', 'propio'], true)) {
            $this->vista('persona', [
                'titulo' => 'Seguimiento de tu asunto', 'folio' => $folio, 'expediente' => $expediente, 'archivos' => $archivos, 'avances' => $avances, 'oficina' => $oficina,
                'alcance' => $alcance, 'puedeEnviar' => $puedeEnviar, 'enviados' => in_array(Auth::id(), array_map('intval', array_column($avances, 'usuario_id')), true),
            ] + self::UBICACION);
            return;
        }
        $this->vista('expediente', [
            'titulo' => $folio,
            'folio' => $folio,
            'expediente' => $expediente,
            'accesos' => $accesos,
            'archivos' => $archivos,
            'avances' => $avances,
            'puedeEditar' => $alcance === 'todo',
            'personas' => !empty($oficina['recibe_oficios']) ? $personas : null,
            'idsPersonas' => $idsPersonas,
            'oficina' => $oficina,
        ] + self::UBICACION);
    }

    private function buscar(string $oficina, string $folio): ?array
    {
        return Database::una('SELECT * FROM asunto_expedientes WHERE oficina = ? AND folio = ?', [$oficina, $folio]);
    }

    private function retirado(string $oficina, string $folio): bool
    {
        return (int) Database::valor('SELECT COUNT(*) FROM asunto_folios_retirados WHERE oficina = ? AND folio = ?', [$oficina, $folio]) > 0;
    }

    private function rutaRegistro(array $oficina, string $folio): string
    {
        return 'fila/' . $oficina['ruta'] . '/reg.php?' . $folio;
    }

    private function cabecerasPrivadas(): void
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: no-referrer');
    }

    private function noEncontrado(): never
    {
        http_response_code(404);
        View::render('errores/404', ['titulo' => 'Expediente no disponible'], Auth::usuario() ? 'app' : 'auth');
        exit;
    }
}
