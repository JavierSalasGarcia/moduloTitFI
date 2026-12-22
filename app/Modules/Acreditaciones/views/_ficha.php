<?php
/** Contenido de la ficha del catálogo. @var array $ficha @var array $perfilFicha @var string $papelFicha ('' = todos los papeles) */
$nombresCed = array_column($perfilFicha['formatos'], 'nombre', 'clave');
$ver = static fn(string $p): bool => $papelFicha === '' || $papelFicha === $p || in_array($papelFicha, ['coordinador', 'subdireccion', 'admin'], true);
?>
<div class="acr-caja">
  <h3>Qué pide el organismo</h3>
  <p><?= e($ficha['pide']) ?></p>
  <h3>Información de entrada</h3>
  <div class="acr-desliza"><table class="acr-tabla">
    <thead><tr><th>Qué se necesita</th><th>Quién la entrega</th><th>Cuándo</th></tr></thead>
    <tbody><?php foreach ($ficha['entradas'] as $en): ?><tr><td><?= e($en['dato']) ?></td><td><?= e($en['fuente']) ?></td><td><?= e($en['cuando']) ?></td></tr><?php endforeach; ?></tbody>
  </table></div>
  <h3 style="margin-top:14px">Qué hace cada participante</h3>
  <?php if ($ver('responsable')): ?><p><strong>Responsable del criterio</strong></p><ul><?php foreach ($ficha['responsable'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <?php if ($ver('colaborador') && $ficha['colaborador']): ?><p><strong>Colaboradores</strong></p><ul><?php foreach ($ficha['colaborador'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <?php if ($ficha['areas']): ?><p><strong>Áreas que aportan información</strong></p><ul><?php foreach ($ficha['areas'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <p><strong>Coordinación y Subdirección Académica</strong></p>
  <ul><li>La coordinación asigna a la comisión, valida lo que sube el responsable y valida el corte.</li><li>La Subdirección Académica valida lo que sube la coordinación. Nadie valida lo propio.</li></ul>
  <h3>Lo que se entrega en cada corte</h3>
  <p><strong>Corte de febrero a julio (vence el 30 de septiembre)</strong></p>
  <ul><?php foreach (($ficha['cortes']['A'] ?: ['Sin entrega; solo la nota del periodo si hubo cambios.']) as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul>
  <p><strong>Corte de agosto a enero (vence el 31 de marzo)</strong></p>
  <ul><?php foreach (($ficha['cortes']['B'] ?: ['Sin entrega; solo la nota del periodo si hubo cambios.']) as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul>
  <?php if (!empty($ficha['cedulas'])): ?><p><strong>Cédulas y formatos del organismo:</strong> <?php foreach ($ficha['cedulas'] as $k): ?><span class="acr-chip gris"><?= e((preg_match('/^\d/', (string) $k) ? $k . ' ' : '') . ($nombresCed[$k] ?? $k)) ?></span><?php endforeach; ?></p><?php endif; ?>
  <details><summary><?= e((string) (\App\Modules\Acreditaciones\Catalogo::de($perfilFicha['clave'])['rotulo_evidencias'] ?? 'Evidencias que el organismo da como ejemplo')) ?></summary><ul><?php foreach ($ficha['evidencias'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ul></details>
  <p style="margin-top:10px"><strong>Resultado esperado al cierre del año:</strong> <?= e($ficha['resultado']) ?></p>
</div>
