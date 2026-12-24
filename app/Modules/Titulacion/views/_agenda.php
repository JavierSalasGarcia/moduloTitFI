<?php
/** Solicitud de fecha, lugar, hora y sínodo del examen. Variables: $t, $etapa, $base, $editable. */
use App\Core\Auth;
use App\Modules\Titulacion\Services\AgendaExamen;
use App\Modules\Titulacion\Services\ReglasExamen;
$cerrado = ReglasExamen::errorPeriodo('licenciatura', (string) $etapa['agenda']);
$puedeLinea = ReglasExamen::enLinea('licenciatura', (string) $etapa['agenda'], (int) $t['id']);
$cfg = AgendaExamen::config();
$espacios = AgendaExamen::espacios();
$lugares = implode(' o ', array_map(static fn(array $x): string => (string) $x['nombre'], $espacios));
$minima = AgendaExamen::fechaMinima()->format('Y-m-d');
$borradorAg = $_SESSION['_agenda_borrador'][$t['id']] ?? ($etapa['agenda'] === 'definitivo' ? \App\Modules\Titulacion\Services\Aplazamiento::sinodoPropuesto($t) : []);
$sinValidar = \App\Modules\Titulacion\Flujo::sinValidar($etapa);
$listo = $etapa['propia_ok'] && !$sinValidar;
$examen = $etapa['agenda'] === 'previo' ? 'examen previo' : 'examen definitivo';
$etqs = [];
for ($i = 1; $i <= $cfg['propietarios']; $i++) { $etqs[] = 'Propietario · ' . \App\Modules\Titulacion\Services\AgendaExamen::FUNCIONES[\App\Modules\Titulacion\Services\AgendaExamen::funcion($i, (int) $cfg['propietarios'])]; }
for ($i = 1; $i <= $cfg['suplentes']; $i++) { $etqs[] = 'Suplente' . ($cfg['suplentes'] > 1 ? ' ' . $i : ''); }
?>
<h3 id="agenda">Fecha, lugar, hora y sínodo de tu <?= e($examen) ?></h3>
<p class="texto-secundario">El examen se realiza en <strong><?= e($lugares !== '' ? $lugares : 'el lugar que defina Titulación') ?></strong><?= count($espacios) > 1 ? ', el que tú elijas,' : '' ?> y se apartan <?= (int) round($cfg['duracion'] / 60 * 10) / 10 ?> horas. Puedes elegir a partir del <strong><?= e(date('d/m/Y', strtotime($minima))) ?></strong> (<?= (int) $cfg['dias'] ?> días hábiles después de hoy), en horario de <?= e($cfg['inicio']) ?> a <?= e($cfg['fin']) ?> h. Solo puedes apartar el espacio una vez para este examen.</p>
<?php if (!$cerrado && ($txtPeriodo = ReglasExamen::textoPeriodo('licenciatura', (string) $etapa['agenda'])) !== ''): ?><p class="texto-secundario"><?= e($txtPeriodo) ?></p><?php endif; ?>
<?php if (!$editable): ?>
<?php elseif ($cerrado): ?>
  <p class="tit-aviso"><?= e($cerrado) ?> Mientras tanto puedes avanzar con tus datos y documentos.</p>
<?php elseif (!$listo): ?>
  <p class="tit-aviso"><?= $etapa['propia_ok'] ? e(\App\Modules\Titulacion\Flujo::textoSinValidar($etapa)) : 'Completa los datos de esta etapa y sube sus documentos para elegir la fecha.' ?></p>
<?php elseif (!$espacios && !$puedeLinea): ?>
  <p class="tit-aviso">Titulación aún no configura el lugar de los exámenes. Avisa al Departamento de Evaluación Profesional.</p>
