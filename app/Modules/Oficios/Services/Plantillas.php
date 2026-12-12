<?php
declare(strict_types=1);

namespace App\Modules\Oficios\Services;

use App\Core\App;
use App\Core\Database;
use App\Modules\Titulacion\Services\Hoja;
use InvalidArgumentException;
use RuntimeException;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * Plantillas de «Emitir oficio» (docs/OFICIOS.md). `libre` es el oficio de siempre; `justificante` es el oficio que solicita justificar las
 * faltas de alumnos: periodo, motivo, lista de alumnos y anexos (PDF o imagen) que se incluyen al final del mismo PDF firmado.
 */
final class Plantillas
{
    public const LIBRE = 'libre';
    public const JUSTIFICANTE = 'justificante';
    public const NOMBRES = [self::LIBRE => 'Oficio libre', self::JUSTIFICANTE => 'Justificante de faltas de alumnos'];
    public const MAX_ANEXOS = 6;
    private const EXT_ANEXOS = ['pdf', 'jpg', 'jpeg', 'png'];

    public const ASUNTO_JUSTIFICANTE = 'Justificación de inasistencias de alumnos';
    private const PARRAFO_1 = 'Por medio del presente, me permito solicitar su amable apoyo para justificar las inasistencias de las y los alumnos que se relacionan a continuación, quienes no pudieron asistir a sus clases en el periodo señalado por el motivo que se indica.';
    private const PARRAFO_2 = 'Le agradeceré las facilidades que se sirva otorgarles para que puedan presentar los trabajos y evaluaciones que hayan quedado pendientes durante su ausencia, sin que esto afecte su desempeño académico.';
    private const PARRAFO_3 = 'Sin otro particular, aprovecho la ocasión para enviarle un cordial saludo.';

    public static function valida(string $p): string
    {
        return isset(self::NOMBRES[$p]) ? $p : self::LIBRE;
    }

    /** @return array<int,array{0:string,1:string,2:string}> [nombre, cuenta, grupo] */
    public static function alumnos(string $texto): array
    {
        $filas = [];
        foreach (preg_split('/\R/u', $texto) ?: [] as $linea) {
            $linea = trim($linea);
            if ($linea === '') {
                continue;
            }
            $p = array_map('trim', preg_split('/[;\t|,]/u', $linea) ?: []);
            $filas[] = [mb_substr($p[0], 0, 120), mb_substr($p[1] ?? '', 0, 20), mb_substr($p[2] ?? '', 0, 40)];
        }
        return $filas;
    }

    /**
     * Cuerpo, asunto y datos del justificante a partir de lo capturado.
     * @param array<string,mixed> $in periodo, motivo, alumnos, asunto
     * @return array{asunto:string,cuerpo:string,datos:array<string,string>}
     */
    public static function justificante(array $in): array
    {
        $periodo = mb_substr(trim((string) ($in['periodo'] ?? '')), 0, 200);
        $motivo = mb_substr(trim((string) ($in['motivo'] ?? '')), 0, 600);
        $alumnos = mb_substr(trim((string) ($in['alumnos'] ?? '')), 0, 8000);
        if ($periodo === '' || $motivo === '') {
            throw new RuntimeException('Indica el periodo de inasistencia y el motivo.');
        }
        $filas = self::alumnos($alumnos);
        if (!$filas) {
            throw new RuntimeException('Agrega al menos una o un alumno (uno por renglón: nombre; cuenta; grupo).');
        }
        if (count($filas) > 200) {
            throw new RuntimeException('Máximo 200 alumnos por oficio.');
        }
        $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $tabla = '<table><tr><th>N.º</th><th>Nombre de la o el alumno</th><th>N.º de cuenta</th><th>Grupo</th></tr>';
        foreach ($filas as $i => $f) {
            $tabla .= '<tr><td>' . ($i + 1) . '</td><td>' . $e($f[0]) . '</td><td>' . $e($f[1]) . '</td><td>' . $e($f[2]) . '</td></tr>';
        }
        $tabla .= '</table>';
        $cuerpo = '<p>' . self::PARRAFO_1 . '</p><p><b>Periodo de inasistencia:</b> ' . $e($periodo) . '</p><p><b>Motivo:</b> ' . $e($motivo) . '</p>'
            . $tabla . '<p>' . self::PARRAFO_2 . '</p><p>' . self::PARRAFO_3 . '</p>';
        $asunto = trim((string) ($in['asunto'] ?? '')) !== '' ? (string) $in['asunto'] : self::ASUNTO_JUSTIFICANTE;
        return ['asunto' => $asunto, 'cuerpo' => $cuerpo, 'datos' => ['periodo' => $periodo, 'motivo' => $motivo, 'alumnos' => $alumnos]];
    }

    // ------------------------------------------------------------------ anexos

    /** Anexos que ya tiene el oficio. @return array<int,array{id:int,nombre:string,ruta:string,bytes:int}> */
    public static function anexos(int $oficioId): array
    {
        return Database::todas('SELECT id, nombre, ruta, bytes FROM ofs_adjuntos WHERE oficio_id = ? ORDER BY id', [$oficioId]);
    }

