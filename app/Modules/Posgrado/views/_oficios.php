<?php
/**
 * Oficios y formatos que generó la plataforma, para descargarlos y dar seguimiento (nunca se vuelven a subir): cada uno queda
 * completo cuando firman quienes deben firmarlo. Abajo, el expediente digital en un ZIP.
 * @var array $t @var array $firmas
 */
use App\Modules\Posgrado\PosgradoAccess;
use App\Modules\Posgrado\PosgradoRepository;
use App\Modules\Posgrado\Services\Firmas;

$personal = PosgradoAccess::esPersonal();
$completa = $personal || PosgradoAccess::esDueno($t);
$oficios = PosgradoRepository::generadosVigentes((int) $t['id']);
if (!$oficios && !$completa) {
    return;
}
?>
<section class="tarjeta" id="oficios">
  <h3 class="pos-sub" style="margin-top:0">Oficios y formatos generados</h3>
  <?php if (!$oficios): ?><p class="texto-secundario">Aún no se genera ninguno. Aparecerán aquí conforme avance tu trámite.</p>
  <?php else: ?>
    <div class="tabla-contenedor"><table class="tabla">
      <thead><tr><th>Documento</th><th>Firmas</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($oficios as $clave => $g):
          $lista = $firmas[$clave]['firmas'] ?? [];
          $hechas = count(array_filter($lista, static fn(array $f): bool => $f['estado'] === 'firmada'));
          // Lo que firma la Coordinación se entrega al egresado hasta que está firmado.
          $espera = !$personal && array_filter($lista, static fn(array $f): bool => in_array($f['rol'], ['coordinacion', 'direccion_fi'], true) && $f['estado'] === 'pendiente'); ?>
        <tr>
          <td><?= e((string) ($g['nombre'] ?? Firmas::nombreDocumento((string) $clave))) ?></td>
          <td><?php if (!$lista): ?>No lleva<?php elseif ($hechas === count($lista)): ?><span class="pos-estado pos-e-ok">Completo</span><?php else: ?><span class="pos-estado pos-e-rev"><?= $hechas ?> de <?= count($lista) ?></span><?php endif; ?></td>
          <td><?php if ($espera): ?><span class="texto-secundario">En firma de la Coordinación</span><?php else: ?><a class="btn btn-mini" href="<?= url('posgrado/generado/' . (int) $g['id']) ?>" target="_blank" rel="noopener">Descargar</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
  <?php if ($completa): ?><p style="margin:12px 0 0"><a class="btn" href="<?= url('posgrado/tramite/' . (int) $t['id'] . '/expediente-zip') ?>">Descargar el expediente digital (ZIP)</a></p><?php endif; ?>
</section>
