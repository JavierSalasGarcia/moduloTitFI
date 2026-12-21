<?php
use App\Core\Auth;
use App\Core\Profesores;
use App\Modules\PlanHorario\Services\Horario;

$capturados = array_filter($lista, static fn(array $f): bool => $f['celdas'] !== null);
?>
<p class="texto-suave">Distribución horaria <?= e(Horario::PERIODO) ?> de cada profesor con plaza PTC, TA, MT o IxM, con sus horas por categoría. <?= count($capturados) ?> de <?= count($lista) ?> la han capturado. El PDF es el mismo que imprime el profesor para firmarlo en papel.</p>
<section class="tarjeta" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between">
  <div>
    <strong>Periodo <?= e(Horario::PERIODO) ?>: <?= $cerrado ? 'cerrado' : 'abierto' ?></strong><br>
    <span class="texto-suave"><?= $cerrado ? 'Los profesores ya no pueden cambiar su plan; sí pueden descargarlo.' : 'Los profesores pueden cambiar y volver a imprimir su plan hasta que cierres el periodo.' ?></span>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn" href="<?= e(url('plan-horario/ptc/excel')) ?>">Descargar Excel</a>
    <form method="post" action="<?= e(url('plan-horario/ptc/periodo')) ?>"<?= $cerrado ? '' : ' onsubmit="return confirm(\'¿Cerrar el periodo ' . e(Horario::PERIODO) . '? Los profesores ya no podrán cambiar su plan horario.\')"' ?>>
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <button class="btn <?= $cerrado ? '' : 'btn-peligro' ?>" type="submit" name="accion" value="<?= $cerrado ? 'abrir' : 'cerrar' ?>"><?= $cerrado ? 'Reabrir el periodo' : 'Cerrar el periodo' ?></button>
    </form>
  </div>
</section>
<p>
  <label for="ph-filtro">Buscar profesor</label>
  <input id="ph-filtro" type="search" placeholder="Nombre" style="max-width:320px">
</p>
<div style="overflow-x:auto">
<table class="tabla" id="ph-tabla">
  <thead>
    <tr>
      <th>Profesor</th>
      <th>Plaza</th>
      <?php foreach (array_keys(Horario::CATEGORIAS) as $c): ?><th title="<?= e(Horario::CATEGORIAS[$c]) ?>" style="text-align:right"><?= e($c) ?></th><?php endforeach; ?>
      <th style="text-align:right">Total</th>
      <th>Firma</th>
      <th>Cubículo</th>
      <th>Última modificación</th>
      <th>PDF</th>
    </tr>
  </thead>
  <tbody>
  <?php foreach ($lista as $f): $t = $f['totales']; ?>
    <tr data-nombre="<?= e(mb_strtolower((string) $f['nombre'])) ?>">
      <td><?= e(Horario::nombreConGrado($f)) ?><?php if ($f['celdas'] === null): ?><br><small class="texto-suave">Sin capturar</small><?php endif; ?></td>
      <td><?= e(Profesores::SIGLAS_PLAZA[(string) $f['plaza']] ?? '') ?></td>
      <?php foreach (array_keys(Horario::CATEGORIAS) as $c): ?><td style="text-align:right"><?= $t['categorias'][$c] > 0 ? e(Horario::horas($t['categorias'][$c])) : '' ?></td><?php endforeach; ?>
      <td style="text-align:right"><strong><?= $f['celdas'] !== null ? e(Horario::horas($t['total'])) : '' ?></strong></td>
      <td><?= e($firmantes[(string) $f['firmante']]['cargo'] ?? '') ?></td>
      <td><?= e(trim((string) $f['edificio'] . ((string) $f['cubiculo'] !== '' ? ' · ' . $f['cubiculo'] : ''))) ?></td>
      <td><?= $f['actualizado_en'] ? e(date('d/m/Y H:i', strtotime((string) $f['actualizado_en']))) : '' ?></td>
      <td><?php if ($f['celdas'] !== null): ?><a href="<?= e(url('plan-horario/ptc/' . (int) $f['id'] . '/pdf')) ?>" target="_blank" rel="noopener">Ver PDF</a><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="texto-suave" style="margin-top:10px;line-height:1.6"><strong>Categorías:</strong>
  <?= e(implode(' · ', array_map(static fn(string $c, string $n): string => $c . ' = ' . preg_replace('/^[IVX]+\. /', '', $n), array_keys(Horario::CATEGORIAS), Horario::CATEGORIAS))) ?><br>
  <strong>Plazas:</strong> PTC = Profesor de Tiempo Completo · TA = Técnico Académico · MT = Medio tiempo · IxM = Investigadores por México</p>
</div>
<script>
document.getElementById('ph-filtro').addEventListener('input', function () {
  var q = this.value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  document.querySelectorAll('#ph-tabla tbody tr').forEach(function (tr) {
    tr.hidden = q !== '' && tr.getAttribute('data-nombre').normalize('NFD').replace(/[\u0300-\u036f]/g, '').indexOf(q) < 0;
  });
});
</script>
