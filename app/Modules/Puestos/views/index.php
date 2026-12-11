<?php
use App\Core\Auth;

$base = 'ajustes/puestos';
$csrf = e(Auth::csrfToken());
?>
<p class="texto-secundario">
  Aquí se registra quién ocupa cada puesto. Cada persona entra con su propia cuenta; cuando cambia el titular de una
  dependencia basta con asignar a la persona nueva y el nombramiento anterior se cierra con su historial. El correo del puesto
  es solo de contacto: no sirve para iniciar sesión.
</p>
<p class="texto-secundario">
  El puesto vigente define los accesos de la persona: quien es titular de una dependencia entra con los accesos de titular de esa
  dependencia, y un asistente con los de personal operativo. El nombramiento sustituye el rol de titular u operativo que la
  cuenta tuviera en otra dependencia, pero conserva el de profesor. Al relevar o terminar, el cambio es inmediato.
</p>

<table class="tabla" data-no-tools>
  <thead>
    <tr><th>Dependencia</th><th>Quién ocupa el puesto hoy</th><th>Correo del puesto</th><th>Acciones</th></tr>
  </thead>
  <tbody>
  <?php foreach ($deptos as $d): $did = (int) $d['id']; ?>
    <tr>
      <td data-label="Dependencia"><strong><?= e($d['nombre']) ?></strong>
        <?php if (!empty($historial[$did])): ?><br><small class="texto-secundario"><?= (int) $historial[$did] ?> nombramiento(s) anteriores</small><?php endif; ?>
      </td>
      <td data-label="Quién ocupa el puesto hoy">
        <?php if (empty($vigentes[$did])): ?>
          <span class="texto-secundario">Sin registrar</span>
        <?php else: foreach ($vigentes[$did] as $v): ?>
          <div>
            <strong><?= e($cargos[$v['cargo']] ?? $v['cargo']) ?>:</strong> <?= e($v['nombre']) ?>
            <small class="texto-secundario">(<?= e($v['email']) ?> · desde <?= e($v['fecha_inicio']) ?>)</small>
            <form method="post" action="<?= url($base . '/' . (int) $v['id'] . '/terminar') ?>" style="display:inline" onsubmit="return confirm('¿Terminar este nombramiento? Se conserva en el historial.')">
              <input type="hidden" name="_csrf" value="<?= $csrf ?>">
              <button class="btn btn-mini" type="submit">Terminar</button>
            </form>
          </div>
        <?php endforeach; endif; ?>
        <?php if (!empty($marcadas[$did])): ?>
          <details style="margin-top:6px"><summary class="texto-secundario">Marcadas como titular o asistente en Usuarios (<?= count($marcadas[$did]) ?>)</summary>
            <?php foreach ($marcadas[$did] as $m): ?>
              <div class="texto-secundario"><?= e($m['nombre']) ?> · <?= e($m['email']) ?> · <?= e($m['cargo']) ?></div>
            <?php endforeach; ?>
          </details>
        <?php endif; ?>
      </td>
      <td data-label="Correo del puesto">
        <form method="post" action="<?= url($base . '/correo/' . $did) ?>" class="formulario" style="display:flex;gap:6px;align-items:center">
          <input type="hidden" name="_csrf" value="<?= $csrf ?>">
          <input type="email" name="correo_puesto" value="<?= e((string) ($d['correo_puesto'] ?? '')) ?>" maxlength="120" placeholder="coordinacion@uaemex.mx" aria-label="Correo del puesto de <?= e($d['nombre']) ?>">
          <button class="btn btn-mini" type="submit">Guardar</button>
        </form>
      </td>
      <td data-label="Acciones">
        <details>
          <summary class="btn btn-mini">Asignar o relevar</summary>
          <form method="post" action="<?= url($base . '/asignar') ?>" class="formulario" style="margin-top:8px;min-width:260px">
            <input type="hidden" name="_csrf" value="<?= $csrf ?>">
            <input type="hidden" name="departamento_id" value="<?= $did ?>">
            <label>Puesto
              <select name="cargo" data-sin-filtro required>
                <?php foreach ($cargos as $clave => $nombre): ?><option value="<?= e($clave) ?>"><?= e($nombre) ?></option><?php endforeach; ?>
              </select>
            </label>
            <div>
              <span>Persona</span>
              <?php
              $campo = 'usuario_id'; $url = url($base . '/personas'); $seleccion = []; $id = 'persona-' . $did; $max = 1; $libre = false; $valor = 'id';
              $placeholder = 'Escribe el nombre o correo…'; $etiqueta = 'Persona que ocupa el puesto';
              include dirname(__DIR__, 3) . '/Views/selector_personas.php';
              ?>
            </div>
            <label>Desde
              <input type="date" name="fecha_inicio" value="<?= e(date('Y-m-d')) ?>" required>
            </label>
            <small class="texto-secundario">En titular, jefatura, coordinación, encargo y secretaría hay una sola persona a la vez: la anterior termina el día anterior.</small>
            <button class="btn btn-primario" type="submit">Guardar</button>
          </form>
        </details>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
