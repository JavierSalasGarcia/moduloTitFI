<?php
use App\Modules\Posgrado\Services\Manuales;

include __DIR__ . '/_estilos.php';
?>
<div class="pos-pila">
  <div class="pos-cabecera">
    <div>
      <p class="pos-volver"><a href="<?= url('posgrado') ?>">← Posgrado: obtener mi grado</a></p>
      <p style="max-width:720px">Con pantallas reales, lo que hace cada persona de principio a fin. No necesitas iniciar ningún trámite para descargarlos.</p>
    </div>
  </div>
  <section class="tarjeta" aria-labelledby="man-egr">
    <h2 id="man-egr" style="margin-top:0">Si vas a obtener tu grado</h2>
    <p>Descarga el de tu modalidad: el examen previo y los cuatro momentos del definitivo, con tus requisitos. En cada modalidad puedes leer antes en qué consiste.</p>
    <ul class="pos-lista">
      <?php foreach ($modalidades as $clave => $nombre): ?>
        <li style="padding:4px 0"><strong><?= e($nombre) ?></strong><br>
          <?php if (Manuales::existe('egresado', (string) $clave)): ?><a href="<?= url(Manuales::url('egresado', (string) $clave)) ?>" download>Manual del egresado (PDF)</a> · <?php endif; ?><a href="<?= url('posgrado/modalidad/' . $clave) ?>">Ver la modalidad</a></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <section class="tarjeta">
    <h2 style="margin-top:0">Si participas en el trámite de otra persona</h2>
    <p>Un manual por papel; sirve para todas las modalidades.</p>
    <ul class="pos-lista">
      <?php foreach (Manuales::ACTORES as $a => [, $largo]): if (Manuales::porModalidad($a) || !Manuales::existe($a)) continue; ?>
        <li style="padding:4px 0"><a href="<?= url(Manuales::url($a)) ?>" download><?= e($largo) ?> (PDF)</a></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
