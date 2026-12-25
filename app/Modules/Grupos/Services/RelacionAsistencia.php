<?php
declare(strict_types=1);

namespace App\Modules\Grupos\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Modules\Firmas\PdfFirmador;
use App\Modules\Titulacion\Services\Hoja;
use InvalidArgumentException;

/**
 * Relación de asistencia del grupo en PDF (docs/MIS_CLASES.md, «Relación de asistencia»): un renglón por alumno con asistencias,
 * justificadas, faltas y porcentaje, y el lugar para la firma del profesor. Se puede descargar o mandar a «Firmas → Por firmar»,
 * donde solo firma el profesor del grupo. No avisa a nadie.
 */
final class RelacionAsistencia
{
    /** @return array{bytes:string,area:string} área de la firma del profesor en JSON (puntos PDF) */
    public static function generar(array $g): array
    {
        $alumnos = Grupos::alumnos((int) $g['id']);
        $sesiones = Asistencias::sesiones((int) $g['id']);
        if (!$alumnos || !$sesiones) {
            throw new InvalidArgumentException('La relación se arma cuando el grupo ya tiene alumnos y al menos una sesión con asistencia.');
        }
        $cuentas = Asistencias::cuentas((int) $g['id']);
        $fechas = array_column($sesiones, 'fecha');
        $pdf = Hoja::nueva('', true);
        $pdf->setPrintFooter(false);
        $pdf->titulo('RELACIÓN DE ASISTENCIA');
        $pdf->datos([
            ['Asignatura', $g['materia'] . (($g['clave'] ?? '') !== '' ? ' (' . $g['clave'] . ')' : '')],
            ['Grupo', (string) $g['grupo']],
            ['Programa', Grupos::programas()[$g['programa']]['nombre'] ?? (string) $g['programa']],
            ['Semestre', (string) $g['periodo']],
            ['Profesor', (string) $g['profesor']],
            ['Sesiones registradas', count($sesiones) . ', del ' . date('d/m/Y', (int) strtotime(min($fechas))) . ' al ' . date('d/m/Y', (int) strtotime(max($fechas)))],
            ['Fecha de emisión', Hoja::fecha()],
        ]);
        $pdf->Ln(3);
        $marca = Riesgo::aplica($g);
        $w = $marca ? [9.0, 59.0, 18.0, 19.0, 13.0, 19.0, 29.0] : [9.0, 81.0, 19.0, 19.0, 15.0, 23.0];
        $tit = array_merge(['N.º', 'Alumno', 'Asistencias', 'Justificadas', 'Faltas', 'Asistencia'], $marca ? ['Alcanza evaluación'] : []);
        $ult = count($w) - 1;
        $enc = static function () use ($pdf, $w, $tit, $ult): void {
            $pdf->SetFillColor(...Hoja::VERDE);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('Helvetica', 'B', 8);
            foreach ($tit as $i => $t) {
                $pdf->Cell($w[$i], 7, Hoja::l1($t), 1, $i === $ult ? 1 : 0, $i === 1 ? 'L' : 'C', true);
            }
            $pdf->SetTextColor(25, 25, 25);
        };
        $enc();
        $bajos = 0;
        foreach ($alumnos as $i => $a) {
            if ($pdf->GetY() + 6 > 250) {
                $pdf->AddPage();
                $enc();
            }
            $c = $cuentas[(int) $a['usuario_id']] ?? ['presentes' => 0, 'justificadas' => 0, 'faltas' => 0, 'porcentaje' => null];
            $bajo = $marca && $c['porcentaje'] !== null && (float) $c['porcentaje'] < Riesgo::MINIMO;
            $bajos += $bajo ? 1 : 0;
            $pdf->SetFont('Helvetica', '', 8.5);
            $pdf->Cell($w[0], 6, (string) ($i + 1), 1, 0, 'C');
            $pdf->Cell($w[1], 6, Hoja::l1(mb_strimwidth((string) $a['nombre'], 0, $marca ? 38 : 52, '…')), 1, 0, 'L');
            $pdf->Cell($w[2], 6, (string) $c['presentes'], 1, 0, 'C');
            $pdf->Cell($w[3], 6, (string) $c['justificadas'], 1, 0, 'C');
            $pdf->Cell($w[4], 6, (string) $c['faltas'], 1, 0, 'C');
            $pdf->SetFont('Helvetica', $bajo ? 'B' : '', 8.5);
            $pdf->Cell($w[5], 6, Hoja::l1($c['porcentaje'] === null ? '—' : $c['porcentaje'] . ' %'), 1, $marca ? 0 : 1, 'C');
            if ($marca) {
                $pdf->Cell($w[6], 6, Hoja::l1($c['porcentaje'] === null ? '—' : Riesgo::derecho((float) $c['porcentaje'])), 1, 1, 'C');
            }
        }
        $pdf->Ln(3);
        $pdf->texto('El porcentaje es (asistencias + faltas justificadas) entre las sesiones registradas. Las faltas justificadas son las que cubre un justificante aprobado por la coordinación o la Subdirección Académica.'
            . ($marca ? ' «Alcanza evaluación» indica la que corresponde solo por asistencia: ordinaria con 80 % o más, extraordinaria con 60 % y a título de suficiencia con 30 % (' . Riesgo::FUNDAMENTO . ').' . ($bajos ? ' Con menos de 80 %: ' . $bajos . ($bajos === 1 ? ' alumno.' : ' alumnos.') : '') : ''), '', 8.5, 'L', 4.2);
        $pdf->Ln(6);
        // Firma del profesor: una línea centrada de 80 mm; el garabato va encima de ella.
        if ($pdf->GetY() + 40 > 279.4 - 26) {
            $pdf->AddPage();
        }
        $y = $pdf->GetY() + 26;
        $x = (215.9 - 80) / 2;
        $pdf->SetDrawColor(70, 70, 70);
        $pdf->SetLineWidth(0.2);
        $pdf->Line($x, $y, $x + 80, $y);
        $pdf->SetXY($x, $y + 0.8);
        $pdf->SetFont('Helvetica', 'B', 8.5);
        $pdf->MultiCell(80, 4, Hoja::l1(mb_strtoupper((string) $g['profesor'])), 0, 'C');
        $pdf->SetX($x);
        $pdf->SetFont('Helvetica', '', 8);
        $pdf->Cell(80, 3.8, Hoja::l1('Docente de la asignatura'), 0, 1, 'C');
        $mm = 72 / 25.4;
        $area = ['p' => $pdf->PageNo() - 1, 'x' => round(($x + 5) * $mm, 1), 'y' => round(($y - 19) * $mm, 1), 'w' => round(70 * $mm, 1), 'h' => round(18 * $mm, 1)];
        $pdf->SetTitle('Relación de asistencia · ' . $g['materia'] . ' · ' . $g['grupo'], true);
        return ['bytes' => $pdf->Output('S'), 'area' => (string) json_encode($area)];
    }

