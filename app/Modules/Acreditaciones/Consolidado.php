<?php
declare(strict_types=1);

namespace App\Modules\Acreditaciones;

use App\Core\Database;
use App\Modules\Titulacion\Services\Hoja;

/**
 * Consolidado de la carrera (etapa 2b): por criterio, sus encargados, la nota de cada corte, las evidencias validadas y, al final,
 * las cédulas validadas. Anual (los dos periodos de un año de comisión) o de ciclo (todos los periodos con registros).
 */
final class Consolidado
{
    /** Años de comisión con algún registro de la carrera, del más antiguo al más reciente. @return int[] */
    public static function anios(int $programaId, string $perfil): array
    {
        $r = [];
        foreach (['acr_cortes', 'acr_evidencias', 'acr_cedulas'] as $t) {
            foreach (Database::todas("SELECT DISTINCT LEFT(periodo, 4) a FROM $t WHERE programa_id = ? AND perfil = ?", [$programaId, $perfil]) as $f) {
                $r[(int) $f['a']] = true;
            }
        }
        foreach (Database::todas('SELECT DISTINCT anio FROM acr_encargos WHERE programa_id = ? AND perfil = ?', [$programaId, $perfil]) as $f) {
            $r[(int) $f['anio']] = true;
        }
        ksort($r);
        return array_keys($r);
    }

