<?php
use App\Core\Auth;
use App\Modules\Posgrado\Catalogo;

include __DIR__ . '/_estilos.php';
?>
<div class="pos-cabecera">
  <div>
    <h1 style="margin:0 0 4px">Posgrado · Copias cotejadas</h1>
    <p class="texto-secundario" style="margin:0">Certificados y cédulas: el egresado ya subió su escaneo; el día de su examen previo compara el original con la copia, séllala y fírmala de cotejo, escanéala y agrégala aquí. Queda registrado tu nombre y el egresado solo la consulta.</p>
  </div>
</div>
<div class="pos-pila">
  <form class="formulario" method="get" action="<?= url('posgrado/copias') ?>" role="search">
    <label>Buscar por folio, nombre, correo o título<input type="search" name="q" value="<?= e($q) ?>" maxlength="80"></label>
    <div class="acciones-formulario"><button class="btn" type="submit">Buscar</button></div>
  </form>
  <?php if (!$filas): ?>
    <p class="texto-secundario"><?= $q !== '' ? 'No hay trámites abiertos que coincidan.' : 'No hay copias pendientes.' ?></p>
  <?php endif; ?>
  <?php foreach ($filas as $f): $t = $f['t']; ?>
    <section class="tarjeta">
      <h2 style="font-size:16px"><?= e((string) ($t['datos']['interesado']['nombre'] ?? $t['alumno_nombre'])) ?> <small class="texto-secundario"><?= e($t['folio']) ?><?= !empty($t['datos']['interesado']['programa']) ? ' · ' . e((string) $t['datos']['interesado']['programa']) : '' ?></small></h2>
      <ul class="pos-lista">
        <?php foreach ($f['docs'] as $r): $doc = $r['doc']; [$clase, $ico, $texto] = Catalogo::estadoDocumento((string) $r['estado']); ?>
          <li class="pos-doc">
            <span class="pos-icono <?= e($clase) ?>" aria-hidden="true"><?= $ico !== '' ? icono($ico, 18) : '' ?></span>
            <div>
              <h4><?= e($r['nombre']) ?> <span class="pos-estado <?= e($clase) ?>"><?= e($r['estado'] === 'pendiente' ? 'Sin subir' : $texto) ?></span></h4>
              <?php if ($doc && !empty($doc['cotejado_en'])): ?><p class="pos-legal">Cotejado por <?= e((string) $doc['cotejo_nombre']) ?> · <?= e(fecha_corta((string) $doc['cotejado_en'])) ?></p>
              <?php elseif ($doc): ?><p class="pos-legal">Subido por <?= e((string) $doc['subido_nombre']) ?> · <?= e(fecha_corta((string) $doc['creado_en'])) ?></p><?php endif; ?>
              <?php if ($r['estado'] === 'devuelto' && !empty($doc['comentario'])): ?><div class="pos-obs"><strong>Devuelto:</strong> <?= e((string) $doc['comentario']) ?></div><?php endif; ?>
            </div>
            <div class="pos-doc-acciones">
              <?php if ($doc && !empty($doc['ruta'])): ?><a class="btn btn-mini" href="<?= url('posgrado/copias/documento/' . (int) $doc['id']) ?>" target="_blank" rel="noopener">Ver PDF</a><?php endif; ?>
              <form method="post" enctype="multipart/form-data" action="<?= url('posgrado/copias/' . (int) $t['id'] . '/' . $r['clave']) ?>">
                <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                <input type="file" name="archivo" accept=".pdf,application/pdf" data-sin-mejora data-max-mb="<?= (int) $maxMb ?>" required aria-label="Copia cotejada: <?= e($r['nombre']) ?>">
                <button class="btn btn-mini <?= $r['listo'] ? '' : 'btn-primario' ?>" type="submit"><?= $doc ? 'Reemplazar' : 'Subir copia cotejada' ?></button>
              </form>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endforeach; ?>
</div>
