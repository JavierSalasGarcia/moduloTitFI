<?php
declare(strict_types=1);

namespace App\Modules\Acreditaciones;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Modules\Consejos\Services\FirmaConfig;
use App\Modules\Consejos\Services\SolicitudOficio;
use App\Modules\Consejos\Services\Solicitudes;
use App\Modules\Metas\Services\Puestos;
use App\Modules\Notificaciones\Notificaciones;
use App\Modules\Titulacion\Services\Autoridades;
use App\Modules\Titulacion\Services\Hoja;

/**
 * Comisión anual de acreditación de una carrera ante los HH. Consejos: un solo oficio por carrera, organismo y año con todas las
 * comisiones de criterio (decisión del responsable, 2026-12-25), y una constancia anual de cumplimiento por carrera.
 *
 * (sin fila): la coordinación asigna responsables y colaboradores por criterio.
 * enviada:    la coordinación envía la solicitud a la cartera de los Consejos antes de que inicie el año de comisión.
 * aprobada:   con el aval de los Consejos, la Subdirección Académica la aprueba; el oficio de comisión va a «Por firmar» (Secretario y
 *             Presidente de los Consejos) y los encargos quedan «Con oficio de comisión».
 * cumplida:   la coordinación solicita la constancia: entran los criterios con los dos cortes del año validados.
 * constancia: con la validación de los Consejos, la Subdirección Académica emite la constancia (mismas dos firmas).
 */
final class Comisiones
{
    public const ESTADOS = ['' => 'Sin enviar a los HH. Consejos', 'enviada' => 'En los HH. Consejos', 'aprobada' => 'Aprobada, con oficio de comisión',
        'cumplida' => 'Constancia solicitada a los HH. Consejos', 'constancia' => 'Con constancia de cumplimiento'];

    public static function de(int $programaId, string $perfil, int $anio): ?array
    {
        return Database::una('SELECT * FROM acr_comisiones WHERE programa_id = ? AND perfil = ? AND anio = ?', [$programaId, $perfil, $anio]);
    }

    /** Vigencia de la comisión anual: del 1 de febrero del año al 31 de enero del siguiente. @return array{0:string,1:string} */
    public static function vigencia(int $anio): array
    {
        return [$anio . '-02-01', ($anio + 1) . '-01-31'];
    }

    public static function fechaLarga(string $iso): string
    {
        $m = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $t = strtotime($iso);
        return (int) date('j', $t) . ' de ' . $m[(int) date('n', $t)] . ' de ' . date('Y', $t);
    }

    /**
     * Criterios del organismo que tienen responsable en el año, en el orden del marco.
     * @return list<array{num:string,nombre:string,responsables:string[],colaboradores:string[],ids:int[],completo:bool}>
     */
    public static function criterios(int $programaId, array $perfil, int $anio): array
    {
        $enc = Seguimiento::encargos($programaId, $perfil['clave'], $anio);
        $validados = [];
        foreach (Database::todas('SELECT criterio, COUNT(*) n FROM acr_cortes WHERE programa_id = ? AND perfil = ? AND periodo IN (?, ?) AND estado = "validado" GROUP BY criterio',
            [$programaId, $perfil['clave'], $anio . 'A', $anio . 'B']) as $c) {
            $validados[(string) $c['criterio']] = (int) $c['n'];
        }
        $r = [];
        foreach ($perfil['estructura'] as $cat) {
            foreach ($cat['hijos'] as $h) {
                $e = $enc[$h['num']] ?? [];
                $resp = array_values(array_filter($e, static fn(array $x): bool => $x['papel'] === 'responsable'));
                if (!$resp) {
                    continue;
                }
                $col = array_values(array_filter($e, static fn(array $x): bool => $x['papel'] !== 'responsable'));
                $r[] = ['num' => (string) $h['num'], 'nombre' => (string) $h['nombre'],
                    'responsables' => array_values(array_unique(array_column($resp, 'nombre'))), 'colaboradores' => array_values(array_unique(array_column($col, 'nombre'))),
                    'ids' => array_values(array_unique(array_map('intval', array_column($e, 'usuario_id')))), 'completo' => ($validados[(string) $h['num']] ?? 0) >= 2];
            }
        }
        return $r;
    }

