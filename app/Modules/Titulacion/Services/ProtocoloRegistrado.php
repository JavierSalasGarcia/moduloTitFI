<?php
declare(strict_types=1);

namespace App\Modules\Titulacion\Services;

use App\Core\Audit;
use App\Core\Persona;
use App\Modules\Titulacion\Catalogo;
use App\Modules\Titulacion\RevisionRepository;
use App\Modules\Titulacion\TitulacionRepository;
use RuntimeException;

/**
 * Protocolo registrado. Los revisores solo leen la copia anónima (doble ciego); cuando el comité aprueba, el sistema le
 * antepone una portada con el folio, los nombres del pasante, la asesoría y los revisores, y el sello del responsable del
 * comité, y entrega el documento al pasante, a la asesoría y al responsable.
 */
final class ProtocoloRegistrado
{
    public static function emitir(array $ronda, array $tramite, array $usuario): void
    {
        if (empty($ronda['documento_id'])) {
            throw new RuntimeException('La vuelta no tiene el protocolo firmado.');
        }
        $doc = TitulacionRepository::documento((int) $ronda['documento_id']);
        $origen = $doc && !empty($doc['ruta']) ? FirmaElectronica::almacen() . '/' . $doc['ruta'] : '';
        if ($origen === '' || !is_file($origen)) {
            throw new RuntimeException('No se encontró el protocolo firmado.');
        }
        $datos = $tramite['datos'] ?? [];
        $p = $datos['datos'] ?? [];
        $r = $datos['protocolo'] ?? [];
        $carrera = Catalogo::carreras()[$ronda['carrera']]['nombre'] ?? (string) $ronda['carrera'];
        $revisores = array_map(static fn(array $a): string => Persona::tratamiento(['nombre' => $a['miembro_nombre']]), RevisionProtocolo::revisiones((int) $ronda['id']));
        $asesor = trim((string) ($r['asesor'] ?? '')) !== '' ? Persona::tratamiento(['nombre' => (string) $r['asesor'], 'grado' => $r['asesor_grado'] ?? null]) : '—';
        $coasesor = trim((string) ($r['coasesor'] ?? '')) !== '' ? Persona::tratamiento(['nombre' => (string) $r['coasesor'], 'grado' => $r['coasesor_grado'] ?? null]) : 'No aplica';
        $responsable = Persona::tratamiento($usuario);

        // 1. Portada con los datos que la revisión mantuvo reservados.
        $pdf = Hoja::nueva('', true);
        $pdf->titulo('Protocolo registrado', (string) (Catalogo::modalidad((string) $tramite['modalidad'])['nombre'] ?? ''));
        $pdf->lugarFecha();
        $pdf->datos([
            ['Folio del trámite', (string) $tramite['folio']],
            ['Pasante', (string) ($p['nombre'] ?? $ronda['alumno_nombre'])], ['Número de cuenta', (string) ($p['cuenta'] ?? '')],
            ['Licenciatura', $carrera],
            ['Título del trabajo', (string) ($ronda['titulo'] ?? '')],
            ['Asesor', $asesor], ['Coasesor', $coasesor],
            ['Revisores (doble ciego)', $revisores ? implode('; ', $revisores) : '—'],
            ['Vueltas de revisión', (string) (int) $ronda['numero']],
            ['Fecha de aprobación', Hoja::fecha()],
        ], 52);
        $pdf->texto('El Comité de Revisión de Protocolos de la licenciatura aprobó este protocolo mediante una revisión de doble ciego: quienes lo revisaron no conocieron al pasante ni a su asesoría, y el pasante conoce a sus revisores. Se anexa el protocolo con las firmas del pasante y de su asesoría.', '', 9.5);
        $pdf->Ln(2);
        $pdf->texto('Recuerde: la autorización de un coasesor, cuando lo haya, debe someterse a los H.H. Consejos Académico y de Gobierno antes del examen previo.', 'B', 9);
        $cajas = $pdf->firmas([['rol' => 'responsable', 'arriba' => 'REGISTRÓ', 'nombre' => $responsable, 'cargo' => ['RESPONSABLE DEL COMITÉ DE REVISIÓN DE PROTOCOLOS']]], 26);
        $bytesPortada = $pdf->Output('S');

        $dir = FirmaElectronica::almacen() . '/titulacion/' . (int) $tramite['id'];
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $sufijo = bin2hex(random_bytes(6));
        $portada = $dir . '/_portada_' . $sufijo . '.pdf';
        $unido = $dir . '/_unido_' . $sufijo . '.pdf';
        $relFinal = 'titulacion/' . (int) $tramite['id'] . '/protocolo_registrado_' . $sufijo . '.pdf';
        file_put_contents($portada, $bytesPortada);
        try {
            // 2. Portada + protocolo firmado en un solo PDF.
            $fpdi = new \setasign\Fpdi\Fpdi();
            $fpdi->SetAutoPageBreak(false);
            foreach ([$portada, $origen] as $archivo) {
                $n = $fpdi->setSourceFile($archivo);
                for ($i = 1; $i <= $n; $i++) {
                    $tpl = $fpdi->importPage($i);
                    $dim = $fpdi->getTemplateSize($tpl);
                    $fpdi->AddPage($dim['orientation'], [$dim['width'], $dim['height']]);
                    $fpdi->useTemplate($tpl);
                }
            }
            $fpdi->Output('F', $unido);
            // 3. Sello electrónico del responsable sobre la portada.
            $c = $cajas['responsable'];
            $mm = 25.4 / 72;
            SelloPdf::estampar(
                $unido, FirmaElectronica::almacen() . '/' . $relFinal, (int) $c['p'], ((float) $c['x'] + (float) $c['w'] / 2) * $mm, (float) $c['y'] * $mm - 1.0,
                'FIRMA ELECTRÓNICA · RESPONSABLE DEL COMITÉ',
                [mb_strtoupper($responsable), 'Firmado el ' . date('d/m/Y H:i') . ' · ' . $tramite['folio']]
            );
        } finally {
            @unlink($portada);
            @unlink($unido);
        }
        $hash = hash_file('sha256', FirmaElectronica::almacen() . '/' . $relFinal) ?: '';
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        RevisionRepository::actualizarRonda((int) $ronda['id'], [
            'registrado_ruta' => $relFinal, 'registrado_hash' => $hash, 'registrado_en' => date('Y-m-d H:i:s'), 'registrado_token' => hash('sha256', $token),
        ]);
        TitulacionRepository::evento((int) $tramite['id'], (int) $usuario['id'], 'revision', 'Protocolo registrado: se agregó la portada con los nombres y se entregó al pasante, a la asesoría y al responsable del comité.');
        Audit::record('titulacion::protocolo_registrado', 'correcto', 'Ronda ' . (int) $ronda['id'] . ' · ' . substr($hash, 0, 12));
        self::entregar($ronda, $tramite, $token, $responsable);
    }

