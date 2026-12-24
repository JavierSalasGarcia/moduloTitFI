<?php

declare(strict_types=1);

namespace App\Modules\Posgrado\Services;

use App\Core\Cifrado;
use App\Core\Database;
use App\Modules\Posgrado\PosgradoRepository;
use App\Modules\Posgrado\PosgradoAccess;

/**
 * Programas de posgrado que oferta la Facultad, su NAB, el comité de cada egresado (asesor, coasesor y tutor) que registra la
 * Coordinación y qué integrantes del comité pueden estar en el sínodo del previo y del definitivo (por programa).
 */
final class Comites
{
    /** Roles del comité y su nombre en el trámite: director = asesor, codirector = coasesor. */
    public const ROLES = ['director' => 'Director de tesis', 'codirector' => 'Codirector', 'tutor' => 'Tutor'];

    /** @return array<int,array{id:int,siglas:string,nombre:string}> */
    public static function programas(): array
    {
        try {
            return array_map(static fn(array $p): array => ['id' => (int) $p['id'], 'siglas' => (string) $p['siglas'], 'nombre' => (string) $p['nombre']],
                Database::todas("SELECT id, siglas, nombre FROM programas WHERE nivel = 'posgrado' ORDER BY nombre"));
        } catch (\Throwable) {
            return [];
        }
    }

    public static function programa(int $id): ?array
    {
        foreach (self::programas() as $p) {
            if ($p['id'] === $id) {
                return $p;
            }
        }
        return null;
    }

    /** Programa de un trámite: por su id y, en trámites anteriores, por el nombre o las siglas que se escribieron. */
    public static function programaDeTramite(array $interesado): ?array
    {
        if ((int) ($interesado['programa_id'] ?? 0) > 0) {
            return self::programa((int) $interesado['programa_id']);
        }
        $texto = mb_strtolower(trim((string) ($interesado['programa'] ?? '')));
        $siglas = mb_strtolower(trim((string) ($interesado['programa_siglas'] ?? '')));
        foreach (self::programas() as $p) {
            if (($texto !== '' && mb_strtolower($p['nombre']) === $texto) || ($siglas !== '' && mb_strtolower($p['siglas']) === $siglas)) {
                return $p;
            }
        }
        return null;
    }

    /** Integrantes vigentes del NAB del programa. @return array<int,array{id:int,nombre:string,grado:string,email:string}> */
    public static function nab(int $programaId): array
    {
        try {
            $filas = Database::todas(
                "SELECT DISTINCT u.id, u.nombre, u.grado, u.email FROM programa_organo_miembros pom
                 JOIN programa_organos po ON po.id = pom.organo_id AND po.tipo = 'NAB' AND po.activo = 1
                 JOIN usuarios u ON u.id = pom.usuario_id AND u.activo = 1
                 WHERE po.programa_id = ? AND pom.activo = 1 AND (pom.fecha_fin IS NULL OR pom.fecha_fin >= CURDATE()) ORDER BY u.nombre",
                [$programaId]
            );
        } catch (\Throwable) {
            return [];
        }
        return array_map(static fn(array $u): array => ['id' => (int) $u['id'], 'nombre' => (string) $u['nombre'], 'grado' => (string) ($u['grado'] ?? ''), 'email' => strtolower((string) $u['email'])], $filas);
    }

    // ------------------------------------------------------------------ qué parte del comité puede estar en el sínodo

    /** @return array{previo:array<string,bool>,definitivo:array<string,bool>,previo_max:?int,definitivo_max:?int} */
    public static function configSinodo(int $programaId): array
    {
        $c = ['previo' => ['director' => true, 'codirector' => true, 'tutor' => true], 'definitivo' => ['director' => true, 'codirector' => true, 'tutor' => true],
            'previo_max' => null, 'definitivo_max' => null, 'solo_uno' => false];
        try {
            $f = $programaId > 0 ? Database::una('SELECT * FROM pos_programa_sinodo WHERE programa_id = ?', [$programaId]) : null;
        } catch (\Throwable) {
            $f = null;
        }
        if ($f) {
            $c['solo_uno'] = (int) ($f['solo_uno_director'] ?? 0) === 1;
            foreach (['previo', 'definitivo'] as $e) {
                foreach (array_keys(self::ROLES) as $r) {
                    $c[$e][$r] = (int) $f[$e . '_' . $r] === 1;
                }
                $c[$e . '_max'] = $f[$e . '_max'] !== null ? (int) $f[$e . '_max'] : null;
            }
        }
        return $c;
    }

