<?php /** Formulario del horario de un grupo. @var int $id @var string $csrf @var array $filasHorario */
use App\Modules\Grupos\Services\Clases; ?>
<form method="post" action="<?= url("clases/$id/horario") ?>"><?= $csrf ?>
  <?php foreach ($filasHorario as $i => $h): ?>
  <div class="pl-hor">
    <label style="margin:0">Día<select name="dia[]" data-sin-filtro aria-label="Día de la clase <?= $i + 1 ?>"><option value="0">—</option><?php foreach (Clases::DIAS as $n => $d): ?><option value="<?= $n ?>"<?= (int) $h['dia'] === $n ? ' selected' : '' ?>><?= $d ?></option><?php endforeach; ?></select></label>
    <label style="margin:0">Empieza<input type="time" class="campo-hora" name="inicio[]" value="<?= e(substr((string) $h['inicio'], 0, 5)) ?>" aria-label="Hora en que empieza la clase <?= $i + 1 ?>"></label>
    <label style="margin:0">Termina<input type="time" class="campo-hora" name="fin[]" value="<?= e(substr((string) $h['fin'], 0, 5)) ?>" aria-label="Hora en que termina la clase <?= $i + 1 ?>"></label>
    <label style="margin:0">Salón (opcional)<input type="text" name="salon[]" maxlength="40" value="<?= e((string) $h['salon']) ?>"></label>
  </div>
  <?php endforeach; ?>
  <p class="texto-suave">Un renglón por cada día que das clase a este grupo. Deja en «—» los que no uses.</p>
  <div class="acciones-formulario"><button class="btn btn-primario">Guardar horario</button></div>
</form>
