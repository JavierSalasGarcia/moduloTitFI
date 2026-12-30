<?php
/** Portada del seguimiento semestral de un criterio. Variables: $programa, $criterio, $periodo, $encargados, $evidencias, $corte. */
use App\Core\Portada;

$eCt = (string) ($corte['estado'] ?? '');
$nEv = count($evidencias);
$cerr = in_array($eCt, ['cerrado', 'validado'], true);
Portada::poner([
    'sobre' => $programa['nombre'] . ' · ' . $periodo,
    'dato' => match (true) { $eCt === 'validado' => 'El corte está validado', $eCt === 'cerrado' => 'El corte espera validación', $eCt === 'observado' => 'El corte tiene observaciones', !$encargados => 'Falta asignar responsable', $nEv > 0 => $nEv . ($nEv === 1 ? ' evidencia subida' : ' evidencias subidas'), default => 'Faltan las evidencias del semestre' },
    'pasos' => [
        ['titulo' => 'Responsable', 'quien' => 'Coordinación', 'estado' => $encargados ? 'hecho' : 'actual'],
        ['titulo' => 'Subir evidencias', 'quien' => 'Integrantes', 'estado' => $cerr || $nEv ? 'hecho' : ($encargados ? 'actual' : 'futuro')],
        ['titulo' => $eCt === 'observado' ? 'Atender observaciones' : 'Cerrar corte', 'quien' => 'Responsable', 'estado' => $cerr ? 'hecho' : ($encargados && $nEv ? 'actual' : 'futuro')],
        ['titulo' => 'Validar corte', 'quien' => 'Coordinación', 'estado' => $eCt === 'validado' ? 'hecho' : ($eCt === 'cerrado' ? 'actual' : 'futuro')],
    ],
]);
