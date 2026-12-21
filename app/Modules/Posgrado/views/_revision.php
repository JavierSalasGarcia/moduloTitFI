<?php
/**
 * Formato 26 (revisión para autorización de evaluación de grado): casillas que marca la Auxiliar de Estudios Avanzados. Traza FI sugiere las
 * que ya respaldan sus registros. Espera: $t, $ev, $generado, $opera.
 */
use App\Core\Auth;
use App\Modules\Posgrado\Catalogo;

$marcasRev = (array) ($ev['hitos']['revision']['datos']['marcas'] ?? []);
$sugeridas = Catalogo::revisionSugerida($ev);
$guardado = isset($ev['hitos']['revision']);
$totalRev = count(Catalogo::casillasRevision());
$marcadas = count(array_filter($marcasRev));
?>
<?php if ($generado): ?><a class="btn btn-mini" href="<?= url('posgrado/generado/' . (int) $generado['id']) ?>" target="_blank" rel="noopener">Ver PDF</a><?php endif; ?>
<?php if ($guardado): ?><span class="pos-estado <?= $marcadas === $totalRev ? 'pos-e-ok' : 'pos-e-pend' ?>"><?= $marcadas ?> de <?= $totalRev ?> casillas</span><?php endif; ?>
<?php if ($t['estado'] === 'abierto' && $opera): ?>
  <details class="pos-reemplazar" <?= $guardado ? '' : 'open' ?> style="flex-basis:100%">
    <summary><?= $guardado ? 'Revisar las casillas y volver a emitir' : 'Llenar el formato de revisión' ?></summary>
    <form method="post" action="<?= url('posgrado/gestion/' . (int) $t['id'] . '/revision') ?>">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <?php foreach (['sicde' => 'Revisión en SICDE', 'documental' => 'Revisión documental'] as $grupo => $rotulo): ?>
        <fieldset class="pos-fieldset"><legend><?= e($rotulo) ?></legend>
          <?php foreach (Catalogo::REVISION[$grupo] as $k => $texto): $marcar = $guardado ? !empty($marcasRev[$k]) : isset($sugeridas[$k]); ?>
            <label style="display:flex;gap:8px;align-items:flex-start;margin:4px 0"><input type="checkbox" name="casilla[<?= e($k) ?>]" value="1" <?= $marcar ? 'checked' : '' ?> style="margin-top:3px">
              <span><?= nl2br(e($texto)) ?><?php if (isset($sugeridas[$k])): ?><br><small class="texto-secundario">Traza FI: <?= e($sugeridas[$k]) ?>.</small><?php endif; ?></span></label>
          <?php endforeach; ?>
        </fieldset>
      <?php endforeach; ?>
      <p class="pos-nota">De faltar cualquiera de los puntos, el examen definitivo no puede programarse. Puedes emitirlo con casillas pendientes y volver a emitirlo al completarlas.</p>
      <button class="btn btn-mini btn-primario" type="submit"><?= $generado ? 'Guardar y volver a emitir' : 'Guardar y emitir para firma' ?></button>
    </form>
  </details>
<?php endif; ?>