    /** @param array<string,mixed> $post casillas «previo_director»… y topes «previo_max», «definitivo_max» */
    public static function guardarConfigSinodo(int $programaId, array $post, int $usuarioId): void
    {
        $v = [$programaId];
        $cols = ['programa_id'];
        foreach (['previo', 'definitivo'] as $e) {
            foreach (array_keys(self::ROLES) as $r) {
                $cols[] = $e . '_' . $r;
                $v[] = !empty($post[$e . '_' . $r]) ? 1 : 0;
            }
            $max = trim((string) ($post[$e . '_max'] ?? ''));
            $cols[] = $e . '_max';
            $v[] = ctype_digit($max) && (int) $max <= 7 ? (int) $max : null;
        }
        $cols[] = 'solo_uno_director';
        $v[] = !empty($post['solo_uno_director']) ? 1 : 0;
        $cols[] = 'actualizado_por';
        $v[] = $usuarioId;
        $set = implode(', ', array_map(static fn(string $c): string => "$c = VALUES($c)", array_slice($cols, 1)));
        Database::pdo()->prepare('INSERT INTO pos_programa_sinodo (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ') ON DUPLICATE KEY UPDATE ' . $set)->execute($v);
    }

    /**
     * Revisa que el comité no ocupe en el sínodo más lugares ni de otro tipo que los que permite el plan del programa.
     * @param array<int,array{nombre?:string,tipo?:string}> $miembros
     * @return string[] problemas (vacío si todo está bien)
     */
    public static function problemasSinodo(array $miembros, ?int $programaId, string $etapa): array
    {
        $c = self::configSinodo((int) $programaId);
        $p = [];
        $n = 0;
        foreach ($miembros as $m) {
            $rol = (string) ($m['tipo'] ?? '');
            if (trim((string) ($m['nombre'] ?? '')) === '' || !isset(self::ROLES[$rol])) {
                continue;
            }
            $n++;
            if (empty($c[$etapa][$rol])) {
                $p[] = 'En el ' . ($etapa === 'previo' ? 'examen previo' : 'examen definitivo') . ' de este programa no puede formar parte del sínodo el ' . mb_strtolower(self::ROLES[$rol]) . '.';
            }
        }
        $max = $c[$etapa . '_max'];
        if ($max !== null && $n > $max) {
            $p[] = 'Este programa permite ' . ($max === 0 ? 'ningún integrante' : ($max === 1 ? 'un solo integrante' : 'hasta ' . $max . ' integrantes')) . ' del comité de tesis en el sínodo del ' . ($etapa === 'previo' ? 'previo' : 'definitivo') . '; hay ' . $n . '.';
        }
        return array_values(array_unique($p));
    }

    /** ¿Es externo al NAB? Profesor de la UAEMéx de otro programa o externo a la UAEMéx. */
    private static function externoAlNab(array $m): bool
    {
        return trim((string) ($m['nombre'] ?? '')) !== '' && (!empty($m['externo']) || in_array((string) ($m['tipo'] ?? ''), ['externo', 'profesor'], true));
    }

    /**
     * Qué permite hoy cada programa al director y al codirector en el sínodo, para mostrarlo a quien lo propone.
     * @return array<int,array{id:int,siglas:string,nombre:string,texto:string}>
     */
    public static function reglasDireccion(string $etapa): array
    {
        $r = [];
        foreach (self::programas() as $p) {
            $c = self::configSinodo($p['id']);
            [$d, $co, $max] = [$c[$etapa]['director'], $c[$etapa]['codirector'], $c[$etapa . '_max']];
            $texto = match (true) {
                (!$d && !$co) || $max === 0 => 'Ni el director ni el codirector pueden ser parte del sínodo.',
                !$co => 'El director puede ser parte del sínodo; el codirector no.',
                !$d => 'El codirector puede ser parte del sínodo; el director no.',
                $max === 1 => 'Solo uno de los dos puede ser parte del sínodo.',
                $c['solo_uno'] => 'Los dos pueden ser parte del sínodo, pero solo uno como propietario; el otro, como suplente.',
                default => 'Los dos pueden ser parte del sínodo y ambos como propietarios.',
            };
            $r[] = $p + ['texto' => $texto];
        }
        return $r;
    }

