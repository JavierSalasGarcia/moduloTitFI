<?php
/** Observatorio de vacantes: visor de solo lectura (public/assets/js/vacantes.js). Los datos llegan limpios desde el recolector; aquí no se guarda nada. */
/** @var array $resumen */
/** @var array $dic */
$raiz = dirname(__DIR__, 4) . '/public/';
$v = static fn(string $r): string => url($r . '?v=' . (string) filemtime($raiz . $r));
$tipos = ['software' => 'Software', 'lenguaje' => 'Lenguajes y tecnologías', 'norma' => 'Normas, métodos y certificaciones', 'tecnica' => 'Conocimientos técnicos', 'habilidad' => 'Habilidades', 'idioma' => 'Idiomas'];
$tablero = static function (string $id, string $titulo, string $ayuda = ''): void {
    echo '<section class="card vac-tablero"><h2>' . e($titulo) . '</h2>' . ($ayuda !== '' ? '<p class="texto-suave">' . e($ayuda) . '</p>' : '') . '<div id="vac-t-' . $id . '"></div></section>';
};
?>
<link rel="stylesheet" href="<?= $v('assets/css/vacantes.css') ?>">
<div class="vac" id="vac" data-datos="<?= e(url('herramientas/vacantes/datos')) ?>" data-base="<?= e(url('assets/empleos/geo/')) ?>">
  <p class="vac-intro">Qué piden los empleadores a quienes egresan de ingeniería. Son estadísticas de anuncios de trabajo ya publicados: sirven para saber qué se demanda y complementar tu formación, no para postularse.</p>

  <?php if (!$resumen): ?>
    <section class="card"><p>Todavía no hay datos del observatorio.</p></section>
  <?php else: ?>
  <p class="vac-fuente texto-suave">
    <?= e(number_format((int) $resumen['clasificadas'])) ?> vacantes de ingeniería, de <?= e(number_format((int) $resumen['unicas'])) ?> anuncios distintos revisados en todo el país.
    Fuente: Portal del Empleo del Servicio Nacional de Empleo. Última captura: <?= e(fecha_corta((string) $resumen['ultima_captura'])) ?>.
  </p>
  <p id="vac-cargando" class="texto-suave" role="status">Cargando los datos…</p>

  <div id="vac-cuerpo" hidden>
    <section class="card vac-filtros" id="vac-filtros" aria-label="Filtros">
      <div class="vac-vistas" id="vac-vistas" role="group" aria-label="Zona del mapa">
        <button type="button" class="btn" data-vista="pais" aria-pressed="true">República</button>
        <button type="button" class="btn" data-vista="centro" aria-pressed="false">Zona centro</button>
        <button type="button" class="btn" data-vista="metro" aria-pressed="false">Estado de México y CDMX</button>
        <button type="button" class="btn" data-vista="estado" aria-pressed="false">Por municipio</button>
      </div>
      <div class="vac-opcion" id="vac-op-metro" hidden>
        <label><input type="checkbox" name="vac-metro" value="15" checked autocomplete="off"> Estado de México</label>
        <label><input type="checkbox" name="vac-metro" value="09" checked autocomplete="off"> Ciudad de México</label>
      </div>
      <div class="vac-opcion" id="vac-op-estado" hidden>
        <label for="vac-estado">Entidad</label>
        <select id="vac-estado" autocomplete="off">
          <?php foreach ($dic['estados'] as $clave => $nombre): ?>
            <option value="<?= e((string) $clave) ?>"<?= (string) $clave === '15' ? ' selected' : '' ?>><?= e($nombre) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="vac-campos">
        <label>Carrera
          <select id="vac-carrera" autocomplete="off"><option value="">Todas las ingenierías</option>
            <?php foreach ($dic['carreras'] as $clave => $nombre): ?><option value="<?= e((string) $clave) ?>"><?= e($nombre) ?></option><?php endforeach; ?>
          </select></label>
        <label>Requisito
          <select id="vac-requisito" autocomplete="off"><option value="">Cualquiera</option>
            <?php foreach ($dic['requisitos'] as $r): ?><option value="<?= (int) $r['i'] ?>"><?= e($r['nombre']) ?> · <?= e($tipos[$r['tipo']] ?? $r['tipo']) ?></option><?php endforeach; ?>
          </select></label>
        <label>Nivel académico
          <select id="vac-nivel" autocomplete="off"><option value="">Cualquiera</option>
            <?php foreach ($dic['niveles'] as $i => $nombre): if ($nombre !== ''): ?><option value="<?= (int) $i ?>"><?= e($nombre) ?></option><?php endif; endforeach; ?>
          </select></label>
        <label>Experiencia
          <select id="vac-experiencia" autocomplete="off"><option value="">Cualquiera</option>
            <?php foreach ($dic['experiencias'] as $i => $nombre): if ($nombre !== ''): ?><option value="<?= (int) $i ?>"><?= e($nombre) ?></option><?php endif; endforeach; ?>
          </select></label>
        <label>Inglés
          <select id="vac-ingles" autocomplete="off"><option value="">Lo pidan o no</option><option value="si">Lo piden</option><option value="no">No lo piden</option></select></label>
        <label>Publicadas desde <input type="date" id="vac-desde" autocomplete="off"></label>
        <label>Hasta <input type="date" id="vac-hasta" autocomplete="off"></label>
        <label class="vac-check"><input type="checkbox" id="vac-salario" autocomplete="off"> Solo las que dicen el salario</label>
        <button type="button" class="btn" id="vac-limpiar">Quitar filtros</button>
      </div>
    </section>

    <div class="vac-kpis" id="vac-kpis" aria-live="polite"></div>
    <p class="vac-aviso" id="vac-poca" hidden>Hay menos de 30 vacantes con estos filtros: toma los porcentajes con reserva.</p>

    <div class="vac-dos">
      <section class="card vac-mapa-caja">
        <div class="vac-mapa-cab">
          <h2>Mapa</h2>
          <label>Colorear por
            <select id="vac-metrica" autocomplete="off">
              <option value="n">Número de vacantes</option>
              <option value="hab">Vacantes por cada 100 mil habitantes</option>
              <option value="sal">Salario mensual mediano</option>
              <option value="part">% de ingeniería entre todas las vacantes</option>
            </select></label>
        </div>
        <p class="texto-suave" id="vac-seleccion"></p>
        <div class="vac-mapa" id="vac-mapa"></div>
        <div class="vac-tip" id="vac-tip" hidden></div>
        <div class="vac-leyenda" id="vac-leyenda"></div>
        <button type="button" class="btn" id="vac-quitar" hidden>Quitar la selección del mapa</button>
      </section>
      <section class="card sin-relleno vac-tabla-caja">
        <table class="vac-tabla" id="vac-regiones">
          <caption>Vacantes por entidad</caption>
          <thead><tr><th scope="col">Lugar</th><th scope="col" class="num">Vacantes</th><th scope="col" class="num">%</th><th scope="col" class="num">Salario mediano</th></tr></thead>
          <tbody></tbody>
        </table>
      </section>
    </div>

    <section class="card vac-tablero">
      <div class="vac-mapa-cab"><h2>Lo que más piden</h2><button type="button" class="btn" id="vac-descargar">Descargar requisitos (CSV)</button></div>
      <p class="texto-suave">Porcentaje de las vacantes filtradas que mencionan cada requisito.</p>
      <div class="vac-tipos" id="vac-tipos" role="group" aria-label="Tipo de requisito">
        <?php foreach ($tipos as $clave => $nombre): ?>
          <button type="button" class="btn" data-tipo="<?= e($clave) ?>" aria-pressed="<?= $clave === 'software' ? 'true' : 'false' ?>"><?= e($nombre) ?></button>
        <?php endforeach; ?>
      </div>
      <div id="vac-requisitos"></div>
    </section>

    <div class="vac-rejilla">
      <?php
      $tablero('juntos', 'Requisitos que se piden juntos', 'Pares de requisitos técnicos que aparecen en la misma vacante.');
      $tablero('puestos', 'Puestos más anunciados');
      $tablero('carreras', 'Vacantes por carrera', 'Una vacante puede corresponder a dos carreras.');
      $tablero('salcar', 'Salario mensual mediano por carrera', 'Entre paréntesis, cuántas vacantes dicen el salario.');
      $tablero('salarios', 'Salario mensual ofrecido');
      $tablero('nivel', 'Nivel académico');
      $tablero('experiencia', 'Experiencia');
      $tablero('ingles', 'Inglés');
      $tablero('situacion', 'Situación académica', 'Si piden título, pasantía o certificado.');
      $tablero('contrato', 'Tipo de contrato');
      $tablero('jornada', 'Jornada');
      $tablero('otros', 'Otras condiciones');
      $tablero('semanas', 'Vacantes publicadas por semana');
      ?>
    </div>

    <section class="card vac-contexto" id="vac-contexto" hidden>
      <h2>Tamaño del campo profesional</h2>
      <p class="texto-suave" id="vac-ctx-nota"></p>
      <div class="vac-tabla-desliza">
        <table class="vac-tabla" id="vac-ctx-carreras">
          <caption>Por carrera</caption>
          <thead><tr><th scope="col">Carrera</th><th scope="col" class="num">Vacantes filtradas</th><th scope="col" class="num">Personas ocupadas</th><th scope="col" class="num">Egresados</th><th scope="col">Ocupaciones que se cuentan</th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
      <div class="vac-tabla-desliza">
        <table class="vac-tabla" id="vac-ctx-sectores">
          <caption>Empresas por sector</caption>
          <thead><tr><th scope="col">Sector</th><th scope="col" class="num">Establecimientos</th><th scope="col" class="num">Personal ocupado (estimado)</th></tr></thead>
          <tbody></tbody>
        </table>
      </div>
      <p class="texto-suave">Fuente: Data México, de la Secretaría de Economía, con la Encuesta Nacional de Ocupación y Empleo y el Directorio de Unidades Económicas de INEGI y los egresados de ANUIES. «Sin dato» significa que la encuesta tiene muy pocos casos en ese lugar. Mecatrónica se cuenta en Electrónica y en Mecánica.</p>
    </section>

    <section class="card vac-notas">
      <h2>Cómo leer estos datos</h2>
      <ul>
        <li>Cada anuncio se cuenta una sola vez, aunque se haya publicado varias veces.</li>
        <li>Una vacante entra a una carrera cuando el puesto o los estudios que pide la nombran; las de ingeniería industrial, química y afines van en «Otras ingenierías».</li>
        <li>Los anuncios nombran sobre todo herramientas y certificaciones concretas; los fundamentos de la carrera casi nunca se escriben, y no por eso dejan de pedirse.</li>
        <li>No se muestran empresas ni el texto de los anuncios.</li>
      </ul>
    </section>
  </div>
  <?php endif; ?>
</div>
<script src="<?= $v('assets/js/vacantes.js') ?>"></script>
