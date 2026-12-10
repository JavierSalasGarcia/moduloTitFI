<?php
use App\Core\Auth;
use App\Modules\Asuntos\AsuntosController;

$accion = url('fila/' . $oficina['ruta'] . '/reg.php?' . rawurlencode($folio));
$estados = ['abierto'=>'Abierto','en_seguimiento'=>'En seguimiento','en_espera'=>'En espera','atendido'=>'Atendido','cerrado'=>'Cerrado'];
$cerrado = $expediente['estado'] === 'cerrado';
$porAvance = [];
foreach ($archivos as $archivo) { $porAvance[(int) ($archivo['avance_id'] ?? 0)][] = $archivo; }

// Miniaturas para las imágenes y enlace de descarga para todo.
$pintarArchivos = static function (array $lista) use ($oficina): void { ?>
  <ul class="adjuntos">
    <?php foreach ($lista as $a): $enlace = url_archivo('fila/' . $oficina['ruta'] . '/archivo/' . (int) $a['id']); ?>
      <li>
        <?php if (AsuntosController::tipoImagen((string) $a['ruta']) !== ''): ?>
          <a class="miniatura" href="<?= e($enlace) ?>?ver=1" data-ver data-descarga="<?= e($enlace) ?>">
            <img src="<?= e($enlace) ?>?ver=1" alt="<?= e($a['nombre_original']) ?>" loading="lazy">
          </a>
        <?php endif; ?>
        <a class="adjunto-nombre" href="<?= e($enlace) ?>" download>Descargar <?= e($a['nombre_original']) ?></a>
        <span class="texto-secundario"><?= e($a['autor']) ?> · <?= e(fecha_corta($a['creado_en'])) ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
<?php };
?>
<div class="expediente">
  <section class="tarjeta">
    <div class="tarjeta-cabecera">
      <div>
        <h2><?= icono('lista', 18) ?> <?= $expediente['oficina'] === 'OF' ? 'Ticket' : 'Caso' ?> <?= (int) $expediente['id'] ?> · <?= e($expediente['asunto'] ?: 'Asunto pendiente de registrar') ?></h2>
        <p class="texto-secundario"><?= e($oficina['nombre']) ?> · acceso restringido</p>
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

  <section class="tarjeta">
    <h2>Fotos y archivos del caso (<?= count($archivos) ?>)</h2>
    <?php if (!$archivos): ?><p class="texto-secundario">Todavía no hay archivos.</p><?php else: $pintarArchivos($archivos); endif; ?>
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
        <p><strong><?= e(date('d/m/Y', strtotime($v['fecha']))) ?></strong> <span class="texto-secundario">· <?= e($v['autor']) ?></span></p>
        <?php if ($v['texto'] !== ''): ?><p style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e($v['texto']) ?></p><?php endif; ?>
        <?php if (!empty($porAvance[(int) $v['id']])) $pintarArchivos($porAvance[(int) $v['id']]); ?>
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
          <span class="ayuda-form">Solo una cuenta con uno de estos correos podrá consultar el expediente y descargar sus archivos. Tu propio correo se conserva automáticamente.</span>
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

<dialog class="visor" data-visor aria-label="Imagen del expediente">
  <img alt="">
  <p>
    <a class="btn btn-primario" data-visor-descarga download>Descargar</a>
    <button class="btn" type="button" data-visor-cerrar>Cerrar</button>
  </p>
</dialog>

