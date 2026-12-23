<?php /** Tabla de rubros de $acuerdo. */ ?>
<div class="tabla-contenedor"><table class="tabla" data-no-tools data-no-cards><thead><tr><th>Rubro</th><th>Descripción</th><th style="text-align:right">Valor</th></tr></thead><tbody>
<?php foreach ($acuerdo['rubros'] as $r): ?><tr><td><strong><?= e($r['rubro']) ?></strong></td><td><?= e($r['descripcion']) ?></td><td style="text-align:right;white-space:nowrap"><?= e(\App\Modules\Grupos\Services\Acuerdos::valor((float) $r['valor'])) ?> %</td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if ($acuerdo['notas']): ?><p style="margin:10px 0 0"><?= texto_enlazado((string) $acuerdo['notas']) ?></p><?php endif; ?>
