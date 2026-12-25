<?php /** @var array $asignaturas @var array $periodos @var bool $profesor @var string $accion @var string $regreso */
use App\Core\Auth; ?>
<?php if ($profesor): ?><p><a href="<?= url($regreso) ?>">← Clases</a></p><?php endif; ?>
<?php if ($profesor): ?><p>Abre un grupo a nombre de un profesor: lo verá en «Mis grupos». Para cargar muchos de una vez usa <a href="<?= url('acuerdos-evaluacion/cargar') ?>">Cargar grupos con Excel</a>; para revisarlos, <a href="<?= url('acuerdos-evaluacion?ver=todos') ?>">Todos los grupos</a>.</p><?php endif; ?>
<form class="card formulario" style="padding:20px;max-width:720px" method="post" action="<?= url($accion) ?>">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <?php if ($profesor): ?>
    <div style="margin-bottom:14px"><label>Profesor</label>
      <?php $campo = 'profesor_id'; $url = url('acuerdos-evaluacion/personas'); $max = 1; $etiqueta = 'Profesor'; $placeholder = 'Escribe su nombre o correo'; require __DIR__ . '/../../../Views/selector_personas.php'; ?></div>
  <?php endif; ?>
  <label>Asignatura <small class="texto-suave">Escribe su nombre y elígela de la lista: aparece con su carrera.</small>
    <select name="asignatura" required data-combo><option value="">Escribe la asignatura…</option>
    <?php foreach ($asignaturas as $a): ?><option value="<?= (int) $a['id'] ?>"><?= e($a['nombre'] . ' · ' . $a['carrera'] . ' · plan ' . $a['anio']) ?></option><?php endforeach; ?>
    </select></label>
  <div class="rejilla-2col">
    <label>Grupo<select name="numero" required data-sin-filtro><option value="">Elige…</option><?php for ($n = 1; $n <= \App\Modules\Grupos\Services\Grupos::MAX_NUMERO; $n++): ?><option value="<?= $n ?>">Grupo <?= sprintf('%02d', $n) ?></option><?php endfor; ?></select></label>
    <?php if (count($periodos) > 1): ?><label>Semestre<select name="periodo" required><?php foreach ($periodos as $p): ?><option><?= e($p) ?></option><?php endforeach; ?></select></label>
    <?php else: ?><input type="hidden" name="periodo" value="<?= e($periodos[0]) ?>"><?php endif; ?>
  </div>
  <div class="acciones-formulario"><a class="btn" href="<?= url($regreso) ?>">Cancelar</a><button class="btn btn-primario"><?= $profesor ? 'Crear grupo' : 'Agregar grupo' ?></button></div>
</form>
