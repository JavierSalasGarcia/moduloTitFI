<?php
/** Ruta de un caso: en qué estado va. Variables: $expediente, $oficina. No agrega datos que la página no muestre. */
use App\Core\Portada;

$eCa = (string) $expediente['estado'];
$areaCa = (string) $oficina['nombre'];
$hechosCa = ['abierto' => 1, 'en_seguimiento' => 1, 'en_espera' => 1, 'atendido' => 3, 'cerrado' => 4][$eCa] ?? 1;
Portada::poner(['ruta' => 'Ruta del caso', 'pasos' => Portada::enOrden([
    ['Caso abierto', $areaCa], [$eCa === 'en_espera' ? 'En espera' : 'Seguimiento', $areaCa], ['Atendido', $areaCa], ['Cerrado', $areaCa],
], $hechosCa)]);
