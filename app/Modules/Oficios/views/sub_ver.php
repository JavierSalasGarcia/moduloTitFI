<?php
/** @var array $o @var array $historial @var array $adjuntos @var bool $puedeFirmar @var bool $puedeEditar @var int[] $mueveFirmas @var ?array $area @var bool $entregado @var bool $faltaAviso */
use App\Core\Auth;
use App\Modules\Oficios\Services\Firmas;
use App\Modules\Oficios\Services\OficiosSub;
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$acciones = ['creado' => 'Creado', 'editado' => 'Editado', 'enviado' => 'Enviado a firma', 'a_borrador' => 'Regresó a borrador', 'anexo' => 'Anexo agregado', 'devuelto' => 'Devuelto por el titular', 'primera_firma' => 'Primera firma', 'lugar_firma' => 'Lugar de la firma', 'firmado' => 'Firmado', 'firma_corregida' => 'Firma corregida', 'sustituido' => 'Emitido de nuevo en sustitución', 'aviso_sustitucion' => 'Aviso de la sustitución', 'correo' => 'Correo', 'correo_fallo' => 'Correo sin enviar', 'sin_correo' => 'Sin correo', 'correo_capturado' => 'Correo capturado', 'otro_medio' => 'Entregado por otro medio', 'otro_medio_quitado' => 'Vuelve a pendiente', 'descarga_externa' => 'Descargado', 'enlace_anulado' => 'Enlace anulado', 'aviso_coordinacion' => 'Aviso a la Coordinación', 'reabierto' => 'Reabierto', 'entrega_externa' => 'Sin envío automático', 'confirmado' => 'Confirmado por el destinatario', 'confirmado_quitado' => 'Confirmación retirada', 'cursos' => 'Cursos elegidos', 'aviso' => 'Notificación en Traza FI', 'recordado' => 'Recordatorio de curso', 'cancelado' => 'Cancelado'];
$edita = $puedeEditar && in_array($o['estado'], ['borrador', 'en_firma'], true);
$dos = Firmas::segunda($o) !== '';
?>
<?php \App\Core\Portada::desde(__DIR__ . '/_portada.php', get_defined_vars()); ?>
<p style="margin:0 0 10px"><a href="<?= e(url('oficios/subdireccion')) ?>">← Oficios</a></p>
<section class="card">
  <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
    <h2 style="margin:0;font-size:24px"><?= e($o['numero_texto'] ?: 'Borrador sin número') ?></h2>
    <span class="chip"><?= e(OficiosSub::ESTADOS[$o['estado']] ?? $o['estado']) ?></span>
  </div>
  <?php if ($o['estado'] === 'borrador' && $o['observacion']): ?><p style="background:#fffbeb;border:1px solid #f1e1a6;border-radius:8px;padding:10px 12px;margin:12px 0 0"><strong>El titular lo devolvió:</strong> <?= e($o['observacion']) ?></p><?php endif; ?>
  <dl class="datos-lista" style="margin:14px 0 0;display:grid;grid-template-columns:max-content 1fr;gap:6px 16px">
    <dt><strong>Área</strong></dt><dd style="margin:0"><?= e($area['nombre'] ?? 'Subdirección Académica') ?></dd>
    <dt><strong>Quién firma</strong></dt><dd style="margin:0"><?php foreach (Firmas::firmantes($o) as $i => $f): ?><?= e($f['nombre']) ?> — <?= e(implode(' ', $f['cargo'])) ?><?php if ($dos && $o['estado'] === 'en_firma'): ?> · <strong><?= $i + 1 < Firmas::turno($o) ? 'ya firmó' : ($i + 1 === Firmas::turno($o) ? 'en turno' : 'firma después') ?></strong><?php endif; ?><br><?php endforeach; ?></dd>
    <dt><strong>Asunto</strong></dt><dd style="margin:0"><?= e($o['asunto']) ?></dd>
    <dt><strong>Destinatario</strong></dt><dd style="margin:0"><?php foreach ($o['dest'] as $d): ?><?= e($d['nombre']) ?><?= $d['cargo'] ? ' — ' . e(str_replace("\n", ' · ', (string) $d['cargo'])) : '' ?><br><?php endforeach; ?></dd>
    <?php
      $implicados = \App\Modules\Oficios\Services\Implicados::paraFormulario($o);
      $entregas = $implicados && $o['estado'] === 'firmado' ? \App\Modules\Oficios\Services\Entrega::avance($o) : [];
      $editablesX = array_flip(array_map(\App\Modules\Oficios\Services\Entregas::clave(...), \App\Modules\Oficios\Services\Implicados::de($o)));
      $correosX = [];   // por clave, para saber quién no tiene cuenta
      foreach ([...(array) $o['dest'], ...\App\Modules\Oficios\Services\Implicados::de($o)] as $d) { $correosX[\App\Modules\Oficios\Services\Entregas::clave($d)] = \App\Modules\Oficios\Services\Destinatarios::correoDe($d); }
      $correoDest = $o['dest'] ? \App\Modules\Oficios\Services\Destinatarios::correoDe($o['dest'][0]) : '';
      $envio = $o['estado'] === 'firmado' ? \App\Core\Database::una("SELECT accion, creado_en FROM ofs_historial WHERE oficio_id = ? AND accion IN ('correo','correo_fallo','sin_correo') ORDER BY id DESC LIMIT 1", [(int) $o['id']]) : null;
    ?>
    <dt><strong>Envío</strong></dt><dd style="margin:0">
      <?php if ($entregas): ?>
        <?php foreach ($entregas as $x): $correoX = $correosX[$x['clave']] ?? ''; $sinCuenta = $correoX !== '' && !\App\Modules\Oficios\Services\Externos::tieneCuenta($correoX); ?>
        <div style="padding:4px 0"><?= e($x['nombre']) ?> · <span style="color:<?= in_array($x['estado'], ['enviado', 'otro_medio'], true) ? '#166534' : '#92400e' ?>"><?= e(['enviado' => 'enviado por correo' . ($sinCuenta ? '' : ' y en su bandeja') . ' el ' . date('d/m/Y H:i', strtotime((string) $x['actualizado_en'])), 'fallo' => 'no se pudo enviar el correo', 'sin_correo' => 'sin correo', 'otro_medio' => 'entregado por otro medio', 'enviando' => 'envío sin confirmar', 'pendiente' => 'pendiente'][$x['estado']]) ?></span>
          <?php if ($x['enlaces']): ?><br><small class="texto-suave"><?= $x['vigentes'] ? 'Con enlace personal' : 'Enlace anulado' ?> · <?= $x['descargas'] ? 'descargado el ' . e(date('d/m/Y H:i', strtotime((string) $x['ultima_descarga']))) . ((int) $x['descargas'] > 1 ? ' (' . (int) $x['descargas'] . ' veces)' : '') : 'sin descargar desde el enlace' ?></small><?php endif; ?>
          <?php $datosX = $csrf . '<input type="hidden" name="clave" value="' . e($x['clave']) . '"><input type="hidden" name="ids[]" value="' . (int) $o['id'] . '"><input type="hidden" name="volver" value="' . (int) $o['id'] . '">'; $accionX = e(url('oficios/subdireccion/entregas')); ?>
          <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
          <?php if ($x['estado'] === 'otro_medio'): ?><form method="post" action="<?= $accionX ?>" style="margin:0"><?= $datosX ?><button class="btn btn-mini" name="accion" value="pendiente">Regresar a pendiente</button></form><?php endif; ?>
          <?php if ($sinCuenta && in_array($x['estado'], ['enviado', 'fallo', 'enviando'], true)): ?><form method="post" action="<?= $accionX ?>" style="margin:0" onsubmit="return confirm('Se le mandará otra vez el correo, con un enlace nuevo. ¿Enviar?')"><?= $datosX ?><button class="btn btn-mini" name="accion" value="reenviar">Reenviar</button></form><?php endif; ?>
          <?php if ($x['vigentes']): ?><form method="post" action="<?= $accionX ?>" style="margin:0" onsubmit="return confirm('El enlace dejará de descargar el documento. El PDF que ya recibió por correo no se puede retirar. ¿Anularlo?')"><?= $datosX ?><button class="btn btn-mini" name="accion" value="anular">Anular enlace</button></form><?php endif; ?>
          </div>
          <?php if ($x['estado'] === 'sin_correo' || ($sinCuenta && isset($editablesX[$x['clave']]))): ?>
          <details<?= $x['estado'] === 'sin_correo' ? ' open' : '' ?>><summary><?= $x['estado'] === 'sin_correo' ? 'Escribir su correo' : 'Corregir su correo' ?></summary>
            <form method="post" action="<?= $accionX ?>" style="display:flex;gap:6px;flex-wrap:wrap;margin:6px 0 0"><?= $datosX ?><input type="hidden" name="accion" value="correo"><input type="email" name="correo" required maxlength="190" autocomplete="off" value="<?= e($correoX) ?>" aria-label="Correo de <?= e($x['nombre']) ?>" style="min-width:240px"><button class="btn btn-mini" type="submit">Guardar y enviar</button></form>
            <?php if ($x['estado'] === 'sin_correo'): ?><form method="post" action="<?= $accionX ?>" style="margin:6px 0 0"><?= $datosX ?><button class="btn btn-mini" name="accion" value="otro_medio">Ya lo entregué por otro medio</button></form><?php endif; ?>
          </details>
          <?php endif; ?></div>
        <?php endforeach; ?>
        <?php if ($puedeEditar && in_array('fallo', array_column($entregas, 'estado'), true)): ?><form method="post" action="<?= e(url('oficios/subdireccion/' . (int) $o['id'] . '/entregas/reintentar')) ?>"><?= $csrf ?><button class="btn btn-mini" type="submit">Reintentar los que fallaron</button></form><?php endif; ?>
      <?php elseif ($implicados): ?>
        <?php foreach ($implicados as $x): ?><?= e($x['nombre']) ?> · <?= $x['correo'] !== '' ? e($x['correo']) : '<strong style="color:#92400e">sin correo</strong>' ?><br><?php endforeach; ?>
        <?php if ($o['estado'] !== 'firmado'): ?><small class="texto-suave">Les llegará a su bandeja de Oficios y por correo al quedar la última firma.</small><?php endif; ?>
      <?php elseif ($correoDest !== ""): ?>
        <?= e($correoDest) ?>
        <?php if (\App\Modules\Oficios\Services\Lote::entregaExterna($o)): ?> · <strong>no se envía al firmarse</strong>: <?= empty(\App\Modules\Oficios\Services\Lote::datos($o)['avisar']) ? 'ni correo ni aviso' : 'sin correo; la notificación en Traza FI sale en la fecha del oficio' ?>; el envío se hace por fuera de la plataforma. Aparece en su bandeja de Oficios a partir de la fecha del oficio.
        <?php elseif ($envio && $envio['accion'] === 'correo'): ?> · <span style="color:#166534">enviado por correo el <?= e(date('d/m/Y H:i', strtotime((string) $envio['creado_en']))) ?> y en su bandeja de Oficios</span>
        <?php elseif ($envio && $envio['accion'] === 'correo_fallo'): ?><br><span style="color:#b91c1c"><strong>No se pudo enviar el correo:</strong> hazle llegar el oficio por otro medio.</span>
        <?php elseif ($o['estado'] !== 'firmado'): ?> · se enviará por correo y a su bandeja de Oficios al firmarse<?php endif; ?>
      <?php else: ?>
        <span style="color:#92400e"><strong>Sin correo electrónico:</strong> este oficio no se enviará solo; hay que hacerlo llegar al destinatario por otro medio.</span>
      <?php endif; ?>
    </dd>
    <dt><strong>Fecha</strong></dt><dd style="margin:0"><?= $o['fecha'] ? e(date('d/m/Y', strtotime((string) $o['fecha']))) : '—' ?></dd>
    <dt><strong>Redactó</strong></dt><dd style="margin:0"><?= e($o['autor']) ?></dd>
    <?php if ($o['estado'] === 'firmado'): ?>
      <?php if (($o['tipo_firma'] ?? 'efirma') === 'autografa'): ?>
        <dt><strong>Firma</strong></dt><dd style="margin:0">Autógrafa digitalizada, con sello y trama antialteración</dd>
      <?php else: ?>
        <dt><strong>Firma</strong></dt><dd style="margin:0">e.firma del SAT · certificado No. <?= e((string) $o['cert_serie']) ?><br><small class="texto-suave"><?= e((string) $o['cert_nombre']) ?> · vigencia <?= e((string) $o['cert_vigencia']) ?></small></dd>
      <?php endif; ?>
      <dt><strong>Firmado</strong></dt><dd style="margin:0"><?= e(date('d/m/Y H:i', strtotime((string) $o['firmado_en']))) ?></dd>
      <?php if (($o['tipo_firma'] ?? 'efirma') !== 'autografa'): ?><dt><strong>Cadena del certificado</strong></dt><dd style="margin:0"><?= e((string) $o['cadena_estado']) ?></dd><?php endif; ?>
      <dt><strong>Huella (SHA-256)</strong></dt><dd style="margin:0;word-break:break-all"><small class="monoespacio"><?= e((string) $o['sha256']) ?></small></dd>
      <dt><strong>Verificación</strong></dt><dd style="margin:0"><a href="<?= e(OficiosSub::urlVerificacion((string) $o['codigo'])) ?>" target="_blank" rel="noopener">Página pública de verificación</a></dd>
    <?php endif; ?>
  </dl>
  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px">
    <a class="btn btn-primario" href="<?= e(url('oficios/subdireccion/' . (int) $o['id'] . '/pdf')) ?>" target="_blank" rel="noopener"><?= $o['estado'] === 'firmado' ? 'Descargar el oficio firmado (PDF)' : 'Ver la vista previa (PDF)' ?></a>
    <?php if ($edita): ?><a class="btn" href="<?= e(url(\App\Modules\Oficios\Services\Borradores::editable($o) ? 'oficios/subdireccion/borradores?id=' . (int) $o['id'] : 'oficios/subdireccion/' . (int) $o['id'] . '/editar')) ?>">Editar</a><?php endif; ?>
    <?php if ($mueveFirmas): ?><a class="btn" href="<?= e(url('oficios/subdireccion/' . (int) $o['id'] . '/lugar-firma')) ?>">Mover mi firma</a><?php endif; ?>
    <?php if ($edita && $o['estado'] === 'borrador'): ?>
      <form method="post" action="<?= e(url('oficios/subdireccion/' . (int) $o['id'] . '/enviar')) ?>" onsubmit="return confirm('Se asignará el siguiente número de oficio y quedará en firma<?= $dos ? ' de las dos personas, en orden' : ' del titular' ?>. ¿Enviar?')"><?= $csrf ?><button class="btn btn-primario" type="submit">Enviar a firma</button></form>
    <?php endif; ?>
    <?php if ($o['estado'] === 'en_firma' && $puedeFirmar): ?>
      <a class="btn btn-primario" href="<?= e(url('oficios/subdireccion/' . (int) $o['id'] . '/firmar')) ?>">Firmar (e.firma o autógrafa)</a>
    <?php endif; ?>
    <?php if ($o['estado'] === 'firmado' && $puedeFirmar && $o['tipo_firma'] === 'autografa' && !$dos): ?>
      <a class="btn" href="<?= e(url('oficios/subdireccion/' . (int) $o['id'] . '/corregir-firma')) ?>"><?= $entregado ? 'Emitir de nuevo en sustitución' : 'Corregir firma' ?></a>
    <?php endif; ?>
    <?php if ($o['estado'] === 'firmado' && $puedeFirmar && $faltaAviso): ?>
      <form method="post" action="<?= e(url('oficios/subdireccion/' . (int) $o['id'] . '/firma/avisar')) ?>" onsubmit="return confirm('Se avisará al destinatario que esta versión sustituye a la anterior. ¿Enviar?')"><?= $csrf ?><button class="btn btn-primario" type="submit">Avisar al destinatario</button></form>
    <?php endif; ?>
    <?php if ($o['estado'] === 'firmado' && $puedeFirmar): ?>
      <form method="post" action="<?= e(url('oficios/subdireccion/' . (int) $o['id'] . '/reabrir')) ?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center" onsubmit="return confirm('El oficio dejará de aparecer como firmado hasta que lo firmes de nuevo, y se enviará otra vez al destinatario. ¿Reabrirlo?')"><?= $csrf ?>
        <input type="text" name="motivo" maxlength="200" placeholder="Qué se va a corregir (opcional)" aria-label="Qué se va a corregir" style="min-width:230px">
        <button class="btn" type="submit">Reabrir para editar y volver a firmar</button></form>
    <?php endif; ?>
    <?php if ($edita): ?>
      <form method="post" action="<?= e(url('oficios/subdireccion/' . (int) $o['id'] . '/cancelar')) ?>" onsubmit="var m = prompt('Motivo de la cancelación:'); if (!m) return false; this.motivo.value = m; return true;"><?= $csrf ?><input type="hidden" name="motivo"><button class="btn btn-mini btn-peligro" type="submit">Cancelar oficio</button></form>
    <?php endif; ?>
  </div>
