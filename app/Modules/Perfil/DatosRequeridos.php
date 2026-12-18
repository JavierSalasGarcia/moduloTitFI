<?php
declare(strict_types=1);

namespace App\Modules\Perfil;

use App\Core\AccessControl;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Identidad;
use App\Core\Profesores;
use App\Modules\Eventos\Clasificacion;
use InvalidArgumentException;

/**
 * Datos de perfil obligatorios para usar el sitio. Aplica a alumnado y profesorado con el correo ya verificado; el Router
 * los manda a `perfil/completar` mientras falte alguno. Con ellos se deciden las funciones que se muestran (p. ej.
 * Titulación de licenciatura desde 7.º semestre). El semestre vale por un periodo escolar y se confirma en el siguiente.
 * El alumnado captura cada dato una sola vez (salvo el semestre) y sus cambios pasan por `Cambios`; el profesorado los edita.
 * Quedan fuera: administración, titulares y operativos, cuentas de egresado, cuentas sin verificar, quienes esperan que se
 * les enlace como profesorado. Al actuar como otra persona, la administración puede capturarlos por ella, sin obligación.
 */
final class DatosRequeridos
{
    private const GENEROS = ['masculino', 'femenino', 'no_binario'];

    /** 'alumno', 'profesor' o null si a esta sesión no se le piden datos. */
    public static function tipo(): ?string
    {
        $u = Auth::usuario();
        // Al actuar como otra persona (solo la administración puede hacerlo, AccessControl::refresh) se ven y se capturan los datos
        // de esa persona para asistirla; Router no la obliga a completarlos (ver pendiente()).
        if (!$u || !empty($u['egresado_externo'])) {
            return null;
        }
        if (Auth::tieneRol('admin', 'titular', 'operativo') || AccessControl::pending()) {
            return null;
        }
        if (Auth::tieneRol('profesor')) {
            return 'profesor';
        }
        // Quien marcó «Soy profesor(a)» y espera que Recursos Humanos lo enlace no captura datos de alumno.
        if (!Identidad::esCorreoDeAlumno((string) $u['email']) && self::declaracionPendiente((int) $u['id'])) {
            return null;
        }
        return Auth::rol() === 'alumno' ? 'alumno' : null;
    }

    private static function declaracionPendiente(int $usuarioId): bool
    {
        return (Profesores::declaracion($usuarioId)['estado'] ?? '') === 'pendiente';
    }

    /** ¿Falta algún dato? Ante un fallo de la base (p. ej. sin la migración 075) no se bloquea a nadie. */
    public static function pendiente(): bool
    {
        return !isset($_SESSION['impersonador']) && self::faltanDatos();
    }

    /** ¿Le falta algún dato a la cuenta con sesión? (También al actuar como ella, para mostrar el aviso a la administración.) */
    public static function faltanDatos(): bool
    {
        try {
            $tipo = self::tipo();
            return $tipo !== null && self::faltantes($tipo) !== [];
        } catch (\Throwable $e) {
            error_log('Perfil requerido: ' . $e->getMessage());
            return false;
        }
    }

    /** @return string[] claves de lo que falta: snii, prodep, genero, programa, semestre, programas, categoria, num_empleado */
    public static function faltantes(string $tipo): array
    {
        $u = Auth::usuario() ?? [];
        $id = Auth::id();
        // El profesorado contesta primero SNII y PRODEP.
        $faltan = $tipo === 'profesor' ? Reconocimientos::faltantes($id) : [];
        if (!in_array((string) ($u['genero'] ?? ''), self::GENEROS, true)) {
            $faltan[] = 'genero';
        }
        if ($tipo === 'alumno') {
            if (empty($u['programa_id'])) {
                $faltan[] = 'programa';
            }
            // Con un trámite de titulación en curso o en pausa no se exige el semestre: ya no depende de él.
            if (($u['programa_nivel'] ?? '') !== 'posgrado' && !Database::valor("SELECT 1 FROM tit_tramites WHERE alumno_id = ? AND nivel = 'licenciatura' AND estado IN ('abierto','abandonado') LIMIT 1", [$id])) {
                $e = Database::una('SELECT semestre, periodo, concluyo_estudios FROM aviso_preferencias WHERE usuario_id = ?', [$id]);
                if (!$e || (!(int) $e['concluyo_estudios'] && ($e['semestre'] === null || $e['periodo'] !== Clasificacion::periodo()))) {
                    $faltan[] = 'semestre';
                }
            }
            return $faltan;
        }
        $ficha = Profesores::deUsuario($id);
        if (!($ficha['imparte'] ?? []) && !self::programasDeProfesor($id)) {
            $faltan[] = 'programas';
        }
        // Categoría y número de empleado viven en la ficha del directorio: sin ficha enlazada no hay dónde guardarlos.
        if ($ficha !== null) {
            if (empty($ficha['categoria'])) {
                $faltan[] = 'categoria';
            }
            if (empty($ficha['num_empleado'])) {
                $faltan[] = 'num_empleado';
            }
        }
        return $faltan;
    }