    /** Última relación enviada a firma, con su estado; null si no hay. */
    public static function ultima(array $g): ?array
    {
        $id = (int) ($g['relacion_solicitud_id'] ?? 0);
        return $id ? Database::una('SELECT id, folio, estado, creado_en FROM firma_solicitudes WHERE id = ?', [$id]) : null;
    }

    /** Arma la relación con lo registrado hasta hoy y la deja en «Por firmar» del profesor del grupo. @return int id de la solicitud */
    public static function enviarAFirma(array $g): int
    {
        $pdf = self::generar($g);
        $profesor = (int) $g['profesor_id'];
        $titulo = mb_strimwidth('Relación de asistencia · ' . $g['materia'] . ' · ' . $g['grupo'], 0, 180, '…');
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $id = Database::ejecutar("INSERT INTO firma_solicitudes (folio, creador_id, titulo, mensaje, modo) VALUES (?, ?, ?, ?, 'paralela')",
                ['tmp' . bin2hex(random_bytes(6)), $profesor, $titulo, 'Revisa la relación de asistencia del grupo y fírmala. Si después registras más sesiones, genera otra.']);
            Database::ejecutar('UPDATE firma_solicitudes SET folio = ? WHERE id = ?', [sprintf('FD-%s-%04d', date('Y'), $id), $id]);
            $dir = Acuerdos::storage() . '/firmas';
            if (!is_dir($dir)) {
                mkdir($dir, 0750, true);
            }
            $rel = 'firmas/relacion-' . $id . '-' . bin2hex(random_bytes(5)) . '.pdf';
            if (file_put_contents(Acuerdos::storage() . '/' . $rel, $pdf['bytes']) === false) {
                throw new \RuntimeException('No se pudo guardar el PDF de la relación.');
            }
            Database::ejecutar("INSERT INTO firma_documentos (solicitud_id, usuario_id, tipo, nombre, archivo, estampable) VALUES (?, ?, 'original', ?, ?, ?)",
                [$id, $profesor, mb_strimwidth('Relación de asistencia ' . $g['materia'] . ' ' . $g['grupo'], 0, 150, '…') . '.pdf', $rel, PdfFirmador::esEstampable(Acuerdos::storage() . '/' . $rel) ? 1 : 0]);
            Database::ejecutar('INSERT INTO firma_firmantes (solicitud_id, usuario_id, orden, area) VALUES (?, ?, 1, ?)', [$id, $profesor, $pdf['area']]);
            Database::ejecutar("INSERT INTO firma_eventos (solicitud_id, usuario_id, tipo, contenido) VALUES (?, ?, 'creacion', ?)", [$id, Auth::id(), 'Relación de asistencia del grupo enviada a firma del profesor.']);
            Database::ejecutar('UPDATE gru_grupos SET relacion_solicitud_id = ? WHERE id = ?', [$id, $g['id']]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return $id;
    }
}
