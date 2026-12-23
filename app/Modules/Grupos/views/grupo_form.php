<?php /** @var ?array $g @var array $programas @var array $periodos @var string $sugerido @var bool $administra */
use App\Core\Auth; ?>
<form class="card formulario" style="padding:20px;max-width:720px" method="post" action="<?= url($g ? 'acuerdos-evaluacion/' . (int) $g['id'] . '/editar' : 'acuerdos-evaluacion/nuevo') ?>">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <?php if ($administra): ?>
    <div style="margin-bottom:14px"><label>Profesor <small class="texto-suave">(déjalo vacío si el grupo es tuyo)</small></label>
      <?php $campo = 'profesor_id'; $url = url('acuerdos-evaluacion/personas'); $max = 1; $etiqueta = 'Profesor'; $placeholder = 'Escribe su nombre o correo'; require __DIR__ . '/../../../Views/selector_personas.php'; ?></div>
  <?php endif; ?>
  <label>Materia<input type="text" name="materia" required maxlength="160" value="<?= e($g['materia'] ?? '') ?>"></label>
  <div class="rejilla-2col">
    <label>Programa<select name="programa" required><option value="">Elige…</option><?php foreach ($programas as $s => $p): ?><option value="<?= e($s) ?>"<?= ($g['programa'] ?? '') === $s ? ' selected' : '' ?>><?= e($p['nombre'] . ' (' . $s . ')') ?></option><?php endforeach; ?></select></label>
    <label>Semestre<select name="periodo" required><?php foreach ($periodos as $p): ?><option<?= $p === $sugerido ? ' selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?></select></label>
    <label>Grupo<input type="text" name="grupo" required maxlength="20" value="<?= e($g['grupo'] ?? '') ?>" placeholder="CO-01"></label>
    <label>Clave de la materia <small class="texto-suave">(opcional)</small><input type="text" name="clave" maxlength="20" value="<?= e($g['clave'] ?? '') ?>"></label>
  </div>
  <div class="acciones-formulario"><a class="btn" href="<?= url('acuerdos-evaluacion' . ($g ? '/' . (int) $g['id'] : '')) ?>">Cancelar</a><button class="btn btn-primario"><?= $g ? 'Guardar' : 'Agregar grupo' ?></button></div>
</form>
