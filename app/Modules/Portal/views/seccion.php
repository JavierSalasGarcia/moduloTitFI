<?php
/** @var array $grupo @var array $bloques */
?>
<div class="sec-pagina">
  <p class="sec-frase"><?= e($grupo['frase']) ?></p>
  <?php foreach ($bloques as $bloque): ?>
    <?php
      $plegable = !empty($grupo['directo']) && $bloque['subtitulo'] !== '';
      $total = count($bloque['tarjetas']); foreach ($bloque['subs'] ?? [] as $ts) $total += count($ts);
      $pendientes = array_sum(array_column($bloque['tarjetas'], 'contador')); foreach ($bloque['subs'] ?? [] as $ts) $pendientes += array_sum(array_column($ts, 'contador'));
    ?>
    <?php if ($plegable): ?>
    <details class="sec-biombo">
      <summary class="sec-biombo-cab">
        <span class="sec-biombo-nombre"><?= e($bloque['subtitulo']) ?></span>
        <span class="sec-biombo-cuenta"><?= $total ?> <?= $total === 1 ? 'opción' : 'opciones' ?></span>
        <?php if ($pendientes > 0): ?><span class="nav-badge"><span aria-hidden="true"><?= $pendientes ?></span><span class="nav-sr"><?= $pendientes ?> por atender</span></span><?php endif; ?>
        <span class="nav-flecha" aria-hidden="true"></span>
      </summary>
      <div class="sec-biombo-cuerpo">
    <?php else: ?>
    <section class="sec-bloque"<?= $bloque['subtitulo'] !== '' ? ' aria-labelledby="sec-' . e(substr(md5($bloque['subtitulo']), 0, 8)) . '"' : '' ?>>
      <?php if ($bloque['subtitulo'] !== ''): ?>
        <h2 class="sec-subtitulo" id="sec-<?= e(substr(md5($bloque['subtitulo']), 0, 8)) ?>"><?= e($bloque['subtitulo']) ?></h2>
      <?php endif; ?>
    <?php endif; ?>
      <?php $listas = [['', $bloque['tarjetas']]]; foreach ($bloque['subs'] ?? [] as $nombreSub => $tarjetasSub) $listas[] = [$nombreSub, $tarjetasSub]; ?>
      <?php foreach ($listas as [$nombreSub, $tarjetas]): if (!$tarjetas) continue; ?>
        <?php if ($nombreSub !== ''): ?><h3 class="sec-subtitulo2"><?= e($nombreSub) ?></h3><?php endif; ?>
        <ul class="sec-rejilla">
          <?php foreach ($tarjetas as $t): ?>
            <li>
              <a class="sec-tarjeta" href="<?= e(url($t['ruta'])) ?>">
                <?php if (empty($grupo['directo'])): ?><span class="sec-icono"><?= icono($grupo['icono'], 20) ?></span><?php endif; ?>
                <span class="sec-titulo"><?= e($t['titulo']) ?>
                  <?php if ($t['contador'] > 0): ?><span class="nav-badge"><span aria-hidden="true"><?= $t['contador'] ?></span><span class="nav-sr"><?= $t['contador'] ?> por atender</span></span><?php endif; ?>
                </span>
                <?php if ($t['descripcion'] !== ''): ?><span class="sec-desc"><?= e($t['descripcion']) ?></span><?php endif; ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endforeach; ?>
    <?php if ($plegable): ?>
      </div>
    </details>
    <?php else: ?>
    </section>
    <?php endif; ?>
  <?php endforeach; ?>
</div>
