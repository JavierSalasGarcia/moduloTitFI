<?php
use App\Core\Auth;

include __DIR__ . '/_estilos.php';
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
$nom = static fn(?string $g, ?string $n): string => $n ? trim((string) $g . ' ' . $n) : '—';
$sel = static function (?array $p): array {
    return $p && $p['email'] !== '' ? [['id' => $p['email'], 'nombre' => \App\Core\Persona::conGrado((string) $p['grado'], (string) $p['nombre']), 'email' => $p['email']]] : [];
};
?>
<div class="pos-cabecera"><div>
  <h1 style="margin:0 0 4px">Comités y protocolos de posgrado</h1>
  <p class="texto-secundario" style="margin:0">Registra, por programa, a cada egresado con su comité de tesis. Lo que subas como protocolo registrado ante la Secretaría de Ciencias ya no se le pide al egresado en su examen previo.</p>
</div></div>

<section class="tarjeta" id="registro">
  <h2 style="font-size:17px"><?= $editar ? 'Editar el registro' : 'Registrar un egresado y su comité' ?></h2>
  <form class="formulario" method="post" action="<?= url('posgrado/comites') ?>">
    <?= $csrf ?>
    <?php if ($editar): ?><input type="hidden" name="id" value="<?= (int) $editar['id'] ?>"><?php endif; ?>
    <div class="pos-campos">
      <label class="ancho">Programa de posgrado
        <select name="programa_id" required><option value="">Elige…</option><?php foreach ($programas as $p): ?><option value="<?= (int) $p['id'] ?>"<?= $editar && (int) $editar['programa_id'] === $p['id'] ? ' selected' : '' ?>><?= e($p['nombre']) ?></option><?php endforeach; ?></select></label>
      <label>Número de cuenta<input type="text" name="cuenta" inputmode="numeric" maxlength="12" required value="<?= e((string) ($editar['cuenta'] ?? '')) ?>"></label>
      <label class="ancho">Nombre completo del egresado<input type="text" name="nombre" maxlength="150" required value="<?= e((string) ($editar['nombre'] ?? '')) ?>"></label>
      <div class="ancho"><span style="font-size:13px;font-weight:600">Director de tesis</span>
        <?php $campo = 'asesor'; $url = url('posgrado/personas'); $seleccion = $sel($personas['asesor']); $id = 'sp-asesor'; $max = 1; $libre = false; $valor = 'email'; $placeholder = 'Escribe el nombre o correo del profesor…'; $etiqueta = 'Director'; include dirname(__DIR__, 3) . '/Views/selector_personas.php'; ?></div>
      <div class="ancho"><span style="font-size:13px;font-weight:600">Codirector (si lo hay)</span>
        <?php $campo = 'coasesor'; $seleccion = $sel($personas['coasesor']); $id = 'sp-coasesor'; $etiqueta = 'Codirector'; include dirname(__DIR__, 3) . '/Views/selector_personas.php'; ?></div>
      <div class="ancho"><span style="font-size:13px;font-weight:600">Tutor (opcional)</span>
        <?php $campo = 'tutor'; $seleccion = $sel($personas['tutor']); $id = 'sp-tutor'; $etiqueta = 'Tutor'; include dirname(__DIR__, 3) . '/Views/selector_personas.php'; ?></div>
    </div>
    <div class="acciones-formulario"><button class="btn btn-primario" type="submit"><?= $editar ? 'Guardar cambios' : 'Registrar' ?></button>
      <?php if ($editar): ?><a class="btn" href="<?= url('posgrado/comites') ?>">Cancelar</a><?php endif; ?></div>
  </form>
</section>

<section class="tarjeta" style="margin-top:16px">
  <h2 style="font-size:17px">Egresados registrados <span class="texto-secundario" style="font-weight:400"><?= count($filas) ?></span></h2>
  <?php if (!$filas): ?><p class="texto-secundario">Aún no hay registros.</p><?php else: ?>
  <div style="overflow-x:auto"><table class="tabla">
    <thead><tr><th>Programa</th><th>Cuenta</th><th>Egresado</th><th>Director</th><th>Codirector</th><th>Tutor</th><th>Protocolo (SC)</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($filas as $f): ?>
      <tr>
        <td><?= e($f['siglas']) ?></td><td><?= e($f['cuenta']) ?></td><td><?= e($f['nombre']) ?></td>
        <td><?= e($nom($f['asesor']['grado'] ?? '', $f['asesor']['nombre'] ?? null)) ?></td><td><?= e($nom($f['coasesor']['grado'] ?? '', $f['coasesor']['nombre'] ?? null)) ?></td><td><?= e($nom($f['tutor']['grado'] ?? '', $f['tutor']['nombre'] ?? null)) ?></td>
        <td>
          <?php if (!empty($f['protocolo_ruta'])): ?><a href="<?= url('posgrado/comites/' . (int) $f['id'] . '/protocolo') ?>" target="_blank" rel="noopener">Ver PDF</a> <small class="texto-secundario"><?= e(fecha_corta((string) $f['protocolo_en'])) ?></small><?php endif; ?>
          <form method="post" enctype="multipart/form-data" action="<?= url('posgrado/comites/' . (int) $f['id'] . '/protocolo') ?>" style="margin-top:4px"><?= $csrf ?>
            <input type="file" name="archivo" accept=".pdf,application/pdf" data-sin-mejora required aria-label="Protocolo de <?= e($f['nombre']) ?>">
            <button class="btn btn-mini" type="submit"><?= !empty($f['protocolo_ruta']) ? 'Reemplazar' : 'Subir PDF' ?></button></form>
        </td>
        <td style="white-space:nowrap"><a class="btn btn-mini" href="<?= url('posgrado/comites?editar=' . (int) $f['id']) ?>#registro">Editar</a>
          <form method="post" action="<?= url('posgrado/comites/' . (int) $f['id'] . '/borrar') ?>" style="display:inline" onsubmit="return confirm('¿Quitar este registro?')"><?= $csrf ?><button class="btn btn-mini" type="submit">Quitar</button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
