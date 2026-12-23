<?php /** Datos y documentos de $j. */
use App\Modules\Grupos\Services\Justificantes; ?>
<dl style="display:grid;grid-template-columns:auto 1fr;gap:6px 14px;margin:0 0 12px">
  <dt class="texto-suave">Caso</dt><dd style="margin:0"><?= e(Justificantes::CASOS[$j['caso']][0]) ?></dd>
  <dt class="texto-suave"><?= $j['caso'] === 'salud' ? 'Institución' : 'Evento' ?></dt><dd style="margin:0"><?= e($j['evento']) ?></dd>
  <dt class="texto-suave">Fechas</dt><dd style="margin:0"><?= e(ucfirst(Justificantes::fechas($j))) ?></dd>
  <?php if ($j['descripcion'] !== ''): ?><dt class="texto-suave">Explicación</dt><dd style="margin:0"><?= texto_enlazado($j['descripcion']) ?></dd><?php endif; ?>
</dl>
<?php if ($j['archivos']): ?><p style="margin:0 0 6px"><strong>Documentos</strong></p><ul style="margin:0 0 12px;padding-left:18px"><?php foreach ($j['archivos'] as $a): ?><li><a target="_blank" href="<?= url('justificantes-inasistencia/' . (int) $j['id'] . '/documento/' . (int) $a['id']) ?>"><?= e($a['nombre']) ?></a><?= $a['etapa'] === 'subsanacion' ? ' <span class="texto-suave">(de la corrección)</span>' : '' ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php foreach (['negativa' => 'Por qué se negó', 'subsanacion' => 'Corrección del alumno', 'negativa_final' => 'Respuesta definitiva'] as $k => $t): if ($j[$k] !== ''): ?><p style="margin:0 0 4px"><strong><?= $t ?></strong></p><blockquote style="margin:0 0 12px;padding:8px 14px;border-left:3px solid var(--oro-arena);background:var(--gris-bg)"><?= texto_enlazado($j[$k]) ?></blockquote><?php endif; endforeach; ?>
