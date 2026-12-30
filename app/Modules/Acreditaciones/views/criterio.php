<?php
/** @var array $programa @var array $perfil @var array $criterio @var string $periodo @var int $anio @var string $papel @var array $encargados @var array $evidencias @var ?array $corte */
use App\Core\Auth;
use App\Modules\Acreditaciones\{Perfiles, Seguimiento};
require __DIR__ . '/_estilos.php';
$num = str_replace('.', '-', $criterio['num']);
$base = 'acreditaciones/programa/' . $programa['id'] . '/' . $perfil['clave'] . '/' . $num;
$rango = Seguimiento::rango($papel);
$formatos = [];
foreach ($perfil['formatos'] as $f) { if (in_array($f['clave'], $criterio['formatos'], true)) { $formatos[$f['clave']] = $f['nombre']; } }
$actual = Seguimiento::periodo();
$opciones = array_values(array_unique([$actual, Seguimiento::anterior($actual), $periodo]));
$validado = $corte && $corte['estado'] === 'validado';
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '"><input type="hidden" name="periodo" value="' . e($periodo) . '"><input type="hidden" name="anio" value="' . (int) $anio . '">';
?>
<?php \App\Core\Portada::desde(__DIR__ . '/_portada_criterio.php', get_defined_vars()); ?>
<p><a class="enlace" href="<?= e(url('acreditaciones/programa/' . $programa['id'] . '?perfil=' . $perfil['clave'] . '&periodo=' . $periodo)) ?>"><?= e($programa['nombre']) ?> · <?= e($perfil['siglas']) ?></a></p>
<p class="acr-intro"><?= e($criterio['categoria']) ?>. Tu papel aquí: <strong><?= e(Seguimiento::PAPELES[$papel] ?? $papel) ?></strong>.
<?php foreach ($criterio['seaes'] as $s): ?><span class="acr-chip" title="Criterio transversal del SEAES"><?= e(Perfiles::SEAES[$s] ?? $s) ?></span><?php endforeach; ?></p>
<?php if ($formatos): ?><p class="acr-intro">Formatos que pide este criterio: <?php foreach ($formatos as $k => $n): ?><span class="acr-chip gris"><?= e($k) ?> <?= e($n) ?></span><?php endforeach; ?></p><?php endif; ?>

<?php $ficha = \App\Modules\Acreditaciones\Catalogo::ficha($perfil['clave'], $criterio['num']); if ($ficha): $perfilFicha = $perfil; $papelFicha = $papel; ?>
<details open><summary><strong>Qué te toca en este criterio</strong> · ficha <?= e($programa['siglas'] . ' ' . $criterio['num']) ?>, código <a class="enlace" href="<?= e(url('acreditaciones/c/' . \App\Modules\Acreditaciones\Catalogo::codigo($programa['id'], $perfil['clave'], $criterio['num']))) ?>"><?= e(\App\Modules\Acreditaciones\Catalogo::codigo($programa['id'], $perfil['clave'], $criterio['num'])) ?></a></summary>
<?php require __DIR__ . '/_ficha.php'; ?>
</details>
<?php endif; ?>

