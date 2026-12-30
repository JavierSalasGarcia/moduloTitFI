<?php
/** @var array $f @var int $anio @var string $codigo @var bool $cerrada @var bool $gestiona @var array $postulaciones @var ?array $mia @var array $integrantes @var ?array $relacionadas @var bool $participa */
use App\Core\Auth;
use App\Modules\Acreditaciones\Seguimiento;
require __DIR__ . '/_estilos.php';
$prog = $f['programa']; $perfil = $f['perfil']; $crit = $f['criterio'];
$accion = url('acreditaciones/c/' . $codigo);
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$formatos = [];
foreach ($perfil['formatos'] as $x) { if (in_array($x['clave'], $crit['formatos'], true)) { $formatos[$x['clave']] = $x['nombre']; } }
?>
<?php \App\Core\Portada::desde(__DIR__ . '/_portada_ficha.php', get_defined_vars()); ?>
<p class="acr-intro"><strong><?= e($prog['nombre']) ?></strong> · <?= e($perfil['siglas']) ?>, <?= e($perfil['marco']) ?>. Ficha <strong><?= e($prog['siglas'] . ' ' . $crit['num']) ?></strong>, código <strong><?= e($codigo) ?></strong>. Comisión de febrero de <?= (int) $anio ?> a enero de <?= (int) $anio + 1 ?>.</p>
<p class="acr-linea"><a class="btn" href="<?= e(url('acreditaciones/catalogo')) ?>">Catálogo completo</a>
<?php if ($participa || $gestiona): ?><a class="btn" href="<?= e(url('acreditaciones/programa/' . $prog['id'] . '/' . $perfil['clave'] . '/' . str_replace('.', '-', $crit['num']) . '?anio=' . $anio)) ?>">Evidencias y corte del criterio</a><?php endif; ?></p>

<?php if (!$cerrada): ?>
<div class="acr-caja">
  <h3>Postulación abierta</h3>
  <?php if ($mia && $mia['estado'] === 'propuesta'): ?>
    <p>Te postulaste como <strong><?= e($mia['papel']) ?></strong><?= $mia['aspecto'] !== '' ? ' de la cédula ' . e($mia['aspecto']) : '' ?>. La coordinación decide la integración.</p>
    <form method="post" action="<?= e($accion . '/postular') ?>"><?= $csrf ?><button class="btn btn-mini" type="submit" name="accion" value="retirar">Retirar mi postulación</button></form>
  <?php elseif ($mia && $mia['estado'] === 'aceptada'): ?>
    <p>Ya formas parte de esta comisión como <strong><?= e($mia['papel']) ?></strong>.</p>
  <?php else: ?>
    <?php if ($mia): ?><p>Tu postulación anterior no fue aceptada. Puedes postularte con otro papel.</p><?php endif; ?>
    <form method="post" action="<?= e($accion . '/postular') ?>">
      <?= $csrf ?>
      <div class="acr-campo"><label for="pos-papel">Me postulo como</label>
        <select id="pos-papel" name="papel"><option value="colaborador">Colaborador</option><option value="responsable">Responsable del criterio</option></select></div>
      <?php if ($formatos): ?>
      <div class="acr-campo"><label for="pos-asp">Como colaborador, me haría cargo de</label>
        <select id="pos-asp" name="aspecto"><option value="">Lo que la comisión necesite</option><?php foreach ($formatos as $k => $n): ?><option value="<?= e($k) ?>"><?= e('Cédula ' . $k . ' ' . $n) ?></option><?php endforeach; ?></select></div>
      <?php endif; ?>
      <button class="btn btn-primario" type="submit">Postularme</button>
    </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($gestiona): ?>