</section>
<?php if ($adjuntos): ?>
<section class="card">
  <h3 style="margin:0 0 8px;font-size:16px">Anexos</h3>
  <p class="texto-suave" style="margin:0 0 8px"><small>Acompañan al oficio, pero no forman parte del PDF que se firma.</small></p>
  <ul style="margin:0;padding-left:18px">
    <?php foreach ($adjuntos as $a): ?><li><a href="<?= e(url('oficios/subdireccion/' . (int) $o['id'] . '/adjunto/' . (int) $a['id'])) ?>"><?= e($a['nombre']) ?></a> <small class="texto-suave">(<?= e(number_format(max(1, (int) round($a['bytes'] / 1024)))) ?> KB)</small></li><?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php if ($historial): ?>
<section class="card">
  <h3 style="margin:0 0 8px;font-size:16px">Historial</h3>
  <ul style="margin:0;padding-left:18px">
    <?php foreach ($historial as $h): ?><li><strong><?= e($acciones[$h['accion']] ?? $h['accion']) ?></strong> · <?= e(date('d/m/Y H:i', strtotime((string) $h['creado_en']))) ?><?= $h['nombre'] ? ' · ' . e($h['nombre']) : '' ?><?= $h['nota'] ? ' — ' . e($h['nota']) : '' ?></li><?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
