<?php
use App\Core\Auth;
include __DIR__ . '/_estilos.php';
$csrf = e(Auth::csrfToken());
$buscador = url('titulacion/estructura/personas');
?>
<div class="tit-cabecera"><div>
  <p class="texto-secundario">Cada licenciatura tiene una comisión que revisa sus protocolos. El <strong>encargado</strong> (uno por licenciatura, normalmente su coordinador) recibe los protocolos que turna Titulación y elige a los evaluadores; los <strong>integrantes del comité</strong> pueden ser elegidos como evaluadores. Plazo de revisión actual: <strong><?= (int) $dias ?> días hábiles</strong> (se cambia en «Configurar formatos → Parámetros de revisión»).</p>
  <p class="texto-secundario">Solo se puede elegir a personas con cuenta en Traza FI. Quien aún no se registra aparecerá en cuanto verifique su correo.</p>
</div></div>

<?php foreach ($carreras as $clave => $c):
  $lista = $miembros[$clave] ?? [];
  $encargado = null;
  $integrantes = [];
  $bajas = 0;
  foreach ($lista as $m) {
      if (!(int) $m['activo']) { $bajas++; continue; }
      $persona = ['id' => $cuentas[strtolower((string) $m['email'])] ?? 0, 'nombre' => $m['nombre'], 'email' => $m['email']];
      if ($m['rol'] === 'encargado') { $encargado = $persona; } else { $integrantes[] = $persona; }
  }
  $co = $coordinadores[$clave] ?? null;
?>
<section class="tarjeta" id="c-<?= e($clave) ?>" style="margin-bottom:18px">
  <div class="tarjeta-cabecera">
    <h2><?= e($c['nombre']) ?> <small class="texto-secundario">(<?= e(implode('/', $c['siglas'])) ?>)</small></h2>
    <span class="tit-chip <?= $encargado ? 'ok' : 'mal' ?>"><?= $encargado ? 'Con encargado' : 'Sin encargado: no podrá recibir protocolos' ?></span>
  </div>

  <form class="formulario" method="post" action="<?= url('titulacion/estructura/encargado') ?>" style="margin-top:10px">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="carrera" value="<?= e($clave) ?>">
    <div>
      <strong>Encargado de la comisión</strong>
      <?php
      $campo = 'encargado'; $url = $buscador; $seleccion = $encargado && $encargado['id'] ? [$encargado] : []; $id = 'enc-' . $clave; $max = 1; $libre = false; $valor = 'id';
      $placeholder = 'Escribe el nombre o correo…'; $etiqueta = 'Encargado de la comisión de ' . $c['nombre'];
      include dirname(__DIR__, 3) . '/Views/selector_personas.php';
      ?>
      <?php if ($co && (!$encargado || strtolower((string) $encargado['email']) !== strtolower((string) $co['email']))): ?>
        <small class="texto-secundario">Coordinador de Docencia vigente: <strong><?= e($co['nombre']) ?></strong>.
          <button class="btn btn-mini" type="submit" name="encargado" value="<?= (int) $co['id'] ?>">Asignarlo como encargado</button></small>
      <?php endif; ?>
    </div>
    <div class="acciones-formulario"><button class="btn btn-mini btn-primario" type="submit">Guardar encargado</button></div>
    <small class="texto-secundario">Si eliges a otra persona, quien era encargado pasa a integrante del comité. Dejarlo vacío deja la comisión sin encargado.</small>
  </form>

  <form class="formulario" method="post" action="<?= url('titulacion/estructura/integrantes') ?>" style="margin-top:14px">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="carrera" value="<?= e($clave) ?>">
    <div>
      <strong>Integrantes del comité de revisores</strong>
      <?php
      $campo = 'integrantes[]'; $url = $buscador; $seleccion = array_values(array_filter($integrantes, static fn(array $p): bool => (int) $p['id'] > 0)); $id = 'int-' . $clave; $max = 0; $libre = false; $valor = 'id';
      $placeholder = 'Escribe el nombre o correo para sumar a alguien…'; $etiqueta = 'Integrantes del comité de ' . $c['nombre'];
      include dirname(__DIR__, 3) . '/Views/selector_personas.php';
      ?>
    </div>
    <div class="acciones-formulario"><button class="btn btn-mini btn-primario" type="submit">Guardar integrantes</button></div>
    <small class="texto-secundario">Quien se quite del cuadro deja de ser evaluador; si ya tiene revisiones, su historial se conserva.<?php if ($bajas): ?> Hay <?= (int) $bajas ?> integrante(s) dado(s) de baja con historial.<?php endif; ?></small>
  </form>
</section>
<?php endforeach; ?>
