<?php
use App\Core\Auth;
use App\Modules\Espacios\Agenda;
use App\Modules\Espacios\EspaciosAccess;

include __DIR__ . '/_estilos.php';
$csrf = e(Auth::csrfToken());
$hoy = date('Y-m-d');
$f = $dia->format('Y-m-d');
$meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$enlace = static fn(string $fecha): string => url('espacios?s=' . $sel . '&f=' . $fecha);
$clase = static fn(?string $tipo): string => 't-' . (isset(Agenda::TIPOS[$tipo ?? '']) ? $tipo : 'otro');
$hm = static fn(string $t): string => substr($t, 0, 5);
$selector = dirname(__DIR__, 3) . '/Views/selector_personas.php';

// El día se dibuja en medias horas, de 07:00 a 22:00.
$primerMinuto = 420;
$total = 30;
$minutos = static fn(string $t): int => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2) - $primerMinuto;
$ocupados = [];
$bloques = [];
foreach ($delDia as $r) {
    $a = max(0, min($total - 1, intdiv($minutos((string) $r['hora_inicio']), 30)));
    $b = max($a + 1, min($total, (int) ceil($minutos((string) $r['hora_fin']) / 30)));
    for ($i = $a; $i < $b; $i++) {
        $ocupados[$i] = true;
    }
    $titulacion = $r['origen'] === 'titulacion';
    $editable = $puedeRegistrar && $f >= $hoy && EspaciosAccess::puedeCancelar($r) && (!$titulacion || $admin);
    // El tipo es público; el detalle solo lo ven quienes pueden apartar este espacio (y quien registró la ocupación).
    $detalle = $puedeRegistrar || (int) $r['registrado_por'] === Auth::id();
    $bloques[] = $r + ['a' => $a, 'b' => $b, 'editable' => $editable, 'detalle' => $detalle];
}
$abiertos = array_filter(array_keys(Agenda::TIPOS), static fn(string $t): bool => $f <= Agenda::fechaLimite($t));
$arrastra = $puedeRegistrar && $f >= $hoy;
// Día sin labores: se ven las ocupaciones (y quien puede, las libera), pero no se aparta nada.
$motivoDia = $sinLabores[$f] ?? null;
$opcionEvento = static fn(array $ev): string => date('d/m', strtotime((string) $ev['inicio'])) . ' · ' . $ev['titulo'];
?>
<div class="esp">
<?php if (!$espacios): ?>
  <div class="ux-empty">Aún no hay espacios registrados.</div>
