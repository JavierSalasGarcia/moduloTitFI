<?php
$estados = ['abierto'=>'Abierto','en_seguimiento'=>'En seguimiento','en_espera'=>'En espera','atendido'=>'Atendido','cerrado'=>'Cerrado'];
?>
<?php if ($propios): ?>
<section class="tarjeta">
  <h2>Mis asuntos con la Subdirección</h2>
  <ul style="list-style:none;padding:0;display:grid;gap:12px">
    <?php foreach ($propios as $p): ?>
      <li><a href="<?= e(url($p['url'])) ?>"><strong><?= $p['situacion'] === 'confirmada' ? e($p['asunto'] ?: 'Tu asunto') : 'Tu oficio' ?></strong></a><br>
        <span class="texto-secundario"><?= $p['situacion'] === 'confirmada' ? e($estados[$p['estado']] ?? $p['estado']) : 'Recibido' ?> · desde el <?= e(date('d/m/Y', strtotime($p['creado_en']))) ?></span></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php if (!$gestiona && !$casos) { return; } ?>
<section class="tarjeta">
  <p class="texto-secundario">Casos en los que tu correo tiene acceso. Los cerrados aparecen al final. Para abrir un caso nuevo, escanea su código QR.</p>
  <?php if (!$casos): ?>
    <p>Todavía no tienes casos.</p>
  <?php else: ?>
    <div class="tabla-contenedor">
      <table class="tabla">
        <thead><tr><th>Número</th><th>Asunto</th><th>Estado</th><th>Fecha</th><th>Oficio</th><th>Último avance</th><th>Próximo</th><th>Archivos</th></tr></thead>
        <tbody>
          <?php foreach ($casos as $c): ?>
            <tr>
              <td><?= $c['oficina'] === 'OF' ? 'Ticket' : 'Caso' ?> <?= (int) $c['id'] ?></td>
              <td><?php if ($c['url'] !== ''): ?><a href="<?= e(url($c['url'])) ?>"><?= e($c['asunto'] ?: $c['folio']) ?></a><?php else: ?><?= e($c['asunto'] ?: $c['folio']) ?><?php endif; ?></td>
              <td><span class="estado estado-<?= e($c['estado']) ?>"><?= e($estados[$c['estado']] ?? $c['estado']) ?></span></td>
              <td><?= e(date('d/m/Y', strtotime($c['fecha']))) ?></td>
              <td><?= $c['oficio'] ? e(date('d/m/Y', strtotime($c['oficio']))) : ($c['oficina'] === 'OF' ? '—' : 'Sin oficio') ?><?= (int) $c['por_confirmar'] ? ' · falta confirmar a la persona' : '' ?></td>
              <td><?= $c['ultimo_avance'] ? e(date('d/m/Y', strtotime($c['ultimo_avance']))) : 'Sin avances' ?></td>
              <td><?= $c['proximo_seguimiento'] ? e(date('d/m/Y', strtotime($c['proximo_seguimiento']))) : '—' ?></td>
              <td><?= (int) $c['archivos'] ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
