<?php
/** @var array $cita @var ?array $abierta @var ?array $atendida @var string $programa */
use App\Core\Auth;
use App\Modules\Reinscripciones\Services\Citas;
?>
<section class="card" style="padding:20px;margin-bottom:18px">
  <h2 style="margin:0 0 8px;font-size:20px">Tus datos</h2>
  <p style="margin:0">Número de cuenta: <strong><?= $cita['cuenta'] !== '' ? e($cita['cuenta']) : 'sin registrar' ?></strong><?= $cita['estado'] === 'en_revision' ? ' (en revisión)' : '' ?><br>
  Nombre: <strong><?= e($cita['nombre']) ?></strong><br>
  Carrera: <strong><?= $programa !== '' ? e($programa) : 'sin registrar' ?></strong><?= $cita['plan'] !== '' ? ' · Plan <strong>' . e($cita['plan']) . '</strong>' : '' ?></p>
  <?php if ($cita['estado'] === 'sin_cuenta'): ?><p style="margin:10px 0 0"><a class="btn btn-primario" href="<?= e(url('perfil')) ?>#numero-cuenta">Registrar mi número de cuenta</a></p><?php endif; ?>
</section>

<?php if ($atendida && !$abierta): ?>
<section class="card" style="padding:20px;margin-bottom:18px">
  <h3 style="margin:0 0 6px;font-size:16px">Tu última revisión se atendió el <?= e(date('d/m/Y', strtotime((string) $atendida['atendida_en']))) ?></h3>
  <p style="margin:0;white-space:pre-line"><?= $atendida['respuesta'] !== '' ? e($atendida['respuesta']) : 'Revisa arriba que tus datos ya sean correctos.' ?></p>
</section>
<?php endif; ?>

<section class="card" style="padding:20px">
  <?php if ($abierta): ?>
  <h3 style="margin:0 0 6px;font-size:16px">Revisión en curso</h3>
  <p class="texto-suave" style="margin:0 0 8px">La enviaste el <?= e(date('d/m/Y H:i', strtotime((string) $abierta['creado_en']))) ?> a la Subdirección Académica. Te avisaremos aquí cuando se atienda.</p>
  <p style="margin:0"><strong><?= e(implode(', ', $abierta['etiquetas'])) ?></strong></p>
  <p style="margin:4px 0 0;white-space:pre-line"><?= e($abierta['mensaje']) ?></p>
  <?php else: ?>
  <h3 style="margin:0 0 6px;font-size:16px">Pedir que se revisen mis datos</h3>
  <form method="post" action="<?= e(url('reinscripciones/datos')) ?>" style="display:grid;gap:14px;max-width:640px">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <fieldset style="border:0;padding:0;margin:0;display:grid;gap:8px">
      <legend style="font-weight:600;margin-bottom:6px">¿Qué está mal?</legend>
      <?php foreach (Citas::DATOS as $k => $t): ?><label style="font-weight:400"><input type="checkbox" name="datos[]" value="<?= e($k) ?>"> <?= e($t) ?></label><?php endforeach; ?>
    </fieldset>
    <label>Explica el problema y escribe el dato correcto
      <textarea name="mensaje" rows="4" minlength="5" maxlength="1000" required></textarea></label>
    <div><button class="btn btn-primario" type="submit">Enviar a la Subdirección Académica</button></div>
  </form>
  <?php endif; ?>
</section>
