<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Directorio de profesores (migración 026): una persona por RFC aunque imparta en varias licenciaturas y posgrados. Existe antes de
 * que el profesor se registre; al verificar un correo del directorio su cuenta se enlaza al mismo registro, de modo que no hay
 * dos personas (ni dos nombres) para el mismo profesor. Mientras no tenga cuenta, el directorio da su nombre y género a las constancias.
 */
final class Profesores
{
    /** «Maria de Lourdes Alcantara Garcia». */
    public static function nombreCompleto(array $p): string
    {
        return trim(preg_replace('/\s+/u', ' ', implode(' ', array_filter([$p['nombre'] ?? '', $p['apellido1'] ?? '', $p['apellido2'] ?? '']))) ?? '');
    }

    /** Minúsculas sin acentos (la ñ se conserva): sirve para comparar nombres y para comprobar que una corrección solo cambia acentos y mayúsculas. */
    public static function base(string $s): string
    {
        $s = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s) ?? ''));
        return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u']);
    }

    private const PARTICULAS = ['de', 'del', 'la', 'las', 'los', 'y', 'e', 'van', 'von', 'da', 'di', 'dos'];

    /** Nombre sin grado, acentos, mayúsculas ni orden: «M. en I. Pérez Juan» y «Juan Perez» dan la misma huella. */
    public static function huellaNombre(string $nombre): string
    {
        $t = preg_split('/\s+/', trim(preg_replace('/^(?:(?:[a-zA-Zñáéíóú]{1,5}\.\s*)|(?:en\s))+/iu', '', trim($nombre)) ?? '')) ?: [];
        $t = array_values(array_filter(
            array_map(static fn($x) => preg_replace('/[^a-z0-9ñ]/u', '', self::base($x)) ?? '', $t),
            static fn($x) => $x !== '' && !in_array($x, self::PARTICULAS, true)
        ));
        sort($t);
        return implode(' ', $t);
    }

    /**
     * Quién es por su nombre (directorio de profesores y, si no, cuentas), solo si la coincidencia es única. Devuelve su correo vigente
     * (puede ser '' si el profesor del directorio no tiene), el profesor_id si es del directorio y el género. Sirve para las constancias
     * históricas, donde el libro trae el nombre pero no el correo.
     */
    public static function porNombre(string $nombre): ?array
    {
        static $dir = null, $cuentas = null;
        $h = self::huellaNombre($nombre);
        if ($h === '') {
            return null;
        }
        try {
            if ($dir === null) {
                $dir = [];
                foreach (Database::todas(
                    'SELECT p.id, p.usuario_id, p.nombre, p.apellido1, p.apellido2, p.genero,
                            (SELECT c.email FROM profesor_correos c WHERE c.profesor_id = p.id ORDER BY c.principal DESC, c.id LIMIT 1) AS email,
                            (SELECT u.email FROM usuarios u WHERE u.id = p.usuario_id) AS email_cuenta
                     FROM profesores p'
                ) as $p) {
                    $dir[self::huellaNombre(self::nombreCompleto($p))][] = $p;
                }
                $cuentas = [];
                foreach (Database::todas('SELECT nombre, email, genero FROM usuarios WHERE activo = 1') as $u) {
                    $cuentas[self::huellaNombre((string) $u['nombre'])][] = $u;
                }
            }
        } catch (\Throwable) {
            return null;   // aún sin la migración
        }
        if (isset($dir[$h]) && count($dir[$h]) === 1) {
            $p = $dir[$h][0];
            return ['email' => (string) ($p['email_cuenta'] ?: $p['email']), 'profesor_id' => (int) $p['id'], 'genero' => $p['genero']];
        }
        if (isset($cuentas[$h]) && count($cuentas[$h]) === 1) {
            return ['email' => (string) $cuentas[$h][0]['email'], 'profesor_id' => null, 'genero' => $cuentas[$h][0]['genero']];
        }
        return null;
    }

    /**
     * Ficha del directorio (sin cuenta) cuyo nombre coincide con el escrito, ignorando mayúsculas, acentos, grado y orden. Solo si la
     * coincidencia es única. Sirve al registro para ofrecer «Soy profesor»; nunca enlaza por sí sola (docs/VINCULACION_DE_CUENTAS.md).
     */
    public static function fichaLibrePorNombre(string $nombre): ?int
    {
        $h = self::huellaNombre($nombre);
        if ($h === '' || substr_count($h, ' ') < 1) {
            return null;
        }
        try {
            $ids = [];
            foreach (Database::todas('SELECT id, nombre, apellido1, apellido2 FROM profesores WHERE usuario_id IS NULL') as $p) {
                if (self::huellaNombre(self::nombreCompleto($p)) === $h) {
                    $ids[] = (int) $p['id'];
                }
            }
            return count($ids) === 1 ? $ids[0] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** La declaración del registro queda como enlazada cuando la cuenta ya está unida a su ficha. */
    public static function marcarDeclaracion(int $usuarioId): void
    {
        try {
            Database::ejecutar("UPDATE profesor_declaraciones SET estado = 'enlazada' WHERE usuario_id = ?", [$usuarioId]);
        } catch (\Throwable) {
        }
    }

    /** Posgrados de la Facultad (id, siglas, nombre) para elegir en el registro. */
    public static function posgrados(): array
    {
        try {
            return Database::todas("SELECT id, siglas, nombre FROM programas WHERE nivel = 'posgrado' ORDER BY siglas");
        } catch (\Throwable) {
            return [];
        }
    }

    /** Declaración hecha al registrarse (o null): ficha, posgrado que estudia y estado. */
    public static function declaracion(int $usuarioId): ?array
    {
        try {
            return Database::una(
                'SELECT d.profesor_id, d.estado, d.posgrado_programa_id, p.siglas AS posgrado_siglas, p.nombre AS posgrado
                   FROM profesor_declaraciones d LEFT JOIN programas p ON p.id = d.posgrado_programa_id WHERE d.usuario_id = ?',
                [$usuarioId]
            ) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Profesor del directorio por uno de sus correos (para constancias y correos de quien aún no tiene cuenta). */
    public static function porEmail(string $email): ?array
    {
        try {
            $p = Database::una(
                'SELECT p.nombre, p.apellido1, p.apellido2, p.grado, p.genero FROM profesor_correos c JOIN profesores p ON p.id = c.profesor_id WHERE c.email = ?',
                [strtolower(trim($email))]
            );
        } catch (\Throwable) {
            return null;   // aún sin la migración
        }
        return $p ? ['nombre' => self::nombreCompleto($p), 'grado' => $p['grado'], 'genero' => $p['genero']] : null;
    }

    /**
     * Si el correo es de un profesor del directorio que YA tiene cuenta (con otro correo), devuelve el correo de esa cuenta.
     * Sirve para no crear una segunda cuenta cuando cambia el dominio del correo institucional.
     */
    public static function cuentaConOtroCorreo(string $email): ?string
    {
        try {
            $u = Identidad::usuarioPorCorreo($email);
            if ($u) {
                return (string) $u['email'];
            }
            $c = Database::valor(
                'SELECT u.email FROM profesor_correos c JOIN profesores p ON p.id = c.profesor_id JOIN usuarios u ON u.id = p.usuario_id WHERE c.email = ? AND u.activo = 1',
                [strtolower(trim($email))]
            );
            return $c ? (string) $c : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Registro del directorio enlazado a la cuenta, con lo que imparte. El RFC es interno y no se devuelve; el número de empleado y la categoría los edita la propia persona. */
    public static function deUsuario(int $usuarioId): ?array
    {
        try {
            $p = Database::una('SELECT id, nombre, apellido1, apellido2, grado, genero, num_empleado, categoria FROM profesores WHERE usuario_id = ?', [$usuarioId]);
            if (!$p) {
                return null;
            }
            $p['imparte'] = Database::todas(
                'SELECT u.clave, u.nombre, u.nivel, a.periodo FROM profesor_adscripciones a JOIN profesor_unidades u ON u.id = a.unidad_id
                 WHERE a.profesor_id = ? ORDER BY FIELD(u.nivel, \'licenciatura\', \'otro\', \'posgrado\'), u.nombre',
                [$p['id']]
            );
            return $p;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Enlaza la cuenta (con su correo ya verificado) al profesor del directorio que tiene ese correo, si lo hay y no está enlazado.
     * Pasa sus programas a programa_profesores y completa el género de la cuenta. Es seguro repetirla.
     */
    /**
     * Una cuenta que coincide con una ficha del directorio de profesores pasa a tener rol de profesor (el registro la crea
     * como alumno). Si además estudia un posgrado (programa de la cuenta), conserva «alumno» como rol adicional.
     * No toca cuentas con otro rol (titular, operativo, coordinador, admin).
     */
    public static function rolProfesor(int $usuarioId): void
    {
        try {
            if (!Identidad::verificado($usuarioId)) {
                return;   // sin correo comprobado nadie obtiene funciones de profesor
            }
            $u = Database::una('SELECT rol, programa_id FROM usuarios WHERE id = ?', [$usuarioId]);
            if (!$u || $u['rol'] !== 'alumno') {
                return;
            }
            if ($u['programa_id'] && !Database::valor("SELECT 1 FROM usuario_roles WHERE usuario_id = ? AND rol = 'alumno'", [$usuarioId])) {
                Database::ejecutar("INSERT INTO usuario_roles (usuario_id, rol, programa_id) VALUES (?, 'alumno', ?)", [$usuarioId, $u['programa_id']]);
            }
            Database::ejecutar("UPDATE usuarios SET rol = 'profesor' WHERE id = ? AND rol = 'alumno'", [$usuarioId]);
        } catch (\Throwable) {
        }
    }

    public static function vincularCuenta(int $usuarioId, string $email): bool
    {
        try {
            if (Database::valor('SELECT id FROM profesores WHERE usuario_id = ?', [$usuarioId])) {
                self::rolProfesor($usuarioId);
                return true;
            }
            $id = Database::valor(
                'SELECT p.id FROM profesor_correos c JOIN profesores p ON p.id = c.profesor_id WHERE c.email = ? AND p.usuario_id IS NULL',
                [strtolower(trim($email))]
            );
            if (!$id) {
                return false;
            }
            Database::ejecutar('UPDATE profesores SET usuario_id = ? WHERE id = ? AND usuario_id IS NULL', [$usuarioId, $id]);
            self::rolProfesor($usuarioId);
            self::marcarDeclaracion($usuarioId);
            Database::ejecutar('UPDATE usuarios u JOIN profesores p ON p.usuario_id = u.id SET u.genero = p.genero WHERE u.id = ? AND u.genero IS NULL AND p.genero IS NOT NULL', [$usuarioId]);
            Database::ejecutar("UPDATE usuarios u JOIN profesores p ON p.usuario_id = u.id SET u.grado = p.grado WHERE u.id = ? AND (u.grado IS NULL OR u.grado = '') AND p.grado IS NOT NULL AND p.grado <> ''", [$usuarioId]);
            Database::ejecutar(
                "INSERT IGNORE INTO programa_profesores (programa_id, usuario_id, tipo_vinculo, fecha_inicio, activo, observaciones)
                 SELECT un.programa_id, ?, 'docente', a.fecha_inicio, 1, 'Directorio de profesores'
                 FROM profesor_adscripciones a JOIN profesor_unidades un ON un.id = a.unidad_id AND un.programa_id IS NOT NULL WHERE a.profesor_id = ?",
                [$usuarioId, $id]
            );
            return true;
        } catch (\Throwable) {
            return false;   // aún sin la migración: el registro sigue su curso
        }
    }

    /** Plaza del profesor (columna `profesores.categoria`; en pantalla se llama «Plaza»). */
    public const CATEGORIAS = ['ptc' => 'Profesor de Tiempo Completo (PTC)', 'tecnico_academico' => 'Técnico Académico (TA)',
        'medio_tiempo' => 'Medio tiempo (MT)', 'ixm' => 'Investigadores por México (IxM)', 'asignatura' => 'Asignatura (Asig)'];

    /** Siglas de la plaza para formatos. */
    public const SIGLAS_PLAZA = ['ptc' => 'PTC', 'tecnico_academico' => 'TA', 'medio_tiempo' => 'MT', 'ixm' => 'IxM', 'asignatura' => 'Asig'];

    /**
     * El profesor completa o corrige sus datos en su ficha del directorio: grado, género, número de empleado y categoría.
     * Si no hay ficha enlazada, solo se actualizan grado y género de la cuenta. @throws \InvalidArgumentException
     */
    public static function guardarDatos(int $usuarioId, string $grado, string $genero, string $numEmpleado, string $categoria): void
    {
        $grado = mb_substr(trim($grado), 0, 30);
        $genero = in_array($genero, ['masculino', 'femenino', 'no_binario'], true) ? $genero : null;
        Database::ejecutar('UPDATE usuarios SET grado = ?, genero = ? WHERE id = ?', [$grado !== '' ? $grado : null, $genero, $usuarioId]);
        $pid = Database::valor('SELECT id FROM profesores WHERE usuario_id = ?', [$usuarioId]);
        if (!$pid) {
            return;
        }
        $numEmpleado = trim($numEmpleado);
        if ($numEmpleado !== '' && !preg_match('/^\d{1,12}$/', $numEmpleado)) {
            throw new \InvalidArgumentException('El número de empleado solo lleva dígitos (máximo 12).');
        }
        if ($numEmpleado !== '' && Database::valor('SELECT id FROM profesores WHERE num_empleado = ? AND id <> ?', [$numEmpleado, $pid])) {
            throw new \InvalidArgumentException('Ese número de empleado ya está registrado con otra persona. Si es el tuyo, avisa a la Subdirección Académica.');
        }
        Database::ejecutar(
            'UPDATE profesores SET grado = ?, genero = ?, num_empleado = ?, categoria = ? WHERE id = ?',
            [$grado !== '' ? $grado : null, in_array($genero, ['masculino', 'femenino'], true) ? $genero : null,
             $numEmpleado !== '' ? $numEmpleado : null, isset(self::CATEGORIAS[$categoria]) ? $categoria : null, $pid]
        );
    }

    /**
     * El profesor corrige acentos y mayúsculas de su nombre. No puede cambiar las letras (es la misma persona del directorio):
     * cada parte, sin acentos ni mayúsculas, debe seguir siendo igual. @throws \InvalidArgumentException
     */
    public static function corregirNombre(int $usuarioId, string $nombre, string $apellido1, string $apellido2): void
    {
        $p = Database::una('SELECT * FROM profesores WHERE usuario_id = ?', [$usuarioId]) ?? throw new \InvalidArgumentException('Tu cuenta no está enlazada al directorio de profesores.');
        $nuevo = ['nombre' => Persona::separarGrado($nombre)[1], 'apellido1' => $apellido1, 'apellido2' => $apellido2];
        foreach ($nuevo as $k => $v) {
            $v = trim(preg_replace('/\s+/u', ' ', $v) ?? '');
            $nuevo[$k] = $v;
            if (mb_strlen($v) > ($k === 'nombre' ? 80 : 60) || ($k !== 'apellido2' && $v === '')) {
                throw new \InvalidArgumentException('Revisa tu nombre y apellidos: no pueden estar vacíos ni ser demasiado largos.');
            }
            if (self::base($v) !== self::base((string) ($p[$k] ?? ''))) {
                throw new \InvalidArgumentException('Solo puedes corregir acentos y mayúsculas; si tu nombre o apellidos son otros, avisa a la Subdirección Académica.');
            }
        }
        $anterior = self::nombreCompleto($p);
        Database::ejecutar('UPDATE profesores SET nombre = ?, apellido1 = ?, apellido2 = ? WHERE id = ?', [$nuevo['nombre'], $nuevo['apellido1'], $nuevo['apellido2'] ?: null, $p['id']]);
        // El nombre de la cuenta se actualiza solo si seguía siendo el del directorio (no se pisa un nombre que la persona ya escribió distinto).
        $cuenta = (string) Database::valor('SELECT nombre FROM usuarios WHERE id = ?', [$usuarioId]);
        if (self::base($cuenta) === self::base($anterior)) {
            Database::ejecutar('UPDATE usuarios SET nombre = ? WHERE id = ?', [self::nombreCompleto($nuevo), $usuarioId]);
        }
    }
}
