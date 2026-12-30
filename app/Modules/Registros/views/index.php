<?php
/** @var DateTimeImmutable $desde @var DateTimeImmutable $hasta @var DateTimeImmutable $hoy @var string $agrupar @var array $resumen @var array $serie */
$meses = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$corta = static fn(string $d): string => (int) substr($d, 8, 2) . ' ' . $meses[(int) substr($d, 5, 2)];
$rango = static fn(string $a, string $b): string => $a === $b ? $corta($a) : $corta($a) . ' al ' . $corta($b);
$nombres = ['alumno' => 'Alumnos', 'profesor' => 'Profesores'];
$dia = static fn(DateTimeImmutable $d): string => $d->format('Y-m-d');
$atajos = [
    'Hoy' => [$hoy, $hoy], 'Ayer' => [$hoy->modify('-1 day'), $hoy->modify('-1 day')],
    'Últimos 3 días' => [$hoy->modify('-2 days'), $hoy], 'Últimos 7 días' => [$hoy->modify('-6 days'), $hoy],
    'Últimos 15 días' => [$hoy->modify('-14 days'), $hoy], 'Últimos 30 días' => [$hoy->modify('-29 days'), $hoy],
    'Este mes' => [$hoy->modify('first day of this month'), $hoy],
    'Mes pasado' => [$hoy->modify('first day of last month'), $hoy->modify('last day of last month')],
    'Desde el inicio' => [new DateTimeImmutable('2026-09-10'), $hoy],
];

