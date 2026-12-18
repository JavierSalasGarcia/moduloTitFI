<?php $csrf = e(\App\Core\Auth::csrfToken()); ?>
<style>.padron-tabla{width:100%;border-collapse:collapse}.padron-tabla td,.padron-tabla th{padding:7px 8px;border-bottom:1px solid var(--gris-100,#eee);text-align:left}.padron-tabla td.num,.padron-tabla th.num{text-align:right}</style>

<section class="card" style="padding:20px;margin-bottom:18px">
  <h3 style="margin-top:0">Cargar el padrón de SICDE</h3>
  <p class="texto-suave">Con el padrón se comprueba que quien se registra como alumno es de la Facultad (número de cuenta y nombre) y se llenan su carrera y su plan. Súbelo cada semestre: los registros se actualizan por número de cuenta y Plan-Versión, y ninguno se borra. Los nombres y números de cuenta se guardan cifrados.</p>
  <p class="texto-suave">Archivo CSV con las columnas <strong>cuenta</strong>, <strong>apellido_paterno</strong>, <strong>apellido_materno</strong>, <strong>nombre</strong>, <strong>plan_version</strong>, <strong>periodo_inicio</strong>, <strong>periodo_termino</strong>, <strong>periodo_baja</strong> y <strong>fecha_baja</strong> (Plan-Versión → Oferta académica → Alumnos en SICDE).</p>
  <form method="post" action="<?= url('padron/cargar') ?>" enctype="multipart/form-data" class="formulario" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>">
    <label>Archivo<input type="file" name="archivo" accept=".csv" required></label>
    <button class="btn btn-primario" type="submit">Subir y actualizar</button>
  </form>
  <?php if ($resultado): ?>
  <p style="margin-top:14px"><strong>Resultado:</strong> <?= (int) $resultado['registros'] ?> registros leídos · <?= (int) $resultado['nuevos'] ?> nuevos · <?= (int) $resultado['actualizados'] ?> actualizados<?= (int) $resultado['omitidos'] ? ' · ' . (int) $resultado['omitidos'] . ' omitidos por estar incompletos' : '' ?><?= !empty($resultado['revalidados']) ? ' · ' . (int) $resultado['revalidados'] . ' números de cuenta en revisión quedaron validados' : '' ?>.</p>
  <?php elseif ($ultima): ?>
  <p class="texto-suave" style="margin-top:14px">Última carga: <?= e(date('d/m/Y H:i', strtotime((string) $ultima['cargado_en']))) ?><?= $ultima['cargado_por_nombre'] ? ' por ' . e($ultima['cargado_por_nombre']) : '' ?>, con <?= (int) $ultima['registros'] ?> registros.</p>
  <?php endif; ?>
</section>

<?php if ($porPrograma): ?>
<section class="card" style="padding:20px">
  <h3 style="margin-top:0">Contenido del padrón</h3>
  <table class="padron-tabla"><thead><tr><th>Programa</th><th>Plan</th><th class="num">Registros</th><th class="num">Sin término ni baja</th></tr></thead><tbody>
  <?php foreach ($porPrograma as $p): ?>
    <tr><td><?= e($p['programa_sicde']) ?></td><td><?= e($p['plan']) ?></td><td class="num"><?= (int) $p['total'] ?></td><td class="num"><?= (int) $p['vigentes'] ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</section>
<?php endif; ?>
