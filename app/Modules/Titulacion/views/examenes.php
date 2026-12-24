<?php
/** Periodo para recibir solicitudes de examen y examen en línea. Variables: $nivel, $ruta, $examenes, $tramites, $autorizaciones, $vocales (null en licenciatura). */
use App\Core\Auth;
use App\Modules\Titulacion\Services\ReglasExamen;
include __DIR__ . '/_estilos.php';
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
?>
<form class="formulario tarjeta" method="post" action="<?= url($ruta) ?>" style="margin-bottom:18px">
  <?= $csrf ?>
  <h2>Cuándo se reciben solicitudes</h2>
  <p class="texto-secundario">Fuera del periodo, quien se gradúa puede preparar su trámite y guardar borradores, pero no enviar la solicitud. Deja las dos fechas vacías para recibir solicitudes todo el año.</p>
  <?php foreach ($examenes as $k => $x): ?>
    <fieldset style="border:1px solid var(--gris-100);border-radius:var(--radio);padding:14px;margin:0 0 14px">
      <legend style="font-weight:700;padding:0 6px"><?= e($x['nombre']) ?></legend>
      <div class="tit-campos">
        <label>Se reciben desde<input type="date" name="<?= $k ?>_desde" value="<?= e($x['desde']) ?>"></label>
        <label>Hasta<input type="date" name="<?= $k ?>_hasta" value="<?= e($x['hasta']) ?>"></label>
        <label>En línea para todos
          <select name="<?= $k ?>_en_linea" data-sin-filtro>
            <option value="0"<?= $x['general'] ? '' : ' selected' ?>>No, solo con autorización</option>
            <option value="1"<?= $x['general'] ? ' selected' : '' ?>>Sí, por contingencia</option>
          </select></label>
      </div>
      <p class="texto-secundario" style="font-size:13px;margin:8px 0 0"><strong><?= $x['abierto'] ? 'Hoy se reciben solicitudes.' : 'Hoy no se reciben solicitudes.' ?></strong> <?= e($x['texto'] !== '' ? $x['texto'] : 'Se reciben todo el año.') ?></p>
      <p class="texto-secundario" style="font-size:13px;margin:4px 0 0"><?= e($x['fundamento']) ?></p>
    </fieldset>
  <?php endforeach; ?>
  <div class="acciones-formulario"><button class="btn btn-primario" type="submit">Guardar</button></div>
</form>

<section class="tarjeta" id="en-linea">
  <h2>Habilitar en línea el examen de una persona</h2>
  <p class="texto-secundario">El examen es presencial. Cuando haya una circunstancia especial, por ejemplo una contingencia, un paro o que alguien no pueda trasladarse, habilita aquí la opción en su trámite: hasta entonces no le aparece.<?= $vocales !== null ? ' Si en el examen definitivo solo un vocal estará a distancia, usa «Un vocal a distancia».' : '' ?></p>
  <?php if ($tramites): ?>
  <form class="formulario" method="post" action="<?= url($ruta . '/en-linea') ?>">
    <?= $csrf ?>
    <div class="tit-campos">
      <label>Trámite
        <select name="folio" required><option value="">Elige…</option><?php foreach ($tramites as $t): ?><option value="<?= e($t['folio']) ?>"><?= e($t['nombre'] . ' · ' . $t['folio']) ?></option><?php endforeach; ?></select></label>
      <label>Examen
        <select name="examen" required data-sin-filtro><option value="">Elige…</option><?php foreach (ReglasExamen::EXAMENES as $k => $n): ?><option value="<?= e($k) ?>"><?= e($n) ?></option><?php endforeach; ?></select></label>
      <label class="ancho">Motivo
        <textarea name="motivo" rows="2" maxlength="500" minlength="10" required></textarea>
        <small>Solo lo ven quienes configuran esta página. No escribas diagnósticos ni datos de salud.</small></label>
    </div>
    <div class="acciones-formulario"><button class="btn btn-primario" type="submit">Habilitar en línea</button></div>
  </form>
  <?php else: ?><p class="texto-secundario">No hay trámites abiertos.</p><?php endif; ?>

  <?php if ($vocales !== null): ?>
  <h3 id="vocal">Un vocal a distancia en el examen definitivo</h3>
  <p class="texto-secundario">El examen sigue siendo presencial y un solo vocal participa por videoconferencia. Lo pide por escrito al menos 10 días hábiles antes y el presidente firma en su lugar (Art. 67 Bis del Reglamento de los Estudios Avanzados).</p>
  <?php if ($vocales): ?>
  <form class="formulario" method="post" action="<?= url($ruta . '/vocal') ?>">
    <?= $csrf ?>
    <div class="tit-campos">
      <label class="ancho">Vocal
        <select name="vocal" required><option value="">Elige…</option><?php foreach ($vocales as $v): ?><option value="<?= e($v['clave']) ?>"><?= e($v['nombre'] . ' · examen de ' . $v['egresado'] . ' (' . $v['folio'] . ')') ?></option><?php endforeach; ?></select></label>
      <label>Plataforma<input type="text" name="plataforma" maxlength="80" placeholder="Microsoft Teams" required></label>
      <label>Fecha de su solicitud por escrito<input type="date" name="solicitado_el" max="<?= e(date('Y-m-d')) ?>" required></label>
      <label class="ancho">Motivo
        <textarea name="motivo" rows="2" maxlength="500" minlength="10" required></textarea>
        <small>Solo lo ven quienes configuran esta página. No escribas diagnósticos ni datos de salud.</small></label>
    </div>
    <div class="acciones-formulario"><button class="btn btn-primario" type="submit">Autorizar al vocal</button></div>
  </form>
  <?php else: ?><p class="texto-secundario">Todavía no hay sínodos propuestos para un examen definitivo.</p><?php endif; ?>
  <?php endif; ?>

  <?php if ($autorizaciones): ?>
  <h3>Exámenes habilitados en línea</h3>
  <div class="tabla-contenedor"><table class="tabla">
    <thead><tr><th>Persona</th><th>Examen</th><th>Motivo</th><th>Habilitó</th><th></th></tr></thead>
    <tbody><?php foreach ($autorizaciones as $a): ?>
      <tr>
        <td><?= e($a['nombre']) ?><br><small class="texto-secundario"><?= e($a['folio']) ?></small></td>
        <td><?= e(ReglasExamen::EXAMENES[$a['examen']]) ?><br><small class="texto-secundario"><?= $a['vocal_correo'] !== null ? 'Solo ' . e($a['vocal_nombre']) . ', por ' . e((string) $a['plataforma']) : 'Todo en línea' ?></small></td>
        <td style="max-width:320px"><?= e($a['motivo']) ?></td>
        <td><?= e((string) $a['autorizo']) ?><br><small class="texto-secundario"><?= e(fecha_corta($a['creado_en'])) ?></small></td>
        <td><form method="post" action="<?= url($ruta . '/en-linea/' . (int) $a['id'] . '/retirar') ?>"><?= $csrf ?><button class="btn btn-mini" type="submit">Retirar</button></form></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
