<?php
declare(strict_types=1);

namespace App\Modules\Posgrado\Services;

use App\Core\LemaAnual;
use App\Modules\Posgrado\Catalogo;
use App\Modules\Posgrado\Configuracion;
use App\Modules\Posgrado\Flujo;
use App\Modules\Titulacion\Services\Hoja;
use RuntimeException;

/**
 * Formatos y oficios del trámite de evaluación de grado sobre la hoja membretada de la Facultad
 * (App\Modules\Titulacion\Services\Hoja). La redacción reproduce los machotes de formulariosPosgrado/:
 *
 *  voto                   R 7 VOTO APROBATORIO.docx
 *  datos_interesado       R 24 Formato de Datos del interesado.pdf
 *  solicitud              1.1 OFICIO DE SOLICITUD DE EVALUACIÓN DE GRADO.docx
 *  visto_bueno            1.2 VISTO BUENO.docx
 *  cotejo                 1 OFICIO DE COTEJO DE ENTREGA TOTAL DE REQUISITOS PARA EXAMEN DE GRADO.docx (+ anexo 3: PUNTOS A CONSIDERAR)
 *  invitaciones           2 oficios para sinodales.docx (una hoja por integrante)
 *  acuse                  3 ACUSE DE RECIBIDO DE OFICIOS DE CADA MIEMBRO DEL SINODO.docx
 *  notificacion           1.3 notificacion.docx
 *  constancias_revisores  4 Constancias REVISORES.docx (una hoja por integrante del sínodo definitivo)
 *  constancias_direccion  5 constancias TUTORES.docx (director, codirector y tutor)
 *  no_adeudo              Constancia No adeudo equipo y mobiliario.docx
 *  integracion            25. Formato de integración de expedientes (Posgrado)
 *
 * El QR de verificación de Hoja depende de tit_tramites (Verificacion::guardado), así que estas hojas se crean sin
 * folio de Titulación (Hoja::nueva('')) y llevan un pie propio con el folio del trámite de grado.
 *
 * Las firmas son en línea (Services\Firmas): al componer cada documento se anotan las «cajas» donde irá el sello de
 * cada firmante (página y coordenadas en mm) y, en el visto bueno, las casillas Sí/No de cada integrante.
 */
final class Formatos
{
    /** Alto que se deja sobre la línea de firma para el sello (SelloPdf mide 14 a 20 mm según sus renglones). */
    private const ESPACIO_SELLO = 21.0;
    private const ESPACIO_SELLO_COORDINACION = 24.0;
    /** Alto de un renglón del sínodo con sello (visto bueno y acuse) y ancho de su columna de firma (el sello mide 62 mm). */
    private const RENGLON_SELLO = 19.0;
    private const COLUMNA_SELLO = 64.0;

    /** @var array<string,array> cajas del documento que se está componiendo */
    private static array $cajas = [];

    public const NOMBRES = [
        'voto' => 'Voto aprobatorio', 'datos_interesado' => 'Formato de datos del interesado', 'solicitud' => 'Solicitud de evaluación de grado',
        'visto_bueno' => 'Visto bueno del sínodo', 'cotejo' => 'Oficio de cotejo', 'invitaciones' => 'Oficios de invitación al sínodo',
        'acuse' => 'Acuse de recibido de oficios', 'notificacion' => 'Notificación al director de tesis', 'constancias_revisores' => 'Constancias de revisores',
        'constancias_direccion' => 'Constancias de director, codirector y tutor', 'no_adeudo' => 'Constancia de no adeudo de equipo y mobiliario',
        'integracion' => 'Formato de integración de expediente',
        'revision' => 'Formato de revisión para autorización de evaluación de grado',
        'solicitud_previo' => 'Solicitud de evaluación previa', 'vb_previo' => 'Visto bueno para la evaluación previa',
        'invitaciones_previo' => 'Oficios de invitación al examen previo', 'acuse_previo' => 'Acuse de entrega de oficios de invitación del examen previo',
    ];

    private const IZQ = 25.0;
    private const ANCHO = 166.0;

    /**
     * @param array $t trámite (con 'datos', 'folio', 'alumno_genero') @param array $hitos hitos por clave
     * @return array{0:string,1:string} [bytes PDF, nombre de archivo]
     */
    public static function generar(string $clave, array $t, array $hitos = []): array
    {
        [$bytes, $nombre] = self::generarConCajas($clave, $t, $hitos);
        return [$bytes, $nombre];
    }

    /**
     * Como generar(), y además devuelve dónde va el sello de cada firmante:
     * ['coordinacion' => ['sellos' => [['p' => 0, 'x' => 108.0, 'y' => 201.3]]], 'director' => …, 'egresado' => …,
     *  'sinodal_0' … 'sinodal_6' => ['sellos' => […], 'marcas' => [['p'=>0,'y'=>…,'si'=>[x,x,x],'no'=>[x,x,x]]]],
     *  'paginas' => [n => página de la invitación del integrante n]]. Coordenadas en mm; y = borde inferior del sello.
     * @return array{0:string,1:string,2:array}
     */
    public static function generarConCajas(string $clave, array $t, array $hitos = []): array
    {
        self::$cajas = [];
        if (!isset(self::NOMBRES[$clave])) {
            throw new RuntimeException('Formato desconocido.');
        }
        $falta = self::impedimento($clave, $t, $hitos);
        if ($falta !== null) {
            throw new RuntimeException($falta);
        }
        $x = self::datosPara($clave, $t, $hitos);
        $pdf = match ($clave) {
            'solicitud_previo' => self::solicitudPrevio($x),
            'vb_previo' => self::vistoBueno($x),
            'invitaciones_previo' => self::invitaciones($x),
            'acuse_previo' => self::acuse($x),
            'voto' => self::voto($x),
            'datos_interesado' => self::datosInteresado($x),
            'solicitud' => self::solicitud($x),
            'visto_bueno' => self::vistoBueno($x),
            'cotejo' => self::cotejo($x, $hitos['cotejo']['datos'] ?? []),
            'invitaciones' => self::invitaciones($x),
            'acuse' => self::acuse($x),
            'notificacion' => self::notificacion($x),
            'constancias_revisores' => self::constanciasRevisores($x),
            'constancias_direccion' => self::constanciasDireccion($x),
            'no_adeudo' => self::noAdeudo($x),
            'integracion' => self::integracion($x),
            'revision' => self::revision($x, (array) ($hitos['revision']['datos']['marcas'] ?? [])),
        };
        self::pie($pdf, (string) ($t['folio'] ?? ''));
        $nombre = preg_replace('/[^A-Za-z0-9_-]+/', '_', self::NOMBRES[$clave]) . '_' . ($t['folio'] ?? 'PG') . '.pdf';
        $cajas = self::$cajas;
        self::$cajas = [];
        return [$pdf->Output('S'), $nombre, $cajas];
    }

    /** Qué falta capturar para generar el formato; null si se puede. */
    public static function impedimento(string $clave, array $t, array $hitos = []): ?string
    {
        if (Catalogo::esDePrevio($clave)) {
            if ($f = Flujo::faltantesDatosPrevio($t)) {
                return 'Para generar este formato faltan datos del interesado: ' . implode(', ', array_slice($f, 0, 5)) . '.';
            }
            if (in_array($clave, ['solicitud_previo', 'vb_previo'], true) && ($f = Flujo::faltantesPrevio($t))) {
                return 'Completa primero la propuesta del examen previo (falta: ' . implode(', ', array_slice($f, 0, 4)) . ').';
            }
            if (in_array($clave, ['invitaciones_previo', 'acuse_previo'], true) && !isset($hitos['programacion_previo'])) {
                return 'Registra primero la programación del examen previo.';
            }
            return null;
        }
        if ($clave === 'revision') {   // solo lleva el nombre del pasante y las casillas
            if (!isset($hitos['revision'])) {
                return 'Marca primero las casillas del formato de revisión.';
            }
            return trim((string) ($t['datos']['interesado']['nombre'] ?? '')) === '' ? 'Para generar este formato falta el nombre del interesado.' : null;
        }
        $faltan = Flujo::faltantesInteresado($t);
        if ($faltan && $clave !== 'no_adeudo') {
            return 'Para generar este formato faltan datos del interesado: ' . implode(', ', array_slice($faltan, 0, 5)) . (count($faltan) > 5 ? '…' : '') . '.';
        }
        if (in_array($clave, ['solicitud', 'visto_bueno'], true) && ($f = Flujo::faltantesSinodo($t))) {
            return 'Completa primero la propuesta de sínodo y fecha (falta: ' . implode(', ', array_slice($f, 0, 4)) . ').';
        }
        if ($clave === 'cotejo' && !isset($hitos['cotejo'])) {
            return 'Registra primero la fecha y hora del cotejo de originales.';
        }
        if (in_array($clave, ['invitaciones', 'acuse', 'notificacion'], true) && !isset($hitos['programacion'])) {
            return 'Registra primero la programación del examen (fecha, hora y lugar).';
        }
        if (in_array($clave, ['constancias_revisores', 'constancias_direccion', 'integracion'], true) && !in_array((string) ($hitos['resultado']['datos']['resultado'] ?? ''), ['unanimidad', 'mayoria'], true)) {
            return 'Registra primero el resultado aprobatorio del examen.';
        }
        return null;
    }

    // ---------------------------------------------------------------- utilidades

    private static function l1(string $s): string
    {
        return Hoja::l1($s);
    }

    private static function nuevo(): Hoja
    {
        // Sin folio de Titulación: ni QR ni «ID del proceso de titulación»; el pie propio lo pone self::pie().
        $pdf = Hoja::nueva('');
        $pdf->SetAutoPageBreak(true, 30);
        return $pdf;
    }

