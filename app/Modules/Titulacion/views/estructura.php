<?php
use App\Core\Auth;
include __DIR__ . '/_estilos.php';
$csrf = e(Auth::csrfToken());
$buscador = url('titulacion/estructura/personas');
?>
<div class="tit-cabecera"><div>
  <p class="texto-secundario">Cada licenciatura tiene una comisión que revisa sus protocolos. El <strong>encargado</strong> (uno por licenciatura, normalmente su coordinador) recibe los protocolos que turna Titulación y elige a los evaluadores; los <strong>integrantes del comité</strong> pueden ser elegidos como evaluadores. Plazo de revisión actual: <strong><?= (int) $dias ?> días hábiles</strong> (se cambia en «Plazos y ajustes», en «Parámetros del módulo»).</p>
  <p class="texto-secundario">Solo se puede elegir a personas con cuenta en Traza FI. Quien aún no se registra aparecerá en cuanto verifique su correo.</p>
</div></div>

<?php foreach ($carreras as $clave => $c):
  $lista = $miembros[$clave] ?? [];
  $encargado = null;
  $integrantes = [];
  $bajas = 0;
  $sinCuenta = [];
  foreach ($lista as $m) {
      if (!(int) $m['activo']) { $bajas++; continue; }
      if (!isset($cuentas[strtolower((string) $m['email'])])) { $sinCuenta[] = $m; continue; }
      $persona = ['id' => $cuentas[strtolower((string) $m['email'])] ?? 0, 'nombre' => $m['nombre'], 'email' => $m['email']];
      if ($m['rol'] === 'encargado') { $encargado = $persona; } else { $integrantes[] = $persona; }
  }
  $co = $coordinadores[$clave] ?? null;
?>
<section class="tarjeta" id="c-<?= e($clave) ?>" style="margin-bottom:18px">
  <div class="tarjeta-cabecera">
    <h2><?= e($c['nombre']) ?> <small class="texto-secundario">(<?= e(implode('/', $c['siglas'])) ?>)</small></h2>
    <?php $hayEncargado = $encargado || array_filter($sinCuenta, static fn(array $m): bool => $m['rol'] === 'encargado'); ?>
    <span class="tit-chip <?= $hayEncargado ? 'ok' : 'mal' ?>"><?= $hayEncargado ? ($encargado ? 'Con encargado' : 'Encargado a la espera de registrarse') : 'Sin encargado: no podrá recibir protocolos' ?></span>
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

  <?php $carreraClave = $clave; $modoInfo = $modos[$clave]; include __DIR__ . '/_modo_comite.php'; ?>

  <form class="formulario" method="post" action="<?= url('titulacion/estructura/integrantes') ?>" style="margin-top:14px">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="carrera" value="<?= e($clave) ?>">
    <div>
      <strong>Integrantes fijos del comité de revisores</strong> <span class="texto-secundario">(si hay al menos uno, los revisores se sortean entre ellos; si no hay ninguno, el responsable los elige a mano)</span>
      <?php
      $campo = 'integrantes[]'; $url = $buscador; $seleccion = array_values(array_filter($integrantes, static fn(array $p): bool => (int) $p['id'] > 0)); $id = 'int-' . $clave; $max = 0; $libre = false; $valor = 'id';
      $placeholder = 'Escribe el nombre o correo para sumar a alguien…'; $etiqueta = 'Integrantes del comité de ' . $c['nombre'];
      include dirname(__DIR__, 3) . '/Views/selector_personas.php';
      ?>
    </div>
    <div class="acciones-formulario"><button class="btn btn-mini btn-primario" type="submit">Guardar integrantes</button></div>
    <small class="texto-secundario">Quien se quite del cuadro deja de ser evaluador; si ya tiene revisiones, su historial se conserva.<?php if ($bajas): ?> Hay <?= (int) $bajas ?> integrante(s) dado(s) de baja con historial.<?php endif; ?></small>
  </form>

  <div style="margin-top:14px">
    <strong>Aún sin cuenta en Traza FI</strong>
    <?php if ($sinCuenta): ?>
      <ul class="tit-lista-simple">
      <?php foreach ($sinCuenta as $m): ?>
        <li><?= e($m['nombre']) ?> <small class="texto-secundario">(<?= e($m['email']) ?> · <?= $m['rol'] === 'encargado' ? 'encargado' : 'integrante' ?> · a la espera de que se registre)</small>
          <form method="post" action="<?= url('titulacion/estructura/miembros/' . (int) $m['id'] . '/retirar') ?>" style="display:inline" onsubmit="return confirm('¿Retirar a esta persona de la comisión?')">
            <input type="hidden" name="_csrf" value="<?= $csrf ?>"><button class="btn btn-mini btn-peligro" type="submit">Retirar</button></form></li>
      <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <details style="margin-top:6px"><summary class="btn btn-mini">Anotar a alguien que aún no se registra</summary>
      <form class="formulario" method="post" action="<?= url('titulacion/estructura/sin-cuenta') ?>" style="margin-top:8px">
        <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="carrera" value="<?= e($clave) ?>">
        <div class="tit-campos">
          <label>Nombre (como aparecerá) <input type="text" name="nombre" maxlength="160" required></label>
          <label>Correo institucional <input type="email" name="email" maxlength="120" required placeholder="nombre@uaemex.mx"></label>
          <label>Función <select name="rol"><option value="miembro">Integrante del comité</option><option value="encargado">Encargado de la comisión</option></select></label>
        </div>
        <small class="texto-secundario">Podrá revisar en cuanto se registre y verifique ese mismo correo. Cuando ya tenga cuenta, aparecerá en los cuadros de arriba.</small>
        <div class="acciones-formulario"><button class="btn btn-mini btn-primario" type="submit">Anotar</button></div>
      </form>
    </details>
  </div>
</section>
<?php endforeach; ?>
