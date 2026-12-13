<?php
/**
 * Genera un PDF de ejemplo para subir en un tutorial (docs/TUTORIALES_VIDEO.md): datos ficticios, marca «EJEMPLO».
 *   php tools/tutoriales/archivo_ejemplo.php <ruta_salida.pdf> "<Título>" ["<Persona ficticia>"]
 * La letra la impone lib/fpdf (DM Sans).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 2) . '/lib/fpdf/fpdf.php';

[$salida, $titulo, $persona] = [$argv[1] ?? '', $argv[2] ?? 'Documento', $argv[3] ?? 'Persona Ejemplo'];
if ($salida === '' || !str_ends_with(strtolower($salida), '.pdf')) {
    fwrite(STDERR, "Uso: archivo_ejemplo.php <salida.pdf> <título> [persona]\n");
    exit(1);
}
$pdf = new FPDF('P', 'mm', 'Letter');
$pdf->SetMargins(25, 25, 25);
$pdf->AddPage();
$pdf->SetTextColor(230, 230, 230);
$pdf->SetFont('', 'B', 90);
$pdf->Text(38, 170, 'EJEMPLO');
$pdf->SetTextColor(44, 82, 52);
$pdf->SetFont('', 'B', 18);
$pdf->MultiCell(0, 9, $titulo);
$pdf->Ln(4);
$pdf->SetTextColor(40, 40, 40);
$pdf->SetFont('', '', 11);
$pdf->MultiCell(0, 6, 'Nombre: ' . $persona);
$pdf->MultiCell(0, 6, 'Facultad de Ingeniería');
$pdf->Ln(6);
$pdf->MultiCell(0, 6, 'Este documento es un ejemplo con datos ficticios, hecho para los tutoriales en video de Traza FI. '
    . 'No tiene validez oficial ni corresponde a ninguna persona real.');
@mkdir(dirname($salida), 0777, true);
$pdf->Output('F', $salida);
echo json_encode(['archivo' => $salida], JSON_UNESCAPED_UNICODE), PHP_EOL;
