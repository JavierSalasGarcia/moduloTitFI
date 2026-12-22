<?php
declare(strict_types=1);

namespace App\Modules\Acreditaciones;

use App\Core\{Auth, Database};
use App\Modules\Metas\Services\Comisiones;
use App\Modules\Titulacion\Services\{Hoja, Qr};

/**
 * Catálogo de comisiones de acreditación: una ficha por criterio del organismo, con lo que pide, la información de
 * entrada, lo que hace cada participante y lo que se entrega en cada corte. Las fichas están en catalogo/<perfil>.json
 * (las genera tools/acreditaciones/catalogo_*.py). El PDF sigue el formato del catálogo de comisiones del Plan de
 * Desarrollo; el QR de cada ficha sirve para postularse y, cerrada la postulación, para ver la comisión y las relacionadas.
 */
final class Catalogo
{
    private const ALFABETO = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /** @return array{metas_plan:list<string>,fichas:array<string,array>}|null */
    public static function de(string $perfil): ?array
    {
        static $c = [];
        if (!array_key_exists($perfil, $c)) {
            $f = __DIR__ . '/catalogo/' . basename($perfil) . '.json';
            $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
            $c[$perfil] = is_array($d) && !empty($d['fichas']) ? $d : null;
        }
        return $c[$perfil];
    }

    public static function ficha(string $perfil, string $criterio): ?array
    {
        return self::de($perfil)['fichas'][$criterio] ?? null;
    }

    /** Año de comisión del catálogo: de septiembre a enero se prepara el año siguiente. */
    public static function anio(): int
    {
        [$a, $b] = Seguimiento::anios();
        return in_array((int) date('n'), [9, 10, 11, 12, 1], true) ? $b : $a;
    }

    /** Código de la ficha de un criterio en una carrera: cinco caracteres fijos, sin letras ambiguas. */
    public static function codigo(int $programaId, string $perfil, string $criterio): string
    {
        $h = sha1('acr|' . $programaId . '|' . $perfil . '|' . $criterio);
        $n = hexdec(substr($h, 0, 12));
        $cod = '';
        for ($i = 0; $i < 5; $i++) {
            $cod .= self::ALFABETO[$n % 31];
            $n = intdiv($n, 31);
        }
        return $cod;
    }

    /** @return array{programa:array,perfil:array,criterio:array,ficha:array}|null */
    public static function porCodigo(string $codigo): ?array
    {
        $codigo = strtoupper(trim($codigo));
        if (!preg_match('/^[2-9A-Z]{5}$/D', $codigo)) {
            return null;
        }
        foreach (Perfiles::programas() as $p) {
            foreach (Seguimiento::perfilesDe($p['id']) as $clave) {
                $cat = self::de($clave);
                $perfil = Perfiles::uno($clave);
                if (!$cat || !$perfil) {
                    continue;
                }
                foreach ($cat['fichas'] as $num => $f) {
                    if (self::codigo($p['id'], $clave, (string) $num) === $codigo) {
                        $crit = Seguimiento::criterio($perfil, (string) $num);
                        return $crit ? ['programa' => $p, 'perfil' => $perfil, 'criterio' => $crit, 'ficha' => $f] : null;
                    }
                }
            }
        }
        return null;
    }

    // ------------------------------------------------------------------ postulación
    public static function cerrada(int $programaId, string $perfil, string $criterio, int $anio): bool
    {
        return (bool) Database::valor('SELECT 1 FROM acr_cierres WHERE programa_id = ? AND perfil = ? AND criterio = ? AND anio = ?', [$programaId, $perfil, $criterio, $anio]);
    }

    /** @return list<array> */
    public static function postulaciones(int $programaId, string $perfil, string $criterio, int $anio): array
    {
        return Database::todas('SELECT s.*, u.nombre, u.email FROM acr_postulaciones s JOIN usuarios u ON u.id = s.usuario_id WHERE s.programa_id = ? AND s.perfil = ? AND s.criterio = ? AND s.anio = ? ORDER BY s.estado = "propuesta" DESC, s.papel = "responsable" DESC, u.nombre', [$programaId, $perfil, $criterio, $anio]);
    }

