<?php
declare(strict_types=1);

namespace App\Modules\Posgrado;

use App\Modules\Posgrado\Services\Comites;

/**
 * Estado del trámite a partir de lo capturado, los documentos, los hitos del personal y los oficios emitidos:
 * qué requisitos faltan, en qué momento va y cuál es el siguiente paso (uno solo) para el egresado.
 */
final class Flujo
{
    /** Campos obligatorios de «datos del interesado»: clave => etiqueta. */
    public const OBLIGATORIOS = [
        'nombre' => 'nombre', 'acentos' => '¿lleva acentos?', 'cuenta' => 'número de cuenta', 'programa' => 'programa',
        'nivel' => 'nivel', 'telefono' => 'teléfono', 'correo' => 'correo',
        'ocupacion' => 'ocupación', 'periodo_inicio' => 'periodo de inicio', 'titulo' => 'título del trabajo',
        'modalidad' => 'modalidad', 'fecha_previo' => 'fecha del examen previo', 'director_nombre' => 'nombre del director',
        'director_grado' => 'grado del director', 'director_correo' => 'correo del director', 'ultima_calificacion' => 'fecha de registro de tu última calificación',
    ];

    /** @return string[] etiquetas de los campos que faltan */
    public static function faltantesInteresado(array $t): array
    {
        $i = $t['datos']['interesado'] ?? [];
        $faltan = [];
        foreach (self::OBLIGATORIOS as $k => $etiqueta) {
            if (trim((string) ($i[$k] ?? '')) === '') {
                $faltan[] = $etiqueta;
            }
        }
        // El codirector y el tutor firman el voto aprobatorio: si se capturaron, se necesita su correo.
        foreach (['codirector', 'tutor'] as $rol) {
            if (trim((string) ($i[$rol . '_nombre'] ?? '')) !== '' && trim((string) ($i[$rol . '_correo'] ?? '')) === '') {
                $faltan[] = 'correo del ' . $rol;
            }
        }
        return $faltan;
    }

    /**
     * Plazo del Art. 53 del REA en que cae un examen de grado, contado desde el registro de la última calificación:
     * 0 = dentro de los 6 meses; 1 = hasta 18 meses más (aprueba la Comisión Académica del Programa); 2 = último periodo de
     * dos años (además, examen de suficiencia académica); 3 = vencidos todos los plazos.
     */
    public static function tramoArt53(string $ultima, string $examen): int
    {
        $u = \DateTimeImmutable::createFromFormat('!Y-m-d', $ultima);
        if (!$u || $examen === '') {
            return 0;
        }
        foreach ([0 => 6, 1 => 24, 2 => 48] as $tramo => $meses) {
            if ($examen <= self::sumarMeses($u, $meses)) {
                return $tramo;
            }
        }
        return 3;
    }

    /** Suma meses sin desbordar al mes siguiente (31 de agosto + 6 meses = último día de febrero). */
    public static function sumarMeses(\DateTimeImmutable $f, int $meses): string
    {
        $mes = $f->modify('first day of this month')->modify('+' . $meses . ' months');
        return $mes->setDate((int) $mes->format('Y'), (int) $mes->format('n'), min((int) $f->format('j'), (int) $mes->format('t')))->format('Y-m-d');
    }

    /** Día en que quedó validada la documentación: el último cotejo o validación de los documentos dados. */
    public static function fechaValidacion(array $docs): string
    {
        $f = '';
        foreach ($docs as $d) {
            if (($d['estado'] ?? '') === 'validado') {
                $f = max($f, substr((string) ($d['cotejado_en'] ?? ''), 0, 10), substr((string) ($d['revisado_en'] ?? ''), 0, 10));
            }
        }
        return $f;
    }

    /** Primera fecha de examen que deja al sínodo los días hábiles reglamentarios desde la validación; '' si aún no se valida. */
    public static function fechaTrasValidacion(array $docs, int $dias): string
    {
        $v = self::fechaValidacion($docs);
        return $v === '' ? '' : \App\Modules\Titulacion\Services\Calendario::agregarHabiles(new \DateTimeImmutable($v), $dias)->format('Y-m-d');
    }

    /** Fecha contra la que se mide el plazo: la del examen programado o propuesto; si aún no hay, la más cercana posible. */
    public static function fechaReferencia53(array $t, array $hitos): string
    {
        $fecha = Services\Firmas::fechaExamen($t, $hitos);
        return $fecha !== '' ? $fecha
            : \App\Modules\Titulacion\Services\Calendario::agregarHabiles(new \DateTimeImmutable('today'), Catalogo::DIAS_MINIMOS)->format('Y-m-d');
    }

    public static function art53(array $t, array $hitos = [], ?string $fecha = null): int
    {
        return self::tramoArt53((string) ($t['datos']['interesado']['ultima_calificacion'] ?? ''), $fecha ?? self::fechaReferencia53($t, $hitos));
    }

    /**
     * Documentos del Art. 53 que exige el plazo de esa fecha y aún no están validados.
     * @param array<string,array> $docs documentos vigentes por clave @return string[] nombres
     */
    public static function art53Pendiente(array $t, array $docs, string $fecha): array
    {
        $tramo = self::art53($t, [], $fecha);
        $faltan = [];
        foreach (Catalogo::requisitos() as $clave => $r) {
            if (str_starts_with($r['aplica'], 'art53') && Catalogo::aplica($r, '', $tramo) && ($docs[$clave]['estado'] ?? '') !== 'validado') {
                $faltan[] = $r['nombre'];
            }
        }
        return $faltan;
    }

