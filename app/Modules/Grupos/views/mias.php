<?php /** @var array $materias @var array $justificantes */
use App\Modules\Grupos\Services\Justificantes; ?>
<div class="barra-acciones"><p class="texto-suave">Tus materias, tu porcentaje de asistencia y tus justificantes.</p>
  <span style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn" href="<?= url('herramientas/mi-qr') ?>">Mi QR</a><a class="btn btn-primario" href="<?= url('acuerdos-evaluacion/unirse') ?>">Unirme a un grupo</a></span></div>
<?php if (!$materias): ?><section class="card" style="padding:24px;text-align:center"><p style="margin:0">Todavía no estás en ningún grupo. Pide el código a tu profesor.</p></section><?php endif; ?>
<div class="rejilla-deptos" style="margin-bottom:22px">
<?php foreach ($materias as $m): $c = $m['cuenta']; $p = $c['porcentaje'] ?? null; ?>
  <<?= $m['mi_estado'] === 'aceptado' ? 'a href="' . url('acuerdos-evaluacion/materia/' . (int) $m['id']) . '"' : 'div' ?> class="card tarjeta-depto" style="padding:16px">
    <strong><?= e($m['materia']) ?></strong><span class="texto-suave">Grupo <?= e($m['grupo'] . ' · ' . $m['periodo']) ?><br><?= e($m['profesor']) ?></span>
    <?php if ($m['mi_estado'] === 'pendiente'): ?><span class="chip estado-pendiente">Por aceptar</span>
    <?php elseif ($p === null): ?><span class="texto-suave">Sin sesiones registradas</span>
    <?php else: ?><span style="font-size:26px;font-weight:700;color:var(--verde-900)"><?= e((string) $p) ?> %</span>
      <span style="height:8px;border-radius:6px;background:var(--gris-100);overflow:hidden" aria-hidden="true"><i style="display:block;height:100%;width:<?= (float) $p ?>%;background:<?= $m['nivel'] === 'posgrado' || $p >= 80 ? 'var(--verde-700)' : 'var(--oro)' ?>"></i></span>
      <span class="texto-suave">Asistencias: <?= $c['presentes'] ?> · Justificadas: <?= $c['justificadas'] ?> · Faltas: <?= $c['faltas'] ?></span>
      <?php $fr = \App\Modules\Grupos\Services\Riesgo::frase($m, $c); if ($fr !== ''): ?><span style="font-size:13px<?= \App\Modules\Grupos\Services\Riesgo::margen($c)['bajo'] ? ';font-weight:600;color:var(--rojo,#9b1c1c)' : '' ?>"><?= e($fr) ?></span><?php endif; ?><?php endif; ?>
  </<?= $m['mi_estado'] === 'aceptado' ? 'a' : 'div' ?>>
<?php endforeach; ?>
</div>
<section class="card" style="padding:20px" id="justificantes">
  <div class="barra-acciones" style="margin-bottom:10px"><h3 style="margin:0">Justificantes</h3><?php if (\App\Modules\Grupos\Services\Grupos::esAlumno()): ?><a class="btn btn-primario" href="<?= url('herramientas/mis-asistencias/justificante') ?>">Solicitar justificante</a><?php endif; ?></div>
  <?php if (!$justificantes): ?><p class="texto-suave" style="margin:0">Aquí aparecen los que solicites y los que te emita tu coordinación o la Subdirección Académica.</p>
  <?php else: foreach ($justificantes as $j): ?>
    <a class="fila-solicitud" href="<?= url('herramientas/mis-asistencias/justificante/' . (int) $j['id']) ?>"><span class="fila-cuerpo"><strong><?= e(ucfirst(Justificantes::fechas($j))) ?></strong><span class="texto-suave"><?= e(Justificantes::CASOS[$j['caso']][0]) ?></span></span>
      <span class="chip <?= ['aprobado' => 'estado-resuelto', 'negado' => 'estado-cerrado', 'por_subsanar' => 'estado-pendiente'][$j['estado']] ?? 'estado-en_atencion' ?>"><?= $j['oficio_estado'] === 'cancelado' ? 'Cancelado' : e($j['estado'] === 'por_subsanar' && !Justificantes::puedeSubsanar($j) ? 'Negado' : Justificantes::ESTADOS[$j['estado']]) ?></span></a>
  <?php endforeach; endif; ?>
</section>
