<?php use App\Core\Auth; ?>
<style>
.usr-barra { display:flex; gap:12px; align-items:center; flex-wrap:wrap; margin-bottom:14px; }
.usr-barra .buscador { flex:1 1 420px; margin:0; }
.usr-barra .buscador input { flex:1; width:100%; min-width:0; font-size:15px; }
.usr-barra .usr-acciones { display:flex; gap:10px; }
.usr-estado { display:flex; gap:12px; align-items:center; justify-content:space-between; flex-wrap:wrap; margin:0 0 8px; font-size:13px; color:var(--gris-600); }
.usr-editar { all:unset; cursor:pointer; color:var(--verde-900,#2C5234); font-weight:600; text-decoration:underline; text-underline-offset:3px; }
.usr-editar:hover { color:var(--verde-700,#3E7350); }
.usr-editar:focus-visible { outline:3px solid #CA9E5280; outline-offset:2px; }
.th-orden { all:unset; cursor:pointer; display:inline-flex; align-items:center; gap:6px; font-weight:700; text-decoration:underline; text-underline-offset:3px; }
.th-orden:focus-visible { outline:3px solid #CA9E5280; outline-offset:2px; }
.th-orden::after { content:'\21C5'; opacity:.55; font-size:12px; }
th[aria-sort="ascending"] .th-orden::after { content:'\25B2'; opacity:1; }
th[aria-sort="descending"] .th-orden::after { content:'\25BC'; opacity:1; }
</style>
<div class="usr-barra">
  <div class="buscador">
    <?= icono('buscar', 16) ?>
    <label for="buscador-usuarios" class="sr-only">Buscar usuarios</label>
    <input type="search" id="buscador-usuarios" placeholder="Buscar por nombre, correo, rol, carrera o coordinación…" autocomplete="off" data-sin-mejora>
  </div>
  <div class="usr-acciones">
    <button type="button" class="btn" onclick="abrirModalExportar()" style="border-color: var(--gris-300); color: var(--gris-700);">📥 Exportar…</button>
    <button type="button" class="btn btn-primario" onclick="abrirModalCrear()">+ Nuevo Usuario</button>
  </div>
</div>
<div class="usr-estado"><span id="usr-conteo" role="status" aria-live="polite"></span><span>Pulsa el título de una columna para ordenar y el nombre de una persona para editar su cuenta.</span></div>

<div class="card sin-relleno" style="overflow-x: auto;">
  <table class="tabla" id="tabla-usuarios" data-no-tools data-no-cards style="width: 100%; min-width: 900px; border-collapse: collapse; text-align: left;">
    <thead>
      <tr>
        <th style="padding: 12px 16px;" aria-sort="none" data-col="0"><button type="button" class="th-orden">Nombre</button></th>
        <th style="padding: 12px 16px;" aria-sort="none" data-col="1"><button type="button" class="th-orden">Email</button></th>
        <th style="padding: 12px 16px;" aria-sort="none" data-col="2"><button type="button" class="th-orden">Rol</button></th>
        <th style="padding: 12px 16px;" aria-sort="none" data-col="3"><button type="button" class="th-orden">Departamento / Coordinación</button></th>
        <th style="padding: 12px 16px;" aria-sort="none" data-col="4"><button type="button" class="th-orden">Fecha de registro</button></th>
        <th style="padding: 12px 16px;" aria-sort="none" data-col="5"><button type="button" class="th-orden">Estado</button></th>
      </tr>
    </thead>
    <tbody id="tabla-usuarios-body">
      <?php foreach ($usuarios as $usr): ?>
        <tr class="usuario-fila" style="border-bottom: 1px solid var(--gris-100);">
          <td class="usr-nombre" style="padding: 12px 16px; font-weight: 500;"><button type="button" class="usr-editar" title="Abrir y editar las propiedades de esta cuenta" onclick="abrirModalEditar(<?= e(json_encode($usr)) ?>)"><?= e($usr['nombre']) ?></button></td>
          <td class="usr-email" style="padding: 12px 16px;"><?= e($usr['email']) ?></td>
          <td style="padding: 12px 16px;"><span class="badge" style="background:#f1f5f9; color:#334155; text-transform:uppercase; font-size:10.5px;"><?= e($usr['rol']) ?></span>
            <?php foreach ($usr['roles_extra'] as $x): ?>
              <span class="badge" style="background:#eef6ef; color:#2c5234; text-transform:uppercase; font-size:10.5px;" title="Rol adicional"><?= e($x['rol']) ?><?= $x['programa_siglas'] ? ' · ' . e($x['programa_siglas']) : '' ?></span>
            <?php endforeach; ?></td>
          <td class="usr-depto" style="padding: 12px 16px;">
            <?= e(\App\Core\Roles::puesto($usr['cargo'] ?? null, (string) ($usr['depto_nombre'] ?? '')) ?: ($usr['programa_siglas'] ?: '—')) ?>
            <?php foreach ($usr['roles_extra'] as $x): if ($x['depto_nombre']): ?><br><small class="texto-suave"><?= e(\App\Core\Roles::puesto($x['cargo'] ?? null, (string) $x['depto_nombre'])) ?></small><?php endif; endforeach; ?>
            <?php if ($usr['rol'] === 'coordinador' && $usr['posgrado_codigo']): ?>
              <span class="chip" style="background: var(--oro-050); color: var(--oro-texto); font-weight: bold; font-size: 11px; margin-left: 6px;">Coordinación: <?= e($usr['posgrado_codigo']) ?></span>
            <?php endif; ?>
          </td>
          <td class="usr-registro texto-suave" style="padding: 12px 16px; white-space: nowrap;">
            <time datetime="<?= e((string)$usr['creado_en']) ?>"><?= e(fecha_corta((string)$usr['creado_en'])) ?></time>
          </td>
          <td style="padding: 12px 16px;">
            <?php if ($usr['activo']): ?>
              <span class="chip estado-en_atencion" style="background:#e8f5e9; color:#2e7d32;">Activo</span>
            <?php else: ?>
              <span class="chip estado-cerrada" style="background:#ffebee; color:#c62828;">Inactivo</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <tr id="sin-resultados-fila" style="display: none;">
        <td colspan="6" style="padding: 24px; text-align: center; color: var(--gris-600);">No se encontraron coordinadores o usuarios que coincidan con la búsqueda.</td>
      </tr>
    </tbody>
  </table>
</div>

<!-- MODAL EXPORTAR USUARIOS -->
<div id="modal-exportar" class="modal-fondo" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.4); z-index:1000; align-items:center; justify-content:center;">
  <div class="card" style="width:100%; max-width:450px; padding:24px; position:relative; background:#fff;">
    <header class="tarjeta-cabecera" style="margin-bottom:20px;">
      <h2>Exportar Listado de Usuarios</h2>
      <button type="button" class="btn btn-mini" onclick="cerrarModalExportar()">&times;</button>
    </header>
    <form method="get" action="<?= url('ajustes/usuarios/exportar') ?>" class="formulario">
      
      <label>Filtrar por Rol
        <select name="export_rol" id="export-rol" onchange="toggleExportFields(this.value)">
          <option value="todos">Todos los usuarios</option>
          <option value="coordinadores">Coordinadores / Personal Administrativo</option>
          <option value="profesores">Profesores</option>
          <option value="alumnos">Alumnos</option>
        </select>
      </label>

      <label id="export-contrato-wrapper">Tipo de Contratación (Profesores)
        <select name="export_contrato">
          <option value="todos">Todos los contratos</option>
          <option value="PTC">PTC (Tiempo Completo)</option>
          <option value="Medio Tiempo">Medio Tiempo (MT)</option>
          <option value="CAF">CAF (CAF)</option>
          <option value="Asignatura">Asignatura (Asig)</option>
          <option value="Técnico Académico">Técnico Académico (TA)</option>
        </select>
      </label>

      <label id="export-programa-wrapper">Programa / Carrera (Alumnos)
        <select name="export_programa">
          <option value="todos">Todos los programas</option>
          <?php foreach ($programas as $p): ?>
            <option value="<?= $p['id'] ?>"><?= e($p['siglas']) ?> · <?= e($p['nombre']) ?> (<?= e($p['nivel']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>

      <div class="acciones-formulario" style="margin-top:20px; display:flex; justify-content:flex-end; gap:8px;">
        <button type="button" class="btn" onclick="cerrarModalExportar()">Cancelar</button>
        <button type="submit" class="btn btn-primario">📥 Descargar CSV</button>
      </div>
    </form>
  </div>
</div>

<!-- MODAL CREAR USUARIO -->
<div id="modal-crear" class="modal-fondo" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.4); z-index:1000; align-items:center; justify-content:center;">
  <div class="card" style="width:100%; max-width:500px; padding:24px; position:relative; background:#fff; max-height:90vh; overflow-y:auto;">
    <header class="tarjeta-cabecera" style="margin-bottom:20px;">
      <h2>Crear Nuevo Usuario</h2>
      <button type="button" class="btn btn-mini" onclick="cerrarModalCrear()">&times;</button>
    </header>
    <form method="post" action="<?= url('ajustes/usuarios/crear') ?>" class="formulario">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      
      <label>Nombre Completo <span class="req">*</span>
        <input type="text" name="nombre" required placeholder="Ej. Laura Ejemplo Ruiz">
      </label>

      <label>Grado académico (como se antepone al nombre)
        <input type="text" name="grado" maxlength="30" list="grados-lista" placeholder="Ej. Dr., Mtra., Ing.">
      </label>
      <label>Género
        <select name="genero"><option value="">Sin indicar</option><option value="masculino">Masculino</option><option value="femenino">Femenino</option><option value="no_binario">No binario</option></select>
      </label>

      <label>Correo Electrónico <span class="req">*</span>
        <input type="email" name="email" required pattern=".*[uU][aA][eE][mM][eE][xX]\.[mM][xX].*" title="El correo debe contener uaemex.mx" placeholder="Ej. lejemplo@uaemex.mx">
        <small>Debe contener uaemex.mx en alguna parte.</small>
      </label>

      <label>Contraseña <span class="req">*</span>
        <input type="password" name="password" required placeholder="Mínimo 6 caracteres">
      </label>

      <label>Rol <span class="req">*</span>
        <select name="rol" id="crear-rol" required onchange="toggleFormFields(this.value, 'crear')">
          <option value="coordinador">Coordinador de Posgrado</option>
          <option value="titular">Titular de dependencia o coordinación</option>
          <option value="operativo">Operativo (personal de la dependencia)</option>
          <option value="bibliotecario">Bibliotecario</option>
          <option value="profesor">Profesor</option>
          <option value="alumno">Alumno</option>
          <option value="admin">Administrador General</option>
        </select>
      </label>

      <!-- Campos condicionales para Coordinador (Posgrado) -->
      <label id="crear-posgrado-wrapper" style="display:none;">Posgrado que Coordina
        <select name="posgrado_id">
          <option value="">-- Selecciona posgrado --</option>
          <?php foreach ($posgrados as $p): ?>
            <option value="<?= $p['id'] ?>"><?= e($p['codigo']) ?> · <?= e($p['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <!-- Campos condicionales para Profesor (Contratación) -->
      <label id="crear-contratacion-wrapper" style="display:none;">Tipo de Contratación
        <select name="tipo_contratacion">
          <option value="">-- Selecciona --</option>
          <option value="PTC">PTC (Tiempo Completo)</option>
          <option value="Medio Tiempo">Medio Tiempo (MT)</option>
          <option value="CAF">CAF (CAF)</option>
          <option value="Asignatura">Asignatura (Asig)</option>
          <option value="Técnico Académico">Técnico Académico (TA)</option>
        </select>
      </label>

      <!-- Campos condicionales para Alumno (Carrera/Programa) -->
      <label id="crear-programa-wrapper" style="display:none;">Programa o Carrera
        <select name="programa_id">
          <option value="">-- Selecciona programa --</option>
          <?php foreach ($programas as $p): ?>
            <option value="<?= $p['id'] ?>"><?= e($p['siglas']) ?> · <?= e($p['nombre']) ?> (<?= e($p['nivel']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>

      <label id="crear-depto-wrapper">Departamento / Coordinación
        <select name="departamento_id">
          <option value="">Ninguno / Sin departamento</option>
          <?php foreach ($departamentos as $d): ?>
            <option value="<?= $d['id'] ?>"><?= e($d['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label style="display:flex; align-items:center; gap:8px; cursor:pointer; margin-top:10px; font-weight:normal; font-size:13px; color:var(--gris-700);">
        <input type="checkbox" name="permite_contrasena" value="1" checked>
        <span>Permitir inicio de sesión con contraseña (transición)</span>
      </label>

      <div class="acciones-formulario" style="margin-top:20px; display:flex; justify-content:flex-end; gap:8px;">
        <button type="button" class="btn" onclick="cerrarModalCrear()">Cancelar</button>
        <button type="submit" class="btn btn-primario">Crear Usuario</button>
      </div>
    </form>
  </div>
</div>

<!-- MODAL EDITAR USUARIO -->
<div id="modal-editar" class="modal-fondo" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.4); z-index:1000; align-items:center; justify-content:center;">
  <div class="card" style="width:100%; max-width:500px; padding:24px; position:relative; background:#fff; max-height:90vh; overflow-y:auto;">
    <header class="tarjeta-cabecera" style="margin-bottom:20px;">
      <h2>Editar Usuario</h2>
      <button type="button" class="btn btn-mini" onclick="cerrarModalEditar()">&times;</button>
    </header>
    <form id="form-editar" method="post" action="" class="formulario">
      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
      
      <label>Nombre Completo <span class="req">*</span>
        <input type="text" id="edit-nombre" name="nombre" required>
      </label>

      <label>Grado académico (como se antepone al nombre)
        <input type="text" id="edit-grado" name="grado" maxlength="30" list="grados-lista" placeholder="Ej. Dr., Mtra., Ing.">
      </label>
      <label>Género
        <select id="edit-genero" name="genero"><option value="">Sin indicar</option><option value="masculino">Masculino</option><option value="femenino">Femenino</option><option value="no_binario">No binario</option></select>
      </label>

      <label>Correo Electrónico <span class="req">*</span>
        <input type="email" id="edit-email" name="email" required pattern=".*[uU][aA][eE][mM][eE][xX]\.[mM][xX].*" title="El correo debe contener uaemex.mx">
      </label>

      <label>Contraseña (Dejar vacío para no cambiar)
        <input type="password" name="password" placeholder="Ingresa nueva contraseña si deseas cambiarla">
      </label>

      <label>Rol <span class="req">*</span>
        <select id="edit-rol" name="rol" required onchange="toggleFormFields(this.value, 'edit')">
          <option value="coordinador">Coordinador de Posgrado</option>
          <option value="titular">Titular de dependencia o coordinación</option>
          <option value="operativo">Operativo (personal de la dependencia)</option>
          <option value="bibliotecario">Bibliotecario</option>
          <option value="profesor">Profesor</option>
          <option value="alumno">Alumno</option>
          <option value="admin">Administrador General</option>
        </select>
      </label>

      <!-- Campos condicionales para Coordinador (Posgrado) -->
      <fieldset id="edit-posgrado-wrapper" style="display:none;border:1px solid var(--borde,#dce3dc);border-radius:6px;padding:10px 12px">
        <legend>Posgrados que coordina</legend>
        <input type="hidden" name="posgrados_enviado" value="1">
        <?php foreach ($posgrados as $p): ?>
        <label style="display:flex;gap:8px;align-items:center;font-weight:400;margin:4px 0"><input type="checkbox" class="edit-posgrado" name="posgrados[]" value="<?= (int) $p['id'] ?>" style="width:auto"> <?= e($p['codigo']) ?> · <?= e($p['nombre']) ?></label>
        <?php endforeach; ?>
        <small>Al marcar uno, sustituye a quien lo coordinaba.</small>
      </fieldset>

      <!-- Campos condicionales para Profesor (Contratación) -->
      <label id="edit-contratacion-wrapper" style="display:none;">Tipo de Contratación
        <select id="edit-contratacion" name="tipo_contratacion">
          <option value="">-- Selecciona --</option>
          <option value="PTC">PTC (Tiempo Completo)</option>
          <option value="Medio Tiempo">Medio Tiempo (MT)</option>
          <option value="CAF">CAF (CAF)</option>
          <option value="Asignatura">Asignatura (Asig)</option>
          <option value="Técnico Académico">Técnico Académico (TA)</option>
        </select>
      </label>

      <!-- Campos condicionales para Alumno (Carrera/Programa) -->
      <label id="edit-programa-wrapper" style="display:none;">Programa o Carrera
        <select id="edit-programa" name="programa_id">
          <option value="">-- Selecciona programa --</option>
          <?php foreach ($programas as $p): ?>
            <option value="<?= $p['id'] ?>"><?= e($p['siglas']) ?> · <?= e($p['nombre']) ?> (<?= e($p['nivel']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>

      <label id="edit-depto-wrapper">Departamento / Coordinación
        <select id="edit-depto" name="departamento_id">
          <option value="">Ninguno / Sin departamento</option>
          <?php foreach ($departamentos as $d): ?>
            <option value="<?= $d['id'] ?>"><?= e($d['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>Puesto en la dependencia
        <select id="edit-cargo" name="cargo">
          <option value="">Sin puesto específico</option>
          <option value="titular">Titular</option>
          <option value="asistente">Asistente</option>
        </select>
        <small class="texto-suave">El rol define lo que la persona puede hacer en la plataforma; el puesto es cómo aparece en oficios y documentos (por ejemplo, «Asistente de la Subdirección Académica»).</small>
      </label>

      <fieldset style="border:1px solid var(--gris-200); border-radius:6px; padding:8px 12px; margin-top:10px">
        <legend>Roles adicionales</legend>
        <small class="texto-suave">Una misma persona puede ser, por ejemplo, profesora en varias licenciaturas y además titular de una coordinación.</small>
        <input type="hidden" name="extra_enviado" value="1">
        <div id="edit-extra-filas"></div>
        <button type="button" class="btn btn-mini" onclick="agregarRolExtra()">+ Agregar rol</button>
      </fieldset>

      <label style="display:flex; align-items:center; gap:8px; cursor:pointer; margin-top:10px; font-weight:normal; font-size:13px; color:var(--gris-700);">
        <input type="checkbox" id="edit-activo" name="activo" value="1">
        <span>Usuario Activo (Permitir acceso a la plataforma)</span>
      </label>

      <label style="display:flex; align-items:center; gap:8px; cursor:pointer; margin-top:6px; font-weight:normal; font-size:13px; color:var(--gris-700);">
        <input type="checkbox" id="edit-permite-contrasena" name="permite_contrasena" value="1">
        <span>Permitir inicio de sesión con contraseña (recuperación/transición)</span>
      </label>

      <div class="acciones-formulario" style="margin-top:20px; display:flex; justify-content:space-between; align-items:center;">
        <button type="submit" formAction="" id="btn-inactivar-usuario" class="btn btn-peligro" style="padding:8px 12px;">Dar de Baja</button>
        <div style="display:flex; gap:8px;">
          <button type="button" class="btn" onclick="cerrarModalEditar()">Cancelar</button>
          <button type="submit" class="btn btn-primario">Guardar Cambios</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
// Lista de usuarios: filtro inmediato, orden por encabezados y páginas de 50 (todo en el navegador).
document.addEventListener('DOMContentLoaded', () => {
  const tabla = document.getElementById('tabla-usuarios');
  const buscador = document.getElementById('buscador-usuarios');
  const conteo = document.getElementById('usr-conteo');
  if (!tabla || !buscador) return;
  const cuerpo = tabla.tBodies[0];
  const sinResultados = document.getElementById('sin-resultados-fila');
  const filas = [...cuerpo.querySelectorAll('.usuario-fila')];
  const TAM = 50;
  const norm = (s) => String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  filas.forEach((f) => { f.dataset.buscar = norm(f.textContent); });
  let estado = { q: '', col: -1, dir: 1, pagina: 0 };
  const clave = (f, col) => col === 4 ? ((f.querySelector('time') || {}).dateTime || '') : f.cells[col].textContent.trim();

  const pie = document.createElement('div');
  pie.className = 'usr-estado';
  pie.style.margin = '10px 0 0';
  pie.innerHTML = '<span></span><span><button type="button" class="btn btn-mini" data-p="-1">Anterior</button> <button type="button" class="btn btn-mini" data-p="1">Siguiente</button></span>';
  tabla.closest('.card').after(pie);
  pie.addEventListener('click', (e) => { const b = e.target.closest('[data-p]'); if (b) { estado.pagina += parseInt(b.dataset.p, 10); pintar(); window.scrollTo({ top: 0, behavior: 'smooth' }); } });

  function pintar() {
    const q = norm(estado.q.trim());
    let lista = filas.filter((f) => !q || q.split(/\s+/).every((w) => f.dataset.buscar.indexOf(w) > -1));
    if (estado.col >= 0) {
      lista = lista.slice().sort((a, b) => estado.dir * clave(a, estado.col).localeCompare(clave(b, estado.col), 'es', { numeric: true, sensitivity: 'base' }));
    }
    const paginas = Math.max(1, Math.ceil(lista.length / TAM));
    estado.pagina = Math.max(0, Math.min(estado.pagina, paginas - 1));
    const visibles = new Set(lista.slice(estado.pagina * TAM, estado.pagina * TAM + TAM));
    lista.forEach((f) => cuerpo.insertBefore(f, sinResultados));   // reordena según el orden elegido
    filas.forEach((f) => { f.hidden = !visibles.has(f); f.style.display = ''; });
    sinResultados.style.display = lista.length ? 'none' : '';
    const desde = lista.length ? estado.pagina * TAM + 1 : 0, hasta = Math.min(lista.length, (estado.pagina + 1) * TAM);
    conteo.textContent = lista.length + (lista.length === 1 ? ' usuario' : ' usuarios') + (lista.length > TAM ? ' · mostrando ' + desde + '–' + hasta : '') + (q ? ' (de ' + filas.length + ')' : '');
    pie.hidden = lista.length <= TAM;
    pie.firstElementChild.textContent = 'Página ' + (estado.pagina + 1) + ' de ' + paginas;
    pie.querySelector('[data-p="-1"]').disabled = estado.pagina === 0;
    pie.querySelector('[data-p="1"]').disabled = estado.pagina >= paginas - 1;
  }

  buscador.addEventListener('input', () => { estado.q = buscador.value; estado.pagina = 0; pintar(); });
  tabla.querySelectorAll('th[data-col]').forEach((th) => {
    th.querySelector('.th-orden').addEventListener('click', () => {
      const col = parseInt(th.dataset.col, 10);
      estado.dir = estado.col === col ? -estado.dir : 1;
      estado.col = col;
      tabla.querySelectorAll('th[data-col]').forEach((x) => x.setAttribute('aria-sort', x === th ? (estado.dir === 1 ? 'ascending' : 'descending') : 'none'));
      estado.pagina = 0;
      pintar();
    });
  });
  pintar();
});

// Cambiar visibilidad de campos de tipo de contratación, carrera/programa y posgrados
function toggleFormFields(rol, prefix) {
  const cWrapper = document.getElementById(`${prefix}-contratacion-wrapper`);
  const pWrapper = document.getElementById(`${prefix}-programa-wrapper`);
  const dWrapper = document.getElementById(`${prefix}-depto-wrapper`);
  const posWrapper = document.getElementById(`${prefix}-posgrado-wrapper`);

  if (rol === 'profesor') {
    if (cWrapper) cWrapper.style.display = 'block';
    if (pWrapper) pWrapper.style.display = 'none';
    if (dWrapper) dWrapper.style.display = 'block';
    if (posWrapper) posWrapper.style.display = 'none';
  } else if (rol === 'alumno') {
    if (cWrapper) cWrapper.style.display = 'none';
    if (pWrapper) pWrapper.style.display = 'block';
    if (dWrapper) dWrapper.style.display = 'none'; // Alumnos no tienen departamento laboral
    if (posWrapper) posWrapper.style.display = 'none';
  } else if (rol === 'coordinador') {
    if (cWrapper) cWrapper.style.display = 'none';
    if (pWrapper) pWrapper.style.display = 'none';
    if (dWrapper) dWrapper.style.display = 'none'; // Coordinadores no tienen depto laboral (tienen posgrado)
    if (posWrapper) posWrapper.style.display = 'block';
  } else {
    if (cWrapper) cWrapper.style.display = 'none';
    if (pWrapper) pWrapper.style.display = 'none';
    if (dWrapper) dWrapper.style.display = 'block';
    if (posWrapper) posWrapper.style.display = 'none';
  }
  // Quien ya coordina un posgrado puede tener otro rol principal: sus posgrados siempre quedan a la vista.
  if (prefix === 'edit' && posWrapper && document.querySelector('.edit-posgrado:checked')) posWrapper.style.display = 'block';
}

// Filtros para exportar
function toggleExportFields(rol) {
  const cWrapper = document.getElementById('export-contrato-wrapper');
  const pWrapper = document.getElementById('export-programa-wrapper');

  if (rol === 'profesores') {
    cWrapper.style.display = 'block';
    pWrapper.style.display = 'none';
  } else if (rol === 'alumnos') {
    cWrapper.style.display = 'none';
    pWrapper.style.display = 'block';
  } else if (rol === 'todos') {
    cWrapper.style.display = 'block';
    pWrapper.style.display = 'block';
  } else {
    cWrapper.style.display = 'none';
    pWrapper.style.display = 'none';
  }
}

// Modales
function abrirModalExportar() {
  document.getElementById('modal-exportar').style.display = 'flex';
  toggleExportFields(document.getElementById('export-rol').value);
}
function cerrarModalExportar() {
  document.getElementById('modal-exportar').style.display = 'none';
}

function abrirModalCrear() {
  document.getElementById('modal-crear').style.display = 'flex';
  toggleFormFields(document.getElementById('crear-rol').value, 'crear');
}
function cerrarModalCrear() {
  document.getElementById('modal-crear').style.display = 'none';
}

const OPCIONES_ROL = <?= json_js(['profesor' => 'Profesor', 'alumno' => 'Alumno', 'titular' => 'Titular', 'operativo' => 'Operativo (personal)', 'bibliotecario' => 'Bibliotecario', 'coordinador' => 'Coordinador de Posgrado', 'admin' => 'Administrador']) ?>;
const OPCIONES_DEPTO = <?= json_js(array_map(fn($d) => [$d['id'], $d['nombre']], $departamentos)) ?>;
const OPCIONES_PROG = <?= json_js(array_map(fn($p) => [$p['id'], $p['siglas'] . ' · ' . $p['nombre']], $programas)) ?>;
let contadorExtra = 0;
function agregarRolExtra(x) {
  x = x && x.rol ? x : {};
  const i = contadorExtra++;
  const opts = (lista, sel, vacio) => `<option value="">${vacio}</option>` + lista.map(o => `<option value="${o[0]}" ${String(o[0]) === String(sel) ? 'selected' : ''}>${o[1].replace(/</g, '&lt;')}</option>`).join('');
  const roles = Object.entries(OPCIONES_ROL).map(o => `<option value="${o[0]}" ${o[0] === x.rol ? 'selected' : ''}>${o[1]}</option>`).join('');
  const fila = document.createElement('div');
  fila.style.cssText = 'display:grid;gap:4px;border-top:1px solid var(--gris-100);padding:8px 0';
  fila.innerHTML = `<select name="extra[${i}][rol]">${roles}</select>
    <select name="extra[${i}][departamento_id]">${opts(OPCIONES_DEPTO, x.departamento_id > 0 ? x.departamento_id : '', 'Sin dependencia')}</select>
    <select name="extra[${i}][programa_id]">${opts(OPCIONES_PROG, x.programa_id > 0 ? x.programa_id : '', 'Sin programa')}</select>
    <select name="extra[${i}][cargo]"><option value="">Sin puesto específico</option><option value="titular" ${x.cargo === 'titular' ? 'selected' : ''}>Titular</option><option value="asistente" ${x.cargo === 'asistente' ? 'selected' : ''}>Asistente</option></select>
    <button type="button" class="btn btn-mini btn-peligro" onclick="this.parentNode.remove()">Quitar</button>`;
  document.getElementById('edit-extra-filas').appendChild(fila);
}

function abrirModalEditar(usr) {
  document.getElementById('edit-nombre').value = usr.nombre;
  document.getElementById('edit-email').value = usr.email;
  document.getElementById('edit-grado').value = usr.grado || '';
  document.getElementById('edit-genero').value = usr.genero || '';
  document.getElementById('edit-rol').value = usr.rol;
  document.getElementById('edit-depto').value = usr.departamento_id || '';
  document.getElementById('edit-contratacion').value = usr.tipo_contratacion || '';
  document.getElementById('edit-programa').value = usr.programa_id || '';
  const coordina = String(usr.posgrado_ids || '').split(',').map(x => x.trim());
  document.querySelectorAll('.edit-posgrado').forEach(c => { c.checked = coordina.includes(c.value); });
  document.getElementById('edit-cargo').value = usr.cargo || '';
  document.getElementById('edit-extra-filas').innerHTML = '';
  (usr.roles_extra || []).forEach(x => agregarRolExtra(x));
  document.getElementById('edit-activo').checked = usr.activo == 1;
  document.getElementById('edit-permite-contrasena').checked = usr.permite_contrasena == 1;

  toggleFormFields(usr.rol, 'edit');

  const form = document.getElementById('form-editar');
  form.action = `<?= url('ajustes/usuarios') ?>/${usr.id}/actualizar`;
  
  const btnInactivar = document.getElementById('btn-inactivar-usuario');
  btnInactivar.onclick = function(e) {
    if (!confirm(`¿Estás seguro de marcar a ${usr.nombre} como inactivo (dar de baja)?`)) {
      e.preventDefault();
      return;
    }
    form.action = `<?= url('ajustes/usuarios') ?>/${usr.id}/eliminar`;
  };

  document.getElementById('modal-editar').style.display = 'flex';
}

function cerrarModalEditar() {
  document.getElementById('modal-editar').style.display = 'none';
}

// Cerrar modales al hacer clic afuera
document.querySelectorAll('.modal-fondo').forEach(modal => {
  modal.addEventListener('click', function(e) {
    if (e.target === this) {
      this.style.display = 'none';
    }
  });
});
</script>
<datalist id="grados-lista"><?php foreach (\App\Core\Persona::GRADOS as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?></datalist>
