<?php /** @var array $j @var array $area */
use App\Core\Auth;
$id = (int) $j['id']; $csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">'; ?>
<p><a href="<?= url('oficios-justificantes') ?>">← Justificantes</a></p>
<?php \App\Core\Portada::desde(__DIR__ . '/_portada_justificante.php', get_defined_vars() + ['areaNombre' => (string) $area['nombre'], 'esAlumnoJ' => false]); ?>
<div class="rejilla-detalle">
<section class="card" style="padding:20px"><p style="margin-top:0"><strong><?= e($j['alumno']) ?></strong><br><span class="texto-suave"><?= e((string) $j['programa']) ?></span></p><?php require __DIR__ . '/_justificante_datos.php'; ?></section>
<section class="card" style="padding:20px">
<?php if ($j['estado'] === 'solicitado'): ?>
  <p style="margin-top:0">Responde a más tardar el <strong><?= e(date('d/m/Y', (int) strtotime((string) $j['responder_antes']))) ?></strong>.</p>
  <form method="post" action="<?= url("oficios-justificantes/$id/aprobar") ?>"><?= $csrf ?><button class="btn btn-primario btn-bloque">Aprobar</button><p class="ayuda-form">Justifica las faltas en todas sus materias y arma el oficio de <?= e($area['nombre']) ?> para que lo firmes.<?= $j['caso'] === 'externo' ? ' Aprobar equivale a dar el visto bueno al evento.' : '' ?></p></form>
  <hr style="border:0;border-top:1px solid var(--gris-100);margin:18px 0">
  <form method="post" action="<?= url("oficios-justificantes/$id/negar") ?>"><?= $csrf ?><label>Por qué se niega<textarea name="motivo" rows="4" required maxlength="2000"></textarea></label><button class="btn btn-peligro btn-bloque">Negar</button><p class="ayuda-form"><?= $j['subsanado_en'] === null ? 'El alumno lee tu explicación y puede corregir una sola vez, en 7 días.' : 'El alumno ya corrigió una vez: esta respuesta es definitiva.' ?></p></form>
<?php else: ?>
  <p style="margin-top:0"><strong><?= $j['estado'] === 'aprobado' ? 'Aprobado' : ($j['estado'] === 'negado' ? 'Negado' : 'En corrección por el alumno') ?></strong><br><span class="texto-suave"><?= e((string) $j['resolvio']) ?> · <?= e(fecha_corta((string) $j['resuelto_en'])) ?></span></p>
  <?php if ($j['oficio_estado'] === 'firmado'): ?><a class="btn" target="_blank" href="<?= url("justificantes-inasistencia/$id/oficio") ?>">Ver el oficio <?= e((string) $j['numero_texto']) ?></a><?php elseif ($j['oficio_estado'] === 'en_firma'): ?><a class="btn btn-primario" href="<?= url('oficios/subdireccion/' . (int) $j['oficio_id'] . '/firmar') ?>">Firmar el oficio</a><?php elseif ($j['oficio_estado'] === 'cancelado'): ?><p class="texto-suave">El oficio se canceló: las faltas ya no cuentan como justificadas.</p><?php endif; ?>
<?php endif; ?>
</section></div>
