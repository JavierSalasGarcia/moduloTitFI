<?php
include __DIR__ . '/_estilos.php';
$estados = ['recibida' => 'Por turnar', 'en_comision' => 'Con el responsable del comité', 'en_evaluacion' => 'En revisión', 'por_dictaminar' => 'Revisiones completas', 'dictaminada' => 'Con observaciones para el pasante', 'cancelada' => 'Cancelada'];
$filas = $vista === 'registrados' ? $registrados : $curso;
?>
<div class="tit-cabecera"><div>
  <p class="texto-secundario" style="margin:0">Todos los protocolos de las carreras que puedes ver: los que siguen en revisión y los ya registrados. Es una consulta; las acciones las hace el responsable del comité y el personal de Titulación.</p>
</div>
<div><a class="btn <?= $vista === 'curso' ? 'btn-primario' : '' ?>" href="<?= url('titulacion/protocolos/todos') ?>">En curso (<?= count($curso) ?>)</a>
<a class="btn <?= $vista === 'registrados' ? 'btn-primario' : '' ?>" href="<?= url('titulacion/protocolos/todos?ver=registrados') ?>">Registrados (<?= count($registrados) ?>)</a></div></div>

<?php if (!$filas): ?><div class="ux-empty">No hay protocolos en esta vista.</div><?php else: ?>
<div class="tabla-contenedor"><table class="tabla">
  <thead><tr><th>Folio</th><th>Pasante</th><th>Título</th><th>Carrera</th><th>Vuelta</th><th><?= $vista === 'registrados' ? 'Registrado' : 'Estado' ?></th><th>Revisiones</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($filas as $r): $c = $carreras[$r['carrera']] ?? null; ?>
    <tr>
      <td><strong><?= e($r['folio']) ?></strong></td>
      <td><?= e($r['alumno_nombre']) ?></td>
      <td>«<?= e(mb_strimwidth((string) $r['titulo'], 0, 90, '…')) ?>»<br><span class="texto-secundario"><?= e($modalidades[$r['modalidad']]['nombre'] ?? $r['modalidad']) ?></span></td>
      <td><?= e($c ? implode('/', $c['siglas']) : '—') ?></td>
      <td><?= (int) $r['numero'] ?>ª</td>
      <td><?= $vista === 'registrados' ? e(fecha_corta((string) ($r['registrado_en'] ?: $r['dictaminado_en']))) : e($estados[$r['estado']] ?? $r['estado']) ?></td>
      <td><?= (int) $r['total'] > 0 ? (int) $r['firmadas'] . ' de ' . (int) $r['total'] . ' firmadas' : '—' ?><?php if ($vista !== 'registrados' && $r['limite_pendiente']): ?><br><span class="texto-secundario">límite <?= e(date('d/m/Y', strtotime((string) $r['limite_pendiente']))) ?></span><?php endif; ?></td>
      <td style="white-space:nowrap">
        <?php if ($vista === 'registrados' && !empty($r['registrado_ruta'])): ?>
          <a class="btn btn-mini btn-primario" href="<?= url('titulacion/registrado/' . (int) $r['id']) ?>" target="_blank" rel="noopener">Protocolo registrado</a>
        <?php elseif ($vista !== 'registrados'): ?>
          <a class="btn btn-mini" href="<?= url(\App\Modules\Titulacion\Services\Archivos::url('protocolo', (int) $r['id'])) ?>" target="_blank" rel="noopener">Ver protocolo</a>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