    /** @return string[] lo que falta en la propuesta de sínodo y fecha (los siete correos son obligatorios) */
    public static function faltantesSinodo(array $t): array
    {
        $s = $t['datos']['sinodo'] ?? [];
        $faltan = [];
        $miembros = $s['miembros'] ?? [];
        for ($i = 0; $i < 7; $i++) {
            $m = $miembros[$i] ?? [];
            $quien = $i < 5 ? 'propietario ' . ($i + 1) : 'suplente ' . ($i - 4);
            if (trim((string) ($m['nombre'] ?? '')) === '' || trim((string) ($m['tipo'] ?? '')) === '') {
                $faltan[] = $quien;
            } elseif (!filter_var((string) ($m['correo'] ?? ''), FILTER_VALIDATE_EMAIL)) {
                $faltan[] = 'correo del ' . $quien;
            }
        }
        foreach (['fecha' => 'fecha', 'hora' => 'hora', 'modalidad' => 'modalidad'] as $k => $e) {
            if (trim((string) ($s[$k] ?? '')) === '') {
                $faltan[] = $e;
            }
        }
        // El oficio de solicitud lleva el modelo de tesis; sirve el capturado en la propuesta o el del examen previo.
        if (($s['modelo'] ?? '') === '' && ($t['datos']['previo']['modelo'] ?? '') === '') {
            $faltan[] = 'modelo de tesis';
        }
        foreach (Comites::problemas($miembros, $t['datos']['interesado'] ?? [], 'definitivo') as $problema) {
            $faltan[] = $problema;
        }
        if (($s['fecha'] ?? '') !== '' && self::art53($t, [], (string) $s['fecha']) === 3) {
            $faltan[] = 'una fecha dentro de los plazos del Art. 53 del REA (ya vencieron: comunícate con la Auxiliar de Estudios Avanzados)';
        }
        return $faltan;
    }

    // ------------------------------------------------------------------ examen previo

    /**
     * Propietarios (los primeros cinco) externos al programa: de otra institución o profesores de la UAEMéx que no son del
     * comité de tutores ni del núcleo académico. El Art. 65 del REA admite uno solo.
     */
    public static function externosAlPrograma(array $miembros): int
    {
        $n = 0;
        foreach (array_slice(array_values($miembros), 0, Catalogo::SINODO_PROPIETARIOS) as $m) {
            if (trim((string) ($m['nombre'] ?? '')) !== '' && (!empty($m['externo']) || in_array($m['tipo'] ?? '', ['externo', 'profesor'], true))) {
                $n++;
            }
        }
        return $n;
    }

    /** @return string[] campos del interesado que faltan para la solicitud de evaluación previa */
    public static function faltantesDatosPrevio(array $t): array
    {
        $i = $t['datos']['interesado'] ?? [];
        $faltan = [];
        foreach (Catalogo::OBLIGATORIOS_PREVIO as $k => $etiqueta) {
            if (trim((string) ($i[$k] ?? '')) === '') {
                $faltan[] = $etiqueta;
            }
        }
        return $faltan;
    }

    /** @return string[] lo que falta en la propuesta del previo (fecha, hora, modalidad, modelo y de 3 a 7 sinodales con correo) */
    public static function faltantesPrevio(array $t): array
    {
        $p = $t['datos']['previo'] ?? [];
        $faltan = [];
        $n = 0;
        foreach (array_slice(array_values($p['miembros'] ?? []), 0, Catalogo::PREVIO_MAX_SINODALES) as $k => $m) {
            if (trim((string) ($m['nombre'] ?? '')) === '') {
                continue;
            }
            $n++;
            if (trim((string) ($m['tipo'] ?? '')) === '') {
                $faltan[] = 'tipo del integrante ' . ($k + 1);
            }
            if (!filter_var((string) ($m['correo'] ?? ''), FILTER_VALIDATE_EMAIL)) {
                $faltan[] = 'correo del integrante ' . ($k + 1);
            }
        }
        if ($n < Catalogo::PREVIO_MIN_SINODALES) {
            $faltan[] = 'los siete integrantes del sínodo (cinco propietarios y dos suplentes, Art. 65 del REA)';
        }
        foreach (Comites::problemas($p['miembros'] ?? [], $t['datos']['interesado'] ?? [], 'previo') as $problema) {
            $faltan[] = $problema;
        }
        foreach (['fecha' => 'fecha', 'hora' => 'hora', 'modalidad' => 'modalidad', 'modelo' => 'modelo de tesis'] as $k => $e) {
            if (trim((string) ($p[$k] ?? '')) === '') {
                $faltan[] = $e;
            }
        }
        if (($p['modalidad'] ?? '') === 'en_linea' && trim((string) ($p['plataforma'] ?? '')) === '') {
            $faltan[] = 'plataforma del examen en línea';
        }
        return $faltan;
    }

    /** Sinodales del previo con nombre, en su posición original (0…6). @return array<int,array> */
    public static function sinodalesPrevio(array $t): array
    {
        $r = [];
        foreach (array_slice(array_values($t['datos']['previo']['miembros'] ?? []), 0, Catalogo::PREVIO_MAX_SINODALES) as $k => $m) {
            if (trim((string) ($m['nombre'] ?? '')) !== '') {
                $r[$k] = $m;
            }
        }
        return $r;
    }

    /** Integrantes que contestaron «No» en el visto bueno del previo. */
    public static function respuestasNoPrevio(array $firmas): array
    {
        return Services\Firmas::respuestasNo($firmas, 'vb_previo');
    }

