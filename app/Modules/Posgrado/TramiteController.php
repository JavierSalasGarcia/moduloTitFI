<?php
declare(strict_types=1);

namespace App\Modules\Posgrado;

use App\Core\App;
use App\Core\Audit;
use App\Core\Auth;
use App\Modules\Posgrado\Services\Abandono;
use App\Modules\Posgrado\Services\Aviso;
use App\Modules\Posgrado\Services\Comites;
use App\Modules\Posgrado\Services\Firmas;
use App\Modules\Posgrado\Services\Formatos;
use App\Modules\Posgrado\Services\Recordatorios;
use App\Modules\Titulacion\Services\Calendario;
use App\Modules\Titulacion\Services\ReglasExamen;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Entrada «Posgrado: obtener mi grado» y el trámite del egresado (cuatro momentos). */
final class TramiteController extends PosgradoBase
{
    public function inicio(): void
    {
        $this->privado();
        if (!PosgradoAccess::veTramite()) {
            if (PosgradoAccess::tieneFirmas()) {
                redirigir('posgrado/firmas');
            }
            $this->noEncontrado();
        }
        $mis = PosgradoAccess::puedeIniciar() ? PosgradoRepository::delAlumno(Auth::id()) : [];
        $this->vista('inicio', [
            'titulo' => 'Posgrado: obtener mi grado',
            'mis' => $mis,
            'abierto' => PosgradoAccess::puedeIniciar() ? PosgradoRepository::abiertoDe(Auth::id()) : null,
            'modalidades' => Catalogo::modalidades(),
            'puedeIniciar' => PosgradoAccess::puedeIniciar(),
            'esPersonal' => PosgradoAccess::esPersonal(),
            'usuario' => Auth::usuario() ?? [],
        ]);
    }

    /** Ruta por etapas del trámite propio más reciente, como «Estado de mi trámite» de licenciatura. */
    public function estado(): void
    {
        $this->privado();
        $t = null;
        foreach (PosgradoRepository::delAlumno(Auth::id()) as $m) {
            if ($t === null || $m['estado'] === 'abierto') {
                $t = PosgradoRepository::obtener((int) $m['id']);
                if ($m['estado'] === 'abierto') {
                    break;
                }
            }
        }
        if ($t === null) {
            redirigir('posgrado');
        }
        [$ev] = $this->evaluar($t);
        $this->vista('estado', ['titulo' => 'Estado de mi trámite de grado', 't' => $t, 'ev' => $ev]);
    }

    public function iniciar(): void
    {
        if (!PosgradoAccess::puedeIniciar()) {
            $this->prohibido('Inicio de trámite de grado');
        }
        if ($this->post('acepto') !== '1') {
            flash('error', 'Confirma que leíste el aviso de privacidad para comenzar.');
            redirigir('posgrado');
        }
        // Solo un trámite activo a la vez: el que hay se borra o queda en pausa, y eso se confirma antes.
        $activos = Abandono::activos(Auth::id());
        if ($activos) {
            if ($this->post('confirmo') !== '1') {
                redirigir('posgrado/iniciar/cambio');
            }
            $this->dejarActivos($activos, 'posgrado/iniciar/cambio', 'para iniciar un trámite nuevo');
        }
        $u = Auth::usuario() ?? [];
        $programa = (string) ($u['programa'] ?? '');
        $nivel = preg_match('/^Doctorado/iu', $programa) ? 'doctorado' : (preg_match('/^Especialidad/iu', $programa) ? 'especialidad' : 'maestria');
        $id = PosgradoRepository::crear(Auth::id(), $nivel, ['interesado' => [
            'nombre' => \App\Core\Persona::separarGrado((string) ($u['nombre'] ?? ''))[1],   // el grado nunca va en el nombre
            'correo' => (string) ($u['email'] ?? ''),
            'programa' => $programa,
            'programa_siglas' => (string) ($u['programa_siglas'] ?? ''),
            'nivel' => $nivel,
        ] + (Comites::programa((int) ($u['programa_id'] ?? 0)) ? ['programa_id' => (int) $u['programa_id']] : [])]);
        PosgradoRepository::evento($id, Auth::id(), 'creacion', 'Trámite de evaluación de grado iniciado.');
        Audit::record('posgrado::iniciar', 'correcto', 'Trámite ' . $id);
        flash('exito', ($activos ? $this->resumenDejados() . ' ' : '') . 'Listo, tu trámite está abierto. Empieza por capturar tus datos.');
        redirigir('posgrado/tramite/' . $id . '#datos');
    }

    /** «Mis asesorados»: cómo va el trámite de grado de cada egresado cuya tesis dirige o codirige la sesión. */
    public function asesorados(): void
    {
        $this->privado();
        if (!PosgradoAccess::tieneAsesorados()) {
            $this->noEncontrado();
        }
        $filas = [];
        foreach (PosgradoRepository::dirigidos(PosgradoAccess::correosSesion()) as $t) {
            [$ev] = $this->evaluar($t);
            $filas[] = ['t' => $t, 'ev' => $ev];
        }
        $this->vista('asesorados', [
            'titulo' => 'Mis asesorados',
            'filas' => $filas,
            'momentos' => Catalogo::momentos(),
            'requisitos' => Catalogo::requisitos(),
            'estados' => Catalogo::estados(),
        ]);
    }

    public function ver(string $id): void
    {
        $this->privado();
        $t = $this->tramite($id);
        [$ev] = $this->evaluar($t);
        $hoy = new \DateTimeImmutable('today');
        $rolDireccion = PosgradoAccess::rolDireccion($t);
        $this->vista('tramite', [
            'titulo' => ($rolDireccion ? 'Evaluación de grado · ' : 'Mi evaluación de grado · ') . $t['folio'],
            't' => $t,
            'ev' => $ev,
            'esDueno' => PosgradoAccess::esDueno($t),
            'puedeEditar' => PosgradoAccess::puedeEditar($t),
            'puedeCapturar' => PosgradoAccess::puedeCapturar($t),
            'rolDireccion' => $rolDireccion,
            'esPersonal' => PosgradoAccess::esPersonal(),
            'eventos' => PosgradoRepository::eventos((int) $t['id'], !PosgradoAccess::esPersonal()),
            'fechaMinima' => Calendario::agregarHabiles($hoy, Catalogo::DIAS_MINIMOS)->format('Y-m-d'),
            'previoMinima' => Calendario::agregarHabiles($hoy, Catalogo::PREVIO_DIAS_MINIMOS)->format('Y-m-d'),
            'previoSugerida' => Calendario::agregarHabiles($hoy, Catalogo::PREVIO_DIAS_SUGERIDOS)->format('Y-m-d'),
            'recordatorios' => Recordatorios::pendientes($t, $ev, PosgradoAccess::esDueno($t) ? 'egresado' : ($rolDireccion ? 'direccion' : 'personal')),
            'puedeRecordar' => $t['estado'] === 'abierto' && (PosgradoAccess::esDueno($t) || $rolDireccion !== null || PosgradoAccess::esPersonalOperativo()),
            'fechaSugerida' => Calendario::agregarHabiles($hoy, Catalogo::DIAS_SUGERIDOS)->format('Y-m-d'),
            'maxMb' => self::maxMb(),
            // ¿Se puede borrar o solo dejar en pausa? (solo para el dueño de un trámite activo)
            'dejar' => PosgradoAccess::esDueno($t) && $t['estado'] === 'abierto' ? (Abandono::huboIntervencion($t) === [] ? 'borrar' : 'abandonar') : null,
        ]);
    }

