<?php /** @var array $periodos @var string $periodo @var string $codigo @var string $nombre */ ?>
<style>.mq{text-align:center;padding:26px;max-width:420px;margin:0 auto}.mq svg{width:250px;height:auto;max-width:100%}.mq code{font-size:18px;letter-spacing:.08em}
@media print{body *{visibility:hidden}.mq,.mq *{visibility:visible}.mq{position:absolute;left:0;top:0;width:8.5cm;padding:.4cm;border:1px dashed #999}.mq svg{width:5cm}.no-print{display:none!important}}</style>
<p class="no-print"><a href="<?= url('herramientas/mis-asistencias') ?>">← Mis asistencias</a></p>
<section class="card mq">
  <h3 style="margin:0"><?= e($nombre) ?></h3><p class="texto-suave" style="margin:4px 0">Asistencias · Semestre <?= e($periodo) ?></p>
  <div id="mq" role="img" aria-label="Mi QR de asistencias"></div>
  <p style="margin:4px 0 14px"><code><?= e(implode(' ', str_split($codigo, 4))) ?></code></p>
  <div class="no-print"><button class="btn btn-primario" onclick="print()">Imprimir</button>
  <?php foreach ($periodos as $p) if ($p !== $periodo): ?> <a class="btn" href="<?= url('herramientas/mi-qr?semestre=' . $p) ?>">Ver el de <?= e($p) ?></a><?php endif; ?>
  <p class="texto-suave" style="margin-bottom:0">Es el mismo todo el semestre y sirve con todos tus profesores. Llévalo impreso o en el celular, y no lo compartas.</p></div>
</section>
<script src="<?= url('assets/vendor/qrcode/qrcode.js') ?>"></script>
<script>(function(){var q=qrcode(1,'Q');q.addData(<?= json_js($codigo) ?>,'Alphanumeric');q.make();document.getElementById('mq').innerHTML=q.createSvgTag({cellSize:8,margin:32,scalable:true})})();</script>
