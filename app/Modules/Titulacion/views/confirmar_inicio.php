<?php
use App\Core\Auth;
include __DIR__ . '/_estilos.php';
?>
<section class="tarjeta tit-confirma" aria-labelledby="tit-inicio-t">
  <h2 id="tit-inicio-t">¿Iniciar tu trámite de titulación?</h2>
  <p class="tit-lead">Se abrirá un trámite a tu nombre con la opción «<?= e($m['nombre']) ?>»<?= $variante !== null ? ' (' . e($m['variantes'][$variante]) . ')' : '' ?>.</p>
  <?php if ($carrera !== ''): ?><p>Carrera registrada en tu perfil: <strong><?= e($carrera) ?></strong>.</p><?php endif; ?>
  <p>Solo puedes tener una modalidad activa a la vez.</p>
  <form method="post" action="<?= url('titulacion/licenciatura/modalidad/' . $clave) ?>">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <input type="hidden" name="acepto" value="1">
    <input type="hidden" name="confirmo_inicio" value="1">
    <?php if ($variante !== null): ?><input type="hidden" name="variante" value="<?= e($variante) ?>"><?php endif; ?>
    <div class="tit-acciones" style="margin-top:14px">
      <button class="tit-boton" type="submit">Sí, iniciar mi trámite</button>
      <a class="btn" href="<?= url('titulacion/licenciatura/modalidad/' . $clave) ?>">No, volver</a>
    </div>
  </form>
</section>