<div class="acr-caja">
  <h3>Encargados · comisión de febrero de <?= (int) $anio ?> a enero de <?= (int) $anio + 1 ?></h3>
  <p class="acr-linea"><?php foreach (Seguimiento::anios() as $a): ?><a class="btn btn-mini<?= $a === $anio ? ' btn-primario' : '' ?>" href="<?= e(url($base . '?periodo=' . $periodo . '&anio=' . $a)) ?>"><?= (int) $a ?></a><?php endforeach; ?></p>
  <?php if (!$encargados): ?><p>Sin responsable asignado para este año.</p><?php endif; ?>
  <?php foreach ($encargados as $e): ?>
  <form class="acr-linea" method="post" action="<?= e(url($base . '/quitar')) ?>" style="margin:4px 0">
    <?= $csrf ?><input type="hidden" name="encargo_id" value="<?= (int) $e['id'] ?>">
    <span><strong><?= e($e['nombre']) ?></strong> · <?= e(Seguimiento::PAPELES[$e['papel']]) ?><?= $e['aspecto'] !== '' ? ' de ' . e($e['aspecto'] . ' ' . ($formatos[$e['aspecto']] ?? '')) : '' ?></span>
    <span class="acr-chip <?= $e['estado'] === 'comisionado' ? '' : 'prep' ?>"><?= $e['estado'] === 'comisionado' ? 'Con oficio de comisión' : 'Propuesto' ?></span>
    <?php if ($rango >= ($e['papel'] === 'responsable' ? 3 : 2)): ?><button class="btn btn-mini" type="submit">Retirar</button><?php endif; ?>
  </form>
  <?php endforeach; ?>
  <?php if ($rango >= 2): ?>
  <details style="margin-top:10px"><summary><?= $rango >= 3 ? 'Asignar responsable o colaborador' : 'Agregar colaborador' ?></summary>
    <form method="post" action="<?= e(url($base . '/encargar')) ?>" style="margin-top:10px">
      <?= $csrf ?>
      <div class="acr-campo"><label>Persona</label>
        <?php $campo = 'usuario_id[]'; $url = url('acreditaciones/personas'); $seleccion = []; $id = 'acr-persona'; $max = 1; $libre = false; $valor = 'id'; $placeholder = 'Busca por nombre o correo'; include dirname(__DIR__, 3) . '/Views/selector_personas.php'; ?></div>
      <div class="acr-campo"><label for="acr-papel">Papel</label>
        <select id="acr-papel" name="papel"><?php if ($rango >= 3): ?><option value="responsable">Responsable del criterio</option><?php endif; ?><option value="colaborador">Colaborador</option></select></div>
      <?php if ($formatos): ?>
      <div class="acr-campo"><label for="acr-aspecto">Aspecto a cargo del colaborador</label>
        <select id="acr-aspecto" name="aspecto"><option value="">Todo el criterio</option><?php foreach ($formatos as $k => $n): ?><option value="<?= e($k) ?>"><?= e($k . ' ' . $n) ?></option><?php endforeach; ?></select></div>
      <?php endif; ?>
      <button class="btn" type="submit">Guardar</button>
    </form>
  </details>
  <?php endif; ?>
</div>

<h2>Corte del periodo <?= e($periodo) ?></h2>
<p class="acr-linea"><?php foreach ($opciones as $o): ?><a class="btn btn-mini<?= $o === $periodo ? ' btn-primario' : '' ?>" href="<?= e(url($base . '?periodo=' . $o)) ?>"><?= e($o) ?></a><?php endforeach; ?>
  <span><?= e(ucfirst(Seguimiento::nombrePeriodo($periodo))) ?>. <?= Seguimiento::vencido($periodo) ? 'Venció' : 'Vence' ?> el <?= e(date('d/m/Y', strtotime(Seguimiento::vence($periodo)))) ?>.</span></p>

<h3>Evidencias</h3>
<?php if (!$evidencias): ?><p class="acr-intro">Aún no hay evidencias de este periodo.</p><?php else: ?>
<div class="acr-desliza"><table class="acr-tabla">
  <thead><tr><th>Evidencia</th><th>Subió</th><th>Estado</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($evidencias as $v): ?>
    <tr>
      <td><a class="enlace" href="<?= e(url('acreditaciones/evidencia/' . (int) $v['id'])) ?>"><?= e($v['titulo']) ?></a><br><small><?= e($v['nombre_original']) ?> · <?= number_format($v['bytes'] / 1048576, 1) ?> MB<?= $v['aspecto'] !== '' ? ' · ' . e($v['aspecto']) : '' ?></small></td>
      <td><?= e($v['autor']) ?><br><small><?= e(date('d/m/Y', strtotime((string) $v['subida_en']))) ?><?= $v['extemporanea'] ? ' <span class="acr-chip rojo">extemporánea</span>' : '' ?></small></td>
      <td><?php if ($v['estado'] === 'validada'): ?><span class="acr-chip">Validada</span><br><small>por <?= e((string) $v['revisor']) ?></small>
          <?php elseif ($v['estado'] === 'observada'): ?><span class="acr-chip rojo">Con observaciones</span><br><small><?= e($v['observacion']) ?></small>
          <?php else: ?><span class="acr-chip azul">Por validar</span><?php endif; ?></td>
      <td><?php if ($v['estado'] === 'subida' && !$validado && Seguimiento::puedeRevisar($papel, (string) $v['papel'], (int) $v['subida_por'])): ?>
        <form method="post" action="<?= e(url('acreditaciones/evidencia/' . (int) $v['id'] . '/revisar')) ?>" class="acr-linea">
          <?= $csrf ?><input type="text" name="observacion" placeholder="Observación (si la devuelves)" style="max-width:220px">
          <button class="btn btn-mini" type="submit" name="accion" value="validar">Validar</button>
          <button class="btn btn-mini" type="submit" name="accion" value="observar">Devolver</button>
        </form>
      <?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php if (!$validado && $rango >= 1): ?>
