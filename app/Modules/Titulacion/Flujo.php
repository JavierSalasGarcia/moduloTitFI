<?php
declare(strict_types=1);

namespace App\Modules\Titulacion;

use App\Modules\Titulacion\Services\SubdireccionFirma;

/**
 * Evalúa en qué punto va un trámite: qué etapas están completas, cuál es la actual
 * y qué falta en ella. No toca la base de datos; recibe filas ya cargadas.
 */
final class Flujo
{
    /** Valida un campo capturado contra su definición. Devuelve mensaje de error o null. */
    public static function errorCampo(array $campo, mixed $valor): ?string
    {
        $valor = is_string($valor) ? trim($valor) : $valor;
        $vacio = $valor === null || $valor === '' || $valor === [];
        if ($vacio) {
            return !empty($campo['req']) ? 'Es obligatorio: ' . $campo['label'] . '.' : null;
        }
        $tipo = $campo['tipo'] ?? 'texto';
        if ($tipo === 'select') {
            if (!is_string($valor) || !array_key_exists($valor, $campo['opciones'] ?? [])) {
                return 'Elige una opción válida en «' . $campo['label'] . '».';
            }
            return null;
        }
        if ($tipo === 'cronograma') {
            return is_array($valor) ? null : 'El cronograma no es válido.';
        }
        if (!is_string($valor)) {
            return 'Dato no válido en «' . $campo['label'] . '».';
        }
        if (isset($campo['max']) && mb_strlen($valor) > (int) $campo['max']) {
            return '«' . $campo['label'] . '» excede ' . $campo['max'] . ' caracteres.';
        }
        if ($tipo === 'email' && filter_var($valor, FILTER_VALIDATE_EMAIL) === false) {
            return 'Revisa el correo de «' . $campo['label'] . '».';
        }
        if ($tipo === 'fecha') {
            $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
            if (!$f || $f->format('Y-m-d') !== $valor) {
                return 'La fecha de «' . $campo['label'] . '» no es válida.';
            }
        }
        if ($tipo === 'hora' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $valor)) {
            return 'La hora de «' . $campo['label'] . '» no es válida.';
        }
        if (!empty($campo['patron']) && !preg_match('/' . $campo['patron'] . '/D', $valor)) {
            return 'Revisa el formato de «' . $campo['label'] . '».';
        }
        return null;
    }

    /** ¿Venció la exclusividad del tema? (fecha de aprobación del protocolo más los años de vigencia de Ajustes) */
    public static function protocoloVencido(array $hitos, ?\DateTimeImmutable $hoy = null): bool
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($hitos['protocolo']['datos']['fecha'] ?? ''));
        if (!$f) {
            return false;
        }
        $anios = max(1, (int) (function_exists('ajuste') ? \ajuste('titulacion_vigencia_protocolo', '2') : 2));
        return $f->modify('+' . $anios . ' years') < ($hoy ?? new \DateTimeImmutable('today'));
    }

    /**
     * El coasesor no puede formar parte del sínodo. Devuelve su nombre si alguien del sínodo propuesto es él (por correo; si el
     * protocolo no trae correo, por nombre completo).
     * @param array<int,array{nombre?:string,email?:string}> $sinodo
     */
    public static function coasesorEnSinodo(array $tramite, array $sinodo): ?string
    {
        if (!self::tieneCoasesor($tramite)) {
            return null;
        }
        $p = $tramite['datos']['protocolo'] ?? [];
        $correo = strtolower(trim((string) ($p['coasesor_correo'] ?? '')));
        $norm = static fn(string $s): string => mb_strtolower(trim(preg_replace('/\s+/u', ' ', preg_replace('/^(dr|dra|mtro|mtra|ing|lic|m\. ?en c|m\. ?en i|ph\. ?d)\.?\s+/iu', '', $s) ?? $s) ?? $s));
        $nombre = $norm((string) ($p['coasesor'] ?? ''));
        foreach ($sinodo as $s) {
            if (($correo !== '' && strtolower(trim((string) ($s['email'] ?? ''))) === $correo) || ($correo === '' && $nombre !== '' && $norm((string) ($s['nombre'] ?? '')) === $nombre)) {
                return (string) ($p['coasesor'] ?? '');
            }
        }
        return null;
    }

    /** ¿El protocolo registra un coasesor? Solo cuenta en las modalidades cuyo formato oficial lo admite. */
    public static function tieneCoasesor(array $tramite): bool
    {
        if (!Catalogo::admiteCoasesor((string) ($tramite['modalidad'] ?? ''))) {
            return false;
        }
        $co = trim((string) ($tramite['datos']['protocolo']['coasesor'] ?? ''));
        return $co !== '' && mb_strtolower($co) !== 'no aplica';
    }

    /** ¿Todos los campos obligatorios de la etapa están capturados y son válidos? */
    public static function capturaCompleta(array $etapa, array $datos): bool
    {
        foreach ($etapa['campos'] ?? [] as $campo) {
            $valor = $datos[$etapa['clave']][$campo['k']] ?? null;
            if (self::errorCampo($campo, $valor) !== null) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array $tramite  fila de tit_tramites con 'datos' ya decodificado
     * @param array $docs     TitulacionRepository::documentosVigentes()
     * @param array $hitos    TitulacionRepository::hitos()
     * @return array{etapas: array<int,array<string,mixed>>, por_cotejar: string[], actual: ?string, completo: bool}
     */
    public static function evaluar(array $tramite, array $docs, array $hitos): array
    {
        $etapas = Catalogo::etapas((string) $tramite['modalidad'], $tramite['variante'] ?: null);
        $resultado = [];
        $bloquea = false;
        $actual = null;
        $sinCotejo = [];   // documentos de cualquier etapa cuyo original falta cotejar

        foreach ($etapas as $e) {
            $clave = $e['clave'];
            $e['captura_ok'] = self::capturaCompleta($e, $tramite['datos']);
            // EGEL «Aún no satisfactorio»: cuenta como evaluación aplazada; la etapa no se completa y se abre la segunda vez.
            $e['egel_aun_no'] = $clave === 'ceneval' && ($tramite['datos']['ceneval']['testimonio'] ?? '') === 'aun_no';
            $e['egel_segunda'] = ($tramite['datos']['solicitud']['vez'] ?? '') === 'segunda';
            if ($e['egel_aun_no']) {
                $e['captura_ok'] = false;
            }
            $e['docs_estado'] = [];
            $porValidar = $rechazados = $faltan = $porFirmar = $porFirmasExt = $porEnviar = 0;
            $vencido = self::protocoloVencido($hitos);
            foreach ($e['documentos'] ?? [] as $d) {
                if (($d['solo_si'] ?? '') === 'protocolo_vencido' && !$vencido) {
                    continue;
                }
                // La solicitud de coasesoría solo aplica si hay coasesor y aún no se fija la fecha del examen previo.
                if (($d['solo_si'] ?? '') === 'coasesor' && (!self::tieneCoasesor($tramite) || isset($hitos['revision']))) {
                    continue;
                }
                // Evidencia del embargo: solo si la carta del Repositorio Institucional vigente es la de excepción.
                if (($d['solo_si'] ?? '') === 'ri_excepcion' && ($tramite['datos']['ri_tipo'] ?? '') !== 'excepcion') {
                    continue;
                }
                $fila = $docs[$clave . '|' . $d['clave']] ?? null;
                $estado = !empty($fila['pendiente_firmas']) ? 'firmas' : ($fila['estado'] ?? 'pendiente');
                // El cotejo con el original es otra validación: puede hacerse en cualquier momento y no detiene las etapas, pero
                // sin él no se programa el examen definitivo ni la toma de protesta (sin_cotejo, en la etapa «fecha»).
                if (!empty($d['cotejo']) && $estado !== 'no_aplica' && empty($fila['cotejo_en'])) {
                    $sinCotejo[$d['clave']] = (string) $d['nombre'];
                }
                $firmado = SubdireccionFirma::tipoDeDocumento($d) === null || !empty($fila['subdir_en']);
                $ok = ($estado === 'aprobado' && $firmado) || ($estado === 'no_aplica' && $d['condicion'] !== null);
                if ($estado === 'firmas') {
                    $porFirmasExt++;
                } elseif ($estado === 'aprobado' && !$firmado) {
                    $porFirmar++;
                } elseif ($estado === 'en_revision') {
                    $porValidar++;
                } elseif ($estado === 'borrador') {
                    $porEnviar++;
                } elseif ($estado === 'rechazado') {
                    $rechazados++;
                } elseif (!$ok) {
                    $faltan++;
                }
                $e['docs_estado'][$d['clave']] = ['def' => $d, 'fila' => $fila, 'estado' => $estado, 'ok' => $ok];
            }
            $e['por_validar'] = $porValidar;
            $e['por_enviar'] = $porEnviar;
            $e['por_firmar'] = $porFirmar;
            $e['por_firmas_ext'] = $porFirmasExt;
            $e['rechazados'] = $rechazados;
            $e['faltan'] = $faltan;
            $e['docs_ok'] = array_reduce($e['docs_estado'], static fn(bool $c, array $x): bool => $c && $x['ok'], true);

            $hito = $hitos[$clave] ?? null;
            $e['hito'] = $hito;
            $e['sin_cotejo'] = $clave === 'fecha' && $hito === null ? array_values($sinCotejo) : [];
            $entrega = $e['personal']['entrega'] ?? null;
            $filaEntrega = $entrega ? ($docs[$clave . '|' . $entrega['clave']] ?? null) : null;
            $entregaOk = $entrega === null
                || (($filaEntrega['estado'] ?? '') === 'aprobado'
                    && (SubdireccionFirma::tipoDeDocumento($entrega) === null || !empty($filaEntrega['subdir_en'])));
            foreach ($e['personal']['extras'] ?? [] as $extra) {
                $fx = $docs[$clave . '|' . $extra['clave']] ?? null;
                $okx = ($fx['estado'] ?? '') === 'aprobado' && (SubdireccionFirma::tipoDeDocumento($extra) === null || !empty($fx['subdir_en']));
                $entregaOk = $entregaOk && $okx;
            }
            $e['entrega_asignacion'] = !empty($entrega['asignacion']);
            $e['protocolo_vencido'] = $vencido;
            $e['entrega_por_firmar'] = $entrega !== null && !$entregaOk && $hito !== null;
            $e['entrega_ok'] = $entregaOk;
            $e['personal_ok'] = !isset($e['personal']) || ($hito !== null && $entregaOk);

            if ($e['tipo'] === 'confirmacion') {
                $e['confirmada'] = !empty($tramite['datos']['_confirmacion'][$clave]);
                $e['propia_ok'] = $e['confirmada'];
            } else {
                $e['propia_ok'] = $e['captura_ok'];
            }
            $e['completa'] = $e['propia_ok'] && $e['docs_ok'] && $e['personal_ok'];

            if ($e['completa'] && !$bloquea) {
                $e['situacion'] = 'completa';
            } elseif (!$bloquea) {
                $e['situacion'] = 'actual';
                $bloquea = true;
                $actual = $clave;
                $e['paso'] = self::paso($e);
            } else {
                $e['situacion'] = 'bloqueada';
            }
            $resultado[] = $e;
        }
        return ['etapas' => $resultado, 'por_cotejar' => array_values($sinCotejo), 'actual' => $actual, 'completo' => $actual === null && $resultado !== []];
    }

    /**
     * Documentos de la etapa que todavía no están validados (por subir, sin enviar, en validación, con observaciones o
     * esperando las firmas del pasante y su asesor): sin todos validados no se elige la fecha del examen.
     * Devuelve «nombre (situación)».
     */
    public static function sinValidar(array $etapa): array
    {
        $situacion = ['pendiente' => 'por subir', 'borrador' => 'sin enviar a validación', 'en_revision' => 'en validación',
            'rechazado' => 'con observaciones', 'firmas' => 'esperando firmas'];
        $faltan = [];
        foreach ($etapa['docs_estado'] ?? [] as $x) {
            // Validado y solo en espera de la firma de la Subdirección: no detiene la fecha (así era antes).
            if (!$x['ok'] && $x['estado'] !== 'aprobado') {
                $faltan[] = (string) $x['def']['nombre'] . ' (' . ($situacion[$x['estado']] ?? 'pendiente') . ')';
            }
        }
        return $faltan;
    }

    /** Por qué no se puede elegir la fecha: documentos sin validar. */
    public static function textoSinValidar(array $etapa): string
    {
        return 'Para elegir la fecha de tu ' . ($etapa['agenda'] === 'previo' ? 'examen previo' : 'examen definitivo')
            . ' todos los documentos deben estar validados por Titulación. Falta: ' . implode('; ', self::sinValidar($etapa)) . '.';
    }

    /** Por qué no se puede programar todavía: originales sin cotejar. */
    public static function textoSinCotejo(array $etapa): string
    {
        return 'Para programar ' . (!empty($etapa['agenda']) ? 'el examen definitivo' : 'la toma de protesta') . ' falta cotejar con el original: '
            . implode('; ', $etapa['sin_cotejo']) . '. Los originales se llevan al Departamento de Titulación; también puede llevarlos un amigo o familiar.';
    }

    /** Nombre corto de la etapa para la ruta de la portada. «fecha» es el examen definitivo o, sin trabajo escrito, la toma de protesta. */
    public static function nombreCorto(array $e, string $tipo): string
    {
        return ['datos' => 'Tus datos', 'solicitud' => 'Solicitud', 'ceneval' => 'EGEL', 'estudios' => 'Estudios', 'protesta' => 'Documentos', 'protocolo' => 'Protocolo',
            'desarrollo' => 'Trabajo escrito', 'revision' => 'Examen previo', 'sustentacion' => 'Voto aprobatorio', 'final' => 'Documentos',
            'fecha' => $tipo === 'con_trabajo' ? 'Examen definitivo' : 'Toma de protesta', 'resultado' => 'Resultado'][$e['clave']] ?? (string) $e['titulo'];
    }

    /** A quién le toca la etapa actual, en el mismo orden que `paso()`. Del protocolo solo dice «Comité de titulación» (doble ciego). */
    public static function quienSigue(array $e): string
    {
        return match (true) {
            !empty($e['egel_aun_no']), !$e['propia_ok'], $e['rechazados'] > 0, !empty($e['por_enviar']) => 'Pasante',
            $e['por_firmas_ext'] > 0 => 'Quienes firman',
            $e['faltan'] > 0, !empty($e['sin_cotejo']), !empty($e['agenda']) && empty($e['hito']) => 'Pasante',
            $e['por_validar'] > 0 => $e['clave'] === 'protocolo' ? 'Comité de titulación' : 'Titulación',
            $e['por_firmar'] > 0 => 'Subdirección Académica',
            !$e['personal_ok'] && !empty($e['hito']) && !empty($e['entrega_asignacion']) => 'Coordinación de Docencia',
            !$e['personal_ok'] && !empty($e['entrega_por_firmar']) => $e['clave'] === 'protocolo' ? 'Jefatura y Subdirección' : 'Subdirección Académica',
            default => 'Titulación',
        };
    }

    /** Qué sigue en la etapa actual, y de quién es el turno. */
    private static function paso(array $e): array
    {
        if (!empty($e['egel_aun_no'])) {
            return ['turno' => 'alumno', 'texto' => $e['egel_segunda']
                ? 'Obtuviste «Aún no satisfactorio» en tu segunda y última presentación del EGEL: acude al Departamento de Titulación para elegir otra opción de titulación.'
                : 'Obtuviste «Aún no satisfactorio»: cuenta como evaluación aplazada. Puedes presentar el EGEL una segunda y última vez (después de seis meses): pulsa «Presentar el EGEL por segunda vez».'];
        }
        if (!$e['propia_ok'] && $e['tipo'] === 'confirmacion' && isset($e['docs_estado']['solicitud_coasesoria']) && !$e['docs_estado']['solicitud_coasesoria']['ok']) {
            return ['turno' => 'alumno', 'texto' => 'Tu trabajo tiene coasesor: envía la solicitud de aval de coasesoría a los H.H. Consejos (antes de solicitar la fecha de tu examen previo) y confirma cuando tu trabajo esté listo.'];
        }
        if (!$e['propia_ok']) {
            return $e['tipo'] === 'confirmacion'
                ? ['turno' => 'alumno', 'texto' => 'Confirma cuando tu trabajo esté listo.']
                : ['turno' => 'alumno', 'texto' => 'Completa los datos de esta etapa.'];
        }
        if ($e['rechazados'] === 0 && !empty($e['por_enviar'])) {
            return ['turno' => 'alumno', 'texto' => 'Tienes documentos subidos sin enviar: pulsa «Enviar a validación» para que Titulación los revise.'];
        }
        if ($e['rechazados'] > 0) {
            return $e['clave'] === 'protocolo'
                ? ['turno' => 'alumno', 'texto' => 'Atiende las observaciones del comité (ver Notificaciones), corrige tu protocolo y vuelve a enviarlo.']
                : ['turno' => 'alumno', 'texto' => 'Corrige y vuelve a subir ' . $e['rechazados'] . ' documento(s) observado(s).'];
        }
        if ($e['por_firmas_ext'] > 0) {
            return ['turno' => 'alumno', 'texto' => 'Esperando firmas por correo (asesor o revisores): a cada quien le llegó su enlace. Puedes reenviárselo.'];
        }
        if ($e['faltan'] > 0) {
            return ['turno' => 'alumno', 'texto' => 'Sube ' . $e['faltan'] . ' documento(s) pendiente(s).'];
        }
        if (!empty($e['sin_cotejo'])) {
            return ['turno' => 'alumno', 'texto' => self::textoSinCotejo($e)];
        }
        if (!empty($e['agenda']) && empty($e['hito'])) {
            return ['turno' => 'alumno', 'texto' => 'Elige la fecha y hora de tu ' . ($e['agenda'] === 'previo' ? 'examen previo' : 'examen definitivo') . ', propón a tu sínodo y envía la solicitud al Coordinador de Docencia.'];
        }
        if ($e['por_validar'] > 0) {
            return $e['clave'] === 'protocolo'
                ? ['turno' => 'personal', 'texto' => 'Tu protocolo está en revisión del Comité de Revisión de Protocolos de tu licenciatura.']
                : ['turno' => 'personal', 'texto' => 'Personal de Titulación está validando ' . $e['por_validar'] . ' documento(s).'];
        }
        if ($e['por_firmar'] > 0) {
            return ['turno' => 'personal', 'texto' => 'Documento validado: esperando la firma de la Subdirección Académica.'];
        }
        if (!$e['personal_ok'] && !empty($e['hito']) && !empty($e['entrega_asignacion'])) {
            return ['turno' => 'personal', 'texto' => 'Solicitud enviada: esperando que el Coordinador de Docencia ratifique o modifique tu sínodo y firme (le llegó un correo con su enlace).'];
        }
        if (!$e['personal_ok'] && !empty($e['entrega_por_firmar'])) {
            return $e['clave'] === 'protocolo'
                ? ['turno' => 'personal', 'texto' => 'Protocolo aprobado: el oficio de aprobación del tema está en proceso de firmas (Vo. Bo. de la Jefatura de Evaluación Profesional y firma de la Subdirección Académica).']
                : ['turno' => 'personal', 'texto' => 'Oficio generado: esperando la firma de la Subdirección Académica.'];
        }
        if (!$e['personal_ok']) {
            return ['turno' => 'personal', 'texto' => 'Pendiente: ' . ($e['personal']['titulo'] ?? 'trámite del departamento') . '.'];
        }
        return ['turno' => 'alumno', 'texto' => 'Etapa completa.'];
    }
}