    private static function maxMb(): int
    {
        try {
            return max(1, (int) \ajuste('titulacion_max_mb', '5'));
        } catch (Throwable) {
            return 5;
        }
    }

    // ------------------------------------------------------------ datos del interesado

    public function datos(string $id): void
    {
        $t = $this->tramite($id);
        if (!PosgradoAccess::puedeCapturar($t)) {
            $this->prohibido('Edición de trámite ajeno o cerrado');
        }
        $volver = 'posgrado/tramite/' . (int) $t['id'] . '#datos';
        $hitos = PosgradoRepository::hitos((int) $t['id']);
        if (isset($hitos['cotejo'])) {
            flash('error', 'Tus datos ya se cotejaron con tus originales. Si necesitas corregir algo, pídelo a la Auxiliar de Estudios Avanzados.');
            redirigir($volver);
        }
        $c = is_array($_POST['c'] ?? null) ? $_POST['c'] : [];
        $i = $t['datos']['interesado'] ?? [];
        $errores = [];
        $txt = static fn(string $k, int $max): string => self::linea($c[$k] ?? '', $max);

        $i['nombre'] = $txt('nombre', 120);
        $i['acentos'] = in_array($c['acentos'] ?? '', ['si', 'no'], true) ? (string) $c['acentos'] : '';
        $i['cuenta'] = preg_replace('/\D+/', '', $txt('cuenta', 12)) ?? '';
        if ($i['cuenta'] !== '' && !preg_match('/^\d{6,9}$/D', $i['cuenta'])) {
            $errores[] = 'El número de cuenta debe tener de 6 a 9 dígitos.';
            $i['cuenta'] = '';
        }
        // El programa se elige de los que oferta la Facultad; el nivel sale de él.
        $prog = Comites::programa((int) ($c['programa_id'] ?? 0)) ?? Comites::programaDeTramite($i);
        if ($prog) {
            $i['programa_id'] = $prog['id'];
            $i['programa'] = $prog['nombre'];
            $i['programa_siglas'] = $prog['siglas'];
            $i['nivel'] = preg_match('/^Doctorado/iu', $prog['nombre']) ? 'doctorado' : 'maestria';
        } else {
            $errores[] = 'Elige tu programa de la lista.';
        }
        // El plan no se escribe: sale del padrón de SICDE de su cuenta validada. Sin él, los formatos imprimen el programa.
        $i['plan'] = \App\Modules\Posgrado\Catalogo::planDelPadron((int) $t['alumno_id']);
        $i['telefono'] = $txt('telefono', 30);
        if ($i['telefono'] !== '' && !preg_match('/^[0-9 ()+\-.]{8,30}$/D', $i['telefono'])) {
            $errores[] = 'Escribe tu teléfono solo con números (10 dígitos).';
            $i['telefono'] = '';
        }
        $i['correo'] = strtolower($txt('correo', 120));
        if ($i['correo'] !== '' && !filter_var($i['correo'], FILTER_VALIDATE_EMAIL)) {
            $errores[] = 'Revisa tu correo electrónico.';
            $i['correo'] = '';
        }
        $i['ocupacion'] = $txt('ocupacion', 120);
        $i['periodo_inicio'] = strtoupper($txt('periodo_inicio', 5));
        if ($i['periodo_inicio'] !== '' && !preg_match('/^(19|20)\d{2}[AB]$/D', $i['periodo_inicio'])) {
            $errores[] = 'El periodo de inicio se escribe como 2024B (año y letra A o B).';
            $i['periodo_inicio'] = '';
        }
        $i['titulo'] = $txt('titulo', 500);
        $i['modalidad'] = array_key_exists((string) ($c['modalidad'] ?? ''), Catalogo::modalidades()) ? (string) $c['modalidad'] : '';
        foreach (['director' => true, 'codirector' => false, 'tutor' => false] as $rol => $obligatorio) {
            // El correo del director es obligatorio: a él le llega el enlace para firmar el voto y la solicitud.
            $i[$rol . '_grado'] = $txt($rol . '_grado', 20);
            $i[$rol . '_nombre'] = $txt($rol . '_nombre', 120);
            $i[$rol . '_correo'] = strtolower($txt($rol . '_correo', 120));
            if ($i[$rol . '_correo'] !== '' && !filter_var($i[$rol . '_correo'], FILTER_VALIDATE_EMAIL)) {
                $errores[] = 'Revisa el correo de tu ' . $rol . '.';
                $i[$rol . '_correo'] = '';
            }
            if (!$obligatorio && $i[$rol . '_nombre'] !== '' && $i[$rol . '_grado'] === '') {
                $errores[] = 'Indica el grado de tu ' . $rol . ' (por ejemplo Dr. o Mtra.).';
            }
        }
        $i['ultima_calificacion'] = $txt('ultima_calificacion', 10);
        if ($i['ultima_calificacion'] !== '' && (!self::fechaValida($i['ultima_calificacion']) || $i['ultima_calificacion'] > date('Y-m-d'))) {
            $errores[] = 'La fecha de registro de tu última calificación no es válida.';
            $i['ultima_calificacion'] = '';
        }
        unset($i['art53']);
        // El director o codirector ayuda a llenar, pero los datos de la dirección de tesis (a quién le llegan los enlaces para
        // firmar) los registra el egresado.
        if (!PosgradoAccess::esDueno($t)) {
            foreach (['director', 'codirector', 'tutor'] as $rol) {
                foreach (['_grado', '_nombre', '_correo'] as $suf) {
                    $i[$rol . $suf] = (string) ($t['datos']['interesado'][$rol . $suf] ?? '');
                }
            }
        }

        // Si la Coordinación ya registró su comité (asesor, coasesor y tutor), esos son los de su trámite.
        $comite = $prog && $i['cuenta'] !== '' ? Comites::porCuenta($prog['id'], $i['cuenta']) : null;
        if ($comite) {
            $i = Comites::aplicarAlTramite($i, $comite);
        } else {
            unset($i['comite_registrado']);
        }
        $datos = $t['datos'];
        $datos['interesado'] = $i;
        $bloqueos = Firmas::bloqueos(['datos' => $datos] + $t, $hitos);
        if ($bloqueos) {
            flash('error', 'No guardamos los cambios: ya está firmado por todos «' . implode('», «', $bloqueos) . '» y esos datos quedaron fijos. Si hay un error, pídele a la Auxiliar de Estudios Avanzados que lo anule para corregirlo.');
            redirigir($volver);
        }
        PosgradoRepository::guardarDatos((int) $t['id'], $datos);
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'captura', 'Datos del interesado guardados.');
        Comites::sincronizarProtocolo(['datos' => $datos] + $t, Auth::id());
        $regenerados = Firmas::sincronizarDatos((int) $t['id'], Auth::id());
        $t = $this->sincronizar((int) $t['id']);
        $faltan = Flujo::faltantesInteresado($t);
        $nota = $regenerados ? ' Como cambiaste datos que van en «' . implode('», «', $regenerados) . '», lo regeneramos y se pidieron de nuevo las firmas.' : '';
        if ($errores) {
            flash('error', 'Guardamos tu avance, pero revisa: ' . implode(' ', array_slice($errores, 0, 3)) . $nota);
        } elseif ($faltan) {
            flash('exito', 'Guardamos tu avance. Aún faltan: ' . implode(', ', array_slice($faltan, 0, 6)) . (count($faltan) > 6 ? '…' : '') . '.' . $nota);
        } else {
            flash('exito', ($nota !== '' ? 'Guardamos tus datos.' : 'Datos completos. Ya puedes pedir el voto aprobatorio a tu director, firmar tu formato de datos y subir tus documentos.') . $nota);
        }
        redirigir($volver);
    }

    // ---------------------------------------------------------- firmas del momento 1

    /** «Pedir el voto aprobatorio a mi director»: genera el voto una sola vez y le envía su enlace. */
    public function pedirVoto(string $id): void
    {
        $t = $this->tramite($id);
        if (!PosgradoAccess::puedeEditar($t)) {
            $this->prohibido('Edición de trámite ajeno o cerrado');
        }
        $volver = 'posgrado/tramite/' . (int) $t['id'] . '#req-voto_aprobatorio';
        [$ev] = $this->evaluar($t);
        if (!$ev['hecho'][0]) {
            flash('error', 'El voto aprobatorio se pide después del examen previo: primero envía sus requisitos y espera a que la Auxiliar de Estudios Avanzados lo registre.');
            redirigir('posgrado/tramite/' . (int) $t['id'] . '#momento-0');
        }
        if (isset($ev['hitos']['cotejo']) || ($ev['requisitos']['voto_aprobatorio']['estado'] ?? '') !== 'por_pedir') {
            flash('error', 'El voto aprobatorio ya se pidió o ya está firmado.');
            redirigir($volver);
        }
        if ($ev['faltanDatos'] || !filter_var((string) ($t['datos']['interesado']['director_correo'] ?? ''), FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Completa tus datos, con el correo de tu director y, si tienes, de tu codirector y tutor: a esos correos llega su enlace para firmar.');
            redirigir('posgrado/tramite/' . (int) $t['id'] . '#datos');
        }
        try {
            Firmas::emitir($t, 'voto', Auth::id());
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
            redirigir($volver);
        } catch (Throwable $e) {
            error_log('Posgrado: no se pidió el voto: ' . $e->getMessage());
            flash('error', 'No se pudo preparar el voto aprobatorio. Intenta de nuevo.');
            redirigir($volver);
        }
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Listo: enviamos por correo el enlace para firmar el voto aprobatorio a cada quien (director y, si tienes, codirector y tutor).');
        redirigir($volver);
    }

    /** El egresado firma con su sesión el formato de datos del interesado. */
    public function firmarDatos(string $id): void
    {
        $t = $this->tramite($id);
        if (!PosgradoAccess::puedeEditar($t)) {
            $this->prohibido('Edición de trámite ajeno o cerrado');
        }
        $volver = 'posgrado/tramite/' . (int) $t['id'] . '#req-datos_interesado';
        [$ev] = $this->evaluar($t);
        if (($ev['requisitos']['datos_interesado']['estado'] ?? '') !== 'por_firmar' || isset($ev['hitos']['cotejo'])) {
            flash('error', $ev['faltanDatos'] ? 'Completa primero tus datos.' : 'Tu formato ya está firmado.');
            redirigir($volver);
        }
        try {
            $estado = Firmas::estado((int) $t['id']);
            if (!isset($estado['datos_interesado'])) {
                Firmas::emitir($t, 'datos_interesado', Auth::id());
                $estado = Firmas::estado((int) $t['id']);
            }
            $f = Flujo::primeraPendiente($estado, 'datos_interesado', 'egresado');
            if ($f === null) {
                throw new \RuntimeException('No se encontró tu formato para firmar.');
            }
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
            redirigir($volver);
        } catch (Throwable $e) {
            error_log('Posgrado: no se preparó el formato de datos: ' . $e->getMessage());
            flash('error', 'No se pudo preparar tu formato. Intenta de nuevo.');
            redirigir($volver);
        }
        redirigir('posgrado/firma/mia/' . (int) $f['id']);
    }

    // ---------------------------------------------------------- sínodo y fecha

    public function sinodo(string $id): void
    {
        $t = $this->tramite($id);
        if (!PosgradoAccess::puedeEditar($t)) {
            $this->prohibido('Edición de trámite ajeno o cerrado');
        }
        $volver = 'posgrado/tramite/' . (int) $t['id'] . '#sinodo';
        [$ev] = $this->evaluar($t);
        // Antes del cotejo la propuesta se puede ir capturando como borrador, pero no enviarse a firma.
        if (!empty($_POST['enviar']) && !$ev['hecho'][1]) {
            flash('error', !$ev['hecho'][0]
                ? 'No puedes solicitar el examen de grado todavía: primero envía los requisitos del examen previo, preséntalo y espera a que la Auxiliar de Estudios Avanzados lo registre.'
                : 'Primero termina tus requisitos: la propuesta se envía a firma cuando todos tus documentos estén validados y cotejados con el original y la Coordinación firme el oficio de cotejo.');
            redirigir($volver);
        }
        if ($ev['hecho'][2]) {
            flash('error', 'Tu examen ya está programado. Si necesitas un cambio, pídelo a la Auxiliar de Estudios Avanzados.');
            redirigir($volver);
        }
        $entrada = is_array($_POST['m'] ?? null) ? $_POST['m'] : [];
        $miembros = [];
        $errores = [];
        for ($n = 0; $n < 7; $n++) {
            $m = is_array($entrada[$n] ?? null) ? $entrada[$n] : [];
            $correo = strtolower(self::linea($m['correo'] ?? '', 120));
            if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                $errores[] = 'Revisa el correo del integrante ' . ($n + 1) . '.';
                $correo = '';
            }
            $tipoM = array_key_exists((string) ($m['tipo'] ?? ''), Catalogo::tiposSinodo()) ? (string) $m['tipo'] : '';
            $miembros[] = [
                'nombre' => self::linea($m['nombre'] ?? '', 150),
                'tipo' => $tipoM,
                'correo' => $correo,
                'externo' => $tipoM === 'externo' ? 1 : 0,
            ];
        }
        $nombres = array_filter(array_map(static fn(array $m): string => mb_strtolower($m['nombre']), $miembros));
        if (count($nombres) !== count(array_unique($nombres))) {
            $errores[] = 'Hay un nombre repetido en tu sínodo.';
        }
        $correos = array_filter(array_column($miembros, 'correo'));
        if (count($correos) !== count(array_unique($correos))) {
            $errores[] = 'Hay un correo repetido en tu sínodo: cada integrante necesita el suyo para firmar.';
        }
        $errores = array_merge($errores, Comites::problemas($miembros, $t['datos']['interesado'] ?? [], 'definitivo'));
        $fecha = self::linea($_POST['fecha'] ?? '', 10);
        $hora = self::linea($_POST['hora'] ?? '', 5);
        $modalidad = in_array($_POST['modalidad'] ?? '', ['presencial', 'virtual'], true) ? (string) $_POST['modalidad'] : '';
        // En línea: solo si se habilitó en este trámite; una propuesta que ya se envió en línea se conserva.
        if ($modalidad === 'virtual' && !ReglasExamen::enLinea('posgrado', 'definitivo', (int) $t['id']) && !($ev['propuestaEnviada'] && ($t['datos']['sinodo']['modalidad'] ?? '') === 'virtual')) {
            $errores[] = ReglasExamen::errorEnLinea('posgrado');
            $modalidad = '';
        }
        if ($this->post('enviar') === '1' && !$ev['propuestaEnviada'] && ($cerrado = ReglasExamen::errorPeriodo('posgrado', 'definitivo')) !== null) {
            $errores[] = $cerrado;
        }
        $modelo = array_key_exists((string) ($_POST['modelo'] ?? ''), Catalogo::modelosPrevio()) ? (string) $_POST['modelo'] : '';
        $hoy = new \DateTimeImmutable('today');
        $minima = Calendario::agregarHabiles($hoy, Catalogo::DIAS_MINIMOS);
        $fechaAntes = (string) ($t['datos']['sinodo']['fecha'] ?? '');
        // La fecha se habilita hasta que la documentación está validada y cotejada: antes, no se guarda.
        if (!$ev['hecho'][1]) {
            $fecha = $hora = '';
        }
        if ($fecha !== '' && !self::fechaValida($fecha)) {
            $errores[] = 'La fecha no es válida.';
            $fecha = '';
        } elseif ($fecha !== '' && $fecha !== $fechaAntes && $fecha < $minima->format('Y-m-d')) {
            $sugerida = Calendario::agregarHabiles($hoy, Catalogo::DIAS_SUGERIDOS);
            $errores[] = 'Tu examen debe quedar al menos a ' . Catalogo::DIAS_MINIMOS . ' días hábiles de hoy: elige el ' . Flujo::fechaLarga($minima->format('Y-m-d'))
                . ' o después. Te sugerimos dejar ' . Catalogo::DIAS_SUGERIDOS . ' días hábiles, es decir, del ' . Flujo::fechaLarga($sugerida->format('Y-m-d')) . ' en adelante, para que firmen con calma.';
            $fecha = '';
        } elseif ($fecha !== '' && !Calendario::esHabil(new \DateTimeImmutable($fecha))) {
            $errores[] = 'Elige un día hábil (de lunes a viernes).';
            $fecha = '';
        }
        if ($hora !== '' && (!self::horaValida($hora) || $hora < '07:00' || $hora > '20:00')) {
            $errores[] = 'Elige una hora entre las 07:00 y las 20:00.';
            $hora = '';
        }
        $datos = $t['datos'];
        $datos['sinodo'] = ['miembros' => $miembros, 'fecha' => $fecha, 'hora' => $hora, 'modalidad' => $modalidad, 'modelo' => $modelo];
        $hitos = PosgradoRepository::hitos((int) $t['id']);
        $bloqueos = Firmas::bloqueos(['datos' => $datos] + $t, $hitos);
        if ($bloqueos) {
            flash('error', 'No guardamos los cambios: tu director y tu sínodo ya firmaron «' . implode('», «', $bloqueos) . '». Si necesitas cambiar algo, pídele a la Auxiliar de Estudios Avanzados que te devuelva la propuesta.');
            redirigir($volver);
        }
        PosgradoRepository::guardarDatos((int) $t['id'], $datos);
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'captura', 'Propuesta de sínodo y fecha guardada.');
        $nota = '';
        $enviar = $this->post('enviar') === '1';
        try {
            if ($ev['propuestaEnviada']) {
                $regenerados = Firmas::sincronizarDatos((int) $t['id'], Auth::id());
                $nota = $regenerados ? ' Como cambiaste la propuesta, se regeneró «' . implode('» y «', $regenerados) . '» y se pidieron de nuevo las firmas.' : '';
            } elseif ($enviar && !$errores && !Flujo::faltantesSinodo(['datos' => $datos] + $t)
                && ($art53 = Flujo::art53Pendiente(['datos' => $datos] + $t, PosgradoRepository::documentosVigentes((int) $t['id']), $fecha))) {
                $errores[] = 'Para esa fecha el Art. 53 del REA pide, ya validado: ' . implode(' y ', $art53) . '. Súbelo en tus requisitos o elige una fecha anterior.';
            } elseif ($enviar && !$errores && !Flujo::faltantesSinodo(['datos' => $datos] + $t)) {
                $t2 = PosgradoRepository::obtener((int) $t['id']);
                Firmas::emitir($t2, 'solicitud', Auth::id());
                Firmas::emitir($t2, 'visto_bueno', Auth::id());
                $nota = ' Enviamos la solicitud a tu director y el visto bueno a cada integrante de tu sínodo para que firmen en línea.';
            }
        } catch (Throwable $e) {
            error_log('Posgrado: no se enviaron a firma la solicitud o el visto bueno: ' . $e->getMessage());
            $errores[] = 'No se pudo enviar tu propuesta a firma; intenta de nuevo.';
        }
        $t = $this->sincronizar((int) $t['id']);
        $faltan = Flujo::faltantesSinodo($t);
        if ($errores) {
            flash('error', 'Guardamos tu avance, pero revisa: ' . implode(' ', array_slice($errores, 0, 3)) . $nota);
        } elseif ($faltan) {
            flash('exito', 'Guardamos tu avance. Aún falta: ' . implode(', ', array_slice($faltan, 0, 5)) . '.' . $nota);
        } elseif ($nota === '' && !$ev['propuestaEnviada']) {
            flash('exito', 'Propuesta completa y guardada. Cuando la revises, pulsa «Enviar a firma».');
        } else {
            flash('exito', 'Propuesta guardada.' . $nota);
        }
        redirigir($volver);
    }

    // ---------------------------------------------------------- examen previo

    /**
     * Propuesta del examen previo: fecha, hora, modalidad, modelo de tesis y sínodo. La capturan el egresado o su director o
     * codirector (la solicitud es del director); al enviarla, el director firma la solicitud de evaluación previa y cada
     * sinodal su visto bueno, desde su enlace personal.
     */
    public function previo(string $id): void
    {
        $t = $this->tramite($id);
        if (!PosgradoAccess::puedeCapturar($t)) {
            $this->prohibido('Edición de trámite ajeno o cerrado');
        }
        $volver = 'posgrado/tramite/' . (int) $t['id'] . '#previo-propuesta';
        [$ev] = $this->evaluar($t);
        $pv = $ev['previo'];
        if ($pv['hecho'] || $pv['programado']) {
            flash('error', $pv['programado'] ? 'Tu examen previo ya está programado. Si necesitas un cambio, pídelo a la Auxiliar de Estudios Avanzados.' : 'Tu examen previo ya quedó registrado.');
            redirigir($volver);
        }
        $entrada = is_array($_POST['m'] ?? null) ? $_POST['m'] : [];
        $miembros = [];
        $errores = [];
        for ($n = 0; $n < Catalogo::PREVIO_MAX_SINODALES; $n++) {
            $m = is_array($entrada[$n] ?? null) ? $entrada[$n] : [];
            $nombre = self::linea($m['nombre'] ?? '', 150);
            $correo = strtolower(self::linea($m['correo'] ?? '', 120));
            if ($nombre === '' && $correo === '') {
                continue;   // los renglones vacíos no se guardan: los integrantes quedan seguidos (posición = renglón del formato)
            }
            if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                $errores[] = 'Revisa el correo de ' . ($nombre !== '' ? $nombre : 'un integrante') . '.';
                $correo = '';
            }
            $tipoM = array_key_exists((string) ($m['tipo'] ?? ''), Catalogo::tiposSinodo()) ? (string) $m['tipo'] : '';
            $miembros[] = [
                'nombre' => $nombre,
                'tipo' => $tipoM,
                'correo' => $correo,
                'externo' => $tipoM === 'externo' ? 1 : 0,
            ];
        }
        $nombres = array_filter(array_map(static fn(array $m): string => mb_strtolower($m['nombre']), $miembros));
        if (count($nombres) !== count(array_unique($nombres))) {
            $errores[] = 'Hay un nombre repetido en el sínodo.';
        }
        $correos = array_filter(array_column($miembros, 'correo'));
        if (count($correos) !== count(array_unique($correos))) {
            $errores[] = 'Hay un correo repetido en el sínodo: cada integrante necesita el suyo para firmar.';
        }
        $errores = array_merge($errores, Comites::problemas($miembros, $t['datos']['interesado'] ?? [], 'previo'));
        $fecha = self::linea($_POST['fecha'] ?? '', 10);
        $hora = self::linea($_POST['hora'] ?? '', 5);
        $modalidad = in_array($_POST['modalidad'] ?? '', ['presencial', 'en_linea'], true) ? (string) $_POST['modalidad'] : '';
        // En línea: solo si se habilitó en este trámite; una propuesta que ya se envió en línea se conserva.
        if ($modalidad === 'en_linea' && !ReglasExamen::enLinea('posgrado', 'previo', (int) $t['id']) && !($pv['propuestaEnviada'] && ($t['datos']['previo']['modalidad'] ?? '') === 'en_linea')) {
            $errores[] = ReglasExamen::errorEnLinea('posgrado');
            $modalidad = '';
        }
        if ($this->post('enviar') === '1' && !$pv['propuestaEnviada'] && ($cerrado = ReglasExamen::errorPeriodo('posgrado', 'previo')) !== null) {
            $errores[] = $cerrado;
        }
        $plataforma = $modalidad === 'en_linea' ? self::linea($_POST['plataforma'] ?? '', 80) : '';
        $modelo = array_key_exists((string) ($_POST['modelo'] ?? ''), Catalogo::modelosPrevio()) ? (string) $_POST['modelo'] : '';
        $hoy = new \DateTimeImmutable('today');
        $minima = Calendario::agregarHabiles($hoy, Catalogo::PREVIO_DIAS_MINIMOS);
        $fechaAntes = (string) ($t['datos']['previo']['fecha'] ?? '');
        if (!$pv['requisitosOk']) {
            $fecha = $hora = '';
        }
        if ($fecha !== '' && !self::fechaValida($fecha)) {
            $errores[] = 'La fecha no es válida.';
            $fecha = '';
        } elseif ($fecha !== '' && $fecha !== $fechaAntes && $fecha < $minima->format('Y-m-d')) {
            $sugerida = Calendario::agregarHabiles($hoy, Catalogo::PREVIO_DIAS_SUGERIDOS);
            $errores[] = 'El examen previo debe quedar al menos a ' . Catalogo::PREVIO_DIAS_MINIMOS . ' días hábiles de la entrega total de requisitos: elige el ' . Flujo::fechaLarga($minima->format('Y-m-d'))
                . ' o después (te sugerimos del ' . Flujo::fechaLarga($sugerida->format('Y-m-d')) . ' en adelante).';
            $fecha = '';
        } elseif ($fecha !== '' && !Calendario::esHabil(new \DateTimeImmutable($fecha))) {
            $errores[] = 'Elige un día hábil (de lunes a viernes).';
            $fecha = '';
        }
        if ($hora !== '' && (!self::horaValida($hora) || $hora < '07:00' || $hora > '20:00')) {
            $errores[] = 'Elige una hora entre las 07:00 y las 20:00.';
            $hora = '';
        }
        $datos = $t['datos'];
        $datos['previo'] = ['ruta' => 'plataforma', 'miembros' => $miembros, 'fecha' => $fecha, 'hora' => $hora, 'modalidad' => $modalidad, 'plataforma' => $plataforma, 'modelo' => $modelo];
        $hitos = PosgradoRepository::hitos((int) $t['id']);
        $bloqueos = Firmas::bloqueos(['datos' => $datos] + $t, $hitos);
        if ($bloqueos) {
            flash('error', 'No guardamos los cambios: ya firmaron todos «' . implode('», «', $bloqueos) . '». Si hay que cambiar algo, pide a la Auxiliar de Estudios Avanzados que devuelva la propuesta.');
            redirigir($volver);
        }
        PosgradoRepository::guardarDatos((int) $t['id'], $datos);
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'captura', 'Propuesta del examen previo guardada.');
        $nota = '';
        try {
            if ($pv['propuestaEnviada']) {
                $regenerados = Firmas::sincronizarDatos((int) $t['id'], Auth::id());
                $nota = $regenerados ? ' Como cambió la propuesta, se regeneró «' . implode('» y «', $regenerados) . '» y se pidieron de nuevo las firmas.' : '';
            } elseif ($this->post('enviar') === '1' && !$errores && !Flujo::faltantesPrevio(['datos' => $datos] + $t) && !Flujo::faltantesDatosPrevio(['datos' => $datos] + $t)) {
                $t2 = PosgradoRepository::obtener((int) $t['id']);
                Firmas::emitir($t2, 'solicitud_previo', Auth::id());
                Firmas::emitir($t2, 'vb_previo', Auth::id());
                $nota = ' Enviamos al director la solicitud de evaluación previa y a cada integrante del sínodo el visto bueno, para que firmen en línea.';
                if (!PosgradoAccess::esDueno($t)) {
                    Aviso::egresado($t2, 'Tu propuesta del examen previo se envió a firma', 'Tu ' . (PosgradoAccess::rolDireccion($t) === 'codirector' ? 'codirector(a)' : 'director(a)') . ' envió a firma la propuesta de tu examen previo. Sigue el avance en tu trámite ' . $t2['folio'] . '.');
                }
            }
        } catch (Throwable $e) {
            error_log('Posgrado: no se envió a firma la propuesta del previo: ' . $e->getMessage());
            $errores[] = 'No se pudo enviar la propuesta a firma; intenta de nuevo.';
        }
        $t = $this->sincronizar((int) $t['id']);
        $faltan = array_merge(Flujo::faltantesDatosPrevio($t), Flujo::faltantesPrevio($t));
        if ($errores) {
            flash('error', 'Guardamos el avance, pero revisa: ' . implode(' ', array_slice($errores, 0, 3)) . $nota);
        } elseif ($faltan) {
            flash('exito', 'Guardamos el avance. Aún falta: ' . implode(', ', array_slice($faltan, 0, 5)) . '.' . $nota);
        } elseif ($nota === '' && !$pv['propuestaEnviada']) {
            flash('exito', 'Propuesta completa y guardada. Cuando la revisen, pulsen «Guardar y enviar a firma».');
        } else {
            flash('exito', 'Propuesta guardada.' . $nota);
        }
        redirigir($volver);
    }

    /** Recordatorio a quien no ha hecho su parte (firmante, Coordinación, la Auxiliar de Estudios Avanzados o el egresado). */
    public function recordar(string $id): void
    {
        $t = $this->tramite($id);
        $rolDireccion = PosgradoAccess::rolDireccion($t);
        $quien = PosgradoAccess::esDueno($t) ? 'egresado' : ($rolDireccion !== null ? 'direccion' : 'personal');
        if ($quien === 'personal' && !PosgradoAccess::esPersonalOperativo()) {
            $this->prohibido('Recordatorio en trámite ajeno');
        }
        $volver = $this->volverA($t);
        if ($t['estado'] !== 'abierto') {
            flash('error', $t['estado'] === 'abandonado' ? 'Este trámite está en pausa: no se envían recordatorios hasta que se retome.' : 'El trámite ya no está abierto.');
            redirigir($volver);
        }
        [$ev] = $this->evaluar($t);
        $u = Auth::usuario();
        $remitente = match ($quien) {
            'egresado' => trim((string) ($t['datos']['interesado']['nombre'] ?? $u['nombre'] ?? '')) . ' (egresado)',
            'direccion' => trim((string) ($u['nombre'] ?? '')) . ' (' . ($rolDireccion === 'codirector' ? 'codirector' : 'director') . ' de tesis)',
            default => trim((string) ($u['nombre'] ?? '')) . ' (Auxiliar de Estudios Avanzados)',
        };
        try {
            flash('exito', Recordatorios::enviar($t, $ev, $quien, preg_replace('/[^a-z0-9]/', '', (string) $this->post('a')) ?? '', Auth::id(), $remitente));
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir($volver);
    }

    // ------------------------------------------------------------ firmantes

    /** La firma pedida en este trámite (para reenviar o corregir el correo). */
    private function firmaDe(array $t, string $firmaId): array
    {
        $f = ctype_digit($firmaId) && strlen($firmaId) < 19 ? Firmas::una((int) $firmaId) : null;
        if ($f === null || (int) $f['tramite_id'] !== (int) $t['id'] || $f['estado'] === 'cancelada') {
            $this->noEncontrado();
        }
        return $f;
    }

    /** Reenviar el enlace a un firmante (el egresado, su dirección de tesis o el personal que opera): token nuevo, el anterior deja de servir. */
    public function reenviar(string $id, string $firmaId): void
    {
        $t = $this->tramite($id);
        if (!PosgradoAccess::puedeCapturar($t) && !PosgradoAccess::esPersonalOperativo()) {
            $this->prohibido('Reenvío de firma en trámite ajeno');
        }
        if ($t['estado'] !== 'abierto') {
            flash('error', $t['estado'] === 'abandonado' ? 'Este trámite está en pausa: no se envían enlaces ni recordatorios hasta que se retome.' : 'El trámite ya no está abierto.');
            redirigir($this->volverA($t));
        }
        $f = $this->firmaDe($t, $firmaId);
        $volver = $this->volverA($t);
        try {
            Firmas::reenviar($f, $t, Auth::id());
            flash('exito', 'Reenviamos el enlace a ' . $f['nombre'] . '. El enlace anterior ya no funciona.');
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirigir($volver);
    }

    /** Corregir el correo de un firmante que aún no firma. */
    public function correo(string $id, string $firmaId): void
    {
        $t = $this->tramite($id);
        if (!PosgradoAccess::puedeEditar($t) && !PosgradoAccess::esPersonalOperativo()) {
            $this->prohibido('Corrección de correo en trámite ajeno');
        }
        if ($t['estado'] !== 'abierto') {
            flash('error', $t['estado'] === 'abandonado' ? 'Este trámite está en pausa: no se envían enlaces ni recordatorios hasta que se retome.' : 'El trámite ya no está abierto.');
            redirigir($this->volverA($t));
        }
        $f = $this->firmaDe($t, $firmaId);
        try {
            Firmas::corregirCorreo($f, $t, $this->post('email'), Auth::id());
            flash('exito', 'Corregimos el correo de ' . $f['nombre'] . ' y le enviamos un enlace nuevo.');
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        $this->sincronizar((int) $t['id']);
        redirigir($this->volverA($t));
    }

    private function volverA(array $t): string
    {
        $ancla = preg_replace('/[^a-z0-9_-]/', '', (string) ($_POST['volver'] ?? ''));
        $propio = PosgradoAccess::esDueno($t) || PosgradoAccess::rolDireccion($t) !== null || ($_POST['desde'] ?? '') === 'tramite';
        return ($propio ? 'posgrado/tramite/' : 'posgrado/gestion/') . (int) $t['id'] . ($ancla !== '' ? '#' . $ancla : '');
    }

    // -------------------------------------------------------------- documentos

    public function subir(string $id, string $clave): void
    {
        $t = $this->tramite($id);
        if (!PosgradoAccess::puedeCapturar($t)) {
            $this->prohibido('Subida a trámite ajeno o cerrado');
        }
        [$ev] = $this->evaluar($t);
        // Mientras va en el previo, sus requisitos se suben desde «Examen previo» (los tres compartidos cuentan después).
        $dePrevio = !$ev['hecho'][0] && isset($ev['previo']['requisitos'][$clave]);
        $req = $dePrevio ? $ev['previo']['requisitos'][$clave] : ($ev['requisitos'][$clave] ?? null);
        if ($req === null || $req['tipo'] !== 'pdf') {
            $this->noEncontrado();
        }
        $volver = 'posgrado/tramite/' . (int) $t['id'] . '#' . ($dePrevio ? 'prev-' : 'req-') . $clave;
        // Los documentos del Art. 53 pueden hacerse necesarios después del cotejo, si la fecha del examen cae en otro plazo.
        if (($ev['hecho'][1] || isset($ev['hitos']['cotejo'])) && !str_starts_with((string) $req['aplica'], 'art53')) {
            flash('error', 'Tus requisitos ya se cotejaron; ya no se pueden reemplazar.');
            redirigir($volver);
        }
        if ($req['estado'] === 'validado') {
            flash('error', 'Ese documento ya fue validado.');
            redirigir($volver);
        }
        $maxMb = $clave === 'trabajo_digital' ? max(30, self::maxMb()) : self::maxMb();   // la tesis pesa más que un escaneo
        $errorSubida = (int) ($_FILES['archivo']['error'] ?? UPLOAD_ERR_OK);
        if (!empty($_FILES['archivo']) && ((int) ($_FILES['archivo']['size'] ?? 0) > $maxMb * 1048576 || in_array($errorSubida, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true))) {
            flash('error', 'El PDF pesa más de ' . $maxMb . ' MB. Escanéalo con menor resolución o comprímelo antes de subirlo.');
            redirigir($volver);
        }
        try {
            $ruta = guardar_archivo('archivo', 'posgrado/' . (int) $t['id'], ['pdf']);
        } catch (InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            redirigir($volver);
        } catch (Throwable $e) {
            error_log('Posgrado: error al guardar archivo: ' . $e->getMessage());
            flash('error', 'No se pudo guardar el archivo. Intenta de nuevo.');
            redirigir($volver);
        }
        if ($ruta === null) {
            flash('error', 'Selecciona un archivo PDF.');
            redirigir($volver);
        }
        $absoluta = rtrim((string) App::config('archivos.storage'), '/\\') . '/' . $ruta;
        $huella = is_file($absoluta) ? (string) hash_file('sha256', $absoluta) : null;
        $nombre = mb_substr((string) ($_FILES['archivo']['name'] ?? 'documento.pdf'), 0, 255);
        PosgradoRepository::registrarDocumento((int) $t['id'], $clave, 'pdf', 'borrador', $ruta, $nombre, $huella, Auth::id());
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'documento', 'Documento subido (por enviar): ' . $req['nombre']);
        Audit::record('posgrado::subir', 'correcto', 'Trámite ' . (int) $t['id'] . ' · ' . $clave);
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Guardamos «' . $req['nombre'] . '». Cuando quieras, pulsa «Enviar a validación» para que lo revise la Auxiliar de Estudios Avanzados.');
        redirigir($volver);
    }

    /** Manda a la Auxiliar de Estudios Avanzados todo lo que está «por enviar». */
    /** Buscador de profesores para el sínodo y la dirección de tesis (SelectorPersonas). */
    public function personas(): void
    {
        $this->privado();
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
        $salida = [];
        if (mb_strlen($q) >= 2 && !\App\Core\AccessControl::limited('pos_personas:' . (int) Auth::id(), 120, 300)) {
            $donde = [];
            $p = [];
            foreach (array_slice(preg_split('/\s+/u', $q) ?: [], 0, 5) as $palabra) {
                $like = '%' . strtr($palabra, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
                $donde[] = '(nombre LIKE ? OR email LIKE ?)';
                array_push($p, $like, $like);
            }
            $salida = \App\Core\Database::todas("SELECT nombre, grado, genero, email FROM usuarios WHERE activo = 1 AND rol IN ('profesor','coordinador','titular') AND " . implode(' AND ', $donde) . ' ORDER BY nombre LIMIT 10', $p);
        }
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode($salida, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function enviar(string $id): void
    {
        $t = $this->tramite($id);
        if (!PosgradoAccess::puedeCapturar($t)) {
            $this->prohibido('Envío de trámite ajeno o cerrado');
        }
        $volver = 'posgrado/tramite/' . (int) $t['id'] . '#checklist';
        $claves = PosgradoRepository::enviarBorradores((int) $t['id']);
        if (!$claves) {
            flash('error', 'No hay documentos por enviar.');
            redirigir($volver);
        }
        $nombres = implode('; ', array_map([Catalogo::class, 'nombreDocumento'], $claves));
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'documento', 'Enviado a validación: ' . $nombres);
        Audit::record('posgrado::enviar', 'correcto', 'Trámite ' . (int) $t['id'] . ' · ' . count($claves));
        $t = $this->sincronizar((int) $t['id']);
        Aviso::apoyo($t, 'Documentos por validar · ' . $t['folio'], (count($claves) === 1 ? 'Hay 1 documento' : 'Hay ' . count($claves) . ' documentos') . ' por validar: ' . $nombres . '.');
        flash('exito', count($claves) === 1 ? 'Enviado a validación.' : 'Enviados ' . count($claves) . ' documentos a validación.');
        redirigir($volver);
    }

    public function sicde(string $id): void
    {
        $t = $this->tramite($id);
        if (!PosgradoAccess::puedeEditar($t)) {
            $this->prohibido('Edición de trámite ajeno o cerrado');
        }
        $volver = 'posgrado/tramite/' . (int) $t['id'] . '#cierre';
        [$ev] = $this->evaluar($t);
        if (!$ev['aprobado']) {
            flash('error', 'El folio del SICDE se captura después de aprobar tu examen.');
            redirigir($volver);
        }
        $folio = strtoupper(self::linea($_POST['folio_sicde'] ?? '', 40));
        if (!preg_match('/^[A-Z0-9][A-Z0-9\-\/]{3,39}$/D', $folio)) {
            flash('error', 'Escribe el folio tal como te lo dio el SICDE (letras, números y guiones).');
            redirigir($volver);
        }
        $datos = $t['datos'];
        $datos['cierre'] = ['folio_sicde' => $folio, 'capturado_en' => date('Y-m-d H:i:s')];
        PosgradoRepository::guardarDatos((int) $t['id'], $datos);
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'sicde', 'Folio de seguimiento del SICDE registrado.');
        Audit::record('posgrado::sicde', 'correcto', 'Trámite ' . (int) $t['id']);
        $this->sincronizar((int) $t['id']);
        flash('exito', 'Folio registrado. La Auxiliar de Estudios Avanzados integrará tu expediente.');
        redirigir($volver);
    }

    // ------------------------------------------------------------ descargas

    /** Vista previa (sin firmas) de los formatos del egresado, generada al vuelo con sus datos; no se firma ni se sube. */
    public function formato(string $id, string $clave): void
    {
        $t = $this->tramite($id);
        if (!isset(Catalogo::formatosEgresado()[$clave])) {
            $this->noEncontrado();
        }
        try {
            [$bytes, $nombre] = Formatos::generar($clave, $t, PosgradoRepository::hitos((int) $t['id']));
        } catch (Throwable $e) {
            if (!$e instanceof \RuntimeException) {
                error_log('Posgrado: no se pudo generar ' . $clave . ': ' . $e->getMessage());
            }
            flash('error', $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo generar el formato. Intenta de nuevo.');
            redirigir('posgrado/tramite/' . (int) $t['id']);
        }
        PosgradoRepository::evento((int) $t['id'], Auth::id(), 'formato', 'Vista previa: ' . Catalogo::formatosEgresado()[$clave], false);
        $this->enviarBytes($bytes, 'Vista_previa_' . $nombre, 'application/pdf', true);
    }

    /** PDF que subió el egresado: lo ve él y el personal. */
    public function documento(string $id): void
    {
        $d = ctype_digit($id) && strlen($id) < 19 ? PosgradoRepository::documento((int) $id) : null;
        if ($d === null || empty($d['ruta'])) {
            $this->noEncontrado();
        }
        $t = $this->tramite((string) $d['tramite_id']);
        // Lo que aún no se envía a validación solo lo abren el egresado y su dirección.
        if ($d['estado'] === 'borrador' && !PosgradoAccess::esDueno($t) && PosgradoAccess::rolDireccion($t) === null) {
            $this->noEncontrado();
        }
        Audit::record('posgrado::documento', 'atendido', 'Documento ' . (int) $d['id']);
        $this->enviarArchivo((string) $d['ruta'], $t['folio'] . '_' . $d['clave'] . '.pdf', true);
    }

    /** Oficio o constancia emitido por la plataforma. */
    public function generado(string $id): void
    {
        $g = ctype_digit($id) && strlen($id) < 19 ? PosgradoRepository::generado((int) $id) : null;
        if ($g === null) {
            $this->noEncontrado();
        }
        $t = $this->tramite((string) $g['tramite_id']);
        // Lo que firma la Coordinación se entrega al egresado hasta que está firmado.
        if (!PosgradoAccess::esPersonal() && (int) \App\Core\Database::valor("SELECT COUNT(*) FROM pos_firmas WHERE generado_id = ? AND rol IN ('coordinacion', 'direccion_fi') AND estado = 'pendiente'", [(int) $g['id']]) > 0) {
            $this->noEncontrado();
        }
        Audit::record('posgrado::generado', 'atendido', 'Generado ' . (int) $g['id']);
        $this->enviarArchivo((string) $g['ruta'], $g['clave'] . '_' . $t['folio'] . '.pdf', true);
    }
    /** Expediente digital: lo que subieron y validaron, más los oficios generados, en un solo ZIP (sin copias de papel). */
    public function expedienteZip(string $id): void
    {
        $t = $this->tramite($id);
        $personal = PosgradoAccess::esPersonal();
        if (!$personal && !PosgradoAccess::esDueno($t)) {
            $this->noEncontrado();
        }
        $base = rtrim((string) App::config('archivos.storage'), '/\\');
        $nombre = static fn(string $s): string => trim((string) preg_replace('/[^\p{L}\p{N} ]+/u', '', $s));
        $entradas = [];
        $reqs = Catalogo::requisitos();
        foreach (PosgradoRepository::documentosVigentes((int) $t['id']) as $clave => $d) {
            if (empty($d['ruta']) || $d['estado'] === 'borrador') {
                continue;
            }
            $n = (string) ($reqs[$clave]['n'] ?? '0');
            $entradas['requisitos/' . (ctype_digit($n) ? str_pad($n, 2, '0', STR_PAD_LEFT) : $n) . ' ' . $nombre(Catalogo::nombreDocumento((string) $clave))
                . ($d['estado'] === 'validado' ? '' : ' (sin validar)') . '.pdf'] = (string) $d['ruta'];
        }
        $firmas = Firmas::estado((int) $t['id']);
        foreach (PosgradoRepository::generadosVigentes((int) $t['id']) as $clave => $g) {
            $lista = $firmas[$clave]['firmas'] ?? [];
            if (!$personal && array_filter($lista, static fn(array $f): bool => in_array($f['rol'], ['coordinacion', 'direccion_fi'], true) && $f['estado'] === 'pendiente')) {
                continue;
            }
            $entradas['oficios/' . $nombre(Firmas::nombreDocumento((string) $clave)) . (($firmas[$clave]['completo'] ?? true) ? '' : ' (en firma)') . '.pdf'] = (string) $g['ruta'];
        }
        $tmp = tempnam(sys_get_temp_dir(), 'pexp');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('No se pudo preparar el ZIP.');
        }
        $zip->addFromString('LEEME.txt', 'Expediente digital ' . $t['folio'] . ' · generado el ' . date('d/m/Y H:i') . " en Traza FI\r\n\r\n" . implode("\r\n", array_keys($entradas)) . "\r\n");
        foreach ($entradas as $en => $ruta) {
            if (is_file($base . '/' . ltrim($ruta, '/'))) {
                $zip->addFile($base . '/' . ltrim($ruta, '/'), $en);
            }
        }
        $zip->close();
        Audit::record('posgrado::expediente_zip', 'atendido', 'Trámite ' . (int) $t['id'] . ' · ' . count($entradas) . ' archivo(s)');
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="Expediente_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $t['folio']) . '.zip"');
        header('Content-Length: ' . filesize($tmp));
        header('Cache-Control: no-store');
        readfile($tmp);
        @unlink($tmp);
        exit;
    }

    // --------------------------------------------- dejar (borrar o pausar) y retomar

    /** Trámite del egresado con sesión; a cualquier otra persona (personal incluido) le responde 404. */
    private function propio(string $id): array
    {
        $t = ctype_digit($id) && strlen($id) < 19 ? PosgradoRepository::obtener((int) $id) : null;
        if ($t === null || !PosgradoAccess::esDueno($t)) {
            $this->noEncontrado();
        }
        return $t;
    }

    /** @var array<string,string> folio => 'borrado'|'abandonado' */
    private array $dejados = [];

    /** Deja los trámites activos tras la confirmación; si algo cambió, vuelve a la confirmación sin tocar nada. */
    private function dejarActivos(array $activos, string $volver, string $motivo): void
    {
        if ($this->post('entiendo') !== '1') {
            flash('error', 'Marca la casilla «Entiendo…» para confirmar.');
            redirigir($volver);
        }
        $esperado = is_array($_POST['plan'] ?? null) ? $_POST['plan'] : [];
        $lista = [];
        foreach ($activos as $a) {
            $a = PosgradoRepository::obtener((int) $a['id']);
            if ($a === null || ($esperado[(string) $a['id']] ?? '') !== Abandono::plan($a)['accion']) {
                flash('error', 'Algo cambió mientras confirmabas. Revisa de nuevo qué pasará con tu trámite actual.');
                redirigir($volver);
            }
            $lista[] = $a;
        }
        if (count($esperado) !== count($lista)) {
            flash('error', 'Algo cambió mientras confirmabas. Revisa de nuevo qué pasará con tu trámite actual.');
            redirigir($volver);
        }
        foreach ($lista as $a) {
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

    /** @return array<int,array{t:array,plan:array,nombre:string}> */
    private function planesActivos(): array
    {
        $r = [];
        foreach (Abandono::activos(Auth::id()) as $a) {
            $a = PosgradoRepository::obtener((int) $a['id']);
            if ($a !== null) {
                $r[] = ['t' => $a, 'plan' => Abandono::plan($a), 'nombre' => Abandono::nombreModalidad($a)];
            }
        }
        return $r;
    }

    public function dejarForm(string $id): void
    {
        $this->privado();
        $t = $this->propio($id);
        if (($imp = Abandono::impedimento($t)) !== null) {
            flash('error', $imp);
            redirigir('posgrado/tramite/' . (int) $t['id']);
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
        $volver = 'posgrado/tramite/' . (int) $t['id'] . '/dejar';
        if (($imp = Abandono::impedimento($t)) !== null) {
            flash('error', $imp);
            redirigir('posgrado/tramite/' . (int) $t['id']);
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
            ? 'Borramos tu trámite ' . $t['folio'] . '. Puedes comenzar uno nuevo cuando quieras.'
            : 'Tu trámite ' . $t['folio'] . ' quedó en pausa. Lo encuentras en «Abandonadas» y puedes retomarlo cuando quieras.');
        redirigir('posgrado');
    }

    /** Confirmación de «un trámite activo a la vez» al comenzar uno nuevo. */
    public function cambio(): void
    {
        $this->privado();
        if (!PosgradoAccess::puedeIniciar()) {
            $this->noEncontrado();
        }
        $actuales = $this->planesActivos();
        if (!$actuales) {
            redirigir('posgrado#comenzar');
        }
        $this->vista('cambio', [
            'titulo' => 'Comenzar otro trámite',
            'modo' => 'iniciar', 'destinoNombre' => 'un trámite nuevo',
            'accion' => 'posgrado/iniciar', 'volver' => 'posgrado/tramite/' . (int) $actuales[0]['t']['id'],
            'actuales' => $actuales, 'ocultos' => ['acepto' => '1'],
        ]);
    }

    public function retomarForm(string $id): void
    {
        $this->privado();
        $t = $this->propio($id);
        if ($t['estado'] !== 'abandonado') {
            redirigir('posgrado/tramite/' . (int) $t['id']);
        }
        $this->vista('cambio', [
            'titulo' => 'Retomar mi trámite',
            'modo' => 'retomar', 'destinoNombre' => 'tu trámite ' . $t['folio'] . ' (' . Abandono::nombreModalidad($t) . ')',
            'accion' => 'posgrado/tramite/' . (int) $t['id'] . '/retomar', 'volver' => 'posgrado',
            'actuales' => $this->planesActivos(), 'ocultos' => [],
        ]);
    }

    public function retomar(string $id): void
    {
        $t = $this->propio($id);
        if ($t['estado'] !== 'abandonado') {
            flash('error', 'Este trámite no está en pausa.');
            redirigir('posgrado/tramite/' . (int) $t['id']);
        }
        $volver = 'posgrado/tramite/' . (int) $t['id'] . '/retomar';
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
            redirigir('posgrado');
        }
        flash('exito', ($activos ? $this->resumenDejados() . ' ' : '') . 'Retomaste tu trámite justo donde se quedó.');
        redirigir('posgrado/tramite/' . (int) $t['id']);
    }
}