    public static function postular(int $programaId, string $perfil, string $criterio, int $anio, string $papel, string $aspecto): void
    {
        if (self::cerrada($programaId, $perfil, $criterio, $anio)) {
            throw new \InvalidArgumentException('La postulación a esta comisión ya se cerró.');
        }
        Database::ejecutar(
            'INSERT INTO acr_postulaciones (programa_id, perfil, criterio, anio, usuario_id, papel, aspecto) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE papel = VALUES(papel), aspecto = VALUES(aspecto), estado = "propuesta"',
            [$programaId, $perfil, $criterio, $anio, Auth::id(), $papel === 'responsable' ? 'responsable' : 'colaborador', $papel === 'responsable' ? '' : $aspecto]
        );
    }

    // ------------------------------------------------------------------ comisiones relacionadas
    /**
     * Comisiones con las que se coordina la ficha: las de otros criterios del mismo catálogo y las del Plan de
     * Desarrollo de la carrera que comparten metas de acreditación. @return array{acreditacion:list<array>,plan:list<array>}
     */
    public static function relacionadas(array $programa, array $perfil, array $ficha, int $anio): array
    {
        $enc = Seguimiento::encargos($programa['id'], $perfil['clave'], $anio);
        $acr = [];
        foreach ($ficha['coordina'] ?? [] as $c) {
            $crit = Seguimiento::criterio($perfil, (string) $c['ficha']);
            if (!$crit) {
                continue;
            }
            $acr[] = [
                'num' => $crit['num'], 'nombre' => $crit['nombre'], 'para' => (string) $c['para'], 'codigo' => self::codigo($programa['id'], $perfil['clave'], $crit['num']),
                'integrantes' => array_map(static fn(array $e): array => ['nombre' => $e['nombre'], 'papel' => $e['papel']], $enc[$crit['num']] ?? []),
            ];
        }
        $plan = [];
        $metas = self::de($perfil['clave'])['metas_plan'] ?? [];
        if ($metas) {
            try {
                $w = implode(' OR ', array_fill(0, count($metas), 'c.metas LIKE ?'));
                $filas = Database::todas("SELECT c.id, c.metas, c.actividad FROM pdm_comisiones c WHERE c.puesto = ? AND c.anio = ? AND ($w) ORDER BY c.id", array_merge([$programa['siglas'], $anio], array_map(static fn(string $m): string => '%' . $m . '%', $metas)));
                foreach ($filas as $f) {
                    $m = Database::todas('SELECT u.nombre, m.papel FROM pdm_comision_miembros m JOIN usuarios u ON u.id = m.usuario_id WHERE m.comision_id = ? ORDER BY m.papel = "responsable" DESC, u.nombre', [$f['id']]);
                    $plan[] = ['metas' => (string) $f['metas'], 'actividad' => (string) $f['actividad'], 'integrantes' => $m];
                }
            } catch (\Throwable) {
                $plan = [];
            }
        }
        return ['acreditacion' => $acr, 'plan' => $plan];
    }

    // ------------------------------------------------------------------ PDF
    private static function rotulo(Hoja $pdf, string $texto): void
    {
        if ($pdf->GetY() > 238) {
            $pdf->AddPage();
        }
        $pdf->Ln(1.2);
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->SetTextColor(...Hoja::VERDE);
        $pdf->Cell(0, 5, Hoja::l1(mb_strtoupper($texto)), 0, 1);
        $pdf->SetTextColor(25, 25, 25);
    }

    /** @param list<string> $lineas */
    private static function vinetas(Hoja $pdf, array $lineas, float $tam = 9.0): void
    {
        $pdf->SetFont('Helvetica', '', $tam);
        foreach ($lineas as $l) {
            $pdf->SetX(27);
            $pdf->MultiCell(164, 4.2, Hoja::l1('• ' . $l), 0, 'L');
        }
    }

    private static function bloque(Hoja $pdf, string $quien, array $lineas): void
    {
        if (!$lineas) {
            return;
        }
        if ($pdf->GetY() > 245) {
            $pdf->AddPage();
        }
        $pdf->SetFont('Helvetica', 'B', 9.3);
        $pdf->SetFillColor(244, 247, 244);
        $pdf->MultiCell(0, 5, Hoja::l1($quien), 0, 'L', true);
        self::vinetas($pdf, $lineas);
        $pdf->Ln(0.8);
    }