    /** Datos para pintar el formulario. */
    public static function formulario(): array
    {
        $u = Auth::usuario() ?? [];
        $id = Auth::id();
        $tipo = (string) self::tipo();
        $ficha = $tipo === 'profesor' ? Profesores::deUsuario($id) : null;
        return [
            'tipo' => $tipo,
            'faltan' => self::faltantes($tipo),
            'usuarioPerfil' => $u,
            'programas' => Database::todas('SELECT id, siglas, nombre, nivel FROM programas ORDER BY nivel, nombre'),
            'estudios' => Clasificacion::preferencias($id),
            'ficha' => $ficha,
            'misProgramas' => $tipo === 'profesor' ? self::programasDeProfesor($id) : [],
            'recon' => $tipo === 'profesor' ? Reconocimientos::de($id) : null,
        ];
    }

    /** Valida y guarda lo capturado. Primero valida todo; no deja datos a medias. @throws InvalidArgumentException */
    public static function guardar(array $in): void
    {
        $tipo = (string) self::tipo();
        $u = Auth::usuario() ?? [];
        $id = Auth::id();
        $texto = static fn(string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : '';

        // Alumnado: lo ya capturado no se reescribe (el semestre sí). Profesorado: puede cambiar cualquier dato.
        $actual = Cambios::actuales($id);
        $genero = $tipo === 'alumno' ? ($actual['genero'] ?: $texto('genero')) : ($texto('genero') ?: $actual['genero']);
        if (!in_array($genero, self::GENEROS, true)) {
            throw new InvalidArgumentException('Elige tu género.');
        }

        if ($tipo === 'alumno') {
            $programa = Database::una('SELECT id, nivel FROM programas WHERE id = ?', [(int) ($actual['programa_id'] ?: $texto('programa_id'))]);
            if (!$programa) {
                throw new InvalidArgumentException('Elige tu carrera o programa.');
            }
            $semestre = $texto('semestre');
            $licenciatura = $programa['nivel'] !== 'posgrado';
            $concluido = $semestre === 'concluido';
            if ($licenciatura && !$concluido && !(ctype_digit($semestre) && (int) $semestre >= 1 && (int) $semestre <= Clasificacion::SEMESTRE_MAX)) {
                throw new InvalidArgumentException('Elige el semestre más avanzado que cursas.');
            }
            Database::ejecutar('UPDATE usuarios SET genero = ?, programa_id = ? WHERE id = ?', [$genero, (int) $programa['id'], $id]);
            if ($licenciatura) {
                Clasificacion::guardarEstudios($id, $concluido ? null : (int) $semestre, $concluido);
            }
        } else {
            $recon = Reconocimientos::editar($id, $in, true);
            $faltan = self::faltantes($tipo);
            $ficha = Profesores::deUsuario($id);
            $elegidos = [];
            if (in_array('programas', $faltan, true)) {
                $validos = array_map('intval', array_column(Database::todas('SELECT id FROM programas'), 'id'));
                $elegidos = array_values(array_intersect(array_map('intval', (array) ($in['programas'] ?? [])), $validos));
                if (!$elegidos) {
                    throw new InvalidArgumentException('Marca al menos un programa en el que impartes clases.');
                }
            }
            $categoria = $texto('categoria') ?: (string) ($ficha['categoria'] ?? '');
            $numero = $texto('num_empleado') ?: (string) ($ficha['num_empleado'] ?? '');
            if ($ficha !== null && (!isset(Profesores::CATEGORIAS[$categoria]) || $numero === '')) {
                throw new InvalidArgumentException('Indica tu categoría y tu número de empleado.');
            }
            Profesores::guardarDatos($id, (string) (($u['grado'] ?? '') ?: ($ficha['grado'] ?? '')), $genero, $numero, $categoria);
            Reconocimientos::guardar($id, $recon);
            foreach ($elegidos as $pid) {
                Database::ejecutar(
                    "INSERT INTO programa_profesores (programa_id, usuario_id, tipo_vinculo, fecha_inicio, activo, observaciones)
                     VALUES (?, ?, 'docente', CURDATE(), 1, 'Declarado por el profesor en Mi perfil')
                     ON DUPLICATE KEY UPDATE activo = 1, fecha_fin = NULL",
                    [$pid, $id]
                );
            }
        }
        AccessControl::refresh();
    }

    public static function recordarDestino(string $ruta): void
    {
        if (self::destinoValido($ruta)) {
            $_SESSION['_destino_perfil'] = $ruta;
        }
    }

    public static function consumirDestino(): string
    {
        $ruta = (string) ($_SESSION['_destino_perfil'] ?? '');
        unset($_SESSION['_destino_perfil']);
        return self::destinoValido($ruta) ? $ruta : '';
    }

    /** Solo páginas internas: sin esquema, sin «..» y sin barra inicial. */
    private static function destinoValido(string $ruta): bool
    {
        return (bool) preg_match('#^[a-z][A-Za-z0-9_-]*(/[A-Za-z0-9_-]+)*$#D', $ruta)
            && !preg_match('#^(archivo|busqueda/sugerencias|perfil/completar)#', $ruta);
    }

    /** @return array<int,array{siglas:string,nombre:string}> */
    private static function programasDeProfesor(int $usuarioId): array
    {
        return Database::todas(
            'SELECT DISTINCT p.siglas, p.nombre FROM programa_profesores x JOIN programas p ON p.id = x.programa_id
             WHERE x.usuario_id = ? AND x.activo = 1 AND (x.fecha_fin IS NULL OR x.fecha_fin >= CURDATE()) ORDER BY p.siglas',
            [$usuarioId]
        );
    }
}
