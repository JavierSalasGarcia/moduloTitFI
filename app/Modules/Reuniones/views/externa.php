<?php \App\Core\Portada::desde(__DIR__ . '/_portada_externa.php', get_defined_vars()); ?>
<div class="card" style="max-width: 800px; margin: 30px auto; padding: 24px;">
  <h1 style="color: #1e293b; font-size: 24px; font-weight: 700; margin-top: 0;"><?= e($invitacion['asunto']) ?></h1>
  <p class="texto-secundario" style="margin-bottom: 20px;">Reunión #<?= (int) $invitacion['id'] ?> · Rango: <?= e($invitacion['rango_inicio']) ?> a <?= e($invitacion['rango_fin']) ?></p>
  
  <?php if ($invitacion['fecha_confirmada']): ?>
    <!-- Banner de confirmación y descarga de ICS -->
    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px; padding: 18px 24px; display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 24px;">
      <div style="display: flex; align-items: center; gap: 16px;">
        <div style="background: #22c55e; color: #fff; width: 44px; height: 44px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 24px; font-weight: bold; flex-shrink: 0; box-shadow: 0 4px 6px -1px rgba(34, 197, 94, 0.2);">✓</div>
        <div>
          <h4 style="margin: 0 0 4px 0; color: #166534; font-size: 16px; font-weight: 700;">Reunión Confirmada</h4>
          <p style="margin: 0; color: #1e3a8a; font-weight: 600; font-size: 14px;">
            Fecha: <?= date('d/m/Y', strtotime($invitacion['fecha_confirmada'])) ?> 
            · Horario: <?= date('H:i', strtotime($invitacion['fecha_confirmada'] . ' ' . $invitacion['hora_confirmada_inicio'])) ?> a <?= date('H:i', strtotime($invitacion['fecha_confirmada'] . ' ' . $invitacion['hora_confirmada_fin'])) ?>
          </p>
        </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn btn-oro" href="<?= url('reuniones/invitacion/' . rawurlencode($token) . '/calendario.ics') ?>" style="background: #856e0d; color: #ffffff; border-color: #6e5d0d;">📅 Descargar calendario ICS</a>
        <a class="btn" href="<?= e(\App\Modules\Reuniones\Services\IcsReunion::enlaceOutlook($invitacion, 'reuniones/invitacion/' . rawurlencode($token))) ?>" target="_blank" rel="noopener">Agregar a Outlook / Teams</a>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($invitacion['descripcion']): ?><p style="margin-bottom: 20px; color: #475569;"><?= nl2br(e($invitacion['descripcion'])) ?></p><?php endif; ?>
  
  <?php if (!in_array($invitacion['estado'], ['fecha_confirmada', 'finalizada', 'cancelada'], true)): ?>
    <h3 style="margin-top: 24px; color: #334155;">Disponibilidad</h3>
    <p class="texto-secundario" style="margin-bottom: 8px;">Marca las franjas en las que <b>sí puedes</b> y guarda una sola vez. La persona que preside elegirá el horario definitivo con base en las respuestas.</p>
    <?php $horarios = $invitacion['horarios']; $accion = url('reuniones/invitacion/' . rawurlencode($token) . '/disponibilidad-multiple'); $totalInvitados = (int) $invitacion['participantes']; $conCsrf = true; include __DIR__ . '/_cuadricula_disponibilidad.php'; ?>
  <?php endif; ?>

    <?php // Los invitados externos (sin cuenta) solo responden su disponibilidad: no ven ni escriben en el chat. ?>
    <?php if (!empty($invitacion['usuario_id'])): ?>
  <h2 style="color: #334155; margin-top: 30px;">Chat de Coordinación</h2>
  <div style="max-height: 300px; overflow-y: auto; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; margin-bottom: 20px;">
    <?php if (empty($invitacion['mensajes'])): ?>
      <p class="texto-secundario" style="text-align: center;">No hay mensajes en esta reunión.</p>
    <?php else: ?>
      <?php foreach ($invitacion['mensajes'] as $mensaje): ?>
        <p style="margin-bottom: 8px; font-size: 14px;">
          <strong><?= e($mensaje['nombre'] ?: $mensaje['correo']) ?>:</strong> 
          <?= nl2br(e($mensaje['contenido'])) ?>
        </p>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <?php if (!in_array($invitacion['estado'], ['finalizada', 'cancelada'], true)): ?>
    <form method="post" action="<?= url('reuniones/invitacion/' . rawurlencode($token) . '/mensaje') ?>" style="display: flex; flex-direction: column; gap: 10px;">
      <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
      <textarea name="contenido" required rows="3" placeholder="Escribe un mensaje en el expediente..." style="padding: 10px; border-radius: 8px; border: 1px solid #cbd5e1; outline: none;"></textarea>
      <label style="font-weight: 600; color: #475569; display: flex; align-items: center; gap: 6px;">
        <input type="checkbox" name="urgente" value="1"> Marcar como mensaje urgente
      </label>
      <button class="btn btn-primario" type="submit" style="align-self: flex-end; padding: 8px 16px;">Enviar mensaje</button>
    </form>
  <?php endif; ?>
    <?php endif; ?>
</div>
