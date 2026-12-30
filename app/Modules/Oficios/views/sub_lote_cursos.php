<?php
/** Quién dio por recibido su oficio y a cuáles cursos asistirá. @var string $clave @var string $asunto @var array $r (LoteController::cursos) */
use App\Modules\Oficios\Services\Cursos;
$lista = static function (array $l): void { ?><ul style="margin:8px 0 0;padding-left:20px;columns:2 260px"><?php foreach ($l as $id => $n): ?><li><a href="<?= e(url('oficios/subdireccion/' . (int) $id)) ?>"><?= e($n) ?></a></li><?php endforeach; ?></ul><?php };
?>
<p style="margin:0 0 10px"><a href="<?= e(url('oficios/subdireccion')) ?>">← Oficios</a></p>
<section class="card">
  <h2 style="margin:0 0 4px;font-size:24px">Recibidos y cursos elegidos</h2>
  <p class="texto-suave" style="margin:0 0 12px"><?= e($asunto) ?> · lote <?= e($clave) ?></p>
  <p style="margin:0">De <strong><?= $r['total'] ?></strong> oficios, <strong><?= $r['recibidos'] ?></strong> están confirmados de recibido y <strong><?= $r['eligieron'] ?></strong> ya tienen cursos elegidos.<?php if ($r['firmados'] < $r['total']): ?> El enlace de cada profesor funciona cuando su oficio está firmado y a partir de la fecha del oficio; hay <?= $r['total'] - $r['firmados'] ?> sin firmar.<?php endif; ?></p>
</section>
<div class="card sin-relleno tabla-contenedor">
  <table class="tabla">
    <thead><tr><th>Curso</th><th>Inicia</th><th>Asistirán</th></tr></thead>
    <tbody><?php foreach ($r['cursos'] as $c): ?>
      <tr><td><strong><?= e($c['titulo']) ?></strong><br><small class="texto-suave">Línea <?= e(mb_strtolower((string) $c['linea'])) ?> · <?= e(Cursos::detalle($c)) ?></small></td>
        <td><?= e(date('d/m/Y', strtotime((string) $c['inicio']))) ?></td>
        <td><?php if ($c['personas']): ?><details><summary style="cursor:pointer"><?= count($c['personas']) ?></summary><?php $lista($c['personas']); ?></details><?php else: ?>0<?php endif; ?></td></tr>
    <?php endforeach; ?></tbody>
  </table>
</div>
<?php foreach (['sin_elegir' => 'Confirmaron de recibido y no han elegido cursos', 'sin_recibir' => 'No han confirmado de recibido'] as $k => $t): if ($r[$k]): ?>
<section class="card"><details><summary style="cursor:pointer"><strong><?= e($t) ?></strong> (<?= count($r[$k]) ?>)</summary><?php $lista($r[$k]); ?></details></section>
<?php endif; endforeach; ?>
