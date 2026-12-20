<?php
declare(strict_types=1);

namespace App\Modules\Titulacion;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use Throwable;

/** Configuración del módulo: requisitos documentales, parámetros y vista previa de los formatos (solo administración). */
final class ConfiguracionController extends TitulacionBase
{
    private function admin(): void
    {
        if (!Auth::tieneRol('admin')) {
            $this->prohibido('Configuración de titulación');
        }
        $this->privado();
    }

    // --------------------------------------------------------------------- inicio

    public function index(): void
    {
        $this->admin();
        $formatos = [];
        $uso = $this->usoDeFormatos();
        foreach (Catalogo::formatos() as $clave => $f) {
            $formatos[$clave] = $f + ['clave' => $clave, 'uso' => $uso[$clave] ?? []];
        }
        $this->vista('configuracion', [
            'titulo' => 'Titulación · Configuración',
            'formatos' => $formatos,
            'etapas' => $this->etapasDisponibles(),
            'modalidades' => Catalogo::modalidades(),
            'param' => [
                'dias' => (int) \ajuste('titulacion_dias_revision', '7'), 'revisores' => Services\RevisionProtocolo::revisoresPorProtocolo(),
                'vigencia' => (int) \ajuste('titulacion_vigencia_protocolo', '2'), 'examen' => Services\AgendaExamen::config(),
                'espacios' => (static function (): array { try { return \App\Modules\Espacios\Agenda::espacios(); } catch (\Throwable) { return []; } })(),
                'firma' => \ajuste('titulacion_firma_revisores', 'sello'), 'inhabiles' => \ajuste('titulacion_dias_inhabiles', ''),
                'gracia' => (int) \ajuste('titulacion_token_gracia', '14'), 'pki' => \App\Modules\Firmas\PadesSigner::habilitado(),
            ],
            'oficios' => array_map(static fn(string $s): array => ['formato' => Services\NumeroOficio::formato($s), 'siguiente' => Services\NumeroOficio::siguiente($s)],
                array_combine(array_keys(Services\NumeroOficio::SERIES), array_keys(Services\NumeroOficio::SERIES))),
            'bitacora' => Database::todas('SELECT b.*, u.nombre FROM tit_config_bitacora b JOIN usuarios u ON u.id = b.usuario_id ORDER BY b.id DESC LIMIT 15'),
        ]);
    }