    /**
     * Guarda los archivos subidos (campo `anexos[]`) como anexos del oficio.
     * @return int cuántos se guardaron
     * @throws InvalidArgumentException si alguno no es válido (no se guarda ninguno de los siguientes)
     */
    public static function guardarAnexos(int $oficioId, int $usuarioId): int
    {
        $l = $_FILES['anexos'] ?? null;
        if (!is_array($l) || !is_array($l['name'] ?? null)) {
            return 0;
        }
        $subidos = [];
        foreach ($l['name'] as $i => $nombre) {
            if (($l['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $subidos[] = ['name' => (string) $nombre, 'type' => $l['type'][$i], 'tmp_name' => $l['tmp_name'][$i], 'error' => $l['error'][$i], 'size' => $l['size'][$i]];
        }
        if (!$subidos) {
            return 0;
        }
        if (count(self::anexos($oficioId)) + count($subidos) > self::MAX_ANEXOS) {
            throw new InvalidArgumentException('Máximo ' . self::MAX_ANEXOS . ' anexos por oficio.');
        }
        $n = 0;
        foreach ($subidos as $f) {
            $ruta = guardar_archivo_datos($f, 'oficios_sub/adjuntos', self::EXT_ANEXOS);
            $abs = rtrim((string) App::config('archivos')['storage'], '/\\') . '/' . $ruta;
            $nombre = mb_substr(basename(str_replace('\\', '/', $f['name'])), 0, 200);
            Database::ejecutar('INSERT INTO ofs_adjuntos (oficio_id, nombre, ruta, sha256, bytes, subido_por) VALUES (?,?,?,?,?,?)',
                [$oficioId, $nombre, $ruta, (string) hash_file('sha256', $abs), (int) filesize($abs), $usuarioId]);
            OficiosSub::anotar($oficioId, 'anexo', $nombre);
            $n++;
        }
        return $n;
    }

    /** Quita un anexo del oficio (y su archivo). */
    public static function quitarAnexo(int $oficioId, int $anexoId): void
    {
        $a = Database::una('SELECT ruta, nombre FROM ofs_adjuntos WHERE id = ? AND oficio_id = ?', [$anexoId, $oficioId]);
        if (!$a) {
            return;
        }
        Database::ejecutar('DELETE FROM ofs_adjuntos WHERE id = ?', [$anexoId]);
        $f = rtrim((string) App::config('archivos')['storage'], '/\\') . '/' . $a['ruta'];
        if (is_file($f)) {
            @unlink($f);
        }
        OficiosSub::anotar($oficioId, 'anexo', 'Se quitó: ' . $a['nombre']);
    }

    /**
     * Pega al final del PDF del oficio las páginas de los anexos (PDF) o las imágenes, sin hoja membretada.
     * @throws InvalidArgumentException si un anexo no se puede incluir
     */
    public static function unirAnexos(string $pdfBase, int $oficioId): string
    {
        $anexos = self::anexos($oficioId);
        if (!$anexos) {
            return $pdfBase;
        }
        $storage = rtrim((string) App::config('archivos')['storage'], '/\\');
        $pdf = new Hoja('P', 'mm', 'Letter');   // sin hoja membretada ni primera página en blanco
        $pdf->SetAutoPageBreak(false);
        $pdf->sinFondo = true;
        $n = $pdf->setSourceFile(StreamReader::createByString($pdfBase));
        for ($i = 1; $i <= $n; $i++) {
            $tpl = $pdf->importPage($i);
            $t = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($t['orientation'], [$t['width'], $t['height']]);
            $pdf->useTemplate($tpl);
        }
        foreach ($anexos as $a) {
            self::anexar($pdf, ['nombre' => $a['nombre'], 'ruta' => $storage . '/' . $a['ruta']]);
        }
        return $pdf->Output('S');
    }

    private static function anexar(Hoja $pdf, array $a): void
    {
        $ext = strtolower(pathinfo($a['ruta'], PATHINFO_EXTENSION));
        if ($ext === 'pdf') {
            try {
                $n = $pdf->setSourceFile($a['ruta']);
                for ($i = 1; $i <= $n; $i++) {
                    $tpl = $pdf->importPage($i);
                    $t = $pdf->getTemplateSize($tpl);
                    $pdf->AddPage($t['orientation'], [$t['width'], $t['height']]);
                    $pdf->useTemplate($tpl);
                }
            } catch (\Throwable) {
                throw new InvalidArgumentException('No se pudo incluir el PDF «' . $a['nombre'] . '» (formato no compatible). Vuelve a guardarlo como PDF estándar o tómale una captura y súbela como imagen.');
            }
            return;
        }
        $info = @getimagesize($a['ruta']);
        $origen = $info ? ($info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($a['ruta']) : @imagecreatefromjpeg($a['ruta'])) : false;
        if (!$info || !$origen) {
            throw new InvalidArgumentException('No se pudo leer la imagen «' . $a['nombre'] . '».');
        }
        $lienzo = imagecreatetruecolor($info[0], $info[1]);
        imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
        imagecopy($lienzo, $origen, 0, 0, 0, 0, $info[0], $info[1]);
        $tmp = tempnam(sys_get_temp_dir(), 'ofa') ?: throw new RuntimeException('Sin carpeta temporal.');
        imagejpeg($lienzo, $tmp, 88);
        $w = 190.0;
        $h = $w * $info[1] / $info[0];
        if ($h > 250) {
            $h = 250.0;
            $w = $h * $info[0] / $info[1];
        }
        $pdf->AddPage('P', 'Letter');
        $pdf->Image($tmp, (215.9 - $w) / 2, 14, $w, $h, 'JPG');
        @unlink($tmp);
    }
}
