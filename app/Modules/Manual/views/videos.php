<?php
/** @var list<array{numero:string,titulo:string,modulo:string}> $catalogo @var array<string,array> $enlaces */
use App\Core\Auth;
use App\Modules\Manual\Videos;
require __DIR__ . '/_estilos.php';
?>
<p class="man-intro">Cada tutorial tiene una dirección fija dentro del sitio (por ejemplo <code>/ayuda/video/7</code>). La ayuda, las páginas y el PDF enlazan a esa dirección; aquí solo se pega la dirección real de YouTube a la que debe llevar. Cuando se vuelve a subir un video, basta cambiarlo aquí: no hay que tocar ninguna página ni rehacer el PDF.</p>
<p class="man-intro">Solo se aceptan direcciones de YouTube (<code>youtube.com</code> o <code>youtu.be</code>). Deja el cuadro vacío para quitar el enlace; entonces el botón mostrará «video en preparación».</p>

<form method="post" action="<?= e(url('manual/videos')) ?>">
  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <div class="man-tabla">
    <table class="tabla">
      <thead>
        <tr><th>#</th><th>Tutorial</th><th>Enlace de YouTube</th><th>Probar</th></tr>
      </thead>
      <tbody>
        <?php foreach ($catalogo as $g): $c = $g['numero']; $url = (string) ($enlaces[$c]['url'] ?? ''); ?>
        <tr>
          <td><?= e($c) ?></td>
          <td>
            <?= e($g['titulo']) ?>
            <input type="hidden" name="titulo[<?= e($c) ?>]" value="<?= e($g['titulo']) ?>">
          </td>
          <td>
            <input type="url" name="url[<?= e($c) ?>]" value="<?= e($url) ?>" inputmode="url" placeholder="https://youtu.be/…" style="width:100%;min-width:220px" aria-label="Enlace de YouTube del tutorial <?= e($g['titulo']) ?>">
          </td>
          <td><a class="enlace" href="<?= e(Videos::enlace($c)) ?>" target="_blank" rel="noopener">Abrir</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p style="margin-top:16px"><button class="btn" type="submit">Guardar enlaces</button></p>
</form>
