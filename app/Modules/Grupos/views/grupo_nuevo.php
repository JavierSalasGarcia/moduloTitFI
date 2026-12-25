<?php /** @var array $opciones @var bool $administra @var string $sugerido */
use App\Core\Auth; ?>
<p><a href="<?= url('herramientas/asistencias') ?>">← Mis grupos</a></p>
<?php if (!$opciones): ?>
  <section class="card" style="padding:20px;max-width:720px"><p style="margin:0">La Subdirección Académica todavía no publica la lista de grupos del semestre <?= e($sugerido) ?>. En cuanto esté, aquí podrás elegir el tuyo.</p>
  <?php if ($administra): ?><p style="margin:12px 0 0"><a class="btn btn-primario" href="<?= url('clases/administracion/catalogo') ?>">Cargar el catálogo de grupos</a></p><?php endif; ?></section>
<?php else: ?>
<form class="card formulario" style="padding:20px;max-width:720px" method="post" action="<?= url('acuerdos-evaluacion/nuevo') ?>">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <?php if ($administra): ?>
    <div style="margin-bottom:14px"><label>Profesor <small class="texto-suave">(déjalo vacío si el grupo es tuyo)</small></label>
      <?php $campo = 'profesor_id'; $url = url('acuerdos-evaluacion/personas'); $max = 1; $etiqueta = 'Profesor'; $placeholder = 'Escribe su nombre o correo'; require __DIR__ . '/../../../Views/selector_personas.php'; ?></div>
  <?php endif; ?>
  <label>Grupo <small class="texto-suave">Escribe el nombre de tu grupo, por ejemplo CO-01, o el de la asignatura, y elígelo de la lista.</small>
    <select name="catalogo" required data-combo><option value="">Escribe tu grupo…</option>
    <?php foreach ($opciones as $o): ?><option value="<?= (int) $o['id'] ?>"><?= e($o['grupo'] . ' · ' . $o['materia'] . ' · ' . $o['carrera'] . ' · ' . $o['periodo']) ?></option><?php endforeach; ?>
    </select></label>
  <p class="texto-suave" style="margin:0">Si tu grupo no aparece, avisa a la Subdirección Académica: los grupos no se escriben a mano.</p>
  <div class="acciones-formulario"><a class="btn" href="<?= url('herramientas/asistencias') ?>">Cancelar</a><button class="btn btn-primario">Agregar grupo</button></div>
</form>
<?php endif; ?>