    /**
     * Estado del examen previo dentro de la plataforma.
     * @return array<string,mixed>
     */
    public static function evaluarPrevio(array $t, array $docs, array $hitos, array $firmas): array
    {
        $p = $t['datos']['previo'] ?? [];
        // Solo la Auxiliar de Estudios Avanzados puede registrar un previo presentado antes de Traza FI, y con los requisitos ya validados.
        $externo = !empty($hitos['resultado_previo']['datos']['externo']);
        $enLinea = ($p['modalidad'] ?? '') === 'en_linea' || (($hitos['programacion_previo']['datos']['modalidad'] ?? '') === 'en_linea');
        $reqs = [];
        $listos = $total = 0;
        $porSubir = $porEnviar = $devueltos = [];
        $enRevision = 0;
        $recepcion = '';
        foreach (Catalogo::requisitosPrevio() as $clave => $r) {
            if (($r['aplica'] === 'articulo' && ($p['modelo'] ?? '') !== 'articulo') || ($r['aplica'] === 'en_linea' && (!$enLinea || !isset($hitos['programacion_previo'])))) {
                continue;
            }
            $doc = $docs[$clave] ?? null;
            $estado = $doc ? (string) $doc['estado'] : 'pendiente';
            $listo = $estado === 'validado';
            if ($r['aplica'] !== 'en_linea') {     // el reporte del previo en línea se entrega después del examen
                $total++;
                $listos += $listo ? 1 : 0;
                if ($listo) {
                    $recepcion = max($recepcion, substr((string) ($doc['revisado_en'] ?? $doc['creado_en'] ?? ''), 0, 10));
                }
            }
            if (!$listo) {
                match ($estado) {
                    'devuelto' => $devueltos[] = $clave,
                    'borrador' => $porEnviar[] = $clave,
                    'subido' => $enRevision++,
                    default => $porSubir[] = $clave,
                };
            }
            $reqs[$clave] = $r + ['clave' => $clave, 'estado' => $estado, 'doc' => $doc, 'listo' => $listo];
        }
        $propuestaEnviada = isset($firmas['solicitud_previo'], $firmas['vb_previo']);
        $firmasOk = $propuestaEnviada && $firmas['solicitud_previo']['completo'] && $firmas['vb_previo']['completo'];
        if ($firmasOk) {
            foreach (array_merge($firmas['solicitud_previo']['firmas'], $firmas['vb_previo']['firmas']) as $f) {
                $recepcion = max($recepcion, substr((string) $f['firmada_en'], 0, 10));
            }
        }
        $requisitosOk = $total > 0 && $listos === $total;
        // El plazo del sínodo corre desde que la documentación quedó validada (o desde la última firma, si fue después).
        $validacion = $requisitosOk ? self::fechaValidacion(array_intersect_key($docs, $reqs)) : '';
        $recepcion = max($recepcion, $validacion);
        $completoRecepcion = $requisitosOk && $firmasOk && !self::faltantesDatosPrevio($t);
        $fechaMinima = $completoRecepcion && $recepcion !== ''
            ? \App\Modules\Titulacion\Services\Calendario::agregarHabiles(new \DateTimeImmutable($recepcion), Catalogo::PREVIO_DIAS_MINIMOS)->format('Y-m-d') : '';
        $prog = $hitos['programacion_previo']['datos'] ?? null;
        $invitacionesListas = isset($firmas['invitaciones_previo'], $firmas['acuse_previo']);
        $invitacionesFirmadas = self::estadoFirma($firmas, 'invitaciones_previo') === 'firmado' && Services\Firmas::rolCompleto($firmas, 'acuse_previo', 'coordinacion');
        $acusesOk = self::estadoFirma($firmas, 'acuse_previo') === 'firmado' || isset($hitos['acuse_previo_cierre']);
        $reporteOk = !$enLinea || (($reqs['reporte_previo']['estado'] ?? '') === 'validado');
        $hecho = isset($hitos['resultado_previo']);
        return [
            'externo' => $externo, 'hecho' => $hecho, 'enLinea' => $enLinea, 'faltanDatos' => self::faltantesDatosPrevio($t),
            'requisitos' => $reqs, 'listos' => $listos, 'total' => $total, 'porSubir' => $porSubir, 'porEnviar' => $porEnviar, 'devueltos' => $devueltos, 'enRevision' => $enRevision,
            'requisitosOk' => $requisitosOk, 'faltanPropuesta' => self::faltantesPrevio($t), 'propuestaEnviada' => $propuestaEnviada,
            'firmasOk' => $firmasOk, 'respuestasNo' => Services\Firmas::respuestasNo($firmas, 'vb_previo'), 'recepcion' => $completoRecepcion ? $recepcion : '',
            'fechaMinima' => $fechaMinima, 'programado' => $prog !== null, 'prog' => $prog ?? [],
            'invitacionesListas' => $invitacionesListas, 'invitacionesFirmadas' => $invitacionesFirmadas, 'acusesOk' => $acusesOk,
            'reporteOk' => $reporteOk, 'resultado' => $hitos['resultado_previo']['datos'] ?? null,
        ];
    }

    public static function hayExternos(array $t): bool
    {
        foreach ($t['datos']['sinodo']['miembros'] ?? [] as $m) {
            if (!empty($m['externo']) && trim((string) ($m['nombre'] ?? '')) !== '') {
                return true;
            }
        }
        return false;
    }

    /** Estado de un documento firmable: sin_emitir | en_firma | firmado. */
    public static function estadoFirma(array $firmas, string $doc): string
    {
        if (!isset($firmas[$doc])) {
            return 'sin_emitir';
        }
        return $firmas[$doc]['completo'] ? 'firmado' : 'en_firma';
    }

