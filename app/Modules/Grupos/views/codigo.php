<?php /** @var array $g @var string $enlace */ ?>
<style>.cg{text-align:center;padding:28px;max-width:620px;margin:0 auto}.cg svg{width:min(360px,76vw);height:auto}.cg b{display:block;font:700 clamp(38px,11vw,64px)/1.1 ui-monospace,Consolas,monospace;letter-spacing:.14em;color:var(--verde-900)}@media print{.no-print,.lateral,.barra-superior,nav{display:none!important}}</style>
<p class="no-print"><a href="<?= url('acuerdos-evaluacion/' . (int) $g['id']) ?>">← Volver al grupo</a></p>
<section class="card cg">
  <h2 style="margin:0"><?= e($g['materia']) ?></h2><p class="texto-suave">Grupo <?= e($g['grupo']) ?> · <?= e($g['periodo']) ?></p>
  <div id="cg-qr" role="img" aria-label="QR para unirse al grupo"></div>
  <b><?= e($g['codigo']) ?></b>
  <p>Escanea el QR con la cámara del celular, o entra a Traza FI → Herramientas → Mis asistencias → «Unirme a un grupo» y escribe el código.</p>
  <?php if (!$g['abierto']): ?><p class="flash flash-alerta no-print">El código está cerrado: ábrelo desde el grupo para recibir solicitudes.</p><?php endif; ?>
  <button class="btn no-print" onclick="print()">Imprimir</button>
</section>
<script src="<?= url('assets/vendor/qrcode/qrcode.js') ?>"></script>
<script>(function(){var q=qrcode(0,'M');q.addData(<?= json_js($enlace) ?>);q.make();document.getElementById('cg-qr').innerHTML=q.createSvgTag({cellSize:6,margin:12,scalable:true})})();</script>
