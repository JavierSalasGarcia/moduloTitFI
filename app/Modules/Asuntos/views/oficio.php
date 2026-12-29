<?php /** Primer oficio desde el QR: no dice si la hoja ya tiene un caso. @var string $folio @var array $oficina */ ?>
<div class="expediente">
  <section class="tarjeta">
    <h2><?= icono('enviar', 18) ?> Envía tu oficio</h2>
    <p>Escribe aquí tu oficio para la <?= e($oficina['nombre']) ?>, revísalo y fírmalo en la pantalla. No necesitas imprimir nada. Después podrás ver el seguimiento volviendo a escanear el código de tu hoja.</p>
    <?php require __DIR__ . '/_oficio.php'; ?>
  </section>
</div>
<?php require __DIR__ . '/_comun.php'; ?>
