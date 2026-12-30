<?php
use App\Core\Auth;
use App\Modules\Metas\Services\Metas;
use App\Modules\Metas\Services\Puestos;

$actividades = json_decode((string) $e['actividades'], true) ?: [];
$valores = json_decode((string) $e['valores'], true) ?: [];
$colores = ['pendiente' => '#f4f4f0', 'enviada' => '#e6eefb', 'aceptada' => '#e5f3e8', 'observaciones' => '#fdf0dc'];
$atraso = $e['fecha_limite'] < date('Y-m-d') && in_array($e['estado'], ['pendiente', 'observaciones'], true);
?>
<?php \App\Core\Portada::desde(__DIR__ . '/_portada_entrega.php', get_defined_vars()); ?>
<p><a href="<?= e(url('metas')) ?>">← Metas del Plan de Desarrollo</a> · <a href="<?= e(url('metas/tarea/' . (int) $e['id'])) ?>">Ver todo el año y la comisión</a></p>

<section class="tarjeta">
  <small class="texto-suave"><?= e($e['eje']) ?> · <?= e($e['objetivo']) ?></small>
  <h2 style="margin:6px 0"><?= e($e['meta_id']) ?>. <?= e($e['texto']) ?></h2>
  <?php if ($e['revisar']): ?>
    <p style="padding:8px 12px;border-radius:6px;background:#fdf0dc;color:#5c3a00"><strong>Meta por confirmar.</strong> <?= e((string) $e['nota']) ?></p>
  <?php endif; ?>
  <p class="texto-suave">Medición <?= e(mb_strtolower((string) $e['medicion'])) ?> · Área del plan: <?= e($e['area_plan']) ?> ·
    Valores del plan: <?= e(implode(' · ', array_map(static fn($k, $v) => str_replace(['ref_', 'ago_'], ['Ref. ', 'ago. '], (string) $k) . ': ' . (is_scalar($v) ? $v : '—'), array_keys($valores), $valores))) ?></p>
  <p>Responsable: <strong><?= e(Puestos::nombre($e['puesto'])) ?></strong><?= $e['rol'] === 'apoyo' ? ' (apoyo)' : '' ?>.
    <?php $otros = array_filter($participantes, static fn($p) => $p['puesto'] !== $e['puesto']); if ($otros): ?>
      También participan: <?= e(implode(', ', array_map(static fn($p) => Puestos::nombre($p['puesto']) . ($p['rol'] === 'apoyo' ? ' (apoyo)' : ''), $otros))) ?>.
    <?php endif; ?></p>
  <?php if ($actividades): ?>
    <h3>Actividades y evidencias</h3>
    <ol>
      <?php foreach ($actividades as $a): ?>
        <li><?= e((string) ($a['descripcion'] ?? '')) ?><?php if (!empty($a['evidencia'])): ?><br><small class="texto-suave">Evidencia: <?= e((string) $a['evidencia']) ?></small><?php endif; ?></li>
      <?php endforeach; ?>
    </ol>
  <?php endif; ?>
  <?php if (trim((string) $e['holgura']) !== ''): ?><p class="texto-suave"><small>Holgura: <?= e((string) $e['holgura']) ?></small></p><?php endif; ?>
</section>