<div class="acr-caja">
  <h3>Subir evidencia</h3>
  <form method="post" enctype="multipart/form-data" action="<?= e(url($base . '/subir')) ?>">
    <?= $csrf ?>
    <div class="acr-campo"><label for="acr-titulo">Qué es (una frase que la identifique)</label><input id="acr-titulo" type="text" name="titulo" maxlength="160" required></div>
    <?php if ($formatos): ?>
    <div class="acr-campo"><label for="acr-asp">Corresponde a</label>
      <select id="acr-asp" name="aspecto"><option value="">Evidencia general del criterio</option><?php foreach ($formatos as $k => $n): ?><option value="<?= e($k) ?>"><?= e($k . ' ' . $n) ?></option><?php endforeach; ?></select></div>
    <?php endif; ?>
    <div class="acr-campo"><label for="acr-archivo">Archivo (<?= e(implode(', ', Seguimiento::EXTENSIONES)) ?>; hasta <?= (int) ($perfil['portal']['limites']['evidencia_mb'] ?? 50) ?> MB<?= !empty($perfil['portal']['limites']['nombre_archivo']) ? ' y nombre de hasta ' . (int) $perfil['portal']['limites']['nombre_archivo'] . ' caracteres' : '' ?>)</label><input id="acr-archivo" type="file" name="archivo" required></div>
    <button class="btn" type="submit">Subir</button>
  </form>
</div>
<?php endif; ?>

<h3>Nota y cierre del corte</h3>
<?php if ($corte): ?>
<div class="acr-caja">
  <p><span class="acr-chip <?= $corte['estado'] === 'validado' ? '' : ($corte['estado'] === 'observado' ? 'rojo' : 'azul') ?>"><?= e(ucfirst((string) $corte['estado'])) ?></span><?= $corte['extemporaneo'] ? ' <span class="acr-chip rojo">extemporáneo</span>' : '' ?>
    Cerrado por <?= e($corte['autor']) ?> el <?= e(date('d/m/Y', strtotime((string) $corte['cerrado_en']))) ?><?= $corte['revisor'] ? '; revisado por ' . e((string) $corte['revisor']) : '' ?>.</p>
  <p style="white-space:pre-line"><?= e($corte['nota']) ?></p>
  <?php if ($corte['estado'] === 'observado'): ?><p><strong>Observación:</strong> <?= e($corte['observacion']) ?></p><?php endif; ?>
  <?php if ($corte['estado'] === 'cerrado' && Seguimiento::puedeRevisar($papel, (string) $corte['cerrado_papel'], (int) $corte['cerrado_por'])): ?>
  <form method="post" action="<?= e(url($base . '/corte/revisar')) ?>" class="acr-linea">
    <?= $csrf ?><input type="text" name="observacion" placeholder="Observación (si lo devuelves)" style="max-width:260px">
    <button class="btn" type="submit" name="accion" value="validar">Validar corte</button>
    <button class="btn" type="submit" name="accion" value="observar">Devolver</button>
  </form>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($rango >= 2 && !$validado): ?>
<div class="acr-caja">
  <form method="post" action="<?= e(url($base . '/corte')) ?>">
    <?= $csrf ?>
    <div class="acr-campo" style="max-width:none"><label for="acr-nota">Qué cambió en el periodo y qué se encontró. Esta nota alimenta la argumentación del criterio al final del ciclo.</label>
      <textarea id="acr-nota" name="nota" rows="5" required><?= e((string) ($corte['nota'] ?? '')) ?></textarea></div>
    <button class="btn" type="submit"><?= $corte ? 'Volver a cerrar el corte' : 'Cerrar el corte' ?></button>
  </form>
</div>
<?php elseif (!$corte): ?>
<p class="acr-intro">El responsable del criterio cierra el corte con una nota de lo que cambió en el periodo.</p>
<?php endif; ?>
