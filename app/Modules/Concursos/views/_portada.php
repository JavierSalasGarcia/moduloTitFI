<?php
/** Portada de un concurso: fase y fecha que importa. No dice quién hace el prefiltro, ni autores, ni votos. Variables: $c, $fase, $abierta, $noun, $usuario. */
use App\Core\Portada;
use App\Modules\Concursos\Concursos;

$ordCo = ['proximo' => -1, 'recepcion' => 0, 'revision' => 1, 'votacion' => 2, 'computo' => 3, 'resultados' => 5][$fase] ?? -1;
$pasosCo = [];
foreach ([['Recepción', 'Participantes'], ['Prefiltro', 'Comité organizador'], ['Votación', 'Comunidad'], ['Cómputo', 'Comité organizador'], ['Resultados', 'Para todos']] as $kC => $pC) {
    $pasosCo[] = ['titulo' => $pC[0], 'quien' => $pC[1], 'estado' => $kC === 0 && $abierta ? 'actual' : ($ordCo === 5 || $kC < $ordCo ? 'hecho' : ($kC === $ordCo ? 'actual' : 'futuro'))];
}
Portada::poner([
    'sobre' => match (true) { $abierta => 'Recibe obras hasta el ' . Concursos::fechaHora($c['recepcion_fin']), $fase === 'votacion' => 'Vota hasta el ' . Concursos::fechaHora($c['votacion_fin']), $fase === 'resultados' => 'Ya hay resultados', $fase === 'proximo' => 'Próximamente', default => 'En proceso' },
    'dato' => (string) $c['titulo'],
    'boton' => $abierta && $usuario ? ['texto' => 'Subir mi ' . $noun, 'href' => '#participar'] : null,
    'pasos' => $pasosCo,
]);