    /** @param int[] $anios */
    public static function pdf(array $programa, array $perfil, array $anios): string
    {
        $periodos = [];
        foreach ($anios as $a) {
            array_push($periodos, $a . 'A', $a . 'B');
        }
        if (!$periodos) {
            throw new \InvalidArgumentException('Todavía no hay nada registrado para consolidar.');
        }
        $in = implode(',', array_fill(0, count($periodos), '?'));
        $base = [$programa['id'], $perfil['clave']];
        $cortes = $evid = [];
        foreach (Database::todas("SELECT c.*, u.nombre AS autor, r.nombre AS revisor FROM acr_cortes c JOIN usuarios u ON u.id = c.cerrado_por LEFT JOIN usuarios r ON r.id = c.revisado_por
            WHERE c.programa_id = ? AND c.perfil = ? AND c.periodo IN ($in) ORDER BY c.periodo", array_merge($base, $periodos)) as $c) {
            $cortes[(string) $c['criterio']][] = $c;
        }
        foreach (Database::todas("SELECT criterio, periodo, titulo, aspecto, estado FROM acr_evidencias WHERE programa_id = ? AND perfil = ? AND periodo IN ($in) ORDER BY periodo, id", array_merge($base, $periodos)) as $e) {
            $evid[(string) $e['criterio']][] = $e;
        }
        $enc = [];
        foreach ($anios as $a) {
            foreach (Seguimiento::encargos($programa['id'], $perfil['clave'], $a) as $num => $lista) {
                foreach ($lista as $e) {
                    $enc[(string) $num][$e['nombre'] . ' (' . mb_strtolower(Seguimiento::PAPELES[$e['papel']]) . ')'] = true;
                }
            }
        }
        $ciclo = count($anios) > 1;
        $pdf = Hoja::nueva('', true);
        $pdf->setPrintFooter(false);
        $pdf->titulo($ciclo ? 'CONSOLIDADO DEL CICLO DE ACREDITACIÓN' : 'CONSOLIDADO ANUAL DE ACREDITACIÓN');
        $validados = 0;
        $total = 0;
        foreach ($perfil['estructura'] as $cat) {
            foreach ($cat['hijos'] as $h) {
                $total++;
                $validados += count(array_filter($cortes[(string) $h['num']] ?? [], static fn(array $c): bool => $c['estado'] === 'validado')) >= count($periodos) ? 1 : 0;
            }
        }
        $pdf->datos([
            ['Programa', (string) $programa['nombre']],
            ['Organismo', $perfil['siglas'] . ' · ' . $perfil['marco']],
            ['Periodos', $periodos[0] . ' a ' . $periodos[count($periodos) - 1] . ' (comisión de febrero de ' . $anios[0] . ' a enero de ' . ($anios[count($anios) - 1] + 1) . ')'],
            ['Criterios con todos sus cortes validados', $validados . ' de ' . $total],
            ['Fecha de emisión', Hoja::fecha()],
        ], 70.0);
        foreach ($perfil['estructura'] as $cat) {
            $pdf->Ln(3);
            if ($pdf->GetY() > 235) {
                $pdf->AddPage();
            }
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->SetFillColor(...Hoja::VERDE);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->Cell(0, 6.5, Hoja::l1(' ' . $cat['num'] . '. ' . mb_strimwidth((string) $cat['nombre'], 0, 95, '…')), 0, 1, 'L', true);
            $pdf->SetTextColor(25, 25, 25);
            $vacios = [];
            foreach ($cat['hijos'] as $h) {
                $num = (string) $h['num'];
                if (!isset($enc[$num]) && empty($cortes[$num]) && empty($evid[$num])) {
                    $vacios[] = $num;
                    continue;
                }
                if ($pdf->GetY() > 240) {
                    $pdf->AddPage();
                }
                $pdf->Ln(2);
                $pdf->texto($num . ' ' . $h['nombre'], 'B', 9.5, 'L', 4.6);
                $pdf->texto('Encargados: ' . (isset($enc[$num]) ? implode(', ', array_keys($enc[$num])) : 'sin asignar') . '.', '', 8.5, 'L', 4.2);
                foreach ($cortes[$num] ?? [] as $c) {
                    $pdf->texto('Corte ' . $c['periodo'] . ' · ' . $c['estado'] . ($c['revisor'] ? ' por ' . $c['revisor'] : '') . ((int) $c['extemporaneo'] === 1 ? ' · extemporáneo' : '') . ' · cerró ' . $c['autor'] . ':', 'B', 8.5, 'L', 4.2);
                    $pdf->texto((string) $c['nota'], '', 8.5, 'J', 4.2);
                }
                if (empty($cortes[$num])) {
                    $pdf->texto('Sin cortes cerrados en el periodo.', 'I', 8.5, 'L', 4.2);
                }
                $ok = array_values(array_filter($evid[$num] ?? [], static fn(array $e): bool => $e['estado'] === 'validada'));
                $pdf->texto('Evidencias validadas: ' . count($ok) . ' de ' . count($evid[$num] ?? []) . ' subidas.', '', 8.5, 'L', 4.2);
                foreach ($ok as $e) {
                    $pdf->texto('   · ' . $e['periodo'] . ($e['aspecto'] !== '' ? ' · cédula ' . $e['aspecto'] : '') . ' · ' . $e['titulo'], '', 8, 'L', 3.9);
                }
            }
            if ($vacios) {
                $pdf->Ln(2);
                $pdf->texto('Sin encargados ni registros en el periodo: ' . implode(', ', $vacios) . '.', 'I', 8.5, 'L', 4.2);
            }
        }
        $defs = Cedulas::delPerfil($perfil);
        $ced = Database::todas("SELECT c.*, u.nombre AS autor, r.nombre AS revisor FROM acr_cedulas c JOIN usuarios u ON u.id = c.capturada_por LEFT JOIN usuarios r ON r.id = c.revisada_por
            WHERE c.programa_id = ? AND c.perfil = ? AND c.estado = 'validada' AND c.periodo IN ($in) ORDER BY c.cedula, c.periodo", array_merge($base, $periodos));
        foreach ($ced as $c) {
            $def = $defs[(string) $c['cedula']] ?? null;
            if (!$def) {
                continue;
            }
            $pdf->AddPage();
            $pdf->texto('Cédula ' . $def['clave'] . ' · ' . $def['nombre'], 'B', 10.5, 'L', 5);
            $pdf->texto('Periodo ' . $c['periodo'] . ' · capturó ' . $c['autor'] . ' · validó ' . ($c['revisor'] ?? '') . '.', '', 8.5, 'L', 4.2);
            $pdf->Ln(2);
            Cedulas::dibujar($pdf, $def, json_decode((string) $c['datos'], true) ?: []);
        }
        return $pdf->Output('S');
    }
}
