<?php
include __DIR__ . '/_estilos.php';
$etSem = ['rojo' => 'Atorado', 'ambar' => 'Atención', 'verde' => 'En tiempo', 'cancelada' => 'En pausa', 'listo' => 'Concluido'];
$base = 'posgrado/seguimiento';
$enlace = static fn(array $extra): string => url($base . '?' . http_build_query(array_filter(array_merge(['ver' => $ver === 'curso' ? '' : $ver, 'sem' => $sem, 'nivel' => $nivel, 'q' => $q], $extra), static fn($v): bool => $v !== '' && $v !== null)));
?>
<style>
.sem{display:inline-block;width:13px;height:13px;border-radius:50%;vertical-align:middle;margin-right:5px;border:1px solid rgba(0,0,0,.15)}
.sem.verde{background:#16A34A}.sem.ambar{background:#F59E0B}.sem.rojo{background:#DC2626}.sem.listo{background:#2563EB}.sem.cancelada{background:#9CA3AF}
</style>
<div class="pos-cabecera">
  <p class="texto-secundario">Todos los trámites de grado (maestría, doctorado y especialidad) en un tablero, con un semáforo que avisa quién lleva tiempo sin avanzar y en manos de quién está. Es solo consulta: abre el expediente para atenderlo.</p>
  <span>
    <a class="btn btn-mini <?= $ver === 'curso' ? 'btn-primario' : '' ?>" href="<?= e(url($base)) ?>">En curso</a>
    <a class="btn btn-mini <?= $ver === 'pausa' ? 'btn-primario' : '' ?>" href="<?= e(url($base . '?ver=pausa')) ?>">En pausa</a>
    <a class="btn btn-mini <?= $ver === 'concluidos' ? 'btn-primario' : '' ?>" href="<?= e(url($base . '?ver=concluidos')) ?>">Concluidos</a>
  </span>
</div>

<?php if ($ver === 'curso'): ?>
<div class="pos-contadores">
  <?php foreach (['rojo' => 'Atorados', 'ambar' => 'Con atención', 'verde' => 'En tiempo'] as $k => $t): ?>
    <a class="pos-contador <?= $sem === $k ? 'activo' : '' ?>" href="<?= e($enlace(['sem' => $sem === $k ? '' : $k])) ?>"><b><span class="sem <?= e($k) ?>" aria-hidden="true"></span><?= (int) $resumen[$k] ?></b><span><?= e($t) ?></span></a>
  <?php endforeach; ?>
</div>
<p class="texto-secundario" style="font-size:13px">Verde: menos de <?= (int) $umbrales['ambar'] ?> días hábiles sin movimiento. Ámbar: desde <?= (int) $umbrales['ambar'] ?>. Rojo: desde <?= (int) $umbrales['rojo'] ?>. Si el siguiente paso le toca a la Auxiliar de Estudios Avanzados o a la Coordinación, ámbar desde 3 y rojo desde 6. Los umbrales se cambian en Ajustes (<code>posgrado_traza_ambar</code>, <code>posgrado_traza_rojo</code>).</p>
<?php endif; ?>

<section class="tarjeta">
  <form class="pos-filtros" method="get" action="<?= url($base) ?>">
    <?php if ($ver !== 'curso'): ?><input type="hidden" name="ver" value="<?= e($ver) ?>"><?php endif; ?>
    <label>Buscar<input type="search" name="q" value="<?= e($q) ?>" maxlength="80" placeholder="Folio, egresado, programa o director"></label>
    <?php if ($ver === 'curso'): ?>
    <label>Semáforo<select name="sem"><option value="">Todos</option><?php foreach (['rojo', 'ambar', 'verde'] as $k): ?><option value="<?= e($k) ?>"<?= $sem === $k ? ' selected' : '' ?>><?= e($etSem[$k]) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <label>Nivel<select name="nivel"><option value="">Todos</option><?php foreach ($niveles as $k => $v): ?><option value="<?= e($k) ?>"<?= $nivel === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
    <button class="btn btn-primario" type="submit">Filtrar</button>
  </form>

  <?php if (!$filas): ?>
    <p class="texto-secundario">No hay trámites con esos criterios.</p>
  <?php else: ?>
  <div class="tabla-contenedor"><table class="tabla">
    <thead><tr><th>Semáforo</th><th>Egresado</th><th>Momento</th><th>Siguiente paso</th><th>En manos de</th><th>Sin movimiento</th></tr></thead>
    <tbody>
    <?php foreach ($filas as $f): ?>
      <tr>
        <td style="white-space:nowrap"><span class="sem <?= e($f['semaforo']) ?>" aria-hidden="true"></span><?= e($etSem[$f['semaforo']]) ?></td>
        <td><a href="<?= url('posgrado/gestion/' . (int) $f['id']) ?>"><strong><?= e($f['nombre']) ?></strong></a>
          <br><span class="texto-secundario" style="font-size:12px"><?= e($f['folio']) ?> · <?= e($niveles[$f['nivel']] ?? $f['nivel']) ?><?= $f['programa'] !== '' ? ' · ' . e($f['programa']) : '' ?><?= $f['director'] !== '' ? ' · Dirige: ' . e($f['director']) : '' ?></span></td>
        <td><?= $f['momento'] >= 0 && $f['momento'] <= 4 ? ($f['momento'] ? (int) $f['momento'] . '. ' : '') . e($momentos[$f['momento']]['breve']) : 'Concluido' ?></td>
        <td><?= e($f['paso']) ?><?= $f['resultado'] === 'aplazado' && $ver === 'curso' ? ' <span class="texto-secundario">(examen aplazado)</span>' : '' ?></td>
        <td><?= e($f['manos']) ?></td>
        <td style="white-space:nowrap"><?= $f['semaforo'] === 'listo' ? '—' : (int) $f['dias'] . ' d. háb.' ?><br><span class="texto-secundario" style="font-size:12px">desde <?= e(date('d/m/Y', strtotime($f['ultimo']))) ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="texto-secundario" style="font-size:13px"><?= count($filas) ?> trámite(s). Los más atorados van primero.</p>
  <?php endif; ?>
</section>