<?php else: ?>
  <form class="esp-barra" method="get" action="<?= url('espacios') ?>">
    <input type="hidden" name="f" value="<?= e($f) ?>">
    <label>Lugar
      <select name="s" onchange="this.form.submit()">
        <?php foreach ($espacios as $e): ?><option value="<?= (int) $e['id'] ?>" <?= (int) $e['id'] === $sel ? 'selected' : '' ?>><?= e($e['nombre']) ?><?= (int) $e['activo'] ? '' : ' (inactivo)' ?></option><?php endforeach; ?>
      </select></label>
    <noscript><button class="btn" type="submit">Ver</button></noscript>
    <?php if ($espacio && ($espacio['ubicacion'] || $espacio['capacidad'] || $espacio['descripcion'])): ?>
      <p class="texto-secundario" style="margin:0"><?= e(implode(' · ', array_filter([$espacio['ubicacion'], $espacio['capacidad'] ? 'cupo ' . (int) $espacio['capacidad'] : '', $espacio['descripcion']]))) ?></p>
    <?php endif; ?>
  </form>

  <ul class="esp-leyenda" aria-label="Colores">
    <li class="libre"><i></i> Libre</li>
    <?php foreach (Agenda::TIPOS as $k => $t): ?><li class="t-<?= e($k) ?>"><i></i> <?= e($t['nombre']) ?></li><?php endforeach; ?>
    <li class="sin-labores"><i></i> Sin labores (no se aparta)</li>
  </ul>

  <div class="esp-rejilla">
    <section class="tarjeta" aria-label="Elegir fecha">
      <div class="esp-mes-cab">
        <a class="btn btn-mini" href="<?= $enlace($dia->modify('first day of previous month')->format('Y-m-d')) ?>" aria-label="Mes anterior">‹</a>
        <h2><?= e(ucfirst($meses[(int) $dia->format('n')]) . ' ' . $dia->format('Y')) ?></h2>
        <a class="btn btn-mini" href="<?= $enlace($dia->modify('first day of next month')->format('Y-m-d')) ?>" aria-label="Mes siguiente">›</a>
      </div>
      <div class="esp-mes">
        <?php foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $n): ?><b><?= $n ?></b><?php endforeach; ?>
        <?php $primero = $dia->modify('first day of this month');
        for ($i = 1; $i < (int) $primero->format('N'); $i++): ?><span></span><?php endfor;
        for ($d = $primero; $d->format('m') === $dia->format('m'); $d = $d->modify('+1 day')):
            $k = $d->format('Y-m-d');
            $tipos = array_values(array_unique(array_map(static fn(array $r): string => $clase($r['tipo']), $porDia[$k] ?? [])));
            $motivo = $sinLabores[$k] ?? null; ?>
          <a href="<?= $enlace($k) ?>" class="<?= $k === $f ? 'sel ' : '' ?><?= $k === $hoy ? 'hoy ' : '' ?><?= $k < $hoy ? 'pasado ' : '' ?><?= $motivo !== null ? 'sin-labores' : '' ?>"<?= $k === $f ? ' aria-current="date"' : '' ?>
             <?= $motivo !== null ? 'title="' . e($motivo . ': no se puede apartar') . '"' : '' ?>
             aria-label="<?= (int) $d->format('j') ?> de <?= e($meses[(int) $d->format('n')]) ?>, <?= $motivo !== null ? e($motivo) . ', no se puede apartar, ' : '' ?><?= count($porDia[$k] ?? []) ?> ocupaciones">
            <?= (int) $d->format('j') ?>
            <span class="esp-puntos"><?php foreach (array_slice($tipos, 0, 4) as $c): ?><i class="<?= e($c) ?>"></i><?php endforeach; ?></span>
          </a>
        <?php endfor; ?>
      </div>
      <p style="margin:8px 0 0;text-align:center"><a class="btn btn-mini" href="<?= $enlace($hoy) ?>">Hoy</a></p>
    </section>

    <section class="tarjeta" aria-label="Horas del día">
      <h2 style="margin-top:0;font-size:17px"><?= e(Agenda::DIAS[(int) $dia->format('N')] . ' ' . $dia->format('j') . ' de ' . $meses[(int) $dia->format('n')]) ?></h2>
      <?php if ($motivoDia !== null): ?>
        <p class="esp-sin-labores-aviso" role="note"><?= e(Agenda::avisoSinLabores($f, $motivoDia)) ?> Es día sin labores según el Calendario Escolar.</p>
      <?php elseif ($arrastra): ?>
        <p class="texto-secundario" style="margin-top:0;font-size:13px">En el celular, mantén presionada una hora libre y arrastra para apartarla (con ratón, solo arrastra). Para deshacer la selección toca la ×. Igual sobre una ocupación tuya para liberar horas.</p>
      <?php endif; ?>
      <div class="esp-linea<?= $arrastra ? ' esp-editable' : '' ?><?= $motivoDia !== null ? ' esp-sin-labores' : '' ?>" id="esp-linea" data-total="<?= $total ?>" data-inicio="<?= $primerMinuto ?>"<?= $motivoDia !== null ? ' data-sin-labores="' . e(Agenda::avisoSinLabores($f, $motivoDia)) . '"' : '' ?>>
        <?php for ($i = 0; $i < $total; $i++): $m = $primerMinuto + $i * 30; ?>
          <?php if ($m % 60 === 0): ?><div class="esp-hora" style="grid-row:<?= $i + 1 ?>"><?= e(Agenda::hhmm($m)) ?></div><?php endif; ?>
          <?php if (empty($ocupados[$i])): ?><div class="esp-libre<?= $m % 60 === 0 ? ' en-punto' : '' ?>" data-i="<?= $i ?>" style="grid-row:<?= $i + 1 ?>"></div><?php endif; ?>
        <?php endfor; ?>
        <?php foreach ($bloques as $r): ?>
          <div class="esp-bloque <?= e($clase($r['tipo'])) ?><?= $r['editable'] ? ' mio' : '' ?>" style="grid-row:<?= $r['a'] + 1 ?> / <?= $r['b'] + 1 ?>" data-id="<?= (int) $r['id'] ?>" data-desde="<?= $r['a'] ?>" data-hasta="<?= $r['b'] ?>">
            <button type="button" class="esp-tipo"><?= e(Agenda::nombreTipo($r['tipo'])) ?></button><b><?= e($hm((string) $r['hora_inicio']) . '–' . $hm((string) $r['hora_fin'])) ?></b>
            <?php if ($r['detalle']): ?><div><?= e($r['descripcion']) ?> · <?= e($r['responsable']) ?></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($arrastra): ?>
        <div class="esp-liberar-barra" id="esp-liberar" data-accion="<?= e(url('espacios/reservas/__ID__/liberar')) ?>" hidden>
          <span>¿Liberar de <strong></strong>?</span>
          <form method="post" action="" style="margin:0">
            <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="desde"><input type="hidden" name="hasta">
            <button class="btn btn-mini btn-peligro" type="submit">Liberar</button>
          </form>
          <button class="btn btn-mini" type="button" data-cancelar>No</button>
        </div>
      <?php endif; ?>
    </section>
  </div>

  <?php if ($arrastra): ?>
  <section class="tarjeta" id="esp-nueva" style="margin-top:16px">
    <h2 style="margin-top:0">Nueva reserva · <?= e($espacio['nombre']) ?> · <?= e(date('d/m/Y', strtotime($f))) ?></h2>
    <?php if ($motivoDia !== null): ?>
      <p class="esp-sin-labores-aviso"><?= e(Agenda::avisoSinLabores($f, $motivoDia)) ?> Elige otro día en el calendario.</p>
    <?php elseif (!$abiertos && !$admin): ?>
      <p class="texto-secundario">Esta fecha todavía no se puede reservar. Lo más anticipado es un examen profesional, hasta el <?= e(date('d/m/Y', strtotime(Agenda::fechaLimite('examen')))) ?>.</p>
    <?php else: ?>
    <form class="formulario" id="esp-forma" method="post" action="<?= url('espacios/registrar') ?>">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>">
      <input type="hidden" name="espacio" value="<?= (int) $sel ?>">
      <input type="hidden" name="fecha" value="<?= e($f) ?>">
      <div class="esp-campos">
        <label class="ancho">Tipo de actividad
          <select name="tipo" required>
            <option value="">Elige el tipo…</option>
            <?php foreach (Agenda::TIPOS as $k => $t): $fuera = !in_array($k, $abiertos, true); ?>
              <option value="<?= e($k) ?>" <?= $fuera && !$admin ? 'disabled' : '' ?>><?= e($t['nombre']) ?> (se reserva <?= e($t['plazo']) ?><?= $fuera ? '; esta fecha aún no' : '' ?>)</option>
            <?php endforeach; ?>
          </select></label>
        <label class="ancho">Detalle del evento <input type="text" name="descripcion" maxlength="500" minlength="3" required aria-describedby="esp-privado">
          <small class="texto-secundario" id="esp-privado" style="font-weight:400">El detalle y la persona responsable solo los ven quienes pueden apartar este espacio. Los demás ven únicamente el tipo de actividad y el horario.</small></label>
        <label class="ancho" id="esp-programa" hidden>Programa de estudios del examen
          <select name="programa_id">
            <option value="">Elige el programa…</option>
            <?php foreach (['licenciatura' => 'Licenciatura', 'posgrado' => 'Posgrado'] as $nivel => $rotulo): ?>
              <optgroup label="<?= $rotulo ?>"><?php foreach ($programas as $p): if ($p['nivel'] !== $nivel) { continue; } ?><option value="<?= (int) $p['id'] ?>"><?= e($p['nombre']) ?></option><?php endforeach; ?></optgroup>
            <?php endforeach; ?>
          </select></label>
        <?php foreach (['inicio' => 'Hora de inicio', 'fin' => 'Hora de término'] as $campoHora => $rotulo): ?>
          <label><?= $rotulo ?>
            <select name="<?= $campoHora ?>" data-sin-filtro required>
              <option value="">—</option>
              <?php for ($i = 0; $i < $total; $i++): ?><option><?= e(Agenda::hhmm($primerMinuto + ($i + ($campoHora === 'fin' ? 1 : 0)) * 30)) ?></option><?php endfor; ?>
            </select></label>
        <?php endforeach; ?>
        <p class="ancho" style="margin:0"><button class="btn btn-mini" type="button" id="esp-borrar" hidden>Quitar selección</button></p>
        <label class="ancho">Publicación en Avisos y eventos (opcional; la ven todas las personas)
          <select name="evento_id">
            <option value="">Sin publicación ligada</option>
            <?php foreach ($eventos as $ev): ?><option value="<?= (int) $ev['id'] ?>" data-titulo="<?= e($ev['titulo']) ?>"><?= e($opcionEvento($ev)) ?></option><?php endforeach; ?>
          </select></label>
        <div class="ancho"><strong>Persona responsable (quien lo solicitó)</strong>
          <?php $campo = 'responsable'; $url = url('espacios/personas'); $seleccion = [$yo]; $id = 'esp-responsable'; $max = 1; $libre = true; $valor = 'id';
          $placeholder = 'Escribe el nombre o correo…'; $etiqueta = 'Persona responsable';
          include $selector; ?></div>
      </div>
      <div class="acciones-formulario"><button class="btn btn-primario" type="submit">Reservar</button></div>
    </form>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php foreach ($bloques as $r): $rid = (int) $r['id']; ?>
    <dialog id="esp-d<?= $rid ?>" class="<?= e($clase($r['tipo'])) ?>" aria-labelledby="esp-t<?= $rid ?>">
      <span class="esp-tipo"><?= e(Agenda::nombreTipo($r['tipo'])) ?></span>
      <h3 id="esp-t<?= $rid ?>"><?= e($espacio['nombre']) ?> · <?= e(date('d/m/Y', strtotime($f))) ?>, <?= e($hm((string) $r['hora_inicio']) . '–' . $hm((string) $r['hora_fin'])) ?></h3>
      <?php if ($r['detalle']): ?>
      <p style="margin:6px 0"><?= e($r['descripcion']) ?></p>
      <?php if ($r['programa_nombre']): ?><p style="margin:6px 0">Programa: <?= e($r['programa_nombre']) ?></p><?php endif; ?>
      <p class="texto-secundario" style="margin:6px 0">Reservó: <?= e($r['responsable']) ?><?= $r['registro_nombre'] !== $r['responsable'] ? ' · Registró: ' . e($r['registro_nombre']) : '' ?><?= !empty($r['serie_id']) ? ' · Se repite cada semana' : '' ?></p>
      <?php endif; ?>

      <?php if ($r['evento_id'] && $r['evento_titulo'] !== null): ?>
        <p style="margin:10px 0 0">Publicación: <a href="<?= url('eventos/' . (int) $r['evento_id']) ?>"><?= e($r['evento_titulo']) ?></a></p>
        <form class="acciones" method="post" action="<?= url('eventos/' . (int) $r['evento_id'] . '/suscribir') ?>">
          <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="volver" value="<?= e('espacios?s=' . $sel . '&f=' . $f) ?>">
          <button class="btn <?= $r['suscrito'] ? '' : 'btn-primario' ?>" type="submit"><?= $r['suscrito'] ? '✓ Está en tu agenda · quitar' : '+ Añadir a mi agenda' ?></button>
        </form>
      <?php endif; ?>

      <?php if ($r['editable']): ?>
        <form class="acciones" method="post" action="<?= url('espacios/reservas/' . $rid . '/evento') ?>">
          <input type="hidden" name="_csrf" value="<?= $csrf ?>">
          <label style="flex:1 1 240px">Ligar con una publicación
            <select name="evento_id" style="width:100%">
              <option value="">Sin publicación ligada</option>
              <?php $enLista = false;
              foreach ($eventos as $ev): $es = (int) $ev['id'] === (int) $r['evento_id']; $enLista = $enLista || $es; ?><option value="<?= (int) $ev['id'] ?>" <?= $es ? 'selected' : '' ?>><?= e($opcionEvento($ev)) ?></option><?php endforeach; ?>
              <?php if (!$enLista && $r['evento_id']): ?><option value="<?= (int) $r['evento_id'] ?>" selected><?= e((string) $r['evento_titulo']) ?></option><?php endif; ?>
            </select></label>
          <button class="btn btn-mini" type="submit">Guardar</button>
        </form>
        <form class="acciones" method="post" action="<?= url('espacios/reservas/' . $rid . '/cancelar') ?>" onsubmit="return confirm('¿Cancelar y liberar el horario?')">
          <input type="hidden" name="_csrf" value="<?= $csrf ?>">
          <?php if (!empty($r['serie_id'])): ?><select name="alcance" aria-label="Qué cancelar"><option value="esta">Solo esta</option><option value="siguientes">Esta y las siguientes</option><option value="serie">Toda la serie</option></select><?php endif; ?>
          <button class="btn btn-mini btn-peligro" type="submit">Liberar todo el horario</button>
        </form>
      <?php endif; ?>
      <form method="dialog" class="acciones" style="justify-content:flex-end"><button class="btn" type="submit">Cerrar</button></form>
    </dialog>
  <?php endforeach; ?>
