<?php
/** @var list<array{numero:string,titulo:string,modulo:string}> $catalogo @var array<string,array> $enlaces */
use App\Core\Auth;
use App\Modules\Manual\Videos;
require __DIR__ . '/_estilos.php';
?>
<p class="man-intro">Cada tutorial tiene una dirección fija dentro del sitio. La ayuda y las páginas enlazan a esa dirección, que en computadora lleva al video horizontal y en celular al vertical; el PDF muestra los dos para elegir. Aquí se pegan las direcciones reales de YouTube. Cuando se vuelve a subir un video, basta cambiarlas aquí: no hay que tocar ninguna página ni rehacer el PDF.</p>
<p class="man-intro">Solo se aceptan direcciones de YouTube (<code>youtube.com</code> o <code>youtu.be</code>). Si solo hay uno de los dos, se usa ese en ambos casos; si no hay ninguno, el botón muestra «video en preparación».</p>

<form method="post" action="<?= e(url('manual/videos')) ?>">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <div class="man-tabla">
    <table class="tabla">
      <thead>
        <tr><th>#</th><th>Tutorial</th><th>Horizontal (computadora)</th><th>Vertical (celular)</th><th>Probar</th></tr>
      </thead>
      <tbody>
        <?php foreach ($catalogo as $g): $c = $g['numero']; $url = (string) ($enlaces[$c]['url'] ?? ''); $vertical = (string) ($enlaces[$c]['url_vertical'] ?? ''); ?>
        <tr>
          <td><?= e($c) ?></td>
          <td>
            <?= e($g['titulo']) ?>
            <input type="hidden" name="titulo[<?= e($c) ?>]" value="<?= e($g['titulo']) ?>">
          </td>
          <td>
            <input type="url" name="url[<?= e($c) ?>]" value="<?= e($url) ?>" inputmode="url" placeholder="https://youtu.be/…" style="width:100%;min-width:220px" aria-label="Video horizontal del tutorial <?= e($g['titulo']) ?>">
          </td>
          <td>
            <input type="url" name="url_vertical[<?= e($c) ?>]" value="<?= e($vertical) ?>" inputmode="url" placeholder="https://youtube.com/shorts/…" style="width:100%;min-width:220px" aria-label="Video vertical del tutorial <?= e($g['titulo']) ?>">
          </td>
          <td style="white-space:nowrap"><a class="enlace" href="<?= e(Videos::enlace($c) . '?f=h') ?>" target="_blank" rel="noopener">Horizontal</a> · <a class="enlace" href="<?= e(Videos::enlace($c) . '?f=v') ?>" target="_blank" rel="noopener">Vertical</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p style="margin-top:16px"><button class="btn" type="submit">Guardar enlaces</button></p>
</form>