    public function parametros(): void
    {
        $this->admin();
        $n = static fn(string $k): int => (int) ($_POST[$k] ?? 0);
        $dias = $n('dias');
        $revisores = $n('revisores');
        $gracia = $n('gracia');
        $vigencia = $n('vigencia');
        $diasMin = $n('examen_dias');
        $duracion = $n('examen_duracion');
        $prop = $n('propietarios');
        $sup = $n('suplentes');
        $activos = array_map(static fn(array $e): int => (int) $e['id'], \App\Modules\Espacios\Agenda::espacios());
        $espacios = array_values(array_intersect($activos, array_map('intval', array_filter((array) ($_POST['examen_espacios'] ?? []), 'is_scalar'))));
        if (!$espacios) {
            flash('error', 'Elige al menos un lugar para los exámenes.');
            redirigir('titulacion/configuracion#parametros');
        }
        $hIni = $this->post('examen_inicio');
        $hFin = $this->post('examen_fin');
        $firma = $this->post('firma') === 'pades' ? 'pades' : 'sello';
        $inhabiles = [];
        foreach (preg_split('/[\s,;]+/', $this->post('inhabiles'), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $f) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $f);
            if ($d && $d->format('Y-m-d') === $f) {
                $inhabiles[$f] = $f;
            }
        }
        if (strlen(implode("\n", $inhabiles)) > 250) {
            flash('error', 'Hay demasiadas fechas no laborables (máximo 25 en total). Captura solo las del periodo en curso.');
            redirigir('titulacion/configuracion#parametros');
        }
        $hora = '/^([01]\d|2[0-3]):[0-5]\d$/D';
        if ($dias < 1 || $dias > 30 || $revisores < 1 || $revisores > 9 || $gracia < 1 || $gracia > 60 || $vigencia < 1 || $vigencia > 10
            || $diasMin < 0 || $diasMin > 60 || $duracion < 30 || $duracion > 480 || $prop < 1 || $prop > 5 || $sup < 0 || $sup > 5
            || !preg_match($hora, $hIni) || !preg_match($hora, $hFin) || $hIni >= $hFin) {
            flash('error', 'Revisa los valores: plazo de 1 a 30 días hábiles, 1 a 9 revisores, gracia de 1 a 60 días, vigencia de 1 a 10 años, anticipación de 0 a 60 días hábiles, duración de 30 a 480 minutos, 1 a 5 propietarios, 0 a 5 suplentes y un horario válido.');
            redirigir('titulacion/configuracion#parametros');
        }
        ksort($inhabiles);
        foreach ([
            'titulacion_dias_revision' => [(string) $dias, 'Titulación: días hábiles que tiene cada revisor de protocolo; a partir del siguiente el semáforo pasa a rojo.'],
            'titulacion_revisores_protocolo' => [(string) $revisores, 'Titulación: número de revisores al que el responsable del comité envía cada protocolo.'],
            'titulacion_firma_revisores' => [$firma, 'Titulación: firma de las revisiones de protocolo (sello o pades).'],
            'titulacion_dias_inhabiles' => [implode("\n", $inhabiles), 'Titulación: fechas no laborables (AAAA-MM-DD, una por línea) que no cuentan como días hábiles.'],
            'titulacion_token_gracia' => [(string) $gracia, 'Titulación: días extra tras la fecha límite en que sigue vigente el enlace del correo.'],
            'titulacion_vigencia_protocolo' => [(string) $vigencia, 'Titulación: años de vigencia del protocolo aprobado; vencidos, el examen previo pide el oficio de prórroga.'],
            'titulacion_examen_dias_min' => [(string) $diasMin, 'Titulación: días hábiles mínimos entre la solicitud y la fecha del examen que elige el pasante.'],
            'titulacion_examen_hora_inicio' => [$hIni, 'Titulación: primera hora en que puede iniciar un examen.'],
            'titulacion_examen_hora_fin' => [$hFin, 'Titulación: hora a la que debe haber terminado un examen.'],
            'titulacion_examen_duracion' => [(string) $duracion, 'Titulación: minutos que se aparta el auditorio o sala para cada examen.'],
            'titulacion_examen_espacio' => [implode(',', $espacios), 'Titulación: auditorios o salas (ids del módulo Auditorios/Salas, separados por comas) donde pueden realizarse los exámenes.'],
            'titulacion_sinodales_propietarios' => [(string) $prop, 'Titulación: sinodales propietarios que propone el pasante.'],
            'titulacion_sinodales_suplentes' => [(string) $sup, 'Titulación: sinodales suplentes que propone el pasante.'],
        ] as $clave => [$valor, $desc]) {
            Database::ejecutar('INSERT INTO ajustes (clave, valor, descripcion) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$clave, $valor, $desc]);
        }
        Services\Calendario::reiniciar();
        Configuracion::bitacora(Auth::id(), 'parametros', 'Revisión: ' . $dias . ' días hábiles, ' . $revisores . ' revisores; exámenes: ' . $diasMin . ' días hábiles, ' . $hIni . '–' . $hFin . ', ' . $duracion . ' min, lugares ' . implode(',', $espacios) . ', sínodo ' . $prop . '+' . $sup);
        flash('exito', 'Parámetros guardados.');
        redirigir('titulacion/configuracion#parametros');
    }

    // --------------------------------------------------------------------- videos tutoriales

