<?php
/** Pagos de exámenes extraordinarios: carga del reporte por cortes y descarga de formatos, concentrado y etiquetas (docs/PAGOS_EXAMENES.md). */
/** @var array $periodos */
use App\Core\Auth;
use App\Modules\Herramientas\PagosExamenes;

$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$base = 'herramientas/pagos-examenes';
$n = static fn(int $v, string $uno, string $varios): string => number_format($v) . ' ' . ($v === 1 ? $uno : $varios);
?>
<style>
.pex-pasos{margin:8px 0 0;padding-left:20px;line-height:1.55}
.pex-form{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;margin-top:12px}
.pex-form label{display:flex;flex-direction:column;gap:4px;font-weight:600;font-size:.9rem;margin:0}
.pex-corte{border-top:1px solid var(--borde,#d9ddd6);padding-top:14px;margin-top:14px}
.pex-corte h3{margin:0 0 4px}
.pex-tabla{width:100%;border-collapse:collapse;margin:10px 0}
.pex-tabla th,.pex-tabla td{padding:6px 8px;border-bottom:1px solid var(--borde,#e3e6df);text-align:left;vertical-align:middle}
.pex-tabla td.num,.pex-tabla th.num{text-align:right;white-space:nowrap}
.pex-botones{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0}
.pex-datos{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;margin-top:10px}
.pex-datos label{display:flex;flex-direction:column;gap:4px;font-size:.88rem;font-weight:600;margin:0}
@media (max-width:640px){.pex-tabla .pex-opc{display:none}}
</style>
<div class="pex">
  <section class="card">
    <h2>Cargar un corte</h2>
    <p>Sube el archivo que descarga el reporte de referencias de Control Escolar. Cada carga abre un <strong>corte</strong> con los exámenes extraordinarios que no estaban en los cortes anteriores, así que puedes repetirla en cualquier fecha sin que un pago se cuente dos veces. De los alumnos no se guarda nada.</p>
    <details>
      <summary style="cursor:pointer;font-weight:700">Cómo obtener el archivo</summary>
      <ol class="pex-pasos">
        <li>Entra a <strong>Reportes</strong> del sistema de referencias de Control Escolar.</li>
        <li>En <strong>Organismo académico</strong> elige «Facultad de Ingeniería» y, en <strong>Periodo</strong>, el periodo (por ejemplo, 2026B). Deja «Tipo de examen», «Profesor», «Materia» y «Grupo» en «Todos»: aquí se separan los extraordinarios.</li>
        <li>Espera sin tocar nada: cada consulta tarda de dos a tres minutos, con cualquier filtro. Elegir más filtros no la acorta; cada cambio la repite.</li>
        <li>Descarga con el botón de la flecha hacia abajo: se guarda <strong>datos.xlsx</strong>. Súbelo aquí sin abrirlo ni cambiarlo.</li>
      </ol>
    </details>
    <form class="pex-form" method="post" enctype="multipart/form-data" action="<?= e(url($base . '/cargar')) ?>">
      <?= $csrf ?>
      <label>Archivo del reporte (.xlsx)<input type="file" name="archivo" accept=".xlsx" required></label>
      <button class="btn btn-primario" type="submit">Cargar</button>
    </form>
  </section>

  <?php if (!$periodos): ?>
    <section class="card"><p>Todavía no hay periodos cargados.</p></section>
  <?php endif; ?>

  <?php foreach ($periodos as $p): ?>
  <section class="card" id="periodo-<?= e($p['periodo']) ?>">
    <h2>Periodo <?= e($p['periodo']) ?></h2>
    <?php if (count($p['cortes']) > 1): ?>
      <div class="pex-botones">
        <a class="btn" href="<?= e(url($base . '/periodo/' . $p['periodo'] . '/concentrado-pdf')) ?>" target="_blank" rel="noopener">Concentrado de todo el periodo (PDF)</a>
        <a class="btn" href="<?= e(url($base . '/periodo/' . $p['periodo'] . '/concentrado-excel')) ?>">Concentrado de todo el periodo (Excel)</a>
      </div>
    <?php endif; ?>

    <?php foreach ($p['cortes'] as $c): $doc = $base . '/corte/' . $c['id'] . '/'; ?>
    <div class="pex-corte" id="corte-<?= (int) $c['id'] ?>">
      <h3>Corte <?= (int) $c['numero'] ?> · <?= e($n((int) $c['examenes'], 'examen', 'exámenes')) ?> · <?= e(PagosExamenes::dinero((int) $c['examenes'] * (float) $p['costo_unitario'])) ?></h3>
      <p class="texto-suave" style="margin:0">Cargado el <?= e(fecha_corta((string) $c['cargado_en'])) ?> · <?= e($n((int) $c['profesores'], 'profesor', 'profesores')) ?><?= (int) $c['sin_profesor'] ? ' · ' . e($n((int) $c['sin_profesor'], 'examen quedó fuera por no tener profesor en el reporte', 'exámenes quedaron fuera por no tener profesor en el reporte')) : '' ?></p>

      <table class="pex-tabla">
        <thead><tr><th>Cuaderno</th><th class="num">Renglones</th><th class="num pex-opc">Páginas</th><th class="num">Exámenes</th><th class="num">Importe</th><th>Formato</th></tr></thead>
        <tbody>
        <?php foreach ($c['carreras'] as $clave => $k): ?>
          <tr>
            <td><strong><?= e($clave) ?></strong> <span class="pex-opc">· <?= e(PagosExamenes::CARRERAS[$clave][0] ?? $clave) ?></span></td>
            <td class="num"><?= (int) $k['desde'] ?> a <?= (int) $k['hasta'] ?></td>
            <td class="num pex-opc"><?= e((string) $k['paginas']) ?></td>
            <td class="num"><?= number_format((int) $k['examenes']) ?></td>
            <td class="num"><?= e(PagosExamenes::dinero((float) $k['importe'])) ?></td>
            <td><a class="btn btn-mini" href="<?= e(url($doc . 'pdf-' . $clave)) ?>" target="_blank" rel="noopener">PDF</a> <a class="btn btn-mini" href="<?= e(url($doc . 'excel-' . $clave)) ?>">Excel</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>

      <div class="pex-botones">
        <a class="btn btn-primario" href="<?= e(url($doc . 'cuadernos')) ?>" target="_blank" rel="noopener">Todos los cuadernos (PDF)</a>
        <a class="btn" href="<?= e(url($doc . 'etiquetas')) ?>" target="_blank" rel="noopener">Etiquetas para sobres (PDF)</a>
        <a class="btn" href="<?= e(url($doc . 'concentrado-pdf')) ?>" target="_blank" rel="noopener">Concentrado por profesor (PDF)</a>
        <a class="btn" href="<?= e(url($doc . 'concentrado-excel')) ?>">Concentrado (Excel)</a>
      </div>

      <details>
        <summary style="cursor:pointer;font-weight:700">Datos del formato</summary>
        <form method="post" action="<?= e(url($base . '/corte/' . $c['id'] . '/datos')) ?>">
          <?= $csrf ?>
          <div class="pex-datos">
            <label>Costo unitario por examen<input type="text" name="costo_unitario" inputmode="decimal" value="<?= e(number_format((float) $p['costo_unitario'], 2, '.', '')) ?>" required></label>
            <label>Centro de costo<input type="text" name="centro_costo" maxlength="30" value="<?= e((string) $p['centro_costo']) ?>"></label>
            <label>Proyecto<input type="text" name="proyecto" maxlength="30" value="<?= e((string) $p['proyecto']) ?>"></label>
            <label>Fecha del formato (vacía: la del día)<input type="date" name="fecha" value="<?= e((string) ($c['fecha'] ?? '')) ?>"></label>
            <label>Núm. de folio interno<input type="text" name="folio" maxlength="40" value="<?= e((string) $c['folio']) ?>"></label>
            <label>Elaboró<input type="text" name="elaboro" maxlength="160" value="<?= e((string) $p['elaboro']) ?>"></label>
            <label>Autorizó (Director)<input type="text" name="autorizo" maxlength="160" value="<?= e((string) $p['autorizo']) ?>"></label>
            <label>Cotejo de Control Escolar<input type="text" name="cotejo" maxlength="160" value="<?= e((string) $p['cotejo']) ?>"></label>
          </div>
          <p class="texto-suave" style="margin:8px 0">El costo, el centro de costo, el proyecto y los nombres valen para todos los cortes del periodo; la fecha y el folio, solo para este.</p>
          <button class="btn btn-primario" type="submit">Guardar</button>
        </form>
      </details>

      <?php if ((int) $c['numero'] === (int) $p['cortes'][0]['numero']): ?>
        <form method="post" action="<?= e(url($base . '/corte/' . $c['id'] . '/eliminar')) ?>" data-confirm="¿Retirar el corte <?= (int) $c['numero'] ?> de <?= e($p['periodo']) ?>? Sus exámenes volverán a entrar en la siguiente carga." style="margin-top:10px">
          <?= $csrf ?>
          <button class="btn btn-mini" type="submit">Retirar este corte</button>
        </form>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </section>
  <?php endforeach; ?>
</div>