    /** Primera firma pendiente (ya enviada) de un documento, para mostrar la espera. */
    public static function primeraPendiente(array $firmas, string $doc, ?string $rol = null): ?array
    {
        foreach ($firmas[$doc]['firmas'] ?? [] as $f) {
            if ($f['estado'] === 'pendiente' && ($rol === null || $f['rol'] === $rol)) {
                return $f;
            }
        }
        return null;
    }

    /**
     * @param array<string,array> $docs documentos vigentes por clave
     * @param array<string,array> $hitos
     * @param array<string,array> $generados emisión vigente por clave
     * @param array<string,array> $firmas Services\Firmas::estado()
     */
    public static function evaluar(array $t, array $docs, array $hitos, array $generados, array $firmas = []): array
    {
        $nivel = (string) ($t['datos']['interesado']['nivel'] ?? $t['nivel']);
        $art53 = self::art53($t, $hitos);
        $faltanDatos = self::faltantesInteresado($t);

        // Requisitos del momento 1.
        $reqs = [];
        $listos = 0;
        $total = 0;
        $porSubir = [];
        $porEnviar = [];
        $porCotejar = [];
        $devueltos = [];
        $enRevision = 0;
        $fisicosPend = [];
        $sinGenerar = [];
        $enFirma = [];
        foreach (Catalogo::requisitos() as $clave => $r) {
            if (!Catalogo::aplica($r, $nivel, $art53)) {
                continue;
            }
            $doc = $docs[$clave] ?? null;
            $formato = (string) ($r['formato'] ?? '');
            $ef = $formato !== '' ? self::estadoFirma($firmas, $formato) : 'sin_emitir';
            if ($r['tipo'] === 'pdf') {
                $estado = $doc ? (string) $doc['estado'] : 'pendiente';
            } elseif ($r['tipo'] === 'fisico') {
                $estado = $doc && $doc['estado'] === 'recibido' ? 'recibido' : 'pendiente';
            } elseif ($r['tipo'] === 'firma') {
                $estado = match ($ef) {
                    'firmado' => 'listo',
                    'en_firma' => 'en_firma',
                    default => $faltanDatos ? 'pendiente' : 'por_pedir',
                };
            } elseif ($formato === 'datos_interesado') {
                $estado = $faltanDatos ? 'pendiente' : ($ef === 'firmado' ? 'listo' : 'por_firmar');
            } else {
                $estado = match ($ef) {
                    'firmado' => 'listo',
                    'en_firma' => 'en_firma',
                    default => ($r['cuenta'] ?? true) ? 'pendiente' : 'al_final',
                };
            }
            $listo = in_array($estado, ['validado', 'recibido', 'listo'], true);
            $cuenta = $r['cuenta'] ?? true;
            if ($cuenta) {
                $total++;
                $listos += $listo ? 1 : 0;
                if (!$listo) {
                    match (true) {
                        $estado === 'devuelto' => $devueltos[] = $clave,
                        $estado === 'borrador' => $porEnviar[] = $clave,
                        $estado === 'subido' => $enRevision++,
                        $estado === 'en_firma' => $enFirma[] = $clave,
                        $r['tipo'] === 'pdf' => $porSubir[] = $clave,
                        $r['tipo'] === 'fisico' => $fisicosPend[] = $clave,
                        default => $sinGenerar[] = $clave,
                    };
                }
            }
            // El cotejo con el original es otra validación: no depende de la de formato y puede hacerse en cualquier momento.
            if (!empty($r['cotejo']) && $cuenta && empty($doc['cotejado_en'])) {
                $porCotejar[] = $clave;
            }
            $reqs[$clave] = $r + ['clave' => $clave, 'estado' => $estado, 'doc' => $doc, 'listo' => $listo];
        }

        $faltanSinodo = self::faltantesSinodo($t);
        $externos = self::hayExternos($t);
        $propuestaEnviada = isset($firmas['solicitud'], $firmas['visto_bueno']);
        $firmasM2 = $propuestaEnviada && $firmas['solicitud']['completo'] && $firmas['visto_bueno']['completo'];
        $fechaExamen = Services\Firmas::fechaExamen($t, $hitos);
        $vigencias = Services\Firmas::vigenciasInsuficientes($firmas, $fechaExamen);
        $respuestasNo = Services\Firmas::respuestasNo($firmas);
        $cotejoFirmado = self::estadoFirma($firmas, 'cotejo') === 'firmado';

        $previo = self::evaluarPrevio($t, $docs, $hitos, $firmas);
        // Sin el examen previo registrado, ningún momento del definitivo cuenta como hecho: no se puede solicitar el examen de grado.
        $pre = $previo['hecho'];
        $hecho = [
            0 => $pre,
            1 => $pre && isset($hitos['cotejo']) && $cotejoFirmado,
            2 => $pre && isset($hitos['programacion']),
            3 => $pre && isset($hitos['programacion']) && (self::estadoFirma($firmas, 'acuse') === 'firmado' || isset($hitos['acuse_cierre'])),
            4 => $pre && isset($hitos['expediente']),
        ];
        $actual = 4;
        // Mientras el previo no se presente, el trámite va en el momento 0 aunque ya haya avanzado requisitos del definitivo.
        foreach ($hecho as $n => $ok) {
            if (!$ok) {
                $actual = $n;
                break;
            }
        }
        $completo = $hecho[4];

        $ev = [
            'requisitos' => $reqs, 'listos' => $listos, 'total' => $total, 'faltanDatos' => $faltanDatos,
            'porSubir' => $porSubir, 'porEnviar' => $porEnviar, 'porCotejar' => $porCotejar, 'devueltos' => $devueltos, 'enRevision' => $enRevision, 'fisicosPend' => $fisicosPend,
            'sinGenerar' => $sinGenerar, 'enFirma' => $enFirma, 'requisitosCompletos' => $listos === $total && !$faltanDatos && !$porCotejar,
            'faltanSinodo' => $faltanSinodo, 'externos' => $externos, 'externosAlta' => isset($hitos['externos']),
            'propuestaEnviada' => $propuestaEnviada, 'firmasM2' => $firmasM2, 'vigencias' => $vigencias, 'respuestasNo' => $respuestasNo,
            'avisosVigencia' => Services\Firmas::avisosVigencia($firmas, $fechaExamen), 'fechaExamen' => $fechaExamen,
            'hecho' => $hecho, 'actual' => $completo ? 5 : $actual, 'completo' => $completo,
            'hitos' => $hitos, 'generados' => $generados, 'firmas' => $firmas, 'nivel' => $nivel, 'art53' => $art53, 'previo' => $previo,
            'invitacionesListas' => isset($firmas['invitaciones'], $firmas['acuse']),
            'invitacionesFirmadas' => self::estadoFirma($firmas, 'invitaciones') === 'firmado' && Services\Firmas::rolCompleto($firmas, 'acuse', 'coordinacion'),
            'aprobado' => in_array((string) ($hitos['resultado']['datos']['resultado'] ?? ''), ['unanimidad', 'mayoria'], true),
            'folioSicde' => trim((string) ($t['datos']['cierre']['folio_sicde'] ?? '')),
        ];
        $ev['paso'] = self::siguientePaso($t, $ev);
        return $ev;
    }