    /**
     * Folio del trámite de grado y número de página en la esquina inferior derecha de cada hoja. Hoja es final y su pie
     * no se puede cambiar, así que se escribe al final recorriendo las páginas ya compuestas.
     */
    private static function pie(Hoja $pdf, string $folio): void
    {
        $total = $pdf->PageNo();
        try {
            $prop = new \ReflectionProperty(\FPDF::class, 'page');
        } catch (\ReflectionException) {
            return;
        }
        $pdf->SetAutoPageBreak(false);
        $actual = $prop->getValue($pdf);
        for ($p = 1; $p <= $total; $p++) {
            $prop->setValue($pdf, $p);
            // Cambiar de fuente obliga a FPDF a escribir la selección en el contenido de esta página.
            $pdf->SetFont('Courier', '', 7);
            $pdf->SetFont('Helvetica', '', 7);
            $pdf->SetTextColor(90, 90, 90);
            $pdf->SetXY(111, 279.4 - 12);
            $texto = 'Folio del trámite de grado: ' . ($folio !== '' ? $folio : '—') . ($total > 1 ? '  ·  Hoja ' . $p . ' de ' . $total : '');
            $pdf->Cell(98, 4, self::l1($texto), 0, 0, 'R');
        }
        $prop->setValue($pdf, $actual);
        $pdf->SetTextColor(25, 25, 25);
    }

