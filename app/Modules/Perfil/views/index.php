<?php
$rolEtiquetas=['admin'=>'Administración','titular'=>'Titular','operativo'=>'Operativo','coordinador'=>'Coordinador','profesor'=>'Profesor','alumno'=>'Alumno','bibliotecario'=>'Bibliotecario'];
$vigente=fn($r)=>(int)$r['activo']===1 && (empty($r['fecha_fin']) || $r['fecha_fin']>=date('Y-m-d'));
?>
<style>.perfil-cabecera{display:flex;gap:16px;align-items:center;margin-bottom:18px}.perfil-avatar{width:58px;height:58px;border-radius:50%;display:grid;place-items:center;background:var(--verde-900);color:white;font-size:22px;font-weight:700}.perfil-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.perfil-lista{margin:0;padding:0;list-style:none}.perfil-lista li{padding:11px 0;border-bottom:1px solid var(--gris-100)}.perfil-lista li:last-child{border-bottom:0}.perfil-estado{font-size:11px;border-radius:12px;padding:2px 7px;background:#e8f5e9;color:#2e7d32}.perfil-estado.hist{background:#f1f5f9;color:#64748b}@media(max-width:760px){.perfil-grid{grid-template-columns:1fr}}</style>
<section class="card" style="padding:22px;margin-bottom:18px">
  <div class="perfil-cabecera"><div class="perfil-avatar"><?= e(mb_strtoupper(mb_substr($usuarioPerfil['nombre'],0,1))) ?></div><div><h2 style="margin:0"><?= e($usuarioPerfil['nombre']) ?></h2><p class="texto-suave" style="margin:4px 0 0"><?= e($usuarioPerfil['email']) ?> · <?= e($rolEtiquetas[$usuarioPerfil['rol']]??$usuarioPerfil['rol']) ?></p></div></div>
  <div class="perfil-grid"><div><strong>Departamento o adscripción</strong><p><?= e($usuarioPerfil['departamento']?:'Sin adscripción registrada') ?></p></div><div><strong>Programa principal</strong><p><?= e($usuarioPerfil['programa']?:'Sin programa principal') ?></p></div></div>
  <?php if ($restringido === 'alumno'): ?><p style="margin:10px 0 0"><a class="btn" href="<?= e(url('perfil/completar')) ?>">Actualizar mi semestre</a></p><?php endif; ?>
</section>
<?php // Pestañas de «Mi perfil» (App\Core\Pestanas, centro «perfil»): cada panel se muestra solo; sin JavaScript se ven todos. ?>
<div data-panel id="p-datos">
<section class="card" style="padding:20px;margin-bottom:18px" id="datos">
  <h3 style="margin-top:0">Mis datos</h3>
  <p class="texto-suave">Se usan en oficios, formatos y correos de toda la plataforma (por ejemplo «Estimada Dra. …»). Si ya aparecen datos tuyos, revísalos y corrígelos; si faltan, complétalos.</p>
  <?php $fijo = static fn(string $k): string => !empty($datosActuales[$k]) ? 'disabled' : ''; ?>
  <?php if ($restringido !== null): ?><p class="flash flash-alerta" role="note"><strong>Estos datos solo se pueden ingresar una vez.</strong> Para cambiar uno ya capturado, pide el cambio abajo; lo valida la Administración o la Subdirección Académica.<?php if ($restringido === 'alumno'): ?> Tu semestre sí lo puedes actualizar tú.<?php endif; ?></p><?php endif; ?>
  <form method="post" action="<?= url('perfil/tratamiento') ?>" class="formulario" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
    <label>Grado académico<?= $restringido !== null ? ' (solo si ya tienes un título)' : '' ?><input type="text" name="grado" <?= $fijo('grado') ?> maxlength="30" list="grados-lista" value="<?= e((string) ($usuarioPerfil['grado'] ?? '')) ?>" placeholder="<?= $restringido !== null ? 'Déjalo vacío si aún estudias' : 'Ej. Dr., Mtra., Ing.' ?>"></label>
    <label>Género<select name="genero" <?= $fijo('genero') ?>><option value="">Sin indicar</option><option value="masculino" <?= ($usuarioPerfil['genero'] ?? '') === 'masculino' ? 'selected' : '' ?>>Masculino</option><option value="femenino" <?= ($usuarioPerfil['genero'] ?? '') === 'femenino' ? 'selected' : '' ?>>Femenino</option><option value="no_binario" <?= ($usuarioPerfil['genero'] ?? '') === 'no_binario' ? 'selected' : '' ?>>No binario</option></select></label>
    <?php if (!empty($profesor)): ?>
    <label>Número de empleado<input type="text" name="num_empleado" <?= $fijo('num_empleado') ?> inputmode="numeric" pattern="[0-9]{1,12}" maxlength="12" value="<?= e((string) ($profesor['num_empleado'] ?? '')) ?>"></label>
    <label>Plaza<select name="categoria" <?= $fijo('categoria') ?>><option value="">Sin indicar</option><?php foreach (\App\Core\Profesores::CATEGORIAS as $k => $n): ?><option value="<?= e($k) ?>" <?= ($profesor['categoria'] ?? '') === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <?php // Alumnado: el botón solo aparece si queda algo por capturar y dice qué guarda; lo ya capturado va por «Solicitar un cambio».
    $faltaGrado = empty($datosActuales['grado']); $faltaGenero = empty($datosActuales['genero']);
    if ($restringido === null || $faltaGrado || $faltaGenero): ?>
    <button class="btn <?= $restringido !== null && !$faltaGenero ? '' : 'btn-primario' ?>" type="submit"><?= $restringido !== null && !$faltaGenero ? 'Guardar grado' : 'Guardar' ?></button>
    <?php endif; ?>
    <datalist id="grados-lista"><?php foreach (\App\Core\Persona::GRADOS as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?></datalist>
  </form>
  <?php if ($cambioDatos): ?>
    <p class="texto-suave" style="margin:12px 0 0">Tienes un cambio esperando validación, enviado el <?= e(fecha_corta((string) $cambioDatos['creado_en'])) ?>.</p>
  <?php elseif ($restringido !== null): ?>
  <details style="margin-top:14px" <?= $faltaGenero ? '' : 'open' ?>><summary><strong>Solicitar un cambio</strong></summary>
    <form method="post" action="<?= url('perfil/solicitar-cambio') ?>" class="formulario" style="margin-top:10px">
      <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
      <p class="texto-suave" style="margin-top:0">Modifica solo lo que esté mal y explica por qué.</p>
      <label>Grado académico<input type="text" name="grado" maxlength="30" list="grados-lista" value="<?= e((string) ($datosActuales['grado'] ?? '')) ?>"></label>
      <label>Género<select name="genero"><option value="">Sin indicar</option><?php foreach (['masculino' => 'Masculino', 'femenino' => 'Femenino', 'no_binario' => 'No binario'] as $k => $n): ?><option value="<?= $k ?>" <?= ($datosActuales['genero'] ?? '') === $k ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label>
      <label>Carrera o programa<select name="programa_id" data-sin-filtro><option value="">Sin indicar</option><?php foreach ($catalogoProgramas as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) ($datosActuales['programa_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['nombre']) ?></option><?php endforeach; ?></select></label>
      <label>Motivo del cambio<textarea name="motivo" maxlength="500" rows="3" required></textarea></label>
      <button class="btn btn-primario" type="submit">Enviar a validación</button>
    </form>
  </details>
  <?php endif; ?>
</section>
<?php if ($restringido === 'alumno'):
  $estadosCuenta = ['validada' => 'Validado', 'pendiente' => 'En revisión de la Subdirección Académica', 'rechazada' => 'Rechazado'];
  $editableCuenta = !$alumnoCuenta || $alumnoCuenta['estado'] === 'rechazada';
  $adminActuando = isset($_SESSION['impersonador']);
  $puedeCambiarCuenta = !$editableCuenta && ($adminActuando || (int) ($alumnoCuenta['cambios'] ?? 0) === 0); ?>
<section class="card" style="padding:20px;margin-bottom:18px" id="numero-cuenta">
  <h3 style="margin-top:0">Mi número de cuenta</h3>
  <?php if ($alumnoCuenta): ?>
    <p><strong><?= e($alumnoCuenta['cuenta']) ?></strong> <span class="perfil-estado <?= $alumnoCuenta['estado'] === 'validada' ? '' : 'hist' ?>"><?= e($estadosCuenta[$alumnoCuenta['estado']] ?? '') ?></span><?php if ($alumnoCuenta['estado'] === 'validada' && !empty($alumnoCuenta['plan_version'])): ?><br><small class="texto-suave">Plan <?= e($alumnoCuenta['plan_version']) ?> según el padrón de Servicios Escolares.</small><?php endif; ?></p>
    <?php if ($alumnoCuenta['estado'] === 'pendiente' && $alumnoCuenta['motivo'] === 'sin_verificar'): ?><p class="texto-suave">Tu número se comprobará en cuanto verifiques tu correo.</p>
    <?php elseif ($alumnoCuenta['estado'] === 'pendiente' && $alumnoCuenta['motivo'] === 'correo_distinto'): ?><p class="flash flash-alerta" role="note">Este número no es el que tenemos para tu correo. Compáralo con tu credencial: si está mal, corrígelo aquí abajo; si está bien, la Subdirección Académica lo revisará.</p>
    <?php elseif ($alumnoCuenta['estado'] === 'pendiente'): ?><p class="texto-suave">Tu número o tu nombre no coincidieron con el padrón de Servicios Escolares, así que la Subdirección Académica lo revisará. No necesitas hacer nada más.</p><?php endif; ?>
    <?php if ($alumnoCuenta['estado'] === 'rechazada'): ?><p class="flash flash-alerta" role="note">No se aceptó tu número de cuenta<?= $alumnoCuenta['motivo'] !== '' && !in_array($alumnoCuenta['motivo'], ['sin_padron', 'no_encontrada', 'nombre_distinto', 'otra_cuenta', 'correo_distinto'], true) ? ': ' . e($alumnoCuenta['motivo']) : '' ?>. Revísalo y escríbelo de nuevo.</p><?php endif; ?>
  <?php else: ?>
    <p class="texto-suave">Escribe tu número de cuenta de la UAEMéx (el de tu credencial). Lo comparamos con el padrón de Servicios Escolares para confirmar que eres alumno de la Facultad y conocer tu plan de estudios; lo necesitas para los trámites escolares, como los movimientos de reinscripción.</p>
  <?php endif; ?>
  <?php if ($editableCuenta): ?>
  <form method="post" action="<?= url('perfil/cuenta') ?>" class="formulario" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
    <label>Número de cuenta<input type="text" name="cuenta" inputmode="numeric" autocomplete="off" pattern="[0-9A-Za-z ]{5,12}" maxlength="12" required></label>
    <button class="btn btn-primario" type="submit">Guardar</button>
  </form>
  <?php endif; ?>
  <?php if ($puedeCambiarCuenta): ?>
  <details style="margin-top:8px">
    <summary>¿Tu número de cuenta está mal? <?= $adminActuando ? 'Cámbialo (como administración, sin límite)' : 'Puedes cambiarlo una sola vez' ?></summary>
    <p class="texto-suave" style="margin:8px 0"><?= $adminActuando ? 'El número nuevo se compara con el padrón; si no coincide, queda en revisión de la Subdirección Académica.' : 'Revísalo bien en tu credencial: después de este cambio ya no podrás modificarlo tú. El número nuevo se compara con el padrón; si no coincide, queda en revisión de la Subdirección Académica y no podrás enviar trámites hasta que se valide. Las solicitudes que ya enviaste conservan el número con el que se enviaron.' ?></p>
    <form method="post" action="<?= url('perfil/cuenta') ?>" class="formulario" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end">
      <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
      <label>Número de cuenta correcto<input type="text" name="cuenta" inputmode="numeric" autocomplete="off" pattern="[0-9A-Za-z ]{5,12}" maxlength="12" required></label>
      <button class="btn" type="submit">Cambiar número de cuenta</button>
    </form>
  </details>
  <?php elseif (!$editableCuenta): ?>
  <p class="texto-suave" style="margin:8px 0 0">Ya usaste tu único cambio de número de cuenta. Si hay un error, acude a la Subdirección Académica.</p>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php if (!empty($fiseAplica)):
  $fisePorVencer = \App\Modules\Perfil\FirmaUaemex::porVencer($fiseVigencia ?? null);
  $fiseVencida = $fisePorVencer && (string) $fiseVigencia < date('Y-m-d'); ?>
<section class="card" style="padding:20px;margin-bottom:18px" id="firma-uaemex">
  <h3 style="margin-top:0">Vigencia de mi firma electrónica UAEMéx</h3>
  <p class="texto-suave">Es la firma institucional con la que se firman las actas en el SICDE de Servicios Escolares (por ejemplo, como sinodal de un examen de grado). No es el sello que pone Traza FI en sus documentos. Puedes verificar la fecha de validez de tu firma entrando a <a href="<?= e(\App\Modules\Perfil\FirmaUaemex::URL) ?>" target="_blank" rel="noopener noreferrer">https://fise.uaemex.mx/</a></p>
  <?php if ($fisePorVencer): ?>
    <p role="alert" style="background:#FEF2F2;border-left:4px solid var(--error);padding:10px 12px;border-radius:4px;margin:0 0 12px">
      <strong><?= $fiseVencida ? 'Tu firma electrónica UAEMéx venció el ' : 'Tu firma electrónica UAEMéx vence el ' ?><?= e(\App\Modules\Perfil\FirmaUaemex::fechaLarga((string) $fiseVigencia)) ?>.</strong>
      Renuévala en <a href="<?= e(\App\Modules\Perfil\FirmaUaemex::URL) ?>" target="_blank" rel="noopener noreferrer">https://fise.uaemex.mx/</a> y actualiza aquí la fecha nueva.</p>
  <?php endif; ?>
  <form method="post" action="<?= url('perfil/firma-uaemex') ?>" class="formulario" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
    <label>Vigencia de mi firma electrónica UAEMéx<input type="date" name="fise_vigencia" min="2000-01-01" max="2100-12-31" value="<?= e((string) ($fiseVigencia ?? '')) ?>" aria-describedby="fise-ayuda">
      <small id="fise-ayuda" class="texto-suave" style="display:block;font-weight:400">Opcional. Puedes verificar la fecha de validez de tu firma entrando a <a href="<?= e(\App\Modules\Perfil\FirmaUaemex::URL) ?>" target="_blank" rel="noopener noreferrer">https://fise.uaemex.mx/</a></small></label>
    <button class="btn btn-primario" type="submit" name="accion" value="guardar">Guardar</button>
    <?php if (!empty($fiseVigencia)): ?><button class="btn" type="submit" name="accion" value="borrar">Borrar la fecha</button><?php endif; ?>
  </form>
</section>
<?php endif; ?>
<?php if (!isset($_SESSION['impersonador'])): ?>
<section class="card" style="padding:20px;margin-bottom:18px" id="mi-garabato">
  <h3 style="margin-top:0">Mi garabato de firma</h3>
  <p class="texto-suave">Dibuja tu firma una vez y guárdala: aparecerá sola cada vez que tengas que firmar un documento. Se guarda cifrada y solo tú la ves. Para cambiarla, borra, dibuja otra y guárdala; lo que ya firmaste no cambia.</p>
  <div style="max-width:560px">
    <canvas id="pad-perfil" style="width:100%;height:170px;border:2px dashed var(--gris-300,#cbd5e1);border-radius:10px;background:#fff;display:block;touch-action:none"></canvas>
    <div style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap"><button class="btn btn-mini" type="button" id="pad-perfil-borrar">Borrar</button>
      <button class="btn btn-mini" type="button" id="pad-perfil-celular">Dibujarla en mi celular (QR)</button></div>
  </div>
  <script src="<?= e(url('assets/js/oficios-trazo.js?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/oficios-trazo.js'))) ?>"></script>
  <script>
  (function () {
    var pad = OficioTrazo.montar(document.getElementById('pad-perfil'), { perfil: true });
    document.getElementById('pad-perfil-borrar').addEventListener('click', function () { pad.limpiar(); });
    OficioTrazo.celular({ boton: document.getElementById('pad-perfil-celular'), pad: pad, csrf: <?= json_js(\App\Core\Auth::csrfToken()) ?> });
  })();
  </script>
</section>
<?php endif; ?>
<section class="card" style="padding:20px;margin-bottom:18px" id="correo">
  <h3 style="margin-top:0">Mi correo institucional</h3>
  <p class="texto-suave">Tu cuenta no depende del dominio del correo: si cambia (por ejemplo, de @profesor.uaemex.mx a @uaemex.mx), actualízalo aquí y seguirás siendo la misma cuenta, con tus constancias y accesos.</p>
  <p style="margin:0 0 10px"><strong><?= e((string) ($correos[0] ?? $usuarioPerfil['email'])) ?></strong> <span class="perfil-estado">Vigente</span><?php if (count($correos) > 1): ?><br><small class="texto-suave">También reconocemos para iniciar sesión: <?= e(implode(', ', array_slice($correos, 1))) ?>. Los códigos siempre llegan al vigente.</small><?php endif; ?></p>
  <?php if (!empty($cambioCorreo)): ?>
  <form method="post" action="<?= url('perfil/correo/confirmar') ?>" class="formulario" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
    <label>Código enviado a <?= e($cambioCorreo) ?><input type="text" name="codigo" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></label>
    <button class="btn btn-primario" type="submit">Confirmar cambio</button>
  </form>
  <?php else: ?>
  <form method="post" action="<?= url('perfil/correo') ?>" class="formulario" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
    <label>Correo nuevo<input type="email" name="email" maxlength="75" required placeholder="usuario@uaemex.mx"></label>
    <button class="btn" type="submit">Enviar código</button>
  </form>
  <?php endif; ?>
</section>
<?php if (!empty($whatsappAplica)): ?>
<section class="card" style="padding:20px;margin-bottom:18px" id="whatsapp">
  <h3 style="margin-top:0">Mi WhatsApp (opcional)</h3>
  <p class="texto-suave">Si quieres, déjanos tu número. Lo usaremos <strong>solamente para notificaciones académicas</strong> de la Facultad, como trámites, exámenes y avisos que te corresponden. Solo lo puede ver la Subdirección Académica: no aparece en el directorio ni lo ven otras personas. Puedes cambiarlo o borrarlo cuando quieras. Si no lo registras, tus avisos te siguen llegando igual.</p>
  <form method="post" action="<?= url('perfil/whatsapp') ?>" class="formulario" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
    <label>Número de WhatsApp<input type="tel" name="whatsapp" inputmode="tel" autocomplete="tel" maxlength="25" value="<?= e(\App\Modules\Perfil\Whatsapp::visible($whatsapp ?? null)) ?>" placeholder="722 123 4567" aria-describedby="whatsapp-ayuda">
      <small id="whatsapp-ayuda" class="texto-suave" style="display:block;font-weight:400">10 dígitos. Si es de otro país, empieza con + y su clave.</small></label>
    <label style="display:flex;gap:8px;align-items:center;font-weight:400;flex-basis:100%"><input type="checkbox" name="acepta" value="1" <?= !empty($whatsapp) ? 'checked' : '' ?>> Acepto recibir por WhatsApp notificaciones académicas de la Facultad</label>
    <button class="btn btn-primario" type="submit" name="accion" value="guardar">Guardar</button>
    <?php if (!empty($whatsapp)): ?><button class="btn" type="submit" name="accion" value="borrar">Borrar mi número</button><?php endif; ?>
  </form>
</section>
<?php endif; ?>
<?php if (!empty($declaracion)): ?>
<section class="card" style="padding:20px;margin-bottom:18px">
  <h3 style="margin-top:0">Mis asociaciones en la Facultad</h3>
  <ul class="perfil-lista">
    <li><strong>Profesor(a)</strong> <span class="perfil-estado <?= $declaracion['estado'] === 'enlazada' ? '' : 'hist' ?>"><?= $declaracion['estado'] === 'enlazada' ? 'Enlazado al directorio' : 'Pendiente de confirmar por Recursos Humanos' ?></span></li>
    <?php if (!empty($declaracion['posgrado_siglas'])): ?><li><strong>Estudiante de posgrado</strong> · <?= e($declaracion['posgrado_siglas'] . ' · ' . $declaracion['posgrado']) ?></li><?php endif; ?>
  </ul>
</section>
<?php endif; ?>
<?php if (\App\Core\Auth::tieneRol('alumno')): ?>
<section class="card" style="padding:20px;margin-bottom:18px" id="qr-asistencias">
  <h3 style="margin-top:0">Mi QR de asistencias</h3>
  <p class="texto-suave">Tus profesores lo escanean para registrar tu asistencia. Es el mismo todo el semestre: puedes imprimirlo o mostrarlo en tu celular.</p>
  <a class="btn btn-primario" href="<?= url('herramientas/mi-qr') ?>">Ver e imprimir mi QR</a>
</section>
<?php endif; ?>
<?php if (!empty($profesor)): ?>
<section class="card" style="padding:20px;margin-bottom:18px" id="directorio">
  <h3 style="margin-top:0">Mi nombre en el directorio de profesores</h3>
  <p class="texto-suave">Así aparece tu nombre en constancias y oficios. Vino de la lista de profesores, sin acentos: corrígelos si quieres (por ejemplo «Maria» → «María»). Solo puedes cambiar acentos y mayúsculas.</p>
  <form method="post" action="<?= url('perfil/nombre') ?>" class="formulario" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
    <label>Nombre(s)<input type="text" name="nombre" maxlength="80" required value="<?= e((string) $profesor['nombre']) ?>"></label>
    <label>Primer apellido<input type="text" name="apellido1" maxlength="60" required value="<?= e((string) $profesor['apellido1']) ?>"></label>
    <label>Segundo apellido<input type="text" name="apellido2" maxlength="60" value="<?= e((string) ($profesor['apellido2'] ?? '')) ?>"></label>
    <button class="btn btn-primario" type="submit">Guardar</button>
  </form>
  <?php if ($profesor['imparte']): ?><p class="texto-suave" style="margin-bottom:0"><strong>Imparto clases en:</strong> <?= e(implode(', ', array_map(static fn(array $u): string => $u['nombre'], $profesor['imparte']))) ?>.</p><?php endif; ?>
</section>
<?php endif; ?>
</div>
<div data-panel id="p-academico">
<?php if ($recon !== null): ?>
<section class="card" style="padding:20px;margin-bottom:18px" id="reconocimientos">
  <h3 style="margin-top:0">SNII y perfil deseable PRODEP</h3>
  <?php $exigir = false; ?>
  <p class="texto-suave" style="margin-top:0">Marca si los tienes y anota la vigencia de tu nombramiento.</p>
  <form method="post" action="<?= url('perfil/reconocimientos') ?>" class="formulario">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
    <?php require __DIR__ . '/reconocimientos_campos.php'; ?>
    <button class="btn btn-primario" type="submit">Guardar</button>
  </form>
</section>
<?php endif; ?>
<?php if (\App\Core\Auth::tieneRol('profesor') || !empty($profesor)):
  $miCa = (int) ($cuerpos[0]['id'] ?? 0);
  $porPrograma = [];
  foreach ($organosPosgrado as $o) { $porPrograma[$o['siglas']]['nombre'] = $o['programa']; $porPrograma[$o['siglas']][$o['tipo']] = $o; }
?>
<section class="card" style="padding:20px;margin-bottom:18px" id="academico">
  <h3 style="margin-top:0">Cuerpo Académico y órganos de posgrado</h3>
  <p class="texto-suave" style="margin-top:0">Indica tu Cuerpo Académico y si eres integrante del Núcleo Académico Básico (NAB) o de la Comisión Académica de Posgrado (CAP) de algún programa. Se registra de inmediato; la Subdirección Académica puede corregirlo.</p>
  <form method="post" action="<?= url('perfil/academico') ?>" class="formulario">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
    <label style="max-width:520px">Cuerpo Académico
      <select name="cuerpo_academico"><option value="0">No pertenezco a un Cuerpo Académico</option>
        <?php foreach ($catalogoCa as $ca): ?><option value="<?= (int) $ca['id'] ?>" <?= (int) $ca['id'] === $miCa ? 'selected' : '' ?>><?= e($ca['nombre']) ?></option><?php endforeach; ?>
      </select><small class="ayuda-form">Si el tuyo no aparece, avisa a la Subdirección Académica para darlo de alta.</small></label>
    <fieldset><legend>Integrante de NAB o CAP</legend>
      <table class="tabla-organos"><thead><tr><th>Programa de posgrado</th><th>NAB</th><th>CAP</th></tr></thead><tbody>
        <?php foreach ($porPrograma as $siglas => $p): ?>
          <tr><td><strong><?= e($siglas) ?></strong> · <?= e($p['nombre']) ?></td>
            <?php foreach (['NAB', 'CAP'] as $t): ?><td><?php if (!empty($p[$t])): ?><input type="checkbox" name="organos[]" value="<?= (int) $p[$t]['id'] ?>" <?= (int) $p[$t]['soy'] ? 'checked' : '' ?> aria-label="<?= $t ?> de <?= e($siglas) ?>"><?php endif; ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
      </tbody></table>
    </fieldset>
    <button class="btn btn-primario" type="submit">Guardar</button>
  </form>
</section>
<style>.tabla-organos{border-collapse:collapse;width:100%;max-width:640px}.tabla-organos th,.tabla-organos td{padding:6px 10px;border-bottom:1px solid #e5e7eb;text-align:left}.tabla-organos td:not(:first-child),.tabla-organos th:not(:first-child){text-align:center;width:70px}</style>
<?php endif; ?>
<div class="perfil-grid" id="programas">
  <section class="card" style="padding:20px"><h3 style="margin-top:0">Programas y carreras donde participo</h3><?php if ($misProgramasVigentes !== null): ?>
    <form method="post" action="<?= url('perfil/programas') ?>" class="formulario">
      <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
      <p class="texto-suave" style="margin-top:0">Marca las carreras y posgrados donde participas y guarda.</p>
      <?php foreach (['licenciatura' => 'Licenciatura', 'posgrado' => 'Posgrado'] as $nivel => $nombreNivel): ?>
      <fieldset><legend><?= $nombreNivel ?></legend>
        <?php foreach ($catalogoProgramas as $p): if ($p['nivel'] !== $nivel) continue; $pid = (int) $p['id']; $fijoP = !empty($misProgramasVigentes[$pid]); ?>
        <label style="display:flex;gap:8px;align-items:center;font-weight:400"><input type="checkbox" name="programas[]" value="<?= $pid ?>" <?= isset($misProgramasVigentes[$pid]) ? 'checked' : '' ?> <?= $fijoP ? 'disabled' : '' ?>> <?= e($p['siglas'] . ' · ' . $p['nombre']) ?><?= $fijoP ? ' <small class="texto-suave">(responsable académico)</small>' : '' ?></label>
        <?php endforeach; ?>
      </fieldset>
      <?php endforeach; ?>
      <button class="btn btn-primario" type="submit">Guardar</button>
    </form>
    <?php if ($adscripciones): ?><details style="margin-top:12px"><summary>Ver historial</summary><?php endif; ?>
    <?php endif; ?><?php if(!$adscripciones):?><p class="texto-suave">No tienes programas docentes registrados.</p><?php else:?><ul class="perfil-lista"><?php foreach($adscripciones as $r):?><li><strong><?= e($r['siglas'].' · '.$r['programa']) ?></strong><br><small><?= e(str_replace('_',' ',$r['tipo_vinculo'])) ?> · <?= e($r['nivel']) ?> · desde <?= e($r['fecha_inicio']) ?></small> <span class="perfil-estado <?= $vigente($r)?'':'hist' ?>"><?= $vigente($r)?'Vigente':'Histórico' ?></span></li><?php endforeach;?></ul><?php endif;?><?php if ($misProgramasVigentes !== null && $adscripciones): ?></details><?php endif; ?></section>
  <section class="card" style="padding:20px"><h3 style="margin-top:0">Responsabilidades en programas</h3><?php if(!$responsabilidades):?><p class="texto-suave">No tienes responsabilidades registradas.</p><?php else:?><ul class="perfil-lista"><?php foreach($responsabilidades as $r):?><li><strong><?= e($r['siglas'].' · '.$r['programa']) ?></strong><br><small><?= e(str_replace('_',' ',$r['cargo'])) ?> · desde <?= e($r['fecha_inicio']) ?></small> <span class="perfil-estado <?= $vigente($r)?'':'hist' ?>"><?= $vigente($r)?'Vigente':'Histórico' ?></span></li><?php endforeach;?></ul><?php endif;?></section>
  <section class="card" style="padding:20px"><h3 style="margin-top:0">NAB y CAP</h3><?php if(!$organos):?><p class="texto-suave">No tienes membresías registradas.</p><?php else:?><ul class="perfil-lista"><?php foreach($organos as $r):?><li><strong><?= e($r['tipo'].' · '.$r['siglas']) ?></strong><br><small><?= e($r['programa']) ?> · <?= e($r['cargo']) ?> · desde <?= e($r['fecha_inicio']) ?></small> <span class="perfil-estado <?= $vigente($r)?'':'hist' ?>"><?= $vigente($r)?'Vigente':'Histórico' ?></span></li><?php endforeach;?></ul><?php endif;?></section>
  <section class="card" style="padding:20px"><h3 style="margin-top:0">Cuerpos Académicos (CA)</h3><?php if(!$cuerpos):?><p class="texto-suave">No perteneces a un Cuerpo Académico registrado.</p><?php else:?><ul class="perfil-lista"><?php foreach($cuerpos as $r): $c = $r['datos']; ?><li><strong><?= e($r['nombre']) ?></strong><?php if ($r['lider']): ?> <span class="perfil-estado">Líder</span><?php endif; ?><?php if ($c): ?><br><small><?= e(implode(' · ', array_filter([$c['clave'], \App\Modules\Perfil\CuerposAcademicos::GRADOS[$c['grado']] ?? '', $c['lgac'] !== '' ? 'LGAC: ' . $c['lgac'] : '']))) ?></small><?php endif; ?></li><?php endforeach;?></ul><?php endif;?></section>
  <?php if($dependencias):?><section class="card" style="padding:20px"><h3 style="margin-top:0">Cargos en dependencias</h3><ul class="perfil-lista"><?php foreach($dependencias as $r):?><li><strong><?= e($r['dependencia']) ?></strong><br><small><?= e($r['cargo']) ?> · desde <?= e($r['fecha_inicio']) ?></small> <span class="perfil-estado <?= $vigente($r)?'':'hist' ?>"><?= $vigente($r)?'Vigente':'Histórico' ?></span></li><?php endforeach;?></ul></section><?php endif;?>
</div>
</div>
<div data-panel id="p-avisos">
<section class="card" style="padding:20px;margin-bottom:18px" id="preferencias-avisos">
  <h3 style="margin-top:0">Mis avisos</h3>
  <p class="texto-suave">Con tu carrera<?= $grupoAvisos === 'alumno' ? ', tu semestre' : '' ?> y los temas que elijas, «Avisos y eventos» te muestra primero lo que te toca. Sin temas marcados ves todos.</p>
  <form method="post" action="<?= url('eventos/preferencias') ?>" class="formulario">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>"><input type="hidden" name="volver" value="perfil">
    <?php if ($grupoAvisos === 'alumno'): ?>
    <label style="max-width:320px">Semestre que cursas este periodo (<?= e(\App\Modules\Eventos\Clasificacion::periodo()) ?>)<select name="semestre"><option value="">Sin indicar</option><?php for ($i = 1; $i <= \App\Modules\Eventos\Clasificacion::SEMESTRE_MAX; $i++): ?><option value="<?= $i ?>" <?= $avisos['semestre'] === $i ? 'selected' : '' ?>><?= $i ?>.°</option><?php endfor; ?></select>
      <?php if ($avisos['concluido']): ?><small class="ayuda-form">Declaraste que ya concluiste tus estudios.</small><?php endif; ?>
      <?php if ($avisos['semestre'] !== null && !$avisos['vigente']): ?><small class="ayuda-form">Lo declaraste en <?= e((string) $avisos['periodo']) ?>; confírmalo o actualízalo.</small><?php endif; ?></label>
    <?php endif; ?>
    <fieldset><legend>Temas que me interesan</legend><div style="display:flex;flex-wrap:wrap;gap:6px 16px">
      <?php foreach (\App\Modules\Eventos\Clasificacion::TEMAS as $k => $n): ?><label style="display:flex;gap:6px;align-items:center;font-weight:400;margin:0"><input type="checkbox" name="temas[]" value="<?= e($k) ?>" <?= in_array($k, $avisos['temas'], true) ? 'checked' : '' ?>> <?= e($n) ?></label><?php endforeach; ?>
    </div></fieldset>
    <label style="display:flex;gap:8px;align-items:center;font-weight:400"><input type="checkbox" name="notificar" value="1" <?= $avisos['notificar'] ? 'checked' : '' ?>> Avisarme en mi bandeja cuando se publique algo de estos temas que vaya dirigido a mí</label>
    <button class="btn btn-primario" type="submit">Guardar preferencias</button>
  </form>
</section>
<section class="card perfil-app" id="app" style="padding:18px 20px;margin-bottom:18px;display:flex;gap:16px;align-items:center;flex-wrap:wrap">
  <span aria-hidden="true" style="font-size:34px">📱</span>
  <div style="flex:1 1 260px"><h3 style="margin:0 0 4px">Traza FI en tu teléfono</h3>
    <p class="texto-suave" style="margin:0">Instálala como app en Android o iPhone y recibe notificaciones de avisos, exámenes, eventos y de tu bandeja.<?php $nDisp = \App\Modules\Notificaciones\Push::dispositivos((int) $usuarioPerfil['id']); ?><?= $nDisp ? ' <strong>Activas en ' . $nDisp . ' dispositivo' . ($nDisp > 1 ? 's' : '') . '.</strong>' : '' ?></p></div>
  <a class="btn btn-primario" href="<?= e(url('notificaciones/app')) ?>">Cómo instalarla y activar notificaciones</a>
</section>
</div>