    /** Momento al que corresponde guardar en pos_tramites.momento (0 = examen previo; 5 = concluido se guarda como 4). */
    public static function momentoGuardado(array $ev): int
    {
        return min(4, max(0, (int) $ev['actual']));
    }

    /**
     * Una sola acción principal para el egresado. «reenviar»: id de la firma cuya espera se muestra (botón «Reenviar enlace»).
     * @return array{titulo:string,texto:string,turno:string,ancla:?string,boton:?string,reenviar:?int}
     */
    public static function siguientePaso(array $t, array $ev): array
    {
        $reqs = $ev['requisitos'];
        $firmas = $ev['firmas'];
        $p = static fn(string $titulo, string $texto, string $turno = 'tuyo', ?string $ancla = null, ?string $boton = null, ?int $reenviar = null): array
            => compact('titulo', 'texto', 'turno', 'ancla', 'boton', 'reenviar');
        $espera = static fn(array $f): string => Services\Firmas::espera($f);

        if ($t['estado'] === 'cancelado') {
            return $p('Trámite cancelado', 'Este trámite ya no está activo. Si necesitas retomarlo, comunícate con la Auxiliar de Estudios Avanzados.', 'nadie');
        }
        if ($t['estado'] === 'abandonado') {
            return $p('Trámite en pausa', 'El egresado dejó este trámite en pausa. Se conserva todo y puede retomarlo donde se quedó; mientras tanto nadie puede firmar en él.', 'nadie');
        }
        if ($ev['completo']) {
            return $p('¡Felicidades! Tu trámite concluyó', 'La Auxiliar de Estudios Avanzados integró tu expediente. Recuerda que tu director debe subir tu tesis al Repositorio Institucional.', 'nadie');
        }
        switch ($ev['actual']) {
            case 0:
                return self::pasoPrevio($t, $ev['previo'], $firmas, $p, $espera);
            case 1:
                if ($ev['faltanDatos']) {
                    return $p('Captura tus datos', 'Empieza por tus datos, la fecha de tu examen previo y los datos de tu director (con su correo, para pedirle su firma en línea). Te faltan ' . count($ev['faltanDatos']) . ' campos.', 'tuyo', 'datos', 'Capturar mis datos');
                }
                if ($ev['devueltos']) {
                    $r = $reqs[$ev['devueltos'][0]];
                    return $p('Corrige: ' . $r['nombre'], 'La Auxiliar de Estudios Avanzados te devolvió este documento con una observación. Léela, corrígelo y vuelve a subirlo.', 'tuyo', 'req-' . $r['clave'], 'Ver la observación');
                }
                if ($ev['porEnviar']) {
                    return $p('Envía tus documentos a validación', self::sinEnviar($ev['porEnviar']), 'tuyo', 'checklist', 'Ir a enviar');
                }
                if (($reqs['voto_aprobatorio']['estado'] ?? '') === 'por_pedir') {
                    return $p('Pide tu voto aprobatorio', 'Con tus datos llenamos el formato. Pulsa el botón y tu director (y tu codirector y tutor, si tienes) recibirán por correo un enlace personal para firmarlo en línea; no hay que imprimir ni subir nada.', 'tuyo', 'req-voto_aprobatorio', 'Ir al voto aprobatorio');
                }
                if (($reqs['datos_interesado']['estado'] ?? '') === 'por_firmar') {
                    return $p('Firma tu formato de datos del interesado', 'Revisa el formato con tus datos y fírmalo en línea con un botón.', 'tuyo', 'req-datos_interesado', 'Ir a mi formato');
                }
                if ($ev['porSubir']) {
                    $r = $reqs[$ev['porSubir'][0]];
                    $n = count($ev['porSubir']);
                    return $p('Sube tus documentos en PDF', 'Te ' . ($n === 1 ? 'falta 1 documento' : 'faltan ' . $n . ' documentos') . '. El siguiente es «' . $r['nombre'] . '». Puedes subirlos en el orden que quieras.', 'tuyo', 'req-' . $r['clave'], 'Subir «' . $r['nombre'] . '»');
                }
                if (($reqs['voto_aprobatorio']['estado'] ?? '') === 'en_firma' && ($f = self::primeraPendiente($firmas, 'voto')) !== null) {
                    return $p($espera($f), 'Cada firmante del voto aprobatorio recibió por correo su enlace. Si no lo encuentra, revisa que su correo esté bien escrito o reenvíale el enlace.', 'espera', 'req-voto_aprobatorio', null, (int) $f['id']);
                }
                if ($ev['enRevision'] > 0) {
                    return $p('La Auxiliar de Estudios Avanzados revisa tus documentos', 'Ya subiste todo. Mientras los validan puedes llevar tus originales a cotejo y entregar las fotografías en Estudios Avanzados; también puede llevarlos un amigo o familiar.', 'personal', 'requisitos');
                }
                if (($reqs['no_adeudo_mobiliario']['estado'] ?? '') === 'en_firma') {
                    return $p('La Coordinación firma tu constancia de no adeudo', 'La Auxiliar de Estudios Avanzados ya emitió tu constancia de no adeudo de mobiliario y equipo; aparecerá aquí en cuanto la firme la Coordinación de Estudios Avanzados.', 'personal', 'requisitos');
                }
                if (in_array('no_adeudo_mobiliario', $ev['sinGenerar'], true)) {
                    return $p('Pide tu constancia de no adeudo', 'Tus PDF están validados. Pide a la Auxiliar de Estudios Avanzados tu constancia de no adeudo de mobiliario y equipo' . ($ev['porCotejar'] ? ' y lleva tus originales a cotejo.' : '.'), 'personal', 'requisitos');
                }
                if (isset($ev['hitos']['cotejo'])) {
                    return $p('La Coordinación firma tu oficio de cotejo', 'La Auxiliar de Estudios Avanzados ya cotejó tus originales. En cuanto la Coordinación de Estudios Avanzados firme el oficio de cotejo podrás proponer tu sínodo.', 'personal', 'requisitos');
                }
                if ($ev['porCotejar']) {
                    return $p('Lleva tus originales a cotejo', 'Tus documentos están validados. Falta cotejar con el original: ' . implode('; ', array_map(static fn(string $c): string => $reqs[$c]['nombre'], $ev['porCotejar']))
                        . '. Llévalos a Estudios Avanzados; también puede llevarlos un amigo o familiar. Al completarse podrás proponer tu sínodo.', 'tuyo', 'requisitos');
                }
                if ($ev['fisicosPend']) {
                    return $p('Entrega lo que falta en persona', 'Tus originales ya están cotejados. Falta entregar en Estudios Avanzados: ' . implode('; ', array_map(static fn(string $c): string => $reqs[$c]['nombre'], $ev['fisicosPend'])) . '.', 'tuyo', 'requisitos');
                }
                return $p('La Auxiliar de Estudios Avanzados emite tu oficio de cotejo', 'Tus documentos están validados y cotejados con el original. En cuanto la Coordinación de Estudios Avanzados firme el oficio de cotejo podrás proponer tu sínodo.', 'personal', 'requisitos');
            case 2:
                if ($ev['faltanSinodo']) {
                    return $p('Propón tu sínodo y la fecha de tu examen definitivo', 'Captura a los cinco propietarios y los dos suplentes con su correo, la fecha y la hora. Elige una fecha con al menos ' . Catalogo::DIAS_MINIMOS . ' días hábiles de anticipación (te sugerimos ' . Catalogo::DIAS_SUGERIDOS . ').', 'tuyo', 'sinodo', 'Proponer sínodo y fecha');
                }
                if (!$ev['propuestaEnviada']) {
                    return $p('Envía tu propuesta a firma', 'Tu propuesta está completa. Al enviarla, tu director recibe la solicitud y cada integrante el visto bueno, con un enlace personal para firmar en línea.', 'tuyo', 'sinodo', 'Revisar y enviar mi propuesta');
                }
                // Una firma UAEMéx por vencer no detiene el paso: se muestra como alerta y, al programar, se avisa con urgencia.
                if (!$ev['firmasM2']) {
                    $f = self::primeraPendiente($firmas, 'solicitud') ?? self::primeraPendiente($firmas, 'visto_bueno');
                    $faltan = array_map(static fn(array $x): string => $x['nombre'], array_filter(array_merge($firmas['solicitud']['firmas'] ?? [], $firmas['visto_bueno']['firmas'] ?? []), static fn(array $x): bool => $x['estado'] === 'pendiente'));
                    return $p($f ? $espera($f) : 'Esperando firmas', 'Aún esperan firmar: ' . implode(', ', array_unique($faltan)) . '. Cada quien recibió su enlace por correo; puedes reenviarlo o corregir su correo abajo.', 'espera', 'firmas-m2', null, $f ? (int) $f['id'] : null);
                }
                if ($ev['respuestasNo']) {
                    return $p('La Auxiliar de Estudios Avanzados revisa tu propuesta', $ev['respuestasNo'][0]['nombre'] . ' contestó «No» en el visto bueno. La Auxiliar de Estudios Avanzados decidirá si la valida o te la devuelve para ajustarla.', 'personal', 'firmas-m2');
                }
                if ($ev['externos'] && !$ev['externosAlta']) {
                    return $p('La Auxiliar de Estudios Avanzados verifica a tus sinodales externos', 'Revisan que estén dados de alta en Servicios Escolares. Si falta algún documento del profesor, te lo pedirán a ti y a tu director.', 'personal', 'sinodo');
                }
                return $p('La Auxiliar de Estudios Avanzados programa tu examen definitivo', 'Ya firmaron tu director y tu sínodo. La Auxiliar de Estudios Avanzados confirmará la fecha, la hora y el lugar.', 'personal', 'sinodo');
            case 3:
                if (!$ev['invitacionesListas']) {
                    return $p('La Auxiliar de Estudios Avanzados prepara tus invitaciones', 'Tu examen definitivo ya está programado. La Auxiliar de Estudios Avanzados emitirá los oficios de invitación, el acuse y la notificación a tu director.', 'personal', 'invitaciones');
                }
                if (!$ev['invitacionesFirmadas']) {
                    return $p('La Coordinación firma tus invitaciones', 'En cuanto la Coordinación de Estudios Avanzados firme los oficios, cada integrante de tu sínodo recibirá el suyo por correo para acusar de recibido en línea.', 'personal', 'invitaciones');
                }
                $f = self::primeraPendiente($firmas, 'acuse', 'sinodal');
                if ($f !== null) {
                    return $p('Esperando el acuse de recibido de ' . $f['nombre'] . ($f['enviada_en'] ? ' (enviada el ' . date('d/m/Y', strtotime((string) $f['enviada_en'])) . ')' : ''),
                        'Cada integrante recibió su invitación por correo y acusa de recibido en línea. Entrégales tu trabajo final; puedes reenviarles el enlace abajo.', 'espera', 'invitaciones', null, (int) $f['id']);
                }
                return $p('La Auxiliar de Estudios Avanzados cierra las invitaciones', 'Tu sínodo ya recibió sus invitaciones.', 'personal', 'invitaciones');
            default:
                $prog = $ev['hitos']['programacion']['datos'] ?? [];
                if (!isset($ev['hitos']['resultado'])) {
                    return $p('Presenta tu examen definitivo', 'Tu examen definitivo es el ' . self::fechaLarga((string) ($prog['fecha'] ?? '')) . ' a las ' . ($prog['hora'] ?? '') . ' horas, ' . (($prog['modalidad'] ?? '') === 'virtual' ? 'en modalidad virtual' : 'en ' . ($prog['lugar'] ?? 'el lugar indicado')) . '. ¡Mucho éxito!', 'tuyo', 'cierre');
                }
                if ($ev['aprobado'] && $ev['folioSicde'] === '') {
                    return $p('Registra tu grado en el SICDE', 'Tienes 48 horas después del examen para registrar tu grado electrónico en el portal de alumnos de Servicios Escolares. Después captura aquí el folio de seguimiento.', 'tuyo', 'cierre', 'Capturar mi folio');
                }
                return $p('La Auxiliar de Estudios Avanzados integra tu expediente', 'Emitirán las constancias de tu sínodo y el formato de integración de expediente; la Coordinación las firma en línea y aparecerán aquí. Te avisaremos al concluir.', 'personal', 'cierre');
        }
    }

