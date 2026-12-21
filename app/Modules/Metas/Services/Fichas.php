<?php
declare(strict_types=1);

namespace App\Modules\Metas\Services;

use App\Core\Database;
use App\Modules\Titulacion\Services\Hoja;
use App\Modules\Titulacion\Services\Qr;

/**
 * Catálogo de comisiones: una ficha por tarea anual en hoja membretada, con su descripción, metas, vigencia, evidencia,
 * lo que se pide cada trimestre y un QR para proponerse (docs/METAS_PLAN_DESARROLLO.md). Un PDF por área; el de cada
 * carrera y el de Posgrado traen también las tareas de otras áreas en las metas que comparten. Y los oficios de comisión y
 * de constancia de cumplimiento (Responsable y colaboradores; firman el Secretario y el Presidente de los HH. Consejos).
 */
final class Fichas
{
    public const ANIO = 2027;
    /** Áreas con catálogo propio: carreras y Posgrado primero. */
    public const NOMBRE_CATALOGO = ['CEA' => 'Posgrado (Coordinación de Estudios Avanzados)'];

    /** Prefijo del número de ficha: las siglas de las carreras que usa el sitio y, para las demás áreas, las de su puesto. */
    public const PREFIJO = ['IIA' => 'IA', 'CEA' => 'POS'];

    public static function prefijo(string $p): string
    {
        return self::PREFIJO[$p] ?? $p;
    }

    /** Número de la ficha en el catálogo de su área (p. ej. «ICI-07»), el mismo que se imprime en el PDF. */
    public static function numero(array $e): string
    {
        $clave = Metas::claveAnual($e);
        foreach (self::catalogo((string) $e['puesto']) as $i => $f) {
            if (Metas::claveAnual($f) === $clave) {
                return self::prefijo((string) $e['puesto']) . '-' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
            }
        }
        return '';
    }

    /** «ICI-07 · XK6C»: número y código de la ficha. */
    public static function identificador(array $e): string
    {
        return trim(self::numero($e) . ' · ' . self::codigo($e), ' ·');
    }

    public static function nombreCatalogo(string $p): string
    {
        return self::NOMBRE_CATALOGO[$p] ?? Puestos::nombre($p);
    }

    /** Tareas del año por clave anual (primera entrega de cada una), con el puesto responsable. @return array<string,array> */
    private static function tareasDe(array $puestos, int $anio): array
    {
        $r = [];
        foreach (Metas::entregas($puestos, ['tipo' => 'anio', 'valor' => (string) $anio]) as $e) {
            $r[Metas::claveAnual($e)] ??= $e;
        }
        return $r;
    }

    /** Áreas con tareas en el año, en el orden del catálogo. @return array<string,int> puesto => número de fichas */
    public static function areas(int $anio = self::ANIO): array
    {
        $r = [];
        foreach (array_keys(Puestos::PUESTOS) as $p) {
            $n = count(self::catalogo($p, $anio));
            if ($n) {
                $r[$p] = $n;
            }
        }
        return $r;
    }

    /**
     * Fichas del catálogo de un área: sus tareas y, para una carrera o Posgrado, las de otras áreas en metas donde también
     * participa. Cada ficha trae 'anio' (entregas del año) y 'relacionada' (puesto de origen si es de otra área).
     */
    public static function catalogo(string $puesto, int $anio = self::ANIO): array
    {
        $propias = self::tareasDe([$puesto], $anio);
        $otras = [];
        if (in_array($puesto, array_merge(Puestos::DOCENCIA, ['CEA']), true)) {
            $metas = array_column(Database::todas('SELECT DISTINCT meta_id FROM pdm_asignaciones WHERE puesto = ?', [$puesto]), 'meta_id');
            $de = $metas ? array_column(Database::todas('SELECT DISTINCT puesto FROM pdm_asignaciones WHERE meta_id IN (' . implode(',', array_fill(0, count($metas), '?'))
                . ') AND puesto NOT IN (\'' . implode("','", Puestos::DOCENCIA) . '\', ?)', array_merge($metas, [$puesto])), 'puesto') : [];
            foreach (self::tareasDe($de, $anio) as $k => $e) {
                if (in_array($e['meta_id'], $metas, true)) {
                    $otras[$k] = $e;
                }
            }
        }
        $r = [];
        foreach ([$propias, $otras] as $i => $grupo) {
            foreach ($grupo as $e) {
                $e['anio_entregas'] = Metas::delAnio($e);
                $e['relacionada'] = $i === 1 ? $e['puesto'] : null;
                $r[] = $e;
            }
        }
        usort($r, static fn($a, $b) => [$a['relacionada'] !== null, min(array_column($a['anio_entregas'], 'trimestre')), $a['meta_id']]
            <=> [$b['relacionada'] !== null, min(array_column($b['anio_entregas'], 'trimestre')), $b['meta_id']]);
        return $r;
    }

