<?php /** @var array $errores @var array $programas @var string $sugerido */
use App\Core\Auth; ?>
<p><a href="<?= url('acuerdos-evaluacion?ver=todos') ?>">← Todos los grupos</a></p>
<?php if ($errores): ?><section class="flash flash-error" role="alert"><p style="margin:0 0 6px">Corrige estos renglones:</p><ul style="margin:0;padding-left:18px;font-weight:400"><?php foreach ($errores as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></section><?php endif; ?>
<section class="card" style="padding:20px;max-width:820px">
  <h3 style="margin-top:0">1. Descarga la plantilla y llénala</h3>
  <p>Un renglón por grupo. Trae dos renglones de ejemplo: bórralos antes de subirla. <a class="btn btn-mini" href="<?= url('acuerdos-evaluacion/plantilla') ?>"><?= icono('descargar') ?> Descargar plantilla CSV</a></p>
  <div class="tabla-contenedor"><table class="tabla" data-no-tools data-no-cards><thead><tr><th>Columna</th><th>Qué escribir</th></tr></thead><tbody>
    <tr><td>correo_profesor</td><td>Correo institucional del profesor; debe tener cuenta en Traza FI</td></tr>
    <tr><td>periodo</td><td>Semestre, como <?= e($sugerido) ?></td></tr>
    <tr><td>programa</td><td>Siglas: <?= e(implode(', ', array_keys($programas))) ?></td></tr>
    <tr><td>clave</td><td>Clave de la materia (opcional)</td></tr>
    <tr><td>materia</td><td>Nombre de la unidad de aprendizaje</td></tr>
    <tr><td>grupo</td><td>Por ejemplo CO-01</td></tr>
    <tr><td>nivel</td><td>licenciatura o posgrado</td></tr>
  </tbody></table></div>
  <h3>2. Súbela</h3>
  <form method="post" enctype="multipart/form-data" action="<?= url('acuerdos-evaluacion/cargar') ?>" class="formulario">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <label>Archivo CSV o Excel<input type="file" name="archivo" data-max-mb="2" accept=".csv,.xlsx" required></label>
    <p class="ayuda-form">Si un renglón tiene un error no se guarda ninguno, y los grupos que ya existen no se duplican. Los profesores pueden corregir después sus grupos.</p>
    <div class="acciones-formulario"><button class="btn btn-primario">Cargar grupos</button></div>
  </form>
</section>
