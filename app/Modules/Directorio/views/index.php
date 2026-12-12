<?php
/** @var array $porArea @var string $q @var array $titulares @var array $funciones @var bool $esAdmin @var array $pendientes @var array $accesos @var array $catalogo @var array $porRol */
use App\Core\Auth;
?>
<style>
  .dir-area{margin:0 0 18px}
  .dir-lista{margin:0;padding:0;list-style:none;border:1px solid var(--gris-200,#e2e8f0);border-radius:10px;background:#fff}
  .dir-fila{padding:8px 14px;border-top:1px solid var(--gris-200,#e2e8f0)}
  .dir-fila:first-child{border-top:0}
  .dir-cab{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1.2fr) auto;gap:4px 14px;align-items:baseline}
  .dir-nombre{font-weight:600;color:inherit;text-decoration:none}
  .dir-nombre:hover{text-decoration:underline}
  .dir-titular{font-size:14px}
  .dir-titular small{color:#64748b}
  .dir-persona{display:block}
  .dir-sinverif,.dir-sinverif small,.dir-gris,.dir-gris small{color:#9ca3af}
  .dir-fn[open]{grid-column:1/-1}
  .dir-fn summary,.dir-mod summary{cursor:pointer;font-size:12px;color:#64748b;list-style:none;white-space:nowrap}
  .dir-fn summary::-webkit-details-marker,.dir-mod summary::-webkit-details-marker{display:none}
  .dir-fn summary:before,.dir-mod summary:before{content:'▸ '}
  .dir-fn[open] summary:before,.dir-mod[open] summary:before{content:'▾ '}
  .dir-fn ol{margin:6px 0 4px 18px;padding:0;font-size:13px;color:#475569}
  .dir-mod{display:inline-block;margin-left:8px;vertical-align:baseline}
  .dir-mod[open]{display:block;margin:4px 0 6px;padding:8px 10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px}
  .dir-combo{max-height:230px;overflow:auto;margin:6px 0;padding:4px 6px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;columns:2 220px}
  .dir-op{display:block;break-inside:avoid;font-size:13px;padding:2px 0;cursor:pointer}
  .dir-inh{color:#64748b;cursor:default}
  .dir-inh em{font-size:11px}
  .dir-estado{display:block;font-size:12px}
  .dir-estado.err{color:#b91c1c}
  .dir-chip{display:inline-block;margin:2px 4px 0 0;padding:1px 8px;border-radius:999px;background:#eef2f7;color:#334155;font-size:12px}
  @media (max-width:700px){.dir-cab{grid-template-columns:1fr}}
</style>
<div class="barra-acciones">
  <p class="texto-suave">Titulares de cada área de la Facultad. Las funciones están en el control «Funciones» de cada renglón.<?= $esAdmin ? ' Con «Módulos» se habilitan o retiran accesos a cada titular.' : '' ?></p>
  <form method="get" action="<?= url('directorio') ?>" class="buscador">
    <?= icono('buscar', 16) ?>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar área, persona o necesidad…"><button class="btn" type="submit">Buscar</button>
  </form>
</div>

<?php if (!$porArea): ?>
  <div class="tarjeta"><p class="texto-suave">Ningún departamento coincide con «<?= e($q) ?>».</p></div>
<?php endif; ?>

<?php foreach ($porArea as $area => $deptos): ?>
  <section class="dir-area">
    <h2 class="titulo-area"><?= e($area) ?></h2>
    <ul class="dir-lista">
      <?php foreach ($deptos as $d):
        $ts = $titulares[(int) $d['id']] ?? [];
        $fs = $funciones[(int) $d['id']] ?? [];
        $pend = $pendientes[(int) $d['id']] ?? [];
        $colegiado = str_starts_with((string) $d['nombre'], 'Consejo ');
      ?>
        <li class="dir-fila">
          <div class="dir-cab">
            <a class="dir-nombre" href="<?= url('directorio/' . $d['id']) ?>"><?= e($d['nombre']) ?></a>
            <span class="dir-titular">
              <?php if ($colegiado): ?><span class="dir-gris">Órgano colegiado</span>
              <?php else: foreach ($ts as $t):
                $sin = !empty($t['sin_verificar']); $ac = $accesos[(int) $t['uid']] ?? []; ?>
                <span class="dir-persona">
                  <span class="<?= $sin ? 'dir-sinverif' : '' ?>"<?= $sin ? ' title="Aún no verifica su correo"' : '' ?>><?= e($t['nombre']) ?> <small><?= e($t['email']) ?></small></span>
                  <?php if ($esAdmin): ?>
                    <?php $rol = $porRol[(int) $t['uid']] ?? []; $act = array_values(array_unique(array_merge(array_intersect($ac, array_keys($catalogo)), array_intersect($rol, array_keys($catalogo))))); ?>
                    <details class="dir-mod" data-uid="<?= (int) $t['uid'] ?>" data-depto="<?= (int) $d['id'] ?>"><summary>Módulos (<span class="dir-n"><?= count($act) ?></span>)</summary>
                      <div class="dir-combo" role="group" aria-label="Módulos y funciones de <?= e($t['nombre']) ?>">
                        <?php foreach ($catalogo as $k => $n): ?>
                          <?php $inh = in_array($k, $rol, true); ?>
                          <label class="dir-op<?= $inh ? ' dir-inh' : '' ?>"<?= $inh ? ' title="Inherente a su rol: no se modifica"' : '' ?>><input type="checkbox" value="<?= e($k) ?>" <?= in_array($k, $act, true) ? 'checked' : '' ?> <?= $inh ? 'disabled' : '' ?>> <?= e($n) ?><?= $inh ? ' <em>· por su rol</em>' : '' ?></label>
                        <?php endforeach; ?>
                      </div>
                      <small class="dir-estado texto-suave" role="status" aria-live="polite">Marca para habilitar y desmarca para retirar; el cambio se guarda al instante (vigencia: 1 año). Los módulos «por su rol» son inherentes a sus funciones y no se modifican.</small>
                    </details>
                  <?php endif; ?>
                </span>
              <?php endforeach;
                if ($esAdmin) { foreach ($pend as $correo): ?>
                <span class="dir-persona dir-gris" title="Aún no entra a Traza FI; el puesto se aplica al verificar su correo"><?= e($correo) ?> <small>· pendiente de ingresar</small></span>
              <?php endforeach; }
              endif; ?>
            </span>
            <?php if ($fs): ?><details class="dir-fn"><summary>Funciones (<?= count($fs) ?>)</summary><ol><?php foreach ($fs as $f): ?><li><?= e($f['descripcion']) ?></li><?php endforeach; ?></ol></details><?php else: ?><span></span><?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>
<?php if ($esAdmin): ?>
<script>
(function () {
  var csrf = <?= json_encode(Auth::csrfToken()) ?>, url = <?= json_encode(url('directorio/modulos')) ?>;
  document.querySelectorAll('.dir-mod').forEach(function (d) {
    var estado = d.querySelector('.dir-estado'), n = d.querySelector('.dir-n');
    d.addEventListener('change', function (e) {
      var c = e.target; if (c.type !== 'checkbox') return;
      var fd = new FormData(); fd.append('_csrf', csrf); fd.append('usuario_id', d.dataset.uid); fd.append('departamento_id', d.dataset.depto);
      fd.append('funcion', c.value); fd.append('activo', c.checked ? '1' : '0'); c.disabled = true;
      fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        c.disabled = false;
        if (!j.ok) { c.checked = !c.checked; estado.textContent = j.error || 'No se pudo guardar.'; estado.className = 'dir-estado err'; return; }
        n.textContent = d.querySelectorAll('input:checked').length; estado.className = 'dir-estado texto-suave'; estado.textContent = c.checked ? 'Habilitado: ' + c.parentNode.textContent.trim() : 'Retirado: ' + c.parentNode.textContent.trim();
      }).catch(function () { c.disabled = false; c.checked = !c.checked; estado.textContent = 'Sin conexión: no se guardó.'; estado.className = 'dir-estado err'; });
    });
  });
})();
</script>
<?php endif; ?>