    /** PDF del catálogo de una carrera para un organismo y un año de comisión. */
    public static function pdf(array $programa, array $perfil, int $anio): string
    {
        $cat = self::de($perfil['clave']);
        if (!$cat) {
            throw new \RuntimeException('Este organismo aún no tiene catálogo.');
        }
        $l1 = [Hoja::class, 'l1'];
        $pdf = Hoja::nueva('', true);
        $pdf->SetAutoPageBreak(true, 26);
        $total = count($cat['fichas']);
        $i = 0;
        foreach ($cat['fichas'] as $num => $f) {
            $num = (string) $num;
            $crit = Seguimiento::criterio($perfil, $num);
            if (!$crit) {
                continue;
            }
            if ($i++ > 0) {
                $pdf->AddPage();
            }
            $cod = self::codigo($programa['id'], $perfil['clave'], $num);
            $pdf->SetY(36);
            $pdf->titulo('Catálogo de comisiones de acreditación ' . $anio, $programa['nombre'] . ' · ' . $perfil['siglas'] . ', ' . $perfil['marco']);
            $y0 = $pdf->GetY();
            $pdf->SetFillColor(...Hoja::VERDE);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('Helvetica', 'B', 22);
            $pdf->SetXY(25, $y0);
            $pdf->Cell(52, 13, $l1($programa['siglas'] . ' ' . $num), 0, 0, 'C', true);
            $pdf->SetTextColor(...Hoja::VERDE);
            $pdf->SetFont('Helvetica', 'B', 15);
            $pdf->SetXY(80, $y0 + 0.5);
            $pdf->Cell(60, 7, $l1('Código ' . $cod), 0, 2, 'L');
            $pdf->SetFont('Helvetica', '', 8.5);
            $pdf->SetTextColor(90, 90, 90);
            $pdf->Cell(110, 5, $l1('Ficha ' . $i . ' de ' . $total . ' del catálogo · ' . $crit['categoria']), 0, 0, 'L');
            $pdf->SetTextColor(25, 25, 25);
            $pdf->SetXY(25, $y0 + 15);
            $pdf->SetFont('Helvetica', 'B', 12);
            $pdf->MultiCell(0, 5.6, $l1($perfil['niveles'][1] . ' ' . $num . '. ' . $crit['nombre']), 0, 'L');

            self::rotulo($pdf, 'Qué pide el organismo');
            $pdf->SetFont('Helvetica', '', 9.5);
            $pdf->MultiCell(0, 4.5, $l1((string) $f['pide']), 0, 'J');

            self::rotulo($pdf, 'Información de entrada: qué se necesita, quién la entrega y cuándo');
            self::vinetas($pdf, array_map(static fn(array $e): string => $e['dato'] . '. Entrega: ' . $e['fuente'] . '. ' . $e['cuando'] . '.', $f['entradas']));

            self::rotulo($pdf, 'Qué hace cada participante');
            self::bloque($pdf, 'Responsable del criterio', $f['responsable']);
            self::bloque($pdf, 'Colaboradores', $f['colaborador']);
            self::bloque($pdf, 'Áreas que aportan información', $f['areas']);
            self::bloque($pdf, 'Coordinación de la carrera y Subdirección Académica', ['La coordinación asigna a la comisión, valida lo que sube el responsable y valida el corte.', 'La Subdirección Académica valida lo que sube la coordinación. Nadie valida lo propio.']);

            self::rotulo($pdf, 'Vigencia');
            $pdf->SetFont('Helvetica', '', 9.5);
            $pdf->MultiCell(0, 4.5, $l1('De febrero de ' . $anio . ' a enero de ' . ($anio + 1) . '. Dos cortes: el del periodo de febrero a julio y el de agosto a enero.'), 0, 'L');

            self::rotulo($pdf, 'Lo que se entrega en cada corte');
            self::bloque($pdf, 'Corte del periodo ' . $anio . 'A · fecha límite 01/08/' . $anio, $f['cortes']['A'] ?: ['Sin entrega en este corte; solo la nota del periodo si hubo cambios.']);
            self::bloque($pdf, 'Corte del periodo ' . $anio . 'B · fecha límite 01/02/' . ($anio + 1), $f['cortes']['B'] ?: ['Sin entrega en este corte; solo la nota del periodo si hubo cambios.']);
            $pdf->SetFont('Helvetica', 'I', 8.5);
            $pdf->SetX(27);
            $pdf->MultiCell(164, 4, $l1('En cada corte el responsable escribe una nota de lo que cambió y lo que se encontró. Lo que se sube después de la fecha queda marcado como extemporáneo.'), 0, 'L');

            if (!empty($f['cedulas'])) {
                self::rotulo($pdf, 'Cédulas y formatos del organismo');
                $nombres = array_column($perfil['formatos'], 'nombre', 'clave');
                self::vinetas($pdf, array_map(static fn(string $k): string => (preg_match('/^\d/', $k) ? 'Cédula ' . $k . ': ' : '') . ($nombres[$k] ?? $k), $f['cedulas']));
            }
            self::rotulo($pdf, (string) ($cat['rotulo_evidencias'] ?? 'Evidencias que el organismo da como ejemplo'));
            self::vinetas($pdf, $f['evidencias'], 8.8);
            if (!empty($crit['seaes'])) {
                self::rotulo($pdf, 'Criterios transversales del SEAES que atiende');
                $pdf->SetFont('Helvetica', '', 9);
                $pdf->MultiCell(0, 4.3, $l1(implode('; ', array_map(static fn(string $s): string => Perfiles::SEAES[$s] ?? $s, $crit['seaes'])) . '.'), 0, 'L');
            }
            if (!empty($f['coordina'])) {
                self::rotulo($pdf, 'Se coordina con');
                foreach ($f['coordina'] as $c) {
                    $otro = Seguimiento::criterio($perfil, (string) $c['ficha']);
                    $pdf->SetFont('Helvetica', 'B', 8.8);
                    $pdf->SetX(27);
                    $pdf->Write(4.2, $l1('Ficha ' . $programa['siglas'] . ' ' . $c['ficha'] . ' · ' . self::codigo($programa['id'], $perfil['clave'], (string) $c['ficha']) . ' (' . ($otro['nombre'] ?? '') . ')'));
                    $pdf->SetFont('Helvetica', '', 8.8);
                    $pdf->Write(4.2, $l1(' para ' . $c['para'] . '.'));
                    $pdf->Ln(4.6);
                }
            }
            self::rotulo($pdf, 'Resultado esperado al cierre del año');
            $pdf->SetFont('Helvetica', '', 9.3);
            $pdf->MultiCell(0, 4.4, $l1((string) $f['resultado']), 0, 'L');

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
            $pdf->Cell(130, 4.8, $l1('Comisión: un Responsable y colaboradores · Ficha ' . $programa['siglas'] . ' ' . $num . ' · ' . $cod), 0, 2);
            $pdf->SetFont('Helvetica', '', 8.3);
            $pdf->MultiCell(128, 3.9, $l1('Cualquier profesor con cuenta en Traza FI puede postularse como Responsable o como colaborador escaneando el código. '
                . 'La coordinación elige a los integrantes y cierra la postulación; la comisión entra a los H.H. Consejos Académico y de Gobierno antes de iniciar. '
                . 'Cerrada la postulación, el mismo código muestra a los integrantes y a las comisiones con las que se coordina. '
                . 'Al cierre del año, con los dos cortes validados, se emite la constancia de cumplimiento.'), 0, 'J');
            $url = Comisiones::url('acreditaciones/c/' . $cod);
            $pdf->SetAutoPageBreak(false);
            Qr::dibujar($pdf, $url, $x, $y, $lado);
            $pdf->SetFont('Helvetica', '', 6.5);
            $pdf->SetXY($x - 10, $y + $lado + 0.5);
            $pdf->Cell($lado + 10, 3, $l1((string) preg_replace('~^https?://~', '', $url)), 0, 0, 'C');
            $pdf->SetAutoPageBreak(true, 26);
        }
        return $pdf->Output('S');
    }
}