    /** Regla de operación del plan: ¿solo el director o el codirector (no ambos) como propietario? */
    public static function soloUnoDirector(?int $programaId): bool
    {
        return (bool) self::configSinodo((int) $programaId)['solo_uno'];
    }

    /**
     * Composición del sínodo: cinco propietarios y dos suplentes; a lo más un externo al NAB entre los propietarios, uno entre los
     * suplentes y dos en total; y, según el plan del programa, el director y el codirector no pueden ser ambos propietarios.
     * Los primeros cinco renglones son propietarios y los dos siguientes suplentes.
     * @return string[]
     */
    public static function problemasComposicion(array $miembros, ?array $prog): array
    {
        $miembros = array_values($miembros);
        $props = array_slice($miembros, 0, 5);
        $sups = array_slice($miembros, 5, 2);
        $p = [];
        $eP = count(array_filter($props, [self::class, 'externoAlNab']));
        $eS = count(array_filter($sups, [self::class, 'externoAlNab']));
        if ($eP > 1) {
            $p[] = 'Entre los propietarios solo puede haber un externo al NAB.';
        }
        if ($eS > 1) {
            $p[] = 'Entre los suplentes solo puede haber un externo al NAB.';
        }
        if ($eP + $eS > 2) {
            $p[] = 'En todo el sínodo solo puede haber dos externos al NAB.';
        }
        if ($prog && self::soloUnoDirector((int) $prog['id'])) {
            $tipos = array_column(array_filter($props, static fn(array $m): bool => trim((string) ($m['nombre'] ?? '')) !== ''), 'tipo');
            if (in_array('director', $tipos, true) && in_array('codirector', $tipos, true)) {
                $p[] = 'En ' . $prog['siglas'] . ' solo puede ser propietario el director o el codirector, no ambos (reglas de operación de su plan curricular): deja a uno como suplente o cámbialo.';
            }
        }
        return $p;
    }

    /**
     * Todo lo que impide enviar el sínodo por la composición del comité y del NAB: quién puede estar según el plan del programa,
     * que el asesor, coasesor y tutor sean los del egresado y que los del NAB sean de ese programa.
     * @param array<int,array{nombre?:string,tipo?:string,correo?:string}> $miembros
     * @return string[]
     */
    public static function problemas(array $miembros, array $interesado, string $etapa): array
    {
        $prog = self::programaDeTramite($interesado);
        $p = array_merge(self::problemasSinodo($miembros, $prog['id'] ?? null, $etapa), self::problemasComposicion($miembros, $prog));
        $nab = $prog ? array_column(self::nab($prog['id']), 'email') : [];
        foreach ($miembros as $m) {
            $nombre = trim((string) ($m['nombre'] ?? ''));
            $tipo = (string) ($m['tipo'] ?? '');
            $correo = strtolower(trim((string) ($m['correo'] ?? '')));
            if ($nombre === '') {
                continue;
            }
            if (isset(self::ROLES[$tipo])) {
                $propio = strtolower(trim((string) ($interesado[$tipo . '_correo'] ?? '')));
                if ($propio === '' || $correo !== $propio) {
                    $p[] = 'El ' . mb_strtolower(self::ROLES[$tipo]) . ' del sínodo (' . $nombre . ') debe ser el que aparece en tus datos.';
                }
            } elseif ($tipo === 'nab' && $nab && !in_array($correo, $nab, true)) {
                $p[] = $nombre . ' no figura en el NAB de ' . ($prog['siglas'] ?? 'tu programa') . ': elígelo de la lista del NAB o cambia su tipo.';
            }
        }
        return array_values(array_unique($p));
    }

    // ------------------------------------------------------------------ comités tutorales (pos_comites, migración 053)