    /** Lo que la sesión puede hacer hoy con la comisión de la carrera: '', enviar, aprobar, cumplimiento o constancia. */
    public static function accion(array $programa, array $perfil, int $anio): string
    {
        $rango = Seguimiento::rango(Seguimiento::papel($programa));
        $c = self::de($programa['id'], $perfil['clave'], $anio);
        $estado = (string) ($c['estado'] ?? '');
        if ($estado === '' && $rango >= 3) {
            return self::criterios($programa['id'], $perfil, $anio) ? 'enviar' : '';
        }
        if ($estado === 'enviada' && $rango >= 4) {
            return 'aprobar';
        }
        if ($estado === 'aprobada' && $rango >= 3) {
            return array_filter(self::criterios($programa['id'], $perfil, $anio), static fn(array $x): bool => $x['completo']) ? 'cumplimiento' : '';
        }
        return $estado === 'cumplida' && $rango >= 4 ? 'constancia' : '';
    }

    private static function tabla(array $criterios, bool $cortes = false): string
    {
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $h = '<table><thead><tr><th>Criterio</th><th>Responsable</th><th>Colaboradores</th>' . ($cortes ? '<th>Cortes del año</th>' : '') . '</tr></thead><tbody>';
        foreach ($criterios as $c) {
            $h .= '<tr><td>' . $esc($c['num'] . ' ' . $c['nombre']) . '</td><td>' . $esc(implode(', ', $c['responsables'])) . '</td><td>' . $esc(implode(', ', $c['colaboradores']) ?: '—') . '</td>'
                . ($cortes ? '<td>Los dos validados</td>' : '') . '</tr>';
        }
        return $h . '</tbody></table>';
    }

    private static function solicitud(array $programa, string $plantilla, string $html, string $ante, array $ids, string $modo): array
    {
        $uid = (int) Auth::id();
        $coord = mb_substr(Puestos::nombre($programa['siglas']), 0, 200);
        $sid = (int) Database::ejecutar(
            "INSERT INTO consejos_solicitudes (folio, solicitante_id, grupo, plantilla, solicitud_html, antecedentes_html, profesores, coordinador_id, coordinacion, estado, vobo_tipo, vobo_por, vobo_en, enviado_en, modo_solicitante, modo_vobo)
             VALUES ('', ?, 'profesor', ?, ?, ?, ?, ?, ?, 'visto_bueno', 'enterado', ?, NOW(), NOW(), ?, ?)",
            [$uid, $plantilla, $html, $ante, implode(',', $ids), $uid, $coord, $uid, $modo, $modo]
        );
        $folio = Solicitudes::folio($sid);
        Database::ejecutar('UPDATE consejos_solicitudes SET folio = ? WHERE id = ?', [$folio, $sid]);
        \App\Core\FirmaAusencia::registrar('consejos_solicitud', $sid, $uid);
        try {
            SolicitudOficio::regenerar(Database::una('SELECT * FROM consejos_solicitudes WHERE id = ?', [$sid]));
        } catch (\Throwable $ex) {
            error_log('Acreditaciones: oficio de la solicitud a Consejos: ' . $ex->getMessage());
        }
        return [$sid, $folio];
    }