<style>
.expediente{display:flex;flex-direction:column;gap:18px;max-width:860px}
.expediente details>summary{cursor:pointer;min-height:44px;display:flex;align-items:center}
.adjuntos{list-style:none;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:14px}
.adjuntos li{display:flex;flex-direction:column;gap:4px;overflow-wrap:anywhere}
.miniatura img{width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:8px;display:block}
.adjunto-nombre{min-height:44px;display:flex;align-items:center}
[data-persona-campo]{display:flex;flex-direction:column;gap:6px}
.avance{border-top:1px solid #d8d8d0;padding-top:10px;margin-top:10px}
.adjuntar{display:flex;flex-direction:column;gap:14px}
.fotos-pendientes{list-style:none;padding:0;display:flex;flex-wrap:wrap;gap:10px}
.fotos-pendientes li{display:flex;flex-direction:column;gap:4px;align-items:center}
.fotos-pendientes canvas{border-radius:8px}
.visor{border:0;border-radius:12px;padding:12px;max-width:96vw;max-height:94vh}
.visor img{max-width:100%;max-height:75vh;display:block;margin:auto}
.visor::backdrop{background:rgba(0,0,0,.75)}
</style>

<script>
(function () {
  const visor = document.querySelector('[data-visor]');
  document.querySelectorAll('[data-ver]').forEach(a => a.addEventListener('click', e => {
    if (!visor.showModal) return;
    e.preventDefault();
    visor.querySelector('img').src = a.href;
    visor.querySelector('[data-visor-descarga]').href = a.dataset.descarga;
    visor.showModal();
  }));
  visor.querySelector('[data-visor-cerrar]').addEventListener('click', () => visor.close());

  // Un nombre o correo escrito y no elegido tampoco se pierde al guardar.
  document.querySelectorAll('[data-persona-campo] [data-selector-personas]').forEach(caja => {
    caja.closest('form').addEventListener('submit', () => {
      const q = caja.querySelector('.sp-q'), texto = q ? q.value.trim() : '';
      const correo = caja.dataset.libre === 'correo';
      if (!texto || (correo && !texto.includes('@'))) return;
      SelectorPersonas.agregar(caja, correo ? {nombre: texto, email: texto} : {nombre: texto});
      q.value = '';
    });
  });

  // Cámara: cada foto va en su propio campo; se reduce en el teléfono (y así sale sin los metadatos de ubicación).
  document.querySelectorAll('[data-adjuntar]').forEach(caja => {
    const form = caja.closest('form'), lista = caja.querySelector('[data-fotos]'), estado = caja.querySelector('[data-estado]');
    let pendientes = 0;
    form.addEventListener('submit', e => { if (pendientes) { e.preventDefault(); estado.textContent = 'Espera a que termine de prepararse la foto.'; } });
    caja.querySelector('[data-camara]').addEventListener('click', () => {
      const campo = document.createElement('input');
      campo.type = 'file'; campo.name = 'fotos[]'; campo.accept = 'image/*'; campo.setAttribute('capture', 'environment'); campo.hidden = true;
      caja.appendChild(campo);
      campo.addEventListener('change', async () => {
        const original = campo.files[0];
        if (!original) { campo.remove(); return; }
        pendientes++; estado.textContent = 'Preparando la foto…';
        const li = document.createElement('li'), vista = document.createElement('canvas'), quitar = document.createElement('button');
        quitar.type = 'button'; quitar.className = 'btn'; quitar.textContent = 'Quitar';
        quitar.addEventListener('click', () => { campo.remove(); li.remove(); });
        try {
          const imagen = await createImageBitmap(original, {imageOrientation: 'from-image'});
          const escala = Math.min(1, 2000 / Math.max(imagen.width, imagen.height));
          const lienzo = document.createElement('canvas');
          lienzo.width = Math.round(imagen.width * escala); lienzo.height = Math.round(imagen.height * escala);
          lienzo.getContext('2d').drawImage(imagen, 0, 0, lienzo.width, lienzo.height);
          const blob = await new Promise(ok => lienzo.toBlob(ok, 'image/jpeg', 0.85));
          const datos = new DataTransfer();
          const marca = new Date().toISOString().replace(/\D/g, '').slice(0, 14);
          datos.items.add(new File([blob], 'foto-' + marca + '.jpg', {type: 'image/jpeg'}));
          campo.files = datos.files;
          vista.height = 90; vista.width = Math.round(90 * lienzo.width / lienzo.height);
          vista.getContext('2d').drawImage(lienzo, 0, 0, vista.width, vista.height);
          li.append(vista, quitar);
        } catch (x) {
          li.append(document.createTextNode(original.name), quitar);   // sin reducir: se sube tal cual
        }
        lista.appendChild(li);
        pendientes--; estado.textContent = 'Foto lista. Se anexa al guardar.';
      });
      campo.click();
    });
  });
})();
</script>