    /** Caracteres de los códigos: sin 0/O ni 1/I/L para que no se confundan al teclearlos. */
    private const ALFABETO = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /** Código de 4 caracteres de la ficha de la tarea anual de esta entrega (se crea la primera vez). */
    public static function codigo(array $e): string
    {
        $tarea = Comisiones::clave($e);
        $c = Database::valor('SELECT codigo FROM pdm_fichas WHERE tarea = ?', [$tarea]);
        if ($c) {
            return (string) $c;
        }
        $primera = Metas::delAnio($e)[0] ?? $e;
        for ($i = 0; $i < 20; $i++) {
            $cod = '';
            for ($k = 0; $k < 4; $k++) {
                $cod .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
            }
            $st = Database::pdo()->prepare('INSERT IGNORE INTO pdm_fichas (codigo, tarea, entrega_id, puesto, anio) VALUES (?, ?, ?, ?, ?)');
            $st->execute([$cod, $tarea, (int) $primera['id'], (string) $e['puesto'], (int) $e['anio']]);
            if ($st->rowCount() === 1) {
                return $cod;
            }
            $c = Database::valor('SELECT codigo FROM pdm_fichas WHERE tarea = ?', [$tarea]);
            if ($c) {
                return (string) $c;   // otro proceso la creó al mismo tiempo
            }
        }
        throw new \RuntimeException('No se pudo asignar el código de la ficha.');
    }

    /** Entrega de la ficha con ese código, o null. */
    public static function porCodigo(string $codigo): ?array
    {
        $codigo = strtoupper(trim($codigo));
        if (!preg_match('/^[' . self::ALFABETO . ']{4}$/D', $codigo)) {
            return null;
        }
        $id = Database::valor('SELECT entrega_id FROM pdm_fichas WHERE codigo = ?', [$codigo]);
        return $id ? Metas::entrega((int) $id) : null;
    }

    public static function ruta(array $e): string
    {
        return 'metas/c/' . self::codigo($e);
    }

    public static function rutaComision(array $c): string
    {
        $codigo = Database::valor('SELECT codigo FROM pdm_fichas WHERE tarea = ?', [(string) $c['tarea']]);
        if ($codigo) {
            return 'metas/c/' . $codigo;
        }
        $e = Metas::entrega((int) $c['entrega_id']);
        return $e ? self::ruta($e) : 'metas/catalogo';
    }

    /** Planes de acción del catálogo (solo van en el PDF), por clave de tarea. */
    public static function planes(): array
    {
        static $p = null;
        if ($p === null) {
            $f = dirname(__DIR__) . '/datos/planes_' . self::ANIO . '.json';
            $p = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
        }
        return $p;
    }

    /** PDF del catálogo de un área. */
    public static function pdf(string $puesto, int $anio = self::ANIO): string
    {
        $fichas = self::catalogo($puesto, $anio);
        foreach ($fichas as &$e) {
            $e['codigo'] = self::codigo($e);
            $e['plan'] = self::planes()[Comisiones::clave($e)] ?? null;
        }
        unset($e);
        foreach ($fichas as $i => &$e) {
            $e['numero'] = self::prefijo($puesto) . '-' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
        }
        unset($e);
        return self::armar(self::nombreCatalogo($puesto), $anio, $fichas, static fn(array $e): string => Comisiones::url('metas/c/' . $e['codigo']));
    }

