<?php
/** Calendario Escolar (recursos/1). Variables: $r, $notas, $sem (semestre elegido). Las fechas salen de App\Core\CalendarioEscolar. */
use App\Core\Auth;
use App\Core\CalendarioEscolar as Cal;

$hoy = date('Y-m-d');
$info = Cal::semestre($sem);
$meses = Cal::porMes($sem);
$estado = Cal::estado($sem);
// El mes actual y los siguientes van primero; los que ya pasaron, al final y en gris (en un semestre concluido todos van en su orden).
$pasados = $estado === 'concluido' ? [] : array_filter($meses, static fn(string $m): bool => $m < substr($hoy, 0, 7), ARRAY_FILTER_USE_KEY);
$meses = array_diff_key($meses, $pasados) + $pasados;
$proximos = Cal::proximos(4);
$en = static fn(int $n): string => $n === 0 ? 'hoy' : ($n === 1 ? 'mañana' : 'en ' . $n . ' días');
?>
<div class="cesc">
  <nav class="cesc-sem" aria-label="Semestre">
    <?php foreach (Cal::semestres() as $clave): $i = Cal::semestre($clave); ?>
      <a href="<?= url('recursos/' . (int) $r['id'] . '?semestre=' . $clave) ?>" <?= $clave === $sem ? 'aria-current="page"' : '' ?>>
        <strong>Semestre <?= e($clave) ?></strong>
        <span><?= e(ucfirst(Cal::mes($i['inicio'], substr($i['inicio'], 0, 4) !== substr($i['fin'], 0, 4))) . ' a ' . Cal::mes($i['fin'])) ?> · <?= e(Cal::estado($clave)) ?></span></a>
    <?php endforeach; ?>
  </nav>

  <section class="card cesc-prox" aria-labelledby="cesc-prox-t">
    <h2 id="cesc-prox-t">Lo que sigue</h2>
    <?php if (!$proximos): ?><p class="texto-suave">No hay más fechas publicadas.</p><?php endif; ?>
    <ul>
      <?php foreach ($proximos as $p): ?>
        <li class="c-<?= e($p['tipo']) ?>"><b><?= (int) substr($p['desde'], 8) ?> de <?= e(Cal::mes($p['desde'], false)) ?></b> <small><?= e($en($p['faltan'])) ?></small><span><?= e($p['texto']) ?></span></li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="card" aria-labelledby="cesc-t">
    <header class="cesc-cab">
      <h2 id="cesc-t">Fechas del semestre <?= e($sem) ?></h2>
      <a class="btn btn-primario" href="<?= url_archivo('recursos/calendario/' . $sem) ?>"><?= icono('entrada', 15) ?> Descargar PDF oficial</a>
    </header>
    <div class="cesc-filtros" role="group" aria-label="Qué fechas mostrar">
      <button type="button" data-filtro="" aria-pressed="true">Todas</button>
      <button type="button" data-filtro="evaluacion" aria-pressed="false" class="c-evaluacion"><i></i>Evaluaciones</button>
      <button type="button" data-filtro="tramites" aria-pressed="false" class="c-tramites"><i></i>Trámites y entregas</button>
      <button type="button" data-filtro="clases" aria-pressed="false" class="c-clases"><i></i>Clases</button>
      <button type="button" data-filtro="suspension vacaciones" aria-pressed="false" class="c-suspension"><i></i>Días sin labores</button>
    </div>

    <?php foreach ($meses as $mes => $lista):
        $primero = new DateTimeImmutable($mes . '-01');
        $paso = isset($pasados[$mes]);
        $tipoDia = [];
        foreach ($lista as $ev) { foreach ($ev['dias'] as $d) { $tipoDia[$d][] = $ev; } }
    ?>
      <details class="cesc-mes<?= $paso ? ' inactivo' : '' ?>" <?= $paso ? '' : 'open' ?>>
        <summary><?= e(ucfirst(Cal::mes($mes))) ?><?= $paso ? ' <small>ya pasó</small>' : '' ?></summary>
        <div class="cesc-cuerpo">
          <div class="cesc-mini" aria-hidden="true">
            <?php foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $n): ?><b><?= $n ?></b><?php endforeach; ?>
            <?php for ($i = 1; $i < (int) $primero->format('N'); $i++): ?><span></span><?php endfor; ?>
            <?php for ($d = 1; $d <= (int) $primero->format('t'); $d++): $evs = $tipoDia[$d] ?? []; ?>
              <span data-tipos="<?= e(implode(' ', array_column($evs, 'tipo'))) ?>" class="<?= $evs ? 'con c-' . e($evs[0]['tipo']) : '' ?><?= $mes . '-' . sprintf('%02d', $d) === $hoy ? ' hoy' : '' ?>"<?= $evs ? ' title="' . e(implode(' · ', array_column($evs, 'texto'))) . '"' : '' ?>><?= $d ?></span>
            <?php endfor; ?>
          </div>
          <ul class="cesc-lista">
            <?php foreach ($lista as $ev): $fin = $mes . '-' . sprintf('%02d', end($ev['dias'])); ?>
              <li data-tipo="<?= e($ev['tipo']) ?>" class="c-<?= e($ev['tipo']) ?><?= $fin < $hoy ? ' pasado' : '' ?>"><b><?= e(Cal::rangos($ev['dias'])) ?></b><span><?= e($ev['texto']) ?></span></li>
            <?php endforeach; ?>
          </ul>
          <p class="texto-suave cesc-nada" hidden>Sin fechas de este tipo en el mes.</p>
        </div>
      </details>
    <?php endforeach; ?>
    <?php if (trim((string) $r['notas_admin']) !== ''): ?><p class="texto-suave" style="margin-top:14px"><?= texto_enlazado((string) $r['notas_admin']) ?></p><?php endif; ?>
  </section>

  <details class="card cesc-notas" <?= $notas ? 'open' : '' ?>>
    <summary>Mis notas personales<?= $notas ? ' (' . count($notas) . ')' : '' ?></summary>
    <p class="texto-suave">Solo tú las ves.</p>
    <?php foreach ($notas as $n): ?>
      <form method="post" action="<?= url('recursos/notas/' . $n['id'] . '/editar') ?>" class="cesc-nota">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <input type="text" name="contenido" value="<?= e($n['contenido']) ?>" maxlength="500" aria-label="Nota">
        <button type="submit" class="btn btn-mini">Guardar</button>
        <button type="submit" class="btn btn-mini btn-peligro" formaction="<?= url('recursos/notas/' . $n['id'] . '/eliminar') ?>">Eliminar</button>
      </form>
    <?php endforeach; ?>
    <form method="post" action="<?= url('recursos/' . $r['id'] . '/notas') ?>" class="cesc-nota">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <input type="text" name="contenido" required maxlength="500" placeholder="Escribe un recordatorio…" aria-label="Nota nueva">
      <button type="submit" class="btn btn-mini btn-primario">Agregar nota</button>
    </form>
  </details>
