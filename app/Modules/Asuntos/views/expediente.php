<?php
use App\Core\Auth;

$accion = url('fila/' . $oficina['ruta'] . '/reg.php?' . rawurlencode($folio));
$estados = ['abierto'=>'Abierto','en_seguimiento'=>'En seguimiento','en_espera'=>'En espera','atendido'=>'Atendido','cerrado'=>'Cerrado'];
$cerrado = $expediente['estado'] === 'cerrado';
\App\Core\Portada::desde(__DIR__ . '/_portada.php', get_defined_vars());
$porAvance = [];
foreach ($archivos as $archivo) { $porAvance[(int) ($archivo['avance_id'] ?? 0)][] = $archivo; }

$pintarArchivos = require __DIR__ . '/_archivos.php';
?>
<div class="expediente">
  <section class="tarjeta">
    <div class="tarjeta-cabecera">
      <div>
        <h2><?= icono('lista', 18) ?> <?= $expediente['oficina'] === 'OF' ? 'Ticket' : 'Caso' ?> <?= (int) $expediente['id'] ?> · <?= e($expediente['asunto'] ?: 'Asunto pendiente de registrar') ?></h2>
        <p class="texto-secundario"><?= e($oficina['nombre']) ?></p>
      </div>
      <span class="estado estado-<?= e($expediente['estado']) ?>"><?= e($estados[$expediente['estado']] ?? $expediente['estado']) ?></span>
    </div>
    <p><strong>Fecha:</strong> <?= e(date('d/m/Y', strtotime($expediente['fecha']))) ?></p>
    <p style="white-space:pre-wrap;overflow-wrap:anywhere"><strong>Persona(s) del caso:</strong> <?= e($expediente['personas_caso'] ?: 'Sin registrar') ?></p>
    <?php if (!empty($expediente['proximo_seguimiento'])): $p = $expediente['proximo_seguimiento']; ?>
      <p class="<?= $p <= date('Y-m-d') ? 'flash flash-alerta' : '' ?>"><strong>Próximo seguimiento:</strong> <?= e(date('d/m/Y', strtotime($p))) ?><?= $p === date('Y-m-d') ? ' · es hoy' : ($p < date('Y-m-d') ? ' · pendiente de atender' : '') ?></p>
    <?php endif; ?>
    <?php if ($puedeEditar): ?>
      <form method="post" action="<?= e($accion) ?>"<?php if (!$cerrado): ?> onsubmit="return confirm('¿Cerrar este caso? Podrás reabrirlo después.')"<?php endif; ?>>
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <input type="hidden" name="accion" value="<?= $cerrado ? 'reabrir' : 'cerrar' ?>">
        <button class="btn" type="submit"><?= $cerrado ? 'Reabrir caso' : 'Cerrar caso' ?></button>
      </form>
    <?php endif; ?>
  </section>

  <?php if ($puedeEditar && $personas !== null): $visibles = count(array_filter($avances, static fn(array $v): bool => !(int) $v['reservada'] && !in_array((int) $v['usuario_id'], $idsPersonas, true)));
    $archivosVisibles = count(array_filter($archivos, static fn(array $a): bool => !(int) $a['reservada'] && !in_array((int) $a['subido_por'], $idsPersonas, true))); ?>
  <section class="tarjeta" id="personas">
    <h2>Personas del caso con cuenta</h2>
    <p class="texto-secundario">Ven desde el código QR el estado del caso, tus notas y tus archivos con su fecha, y lo que ellas mismas enviaron. No ven lo que marques «Solo para la Subdirección» ni lo que envió otra persona del caso.</p>
    <?php foreach ($personas as $p): ?>
      <div class="avance">
        <p><strong><?= e($p['nombre']) ?></strong><br><span class="texto-secundario"><?= e($p['email']) ?></span><br>
          <?= ['por_confirmar' => 'Envió su oficio; falta que confirmes que es la persona del caso.', 'confirmada' => 'Ve el seguimiento del caso.', 'descartada' => 'No es persona del caso: solo ve lo que envió.'][$p['estado']] ?></p>
        <?php if ($p['estado'] !== 'confirmada'): ?><p class="texto-secundario">Al confirmar verá <?= $visibles ?> <?= $visibles === 1 ? 'nota tuya' : 'notas tuyas' ?> y <?= $archivosVisibles ?> <?= $archivosVisibles === 1 ? 'archivo' : 'archivos' ?>, también los anteriores. Revísalos abajo y reserva lo que no deba ver.</p><?php endif; ?>
        <form method="post" action="<?= e($accion) ?>" style="display:flex;gap:8px;flex-wrap:wrap">
          <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
          <input type="hidden" name="accion" value="persona">
          <input type="hidden" name="persona" value="<?= (int) $p['usuario_id'] ?>">
          <?php if ($p['estado'] !== 'confirmada'): ?><button class="btn btn-primario" type="submit" name="estado" value="confirmada">Sí, es la persona del caso</button><?php endif; ?>
          <?php if ($p['estado'] !== 'descartada'): ?><button class="btn" type="submit" name="estado" value="descartada"><?= $p['estado'] === 'confirmada' ? 'Quitarle el seguimiento' : 'No es del caso' ?></button><?php endif; ?>
        </form>
      </div>
    <?php endforeach; ?>
    <form class="formulario" method="post" action="<?= e($accion) ?>" style="margin-top:12px">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <input type="hidden" name="accion" value="persona">
      <input type="hidden" name="estado" value="confirmada">
      <div>
        <strong>Agregar a alguien sin esperar su oficio</strong>
        <?php
          $campo = 'persona'; $url = url('asuntos/personas'); $valor = 'id'; $libre = false; $max = 1; $id = 'persona-del-caso'; $seleccion = [];
          $placeholder = 'Escribe el nombre o correo…'; $etiqueta = 'Persona del caso';
          include dirname(__DIR__, 3) . '/Views/selector_personas.php';
        ?>
        <span class="ayuda-form">Podrá ver <?= $visibles ?> <?= $visibles === 1 ? 'nota' : 'notas' ?> y <?= $archivosVisibles ?> <?= $archivosVisibles === 1 ? 'archivo' : 'archivos' ?> desde ahora, y le llegará un aviso.</span>
      </div>
      <div class="acciones-formulario"><button class="btn" type="submit">Agregar</button></div>
    </form>
  </section>
  <?php endif; ?>

  <section class="tarjeta">
    <h2>Fotos y archivos del caso (<?= count($archivos) ?>)</h2>
    <?php if (!$archivos): ?><p class="texto-secundario">Todavía no hay archivos.</p><?php else: $pintarArchivos($archivos); endif; ?>
    <?php if ($puedeEditar && $personas !== null): foreach ($porAvance[0] ?? [] as $a): if (in_array((int) $a['subido_por'], $idsPersonas, true)) { continue; } ?>
      <form method="post" action="<?= e($accion) ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:8px">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <input type="hidden" name="accion" value="reservar">
        <input type="hidden" name="archivo" value="<?= (int) $a['id'] ?>">
        <span class="texto-secundario"><?= e($a['nombre_original']) ?>: <?= (int) $a['reservada'] ? 'solo para la Subdirección' : 'visible para la persona del caso' ?></span>
        <button class="btn btn-mini" type="submit" name="reservada" value="<?= (int) $a['reservada'] ? '0' : '1' ?>"><?= (int) $a['reservada'] ? 'Mostrar' : 'Reservar' ?></button>
      </form>
    <?php endforeach; endif; ?>
  </section>

  <section class="tarjeta">
    <h2>Seguimiento</h2>
    <?php if ($puedeEditar && !$cerrado): ?>
      <form class="formulario" method="post" enctype="multipart/form-data" action="<?= e($accion) ?>">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <input type="hidden" name="accion" value="avance">
        <label>Fecha del avance
          <input type="date" name="fecha" required value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>">
        </label>
        <label>Avance
          <textarea name="texto" rows="5" maxlength="20000" placeholder="Qué se hizo, acuerdos y siguiente paso"></textarea>
        </label>
        <?php require __DIR__ . '/_adjuntar.php'; ?>
        <?php if ($personas !== null): ?>
        <label style="display:flex;gap:10px;align-items:flex-start;font-weight:400"><input type="checkbox" name="reservada" value="1" style="width:auto;margin-top:4px"><span>Solo para la Subdirección: la persona del caso no verá esta nota ni sus archivos.</span></label>
        <?php endif; ?>
        <label>Próxima fecha de seguimiento (opcional)
          <input type="date" name="proximo" min="<?= e(date('Y-m-d')) ?>">
          <span class="ayuda-form">Ese día te aparecerá en Notificaciones, con acceso a este expediente.</span>
        </label>
        <div class="acciones-formulario"><button class="btn btn-primario" type="submit">Guardar avance</button></div>
      </form>
    <?php elseif ($cerrado): ?>
      <p class="texto-secundario">El caso está cerrado.<?= $puedeEditar ? ' Reábrelo para registrar más avances.' : '' ?></p>
    <?php endif; ?>
    <?php if (!$avances): ?><p class="texto-secundario">Aún no hay avances.</p><?php endif; ?>
    <?php foreach ($avances as $v): ?>
      <article class="avance">
        <p><strong><?= e(date('d/m/Y', strtotime($v['fecha']))) ?></strong> <span class="texto-secundario">· <?= e($v['autor']) ?><?= (int) $v['reservada'] ? ' · Solo para la Subdirección' : '' ?></span></p>
        <?php if ($v['texto'] !== ''): ?><p style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e($v['texto']) ?></p><?php endif; ?>
        <?php if (!empty($porAvance[(int) $v['id']])) $pintarArchivos($porAvance[(int) $v['id']]); ?>
        <?php if ($puedeEditar && $personas !== null && !in_array((int) $v['usuario_id'], $idsPersonas, true)): ?>
          <form method="post" action="<?= e($accion) ?>">
            <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
            <input type="hidden" name="accion" value="reservar">
            <input type="hidden" name="avance" value="<?= (int) $v['id'] ?>">
            <button class="btn btn-mini" type="submit" name="reservada" value="<?= (int) $v['reservada'] ? '0' : '1' ?>"><?= (int) $v['reservada'] ? 'Mostrar a la persona del caso' : 'Dejar solo para la Subdirección' ?></button>
          </form>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </section>

  <?php if ($puedeEditar): ?>
    <details class="tarjeta"<?= $expediente['asunto'] === '' ? ' open' : '' ?>>
      <summary><strong>Editar datos del caso y accesos</strong></summary>
      <form class="formulario" method="post" enctype="multipart/form-data" action="<?= e($accion) ?>">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <input type="hidden" name="accion" value="guardar">
        <label>Asunto
          <input type="text" name="asunto" maxlength="500" required value="<?= e($expediente['asunto']) ?>">
        </label>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
          <label>Fecha
            <input type="date" name="fecha" required value="<?= e($expediente['fecha']) ?>">
          </label>
          <label>Estado
            <select name="estado" required>
              <?php foreach ($estados as $valor => $etiqueta): ?>
                <option value="<?= e($valor) ?>" <?= $expediente['estado']===$valor?'selected':'' ?>><?= e($etiqueta) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>
        <label>Próxima fecha de seguimiento (opcional)
          <input type="date" name="proximo" value="<?= e((string) ($expediente['proximo_seguimiento'] ?? '')) ?>">
          <span class="ayuda-form">Déjala vacía para quitar el recordatorio.</span>
        </label>
        <div data-persona-campo>
          <strong>Persona(s) del caso</strong>
          <?php
            $campo = 'personas_caso[]'; $url = url('asuntos/personas'); $valor = 'nombre'; $libre = true; $max = 0; $id = 'personas-caso';
            $seleccion = array_values(array_filter(array_map('trim', explode("\n", (string) $expediente['personas_caso']))));
            $placeholder = 'Escribe el nombre o correo…'; $etiqueta = 'Persona(s) del caso';
            include dirname(__DIR__, 3) . '/Views/selector_personas.php';
          ?>
          <span class="ayuda-form">Elige de las coincidencias. Si la persona no está en la plataforma, escribe su nombre y pulsa «Agregar tal cual».</span>
        </div>
        <div data-persona-campo>
          <strong>Personas con acceso</strong>
          <?php
            $campo = 'correos_acceso[]'; $valor = 'email'; $libre = 'correo'; $id = 'personas-acceso';
            $seleccion = array_map(static fn(array $a): array => ['nombre' => $a['nombre'] ?: $a['email'], 'email' => $a['email']], $accesos);
            $etiqueta = 'Personas con acceso';
            include dirname(__DIR__, 3) . '/Views/selector_personas.php';
          ?>
          <span class="ayuda-form">Quienes te ayudan a llevar el caso: ven el expediente completo, salvo lo reservado para la Subdirección. Al alumno o profesor del caso agrégalo en «Personas del caso con cuenta». Tu propio correo se conserva automáticamente.</span>
        </div>
        <?php require __DIR__ . '/_adjuntar.php'; ?>
        <div class="acciones-formulario"><button class="btn btn-primario" type="submit">Guardar expediente</button></div>
      </form>
    </details>
  <?php endif; ?>

  <section class="tarjeta">
    <h2 style="font-size:16px">Personas con acceso</h2>
    <ul style="padding-left:18px;margin-bottom:0">
      <?php foreach ($accesos as $acceso): ?>
        <li><strong><?= e($acceso['nombre'] ?: $acceso['email']) ?></strong><?php if ($acceso['nombre']): ?><br><span class="texto-secundario"><?= e($acceso['email']) ?></span><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
    <p class="texto-secundario"><?= $expediente['oficina'] === 'OF' ? 'Ticket' : 'Caso' ?> <?= (int) $expediente['id'] ?> · Folio <?= e($folio) ?></p>
  </section>

  <?php if ($puedeEditar): ?>
    <form method="post" action="<?= e($accion) ?>" onsubmit="if (!confirm('¿Eliminar este caso definitivamente? Se borrarán sus datos, avances, fotos y archivos, y el código QR de su hoja quedará inservible. No se puede deshacer.')) return false; this.confirmar.value = 'si';">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      <input type="hidden" name="accion" value="eliminar">
      <input type="hidden" name="confirmar" value="">
      <button class="btn" type="submit" style="color:#B91C1C;border-color:#B91C1C">Eliminar caso</button>
    </form>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/_comun.php'; ?>
