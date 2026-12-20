<?php
$csrf = e(\App\Core\Auth::csrfToken());
?>
<style>.val-tabla{width:100%;border-collapse:collapse}.val-tabla td,.val-tabla th{padding:8px;border-bottom:1px solid var(--gris-100,#eee);text-align:left;vertical-align:top}.val-acciones{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.val-acciones input[type=text]{min-width:220px}.val-editar{margin-top:8px}.val-editar form{display:grid;gap:8px;max-width:420px;margin-top:8px}
.val-caso{border:1px solid #c9d5cd;border-radius:12px;padding:16px;margin-top:14px}.val-caso h4{margin:0 0 10px;font-size:1.1rem}.val-caso h5{margin:16px 0 6px;font-size:1rem}
.val-problema{background:#fff6dc;border-left:5px solid #b7860b;border-radius:8px;padding:10px 14px;margin-bottom:12px}
.val-comparar{width:100%;border-collapse:collapse;min-width:520px}.val-comparar th,.val-comparar td{padding:8px 10px;border-bottom:1px solid #e1e7e2;text-align:left;vertical-align:top}.val-comparar thead th{background:#eef3ef}.val-comparar tbody th{font-weight:600;color:#536258;white-space:nowrap}
.val-correo{overflow-wrap:anywhere}.val-caso mark{background:#ffd9d4;color:#7f1d1d;border-radius:3px;padding:0 3px}
.val-si{color:#1d6b3a;font-weight:600;font-size:.875rem}.val-no{color:#a3322b;font-weight:600;font-size:.875rem}
.val-sugerencia{display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap;border:1px solid #e1e7e2;border-radius:8px;padding:8px 12px;margin:6px 0}
.val-decidir{display:flex;gap:16px;flex-wrap:wrap;align-items:flex-start;margin-top:14px}.val-decidir form{margin:0}.val-decidir .val-editar{margin-top:10px}.val-decidir summary{cursor:pointer}.val-decidir .val-editar[open]{flex:1 1 300px}
@media(max-width:700px){.val-comparar{min-width:0}.val-comparar thead,.val-comparar .val-nada{display:none}.val-comparar tr,.val-comparar th,.val-comparar td{display:block}.val-comparar tbody tr{border-bottom:1px solid #c9d5cd;padding:8px 0}.val-comparar tbody th,.val-comparar tbody td{border:0;padding:2px 0}.val-comparar tbody td{padding-left:118px;position:relative}
.val-comparar td::before{position:absolute;left:0;width:110px;font-size:.8rem;color:#536258}.val-comparar td:nth-child(2)::before{content:'Esta cuenta'}.val-comparar td:nth-child(3)::before{content:'Padrón'}.val-comparar td:nth-child(4)::before{content:'La otra cuenta'}}</style>

<?php if ($borradores): ?>
<section class="card" style="padding:20px;margin-bottom:18px;border:2px solid #2C5234">
  <h3 style="margin-top:0">Correo<?= count($borradores) > 1 ? 's' : '' ?> por enviar al alumno</h3>
  <p class="texto-suave">El cambio ya está hecho; falta avisarle. Revisa el texto y envíalo, u omítelo.</p>
  <?php foreach ($borradores as $b): ?>
  <article class="val-caso" aria-labelledby="av-<?= (int) $b['id'] ?>">
    <h4 id="av-<?= (int) $b['id'] ?>"><?= e($b['nombre']) ?></h4>
    <form method="post" action="<?= url('padron/validar/aviso') ?>" class="formulario">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
      <?php if ($b['para'] !== ''): ?><p class="val-correo" style="margin:0 0 8px"><strong>Para:</strong> <?= e($b['para']) ?> <span class="val-si">✓ verificado</span><br><strong>Asunto:</strong> <?= e(\App\Modules\Padron\Services\Avisos::ASUNTO) ?></p>
      <label>Con copia a<input type="text" name="copia" maxlength="255" value="<?= e(\App\Modules\Padron\Services\Avisos::copiaPorDefecto()) ?>"></label>
      <label>Mensaje<textarea name="mensaje" rows="14" maxlength="5000" required><?= e($b['mensaje']) ?></textarea></label>
      <p class="texto-suave" style="margin:4px 0">El saludo y el botón «Acusar de recibido» se agregan solos.</p>
      <?php else: ?><div class="val-problema"><strong>Este alumno no tiene un correo verificado.</strong><br>No se le puede enviar el correo. Cuando lo verifique, podrás enviarlo desde aquí.</div><?php endif; ?>
      <div class="val-acciones">
        <?php if ($b['para'] !== ''): ?><button class="btn btn-primario" type="submit" name="decision" value="enviar">Enviar</button><?php endif; ?>
        <button class="btn" type="submit" name="decision" value="omitir" formnovalidate>No enviar</button>
      </div>
    </form>
  </article>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($revisiones): $estadosCuenta = ['validada' => 'validado', 'pendiente' => 'en revisión', 'rechazada' => 'rechazado']; ?>
<section class="card" style="padding:20px;margin-bottom:18px">
  <h3 style="margin-top:0">Alumnos que piden corregir sus datos</h3>
  <p class="texto-suave">Lo piden desde el banner de su fecha de reinscripción. Corrige lo que haga falta y márcala como atendida: el alumno recibe el aviso. El plan sale del padrón; si es el que está mal, hay que corregirlo en SICDE y volver a cargar el padrón.</p>
  <div style="overflow-x:auto"><table class="val-tabla"><thead><tr><th>Alumno</th><th>Qué reporta</th><th>Padrón</th><th></th></tr></thead><tbody>
  <?php foreach ($revisiones as $r): ?>
    <tr>
      <td><?= e($r['nombre']) ?><br><small class="texto-suave"><?= e($r['email']) ?><br><?= $r['cuenta'] !== '' ? 'Cuenta ' . e($r['cuenta']) . ' · ' . e($estadosCuenta[$r['estado_cuenta']] ?? '') : 'Sin número de cuenta' ?></small></td>
      <td><strong><?= e(implode(', ', $r['etiquetas'])) ?></strong><br><span style="white-space:pre-line"><?= e($r['mensaje']) ?></span><br><small class="texto-suave"><?= e(date('d/m/Y H:i', strtotime((string) $r['creado_en']))) ?></small></td>
      <td><?php if (!$r['padron']): ?><span class="texto-suave">Sin registro</span><?php else: foreach ($r['padron'] as $p): ?><?= e($p['nombre']) ?><br><small class="texto-suave"><?= e($p['plan_version']) ?> · ingreso <?= e($p['periodo_inicio']) ?></small><br><?php endforeach; endif; ?></td>
      <td>
        <details class="val-editar" style="margin:0 0 8px"><summary>Corregir datos</summary>
          <form method="post" action="<?= url('padron/validar/corregir') ?>">
            <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="usuario_id" value="<?= (int) $r['usuario_id'] ?>">
            <label>Nombre<input type="text" name="nombre" maxlength="120" required value="<?= e($r['nombre']) ?>"></label>
            <label>Correo institucional<input type="email" name="email" maxlength="75" required value="<?= e($r['email']) ?>"></label>
            <label>Número de cuenta<input type="text" name="cuenta" maxlength="12" inputmode="numeric" value="<?= e($r['cuenta']) ?>"></label>
            <label>Carrera o programa<select name="programa_id" data-sin-filtro><option value="0">Sin registrar</option><?php foreach ($programas as $g): ?><option value="<?= (int) $g['id'] ?>"<?= (int) $g['id'] === (int) $r['programa_id'] ? ' selected' : '' ?>><?= e($g['siglas'] . ' · ' . $g['nombre']) ?></option><?php endforeach; ?></select></label>
            <div><button class="btn btn-mini" type="submit">Guardar y comparar con el padrón</button></div>
          </form>
        </details>
        <form method="post" action="<?= url('padron/validar/revision') ?>" class="val-acciones">
          <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <input type="text" name="respuesta" maxlength="1000" placeholder="Respuesta para el alumno (opcional)" aria-label="Respuesta para el alumno">
          <button class="btn btn-primario" type="submit">Marcar como atendida</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<section class="card" style="padding:20px;margin-bottom:18px">
  <h3 style="margin-top:0">Números de cuenta de alumnos</h3>
  <p class="texto-suave">Alumnos cuyo número de cuenta o nombre no coincidió con el padrón de SICDE. En cada caso verás qué pasó, qué conviene hacer y los datos para compararlos; las palabras marcadas son las que no coinciden.</p>
  <?php if (!$hayPadron): ?><p class="texto-suave">Todavía no hay padrón cargado: súbelo en <a href="<?= url('padron') ?>">Padrón de alumnos</a> para que la mayoría de los números se validen solos.</p><?php endif; ?>
  <?php if (!$alumnos): ?><p class="texto-suave">No hay números de cuenta por validar.</p><?php endif; ?>
  <?php
  $fecha = static fn($f): string => $f ? date('d/m/Y H:i', strtotime((string) $f)) : '—';
  $marca = static fn(bool $ok): string => $ok ? '<span class="val-si">✓ coincide</span>' : '<span class="val-no">≠ distinto</span>';
  $situacion = static fn(array $p): string => $p['periodo_baja'] || $p['fecha_baja'] ? 'Baja' . ($p['periodo_baja'] ? ' en ' . $p['periodo_baja'] : '') : ($p['periodo_termino'] ? 'Terminó en ' . $p['periodo_termino'] : 'Vigente');
  foreach ($alumnos as $a):
      $p = $a['padron'][0] ?? null; $yo = $a['propia']; $otra = $a['otra']; $uid = (int) $a['usuario_id'];
      $ocultos = '<input type="hidden" name="_csrf" value="' . $csrf . '"><input type="hidden" name="usuario_id" value="' . $uid . '">'; ?>
  <article class="val-caso" aria-labelledby="val-<?= $uid ?>">
    <h4 id="val-<?= $uid ?>"><?= e($a['nombre']) ?></h4>
    <div class="val-problema"><strong><?= e($a['problema']) ?></strong><br><?= e($a['consejo']) ?></div>
    <div style="overflow-x:auto"><table class="val-comparar">
      <thead><tr><th>Dato</th><th>Esta cuenta</th><th>Padrón de SICDE</th><?php if ($otra): ?><th>La otra cuenta</th><?php endif; ?></tr></thead>
      <tbody>
        <tr><th>Nombre</th>
          <td><?= $p ? \App\Modules\Padron\Services\Detalle::marcar((string) $a['nombre'], (string) $p['nombre']) : e($a['nombre']) ?></td>
          <td><?php if ($p): ?><?= \App\Modules\Padron\Services\Detalle::marcar((string) $p['nombre'], (string) $a['nombre']) ?><br><?= $marca($a['coincide']) ?><?php else: ?><span class="val-no">Sin registro con ese número</span><?php endif; ?></td>
          <?php if ($otra): ?><td><?= \App\Modules\Padron\Services\Detalle::marcar((string) $otra['nombre'], (string) $a['nombre']) ?></td><?php endif; ?></tr>
        <tr><th>Número de cuenta</th>
          <td><?= e($a['cuenta']) ?><?= $yo['anterior'] !== '' ? '<br><small class="texto-suave">Antes había puesto ' . e($yo['anterior']) . '</small>' : '' ?></td>
          <td><?= $p ? e($p['cuenta']) : '—' ?></td>
          <?php if ($otra): ?><td><?= e($a['cuenta']) ?><br><small class="texto-suave">ya validado aquí</small></td><?php endif; ?></tr>
        <tr><th>Carrera</th>
          <td><?= !empty($yo['siglas']) ? e($yo['siglas'] . ' · ' . $yo['programa']) : 'Sin registrar' ?></td>
          <td><?php if ($p): foreach ($a['padron'] as $x): ?><?= e($x['plan_version']) ?><br><?php endforeach; if ($p['programa_id'] && $yo['programa_id']): ?><?= $marca((int) $p['programa_id'] === (int) $yo['programa_id']) ?><?php endif; else: ?>—<?php endif; ?></td>
          <?php if ($otra): ?><td><?= !empty($otra['siglas']) ? e($otra['siglas'] . ' · ' . $otra['programa']) : 'Sin registrar' ?></td><?php endif; ?></tr>
        <tr><th>Situación</th><td class="val-nada">—</td>
          <td><?php if ($p): foreach ($a['padron'] as $x): ?>Ingreso <?= e($x['periodo_inicio']) ?> · <?= e($situacion($x)) ?><br><?php endforeach; else: ?>—<?php endif; ?></td>
          <?php if ($otra): ?><td class="val-nada">—</td><?php endif; ?></tr>
        <tr><th>Correo</th>
          <td class="val-correo"><?= e($a['email']) ?><br><?= $yo['verificado'] ? '<span class="val-si">✓ verificado</span>' : '<span class="val-no">sin verificar</span>' ?></td>
          <td><small class="texto-suave">El padrón no trae correo</small></td>
          <?php if ($otra): ?><td class="val-correo"><?= e($otra['email']) ?><br><?= $otra['verificado'] ? '<span class="val-si">✓ verificado</span>' : '<span class="val-no">sin verificar</span>' ?></td><?php endif; ?></tr>
        <tr><th>Cuenta creada</th><td><?= e($fecha($yo['creado_en'])) ?></td><td class="val-nada">—</td><?php if ($otra): ?><td><?= e($fecha($otra['creado_en'])) ?></td><?php endif; ?></tr>
        <tr><th>Registró el número</th><td><?= e($fecha($yo['registro_numero'])) ?></td><td class="val-nada">—</td><?php if ($otra): ?><td><?= e($fecha($otra['registro_numero'])) ?></td><?php endif; ?></tr>
        <tr><th>Última actividad</th><td><?= e($fecha($yo['actividad'])) ?></td><td class="val-nada">—</td><?php if ($otra): ?><td><?= e($fecha($otra['actividad'])) ?></td><?php endif; ?></tr>
      </tbody></table></div>

    <?php if ($a['sugerencias']): ?>
      <h5>Registros parecidos en el padrón</h5>
      <?php foreach ($a['sugerencias'] as $s): ?>
        <form method="post" action="<?= url('padron/validar/corregir') ?>" class="val-sugerencia" data-confirm="¿Registrar el número <?= e($s['cuenta']) ?> en la cuenta de <?= e($a['nombre']) ?>?">
          <?= $ocultos ?><input type="hidden" name="nombre" value="<?= e($a['nombre']) ?>"><input type="hidden" name="email" value="<?= e($a['email']) ?>"><input type="hidden" name="cuenta" value="<?= e($s['cuenta']) ?>">
          <span><?= \App\Modules\Padron\Services\Detalle::marcar((string) $s['nombre'], (string) $a['nombre']) ?><br><small class="texto-suave">Cuenta <?= e($s['cuenta']) ?><?= $s['numero_parecido'] ? ' (casi igual a la capturada)' : '' ?> · <?= e($s['plan_version']) ?> · ingreso <?= e($s['periodo_inicio']) ?> · <?= e($situacion($s)) ?></small></span>
          <button class="btn btn-mini" type="submit">Usar este número</button>
        </form>
      <?php endforeach; ?>
    <?php endif; ?>

    <div class="val-decidir">
      <?php if ($otra && !empty($a['mismo'])): ?>
        <form method="post" action="<?= url('padron/validar/alumno') ?>" data-confirm="¿Conservar <?= e($yo['email']) ?> y deshabilitar <?= e($otra['email']) ?>? La cuenta deshabilitada ya no podrá entrar.">
          <?= $ocultos ?><button class="btn<?= $a['recomendada'] === 'unificar' ? ' btn-primario' : '' ?>" type="submit" name="decision" value="unificar">Conservar esta cuenta y deshabilitar la otra</button></form>
        <form method="post" action="<?= url('padron/validar/alumno') ?>" data-confirm="¿Conservar <?= e($otra['email']) ?> y deshabilitar <?= e($yo['email']) ?>? La cuenta deshabilitada ya no podrá entrar.">
          <?= $ocultos ?><button class="btn<?= $a['recomendada'] === 'unificar_otra' ? ' btn-primario' : '' ?>" type="submit" name="decision" value="unificar_otra">Conservar la otra y deshabilitar esta</button></form>
      <?php elseif ($otra): ?>
        <form method="post" action="<?= url('padron/validar/alumno') ?>" data-confirm="¿Pasar el número <?= e($a['cuenta']) ?> a esta cuenta? La otra cuenta se queda sin número validado.">
          <?= $ocultos ?><button class="btn<?= $a['recomendada'] === 'pasar' ? ' btn-primario' : '' ?>" type="submit" name="decision" value="pasar">Pasar el número a esta cuenta</button></form>
      <?php else: ?>
        <form method="post" action="<?= url('padron/validar/alumno') ?>"><?= $ocultos ?><button class="btn<?= $a['recomendada'] === 'validar' ? ' btn-primario' : '' ?>" type="submit" name="decision" value="aceptar">Validar como está</button></form>
      <?php endif; ?>
      <details class="val-editar"><summary>Corregir datos</summary>
        <form method="post" action="<?= url('padron/validar/corregir') ?>"><?= $ocultos ?>
          <label>Nombre<input type="text" name="nombre" maxlength="120" required value="<?= e($a['nombre']) ?>"></label>
          <label>Correo institucional<input type="email" name="email" maxlength="75" required value="<?= e($a['email']) ?>"></label>
          <label>Número de cuenta<input type="text" name="cuenta" maxlength="12" inputmode="numeric" value="<?= e($a['cuenta']) ?>"></label>
          <div><button class="btn btn-mini" type="submit">Guardar y comparar con el padrón</button></div>
        </form></details>
      <details class="val-editar"><summary>Rechazar</summary>
        <form method="post" action="<?= url('padron/validar/alumno') ?>"><?= $ocultos ?>
          <label>Motivo (el alumno lo verá en su perfil)<input type="text" name="motivo" maxlength="300" required></label>
          <div><button class="btn btn-mini btn-peligro" type="submit" name="decision" value="rechazar">Rechazar</button></div>
        </form></details>
    </div>
  </article>
  <?php endforeach; ?>
</section>

<section class="card" style="padding:20px">
  <h3 style="margin-top:0">Registros de profesores</h3>
  <p class="texto-suave">Personas que se registraron como profesores, o cuyo nombre coincide con el de un profesor del directorio sin cuenta. Al confirmar, la cuenta recibe las funciones de profesor y sus constancias. Solo aparecen cuentas con el correo verificado y que no es de alumno; a ellas no se les pide número de cuenta.</p>
  <?php if (!$profesores): ?><p class="texto-suave">No hay registros de profesores por confirmar.</p><?php else: ?>
  <table class="val-tabla"><thead><tr><th>Cuenta</th><th>Profesor del directorio</th><th></th></tr></thead><tbody>
  <?php foreach ($profesores as $c): foreach ($c['candidatos'] as $k => $cand): ?>
    <tr>
      <td><?= e($c['nombre']) ?><br><small class="texto-suave"><?= e($c['email']) ?><?= !empty($c['declaro']) ? ' · marcó «Soy profesor(a)» al registrarse' : '' ?></small>
        <?php if ($k === array_key_first($c['candidatos'])): ?>
        <details class="val-editar"><summary>Corregir datos</summary>
          <form method="post" action="<?= url('padron/validar/corregir') ?>">
            <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="usuario_id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="cuenta" value="">
            <label>Nombre<input type="text" name="nombre" maxlength="120" required value="<?= e($c['nombre']) ?>"></label>
            <label>Correo institucional<input type="email" name="email" maxlength="75" required value="<?= e($c['email']) ?>"></label>
            <div><button class="btn btn-mini" type="submit">Guardar</button></div>
          </form>
        </details>
        <?php endif; ?></td>
      <td><?= e($cand['nombre']) ?></td>
      <td><form method="post" action="<?= url('padron/validar/profesor') ?>"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="usuario_id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="profesor_id" value="<?= (int) $cand['id'] ?>"><button class="btn btn-primario" type="submit">Es la misma persona</button></form></td>
    </tr>
  <?php endforeach; endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</section>

<?php if ($enviados): ?>
<details class="card" style="padding:16px 20px;margin-top:18px">
  <summary><strong>Correos enviados a alumnos (<?= count($enviados) ?>)</strong></summary>
  <?php foreach ($enviados as $v): ?>
  <details class="val-sugerencia" style="display:block">
    <summary><?= e($v['nombre']) ?> · enviado el <?= e(date('d/m/Y H:i', strtotime((string) $v['enviado_en']))) ?> · <?= $v['acuse_en'] ? '<span class="val-si">✓ acusó de recibido el ' . e(date('d/m/Y H:i', strtotime((string) $v['acuse_en']))) . '</span>' : '<span class="val-no">sin acuse todavía</span>' ?></summary>
    <p class="val-correo"><small class="texto-suave">Para: <?= e($v['para']) ?><?= $v['copia'] ? ' · Copia: ' . e($v['copia']) : '' ?></small></p>
    <div><?= texto_enlazado($v['mensaje']) ?></div>
  </details>
  <?php endforeach; ?>
</details>
<?php endif; ?>
