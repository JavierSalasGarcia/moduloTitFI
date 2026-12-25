<?php
/** @var array $periodo @var array $alumno @var array $ambitos @var array $solicitudes */
use App\Modules\Reinscripciones\Services\Reinscripciones;
$fecha = static fn(string $d): string => date('d/m/Y', strtotime($d) ?: 0);
?>
<section class="card" style="padding:20px;margin-bottom:18px">
  <h2 style="margin:0 0 6px;font-size:20px">Movimientos de reinscripción <?= e($periodo['clave']) ?></h2>
  <p class="texto-suave" style="margin:0">
    <?php if ($periodo['abierto']): ?>La captura está abierta hasta el <strong><?= e($fecha((string) $periodo['fin'])) ?></strong>.
    <?php elseif ($periodo['antes']): ?>La captura abre el <strong><?= e($fecha((string) $periodo['inicio'])) ?></strong> y cierra el <?= e($fecha((string) $periodo['fin'])) ?>.
    <?php else: ?>La captura cerró el <?= e($fecha((string) $periodo['fin'])) ?>. Si tu solicitud volvió con observaciones, aún puedes corregirla y reenviarla.<?php endif; ?>
    Tu solicitud la revisa la Coordinación de tu licenciatura<?= count($ambitos) > 1 ? '; las unidades de Inglés y de Propedéuticas se solicitan aparte' : '' ?>. Si alguna no procede, la Coordinación puede devolverte la solicitud una sola vez con observaciones para que la corrijas. Cuando se autorice, imprime el formato y entrega a Servicios Escolares la mitad que dice «Copia para Servicios Escolares».
  </p>
</section>

<?php if (!$alumno['ok']): ?>
<section class="card" style="padding:20px">
  <?php if ($alumno['motivo'] === 'cuenta_pendiente'): ?>
    <p style="margin:0">Tu número de cuenta está en revisión por la Subdirección Académica. En cuanto se valide podrás capturar tus movimientos.</p>
  <?php elseif ($alumno['motivo'] === 'sin_plan'): ?>
    <p style="margin:0">No encontramos en el padrón un plan de estudios vigente de licenciatura asociado a tu número de cuenta. Acude a la Coordinación de tu licenciatura.</p>
  <?php else: ?>
    <p style="margin:0">Para solicitar movimientos necesitas tu número de cuenta validado. <a href="<?= e(url('perfil')) ?>#numero-cuenta"><strong>Complétalo en tu perfil</strong></a>.</p>
  <?php endif; ?>
</section>
<?php else: ?>
<section class="card" style="padding:20px">
  <p class="texto-suave" style="margin:0 0 12px">Número de cuenta <strong><?= e($alumno['cuenta']) ?></strong> · Plan <strong><?= e($alumno['plan_version']) ?></strong></p>
  <div style="display:grid;gap:12px">
  <?php foreach ($ambitos as $clave => $a): $s = $solicitudes[$clave] ?? null; ?>
    <div style="border:1px solid var(--gris-100,#dfe6e0);border-radius:10px;padding:14px;display:flex;gap:12px;align-items:center;flex-wrap:wrap;justify-content:space-between">
      <div>
        <strong><?= e($a['nombre']) ?></strong>
        <?php if ($s): ?><span class="chip"><?= e(Reinscripciones::ESTADOS[$s['estado']] ?? $s['estado']) ?></span><?php endif; ?><br>
        <small class="texto-suave"><?= $s ? count($s['altas']) . ' altas · ' . count($s['bajas']) . ' bajas' . ($s['tipo'] === 'baja_temporal' ? ' · baja temporal' : '') : 'Sin solicitud' ?></small>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <?php if (Reinscripciones::editable($s, $periodo)): ?>
          <a class="btn btn-primario" href="<?= e(url('reinscripciones/solicitud/' . $clave)) ?>"><?= !$s ? 'Capturar' : ($s['estado'] === 'devuelta' ? 'Corregir y reenviar' : 'Continuar borrador') ?></a>
        <?php endif; ?>
        <?php if ($s && $s['estado'] !== 'borrador'): ?><a class="btn" href="<?= e(url('reinscripciones/solicitudes/' . (int) $s['id'])) ?>">Ver</a><?php endif; ?>
        <?php if ($s && $s['estado'] === 'autorizada'): ?><a class="btn btn-primario" href="<?= e(url('reinscripciones/solicitudes/' . (int) $s['id'] . '/pdf')) ?>" target="_blank" rel="noopener">Formato para imprimir</a><?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