    /** Enlaces de YouTube de los videos que acompañan a los avisos (Services\VideosTutoriales). */
    public function videos(): void
    {
        $this->admin();
        $filas = [];
        foreach (Services\VideosTutoriales::catalogo() as $clave => [$actor, $titulo]) {
            $filas[$actor][$clave] = ['titulo' => $titulo, 'url' => \ajuste('tutorial_video_' . $clave, '')];
        }
        $this->vista('configuracion_videos', ['titulo' => 'Titulación · Videos tutoriales', 'filas' => $filas]);
    }

    public function guardarVideos(): void
    {
        $this->admin();
        $catalogo = Services\VideosTutoriales::catalogo();
        $enviados = is_array($_POST['video'] ?? null) ? $_POST['video'] : [];
        $malas = [];
        $cambios = 0;
        foreach ($catalogo as $clave => [$actor, $titulo]) {
            $url = trim((string) ($enviados[$clave] ?? ''));
            if ($url !== '' && !Services\VideosTutoriales::valida($url)) {
                $malas[] = $titulo . ' (' . $actor . ')';
                continue;
            }
            if ($url !== \ajuste('tutorial_video_' . $clave, '')) {
                Services\VideosTutoriales::guardar($clave, $url, $actor . ' · ' . $titulo);
                $cambios++;
            }
        }
        if ($cambios > 0) {
            Configuracion::bitacora(Auth::id(), 'parametros', 'Videos tutoriales: ' . $cambios . ' enlace(s) actualizado(s).');
        }
        if ($malas) {
            flash('error', 'Estos enlaces no son de YouTube (https://www.youtube.com/… o https://youtu.be/…) y no se guardaron: ' . implode('; ', $malas) . '.');
        } else {
            flash('exito', $cambios > 0 ? 'Enlaces guardados.' : 'No hubo cambios.');
        }
        redirigir('titulacion/configuracion/videos');
    }

    /** Formato del número de oficio de cada serie y el siguiente número del año en curso. */
    public function oficios(): void
    {
        $this->admin();
        $anio = (int) date('Y');
        $cambios = [];
        foreach (array_keys(Services\NumeroOficio::SERIES) as $serie) {
            $formato = trim($this->post('formato_' . $serie));
            $siguiente = (int) ($_POST['siguiente_' . $serie] ?? 0);
            if (!str_contains($formato, '{n}') || mb_strlen($formato) > 40 || $siguiente < 1 || $siguiente > 99999) {
                flash('error', 'Cada formato debe incluir {n} (y puede incluir {AAAA}), y el siguiente número debe ser mayor que cero.');
                redirigir('titulacion/configuracion#oficios');
            }
            $usado = (int) Database::valor('SELECT MAX(numero) FROM tit_oficios WHERE serie = ? AND anio = ?', [$serie, $anio]);
            if ($siguiente !== Services\NumeroOficio::siguiente($serie, $anio) && $siguiente <= $usado) {
                flash('error', 'El ' . $siguiente . ' ya se usó en la serie ' . Services\NumeroOficio::SERIES[$serie] . ' este año; el siguiente debe ser mayor que ' . $usado . '.');
                redirigir('titulacion/configuracion#oficios');
            }
            $cambios[$serie] = [$formato, $siguiente];
        }
        foreach ($cambios as $serie => [$formato, $siguiente]) {
            Database::ejecutar('INSERT INTO ajustes (clave, valor, descripcion) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)',
                ['titulacion_oficio_formato_' . $serie, $formato, 'Titulación: número de oficio de la serie ' . Services\NumeroOficio::SERIES[$serie] . ' ({n} consecutivo, {AAAA} año).']);
            if ($siguiente !== Services\NumeroOficio::siguiente($serie, $anio)) {
                Services\NumeroOficio::fijarUltimo($serie, $anio, $siguiente - 1);
            }
        }
        Configuracion::bitacora(Auth::id(), 'parametros', 'Numeración de oficios: ' . implode('; ', array_map(static fn(string $s): string => Services\NumeroOficio::texto($s, Services\NumeroOficio::siguiente($s), $anio), array_keys(Services\NumeroOficio::SERIES))));
        flash('exito', 'Numeración de oficios guardada.');
        redirigir('titulacion/configuracion#oficios');
    }

