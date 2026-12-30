<?php
/** @var array $programa @var array $perfil @var array $def @var string $periodo @var string $papel @var ?array $cedula @var bool $captura @var bool $valida @var bool $hayAnterior */
use App\Core\Auth;
use App\Modules\Acreditaciones\{Cedulas, Seguimiento};
require __DIR__ . '/_estilos.php';
$lista = 'acreditaciones/cedulas/' . $programa['id'] . '/' . $perfil['clave'];
$base = $lista . '/' . str_replace('.', '-', $def['clave']);
$registros = $cedula['registros'] ?? [];
$estado = (string) ($cedula['estado'] ?? '');
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '"><input type="hidden" name="periodo" value="' . e($periodo) . '">';
$largo = $def['tipo'] !== 'xlsx';
$campos = static function (array $valores) use ($def, $largo): string {
    $h = '';
    foreach ($def['campos'] as $i => $campo) {
        $v = e((string) ($valores[$i] ?? ''));
        $h .= '<label class="acr-campo"><span>' . e($campo) . '</span>' . ($largo
            ? '<textarea name="campo[' . $i . ']" rows="2" maxlength="2000">' . $v . '</textarea>'
            : '<input type="text" name="campo[' . $i . ']" maxlength="2000" value="' . $v . '">') . '</label>';
    }
    return $h;
};
?>
<?php \App\Core\Portada::desde(__DIR__ . '/_portada_cedula.php', get_defined_vars()); ?>
<p><a class="enlace" href="<?= e(url($lista . '?periodo=' . $periodo)) ?>">Cédulas · <?= e($programa['nombre']) ?> · <?= e($perfil['siglas']) ?></a></p>
<p class="acr-intro">Criterio <?= e($def['criterio']) ?> · periodo <?= e($periodo) ?> (<?= e(Seguimiento::nombrePeriodo($periodo)) ?>) · <strong><?= e(Cedulas::ESTADOS[$estado]) ?></strong><?= $cedula && $cedula['revisor'] ? ' por ' . e($cedula['revisor']) : '' ?>.</p>
<?php if ($cedula && $cedula['estado'] === 'observada' && $cedula['observacion'] !== ''): ?>
<div class="acr-nota"><strong>Observación de <?= e((string) $cedula['revisor']) ?>:</strong> <?= texto_enlazado((string) $cedula['observacion']) ?></div>
<?php endif; ?>

<?php if ($registros): ?>
<p class="acr-linea"><a class="btn" href="<?= e(url($base . '/pdf?periodo=' . $periodo)) ?>" target="_blank" rel="noopener">Descargar la cédula (PDF)</a></p>
<?php endif; ?>

<?php foreach ($registros as $n => $fila): $llenos = array_values(array_filter($fila, static fn($v): bool => (string) $v !== '')); ?>
<details class="acr-caja acr-reg">
  <summary><strong>Registro <?= $n + 1 ?></strong> · <?= e(mb_strimwidth(implode(' · ', array_slice($llenos, 0, 3)), 0, 110, '…')) ?></summary>
  <?php if ($captura): ?>
  <form method="post" action="<?= e(url($base)) ?>">
    <?= $csrf ?><input type="hidden" name="indice" value="<?= (int) $n ?>">
    <?= $campos($fila) ?>
    <p class="acr-linea"><button class="btn btn-primario" type="submit" name="accion" value="registro">Guardar</button>
      <button class="btn" type="submit" name="accion" value="quitar" onclick="return confirm('¿Quitar este registro?')">Quitar</button></p>
  </form>
  <?php else: ?>
  <dl class="acr-dl"><?php foreach ($def['campos'] as $i => $campo): if ((string) ($fila[$i] ?? '') === '') { continue; } ?><dt><?= e($campo) ?></dt><dd><?= texto_enlazado((string) $fila[$i]) ?></dd><?php endforeach; ?></dl>
  <?php endif; ?>
</details>
<?php endforeach; ?>
<?php if (!$registros): ?><p>Sin registros en este periodo.</p><?php endif; ?>

<?php if ($captura): ?>
<details class="acr-caja"<?= $registros ? '' : ' open' ?>>
  <summary><strong>Agregar un registro</strong></summary>
  <form method="post" action="<?= e(url($base)) ?>">
    <?= $csrf ?><input type="hidden" name="accion" value="registro">
    <?= $campos([]) ?>
    <button class="btn btn-primario" type="submit">Agregar</button>
  </form>
</details>
<div class="acr-linea">
  <?php if (!$registros && $hayAnterior): ?>
  <form method="post" action="<?= e(url($base)) ?>"><?= $csrf ?><button class="btn" type="submit" name="accion" value="copiar">Copiar los registros del periodo anterior</button></form>
  <?php endif; ?>
  <?php if ($registros): ?>
  <form method="post" action="<?= e(url($base)) ?>" onsubmit="return confirm('Al cerrarla ya no se cambia, salvo que la regresen con observaciones. ¿Cerrar la cédula?')"><?= $csrf ?><button class="btn btn-primario" type="submit" name="accion" value="cerrar">Cerrar la cédula del periodo</button></form>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($valida): ?>
<div class="acr-caja">
  <h3>Validar la cédula</h3>
  <p>La cerró <?= e((string) $cedula['autor']) ?>.</p>
  <form method="post" action="<?= e(url($base)) ?>">
    <?= $csrf ?>
    <label class="acr-campo"><span>Observación (obligatoria si la regresas)</span><textarea name="observacion" rows="2" maxlength="500"></textarea></label>
    <p class="acr-linea"><button class="btn btn-primario" type="submit" name="accion" value="validar">Validar</button>
      <button class="btn" type="submit" name="accion" value="observar">Regresar con observaciones</button></p>
  </form>
</div>
<?php endif; ?>
<style>
.acr-reg summary { cursor: pointer; }
.acr-reg form, .acr-reg dl { margin-top: 10px; }
.acr-campo span { font-size: 14px; color: #4b5563; }
.acr-campo input, .acr-campo textarea { width: 100%; }
.acr-dl dt { font-size: 14px; color: #4b5563; margin-top: 6px; }
.acr-dl dd { margin: 0; }
</style>
