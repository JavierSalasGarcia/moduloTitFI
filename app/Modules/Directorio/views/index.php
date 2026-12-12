<?php
/** @var array $porArea @var string $q @var array $titulares @var array $funciones @var bool $esAdmin @var array $pendientes @var array $accesos @var array $catalogo */
use App\Core\Auth;
$finAnio = date('Y-m-d', strtotime('+1 year'));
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
  .dir-mod form{display:grid;grid-template-columns:2fr 1fr 1.4fr auto;gap:6px;margin-top:6px}
  .dir-mod select,.dir-mod input{font-size:13px;min-width:0}
  .dir-chip{display:inline-block;margin:2px 4px 0 0;padding:1px 8px;border-radius:999px;background:#eef2f7;color:#334155;font-size:12px}
  @media (max-width:700px){.dir-cab{grid-template-columns:1fr}.dir-mod form{grid-template-columns:1fr}}
</style>
<div class="barra-acciones">
  <p class="texto-suave">Titulares de cada área de la Facultad. Las funciones están en el control «Funciones» de cada renglón.<?= $esAdmin ? ' Con «Módulos» se asignan accesos a cada titular.' : '' ?></p>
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
                    <details class="dir-mod"><summary>Módulos<?= $ac ? ' (' . count($ac) . ')' : '' ?></summary>
                      <?php foreach ($ac as $c): ?><span class="dir-chip" title="Vigente hasta <?= e($c['hasta']) ?>"><?= e($c['etiqueta']) ?></span><?php endforeach; ?>
                      <?php if (!$ac): ?><span class="texto-suave" style="font-size:12px">Sin accesos especiales; usa los de su rol.</span><?php endif; ?>
                      <form method="post" action="<?= url('concesiones') ?>">
                        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                        <input type="hidden" name="volver" value="directorio">
                        <input type="hidden" name="correo" value="<?= e($t['email']) ?>">
                        <input type="hidden" name="departamento_id" value="<?= (int) $d['id'] ?>">
                        <select name="funcion" required aria-label="Módulo o función"><option value="">Asignar módulo o función…</option><?php foreach ($catalogo as $k => $n): ?><option value="<?= e($k) ?>"><?= e($n) ?></option><?php endforeach; ?></select>
                        <input type="date" name="vigente_hasta" required value="<?= e($finAnio) ?>" min="<?= e(date('Y-m-d')) ?>" aria-label="Vigente hasta">
                        <input type="text" name="motivo" maxlength="255" placeholder="Motivo" aria-label="Motivo">
                        <button class="btn btn-mini" type="submit">Asignar</button>
                      </form>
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
