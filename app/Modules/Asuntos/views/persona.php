<?php
/** Lo que ve la persona del caso: estado, notas de la oficina y archivos, con su fecha, y lo que ella envió. @var array $expediente @var string $alcance */
$estados = ['abierto' => 'Abierto', 'en_seguimiento' => 'En seguimiento', 'en_espera' => 'En espera', 'atendido' => 'Atendido', 'cerrado' => 'Cerrado'];
$pintarArchivos = require __DIR__ . '/_archivos.php';
$confirmada = $alcance === 'persona';
$porAvance = [];
foreach ($archivos as $a) { $porAvance[(int) ($a['avance_id'] ?? 0)][] = $a; }
$cerrado = $expediente['estado'] === 'cerrado';
// Mientras no se confirme que el caso es suyo, no se le dice en qué va.
if ($confirmada) { \App\Core\Portada::desde(__DIR__ . '/_portada.php', get_defined_vars()); }
?>
<div class="expediente">
  <section class="tarjeta">
    <div class="tarjeta-cabecera">
      <div>
        <h2><?= icono('lista', 18) ?> <?= $confirmada ? e($expediente['asunto'] ?: 'Tu asunto') : 'Tu oficio' ?></h2>
        <p class="texto-secundario"><?= e($oficina['nombre']) ?></p>
      </div>
      <?php if ($confirmada): ?><span class="estado estado-<?= e($expediente['estado']) ?>"><?= e($estados[$expediente['estado']] ?? $expediente['estado']) ?></span><?php else: ?><span class="estado">Recibido</span><?php endif; ?>
    </div>
    <?php if ($confirmada): ?>
      <p>Aquí aparece cada avance que registra la <?= e($oficina['nombre']) ?>, con su fecha. Te llega un aviso cuando hay uno nuevo.</p>
    <?php else: ?>
      <p>Tu oficio llegó a la <?= e($oficina['nombre']) ?>. El seguimiento aparecerá aquí cuando lo revisen; te llegará un aviso.</p>
    <?php endif; ?>
  </section>

  <section class="tarjeta">
    <h2>Seguimiento</h2>
    <?php if (!$avances && empty($porAvance[0])): ?><p class="texto-secundario">Todavía no hay avances.</p><?php endif; ?>
    <?php foreach ($avances as $v): ?>
      <article class="avance">
        <p><strong><?= e(date('d/m/Y', strtotime($v['fecha']))) ?></strong> <span class="texto-secundario">· <?= e($v['autor']) ?></span></p>
        <?php if ($v['texto'] !== ''): ?><p style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e($v['texto']) ?></p><?php endif; ?>
        <?php if (!empty($porAvance[(int) $v['id']])) $pintarArchivos($porAvance[(int) $v['id']]); ?>
      </article>
    <?php endforeach; ?>
    <?php if (!empty($porAvance[0])): ?>
      <article class="avance"><p><strong>Otros archivos</strong></p><?php $pintarArchivos($porAvance[0]); ?></article>
    <?php endif; ?>
  </section>

  <?php if ($puedeEnviar): ?>
    <details class="tarjeta"<?= $enviados ? '' : ' open' ?>>
      <summary><strong><?= $enviados ? 'Enviar otro oficio o más evidencias' : 'Enviar tu oficio' ?></strong></summary>
      <?php require __DIR__ . '/_oficio.php'; ?>
    </details>
  <?php elseif ($cerrado): ?>
    <p class="texto-secundario">Este asunto está cerrado.</p>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/_comun.php'; ?>
