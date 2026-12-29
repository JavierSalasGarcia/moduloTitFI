<?php
use App\Core\Auth;
use App\Core\ModuleManager;

$usuario = Auth::usuario();
// Recordatorios de los eventos del calendario personal (sin tareas programadas: se generan al usar la plataforma).
if (class_exists(\App\Modules\Eventos\Recordatorios::class)) {
    \App\Modules\Eventos\Recordatorios::generar();
}
\App\Core\AvisoFirma::liberar();   // correos de firma retenidos en vacaciones: salen al terminar el periodo
\App\Modules\Oficios\Services\AvisoLote::revisar();   // notificación de los oficios por lote el día de su fecha
\App\Modules\Oficios\Services\Cursos::revisar();   // recordatorio de los cursos que cada profesor eligió en su oficio
$navegacion = \App\Core\InterfaceUi::navegacion();
$secciones = $navegacion['grupos'];
$enlacesMenu = $navegacion['enlaces'];
$flash   = flash_leer();
$correoRetenido = !empty($_SESSION['_correo_retenido']);
unset($_SESSION['_correo_retenido']);
$moduloActivo = $moduloActivo ?? '';

// Ruta actual (para resaltar entradas dinámicas como recursos/3)
$base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$rutaActual = trim(substr(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/', strlen($base)), '/');
// Centro con pestañas de la página (App\Core\Pestanas): da el título y la barra de pestañas.
$rutaPagina = $rutaActual;
$centroActual = empty($portalMinimal) ? \App\Core\Pestanas::actual($rutaPagina) : null;
// Una página cuya dirección no coincide con su lugar en el menú (p. ej. los QR impresos bajo fila/) declara `rutaMenu` y `migaPadre`.
$rutaActual = $rutaMenu ?? $rutaActual;
// Rutas de una entrada: la suya y, si es un centro con pestañas, las de todas sus pestañas.
$rutasDe = static fn(array $it): array => array_values(array_unique(array_merge([(string) $it['ruta']], $it['rutas_centro'] ?? [])));
$rutasMenu = [];
foreach ($secciones as $s) { foreach ($s['items'] as $it) { if ($it['ruta'] !== '' && empty($it['dinamico'])) array_push($rutasMenu, ...$rutasDe($it)); } }
$esItemActivo = function (array $item) use ($moduloActivo, $rutaActual, $rutasMenu, $rutasDe): bool {
    if (!empty($item['dinamico'])) {
        return $item['ruta'] === $rutaActual;
    }
    if (str_contains($item['ruta'], '#')) return false;   // apartado dentro de una página: solo se marca la página
    if ($item['ruta'] === '') return $rutaActual === '' || $rutaActual === 'consulta';
    if ($item['ruta'] === 'ajustes') return $rutaActual === 'ajustes';
    foreach ($rutasDe($item) as $ruta) {
        if ($rutaActual !== $ruta && !str_starts_with($rutaActual, $ruta . '/')) continue;
        // Si otra ruta del menú coincide de forma más específica (p. ej. titulacion/constancias/historial), solo esa queda marcada.
        foreach ($rutasMenu as $otra) {
            if (strlen($otra) > strlen($ruta) && ($rutaActual === $otra || str_starts_with($rutaActual, $otra . '/'))) continue 2;
        }
        return true;
    }
    return false;
};
// Enlace activo: la ruta actual es de alguna de sus entradas o es la página de entrada del grupo.
// Si ninguna entrada coincide (p. ej. titulacion/tramite/12), se marca el grupo que comparte la raíz de la ruta.
$raizActual = explode('/', $rutaActual)[0];
$activos = [];
foreach ($enlacesMenu as $i => $enlace) {
    $activos[$i] = $rutaActual === 'seccion/' . $enlace['slug'] || (bool) array_filter($enlace['items'], $esItemActivo);
}
if (!array_filter($activos) && $raizActual !== '') {
    foreach ($enlacesMenu as $i => $enlace) {
        foreach ($enlace['items'] as $it) {
            if (explode('/', $it['ruta'])[0] === $raizActual && empty($it['dinamico'])) { $activos[$i] = true; break 2; }
        }
    }
}
// Migas de regreso: grupo con página de entrada al que pertenece la página actual.
$grupoVolver = null;
if ($rutaActual !== '' && !str_starts_with($rutaActual, 'seccion/') && empty($portalMinimal)) {
    foreach ($enlacesMenu as $i => $enlace) {
        if (!empty($activos[$i]) && $enlace['pagina']) { $grupoVolver = $enlace; break; }
    }
}
$titulo  = $titulo ?? 'Traza FI';
$rolEtiqueta = ['admin' => 'Administración', 'titular' => 'Titular', 'operativo' => 'Operativo', 'coordinador' => 'Coordinador', 'profesor' => 'Profesor', 'alumno' => 'Alumno', 'bibliotecario' => 'Bibliotecario'][$usuario['rol']] ?? $usuario['rol'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($titulo) ?> · Traza FI</title>
  <link rel="stylesheet" href="<?= url('assets/css/app.css?v=' . (string) filemtime(dirname(__DIR__, 3) . '/public/assets/css/app.css')) ?>">
  <link rel="stylesheet" href="<?= url('assets/css/ux.css?v=' . (string) filemtime(dirname(__DIR__, 3) . '/public/assets/css/ux.css')) ?>">
<?php require __DIR__ . '/_pwa.php'; ?>
</head>
<body class="ux-app <?= !empty($portalMinimal) ? 'portal-minimal' : '' ?>" data-user="<?= (int) $usuario['id'] ?>" data-base="<?= e(url('')) ?>" data-module="<?= e($moduloActivo) ?>">
  <a class="skip-link" href="#contenido-principal">Saltar al contenido</a>
  <header class="barra-superior">
    <?php $pendientesMenu = (int) array_sum(array_column($enlacesMenu, 'contador')); ?>
    <button type="button" class="btn-menu-movil" id="btn-menu-movil" aria-label="Abrir menú<?= $pendientesMenu > 0 ? ' (' . $pendientesMenu . ' por atender)' : '' ?>" aria-controls="menu-lateral" aria-expanded="false">
      <span></span><span></span><span></span>
      <?php if ($pendientesMenu > 0): ?><b class="menu-badge" aria-hidden="true"><?= $pendientesMenu > 99 ? '99+' : $pendientesMenu ?></b><?php endif; ?>
    </button>
    <script>
    // Número del ícono de la app instalada = pendientes del menú; al abrir un aviso se retira su notificación del teléfono
    // (y todas si ya no queda nada pendiente), porque en Android el punto del ícono sigue a las notificaciones visibles.
    (() => { const n = <?= $pendientesMenu ?>;
      try { if ('setAppBadge' in navigator) { n > 0 ? navigator.setAppBadge(n) : navigator.clearAppBadge(); } } catch (e) {}
      // El service worker parte de este número cuando llegue un aviso con la app cerrada.
      try { if ('caches' in window) caches.open('trazafi-badge').then((c) => c.put('/__badge', new Response(String(n)))).catch(() => {}); } catch (e) {}
      try { if ('serviceWorker' in navigator) navigator.serviceWorker.ready.then((r) => r.getNotifications()).then((ns) => ns.forEach((x) => {
        if (n === 0 || (x.data && x.data.url === location.pathname)) x.close(); })).catch(() => {}); } catch (e) {} })();
    </script>
    <a href="<?= url('') ?>" class="logo-barra" aria-label="Inicio" style="background: url('<?= url('assets/img/logo.png') ?>') no-repeat center center; background-size: cover; border-radius: 50%; font-size: 0; width: 44px; height: 44px; display: inline-block;">Traza FI</a>
    <a href="<?= url('') ?>" class="marca" aria-label="Traza FI · Inicio"><strong>Traza FI</strong> <span class="marca-desc">Facultad de Ingeniería · UAEMEX</span></a>
    <?php if (empty($portalMinimal)): ?>
    <button type="button" class="btn-buscar-movil" id="btn-buscar" aria-label="Buscar en Traza FI" aria-expanded="false" aria-controls="busqueda-barra"><?= icono('buscar', 20) ?></button>
    <form class="busqueda-barra" id="busqueda-barra" role="search" method="get" action="<?= url('busqueda') ?>">
      <label class="sr-only" for="busqueda-q">Buscar un trámite o una función</label>
      <input id="busqueda-q" type="search" name="q" maxlength="120" placeholder="¿Qué necesitas hacer?" aria-keyshortcuts="/" title="Atajo: tecla /" autocomplete="off" enterkeyhint="search" role="combobox" aria-expanded="false" aria-controls="busqueda-sugerencias" aria-autocomplete="list">
      <button type="submit" class="btn btn-mini" aria-label="Buscar"><?= icono('buscar', 16) ?></button>
      <button type="button" class="busqueda-cerrar" id="busqueda-cerrar" aria-label="Cerrar búsqueda"><?= icono('cerrar', 18) ?></button>
      <div id="busqueda-sugerencias" class="busqueda-sugerencias" role="listbox" aria-label="Accesos y sugerencias" hidden></div>
    </form>
    <script>
    (function () {
      var b = document.getElementById('btn-buscar'), f = document.getElementById('busqueda-barra'), q = document.getElementById('busqueda-q'), p = document.getElementById('busqueda-sugerencias');
      if (!b || !f || !q || !p) return;
      var cache = null, activo = -1, temporizador = null, peticion = 0;
      var urlSug = <?= json_js(url('busqueda/sugerencias')) ?>;
      function norm(s) { return String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, ' ').trim(); }
      // «Comandos»: todo lo que la persona puede abrir según su menú (ya filtrado por rol y condiciones).
      function opciones() {
        if (cache) return cache; cache = []; var visto = {};
        document.querySelectorAll('#menu-lateral a[href]').forEach(function (a) {
          var t = (a.querySelector('.nav-texto') || a).textContent.replace(/\s+/g, ' ').trim();
          if (!t || visto[a.href] || a.getAttribute('href') === '#') return; visto[a.href] = 1;
          var d = a.closest('details'), s = d && d.querySelector('summary .nav-texto');
          var g = a.dataset.grupo || (s ? s.textContent.replace(/\s+/g, ' ').trim() : '');
          cache.push({ t: t, g: g, h: a.href, n: norm(g + ' ' + t) });
        });
        return cache;
      }
      function op(texto, href, extra, clase) {
        var a = document.createElement('a'); a.href = href; a.setAttribute('role', 'option'); a.className = 'busqueda-op' + (clase ? ' ' + clase : '');
        a.id = 'busqueda-op-' + p.querySelectorAll('.busqueda-op').length; a.textContent = texto;
        if (extra) { var s = document.createElement('small'); s.textContent = ' · ' + extra; a.appendChild(s); }
        p.appendChild(a);
      }
      var avisosSug = [], avisosDe = '';
      function pintar() {
        var texto = q.value.trim(), v = norm(texto), palabras = v ? v.split(' ') : [];
        p.textContent = ''; activo = -1; q.removeAttribute('aria-activedescendant');
        // Sin texto no se muestra nada: es un buscador, no un menú. Las sugerencias aparecen al escribir.
        if (!texto) { cerrar(); return; }
        // Avisos y eventos vigentes que coinciden (los trae el servidor, con el alcance de la sesión).
        if (avisosDe === texto) avisosSug.forEach(function (a) { op(a.titulo, a.ruta, a.detalle); });
        var lista = opciones().filter(function (o) { return palabras.every(function (w) { return o.n.indexOf(w) > -1; }); }).slice(0, 3);
        lista.forEach(function (o) { op(o.t, o.h, o.g); });
        op('Buscar «' + texto + '» en todo Traza FI', f.action + '?q=' + encodeURIComponent(texto), '', 'busqueda-todo');
        p.hidden = false; q.setAttribute('aria-expanded', 'true');
      }
      function cerrar() { p.hidden = true; q.setAttribute('aria-expanded', 'false'); activo = -1; }
      var barra = document.querySelector('.barra-superior');
      function abrir(v) {
        // En el celular, si el menú lateral está abierto se cierra para que no se encime con la búsqueda.
        var scrim = document.querySelector('.menu-scrim'); if (v && scrim && !scrim.hidden) scrim.click();
        f.classList.toggle('abierta', v); if (barra) barra.classList.toggle('buscando', v); b.setAttribute('aria-expanded', v ? 'true' : 'false'); if (v) q.focus(); else cerrar();
      }
      b.addEventListener('click', function () { abrir(!f.classList.contains('abierta')); });
      var x = document.getElementById('busqueda-cerrar'); if (x) x.addEventListener('click', function () { abrir(false); b.focus(); });
      function cargarAvisos() {
        var texto = q.value.trim();
        if (texto.length < 3) { avisosSug = []; avisosDe = ''; return; }
        var mia = ++peticion;
        fetch(urlSug + '?q=' + encodeURIComponent(texto), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.ok ? r.json() : { avisos: [] }; })
          .then(function (d) {
            if (mia !== peticion || q.value.trim() !== texto) return;   // ya escribió otra cosa
            avisosSug = (d.avisos || []).map(function (a) { return { titulo: a.titulo, detalle: a.detalle, ruta: a.ruta.indexOf('http') === 0 ? a.ruta : (f.action.replace(/busqueda$/, '') + a.ruta) }; });
            avisosDe = texto; pintar();
          }).catch(function () {});
      }
      q.addEventListener('focus', pintar);
      q.addEventListener('input', function () { pintar(); clearTimeout(temporizador); temporizador = setTimeout(cargarAvisos, 220); });
      q.addEventListener('keydown', function (e) {
        var ops = [].slice.call(p.querySelectorAll('.busqueda-op'));
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault(); if (p.hidden) pintar(); ops = [].slice.call(p.querySelectorAll('.busqueda-op'));
          activo = (activo + (e.key === 'ArrowDown' ? 1 : -1) + ops.length) % ops.length;
          ops.forEach(function (o, i) { o.classList.toggle('sel', i === activo); });
          ops[activo].scrollIntoView({ block: 'nearest' }); q.setAttribute('aria-activedescendant', ops[activo].id);
        } else if (e.key === 'Enter' && activo > -1) { e.preventDefault(); ops[activo].click(); }
      });
      document.addEventListener('click', function (e) { if (!f.contains(e.target) && e.target !== b && !b.contains(e.target)) cerrar(); });
      document.addEventListener('keydown', function (e) {
        var t = e.target, escribiendo = t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable);
        if ((e.key === '/' || e.key === '\\') && !escribiendo && !e.ctrlKey && !e.metaKey && !e.altKey) { e.preventDefault(); abrir(true); }
        if (e.key === 'Escape' && (!p.hidden || f.classList.contains('abierta'))) { abrir(false); b.focus(); }
      });
    })();
    </script>
    <?php endif; ?>
    <div class="sesion">
      <span class="sesion-nombre">
        <?= e($usuario['nombre']) ?> · <?= e($rolEtiqueta) ?><?= $usuario['programa_siglas'] ? ' (' . e($usuario['programa_siglas']) . ')' : '' ?>
      </span>
      <form method="post" action="<?= url('logout') ?>" style="margin:0">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <button class="sesion-salir" type="submit" aria-label="Salir" style="background:none;border:0;cursor:pointer">
          <?= !empty($portalMinimal) ? icono('salir', 18) : 'Salir' ?>
        </button>
      </form>
    </div>
  </header>
  <?php if (isset($_SESSION['impersonador'])): ?>
    <div class="cuenta-franja" role="status">Actúas como <?= e($usuario['nombre']) ?> · Administrador: <?= e($_SESSION['impersonador']['nombre']) ?>
      <form method="post" action="<?= url('cuenta/volver') ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn btn-mini">Volver a mi cuenta</button></form>
    </div>
    <?php $faltaPerfil = \App\Modules\Perfil\DatosRequeridos::faltanDatos(); $faltaCuenta = \App\Core\PadronAlumnos::faltaEnSesion(); ?>
    <?php if ($faltaPerfil || $faltaCuenta): ?>
    <div class="cuenta-franja" role="status">
      <strong>A esta cuenta le faltan datos.</strong>
      <span>Puedes capturarlos por la persona mientras actúas como ella.</span>
      <?php if ($faltaPerfil): ?><a href="<?= url('perfil/completar') ?>">Completar perfil →</a><?php endif; ?>
      <?php if ($faltaCuenta): ?><a href="<?= url('perfil') ?>#numero-cuenta">Número de cuenta →</a><?php endif; ?>
    </div>
    <?php endif; ?>
  <?php elseif (\App\Core\AccessControl::pending()): $plazo = \App\Core\AccessControl::verAviso(); ?>
    <div class="cuenta-franja cuenta-plazo verifica-franja" role="alert">
      <strong>Verifica tu correo<?= $plazo ? ' antes del ' . e(date('d/m/Y \a \l\a\s H:i', $plazo)) : '' ?> para ver tus documentos y trámites.</strong>
      <span>1. Pide tu código. 2. Búscalo en <?= e($usuario['email']) ?> (también en spam). 3. Escríbelo en Traza FI.<?= $plazo ? ' Después de esa fecha ya no podrás entrar sin verificarlo.' : '' ?></span>
      <form method="post" action="<?= url('cuenta/reenviar') ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn btn-mini">Reenviar correo de verificación</button></form>
      <a href="<?= url('cuenta/verificar') ?>">Escribir mi código y ver los pasos →</a>
    </div>
  <?php elseif (\App\Modules\Reinscripciones\Services\Citas::banner() === null && \App\Core\PadronAlumnos::faltaEnSesion()): ?>
    <div class="cuenta-franja" role="status">
      <strong>Completa tu perfil con tu número de cuenta.</strong>
      <span>Lo necesitamos para confirmar que eres alumno de la Facultad y conocer tu plan de estudios.</span>
      <a href="<?= url('perfil') ?>#numero-cuenta">Ir a mi perfil →</a>
    </div>
  <?php endif; ?>
  <?php require dirname(__DIR__) . '/banner_reinscripcion.php'; ?>

  <div class="contenedor-app">
    <button class="menu-scrim" type="button" aria-label="Cerrar menú" hidden></button>
    <nav class="menu-lateral" id="menu-lateral" aria-label="Menú principal">
      <ul class="nav-lista">
        <?php foreach ($enlacesMenu as $i => $enlace): $activo = !empty($activos[$i]); ?>
          <li>
          <?php if (!empty($enlace['pagina']) && !empty($enlace['directo'])): ?>
            <?php
              // Tres niveles (grupos «directo»): grupo → combo (desplegable) → subcombo (subtítulo) → entradas. Su página de tarjetas: «Ver todo».
              $combos = [];
              foreach ($enlace['items'] as $it) { $combos[trim((string) ($it['grupo'] ?? ''))][trim((string) ($it['subgrupo'] ?? ''))][] = $it; }
              // Segundo nivel: las entradas sueltas y los combos se intercalan en un solo orden alfabético.
              $nivel = [];
              foreach ($combos as $nombreCombo => $subs) {
                  if ($nombreCombo !== '') { $nivel[] = [(string) $nombreCombo, $nombreCombo, $subs]; continue; }
                  foreach ($subs as $lista) foreach ($lista as $it) $nivel[] = [(string) $it['titulo'], '', ['' => [$it]]];
              }
              usort($nivel, static fn(array $a, array $b): int => strcmp(\App\Core\InterfaceUi::claveAlfabetica($a[0]), \App\Core\InterfaceUi::claveAlfabetica($b[0])));
            ?>
            <details class="nav-grupo"<?= $activo ? ' open' : '' ?>>
              <summary class="nav-enlace<?= $activo ? ' activo' : '' ?>">
                <?= icono($enlace['icono'], 20) ?>
                <span class="nav-texto"><?= e($enlace['etiqueta']) ?></span>
                <?php if ($enlace['contador'] > 0): ?><span class="nav-badge"><span aria-hidden="true"><?= (int) $enlace['contador'] ?></span><span class="nav-sr"><?= (int) $enlace['contador'] ?> por atender</span></span><?php endif; ?>
                <span class="nav-flecha" aria-hidden="true"></span>
              </summary>
              <ul class="nav-sub">
                <li><a class="nav-item<?= $rutaActual === 'seccion/' . $enlace['slug'] ? ' activo' : '' ?>" href="<?= e(url('seccion/' . $enlace['slug'])) ?>"><span class="nav-texto">Ver todo, con descripciones</span></a></li>
                <?php foreach ($nivel as [, $nombreCombo, $subs]): ?>
                  <?php
                    $abierto = false; $suma = 0;
                    foreach ($subs as $lista) foreach ($lista as $it) { if ($esItemActivo($it)) $abierto = true; $suma += (int) ($it['contador'] ?? 0); }
                    uksort($subs, static fn($x, $y) => ($x !== '') <=> ($y !== ''));
                  ?>
                  <?php if ($nombreCombo === ''): ?>
                    <?php foreach ($subs as $lista) foreach ($lista as $it): $on = $esItemActivo($it); ?>
                      <li><a class="nav-item<?= $on ? ' activo' : '' ?>" <?= $on ? 'aria-current="page"' : '' ?> href="<?= e(url($it['ruta'])) ?>"><span class="nav-texto"><?= e($it['titulo']) ?></span></a></li>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <li>
                      <details class="nav-grupo nav-combo"<?= $abierto ? ' open' : '' ?>>
                        <summary class="nav-item">
                          <span class="nav-texto"><?= e($nombreCombo) ?></span>
                          <?php if ($suma > 0): ?><span class="nav-badge"><span aria-hidden="true"><?= $suma ?></span><span class="nav-sr"><?= $suma ?> por atender</span></span><?php endif; ?>
                          <span class="nav-flecha" aria-hidden="true"></span>
                        </summary>
                        <ul class="nav-sub">
                          <?php foreach ($subs as $nombreSub => $lista): ?>
                            <?php if ($nombreSub !== ''): ?><li class="nav-subtitulo"><?= e($nombreSub) ?></li><?php endif; ?>
                            <?php foreach ($lista as $it): $on = $esItemActivo($it); ?>
                              <li><a class="nav-item<?= $on ? ' activo' : '' ?>" <?= $on ? 'aria-current="page"' : '' ?> href="<?= e(url($it['ruta'])) ?>">
                                <span class="nav-texto"><?= e($it['titulo']) ?></span>
                                <?php if (!empty($it['contador'])): ?><span class="nav-badge"><span aria-hidden="true"><?= (int) $it['contador'] ?></span><span class="nav-sr"><?= (int) $it['contador'] ?> por atender</span></span><?php endif; ?>
                              </a></li>
                            <?php endforeach; ?>
                          <?php endforeach; ?>
                        </ul>
                      </details>
                    </li>
                  <?php endif; ?>
                <?php endforeach; ?>
              </ul>
            </details>
          <?php elseif (!empty($enlace['pagina'])): ?>
            <?php
              // Grupo con varias opciones: acordeón con sus opciones secundarias (las que tienen subgrupo van bajo su subtítulo).
              $bloquesMenu = [];
              foreach ($enlace['items'] as $it) { $bloquesMenu[trim((string) ($it['grupo'] ?? ''))][] = $it; }
              uksort($bloquesMenu, static fn($a, $b) => ($a !== '') <=> ($b !== ''));
            ?>
            <details class="nav-grupo"<?= $activo ? ' open' : '' ?>>
              <summary class="nav-enlace<?= $activo ? ' activo' : '' ?>">
                <?= icono($enlace['icono'], 20) ?>
                <span class="nav-texto"><?= e($enlace['etiqueta']) ?></span>
                <?php if ($enlace['contador'] > 0): ?><span class="nav-badge"><span aria-hidden="true"><?= (int) $enlace['contador'] ?></span><span class="nav-sr"><?= (int) $enlace['contador'] ?> por atender</span></span><?php endif; ?>
                <span class="nav-flecha" aria-hidden="true"></span>
              </summary>
              <ul class="nav-sub">
                <?php foreach ($bloquesMenu as $subtitulo => $lista): ?>
                  <?php if ($subtitulo !== ''): ?><li class="nav-subtitulo"><?= e($subtitulo) ?></li><?php endif; ?>
                  <?php foreach ($lista as $it): $on = $esItemActivo($it); ?>
                    <li><a class="nav-item<?= $on ? ' activo' : '' ?>" <?= $on ? 'aria-current="page"' : '' ?> href="<?= e(url($it['ruta'])) ?>">
                      <span class="nav-texto"><?= e($it['titulo']) ?></span>
                      <?php if (!empty($it['contador'])): ?><span class="nav-badge"><span aria-hidden="true"><?= (int) $it['contador'] ?></span><span class="nav-sr"><?= (int) $it['contador'] ?> por atender</span></span><?php endif; ?>
                    </a></li>
                  <?php endforeach; ?>
                <?php endforeach; ?>
              </ul>
            </details>
          <?php else: ?>
            <a class="nav-enlace<?= $activo ? ' activo' : '' ?>" <?= $activo ? 'aria-current="page"' : '' ?> href="<?= e(url($enlace['ruta'])) ?>">
              <?= icono($enlace['icono'], 20) ?>
              <span class="nav-texto"><?= e($enlace['etiqueta']) ?></span>
              <?php if ($enlace['contador'] > 0): ?><span class="nav-badge"><span aria-hidden="true"><?= (int) $enlace['contador'] ?></span><span class="nav-sr"><?= (int) $enlace['contador'] ?> por atender</span></span><?php endif; ?>
            </a>
          <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php // Pestañas que ya no son entradas del menú: el buscador del encabezado las sigue ofreciendo al escribir su nombre. ?>
      <div hidden class="nav-atajos"><?php foreach (\App\Core\Pestanas::atajos() as $a): ?><a href="<?= e(url($a['ruta'])) ?>" data-grupo="<?= e($a['centro']) ?>"><?= e($a['nombre']) ?></a><?php endforeach; ?></div>
      <div class="menu-pie" style="padding: 15px; display: flex; flex-direction: column; gap: 4px;">
        <span class="texto-secundario"><?= e($usuario['departamento']) ?></span>
        <a href="<?= url('acerca') ?>" style="font-size: 11px; color: var(--gris-400); text-decoration: underline;">Acerca de Traza FI</a>
        <a href="<?= url('assets/docs/aviso-de-privacidad.pdf') ?>" target="_blank" rel="noopener" style="font-size: 11px; color: var(--gris-400); text-decoration: underline;">Aviso de Privacidad Integral</a>
      </div>
    </nav>

    <main class="contenido" id="contenido-principal" tabindex="-1">
      <?php
        $tieneSegundoFactor = !empty($usuario['tiene_totp']) || !empty($usuario['totp_secret']) || (int) \App\Core\Database::valor(
            'SELECT COUNT(*) FROM usuarios_biometria WHERE usuario_id = ?', [(int) $usuario['id']]
        ) > 0;
      ?>
      <?php if (!\App\Core\AccessControl::pending() && !$tieneSegundoFactor): ?>
        <div class="seguridad-resumen" role="note">
          <span><?= (int)($usuario['permite_contrasena'] ?? 0) === 1 && (int)($usuario['logins_contrasena_restantes'] ?? 0) <= 5 ? 'Protege tu acceso: quedan ' . (int)$usuario['logins_contrasena_restantes'] . ' entradas con contraseña.' : 'Registra un segundo factor de autenticación para proteger tu cuenta.' ?></span>
          <a href="<?= url('seguridad') ?>">Registrar segundo factor →</a>
        </div>
      <?php endif; ?>
      <?php if ($correoRetenido): ?>
        <div class="flash flash-alerta" role="status">Estamos en vacaciones: el correo de este aviso saldrá al regreso. Quien tiene cuenta ya lo ve en sus notificaciones.</div>
      <?php endif; ?>
      <?php if ($flash): ?>
        <div class="flash flash-<?= e($flash['tipo']) ?>" role="<?= in_array($flash['tipo'], ['error','danger']) ? 'alert' : 'status' ?>" data-flash="<?= e($flash['tipo']) ?>" tabindex="-1"><?= e($flash['mensaje']) ?></div>
      <?php endif; ?>
      <?php if (empty($portalMinimal)): ?>
        <?php $raizRuta = explode('/', $rutaActual)[0]; $nombreRaiz = $raizRuta === 'seccion' ? $titulo : (\App\Core\InterfaceUi::NAMES[$raizRuta] ?? $titulo); if ($raizRuta === 'seccion') $rutaActual = 'seccion'; ?>
        <?php
          // El h1 ya dice en qué página estás: las migas muestran el camino (Inicio / grupo) y solo agregan la página actual si su texto difiere del h1.
          // Una página no encontrada se titula así, aunque su dirección sea la de una sección (no delata qué hay ahí).
          $noEncontrada = http_response_code() === 404;
          $h1Texto = $noEncontrada ? $titulo : ($centroActual ? $centroActual['titulo'] : ($rutaActual === $raizRuta ? $nombreRaiz : $titulo));
          $miga = [['url' => url(''), 'texto' => 'Inicio']];
          if ($grupoVolver) { $miga[] = ['url' => url('seccion/' . $grupoVolver['slug']), 'texto' => $grupoVolver['etiqueta']]; }
          elseif ($rutaActual !== $raizRuta && empty($migaPadre) && \App\Core\ModuleManager::enlazable($raizRuta)) { $miga[] = ['url' => url($raizRuta), 'texto' => $nombreRaiz]; }
          // `migaPadre` puede ser un nivel o una lista de niveles, del más general al más cercano.
          foreach (empty($migaPadre) ? [] : (isset($migaPadre['ruta']) ? [$migaPadre] : $migaPadre) as $mp) { $miga[] = ['url' => url($mp['ruta']), 'texto' => $mp['texto']]; }
          $actualMiga = ($centroActual || $noEncontrada) ? $h1Texto : ($rutaActual === $raizRuta && !$grupoVolver ? $nombreRaiz : $titulo);
        ?>
        <nav class="breadcrumbs" aria-label="Tu ubicación"><?php foreach ($miga as $k => $m): ?><?php if ($k > 0): ?><span aria-hidden="true">/</span><?php endif; ?><a href="<?= e($m['url']) ?>"><?= e($m['texto']) ?></a><?php endforeach; ?><?php if (!\App\Core\Titulos::yaDicho((string) $actualMiga, (string) $h1Texto) && !\App\Core\Titulos::yaDicho((string) $h1Texto, (string) $actualMiga)): ?><span aria-hidden="true">/</span><span aria-current="page"><?= e($actualMiga) ?></span><?php endif; ?></nav>
        <h1><?= e($h1Texto) ?></h1>
        <?php if (!$noEncontrada && ($gVideo = \App\Modules\Manual\Videos::guiaDeRuta((string) $rutaPagina)) && ($gVideoUrl = \App\Modules\Manual\Videos::enlace($gVideo['numero']))): ?>
          <p style="margin:-4px 0 10px"><a href="<?= e($gVideoUrl) ?>" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:7px;padding:5px 12px;border-radius:999px;border:1px solid var(--gris-200,#e5e7eb);background:#fff;color:var(--verde-900,#2C5234);font-weight:600;font-size:13px;text-decoration:none">&#9654;&#65039; Ver el video de este tema</a></p>
        <?php endif; ?>
        <?= \App\Core\Pestanas::barra($rutaPagina) ?>
      <?php endif; ?>
      <?= empty($portalMinimal) && isset($h1Texto) ? \App\Core\Titulos::quitarRepetido((string) $contenido, (string) $h1Texto) : $contenido ?>
      <?php require dirname(__DIR__) . '/identidad_pie.php'; ?>
    </main>
  </div>
  <script>window.fiUploadRules = <?= json_encode(['maxMb'=>(float)\App\Core\App::config('archivos.max_bytes',10485760)/1048576, 'extensions'=>\App\Core\App::config('archivos.ext_permitidas',[])], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script>
  <script src="<?= url('assets/js/app.js?v=' . (string) filemtime(dirname(__DIR__, 3) . '/public/assets/js/app.js')) ?>"></script>
  <script src="<?= url('assets/js/ux.js?v=' . (string) filemtime(dirname(__DIR__, 3) . '/public/assets/js/ux.js')) ?>"></script>
  <script src="<?= url('assets/js/selector-personas.js?v=' . (string) filemtime(dirname(__DIR__, 3) . '/public/assets/js/selector-personas.js')) ?>"></script>
</body>
</html>
