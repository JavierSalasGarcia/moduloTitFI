<?php
use App\Modules\Titulacion\TitulacionAccess;
include __DIR__ . '/_estilos.php';
$etSem = ['rojo' => 'Atorado', 'ambar' => 'Atención', 'verde' => 'En tiempo', 'cancelada' => 'En pausa', 'listo' => 'Concluido'];
$base = 'titulacion/trazabilidad';
$enlace = static fn(array $extra): string => url($base . '?' . http_build_query(array_filter(array_merge(['ver' => $ver === 'curso' ? '' : $ver, 'carrera' => $carrera, 'sem' => $sem, 'q' => $q], $extra), static fn($v): bool => $v !== '' && $v !== null)));
?>
<div class="tit-cabecera"><div>
  <p class="texto-secundario" style="margin:0">Todos los trámites de titulación de licenciatura en un solo tablero, con un semáforo que avisa quién se atoró y quién tiene el asunto en sus manos. Es una consulta: el seguimiento se hace desde cada pantalla de trabajo.</p>
  <?php if (!$identidad): ?><p class="tit-aviso" style="margin:8px 0 0"><strong>Doble ciego.</strong> Como revisor ves el avance por folio; no se muestran nombres de pasantes, títulos ni asesorías.</p><?php endif; ?>
</div>
<div>
  <a class="btn <?= $ver === 'curso' ? 'btn-primario' : '' ?>" href="<?= e(url($base)) ?>">En curso</a>
  <a class="btn <?= $ver === 'pausa' ? 'btn-primario' : '' ?>" href="<?= e(url($base . '?ver=pausa')) ?>">En pausa</a>
  <a class="btn <?= $ver === 'concluidos' ? 'btn-primario' : '' ?>" href="<?= e(url($base . '?ver=concluidos')) ?>">Concluidos</a>
</div></div>

<section class="tarjeta" style="margin-bottom:14px" aria-label="Resumen de semáforos">
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px">
    <?php foreach (['rojo' => 'atorado(s)', 'ambar' => 'con atención', 'verde' => 'en tiempo', 'cancelada' => 'en pausa', 'listo' => 'concluido(s)'] as $k => $t): if (($ver === 'curso' && in_array($k, ['cancelada', 'listo'], true)) || ($ver === 'pausa' && $k !== 'cancelada') || ($ver === 'concluidos' && $k !== 'listo')) { continue; } ?>
      <a href="<?= e($enlace(['sem' => $sem === $k ? '' : $k])) ?>" style="text-decoration:none;color:inherit"><span class="sem <?= e($k) ?>" aria-hidden="true"></span><strong><?= (int) $resumen[$k] ?></strong> <?= e($t) ?><?= $sem === $k ? ' ✓' : '' ?></a>
    <?php endforeach; ?>
  </div>
  <?php if ($ver === 'curso'): ?><p class="texto-secundario" style="font-size:13px;margin:8px 0 0">Verde: menos de <?= (int) $umbrales['ambar'] ?> días hábiles sin movimiento. Ámbar: desde <?= (int) $umbrales['ambar'] ?>. Rojo: desde <?= (int) $umbrales['rojo'] ?> (o una revisión con el plazo vencido). Cuando el protocolo está con Titulación o con el responsable del comité, ámbar desde 3 y rojo desde 6 días hábiles. Los umbrales se ajustan en Ajustes (<code>titulacion_traza_ambar</code>, <code>titulacion_traza_rojo</code>).</p><?php endif; ?>
</section>

<form method="get" class="buscador" style="margin-bottom:12px">
  <?php if ($ver !== 'curso'): ?><input type="hidden" name="ver" value="<?= e($ver) ?>"><?php endif; ?>
  <label>Licenciatura <select name="carrera"><option value="">Todas</option><?php foreach ($carreras as $k => $c): ?><option value="<?= e($k) ?>" <?= $carrera === $k ? 'selected' : '' ?>><?= e($c['nombre']) ?></option><?php endforeach; ?></select></label>
  <label>Semáforo <select name="sem"><option value="">Todos</option><?php foreach ($etSem as $k => $t): ?><option value="<?= e($k) ?>" <?= $sem === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></label>
  <label><?= $identidad ? 'Folio, pasante o título' : 'Folio' ?><input type="search" name="q" value="<?= e($q) ?>" maxlength="80"></label>
  <button class="btn">Filtrar</button>
</form>

<?php if (!$filas): ?><div class="ux-empty">No hay trámites con esos criterios.</div><?php else: ?>
<div class="tabla-contenedor"><table class="tabla" data-no-tools>
  <thead><tr><th>Semáforo</th><th>Folio</th><?php if ($identidad): ?><th>Pasante</th><?php endif; ?><th>Licenciatura</th><th>Paso actual</th><th>En manos de</th><th>Sin movimiento</th><th>Detalle</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($filas as $f): $c = $todasCarreras[$f['carrera']] ?? null; $r = $f['ronda']; ?>
    <tr>
      <td style="white-space:nowrap"><span class="sem <?= e($f['semaforo']) ?>" aria-hidden="true"></span><span><?= e($etSem[$f['semaforo']]) ?></span></td>
      <td><strong><?= e($f['folio']) ?></strong><?php if ($identidad && $f['titulo']): ?><br><span class="texto-secundario">«<?= e(mb_strimwidth((string) $f['titulo'], 0, 70, '…')) ?>»</span><?php endif; ?></td>
      <?php if ($identidad): ?><td><?= e((string) $f['alumno_nombre']) ?></td><?php endif; ?>
      <td><?= e($c ? implode('/', $c['siglas']) : '—') ?></td>
      <td><?= e($f['paso']) ?><?php if ($r): ?><br><span class="texto-secundario"><?= (int) $r['numero'] ?>ª vuelta del protocolo</span><?php endif; ?></td>
      <td><?= e($f['manos']) ?></td>
      <td><?= $f['semaforo'] === 'listo' ? '—' : (int) $f['dias'] . ' d. háb.' ?></td>
      <td class="texto-secundario"><?= e($f['razon']) ?></td>
      <td style="white-space:nowrap">
        <?php if ($esPersonal): ?><a class="btn btn-mini btn-primario" href="<?= e(url('titulacion/gestion/' . (int) $f['id'])) ?>">Expediente</a><?php endif; ?>
        <?php if ($puedeRuta): ?><a class="btn btn-mini" href="<?= e(url('titulacion/ruta/' . (int) $f['id'])) ?>">Ruta</a><?php endif; ?>
        <?php if ($r && $identidad && ($esAdmin || in_array((string) $f['carrera'], TitulacionAccess::carrerasEncargado(), true))): ?><a class="btn btn-mini" href="<?= e(url('titulacion/comision/' . (int) $r['id'])) ?>">Comité</a><?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<p class="texto-secundario" style="font-size:13px"><?= count($filas) ?> trámite(s). Ordenados con los más atorados primero.</p>
<?php endif; ?>