    /** Huella para buscar sin guardar el dato en claro: la misma que usa el importador (tools/importar_posgrado_academico.php). */
    private static function huella(string $valor, string $contexto): string
    {
        $valor = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $valor) ?? $valor), 'UTF-8');
        try {
            return 'i:' . Cifrado::indiceCiego($valor, $contexto);
        } catch (\Throwable) {
            return 'h:' . hash('sha256', 'trazafi|' . $contexto . '|' . $valor);
        }
    }

    private static function cifrar(?string $valor, string $contexto): ?string
    {
        if ($valor === null || $valor === '') {
            return $valor;
        }
        try {
            return Cifrado::disponible() ? Cifrado::cifrar($valor, $contexto) : $valor;
        } catch (\Throwable) {
            return $valor;
        }
    }

    private static function descifrar(?string $valor, string $contexto): string
    {
        try {
            return (string) Cifrado::descifrar($valor, $contexto);
        } catch (\Throwable) {
            return '';
        }
    }

    /** Programas que ve y administra la sesión: todos (Estudios Avanzados y administración) o los que coordina. @return int[] */
    public static function programasDeLaSesion(): array
    {
        $u = \App\Core\Auth::usuario();
        if (!$u) {
            return [];
        }
        if (($u['rol'] ?? '') === 'admin' || PosgradoAccess::puedeFirmarCoordinacion()) {
            return array_column(self::programas(), 'id');
        }
        try {
            return array_map('intval', array_column(Database::todas(
                "SELECT DISTINCT r.programa_id FROM programa_responsables r JOIN programas p ON p.id = r.programa_id AND p.nivel = 'posgrado'
                 WHERE r.usuario_id = ? AND r.cargo = 'coordinador' AND r.activo = 1 AND (r.fecha_fin IS NULL OR r.fecha_fin >= CURDATE())",
                [(int) $u['id']]
            ), 'programa_id'));
        } catch (\Throwable) {
            return [];
        }
    }

    public static function esCoordinacion(): bool
    {
        return self::programasDeLaSesion() !== [];
    }

    /** Separa «Dra. Ana López» en grado y nombre. @return array{0:string,1:string} */
    public static function separarGrado(string $texto): array
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $texto) ?? $texto);
        if (preg_match('/^((?:Dr|Dra|Mtro|Mtra|M\. ?en C|M\. ?en I|Ing|Lic|Arq|Ph\. ?D)\.?)\s+(.+)$/iu', $texto, $m)) {
            return [$m[1], $m[2]];
        }
        return ['', $texto];
    }

    /** Integrante del comité como lo necesita el trámite: grado, nombre y, si se conoce, correo. @return array{usuario_id:?int,grado:string,nombre:string,email:string}|null */
    private static function integrante(array $fila): ?array
    {
        $u = null;
        $uid = (int) ($fila['usuario_id'] ?? 0) ?: (int) ($fila['profesor_usuario_id'] ?? 0);
        if ($uid > 0) {
            $u = Database::una('SELECT id, nombre, grado, email FROM usuarios WHERE id = ?', [$uid]);
        }
        if ($u) {
            [$g, $n] = self::separarGrado((string) $u['nombre']);
            $grado = trim((string) ($u['grado'] ?? '')) !== '' ? trim((string) $u['grado']) : $g;
            return ['usuario_id' => (int) $u['id'], 'grado' => $grado, 'nombre' => $grado !== '' && $g === '' ? (string) $u['nombre'] : $n, 'email' => strtolower((string) $u['email'])];
        }
        $texto = trim((string) ($fila['nombre'] ?? ''));
        if ($texto === '') {
            return null;
        }
        [$g, $n] = self::separarGrado($texto);
        return ['usuario_id' => null, 'grado' => $g, 'nombre' => $n, 'email' => ''];
    }

    /** @return array<string,array{usuario_id:?int,grado:string,nombre:string,email:string}> por rol (director, codirector, tutor) */
    private static function miembros(int $comiteId): array
    {
        $r = [];
        foreach (Database::todas(
            'SELECT m.rol, m.nombre, m.usuario_id, p.usuario_id AS profesor_usuario_id FROM pos_comite_miembros m LEFT JOIN profesores p ON p.id = m.profesor_id WHERE m.comite_id = ? AND m.orden = 1',
            [$comiteId]
        ) as $f) {
            $r[(string) $f['rol']] = self::integrante($f);
        }
        return array_filter($r);
    }

    private static function armar(array $c): array
    {
        $id = (int) $c['id'];
        $c['nombre'] = self::descifrar((string) $c['alumno_nombre'], 'pos_comites.alumno_nombre#' . $id);
        $c['cuenta'] = self::descifrar((string) ($c['numero_cuenta'] ?? ''), 'pos_comites.numero_cuenta#' . $id);
        $m = self::miembros($id);
        $c['asesor'] = $m['director'] ?? null;
        $c['coasesor'] = $m['codirector'] ?? null;
        $c['tutor'] = $m['tutor'] ?? null;
        return $c;
    }

    /** @return array<int,array> comités de esos programas con nombre, cuenta e integrantes descifrados */
    public static function lista(array $programaIds): array
    {
        if (!$programaIds) {
            return [];
        }
        $in = implode(',', array_fill(0, count($programaIds), '?'));
        $filas = Database::todas(
            "SELECT c.*, p.siglas, p.nombre AS programa FROM pos_comites c JOIN programas p ON p.id = c.programa_id WHERE c.activo = 1 AND c.programa_id IN ($in) ORDER BY p.siglas, c.id",
            array_values($programaIds)
        );
        $salida = array_map([self::class, 'armar'], $filas);
        usort($salida, static fn(array $a, array $b): int => [$a['siglas'], mb_strtolower($a['nombre'])] <=> [$b['siglas'], mb_strtolower($b['nombre'])]);
        return $salida;
    }

    public static function obtener(int $id): ?array
    {
        $c = Database::una('SELECT c.*, p.siglas, p.nombre AS programa FROM pos_comites c JOIN programas p ON p.id = c.programa_id WHERE c.id = ?', [$id]);
        return $c ? self::armar($c) : null;
    }

    public static function porCuenta(int $programaId, string $cuenta): ?array
    {
        if ($cuenta === '') {
            return null;
        }
        $c = Database::una('SELECT c.*, p.siglas, p.nombre AS programa FROM pos_comites c JOIN programas p ON p.id = c.programa_id WHERE c.programa_id = ? AND c.cuenta_huella = ? AND c.activo = 1 LIMIT 1',
            [$programaId, self::huella($cuenta, 'pos_comites.numero_cuenta')]);
        return $c ? self::armar($c) : null;
    }

    /** Persona (usuario) de ese correo, solo profesores, coordinadores y titulares: para elegir asesor, coasesor y tutor. */
    public static function profesorPorCorreo(string $correo): ?array
    {
        $correo = strtolower(trim($correo));
        if ($correo === '') {
            return null;
        }
        $u = Database::una("SELECT id, nombre, grado, email FROM usuarios WHERE LOWER(email) = ? AND activo = 1 AND rol IN ('profesor','coordinador','titular','admin') LIMIT 1", [$correo]);
        return $u ? self::integrante(['usuario_id' => (int) $u['id']]) : null;
    }

    /** @param array{asesor:?array,coasesor:?array,tutor:?array} $personas resultado de profesorPorCorreo() */
    public static function guardar(?int $id, int $programaId, string $cuenta, string $nombre, array $personas): int
    {
        $pdo = Database::pdo();
        $huellaNombre = self::huella($nombre, 'pos_comites.alumno_nombre');
        if (!$id) {
            $id = (int) Database::valor('SELECT id FROM pos_comites WHERE programa_id = ? AND alumno_huella = ?', [$programaId, $huellaNombre]);
        }
        if (!$id) {
            $pdo->prepare("INSERT INTO pos_comites (programa_id, alumno_nombre, alumno_huella) VALUES (?, '-', ?)")->execute([$programaId, $huellaNombre]);
            $id = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('UPDATE pos_comites SET programa_id = ?, alumno_nombre = ?, alumno_huella = ?, numero_cuenta = ?, cuenta_huella = ?, activo = 1 WHERE id = ?')
            ->execute([$programaId, self::cifrar($nombre, 'pos_comites.alumno_nombre#' . $id), $huellaNombre, self::cifrar($cuenta, 'pos_comites.numero_cuenta#' . $id), self::huella($cuenta, 'pos_comites.numero_cuenta'), $id]);
        foreach (['director' => 'asesor', 'codirector' => 'coasesor', 'tutor' => 'tutor'] as $rol => $clave) {
            $p = $personas[$clave] ?? null;
            if ($p === null) {
                $pdo->prepare('DELETE FROM pos_comite_miembros WHERE comite_id = ? AND rol = ? AND orden = 1')->execute([$id, $rol]);
                continue;
            }
            $ficha = (int) Database::valor('SELECT id FROM profesores WHERE usuario_id = ?', [(int) $p['usuario_id']]) ?: null;
            $pdo->prepare('INSERT INTO pos_comite_miembros (comite_id, rol, orden, nombre, profesor_id, usuario_id, externo) VALUES (?, ?, 1, ?, ?, ?, 0)
                           ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), profesor_id = VALUES(profesor_id), usuario_id = VALUES(usuario_id), externo = 0')
                ->execute([$id, $rol, \App\Core\Persona::conGrado((string) $p['grado'], (string) $p['nombre']), $ficha, (int) $p['usuario_id']]);
        }
        return $id;
    }

    /** Quita el registro de la lista de la Coordinación (se conserva la fila: viene del catálogo académico). */
    public static function borrar(int $id): void
    {
        Database::pdo()->prepare('UPDATE pos_comites SET activo = 0 WHERE id = ?')->execute([$id]);
    }

    public static function guardarProtocolo(int $id, string $ruta, ?string $huella, int $usuarioId): void
    {
        Database::pdo()->prepare('UPDATE pos_comites SET protocolo_ruta = ?, protocolo_huella = ?, protocolo_por = ?, protocolo_en = NOW() WHERE id = ?')->execute([$ruta, $huella, $usuarioId, $id]);
    }

    /**
     * El protocolo registrado ante la Secretaría de Ciencias que subió la Coordinación cuenta como el requisito del egresado:
     * no se le pide. @return bool si dejó el documento validado en el trámite
     */
    public static function sincronizarProtocolo(array $tramite, int $usuarioId): bool
    {
        $i = $tramite['datos']['interesado'] ?? [];
        $prog = self::programaDeTramite($i);
        $cuenta = preg_replace('/\D+/', '', (string) ($i['cuenta'] ?? '')) ?? '';
        $c = $prog && $cuenta !== '' ? self::porCuenta($prog['id'], $cuenta) : null;
        if (!$c || empty($c['protocolo_ruta'])) {
            return false;
        }
        $quien = (int) ($c['protocolo_por'] ?: $usuarioId);
        $vigente = PosgradoRepository::documentosVigentes((int) $tramite['id'])['registro_protocolo'] ?? null;
        if ($vigente && $vigente['ruta'] === $c['protocolo_ruta']) {
            return false;
        }
        $id = PosgradoRepository::registrarDocumento((int) $tramite['id'], 'registro_protocolo', 'pdf', 'validado', (string) $c['protocolo_ruta'], 'registro_protocolo.pdf', $c['protocolo_huella'], $quien);
        Database::ejecutar('UPDATE pos_documentos SET revisado_por = ?, revisado_en = NOW() WHERE id = ?', [$quien, $id]);
        PosgradoRepository::evento((int) $tramite['id'], $quien, 'documento', 'La Coordinación registró el protocolo ante la Secretaría de Ciencias: ya no se te pide.');
        return true;
    }

    /** Trámites abiertos de ese egresado (por programa y número de cuenta) para completar su protocolo cuando la Coordinación lo sube. */
    public static function sincronizarTramitesDe(array $comite, int $usuarioId): int
    {
        $n = 0;
        foreach (Database::todas("SELECT id FROM pos_tramites WHERE estado = 'abierto' AND JSON_UNQUOTE(JSON_EXTRACT(datos, '$.interesado.cuenta')) = ?", [(string) $comite['cuenta']]) as $f) {
            $t = PosgradoRepository::obtener((int) $f['id']);
            $p = $t ? self::programaDeTramite($t['datos']['interesado'] ?? []) : null;
            if ($t && $p && $p['id'] === (int) $comite['programa_id'] && self::sincronizarProtocolo($t, $usuarioId)) {
                $n++;
            }
        }
        return $n;
    }

    /**
     * Escribe en los datos del trámite el comité que registró la Coordinación. Solo se fija lo que trae correo (de él depende el
     * enlace de firma); `comite_registrado` lista los roles ya fijados.
     */
    public static function aplicarAlTramite(array $interesado, array $comite): array
    {
        $fijos = [];
        foreach (['director' => 'asesor', 'codirector' => 'coasesor', 'tutor' => 'tutor'] as $rol => $clave) {
            $p = $comite[$clave] ?? null;
            if ($p === null) {
                continue;
            }
            $interesado[$rol . '_grado'] = $p['grado'];
            $interesado[$rol . '_nombre'] = $p['nombre'];
            $interesado[$rol . '_correo'] = $p['email'];
            if ($p['email'] !== '') {
                $fijos[] = $rol;
            }
        }
        $interesado['comite_registrado'] = $fijos;
        return $interesado;
    }
}