    /** La coordinación envía a la cartera de los Consejos la comisión del año: todos los criterios con responsable. @throws \InvalidArgumentException */
    public static function enviar(array $programa, array $perfil, int $anio): string
    {
        if (self::accion($programa, $perfil, $anio) !== 'enviar') {
            throw new \InvalidArgumentException('La comisión se envía una vez, cuando al menos un criterio tiene responsable.');
        }
        $cr = self::criterios($programa['id'], $perfil, $anio);
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        [$ini, $fin] = self::vigencia($anio);
        $coord = Puestos::nombre($programa['siglas']);
        $html = '<p>' . $esc($coord) . ' solicita a los H.H. Consejos Académico y de Gobierno el aval para <b>asignar la comisión de acreditación</b> del programa de '
            . $esc($programa['nombre']) . ', que atenderá, del ' . $esc(self::fechaLarga($ini)) . ' al ' . $esc(self::fechaLarga($fin)) . ', los criterios del ' . $esc((string) $perfil['marco'])
            . ' (' . $esc((string) $perfil['siglas']) . ') que se indican, cada uno con su responsable y sus colaboradores.</p>';
        $ante = '<ul><li>Comisiones por criterio para ' . $anio . ' (' . count($cr) . '):</li></ul>' . self::tabla($cr)
            . '<p><i>Solicitud generada en Traza FI desde Acreditaciones. Cada comisión registra sus evidencias de forma continua y cierra un corte el 1 de agosto y otro el 1 de febrero.</i></p>';
        $modo = FirmaConfig::efectivo('solicitud_solicitante');
        [$sid, $folio] = self::solicitud($programa, 'acr_comision', $html, $ante, array_values(array_unique(array_merge(...array_column($cr, 'ids')))), $modo);
        Database::ejecutar('INSERT INTO acr_comisiones (programa_id, perfil, anio, estado, solicitud_asignacion_id, enviada_por) VALUES (?,?,?,"enviada",?,?)',
            [$programa['id'], $perfil['clave'], $anio, $sid, Auth::id()]);
        foreach (Solicitudes::destinatariosCartera() as $d) {
            Solicitudes::avisar((int) $d['id'], 'Nueva solicitud en cartera: ' . $folio,
                $coord . ' envió la solicitud de asignación de la comisión de acreditación de ' . $programa['nombre'] . ' (' . $perfil['siglas'] . ', ' . $anio . '). Ya está en la cartera de casos para el Consejo.',
                'consejos/solicitudes/' . $sid, 'Ver la solicitud');
        }
        return 'Solicitud ' . $folio . ' enviada a la cartera de los HH. Consejos' . ($modo === 'autografa' ? '. Imprime el oficio, fírmalo y sube el escaneado en la solicitud.' : '.');
    }

    /** Con el aval de los Consejos, la Subdirección Académica aprueba; el oficio de comisión va a firma y los encargos quedan comisionados. */
    public static function aprobar(array $programa, array $perfil, int $anio): string
    {
        if (self::accion($programa, $perfil, $anio) !== 'aprobar') {
            throw new \InvalidArgumentException('Solo se aprueba una comisión que está en los Consejos.');
        }
        $c = self::de($programa['id'], $perfil['clave'], $anio);
        $cr = self::criterios($programa['id'], $perfil, $anio);
        $fid = self::aFirma($programa, $perfil, $anio, 'comision', $cr);
        Database::ejecutar('UPDATE acr_comisiones SET estado = "aprobada", aprobada_por = ?, aprobada_en = NOW(), firma_comision_id = ? WHERE id = ?', [Auth::id(), $fid, (int) $c['id']]);
        Database::ejecutar('UPDATE acr_encargos SET estado = "comisionado" WHERE programa_id = ? AND perfil = ? AND anio = ?', [$programa['id'], $perfil['clave'], $anio]);
        foreach (Database::todas('SELECT DISTINCT u.email FROM acr_encargos e JOIN usuarios u ON u.id = e.usuario_id WHERE e.programa_id = ? AND e.perfil = ? AND e.anio = ?', [$programa['id'], $perfil['clave'], $anio]) as $u) {
            Notificaciones::crear((string) $u['email'], 'Tu comisión de acreditación fue aprobada',
                'Los HH. Consejos avalaron la comisión de acreditación de ' . $programa['nombre'] . ' (' . $perfil['siglas'] . ', ' . $anio . '). El oficio de comisión está en firma; tus criterios están en «Me toca».',
                'acreditaciones/mis', 'acreditaciones');
        }
        return 'Comisión aprobada. El oficio de comisión quedó en «Por firmar» del Subdirector Académico y después del Director.';
    }

