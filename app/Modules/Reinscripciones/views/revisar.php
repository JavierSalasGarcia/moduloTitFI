<?php
/** @var array $s @var array $catalogo @var bool $gsListo */
use App\Core\Auth;
use App\Modules\Reinscripciones\Services\Formato;
$id = (int) $s['id'];
$efirmaOk = \App\Core\FirmaElectronica::autorizada();
$puedeDevolver = $s['estado'] === 'enviada' && (int) $s['devuelta'] === 0;
$bt = $s['tipo'] === 'baja_temporal';
?>
<?php \App\Core\Portada::desde(__DIR__ . '/_portada.php', get_defined_vars() + ['esRevisor' => true]); ?>
<p style="margin:0 0 10px"><a href="<?= e(url('reinscripciones/revision')) ?>">← Bandeja</a></p>
<style>.rei-tabla{width:100%;border-collapse:collapse}.rei-tabla td,.rei-tabla th{padding:6px;border-bottom:1px solid var(--gris-100,#eee);text-align:left;vertical-align:top}.rei-tabla input[type=text]{width:100%;min-width:160px}.rei-dic{display:flex;flex-wrap:wrap;gap:4px 10px;white-space:nowrap}.rei-dic label{font-weight:400;margin:0}</style>

<form id="form-rev" method="post" action="<?= e(url('reinscripciones/revision/' . $id . '/devolver')) ?>">
<input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
<section class="card" style="padding:20px;margin-bottom:18px">
  <h2 style="margin:0 0 4px;font-size:24px"><?= e(Formato::titulo($s)) ?> · <?= e($s['ambito_nombre']) ?></h2>
  <p class="texto-suave" style="margin:0 0 10px"><?= e($s['alumno']) ?> · Cuenta <?= e($s['cuenta']) ?> · Plan <?= e($s['plan_version']) ?> · <?= $s['estado'] === 'reenviada' ? '<strong>Reenviada tras tus observaciones: corresponde la decisión final</strong>' : 'Primera revisión' ?></p>
  <?php if ($s['motivo'] !== ''): ?><p style="margin:0 0 10px"><strong><?= $bt ? 'Motivo de la baja temporal' : 'Comentario del alumno' ?>:</strong> <?= e($s['motivo']) ?></p><?php endif; ?>
  <?php if ($s['estado'] === 'reenviada' && $s['observaciones'] !== ''): ?><p class="texto-suave" style="margin:0 0 10px;white-space:pre-line"><strong>Tus observaciones anteriores:</strong> <?= e($s['observaciones']) ?></p><?php endif; ?>

  <?php if ($bt): ?>
    <fieldset style="border:1px solid var(--gris-100,#dfe6e0);border-radius:8px;padding:10px 12px;margin:0 0 10px">
      <legend style="font-weight:600">¿Procede la baja temporal?</legend>
      <div class="rei-dic"><label><input type="radio" name="global" value="procede"> Procede</label><label><input type="radio" name="global" value="no_procede"> No procede</label></div>
    </fieldset>
  <?php else: ?>
    <div style="display:flex;gap:8px;margin:0 0 6px"><button class="btn btn-mini" type="button" data-todos="procede">Todos proceden</button><button class="btn btn-mini" type="button" data-todos="no_procede">Ninguno procede</button></div>
  <?php endif; ?>

  <?php foreach (['altas' => $bt ? null : 'Altas', 'bajas' => $bt ? 'Unidades de aprendizaje de la baja temporal' : 'Bajas'] as $k => $titulo): if ($titulo === null) continue; ?>
    <h3 style="margin:12px 0 6px;font-size:16px"><?= e($titulo) ?></h3>
    <?php if (!$s[$k]): ?><p class="texto-suave" style="margin:0">Ninguna.</p><?php else: ?>
    <table class="rei-tabla"><thead><tr><th>Unidad de aprendizaje</th><th>Grupo</th><?php if (!$bt): ?><th>Dictamen</th><?php endif; ?><th>Nota para el alumno</th></tr></thead><tbody>
    <?php foreach ($s[$k] as $m): $c = $catalogo[$m['clave']] ?? null; $mid = (int) $m['id']; ?>
      <tr>
        <td><strong><?= e($m['clave']) ?></strong> <?= e($m['nombre']) ?><?php if ($c): ?><br><small class="texto-suave"><?= $c['periodo_ideal'] !== '' ? 'Periodo ideal ' . e($c['periodo_ideal']) : '' ?><?= $c['caracter'] !== '' ? ' · ' . e($c['caracter']) : '' ?><?= $c['seriacion'] !== '' ? ' · Seriada con ' . e($c['seriacion']) : '' ?></small><?php endif; ?></td>
        <td><?= e($m['grupo']) ?></td>
        <?php if (!$bt): ?><td><div class="rei-dic">
          <label><input type="radio" name="mov[<?= $mid ?>][dictamen]" value="procede"<?= $m['dictamen'] === 'procede' ? ' checked' : '' ?>> Procede</label>
          <label><input type="radio" name="mov[<?= $mid ?>][dictamen]" value="no_procede"<?= $m['dictamen'] === 'no_procede' ? ' checked' : '' ?>> No procede</label></div></td><?php endif; ?>
        <td><input type="text" name="mov[<?= $mid ?>][nota]" maxlength="255" value="<?= e($m['nota']) ?>" aria-label="Nota sobre <?= e($m['clave']) ?>"></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
  <?php endforeach; ?>

  <?php if ($semana): ?><div id="rei-semana" style="margin-top:18px"><?php include __DIR__ . '/_semana.php'; ?></div><?php endif; ?>
  <?php if ($recomendacion): ?><div id="rei-sugeridas" style="margin-top:18px"><?php include __DIR__ . '/_recomendacion.php'; ?></div><?php endif; ?>

  <label style="display:block;margin-top:14px">Observaciones (aparecen en el formato<?= $puedeDevolver ? ' y, si la devuelves, el alumno las verá para corregir' : '' ?>)
    <textarea name="observaciones" rows="3" maxlength="1000"></textarea></label>

  <?php if ($puedeDevolver): ?>
  <div style="margin-top:10px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
    <button class="btn" type="submit">Devolver al alumno con observaciones</button>
    <small class="texto-suave">Solo se puede devolver una vez por semestre; el alumno podrá modificar toda su solicitud y reenviarla para tu decisión final.</small>
  </div>
  <?php endif; ?>
</section>
</form>

<section class="card" style="padding:20px;margin-bottom:18px">
  <h3 style="margin:0 0 8px;font-size:16px">Decisión final y firma</h3>
  <p class="texto-suave" style="margin:0 0 10px">Si al menos un movimiento procede, firma para autorizar: se genera el formato con consecutivo, tu firma con trama de seguridad y el QR para Servicios Escolares. Si ninguno procede, la solicitud queda como no autorizada y no se pide firma.</p>
  <div role="radiogroup" aria-label="Tipo de firma" style="display:grid;gap:8px;max-width:620px;margin-bottom:12px">
    <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;font-weight:400">
      <input type="radio" name="tipo-firma" value="efirma" disabled style="margin-top:4px"><span><strong>Firma electrónica (e.firma del SAT)</strong> <span class="chip"><?= $efirmaOk ? 'Próximamente en este formato' : 'Aún no autorizada' ?></span><br><small class="texto-suave"><?= $efirmaOk ? 'Por ahora este formato se firma con garabato.' : e(\App\Core\FirmaElectronica::AVISO) ?></small></span></label>
    <label style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;padding:10px 12px;font-weight:400">
      <input type="radio" name="tipo-firma" value="autografa" checked style="margin-top:4px"><span><strong>Firma autógrafa (garabato)</strong><br><small class="texto-suave">Se estampa en las dos mitades del formato con una trama antialteración y queda fundida en la imagen del PDF.</small></span></label>
  </div>
  <?php if (!$gsListo): ?><p class="texto-suave" style="background:#fef2f2;border:1px solid #f3c1c1;border-radius:8px;padding:10px 12px">Este servidor no tiene Ghostscript, necesario para quemar la firma en el formato.</p><?php endif; ?>
  <div style="max-width:640px">
    <label style="font-weight:600;display:block;margin:0 0 4px">Dibuja tu firma aquí (dedo, lápiz o ratón)</label>
    <canvas id="pad-firma" style="width:100%;height:170px;border:2px dashed var(--gris-300,#cbd5e1);border-radius:10px;background:#fff;display:block"></canvas>
    <div style="display:flex;gap:8px;margin-top:8px"><button class="btn btn-mini" type="button" id="pad-borrar">Borrar</button>
      <button class="btn btn-mini" type="button" id="btn-celular">Capturarla con mi celular (QR)</button></div>
  </div>
  <div style="margin-top:14px"><button class="btn btn-primario" type="button" id="btn-decidir">Registrar decisión final</button>
    <span id="dec-estado" role="status" aria-live="polite" class="texto-suave" style="margin-left:8px"></span></div>
</section>

<script src="<?= e(url('assets/js/oficios-trazo.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-trazo.js'))) ?>"></script>
<script>
(function () {
  var form = document.getElementById('form-rev'), pad = OficioTrazo.montar(document.getElementById('pad-firma'), {});
  var est = document.getElementById('dec-estado'), btn = document.getElementById('btn-decidir');
  var url = <?= json_js(url('reinscripciones/revision/' . $id . '/resolver')) ?>, bt = <?= $bt ? 'true' : 'false' ?>;
  function msg(t, error) { est.textContent = t; est.style.color = error ? '#b91c1c' : ''; }
  document.getElementById('pad-borrar').addEventListener('click', function () { pad.limpiar(); });
  OficioTrazo.celular({ boton: document.getElementById('btn-celular'), pad: pad, csrf: <?= json_js(\App\Core\Auth::csrfToken()) ?> });
  document.querySelectorAll('[data-todos]').forEach(function (b) {
    b.addEventListener('click', function () {
      var v = this.dataset.todos;
      form.querySelectorAll('input[type=radio][name^="mov["][value="' + v + '"]').forEach(function (r) { r.checked = true; });
      form.dispatchEvent(new Event('change'));
    });
  });
  // La semana cambia con lo que se marca: lo que no procede deja de contar.
  var caja = document.getElementById('rei-semana'), guia = document.getElementById('rei-sugeridas'), turno = 0;
  if (caja || guia) form.addEventListener('change', function (e) {
    if (e.target !== form && e.target.type !== 'radio') return;
    var mio = ++turno;
    [caja, guia].forEach(function (c) { if (c) c.setAttribute('aria-busy', 'true'); });
    fetch(<?= json_js(url('reinscripciones/revision/' . $id . '/semana')) ?>, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(new FormData(form)) })
      .then(function (r) { return r.json(); })
      .then(function (d) { if (mio !== turno) return; if (!d.ok) throw new Error(d.error); if (caja) { caja.innerHTML = d.html; caja.removeAttribute('aria-busy'); } if (guia) { guia.innerHTML = d.sugeridas; guia.removeAttribute('aria-busy'); } })
      .catch(function (x) { if (mio !== turno) return; [caja, guia].forEach(function (c) { if (c) c.removeAttribute('aria-busy'); }); if (caja) caja.textContent = (x && x.message) || 'No se pudo comprobar el horario. Recarga la página.'; });
  });
  btn.addEventListener('click', function () {
    var datos = new URLSearchParams(new FormData(form));
    var procede = bt ? !!form.querySelector('input[name=global][value=procede]:checked') : !!form.querySelector('input[name^="mov["][value=procede]:checked');
    if (procede) {
      if (pad.vacio()) { msg('Dibuja tu firma para autorizar.', true); return; }
      if (caja && caja.querySelector('[data-detiene]') && !confirm('Lo que marcaste deja un traslape mayor al permitido en su carrera. ¿Autorizar de todos modos?')) return;
      datos.set('trazo_png', pad.png());
    } else if (!confirm('Ningún movimiento procede: la solicitud quedará como no autorizada y sin formato. ¿Continuar?')) {
      return;
    }
    btn.disabled = true; msg(procede ? 'Generando el formato con tu firma y la trama (puede tardar unos segundos)…' : 'Registrando…');
    fetch(url, { method: 'POST', credentials: 'same-origin', body: datos, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } })
      .then(function (r) { return r.json().then(function (d) { if (!r.ok || !d.ok) throw new Error(d.error || 'No se pudo completar.'); return d; }); })
      .then(function (d) { msg('Decisión registrada.'); setTimeout(function () { location.href = d.url; }, 700); })
      .catch(function (e) { btn.disabled = false; msg(e.message, true); });
  });
})();
</script>
