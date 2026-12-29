<?php
/** Función que pinta una lista de archivos del caso: miniatura de las imágenes y enlace de descarga, con autor y fecha. @var array $oficina */
use App\Modules\Asuntos\AsuntosController;

return static function (array $lista) use ($oficina): void { ?>
  <ul class="adjuntos">
    <?php foreach ($lista as $a): $enlace = url_archivo('fila/' . $oficina['ruta'] . '/archivo/' . (int) $a['id']); ?>
      <li>
        <?php if (AsuntosController::tipoImagen((string) $a['ruta']) !== ''): ?>
          <a class="miniatura" href="<?= e($enlace) ?>?ver=1" data-ver data-descarga="<?= e($enlace) ?>">
            <img src="<?= e($enlace) ?>?ver=1" alt="<?= e($a['nombre_original']) ?>" loading="lazy">
          </a>
        <?php endif; ?>
        <a class="adjunto-nombre" href="<?= e($enlace) ?>" download>Descargar <?= e($a['nombre_original']) ?></a>
        <span class="texto-secundario"><?= e($a['autor']) ?> · <?= e(fecha_corta($a['creado_en'])) ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
<?php };
