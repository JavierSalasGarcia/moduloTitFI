<?php
declare(strict_types=1);

namespace App\Modules\Titulacion;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\AccessControl;
use App\Modules\Titulacion\Services\Abandono;
use App\Modules\Titulacion\Services\DocumentosGenerados;
use App\Modules\Titulacion\Services\FirmasExternas;
use App\Modules\Titulacion\Services\Jurado;
use App\Modules\Titulacion\Services\Formatos;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Entradas «Licenciatura» y «Posgrado» y el asistente paso a paso del pasante. */
final class TramiteController extends TitulacionBase
{
    // ------------------------------------------------------------------ entradas

    /** La entrada de Titulación es ahora la página de tarjetas del menú (`seccion/titulacion`, módulo Portal). */
    public function inicio(): void
    {
        $this->privado();
        // Las cuentas de egresado solo alcanzan rutas de Titulación: van directo a sus pendientes.
        redirigir(!empty(Auth::usuario()['egresado_externo']) ? 'titulacion/pendientes' : 'seccion/titulacion');
    }

    public function licenciatura(): void
    {
        $this->privado();
        if (!TitulacionAccess::veLicenciatura()) {
            redirigir('titulacion/posgrado');
        }
        $this->exigirOpciones();
        $mis = Auth::tieneRol('alumno', 'admin') ? TitulacionRepository::delAlumno(Auth::id()) : [];
        foreach ($mis as &$t) {
            $t['datos'] = json_decode((string) $t['datos'], true) ?: [];
            [$flujo] = $this->evaluar($t);
            $t['avance'] = array_sum(array_map(static fn(array $e): int => $e['situacion'] === 'completa' ? 1 : 0, $flujo['etapas']));
            $t['total'] = count($flujo['etapas']);
            $t['paso'] = $flujo['etapas'] ? ($flujo['completo'] ? null : (array_values(array_filter($flujo['etapas'], static fn(array $e): bool => $e['situacion'] === 'actual'))[0] ?? null)) : null;
        }
        unset($t);
        $this->vista('licenciatura', [
            'titulo' => 'Titulación · Licenciatura',
            'modalidades' => Catalogo::modalidades(),
            'mis' => $mis,
            'puedeIniciar' => TitulacionAccess::puedeIniciar(),
            'esPersonal' => TitulacionAccess::esPersonal(),
        ]);
    }

    /** El trámite de posgrado vive ahora en su propio módulo (`posgrado`). */
    public function posgrado(): void
    {
        $this->privado();
        redirigir('posgrado');
    }

    /** El alumnado ve las opciones desde 7.º semestre (o con estudios concluidos); se comprueba aquí, no solo en el menú. */
    private function exigirOpciones(): void
    {
        if (TitulacionAccess::veOpciones()) {
            return;
        }
        Audit::record('titulacion::acceso', 'denegado', 'Opciones antes de ' . TitulacionAccess::SEMESTRE_MINIMO . '.º semestre');
        flash('alerta', 'Titulación de licenciatura se habilita desde ' . TitulacionAccess::SEMESTRE_MINIMO . '.° semestre. Si ya lo cursas, actualiza tu carrera y semestre.');
        redirigir('perfil/completar');
    }

    public function modalidad(string $clave): void
    {
        $this->privado();
        $this->exigirOpciones();
        $m = Catalogo::modalidad($clave);
        if ($m === null) {
            $this->noEncontrado();
        }
        $abierto = TitulacionAccess::puedeIniciar() ? $this->tramiteAbierto() : null;
        $this->vista('modalidad', [
            'titulo' => $m['nombre'],
            'clave' => $clave,
            'm' => $m,
            'etapas' => Catalogo::etapas($clave, isset($m['variantes']) ? array_key_first($m['variantes']) : null),
            'abierto' => $abierto,
            'puedeIniciar' => TitulacionAccess::puedeIniciar(),
            'costos' => Catalogo::COSTOS,
        ]);
    }

    private function tramiteAbierto(): ?array
    {
        return Database::una(
            "SELECT id, folio, modalidad FROM tit_tramites WHERE alumno_id = ? AND nivel = 'licenciatura' AND estado = 'abierto' LIMIT 1",
            [Auth::id()]
        );
    }

    public function crear(string $clave): void
    {
        $m = Catalogo::modalidad($clave);
        if ($m === null || !TitulacionAccess::puedeIniciar()) {
            $this->noEncontrado();
        }
        $variante = null;
        if (isset($m['variantes'])) {
            $variante = $this->post('variante');
            if (!array_key_exists($variante, $m['variantes'])) {
                flash('error', 'Elige la convocatoria del EGEL.');
                redirigir('titulacion/licenciatura/modalidad/' . $clave);
            }
        }
        if ($this->post('acepto') !== '1') {
            flash('error', 'Confirma que leíste el aviso de privacidad para continuar.');
            redirigir('titulacion/licenciatura/modalidad/' . $clave);
        }
        // Solo una modalidad activa a la vez: la que hay se borra o queda en pausa, y eso se confirma antes.
        $activos = Abandono::activos(Auth::id());
        if ($activos) {
            $cambio = 'titulacion/licenciatura/modalidad/' . $clave . '/cambio' . ($variante !== null ? '?variante=' . rawurlencode($variante) : '');
            if ($this->post('confirmo') !== '1') {
                redirigir($cambio);
            }
            $this->dejarActivos($activos, $cambio, 'para iniciar «' . $m['nombre'] . '»');
        } elseif ($this->post('confirmo_inicio') !== '1') {
            // Nada se crea sin una confirmación expresa.
            $this->privado();
            $this->vista('confirmar_inicio', [
                'titulo' => 'Confirmar inicio del trámite', 'clave' => $clave, 'm' => $m, 'variante' => $variante,
                'carrera' => (string) (Auth::usuario()['programa'] ?? ''),
            ]);
            return;
        }
        $u = Auth::usuario();
        $inicial = ['datos' => [
            'nombre' => \App\Core\Persona::separarGrado((string) ($u['nombre'] ?? ''))[1],   // el grado nunca va en el nombre
            'correo_inst' => (string) ($u['email'] ?? ''),
            'carrera' => Catalogo::carreraPorSiglas($u['programa_siglas'] ?? null),
            'sistema' => 'fi',
            'plan' => Catalogo::planDelPadron((int) Auth::id()),   // del padrón de SICDE, si su cuenta está validada
        ]];
        if ($inicial['datos']['plan'] !== '') {
            $inicial['datos']['carrera'] = Catalogo::carreraDePlan($inicial['datos']['plan']);
        }
        $id = TitulacionRepository::crear(Auth::id(), $m['tipo'], $clave, $variante, $inicial);
        TitulacionRepository::evento($id, Auth::id(), 'creacion', 'Trámite iniciado: ' . $m['nombre']);
        Audit::record('titulacion::crear', 'correcto', 'Trámite ' . $id);
        flash('exito', ($activos ? $this->resumenDejados() . ' ' : '') . 'Trámite iniciado. Empieza capturando tus datos.');
        redirigir('titulacion/licenciatura/tramite/' . $id);
    }

    // ------------------------------------------------------------------ asistente

