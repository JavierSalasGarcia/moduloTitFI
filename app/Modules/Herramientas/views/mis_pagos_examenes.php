<?php
/** «Mis pagos de exámenes»: lo que recibe el profesor en un periodo y qué alumnos pagaron cada asignatura (docs/PAGOS_EXAMENES.md). */
/** @var string[] $periodos @var string $periodo @var array $pago */
use App\Modules\Herramientas\PagosExamenes;
?>
<style>
.mpx-periodos{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}
.mpx h2{margin:0 0 4px}
.mpx-total{font-size:1.6rem;font-weight:700;margin:0}
.mpx details{border-top:1px solid var(--gris-100,#e5e5e5)}
.mpx summary{cursor:pointer;display:grid;grid-template-columns:1fr auto auto 18px;gap:4px 16px;align-items:center;padding:12px 4px;list-style:none}
.mpx summary::-webkit-details-marker{display:none}
.mpx summary::after{content:"›";font-size:1.3rem;line-height:1;text-align:center;transition:transform .15s}
.mpx details[open] summary::after{transform:rotate(90deg)}
.mpx summary small{display:block}
.mpx summary b{white-space:nowrap;text-align:right}
.mpx table{width:100%;border-collapse:collapse;margin:0 0 14px}
.mpx td,.mpx th{padding:6px 8px;text-align:left;border-top:1px solid var(--gris-100,#eee)}
.mpx td:last-child,.mpx th:last-child{white-space:nowrap;text-align:right}
@media(max-width:560px){.mpx summary{grid-template-columns:1fr auto 18px}.mpx summary .mpx-cant{grid-row:2;grid-column:1}}
</style>
<div class="mpx">
  <?php if (count($periodos) > 1): ?>
  <nav class="mpx-periodos" aria-label="Periodo">
    <?php foreach ($periodos as $p): ?><a class="btn<?= $p === $periodo ? ' btn-primario' : '' ?>" href="<?= e(url('herramientas/mis-pagos-examenes?periodo=' . $p)) ?>"<?= $p === $periodo ? ' aria-current="page"' : '' ?>><?= e($p) ?></a><?php endforeach; ?>
  </nav>
  <?php endif; ?>
  <section class="card">
    <h2>Periodo <?= e($periodo) ?></h2>
    <p class="mpx-total"><?= e(PagosExamenes::dinero((float) $pago['importe'])) ?></p>
    <p class="texto-suave" style="margin:2px 0 14px"><?= number_format((int) $pago['examenes']) ?> <?= (int) $pago['examenes'] === 1 ? 'examen pagado' : 'exámenes pagados' ?> por tus alumnos.<?= $pago['pendiente'] ? ' Falta sumar los exámenes cuyo pago está por definir.' : '' ?> Haz clic en una asignatura para ver quiénes son.</p>
    <?php foreach ($pago['lineas'] as $l): ?>
    <details>
      <summary>
        <span><strong><?= e($l['materia']) ?></strong><small class="texto-suave"><?= e((PagosExamenes::CARRERAS[$l['carrera']][0] ?? $l['carrera']) . ' · ' . PagosExamenes::TIPOS[$l['tipo']][0]) ?></small></span>
        <span class="mpx-cant texto-suave"><?= (int) $l['cantidad'] ?><?= $l['costo'] > 0 ? ' × ' . e(PagosExamenes::dinero((float) $l['costo'])) : ((int) $l['cantidad'] === 1 ? ' examen' : ' exámenes') ?></span>
        <b><?= $l['costo'] > 0 ? e(PagosExamenes::dinero((float) $l['importe'])) : 'Por definir' ?></b>
      </summary>
      <table>
        <thead><tr><th>Alumno</th><th>Fecha en que pagó</th></tr></thead>
        <tbody>
          <?php foreach ($l['alumnos'] as $a): ?>
          <tr><td><?= $a['nombre'] !== '' ? e($a['nombre']) : '<span class="texto-suave">Nombre aún no disponible</span>' ?></td><td><?= $a['fecha'] ? e(date('d/m/Y', (int) strtotime((string) $a['fecha']))) : '—' ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </details>
    <?php endforeach; ?>
  </section>
</div>