    /** @return array<string,string> clave de etapa => título (la primera definición). */
    private function etapasDisponibles(): array
    {
        $r = [];
        foreach (array_keys(Catalogo::modalidades()) as $m) {
            foreach (Catalogo::etapasBase($m) as $e) {
                if ($e['tipo'] !== 'personal') {
                    $r[$e['clave']] ??= $e['titulo'];
                }
            }
        }
        return $r;
    }

    /** @return array<string,array<int,string>> formato => nombres de opciones donde se usa */
    private function usoDeFormatos(): array
    {
        $uso = [];
        foreach (Catalogo::modalidades() as $m => $def) {
            foreach (Catalogo::etapas($m, isset($def['variantes']) ? array_key_first($def['variantes']) : null) as $e) {
                $usados = $e['formatos'] ?? [];
                foreach ($e['documentos'] ?? [] as $d) {
                    if (!empty($d['formato'])) {
                        $usados[] = $d['formato'];
                    }
                }
                foreach (array_unique($usados) as $f) {
                    $uso[$f][$def['nombre']] = $def['nombre'];
                }
            }
        }
        // EGEL tiene un formato por convocatoria.
        foreach (['egel_50', 'egel_nacional'] as $f) {
            $uso[$f]['Examen General de Egreso (EGEL)'] = 'Examen General de Egreso (EGEL)';
        }
        return array_map('array_values', $uso);
    }

    // ------------------------------------------------------------------ documentos

    /** Documentos del ámbito con su definición base (sin configuración), para mostrar y guardar. */
    private function documentosDelAmbito(string $ambito): array
    {
        $lista = [];
        $modalidades = $ambito === '*' ? array_keys(Catalogo::modalidades()) : [$ambito];
        foreach ($modalidades as $m) {
            foreach (Catalogo::etapasBase($m) as $e) {
                foreach ($e['documentos'] ?? [] as $d) {
                    $lista[$d['clave']] ??= ['etapa' => $e['clave'], 'etapa_titulo' => $e['titulo'], 'base' => $d, 'en' => [], 'extra' => null];
                    $lista[$d['clave']]['en'][] = Catalogo::modalidad($m)['nombre'];
                }
            }
        }
        foreach (Configuracion::todosLosExtras() as $x) {
            if ($x['modalidad'] !== $ambito && !($x['modalidad'] === '*' && $ambito !== '*')) {
                continue;
            }
            $base = ['clave' => $x['clave'], 'nombre' => $x['nombre'], 'nota' => (string) $x['nota'], 'condicion' => $x['condicion'] ?: null,
                'formato' => $x['formato'] ?: null, 'activo' => true, 'fisico' => (int) $x['solo_fisico'] === 1, 'cotejo' => false, 'firma_cotejo' => 'sello'];
            $lista[$x['clave']] = ['etapa' => $x['etapa'], 'etapa_titulo' => $this->etapasDisponibles()[$x['etapa']] ?? $x['etapa'], 'base' => $base,
                'en' => [$x['modalidad'] === '*' ? 'Todas las opciones' : (Catalogo::modalidad($x['modalidad'])['nombre'] ?? $x['modalidad'])],
                'extra' => (int) $x['id'], 'solo_fisico' => (int) $x['solo_fisico'] === 1];
        }
        return $lista;
    }

    public function documentos(): void
    {
        $this->admin();
        $ambito = (string) ($_GET['modalidad'] ?? '*');
        if ($ambito !== '*' && Catalogo::modalidad($ambito) === null) {
            $ambito = '*';
        }
        $filas = [];
        foreach ($this->documentosDelAmbito($ambito) as $clave => $x) {
            $x['actual'] = Configuracion::documento($x['base'], $ambito);
            $filas[$x['etapa_titulo']][$clave] = $x;
        }
        $formatos = array_filter(Catalogo::formatos(), static fn(array $f): bool => $f['tipo'] === 'pdf' && $f['activo']);
        $this->vista('configuracion_documentos', [
            'titulo' => 'Titulación · Requisitos documentales',
            'ambito' => $ambito,
            'modalidades' => Catalogo::modalidades(),
            'filas' => $filas,
            'etapas' => $this->etapasDisponibles(),
            'formatos' => $formatos,
            'pki' => \App\Modules\Firmas\PadesSigner::habilitado(),
        ]);
    }

