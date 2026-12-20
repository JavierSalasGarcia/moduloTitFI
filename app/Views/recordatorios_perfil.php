<?php
/**
 * Datos de perfil que toman los formatos y botón «Enviar recordatorio» (App\Core\RecordatoriosPerfil).
 * Espera: $personasPerfil (lista de ['nombre','email','papel']), $volverPerfil (ruta a la que se regresa, con ancla).
 * Solo lo ve el personal de Titulación o Posgrado.
 */
use App\Core\RecordatoriosPerfil;

if (!RecordatoriosPerfil::puedeEnviar()) {
    return;
}
$filasPerfil = RecordatoriosPerfil::estado($personasPerfil ?? []);
if (!$filasPerfil) {
    return;
}
$incompletos = array_filter($filasPerfil, static fn(array $f): bool => $f['faltan'] !== []);
?>
<div class="datos-perfil" id="<?= e($idPerfil ?? 'datos-perfil') ?>" style="margin:12px 0">
  <h4 style="margin:0 0 4px;font-size:14px">Datos que los formatos toman del perfil</h4>
  <?php if (!$incompletos): ?>
    <p class="texto-secundario" style="margin:0">Todos tienen registrados su grado, su género y la vigencia de su firma electrónica UAEMéx.</p>
  <?php else: ?>
    <p class="texto-secundario" style="margin:0 0 6px">Los formatos usan el grado, el género y la vigencia de la firma electrónica UAEMéx de cada quien. A quien le falte alguno se le puede pedir que lo complete; el botón desaparece en cuanto lo registra.</p>
    <ul style="list-style:none;padding:0;margin:0;display:grid;gap:6px">
      <?php foreach ($filasPerfil as $f): ?>
        <li style="display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center">
          <span><strong><?= e($f['nombre'] !== '' ? $f['nombre'] : $f['email']) ?></strong><?= $f['papel'] !== '' ? ' <small class="texto-secundario">· ' . e($f['papel']) . '</small>' : '' ?></span>
          <?php if (!$f['faltan']): ?>
            <span class="pos-estado pos-e-ok">Datos completos</span>
          <?php else: ?>
            <span class="pos-estado pos-e-mal"><?= $f['faltan'] === ['cuenta'] ? 'Sin cuenta en Traza FI' : 'Falta: ' . e(implode(', ', array_map(static fn(string $d): string => RecordatoriosPerfil::DATOS[$d]['etiqueta'], $f['faltan']))) ?></span>
            <form method="post" action="<?= url('perfil/recordatorio') ?>" style="display:inline">
              <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
              <input type="hidden" name="email" value="<?= e($f['email']) ?>">
              <input type="hidden" name="nombre" value="<?= e($f['nombre']) ?>">
              <input type="hidden" name="volver" value="<?= e((string) ($volverPerfil ?? '')) ?>">
              <button class="btn btn-mini" type="submit">Enviar recordatorio</button>
            </form>
            <small class="texto-secundario"><?= $f['ultimo'] ? 'Último recordatorio: ' . e(RecordatoriosPerfil::fechaHora($f['ultimo'])) : 'Aún no se le ha enviado ninguno' ?></small>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>