    public function ver(string $id): void
    {
        $this->privado();
        $t = $this->tramite($id);
        if (Flujo::tieneCoasesor($t) && Services\Coasesoria::solicitud((int) $t['id']) !== null) {
            Services\Coasesoria::sincronizar((int) $t['id']);   // respaldo: lo que pasó en los Consejos se refleja al abrirlo
            $t = $this->tramite($id);
        }
        [$flujo, $docs] = $this->evaluar($t);
        $claves = array_column($flujo['etapas'], 'clave');
        $pedida = (string) ($_GET['etapa'] ?? '');
        $seleccion = in_array($pedida, $claves, true) ? $pedida : ($flujo['actual'] ?? end($claves));
        $etapa = $flujo['etapas'][array_search($seleccion, $claves, true)];
        $esDueno = TitulacionAccess::esDueno($t);
        $rolAsesoria = $esDueno ? null : Services\Asesorias::rol($t);
        $formatos = [];
        foreach ($etapa['formatos'] ?? [] as $f) {
            $formatos[$f] = ['def' => Catalogo::formatos()[$f], 'impedimento' => Formatos::impedimento($f, $t)];
        }
        foreach ($etapa['documentos'] ?? [] as $d) {
            if (!empty($d['formato']) && !isset($formatos[$d['formato']]) && isset(Catalogo::formatos()[$d['formato']])) {
                $formatos[$d['formato']] = ['def' => Catalogo::formatos()[$d['formato']], 'impedimento' => Formatos::impedimento($d['formato'], $t)];
            }
        }
        $this->vista('tramite', [
            'pasos' => Services\Ruta::pasos($t, $flujo, $docs),
            'adicionales' => Catalogo::formatosAdicionales((string) $t['tipo'], (string) ($t['modalidad'] ?? '')),
            'linea' => $etapa['clave'] === 'protocolo' ? $this->lineaRevision($t) : null,
            'recepcionCerrada' => $etapa['clave'] === 'protocolo' && !Catalogo::recibeProtocolos() && !RevisionRepository::rondasDeTramite((int) $t['id']),
            'protocoloEnRevision' => (($ab = RevisionRepository::rondaAbierta((int) $t['id'])) !== null && $ab['estado'] !== 'recibida'),
            'titulo' => 'Trámite ' . $t['folio'],
            't' => $t,
            'modalidad' => Catalogo::modalidad((string) $t['modalidad']),
            'flujo' => $flujo,
            'docs' => $docs,
            'etapa' => $etapa,
            'formatos' => $formatos,
            'esDueno' => $esDueno,
            'puedeEditar' => TitulacionAccess::puedeEditar($t),
            'puedeCapturar' => TitulacionAccess::puedeCapturar($t),
            'rolAsesoria' => $rolAsesoria,
            'esPersonal' => TitulacionAccess::esPersonal(),
            // La asesoría ve lo mismo que el pasante: nunca quién revisó el protocolo (doble ciego).
            'eventos' => TitulacionRepository::eventos((int) $t['id'], !TitulacionAccess::esPersonal()),
            'blanco' => Catalogo::archivosBlanco(),
            // ¿Se puede borrar o solo dejar en pausa? (solo para el dueño de un trámite activo)
            'dejar' => $esDueno && $t['estado'] === 'abierto' ? (Abandono::huboIntervencion($t) === [] ? 'borrar' : 'abandonar') : null,
        ]);
    }

    /**
     * Línea de tiempo de la revisión del protocolo (el pasante nunca ve quiénes revisan: solo «Revisor N»).
     *
     * @return array{pasos: array<int,array{texto:string,clase:string}>, ronda: ?array}|null
     */
    private function lineaRevision(array $t): ?array
    {
        $rondas = RevisionRepository::rondasDeTramite((int) $t['id']);
        $r = $rondas[0] ?? null;
        $carrera = $r ? (Catalogo::carreras()[$r['carrera']]['siglas'][0] ?? '') : '';
        $orden = ['recibida' => 1, 'en_comision' => 1, 'en_evaluacion' => 2, 'por_dictaminar' => 2, 'dictaminada' => 3, 'cancelada' => 0];
        $n = $r ? ($orden[$r['estado']] ?? 0) : -1;
        $firmadas = '';
        if ($r && in_array($r['estado'], ['en_evaluacion', 'por_dictaminar'], true)) {
            $asig = array_filter(RevisionRepository::asignaciones((int) $r['id']), static fn(array $a): bool => $a['estado'] !== 'cancelada');
            $firmadas = ' (' . count(array_filter($asig, static fn(array $a): bool => $a['estado'] === 'firmada')) . ' de ' . count($asig) . ' revisiones listas)';
        }
        $marca = static fn(int $paso): string => $n > $paso ? 'hecho' : ($n === $paso ? 'ahora' : '');
        $pasos = [
            ['texto' => 'Envía tu protocolo firmado por tu asesor', 'clase' => $n >= 0 ? 'hecho' : 'ahora'],
            ['texto' => 'Con el responsable del comité' . ($carrera ? ' de ' . $carrera : ''), 'clase' => $n < 0 ? '' : $marca(1)],
            ['texto' => 'En revisión' . $firmadas, 'clase' => $n < 0 ? '' : $marca(2)],
        ];
        $fin = ['texto' => 'Resultado', 'clase' => ''];
        if ($r && $r['estado'] === 'dictaminada') {
            $fin = $r['dictamen'] === 'aprobado' ? ['texto' => 'Protocolo aprobado', 'clase' => 'hecho'] : ['texto' => 'Con observaciones: corrige y vuelve a enviarlo', 'clase' => 'mal'];
        }
        $pasos[] = $fin;
        return ['pasos' => $pasos, 'ronda' => $r && $r['estado'] === 'dictaminada' ? $r : null, 'numero' => $r ? (int) $r['numero'] : 0];
    }

    public function dictamen(string $id, string $ronda): void
    {
        $t = $this->tramite($id);
        $r = ctype_digit($ronda) ? RevisionRepository::ronda((int) $ronda) : null;
        if ($r === null || (int) $r['tramite_id'] !== (int) $t['id'] || $r['estado'] !== 'dictaminada' || empty($r['dictamen_ruta'])) {
            $this->noEncontrado();
        }
        Audit::record('titulacion::dictamen_descarga', 'atendido', 'Ronda ' . (int) $r['id']);
        $this->enviarArchivo((string) $r['dictamen_ruta'], $t['folio'] . '_dictamen_protocolo.pdf', true);
    }