    /** La coordinación solicita la constancia anual: entran los criterios con los dos cortes del año validados. */
    public static function solicitarConstancia(array $programa, array $perfil, int $anio): string
    {
        if (self::accion($programa, $perfil, $anio) !== 'cumplimiento') {
            throw new \InvalidArgumentException('La constancia se solicita cuando la comisión está aprobada y al menos un criterio tiene validados los dos cortes del año.');
        }
        $c = self::de($programa['id'], $perfil['clave'], $anio);
        $todos = self::criterios($programa['id'], $perfil, $anio);
        $cr = array_values(array_filter($todos, static fn(array $x): bool => $x['completo']));
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $coord = Puestos::nombre($programa['siglas']);
        $html = '<p>' . $esc($coord) . ' solicita a los H.H. Consejos Académico y de Gobierno la validación y la <b>constancia anual de cumplimiento</b> de la comisión de acreditación del programa de '
            . $esc($programa['nombre']) . ', que atendió en ' . $anio . ' los criterios del ' . $esc((string) $perfil['marco']) . ' (' . $esc((string) $perfil['siglas']) . ') que se indican.</p>';
        $ante = '<ul><li>Criterios con los dos cortes del año validados en Traza FI (' . count($cr) . ' de ' . count($todos) . '):</li></ul>' . self::tabla($cr, true)
            . '<p><i>Solicitud generada en Traza FI desde Acreditaciones. Los criterios que no cerraron y validaron sus dos cortes no entran en la constancia.</i></p>';
        [$sid, $folio] = self::solicitud($programa, 'acr_cumplimiento', $html, $ante, array_values(array_unique(array_merge(...array_column($cr, 'ids')))), 'interna');
        Database::ejecutar('UPDATE acr_comisiones SET estado = "cumplida", solicitud_cumplimiento_id = ? WHERE id = ?', [$sid, (int) $c['id']]);
        foreach (Solicitudes::destinatariosCartera() as $d) {
            Solicitudes::avisar((int) $d['id'], 'Nueva solicitud en cartera: ' . $folio,
                'Constancia anual de cumplimiento de la comisión de acreditación de ' . $programa['nombre'] . ' (' . $perfil['siglas'] . ', ' . $anio . '). Ya está en la cartera de casos para el Consejo.',
                'consejos/solicitudes/' . $sid, 'Ver la solicitud');
        }
        return 'Solicitud ' . $folio . ' de constancia enviada a la cartera de los HH. Consejos, con ' . count($cr) . ' de ' . count($todos) . ' criterios.';
    }

    /** Con la validación de los Consejos, la Subdirección Académica emite la constancia de la carrera (a firma). */
    public static function emitirConstancia(array $programa, array $perfil, int $anio): string
    {
        if (self::accion($programa, $perfil, $anio) !== 'constancia') {
            throw new \InvalidArgumentException('La constancia se emite cuando la coordinación ya la solicitó y los Consejos la validaron.');
        }
        $c = self::de($programa['id'], $perfil['clave'], $anio);
        $cr = array_values(array_filter(self::criterios($programa['id'], $perfil, $anio), static fn(array $x): bool => $x['completo']));
        $fid = self::aFirma($programa, $perfil, $anio, 'constancia', $cr);
        Database::ejecutar('UPDATE acr_comisiones SET estado = "constancia", firma_constancia_id = ? WHERE id = ?', [$fid, (int) $c['id']]);
        return 'La constancia quedó en «Por firmar» del Subdirector Académico y después del Director.';
    }