<div class="acr-caja">
  <h3>Integración de la comisión</h3>
  <?php if (!$postulaciones): ?><p>Aún no hay postulaciones.</p><?php endif; ?>
  <?php foreach ($postulaciones as $s): ?>
  <form class="acr-linea" method="post" action="<?= e($accion . '/decidir') ?>" style="margin:5px 0">
    <?= $csrf ?><input type="hidden" name="postulacion_id" value="<?= (int) $s['id'] ?>">
    <span><strong><?= e($s['nombre']) ?></strong> · se postula como <?= e($s['papel']) ?><?= $s['aspecto'] !== '' ? ' (cédula ' . e($s['aspecto']) . ')' : '' ?></span>
    <?php if ($s['estado'] === 'propuesta'): ?>
      <button class="btn btn-mini" type="submit" name="accion" value="responsable">Aceptar como responsable</button>
      <button class="btn btn-mini" type="submit" name="accion" value="colaborador">Aceptar como colaborador</button>
      <button class="btn btn-mini" type="submit" name="accion" value="rechazar">No aceptar</button>
    <?php else: ?><span class="acr-chip <?= $s['estado'] === 'aceptada' ? '' : 'gris' ?>"><?= e(ucfirst((string) $s['estado'])) ?></span><?php endif; ?>
  </form>
  <?php endforeach; ?>
  <form method="post" action="<?= e($accion . '/decidir') ?>" style="margin-top:10px"><?= $csrf ?>
    <?php if ($cerrada): ?><button class="btn btn-mini" type="submit" name="accion" value="reabrir">Abrir de nuevo la postulación</button>
    <?php else: ?><button class="btn" type="submit" name="accion" value="cerrar">Cerrar la postulación</button> <small>Al cerrarla, el código muestra la comisión y las relacionadas.</small><?php endif; ?>
  </form>
</div>
<?php endif; ?>

<?php if ($cerrada): ?>
<div class="acr-caja">
  <h3>Integrantes de la comisión</h3>
  <?php if (!$integrantes): ?><p>La coordinación aún no registra integrantes.</p><?php else: ?>
  <ul><?php foreach ($integrantes as $e): ?><li><strong><?= e($e['nombre']) ?></strong> · <?= e(Seguimiento::PAPELES[$e['papel']]) ?><?= $e['aspecto'] !== '' ? ' de la cédula ' . e($e['aspecto']) : '' ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
  <h3 style="margin-top:14px">Comisiones relacionadas</h3>
  <?php foreach ($relacionadas['acreditacion'] as $r): ?>
    <p><a class="enlace" href="<?= e(url('acreditaciones/c/' . $r['codigo'])) ?>"><strong><?= e($prog['siglas'] . ' ' . $r['num']) ?></strong> <?= e($r['nombre']) ?></a> · código <?= e($r['codigo']) ?><br>
      <small>Se coordina para <?= e($r['para']) ?>. <?= $r['integrantes'] ? 'Integrantes: ' . e(implode(', ', array_map(static fn(array $i): string => $i['nombre'] . ($i['papel'] === 'responsable' ? ' (responsable)' : ''), $r['integrantes']))) . '.' : 'Aún sin integrantes.' ?></small></p>
  <?php endforeach; ?>
  <?php foreach ($relacionadas['plan'] as $r): ?>
    <p><strong>Plan de Desarrollo · <?= e($r['metas']) ?></strong><br><small><?= e(mb_strimwidth($r['actividad'], 0, 220, '…')) ?> <?= $r['integrantes'] ? 'Integrantes: ' . e(implode(', ', array_map(static fn(array $i): string => $i['nombre'] . (($i['papel'] ?? '') === 'responsable' ? ' (responsable)' : ''), $r['integrantes']))) . '.' : '' ?></small></p>
  <?php endforeach; ?>
  <?php if (!$relacionadas['acreditacion'] && !$relacionadas['plan']): ?><p>Sin comisiones relacionadas.</p><?php endif; ?>
</div>
<?php endif; ?>

<h2>La ficha</h2>
<?php $ficha = $f['ficha']; $perfilFicha = $perfil; $papelFicha = ''; require __DIR__ . '/_ficha.php'; ?>
