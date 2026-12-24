<?php
/** Pagos de exámenes extraordinarios: carga del reporte y descarga por periodo o por intervalo de fechas de pago (docs/PAGOS_EXAMENES.md). */
/** @var string[] $periodos con pagos @var ?array $sel periodo elegido con desde, hasta y totales @var string[] $carreras las del periodo @var array $tipos @var array $porTipo exámenes por tipo de lo elegido */
use App\Core\Auth;
use App\Modules\Herramientas\PagosExamenes;

$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$base = 'herramientas/pagos-examenes';
$marcada = static fn(string $campo, string $v): string => !isset($_GET[$campo]) || in_array($v, (array) $_GET[$campo], true) ? ' checked' : '';
$dia = static fn(?string $f): string => $f ? date('d/m/Y', (int) strtotime($f)) : '';
?>
<style>
.pex .card h2{margin:0 0 6px}
.pex-pasos{margin:8px 0 0;padding-left:20px;line-height:1.5}
.pex-fila{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;margin-top:10px}
.pex-fila label{display:flex;flex-direction:column;gap:4px;font-weight:600;font-size:.9rem;margin:0}
.pex-grupo{border:0;padding:0;margin:12px 0 0}
.pex-grupo legend{font-weight:700;font-size:.9rem;padding:0;margin-bottom:4px}
.pex-casillas{display:flex;flex-wrap:wrap;gap:6px 18px}
.pex-casillas label{display:flex;align-items:center;gap:6px;font-weight:400;margin:0}
.pex details{margin-top:12px}
.pex summary{cursor:pointer;font-weight:700}
</style>
<div class="pex">
  <section class="card">
    <h2>1. Cargar el reporte</h2>
    <p style="margin:0">Sube el <strong>datos.xlsx</strong> del reporte de referencias de Control Escolar. Puedes subirlo las veces que quieras: solo entran los exámenes (extraordinarios y a título de suficiencia) que no estaban y ningún pago se cuenta dos veces.</p>
    <details>
      <summary>Cómo obtener el archivo</summary>
      <ol class="pex-pasos">
        <li>En el sistema de referencias de Control Escolar entra a <strong>Reportes</strong>.</li>
        <li>Elige <strong>Organismo académico</strong> «Facultad de Ingeniería» y el <strong>Periodo</strong>. Deja lo demás en «Todos».</li>
        <li>Espera de dos a tres minutos sin cambiar nada; más filtros no lo aceleran.</li>
        <li>Descarga con la flecha hacia abajo y sube aquí el archivo tal como se guardó.</li>
      </ol>
    </details>
    <form class="pex-fila" method="post" enctype="multipart/form-data" action="<?= e(url($base . '/cargar')) ?>">
      <?= $csrf ?>
      <label>Archivo del reporte (.xlsx)<input type="file" name="archivo" accept=".xlsx" required></label>
      <button class="btn btn-primario" type="submit">Cargar</button>
    </form>
  </section>

  <?php if ($sel): ?>
  <section class="card">
    <h2>2. Descargar</h2>
    <form method="get" action="<?= e(url($base . '/paquete')) ?>" id="pex-descarga">
      <div class="pex-fila" style="margin-top:0">
        <label>Periodo<select name="periodo" id="pex-periodo">
          <?php foreach ($periodos as $p): ?><option value="<?= e($p) ?>"<?= $p === $sel['periodo'] ? ' selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?>
        </select></label>
        <label>Pagados desde (opcional)<input type="date" name="desde" value="<?= e((string) $sel['desde']) ?>"></label>
        <label>Hasta (opcional)<input type="date" name="hasta" value="<?= e((string) $sel['hasta']) ?>"></label>
        <button class="btn" type="submit" formaction="<?= e(url($base)) ?>">Ver totales</button>
        <?php if ($sel['intervalo'] !== ''): ?><a href="<?= e(url($base . '?periodo=' . $sel['periodo'])) ?>">Todo el periodo</a><?php endif; ?>
      </div>
      <p class="texto-suave" style="margin:8px 0 0">Sin fechas sale todo el periodo. Cuenta el día en que el alumno pagó el examen<?php if ($sel['fechas']['desde']): ?>; en <?= e($sel['periodo']) ?> hay pagos del <?= e($dia($sel['fechas']['desde'])) ?> al <?= e($dia($sel['fechas']['hasta'])) ?><?php endif; ?>. Para no pagar dos veces, empieza cada intervalo al día siguiente del anterior.<?php if ($sel['fechas']['sin_fecha']): ?> <?= number_format($sel['fechas']['sin_fecha']) ?> sin fecha en el reporte solo salen en el periodo completo.<?php endif; ?></p>
      <p id="pex-total" style="margin:8px 0 0"><strong><?= e($sel['periodo'] . ($sel['intervalo'] !== '' ? ' ' . $sel['intervalo'] : ' completo')) ?>:</strong> <?= number_format((int) $sel['examenes']) ?> exámenes · <?= number_format((int) $sel['profesores']) ?> profesores · <?= e(PagosExamenes::dinero((float) $sel['importe'])) ?></p>

      <fieldset class="pex-grupo">
        <legend>Carreras</legend>
        <div class="pex-casillas">
          <?php foreach ($carreras as $k): ?>
            <label><input type="checkbox" name="carreras[]" value="<?= e($k) ?>"<?= $marcada('carreras', $k) ?>> <?= e(PagosExamenes::CARRERAS[$k][0] ?? $k) ?></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <fieldset class="pex-grupo">
        <legend>Tipo de examen</legend>
        <div class="pex-casillas">
          <?php foreach ($tipos as $k => $t): $hay = (int) ($porTipo[$k] ?? 0); ?>
            <label><input type="checkbox" name="tipos[]" value="<?= e($k) ?>"<?= $marcada('tipos', $k) ?>> <?= e($t[0]) ?> (<?= number_format($hay) ?>)<?= !$hay || (float) $sel[$t[1]] > 0 ? '' : ' · falta su costo' ?></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <fieldset class="pex-grupo">
        <legend>Archivos</legend>
        <div class="pex-casillas">
          <label><input type="checkbox" name="docs[]" value="excel"<?= $marcada('docs', 'excel') ?>> Formato por carrera en Excel</label>
          <label><input type="checkbox" name="docs[]" value="pdf"<?= $marcada('docs', 'pdf') ?>> Formato por carrera en PDF</label>
          <label><input type="checkbox" name="docs[]" value="etiquetas"<?= $marcada('docs', 'etiquetas') ?>> Etiquetas para sobres</label>
          <label><input type="checkbox" name="docs[]" value="concentrado"<?= $marcada('docs', 'concentrado') ?>> Concentrado por profesor</label>
        </div>
      </fieldset>
      <details>
        <summary>Fecha y folio que se imprimen en el formato</summary>
        <div class="pex-fila">
          <label>Fecha (vacía: la de hoy)<input type="date" name="fecha" value="<?= e((string) $sel['fecha']) ?>"></label>
          <label>Núm. de folio interno<input type="text" name="folio" maxlength="40" value="<?= e($sel['folio']) ?>"></label>
        </div>
      </details>
      <div class="pex-fila">
        <button class="btn btn-primario" type="submit">Descargar</button>
        <span class="texto-suave">Un solo archivo baja tal cual; dos o más, en una carpeta comprimida. Las etiquetas y el concentrado incluyen a todos los profesores del periodo o intervalo.</span>
      </div>
    </form>
  </section>
  <script>
  (() => {
    const f = document.getElementById('pex-descarga');
    document.getElementById('pex-periodo').addEventListener('change', e => { location.href = <?= json_js(url($base . '?periodo=')) ?> + encodeURIComponent(e.target.value); });
    ['desde', 'hasta'].forEach(n => f.elements[n].addEventListener('change', () => { document.getElementById('pex-total').textContent = 'Cambiaste las fechas: «Ver totales» muestra cuántos exámenes son; «Descargar» ya las usa.'; }));
  })();
  </script>
  <?php endif; ?>
  <a class="btn" href="<?= e(url($base . '/configuracion' . ($sel ? '#p' . $sel['periodo'] : ''))) ?>">Configuración</a>
</div>
