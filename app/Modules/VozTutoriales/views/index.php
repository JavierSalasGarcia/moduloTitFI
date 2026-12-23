<?php
use App\Modules\VozTutoriales\Services\Voz;
?>
<p class="texto-suave">Graba la narración de cada video con tu voz, párrafo por párrafo. Con todos los párrafos de un video grabados,
el video se arma con tu voz: las acciones en pantalla se acomodan al tiempo de cada párrafo. Puedes grabar desde el celular o la
computadora y repetir solo el párrafo que no te guste; se conserva la última toma. En gris, los videos que ya tienen todos sus párrafos grabados.</p>
<div class="vt-lista">
<?php foreach ($videos as $i => $v):
    $e = Voz::estados($v, $tomas);
    $hechos = count(array_filter($e, static fn(string $x): bool => $x === 'grabado'));
    $total = count($v['parrafos']);
    $cambios = count(array_filter($e, static fn(string $x): bool => $x === 'cambio'));
?>
  <a class="tarjeta vt-video<?= $hechos === $total ? ' vt-listo' : '' ?>" href="<?= e(url('herramientas/voz-tutoriales/video/' . $i)) ?>">
    <span class="vt-num"><?= e($v['numero']) ?></span>
    <span class="vt-tit"><?= e($v['titulo']) ?>
      <small><?= $hechos === $total ? 'Completo' : $hechos . ' de ' . $total . ' párrafos grabados' ?><?= $cambios ? ' · ' . $cambios . ' con texto nuevo' : '' ?></small>
    </span>
    <span class="vt-barra" aria-hidden="true"><span style="width:<?= $total ? round(100 * $hechos / $total) : 0 ?>%"></span></span>
  </a>
<?php endforeach; ?>
</div>
<style>
.vt-lista{display:grid;gap:10px;margin-top:14px}
.vt-video{display:grid;grid-template-columns:56px 1fr;gap:4px 12px;align-items:center;text-decoration:none;color:inherit;padding:14px 16px}
.vt-num{grid-row:span 2;font-size:22px;font-weight:800;color:var(--verde,#2f5d3a);text-align:center}
.vt-tit{font-weight:600;font-size:16px}.vt-tit small{display:block;font-weight:400;color:#55645a;font-size:13px;margin-top:2px}
.vt-barra{height:6px;background:#e7ece6;border-radius:4px;overflow:hidden}.vt-barra span{display:block;height:100%;background:#2f5d3a}
.vt-listo{background:#f6f7f6}.vt-listo .vt-num,.vt-listo .vt-tit,.vt-listo .vt-tit small{color:#737b75}.vt-listo .vt-barra span{background:#aab2ab}
</style>
