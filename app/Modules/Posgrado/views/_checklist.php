<?php
/**
 * Lista de documentos que faltan, en cualquier orden, y el botón «Enviar a validación».
 * Espera: $ev, $pv, $t, $captura (bool), $base, $csrf.
 */
$vistos = [];
$lista = ['devueltos' => [], 'subir' => [], 'enviar' => [], 'fisico' => [], 'linea' => [], 'revision' => []];
$fuentes = [];
if (!$pv['hecho']) {
    $fuentes['prev-'] = array_filter($pv['requisitos'], static fn(array $r): bool => $r['clave'] !== 'reporte_previo' || $pv['programado']);
}
$fuentes['req-'] = $ev['requisitos'];
foreach ($fuentes as $prefijo => $filas) {
    foreach ($filas as $clave => $r) {
        if (isset($vistos[$clave]) || !empty($r['listo']) || (($r['cuenta'] ?? true) === false)) {
            continue;
        }
        $vistos[$clave] = true;
        $tipo = $r['tipo'] ?? 'pdf';
        $grupo = match (true) {
            $r['estado'] === 'borrador' => 'enviar',
            $r['estado'] === 'devuelto' => 'devueltos',
            $r['estado'] === 'subido' => 'revision',
            $tipo === 'pdf' => 'subir',
            $tipo === 'fisico' => 'fisico',
            default => 'linea',
        };
        $lista[$grupo][] = ['ancla' => $prefijo . $clave, 'nombre' => $r['nombre'], 'nota' => (string) (($r['doc']['comentario'] ?? ''))];
    }
}
$titulos = [
    'devueltos' => 'Corrige y vuelve a subir',
    'subir' => 'Te falta subir',
    'enviar' => 'Subidos, sin enviar',
    'fisico' => 'Entregas en persona a la Auxiliar de Estudios Avanzados (no se suben)',
    'linea' => 'Se firman en línea o los genera la plataforma',
    'revision' => 'En revisión',
];
$faltan = count($vistos);
$porEnviar = count($lista['enviar']);
?>
<section class="tarjeta" id="checklist" aria-labelledby="chk-titulo">
  <h2 id="chk-titulo" style="font-size:16px">Documentos que te faltan <span class="texto-secundario" style="font-weight:400"><?= $faltan ?></span></h2>
  <p class="texto-secundario" style="margin:0 0 8px">Súbelos en el orden que quieras, conforme los tengas. La Auxiliar de Estudios Avanzados los revisa cuando pulses «Enviar a validación»; si alguno tiene algo mal, te dirá por qué, lo corriges y lo envías de nuevo.</p>
  <?php if (!$faltan): ?><div class="pos-ok">No te falta ningún documento.</div><?php endif; ?>
  <?php foreach ($titulos as $g => $titulo): if (!$lista[$g]) { continue; } ?>
    <details class="pos-grupo" <?= in_array($g, ['devueltos', 'enviar', 'subir'], true) ? 'open' : '' ?>>
      <summary><?= e($titulo) ?> <span class="pos-cuenta"><?= count($lista[$g]) ?></span></summary>
      <ul style="margin:6px 0 0;padding-left:20px">
        <?php foreach ($lista[$g] as $x): ?>
          <li><a href="#<?= e($x['ancla']) ?>"><?= e($x['nombre']) ?></a><?= $g === 'devueltos' && $x['nota'] !== '' ? ': <span class="pos-legal">' . e($x['nota']) . '</span>' : '' ?></li>
        <?php endforeach; ?>
      </ul>
    </details>
  <?php endforeach; ?>
  <?php if (!empty($ev['porCotejar'])): ?>
    <div class="pos-nota" id="cotejo-originales" style="margin-top:10px"><strong>Originales por cotejar (<?= count($ev['porCotejar']) ?>):</strong> <?= e(implode('; ', array_map(static fn(string $c): string => $ev['requisitos'][$c]['nombre'], $ev['porCotejar']))) ?>.
      <br><?= e(\App\Modules\Posgrado\Catalogo::AVISO_COTEJO) ?></div>
  <?php endif; ?>
  <?php if ($captura && $porEnviar): ?>
    <form method="post" action="<?= url($base . '/enviar') ?>" style="margin-top:10px"><?= $csrf ?>
      <button class="btn btn-primario" type="submit">Enviar a validación (<?= $porEnviar ?>)</button></form>
  <?php endif; ?>
</section>
