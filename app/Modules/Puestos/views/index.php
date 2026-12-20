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
        <?php foreach ($pendientes[$did] ?? [] as $p): ?>
          <div>
            <strong><?= e($cargos[$p['cargo']] ?? $p['cargo']) ?>:</strong> <span class="texto-secundario">a la espera de que <?= e($p['correo']) ?> se registre (desde <?= e($p['fecha_inicio']) ?>)</span>
            <form method="post" action="<?= url($base . '/pendiente/' . (int) $p['id'] . '/retirar') ?>" style="display:inline" onsubmit="return confirm('¿Retirar esta anotación?')">
              <input type="hidden" name="_csrf" value="<?= $csrf ?>">
              <button class="btn btn-mini" type="submit">Retirar</button>
            </form>
          </div>
        <?php endforeach; ?>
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
          <form method="post" action="<?= url($base . '/asignar') ?>" class="formulario" style="margin-top:8px;min-width:min(260px,100%)">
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
            <div class="relevo-previa" data-depto="<?= $did ?>" data-url="<?= e(url($base . '/previa')) ?>" hidden></div>
            <small class="texto-secundario">En titular, jefatura, coordinación, encargo y secretaría hay una sola persona a la vez: la anterior termina el día anterior.</small>
            <button class="btn btn-primario" type="submit">Guardar</button>
          </form>
          <form method="post" action="<?= url($base . '/pendiente') ?>" class="formulario" style="margin-top:10px;min-width:min(260px,100%)">
            <input type="hidden" name="_csrf" value="<?= $csrf ?>">
            <input type="hidden" name="departamento_id" value="<?= $did ?>">
            <strong>Si aún no tiene cuenta</strong>
            <label>Puesto
              <select name="cargo" data-sin-filtro required>
                <?php foreach ($cargos as $clave => $nombre): ?><option value="<?= e($clave) ?>"><?= e($nombre) ?></option><?php endforeach; ?>
              </select>
            </label>
            <label>Correo institucional
              <input type="email" name="correo" maxlength="160" placeholder="nombre@uaemex.mx" required>
            </label>
            <label>Desde
              <input type="date" name="fecha_inicio" value="<?= e(date('Y-m-d')) ?>" required>
            </label>
            <small class="texto-secundario">Se liga cuando la persona se registre y verifique ese correo; nunca por nombre.</small>
            <button class="btn" type="submit">Anotar</button>
          </form>
        </details>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<script>
// Vista previa del relevo: al elegir un puesto de una sola persona se muestra quién sale y qué deja pendiente.
document.querySelectorAll('.relevo-previa').forEach(function (caja) {
  var form = caja.closest('form'), select = form.querySelector('select[name=cargo]');
  function limpio(t) { var s = document.createElement('span'); s.textContent = t; return s.innerHTML; }
  function pintar() {
    fetch(caja.dataset.url + '?departamento_id=' + encodeURIComponent(caja.dataset.depto) + '&cargo=' + encodeURIComponent(select.value), {credentials: 'same-origin'})
      .then(function (r) { return r.json(); }).then(function (d) {
        var h = '';
        (d.salen || []).forEach(function (p) {
          h += '<p><strong>' + limpio(p.nombre) + '</strong> deja el puesto y pierde sus accesos de la dependencia ese día.</p>';
          var lista = d.pendientes[p.id] || [];
          lista.forEach(function (x) {
            if (x.mover) {
              h += '<label><input type="checkbox" name="traspasar[]" value="' + limpio(x.clave) + '"' + (x.n > 0 ? ' checked' : ' disabled') + '> Pasar al nuevo titular: ' + limpio(x.etiqueta) + ' (' + x.n + ')</label>';
            } else if (x.n > 0) {
              h += '<p class="texto-secundario">' + limpio(x.etiqueta) + ': ' + x.n + '.</p>';
            }
          });
        });
        caja.innerHTML = h; caja.hidden = !h;
      }).catch(function () { caja.hidden = true; });
  }
  select.addEventListener('change', pintar);
  var det = form.closest('details');
  if (det) { det.addEventListener('toggle', function () { if (det.open) { pintar(); } }); } else { pintar(); }
});
</script>
