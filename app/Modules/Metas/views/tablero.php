<?php
/** @var string $modo @var array $metas @var array $areas @var string $puesto @var int $proyecto @var string $color */
use App\Modules\Metas\Services\{Metas, Puestos, Tablero};
require __DIR__ . '/_tablero_estilos.php';
$r = Tablero::resumen($metas);
$q = static fn(array $x): string => e(url('metas/tablero') . (($x = array_filter($x)) ? '?' . http_build_query($x) : ''));
$filtro = ['area' => $puesto, 'proyecto' => $proyecto ?: null];
$lista = $color !== '' ? array_filter($metas, static fn(array $m): bool => $m['color'] === $color) : $metas;
$primera = $metas ? reset($metas) : null;
$conteo = static function (array $c): string {
    $t = [];
    foreach (['verde' => 'en meta', 'amarillo' => 'en riesgo', 'rojo' => 'atrasadas', 'gris' => 'sin iniciar'] as $k => $n) {
        if ($c[$k]) {
            $t[] = $c[$k] . ' ' . ($k === 'rojo' && $c[$k] === 1 ? 'atrasada' : $n);
        }
    }
    return implode(', ', $t);
};
?>
<div class="tb">
<?php if ($puesto !== '' || $proyecto || $color !== ''): ?>
<p class="tb-ruta"><a class="enlace" href="<?= $q([]) ?>">Tablero</a>
  <?php if ($proyecto && $primera): ?> › <?= e(preg_replace('/^([IVX]+)\..*$/u', 'Eje $1', (string) $primera['eje'])) ?> › <a class="enlace" href="<?= $q(['proyecto' => $proyecto]) ?>">Proyecto <?= $proyecto ?></a><?php endif; ?>
  <?php if ($puesto !== ''): ?> › <a class="enlace" href="<?= $q(['area' => $puesto]) ?>"><?= e(Puestos::nombre($puesto)) ?></a><?php endif; ?>
  <?php if ($color !== ''): ?> › <?= e(Tablero::COLORES[$color]['nombre']) ?><?php endif; ?></p>
<?php if ($proyecto && $primera): ?><h2 style="margin:0 0 12px">Proyecto <?= $proyecto ?>. <?= e(Tablero::proyecto($primera)) ?></h2><?php elseif ($puesto !== ''): ?><h2 style="margin:0 0 12px"><?= e(Puestos::nombre($puesto)) ?></h2><?php endif; ?>
<?php endif; ?>

<section class="tb-resumen">
  <div class="tb-panel">
    <h3>Avance al <?= e(date('d/m/Y')) ?></h3>
    <div class="tb-grande"><?= $r['pct'] === null ? '—' : $r['pct'] . ' %' ?></div>
    <?= $r['pct'] === null ? '' : $barra($r['pct'], $r['color']) ?>
    <p class="tb-dato" style="margin:0"><?php if ($r['pct'] === null): ?>Todavía no vence ninguna entrega<?= $r['proxima'] ? '; la primera vence el ' . e(date('d/m/Y', strtotime($r['proxima']))) : '' ?>.
      <?php else: ?>Lo logrado contra lo programado desde 2027, promedio de <?= $r['n'] - $r['colores']['gris'] ?> metas ya iniciadas.<?php endif; ?></p>
    <p class="tb-dato" style="margin:6px 0 0"><?= number_format($r['entregas']['aceptada']) ?> de <?= number_format($r['entregas']['total']) ?> entregas aceptadas · <?= $r['entregas']['enviada'] ?> por revisar · <?= $r['entregas']['atrasadas'] ?> con la fecha vencida</p>
  </div>
  <div class="tb-panel">
    <h3><?= $r['n'] ?> metas</h3>
    <div class="tb-luces">
      <?php foreach (Tablero::COLORES as $k => $c): ?>
      <a class="tb-luz tb-<?= $k ?><?= $color === $k ? ' activa' : '' ?>" href="<?= $q($filtro + ['color' => $color === $k ? null : $k]) ?>"<?= $color === $k ? ' aria-current="true"' : '' ?>><b><?= $r['colores'][$k] ?></b><span><?= e($c['nombre']) ?></span><small><?= e($c['regla']) ?></small></a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if ($puesto === '' && !$proyecto && $color === ''): ?>
<nav class="tb-nav" aria-label="Ver el tablero por">
  <?php foreach (['ejes' => 'Por eje y proyecto', 'areas' => 'Por área', 'metas' => 'Todas las metas'] as $k => $n): ?>
  <a class="btn<?= $modo === $k ? ' btn-primario' : '' ?>" href="<?= $q(['vista' => $k === 'ejes' ? null : $k]) ?>"<?= $modo === $k ? ' aria-current="page"' : '' ?>><?= $n ?></a>
  <?php endforeach; ?>
  <a class="btn" href="<?= e(url('acreditaciones/tablero')) ?>">Acreditaciones</a>
</nav>
<?php endif; ?>

