<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Datos del perfil que usan los formatos de Titulación y Posgrado y recordatorios para completarlos.
 *
 * Los formatos toman de la cuenta de cada profesor (por su correo) la vigencia de su firma electrónica UAEMéx, su grado y
 * su género (para «Dr./Dra.», «el/la»). Si falta alguno, el personal que prepara el formato ve el botón «Enviar
 * recordatorio»: manda un correo y una notificación en Traza FI con el enlace a «Mi perfil». Cada envío queda en
 * perfil_recordatorios (migración 116); junto al botón se muestra el último y el mensaje le recuerda amablemente en qué
 * fechas ya se le pidió. El botón desaparece solo, en cuanto la persona registra el dato. Ver docs/RECORDATORIOS_PERFIL.md.
 */
final class RecordatoriosPerfil
{
    /** Datos que se pueden pedir: etiqueta para el personal, cómo se nombra en el mensaje y dónde se captura en «Mi perfil». */
    public const DATOS = [
        'cuenta' => ['etiqueta' => 'Sin cuenta en Traza FI', 'texto' => 'crear su cuenta en Traza FI con este mismo correo y registrar en «Mi perfil» su grado académico, su género y la vigencia de su firma electrónica UAEMéx', 'ancla' => ''],
        'fise_vigencia' => ['etiqueta' => 'vigencia de la firma electrónica UAEMéx', 'texto' => 'la fecha de vigencia de su firma electrónica UAEMéx (la consulta en ' . 'https://fise.uaemex.mx/' . ')', 'ancla' => 'firma-uaemex'],
        'grado' => ['etiqueta' => 'grado académico', 'texto' => 'su grado académico (Dr., Dra., M. en C., etc.)', 'ancla' => 'datos'],
        'genero' => ['etiqueta' => 'género', 'texto' => 'su género, para dirigirnos a usted correctamente en los oficios (Dr. o Dra., el o la)', 'ancla' => 'datos'],
    ];

    /** Los formatos de sínodos y jurados: firman el acta en el SICDE y se les nombra con su grado. */
    public const DE_SINODAL = ['fise_vigencia', 'grado', 'genero'];

    /** Minutos mínimos entre dos recordatorios a la misma persona (evita envíos dobles por error). */
    private const ESPERA_MIN = 10;

    /** Personal que puede enviar recordatorios: el de Titulación o el de Posgrado. */
    public static function puedeEnviar(): bool
    {
        try {
            return \App\Modules\Posgrado\PosgradoAccess::esPersonalOperativo() || \App\Modules\Titulacion\TitulacionAccess::esPersonal();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Datos que le faltan a esa persona (por correo). Sin cuenta, falta la cuenta y nada más se puede pedir.
     * @param string[] $datos claves de DATOS
     * @return string[]
     */
    public static function faltantes(string $email, array $datos = self::DE_SINODAL): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [];
        }
        $u = AccessControl::internal(static fn() => Identidad::usuarioPorCorreo($email));
        if (!$u) {
            return ['cuenta'];
        }
        $fila = Database::una('SELECT grado, genero, fise_vigencia FROM usuarios WHERE id = ?', [(int) $u['id']]) ?? [];
        $faltan = [];
        foreach ($datos as $d) {
            if (isset(self::DATOS[$d]) && $d !== 'cuenta' && trim((string) ($fila[$d] ?? '')) === '') {
                $faltan[] = $d;
            }
        }
        return $faltan;
    }

    /** Fechas (más reciente primero) en que ya se le pidió alguno de esos datos. @return string[] */
    public static function historial(string $email, array $datos): array
    {
        $datos = array_values(array_intersect($datos, array_keys(self::DATOS)));
        if (!$datos) {
            return [];
        }
        try {
            return array_column(Database::todas(
                'SELECT DISTINCT enviado_en FROM perfil_recordatorios WHERE email = ? AND dato IN (' . implode(',', array_fill(0, count($datos), '?')) . ') ORDER BY enviado_en DESC LIMIT 20',
                array_merge([strtolower(trim($email))], $datos)
            ), 'enviado_en');
        } catch (Throwable) {
            return [];   // sin la migración 116: no hay historial
        }
    }