    /** Oficio de comisión o constancia anual de la carrera: una tabla con cada criterio, su responsable y sus colaboradores. */
    public static function oficio(array $programa, array $perfil, int $anio, string $tipo, array $criterios, array $sa, array $dir): string
    {
        $grado = static function (array $u): string {
            $f = Database::una('SELECT nombre, grado FROM usuarios WHERE id = ?', [(int) $u['id']]) ?: $u;
            return Solicitudes::conGrado($f);
        };
        [$ini, $fin] = self::vigencia($anio);
        $coord = Puestos::nombre($programa['siglas']);
        $pdf = Hoja::nueva('', true);
        $pdf->lugarFecha(date('Y-m-d'));
        $pdf->SetFont('Helvetica', 'B', 9.5);
        $pdf->Cell(0, 5, Hoja::l1('Asunto: ' . ($tipo === 'comision' ? 'Asignación de la comisión de acreditación' : 'Constancia anual de cumplimiento')), 0, 1, 'R');
        $pdf->Ln(3);
        $pdf->destinatario(['Integrantes de la comisión de acreditación', 'Programa de ' . $programa['nombre'], 'Facultad de Ingeniería']);
        $marco = 'los criterios del ' . $perfil['marco'] . ' (' . $perfil['siglas'] . ') del programa de ' . $programa['nombre'];
        if ($tipo === 'comision') {
            $pdf->texto('Por acuerdo de los H.H. Consejos Académico y de Gobierno de la Facultad de Ingeniería, y a propuesta de la ' . $coord
                . ', se les asigna la comisión para atender, del ' . self::fechaLarga($ini) . ' al ' . self::fechaLarga($fin) . ', ' . $marco . ', como se indica en la tabla.');
            $pdf->Ln(2);
            $pdf->texto('Cada comisión registra en Traza FI sus evidencias de forma continua y cierra un corte el 1 de agosto y otro el 1 de febrero, que valida un nivel superior. '
                . 'Al concluir el año, los H.H. Consejos validarán el cumplimiento para emitir la constancia correspondiente.');
        } else {
            $pdf->texto('Los H.H. Consejos Académico y de Gobierno de la Facultad de Ingeniería hacen constar que las personas que se indican cumplieron la comisión que se les asignó para atender, del '
                . self::fechaLarga($ini) . ' al ' . self::fechaLarga($fin) . ', ' . $marco . ', con los dos cortes del año cerrados y validados en Traza FI.');
        }
        $pdf->Ln(3);
        $w = [62.0, 52.0, 52.0];
        $x0 = $pdf->GetX();
        $enc = static function () use ($pdf, $w): void {
            $pdf->SetFont('Helvetica', 'B', 8.5);
            $pdf->SetFillColor(232, 240, 233);
            foreach (['Criterio', 'Responsable', 'Colaboradores'] as $i => $h) {
                $pdf->Cell($w[$i], 5.5, Hoja::l1($h), 1, $i === 2 ? 1 : 0, 'C', true);
            }
            $pdf->SetFont('Helvetica', '', 8);
        };
        $enc();
        foreach ($criterios as $c) {
            $celdas = [$c['num'] . ' ' . $c['nombre'], implode(', ', $c['responsables']), implode(', ', $c['colaboradores']) ?: '—'];
            $renglones = 1;
            foreach ($celdas as $i => $t) {
                $renglones = max($renglones, (int) ceil($pdf->GetStringWidth(Hoja::l1($t)) / ($w[$i] - 3)));
            }
            if ($pdf->GetY() + 4.2 * $renglones + 2 > 245) {
                $pdf->AddPage();
                $enc();
            }
            $y0 = $pdf->GetY();
            $alto = 0.0;
            $x = $x0;
            foreach ($celdas as $i => $t) {
                $pdf->SetXY($x, $y0);
                $pdf->MultiCell($w[$i], 4.2, Hoja::l1($t), 0, 'L');
                $alto = max($alto, $pdf->GetY() - $y0);
                $x += $w[$i];
            }
            $x = $x0;
            foreach ($w as $ancho) {
                $pdf->Rect($x, $y0, $ancho, $alto);
                $x += $ancho;
            }
            $pdf->SetXY($x0, $y0 + $alto);
        }
        if ($pdf->GetY() > 205) {
            $pdf->AddPage();
        }
        $pdf->Ln(5);
        $pdf->texto('ATENTAMENTE', 'B', 10, 'C');
        $pdf->texto('PATRIA, CIENCIA Y TRABAJO', 'B', 10, 'C');
        $pdf->firmas([
            ['rol' => 'secretario', 'arriba' => '', 'nombre' => $grado($sa), 'cargo' => ['Secretario de los H.H. Consejos', 'Académico y de Gobierno']],
            ['rol' => 'presidente', 'arriba' => '', 'nombre' => $grado($dir), 'cargo' => ['Presidente de los H.H. Consejos', 'Académico y de Gobierno']],
        ], 18.0);
        return $pdf->Output('S');
    }

