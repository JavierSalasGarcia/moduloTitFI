<?php
/**
 * Donación de libros dentro de un trámite de titulación (licenciatura) o grado (posgrado). La ven el alumno, su asesor o
 * director y su coasesor o codirector. Espera:
 *   $donante        id de la cuenta del trámite
 *   $nivelLibros    'licenciatura' | 'posgrado': solo cuentan las donaciones de ese nivel (quien donó en su licenciatura
 *                   dona otro libro para su grado de posgrado)
 *   $programaLibros id del programa para el enlace a la lista (0: el de la cuenta del alumno)
 *   $consejoLibros  true mientras el requisito no esté validado: sin registro, se muestra el consejo de compra
 *   $esDuenoLibros  true si quien ve es el propio alumno (cambia «tu» por «el alumno»)
 */
$nivelLibros = in_array($nivelLibros ?? '', ['licenciatura', 'posgrado'], true) ? $nivelLibros : null;
$donadas = \App\Modules\Libros\Services\Libros::deUsuario((int) $donante, $nivelLibros);
$esDuenoLibros = $esDuenoLibros ?? true;
$consejoLibros = $consejoLibros ?? true;
if ((int) ($programaLibros ?? 0) <= 0) {
    $programaLibros = (int) \App\Core\Database::valor('SELECT programa_id FROM usuarios WHERE id = ?', [(int) $donante]);
}
?>
<?php if ($donadas): ?>
<div class="tit-aviso" id="donacion-libro" style="background:var(--verde-050);border-left:4px solid var(--verde-700);padding:10px 12px;border-radius:4px;margin:0 0 14px">
  <strong>Registro de la Biblioteca: donación de libro<?= $nivelLibros === 'posgrado' ? ' para el grado' : ($nivelLibros === 'licenciatura' ? ' para el título' : '') ?></strong>
  <ul style="margin:6px 0 4px;padding-left:20px">
    <?php foreach ($donadas as $d): ?>
      <li>«<?= e($d['titulo']) ?>»<?= $d['autor'] !== '' ? ', ' . e($d['autor']) : '' ?> · <?= e($d['programa']) ?> · <?= e(date('d/m/Y', strtotime((string) $d['fecha']))) ?>
        <?php if ($d['cuenta'] !== '' || $d['nombre'] !== ''): ?><br><span class="texto-secundario">Registrada a nombre de <?= e($d['nombre'] !== '' ? $d['nombre'] : '—') ?><?= $d['cuenta'] !== '' ? ', cuenta ' . e($d['cuenta']) : '' ?></span><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
  <span class="texto-secundario">El registro no caduca. La Biblioteca entrega además un comprobante en papel: <?= $esDuenoLibros ? 'súbelo' : 'el alumno lo sube' ?> a este trámite cuando llegue ese requisito.</span>
</div>
<?php elseif ($consejoLibros): ?>
<div class="tit-aviso" style="background:var(--oro-050);border-left:4px solid var(--oro);padding:10px 12px;border-radius:4px;margin:0 0 14px">
  <?php if ($esDuenoLibros): ?>
    <?php include __DIR__ . '/_consejo.php'; ?>
  <?php else: ?>
    <strong>La Biblioteca aún no registra la donación de libro<?= $nivelLibros === 'posgrado' ? ' para el grado' : '' ?>.</strong> Es requisito para <?= $nivelLibros === 'posgrado' ? 'obtener el grado' : 'titularse' ?>; conviene recomendar al alumno que lo compre con anticipación (los de importación tardan semanas o meses).<?= $nivelLibros === 'posgrado' ? ' La donación hecha en licenciatura no cuenta para el grado.' : '' ?>
  <?php endif; ?>
  <?php if (\App\Modules\Libros\LibrosAccess::puedeVer()): ?><a href="<?= url('titulacion/libros' . ((int) $programaLibros > 0 ? '?programa=' . (int) $programaLibros : '')) ?>">Ver la lista de libros</a>.<?php endif; ?>
</div>
<?php endif; ?>
