<?php
/**
 * Un renglón del sínodo. El tipo se elige primero: asesor, coasesor y tutor se llenan con los del egresado; para el NAB se
 * elige de la lista del programa; el profesor externo al programa o el externo a la UAEMéx se buscan por nombre o correo.
 * Espera: $n, $m, $pref (prefijo de data-prof), $rotulo, $nabLista, $comiteJs, $sel.
 */
$tipoActual = (string) ($m['tipo'] ?? '');
?>
<div class="pos-miembro" data-miembro data-comite="<?= e($comiteJs) ?>">
  <span class="pos-n" aria-hidden="true"><?= $n + 1 ?></span>
  <label><?= e($rotulo) ?>: tipo
    <select name="m[<?= $n ?>][tipo]" data-tipo><option value="">Elige…</option><?php foreach (\App\Modules\Posgrado\Catalogo::tiposSinodo() as $k => $v): ?><option value="<?= e($k) ?>"<?= $sel($k, $tipoActual) ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
  <div>
    <label data-caja-nab hidden>Integrante del NAB (elige)
      <select data-nab><option value="">Elige…</option><?php foreach ($nabLista as $x): ?><option value="<?= e($x['email']) ?>" data-nombre="<?= e(\App\Core\Persona::conGrado((string) $x['grado'], (string) $x['nombre'])) ?>"><?= e(\App\Core\Persona::conGrado((string) $x['grado'], (string) $x['nombre'])) ?></option><?php endforeach; ?></select></label>
    <label data-caja-nombre>Nombre con grado<input type="text" name="m[<?= $n ?>][nombre]" maxlength="150" value="<?= e((string) ($m['nombre'] ?? '')) ?>" data-prof="<?= e($pref . $n) ?>" data-prof-con-grado autocomplete="off" placeholder="Escribe el nombre o correo…"></label>
  </div>
  <label>Correo (obligatorio)<input type="email" name="m[<?= $n ?>][correo]" maxlength="120" value="<?= e((string) ($m['correo'] ?? '')) ?>" data-prof-correo="<?= e($pref . $n) ?>" autocomplete="off"></label>
</div>
