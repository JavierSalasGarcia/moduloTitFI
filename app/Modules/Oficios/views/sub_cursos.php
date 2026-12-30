<?php
/**
 * Enlace personal de un oficio que propone cursos, sin sesión: dar por recibido y elegir cursos. Muestra lo mínimo de la persona (iniciales).
 * @var array $o @var string $iniciales @var string $hecho fecha y hora o '' @var string $token @var bool $muestra @var bool $invitar @var string $pagos
 * @var array<string,array> $cursos @var string[] $elegidos @var string[] $marcados @var string $error
 */
use App\Modules\Oficios\Services\Cursos;
$insc = Cursos::inscripcion($o);
$boton = 'type="' . ($muestra ? 'button' : 'submit') . '"';
?>
<style>
.cur{display:flex;gap:12px;align-items:flex-start;padding:12px;border:1px solid var(--borde,#cbd5e1);border-radius:10px;margin:0 0 8px;cursor:pointer}
.cur input{width:22px;height:22px;margin:2px 0 0;flex:none}
.cur:has(input:checked){border-color:#166534;box-shadow:inset 0 0 0 1px #166534}
</style>
<div style="max-width:640px;margin:24px auto">
<section class="card" style="padding:24px">
  <?php if ($muestra): ?><p class="texto-suave" style="margin:0 0 12px"><strong>Ejemplo.</strong> Así verá esta página cada profesor, con los cursos de su oficio. Aquí los botones no registran nada.</p><?php endif; ?>
  <p class="texto-suave" style="margin:0 0 4px">Oficio <?= e((string) $o['numero_texto']) ?> · <?= e(\App\Modules\Oficios\Services\Areas::de((string) $o['serie'])['nombre'] ?? 'Facultad de Ingeniería') ?></p>
  <h1 style="margin:0 0 12px;font-size:24px"><?= e((string) $o['asunto']) ?></h1>
  <p>Dirigido a: <strong><?= e($iniciales) ?></strong><br><span class="texto-suave">Si no son tus iniciales, este enlace es de otra persona: cierra la página.</span></p>
  <?php if ($hecho !== ''): ?><p role="status"><strong>✓ Confirmaste de recibido el <?= e(date('d/m/Y', strtotime($hecho))) ?>.</strong></p><?php endif; ?>
  <?php if ($elegidos): ?>
    <h2 style="font-size:16px;margin:16px 0 8px">Tus cursos</h2>
    <ul style="margin:0 0 16px;padding-left:20px;line-height:1.5"><?php foreach ($elegidos as $k): ?><li style="margin-bottom:6px"><strong><?= e($cursos[$k]['titulo']) ?></strong><br><span class="texto-suave"><?= e(Cursos::detalle($cursos[$k])) ?></span></li><?php endforeach; ?></ul>
    <p><a class="btn btn-primario" style="width:100%;min-height:48px;justify-content:center" href="<?= e(url('oficios/confirmar/' . $token . '/calendario')) ?>">Agregar a mi calendario</a></p>
    <p class="texto-suave">Descarga un archivo que se abre con Outlook, Google Calendar o el calendario del celular. Además te enviaremos un recordatorio <?= Cursos::DIAS_ANTES ?> días antes de cada inicio: en Traza FI si tienes cuenta o, si no, a tu correo.</p>
    <?php if ($insc !== ''): ?><p style="margin-bottom:0"><strong>Falta inscribirte.</strong> Elegirlos aquí no aparta tu lugar: inscríbete en <a href="<?= e($insc) ?>" target="_blank" rel="noopener"><?= e($insc) ?></a>. Los lugares se asignan por orden de inscripción.</p><?php endif; ?>
  <?php endif; ?>
  <?php if ($elegidos && $error === ''): ?><details style="margin-top:16px"><summary style="cursor:pointer">Cambiar mis cursos</summary><?php endif; ?>
  <form method="post" action="<?= e(url('oficios/confirmar/' . $token)) ?>" style="margin-top:16px">
    <input type="hidden" name="_csrf" value="<?= e(\App\Core\Auth::csrfToken()) ?>">
    <?php if ($error !== ''): ?><p role="alert" style="color:#b91c1c"><strong><?= e($error) ?></strong></p><?php endif; ?>
    <fieldset style="border:0;padding:0;margin:0 0 12px">
      <legend style="padding:0;margin-bottom:8px"><strong>¿A cuáles cursos asistirás?</strong><br><span class="texto-suave">Por lo menos dos: uno de la línea didáctica o digital y otro de la línea disciplinar o transversal.</span></legend>
      <?php foreach ($cursos as $k => $c): ?>
      <label class="cur"><input type="checkbox" name="cursos[]" value="<?= e((string) $k) ?>" <?= in_array((string) $k, $marcados, true) ? 'checked' : '' ?>>
        <span><strong><?= e($c['titulo']) ?></strong><br><span class="texto-suave">Línea <?= e(mb_strtolower((string) $c['linea'])) ?> · <?= e(Cursos::detalle($c)) ?></span></span></label>
      <?php endforeach; ?>
    </fieldset>
    <button class="btn btn-primario" <?= $boton ?> style="width:100%;min-height:52px;font-size:16px;justify-content:center"><?= $hecho === '' ? 'Confirmar de recibido y guardar mis cursos' : 'Guardar mis cursos' ?></button>
    <?php if ($hecho === ''): ?><button class="btn" <?= $boton ?> name="solo_recibido" value="1" style="width:100%;min-height:48px;margin-top:8px;justify-content:center">Solo confirmar de recibido; elegiré después</button><?php endif; ?>
    <?php if (!$elegidos && $insc !== ''): ?><p class="texto-suave" style="margin:12px 0 0">Elegirlos aquí no te inscribe: la inscripción se hace en <a href="<?= e($insc) ?>" target="_blank" rel="noopener"><?= e($insc) ?></a>. Puedes cambiar tu elección en este mismo enlace.</p><?php endif; ?>
  </form>
  <?php if ($elegidos && $error === ''): ?></details><?php endif; ?>
</section>
<?php include __DIR__ . '/_invitar.php'; ?>
</div>
