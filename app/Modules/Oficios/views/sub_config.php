<?php
/** @var bool $rfc @var array $certificados @var bool $sello @var ?string $selloVista @var bool $gs */
use App\Core\Auth;
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
?>
<p style="margin:0 0 10px"><a href="<?= e(url('oficios/subdireccion')) ?>">← Oficios de la Subdirección</a></p>
<section class="card">
  <h2 style="margin:0 0 6px;font-size:18px">RFC del titular de la Subdirección</h2>
  <p class="texto-suave" style="margin:0 0 10px">Sirve para comprobar que la e.firma con la que se firma es la del titular. Se guarda cifrado y <strong>no se vuelve a mostrar</strong>, ni en pantalla ni en los PDF.</p>
  <p style="margin:0 0 10px"><span class="chip"><?= $rfc ? 'RFC registrado' : 'Sin registrar' ?></span></p>
  <form method="post" action="<?= e(url('oficios/subdireccion/configuracion')) ?>" style="display:grid;gap:10px;max-width:420px"><?= $csrf ?>
    <label><?= $rfc ? 'Reemplazar el RFC' : 'RFC' ?><input type="text" name="rfc" maxlength="13" autocomplete="off" placeholder="ABCD800101XYZ" style="text-transform:uppercase"></label>
    <div><button class="btn btn-primario" type="submit">Guardar</button></div>
  </form>
</section>
<section class="card">
  <h2 style="margin:0 0 6px;font-size:18px">Sello de la Subdirección (firma autógrafa)</h2>
  <p class="texto-suave" style="margin:0 0 10px">Sube una foto o escaneo del sello sobre papel claro; el fondo se quita solo y la imagen se guarda <strong>cifrada</strong> (nunca se versiona ni se publica). Se estampa junto al garabato en los oficios con firma autógrafa.</p>
  <?php if ($selloVista): ?><p style="margin:0 0 10px"><img src="<?= e($selloVista) ?>" alt="Sello cargado" style="max-height:120px;background:#fff;border:1px solid var(--gris-100,#dfe6e0);border-radius:6px;padding:6px"></p><?php endif; ?>
  <p style="margin:0 0 10px"><span class="chip"><?= $sello ? 'Sello cargado' : 'Sin cargar' ?></span> <span class="chip"><?= $gs ? 'Ghostscript disponible' : 'Ghostscript no disponible' ?></span></p>
  <form method="post" action="<?= e(url('oficios/subdireccion/configuracion')) ?>" enctype="multipart/form-data" style="display:grid;gap:10px;max-width:420px"><?= $csrf ?>
    <label><?= $sello ? 'Reemplazar el sello' : 'Imagen del sello' ?> (PNG, JPG o WebP)<input type="file" name="sello" accept="image/png,image/jpeg,image/webp" required></label>
    <div><button class="btn btn-primario" type="submit">Cargar sello</button></div>
  </form>
  <?php if ($sello): ?><form method="post" action="<?= e(url('oficios/subdireccion/configuracion')) ?>" style="margin-top:10px"><?= $csrf ?><input type="hidden" name="quitar_sello" value="1"><button class="btn btn-mini btn-peligro" type="submit" onclick="return confirm('¿Quitar el sello?')">Quitar sello</button></form><?php endif; ?>
</section>
<section class="card">
  <h2 style="margin:0 0 6px;font-size:18px">Certificados del SAT (kit de confianza)</h2>
  <p class="texto-suave" style="margin:0 0 10px">Carga aquí los certificados públicos de la cadena del SAT (raíz e intermedios, archivos .cer, .crt o .pem que publica el SAT). Se usan para verificar la cadena de cada firma y se ofrecen para descargar en <a href="<?= e(url('oficios/confianza')) ?>">el kit de confianza</a>. No son secretos.</p>
  <?php if ($certificados): ?>
    <ul style="margin:0 0 12px;padding-left:18px">
      <?php foreach ($certificados as $c): ?>
        <li><?= e($c['nombre']) ?> <small class="texto-suave monoespacio">(<?= e(substr((string) $c['huella'], 0, 16)) ?>…)</small>
          <form method="post" action="<?= e(url('oficios/subdireccion/configuracion/certificado/' . (int) $c['id'] . '/quitar')) ?>" style="display:inline"><?= $csrf ?><button class="btn btn-mini" type="submit" onclick="return confirm('¿Quitar este certificado?')">Quitar</button></form></li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?><p class="texto-suave">Todavía no hay certificados cargados.</p><?php endif; ?>
  <form method="post" action="<?= e(url('oficios/subdireccion/configuracion')) ?>" enctype="multipart/form-data" style="display:grid;gap:10px;max-width:420px"><?= $csrf ?>
    <label>Certificado del SAT<input type="file" name="certificado" accept=".cer,.crt,.pem" required></label>
    <div><button class="btn" type="submit">Agregar certificado</button></div>
  </form>
</section>
