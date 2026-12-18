<?php
/** @var ?array $periodo @var array $designados @var array $licenciaturas @var array $resumen */
use App\Core\Auth;
use App\Modules\Reinscripciones\Services\Reinscripciones;
$csrf = e(Auth::csrfToken());
$ambitos = Reinscripciones::ESPECIALES;
foreach ($licenciaturas as $l) {
    $ambitos[(string) $l['siglas']] = (string) $l['nombre'];
}
$conteo = [];
foreach ($resumen as $r) {
    $conteo[$r['ambito']][$r['estado']] = (int) $r['n'];
}
?>
<style>.rei-tabla{width:100%;border-collapse:collapse}.rei-tabla td,.rei-tabla th{padding:8px;border-bottom:1px solid var(--gris-100,#eee);text-align:left;vertical-align:top}</style>
<section class="card" style="padding:20px;margin-bottom:18px">
  <h2 style="margin:0 0 6px;font-size:20px">Periodo de captura</h2>
  <p class="texto-suave" style="margin:0 0 10px">Los alumnos capturan y envían sus solicitudes entre estas fechas (incluidas). Las solicitudes devueltas se pueden corregir y reenviar aunque la captura ya haya cerrado.</p>
  <form method="post" action="<?= e(url('reinscripciones/configuracion/periodo')) ?>" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>">
    <label>Periodo<input type="text" name="clave" required pattern="\d{4}[ABab]" maxlength="5" value="<?= e((string) ($periodo['clave'] ?? '')) ?>" style="width:90px"></label>
    <label>Abre<input type="date" name="inicio" required value="<?= e((string) ($periodo['inicio'] ?? '')) ?>"></label>
    <label>Cierra<input type="date" name="fin" required value="<?= e((string) ($periodo['fin'] ?? '')) ?>"></label>
    <button class="btn btn-primario" type="submit">Guardar</button>
  </form>
  <p class="texto-suave" style="margin:10px 0 0;font-size:13px">Si escribes un periodo nuevo (p. ej. 2027B) pasa a ser el vigente; el anterior conserva sus solicitudes.</p>
</section>

<?php if ($periodo): ?>
<section class="card" style="padding:20px;margin-bottom:18px" id="citas">
  <h2 style="margin:0 0 6px;font-size:20px">Fecha y hora de reinscripción <?= e((string) $periodo['clave']) ?></h2>
  <p class="texto-suave" style="margin:0 0 10px">Sube un CSV con las columnas <strong>cuenta</strong>, <strong>fecha</strong> (11/01/2027 o 2027-01-11) y <strong>hora</strong> (09:30, de 24 horas). Puedes subirlo las veces que haga falta: si una fecha cambió, vale la más reciente; quien no venga en el archivo conserva la que tenía. Se avisa a los alumnos cuya fecha es nueva o cambió.</p>
  <form method="post" action="<?= e(url('reinscripciones/configuracion/citas')) ?>" enctype="multipart/form-data" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>">
    <label>Archivo<input type="file" name="archivo" accept=".csv" required></label>
    <button class="btn btn-primario" type="submit">Subir y actualizar</button>
  </form>
  <?php if ($resultadoCitas): $q = $resultadoCitas; ?>
  <p style="margin:12px 0 0"><strong>Resultado:</strong> <?= (int) $q['leidos'] ?> renglones válidos · <?= (int) $q['nuevos'] ?> fechas nuevas · <?= (int) $q['cambiados'] ?> cambiadas · <?= (int) $q['iguales'] ?> sin cambio · <?= (int) $q['notificados'] ?> alumnos avisados<?= $q['fuera_padron'] ? ' · ' . (int) $q['fuera_padron'] . ' números que no están en el padrón' : '' ?>.</p>
  <?php if ($q['errores']): ?><p style="margin:8px 0 0;color:#b91c1c">Renglones sin cargar (<?= count($q['errores']) ?>): <?= e(implode('; ', array_slice($q['errores'], 0, 20))) ?><?= count($q['errores']) > 20 ? '…' : '.' ?></p><?php endif; ?>
  <?php endif; ?>
  <p class="texto-suave" style="margin:10px 0 0;font-size:13px"><?= $citas['total'] ? (int) $citas['total'] . ' números de cuenta con fecha. Último cambio: ' . e(date('d/m/Y H:i', strtotime((string) $citas['ultima']))) . '.' : 'Aún no hay fechas cargadas: los alumnos ven «Pendiente».' ?></p>
</section>
<?php endif; ?>

<section class="card" style="padding:20px">
  <h2 style="margin:0 0 6px;font-size:20px">Quién revisa</h2>
  <p class="texto-suave" style="margin:0 0 10px">Inglés y Propedéuticas necesitan un revisor designado. En cada licenciatura revisa su Coordinador de Docencia vigente en Organización; designa a alguien aquí solo si debe revisar otra persona.</p>
  <table class="rei-tabla"><thead><tr><th>Solicitud</th><th>Revisa</th><th>Solicitudes <?= e((string) ($periodo['clave'] ?? '')) ?></th><th>Cambiar</th></tr></thead><tbody>
  <?php foreach ($ambitos as $clave => $nombre): $d = $designados[$clave] ?? null; $actual = Reinscripciones::revisor($clave); $c = $conteo[$clave] ?? []; ?>
    <tr>
      <td><strong><?= e($nombre) ?></strong><br><small class="texto-suave"><?= e($clave) ?></small></td>
      <td><?= $actual ? e($actual['nombre']) . '<br><small class="texto-suave">' . ($d ? 'Designado aquí' : 'Coordinador de Docencia') . '</small>' : '<span style="color:#b91c1c">Sin revisor</span>' ?></td>
      <td><small><?= $c ? e(implode(' · ', array_map(static fn($k, $v) => (Reinscripciones::ESTADOS[$k] ?? $k) . ': ' . $v, array_keys($c), $c))) : '—' ?></small></td>
      <td>
        <form method="post" action="<?= e(url('reinscripciones/configuracion/revisor')) ?>" style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap">
          <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="ambito" value="<?= e($clave) ?>">
          <div style="min-width:240px">
          <?php
          $campo = 'usuario'; $url = url('reinscripciones/personas'); $seleccion = $d ? [['id' => (int) $d['usuario_id'], 'nombre' => $d['nombre'], 'email' => $d['email']]] : [];
          $id = 'rev-' . strtolower($clave); $max = 1; $libre = false; $valor = 'id'; $placeholder = 'Nombre o correo…'; $etiqueta = 'Revisor de ' . $nombre;
          include dirname(__DIR__, 3) . '/Views/selector_personas.php';
          ?>
          </div>
          <button class="btn btn-mini" type="submit"><?= $d ? 'Guardar' : 'Designar' ?></button>
        </form>
        <?php if ($d && !isset(Reinscripciones::ESPECIALES[$clave])): ?>
        <form method="post" action="<?= e(url('reinscripciones/configuracion/revisor')) ?>" style="margin-top:6px">
          <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="ambito" value="<?= e($clave) ?>"><input type="hidden" name="usuario" value="0">
          <button class="btn btn-mini" type="submit">Volver al Coordinador de Docencia</button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
</section>