<section class="tarjeta" style="margin-top:16px">
  <h2><?= (int) $e['anio'] ?>, <?= (int) $e['trimestre'] ?>.º trimestre <small class="texto-suave">· <?= e($e['registro']) ?></small></h2>
  <?php $otras = array_filter($hermanas, static fn($h) => (int) $h['id'] !== (int) $e['id']); if ($otras): ?>
    <p style="padding:8px 12px;border-radius:6px;background:#eef4ee">Esta misma tarea cuenta también para
      <?= implode(', ', array_map(static fn($h) => '<a href="' . e(url('metas/entrega/' . (int) $h['id'])) . '"><strong>' . e($h['meta_id']) . '</strong></a>', $otras)) ?>:
      la evidencia se sube y se revisa una sola vez para todas.</p>
  <?php endif; ?>
  <p>Programado: <strong><?= e(Metas::cantidad($e)) ?></strong> · Fecha límite:
    <strong<?= $atraso ? ' style="color:#a33"' : '' ?>><?= e(date('d/m/Y', strtotime($e['fecha_limite']))) ?></strong><?= $atraso ? ' (atrasada)' : '' ?> ·
    Estado: <span style="padding:2px 8px;border-radius:10px;background:<?= $colores[$e['estado']] ?>"><?= e(Metas::ESTADOS[$e['estado']]) ?></span></p>

  <p class="texto-suave" style="margin-top:0"><small><?php if (in_array($comision['estado'] ?? '', ['aprobada', 'cumplida', 'constancia'], true)): ?>
    La atiende la comisión (<?= e(implode(', ', array_column($comision['aceptados'], 'nombre'))) ?>): ella sube la evidencia y la revisa la <?= e($revisa) ?>.
  <?php else: ?>Sube la evidencia la <?= e(Puestos::nombre($e['puesto'])) ?> y la valida la <?= e($revisa) ?>.<?php endif; ?></small></p>

  <?php if (!empty($responsable) && $comision): ?>
    <p><a class="btn" href="<?= e(url('reuniones/nueva?comision=' . (int) $comision['id'])) ?>">Convocar a reunión a la comisión</a></p>
  <?php endif; ?>
  <?php if ($e['evidencia_archivo']): ?>
    <p>Evidencia: <a href="<?= e(url('metas/entrega/' . (int) $e['id'] . '/evidencia')) ?>"><?= e((string) $e['evidencia_nombre']) ?></a>
      (<?= e((string) round(((int) $e['evidencia_tamano']) / 1048576, 1)) ?> MB<?= $e['enviada_en'] ? ', ' . e(date('d/m/Y H:i', strtotime($e['enviada_en']))) : '' ?>)
      <?php if ($e['logrado'] !== null): ?> · Logrado: <strong><?= e(rtrim(rtrim((string) $e['logrado'], '0'), '.')) ?></strong><?php endif; ?></p>
    <?php if (trim((string) $e['nota_envio']) !== ''): ?><p style="padding:8px 12px;border-radius:6px;background:#f4f6f4"><strong>Qué contienen los archivos:</strong><br><?= texto_enlazado((string) $e['nota_envio']) ?></p><?php endif; ?>
  <?php endif; ?>
  <?php if ($e['estado'] === 'observaciones' && trim((string) $e['observaciones']) !== ''): ?>
    <p style="padding:8px 12px;border-radius:6px;background:#fdf0dc"><strong>Observaciones:</strong><br><?= texto_enlazado((string) $e['observaciones']) ?></p>
  <?php endif; ?>

  <?php if ($puedeEnviar && $e['estado'] !== 'aceptada'): ?>
    <form method="post" enctype="multipart/form-data" action="<?= e(url('metas/entrega/' . (int) $e['id'] . '/enviar')) ?>" style="margin-top:12px;display:grid;gap:10px;max-width:560px">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <h3 style="margin:0"><?= $e['evidencia_archivo'] ? 'Volver a enviar la evidencia' : 'Enviar la evidencia' ?></h3>
      <label>Archivo .zip con las evidencias (hasta 50 MB)
        <input type="file" name="evidencia" accept=".zip,application/zip" required></label>
      <label>Lo logrado en el trimestre (opcional<?= str_starts_with((string) $e['unidad'], '%') ? ', en %' : '' ?>)
        <input type="text" name="logrado" inputmode="decimal" maxlength="12" value="<?= $e['logrado'] !== null ? e(rtrim(rtrim((string) $e['logrado'], '0'), '.')) : '' ?>"></label>
      <label>Qué contienen los archivos (obligatorio: describe cada documento del .zip)
        <textarea name="nota" rows="3" maxlength="1000" required minlength="10"><?= e((string) $e['nota_envio']) ?></textarea></label>
      <div><button class="btn btn-primario">Enviar evidencia</button></div>
    </form>
  <?php endif; ?>

  <?php if ($puedeRevisar && $e['estado'] === 'enviada'): ?>
    <form method="post" action="<?= e(url('metas/entrega/' . (int) $e['id'] . '/revisar')) ?>" style="margin-top:16px;display:grid;gap:10px;max-width:560px">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <h3 style="margin:0">Revisión</h3>
      <label>Observaciones (obligatorias para regresarla)
        <textarea name="observaciones" rows="3" maxlength="2000"></textarea></label>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button class="btn btn-primario" name="decision" value="aceptar">Aceptar la evidencia</button>
        <button class="btn" name="decision" value="regresar">Regresar con observaciones</button>
      </div>
    </form>
  <?php endif; ?>
</section>

<section class="tarjeta" style="margin-top:16px">
  <h2>Programación de esta meta para <?= e(Puestos::nombre($e['puesto'])) ?></h2>
  <div style="overflow-x:auto"><table class="tabla"><thead><tr><th>Trimestre</th><th style="text-align:right">Programado</th><th>Fecha límite</th><th>Estado</th></tr></thead><tbody>
  <?php foreach ($programacion as $p): ?>
    <tr<?= (int) $p['id'] === (int) $e['id'] ? ' style="font-weight:600"' : '' ?>>
      <td><a href="<?= e(url('metas/entrega/' . (int) $p['id'])) ?>"><?= (int) $p['anio'] ?>-T<?= (int) $p['trimestre'] ?></a></td>
      <td style="text-align:right"><?= e(Metas::cantidad($p)) ?></td><td><?= e(date('d/m/Y', strtotime($p['fecha_limite']))) ?></td><td><?= e(Metas::ESTADOS[$p['estado']]) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php if ($configura): ?><p><a class="btn btn-mini" href="<?= e(url('metas/programacion/' . (int) $e['asignacion_id'])) ?>">Cambiar la programación</a></p><?php endif; ?>
</section>

<?php if ($bitacora): ?>
<section class="tarjeta" style="margin-top:16px">
  <h2>Historial</h2>
  <ul><?php foreach ($bitacora as $b): ?>
    <li><small class="texto-suave"><?= e(date('d/m/Y H:i', strtotime($b['creado_en']))) ?> · <?= e((string) ($b['nombre'] ?? 'Sistema')) ?></small> — <?= e($b['accion']) ?><?= $b['detalle'] !== '' ? ': ' . e($b['detalle']) : '' ?></li>
  <?php endforeach; ?></ul>
</section>
<?php endif; ?>
