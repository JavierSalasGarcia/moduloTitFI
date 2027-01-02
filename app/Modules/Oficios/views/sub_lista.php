<?php
/** @var array $entradas @var int $total @var int $pagina @var int $paginas @var string $orden @var string $abrir @var string $estado @var string $q @var ?int $enLote oficios por firmar en lote, o null si no firma en lote @var int $porEntregar oficios firmados con alguien sin correo @var array<string,int> $conteos @var array $areas @var string $serie @var array $siguientes */
use App\Modules\Oficios\OficiosAccess;
use App\Core\Auth;
use App\Modules\Oficios\Services\Listado;
use App\Modules\Oficios\Services\OficiosSub;
$hayBorradores = false;
foreach ($entradas as $g) {
    $hayBorradores = $hayBorradores || in_array('borrador', array_column($g['filas'], 'estado'), true);
}
$varias = count($areas) > 1;
$enlace = static fn(array $x = []): string => url('oficios/subdireccion?' . http_build_query(array_filter($x + ['estado' => $estado, 'area' => $serie, 'q' => $q,
    'orden' => $orden === 'creacion_desc' ? '' : $orden], static fn($v): bool => $v !== '' && $v !== null)));
$dia = static fn($f): string => $f ? date('d/m/Y', strtotime((string) $f)) : '—';
// Encabezado que ordena: al pulsarlo otra vez invierte el orden.
$columna = static function (string $campo, string $texto) use ($orden, $enlace): string {
    $activa = str_starts_with($orden, $campo . '_');
    $desc = $activa && str_ends_with($orden, '_desc');
    return '<th' . ($activa ? ' aria-sort="' . ($desc ? 'descending' : 'ascending') . '"' : '') . '><a class="ordena" href="' . e($enlace(['orden' => $campo . ($desc ? '_asc' : '_desc')])) . '">'
        . e($texto) . '</a></th>';
};
$fila = static function (array $f) use ($areas, $varias, $hayBorradores, $dia): void {
    $dest = json_decode((string) $f['destinatarios'], true) ?: [];
    $ruta = url('oficios/subdireccion/' . (int) $f['id']); ?>
      <tr class="fila-enlace" data-href="<?= e($ruta) ?>">
        <?php if ($hayBorradores): ?><td><?php if ($f['estado'] === 'borrador'): ?><label class="elige"><input type="checkbox" class="b-sel" name="ids[]" value="<?= (int) $f['id'] ?>" aria-label="Elegir este borrador"></label><?php endif; ?></td><?php endif; ?>
        <td class="monoespacio"><a href="<?= e($ruta) ?>"><?= e($f['numero_texto'] ?: 'Sin número') ?></a></td>
        <?php if ($varias): ?><td><?= e($areas[$f['serie']]['nombre'] ?? \App\Modules\Oficios\Services\Areas::de((string) $f['serie'])['nombre'] ?? $f['serie']) ?></td><?php endif; ?>
        <td><?= e($dia($f['creado_en'])) ?></td>
        <td><?= e($dia($f['fecha'])) ?></td>
        <td><?= e($f['asunto']) ?></td>
        <td><?= e(implode('; ', array_map(static fn($d) => (string) $d['nombre'], array_slice($dest, 0, 3)))) ?><?= count($dest) > 3 ? ' (+' . (count($dest) - 3) . ')' : '' ?></td>
        <td><span class="chip"><?= e(OficiosSub::ESTADOS[$f['estado']] ?? $f['estado']) ?></span></td>
        <td><?= e($f['autor']) ?></td>
      </tr>
<?php };
?>
<div class="barra-acciones" style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
  <nav class="grupo-chips" aria-label="Estado">
    <a class="chip<?= $estado === '' ? ' estado-en_atencion' : '' ?>" href="<?= e($enlace(['estado' => ''])) ?>">Todos</a>
    <?php foreach (OficiosSub::ESTADOS as $k => $t): ?><a class="chip<?= $estado === $k ? ' estado-en_atencion' : '' ?>" href="<?= e($enlace(['estado' => $k])) ?>"><?= e($t) ?> (<?= (int) $conteos[$k] ?>)</a><?php endforeach; ?>
  </nav>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php if (OficiosAccess::puedeConfigurar()): ?><a class="btn" href="<?= e(url('oficios/subdireccion/configuracion')) ?>">Configuración</a><?php endif; ?>
    <a class="btn btn-primario" href="<?= e(url('oficios/subdireccion/borradores')) ?>">Borradores (<?= (int) $conteos['borrador'] ?>)</a>
    <?php if ($enLote !== null): ?><a class="btn btn-primario" href="<?= e(url('oficios/subdireccion/firmar-lote')) ?>">Firmar en lote<?= $enLote ? ' (' . $enLote . ')' : '' ?></a><?php endif; ?>
    <?php if ($porEntregar): ?><a class="btn" href="<?= e(url('oficios/subdireccion/entregas')) ?>">Entregas pendientes (<?= $porEntregar ?>)</a><?php endif; ?>
    <?php if (isset($areas['subdireccion'])): ?><a class="btn" href="<?= e(url('oficios/confianza')) ?>">Kit de confianza del SAT</a><?php endif; ?>
    <a class="btn btn-primario" href="<?= e(url('oficios/subdireccion/nuevo')) ?>">+ Emitir oficio</a>
  </div>
