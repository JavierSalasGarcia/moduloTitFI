<?php
/** @var array $programa @var array $perfil @var int $anio @var string $papel @var ?array $comision @var array $criterios @var string $accion @var int[] $anios */
use App\Core\Auth;
use App\Modules\Acreditaciones\{Comisiones, Seguimiento};
require __DIR__ . '/_estilos.php';
$base = 'acreditaciones/comision/' . $programa['id'] . '/' . $perfil['clave'];
$estado = (string) ($comision['estado'] ?? '');
$completos = count(array_filter($criterios, static fn(array $c): bool => $c['completo']));
$botones = ['enviar' => 'Enviar la comisión a los HH. Consejos', 'aprobar' => 'Aprobar y mandar a firma el oficio de comisión',
    'cumplimiento' => 'Solicitar la constancia anual a los HH. Consejos', 'constancia' => 'Emitir la constancia y mandarla a firma'];
$avisos = ['enviar' => 'Se envía una sola vez con los ' . count($criterios) . ' criterios que ya tienen responsable. Después, quien se agregue queda fuera del oficio.',
    'aprobar' => 'Hazlo cuando los HH. Consejos hayan dado su aval. El oficio llega a «Por firmar» del Subdirector Académico y después del Director.',
    'cumplimiento' => 'Entran los ' . $completos . ' criterios que tienen validados los dos cortes del año; los demás quedan fuera de la constancia.',
    'constancia' => 'Hazlo cuando los HH. Consejos hayan validado el cumplimiento. La constancia llega a «Por firmar».'];
$opciones = array_values(array_unique(array_merge($anios, Seguimiento::anios(), [$anio])));
sort($opciones);
?>
<?php \App\Core\Portada::desde(__DIR__ . '/_portada_comision.php', get_defined_vars()); ?>
<p><a class="enlace" href="<?= e(url('acreditaciones/programa/' . $programa['id'] . '?perfil=' . $perfil['clave'])) ?>"><?= e($programa['nombre']) ?> · <?= e($perfil['siglas']) ?></a></p>
<p class="acr-linea"><span>Año de comisión:</span>
  <?php foreach ($opciones as $a): ?><a class="btn btn-mini<?= $a === $anio ? ' btn-primario' : '' ?>" href="<?= e(url($base . '?anio=' . $a)) ?>"><?= (int) $a ?></a><?php endforeach; ?>
</p>
<p class="acr-intro">La comisión corre del <?= e(Comisiones::fechaLarga(Comisiones::vigencia($anio)[0])) ?> al <?= e(Comisiones::fechaLarga(Comisiones::vigencia($anio)[1])) ?>. Entra a los HH. Consejos en un solo oficio por carrera, con todos los criterios, y al terminar el año recibe una constancia de cumplimiento.</p>

<div class="acr-caja">
  <h3>Estado: <?= e(Comisiones::ESTADOS[$estado]) ?></h3>
  <ol class="acr-pasos">
    <li class="<?= $estado !== '' ? 'hecho' : '' ?>">La coordinación envía la comisión a los HH. Consejos<?php if (!empty($comision['solicitud_asignacion_id']) && Seguimiento::rango($papel) >= 3): ?> · <a class="enlace" href="<?= e(url('consejos/solicitudes/' . (int) $comision['solicitud_asignacion_id'])) ?>">ver la solicitud</a><?php endif; ?></li>
    <li class="<?= in_array($estado, ['aprobada', 'cumplida', 'constancia'], true) ? 'hecho' : '' ?>">Con su aval, la Subdirección Académica la aprueba y el oficio de comisión va a firma</li>
    <li class="<?= in_array($estado, ['cumplida', 'constancia'], true) ? 'hecho' : '' ?>">Con los dos cortes validados, la coordinación solicita la constancia anual<?php if (!empty($comision['solicitud_cumplimiento_id']) && Seguimiento::rango($papel) >= 3): ?> · <a class="enlace" href="<?= e(url('consejos/solicitudes/' . (int) $comision['solicitud_cumplimiento_id'])) ?>">ver la solicitud</a><?php endif; ?></li>
    <li class="<?= $estado === 'constancia' ? 'hecho' : '' ?>">La Subdirección Académica emite la constancia y va a firma</li>
  </ol>
  <?php if ($accion !== ''): ?>
  <form method="post" action="<?= e(url($base)) ?>" onsubmit="return confirm('<?= e($botones[$accion]) ?>. ¿Continuar?')">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><input type="hidden" name="anio" value="<?= (int) $anio ?>"><input type="hidden" name="accion" value="<?= e($accion) ?>">
    <p><?= e($avisos[$accion]) ?></p>
    <button class="btn btn-primario" type="submit"><?= e($botones[$accion]) ?></button>
  </form>
  <?php elseif ($estado === '' && !$criterios): ?>
  <p>Todavía ningún criterio tiene responsable para <?= (int) $anio ?>. La coordinación los asigna en cada criterio.</p>
  <?php elseif ($estado === 'aprobada'): ?>
  <p>La constancia se solicita cuando al menos un criterio tenga validados los cortes <?= (int) $anio ?>A y <?= (int) $anio ?>B. Van <?= (int) $completos ?> de <?= count($criterios) ?>.</p>
  <?php endif; ?>
</div>

<div class="acr-caja">
  <h3>Consolidado</h3>
  <p>Por criterio: sus encargados, la nota de cada corte, las evidencias validadas y las cédulas validadas.</p>
  <p class="acr-linea">
    <a class="btn" href="<?= e(url('acreditaciones/consolidado/' . $programa['id'] . '/' . $perfil['clave'] . '?anio=' . $anio)) ?>" target="_blank" rel="noopener">Consolidado <?= (int) $anio ?> (PDF)</a>
    <?php if (count($anios) > 1): ?><a class="btn" href="<?= e(url('acreditaciones/consolidado/' . $programa['id'] . '/' . $perfil['clave'] . '?anio=ciclo')) ?>" target="_blank" rel="noopener">Consolidado del ciclo <?= (int) $anios[0] ?>–<?= (int) end($anios) ?> (PDF)</a><?php endif; ?>
  </p>
</div>

<?php if ($criterios): ?>
<h3 class="acr-cat">Comisiones por criterio en <?= (int) $anio ?></h3>
<div class="acr-desliza"><table class="acr-tabla">
  <thead><tr><th><?= e($perfil['niveles'][1]) ?></th><th>Responsable</th><th>Colaboradores</th><th>Cortes del año</th></tr></thead>
  <tbody>
  <?php foreach ($criterios as $c): ?>
    <tr>
      <td><a class="enlace" href="<?= e(url('acreditaciones/programa/' . $programa['id'] . '/' . $perfil['clave'] . '/' . str_replace('.', '-', $c['num']) . '?anio=' . $anio)) ?>"><span class="acr-num"><?= e($c['num']) ?></span> <?= e($c['nombre']) ?></a></td>
      <td><?= e(implode(', ', $c['responsables'])) ?></td>
      <td><?= $c['colaboradores'] ? e(implode(', ', $c['colaboradores'])) : '<span style="color:#6b7280">Ninguno</span>' ?></td>
      <td><?= $c['completo'] ? '<span class="acr-chip">Los dos validados</span>' : '<span class="acr-chip gris">Pendientes</span>' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
<style>
.acr-pasos { margin: 6px 0 12px; padding-left: 22px; }
.acr-pasos li { margin: 4px 0; color: #4b5563; }
.acr-pasos li.hecho { color: #2C5234; font-weight: 600; }
.acr-pasos li.hecho::marker { content: "✓  "; }
</style>
