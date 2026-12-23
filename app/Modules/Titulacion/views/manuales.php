<?php
use App\Modules\Titulacion\Services\Manuales;

include __DIR__ . '/_estilos.php';
$vias = ['sin_trabajo' => 'Sin trabajo escrito', 'con_trabajo' => 'Con trabajo escrito'];
?>
<div class="tit-cabecera">
  <div>
    <p class="texto-secundario" style="margin:0"><a href="<?= url('titulacion/licenciatura') ?>">← Opciones de titulación</a></p>
    <p style="margin:6px 0 0;max-width:720px">Con pantallas reales, lo que hace cada persona de principio a fin. No necesitas iniciar ningún trámite para descargarlos: compara las opciones con calma antes de elegir.</p>
  </div>
</div>

<section class="tarjeta" aria-labelledby="man-pas" style="margin-bottom:18px">
  <h2 id="man-pas" style="margin-top:0">Si te vas a titular</h2>
  <p>Descarga el de tu opción: explica el trámite completo, etapa por etapa.</p>
  <?php foreach ($vias as $tipo => $titulo): ?>
    <h3 style="margin:14px 0 4px"><?= e($titulo) ?></h3>
    <ul class="tit-lista-simple" style="margin:0">
      <?php foreach ($modalidades as $clave => $m): if ($m['tipo'] !== $tipo) continue; ?>
        <li style="padding:4px 0"><strong><?= e($m['nombre']) ?></strong><br>
          <?php if (Manuales::existe('pasante', (string) $clave)): ?><a href="<?= url(Manuales::url('pasante', (string) $clave)) ?>" download>Manual del pasante (PDF)</a> · <?php endif; ?><a href="<?= url('titulacion/licenciatura/modalidad/' . $clave) ?>">Ver la opción</a></li>
      <?php endforeach; ?>
    </ul>
  <?php endforeach; ?>
</section>

<section class="tarjeta">
  <h2 style="margin-top:0">Si participas en el trámite de otra persona</h2>
  <p>Un manual por papel; sirve para todas las opciones.</p>
  <ul class="tit-lista-simple" style="margin:0">
    <?php foreach (Manuales::ACTORES as $a => [, $largo]): if (Manuales::porOpcion($a) || !Manuales::existe($a)) continue; ?>
      <li style="padding:4px 0"><a href="<?= url(Manuales::url($a)) ?>" download><?= e($largo) ?> (PDF)</a></li>
    <?php endforeach; ?>
  </ul>
</section>
