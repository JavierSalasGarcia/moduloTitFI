<?php
/**
 * Lista de documentos que faltan en todas las etapas, para subirlos en cualquier orden, y el botón «Enviar a validación».
 * Variables: $flujo, $t, $base, $captura (bool).
 */
use App\Core\Auth;

$csrfChk = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$grupos = ['devueltos' => [], 'subir' => [], 'enviar' => [], 'linea' => [], 'revision' => []];
$presenciales = [];
foreach ($flujo['etapas'] as $x) {
    foreach ($x['docs_estado'] ?? [] as $dc => $info) {
        if ($info['ok']) {
            continue;
        }
        $d = $info['def'];
        $est = $info['estado'];
        // El protocolo abre revisión de la comisión al enviarse: se sube en su etapa.
        $subible = empty($d['generado']) && empty($d['oficio']) && ($d['validacion'] ?? '') !== 'comision' && $dc !== 'protocolo_firmado';
        $g = match (true) {
            $est === 'rechazado' => 'devueltos',
            $est === 'borrador' => 'enviar',
            $est === 'pendiente' => $subible ? 'subir' : 'linea',
            default => 'revision',
        };
        $grupos[$g][] = ['etapa' => $x['clave'], 'doc' => $dc, 'def' => $d, 'fila' => $info['fila'], 'subible' => $subible];
    }
    if ($x['situacion'] !== 'completa') {
        foreach ($x['presencial'] ?? [] as $l) {
            $presenciales[] = $l;
        }
    }
}
$titulos = [
    'devueltos' => 'Corrige y vuelve a subir',
    'subir' => 'Te falta subir',
    'enviar' => 'Subidos, sin enviar',
    'linea' => 'Se generan y firman en la plataforma, en su etapa',
    'revision' => 'En revisión o en firma',
];
$faltan = array_sum(array_map('count', $grupos));
$porEnviar = count($grupos['enviar']);
?>
<section class="tarjeta" id="checklist" aria-labelledby="chk-titulo">
  <h2 id="chk-titulo" style="font-size:16px">Documentos que te faltan <span class="texto-secundario" style="font-weight:400"><?= $faltan ?></span></h2>
  <p class="texto-secundario" style="margin:0 0 8px">Súbelos en el orden que quieras, conforme los tengas. Titulación los revisa cuando pulses «Enviar a validación»; si alguno tiene algo mal, te dirá por qué, lo corriges y lo envías de nuevo.</p>
  <?php if (!$faltan): ?><p class="tit-ok">No te falta ningún documento.</p><?php endif; ?>
  <?php foreach ($titulos as $g => $titulo): if (!$grupos[$g]) { continue; } ?>
    <details <?= in_array($g, ['devueltos', 'enviar', 'subir'], true) ? 'open' : '' ?> style="margin-bottom:6px">
      <summary><strong><?= e($titulo) ?></strong> (<?= count($grupos[$g]) ?>)</summary>
      <?php foreach ($grupos[$g] as $x): $d = $x['def']; ?>
        <div class="tit-doc">
          <div>
            <a href="<?= url($base . '?etapa=' . $x['etapa']) ?>#doc-<?= e($x['doc']) ?>"><?= e($d['nombre']) ?></a>
            <?php if (!empty($d['cotejo'])): ?> <span class="tit-chip <?= !empty($x['fila']['cotejo_en']) ? 'ok' : 'rev' ?>"><?= !empty($x['fila']['cotejo_en']) ? 'Original cotejado' : 'Falta cotejar el original' ?></span><?php endif; ?>
            <?php if (!empty($d['condicion'])): ?><p class="nota"><em><?= e($d['condicion']) ?></em></p><?php endif; ?>
            <?php if ($g === 'devueltos' && !empty($x['fila']['comentario'])): ?><div class="tit-obs"><strong>Por qué se devolvió:</strong> <?= e((string) $x['fila']['comentario']) ?></div><?php endif; ?>
            <?php if ($g === 'enviar'): ?><p class="nota"><?= e((string) $x['fila']['nombre_original']) ?> · subido por <?= e((string) $x['fila']['subido_nombre']) ?></p><?php endif; ?>
          </div>
          <div>
            <?php if ($captura && $x['subible'] && $g !== 'revision'): ?>
              <form method="post" enctype="multipart/form-data" action="<?= url($base . '/documento/' . $x['etapa'] . '/' . $x['doc']) ?>">
                <?= $csrfChk ?><input type="hidden" name="volver" value="checklist">
                <input type="file" name="archivo" accept="application/pdf,.pdf" data-sin-mejora required aria-label="PDF de <?= e($d['nombre']) ?>">
                <button class="btn btn-mini" type="submit"><?= $g === 'enviar' ? 'Reemplazar' : 'Subir PDF' ?></button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </details>
  <?php endforeach; ?>
  <?php if (!empty($flujo['por_cotejar'])): ?>
    <div class="tit-aviso" id="cotejo-originales"><strong>Originales por cotejar (<?= count($flujo['por_cotejar']) ?>):</strong> <?= e(implode('; ', $flujo['por_cotejar'])) ?>.
      <br><?= e(\App\Modules\Titulacion\Catalogo::AVISO_COTEJO) ?></div>
  <?php endif; ?>
  <?php if ($presenciales): ?>
    <details style="margin-bottom:6px"><summary><strong>Entregas en persona (no se suben)</strong></summary>
      <ul class="tit-lista-simple"><?php foreach (array_unique($presenciales) as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul></details>
  <?php endif; ?>
  <?php if ($captura && $porEnviar): ?>
    <form method="post" action="<?= url($base . '/enviar') ?>" style="margin-top:10px"><?= $csrfChk ?>
      <button class="btn btn-primario" type="submit">Enviar a validación (<?= $porEnviar ?>)</button></form>
  <?php endif; ?>
</section>
