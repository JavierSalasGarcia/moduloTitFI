<?php
include __DIR__ . '/_estilos.php';
$enCurso = array_values(array_filter($filas, static fn(array $f): bool => $f['t']['estado'] === 'abierto'));
$otros = array_values(array_filter($filas, static fn(array $f): bool => $f['t']['estado'] !== 'abierto'));
$turnos = ['tuyo' => 'Le toca al egresado', 'personal' => 'Le toca a la Auxiliar de Estudios Avanzados', 'espera' => 'En espera de firmas', 'nadie' => ''];
$nombres = static fn(array $claves): array => array_map(static fn(string $c): string => (string) ($requisitos[$c]['nombre'] ?? $c), $claves);
?>
<p class="texto-secundario">Egresados de posgrado cuya tesis diriges o codiriges (según el correo que capturaron para su director o codirector). Abre su expediente para ver lo que falta, capturar sus datos y subir sus PDF. Pedir el voto, firmar y proponer el sínodo le corresponden al egresado.</p>

<?php if ($enCurso): ?>
<section class="tarjeta" style="margin-bottom:18px">
  <div class="tarjeta-cabecera"><h2>En curso</h2></div>
  <div class="tabla-contenedor"><table class="tabla">
    <thead><tr><th>Egresado</th><th>Momento</th><th>Requisitos</th><th>Lo que falta</th><th>Actualizado</th></tr></thead>
    <tbody>
    <?php foreach ($enCurso as $f): $t = $f['t']; $ev = $f['ev']; $i = $t['datos']['interesado'] ?? []; $paso = $ev['paso']; ?>
      <tr>
        <td><a href="<?= url('posgrado/tramite/' . (int) $t['id']) ?>"><strong><?= e((string) (($i['nombre'] ?? '') !== '' ? $i['nombre'] : $t['alumno_nombre'])) ?></strong></a>
          <br><span class="texto-secundario" style="font-size:12px"><?= e((string) $t['folio']) ?><?= ($i['programa'] ?? '') !== '' ? ' · ' . e((string) $i['programa']) : '' ?> · <?= $t['rol_direccion'] === 'codirector' ? 'Codirección' : 'Dirección' ?></span></td>
        <td><?= e((string) ($momentos[(int) $ev['actual']]['titulo'] ?? '')) ?></td>
        <td><?= (int) $ev['listos'] ?> de <?= (int) $ev['total'] ?></td>
        <td>
          <?php if ($ev['devueltos']): ?><div class="pos-obs" style="margin:0 0 4px">Con observaciones: <?= e(implode(', ', $nombres($ev['devueltos']))) ?></div><?php endif; ?>
          <?php if ($ev['faltanDatos']): ?><div>Faltan datos: <?= e(implode(', ', array_slice($ev['faltanDatos'], 0, 5))) ?><?= count($ev['faltanDatos']) > 5 ? '…' : '' ?></div><?php endif; ?>
          <?php if ($ev['porSubir']): ?><div>Por subir: <?= e(implode(', ', array_slice($nombres($ev['porSubir']), 0, 6))) ?><?= count($ev['porSubir']) > 6 ? '…' : '' ?></div><?php endif; ?>
          <div class="texto-secundario" style="font-size:12px;margin-top:2px"><?= e($turnos[$paso['turno']] ?? '') ?><?= ($turnos[$paso['turno']] ?? '') !== '' ? ': ' : '' ?><?= e((string) $paso['titulo']) ?></div>
        </td>
        <td><?= e(date('d/m/Y', strtotime((string) $t['actualizado_en']))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php else: ?>
  <div class="ux-empty" style="margin-bottom:18px">Ninguno de tus asesorados tiene un trámite de grado en curso.</div>
<?php endif; ?>

<?php if ($otros): ?>
<section class="tarjeta">
  <div class="tarjeta-cabecera"><h2>Concluidos o en pausa</h2></div>
  <div class="tabla-contenedor"><table class="tabla">
    <thead><tr><th>Egresado</th><th>Estado</th><th>Actualizado</th></tr></thead>
    <tbody>
    <?php foreach ($otros as $f): $t = $f['t']; $i = $t['datos']['interesado'] ?? []; ?>
      <tr>
        <td><a href="<?= url('posgrado/tramite/' . (int) $t['id']) ?>"><?= e((string) (($i['nombre'] ?? '') !== '' ? $i['nombre'] : $t['alumno_nombre'])) ?></a>
          <br><span class="texto-secundario" style="font-size:12px"><?= e((string) $t['folio']) ?> · <?= $t['rol_direccion'] === 'codirector' ? 'Codirección' : 'Dirección' ?></span></td>
        <td><?= e((string) ($estados[$t['estado']] ?? ($t['estado'] === 'abandonado' ? 'En pausa' : $t['estado']))) ?><?= !empty($t['resultado']) ? ' · ' . e((string) $t['resultado']) : '' ?></td>
        <td><?= e(date('d/m/Y', strtotime((string) $t['actualizado_en']))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>
