<?php
/**
 * Portada de la página: camino, título, dato principal y ruta del proceso (App\Core\Portada, docs/DISENO_VISUAL.md).
 * Variables: $h1Texto, $migasHtml, $trasTitulo (video y pestañas, ya escapados).
 */
use App\Core\Portada;

$pt = Portada::leer();
// Página de un proceso sin un trámite abierto (iniciarlo, su bandeja): muestra la ruta completa, sin dar nada por hecho.
if (empty($pt['pasos'])) {
    $pt += \App\Core\RutasProceso::dePagina((string) ($rutaPagina ?? ''));
}
$dato = trim((string) ($pt['dato'] ?? ''));
$pasos = array_values($pt['pasos'] ?? []);
$n = count($pasos);
// Paso en el que está el proceso: el actual o donde se detuvo; si todos están hechos, el último.
$enPaso = $n ? $n - 1 : 0;
foreach ($pasos as $i => $p) {
    if (in_array($p['estado'], ['actual', 'alto', 'aqui'], true)) { $enPaso = $i; break; }
}
$guia = $n && in_array($pasos[0]['estado'], ['guia', 'aqui'], true);
$conAqui = !$guia || $pasos[$enPaso]['estado'] === 'aqui';
if (!$conAqui) { $enPaso = 0; }
$puntos = Portada::puntos(max(1, $n));
$nombreEstado = ['hecho' => 'listo', 'actual' => 'en curso', 'futuro' => 'más adelante', 'alto' => 'detenido', 'aqui' => 'estás aquí', 'guia' => ''];
$largo = mb_strlen($dato) > 64;
?>
<div class="tz-portada<?= $n ? ' tz-con-ruta' : '' ?><?= $guia ? ' tz-guiada' : '' ?><?= $dato !== '' ? ' tz-con-dato' : '' ?>"<?= $n ? ' style="--luz:' . $puntos[$enPaso][0] . '%"' : '' ?>>
  <div class="tz-ancho">
    <?= $migasHtml ?>
    <div class="tz-cabeza">
      <div class="tz-principal">
        <?php if (!empty($pt['sobre'])): ?><p class="tz-sobre"><?= e((string) $pt['sobre']) ?></p><?php endif; ?>
        <?php if ($dato !== ''): ?>
          <?php if ($h1Texto !== '' && $h1Texto !== $dato): ?><h1 class="tz-titulo-corto"><?= e($h1Texto) ?></h1><p class="tz-dato<?= $largo ? ' tz-dato-largo' : '' ?>"><?= e($dato) ?></p>
          <?php else: $eH = empty($sinH1) ? 'h1' : 'p'; ?><<?= $eH ?> class="tz-dato<?= $largo ? ' tz-dato-largo' : '' ?>"><?= e($dato) ?></<?= $eH ?>><?php endif; ?>
        <?php elseif ($h1Texto !== ''): ?><h1><?= e($h1Texto) ?></h1><?php endif; ?>
        <?php if (!empty($pt['texto'])): ?><p class="tz-texto"><?= e((string) $pt['texto']) ?></p><?php endif; ?>
        <?php if (!empty($pt['boton'])): ?><a class="tz-boton" href="<?= e((string) $pt['boton']['href']) ?>"><?= e((string) $pt['boton']['texto']) ?></a><?php endif; ?>
      </div>
      <?php if (!empty($pt['cifras']) || !empty($pt['extra'])): ?>
        <div class="tz-cifras">
          <?php foreach ($pt['cifras'] ?? [] as [$cifra, $leyenda]): ?><div class="tz-cifra"><strong><?= e((string) $cifra) ?></strong><span><?= e((string) $leyenda) ?></span></div><?php endforeach; ?>
          <?= $pt['extra'] ?? '' ?>
        </div>
      <?php endif; ?>
    </div>
    <?= $trasTitulo ?>
  </div>
  <?php if ($n > 1): $ultimo = $puntos[$n - 1]; $hasta = $pasos[$enPaso]['estado'] === 'hecho' ? $n - 1 : $enPaso; ?>
  <?php if (!empty($pt['ruta'])): ?><p class="tz-nombre-ruta tz-ancho"><?= e((string) $pt['ruta']) ?></p><?php endif; ?>
  <nav class="tz-ruta" aria-label="<?= e((string) ($pt['ruta'] ?? 'Pasos del proceso')) ?>">
    <svg aria-hidden="true" viewBox="0 0 1000 200" preserveAspectRatio="none">
      <path class="tz-hecha" d="M-40 <?= $puntos[0][1] ?> L<?= $puntos[0][0] * 10 ?> <?= $puntos[0][1] ?> <?= $hasta > 0 ? Portada::trazo($puntos, 0, $hasta) : '' ?>"/>
      <?php if ($hasta < $n - 1): ?><path class="tz-falta" d="<?= Portada::trazo($puntos, $hasta, $n - 1) ?>"/><?php endif; ?>
      <path class="<?= $hasta === $n - 1 && $pasos[$n - 1]['estado'] === 'hecho' ? 'tz-hecha' : 'tz-falta' ?>" d="M<?= $ultimo[0] * 10 ?> <?= $ultimo[1] ?> L1040 <?= $ultimo[1] ?>"/>
    </svg>
    <ol>
      <?php foreach ($pasos as $i => $p): $url = $p['url'] ?? null; $et = $url ? 'a' : 'span'; ?>
      <li class="tz-<?= e($p['estado']) ?><?= !empty($p['ver']) ? ' tz-viendo' : '' ?>" style="left:<?= $puntos[$i][0] ?>%;top:<?= $puntos[$i][1] ?>px;width:<?= round(86 / max(1, $n - 1) - 1, 2) ?>%"<?= $i === $enPaso && $conAqui && $p['estado'] !== 'hecho' ? ' aria-current="step"' : '' ?>>
        <<?= $et ?> class="tz-paso"<?= $url ? ' href="' . e((string) $url) . '"' : '' ?>>
          <b class="tz-nodo" aria-hidden="true"><?= $p['estado'] === 'hecho' ? '✓' : ($p['estado'] === 'alto' ? '×' : $i + 1) ?></b>
          <span class="tz-rotulo"><strong><?= e((string) $p['titulo']) ?></strong><?php if (!empty($p['quien'])): ?><small><?= e((string) $p['quien']) ?></small><?php endif; ?><?php if ($nombreEstado[$p['estado']] !== ''): ?><span class="nav-sr"> (<?= $nombreEstado[$p['estado']] ?>)</span><?php endif; ?></span>
        </<?= $et ?>>
      </li>
      <?php endforeach; ?>
    </ol>
  </nav>
  <details class="tz-pasos-movil tz-ancho">
    <summary><span><?php if (!$conAqui): ?>Ver los <?= $n ?> pasos y quién hace cada uno<?php else: ?>Paso <?= $enPaso + 1 ?> de <?= $n ?>: <strong><?= e((string) $pasos[$enPaso]['titulo']) ?></strong><?= !empty($pasos[$enPaso]['quien']) ? ' · ' . e((string) $pasos[$enPaso]['quien']) : '' ?><?php endif; ?></span></summary>
    <ol>
      <?php foreach ($pasos as $i => $p): ?>
        <li class="tz-<?= e($p['estado']) ?>"><b class="tz-nodo" aria-hidden="true"><?= $p['estado'] === 'hecho' ? '✓' : ($p['estado'] === 'alto' ? '×' : $i + 1) ?></b>
          <span><?php if (!empty($p['url'])): ?><a href="<?= e((string) $p['url']) ?>"><?= e((string) $p['titulo']) ?></a><?php else: ?><?= e((string) $p['titulo']) ?><?php endif; ?><small><?= e(trim(((string) ($p['quien'] ?? '')) . ' · ' . $nombreEstado[$p['estado']], ' ·')) ?></small></span></li>
      <?php endforeach; ?>
    </ol>
  </details>
  <?php endif; ?>
</div>
