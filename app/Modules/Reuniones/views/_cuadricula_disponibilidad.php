<?php
/**
 * Cuadrícula de disponibilidad de quien responde: se marcan todas las franjas en las que SÍ puede y se guarda una sola vez.
 * Variables: $horarios (id, inicio, fin, disponibles, mi_estado), $accion (URL), $totalInvitados, $conCsrf (bool).
 */
$porDia = [];
foreach ($horarios as $h) $porDia[date('Y-m-d', strtotime($h['inicio']))][] = $h;
ksort($porDia);
$yaRespondio = (bool) array_filter($horarios, static fn (array $h): bool => $h['mi_estado'] !== null);
$dias = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
?>
<style>
  .disp-dias{display:flex;gap:12px;overflow-x:auto;padding-bottom:10px;margin:12px 0}
  .disp-dia{flex:1;min-width:150px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden}
  .disp-dia-cab{display:flex;justify-content:space-between;align-items:center;gap:6px;background:#e2e8f0;padding:6px 8px;font-size:13px;font-weight:700;color:#334155}
  .disp-dia-cab button{font-size:11px;background:#fff;border:1px solid #cbd5e1;border-radius:4px;padding:2px 6px;cursor:pointer}
  .disp-franja{position:relative;display:block;margin:8px}
  .disp-franja input{position:absolute;opacity:0;inset:0;width:100%;height:100%;margin:0;cursor:pointer}
  .disp-franja span{display:flex;justify-content:space-between;gap:6px;padding:10px 8px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:#475569;font-size:12px;font-weight:500}
  .disp-franja input:checked + span{background:#2563eb;border-color:#1d4ed8;color:#fff}
  .disp-franja input:checked + span::before{content:"✓ "}
  .disp-franja input:focus-visible + span{outline:3px solid #93c5fd;outline-offset:1px}
  .disp-franja.coincide span{box-shadow:inset 0 0 0 2px #22c55e}
  .disp-barra{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
</style>
<form method="post" action="<?= e($accion) ?>" data-disponibilidad>
  <?php if (!empty($conCsrf)): ?><input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>"><?php endif; ?>
  <div class="disp-barra">
    <button type="button" class="btn btn-mini" data-disp="todas">Puedo en todas</button>
    <button type="button" class="btn btn-mini" data-disp="ninguna">Limpiar</button>
    <span class="texto-secundario" data-disp-contador aria-live="polite"></span>
  </div>
  <div class="disp-dias">
    <?php foreach ($porDia as $fecha => $slots): $t = strtotime($fecha); ?>
      <div class="disp-dia">
        <div class="disp-dia-cab"><span><?= e($dias[(int) date('w', $t)] . ' ' . date('d/m', $t)) ?></span><button type="button" data-disp-dia title="Marcar o desmarcar todo el día">día</button></div>
        <?php foreach ($slots as $h):
            $votos = (int) $h['disponibles'] + 1;   // el presidente cuenta como disponible
            $marcada = $h['mi_estado'] === 'disponible'; ?>
          <label class="disp-franja<?= $votos >= (int) $totalInvitados ? ' coincide' : '' ?>">
            <input type="checkbox" name="disponibles[]" value="<?= (int) $h['id'] ?>"<?= $marcada ? ' checked' : '' ?>>
            <span><b><?= e(date('H:i', strtotime($h['inicio']))) ?> – <?= e(date('H:i', strtotime($h['fin']))) ?></b><small><?= $votos ?>/<?= (int) $totalInvitados ?></small></span>
          </label>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="texto-secundario" style="margin:0 0 10px">Marca solo las franjas en las que <b>sí puedes</b>; las demás se guardan como «no puedo». El borde verde indica que coinciden todas las personas.</p>
  <button class="btn btn-primario" type="submit"><?= $yaRespondio ? 'Actualizar mi disponibilidad' : 'Guardar mi disponibilidad' ?></button>
</form>
<script>
(() => {
  const form = document.currentScript.previousElementSibling;
  const cajas = () => [...form.querySelectorAll('input[name="disponibles[]"]')];
  const contar = () => { const n = cajas().filter(c => c.checked).length; form.querySelector('[data-disp-contador]').textContent = 'Marcaste ' + n + ' de ' + cajas().length + ' franjas'; };
  form.addEventListener('change', contar);
  form.querySelector('[data-disp="todas"]').addEventListener('click', () => { cajas().forEach(c => c.checked = true); contar(); });
  form.querySelector('[data-disp="ninguna"]').addEventListener('click', () => { cajas().forEach(c => c.checked = false); contar(); });
  form.querySelectorAll('[data-disp-dia]').forEach(b => b.addEventListener('click', () => {
    const del = [...b.closest('.disp-dia').querySelectorAll('input')]; const todas = del.every(c => c.checked);
    del.forEach(c => c.checked = !todas); contar();
  }));
  contar();
})();
</script>
