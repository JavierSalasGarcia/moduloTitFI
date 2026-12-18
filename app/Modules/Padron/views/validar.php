<?php
$csrf = e(\App\Core\Auth::csrfToken());
$motivos = [
    'sin_padron' => 'Aún no había padrón cargado',
    'no_encontrada' => 'El número de cuenta no está en el padrón',
    'nombre_distinto' => 'El nombre no coincide con el del padrón',
    'otra_cuenta' => 'Otra cuenta de Traza FI ya tiene validado ese número',
];
?>
<style>.val-tabla{width:100%;border-collapse:collapse}.val-tabla td,.val-tabla th{padding:8px;border-bottom:1px solid var(--gris-100,#eee);text-align:left;vertical-align:top}.val-acciones{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.val-acciones input[type=text]{min-width:220px}.val-editar{margin-top:8px}.val-editar form{display:grid;gap:8px;max-width:420px;margin-top:8px}</style>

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
  <p class="texto-suave">Alumnos cuyo número de cuenta o nombre no coincidió con el padrón de SICDE. Compara lo que capturaron con lo que dice el padrón; si rechazas, escribe el motivo: el alumno lo verá en su perfil y podrá corregir su número.</p>
  <?php if (!$hayPadron): ?><p class="texto-suave">Todavía no hay padrón cargado: súbelo en <a href="<?= url('padron') ?>">Padrón de alumnos</a> para que la mayoría de los números se validen solos.</p><?php endif; ?>
  <?php if (!$alumnos): ?><p class="texto-suave">No hay números de cuenta por validar.</p><?php else: ?>
  <table class="val-tabla"><thead><tr><th>Cuenta de Traza FI</th><th>Número capturado</th><th>Padrón</th><th></th></tr></thead><tbody>
  <?php foreach ($alumnos as $a): ?>
    <tr>
      <td><?= e($a['nombre']) ?><br><small class="texto-suave"><?= e($a['email']) ?></small></td>
      <td><?= e($a['cuenta']) ?><br><small class="texto-suave"><?= e($motivos[$a['motivo']] ?? '') ?></small></td>
      <td><?php if (!$a['padron']): ?><span class="texto-suave">Sin registro</span><?php else: foreach ($a['padron'] as $p): ?>
        <?= e($p['nombre']) ?><br><small class="texto-suave"><?= e($p['plan_version']) ?> · ingreso <?= e($p['periodo_inicio']) ?><?= $p['periodo_termino'] ? ' · término ' . e($p['periodo_termino']) : '' ?><?= $p['periodo_baja'] || $p['fecha_baja'] ? ' · baja' : '' ?></small><br>
      <?php endforeach; endif; ?></td>
      <td>
        <form method="post" action="<?= url('padron/validar/alumno') ?>" class="val-acciones">
          <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="usuario_id" value="<?= (int) $a['usuario_id'] ?>">
          <button class="btn btn-primario" type="submit" name="decision" value="aceptar">Validar</button>
          <input type="text" name="motivo" maxlength="300" placeholder="Motivo, si lo rechazas" aria-label="Motivo del rechazo">
          <button class="btn" type="submit" name="decision" value="rechazar">Rechazar</button>
        </form>
        <details class="val-editar"><summary>Corregir datos</summary>
          <form method="post" action="<?= url('padron/validar/corregir') ?>">
            <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="usuario_id" value="<?= (int) $a['usuario_id'] ?>">
            <label>Nombre<input type="text" name="nombre" maxlength="120" required value="<?= e($a['nombre']) ?>"></label>
            <label>Correo institucional<input type="email" name="email" maxlength="75" required value="<?= e($a['email']) ?>"></label>
            <label>Número de cuenta<input type="text" name="cuenta" maxlength="12" inputmode="numeric" value="<?= e($a['cuenta']) ?>"></label>
            <div><button class="btn btn-mini" type="submit">Guardar y comparar con el padrón</button></div>
          </form>
        </details>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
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