<?php else: ?>
  <form class="formulario" method="post" action="<?= url($base . '/agenda/' . $etapa['clave']) ?>" id="form-agenda" data-horarios="<?= e(url($base . '/agenda/' . $etapa['clave'])) ?>">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <div class="tit-campos">
      <label>Fecha <input type="date" name="fecha" min="<?= e($minima) ?>" required data-fecha></label>
      <?php if ($puedeLinea): ?>
      <label>Modalidad
        <select name="modalidad" data-modalidad data-sin-filtro><option value="presencial">Presencial</option><option value="en_linea">En línea</option></select></label>
      <label data-linea style="display:none">Plataforma de la reunión
        <input type="text" name="plataforma" maxlength="80" placeholder="Microsoft Teams, Zoom…"></label>
      <?php endif; ?>
      <label data-presencial>Lugar
        <select name="espacio" required data-lugar data-sin-filtro><option value="">Elige primero la fecha</option></select></label>
      <label>Hora de inicio
        <select name="hora" required data-hora data-sin-filtro><option value="">Elige primero el lugar</option></select></label>
    </div>
    <?php if (!$puedeLinea): ?><p class="texto-secundario" style="font-size:13px"><?= e(ReglasExamen::textoEnLinea('licenciatura')) ?></p><?php endif; ?>
    <p class="texto-secundario" style="font-size:13px" data-aviso></p>
    <h4>Tu propuesta de sínodo</h4>
    <p class="texto-secundario" style="font-size:13px">Propón <?= (int) $cfg['propietarios'] ?> sinodales propietarios y <?= (int) $cfg['suplentes'] ?> suplente(s). Busca por nombre o correo; el Coordinador de Docencia de tu licenciatura los ratificará o modificará. Tu coasesor, si lo tienes, no puede formar parte del sínodo.</p>
    <?php foreach ($etqs as $i => $et): ?>
      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:8px">
        <label style="flex:1 1 240px"><?= e($et) ?> · nombre
          <input type="text" name="s[<?= $i ?>][nombre]" maxlength="160" required value="<?= e((string) ($borradorAg[$i]['nombre'] ?? '')) ?>" data-prof="ag<?= $i ?>" list="dl-prof-ag<?= $i ?>" autocomplete="off"></label>
        <label style="flex:0 1 110px">Grado
          <input type="text" name="s[<?= $i ?>][grado]" maxlength="30" value="<?= e((string) ($borradorAg[$i]['grado'] ?? '')) ?>" data-prof-grado="ag<?= $i ?>" placeholder="Dr., Mtra."></label>
        <label style="flex:0 1 130px">Género
          <select name="s[<?= $i ?>][genero]" required data-prof-genero="ag<?= $i ?>"><option value="">Elige…</option><option value="masculino" <?= ($borradorAg[$i]['genero'] ?? '') === 'masculino' ? 'selected' : '' ?>>Masculino</option><option value="femenino" <?= ($borradorAg[$i]['genero'] ?? '') === 'femenino' ? 'selected' : '' ?>>Femenino</option></select></label>
        <label style="flex:1 1 240px">Correo
          <input type="email" name="s[<?= $i ?>][email]" maxlength="120" required value="<?= e((string) ($borradorAg[$i]['email'] ?? '')) ?>" data-prof-correo="ag<?= $i ?>" list="dl-prof-ag<?= $i ?>-c" autocomplete="off"></label>
        <datalist id="dl-prof-ag<?= $i ?>"></datalist><datalist id="dl-prof-ag<?= $i ?>-c"></datalist>
      </div>
    <?php endforeach; ?>
    <div class="acciones-formulario"><button class="btn btn-primario" type="submit" onclick="return confirm('¿Enviar la solicitud? Solo puede enviarse una vez para este examen.')">Enviar solicitud al Coordinador de Docencia</button></div>
  </form>
  <script>
  (function () {
    var f = document.getElementById('form-agenda');
    var fecha = f.querySelector('[data-fecha]'), lugar = f.querySelector('[data-lugar]'), hora = f.querySelector('[data-hora]'), aviso = f.querySelector('[data-aviso]');
    var libres = {}, pedida = 0;
    function unica(sel, texto) { sel.innerHTML = ''; sel.appendChild(new Option(texto, '')); }
    function verHoras() {
      var horas = libres[lugar.value] || [];
      unica(hora, lugar.value ? 'Elige la hora' : 'Elige primero el lugar');
      horas.forEach(function (h) { hora.appendChild(new Option(h + ' h', h)); });
    }
    lugar.addEventListener('change', verHoras);
    var modalidad = f.querySelector('[data-modalidad]'), horasLinea = <?= json_js($puedeLinea ? AgendaExamen::horasEnLinea() : []) ?>;
    function enLinea() { return !!modalidad && modalidad.value === 'en_linea'; }
    if (modalidad) {
      modalidad.addEventListener('change', function () {
        var si = enLinea(), caja = f.querySelector('[data-linea]');
        caja.style.display = si ? '' : 'none';
        caja.querySelector('input').required = si;
        f.querySelector('[data-presencial]').style.display = si ? 'none' : '';
        lugar.required = !si;
        aviso.textContent = '';
        if (si) {
          unica(hora, 'Elige la hora');
          horasLinea.forEach(function (h) { hora.appendChild(new Option(h + ' h', h)); });
        } else if (fecha.value) { fecha.dispatchEvent(new Event('change')); } else { verHoras(); }
      });
    }
    fecha.addEventListener('change', function () {
      var n = ++pedida;
      if (enLinea()) { return; }
      libres = {};
      unica(lugar, 'Buscando lugares libres…');
      unica(hora, 'Elige primero el lugar');
      aviso.textContent = '';
      fetch(f.getAttribute('data-horarios') + '?fecha=' + encodeURIComponent(fecha.value), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (n !== pedida || enLinea()) { return; }
          var conHoras = [];
          unica(lugar, d.error ? 'Elige otra fecha' : 'Elige el lugar');
          (d.espacios || []).forEach(function (x) {
            var k = x.horas.length, o = new Option(x.nombre + (k ? ' (' + k + (k === 1 ? ' horario libre)' : ' horarios libres)') : ' (ocupado ese día)'), x.id);
            o.disabled = !k;
            lugar.appendChild(o);
            libres[x.id] = x.horas;
            if (k) { conHoras.push(x.id); }
          });
          if (d.error) { aviso.textContent = d.error; }
          else if (!conHoras.length) { aviso.textContent = 'No hay lugares libres ese día; prueba otra fecha.'; }
          if (conHoras.length === 1) { lugar.value = String(conHoras[0]); }
          verHoras();
        })
        .catch(function () { if (n === pedida) { unica(lugar, 'No se pudo consultar'); } });
    });
  })();
  </script>
<?php endif; ?>