    /**
     * Estado para la pantalla del personal. Una fila por persona con correo, sin repetir.
     * @param array<int,array{nombre:string,email:string,papel?:string}> $personas
     * @return list<array{nombre:string,email:string,papel:string,faltan:string[],ultimo:?string}>
     */
    public static function estado(array $personas, array $datos = self::DE_SINODAL): array
    {
        $r = [];
        $vistos = [];
        foreach ($personas as $p) {
            $email = strtolower(trim((string) ($p['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || isset($vistos[$email])) {
                continue;
            }
            $vistos[$email] = true;
            $faltan = self::faltantes($email, $datos);
            $r[] = ['nombre' => trim((string) ($p['nombre'] ?? '')), 'email' => $email, 'papel' => (string) ($p['papel'] ?? ''), 'faltan' => $faltan,
                'ultimo' => $faltan ? (self::historial($email, $faltan)[0] ?? null) : null];
        }
        return $r;
    }

    /** «20 de diciembre de 2026 a las 13:45 h» */
    public static function fechaHora(string $dt): string
    {
        $meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $t = strtotime($dt);
        return $t ? date('j', $t) . ' de ' . $meses[(int) date('n', $t)] . ' de ' . date('Y', $t) . ' a las ' . date('H:i', $t) . ' h' : $dt;
    }

    /**
     * Envía el recordatorio de lo que hoy le falta (correo y notificación en Traza FI) y lo registra.
     * @throws \InvalidArgumentException si no falta nada o se acaba de enviar otro
     */
    public static function enviar(string $email, string $nombre, string $modulo, array $datos = self::DE_SINODAL): void
    {
        $email = strtolower(trim($email));
        $faltan = self::faltantes($email, $datos);
        if (!$faltan) {
            throw new \InvalidArgumentException('Esa persona ya tiene completos sus datos.');
        }
        $antes = self::historial($email, $faltan);
        if ($antes && strtotime($antes[0]) > time() - self::ESPERA_MIN * 60) {
            throw new \InvalidArgumentException('Ya se le envió un recordatorio hace unos minutos.');
        }
        $sinCuenta = $faltan === ['cuenta'];
        $lista = array_map(static fn(string $d): string => self::DATOS[$d]['texto'], $faltan);
        $que = $sinCuenta ? $lista[0] : (count($lista) > 1 ? implode(', ', array_slice($lista, 0, -1)) . ' y ' . end($lista) : $lista[0]);
        $area = $modulo === 'posgrado' ? 'la Coordinación de Estudios Avanzados' : 'el Departamento de Evaluación Profesional';
        $texto = 'Le saludamos de ' . $area . ' de la Facultad de Ingeniería. Traza FI llena los formatos y oficios de los exámenes en que usted participa con los datos de su perfil, para no pedírselos cada vez. '
            . ($sinCuenta ? 'Para ello, le pedimos amablemente ' . $que . '.' : 'Para completarlos, le pedimos amablemente registrar en «Mi perfil» ' . $que . '.')
            . "\n\nSolo le tomará un minuto y nos ayuda a que sus documentos salgan correctos.";
        if ($antes) {
            $texto .= "\n\nSegún nuestros registros, esta solicitud se le hizo también el " . implode('; el ', array_map([self::class, 'fechaHora'], array_reverse(array_slice($antes, 0, 6))))
                . '. Si ya lo hizo, le agradecemos y le pedimos disculpas por la insistencia; si tiene alguna duda, responda a este correo.';
        }
        $texto .= "\n\nMuchas gracias por su apoyo.";
        $ancla = $sinCuenta ? '' : (self::DATOS[$faltan[0]]['ancla'] ?? '');
        $url = \App\Modules\Titulacion\Services\Correo::enlace($sinCuenta ? 'registro/profesor' : 'perfil') . ($ancla !== '' ? '#' . $ancla : '');
        \App\Modules\Titulacion\Services\Correo::enviar($email, $nombre, $sinCuenta ? 'Le invitamos a crear su cuenta en Traza FI' : 'Recordatorio: complete sus datos en Traza FI',
            $texto, $sinCuenta ? 'Crear mi cuenta' : 'Completar mis datos', $url, 'perfil_recordatorio');
        $uid = Auth::id() > 0 ? Auth::id() : null;
        foreach ($faltan as $d) {
            Database::ejecutar('INSERT INTO perfil_recordatorios (email, dato, enviado_por, modulo) VALUES (?, ?, ?, ?)', [$email, $d, $uid, mb_substr($modulo, 0, 20)]);
        }
        Audit::record('perfil::recordatorio', 'correcto', $modulo . ' · ' . $email . ' · ' . implode(',', $faltan));
    }
}