    public function guardarDocumentos(): void
    {
        $this->admin();
        $ambito = $this->post('modalidad', '*');
        if ($ambito !== '*' && Catalogo::modalidad($ambito) === null) {
            $this->noEncontrado();
        }
        $entrada = is_array($_POST['d'] ?? null) ? $_POST['d'] : [];
        $cambios = 0;
        foreach ($this->documentosDelAmbito($ambito) as $clave => $x) {
            $f = $entrada[$clave] ?? null;
            if (!is_array($f) || !isset($f['_'])) {
                continue;
            }
            $firma = ($f['firma_cotejo'] ?? 'sello') === 'pades' ? 'pades' : 'sello';
            Configuracion::guardarDocumento($ambito, $clave, [
                'activo' => !empty($f['activo']), 'fisico' => !empty($f['fisico']) || !empty($f['cotejo']),
                'cotejo' => !empty($f['cotejo']), 'firma_cotejo' => $firma,
                'nombre' => mb_substr((string) ($f['nombre'] ?? ''), 0, 250), 'nota' => mb_substr((string) ($f['nota'] ?? ''), 0, 500),
            ], $x['base'], Auth::id());
            $cambios++;
        }
        Configuracion::bitacora(Auth::id(), 'documentos', 'Requisitos guardados para ' . ($ambito === '*' ? 'todas las opciones' : $ambito) . ' (' . $cambios . ' documentos revisados)');
        Audit::record('titulacion::config', 'correcto', 'Documentos ' . $ambito);
        flash('exito', 'Requisitos documentales actualizados. Aplican desde ya a todos los trámites.');
        redirigir('titulacion/configuracion/documentos?modalidad=' . rawurlencode($ambito));
    }

    public function nuevoDocumento(): void
    {
        $this->admin();
        $ambito = $this->post('modalidad', '*');
        $etapa = $this->post('etapa');
        $nombre = mb_substr($this->post('nombre'), 0, 250);
        if (($ambito !== '*' && Catalogo::modalidad($ambito) === null) || !isset($this->etapasDisponibles()[$etapa]) || mb_strlen($nombre) < 3) {
            flash('error', 'Indica la etapa y un nombre de al menos 3 caracteres.');
            redirigir('titulacion/configuracion/documentos?modalidad=' . rawurlencode($ambito));
        }
        $formato = $this->post('formato');
        if ($formato !== '' && !isset(Catalogo::formatos()[$formato])) {
            $formato = '';
        }
        $slug = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT', $nombre))) ?? '', '_');
        $clave = 'x_' . substr($slug, 0, 30) . '_' . bin2hex(random_bytes(2));
        $soloFisico = $this->post('solo_fisico') === '1' ? 1 : 0;
        $id = Database::ejecutar(
            'INSERT INTO tit_docs_extra (modalidad, etapa, clave, nombre, nota, condicion, formato, solo_fisico, creado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$ambito, $etapa, $clave, $nombre, mb_substr($this->post('nota'), 0, 500) ?: null, mb_substr($this->post('condicion'), 0, 300) ?: null, $formato ?: null, $soloFisico, Auth::id()]
        );
        Configuracion::reiniciar();
        Configuracion::bitacora(Auth::id(), 'documento_nuevo', 'Documento añadido: ' . $nombre . ' (' . ($ambito === '*' ? 'todas' : $ambito) . ', etapa ' . $etapa . ')');
        flash('exito', 'Documento añadido. Ajusta abajo si requiere entrega física o cotejo.');
        redirigir('titulacion/configuracion/documentos?modalidad=' . rawurlencode($ambito) . '#fila-' . $id);
    }

