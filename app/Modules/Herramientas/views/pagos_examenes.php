<?php
/** Pagos de exámenes extraordinarios: carga del reporte por cortes y descarga de lo elegido en una carpeta comprimida (docs/PAGOS_EXAMENES.md). */
/** @var array $periodos @var ?array $sel corte elegido, con los datos de su periodo @var string[] $carreras las del corte elegido @var array $tipos tipos de examen del corte @var array $porTipo exámenes por tipo */
use App\Core\Auth;
use App\Modules\Herramientas\PagosExamenes;

$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$base = 'herramientas/pagos-examenes';
?>
<style>
.pex .card h2{margin:0 0 6px}
.pex-pasos{margin:8px 0 0;padding-left:20px;line-height:1.5}
.pex-fila{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;margin-top:10px}
.pex-fila label,.pex-datos label{display:flex;flex-direction:column;gap:4px;font-weight:600;font-size:.9rem;margin:0}
.pex-grupo{border:0;padding:0;margin:12px 0 0}
.pex-grupo legend{font-weight:700;font-size:.9rem;padding:0;margin-bottom:4px}
.pex-casillas{display:flex;flex-wrap:wrap;gap:6px 18px}
.pex-casillas label{display:flex;align-items:center;gap:6px;font-weight:400;margin:0}
.pex-datos{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;margin-top:10px}
.pex details{margin-top:12px}
.pex summary{cursor:pointer;font-weight:700}
.pex-config{margin-top:16px;padding-top:14px;border-top:1px solid var(--borde,#e3e6df)}
.pex-dialogo{width:min(720px,calc(100vw - 32px))}
.pex-dialogo p{white-space:normal;margin:8px 0 0}
</style>
<div class="pex">
  <section class="card">
    <h2>1. Cargar el reporte</h2>
    <p style="margin:0">Sube el <strong>datos.xlsx</strong> del reporte de referencias de Control Escolar. Puedes subirlo las veces que quieras: solo entran los exámenes (extraordinarios y a título de suficiencia) que no estaban, en un corte nuevo, y ningún pago se cuenta dos veces.</p>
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
    <form class="pex-fila" method="get" action="<?= e(url($base)) ?>" style="margin-top:0">
      <label>Periodo<select name="corte" onchange="this.form.submit()">
        <?php foreach ($periodos as $p): $varios = count($p['cortes']) > 1; ?>
          <?php if ($varios): ?><option value="<?= e($p['periodo']) ?>"<?= $sel['todo'] && $p['periodo'] === $sel['periodo'] ? ' selected' : '' ?>><?= e($p['periodo']) ?></option><?php endif; ?>
          <?php foreach ($p['cortes'] as $c): ?>
          <option value="<?= (int) $c['id'] ?>"<?= !$sel['todo'] && (int) $c['id'] === (int) $sel['id'] ? ' selected' : '' ?>><?= e($p['periodo'] . ($varios ? ' · solo corte ' . $c['numero'] : '')) ?></option>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </select></label>
      <noscript><button class="btn" type="submit">Ver</button></noscript>
      <span class="texto-suave"><?= number_format((int) $sel['examenes']) ?> exámenes · <?= number_format((int) $sel['profesores']) ?> profesores · <?= e(PagosExamenes::dinero((float) ($sel['importe'] ?? 0))) ?></span>
    </form>

    <form method="get" action="<?= e(url($base . '/paquete')) ?>">
      <input type="hidden" name="corte" value="<?= e($sel['todo'] ? (string) $sel['periodo'] : (string) $sel['id']) ?>">
      <fieldset class="pex-grupo">
        <legend>Carreras</legend>
        <div class="pex-casillas">
          <?php foreach ($carreras as $k): ?>
            <label><input type="checkbox" name="carreras[]" value="<?= e($k) ?>" checked> <?= e(PagosExamenes::CARRERAS[$k][0] ?? $k) ?></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <fieldset class="pex-grupo">
        <legend>Tipo de examen</legend>
        <div class="pex-casillas">
          <?php foreach ($tipos as $k => $t): $hay = (int) ($porTipo[$k] ?? 0); ?>
            <?php if ($hay): ?>
            <label><input type="checkbox" name="tipos[]" value="<?= e($k) ?>" checked> <?= e($t[0]) ?> (<?= number_format($hay) ?>)<?= (float) $sel[$t[1]] > 0 ? '' : ' · falta su costo' ?></label>
            <?php else: ?>
            <label class="texto-suave"><input type="checkbox" disabled> <?= e($t[0]) ?> (0) · <?= !$sel['todo'] && (int) $sel['cortes'] > 1 ? 'no hay en este corte' : 'ninguno cargado con profesor asignado' ?></label>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </fieldset>
      <fieldset class="pex-grupo">
        <legend>Archivos</legend>
        <div class="pex-casillas">
          <label><input type="checkbox" name="docs[]" value="excel" checked> Formato por carrera en Excel</label>
          <label><input type="checkbox" name="docs[]" value="pdf" checked> Formato por carrera en PDF</label>
          <label><input type="checkbox" name="docs[]" value="etiquetas" checked> Etiquetas para sobres</label>
          <label><input type="checkbox" name="docs[]" value="concentrado" checked> Concentrado por profesor</label>
        </div>
      </fieldset>
      <div class="pex-fila">
        <button class="btn btn-primario" type="submit">Descargar</button>
        <span class="texto-suave">Un solo archivo baja tal cual; dos o más, en una carpeta comprimida. Las etiquetas y el concentrado incluyen a todos los profesores <?= $sel['todo'] ? 'del periodo' : 'del corte' ?>.</span>
      </div>
    </form>

    <div class="pex-config"><button class="btn" type="button" id="pex-abrir" aria-haspopup="dialog">Configuración</button></div>
    <dialog class="ux-dialog pex-dialogo" id="pex-config" aria-labelledby="pex-config-t">
      <button class="btn ux-dialog-close" type="button" id="pex-cerrar">Cerrar</button>
      <h2 id="pex-config-t">Configuración de <?= e((string) $sel['periodo']) ?></h2>
      <form method="post" action="<?= e(url($base . '/corte/' . $sel['id'] . '/datos')) ?>">
        <?= $csrf ?>
        <fieldset class="pex-grupo">
          <legend>Costo por examen en <?= e((string) $sel['periodo']) ?></legend>
          <div class="pex-datos">
            <label>Extraordinario<input type="text" name="costo_unitario" inputmode="decimal" value="<?= e(number_format((float) $sel['costo_unitario'], 2, '.', '')) ?>" required></label>
            <label>Título de suficiencia<input type="text" name="costo_titulo" inputmode="decimal" value="<?= e(number_format((float) $sel['costo_titulo'], 2, '.', '')) ?>"></label>
            <label>Título de segundo curso<input type="text" name="costo_segundo" inputmode="decimal" value="<?= e(number_format((float) $sel['costo_segundo'], 2, '.', '')) ?>"></label>
          </div>
          <p class="texto-suave">Cada periodo tiene sus propios costos. Al guardar, los importes se recalculan y las siguientes descargas ya salen con el nuevo costo; los archivos que ya descargaste no cambian.</p>
        </fieldset>
        <fieldset class="pex-grupo">
          <legend>Formato y firmantes en <?= e((string) $sel['periodo']) ?></legend>
          <div class="pex-datos">
            <label>Centro de costo<input type="text" name="centro_costo" maxlength="30" value="<?= e((string) $sel['centro_costo']) ?>"></label>
            <label>Proyecto<input type="text" name="proyecto" maxlength="30" value="<?= e((string) $sel['proyecto']) ?>"></label>
            <label>Elaboró<input type="text" name="elaboro" maxlength="160" value="<?= e((string) $sel['elaboro']) ?>"></label>
            <label>Autorizó (Director)<input type="text" name="autorizo" maxlength="160" value="<?= e((string) $sel['autorizo']) ?>"></label>
            <label>Cotejo de Control Escolar<input type="text" name="cotejo" maxlength="160" value="<?= e((string) $sel['cotejo']) ?>"></label>
          </div>
        </fieldset>
        <?php if ($sel['todo']): ?>
        <input type="hidden" name="todo" value="1">
        <p class="texto-suave">La fecha y el folio son de cada corte: elígelo en «Periodo» para cambiarlos.</p>
        <?php else: ?>
        <fieldset class="pex-grupo">
          <legend>Solo para el corte <?= (int) $sel['numero'] ?></legend>
          <div class="pex-datos">
            <label>Fecha (vacía: la del día)<input type="date" name="fecha" value="<?= e((string) ($sel['fecha'] ?? '')) ?>"></label>
            <label>Núm. de folio interno<input type="text" name="folio" maxlength="40" value="<?= e((string) $sel['folio']) ?>"></label>
          </div>
        </fieldset>
        <?php endif; ?>
        <div class="pex-fila"><button class="btn btn-primario" type="submit">Guardar</button></div>
      </form>
      <?php if ((int) $sel['numero'] === (int) $sel['ultimo']): ?>
        <form method="post" action="<?= e(url($base . '/corte/' . $sel['id'] . '/eliminar')) ?>" data-confirm="¿Retirar el corte <?= (int) $sel['numero'] ?> de <?= e((string) $sel['periodo']) ?>? Sus exámenes volverán a entrar en la siguiente carga." style="margin-top:14px">
          <?= $csrf ?>
          <button class="btn btn-mini" type="submit">Retirar el corte <?= (int) $sel['numero'] ?></button>
        </form>
      <?php endif; ?>
    </dialog>
    <script>
    (() => {
      const d = document.getElementById('pex-config');
      document.getElementById('pex-abrir').addEventListener('click', () => d.showModal());
      document.getElementById('pex-cerrar').addEventListener('click', () => d.close());
    })();
    </script>
  </section>
  <?php endif; ?>
</div>