</div>

<form method="get" action="<?= e(url('oficios/subdireccion')) ?>" role="search" class="oficios-buscar">
  <?php if ($estado !== ''): ?><input type="hidden" name="estado" value="<?= e($estado) ?>"><?php endif; ?>
  <?php if ($varias): ?>
    <label for="of-area" class="sr-only">Área</label>
    <select id="of-area" name="area" onchange="this.form.submit()"><option value="">Todas mis áreas</option><?php foreach ($areas as $k => $a): ?><option value="<?= e($k) ?>" <?= $serie === $k ? 'selected' : '' ?>><?= e($a['nombre']) ?></option><?php endforeach; ?></select>
  <?php endif; ?>
  <label class="sr-only" for="of-q">Buscar oficios</label>
  <input id="of-q" type="search" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Buscar por número, asunto, destinatario o texto…">
  <label class="sr-only" for="of-orden">Ordenar por</label>
  <select id="of-orden" name="orden" onchange="this.form.submit()"><?php foreach (Listado::ORDENES as $k => $o): ?><option value="<?= e($k) ?>" <?= $orden === $k ? 'selected' : '' ?>><?= e($o[0]) ?></option><?php endforeach; ?></select>
</form>
<p class="texto-suave" style="margin:0 0 10px">Siguiente número disponible:
  <?php foreach ($areas as $k => $a): if ($serie !== '' && $serie !== $k) continue; ?><strong><?= e($siguientes[$k]) ?></strong><?= $varias ? ' (' . e($a['nombre']) . ')' : '' ?><?= $k === array_key_last($areas) ? '' : '; ' ?><?php endforeach; ?>.
  Se asigna al enviar el oficio a firma.</p>

<?php if (!$entradas): ?>
  <div class="card"><p class="texto-suave" style="margin:0">No hay oficios con ese filtro. Emite el primero con «Emitir oficio».</p></div>
<?php else: ?>
<form method="post" action="<?= e(url('oficios/subdireccion/enviar-lote')) ?>" id="form-lote" onsubmit="return confirm('Se asignarán números consecutivos y los oficios seleccionados quedarán en firma del titular. ¿Enviar ' + document.querySelectorAll('.b-sel:checked').length + ' oficio(s)?')">
<input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
<?php if ($hayBorradores): ?>
<p style="margin:0 0 8px;display:flex;gap:8px;flex-wrap:wrap;align-items:center">
  <button type="button" class="btn" id="b-todos">Seleccionar todos los borradores</button>
  <button type="submit" class="btn btn-primario">Enviar seleccionados a firma</button>