    /**
     * Arma el PDF con las fichas ya reunidas (sin base de datos). Cada ficha empieza en página nueva y ocupa hasta dos; el QR
     * va al final de su última página. @param callable(array):string $enlace
     */
    public static function armar(string $area, int $anio, array $fichas, callable $enlace): string
    {
        $pdf = Hoja::nueva('', true);
        $pdf->SetAutoPageBreak(true, 26);
        $l1 = [Hoja::class, 'l1'];
        $total = count($fichas);
        // Para «Se coordina con…»: código de cada ficha del catálogo por sus metas.
        $codigos = [];
        foreach ($fichas as $f) {
            $k = implode(',', array_values(array_unique(array_column($f['anio_entregas'], 'meta_id'))));
            $id = trim(($f['numero'] ?? '') . ' · ' . ($f['codigo'] ?? ''), ' ·');
            $codigos[$k . ($f['relacionada'] ? '|' . $f['relacionada'] : '')] = $id;
            foreach (explode(',', $k) as $m) {
                $codigos[$m] ??= $id;
            }
        }
        // «ficha PD02-06» o «fichas PD09-02 y PD09-04» en el texto del plan → número y código de la ficha del catálogo.
        $ref = static function (string $t) use (&$codigos): string {
            return (string) preg_replace_callback('/\bfichas? ((?:PD\d\d-\d\d(?:\/\d\d)?(?:, | y )?)+)/u', static function (array $m) use (&$codigos): string {
                $r = preg_replace_callback('/PD\d\d-\d\d/', static fn(array $x): string => isset($codigos[$x[0]]) ? $codigos[$x[0]] . ' (' . $x[0] . ')' : $x[0], $m[1]);
                return explode(' ', $m[0])[0] . ' ' . $r;
            }, $t);
        };
        $meses = ['', 'enero a marzo', 'abril a junio', 'julio a septiembre', 'octubre a diciembre'];
        foreach ($fichas as $i => $e) {
            if ($i > 0) {
                $pdf->AddPage();
            }
            $pdf->SetY(36);
            $pdf->titulo('Catálogo de comisiones ' . $anio, $area);
            // Identificador muy visible: número de ficha con prefijo del área y código para el QR.
            $y0 = $pdf->GetY();
            $pdf->SetFillColor(...Hoja::VERDE);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('Helvetica', 'B', 24);
            $pdf->SetXY(25, $y0);
            $pdf->Cell(52, 13, $l1((string) ($e['numero'] ?? ($i + 1))), 0, 0, 'C', true);
            $pdf->SetTextColor(...Hoja::VERDE);
            $pdf->SetFont('Helvetica', 'B', 15);
            $pdf->SetXY(80, $y0 + 0.5);
            $pdf->Cell(60, 7, $l1('Código ' . ($e['codigo'] ?? '')), 0, 2, 'L');
            $pdf->SetFont('Helvetica', '', 8.5);
            $pdf->SetTextColor(90, 90, 90);
            $pdf->Cell(110, 5, $l1('Ficha ' . ($i + 1) . ' de ' . $total . ' del catálogo'), 0, 0, 'L');
            $pdf->SetXY(25, $y0 + 15);
            $pdf->Cell(0, 4, $l1('Área responsable: ' . Puestos::nombre($e['puesto']) . ($e['relacionada'] ? ' (tarea de otra área relacionada con este catálogo)' : '')), 0, 1);
            $pdf->SetTextColor(25, 25, 25);
            $pdf->Ln(1);

            $acts = json_decode((string) $e['actividades'], true) ?: [['descripcion' => (string) $e['texto'], 'evidencia' => '']];
            self::rotulo($pdf, 'Qué se hace');
            foreach ($acts as $a) {
                $pdf->SetFont('Helvetica', 'B', 10);
                $pdf->SetX(27);
                $pdf->MultiCell(164, 4.7, $l1('• ' . trim((string) ($a['descripcion'] ?? ''))), 0, 'L');
                if (trim((string) ($a['evidencia'] ?? '')) !== '') {
                    $pdf->SetFont('Helvetica', '', 9);
                    $pdf->SetX(31);
                    $pdf->MultiCell(160, 4.2, $l1('Evidencia de cumplimiento: ' . trim((string) $a['evidencia'])), 0, 'L');
                }
                $pdf->Ln(0.6);
            }

            $anioE = $e['anio_entregas'];
            [$ini, $fin] = Comisiones::vigencia($anioE);
            $tris = array_values(array_unique(array_map('intval', array_column($anioE, 'trimestre'))));
            $nT = $anio === Metas::FIN ? 3 : 4;
            $pdf->Ln(0.6);
            self::rotulo($pdf, 'Vigencia');
            $pdf->SetFont('Helvetica', '', 9.5);
            $pdf->MultiCell(0, 4.5, $l1('Del ' . Comisiones::fechaLarga($ini) . ' al ' . Comisiones::fechaLarga($fin) . '. Se trabaja en ' . count($tris) . ' de ' . $nT
                . ' trimestres (' . implode(', ', array_map(static fn($t) => $t . '.º', $tris)) . ').'), 0, 'L');
            $pdf->Ln(0.6);

            self::rotulo($pdf, 'Lo que se pide durante el año');
            $w = [22, 46, 24, 52, 22];
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $pdf->SetFillColor(232, 240, 233);
            foreach (['Trimestre', 'Meses', 'Meta', 'Se requiere', 'Fecha límite'] as $k => $h) {
                $pdf->Cell($w[$k], 5.2, $l1($h), 1, 0, 'C', true);
            }
            $pdf->Ln();
            $pdf->SetFont('Helvetica', '', 8.5);
            foreach ($anioE as $p) {
                $fila = [(int) $p['trimestre'] . '.º', $meses[(int) $p['trimestre']], (string) $p['meta_id'], mb_strimwidth(Metas::cantidad($p), 0, 34, '…'), date('d/m/Y', strtotime((string) $p['fecha_limite']))];
                foreach ($fila as $k => $v) {
                    $pdf->Cell($w[$k], 4.8, $l1($v), 1, 0, $k === 3 ? 'L' : 'C');
                }
                $pdf->Ln();
            }
            $pdf->Ln(1.5);
            self::rotulo($pdf, 'Metas del Plan de Desarrollo 2026-2030');
            $pdf->SetFont('Helvetica', '', 8.5);
            foreach (array_unique(array_map(static fn($p) => $p['meta_id'] . ': ' . $p['texto'], $anioE)) as $m) {
                $pdf->MultiCell(0, 3.9, $l1(mb_strimwidth((string) $m, 0, 260, '…')), 0, 'L');
            }

            $plan = $e['plan'] ?? null;
            if ($plan) {
                $pdf->Ln(1.5);
                self::rotulo($pdf, 'Plan de acción');
                $limites = [];
                foreach ($anioE as $p) {
                    $limites[(int) $p['trimestre']] = date('d/m/Y', strtotime((string) $p['fecha_limite']));
                }
                foreach ($plan['trimestres'] ?? [] as $t => $bloque) {
                    if ($pdf->GetY() > 240) {
                        $pdf->AddPage();
                    }
                    $pdf->SetFont('Helvetica', 'B', 9.5);
                    $pdf->SetFillColor(244, 247, 244);
                    $pdf->MultiCell(0, 5, $l1((['', '1.er', '2.º', '3.er', '4.º'][(int) $t] ?? $t) . ' trimestre · ' . ($bloque['enfoque'] ?? '') . (isset($limites[(int) $t]) ? '   (entrega: ' . $limites[(int) $t] . ')' : '')), 0, 'L', true);
                    $pdf->SetFont('Helvetica', '', 9);
                    foreach ($bloque['acciones'] ?? [] as $n => $a) {
                        $pdf->SetX(27);
                        $pdf->MultiCell(164, 4.2, $l1(($n + 1) . '. ' . $ref((string) $a)), 0, 'L');
                    }
                    if (!empty($bloque['zip'])) {
                        $pdf->SetFont('Helvetica', 'I', 8.5);
                        $pdf->SetX(27);
                        $pdf->MultiCell(164, 4, $l1('En el .zip: ' . implode('; ', $bloque['zip']) . '.'), 0, 'L');
                    }
                    $pdf->Ln(1);
                }
                foreach ($plan['coordina'] ?? [] as $c) {
                    $cod = $codigos[$c['metas']] ?? ($codigos[explode('|', (string) $c['metas'])[0]] ?? '');
                    $pdf->SetFont('Helvetica', '', 8.8);
                    $pdf->SetFont('Helvetica', 'B', 8.8);
                    $pdf->Write(4.2, $l1('Se coordina con la ficha ' . ($cod !== '' ? $cod . ' ' : '') . '(' . str_replace([',', '|EC'], [', ', ''], (string) $c['metas']) . ')'));
                    $pdf->SetFont('Helvetica', '', 8.8);
                    $pdf->Write(4.2, $l1(' para ' . $ref((string) $c['para']) . '.'));
                    $pdf->Ln(4.6);
                }
                if (!empty($plan['resultado'])) {
                    $pdf->Ln(0.5);
                    $pdf->SetFont('Helvetica', 'B', 9);
                    $pdf->MultiCell(0, 4.3, $l1('Resultado esperado al cierre del año: ') , 0, 'L');
                    $pdf->SetFont('Helvetica', '', 9);
                    $pdf->MultiCell(0, 4.3, $l1((string) $plan['resultado']), 0, 'L');
                }
            }

            // Cómo participar y QR al final de la última página de la ficha (esquina inferior derecha).
            $lado = 30.0;
            $y = 279.4 - 30 - $lado;
            if ($pdf->GetY() > $y - 6) {
                $pdf->AddPage();
            }
            $x = $pdf->GetPageWidth() - 25 - $lado;
            $pdf->SetDrawColor(...Hoja::VERDE);
            $pdf->SetLineWidth(0.3);
            $pdf->Line(25, $y - 3, 191, $y - 3);
            $pdf->SetXY(25, $y);
            $pdf->SetFont('Helvetica', 'B', 9.5);
            $pdf->Cell(130, 4.8, $l1('Comisión: un Responsable y colaboradores · Ficha ' . trim(($e['numero'] ?? '') . ' · ' . ($e['codigo'] ?? ''), ' ·')), 0, 2);
            $pdf->SetFont('Helvetica', '', 8.3);
            $pdf->MultiCell(128, 3.9, $l1('Cualquier profesor con cuenta en Traza FI puede postularse como Responsable o como colaborador escaneando el código. '
                . 'La coordinación elige a los integrantes, decide el papel de cada uno, les envía la invitación y cierra la comisión cuando tiene suficientes; entonces entra a los H.H. Consejos Académico y de Gobierno un mes antes '
                . 'de su inicio (las del primer trimestre, en la sesión extraordinaria de enero o principios de febrero). La comisión sube las evidencias '
                . 'de cada trimestre en Traza FI y, en el mes en que concluye, los Consejos validan su cumplimiento y emiten la constancia.'), 0, 'J');
            $url = $enlace($e);
            $pdf->SetAutoPageBreak(false);
            Qr::dibujar($pdf, $url, $x, $y, $lado);
            $pdf->SetFont('Helvetica', '', 6.5);
            $pdf->SetXY($x - 10, $y + $lado + 0.5);
            $pdf->Cell($lado + 10, 3, $l1(preg_replace('~^https?://~', '', $url)), 0, 0, 'C');
            $pdf->SetAutoPageBreak(true, 26);
        }
        return $pdf->Output('S');
    }

