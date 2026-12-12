<?php
/**
 * Recomendación dentro de un trámite de titulación o grado. Espera $programaLibros (id del programa; 0 si no se conoce)
 * y $donante (id de la cuenta del trámite).
 */
$donadas = \App\Modules\Libros\Services\Libros::deUsuario((int) $donante);
?>
<div class="tit-aviso" style="background:var(--oro-050);border-left:4px solid var(--oro);padding:10px 12px;border-radius:4px;margin:0 0 14px">
  <?php if ($donadas): ?>
    <strong>La Biblioteca ya registró tu donación</strong> de «<?= e($donadas[0]['titulo']) ?>» (<?= e(date('d/m/Y', strtotime((string) $donadas[0]['fecha']))) ?>). Ese registro no caduca, aunque te titules años después: cuando llegues al requisito, sube a tu trámite el documento que te entregó la Biblioteca.
  <?php else: ?>
    <?php include __DIR__ . '/_consejo.php'; ?>
    <a href="<?= url('titulacion/libros' . ((int) $programaLibros > 0 ? '?programa=' . (int) $programaLibros : '')) ?>">Ver la lista de libros</a>.
  <?php endif; ?>
</div>