    public function eliminarDocumento(string $id): void
    {
        $this->admin();
        $x = ctype_digit($id) ? Database::una('SELECT * FROM tit_docs_extra WHERE id = ?', [(int) $id]) : null;
        if ($x === null) {
            $this->noEncontrado();
        }
        Database::ejecutar('DELETE FROM tit_docs_cfg WHERE clave = ?', [$x['clave']]);
        Database::ejecutar('DELETE FROM tit_docs_extra WHERE id = ?', [(int) $id]);
        Configuracion::reiniciar();
        Configuracion::bitacora(Auth::id(), 'documento_eliminado', 'Documento eliminado: ' . $x['nombre']);
        flash('exito', 'Documento eliminado de la configuración. Los archivos ya subidos por pasantes se conservan en sus expedientes.');
        redirigir('titulacion/configuracion/documentos?modalidad=' . rawurlencode((string) $x['modalidad']));
    }

    // -------------------------------------------------------------------- formatos

    // ------------------------------------------------------------------ formatos

    /** Vista previa de un formato con datos de ejemplo (la plataforma los genera; no hay plantillas que editar). */
    public function muestra(string $clave): void
    {
        $this->admin();
        if (!isset(Services\FormatosOficiales::generadores()[$clave]) && $clave !== 'protocolo') {
            $this->noEncontrado();
        }
        $modalidad = in_array($clave, ['aprovechamiento', 'creditos'], true) ? $clave : (str_starts_with($clave, 'egel') ? 'egel' : 'tesis');
        $t = [
            'id' => 0, 'folio' => 'TIT-' . date('Y') . '-00000', 'modalidad' => $modalidad, 'variante' => null, 'tipo' => $modalidad === 'tesis' ? 'con_trabajo' : 'sin_trabajo',
            'titulo' => 'Diseño e implementación de un sistema para la validación en línea de trámites de titulación', 'alumno_id' => 0,
            'datos' => [
                'datos' => ['nombre' => 'María José Hernández Peña', 'cuenta' => '1912345', 'carrera' => 'computacion', 'sistema' => 'fi', 'anio_ingreso' => '2019', 'anio_egreso' => '2024',
                    'telefono' => '722 123 4567', 'correo_inst' => 'mjhernandezp@alumno.uaemex.mx', 'correo_pers' => 'maria@example.com', 'ocupacion' => 'Desarrolladora', 'acentos' => 'Sí'],
                'protocolo' => ['asesor' => 'Juan Pérez Gómez', 'asesor_grado' => 'Dr.', 'asesor_genero' => 'masculino'],
                'solicitud' => ['vez' => 'primera'], 'art5' => ['motivos' => 'Motivos de ejemplo.'],
            ],
        ];
        $extra = ['fecha_voto' => date('Y-m-d'), 'fecha_observaciones' => date('Y-m-d'), 'firmantes' => [['rol' => 'asesor', 'nombre' => 'Dr. Juan Pérez Gómez'], ['rol' => 'revisor_1', 'nombre' => 'Dra. Ana López'], ['rol' => 'revisor_2', 'nombre' => 'M. en C. Luis Ruiz']],
            'nombre' => 'María José Hernández Peña', 'cuenta' => '1912345', 'titulo' => $t['titulo'], 'modalidad_nombre' => 'Tesis', 'revision' => '1', 'dictamen' => 'aprobado', 'requiere_coord' => 'no', 'observaciones' => 'Observaciones de ejemplo.', 'firmante' => 'RESPONSABLE DEL COMITÉ'];
        try {
            [$bytes] = $clave === 'protocolo' ? [''] : Services\FormatosOficiales::generar($clave, $t, $extra);
        } catch (Throwable $e) {
            error_log('Titulación: vista previa de ' . $clave . ': ' . $e->getMessage());
            $this->noEncontrado();
        }
        $this->privado();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="muestra_' . $clave . '.pdf"');
        echo $bytes;
        exit;
    }
}