    private static function rotulo(Hoja $pdf, string $texto): void
    {
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->SetTextColor(...Hoja::VERDE);
        $pdf->Cell(0, 5, Hoja::l1(mb_strtoupper($texto)), 0, 1);
        $pdf->SetTextColor(25, 25, 25);
    }

    /**
     * Oficio de comisión o constancia de cumplimiento: un solo documento con los tres nombres, que firman el Subdirector
     * Académico como Secretario y el Director como Presidente de los H.H. Consejos Académico y de Gobierno.
     */
    public static function oficio(array $c, string $tipo, array $anio, array $sa, array $dir): string
    {
        $grado = static function (array $u): string {
            $f = Database::una('SELECT nombre, grado FROM usuarios WHERE id = ?', [(int) $u['id']]) ?: $u;
            return \App\Modules\Consejos\Services\Solicitudes::conGrado($f);
        };
        $nombres = array_map($grado, array_merge(array_filter($c['aceptados'], static fn($m) => $m['papel'] === 'responsable'), array_filter($c['aceptados'], static fn($m) => $m['papel'] !== 'responsable')));
        [$ini, $fin] = Comisiones::vigencia($anio);
        $pdf = Hoja::nueva('', true);
        $pdf->lugarFecha(date('Y-m-d'));
        $pdf->SetFont('Helvetica', 'B', 9.5);
        $pdf->Cell(0, 5, Hoja::l1('Asunto: ' . ($tipo === 'comision' ? 'Asignación de comisión' : 'Constancia de cumplimiento de comisión')), 0, 1, 'R');
        $pdf->Ln(3);
        $pdf->destinatario($nombres ? array_merge($nombres, ['Personal académico de la Facultad de Ingeniería']) : ['Personal académico']);
        $act = '«' . $c['actividad'] . '», correspondiente a las metas ' . $c['metas'] . ' del Plan de Desarrollo 2026-2030 de la Facultad de Ingeniería';
        if ($tipo === 'comision') {
            $pdf->texto('Por acuerdo de los H.H. Consejos Académico y de Gobierno de la Facultad de Ingeniería, y a propuesta de la ' . Puestos::nombre($c['puesto'])
                . ', se les asigna la comisión para atender, del ' . Comisiones::fechaLarga($ini) . ' al ' . Comisiones::fechaLarga($fin) . ', la actividad ' . $act . '.');
            $pdf->Ln(2);
            $pdf->texto('La comisión registra en Traza FI las evidencias de cada trimestre, que revisa la ' . Puestos::nombre($c['puesto'])
                . '. Al concluir, los H.H. Consejos validarán su cumplimiento para emitir la constancia correspondiente.');
        } else {
            $pdf->texto('Los H.H. Consejos Académico y de Gobierno de la Facultad de Ingeniería hacen constar que cumplieron la comisión que se les asignó para atender, del '
                . Comisiones::fechaLarga($ini) . ' al ' . Comisiones::fechaLarga($fin) . ', la actividad ' . $act . ', con todas sus entregas aceptadas por la '
                . Puestos::nombre($c['puesto']) . '.');
        }
        $pdf->Ln(2);
        $pdf->texto(Comisiones::integrantesTexto($c) . '.', 'B', 10, 'L');
        $pdf->Ln(2);
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $pdf->SetFillColor(232, 240, 233);
        foreach (['Trimestre' => 26, 'Meta' => 26, 'Se requiere' => 84, 'Fecha límite' => 30] as $h => $w) {
            $pdf->Cell($w, 5.5, Hoja::l1($h), 1, 0, 'C', true);
        }
        $pdf->Ln();
        $pdf->SetFont('Helvetica', '', 8.5);
        foreach ($anio as $p) {
            $pdf->Cell(26, 5, Hoja::l1((int) $p['trimestre'] . '.º'), 1, 0, 'C');
            $pdf->Cell(26, 5, Hoja::l1((string) $p['meta_id']), 1, 0, 'C');
            $pdf->Cell(84, 5, Hoja::l1(mb_strimwidth(Metas::cantidad($p), 0, 60, '…')), 1, 0);
            $pdf->Cell(30, 5, date('d/m/Y', strtotime((string) $p['fecha_limite'])), 1, 1, 'C');
        }
        $pdf->Ln(4);
        $pdf->texto('ATENTAMENTE', 'B', 10, 'C');
        $pdf->texto('PATRIA, CIENCIA Y TRABAJO', 'B', 10, 'C');
        $pdf->firmas([
            ['rol' => 'secretario', 'arriba' => '', 'nombre' => $grado($sa), 'cargo' => ['Secretario de los H.H. Consejos', 'Académico y de Gobierno']],
            ['rol' => 'presidente', 'arriba' => '', 'nombre' => $grado($dir), 'cargo' => ['Presidente de los H.H. Consejos', 'Académico y de Gobierno']],
        ], 18.0);
        return $pdf->Output('S');
    }
}
