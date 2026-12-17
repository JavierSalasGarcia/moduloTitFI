<?php
/** Iconos de los documentos de una asignatura. Recibe $a (con 'docs' por tipo). */
use App\Modules\Planes\Planes;
?>
<div class="pln-docs">
  <?php if (!$a['docs']): ?><span class="pln-sin">Sin documentos por ahora</span><?php endif; ?>
  <?php foreach (Planes::TIPOS as $tipo => $t): foreach ($a['docs'][$tipo] ?? [] as $d): $rotulo = $t[0] . ': ' . $d['titulo']; ?>
    <a class="pln-doc" data-tipo="<?= e($tipo) ?>" href="<?= url('planes/archivo/' . (int) $d['id']) ?>" target="_blank" rel="noopener" title="<?= e($rotulo) ?>" aria-label="<?= e($rotulo) ?> (PDF, se abre en otra pestaña)"><?= Planes::icono($tipo) ?><span aria-hidden="true"><?= e($t[1]) ?></span></a>
  <?php endforeach; endforeach; ?>
</div>