    private static function sinEnviar(array $claves): string
    {
        return (count($claves) === 1 ? 'Tienes 1 documento subido sin enviar.' : 'Tienes ' . count($claves) . ' documentos subidos sin enviar.') . ' La Auxiliar de Estudios Avanzados los ve cuando pulses «Enviar a validación»; puedes seguir subiendo los demás después.';
    }

    /** Siguiente paso mientras va en el examen previo. */
    private static function pasoPrevio(array $t, array $pv, array $firmas, callable $p, callable $espera): array
    {
        $reqs = $pv['requisitos'];
        if ($pv['faltanDatos']) {
            return $p('Captura tus datos y los de tu director', 'Para la solicitud de evaluación previa se necesitan tu nombre, número de cuenta, programa, título y modalidad, y el nombre, grado y correo de tu director (le llega su enlace para firmar). Te faltan ' . count($pv['faltanDatos']) . ' campos.', 'tuyo', 'datos', 'Capturar mis datos');
        }
        if ($pv['devueltos']) {
            $r = $reqs[$pv['devueltos'][0]];
            return $p('Corrige: ' . $r['nombre'], 'La Auxiliar de Estudios Avanzados te devolvió este documento con una observación. Léela, corrígelo y vuelve a subirlo.', 'tuyo', 'prev-' . $r['clave'], 'Ver la observación');
        }
        if ($pv['porEnviar']) {
            return $p('Envía tus documentos a validación', self::sinEnviar($pv['porEnviar']), 'tuyo', 'checklist', 'Ir a enviar');
        }
        if (!$pv['programado']) {
            if ($pv['faltanPropuesta']) {
                return $p('Propón la fecha y el sínodo de tu examen previo', 'Con tu director, captura la fecha, la hora, la modalidad, el modelo de tesis y a los cinco propietarios y dos suplentes del sínodo (Art. 65 del REA) con su correo. Debe quedar al menos a ' . Catalogo::PREVIO_DIAS_MINIMOS . ' días hábiles de la entrega total de requisitos (te sugerimos ' . Catalogo::PREVIO_DIAS_SUGERIDOS . ').', 'tuyo', 'previo-propuesta', 'Proponer fecha y sínodo');
            }
            if (!$pv['propuestaEnviada']) {
                return $p('Envía tu propuesta del previo a firma', 'Al enviarla, tu director recibe el oficio de solicitud de evaluación previa y cada integrante del sínodo el visto bueno, con un enlace personal para firmar en línea.', 'tuyo', 'previo-propuesta', 'Revisar y enviar');
            }
            if ($pv['porSubir']) {
                $r = $reqs[$pv['porSubir'][0]];
                return $p('Sube los requisitos de tu examen previo', 'Te ' . (count($pv['porSubir']) === 1 ? 'falta 1 documento' : 'faltan ' . count($pv['porSubir']) . ' documentos') . '. El siguiente es «' . $r['nombre'] . '».', 'tuyo', 'prev-' . $r['clave'], 'Subir «' . $r['nombre'] . '»');
            }
            if (!$pv['firmasOk']) {
                $f = self::primeraPendiente($firmas, 'solicitud_previo') ?? self::primeraPendiente($firmas, 'vb_previo');
                $faltan = array_map(static fn(array $x): string => $x['nombre'], array_filter(array_merge($firmas['solicitud_previo']['firmas'] ?? [], $firmas['vb_previo']['firmas'] ?? []), static fn(array $x): bool => $x['estado'] === 'pendiente'));
                return $p($f ? $espera($f) : 'Esperando firmas', 'Aún esperan firmar: ' . implode(', ', array_unique($faltan)) . '. Cada quien recibió su enlace por correo; puedes enviarle un recordatorio o corregir su correo.', 'espera', 'previo-firmas', null, $f ? (int) $f['id'] : null);
            }
            if ($pv['enRevision'] > 0) {
                return $p('La Auxiliar de Estudios Avanzados revisa tus requisitos del previo', 'Ya subiste todo y firmaron tu director y tu sínodo. En cuanto validen tus documentos programarán tu examen previo.', 'personal', 'previo-requisitos');
            }
            if ($pv['respuestasNo']) {
                return $p('La Auxiliar de Estudios Avanzados revisa tu propuesta del previo', $pv['respuestasNo'][0]['nombre'] . ' contestó «No» en el visto bueno. La Auxiliar de Estudios Avanzados decidirá si la programa o te la devuelve para ajustarla.', 'personal', 'previo-firmas');
            }
            return $p('La Auxiliar de Estudios Avanzados programa tu examen previo', 'Recibimos el total de tus requisitos' . ($pv['recepcion'] !== '' ? ' (' . self::fechaLarga($pv['recepcion']) . ')' : '') . '. La Auxiliar de Estudios Avanzados confirmará la fecha, la hora y el lugar o la plataforma.', 'personal', 'previo-programacion');
        }
        $prog = $pv['prog'];
        $cuando = self::fechaLarga((string) ($prog['fecha'] ?? '')) . ' a las ' . ($prog['hora'] ?? '') . ' horas';
        if (!$pv['invitacionesListas']) {
            return $p('La Auxiliar de Estudios Avanzados prepara las invitaciones de tu previo', 'Tu examen previo quedó programado para el ' . $cuando . '. La Auxiliar de Estudios Avanzados emitirá los oficios de invitación y el acuse.', 'personal', 'previo-invitaciones');
        }
        if (!$pv['invitacionesFirmadas']) {
            return $p('La Coordinación firma las invitaciones de tu previo', 'En cuanto la Coordinación de Estudios Avanzados las firme, cada integrante de tu sínodo recibirá la suya por correo para acusar de recibido en línea.', 'personal', 'previo-invitaciones');
        }
        if (!$pv['acusesOk']) {
            $f = self::primeraPendiente($firmas, 'acuse_previo', 'sinodal');
            return $p($f ? 'Esperando el acuse de recibido de ' . $f['nombre'] : 'Esperando acuses', 'Entrega a cada integrante tu tesis (o trabajo terminal); cada quien acusa de recibido en línea su invitación. Los acuses deben estar completos al menos ' . Catalogo::PREVIO_ACUSE_DIAS_ANTES . ' días antes del examen.', 'espera', 'previo-invitaciones', null, $f ? (int) $f['id'] : null);
        }
        if ($pv['enLinea'] && !$pv['reporteOk'] && ($prog['fecha'] ?? '9999') <= date('Y-m-d')) {
            return $p('Entrega el reporte final del previo en línea', 'Tu director entrega el reporte final de observaciones firmado por el sínodo (a más tardar ' . Catalogo::PREVIO_REPORTE_DIAS . ' días hábiles después del examen) y la USB con la grabación. Sube aquí el reporte.', 'tuyo', 'prev-reporte_previo', 'Subir el reporte');
        }
        if (($prog['fecha'] ?? '9999') > date('Y-m-d')) {
            return $p('Presenta tu examen previo', 'Tu examen previo es el ' . $cuando . ', ' . (($prog['modalidad'] ?? '') === 'en_linea' ? 'en línea (' . ($prog['plataforma'] ?? '') . ')' : 'en ' . ($prog['lugar'] ?? 'el lugar indicado')) . '. ¡Mucho éxito!', 'tuyo', 'previo-invitaciones');
        }
        return $p('La Auxiliar de Estudios Avanzados registra tu examen previo', 'Revisarán el Libro de Exámenes Previos e integrarán tu expediente. Después sigue tu examen definitivo.', 'personal', 'previo-resultado');
    }

    /** A quién le toca el paso actual, para la ruta de la portada. */
    public static function quienSigue(array $ev): string
    {
        return match ($ev['paso']['turno']) {
            'tuyo' => 'Egresado',
            'espera' => 'Quienes firman',
            'personal' => str_starts_with((string) $ev['paso']['titulo'], 'La Coordinación') ? 'Coordinación de Estudios Avanzados' : 'Auxiliar de Estudios Avanzados',
            default => '',
        };
    }

    /** «viernes 2 de octubre de 2026» */
    public static function fechaLarga(string $iso): string
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
        if (!$f) {
            return '';
        }
        return Catalogo::DIAS[(int) $f->format('N')] . ' ' . $f->format('d') . ' de ' . Catalogo::MESES[(int) $f->format('n')] . ' de ' . $f->format('Y');
    }
}