    /** Manda el oficio a Firmas: Subdirector Académico y luego Director. @return int firma_solicitudes.id */
    private static function aFirma(array $programa, array $perfil, int $anio, string $tipo, array $criterios): int
    {
        $sa = Autoridades::subdirector();
        $dir = Autoridades::director();
        if (!$sa || !$dir) {
            throw new \InvalidArgumentException('Falta registrar al ' . (!$sa ? 'Subdirector Académico' : 'Director') . ' en Puestos y relevos.');
        }
        $pdf = self::oficio($programa, $perfil, $anio, $tipo, $criterios, $sa, $dir);
        $rel = 'firmas/acreditaciones/' . $tipo . '-' . (int) $programa['id'] . '-' . $anio . '-' . bin2hex(random_bytes(4)) . '.pdf';
        $abs = rtrim((string) App::config('archivos.storage'), '/\\') . '/' . $rel;
        if (!is_dir(dirname($abs))) {
            mkdir(dirname($abs), 0750, true);
        }
        file_put_contents($abs, $pdf);
        $autor = (int) (Auth::id() ?: $sa['id']);
        $titulo = ($tipo === 'comision' ? 'Oficio de comisión de acreditación' : 'Constancia anual de acreditación') . ' · ' . $programa['siglas'] . ' ' . $perfil['siglas'] . ' (' . $anio . ')';
        $fid = (int) Database::ejecutar("INSERT INTO firma_solicitudes (folio, creador_id, titulo, mensaje, modo) VALUES ('', ?, ?, ?, 'secuencial')",
            [$autor, mb_substr($titulo, 0, 180), 'Comisión de acreditación de ' . $programa['nombre'] . ': ' . count($criterios) . ' criterios. Firman el Secretario y el Presidente de los H.H. Consejos Académico y de Gobierno.']);
        Database::ejecutar('UPDATE firma_solicitudes SET folio = ? WHERE id = ?', [sprintf('FD-%s-%04d', date('Y'), $fid), $fid]);
        Database::ejecutar("INSERT INTO firma_documentos (solicitud_id, usuario_id, tipo, nombre, archivo, estampable) VALUES (?, ?, 'original', ?, ?, 1)", [$fid, $autor, mb_substr($titulo, 0, 150) . '.pdf', $rel]);
        Database::ejecutar('INSERT INTO firma_firmantes (solicitud_id, usuario_id, orden) VALUES (?, ?, 1), (?, ?, 2)', [$fid, (int) $sa['id'], $fid, (int) $dir['id']]);
        Database::ejecutar("INSERT INTO firma_eventos (solicitud_id, usuario_id, tipo, contenido) VALUES (?, ?, 'creacion', ?)", [$fid, $autor, 'Generado por Acreditaciones.']);
        \App\Core\AvisoFirma::solicitud($fid);
        return $fid;
    }
}
