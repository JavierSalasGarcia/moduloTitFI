<?php
declare(strict_types=1);

namespace App\Modules\Metas\Services;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Modules\Consejos\Services\FirmaConfig;
use App\Modules\Consejos\Services\SolicitudOficio;
use App\Modules\Consejos\Services\Solicitudes;
use App\Modules\Notificaciones\Notificaciones;
use App\Modules\Titulacion\Services\Autoridades;

/**
 * Comisiones (un Responsable y colaboradores, sin máximo) que atienden en un año una tarea de las metas (docs/METAS_PLAN_DESARROLLO.md).
 *
 * abierta: cualquier persona con cuenta se propone (QR de la ficha); quien ocupa el puesto invita a propuestos o a otros,
 *          y cada invitado acepta o rechaza (si rechaza, se invita a otro).
 * enviada: desde un mes antes de que empiece la tarea, quien ocupa el puesto firma y envía la solicitud a la cartera de
 *          los HH. Consejos; ya no cambian sus integrantes. A quienes se propusieron y no quedaron se les avisa.
 * aprobada: con el aval de los Consejos, el Subdirector Académico la aprueba; se genera el oficio de comisión (Responsable y colaboradores)
 *          que firman el Subdirector Académico (Secretario) y el Director (Presidente) en Firmas. Los integrantes suben
 *          las evidencias y quien ocupa el puesto las acepta o regresa.
 * cumplida: todas las entregas del año aceptadas; la solicitud de constancia va sola a la cartera de los Consejos.
 * constancia: con la validación de los Consejos, el Subdirector Académico emite la constancia (mismas dos firmas).
 */
final class Comisiones
{
    public const PAPELES = ['responsable' => 'Responsable', 'colaborador' => 'Colaborador'];
    public const ESTADOS = ['abierta' => 'Formándose', 'cerrada' => 'Integrada, por enviar a los Consejos', 'enviada' => 'En los HH. Consejos', 'aprobada' => 'Aprobada', 'cumplida' => 'Cumplida, constancia en los Consejos', 'constancia' => 'Con constancia'];

    public static function clave(array $e): string
    {
        return sha1(Metas::claveAnual($e));
    }