</div>
<style>
.cesc{display:grid;gap:16px;max-width:1000px;--ev:#1f5fa8;--tr:#8a5a00;--cl:#2C5234;--su:#111;--va:#6b3fa0}
.cesc .card{margin:0}
.c-evaluacion{--c:var(--ev)}.c-tramites{--c:var(--tr)}.c-clases{--c:var(--cl)}.c-suspension{--c:var(--su)}.c-vacaciones{--c:var(--va)}
.cesc-sem{display:flex;flex-wrap:wrap;gap:10px}
.cesc-sem a{flex:1 1 230px;border:2px solid #d5ddd7;border-radius:12px;padding:12px 16px;background:#fff;color:#203b2b;text-decoration:none}
.cesc-sem a strong{display:block;font-size:1.05rem}.cesc-sem a span{font-size:.875rem;color:#536258}
.cesc-sem a[aria-current]{background:#2C5234;border-color:#2C5234;color:#fff}.cesc-sem a[aria-current] span{color:#e6efe8}
.cesc-prox h2,.cesc-cab h2{margin:0;font-size:1.15rem}
.cesc-prox ul{list-style:none;margin:12px 0 0;padding:0;display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px}
.cesc-prox li{border-left:5px solid var(--c);background:color-mix(in srgb,var(--c) 8%,#fff);border-radius:8px;padding:10px 12px}
.cesc-prox li b{color:var(--c)}.cesc-prox li small{color:#536258;white-space:nowrap}.cesc-prox li span{display:block;margin-top:2px}
.cesc-cab{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between}
.cesc-filtros{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0}
.cesc-filtros button{min-height:44px;border:1px solid #b9c6bd;border-radius:999px;background:#fff;padding:0 16px;font:inherit;font-size:.9rem;color:#203b2b;cursor:pointer;display:inline-flex;align-items:center;gap:8px}
.cesc-filtros i{width:10px;height:10px;border-radius:50%;background:var(--c)}
.cesc-filtros button[aria-pressed=true]{background:#2C5234;border-color:#2C5234;color:#fff;font-weight:700}
.cesc-filtros button[aria-pressed=true] i{box-shadow:0 0 0 2px #fff}
.cesc-mes{border-top:1px solid #e1e7e2}
.cesc-mes>summary{cursor:pointer;font-weight:700;font-size:1.05rem;padding:14px 0;min-height:44px}
.cesc-mes>summary small{font-weight:400;color:#536258}
.cesc-mes.inactivo{background:#eeefee;border-top-color:#fff;border-radius:8px;padding:0 12px;margin-top:4px}
.cesc-mes.inactivo>summary,.cesc-mes.inactivo>summary small{color:#5c635f}.cesc-mes.inactivo>summary{font-weight:600}
.cesc-mes.inactivo .cesc-cuerpo{filter:grayscale(1)}.cesc-mes.inactivo .cesc-lista li{opacity:.8}
.cesc-cuerpo{display:grid;grid-template-columns:238px minmax(0,1fr);gap:20px;align-items:start;padding-bottom:18px}
.cesc-mini{display:grid;grid-template-columns:repeat(7,32px);gap:2px;text-align:center;font-size:.85rem}
.cesc-mini b{color:#536258;font-size:.75rem}.cesc-mini span{height:30px;line-height:30px;border-radius:7px}
.cesc-mini .con{background:var(--c);color:#fff;font-weight:700}.cesc-mini .con.apagado{background:none;color:inherit;font-weight:400}
.cesc-mini .hoy{outline:2px solid #203b2b;outline-offset:1px}
.cesc-lista{list-style:none;margin:0;padding:0;display:grid;gap:6px}
.cesc-lista li{display:grid;grid-template-columns:118px minmax(0,1fr);gap:12px;border-left:5px solid var(--c);padding:7px 12px;background:#fafbfa;border-radius:6px}
.cesc-lista li b{color:var(--c)}.cesc-lista li.pasado{opacity:.6}
.cesc [hidden]{display:none!important}
.cesc-notas>summary{cursor:pointer;font-weight:700;min-height:28px}
.cesc-nota{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0}.cesc-nota input[type=text]{flex:1 1 220px;margin:0}
@media(max-width:700px){.cesc-cuerpo{grid-template-columns:1fr}.cesc-mini{grid-template-columns:repeat(7,1fr)}.cesc-lista li{grid-template-columns:92px minmax(0,1fr)}.cesc-cab .btn{width:100%;justify-content:center;text-align:center}}
</style>
<script>
(() => {
  const raiz = document.querySelector('.cesc'), botones = raiz.querySelectorAll('[data-filtro]');
  botones.forEach((b) => b.addEventListener('click', () => {
    const tipos = b.dataset.filtro.split(' ').filter(Boolean), va = (t) => !tipos.length || tipos.includes(t);
    botones.forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    raiz.querySelectorAll('.cesc-mes').forEach((m) => {
      let n = 0;
      m.querySelectorAll('[data-tipo]').forEach((li) => { li.hidden = !va(li.dataset.tipo); if (!li.hidden) n++; });
      m.querySelector('.cesc-nada').hidden = n > 0;
      m.querySelectorAll('.con').forEach((d) => {
        const suyos = d.dataset.tipos.split(' ').filter(va);
        d.classList.toggle('apagado', !suyos.length);
        ['evaluacion', 'tramites', 'clases', 'suspension', 'vacaciones'].forEach((t) => d.classList.toggle('c-' + t, t === (suyos[0] || '')));
      });
    });
  }));
})();
</script>