    /** Aviso con el protocolo registrado al pasante, a la asesoría y a quienes encabezan el comité. */
    private static function entregar(array $ronda, array $tramite, string $token, string $responsable): void
    {
        $r = $tramite['datos']['protocolo'] ?? [];
        $titulo = (string) ($ronda['titulo'] ?? '');
        $enlaceToken = Correo::enlace('titulacion/registrado/t/' . $token);
        $texto = 'El protocolo «' . $titulo . '» (' . $tramite['folio'] . ') quedó registrado: lo aprobó el Comité de Revisión de Protocolos. El documento incluye la portada con el folio, los nombres del pasante, de la asesoría y de los revisores, y el protocolo con las firmas.';
        $destinos = [];
        $destinos[strtolower((string) $ronda['alumno_email'])] = [(string) $ronda['alumno_nombre'], Correo::enlace('titulacion/registrado/' . (int) $ronda['id']), 'Abrir el protocolo registrado'];
        foreach (['asesor', 'coasesor'] as $rol) {
            $mail = strtolower(trim((string) ($r[$rol . '_correo'] ?? '')));
            if ($mail !== '') {
                $destinos[$mail] ??= [['nombre' => (string) ($r[$rol] ?? ''), 'grado' => $r[$rol . '_grado'] ?? null, 'genero' => $r[$rol . '_genero'] ?? null], $enlaceToken, 'Abrir el protocolo registrado'];
            }
        }
        foreach (RevisionRepository::encargados((string) $ronda['carrera']) as $e) {
            $destinos[strtolower((string) $e['email'])] ??= [(string) $e['nombre'], Correo::enlace('titulacion/registrado/' . (int) $ronda['id']), 'Abrir el protocolo registrado'];
        }
        foreach ($destinos as $mail => [$nombre, $url, $boton]) {
            if ($mail !== '') {
                Correo::enviar($mail, $nombre, 'Protocolo registrado · ' . $tramite['folio'], $texto, $boton, $url, 'protocolo_registrado', (int) $tramite['id']);
            }
        }
    }
}