</p>
<?php endif; ?>
<p class="texto-suave" role="status" style="margin:0 0 8px"><?= $total ?> <?= $total === 1 ? 'oficio' : 'oficios' ?><?= $q !== '' ? ' con «' . e($q) . '» · <a href="' . e($enlace(['q' => ''])) . '">Quitar la búsqueda</a>' : '' ?><?= $paginas > 1 ? ' · página ' . $pagina . ' de ' . $paginas : '' ?></p>
<div class="card sin-relleno tabla-contenedor">
  <table class="tabla tabla-lotes">
    <thead><tr><?php if ($hayBorradores): ?><th style="width:44px"><span class="sr-only">Elegir</span></th><?php endif; ?><?= $columna('numero', 'Número') ?><?php if ($varias): ?><th>Área</th><?php endif; ?><?= $columna('creacion', 'Creación') ?><?= $columna('fecha', 'Fecha del oficio') ?><th>Asunto</th><th>Destinatarios</th><th>Estado</th><th>Redactó</th></tr></thead>
    <?php foreach ($entradas as $i => $g): if ($g['clave'] === ''): ?>
    <tbody><?php $fila($g['filas'][0]); ?></tbody>
    <?php continue; endif;
      $r = Listado::resumen($g['filas']);
      $n = count($g['filas']);
      $abierto = $q !== '' || $abrir === $g['clave'];
      $autores = array_unique(array_column($g['filas'], 'autor')); ?>
    <tbody class="lote-cabeza"><tr data-lote="lote-<?= $i ?>">
        <?php if ($hayBorradores): ?><td><?php if (isset($r['estados']['borrador'])): ?><label class="elige"><input type="checkbox" class="b-grupo" data-de="lote-<?= $i ?>" aria-label="Elegir todos los borradores del lote <?= e($g['lote']) ?>"></label><?php endif; ?></td><?php endif; ?>
        <td><span><a class="lote-abrir" role="button" aria-expanded="<?= $abierto ? 'true' : 'false' ?>" aria-controls="lote-<?= $i ?>" href="<?= e($enlace(['abrir' => $abierto ? '' : $g['clave'], 'pagina' => $pagina])) ?>"><?= $n ?> <?= $n === 1 ? 'oficio' : 'oficios' ?></a><?php if ($r['numeros']): ?><br><small class="texto-suave"><?= e(implode(' a ', $r['numeros'])) ?></small><?php endif; ?></span></td>
        <?php if ($varias): ?><td><?= e($areas[$g['filas'][0]['serie']]['nombre'] ?? $g['filas'][0]['serie']) ?></td><?php endif; ?>
        <td><?= e(implode(' a ', array_map($dia, $r['creado'])) ?: '—') ?></td>
        <td><?= e(implode(' a ', array_map($dia, $r['fecha'])) ?: '—') ?></td>
        <td><span><strong><?= e($r['asunto']) ?></strong><br><small class="texto-suave">Lote <?= e($g['lote']) ?></small><?php if (!empty($g['filas'][0]['con_cursos'])): ?><br><a href="<?= e(url('oficios/subdireccion/lote/' . rawurlencode($g['lote']) . '/cursos')) ?>">Recibidos y cursos elegidos</a><?php endif; ?></span></td>
        <td><?= $n ?> <?= $n === 1 ? 'persona' : 'personas' ?></td>
        <td><span><?php foreach ($r['estados'] as $k => $c): ?><span class="chip"><?= $c === $n ? '' : $c . ' ' ?><?= e(OficiosSub::ESTADOS[$k]) ?></span> <?php endforeach; ?></span></td>
        <td><?= e(count($autores) === 1 ? (string) reset($autores) : count($autores) . ' personas') ?></td>
      </tr></tbody>
    <tbody id="lote-<?= $i ?>" class="lote-filas"<?= $abierto ? '' : ' hidden' ?>>
    <?php foreach ($g['filas'] as $f) { $fila($f); } ?>
    </tbody>
    <?php endforeach; ?>
  </table>
</div>
</form>
<?php if ($paginas > 1): ?>
<nav aria-label="Páginas de oficios" style="display:flex;gap:10px;align-items:center;margin-top:12px">
  <?php if ($pagina > 1): ?><a class="btn" href="<?= e($enlace(['pagina' => $pagina - 1])) ?>">Anterior</a><?php endif; ?>
  <span>Página <?= $pagina ?> de <?= $paginas ?></span>
  <?php if ($pagina < $paginas): ?><a class="btn" href="<?= e($enlace(['pagina' => $pagina + 1])) ?>">Siguiente</a><?php endif; ?>
</nav>
<?php endif; ?>
<script src="<?= e(url('assets/js/oficios-lotes.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-lotes.js'))) ?>"></script>
<script>
(function () { var b = document.getElementById('b-todos'); if (!b) return;
  var c = Array.prototype.slice.call(document.querySelectorAll('.b-sel')), g = Array.prototype.slice.call(document.querySelectorAll('.b-grupo'));
  function de(x) { return c.filter(function (y) { return y.closest('tbody').id === x.dataset.de; }); }
  function ver() { g.forEach(function (x) { var l = de(x), n = l.filter(function (y) { return y.checked; }).length; x.checked = n > 0 && n === l.length; x.indeterminate = n > 0 && n < l.length; });
    b.textContent = c.length && c.every(function (x) { return x.checked; }) ? 'Quitar selección' : 'Seleccionar todos los borradores'; }
  b.addEventListener('click', function () { var v = c.some(function (x) { return !x.checked; }); c.forEach(function (x) { x.checked = v; }); ver(); });
  g.forEach(function (x) { x.addEventListener('change', function () { de(x).forEach(function (y) { y.checked = x.checked; }); ver(); }); });
  c.forEach(function (x) { x.addEventListener('change', ver); });
})();
</script>
<?php endif; ?>