<?php endif; ?>

<?php if ($admin): ?>
  <?php if ($espacio): ?>
  <section class="tarjeta" style="margin-top:16px">
    <h2 style="margin-top:0">Quién puede editar la agenda de <?= e($espacio['nombre']) ?></h2>
    <?php if (!$admin['autorizados'] && !$admin['permisos']): ?><p class="texto-secundario">Nadie aún (quienes administran el módulo siempre pueden).</p><?php endif; ?>
    <?php foreach ($admin['permisos'] as $p): ?>
      <div class="esp-quien"><span><?= e($p['texto']) ?> · <span class="texto-secundario"><?= e($p['personas'] ? implode(', ', $p['personas']) : ($p['tipo'] === 'correo' ? 'aún sin cuenta; valdrá cuando entre con ese correo' : 'nadie registrado hoy')) ?></span></span>
        <form method="post" action="<?= url('espacios/admin/espacio/' . $sel . '/permisos/' . $p['id'] . '/quitar') ?>" style="margin:0"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><button class="btn btn-mini btn-peligro" type="submit">Quitar</button></form></div>
    <?php endforeach; ?>
    <?php foreach ($admin['autorizados'] as $u): ?>
      <div class="esp-quien"><span><?= e($u['nombre']) ?> · <span class="texto-secundario"><?= e($u['email']) ?></span></span>
        <form method="post" action="<?= url('espacios/admin/espacio/' . $sel . '/autorizados/' . (int) $u['id'] . '/quitar') ?>" style="margin:0"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><button class="btn btn-mini btn-peligro" type="submit">Quitar</button></form></div>
    <?php endforeach; ?>
    <form method="post" action="<?= url('espacios/admin/espacio/' . $sel . '/autorizados') ?>" style="margin-top:8px;max-width:560px">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>">
      <?php $campo = 'usuario_id'; $url = url('espacios/personas'); $seleccion = []; $id = 'esp-autorizar'; $max = 1; $libre = 'correo'; $campoLibre = 'correo'; $valor = 'id';
      $placeholder = 'Escribe el nombre o correo…'; $etiqueta = 'Añadir persona';
      include $selector; $campoLibre = ''; ?>
      <p class="texto-secundario" style="margin:4px 0 0;font-size:13px">Si aún no tiene cuenta, escribe su correo @uaemex.mx completo.</p>
      <button class="btn btn-primario btn-mini" type="submit" style="margin-top:8px">Añadir</button>
    </form>
    <form method="post" action="<?= url('espacios/admin/espacio/' . $sel . '/funciones') ?>" style="margin-top:12px;max-width:560px">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>">
      <label>Añadir por función (la hereda quien ocupe el puesto)
        <select name="funcion" required style="width:100%;min-height:44px">
          <option value="">Elige la función…</option>
          <?php foreach ($admin['opciones'] as $grupo => $ops): ?><optgroup label="<?= e($grupo) ?>"><?php foreach ($ops as $k => $txt): ?><option value="<?= e($k) ?>"><?= e($txt) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
        </select></label>
      <button class="btn btn-primario btn-mini" type="submit" style="margin-top:8px">Añadir función</button>
    </form>
  </section>
  <?php endif; ?>

  <details class="tarjeta" style="margin-top:16px">
    <summary><strong>Datos de los lugares y administradores</strong></summary>
    <?php foreach (array_filter([$espacio, ['id' => 0, 'nombre' => '', 'ubicacion' => '', 'capacidad' => '', 'orden' => 100, 'activo' => 1, 'descripcion' => '']]) as $e): $eid = (int) $e['id']; ?>
      <h3><?= $eid ? 'Datos de ' . e($e['nombre']) : 'Agregar un lugar' ?></h3>
      <form class="formulario" method="post" action="<?= url('espacios/admin/espacio') ?>">
        <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= $eid ?>">
        <div class="esp-campos">
          <label>Nombre <input type="text" name="nombre" maxlength="120" required value="<?= e($e['nombre']) ?>"></label>
          <label>Ubicación <input type="text" name="ubicacion" maxlength="160" value="<?= e((string) $e['ubicacion']) ?>"></label>
          <label>Cupo <input type="number" name="capacidad" min="0" max="65000" value="<?= e((string) $e['capacidad']) ?>"></label>
          <label>Orden <input type="number" name="orden" min="0" max="9999" value="<?= (int) $e['orden'] ?>"></label>
          <label>Estado <select name="activo"><option value="1" <?= (int) $e['activo'] ? 'selected' : '' ?>>Activo</option><option value="0" <?= (int) $e['activo'] ? '' : 'selected' ?>>Inactivo</option></select></label>
          <label class="ancho">Descripción <input type="text" name="descripcion" maxlength="500" value="<?= e((string) $e['descripcion']) ?>"></label>
        </div>
        <div class="acciones-formulario"><button class="btn btn-mini btn-primario" type="submit"><?= $eid ? 'Guardar datos' : 'Agregar' ?></button></div>
      </form>
    <?php endforeach; ?>
    <?php if ($admin['general']): ?>
      <h3>Administradores del módulo</h3>
      <?php foreach ($admin['administradores'] as $u): ?>
        <div class="esp-quien"><span><?= e($u['nombre']) ?> · <span class="texto-secundario"><?= e($u['email']) ?></span></span>
          <form method="post" action="<?= url('espacios/admin/administradores/' . (int) $u['id'] . '/quitar') ?>" style="margin:0"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><button class="btn btn-mini btn-peligro" type="submit">Quitar</button></form></div>
      <?php endforeach; ?>
      <form method="post" action="<?= url('espacios/admin/administradores') ?>" style="max-width:560px">
        <input type="hidden" name="_csrf" value="<?= $csrf ?>">
        <?php $campo = 'usuario_id'; $url = url('espacios/personas'); $seleccion = []; $id = 'esp-administrador'; $max = 1; $libre = false; $valor = 'id';
        $placeholder = 'Escribe el nombre o correo…'; $etiqueta = 'Nombrar administrador';
        include $selector; ?>
        <button class="btn btn-primario btn-mini" type="submit" style="margin-top:8px">Nombrar</button>
      </form>
    <?php endif; ?>
  </details>
<?php endif; ?>
</div>
<script src="<?= url('assets/js/espacios.js') . '?v=' . (int) filemtime(dirname(__DIR__, 4) . '/public/assets/js/espacios.js') ?>" defer></script>
