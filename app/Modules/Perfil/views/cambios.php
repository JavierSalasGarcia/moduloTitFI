<?php
use App\Core\Auth;
?>
<p class="texto-suave">El alumnado y el profesorado capturan sus datos una sola vez. Aquí se aprueban o rechazan los cambios que piden; basta con que lo haga la Administración o la Subdirección Académica.</p>
<?php if (!$pendientes): ?><p class="card" style="padding:18px">No hay cambios por validar.</p><?php endif; ?>
<?php foreach ($pendientes as $c): ?>
<section class="card" style="padding:18px 20px;margin-bottom:16px">
  <h3 style="margin:0"><?= e($c['nombre']) ?></h3>
  <p class="texto-suave" style="margin:2px 0 10px"><?= e($c['email']) ?> · solicitado el <?= e(fecha_corta((string) $c['creado_en'])) ?></p>
  <table class="tabla" data-no-tools><thead><tr><th>Dato</th><th>Actual</th><th>Solicitado</th></tr></thead><tbody>
    <?php foreach ($c['lineas'] as $l): ?><tr><td><?= e($l['campo']) ?></td><td><?= e($l['actual']) ?></td><td><strong><?= e($l['nuevo']) ?></strong></td></tr><?php endforeach; ?>
  </tbody></table>
  <p><strong>Motivo:</strong> <?= e($c['motivo']) ?></p>
  <form method="post" action="<?= url('perfil/cambios/' . (int) $c['id']) ?>" class="formulario">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <label>Comentario para la persona (opcional)<input type="text" name="nota" maxlength="500"></label>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <button class="btn btn-primario" type="submit" name="accion" value="aprobar">Aprobar cambio</button>
      <button class="btn btn-peligro" type="submit" name="accion" value="rechazar">Rechazar</button>
    </div>
  </form>
</section>
<?php endforeach; ?>
<?php if ($atendidos): ?>
<details class="card" style="padding:14px 20px"><summary>Atendidos recientemente (<?= count($atendidos) ?>)</summary>
  <table class="tabla"><thead><tr><th>Persona</th><th>Datos</th><th>Resultado</th><th>Atendió</th><th>Fecha</th></tr></thead><tbody>
    <?php foreach ($atendidos as $c): ?><tr>
      <td><?= e($c['nombre']) ?></td>
      <td><?= e(implode('; ', array_map(static fn(array $l): string => $l['campo'] . ': ' . $l['nuevo'], $c['lineas']))) ?></td>
      <td><?= $c['estado'] === 'aprobado' ? 'Aprobado' : 'Rechazado' ?></td>
      <td><?= e((string) ($c['resolvio'] ?? '')) ?></td>
      <td><?= e(fecha_corta((string) $c['resuelto_en'])) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table>
</details>
<?php endif; ?>
