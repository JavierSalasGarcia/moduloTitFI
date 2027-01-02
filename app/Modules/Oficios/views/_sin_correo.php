<?php
/**
 * Personas sin correo, una vez cada una con todos sus oficios. Con JavaScript se guarda sin salir de la página, para no perder la firma dibujada.
 * @var array<string,array{clave:string,nombre:string,oficios:array<int,array>}> $personas @var bool $firmado ya firmados: se les envía de una vez
 */
$csrfSc = '<input type="hidden" name="_csrf" value="' . e(\App\Core\Auth::csrfToken()) . '">';
?>
<ul class="sin-correo" style="list-style:none;margin:0;padding:0;display:grid;gap:12px">
<?php foreach ($personas as $p): $ocultos = $csrfSc . '<input type="hidden" name="clave" value="' . e($p['clave']) . '">' . implode('', array_map(static fn($i): string => '<input type="hidden" name="ids[]" value="' . (int) $i . '">', array_keys($p['oficios']))); ?>
  <li style="border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:12px">
    <strong><?= e($p['nombre']) ?></strong><br>
    <small class="texto-suave"><?php foreach (array_values($p['oficios']) as $i => $o): ?><?= $i ? ' · ' : '' ?><a href="<?= e(url('oficios/subdireccion/' . (int) $o['id'] . '/pdf')) ?>" target="_blank" rel="noopener"><?= $firmado ? 'Descargar ' : '' ?><?= e((string) $o['numero_texto']) ?></a><?php endforeach; ?></small>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-top:8px">
      <form method="post" action="<?= e(url('oficios/subdireccion/entregas')) ?>" class="sc-form" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin:0"><?= $ocultos ?><input type="hidden" name="accion" value="correo">
        <label style="margin:0">Correo<input type="email" name="correo" required maxlength="190" autocomplete="off" aria-label="Correo de <?= e($p['nombre']) ?>" style="min-width:240px"></label>
        <button class="btn btn-primario" type="submit"><?= $firmado ? 'Guardar y enviar' : 'Guardar' ?></button></form>
      <?php if ($firmado): ?><form method="post" action="<?= e(url('oficios/subdireccion/entregas')) ?>" class="sc-form" style="margin:0"><?= $ocultos ?><input type="hidden" name="accion" value="otro_medio"><button class="btn" type="submit">Ya lo entregué por otro medio</button></form><?php endif; ?>
    </div>
    <p class="sc-estado" role="status" aria-live="polite" style="margin:6px 0 0" hidden></p>
  </li>
<?php endforeach; ?>
</ul>
<script>
document.querySelectorAll('.sc-form').forEach(function (f) {
  f.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var li = f.closest('li'), est = li.querySelector('.sc-estado'), botones = li.querySelectorAll('button'), d = new URLSearchParams(new FormData(f));
    d.set('json', '1');
    botones.forEach(function (b) { b.disabled = true; }); est.hidden = false; est.style.color = ''; est.textContent = 'Guardando…';
    fetch(f.action, { method: 'POST', credentials: 'same-origin', body: d }).then(function (r) { return r.json(); }).then(function (r) {
      est.textContent = r.mensaje; est.style.color = r.ok ? '#166534' : '#b91c1c';
      if (r.ok) li.querySelectorAll('form').forEach(function (x) { x.hidden = true; x.style.display = 'none'; }); else botones.forEach(function (b) { b.disabled = false; });
    }).catch(function () { est.textContent = 'No se pudo guardar. Revisa tu conexión y vuelve a intentarlo.'; est.style.color = '#b91c1c'; botones.forEach(function (b) { b.disabled = false; }); });
  });
});
</script>