    public function capturar(string $id, string $etapaClave): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::puedeCapturar($t)) {
            $this->prohibido('Edición de trámite ajeno o cerrado');
        }
        // La asesoría ayuda a llenar, pero los nombres y correos de la asesoría los registra el pasante (o el personal).
        $fijarAsesoria = !TitulacionAccess::esDueno($t) && !TitulacionAccess::esPersonal();
        [$flujo] = $this->evaluar($t);
        $etapa = $this->actual($flujo, $etapaClave, (int) $t['id'], true);
        $entrada = $_POST['c'] ?? [];
        $entrada = is_array($entrada) ? $entrada : [];
        $datos = $t['datos'];
        $guardado = $datos[$etapaClave] ?? [];
        $errores = [];
        foreach ($etapa['campos'] ?? [] as $campo) {
            $k = $campo['k'];
            if ($fijarAsesoria && Services\Asesorias::campoDeAsesoria($campo)) {
                $guardado[$k] = $guardado[$k] ?? '';
                continue;
            }
            if ($campo['tipo'] === 'cronograma') {
                $valor = $this->leerCronograma();
            } else {
                $bruto = $entrada[$k] ?? '';
                $valor = is_string($bruto) ? trim(preg_replace('/\r\n?/', "\n", $bruto) ?? '') : '';
                if ($campo['tipo'] !== 'area') {
                    $valor = preg_replace('/\s+/u', ' ', $valor) ?? '';
                }
                if (isset($campo['max'])) {
                    $valor = mb_substr($valor, 0, (int) $campo['max']);
                }
                if ($campo['tipo'] === 'select' && !array_key_exists($valor, $campo['opciones'] ?? [])) {
                    $valor = '';
                }
            }
            $error = Flujo::errorCampo($campo, $valor);
            if ($error !== null) {
                $errores[] = $error;
            }
            $guardado[$k] = $valor;
        }
        if ($etapaClave === 'datos') {
            // Solo se atiende a la Facultad de Ingeniería, y el plan debe ser uno del catálogo de la licenciatura elegida.
            $guardado['sistema'] = 'fi';
            $guardado['incorporada'] = '';
            if (($guardado['plan'] ?? '') !== '' && Catalogo::carreraDePlan((string) $guardado['plan']) !== ($guardado['carrera'] ?? '')) {
                $errores[] = 'El plan de estudios no corresponde a la licenciatura elegida.';
                $guardado['plan'] = '';
            }
        }
        $datos[$etapaClave] = $guardado;
        $titulo = null;
        foreach ($etapa['campos'] ?? [] as $campo) {
            if (!empty($campo['tema']) || ($etapaClave === 'revision' && $campo['k'] === 'titulo')) {
                $titulo = (string) ($guardado[$campo['k']] ?? '');
            }
        }
        TitulacionRepository::guardarDatos((int) $t['id'], $datos, $titulo !== null && $titulo !== '' ? $titulo : null);
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'captura', 'Datos guardados en «' . $etapa['titulo'] . '»');
        $this->sincronizar((int) $t['id']);
        if ($errores) {
            flash('error', 'Guardamos tu avance, pero falta corregir: ' . implode(' ', array_slice($errores, 0, 3)));
        } else {
            flash('exito', 'Datos guardados.');
        }
        redirigir('titulacion/licenciatura/tramite/' . $t['id'] . '?etapa=' . $etapaClave);
    }

    /** @return array<int,array{a:string,b:array<int,int>}> */
    private function leerCronograma(): array
    {
        $actividades = $_POST['crono_a'] ?? [];
        $meses = $_POST['crono_b'] ?? [];
        $filas = [];
        if (!is_array($actividades)) {
            return [];
        }
        foreach (array_slice(array_values($actividades), 0, 8, true) as $i => $a) {
            $a = is_string($a) ? trim(preg_replace('/\s+/u', ' ', $a) ?? '') : '';
            if ($a === '') {
                continue;
            }
            $b = [];
            foreach ((array) ($meses[$i] ?? []) as $m) {
                $m = (int) $m;
                if ($m >= 1 && $m <= 12) {
                    $b[$m] = $m;
                }
            }
            sort($b);
            $filas[] = ['a' => mb_substr($a, 0, 120), 'b' => array_values($b)];
        }
        return $filas;
    }

    public function formato(string $id, string $formato): void
    {
        $t = $this->tramite($id);
        if (!isset(Catalogo::formatos()[$formato])) {
            $this->noEncontrado();
        }
        try {
            [$bytes, $nombre, $mime] = Formatos::generar($formato, $t);
        } catch (Throwable $e) {
            if (!$e instanceof \RuntimeException) {
                error_log('Titulación: no se pudo generar ' . $formato . ': ' . $e->getMessage());
            }
            flash('error', $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo generar el formato. Intenta de nuevo.');
            redirigir('titulacion/licenciatura/tramite/' . $t['id']);
        }
        // Se guarda lo descargado para que el QR del formato impreso se pueda verificar.
        DocumentosGenerados::guardar($t, 'descarga_' . $formato, $bytes, $formato);
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'formato', 'Formato generado: ' . Catalogo::formatos()[$formato]['nombre'], false);
        $this->enviarBytes($bytes, $nombre, $mime);
    }

    public function art5(string $id): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::puedeEditar($t)) {
            $this->prohibido('Edición de trámite ajeno o cerrado');
        }
        $motivos = trim((string) ($_POST['motivos'] ?? ''));
        if (mb_strlen($motivos) < 20 || mb_strlen($motivos) > 900) {
            flash('error', 'Explica tus motivos con entre 20 y 900 caracteres.');
            redirigir('titulacion/licenciatura/tramite/' . $t['id'] . '#art5');
        }
        $datos = $t['datos'];
        $datos['art5']['motivos'] = $motivos;
        TitulacionRepository::guardarDatos((int) $t['id'], $datos);
        flash('exito', 'Motivos guardados. Ya puedes descargar la solicitud del Art. 5.');
        redirigir('titulacion/licenciatura/tramite/' . $t['id'] . '#art5');
    }

    // ----------------------------------------------------------------- documentos

    public function subir(string $id, string $etapaClave, string $docClave): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::puedeCapturar($t)) {
            $this->prohibido('Subida a trámite ajeno o cerrado');
        }
        $volver = 'titulacion/licenciatura/tramite/' . $t['id'] . '?etapa=' . $etapaClave;
        [$flujo, $docs] = $this->evaluar($t);
        // Los PDF se pueden ir subiendo en cualquier orden y etapa; el protocolo, que abre revisión de la comisión, solo en la suya.
        $esProtocolo = $etapaClave === 'protocolo' && $docClave === 'protocolo_firmado';
        $porClave = array_column($flujo['etapas'], null, 'clave');
        $etapa = $esProtocolo ? $this->actual($flujo, $etapaClave, (int) $t['id']) : ($porClave[$etapaClave] ?? null);
        $def = $etapa ? Catalogo::documentoDeEtapa($etapa, $docClave) : null;
        if ($def === null || $def['origen'] !== 'alumno' || !empty($def['generado'])) {
            $this->noEncontrado();
        }
        if (!$esProtocolo && ($def['validacion'] ?? '') === 'comision' && $etapa['situacion'] !== 'actual') {
            $this->noEncontrado();
        }
        if ($this->post('volver') === 'checklist') {
            $volver = 'titulacion/licenciatura/tramite/' . $t['id'] . '#checklist';
        }
        $actual = $docs[$etapaClave . '|' . $docClave] ?? null;
        if ($actual && $actual['estado'] === 'aprobado') {
            flash('error', 'Ese documento ya fue validado.');
            redirigir($volver);
        }
        if ($esProtocolo) {
            $abierta = RevisionRepository::rondaAbierta((int) $t['id']);
            if ($abierta && $abierta['estado'] !== 'recibida') {
                flash('error', 'Tu protocolo ya está en revisión de la comisión; no puedes reemplazarlo hasta recibir el dictamen.');
                redirigir($volver);
            }
            // Periodo de recepción de protocolos (7 de enero a 20 de noviembre): aplica al primer envío; las correcciones
            // que pide el comité se reciben en cualquier momento.
            if (!Catalogo::recibeProtocolos() && !RevisionRepository::rondasDeTramite((int) $t['id'])) {
                flash('error', Catalogo::avisoRecepcionProtocolos());
                redirigir($volver);
            }
        }
        $maxMb = max(1, (int) \ajuste('titulacion_max_mb', '5'));
        if (!empty($_FILES['archivo']) && (int) ($_FILES['archivo']['size'] ?? 0) > $maxMb * 1048576) {
            flash('error', 'El PDF excede ' . $maxMb . ' MB. Escanéalo con menor resolución o comprímelo antes de subirlo.');
            redirigir($volver);
        }
        try {
            $ruta = guardar_archivo('archivo', 'titulacion/' . (int) $t['id'], ['pdf']);
        } catch (InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir($volver);
        } catch (Throwable $e) {
            error_log('Titulación: error al guardar archivo: ' . $e->getMessage());
            flash('error', 'No se pudo guardar el archivo. Intenta de nuevo.');
            redirigir($volver);
        }
        if ($ruta === null) {
            flash('error', 'Selecciona un archivo PDF.');
            redirigir($volver);
        }
        // ID del proceso en la esquina inferior derecha de cada página (control y auditoría).
        Services\FolioPdf::estampar(rtrim((string) \App\Core\App::config('archivos.storage'), '/\\') . '/' . $ruta, (string) $t['folio']);
        $nombre = (string) ($_FILES['archivo']['name'] ?? 'documento.pdf');
        // El protocolo y lo que dictamina la comisión salen de inmediato; lo demás espera a «Enviar a validación».
        $directo = $esProtocolo || ($def['validacion'] ?? '') === 'comision';
        $docId = TitulacionRepository::registrarDocumento((int) $t['id'], $etapaClave, $docClave, 'alumno', $directo ? 'en_revision' : 'borrador', $ruta, mb_substr($nombre, 0, 255), Auth::id());
        if ($esProtocolo) {
            try {
                Services\RevisionProtocolo::nuevaRonda($t, $docId);
            } catch (Throwable $e) {
                error_log('Titulación: no se pudo abrir la revisión del protocolo: ' . $e->getMessage());
            }
        }
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'documento', ($directo ? 'Documento enviado a validación: ' : 'Documento subido (por enviar): ') . $def['nombre']);
        Audit::record('titulacion::subir', 'correcto', 'Trámite ' . $t['id'] . ' · ' . $docClave);
        $this->sincronizar((int) $t['id']);
        flash('exito', $directo ? 'Documento recibido. Lo revisará la comisión.' : 'Guardamos «' . $def['nombre'] . '». Cuando quieras, pulsa «Enviar a validación» para que lo revise Titulación.');
        redirigir($volver);
    }

    /** Manda a Titulación todo lo que está «por enviar». */
    public function enviar(string $id): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::puedeCapturar($t)) {
            $this->prohibido('Envío de trámite ajeno o cerrado');
        }
        $volver = 'titulacion/licenciatura/tramite/' . $t['id'] . '#checklist';
        $n = TitulacionRepository::enviarBorradores((int) $t['id']);
        if (!$n) {
            flash('error', 'No hay documentos por enviar.');
            redirigir($volver);
        }
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'documento', 'Enviado a validación: ' . $n . ' documento(s).');
        \App\Core\PorHacer::avisar(\App\Core\PorHacer::deCorreos(array_keys(\App\Modules\Titulacion\RevisionRepository::correosPersonal((array) \App\Core\App::config('titulacion.departamentos', []), (array) \App\Core\App::config('titulacion.gestores', [])))),
            'Documentos de Titulación por validar', 'El trámite ' . $t['folio'] . ' tiene documentos que esperan tu validación.', 'titulacion/gestion/' . (int) $t['id'], 'titulacion');
        Audit::record('titulacion::enviar', 'correcto', 'Trámite ' . $t['id'] . ' · ' . $n);
        $this->sincronizar((int) $t['id']);
        flash('exito', $n === 1 ? 'Enviado a validación.' : 'Enviados ' . $n . ' documentos a validación.');
        redirigir($volver);
    }

    /**
     * Genera el formato con los datos del trámite y abre la pantalla de firma: el pasante dibuja su garabato y delimita el área de
     * su firma; su asesoría recibe el correo para firmar en cuanto él firma (sin descargar, imprimir ni subir nada).
     */
    public function generar(string $id, string $etapaClave, string $docClave): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::puedeEditar($t)) {
            $this->prohibido('Firma en trámite ajeno o cerrado');
        }
        $volver = 'titulacion/licenciatura/tramite/' . $t['id'] . '?etapa=' . $etapaClave;
        [$flujo, $docs] = $this->evaluar($t);
        $etapa = $this->actual($flujo, $etapaClave, (int) $t['id']);
        $def = Catalogo::documentoDeEtapa($etapa, $docClave);
        if ($def === null || $def['origen'] !== 'alumno' || empty($def['generado']) || empty($def['formato']) || !isset($etapa['docs_estado'][$docClave])) {
            $this->noEncontrado();
        }
        if (!$etapa['propia_ok'] && empty($def['sin_confirmar'])) {
            flash('error', 'Completa primero los datos de esta etapa.');
            redirigir($volver);
        }
        $actual = $docs[$etapaClave . '|' . $docClave] ?? null;
        if ($actual && in_array($actual['estado'], ['aprobado', 'en_revision'], true)) {
            flash('error', 'Ese documento ya fue enviado.');
            redirigir($volver);
        }
        if ($docClave === 'protocolo_firmado') {
            $abierta = RevisionRepository::rondaAbierta((int) $t['id']);
            if ($abierta && $abierta['estado'] !== 'recibida') {
                flash('error', 'Tu protocolo ya está en revisión de la comisión; no puedes reemplazarlo hasta recibir el dictamen.');
                redirigir($volver);
            }
            // Periodo de recepción de protocolos (7 de enero a 20 de noviembre): aplica al primer envío; las correcciones
            // que pide el comité se reciben en cualquier momento.
            if (!Catalogo::recibeProtocolos() && !RevisionRepository::rondasDeTramite((int) $t['id'])) {
                flash('error', Catalogo::avisoRecepcionProtocolos());
                redirigir($volver);
            }
            try {
                [$ruta, $cajas] = DocumentosGenerados::generarParaFirmas($t, 'protocolo');
            } catch (Throwable $e) {
                error_log('Titulación: no se pudo generar el protocolo: ' . $e->getMessage());
                flash('error', 'No se pudo generar el protocolo. Intenta de nuevo.');
                redirigir($volver);
            }
            $docId = TitulacionRepository::registrarDocumento((int) $t['id'], $etapaClave, $docClave, 'alumno', 'en_revision', $ruta, 'protocolo_' . $t['folio'] . '.pdf', Auth::id());
            DocumentosGenerados::guardarCajas($docId, $cajas);
            $firma = FirmasExternas::solicitar($t, $docId, FirmasExternas::firmantesProtocolo($t, $cajas), true, $cajas['pasante'] ?? null);
            Audit::record('titulacion::genera', 'correcto', 'Trámite ' . $t['id'] . ' · protocolo');
            $this->sincronizar((int) $t['id']);
            flash('exito', 'Protocolo generado. Fírmalo: marca el área de tu firma y dibuja tu garabato. Después tu asesoría recibe el correo para firmarlo y pasa a la comisión.');
            redirigir('titulacion/firma/mia/' . $firma);
        }
        if ($docClave === 'voto_aprobatorio') {
            try {
                Services\VotoAprobatorio::solicitar($t, Auth::id());
            } catch (\RuntimeException $e) {
                flash('error', $e->getMessage());
                redirigir($volver);
            } catch (Throwable $e) {
                error_log('Titulación: no se pudo generar el voto aprobatorio: ' . $e->getMessage());
                flash('error', 'No se pudo generar el voto aprobatorio. Intenta de nuevo.');
                redirigir($volver);
            }
            Audit::record('titulacion::voto', 'correcto', 'Trámite ' . $t['id']);
            $this->sincronizar((int) $t['id']);
            flash('exito', 'Se generó el voto aprobatorio y se pidió por correo la firma de tu asesor y tus revisores.');
            redirigir($volver);
        }
        if ($docClave === 'solicitud_coasesoria') {
            // La firman el asesor (solicita) y el coasesor propuesto (Vo. Bo.), cada uno desde su correo; luego va sola a la Subdirección (Services\Coasesoria).
            try {
                [$ruta, $cajas] = DocumentosGenerados::generarParaFirmas($t, 'coasesoria');
            } catch (Throwable $e) {
                if (!$e instanceof \RuntimeException) {
                    error_log('Titulación: no se pudo generar la solicitud de coasesoría: ' . $e->getMessage());
                }
                flash('error', $e instanceof \RuntimeException ? $e->getMessage() . ' (en «Solicitudes y formatos adicionales»: Solicitud para coasesorar el trabajo escrito).' : 'No se pudo generar el documento. Intenta de nuevo.');
                redirigir($volver);
            }
            $docId = TitulacionRepository::registrarDocumento((int) $t['id'], $etapaClave, $docClave, 'alumno', 'en_revision', $ruta, 'coasesoria_' . $t['folio'] . '.pdf', Auth::id());
            DocumentosGenerados::guardarCajas($docId, $cajas);
            $firmantes = [];
            foreach (FirmasExternas::asesores($t) as $f) {
                $firmantes[] = $f + ['caja' => $cajas[$f['rol']] ?? null];
            }
            FirmasExternas::solicitar($t, $docId, $firmantes);
            TitulacionRepository::evento((int) $t['id'], Auth::id(), 'documento', 'Se generó la solicitud de aval de coasesoría para los H.H. Consejos y se pidió la firma del asesor y del coasesor.');
            Audit::record('titulacion::coasesoria', 'correcto', 'Trámite ' . $t['id']);
            $this->sincronizar((int) $t['id']);
            flash('exito', 'Solicitud de coasesoría generada. Tu asesor y tu coasesor recibieron un correo para firmarla; en cuanto firmen, la plataforma la envía a la Subdirección Académica para ingresarla a los H.H. Consejos.');
            redirigir($volver);
        }
        // Documento con formato alternativo (carta del RI: autorización o, si hay embargo, excepción).
        $formato = (string) $def['formato'];
        if (!empty($def['alternativa']) && $this->post('formato') === $def['alternativa']) {
            $formato = (string) $def['alternativa'];
        }
        if (($imp = Formatos::impedimento($formato, $t)) !== null) {
            flash('error', $imp);
            redirigir($volver);
        }
        try {
            [$ruta, $cajas] = DocumentosGenerados::generarParaFirmas($t, $formato);
        } catch (Throwable $e) {
            if (!$e instanceof \RuntimeException) {
                error_log('Titulación: no se pudo generar ' . $docClave . ': ' . $e->getMessage());
            }
            flash('error', $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo generar el documento. Intenta de nuevo.');
            redirigir($volver);
        }
        if ($docClave === 'carta_ri') {
            // Recuerda cuál carta se generó: con la de excepción se pide además la evidencia del embargo.
            $datos = $t['datos'];
            $datos['ri_tipo'] = $formato === 'carta_excepcion_ri' ? 'excepcion' : 'autorizacion';
            TitulacionRepository::guardarDatos((int) $t['id'], $datos);
            $t['datos'] = $datos;
        }
        $docId = TitulacionRepository::registrarDocumento((int) $t['id'], $etapaClave, $docClave, 'alumno', 'en_revision', $ruta, $formato . '_' . $t['folio'] . '.pdf', Auth::id());
        DocumentosGenerados::guardarCajas($docId, $cajas);
        $conAsesor = in_array($formato, Services\FormatosOficiales::CON_ASESOR, true) && isset($cajas['asesor']);
        $firma = FirmasExternas::solicitar($t, $docId, $conAsesor ? array_map(static fn(array $f): array => $f + ['caja' => $cajas['asesor']], FirmasExternas::asesores($t, false)) : [], true, $cajas['pasante'] ?? null);
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'documento', 'Se generó «' . (Catalogo::formatos()[$formato]['nombre'] ?? $def['nombre']) . '» para firmar' . ($conAsesor ? '; al firmarlo, tu asesor recibe el correo para su Vo. Bo.' : '') . '.');
        Audit::record('titulacion::genera', 'correcto', 'Trámite ' . $t['id'] . ' · ' . $docClave);
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Documento generado. Fírmalo: marca el área de tu firma y dibuja tu garabato.' . ($conAsesor ? ' Después tu asesor recibe el correo para su Vo. Bo.' : ''));
        redirigir('titulacion/firma/mia/' . $firma);
    }

    /** Reenvía al asesor el enlace de firma (el anterior deja de servir). */
    public function reenviar(string $id, string $docClave): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::puedeEditar($t)) {
            $this->prohibido('Reenvío en trámite ajeno o cerrado');
        }
        $docs = TitulacionRepository::documentosVigentes((int) $t['id']);
        $fila = null;
        foreach ($docs as $d) {
            if ($d['clave'] === $docClave && !empty($d['pendiente_firmas'])) {
                $fila = $d;
            }
        }
        if ($fila === null) {
            $this->noEncontrado();
        }
        if (AccessControl::ready() && AccessControl::limited('tit_reenvio:' . (int) $fila['id'], 3, 3600)) {
            flash('error', 'Ya reenviaste el enlace varias veces; espera una hora.');
        } else {
            $n = FirmasExternas::reenviar((int) $fila['id']);
            flash('exito', $n > 0 ? 'Enlace reenviado por correo.' : 'No hay firmas pendientes.');
        }
        redirigir('titulacion/licenciatura/tramite/' . $t['id'] . '?etapa=' . $fila['etapa']);
    }

    /** El pasante pide reenviar el correo a un sinodal que aún no firma de recibido. */
    public function recordarSinodal(string $id, string $sid): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::esDueno($t)) {
            $this->prohibido('Recordatorio en trámite ajeno');
        }
        if (!ctype_digit($sid)) {
            $this->noEncontrado();
        }
        if (AccessControl::ready() && AccessControl::limited('tit_recordar:' . (int) $sid, 3, 3600)) {
            flash('error', 'Ya enviaste varios recordatorios a este profesor; espera una hora o visítalo para asegurarte de que revise su correo.');
        } elseif (Jurado::recordar((int) $sid, (int) $t['id'])) {
            flash('exito', 'Recordatorio enviado por correo al profesor.');
        } else {
            flash('error', 'Ese oficio ya no está pendiente.');
        }
        redirigir('titulacion/licenciatura/tramite/' . $t['id']);
    }

    /** El pasante pide el informe de estatus de su protocolo en revisión; lo firma la Jefatura de Evaluación Profesional. */
    public function estatus(string $id): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::puedeEditar($t)) {
            $this->prohibido('Constancia de trámite ajeno o cerrado');
        }
        $ronda = RevisionRepository::rondaAbierta((int) $t['id']);
        $volver = 'titulacion/licenciatura/tramite/' . $t['id'] . '?etapa=protocolo';
        if ($ronda === null) {
            flash('error', 'Tu protocolo no está en revisión en este momento.');
            redirigir($volver);
        }
        if ((int) Database::valor("SELECT COUNT(*) FROM tit_firmas_subdireccion WHERE tramite_id = ? AND formato = 'constancia_estatus' AND estado = 'pendiente'", [(int) $t['id']]) > 0) {
            flash('error', 'Ya pediste el informe de estatus; está en firma de la Jefatura de Evaluación Profesional.');
            redirigir($volver);
        }
        [$bytes, $caja] = Services\Oficios::estatusProtocolo($t, substr((string) ($ronda['enviada_en'] ?: $ronda['fecha_recepcion']), 0, 10));
        $ruta = DocumentosGenerados::guardar($t, 'constancia_estatus', $bytes);
        $docId = TitulacionRepository::registrarDocumento((int) $t['id'], 'protocolo', 'constancia_estatus', 'personal', 'aprobado', $ruta, 'estatus_protocolo_' . $t['folio'] . '.pdf', Auth::id());
        Services\SubdireccionFirma::solicitar($t, $docId, 'constancia_estatus', Services\Oficios::TIPOS['constancia_estatus'], $caja, 'jefe_titulacion');
        flash('exito', 'Solicitaste el informe de estatus de tu protocolo; aparecerá en la ruta de tu trámite cuando lo firme la Jefatura de Evaluación Profesional.');
        redirigir($volver);
    }

    /** Captura los datos de una solicitud adicional (prórroga, cambio de asesor…); el formato se genera ya llenado. */
    public function adicional(string $id, string $formato): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::puedeEditar($t)) {
            $this->prohibido('Edición de trámite ajeno o cerrado');
        }
        $campos = Catalogo::formatosAdicionales((string) $t['tipo'], (string) ($t['modalidad'] ?? ''))[$formato] ?? null;
        if ($campos === null) {
            $this->noEncontrado();
        }
        $entrada = is_array($_POST['a'] ?? null) ? $_POST['a'] : [];
        $datos = $t['datos'];
        $errores = [];
        foreach ($campos as $campo) {
            $bruto = $entrada[$campo['k']] ?? '';
            $valor = is_string($bruto) ? trim(preg_replace('/\r\n?/', "\n", $bruto) ?? '') : '';
            $valor = mb_substr($valor, 0, (int) ($campo['max'] ?? 900));
            if (($campo['tipo'] ?? '') === 'select' && !array_key_exists($valor, $campo['opciones'] ?? [])) {
                $valor = '';
            }
            if (($e = Flujo::errorCampo($campo, $valor)) !== null) {
                $errores[] = $e;
            }
            $datos['adicional'][$formato][$campo['k']] = !empty($campo['cifrar']) ? \App\Core\Cifrado::cifrar($valor, Formatos::CONTEXTO_CIFRADO) : $valor;
        }
        if ($formato === 'art5') {
            $datos['art5']['motivos'] = $datos['adicional']['art5']['motivos'] ?? '';
        }
        TitulacionRepository::guardarDatos((int) $t['id'], $datos);
        flash($errores ? 'error' : 'exito', $errores ? 'Guardamos tus datos, pero falta: ' . implode(' ', array_slice($errores, 0, 3)) : 'Datos guardados. Ya puedes descargar el formato llenado.');
        redirigir('titulacion/licenciatura/tramite/' . $t['id'] . '#adicionales');
    }

    /** Horas libres de cada lugar de exámenes en una fecha (JSON para el calendario del pasante). */
    public function horarios(string $id, string $etapaClave): void
    {
        $t = $this->tramite($id);
        $fecha = (string) ($_GET['fecha'] ?? '');
        $error = Services\AgendaExamen::errorFecha($fecha);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode(['error' => $error, 'espacios' => $error === null ? Services\AgendaExamen::horarios($fecha) : []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** El pasante elige fecha y hora, propone su sínodo y envía la solicitud al Coordinador de Docencia. */
    public function agenda(string $id, string $etapaClave): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::puedeEditar($t)) {
            $this->prohibido('Solicitud de examen en trámite ajeno o cerrado');
        }
        $volver = 'titulacion/licenciatura/tramite/' . $t['id'] . '?etapa=' . $etapaClave . '#agenda';
        [$flujo] = $this->evaluar($t);
        $etapa = $this->actual($flujo, $etapaClave, (int) $t['id']);
        if (empty($etapa['agenda'])) {
            $this->noEncontrado();
        }
        $sinodo = is_array($_POST['s'] ?? null) ? array_values($_POST['s']) : [];
        $_SESSION['_agenda_borrador'][$t['id']] = $sinodo;
        if (!$etapa['propia_ok']) {
            flash('error', 'Antes de elegir la fecha, completa los datos de esta etapa.');
            redirigir($volver);
        }
        if (Flujo::sinValidar($etapa)) {
            flash('error', Flujo::textoSinValidar($etapa));
            redirigir($volver);
        }
        if ($etapa['sin_cotejo']) {
            flash('error', Flujo::textoSinCotejo($etapa));
            redirigir($volver);
        }
        if (!empty($etapa['hito'])) {
            flash('error', 'Ya enviaste tu solicitud.');
            redirigir($volver);
        }
        try {
            Services\AgendaExamen::solicitar($t, $etapaClave, (string) $etapa['agenda'], $this->post('fecha'), $this->post('hora'), (int) $this->post('espacio'), $sinodo, Auth::id(), $this->post('modalidad', 'presencial'), $this->post('plataforma'));
            unset($_SESSION['_agenda_borrador'][$t['id']]);
            Audit::record('titulacion::agenda', 'correcto', 'Trámite ' . $t['id'] . ' · ' . $etapaClave);
            flash('exito', 'Solicitud enviada. ' . ($this->post('modalidad') === 'en_linea' ? 'Tu examen será en línea' : 'Se apartó el espacio') . ' y el Coordinador de Docencia recibió tu propuesta de sínodo.');
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
        } catch (Throwable $e) {
            error_log('Titulación: no se pudo enviar la solicitud del examen: ' . $e->getMessage());
            flash('error', 'No se pudo enviar la solicitud. Intenta de nuevo.');
        }
        $this->sincronizar((int) $t['id']);
        redirigir($volver);
    }

    /** Sugerencias de profesores (por nombre o correo) para capturar asesor y coasesor. */
    public function profesores(): void
    {
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
        $salida = [];
        if (Auth::usuario() && mb_strlen($q) >= 3) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $salida = Database::todas(
                "SELECT nombre, grado, genero, email FROM usuarios WHERE activo = 1 AND rol IN ('profesor','coordinador','titular') AND (nombre LIKE ? OR email LIKE ?) ORDER BY nombre LIMIT 8",
                [$like, $like]
            );
        }
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode($salida, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function noAplica(string $id, string $etapaClave, string $docClave): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::puedeEditar($t)) {
            $this->prohibido('Edición de trámite ajeno o cerrado');
        }
        $volver = 'titulacion/licenciatura/tramite/' . $t['id'] . '?etapa=' . $etapaClave;
        [$flujo, $docs] = $this->evaluar($t);
        $etapa = $this->actual($flujo, $etapaClave, (int) $t['id']);
        $def = Catalogo::documentoDeEtapa($etapa, $docClave);
        if ($def === null || $def['origen'] !== 'alumno' || $def['condicion'] === null) {
            $this->noEncontrado();
        }
        $actual = $docs[$etapaClave . '|' . $docClave] ?? null;
        if ($actual && $actual['estado'] === 'aprobado') {
            redirigir($volver);
        }
        TitulacionRepository::registrarDocumento((int) $t['id'], $etapaClave, $docClave, 'alumno', 'no_aplica', null, null, Auth::id());
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'documento', 'Indicó que no le aplica: ' . $def['nombre']);
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Registrado. Si el personal considera que sí aplica, te lo indicará aquí.');
        redirigir($volver);
    }

    public function confirmar(string $id, string $etapaClave): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::puedeEditar($t)) {
            $this->prohibido('Edición de trámite ajeno o cerrado');
        }
        [$flujo] = $this->evaluar($t);
        $etapa = $this->actual($flujo, $etapaClave, (int) $t['id']);
        if ($etapa['tipo'] !== 'confirmacion') {
            $this->noEncontrado();
        }
        $datos = $t['datos'];
        $datos['_confirmacion'][$etapaClave] = date('Y-m-d H:i:s');
        TitulacionRepository::guardarDatos((int) $t['id'], $datos);
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'confirmacion', $etapa['confirmar'] ?? 'Etapa confirmada');
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Listo. Continúa con la siguiente etapa.');
        redirigir('titulacion/licenciatura/tramite/' . $t['id']);
    }

    /**
     * EGEL «Aún no satisfactorio» (cuenta como evaluación aplazada): el pasante pide presentarlo una segunda y última vez.
     * Queda el registro del intento, la solicitud pasa a «Segunda vez» y se piden de nuevo la solicitud firmada, el
     * comprobante de registro y el reporte del CENEVAL; los certificados validados se conservan.
     */
    public function egelSegunda(string $id): void
    {
        $t = $this->tramite($id);
        if (!TitulacionAccess::puedeEditar($t) || ($t['modalidad'] ?? '') !== 'egel') {
            $this->prohibido('Segunda vez del EGEL en trámite ajeno, cerrado o de otra modalidad');
        }
        [$flujo] = $this->evaluar($t);
        $etapa = $this->actual($flujo, 'ceneval', (int) $t['id']);
        if (empty($etapa['egel_aun_no']) || !empty($etapa['egel_segunda'])) {
            flash('error', 'Esta opción solo aplica después de un primer resultado «Aún no satisfactorio».');
            redirigir('titulacion/licenciatura/tramite/' . $t['id']);
        }
        $datos = $t['datos'];
        $datos['_egel_intentos'][] = ($datos['ceneval'] ?? []) + ['registrado_en' => date('Y-m-d H:i:s')];
        $datos['solicitud']['vez'] = 'segunda';
        unset($datos['ceneval']);
        TitulacionRepository::guardarDatos((int) $t['id'], $datos);
        $docs = TitulacionRepository::documentosVigentes((int) $t['id']);
        foreach (['solicitud|solicitud_firmada', 'ceneval|comprobante_registro_egel', 'ceneval|reporte_ceneval'] as $k) {
            if (!empty($docs[$k]['id'])) {
                TitulacionRepository::revisarDocumento((int) $docs[$k]['id'], 'rechazado', 'Segunda vez del EGEL: este documento debe ser el de tu nueva presentación.', Auth::id());
            }
        }
        TitulacionRepository::evento((int) $t['id'], Auth::id(), 'egel', 'Resultado «Aún no satisfactorio» (evaluación aplazada). Solicitaste presentar el EGEL por segunda y última vez.');
        Audit::record('titulacion::egel_segunda', 'correcto', 'Trámite ' . $t['id']);
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Tu solicitud ahora es por segunda vez. Genera y firma la nueva solicitud; cuando presentes el EGEL, sube tu nuevo comprobante y tu nuevo reporte.');
        redirigir('titulacion/licenciatura/tramite/' . $t['id'] . '?etapa=solicitud');
    }

    /** La etapa debe existir y estar abierta; con $permitirCompleta también acepta una ya terminada. */
    private function actual(array $flujo, string $clave, int $tramiteId, bool $permitirCompleta = false): array
    {
        foreach ($flujo['etapas'] as $e) {
            if ($e['clave'] === $clave) {
                if ($e['situacion'] !== 'actual' && !($permitirCompleta && $e['situacion'] === 'completa')) {
                    flash('error', $e['situacion'] === 'bloqueada' ? 'Esa etapa aún no está disponible.' : 'Esa etapa ya fue completada.');
                    redirigir('titulacion/licenciatura/tramite/' . $tramiteId);
                }
                return $e;
            }
        }
        $this->noEncontrado();
    }

    public function archivo(string $id, string $docId): void
    {
        $t = $this->tramite($id);
        $d = ctype_digit($docId) ? TitulacionRepository::documento((int) $docId) : null;
        if ($d === null || (int) $d['tramite_id'] !== (int) $t['id'] || empty($d['ruta']) || Services\DobleCiego::constanciaReservada($t, (int) $d['id'])
            || ($d['estado'] === 'borrador' && !TitulacionAccess::puedeCapturar($t))) {
            $this->noEncontrado();
        }
        Audit::record('titulacion::archivo', 'atendido', 'Documento ' . (int) $d['id']);
        if (isset($_GET['cotejo'])) {
            if (empty($d['cotejo_ruta'])) {
                $this->noEncontrado();
            }
            $this->enviarArchivo((string) $d['cotejo_ruta'], $t['folio'] . '_' . $d['clave'] . '_cotejo.pdf', true);
        }
        $this->enviarArchivo((string) ($d['subdir_ruta'] ?: $d['ruta']), $t['folio'] . '_' . $d['clave'] . '.pdf', isset($_GET['ver']));
    }

    public function blanco(string $clave): void
    {
        if ($clave === 'privacidad') {   // un solo aviso para todo el sitio; también lo enlazan posgrado y otros trámites
            redirigir('assets/docs/aviso-de-privacidad.pdf');
        }
        $this->exigirOpciones();
        $lista = Catalogo::archivosBlanco();
        if (!isset($lista[$clave])) {
            $this->noEncontrado();
        }
        $archivo = __DIR__ . '/plantillas/blanco/' . $lista[$clave][1];
        if (!is_file($archivo)) {
            $this->noEncontrado();
        }
        $this->privado();
        $ext = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
        header('Content-Type: ' . ($ext === 'pdf' ? 'application/pdf' : Formatos::MIME_DOCX));
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . basename($archivo) . '"');
        header('Content-Length: ' . filesize($archivo));
        readfile($archivo);
        exit;
    }

    /** Ruta anterior («Cancelar este trámite»): ahora lleva a la confirmación para borrarlo o dejarlo en pausa. */
    public function cancelar(string $id): void
    {
        $this->propio($id);
        redirigir('titulacion/licenciatura/tramite/' . (int) $id . '/dejar');
    }

    // --------------------------------------------- dejar (borrar o pausar) y retomar

    /** Trámite del pasante con sesión; a cualquier otra persona (personal incluido) le responde 404. */
    private function propio(string $id): array
    {
        $t = ctype_digit($id) ? TitulacionRepository::obtener((int) $id) : null;
        if ($t === null || !TitulacionAccess::esDueno($t) || $t['nivel'] !== 'licenciatura') {
            $this->noEncontrado();
        }
        return $t;
    }

    /** @var array<string,string> folio => 'borrado'|'abandonado' de lo que se dejó en esta petición */
    private array $dejados = [];

    /**
     * Deja (borra o pausa) los trámites activos tras la confirmación de la pantalla «cambio». Si mientras tanto cambió
     * cuáles están activos o lo que les pasaría, vuelve a la confirmación sin tocar nada.
     */
    private function dejarActivos(array $activos, string $volver, string $motivo): void
    {
        if ($this->post('entiendo') !== '1') {
            flash('error', 'Marca la casilla «Entiendo…» para confirmar.');
            redirigir($volver);
        }
        $esperado = is_array($_POST['plan'] ?? null) ? $_POST['plan'] : [];
        $planes = [];
        foreach ($activos as $a) {
            $a = TitulacionRepository::obtener((int) $a['id']);
            $planes[] = [$a, Abandono::plan($a)];
            if (($esperado[(string) $a['id']] ?? '') !== $planes[array_key_last($planes)][1]['accion']) {
                flash('error', 'Algo cambió mientras confirmabas. Revisa de nuevo qué pasará con tu trámite actual.');
                redirigir($volver);
            }
        }
        if (count($esperado) !== count($planes)) {
            flash('error', 'Algo cambió mientras confirmabas. Revisa de nuevo qué pasará con tu trámite actual.');
            redirigir($volver);
        }
        foreach ($planes as [$a]) {
            try {
                $this->dejados[(string) $a['folio']] = Abandono::dejar($a, Auth::id(), $motivo);
            } catch (RuntimeException $e) {
                flash('error', $e->getMessage());
                redirigir($volver);
            }
        }
    }

    private function resumenDejados(): string
    {
        $partes = [];
        foreach ($this->dejados as $folio => $que) {
            $partes[] = 'Tu trámite ' . $folio . ($que === 'borrado' ? ' se borró.' : ' quedó en «Abandonadas».');
        }
        return implode(' ', $partes);
    }

    /** Confirmación para borrar o dejar en pausa el trámite. */
    public function dejarForm(string $id): void
    {
        $this->privado();
        $t = $this->propio($id);
        if (($imp = Abandono::impedimento($t)) !== null) {
            flash('error', $imp);
            redirigir('titulacion/licenciatura/tramite/' . (int) $t['id']);
        }
        $plan = Abandono::plan($t);
        $this->vista('dejar', [
            'titulo' => $plan['accion'] === 'borrar' ? 'Borrar mi trámite' : 'Dejar mi trámite en pausa',
            't' => $t, 'plan' => $plan, 'nombre' => Abandono::nombreModalidad($t),
        ]);
    }

    public function dejar(string $id): void
    {
        $t = $this->propio($id);
        $volver = 'titulacion/licenciatura/tramite/' . (int) $t['id'] . '/dejar';
        if (($imp = Abandono::impedimento($t)) !== null) {
            flash('error', $imp);
            redirigir('titulacion/licenciatura/tramite/' . (int) $t['id']);
        }
        if ($this->post('entiendo') !== '1') {
            flash('error', 'Marca la casilla «Entiendo…» para confirmar.');
            redirigir($volver);
        }
        if ($this->post('accion') !== Abandono::plan($t)['accion']) {
            flash('error', 'Algo cambió mientras confirmabas. Revisa de nuevo qué pasará con tu trámite.');
            redirigir($volver);
        }
        try {
            $r = Abandono::dejar($t, Auth::id());
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
            redirigir($volver);
        }
        flash('exito', $r === 'borrado'
            ? 'Borramos tu trámite «' . Abandono::nombreModalidad($t) . '» (' . $t['folio'] . '). Puedes elegir otra opción cuando quieras.'
            : 'Tu trámite «' . Abandono::nombreModalidad($t) . '» quedó en pausa. Lo encuentras en «Abandonadas» y puedes retomarlo cuando quieras.');
        redirigir('titulacion/licenciatura');
    }

    /** Confirmación para retomar un trámite en pausa (dice qué pasará con el que esté activo). */
    public function retomarForm(string $id): void
    {
        $this->privado();
        $t = $this->propio($id);
        if ($t['estado'] !== 'abandonado') {
            redirigir('titulacion/licenciatura/tramite/' . (int) $t['id']);
        }
        $this->vista('cambio', [
            'titulo' => 'Retomar mi trámite',
            'modo' => 'retomar', 'destino' => $t, 'destinoNombre' => Abandono::nombreModalidad($t),
            'accion' => 'titulacion/licenciatura/tramite/' . (int) $t['id'] . '/retomar',
            'volver' => 'titulacion/licenciatura',
            'actuales' => $this->planesActivos(), 'ocultos' => [],
        ]);
    }

    public function retomar(string $id): void
    {
        $t = $this->propio($id);
        if ($t['estado'] !== 'abandonado') {
            flash('error', 'Este trámite no está en pausa.');
            redirigir('titulacion/licenciatura/tramite/' . (int) $t['id']);
        }
        $volver = 'titulacion/licenciatura/tramite/' . (int) $t['id'] . '/retomar';
        $activos = Abandono::activos(Auth::id());
        if ($activos) {
            if ($this->post('confirmo') !== '1') {
                redirigir($volver);
            }
            $this->dejarActivos($activos, $volver, 'para retomar ' . $t['folio']);
        }
        try {
            Abandono::retomar($t, Auth::id());
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
            redirigir('titulacion/licenciatura');
        }
        flash('exito', ($activos ? $this->resumenDejados() . ' ' : '') . 'Retomaste tu trámite justo donde se quedó.');
        redirigir('titulacion/licenciatura/tramite/' . (int) $t['id']);
    }

    /** Confirmación de la regla «una modalidad activa a la vez» al iniciar otra. */
    public function cambio(string $clave): void
    {
        $this->privado();
        $m = Catalogo::modalidad($clave);
        if ($m === null || !TitulacionAccess::puedeIniciar()) {
            $this->noEncontrado();
        }
        $variante = (string) ($_GET['variante'] ?? '');
        $variante = isset($m['variantes']) && array_key_exists($variante, $m['variantes']) ? $variante : null;
        if (isset($m['variantes']) && $variante === null) {
            redirigir('titulacion/licenciatura/modalidad/' . $clave);
        }
        $actuales = $this->planesActivos();
        if (!$actuales) {
            redirigir('titulacion/licenciatura/modalidad/' . $clave);
        }
        $this->vista('cambio', [
            'titulo' => 'Iniciar otra opción',
            'modo' => 'iniciar', 'destino' => null, 'destinoNombre' => $m['nombre'],
            'accion' => 'titulacion/licenciatura/modalidad/' . $clave,
            'volver' => 'titulacion/licenciatura/tramite/' . (int) $actuales[0]['t']['id'],
            'actuales' => $actuales, 'ocultos' => ['acepto' => '1'] + ($variante !== null ? ['variante' => $variante] : []),
        ]);
    }

    /** @return array<int,array{t:array,plan:array,nombre:string}> */
    private function planesActivos(): array
    {
        $r = [];
        foreach (Abandono::activos(Auth::id()) as $a) {
            $a = TitulacionRepository::obtener((int) $a['id']);
            $r[] = ['t' => $a, 'plan' => Abandono::plan($a), 'nombre' => Abandono::nombreModalidad($a)];
        }
        return $r;
    }
}
