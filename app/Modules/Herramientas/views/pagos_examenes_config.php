<?php
/** Configuración de pagos de exámenes: costos, firmantes y reportes subidos de cada periodo (docs/PAGOS_EXAMENES.md). */
/** @var array $periodos con sus cargas, del más reciente al más antiguo @var string $siguiente periodo que se propone añadir */
use App\Core\Auth;

$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$base = 'herramientas/pagos-examenes';
$rotulos = ['costo_unitario' => 'Extraordinario', 'costo_titulo' => 'Título de suficiencia', 'costo_segundo' => 'Título de segundo curso'];
$firmas = ['centro_costo' => ['Centro de costo', 30], 'proyecto' => ['Proyecto', 30], 'elaboro' => ['Elaboró', 160], 'autorizo' => ['Autorizó (Director)', 160], 'cotejo' => ['Cotejo de Servicios Escolares', 160]];
?>
<style>
.pexc .card{scroll-margin-top:90px}
.pexc h2{margin:0}
.pexc-campos{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin-top:10px}
.pexc-campos label,.pexc-fila label{display:flex;flex-direction:column;gap:4px;font-weight:600;font-size:.9rem;margin:0}
.pexc-fila{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;margin-top:12px}
.pexc details{margin-top:12px}
.pexc summary{cursor:pointer;font-weight:700}
</style>
<div class="pexc">
  <p><a href="<?= e(url($base)) ?>">← Pagos de exámenes</a></p>
  <section class="card">
    <p style="margin:0">Cada periodo tiene sus propios costos por examen. Al guardar, los importes de ese periodo se recalculan y sus siguientes descargas ya salen con el nuevo costo; los archivos que ya descargaste no cambian.</p>
    <form class="pexc-fila" method="post" action="<?= e(url($base . '/configuracion')) ?>">
      <?= $csrf ?>
      <label>Periodo nuevo<input type="text" name="periodo" value="<?= e($siguiente) ?>" maxlength="5" pattern="20[0-9]{2}[ABab]" title="Año y letra, por ejemplo <?= e($siguiente) ?>" required></label>
      <button class="btn" type="submit">Añadir periodo</button>
    </form>
  </section>
  <?php foreach ($periodos as $p): ?>
  <section class="card" id="p<?= e($p['periodo']) ?>">
    <h2><?= e($p['periodo']) ?></h2>
    <form method="post" action="<?= e(url($base . '/configuracion/' . $p['periodo'])) ?>">
      <?= $csrf ?>
      <div class="pexc-campos">
        <?php foreach ($rotulos as $k => $rotulo): ?>
          <label><?= e($rotulo) ?> ($)<input type="text" name="<?= e($k) ?>" inputmode="decimal" value="<?= e(number_format((float) $p[$k], 2, '.', '')) ?>" required></label>
        <?php endforeach; ?>
      </div>
      <details>
        <summary>Centro de costo, proyecto y firmantes</summary>
        <div class="pexc-campos">
          <?php foreach ($firmas as $k => [$rotulo, $max]): ?>
            <label><?= e($rotulo) ?><input type="text" name="<?= e($k) ?>" maxlength="<?= $max ?>" value="<?= e((string) $p[$k]) ?>"></label>
          <?php endforeach; ?>
        </div>
      </details>
      <div class="pexc-fila"><button class="btn btn-primario" type="submit">Guardar <?= e($p['periodo']) ?></button></div>
    </form>
    <?php if ($p['cargas']): $u = $p['cargas'][0]; ?>
    <details>
      <summary>Reportes subidos</summary>
      <ul style="margin:8px 0 0;padding-left:20px">
        <?php foreach ($p['cargas'] as $c): ?>
        <li><?= e(date('d/m/Y H:i', (int) strtotime((string) $c['cargado_en']))) ?> · <?= number_format((int) $c['examenes']) ?> exámenes nuevos</li>
        <?php endforeach; ?>
      </ul>
      <form class="pexc-fila" method="post" action="<?= e(url($base . '/carga/' . $u['id'] . '/deshacer')) ?>" data-confirm="¿Deshacer la última carga de <?= e($p['periodo']) ?>? Saldrán sus <?= number_format((int) $u['examenes']) ?> exámenes; volverán a entrar si subes otra vez ese reporte.">
        <?= $csrf ?>
        <button class="btn btn-mini" type="submit">Deshacer la última carga</button>
      </form>
    </details>
    <?php else: ?>
    <form class="pexc-fila" method="post" action="<?= e(url($base . '/configuracion/' . $p['periodo'] . '/quitar')) ?>" data-confirm="¿Quitar el periodo <?= e($p['periodo']) ?>?">
      <?= $csrf ?>
      <span class="texto-suave">Aún sin reporte cargado.</span>
      <button class="btn btn-mini" type="submit">Quitar periodo</button>
    </form>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>
</div>
