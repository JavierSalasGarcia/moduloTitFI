<?php
/** @var array $filas @var string $estado @var string $q @var bool $puedeFirmar @var array $areas @var string $serie @var array $siguientes */
use App\Modules\Oficios\OficiosAccess;
use App\Core\Auth;
use App\Modules\Oficios\Services\OficiosSub;
$hayBorradores = (bool) array_filter($filas, static fn($f) => $f['estado'] === 'borrador');
$nEnFirma = $puedeFirmar ? count(OficiosSub::enFirma()) : 0;
$varias = count($areas) > 1;
$qs = static fn(array $x): string => http_build_query(array_filter($x + ['estado' => $estado, 'area' => $serie, 'q' => ''], static fn($v): bool => $v !== '' && $v !== null));
?>
<div class="barra-acciones" style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
  <nav class="grupo-chips" aria-label="Estado">
    <a class="chip<?= $estado === '' ? ' estado-en_atencion' : '' ?>" href="<?= e(url('oficios/subdireccion?' . $qs(['estado' => '']))) ?>">Todos</a>
    <?php foreach (OficiosSub::ESTADOS as $k => $t): ?><a class="chip<?= $estado === $k ? ' estado-en_atencion' : '' ?>" href="<?= e(url('oficios/subdireccion?' . $qs(['estado' => $k]))) ?>"><?= e($t) ?></a><?php endforeach; ?>
  </nav>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php if (OficiosAccess::puedeConfigurar()): ?><a class="btn" href="<?= e(url('oficios/subdireccion/configuracion')) ?>">Configuración</a><?php endif; ?>
    <?php if ($puedeFirmar): ?><a class="btn btn-primario" href="<?= e(url('oficios/subdireccion/firmar-lote')) ?>">Firmar en lote<?= $nEnFirma ? ' (' . $nEnFirma . ')' : '' ?></a><?php endif; ?>
    <?php if (isset($areas['subdireccion'])): ?><a class="btn" href="<?= e(url('oficios/confianza')) ?>">Kit de confianza del SAT</a><?php endif; ?>
    <a class="btn" href="<?= e(url('oficios')) ?>">Archivo de oficios anteriores</a>
    <a class="btn btn-primario" href="<?= e(url('oficios/subdireccion/nuevo')) ?>">+ Emitir oficio</a>
  </div>
</div>

<form method="get" action="<?= e(url('oficios/subdireccion')) ?>" role="search" style="margin:12px 0">
  <?php if ($estado !== ''): ?><input type="hidden" name="estado" value="<?= e($estado) ?>"><?php endif; ?>
  <?php if ($varias): ?>
    <label for="of-area" class="sr-only">Área</label>
    <select id="of-area" name="area" onchange="this.form.submit()" style="margin:0 8px 8px 0"><option value="">Todas mis áreas</option><?php foreach ($areas as $k => $a): ?><option value="<?= e($k) ?>" <?= $serie === $k ? 'selected' : '' ?>><?= e($a['nombre']) ?></option><?php endforeach; ?></select>
  <?php endif; ?>
  <label class="sr-only" for="of-q">Buscar oficios</label>
  <input id="of-q" type="search" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Buscar por número, asunto o destinatario…" style="width:100%;max-width:520px">
</form>
<p class="texto-suave" style="margin:0 0 10px">Siguiente número disponible:
  <?php foreach ($areas as $k => $a): if ($serie !== '' && $serie !== $k) continue; ?><strong><?= e($siguientes[$k]) ?></strong><?= $varias ? ' (' . e($a['nombre']) . ')' : '' ?><?= $k === array_key_last($areas) ? '' : '; ' ?><?php endforeach; ?>.
  Se asigna al enviar el oficio a firma.</p>

<?php if (!$filas): ?>
  <div class="card"><p class="texto-suave" style="margin:0">No hay oficios con ese filtro. Emite el primero con «Emitir oficio».</p></div>
<?php else: ?>
<form method="post" action="<?= e(url('oficios/subdireccion/enviar-lote')) ?>" id="form-lote" onsubmit="return confirm('Se asignarán números consecutivos y los oficios seleccionados quedarán en firma del titular. ¿Enviar?')">
<input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
<?php if ($hayBorradores): ?>
<p style="margin:0 0 8px;display:flex;gap:8px;flex-wrap:wrap;align-items:center">
  <button type="button" class="btn" id="b-todos">Seleccionar todos los borradores</button>
  <button type="submit" class="btn btn-primario">Enviar seleccionados a firma</button>
</p>
<?php endif; ?>
<div class="card sin-relleno tabla-contenedor">
  <table class="tabla" data-no-cards>
    <thead><tr><?php if ($hayBorradores): ?><th style="width:44px"><span class="sr-only">Elegir</span></th><?php endif; ?><th>Número</th><?php if ($varias): ?><th>Área</th><?php endif; ?><th>Fecha</th><th>Asunto</th><th>Destinatarios</th><th>Estado</th><th>Redactó</th></tr></thead>
    <tbody>
    <?php foreach ($filas as $f): $dest = json_decode((string) $f['destinatarios'], true) ?: []; ?>
      <tr>
        <?php if ($hayBorradores): ?><td><?php if ($f['estado'] === 'borrador'): ?><input type="checkbox" class="b-sel" name="ids[]" value="<?= (int) $f['id'] ?>" aria-label="Elegir este borrador"><?php endif; ?></td><?php endif; ?>
        <td class="monoespacio"><a href="<?= e(url('oficios/subdireccion/' . (int) $f['id'])) ?>"><?= e($f['numero_texto'] ?: 'Sin número') ?></a></td>
        <?php if ($varias): ?><td><?= e($areas[$f['serie']]['nombre'] ?? $f['serie']) ?></td><?php endif; ?>
        <td><?= $f['fecha'] ? e(date('d/m/Y', strtotime((string) $f['fecha']))) : '—' ?></td>
        <td><?= e($f['asunto']) ?></td>
        <td><?= e(implode('; ', array_map(static fn($d) => (string) $d['nombre'], array_slice($dest, 0, 3)))) ?><?= count($dest) > 3 ? ' (+' . (count($dest) - 3) . ')' : '' ?></td>
        <td><span class="chip"><?= e(OficiosSub::ESTADOS[$f['estado']] ?? $f['estado']) ?></span></td>
        <td><?= e($f['autor']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
</form>
<script>
(function () { var b = document.getElementById('b-todos'); if (!b) return;
  b.addEventListener('click', function () { var c = document.querySelectorAll('.b-sel'), v = Array.prototype.some.call(c, function (x) { return !x.checked; });
    Array.prototype.forEach.call(c, function (x) { x.checked = v; }); b.textContent = v ? 'Quitar selección' : 'Seleccionar todos los borradores'; }); })();
</script>
<?php endif; ?>
