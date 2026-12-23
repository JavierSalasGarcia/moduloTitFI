<?php /** @var string $ver @var array $filas @var array $areas */
use App\Modules\Grupos\Services\Justificantes; ?>
<div class="barra-acciones"><p class="texto-suave">Revisa la solicitud y sus documentos, y aprueba o niega. Al aprobar, el oficio se redacta solo y las faltas quedan justificadas.</p><a class="btn btn-primario" href="<?= url('oficios-justificantes/nuevo') ?>">Emitir un justificante</a></div>
<nav class="pestanas" style="margin-bottom:14px" aria-label="Estado"><?php foreach (['' => 'Por responder', 'espera' => 'En corrección', 'resueltos' => 'Resueltos'] as $k => $t): ?><a class="pestana<?= $ver === $k ? ' activa' : '' ?>" href="<?= url('oficios-justificantes' . ($k ? '?ver=' . $k : '')) ?>"><?= $t ?></a><?php endforeach; ?></nav>
<section class="card" style="padding:8px 18px">
<?php if (!$filas): ?><p class="texto-suave" style="text-align:center;padding:16px">No hay justificantes aquí.</p><?php endif; ?>
<?php foreach ($filas as $j): $vencida = $j['estado'] === 'solicitado' && $j['responder_antes'] < date('Y-m-d'); ?>
  <a class="fila-solicitud" href="<?= url('oficios-justificantes/' . (int) $j['id']) ?>"><span class="fila-cuerpo"><strong><?= e($j['alumno']) ?></strong><span class="texto-suave"><?= e(Justificantes::CASOS[$j['caso']][0] . ' · ' . Justificantes::fechas($j) . ($j['siglas'] ? ' · ' . $j['siglas'] : '')) ?></span></span>
  <?php if ($j['estado'] === 'solicitado'): ?><span class="chip <?= $vencida ? 'estado-cerrado' : 'estado-pendiente' ?>"><?= $vencida ? 'Venció el ' : 'Antes del ' ?><?= e(date('d/m', (int) strtotime((string) $j['responder_antes']))) ?></span>
  <?php else: ?><span class="chip <?= $j['estado'] === 'aprobado' ? 'estado-resuelto' : 'estado-cerrado' ?>"><?= $j['estado'] === 'aprobado' ? e($j['oficio_estado'] === 'firmado' ? 'Oficio ' . $j['numero_texto'] : ($j['oficio_estado'] === 'cancelado' ? 'Oficio cancelado' : 'Falta firmar')) : ($j['estado'] === 'negado' ? 'Negado' : 'En corrección') ?></span><?php endif; ?></a>
<?php endforeach; ?>
</section>