    private static function conMiembros(?array $c): ?array
    {
        if (!$c) {
            return null;
        }
        $c['miembros'] = Database::todas('SELECT u.id, u.nombre, u.email, m.estado, m.papel FROM pdm_comision_miembros m JOIN usuarios u ON u.id = m.usuario_id
            WHERE m.comision_id = ? ORDER BY FIELD(m.estado, \'aceptado\', \'invitado\', \'rechazado\'), FIELD(m.papel, \'responsable\', \'colaborador\'), u.nombre', [(int) $c['id']]);
        $c['aceptados'] = array_values(array_filter($c['miembros'], static fn($m) => $m['estado'] === 'aceptado'));
        return $c;
    }

    /** Comisión de la tarea anual de esta entrega, con sus integrantes (invitados, aceptados y rechazados). */
    public static function de(array $e): ?array
    {
        try {
            return self::conMiembros(Database::una('SELECT * FROM pdm_comisiones WHERE tarea = ?', [self::clave($e)]) ?: null);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Crea la comisión (abierta) si aún no existe. */
    private static function asegurar(array $e): array
    {
        if ($c = self::de($e)) {
            return $c;
        }
        $anio = Metas::delAnio($e);
        $acts = json_decode((string) $e['actividades'], true) ?: [];
        Database::ejecutar('INSERT IGNORE INTO pdm_comisiones (puesto, anio, tarea, entrega_id, metas, actividad, creada_por) VALUES (?, ?, ?, ?, ?, ?, ?)', [
            $e['puesto'], (int) $e['anio'], self::clave($e), (int) ($anio[0]['id'] ?? $e['id']),
            mb_substr(implode(' · ', array_values(array_unique(array_column($anio, 'meta_id')))), 0, 200),
            mb_substr($acts ? implode('; ', array_map(static fn($a) => trim((string) ($a['descripcion'] ?? '')), $acts)) : (string) $e['texto'], 0, 1000),
            Auth::id() ?: null,
        ]);
        Fichas::codigo($e);
        return self::de($e);
    }

    /** Nombres de los integrantes que aceptaron, por tarea anual. @return array<string,string[]> */
    public static function nombres(array $puestos, array $anios): array
    {
        if (!$puestos || !$anios) {
            return [];
        }
        try {
            $filas = Database::todas("SELECT c.tarea, u.nombre FROM pdm_comisiones c JOIN pdm_comision_miembros m ON m.comision_id = c.id AND m.estado = 'aceptado'
                JOIN usuarios u ON u.id = m.usuario_id WHERE c.puesto IN (" . implode(',', array_fill(0, count($puestos), '?')) . ') AND c.anio IN ('
                . implode(',', array_map('intval', $anios)) . ') ORDER BY u.nombre', array_values($puestos));
        } catch (\Throwable) {
            return [];
        }
        $r = [];
        foreach ($filas as $f) {
            $r[$f['tarea']][] = (string) $f['nombre'];
        }
        return $r;
    }

    /** Comisiones en que la sesión fue invitada o es integrante. */
    public static function mias(): array
    {
        $uid = (int) Auth::id();
        if ($uid <= 0) {
            return [];
        }
        return \App\Core\CacheSolicitud::recordar('metas.comisiones|' . $uid, static function () use ($uid): array {
            try {
                return Database::todas("SELECT c.*, m.estado AS mi_estado FROM pdm_comisiones c JOIN pdm_comision_miembros m ON m.comision_id = c.id
                    WHERE m.usuario_id = ? AND m.estado <> 'rechazado' ORDER BY c.anio, c.id", [$uid]);
            } catch (\Throwable) {
                return [];
            }
        });
    }

    /**
     * Seguimiento de un profesor: comisiones donde fue invitado o es integrante (con su papel) y aquellas a las que se postuló
     * sin estar todavía invitado. Cada fila trae entregas del año y el enlace a su panel.
     */
    public static function delProfesor(int $uid): array
    {
        $r = [];
        try {
            foreach (Database::todas("SELECT c.*, m.estado AS mi_estado, m.papel AS mi_papel FROM pdm_comisiones c JOIN pdm_comision_miembros m ON m.comision_id = c.id
                WHERE m.usuario_id = ? AND m.estado <> 'rechazado' ORDER BY c.anio, c.id", [$uid]) as $c) {
                $e = Metas::entrega((int) $c['entrega_id']);
                if (!$e) {
                    continue;
                }
                $panel = in_array($c['estado'], ['aprobada', 'cumplida', 'constancia'], true) && $c['mi_estado'] === 'aceptado';
                $r[] = $c + ['ficha' => Fichas::identificador($e), 'entregas' => Metas::delAnio($e),
                    'enlace' => $panel ? 'metas/tarea/' . (int) $e['id'] : Fichas::ruta($e),
                    'situacion' => $c['mi_estado'] === 'invitado' ? 'Invitación por responder' : (self::ESTADOS[$c['estado']] ?? '')];
            }
            foreach (Database::todas('SELECT p.tarea, p.papel FROM pdm_propuestas p WHERE p.usuario_id = ?', [$uid]) as $p) {
                $f = Database::una('SELECT entrega_id FROM pdm_fichas WHERE tarea = ?', [$p['tarea']]);
                $e = $f ? Metas::entrega((int) $f['entrega_id']) : null;
                if (!$e || array_filter($r, static fn($x) => self::clave($e) === $x['tarea'])) {
                    continue;
                }
                $c = self::de($e);
                $r[] = ['tarea' => self::clave($e), 'metas' => $c['metas'] ?? $e['meta_id'], 'anio' => (int) $e['anio'], 'actividad' => $c['actividad'] ?? self::titulo($e),
                    'mi_papel' => $p['papel'], 'mi_estado' => 'postulado', 'ficha' => Fichas::identificador($e), 'entregas' => Metas::delAnio($e), 'enlace' => Fichas::ruta($e),
                    'situacion' => self::disponible($c) ? 'Postulación enviada' : 'La comisión ya se integró'];
            }
        } catch (\Throwable) {
        }
        return $r;
    }

    /** Todas las comisiones (vista de la Subdirección Académica), con sus integrantes. */
    public static function todas(?int $anio = null): array
    {
        try {
            $filas = Database::todas('SELECT * FROM pdm_comisiones' . ($anio ? ' WHERE anio = ' . (int) $anio : '') . ' ORDER BY anio, puesto, id');
        } catch (\Throwable) {
            return [];
        }
        return array_map([self::class, 'conMiembros'], $filas);
    }

    /** ¿Se puede todavía proponer o invitar? (hasta que la coordinación cierre la comisión). */
    public static function disponible(?array $c): bool
    {
        return !$c || $c['estado'] === 'abierta';
    }

    /** «Responsable: …. Colaboradores: …» con grado, para la solicitud, el oficio y la constancia. */
    public static function integrantesTexto(array $c, bool $conGrado = true): string
    {
        $nom = static fn(array $m): string => $conGrado ? Solicitudes::conGrado(Database::una('SELECT nombre, grado FROM usuarios WHERE id = ?', [(int) $m['id']]) ?: $m) : (string) $m['nombre'];
        $resp = array_map($nom, array_filter($c['aceptados'], static fn($m) => $m['papel'] === 'responsable'));
        $col = array_map($nom, array_filter($c['aceptados'], static fn($m) => $m['papel'] !== 'responsable'));
        return 'Responsable: ' . implode(', ', $resp) . ($col ? '. Colaboradores: ' . implode(', ', $col) : '');
    }

    /** ¿La sesión es integrante (aceptado) de la comisión de esta entrega? */
    public static function esIntegrante(array $e, ?int $uid = null): bool
    {
        $uid ??= (int) Auth::id();
        $c = self::de($e);
        if (!$c || !in_array($c['estado'], ['aprobada', 'cumplida', 'constancia'], true)) {
            return false;
        }
        foreach ($c['aceptados'] as $m) {
            if ((int) $m['id'] === $uid) {
                return true;
            }
        }
        return false;
    }

    /** ¿La comisión de esta entrega está aprobada (y entonces es la que sube las evidencias)? */
    public static function aprobada(array $e): bool
    {
        $c = self::de($e);
        return $c !== null && in_array($c['estado'], ['aprobada', 'cumplida', 'constancia'], true);
    }

    // ------------------------------------------------------------------ propuestas e invitaciones

    public static function propuestos(array $e): array
    {
        try {
            return Database::todas('SELECT u.id, u.nombre, u.email, p.papel, p.creado_en FROM pdm_propuestas p JOIN usuarios u ON u.id = p.usuario_id WHERE p.tarea = ? ORDER BY p.creado_en', [self::clave($e)]);
        } catch (\Throwable) {
            return [];
        }
    }

    /** Papel con que se postuló la persona, o null. */
    public static function sePropuso(array $e, int $uid): ?string
    {
        $p = Database::valor('SELECT papel FROM pdm_propuestas WHERE tarea = ? AND usuario_id = ?', [self::clave($e), $uid]);
        return $p ? (string) $p : null;
    }

    /** @throws \InvalidArgumentException */
    public static function proponer(array $e, int $uid, bool $retirar = false, string $papel = 'colaborador'): void
    {
        if (!self::disponible(self::de($e))) {
            throw new \InvalidArgumentException('Esta comisión ya no está disponible.');
        }
        if ($retirar) {
            Database::ejecutar('DELETE FROM pdm_propuestas WHERE tarea = ? AND usuario_id = ?', [self::clave($e), $uid]);
            return;
        }
        $papel = isset(self::PAPELES[$papel]) ? $papel : 'colaborador';
        Database::ejecutar('INSERT INTO pdm_propuestas (tarea, usuario_id, papel) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE papel = VALUES(papel)', [self::clave($e), $uid, $papel]);
        $t = Puestos::titular($e['puesto']);
        if ($t && !empty($t['email'])) {
            Notificaciones::crear($t['email'], 'Alguien se propuso para una comisión de metas',
                Solicitudes::nombreCompleto($uid) . ' se propuso como ' . mb_strtolower(self::PAPELES[$papel]) . ' para la comisión de ' . self::titulo($e) . '. Revísalo y, si quieres, invítalo.',
                'metas/tarea/' . (int) $e['id'] . '#comision', 'metas', null, true);
        }
    }

    /** Invita a estas personas con un papel (Responsable o colaborador). @param int[] $ids @throws \InvalidArgumentException */
    public static function invitar(array $e, array $ids, string $papel = 'colaborador'): int
    {
        $c = self::asegurar($e);
        if ($c['estado'] !== 'abierta') {
            throw new \InvalidArgumentException('La comisión ya está cerrada; sus integrantes ya no cambian.');
        }
        $papel = isset(self::PAPELES[$papel]) ? $papel : 'colaborador';
        $ya = array_map('intval', array_column($c['miembros'], 'id'));
        $n = 0;
        foreach (array_values(array_unique(array_filter(array_map('intval', $ids)))) as $id) {
            $u = Database::una("SELECT id, nombre, email FROM usuarios WHERE id = ? AND activo = 1 AND rol <> 'alumno'", [$id]);
            if (!$u) {
                throw new \InvalidArgumentException('Elige a las personas de la lista.');
            }
            if (in_array($id, $ya, true)) {
                Database::ejecutar("UPDATE pdm_comision_miembros SET estado = 'invitado', papel = ?, invitado_en = NOW(), respondido_en = NULL WHERE comision_id = ? AND usuario_id = ? AND estado = 'rechazado'", [$papel, (int) $c['id'], $id]);
            } else {
                Database::ejecutar('INSERT INTO pdm_comision_miembros (comision_id, usuario_id, papel, estado) VALUES (?, ?, ?, ?)', [(int) $c['id'], $id, $papel, 'invitado']);
            }
            $n++;
            $txt = Puestos::nombre($e['puesto']) . ' te invita como ' . mb_strtolower(self::PAPELES[$papel]) . ' a la comisión que atenderá en ' . (int) $e['anio'] . ' «' . $c['actividad'] . '» (metas ' . $c['metas']
                . ' del Plan de Desarrollo). Revisa lo que implica y acepta o rechaza la invitación.';
            Notificaciones::crear((string) $u['email'], 'Invitación a una comisión del Plan de Desarrollo', $txt, Fichas::rutaComision($c), 'metas');
            self::correo((string) $u['email'], 'Invitación a una comisión del Plan de Desarrollo', $txt . "\n\n" . self::url(Fichas::rutaComision($c)));
            Metas::registrar(null, (int) $c['entrega_id'], 'comision', 'Invitación a ' . $u['nombre'] . ' (' . mb_strtolower(self::PAPELES[$papel]) . ')');
        }
        return $n;
    }

    /** La coordinación cambia el papel de un invitado o integrante mientras la comisión siga abierta. */
    public static function cambiarPapel(array $e, int $uid, string $papel): void
    {
        $c = self::de($e);
        if (!$c || $c['estado'] !== 'abierta' || !isset(self::PAPELES[$papel])) {
            throw new \InvalidArgumentException('La comisión ya está cerrada; sus integrantes ya no cambian.');
        }
        Database::ejecutar('UPDATE pdm_comision_miembros SET papel = ? WHERE comision_id = ? AND usuario_id = ?', [$papel, (int) $c['id'], $uid]);
        Metas::registrar(null, (int) $c['entrega_id'], 'comision', Solicitudes::nombreCompleto($uid) . ': ' . mb_strtolower(self::PAPELES[$papel]));
    }

    /**
     * La coordinación cierra la comisión cuando a su juicio hay suficientes aceptados: exactamente un Responsable que aceptó.
     * Se retiran las invitaciones sin respuesta y el QR deja de aceptar postulaciones; se avisa a quienes no quedaron.
     */
    public static function cerrar(array $e): string
    {
        $c = self::de($e);
        if (!$c || $c['estado'] !== 'abierta') {
            throw new \InvalidArgumentException('Esta comisión ya está cerrada.');
        }
        $resp = array_filter($c['aceptados'], static fn($m) => $m['papel'] === 'responsable');
        if (count($resp) !== 1) {
            throw new \InvalidArgumentException(count($resp) ? 'Solo puede haber un Responsable: cambia a los demás a colaboradores.' : 'Para cerrarla debe haber un Responsable que haya aceptado la invitación.');
        }
        foreach ($c['miembros'] as $m) {
            if ($m['estado'] === 'invitado') {
                Notificaciones::crear((string) $m['email'], 'La comisión ya quedó integrada', 'La comisión de ' . $c['metas'] . ' (' . (int) $c['anio'] . ') ya quedó integrada; tu invitación ya no está vigente. '
                    . 'Puedes buscar otra comisión en los catálogos.', 'metas/catalogo', 'metas');
            }
        }
        Database::ejecutar("DELETE FROM pdm_comision_miembros WHERE comision_id = ? AND estado <> 'aceptado'", [(int) $c['id']]);
        Database::ejecutar("UPDATE pdm_comisiones SET estado = 'cerrada', cerrada_en = NOW() WHERE id = ?", [(int) $c['id']]);
        try {
            self::crearGrupo($e, $c);
        } catch (\Throwable $ex) {
            error_log('Metas: grupo de la comisión ' . (int) $c['id'] . ': ' . $ex->getMessage());
        }
        Metas::registrar(null, (int) $c['entrega_id'], 'comision', 'Comisión cerrada: ' . self::integrantesTexto($c, false));
        // A quienes se propusieron y no quedaron: aviso con el enlace a los catálogos.
        $quedaron = array_map('intval', array_column($c['aceptados'], 'id'));
        foreach (self::propuestos($e) as $p) {
            if (in_array((int) $p['id'], $quedaron, true)) {
                continue;
            }
            $txt = 'La comisión de ' . $c['metas'] . ' (' . (int) $c['anio'] . ', «' . $c['actividad'] . '») ya quedó integrada. Gracias por proponerte. '
                . 'Puedes buscar otra comisión en los catálogos: ' . self::url('metas/catalogo');
            Notificaciones::crear((string) $p['email'], 'La comisión a la que te propusiste ya quedó integrada', $txt, 'metas/catalogo', 'metas');
            self::correo((string) $p['email'], 'La comisión a la que te propusiste ya quedó integrada', $txt);
            Database::ejecutar('UPDATE pdm_propuestas SET avisado_en = NOW() WHERE tarea = ? AND usuario_id = ?', [self::clave($e), (int) $p['id']]);
        }
        return 'Comisión cerrada. El QR ya no acepta postulaciones' . (date('Y-m-d') >= self::envioDesde($e) ? '; ya puedes enviarla a los HH. Consejos.' : '; podrás enviarla a los HH. Consejos a partir del ' . date('d/m/Y', strtotime(self::envioDesde($e))) . '.');
    }

    /**
     * Grupo de destinatarios (el mismo mecanismo de «Convocar reuniones») con solo los integrantes de la comisión.
     * Lo crea a nombre del Responsable y lo ve cada integrante; la coordinación no queda dentro.
     */
    private static function crearGrupo(array $e, array $c): void
    {
        if (!\App\Core\RecipientGroups::ready() || !empty($c['grupo_id'])) {
            return;
        }
        $resp = array_values(array_filter($c['aceptados'], static fn($m) => $m['papel'] === 'responsable'));
        $nombre = mb_substr('Comisión ' . Fichas::identificador($e) . ' · ' . $c['metas'] . ' (' . (int) $c['anio'] . ')', 0, 160);
        $gid = Database::ejecutar("INSERT INTO destinatario_grupos (nombre, creador_id, visibilidad, version, creado_en, actualizado_en) VALUES (?, ?, 'publico', 1, NOW(), NOW())",
            [$nombre, (int) $resp[0]['id']]);
        foreach ($c['aceptados'] as $m) {
            Database::ejecutar('INSERT IGNORE INTO destinatario_grupo_miembros (grupo_id, usuario_id) VALUES (?, ?)', [(int) $gid, (int) $m['id']]);
            Database::ejecutar("INSERT IGNORE INTO destinatario_grupo_acceso (grupo_id, tipo, clave) VALUES (?, 'usuario', ?)", [(int) $gid, (string) (int) $m['id']]);
        }
        Database::ejecutar('UPDATE pdm_comisiones SET grupo_id = ? WHERE id = ?', [(int) $gid, (int) $c['id']]);
    }

    /** ¿La sesión es el Responsable (aceptado) de la comisión ya cerrada de esta entrega? */
    public static function esResponsable(array $e, ?int $uid = null): bool
    {
        $uid ??= (int) Auth::id();
        $c = self::de($e);
        if (!$c || $c['estado'] === 'abierta') {
            return false;
        }
        foreach ($c['aceptados'] as $m) {
            if ((int) $m['id'] === $uid && $m['papel'] === 'responsable') {
                return true;
            }
        }
        return false;
    }

    /**
     * Datos para prellenar «Convocar reuniones» desde la comisión: sus integrantes como invitados y el asunto a partir de la ficha.
     * Solo para el Responsable; si no lo es, null.
     */
    public static function datosReunion(int $comisionId): ?array
    {
        $c = Database::una('SELECT * FROM pdm_comisiones WHERE id = ?', [$comisionId]);
        $e = $c ? Metas::entrega((int) $c['entrega_id']) : null;
        if (!$e || !self::esResponsable($e)) {
            return null;
        }
        $c = self::de($e);
        $hoy = (int) date('Y') === (int) $c['anio'] ? (int) ceil((int) date('n') / 3) : 1;
        $tris = array_map(static fn($p) => (int) $p['trimestre'], Metas::delAnio($e));
        $t = $tris ? (array_values(array_filter($tris, static fn($x) => $x >= $hoy))[0] ?? max($tris)) : $hoy;
        $personas = array_map(static fn($m) => ['usuario_id' => (int) $m['id'], 'nombre' => $m['nombre'], 'correo' => $m['email'], 'tipo' => 'interno'], $c['aceptados']);
        return [
            'asunto' => mb_substr('Comisión ' . Fichas::identificador($e) . ': ' . $t . '.º trimestre de ' . (int) $c['anio'], 0, 200),
            'descripcion' => 'Reunión de la comisión de la ficha ' . Fichas::identificador($e) . ' (metas ' . $c['metas'] . ' del Plan de Desarrollo): «' . $c['actividad'] . '». '
                . 'Trimestre en curso: ' . $t . '.º de ' . (int) $c['anio'] . '. ' . self::integrantesTexto($c, false) . '.',
            'presidente_id' => (int) Auth::id(), 'posgrado_id' => null, 'personas' => $personas,
        ];
    }

    /** Quita a un invitado o integrante mientras la comisión siga abierta. */
    public static function quitar(array $e, int $uid): void
    {
        $c = self::de($e);
        if (!$c || $c['estado'] !== 'abierta') {
            throw new \InvalidArgumentException('La comisión ya está cerrada; sus integrantes ya no cambian.');
        }
        Database::ejecutar('DELETE FROM pdm_comision_miembros WHERE comision_id = ? AND usuario_id = ?', [(int) $c['id'], $uid]);
        Metas::registrar(null, (int) $c['entrega_id'], 'comision', 'Se quitó a ' . Solicitudes::nombreCompleto($uid));
    }

    /** La persona invitada acepta o rechaza. @throws \InvalidArgumentException */
    public static function responder(array $e, int $uid, bool $acepta): void
    {
        $c = self::de($e);
        $mio = $c ? array_values(array_filter($c['miembros'], static fn($m) => (int) $m['id'] === $uid && $m['estado'] === 'invitado')) : [];
        if (!$c || $c['estado'] !== 'abierta' || !$mio) {
            throw new \InvalidArgumentException('Esta invitación ya no está vigente.');
        }
        Database::ejecutar('UPDATE pdm_comision_miembros SET estado = ?, respondido_en = NOW() WHERE comision_id = ? AND usuario_id = ?', [$acepta ? 'aceptado' : 'rechazado', (int) $c['id'], $uid]);
        Metas::registrar(null, (int) $c['entrega_id'], 'comision', $mio[0]['nombre'] . ($acepta ? ' aceptó' : ' rechazó') . ' la invitación');
        $t = Puestos::titular($c['puesto']);
        if ($t && !empty($t['email'])) {
            Notificaciones::crear($t['email'], ($acepta ? 'Aceptó' : 'Rechazó') . ' la invitación a la comisión: ' . $mio[0]['nombre'],
                $mio[0]['nombre'] . ($acepta ? ' aceptó' : ' rechazó') . ' formar parte de la comisión de ' . $c['metas'] . ' (' . (int) $c['anio'] . ').'
                . ($acepta ? '' : ' Puedes invitar a otra persona.'), 'metas/tarea/' . (int) $c['entrega_id'] . '#comision', 'metas');
        }
    }

    // ------------------------------------------------------------------ Consejos

    /** Primer día desde el que se puede enviar a los Consejos: un mes antes del inicio de la tarea. */
    public static function envioDesde(array $e): string
    {
        $anio = Metas::delAnio($e);
        $t = $anio ? min(array_map(static fn($p) => (int) $p['trimestre'], $anio)) : (int) $e['trimestre'];
        return date('Y-m-d', mktime(0, 0, 0, ($t - 1) * 3, 1, (int) $e['anio']));   // mes anterior al primer mes del trimestre
    }

    /** Quien ocupa el puesto firma y envía la solicitud de la comisión a la cartera de los Consejos. @throws \InvalidArgumentException */
    public static function enviar(array $e): string
    {
        $c = self::de($e);
        if (!$c || $c['estado'] !== 'cerrada') {
            throw new \InvalidArgumentException('Primero cierra la comisión con sus integrantes.');
        }
        if (date('Y-m-d') < self::envioDesde($e)) {
            throw new \InvalidArgumentException('Se envía a los Consejos a partir del ' . date('d/m/Y', strtotime(self::envioDesde($e))) . ', un mes antes de que empiece la tarea.');
        }
        $anio = Metas::delAnio($e);
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        [$ini, $fin] = self::vigencia($anio);
        $solicitud = '<p>' . $esc(Puestos::nombre($c['puesto'])) . ' solicita a los H.H. Consejos Académico y de Gobierno el aval para <b>asignar la comisión</b> integrada por '
            . $esc(self::integrantesTexto($c)) . ', para atender, del ' . $esc(self::fechaLarga($ini)) . ' al ' . $esc(self::fechaLarga($fin)) . ', la actividad «' . $esc((string) $c['actividad'])
            . '», correspondiente a las metas ' . $esc((string) $c['metas']) . ' del Plan de Desarrollo 2026-2030 de la Facultad.</p>';
        $ante = '<ul><li>Lo que se requiere en ' . (int) $c['anio'] . ':</li></ul>' . self::tabla($anio)
            . '<p><i>Solicitud generada en Traza FI desde Metas del Plan de Desarrollo; los integrantes aceptaron la invitación en la plataforma.</i></p>';
        $uid = (int) Auth::id();
        $modo = FirmaConfig::efectivo('solicitud_solicitante');
        $sid = Database::ejecutar(
            "INSERT INTO consejos_solicitudes (folio, solicitante_id, grupo, plantilla, solicitud_html, antecedentes_html, profesores, coordinador_id, coordinacion, estado, vobo_tipo, vobo_por, vobo_en, enviado_en, modo_solicitante, modo_vobo)
             VALUES ('', ?, 'profesor', 'metas_comision', ?, ?, ?, ?, ?, 'visto_bueno', 'enterado', ?, NOW(), NOW(), ?, ?)",
            [$uid, $solicitud, $ante, implode(',', array_column($c['aceptados'], 'id')), $uid, mb_substr(Puestos::nombre($c['puesto']), 0, 200), $uid, $modo, $modo]
        );
        $folio = Solicitudes::folio((int) $sid);
        Database::ejecutar('UPDATE consejos_solicitudes SET folio = ? WHERE id = ?', [$folio, (int) $sid]);
        \App\Core\FirmaAusencia::registrar('consejos_solicitud', (int) $sid, $uid);
        try {
            SolicitudOficio::regenerar(Database::una('SELECT * FROM consejos_solicitudes WHERE id = ?', [(int) $sid]));
        } catch (\Throwable $ex) {
            error_log('Metas: oficio de la solicitud de comisión: ' . $ex->getMessage());
        }
        Database::ejecutar("UPDATE pdm_comisiones SET estado = 'enviada', enviada_en = NOW(), solicitud_asignacion_id = ? WHERE id = ?", [(int) $sid, (int) $c['id']]);
        Metas::registrar(null, (int) $c['entrega_id'], 'comision', 'Solicitud ' . $folio . ' a los HH. Consejos');
        foreach (Solicitudes::destinatariosCartera() as $d) {
            Solicitudes::avisar((int) $d['id'], 'Nueva solicitud en cartera: ' . $folio,
                Puestos::nombre($c['puesto']) . ' envió la solicitud de asignación de una comisión de las metas del Plan de Desarrollo (' . $c['metas'] . ', ' . (int) $c['anio'] . '). Ya está en la cartera de casos para el Consejo.',
                'consejos/solicitudes/' . (int) $sid, 'Ver la solicitud');
        }
        return 'Solicitud ' . $folio . ' enviada a la cartera de los HH. Consejos' . ($modo === 'autografa' ? '. Imprime el oficio, fírmalo y sube el escaneado en la solicitud.' : '.');
    }

    /** El Subdirector Académico, con el aval de los Consejos, aprueba la comisión; se manda a firma el oficio de comisión. */
    public static function aprobar(array $e): string
    {
        $c = self::de($e);
        if (!$c || $c['estado'] !== 'enviada') {
            throw new \InvalidArgumentException('Solo se aprueba una comisión que está en los Consejos.');
        }
        $fid = self::aFirma($c, 'comision', Metas::delAnio($e));
        Database::ejecutar("UPDATE pdm_comisiones SET estado = 'aprobada', aprobada_por = ?, aprobada_en = NOW(), firma_comision_id = ? WHERE id = ?", [Auth::id(), $fid, (int) $c['id']]);
        Metas::registrar(null, (int) $c['entrega_id'], 'comision', 'Aprobada por el Subdirector Académico; oficio de comisión a firma');
        foreach ($c['aceptados'] as $m) {
            Notificaciones::crear((string) $m['email'], 'Tu comisión del Plan de Desarrollo fue aprobada',
                'Los HH. Consejos avalaron la comisión de ' . $c['metas'] . ' (' . (int) $c['anio'] . '). Desde ahora subes las evidencias de cada trimestre en Traza FI; tu oficio de comisión está en firma.',
                'metas/tarea/' . (int) $c['entrega_id'], 'metas');
        }
        return 'Comisión aprobada. El oficio de comisión quedó en «Por firmar» del Subdirector Académico y después del Director.';
    }

    /** Con todas las entregas del año aceptadas, la comisión queda cumplida y va a los Consejos la solicitud de constancia. */
    public static function revisarCumplimiento(array $e): void
    {
        try {
            $c = self::de($e);
            if (!$c || $c['estado'] !== 'aprobada') {
                return;
            }
            $anio = Metas::delAnio($e);
            foreach ($anio as $h) {
                if ($h['estado'] !== 'aceptada') {
                    return;
                }
            }
            $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
            $solicitud = '<p>' . $esc(Puestos::nombre($c['puesto'])) . ' solicita a los H.H. Consejos Académico y de Gobierno la validación y la <b>constancia de cumplimiento</b> de la comisión integrada por '
                . $esc(self::integrantesTexto($c)) . ', que atendió en ' . (int) $c['anio'] . ' la actividad «' . $esc((string) $c['actividad'])
                . '» de las metas ' . $esc((string) $c['metas']) . ' del Plan de Desarrollo 2026-2030 de la Facultad.</p>';
            $ante = '<ul><li>Todas las entregas del año fueron aceptadas en Traza FI por ' . $esc(Puestos::nombre($c['puesto'])) . ':</li></ul>' . self::tabla($anio)
                . '<p><i>Solicitud generada en Traza FI desde Metas del Plan de Desarrollo.</i></p>';
            $t = Puestos::titular($c['puesto']);
            $uid = (int) ($t['id'] ?? Auth::id());
            $sid = Database::ejecutar(
                "INSERT INTO consejos_solicitudes (folio, solicitante_id, grupo, plantilla, solicitud_html, antecedentes_html, profesores, coordinador_id, coordinacion, estado, vobo_tipo, vobo_por, vobo_en, enviado_en, modo_solicitante, modo_vobo)
                 VALUES ('', ?, 'profesor', 'metas_cumplimiento', ?, ?, ?, ?, ?, 'visto_bueno', 'enterado', ?, NOW(), NOW(), 'interna', 'interna')",
                [$uid, $solicitud, $ante, implode(',', array_column($c['aceptados'], 'id')), $uid, mb_substr(Puestos::nombre($c['puesto']), 0, 200), $uid]
            );
            $folio = Solicitudes::folio((int) $sid);
            Database::ejecutar('UPDATE consejos_solicitudes SET folio = ? WHERE id = ?', [$folio, (int) $sid]);
            Database::ejecutar("UPDATE pdm_comisiones SET estado = 'cumplida', solicitud_cumplimiento_id = ? WHERE id = ?", [(int) $sid, (int) $c['id']]);
            Metas::registrar(null, (int) $c['entrega_id'], 'comision', 'Cumplida: solicitud ' . $folio . ' de constancia a los HH. Consejos');
            foreach (Solicitudes::destinatariosCartera() as $d) {
                Solicitudes::avisar((int) $d['id'], 'Nueva solicitud en cartera: ' . $folio,
                    'Constancia de cumplimiento de una comisión de las metas del Plan de Desarrollo (' . $c['metas'] . ', ' . (int) $c['anio'] . '). Ya está en la cartera de casos para el Consejo.',
                    'consejos/solicitudes/' . (int) $sid, 'Ver la solicitud');
            }
        } catch (\Throwable $ex) {
            error_log('Metas: constancia de cumplimiento: ' . $ex->getMessage());
        }
    }

    /** Con la validación de los Consejos, el Subdirector Académico emite la constancia (a firma). */
    public static function emitirConstancia(array $e): string
    {
        $c = self::de($e);
        if (!$c || $c['estado'] !== 'cumplida') {
            throw new \InvalidArgumentException('La constancia se emite cuando la comisión cumplió y los Consejos la validaron.');
        }
        $fid = self::aFirma($c, 'constancia', Metas::delAnio($e));
        Database::ejecutar("UPDATE pdm_comisiones SET estado = 'constancia', firma_constancia_id = ? WHERE id = ?", [$fid, (int) $c['id']]);
        Metas::registrar(null, (int) $c['entrega_id'], 'comision', 'Constancia de cumplimiento a firma');
        return 'La constancia quedó en «Por firmar» del Subdirector Académico y después del Director.';
    }

    /** Arma el oficio (comisión o constancia) y lo manda a Firmas: Subdirector Académico y luego Director. @return int firma_solicitudes.id */
    private static function aFirma(array $c, string $tipo, array $anio): int
    {
        $sa = Autoridades::subdirector();
        $dir = Autoridades::director();
        if (!$sa || !$dir) {
            throw new \InvalidArgumentException('Falta registrar al ' . (!$sa ? 'Subdirector Académico' : 'Director') . ' en Puestos y relevos.');
        }
        $pdf = Fichas::oficio($c, $tipo, $anio, $sa, $dir);
        $rel = 'firmas/metas/' . $tipo . '-' . (int) $c['id'] . '-' . bin2hex(random_bytes(4)) . '.pdf';
        $abs = rtrim((string) App::config('archivos.storage'), '/\\') . '/' . $rel;
        if (!is_dir(dirname($abs))) {
            mkdir(dirname($abs), 0750, true);
        }
        file_put_contents($abs, $pdf);
        $titulo = ($tipo === 'comision' ? 'Oficio de comisión' : 'Constancia de cumplimiento') . ' · metas ' . $c['metas'] . ' (' . (int) $c['anio'] . ')';
        $fid = Database::ejecutar("INSERT INTO firma_solicitudes (folio, creador_id, titulo, mensaje, modo) VALUES ('', ?, ?, ?, 'secuencial')",
            [(int) (Auth::id() ?: $sa['id']), mb_substr($titulo, 0, 180), 'Comisión del Plan de Desarrollo: ' . implode(', ', array_column($c['aceptados'], 'nombre')) . '. Firman el Secretario y el Presidente de los H.H. Consejos Académico y de Gobierno.']);
        Database::ejecutar('UPDATE firma_solicitudes SET folio = ? WHERE id = ?', [sprintf('FD-%s-%04d', date('Y'), $fid), $fid]);
        Database::ejecutar("INSERT INTO firma_documentos (solicitud_id, usuario_id, tipo, nombre, archivo, estampable) VALUES (?, ?, 'original', ?, ?, 1)",
            [$fid, (int) (Auth::id() ?: $sa['id']), mb_substr($titulo, 0, 150) . '.pdf', $rel]);
        Database::ejecutar('INSERT INTO firma_firmantes (solicitud_id, usuario_id, orden) VALUES (?, ?, 1), (?, ?, 2)', [$fid, (int) $sa['id'], $fid, (int) $dir['id']]);
        Database::ejecutar("INSERT INTO firma_eventos (solicitud_id, usuario_id, tipo, contenido) VALUES (?, ?, 'creacion', ?)", [$fid, (int) (Auth::id() ?: $sa['id']), 'Generado por Metas del Plan de Desarrollo.']);
        \App\Core\AvisoFirma::solicitud((int) $fid);
        return $fid;
    }

    // ------------------------------------------------------------------ utilidades

    /** Primer y último día de la vigencia: del inicio del primer trimestre con entrega (febrero, si es el 1.º) a la última fecha límite. @return array{0:string,1:string} */
    public static function vigencia(array $anio): array
    {
        if (!$anio) {
            return ['', ''];
        }
        $t = min(array_map(static fn($p) => (int) $p['trimestre'], $anio));
        $y = (int) $anio[0]['anio'];
        // Las comisiones del 1.er trimestre empiezan a trabajar en febrero, tras la sesión extraordinaria de los Consejos.
        return [sprintf('%04d-%02d-01', $y, $t === 1 ? 2 : ($t - 1) * 3 + 1), max(array_column($anio, 'fecha_limite'))];
    }

    public static function fechaLarga(string $iso): string
    {
        $m = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $t = strtotime($iso);
        return $t ? (int) date('j', $t) . ' de ' . $m[(int) date('n', $t)] . ' de ' . date('Y', $t) : '';
    }

    public static function titulo(array $e): string
    {
        $acts = json_decode((string) $e['actividades'], true) ?: [];
        return '«' . ($acts ? (string) $acts[0]['descripcion'] : (string) $e['texto']) . '» (' . (int) $e['anio'] . ')';
    }

    private static function tabla(array $anio): string
    {
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $h = '<table><tr><th>Trimestre</th><th>Meta</th><th>Se requiere</th><th>Fecha límite</th></tr>';
        foreach ($anio as $p) {
            $h .= '<tr><td>' . (int) $p['trimestre'] . '.º</td><td>' . $esc((string) $p['meta_id']) . '</td><td>' . $esc(Metas::cantidad($p)) . '</td><td>'
                . date('d/m/Y', strtotime((string) $p['fecha_limite'])) . '</td></tr>';
        }
        return $h . '</table>';
    }

    public static function url(string $ruta): string
    {
        return rtrim((string) (App::config('app.url_publica', '') ?: 'https://fingenieria.mx'), '/') . '/' . ltrim($ruta, '/');
    }

    private static function correo(string $email, string $asunto, string $texto): void
    {
        try {
            (new \App\Modules\Reuniones\Services\HostingerMailer())->enviarCompleto([$email], $asunto, $texto . "\n\nTraza FI", '', []);
        } catch (\Throwable $e) {
            error_log('Metas (correo de comisión): ' . $e->getMessage());
        }
    }
}