<?php if ($modo === 'ejes'): ?>
<div class="tb-ejes">
  <?php foreach (Tablero::ejes($metas) as $eje): $x = Tablero::resumen($eje['metas']); ?>
  <section class="tb-panel">
    <div class="tb-cab"><h2><?= e($eje['eje']) ?></h2><?= $pct($x['pct'], $x['color']) ?></div>
    <?= $reparto($x['colores']) ?>
    <p class="tb-dato" style="margin:0 0 8px"><?= $x['n'] ?> metas: <?= e($conteo($x['colores'])) ?></p>
    <?php foreach ($eje['proyectos'] as $p): $y = Tablero::resumen($p['metas']); ?>
    <a class="tb-fila" href="<?= $q(['proyecto' => $p['numero']]) ?>">
      <span class="tb-cab"><span><strong><?= $p['numero'] ?>.</strong> <?= e($p['nombre']) ?></span><?= $pct($y['pct'], $y['color']) ?></span>
      <?= $y['pct'] !== null ? $barra($y['pct'], $y['color']) : '' ?>
      <small><?= $y['n'] ?> <?= $y['n'] === 1 ? 'meta' : 'metas' ?>: <?= e($conteo($y['colores'])) ?></small>
    </a>
    <?php endforeach; ?>
  </section>
  <?php endforeach; ?>
</div>

<?php elseif ($modo === 'areas'): ?>
<table class="tb-tabla">
  <thead><tr><th>Área</th><th>Avance</th><th class="n">Metas</th><th class="n">En meta</th><th class="n">En riesgo</th><th class="n">Atrasadas</th><th class="n">Entregas aceptadas</th><th class="n">Por revisar</th><th class="n">Vencidas</th></tr></thead>
  <tbody>
  <?php foreach ($areas as $p => $suyas): $x = Tablero::resumen($suyas); ?>
    <tr><td><a href="<?= $q(['area' => $p]) ?>"><?= e(Puestos::nombre($p)) ?></a></td>
      <td data-t="Avance"><?= $pct($x['pct'], $x['color']) ?></td><td class="n" data-t="Metas"><?= $x['n'] ?></td>
      <td class="n" data-t="En meta"><?= $x['colores']['verde'] ?></td><td class="n" data-t="En riesgo"><?= $x['colores']['amarillo'] ?></td><td class="n" data-t="Atrasadas"><?= $x['colores']['rojo'] ?></td>
      <td class="n" data-t="Entregas aceptadas"><?= $x['entregas']['aceptada'] ?> de <?= $x['entregas']['total'] ?></td><td class="n" data-t="Por revisar"><?= $x['entregas']['enviada'] ?></td><td class="n" data-t="Vencidas"><?= $x['entregas']['atrasadas'] ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>

<?php elseif (!$lista): ?>
<p class="tb-panel">No hay metas en este color.</p>

<?php else: ?>
<table class="tb-tabla">
  <thead><tr><th>Meta</th><th>Avance</th><th class="n">Programado a hoy</th><th class="n">Logrado</th><th>Responsable</th><th class="n">Entregas aceptadas</th><th>Próxima fecha</th></tr></thead>
  <tbody>
  <?php foreach ($lista as $m): $resp = array_unique(array_map(static fn(array $a): string => Puestos::nombre($a['puesto']), $m['asignaciones'])); ?>
    <tr><td><a href="<?= e(url('metas/tablero/' . $m['id'])) ?>"><strong><?= e($m['id']) ?></strong> <?= e($m['texto']) ?></a></td>
      <td data-t="Avance"><?= $pct($m['pct'], $m['color']) ?></td>
      <td class="n" data-t="Programado a hoy"><?= e(Tablero::numero($m['programado'], $m['tipo'])) ?></td><td class="n" data-t="Logrado"><?= e(Tablero::numero($m['logrado'], $m['tipo'])) ?></td>
      <td data-t="Responsable"><?= e(count($resp) > 2 ? count($resp) . ' áreas' : implode(', ', $resp)) ?></td>
      <td class="n" data-t="Entregas aceptadas"><?= $m['entregas']['aceptada'] ?> de <?= $m['entregas']['total'] ?></td>
      <td data-t="Próxima fecha"><?= $m['proxima'] ? e(date('d/m/Y', strtotime($m['proxima']))) : '—' ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<details class="tb-panel" style="margin-top:16px"><summary>Cómo se calcula</summary>
  <ul style="margin:10px 0 0;padding-left:20px;max-width:900px">
    <li>Solo cuentan las evidencias aceptadas. Si se aceptó una entrega sin escribir la cantidad, vale lo programado.</li>
    <li>Metas que se suman (acciones o personas): lo logrado hasta hoy entre lo programado cuya fecha ya venció. Puede pasar de 100 %.</li>
    <li>Metas de porcentaje o de nivel: el último valor aceptado entre el último programado. Con varias áreas se promedia.</li>
    <li>Proyectos, ejes y áreas: promedio de sus metas ya iniciadas, cada una con tope de 100 %, para que una meta rebasada no oculte a otra atrasada.</li>
  </ul>
</details>
</div>
