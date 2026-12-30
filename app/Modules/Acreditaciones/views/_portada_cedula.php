<?php
/** Portada de una cédula. La valida siempre un nivel superior, nunca quien capturó. Variables: $def, $programa, $perfil, $periodo, $cedula, $estado, $registros, $captura, $valida. */
use App\Core\Portada;

$nCe = count($registros);
$capCe = $captura ? 'Tú' : (string) ($cedula['autor'] ?? '' ?: 'Quien atiende el criterio');
$valCe = $valida ? 'Tú' : (string) ($cedula['revisor'] ?? '' ?: 'Quien valida');
Portada::poner([
    'sobre' => $programa['nombre'] . ' · ' . $perfil['siglas'] . ' · ' . $periodo,
    'dato' => match ($estado) { 'cerrada' => $valida ? 'Te toca validarla' : 'Espera validación', 'validada' => 'La cédula está validada', 'observada' => 'Hay que corregirla', default => $nCe ? 'Captura lo que falte y ciérrala' : 'Captura el primer registro' },
    'cifras' => [[$nCe, $nCe === 1 ? 'registro' : 'registros']],
    'pasos' => [
        ['titulo' => $estado === 'observada' ? 'Corregir registros' : 'Capturar registros', 'quien' => $capCe, 'estado' => in_array($estado, ['cerrada', 'validada'], true) ? 'hecho' : 'actual'],
        ['titulo' => 'Cerrar cédula', 'quien' => $capCe, 'estado' => in_array($estado, ['cerrada', 'validada'], true) ? 'hecho' : 'futuro'],
        ['titulo' => 'Validación', 'quien' => $valCe, 'estado' => $estado === 'validada' ? 'hecho' : ($estado === 'cerrada' ? 'actual' : 'futuro')],
    ],
]);
