<?php /** @var array $j */
use App\Core\Auth;
use App\Modules\Grupos\Services\Justificantes;
$puede = Justificantes::puedeSubsanar($j); $id = (int) $j['id']; $cancelado = $j['oficio_estado'] === 'cancelado'; ?>
<?php \App\Core\Portada::desde(__DIR__ . '/_portada_justificante.php', get_defined_vars() + ['areaNombre' => 'Tu coordinación', 'esAlumnoJ' => true]); ?>
<p><a href="<?= url('herramientas/mis-asistencias') ?>">← Mis asistencias</a></p>
<section class="card" style="padding:20px;max-width:760px;margin-bottom:18px">
  <?php if ($cancelado): ?><p class="flash flash-error">El oficio de este justificante se canceló, así que ya no cuenta en tu asistencia. Consulta a tu coordinación.</p>
  <?php elseif ($j['estado'] === 'aprobado'): ?><p class="flash flash-exito">Aprobado. Tus faltas de esas fechas quedaron justificadas en todas tus materias.</p>
  <?php elseif ($j['estado'] === 'solicitado'): ?><p class="flash flash-alerta">En revisión. Tu coordinación responde a más tardar el <?= e(date('d/m/Y', (int) strtotime((string) $j['responder_antes']))) ?>.</p>
  <?php elseif ($puede): ?><p class="flash flash-alerta">Tu coordinación lo negó. Puedes corregirlo una sola vez, a más tardar el <?= e(date('d/m/Y', (int) strtotime(Justificantes::limiteSubsanar($j)))) ?>.</p>
  <?php else: ?><p class="flash flash-error">Negado<?= $j['estado'] === 'por_subsanar' ? '. El plazo para corregirlo terminó' : ' de forma definitiva' ?>.</p><?php endif; ?>
  <?php require __DIR__ . '/_justificante_datos.php'; ?>
  <?php if ($j['estado'] === 'aprobado' && !$cancelado): ?><p style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0">
    <?php if ($j['oficio_estado'] === 'firmado'): ?><a class="btn btn-primario" target="_blank" href="<?= url("justificantes-inasistencia/$id/oficio") ?>">Ver el oficio <?= e((string) $j['numero_texto']) ?></a><?php else: ?><span class="texto-suave">El oficio está en firma; aparecerá aquí.</span><?php endif; ?></p>
    <form method="post" action="<?= url("herramientas/mis-asistencias/justificante/$id/enviar") ?>" style="margin-top:12px"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn">Enviar a mis profesores</button> <span class="texto-suave">Ya se avisó a los de tus materias al aprobarse; úsalo si después te uniste a otro grupo.</span></form><?php endif; ?>
</section>
<?php if ($puede): ?>
<form class="card formulario" style="padding:20px;max-width:760px" method="post" enctype="multipart/form-data" action="<?= url("herramientas/mis-asistencias/justificante/$id/corregir") ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
  <h3 style="margin-top:0">Corregir la solicitud</h3>
  <label>Qué corriges o aclaras<textarea name="subsanacion" rows="4" required maxlength="2000"></textarea></label>
  <label>Documentos nuevos <small class="texto-suave">(si hacen falta)</small><input type="file" name="documentos[]" data-max-mb="5" multiple accept=".pdf,.jpg,.jpeg,.png"></label>
  <div class="acciones-formulario"><button class="btn btn-primario">Enviar corrección</button></div>
</form>
<?php endif; ?>
