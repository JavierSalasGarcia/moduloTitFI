<?php
/** @var array $porArea @var string $q @var array $titulares @var array $funciones */
?>
<style>
  .dir-area{margin:0 0 18px}
  .dir-lista{margin:0;padding:0;list-style:none;border:1px solid var(--gris-200,#e2e8f0);border-radius:10px;background:#fff}
  .dir-fila{padding:8px 14px;border-top:1px solid var(--gris-200,#e2e8f0)}
  .dir-fila:first-child{border-top:0}
  .dir-cab{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr) auto;gap:4px 14px;align-items:baseline}
  .dir-nombre{font-weight:600;color:inherit;text-decoration:none}
  .dir-nombre:hover{text-decoration:underline}
  .dir-titular{font-size:14px}
  .dir-titular small{color:#64748b}
  .dir-fn[open]{grid-column:1/-1}
  .dir-fn summary{cursor:pointer;font-size:12px;color:#64748b;list-style:none;white-space:nowrap}
  .dir-fn summary::-webkit-details-marker{display:none}
  .dir-fn summary:before{content:'▸ '}
  .dir-fn[open] summary:before{content:'▾ '}
  .dir-fn ol{margin:6px 0 4px 18px;padding:0;font-size:13px;color:#475569}
  .dir-sinverif,.dir-sinverif small{color:#9ca3af}
  .dir-vacio{color:#94a3b8;font-style:italic}
  @media (max-width:700px){.dir-cab{grid-template-columns:1fr}}
</style>
<div class="barra-acciones">
  <p class="texto-suave">Titulares de cada área de la Facultad. Las funciones están en el control «Funciones» de cada renglón.</p>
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
      <?php foreach ($deptos as $d): $ts = $titulares[(int) $d['id']] ?? []; $fs = $funciones[(int) $d['id']] ?? []; ?>
        <li class="dir-fila">
          <div class="dir-cab">
            <a class="dir-nombre" href="<?= url('directorio/' . $d['id']) ?>"><?= e($d['nombre']) ?></a>
            <span class="dir-titular"><?php if ($ts): foreach ($ts as $i => $t): ?><?= $i ? '; ' : '' ?><span class="<?= !empty($t['sin_verificar']) ? 'dir-sinverif' : '' ?>"<?= !empty($t['sin_verificar']) ? ' title="Aún no verifica su correo"' : '' ?>><?= e($t['nombre']) ?> <small><?= e($t['email']) ?></small></span><?php endforeach; else: ?><span class="dir-vacio">Sin titular registrado</span><?php endif; ?></span>
            <?php if ($fs): ?><details class="dir-fn"><summary>Funciones (<?= count($fs) ?>)</summary><ol><?php foreach ($fs as $f): ?><li><?= e($f['descripcion']) ?></li><?php endforeach; ?></ol></details><?php else: ?><span></span><?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>