// Gráfica: barras apiladas con una sola escala.
$max = max(1, ...array_map(static fn($s) => $s['alumno'] + $s['profesor'], $serie));
$paso = 1;
foreach ([1, 2, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000, 2000] as $paso) {
    if ($max / $paso <= 4) {
        break;
    }
}
$tope = (int) (ceil($max / $paso) * $paso);
[$W, $H, $izq, $arriba, $alto] = [960, 290, 40, 26, 224];
$ancho = ($W - $izq - 8) / count($serie);
$barra = min(24, max(2, $ancho - 2));
$y = static fn(float $n): float => $arriba + $alto - $n / $tope * $alto;
$cada = max(1, (int) ceil(count($serie) / 10));
?>
<style>
.reg-filtros{display:flex;gap:12px;flex-wrap:wrap;align-items:end}.reg-filtros label{margin:0}.reg-atajos{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
.reg-cifras{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:16px;margin:18px 0}.reg-cifras .card{padding:18px}.reg-cifras h3{margin:0;font-size:16px;display:flex;gap:8px;align-items:center}
.reg-num{font-size:40px;font-weight:700;line-height:1.1;margin:6px 0 2px}.reg-cifras p{margin:2px 0}
.reg-clave{width:12px;height:12px;border-radius:3px;display:inline-block}.reg-alumno{fill:#1F7A45;background:#1F7A45}.reg-profesor{fill:#C28A00;background:#C28A00}
.reg-leyenda{display:flex;gap:16px;flex-wrap:wrap;font-size:14px;margin:6px 0}.reg-leyenda span{display:inline-flex;gap:6px;align-items:center}
.reg-lienzo{position:relative;overflow-x:auto}.reg-lienzo svg{width:100%;min-width:560px;height:auto;display:block}.reg-lienzo text{font-size:14px;fill:#4B5563}
.reg-zona{fill:transparent}.reg-zona:hover,.reg-zona:focus{fill:rgba(44,82,52,.08);outline:none}
.reg-dato{min-height:1.5em;margin:6px 0 0;font-size:16px}
.reg-tabla{width:100%;border-collapse:collapse}.reg-tabla th,.reg-tabla td{padding:8px;border-bottom:1px solid var(--gris-100);text-align:left;vertical-align:top}.reg-tabla .num{text-align:right;font-variant-numeric:tabular-nums}
.reg-scroll{overflow-x:auto}
</style>

<section class="card" style="padding:20px">
  <form method="get" action="<?= url('registros') ?>" class="formulario reg-filtros">
    <label>Desde<input type="date" name="desde" value="<?= $desde->format('Y-m-d') ?>" required></label>
    <label>Hasta<input type="date" name="hasta" value="<?= $hasta->format('Y-m-d') ?>" required></label>
    <label>Ver por<select name="agrupar"><?php foreach (['dia' => 'Día', 'semana' => 'Semana', 'mes' => 'Mes'] as $k => $t): ?><option value="<?= $k ?>"<?= $k === $agrupar ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></label>
    <button class="btn btn-primario" type="submit">Ver</button>
  </form>
  <div class="reg-atajos">
    <?php foreach ($atajos as $t => [$a, $b]): $activo = $a == $desde && $b == $hasta; ?><a class="btn btn-mini<?= $activo ? ' btn-primario' : '' ?>"<?= $activo ? ' aria-current="true"' : '' ?> href="<?= e(url('registros') . '?desde=' . $dia($a) . '&hasta=' . $dia($b)) ?>"><?= $t ?></a><?php endforeach; ?>
  </div>
</section>

<div class="reg-cifras">
  <?php foreach ($nombres as $t => $nombre): $c = $resumen[$t]; ?>
  <section class="card">
    <h3><span class="reg-clave reg-<?= $t ?>" aria-hidden="true"></span><?= $nombre ?></h3>
    <p class="reg-num"><?= number_format($c['registrados']) ?></p>
    <p>registrados, <?= e($rango($desde->format('Y-m-d'), $hasta->format('Y-m-d'))) ?></p>
    <p class="texto-suave"><?= number_format($c['verificados']) ?> ya verificaron su correo.</p>
    <p class="texto-suave">En total van <?= number_format($c['total']) ?><?= $c['padron'] ? ' de ' . number_format($c['padron']) . ($t === 'alumno' ? ' alumnos sin término ni baja en el padrón' : ' profesores del directorio') . ($c['total'] <= $c['padron'] ? ' (' . round(100 * $c['total'] / $c['padron']) . ' %)' : '') : '' ?>.</p>
  </section>
  <?php endforeach; ?>
</div>

<section class="card" style="padding:20px;margin-bottom:18px">
  <h3 style="margin:0">Registros por <?= ['dia' => 'día', 'semana' => 'semana', 'mes' => 'mes'][$agrupar] ?></h3>
  <div class="reg-leyenda"><?php foreach ($nombres as $t => $nombre): ?><span><i class="reg-clave reg-<?= $t ?>"></i><?= $nombre ?></span><?php endforeach; ?></div>
  <div class="reg-lienzo">
    <svg viewBox="0 0 <?= $W ?> <?= $H ?>" role="group" aria-label="Registros de alumnos y profesores; los datos están en la tabla de abajo">
      <?php for ($n = 0; $n <= $tope; $n += $paso): ?><line x1="<?= $izq ?>" x2="<?= $W - 8 ?>" y1="<?= $y($n) ?>" y2="<?= $y($n) ?>" stroke="<?= $n ? '#E5E7EB' : '#8C97A3' ?>"/><text x="<?= $izq - 8 ?>" y="<?= $y($n) + 4 ?>" text-anchor="end"><?= $n ?></text><?php endfor; ?>
      <?php foreach ($serie as $i => $s):
          $cx = $izq + $ancho * ($i + .5); $x = $cx - $barra / 2; $base = 0; $total = $s['alumno'] + $s['profesor'];
          $texto = $rango($s['desde'], $s['hasta']) . ': ' . $s['alumno'] . ' alumnos y ' . $s['profesor'] . ' profesores' . '.';
          foreach (['alumno', 'profesor'] as $t): if (!$s[$t]) continue;
              $y1 = $y($base + $s[$t]); $h = $y($base) - $y1 - ($base ? 2 : 0); $punta = $t === 'profesor' || !$s['profesor']; $r = $punta ? min(4, $barra / 2, max(0, $h)) : 0; $base += $s[$t]; ?>
      <path class="reg-<?= $t ?>" d="M<?= round($x, 2) ?> <?= round($y1 + max(1, $h), 2) ?>v<?= round(-max(1, $h) + $r, 2) ?>q0 <?= -$r ?> <?= $r ?> <?= -$r ?>h<?= round($barra - 2 * $r, 2) ?>q<?= $r ?> 0 <?= $r ?> <?= $r ?>v<?= round(max(1, $h) - $r, 2) ?>z"/>
      <?php endforeach; ?>
      <?php if ($i % $cada === 0): ?><text x="<?= round($cx, 2) ?>" y="<?= $H - 14 ?>" text-anchor="middle"><?= e($agrupar === 'mes' ? $meses[(int) substr($s['desde'], 5, 2)] . ' ' . substr($s['desde'], 0, 4) : $corta($s['desde'])) ?></text><?php endif; ?>
      <rect class="reg-zona" x="<?= round($izq + $ancho * $i, 2) ?>" y="0" width="<?= round($ancho, 2) ?>" height="<?= $arriba + $alto ?>" tabindex="0" role="img" aria-label="<?= e($texto) ?>" data-texto="<?= e($texto) ?>"><title><?= e($texto) ?></title></rect>
      <?php endforeach; ?>
    </svg>
  </div>
  <p class="reg-dato" id="reg-dato" aria-hidden="true">Pasa el cursor o toca una barra para ver sus datos.</p>
  <details><summary>Ver los datos en una tabla</summary><div class="reg-scroll"><table class="reg-tabla"><thead><tr><th>Fecha</th><th class="num">Alumnos</th><th class="num">Profesores</th></tr></thead><tbody>
    <?php foreach (array_reverse($serie) as $s): if ($s['alumno'] + $s['profesor'] === 0) continue; ?><tr><td><?= e($rango($s['desde'], $s['hasta'])) ?></td><td class="num"><?= $s['alumno'] ?></td><td class="num"><?= $s['profesor'] ?></td></tr><?php endforeach; ?>
  </tbody></table></div></details>
</section>

<script>(function(){
var l=document.querySelector('.reg-lienzo');l.scrollLeft=l.scrollWidth;
var dato=document.getElementById('reg-dato');
document.querySelectorAll('.reg-zona').forEach(function(z){['mouseenter','focus','click'].forEach(function(v){z.addEventListener(v,function(){dato.textContent=z.dataset.texto})})});
})();</script>
