<?php
/** Portada de una comisión: su próximo compromiso y en qué etapa va (docs/DISENO_VISUAL.md). Variables: $c, $miembros, $miEstado, $compromiso. */
use App\Core\Portada;

$cuentaM = array_count_values(array_column($miembros, 'estado'));
$aceptaron = $cuentaM['aceptado'] ?? 0;
$porResponder = $cuentaM['invitado'] ?? 0;
$eCo = (string) $c['estado'];
Portada::poner([
    'sobre' => $miEstado === 'invitado' ? 'Te toca a ti' : (string) $c['titulo'],
    'dato' => match (true) {
        $miEstado === 'invitado' => 'Confirma si participas en la comisión',
        $eCo === 'concluida' => 'La comisión concluyó',
        !empty($compromiso['fecha']) => 'Próximo compromiso: ' . date('d/m/Y', (int) strtotime((string) $compromiso['fecha'])),
        $eCo === 'formacion' => 'Se está integrando el equipo',
        default => 'En seguimiento, sin compromiso con fecha',
    },
    'texto' => $miEstado === 'invitado' ? (string) $c['titulo'] : '',
    'pasos' => [
        ['titulo' => 'Creación', 'quien' => (string) $c['depto'], 'estado' => 'hecho'],
        ['titulo' => 'Integración', 'quien' => $aceptaron . ' confirmados' . ($porResponder ? ', ' . $porResponder . ' por responder' : ''), 'estado' => $eCo === 'formacion' ? 'actual' : 'hecho'],
        ['titulo' => 'Seguimiento', 'quien' => 'Integrantes', 'estado' => match ($eCo) { 'formacion' => 'futuro', 'en_seguimiento' => 'actual', default => 'hecho' }],
        ['titulo' => 'Conclusión', 'quien' => (string) $c['depto'], 'estado' => $eCo === 'concluida' ? 'hecho' : 'futuro'],
    ],
]);
