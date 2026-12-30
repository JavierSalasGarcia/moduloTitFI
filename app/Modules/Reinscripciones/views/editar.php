<?php
/** @var array $periodo @var array $alumno @var string $ambito @var string $ambitoNombre @var bool $esCarrera @var array $catalogo @var ?array $s @var ?array $revisor */
use App\Core\Auth;
use App\Modules\Reinscripciones\Services\Reinscripciones;
$tipo = $s['tipo'] ?? 'movimientos';
$filas = ['alta' => $s['altas'] ?? [], 'baja' => $s['bajas'] ?? []];
$notas = array_filter(array_merge($filas['alta'], $filas['baja']), static fn(array $m): bool => $m['dictamen'] !== 'pendiente' || $m['nota'] !== '');
$opciones = static function (string $elegida) use ($catalogo): string {
    $h = '<option value="">—</option>';
    foreach ($catalogo as $c) {
        $etq = $c['clave'] . ' · ' . $c['nombre'] . ($c['periodo_ideal'] !== '' ? ' (periodo ' . $c['periodo_ideal'] . ')' : '') . ($c['caracter'] === 'OPT' ? ' · optativa' : '');
        $h .= '<option value="' . e($c['clave']) . '"' . ($c['clave'] === $elegida ? ' selected' : '') . '>' . e($etq) . '</option>';
    }
    return $h;
};
?>
<?php \App\Core\Portada::desde(__DIR__ . '/_portada.php', get_defined_vars() + ['esAlumno' => true, 'nombreRevisor' => $revisor['nombre'] ?? null]); ?>
<p style="margin:0 0 10px"><a href="<?= e(url('reinscripciones')) ?>">← Movimientos de reinscripción</a></p>
<style>.rei-tabla{width:100%;border-collapse:collapse}.rei-tabla td,.rei-tabla th{padding:5px 6px;border-bottom:1px solid var(--gris-100,#eee);text-align:left}.rei-tabla select{width:100%}.rei-tabla td:last-child input{width:90px}
.rei-ua{position:relative}.rei-ua>input{width:100%;margin:0;padding-right:34px}.rei-ua>button{position:absolute;right:4px;top:3px;width:28px;height:28px;border:0;background:none;font-size:16px;line-height:1;cursor:pointer;color:var(--gris-700,#4b5563)}
.rei-ua-lista{position:absolute;z-index:30;left:0;right:0;top:100%;margin:2px 0 0;padding:4px;list-style:none;max-height:260px;overflow:auto;background:#fff;border:1px solid var(--gris-100,#ddd);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.14)}
.rei-ua-lista li{padding:8px 10px;border-radius:6px;cursor:pointer}.rei-ua-lista li small{display:block;color:var(--gris-700,#4b5563)}.rei-ua-lista li[aria-selected=true]{background:var(--verde-050,#EEF4EF)}.rei-ua-lista li[aria-disabled=true]{opacity:.55;cursor:default}
@media(max-width:600px){.rei-tabla td,.rei-tabla th{padding:5px 3px}.rei-tabla th:first-child{width:18px!important}.rei-tabla th:last-child{width:66px!important}.rei-tabla td:last-child input{width:62px;padding:8px 6px}.rei-ua-lista{right:-68px}}</style>

<?php if ($s && $s['estado'] === 'devuelta'): ?>
<section class="card" style="padding:18px;margin-bottom:18px;border-left:4px solid #d97706">
  <h3 style="margin:0 0 6px;font-size:16px">Tu solicitud volvió con observaciones</h3>
  <p style="margin:0 0 8px;white-space:pre-line"><?= e($s['observaciones']) ?></p>
  <?php if ($notas): ?><ul style="margin:0 0 8px;padding-left:18px">
    <?php foreach ($notas as $m): ?><li><strong><?= e($m['clave']) ?></strong> <?= e($m['nombre']) ?>: <?= $m['dictamen'] === 'no_procede' ? '<span style="color:#b91c1c">no procede</span>' : ($m['dictamen'] === 'procede' ? 'procede' : '') ?><?= $m['nota'] !== '' ? ' · ' . e($m['nota']) : '' ?></li><?php endforeach; ?>
  </ul><?php endif; ?>
  <p class="texto-suave" style="margin:0">Puedes modificar toda la solicitud. Esta es tu única corrección: al reenviarla, la Coordinación emitirá la decisión final.</p>
</section>
<?php endif; ?>

<form method="post" action="<?= e(url('reinscripciones/solicitud/' . $ambito)) ?>" class="card" style="padding:20px;display:grid;gap:16px">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <div>
    <h2 style="margin:0 0 4px;font-size:24px"><?= e($ambitoNombre) ?> · <?= e($periodo['clave']) ?></h2>
    <p class="texto-suave" style="margin:0">Cuenta <?= e($alumno['cuenta']) ?> · Plan <?= e($alumno['plan_version']) ?><?= $revisor ? ' · Revisa: ' . e(trim($revisor['grado'] . ' ' . $revisor['nombre'])) : '' ?></p>
    <?php if (!$revisor): ?><p class="texto-suave" style="background:#fffbeb;border:1px solid #f1e1a6;border-radius:8px;padding:8px 10px;margin:8px 0 0">Aún no hay revisor designado para esta solicitud. Puedes guardarla como borrador y enviarla cuando se designe.</p><?php endif; ?>
  </div>

  <?php if ($esCarrera): ?>
  <fieldset style="border:0;padding:0;margin:0;display:flex;gap:18px;flex-wrap:wrap">
    <legend style="font-weight:600;margin-bottom:6px">Tipo de solicitud</legend>
    <label style="font-weight:400"><input type="radio" name="tipo" value="movimientos"<?= $tipo === 'movimientos' ? ' checked' : '' ?>> Altas y bajas de unidades de aprendizaje</label>
    <label style="font-weight:400"><input type="radio" name="tipo" value="baja_temporal"<?= $tipo === 'baja_temporal' ? ' checked' : '' ?>> Baja temporal</label>
  </fieldset>
  <?php else: ?><input type="hidden" name="tipo" value="movimientos"><?php endif; ?>

  <?php foreach (['alta' => 'Alta de unidades de aprendizaje', 'baja' => 'Baja de unidades de aprendizaje'] as $t => $titulo): ?>
  <div id="bloque-<?= $t ?>">
    <h3 style="margin:0 0 6px;font-size:16px" data-titulo-<?= $t ?>><?= e($titulo) ?></h3>
    <table class="rei-tabla"><thead><tr><th style="width:28px">#</th><th>Unidad de aprendizaje</th><th style="width:110px">Grupo</th></tr></thead><tbody>
    <?php for ($i = 0; $i < Reinscripciones::MAX; $i++): $m = $filas[$t][$i] ?? null; ?>
      <tr><td><?= $i + 1 ?></td>
        <td><select data-sin-filtro data-ua name="<?= $t ?>_clave[]" aria-label="<?= e(ucfirst($t) . ' ' . ($i + 1)) ?>"><?= $opciones((string) ($m['clave'] ?? '')) ?></select></td>
        <td><input type="text" name="<?= $t ?>_grupo[]" maxlength="12" value="<?= e((string) ($m['grupo'] ?? '')) ?>" aria-label="Grupo <?= $i + 1 ?>"></td></tr>
    <?php endfor; ?>
    </tbody></table>
  </div>
  <?php endforeach; ?>

  <label><span id="etq-motivo">Comentario para la Coordinación (opcional)</span>
    <textarea name="motivo" rows="3" maxlength="600"><?= e((string) ($s['motivo'] ?? '')) ?></textarea></label>

  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
    <button class="btn" type="submit" name="accion" value="guardar">Guardar borrador</button>
    <button class="btn btn-primario" type="submit" name="accion" value="enviar"><?= ($s['estado'] ?? '') === 'devuelta' ? 'Reenviar para decisión final' : 'Enviar a revisión' ?></button>
    <small class="texto-suave">Al enviarla ya no podrás modificarla, salvo que te la devuelvan con observaciones.</small>
  </div>
</form>

<?php if ($s && $s['estado'] === 'borrador'): ?>
<form method="post" action="<?= e(url('reinscripciones/solicitudes/' . (int) $s['id'] . '/descartar')) ?>" style="margin-top:10px">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <button class="btn btn-mini" type="submit">Descartar borrador</button>
</form>
<?php endif; ?>

<script>
/* Autocompletado de unidades de aprendizaje: un solo cuadro por renglón. La lista original queda oculta y es la que se envía;
   sin JavaScript se usa tal cual. Busca por clave o nombre, en cualquier orden y sin acentos. */
(function () {
  var selects = Array.prototype.slice.call(document.querySelectorAll('select[data-ua]'));
  var normal = function (t) { return t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
  selects.forEach(function (sel, n) {
    var caja = document.createElement('div'), campo = document.createElement('input'), quitar = document.createElement('button'), lista = document.createElement('ul');
    var visibles = [], activo = -1;
    caja.className = 'rei-ua';
    campo.type = 'text'; campo.autocomplete = 'off'; campo.spellcheck = false; campo.placeholder = 'Escribe la clave o el nombre';
    campo.setAttribute('role', 'combobox'); campo.setAttribute('aria-autocomplete', 'list'); campo.setAttribute('aria-expanded', 'false');
    campo.setAttribute('aria-label', sel.getAttribute('aria-label') + ': unidad de aprendizaje');
    lista.id = 'rei-ua-' + n; lista.className = 'rei-ua-lista'; lista.hidden = true; lista.setAttribute('role', 'listbox');
    campo.setAttribute('aria-controls', lista.id);
    quitar.type = 'button'; quitar.textContent = '×'; quitar.setAttribute('aria-label', 'Quitar ' + sel.getAttribute('aria-label').toLowerCase());
    sel.hidden = true; sel.after(caja); caja.append(campo, quitar, lista);

    function texto() { return sel.value ? sel.selectedOptions[0].text : ''; }
    function pintar() { campo.value = texto(); campo.title = campo.value; campo.setCustomValidity(''); quitar.hidden = !sel.value; }
    function cerrar() { lista.hidden = true; activo = -1; campo.setAttribute('aria-expanded', 'false'); campo.removeAttribute('aria-activedescendant'); }
    function marcar(i) {
      activo = i;
      Array.prototype.forEach.call(lista.children, function (li, j) { li.setAttribute('aria-selected', String(j === i)); });
      if (i >= 0) { campo.setAttribute('aria-activedescendant', lista.children[i].id); lista.children[i].scrollIntoView({ block: 'nearest' }); }
      else campo.removeAttribute('aria-activedescendant');
    }
    function usada(clave) { return selects.some(function (o) { return o !== sel && o.value === clave && !o.closest('[hidden]:not(select)'); }); }
    function coincidencias(t) {
      var partes = normal(t).split(/\s+/).filter(Boolean);
      return Array.prototype.filter.call(sel.options, function (o) {
        var x = normal(o.text);
        return o.value && partes.every(function (p) { return x.indexOf(p) >= 0; });
      });
    }
    function abrir() {
      visibles = coincidencias(campo.value === texto() ? '' : campo.value);
      lista.replaceChildren();
      visibles.forEach(function (o, i) {
        var li = document.createElement('li'), ocupada = usada(o.value);
        li.id = lista.id + '-' + i; li.setAttribute('role', 'option'); li.textContent = o.text;
        if (ocupada) { var s = document.createElement('small'); s.textContent = 'Ya está en tu solicitud'; li.append(s); li.setAttribute('aria-disabled', 'true'); }
        li.addEventListener('click', function () { if (!ocupada) elegir(o.value, true); });
        lista.append(li);
      });
      if (!visibles.length) {
        var vacio = document.createElement('li'); vacio.textContent = 'Ninguna unidad de tu plan coincide'; vacio.setAttribute('aria-disabled', 'true'); lista.append(vacio);
      }
      lista.hidden = false; campo.setAttribute('aria-expanded', 'true');
      marcar(campo.value && campo.value !== texto() ? visibles.findIndex(function (o) { return !usada(o.value); }) : -1);
    }
    function elegir(clave, avanzar) {
      sel.value = clave; sel.dispatchEvent(new Event('change', { bubbles: true })); pintar(); cerrar();
      campo.dispatchEvent(new Event('input', { bubbles: true })); cerrar();
      if (avanzar) sel.closest('tr').querySelector('td:last-child input').focus();
    }
    campo.addEventListener('focus', function () { campo.select(); abrir(); });
    campo.addEventListener('click', function () { if (lista.hidden) abrir(); });
    campo.addEventListener('input', function (e) {
      if (!e.isTrusted) return;
      campo.setCustomValidity('');
      if (!campo.value.trim() && sel.value) { sel.value = ''; sel.dispatchEvent(new Event('change', { bubbles: true })); quitar.hidden = true; }
      abrir();
    });
    campo.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (lista.hidden) { abrir(); return; }
        if (!visibles.length) return;
        var paso = e.key === 'ArrowDown' ? 1 : -1, i = activo;
        do { i += paso; } while (visibles[i] && usada(visibles[i].value));
        if (visibles[i]) marcar(i);
      } else if (e.key === 'Enter') {
        e.preventDefault();   // aquí Entrar elige; nunca envía la solicitud
        if (!lista.hidden && activo >= 0) elegir(visibles[activo].value, true);
      } else if (e.key === 'Escape' && !lista.hidden) { e.preventDefault(); pintar(); cerrar(); }
    });
    lista.addEventListener('mousedown', function (e) { e.preventDefault(); });
    campo.addEventListener('blur', function () {
      cerrar();
      if (campo.value === texto()) return;
      if (!campo.value.trim()) { pintar(); return; }
      var c = coincidencias(campo.value).filter(function (o) { return !usada(o.value); });
      var exacta = c.filter(function (o) { return normal(o.value) === normal(campo.value.trim()); });
      if (exacta.length === 1 || c.length === 1) { elegir((exacta[0] || c[0]).value, false); return; }
      // Un texto sin elegir no se pierde en silencio ni se envía como si fuera la unidad anterior.
      sel.value = ''; quitar.hidden = true;
      campo.setCustomValidity('Elige una unidad de aprendizaje de la lista o deja el renglón vacío.');
    });
    quitar.addEventListener('click', function () { elegir('', false); sel.closest('tr').querySelector('td:last-child input').value = ''; campo.focus(); });
    window.addEventListener('pageshow', pintar);
    pintar();
  });
})();

(function () {
  var radios = document.querySelectorAll('input[name=tipo][type=radio]');
  function aplicar() {
    var r = document.querySelector('input[name=tipo]:checked'), baja = r && r.value === 'baja_temporal';
    document.getElementById('bloque-alta').hidden = baja;
    // Lo oculto no debe impedir el envío por un texto a medias.
    document.querySelectorAll('#bloque-alta .rei-ua > input').forEach(function (n) { n.disabled = baja; });
    document.querySelector('[data-titulo-baja]').textContent = baja ? 'Unidades de aprendizaje que dejarás (opcional)' : 'Baja de unidades de aprendizaje';
    document.getElementById('etq-motivo').textContent = baja ? 'Motivo de la baja temporal (obligatorio)' : 'Comentario para la Coordinación (opcional)';
  }
  radios.forEach(function (r) { r.addEventListener('change', aplicar); });
  if (radios.length) aplicar();
})();
</script>