    private static function fecha(?string $iso = null, bool $cero = false): string
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso ?? date('Y-m-d'));
        return $f ? $f->format($cero ? 'd' : 'j') . ' de ' . Catalogo::MESES[(int) $f->format('n')] . ' de ' . $f->format('Y') : '';
    }

    /** Número en letras (1 a 2099), para las fechas de las constancias. */
    public static function letras(int $n): string
    {
        $u = ['', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez', 'once', 'doce', 'trece', 'catorce', 'quince',
            'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve', 'veinte', 'veintiuno', 'veintidós', 'veintitrés', 'veinticuatro', 'veinticinco',
            'veintiséis', 'veintisiete', 'veintiocho', 'veintinueve'];
        $d = [3 => 'treinta', 'cuarenta', 'cincuenta', 'sesenta', 'setenta', 'ochenta', 'noventa'];
        $c = [1 => 'ciento', 'doscientos', 'trescientos', 'cuatrocientos', 'quinientos', 'seiscientos', 'setecientos', 'ochocientos', 'novecientos'];
        if ($n <= 0) {
            return 'cero';
        }
        $partes = [];
        if ($n >= 1000) {
            $miles = intdiv($n, 1000);
            $partes[] = $miles === 1 ? 'mil' : self::letras($miles) . ' mil';
            $n %= 1000;
        }
        if ($n >= 100) {
            $partes[] = $n === 100 ? 'cien' : $c[intdiv($n, 100)];
            $n %= 100;
        }
        if ($n > 0) {
            $partes[] = $n < 30 ? $u[$n] : $d[intdiv($n, 10)] . ($n % 10 ? ' y ' . $u[$n % 10] : '');
        }
        return implode(' ', $partes);
    }

    /** «a los dos días del mes de octubre del año 2026» */
    private static function extiende(?string $iso, bool $anioEnLetras = false): string
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso ?? date('Y-m-d')) ?: new \DateTimeImmutable('today');
        $dia = (int) $f->format('j');
        $mes = Catalogo::MESES[(int) $f->format('n')];
        $anio = $anioEnLetras ? self::letras((int) $f->format('Y')) : $f->format('Y');
        return $anioEnLetras
            ? 'a los ' . self::letras($dia) . ' días de ' . $mes . ' del año ' . $anio
            : 'a los ' . self::letras($dia) . ' días del mes de ' . $mes . ' del año ' . $anio;
    }

    /** Periodo escolar de una fecha: agosto a enero es «B», febrero a julio es «A». */
    public static function periodo(?string $iso): string
    {
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $iso) ?: new \DateTimeImmutable('today');
        $m = (int) $f->format('n');
        $a = (int) $f->format('Y');
        return $m === 1 ? ($a - 1) . 'B' : $a . ($m >= 8 ? 'B' : 'A');
    }

    private static function persona(string $grado, string $nombre): string
    {
        return \App\Core\Persona::conGrado($grado, $nombre);
    }

    /** Datos comunes ya armados para la redacción. */
    /**
     * Datos de un formato: los del examen previo toman su propio sínodo (datos.previo) y su programación (programacion_previo);
     * sus integrantes no son propietarios ni suplentes.
     */
    public static function datosPara(string $clave, array $t, array $hitos): array
    {
        if (!Catalogo::esDePrevio($clave)) {
            return self::datos($t, $hitos);
        }
        $p = $t['datos']['previo'] ?? [];
        $tp = $t;
        $tp['datos']['sinodo'] = ['miembros' => $p['miembros'] ?? [], 'fecha' => $p['fecha'] ?? '', 'hora' => $p['hora'] ?? '', 'modalidad' => $p['modalidad'] ?? ''];
        $hp = $hitos;
        unset($hp['programacion'], $hp['resultado']);
        if (isset($hitos['programacion_previo'])) {
            $hp['programacion'] = $hitos['programacion_previo'];
        }
        $x = self::datos($tp, $hp);
        foreach ($x['miembros'] as $n => $m) {
            $x['miembros'][$n]['cargo'] = 'Integrante';
        }
        $x['previo'] = true;
        $x['vocal'] = null;
        $x['modelo'] = (string) ($p['modelo'] ?? '');
        $x['plataforma'] = (string) ($hitos['programacion_previo']['datos']['plataforma'] ?? $p['plataforma'] ?? '');
        return $x;
    }

    public static function datos(array $t, array $hitos): array
    {
        $i = $t['datos']['interesado'] ?? [];
        $s = $t['datos']['sinodo'] ?? [];
        $g = in_array($t['alumno_genero'] ?? null, ['masculino', 'femenino'], true) ? $t['alumno_genero'] : null;
        $f = static fn(string $m, string $fe, string $n) => $g === 'femenino' ? $fe : ($g === 'masculino' ? $m : $n);
        $prog = $hitos['programacion']['datos'] ?? [];
        $res = $hitos['resultado']['datos'] ?? [];
        $miembros = [];
        foreach (array_slice(array_values($s['miembros'] ?? []), 0, 7) as $n => $m) {
            $miembros[] = [
                'nombre' => trim((string) ($m['nombre'] ?? '')), 'tipo' => (string) ($m['tipo'] ?? ''),
                'etiqueta' => Catalogo::tipoMiembro((string) ($m['tipo'] ?? ''), (string) ($i['programa_siglas'] ?? '')),
                'cargo' => $n < 5 ? 'Propietario' : 'Suplente', 'externo' => !empty($m['externo']),
                'correo' => strtolower(trim((string) ($m['correo'] ?? ''))),
            ];
        }
        // Presidente y secretario (Art. 65): los del resultado si ya hubo examen; si no, los de la programación.
        $cargos = isset($res['presidente']) ? $res : $prog;
        foreach (['presidente' => 'Presidente', 'secretario' => 'Secretario'] as $k => $puesto) {
            if (isset($cargos[$k], $miembros[(int) $cargos[$k]])) {
                $miembros[(int) $cargos[$k]]['puesto'] = $puesto;
            }
        }
        $definitivo = [];
        foreach ((array) ($res['definitivo'] ?? []) as $n) {
            if (isset($miembros[(int) $n]) && $miembros[(int) $n]['nombre'] !== '') {
                $definitivo[] = $miembros[(int) $n];
            }
        }
        if (!$definitivo) {
            $definitivo = array_values(array_filter(array_slice($miembros, 0, 5), static fn(array $m): bool => $m['nombre'] !== ''));
        }
        $modalidad = (string) ($i['modalidad'] ?? '');
        return [
            'folio' => (string) ($t['folio'] ?? ''),
            'nombre' => trim((string) ($i['nombre'] ?? '')),
            'acentos' => ($i['acentos'] ?? '') === 'si' ? 'Sí' : (($i['acentos'] ?? '') === 'no' ? 'No' : ''),
            'cuenta' => (string) ($i['cuenta'] ?? ''),
            'programa' => trim((string) ($i['programa'] ?? '')),
            'siglas' => (string) ($i['programa_siglas'] ?? ''),
            'nivel' => (string) ($i['nivel'] ?? $t['nivel'] ?? 'maestria'),
            'plan' => (string) ($i['plan'] ?? ''),
            'telefono' => (string) ($i['telefono'] ?? ''),
            'correo' => (string) ($i['correo'] ?? ''),
            'ocupacion' => (string) ($i['ocupacion'] ?? ''),
            'periodo_inicio' => (string) ($i['periodo_inicio'] ?? ''),
            'titulo' => trim((string) ($i['titulo'] ?? '')),
            'modalidad' => $modalidad,
            'modalidad_nombre' => Catalogo::modalidades()[$modalidad] ?? '',
            'trabajo' => Catalogo::trabajo($modalidad),
            'fecha_previo' => (string) (($i['fecha_previo'] ?? '') ?: ($hitos['resultado_previo']['datos']['fecha'] ?? '')),
            'art53' => Flujo::tramoArt53((string) ($i['ultima_calificacion'] ?? ''), (string) ($res['fecha'] ?? $prog['fecha'] ?? '')) > 0,
            'director' => self::persona((string) ($i['director_grado'] ?? ''), (string) ($i['director_nombre'] ?? '')),
            'director_correo' => strtolower(trim((string) ($i['director_correo'] ?? ''))),
            'codirector' => self::persona((string) ($i['codirector_grado'] ?? ''), (string) ($i['codirector_nombre'] ?? '')),
            'tutor' => self::persona((string) ($i['tutor_grado'] ?? ''), (string) ($i['tutor_nombre'] ?? '')),
            'egresado' => $f('el egresado', 'la egresada', 'el/la egresado/a'),
            'alumno_de' => $f('del alumno', 'de la alumna', 'del/de la alumno/a'),
            'interesado' => $f('del interesado', 'de la interesada', 'de la persona interesada'),
            'articulo' => $f('el', 'la', 'el/la'),
            'miembros' => $miembros,
            'definitivo' => $definitivo,
            'propuesta' => ['fecha' => (string) ($s['fecha'] ?? ''), 'hora' => (string) ($s['hora'] ?? ''), 'modalidad' => (string) ($s['modalidad'] ?? '')],
            // Modelo de tesis del examen de grado (tradicional o por artículo); si no se capturó, el del examen previo.
            'modelo' => (string) (($s['modelo'] ?? '') !== '' ? $s['modelo'] : ($t['datos']['previo']['modelo'] ?? '')),
            'prog' => ['fecha' => (string) ($prog['fecha'] ?? ''), 'hora' => (string) ($prog['hora'] ?? ''), 'lugar' => (string) ($prog['lugar'] ?? ''), 'modalidad' => (string) ($prog['modalidad'] ?? 'presencial')],
            'vocal' => ($prog['modalidad'] ?? '') !== 'virtual' && isset($t['id']) ? \App\Modules\Titulacion\Services\ReglasExamen::vocal((int) $t['id']) : null,
            'fecha_examen' => (string) ($res['fecha'] ?? $prog['fecha'] ?? ''),
            'firmante' => Configuracion::firmante(),
            'cargo' => Configuracion::cargo(),
        ];
    }

    private static function lugarFecha(Hoja $pdf, string $texto, float $y = 40.0): void
    {
        $pdf->SetY($y);
        $pdf->SetFont('Helvetica', '', 10.5);
        $pdf->Cell(0, 5, self::l1($texto), 0, 1, 'R');
        $pdf->Ln(5);
    }

    private static function tituloOficio(Hoja $pdf, string $texto, float $tam = 11.0): void
    {
        $pdf->SetFont('Helvetica', 'B', $tam);
        $pdf->MultiCell(0, 5.5, self::l1(mb_strtoupper($texto)), 0, 'C');
        $pdf->Ln(4);
    }

    private static function parrafo(Hoja $pdf, string $texto, float $tam = 10.5, float $despues = 3.0, string $alin = 'J'): void
    {
        $pdf->SetFont('Helvetica', '', $tam);
        $pdf->MultiCell(0, round($tam * 0.5, 2), self::l1($texto), 0, $alin);
        $pdf->Ln($despues);
    }

    /** Párrafo con fragmentos en negritas: lista de [texto, negritas]. */
    private static function mixto(Hoja $pdf, array $trozos, float $tam = 10.5, float $despues = 3.0): void
    {
        // FPDF no justifica con Write(); se usa alineación izquierda.
        foreach ($trozos as [$texto, $negritas]) {
            $pdf->SetFont('Helvetica', $negritas ? 'B' : '', $tam);
            $pdf->Write(5.3, self::l1($texto));
        }
        $pdf->Ln(5.3 + $despues);
    }

    private static function destinatario(Hoja $pdf, array $lineas, string $presente = 'P r e s e n t e.', float $despues = 4.0): void
    {
        $pdf->SetFont('Helvetica', 'B', 10.5);
        foreach ($lineas as $l) {
            $pdf->MultiCell(0, 5.2, self::l1($l), 0, 'L');
        }
        if ($presente !== '') {
            $pdf->Cell(0, 5.2, self::l1($presente), 0, 1);
        }
        $pdf->Ln($despues);
    }

    /** «A T E N T A M E N T E», lema, leyenda del año y firma de la Coordinación de Estudios Avanzados. */
    private static function firmaCoordinacion(Hoja $pdf, array $x, float $espacio = 18.0, ?array $cargo = null): void
    {
        self::firma($pdf, $x['firmante'], $cargo ?? [$x['cargo']], $espacio, true, 'coordinacion');
    }

    /** Quien firma por la Coordinación de Estudios Avanzados nunca firma lo dirigido a sí misma: lo firma la Dirección. */
    private static function firmaDireccion(Hoja $pdf, float $espacio = 18.0): void
    {
        self::firma($pdf, self::nombreDirector(), [self::cargoDirector() . ' de la Facultad de Ingeniería'], $espacio, true, 'direccion_fi');
    }

    /**
     * ¿El correo es de quien firma por la Coordinación (ajuste o titular)? Se compara por correo, nunca por nombre; sin
     * correo no hay coincidencia.
     */
    public static function porDireccion(string $correo): bool
    {
        static $correos = null;
        $correo = strtolower(trim($correo));
        if ($correo === '') {
            return false;
        }
        try {
            $correos ??= \App\Modules\Posgrado\PosgradoAccess::correosCoordinacion();
        } catch (\Throwable) {
            $correos = [];
        }
        return in_array($correo, $correos, true);
    }

    /** «Dr. Nombre Apellidos» del Director o Directora vigente de la Facultad. */
    public static function nombreDirector(): string
    {
        try {
            $d = \App\Modules\Titulacion\Services\Autoridades::director();
        } catch (\Throwable) {
            $d = null;
        }
        return $d ? \App\Core\Persona::tratamiento($d) : 'Director de la Facultad de Ingeniería';
    }

    public static function cargoDirector(): string
    {
        try {
            $d = \App\Modules\Titulacion\Services\Autoridades::director();
        } catch (\Throwable) {
            $d = null;
        }
        return \App\Core\Persona::f($d ?? [], 'Director', 'Directora');
    }

    /** @param ?string $rol quien firma en línea sobre esta línea (se deja espacio para su sello y se anota su caja) */
    private static function firma(Hoja $pdf, string $nombre, array $cargo, float $espacio = 18.0, bool $lema = true, ?string $rol = null): void
    {
        if ($rol !== null) {
            $espacio = max($espacio, in_array($rol, ['coordinacion', 'direccion_fi'], true) ? self::ESPACIO_SELLO_COORDINACION : self::ESPACIO_SELLO);
        }
        $necesario = ($lema ? 22 : 6) + $espacio + 6 + 5 * count($cargo);
        if ($pdf->GetY() + $necesario > 279.4 - 30) {
            $pdf->AddPage();
            $pdf->SetY(40);
        }
        $pdf->Ln(4);
        if ($lema) {
            $pdf->SetFont('Helvetica', 'B', 10.5);
            $pdf->Cell(0, 5, 'A T E N T A M E N T E', 0, 1, 'C');
            $pdf->Cell(0, 5, self::l1('PATRIA, CIENCIA Y TRABAJO'), 0, 1, 'C');
            try {
                LemaAnual::imprimir($pdf);
            } catch (\Throwable) {
                // Sin base de datos (pruebas) no hay leyenda del año.
            }
        }
        $pdf->Ln($espacio);
        $y = $pdf->GetY();
        $pdf->SetDrawColor(70, 70, 70);
        $pdf->SetLineWidth(0.2);
        $pdf->Line(63, $y - 1, 153, $y - 1);
        if ($rol !== null) {
            self::$cajas[$rol]['sellos'][] = ['p' => $pdf->PageNo() - 1, 'x' => 108.0, 'y' => round($y - 2.5, 2)];
        }
        $pdf->SetFont('Helvetica', 'B', 10.5);
        $pdf->MultiCell(0, 5, self::l1($nombre), 0, 'C');
        $pdf->SetFont('Helvetica', '', 10);
        foreach ($cargo as $c) {
            $pdf->MultiCell(0, 4.8, self::l1($c), 0, 'C');
        }
    }

    private static function ccp(Hoja $pdf, array $lineas): void
    {
        $pdf->Ln(2.5);
        $pdf->SetFont('Helvetica', '', 8.5);
        foreach ($lineas as $l) {
            $pdf->Cell(0, 4, self::l1($l), 0, 1);
        }
    }

    /**
     * Tabla con encabezado verde y celdas que crecen con el texto.
     * @param array<int,array{0:string,1:float,2?:string}> $columnas [encabezado, ancho, alineación]
     * @param array<int,array<int,string>> $filas
     */
    /** @return array<int,array{p:int,y:float,h:float}> página (0 = primera), y superior y alto de cada renglón */
    private static function tabla(Hoja $pdf, array $columnas, array $filas, float $tam = 9.0, float $minimo = 6.0): array
    {
        $posiciones = [];
        $alto = 4.4;
        $encabezado = function () use ($pdf, $columnas, $tam, $alto): void {
            $pdf->SetFont('Helvetica', 'B', $tam);
            $lineas = 1;
            foreach ($columnas as $c) {
                $lineas = max($lineas, $pdf->renglones($c[1], self::l1($c[0])));
            }
            $h = $lineas * $alto + 1.6;
            $x = self::IZQ;
            $y = $pdf->GetY();
            $pdf->SetFillColor(...Hoja::VERDE);
            $pdf->SetTextColor(255, 255, 255);
            foreach ($columnas as $c) {
                $pdf->Rect($x, $y, $c[1], $h, 'DF');
                $pdf->SetXY($x, $y + 0.8);
                $pdf->MultiCell($c[1], $alto, self::l1($c[0]), 0, 'C');
                $x += $c[1];
            }
            $pdf->SetTextColor(25, 25, 25);
            $pdf->SetXY(self::IZQ, $y + $h);
        };
        $pdf->SetDrawColor(110, 110, 110);
        $pdf->SetLineWidth(0.2);
        $encabezado();
        foreach ($filas as $fila) {
            $pdf->SetFont('Helvetica', '', $tam);
            $lineas = 1;
            foreach ($columnas as $k => $c) {
                $lineas = max($lineas, $pdf->renglones($c[1], self::l1((string) ($fila[$k] ?? ''))));
            }
            $h = max($minimo, $lineas * $alto + 1.6);
            if ($pdf->GetY() + $h > 279.4 - 32) {
                $pdf->AddPage();
                $pdf->SetY(40);
                $encabezado();
                $pdf->SetFont('Helvetica', '', $tam);
            }
            $x = self::IZQ;
            $y = $pdf->GetY();
            foreach ($columnas as $k => $c) {
                $pdf->Rect($x, $y, $c[1], $h);
                $texto = self::l1((string) ($fila[$k] ?? ''));
                $usadas = $pdf->renglones($c[1], $texto);
                $pdf->SetXY($x, $y + ($h - $usadas * $alto) / 2);
                $pdf->MultiCell($c[1], $alto, $texto, 0, $c[2] ?? 'L');
                $x += $c[1];
            }
            $posiciones[] = ['p' => $pdf->PageNo() - 1, 'y' => $y, 'h' => $h];
            $pdf->SetXY(self::IZQ, $y + $h);
        }
        $pdf->Ln(3);
        return $posiciones;
    }

    /** Renglón «Etiqueta: valor» con el valor en negritas y subrayado. */
    private static function campo(Hoja $pdf, string $etiqueta, string $valor, float $tam = 10.5): void
    {
        $pdf->SetFont('Helvetica', '', $tam);
        $pdf->Write(6, self::l1($etiqueta . ' '));
        $pdf->SetFont('Helvetica', 'BU', $tam);
        $pdf->Write(6, self::l1($valor !== '' ? $valor : str_repeat(' ', 40)));
        $pdf->SetFont('Helvetica', '', $tam);
        $pdf->Ln(8);
    }

    private static function casilla(Hoja $pdf, bool $marcada, string $texto, float $sangria = 6.0, float $ancho = 0.0, float $tam = 9.5): void
    {
        $pdf->SetX(self::IZQ + $sangria);
        $y = $pdf->GetY();
        $pdf->SetDrawColor(60, 60, 60);
        $pdf->Rect(self::IZQ + $sangria, $y + 0.8, 3.6, 3.6);
        if ($marcada) {
            $pdf->SetFont('Helvetica', 'B', 9);
            $pdf->SetXY(self::IZQ + $sangria, $y + 0.6);
            $pdf->Cell(3.6, 4, 'X', 0, 0, 'C');
        }
        $pdf->SetFont('Helvetica', '', $tam);
        $pdf->SetXY(self::IZQ + $sangria + 6, $y);
        $pdf->MultiCell($ancho > 0 ? $ancho : self::ANCHO - $sangria - 6, 4.6, self::l1($texto), 0, 'L');
        $pdf->Ln(0.8);
    }

    private static function hora(string $h): string
    {
        return preg_match('/^\d{2}:\d{2}$/', $h) ? $h : ($h !== '' ? $h : '____');
    }

    // ------------------------------------------------------------------- formatos

    /** EXREC001 · Relación de pago de examen: se imprime y la firman en papel los sinodales, el Director y Servicios Escolares. */
    public static function pagoSinodales(array $t, array $hitos, string $folioInterno, string $elaboro): string
    {
        if (!isset($hitos['programacion'])) {
            throw new RuntimeException('Registra primero la programación del examen (fecha, hora y lugar).');
        }
        $x = self::datos($t, $hitos);
        $importe = max(0, (int) \ajuste('posgrado_pago_sinodal', '948'));
        $total = '$ ' . number_format($importe * count($x['definitivo']));
        $pdf = self::nuevo();
        self::lugarFecha($pdf, 'Formato: EXREC001', 36.0);
        self::tituloOficio($pdf, 'Relación de pago de examen recepcional');
        self::parrafo($pdf, 'Examen definitivo a las ' . self::hora($x['prog']['hora']) . ' horas.', 10.5, 3.0, 'L');
        self::tabla($pdf, [['1/ Espacio académico', 52.0], ['2/ Centro de costo', 34.0, 'C'], ['3/ Fecha', 46.0, 'C'], ['4/ Folio interno', 34.0, 'C']],
            [['Facultad de Ingeniería', (string) \ajuste('posgrado_centro_costo', '41020403'), self::fecha($x['fecha_examen']), $folioInterno]]);
        self::tabla($pdf, [['5/ Nombre del alumno', 66.0], ['6/ Núm. de cuenta', 30.0, 'C'], ['7/ Programa educativo', 46.0], ['8/ Proyecto', 24.0]],
            [[$x['nombre'], $x['cuenta'], $x['siglas'] !== '' ? $x['siglas'] : $x['programa'], '']]);
        $filas = array_map(static fn(array $m): array => [$m['nombre'], (string) $importe, '', ''], $x['definitivo']);
        $filas[] = ['Total', $total, '', ''];
        self::tabla($pdf, [['9/ Sinodales', 66.0], ['10/ Importe', 22.0, 'R'], ['11/ Horario de clases del día del examen', 40.0], ['12/ Firma de pago', 38.0]], $filas, 9.0, 11.0);
        self::parrafo($pdf, $x['trabajo'] !== '' ? mb_strtoupper($x['trabajo']) : '', 10.0, 14.0, 'L');
        self::tabla($pdf, [['13/ Elaboró', 55.0, 'C'], ['14/ Autorizó (Director)', 55.0, 'C'], ['15/ Cotejo Servicios Escolares', 56.0, 'C']],
            [['', '', ''], [$elaboro, self::nombreDirector(), '']], 9.0, 14.0);
        self::pie($pdf, (string) ($t['folio'] ?? ''));
        return $pdf->Output('S');
    }

    /** R 7 · Voto aprobatorio (lo firma en línea el director). */
    private static function voto(array $x): Hoja
    {
        $pdf = self::nuevo();
        self::lugarFecha($pdf, 'Fecha: ' . self::fecha(date('Y-m-d')));
        self::tituloOficio($pdf, 'Formato voto aprobatorio');
        self::destinatario($pdf, [$x['firmante'], $x['cargo']], '');
        self::parrafo($pdf, 'Con el envío de un cordial saludo, me dirijo a usted para informarle que el/la egresado/a: ' . $x['nombre']
            . ' con número de cuenta: ' . $x['cuenta'] . ' del Programa: ' . $x['programa'] . ', ha atendido satisfactoriamente las observaciones derivadas de su examen previo efectuado en fecha: '
            . self::fecha($x['fecha_previo'], true) . ', por lo que su proyecto de investigación de la modalidad: ' . $x['modalidad_nombre']
            . ' intitulado: «' . $x['titulo'] . '» se encuentra en condiciones de ser sustentado en evaluación de grado, motivo por el cual en calidad de Director de tesis o Trabajo terminal de grado emito el VOTO APROBATORIO, para que continue con el proceso correspondiente.'
            . ($x['codirector'] !== '' || $x['tutor'] !== '' ? ' Quienes firman conmigo al calce, de la codirección y tutoría del trabajo, otorgan igualmente su voto aprobatorio (Art. 64, fracción III del Reglamento de Estudios Avanzados).' : ''));
        self::parrafo($pdf, 'Sin otro particular de momento, le reitero la seguridad de mi consideración distinguida.');
        self::firma($pdf, $x['director'], ['Director(a) de tesis o trabajo terminal de grado'], 20.0, true, 'director');
        self::firmasDeTesis($pdf, $x);
        self::ccp($pdf, ['c.c.p. Alumno/egresado.']);
        return $pdf;
    }

    /** Codirector(a) y tutor(a) firman el voto en un mismo renglón, para que quepa en una hoja. */
    private static function firmasDeTesis(Hoja $pdf, array $x): void
    {
        $quienes = array_filter(['codirector' => 'Codirector(a)', 'tutor' => 'Tutor(a)'], static fn(string $rol): bool => $x[$rol] !== '', ARRAY_FILTER_USE_KEY);
        if (!$quienes) {
            return;
        }
        if ($pdf->GetY() + self::ESPACIO_SELLO + 22 > 279.4 - 30) {
            $pdf->AddPage();
            $pdf->SetY(40);
        }
        $y = $pdf->GetY() + 4 + self::ESPACIO_SELLO;
        $centros = count($quienes) === 1 ? [108.0] : [66.0, 150.0];
        $n = 0;
        foreach ($quienes as $rol => $cargo) {
            $c = $centros[$n++];
            $pdf->SetDrawColor(70, 70, 70);
            $pdf->SetLineWidth(0.2);
            $pdf->Line($c - 39, $y - 1, $c + 39, $y - 1);
            self::$cajas[$rol]['sellos'][] = ['p' => $pdf->PageNo() - 1, 'x' => $c, 'y' => round($y - 2.5, 2)];
            $pdf->SetXY($c - 40, $y);
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->MultiCell(80, 4.8, self::l1($x[$rol]), 0, 'C');
            $pdf->SetX($c - 40);
            $pdf->SetFont('Helvetica', '', 9.5);
            $pdf->MultiCell(80, 4.6, self::l1($cargo), 0, 'C');
        }
        $pdf->SetXY(self::IZQ, $y + 16);
    }

    /** R 24 · Formato de datos del interesado para posgrado. */
    private static function datosInteresado(array $x): Hoja
    {
        $pdf = self::nuevo();
        $pdf->SetY(40);
        self::tituloOficio($pdf, 'Formato de datos del interesado para posgrado' . "\n" . '(Maestría, doctorado y diploma de especialidad con evaluación final)', 10.5);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Write(5.2, 'Instrucciones: ');
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->Write(5.2, self::l1('El interesado deberá capturar su nombre con mayúsculas, minúsculas y acentos. Tal como lo escriba aparecerá en grado o diploma. Es necesario indicar claramente los acentos. El formato no es válido si se llena únicamente con letra mayúscula o presenta abreviaturas en el nombre que no concuerden con la CURP.'));
        $pdf->Ln(11);
        self::campo($pdf, 'Nombre:', $x['nombre']);
        self::campo($pdf, 'No. de cuenta:', $x['cuenta']);
        self::parrafo($pdf, 'Coloque Sí o No, para completar el siguiente enunciado de acuerdo con su caso:', 10.5, 1.5);
        $pdf->SetFont('Helvetica', '', 10.5);
        $pdf->Write(6, self::l1('El nombre en el grado o diploma '));
        $pdf->SetFont('Helvetica', 'BU', 10.5);
        $pdf->Write(6, self::l1('  ' . $x['acentos'] . '  '));
        $pdf->SetFont('Helvetica', '', 10.5);
        $pdf->Write(6, self::l1(' lleva acentos.'));
        $pdf->Ln(9);
        self::campo($pdf, 'Plan de estudio:', $x['plan'] !== '' ? $x['plan'] : $x['programa']);
        self::campo($pdf, 'Teléfono:', $x['telefono']);
        self::campo($pdf, 'Correo electrónico:', $x['correo']);
        self::campo($pdf, 'Ocupación actual:', $x['ocupacion']);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Write(5.2, 'NOTA: ');
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->Write(5.2, self::l1('El nombre en este formato debe corresponder (mayúsculas, minúsculas y acentos) al que se indique en el proceso de actualización de datos en el portal de alumnos. Cualquier inconsistencia será causante de atraso en la expedición del grado o diploma.'));
        $pdf->Ln(10);
        self::parrafo($pdf, 'Hago constar que la información proporcionada en este documento es correcta y soy responsable de los datos mencionados.');
        self::firma($pdf, $x['nombre'], ['Interesado(a)'], 20.0, false, 'egresado');
        return $pdf;
    }

    /** 1.1 · Oficio de solicitud de evaluación de grado (la firma en línea el director). */
    private static function solicitud(array $x): Hoja
    {
        $pdf = self::nuevo();
        $pdf->SetY(40);
        self::tituloOficio($pdf, 'Oficio de solicitud de evaluación de grado');
        self::destinatario($pdf, [$x['firmante'], $x['cargo']], '', 2.0);
        $p = $x['propuesta'];
        self::parrafo($pdf, 'Con el envío de un cordial saludo, me dirijo a usted para solicitar su autorización para que el egresado/a: ' . $x['nombre']
            . ' con número de cuenta: ' . $x['cuenta'] . ' del Programa: ' . $x['programa'] . ', presente su EVALUACIÓN DE GRADO, de su proyecto de investigación de la modalidad: '
            . $x['modalidad_nombre'] . ' intitulado: «' . $x['titulo'] . '» el día: ' . self::fecha($p['fecha'], true) . ' a las ' . self::hora($p['hora'])
            . ' horas, con los siguientes datos:', 10, 1.5);
        // La guía de requisitos (paso 2) pide el modelo de tesis y el sínodo conforme al Art. 65 del REA.
        $pdf->SetX(self::IZQ + 6);
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->MultiCell(self::ANCHO - 6, 5.2, self::l1('• Modelo de tesis a presentar: ' . (Catalogo::modelosPrevio()[$x['modelo']] ?? '—')), 0, 'L');
        $pdf->Ln(1.5);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(0, 6, self::l1('Sínodo propuesto (Art. 65 del Reglamento de Estudios Avanzados):'), 0, 1);
        $cols = [['No.', 10, 'C'], ['Nombre completo del profesor', 96], ['Tipo de miembro', 60]];
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(0, 6, 'Propietarios:', 0, 1);
        $filas = [];
        foreach (array_slice($x['miembros'], 0, 5) as $n => $m) {
            $filas[] = [(string) ($n + 1), $m['nombre'], $m['etiqueta'] . ($m['externo'] ? ' (externo a la UAEMéx)' : '')];
        }
        self::tabla($pdf, $cols, $filas);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(0, 6, 'Suplentes:', 0, 1);
        $filas = [];
        foreach (array_slice($x['miembros'], 5, 2) as $n => $m) {
            $filas[] = [(string) ($n + 6), $m['nombre'], $m['etiqueta'] . ($m['externo'] ? ' (externo a la UAEMéx)' : '')];
        }
        self::tabla($pdf, $cols, $filas);
        self::parrafo($pdf, 'Sin otro particular de momento, le reitero la seguridad de mi consideración distinguida.', 10, 0);
        self::firma($pdf, $x['director'], ['Director(a) de tesis o trabajo terminal de grado'], 12.0, true, 'director');
        self::ccp($pdf, ['c.c.p. Alumno/egresado.']);
        return $pdf;
    }

    /**
     * Oficio de solicitud de evaluación previa: lo dirige el director de tesis a la Coordinación de Estudios Avanzados con los
     * datos que pide la guía (egresado, cuenta, programa, fecha y hora propuestas, sínodo y modelo de tesis) y lo firma en línea.
     */
    private static function solicitudPrevio(array $x): Hoja
    {
        $pdf = self::nuevo();
        $pdf->SetY(40);
        self::tituloOficio($pdf, 'Oficio de solicitud de evaluación previa');
        self::destinatario($pdf, [$x['firmante'], $x['cargo']], '', 2.0);
        $p = $x['propuesta'];
        $enLinea = $p['modalidad'] === 'en_linea';
        self::parrafo($pdf, 'Con el envío de un cordial saludo, en mi calidad de Director(a) de tesis o trabajo terminal de grado, me dirijo a usted para solicitar la programación de la EVALUACIÓN PREVIA del egresado/a: '
            . $x['nombre'] . ', con número de cuenta: ' . $x['cuenta'] . ', del Programa: ' . $x['programa'] . ', de su trabajo de la modalidad: ' . $x['modalidad_nombre']
            . ' intitulado: «' . $x['titulo'] . '», con los siguientes datos:', 10, 2.0);
        foreach ([
            'Fecha propuesta: ' . self::fecha($p['fecha'], true),
            'Hora de examen propuesta: ' . self::hora($p['hora']) . ' horas',
            'Modelo de tesis a presentar: ' . (Catalogo::modelosPrevio()[$x['modelo']] ?? '—') . ($x['modelo'] === 'articulo' ? ' (se adjunta la primera hoja del artículo con la línea de autores)' : ''),
            'Modalidad: ' . ($enLinea ? 'en línea, por la plataforma ' . $x['plataforma'] . ', con el consentimiento del sínodo expresado en el visto bueno' : 'presencial'),
        ] as $l) {
            $pdf->SetX(self::IZQ + 6);
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->MultiCell(self::ANCHO - 6, 5.2, self::l1('• ' . $l), 0, 'L');
        }
        $pdf->Ln(1.5);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(0, 6, self::l1('Sínodo propuesto (Art. 65 del Reglamento de Estudios Avanzados):'), 0, 1);
        $filas = [];
        foreach ($x['miembros'] as $n => $m) {
            if ($m['nombre'] !== '') {
                $filas[] = [(string) (count($filas) + 1), $m['nombre'], $m['etiqueta'] . ($m['externo'] ? ' (externo a la UAEMéx)' : '')];
            }
        }
        self::tabla($pdf, [['No.', 10, 'C'], ['Nombre completo del profesor', 96], ['Tipo de miembro', 60]], $filas);
        self::parrafo($pdf, 'Se anexan el visto bueno para la realización de la evaluación previa firmado en línea por cada integrante del sínodo y los requisitos para exámenes previos, entregados en la plataforma Traza FI.', 9.5, 2);
        self::parrafo($pdf, 'Sin otro particular de momento, le reitero la seguridad de mi consideración distinguida.', 10, 0);
        self::firma($pdf, $x['director'], ['Director(a) de tesis o trabajo terminal de grado'], 12.0, true, 'director');
        self::ccp($pdf, ['c.c.p. Alumno/egresado.']);
        return $pdf;
    }

    /** 1.2 · Visto bueno del sínodo: cada integrante contesta Sí/No y firma en línea en su renglón (definitivo y previo). */
    private static function vistoBueno(array $x): Hoja
    {
        $pdf = self::nuevo();
        $pdf->SetY(38);
        self::tituloOficio($pdf, !empty($x['previo']) ? 'Visto bueno para realización de evaluación previa' : 'Visto bueno para realización de evaluación definitiva', 11);
        $p = $x['propuesta'];
        $campo = static function (string $etiqueta, string $valor, bool $comillas = false) use ($pdf): void {
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->Write(5.4, self::l1($etiqueta . ' '));
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->Write(5.4, self::l1($comillas ? '«' . $valor . '»' : $valor));
            $pdf->Ln(6.6);
        };
        $campo('Programa de Posgrado:', $x['programa']);
        $campo('Nombre del sustentante:', $x['nombre']);
        $campo('Título de la tesis:', $x['titulo'], true);
        $campo('Fecha programada del examen:', self::fecha($p['fecha'], true) . ' · ' . self::hora($p['hora']) . ' horas');
        $pdf->SetFont('Helvetica', 'B', 10.5);
        $pdf->Cell(0, 6, self::l1('Visto Bueno del Sínodo respecto a:'), 0, 1);
        $pdf->Ln(1);

        $x0 = self::IZQ;
        $wSN = 10.0;
        $wFirma = self::COLUMNA_SELLO;
        $wNom = self::ANCHO - 6 * $wSN - $wFirma;
        $fx = $x0 + $wNom + 6 * $wSN;
        $encabezado = function () use ($pdf, $x0, $wNom, $wSN, $wFirma, $fx): void {
            $y = $pdf->GetY();
            $alto = 18.0;
            $pdf->SetFillColor(...Hoja::VERDE);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetDrawColor(110, 110, 110);
            $pdf->SetLineWidth(0.2);
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $pdf->Rect($x0, $y, $wNom, $alto, 'DF');
            $pdf->SetXY($x0, $y + 5);
            $pdf->MultiCell($wNom, 4, self::l1("Integrante\ndel sínodo"), 0, 'C');
            foreach (['Tesis concluida', 'Tesis entregada a usted', 'Revisión en el periodo solicitado'] as $k => $g) {
                $gx = $x0 + $wNom + $k * 2 * $wSN;
                $pdf->SetFont('Helvetica', 'B', 6.8);
                $pdf->Rect($gx, $y, 2 * $wSN, 13, 'DF');
                $l = $pdf->renglones(2 * $wSN, self::l1($g));
                $pdf->SetXY($gx, $y + (13 - $l * 3.1) / 2);
                $pdf->MultiCell(2 * $wSN, 3.1, self::l1($g), 0, 'C');
                $pdf->SetFont('Helvetica', 'B', 8.5);
                foreach (['Sí', 'No'] as $j => $sn) {
                    $pdf->Rect($gx + $j * $wSN, $y + 13, $wSN, 5, 'DF');
                    $pdf->SetXY($gx + $j * $wSN, $y + 13.5);
                    $pdf->Cell($wSN, 4, self::l1($sn), 0, 0, 'C');
                }
            }
            $pdf->Rect($fx, $y, $wFirma, $alto, 'DF');
            $pdf->SetXY($fx, $y + 7);
            $pdf->Cell($wFirma, 4, self::l1('Firma en línea'), 0, 0, 'C');
            $pdf->SetTextColor(25, 25, 25);
            $pdf->SetXY($x0, $y + $alto);
        };
        $encabezado();
        $h = self::RENGLON_SELLO;
        foreach ($x['miembros'] as $n => $m) {
            if ($m['nombre'] === '') {
                continue;
            }
            if ($pdf->GetY() + $h > 279.4 - 30) {
                $pdf->AddPage();
                $pdf->SetY(40);
                $encabezado();
            }
            $y = $pdf->GetY();
            $pdf->SetDrawColor(110, 110, 110);
            $pdf->Rect($x0, $y, $wNom, $h);
            $pdf->SetFont('Helvetica', 'B', 8);
            $texto = self::l1($m['nombre']);
            $l = min(3, $pdf->renglones($wNom, $texto));
            $pdf->SetXY($x0, $y + 1);
            $pdf->MultiCell($wNom, 3.5, $texto, 0, 'L');
            $pdf->SetFont('Helvetica', '', 7);
            $pdf->SetXY($x0, $y + 1.3 + $l * 3.5);
            $pdf->MultiCell($wNom, 3.1, self::l1($m['etiqueta'] . (!empty($x['previo']) ? '' : ' · ' . $m['cargo'])), 0, 'L');
            $si = [];
            $no = [];
            for ($k = 0; $k < 6; $k++) {
                $cx = $x0 + $wNom + $k * $wSN;
                $pdf->Rect($cx, $y, $wSN, $h);
                if ($k % 2 === 0) {
                    $si[] = round($cx + $wSN / 2, 2);
                } else {
                    $no[] = round($cx + $wSN / 2, 2);
                }
            }
            $pdf->Rect($fx, $y, $wFirma, $h);
            $pagina = $pdf->PageNo() - 1;
            self::$cajas['sinodal_' . $n] = [
                'sellos' => [['p' => $pagina, 'x' => round($fx + $wFirma / 2, 2), 'y' => round($y + $h - 1.0, 2)]],
                'marcas' => [['p' => $pagina, 'y' => round($y + $h / 2, 2), 'si' => $si, 'no' => $no]],
            ];
            $pdf->SetXY($x0, $y + $h);
        }
        $pdf->Ln(3);
        self::parrafo($pdf, 'Cada integrante contesta y firma en línea desde su enlace personal; sus respuestas y su firma quedan en su renglón.', 8.5, 1, 'L');
        return $pdf;
    }

    /** 1 · Oficio de cotejo dirigido al director, con el anexo de instrucciones (Puntos a considerar). */
    private static function cotejo(array $x, array $c): Hoja
    {
        $pdf = self::nuevo();
        $pdf->SetY(38);
        self::tituloOficio($pdf, 'Oficio de cotejo de entrega total de requisitos para examen de grado', 10.5);
        $pdf->SetFont('Helvetica', 'B', 9.5);
        $pdf->Cell(0, 4.6, self::l1('Recepción del total de requisitos:'), 0, 1, 'R');
        $pdf->SetFont('Helvetica', '', 9.5);
        $pdf->Cell(0, 4.6, self::l1('Fecha: ' . self::fecha((string) ($c['fecha'] ?? ''), true)), 0, 1, 'R');
        $pdf->Cell(0, 4.6, self::l1('Hora: ' . self::hora((string) ($c['hora'] ?? '')) . ' horas'), 0, 1, 'R');
        $pdf->Ln(3);
        self::destinatario($pdf, [$x['director'] . '.', 'Director de tesis o trabajo terminal de grado.']);
        self::parrafo($pdf, 'Por este conducto hago de su conocimiento que el alumno o egresado: ' . $x['nombre'] . ', con número de cuenta: ' . $x['cuenta']
            . ' del Programa: ' . $x['programa'] . ' de Estudios Avanzados ha entregado el total de requisitos para examen de grado.', 10.5, 2.5);
        self::parrafo($pdf, 'Por lo anterior, ya se encuentra en posibilidad de proponer en la plataforma Traza FI: sínodo (artículo 65 del REA), día y hora para llevar a cabo su Examen de Grado. Este deberá programarse con mínimo 10 días hábiles a partir de la fecha en que se reúnan en la plataforma:', 10.5, 1.5);
        foreach ([
            '1) Oficio de solicitud, que Usted firma en línea desde el enlace personal que recibirá por correo electrónico, (anexo 1)',
            '2) Formato de Visto Bueno, que cada miembro del Sínodo propuesto contesta y firma en línea desde su enlace personal, (anexo 2) y',
            '3) Fecha de vigencia de la firma electrónica UAEMéx de cada miembro del Sínodo, que declara al firmar el Visto Bueno (se consulta en https://fise.uaemex.mx/) y que debe cubrir al menos un mes posterior a la fecha propuesta para el examen.',
        ] as $l) {
            $pdf->SetX(self::IZQ + 6);
            $pdf->SetFont('Helvetica', '', 10.5);
            $pdf->MultiCell(self::ANCHO - 6, 5.3, self::l1($l), 0, 'L');
        }
        $pdf->Ln(2);
        self::mixto($pdf, [['Nota importante: ', true], ['Cada firmante recibe por correo un enlace personal para firmar en la plataforma; considere el tiempo de respuesta de cada uno de los sinodales en el formato de visto bueno del sínodo.', false]], 10, 1.5);
        self::mixto($pdf, [['Anexo 3: ', true], ['Instrucciones a considerar para su examen de Grado.', false]], 10, 0);
        self::firmaCoordinacion($pdf, $x, 14.0);
        self::ccp($pdf, ['c.c.p. Alumno/egresado.']);

        // Anexo 3: «Puntos a considerar» del trámite.
        $pdf->AddPage();
        $pdf->SetY(40);
        self::tituloOficio($pdf, 'Anexo 3. Puntos a considerar para su evaluación de grado', 10.5);
        $correos = Configuracion::apoyoCorreos();
        $puntos = [
            'No se podrá programar examen definitivo si existe un periodo inferior a: 10 días hábiles entre la recepción del oficio de solicitud de examen definitivo y la fecha propuesta para el examen. (SE SUGIERE CONSIDERAR 15 DÍAS o más entre la entrega total de requisitos y la fecha propuesta para hacer el examen).',
            'Para DOCTORADO (DCI) es necesario presentar evidencia de: «…un artículo de investigación original aceptado por una revista especializada arbitraria e indexada de reconocimiento internacional, o capítulo de libro…» Lo anterior, de acuerdo a lo que establece el artículo 60 Ter en sus fracciones III, IV y V. Además de lo que dicta la normatividad 15.10 del programa del DCI.',
            'La plataforma verifica que la vigencia declarada de la firma electrónica UAEMéx de cada profesor del sínodo cubra al menos un mes posterior a la fecha de la evaluación de grado; el Director de Tesis cuida que sus sinodales la renueven a tiempo en https://fise.uaemex.mx/ cuando la plataforma lo indique.',
            'Para el caso de que haya profesores externos al programa, como parte del Sínodo se deberá verificar si se encuentra registrado en el Sistema de Servicios Escolares de la UAEMex, en caso contrario se le pedirá al alumno y a su Director de Tesis, documentos del profesor para solicitar sea dado de alta en dicho sistema (esto se debe verificar previo a la programación de su Examen de grado). Además, el profesor externo debe contar con su firma electrónica UAEMéx vigente para firmar su Acta de Evaluación a través del SICDE.',
            'Una vez aprobado el examen de grado el alumno deberá registrar su grado electrónico en el portal de alumnos de Servicios Escolares en máximo 48 horas después de concluido el examen y capturar en la plataforma Traza FI el número de folio de seguimiento que le arroja el SICDE (dudas: ' . $correos . ').',
            'Director(a) de Tesis: La OCA (Oficina del Conocimiento Abierto) de la UAEM solicita atentamente su colaboración para que las tesis de grado se suban al RI (Repositorio Institucional) en los 3 días siguientes a la aprobación del examen de grado.',
        ];
        foreach ($puntos as $n => $texto) {
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->Cell(8, 5.2, ($n + 1) . '.', 0, 0);
            $pdf->SetFont('Helvetica', '', 10);
            $pdf->MultiCell(self::ANCHO - 8, 5.2, self::l1($texto), 0, 'J');
            $pdf->Ln(2);
        }
        $pdf->Ln(2);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(0, 5.2, 'FORMATOS REQUERIDOS', 0, 1);
        $pdf->SetFont('Helvetica', '', 10);
        foreach (['i.  Hoja Membretada-2025-2029', 'ii.  Visto Bueno para realización de evaluación definitiva en la fecha solicitada.'] as $l) {
            $pdf->SetX(self::IZQ + 6);
            $pdf->Cell(0, 5.2, self::l1($l), 0, 1);
        }
        return $pdf;
    }

    /** Frase del examen: «bajo la modalidad presencial el próximo viernes 02 de octubre de 2026 a las 12:00 horas, en …» */
    private static function examen(array $x, bool $bajo = true): string
    {
        $p = $x['prog'];
        $lugar = trim($p['lugar']);
        if (!empty($x['previo'])) {
            $enLinea = $p['modalidad'] === 'en_linea';
            return ($bajo ? 'bajo la modalidad ' : 'en modalidad ') . ($enLinea ? 'en línea' : 'presencial') . ' el próximo ' . Flujo::fechaLarga($p['fecha'])
                . ' a las ' . self::hora($p['hora']) . ' horas' . ($enLinea ? ', por la plataforma ' . $x['plataforma'] : ($lugar !== '' ? ', en ' . $lugar : ''));
        }
        return ($bajo ? 'bajo la modalidad ' : 'en modalidad ') . ($p['modalidad'] === 'virtual' ? 'virtual' : 'presencial') . ' el próximo ' . Flujo::fechaLarga($p['fecha'])
            . ' a las ' . self::hora($p['hora']) . ' horas' . ($lugar !== '' ? ', en ' . $lugar : '');
    }

    private static function textoInvitacion(array $x, string $cargo): string
    {
        $de = preg_match('/^(Doctorado|Diplomado)\b/iu', $x['programa']) ? 'del ' : 'de la ';
        if (!empty($x['previo'])) {
            return 'Por este conducto me permito invitar a Usted a integrar el sínodo de la evaluación previa (examen previo) ' . $de
                . $x['programa'] . ' que presenta ' . $x['egresado'] . ': ' . $x['nombre'] . ' con su ' . $x['trabajo'] . ': «' . $x['titulo'] . '»';
        }
        return 'Por este conducto me permito solicitar a Usted aceptar el cargo de miembro ' . $cargo . ' del sínodo para la evaluación del examen de grado ' . $de
            . $x['programa'] . ' que presenta ' . $x['egresado'] . ': ' . $x['nombre'] . ' con su ' . $x['trabajo'] . ': «' . $x['titulo'] . '»';
    }

    /** 2 · Oficios de invitación: una hoja por integrante (propietarios y suplentes). */
    private static function invitaciones(array $x): Hoja
    {
        $pdf = self::nuevo();
        $primera = true;
        foreach ($x['miembros'] as $n => $m) {
            if ($m['nombre'] === '') {
                continue;
            }
            if (!$primera) {
                $pdf->AddPage();
            }
            $primera = false;
            self::$cajas['paginas'][$n] = $pdf->PageNo() - 1;
            self::lugarFecha($pdf, 'Ciudad Universitaria, Toluca; México a ' . self::fecha() . '.');
            self::destinatario($pdf, [$m['nombre'] . '.', $m['etiqueta'] . '.']);
            self::parrafo($pdf, self::textoInvitacion($x, ($m['cargo'] === 'Propietario' ? 'propietario' : 'suplente') . (isset($m['puesto']) ? ', con el cargo de ' . $m['puesto'] . ',' : '')));
            self::parrafo($pdf, 'Dicho examen se llevará a cabo ' . self::examen($x) . '.');
            if (empty($x['previo']) && !empty($x['vocal']) && $x['vocal']['correo'] === $m['correo']) {
                self::parrafo($pdf, 'Con fundamento en el Art. 67 Bis del Reglamento de los Estudios Avanzados, se aprobó su participación a distancia por ' . $x['vocal']['plataforma'] . '; el presidente del sínodo firmará en el lugar destinado a Usted.');
            }
            if (!empty($x['previo'])) {
                self::parrafo($pdf, 'El egresado le hará entrega de este oficio junto con la tesis o trabajo terminal de grado; le pedimos acusar de recibido en línea, desde el enlace personal que recibirá por correo electrónico.');
            }
            self::parrafo($pdf, 'Sin más por el momento, y esperando contar con su participación y disponibilidad para realizar trámites administrativos futuros que se deriven de este examen.');
            if (self::porDireccion((string) ($m['correo'] ?? ''))) {
                self::firmaDireccion($pdf, 18.0);
            } else {
                self::firmaCoordinacion($pdf, $x, 18.0);
            }
            self::ccp($pdf, ['c.c.p. Archivo.']);
        }
        return $pdf;
    }

    /** 3 · Acuse de recibido de oficios de cada miembro del sínodo. */
    private static function acuse(array $x): Hoja
    {
        $pdf = self::nuevo();
        $pdf->SetY(38);
        self::tituloOficio($pdf, !empty($x['previo']) ? 'Formato de acuse de entrega de oficios de invitación a examen previo' : 'Acuse de recibido de oficios de cada miembro del sínodo del examen de grado', 10.5);
        self::parrafo($pdf, self::textoInvitacion($x, 'propietario o suplente'), 10, 2);
        self::parrafo($pdf, 'Dicho examen se llevará a cabo ' . self::examen($x) . '.', 10, 2);
        $trabajo = $x['modalidad'] === 'trabajo_terminal' ? 'TTG' : $x['trabajo'];
        self::parrafo($pdf, 'Se pide su acuse de recibido, en línea, de la entrega de su respectivo oficio y ' . ($trabajo === 'TTG' ? 'el TTG' : 'el trabajo de ' . $trabajo) . ' final ' . $x['alumno_de'] . '.', 10, 2);
        $filas = [];
        foreach ($x['miembros'] as $n => $m) {
            $filas[] = [(string) ($n + 1), $m['nombre'], $m['etiqueta'] . (!empty($x['previo']) ? '' : "\n" . $m['cargo'] . (isset($m['puesto']) ? ' · ' . $m['puesto'] : '')), ''];
        }
        $cols = [['No.', 9, 'C'], ['Docente', 50], ['Tipo de miembro y cargo', 43], ['Acuse de recibido en línea', self::COLUMNA_SELLO]];
        $posiciones = self::tabla($pdf, $cols, $filas, 8.5, self::RENGLON_SELLO);
        $fx = self::IZQ + 9 + 50 + 43;
        foreach ($posiciones as $n => $pos) {
            self::$cajas['sinodal_' . $n] = ['sellos' => [['p' => $pos['p'], 'x' => round($fx + self::COLUMNA_SELLO / 2, 2), 'y' => round($pos['y'] + $pos['h'] - 1.0, 2)]]];
        }
        if (empty($x['previo'])) {
            self::parrafo($pdf, 'Es importante que su firma electrónica UAEMéx (https://fise.uaemex.mx/) siga vigente para firmar el acta de este examen de grado en el SICDE.', 9.5, 0);
        } else {
            self::parrafo($pdf, 'Los acuses deben quedar completos al menos dos días antes de la fecha del examen para integrar el expediente.', 9.5, 0);
        }
        self::firmaCoordinacion($pdf, $x, 12.0);
        return $pdf;
    }

    /** 1.3 · Notificación al director de tesis. */
    private static function notificacion(array $x): Hoja
    {
        $pdf = self::nuevo();
        self::lugarFecha($pdf, 'Ciudad Universitaria, a ' . self::fecha() . '.', 36);
        $nombre = mb_strtoupper($x['nombre']);
        self::destinatario($pdf, [mb_strtoupper($x['director']) . '.', 'DIRECTOR DE TESIS DE ' . $nombre . '.'], 'P r e s e n t e', 2.5);
        $tam = 9.4;
        $del = $x['modalidad'] === 'trabajo_terminal' ? 'del Trabajo Terminal de Grado' : 'de la ' . ucfirst($x['trabajo']);
        self::parrafo($pdf, 'Estimado Director (a) ' . $del . ' de la evaluación de grado de ' . $nombre . ', la cual se llevará a cabo el próximo ' . Flujo::fechaLarga($x['prog']['fecha'])
            . ' a las ' . self::hora($x['prog']['hora']) . ' horas, en modalidad ' . ($x['prog']['modalidad'] === 'virtual' ? 'virtual' : 'presencial') . ($x['prog']['lugar'] !== '' ? ' en ' . $x['prog']['lugar'] : '') . '.', $tam, 2);
        self::parrafo($pdf, 'Atendiendo al Procedimiento general para presentar exámenes de grado emitido por la Facultad de Ingeniería a través de la Coordinación de Estudios Avanzados F.I. y para dar cumplimiento a lo establecido por la Dirección de Servicios Escolares de la UAEMex, le solicito realizar las siguientes actividades:', $tam, 2);
        $puestos = [];
        foreach ($x['miembros'] as $m) {
            if (isset($m['puesto'])) {
                $puestos[] = $m['puesto'] . ': ' . $m['nombre'];
            }
        }
        if ($puestos) {
            self::parrafo($pdf, 'Conforme al Art. 65 del Reglamento de Estudios Avanzados. ' . implode('. ', $puestos) . '.', $tam, 2);
        }
        if (!empty($x['vocal'])) {
            self::parrafo($pdf, $x['vocal']['nombre'] . ' participará a distancia por ' . $x['vocal']['plataforma'] . '; el presidente del sínodo firmará en su lugar (Art. 67 Bis del Reglamento de los Estudios Avanzados).', $tam, 2);
        }
        $items = [
            'La plataforma Traza FI verifica la fecha de vigencia de la firma electrónica UAEMéx que cada sinodal declaró al firmar el visto bueno, la cual debe cubrir al menos un mes posterior al examen; no es necesario que Usted envíe comprobantes. Si la plataforma indica que la firma de algún sinodal, en especial la de los externos, debe renovarse, apóyelo para que lo haga en https://fise.uaemex.mx/ y actualice la fecha desde su enlace.',
            'Cinco minutos previos del comienzo del examen de grado, deberá indicar o notificar a la Auxiliar de Estudios Avanzados la conformación definitiva del Sínodo; posterior a ello (durante la deliberación) deberá notificar el resultado del examen (veredicto) y los datos necesarios para la captura del acta correspondiente. Al mismo tiempo la Auxiliar le entregará el acta para proceder con la lectura correspondiente.',
            'Todos los sinodales deberán firmar electrónicamente el acta dentro de las 24 horas después de concluido el examen.',
            'Recordar al Tesista que deberá registrar su grado electrónico en el portal de alumnos de Servicios Escolares en máximo 48 horas después de concluido el examen, y entregar o enviar vía correo electrónico el número de folio de seguimiento que le arroja el SICDE a la Auxiliar de Estudios Avanzados.',
        ];
        foreach ($items as $it) {
            $pdf->SetFont('Helvetica', '', $tam);
            $pdf->SetX(self::IZQ + 3);
            $pdf->Cell(4, 5, chr(149), 0, 0);
            $pdf->MultiCell(self::ANCHO - 7, 4.7, self::l1($it), 0, 'J');
            $pdf->Ln(0.6);
        }
        $pdf->Ln(1);
        $apoyo = Configuracion::apoyoNombre();
        self::parrafo($pdf, 'Para agilizar el procedimiento y resolver cualquier duda al respecto, puede ponerse en contacto a través del correo electrónico: ' . Configuracion::apoyoCorreos()
            . ' con ' . ($apoyo !== '' ? $apoyo . ', Auxiliar de Estudios Avanzados de la F.I.,' : 'la Auxiliar de Estudios Avanzados de la F.I.') . ' o al número telefónico ' . Configuracion::apoyoTelefono() . ', dentro del horario de lunes a viernes, de 08:00 a 15:00 horas.', $tam, 2);
        self::parrafo($pdf, 'Sin más por el momento, agradezco de antemano su compromiso y apoyo para realizar la evaluación de grado en tiempo, en forma y con apego a las directrices definidas. Quedo a sus órdenes para cualquier aclaración.', $tam, 0);
        self::firmaCoordinacion($pdf, $x, 8.0);
        self::ccp($pdf, ['c.c.p. ' . $nombre . '. /Egresado (a).', 'c.c.p. Archivo.']);
        return $pdf;
    }

    /** Tabla de las constancias 4 y 5. */
    private static function tablaConstancia(Hoja $pdf, array $x): void
    {
        self::tabla($pdf, [
            ['Título', 54, 'C'], ['Nombre del Alumno', 34, 'C'], ['Periodo de Inicio de estudios del alumno', 24, 'C'], ['Nombre del PE', 32, 'C'], ['Fecha de examen de grado.', 22, 'C'],
        ], [['«' . $x['titulo'] . '»', $x['nombre'], $x['periodo_inicio'], $x['programa'], self::fecha($x['fecha_examen'], true)]], 8.5);
    }

    /** @param bool $direccion la constancia es de quien firma por la Coordinación: la suscribe la Dirección de la Facultad */
    private static function constancia(Hoja $pdf, array $x, string $quien, string $actividad, string $periodo, bool $direccion = false): void
    {
        $pdf->SetY(42);
        self::destinatario($pdf, ['A QUIEN CORRESPONDA'], 'P R E S E N T E');
        $suscribe = $direccion
            ? (self::cargoDirector() === 'Directora' ? 'La que suscribe' : 'El que suscribe') . ', ' . self::nombreDirector() . ', ' . self::cargoDirector()
            : Configuracion::suscribe() . ', ' . $x['firmante'] . ', ' . Configuracion::cargoSinFi();
        self::parrafo($pdf, $suscribe . ' de la Facultad de Ingeniería de la Universidad Autónoma del Estado de México, hace CONSTAR que él/la '
            . mb_strtoupper($quien) . ' cumplió con las actividades como ' . $actividad . ', ' . $periodo . '.', 10.5, 4);
        self::tablaConstancia($pdf, $x);
        $pdf->Ln(2);
        self::parrafo($pdf, 'Se extiende la presente CONSTANCIA ' . self::extiende($x['fecha_examen']) . '.', 10.5, 0);
        if ($direccion) {
            self::firmaDireccion($pdf, 16.0);
        } else {
            self::firmaCoordinacion($pdf, $x, 16.0);
        }
    }

    /** 4 · Constancias de revisores: una por integrante del sínodo definitivo. */
    private static function constanciasRevisores(array $x): Hoja
    {
        $pdf = self::nuevo();
        $periodo = 'dentro del periodo ' . self::periodo($x['fecha_examen']);
        foreach ($x['definitivo'] as $n => $m) {
            if ($n > 0) {
                $pdf->AddPage();
            }
            self::constancia($pdf, $x, $m['nombre'], 'REVISOR/a de Tesis de Grado o Trabajo Terminal de Grado (encargado/a de revisar el proyecto)', $periodo, self::porDireccion((string) ($m['correo'] ?? '')));
        }
        return $pdf;
    }

    /** 5 · Constancias de director, codirector y tutor. */
    private static function constanciasDireccion(array $x): Hoja
    {
        $pdf = self::nuevo();
        $periodo = 'durante el periodo ' . ($x['periodo_inicio'] !== '' ? $x['periodo_inicio'] . '-' : '') . self::periodo($x['fecha_examen']);
        $n = 0;
        foreach (['director' => 'DIRECTOR/a', 'codirector' => 'CO-DIRECTOR/a', 'tutor' => 'TUTOR/a'] as $k => $rol) {
            if ($x[$k] === '') {
                continue;
            }
            if ($n++ > 0) {
                $pdf->AddPage();
            }
            // Del director de tesis se conoce el correo; del codirector y del tutor, no (se firman por la Coordinación).
            self::constancia($pdf, $x, $x[$k], $rol . ' de Tesis de Grado o Trabajo Terminal de Grado (encargado/a de dirigir el trabajo; Art. 61 del Reglamento de Estudios Avanzados- UAEM) de la tesis', $periodo,
                $k === 'director' && self::porDireccion($x['director_correo']));
        }
        return $pdf;
    }

    /** Constancia de no adeudo de equipo de cómputo, mobiliario y llaves. */
    private static function noAdeudo(array $x): Hoja
    {
        $pdf = self::nuevo();
        $pdf->SetY(40);
        $pdf->SetFont('Helvetica', 'B', 10.5);
        $pdf->Cell(0, 5, 'Asunto: CONSTANCIA', 0, 1, 'R');
        $pdf->Ln(4);
        self::destinatario($pdf, ['A QUIEN CORRESPONDA:'], 'P r e s e n t e');
        $art = $x['articulo'];
        $quien = $x['nivel'] === 'doctorado' ? $art . ' Doctorante' : $x['egresado'];
        $cierreDe = match ($art) {
            'la' => 'de la interesada',
            'el' => 'del interesado',
            default => 'de la persona interesada',
        };
        self::parrafo($pdf, Configuracion::suscribe() . ', ' . $x['firmante'] . ', ' . Configuracion::cargoSinFi() . ' de la Facultad de Ingeniería de la Universidad Autónoma del Estado de México, hace CONSTAR que '
            . $quien . ' ' . $x['nombre'] . ', del programa ' . $x['programa'] . ', no adeuda a esta Coordinación equipo de cómputo, mobiliario o llaves de módulo de trabajo, que tenía bajo su resguardo.', 10.5, 3);
        self::parrafo($pdf, 'A petición ' . $cierreDe . ' y para los fines académicos que haya lugar, se extiende la presente CONSTANCIA en la Ciudad de Toluca de Lerdo, Estado de México, ' . self::extiende(null, true) . '.', 10.5, 0);
        self::firmaCoordinacion($pdf, $x, 18.0, [Configuracion::cargoSinFi()]);
        self::ccp($pdf, ['c.c.p. Tutor.', 'c.c.p. Archivo.']);
        return $pdf;
    }

    /** 25 · Formato de integración de expediente con las casillas según modalidad y nivel. */
    /**
     * Formato 26 de la Dirección de Servicios Escolares: revisión para autorización de evaluación de grado. Las casillas las
     * marca la Auxiliar de Estudios Avanzados (Traza FI sugiere las que ya respaldan sus registros) y lo firma en línea quien firma por la
     * Coordinación de Estudios Avanzados como responsable de la evaluación.
     * @param array<string,mixed> $marcas clave => true
     */
    private static function revision(array $x, array $marcas): Hoja
    {
        $pdf = self::nuevo();
        $pdf->SetY(36);
        self::tituloOficio($pdf, 'Formato de revisión para autorización de evaluación de grado', 10.5);
        self::parrafo($pdf, 'La siguiente revisión deberá llevarse a cabo para autorizar la programación de la evaluación:', 9.5, 1.5, 'C');
        foreach (['sicde' => [['Revisión en SICDE: ', true], ['Señale la casilla si la revisión de la información en el sistema de servicios escolares muestra lo siguiente:', false]],
            'documental' => [['Revisión documental: ', true], ['Señale la casilla si la revisión documental indica lo siguiente:', false]]] as $grupo => $titulo) {
            self::mixto($pdf, $titulo, 9.5, 0);
            $pdf->Ln(6);
            foreach (Catalogo::REVISION[$grupo] as $k => $texto) {
                self::casilla($pdf, !empty($marcas[$k]), $texto, 6.0, 0.0, 9.0);
                $pdf->Ln(0.2);
            }
            $pdf->Ln(1);
        }
        $pdf->SetFont('Helvetica', 'B', 10.5);
        $pdf->MultiCell(0, 5.5, self::l1('De faltar cualquiera de los puntos anteriores, la evaluación no puede ser programada.'), 0, 'C');
        $pdf->Ln(2);
        self::mixto($pdf, [['Hago constar que se ha revisado la información del pasante ', false], [$x['nombre'], true],
            [' indicada en este formato y asumo la responsabilidad en caso de cualquier error derivado de la omisión al verificar la información.', false]], 9.5, 0);
        $pdf->Ln(1);
        self::firma($pdf, $x['firmante'], ['Responsable de Evaluación Profesional', 'Sello del Espacio Académico'], 12.0, false, 'coordinacion');
        return $pdf;
    }

    private static function integracion(array $x): Hoja
    {
        $pdf = self::nuevo();
        $pdf->SetY(40);
        self::tituloOficio($pdf, 'Integración de expediente: posgrado' . "\n" . '(Maestría, doctorado y diploma de especialidad con evaluación final)', 10.5);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(0, 6, self::l1('Marque con una X la modalidad de titulación a elegir:'), 0, 1);
        $pdf->Ln(1);
        $y = $pdf->GetY();
        foreach (['proyecto_terminal' => 'El proyecto terminal', 'tesis' => 'Tesis', 'trabajo_terminal' => 'Trabajo terminal', 'articulos' => 'Tesis por artículos especializados o capítulo para libro'] as $k => $texto) {
            if ($k === 'articulos') {
                $fin = $pdf->GetY();
                $pdf->SetY($y);
                self::casilla($pdf, $x['modalidad'] === $k, $texto, 90.0, 70.0);
                $pdf->SetY(max($fin, $pdf->GetY()));
            } else {
                self::casilla($pdf, $x['modalidad'] === $k, $texto, 6.0, 74.0);
            }
        }
        $pdf->Ln(3);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->Cell(0, 6, self::l1('Documentos para solicitar la elaboración para posgrado (marque con una X):'), 0, 1);
        $pdf->Ln(1);
        $doc = $x['nivel'] === 'doctorado';
        $docs = [
            ['Dos fotografías tamaño semitítulo, blanco y negro, papel mate, fondo gris claro, de frente, con retoque, varones con camisa blanca y saco y corbata oscuros, mujeres con blazer oscuro', true],
            ['Acta de evaluación profesional', true],
            ['Copia del certificado de total de grado (Maestría o Doctorado)', true],
            ['Copia del certificado de licenciatura cotejado por el personal de Estudios Avanzados (maestría y/o especialidad)', true], // También se pide en doctorado (indicación de la Subdirección Académica, 17/11/2026).
            ['Copia de la cédula profesional de licenciatura cotejada por el personal de Estudios Avanzados (maestría y especialidad, doctorado con antecedente de licenciatura)', true],
            ['Copia del certificado de maestría cotejado por el personal de Estudios Avanzados (doctorado)', $doc],
            ['Copia de la cédula de maestría cotejada por el personal de Estudios Avanzados (doctorado)', $doc],
            ['Acta de nacimiento', true],
            ['Autorización para continuar con trámites de obtención de grado o diploma, con fundamento en el artículo 53° del Reglamento de Estudios Avanzados', $x['art53']],
            ['Formato de revisión para autorización de evaluación para posgrado', true],
            ['Formato de integración de expediente', true],
            ['Formato de datos del interesado para posgrado', true],
        ];
        foreach ($docs as [$texto, $marcada]) {
            self::casilla($pdf, $marcada, $texto, 6.0, 0.0, 9.0);
        }
        // Como el formato oficial, en una sola hoja: el bloque de firma no debe pasar a la siguiente.
        $pdf->Ln(2);
        self::parrafo($pdf, 'Hago constar que se ha revisado el expediente y contiene todos los documentos requeridos para esta modalidad en este formato en el orden establecido.', 10, 0);
        $pdf->Ln(1);
        self::mixto($pdf, [['Egresado: ', true], [$x['nombre'] . ' · No. de cuenta ' . $x['cuenta'] . ' · ' . $x['programa'], false]], 9, 0);
        self::firma($pdf, $x['firmante'], ['Responsable de Evaluación de Grado', 'Sello del Espacio Académico'], 16.0, false, 'coordinacion');
        return $pdf;
    }
}
