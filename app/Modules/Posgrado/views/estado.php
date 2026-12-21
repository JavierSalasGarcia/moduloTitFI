<?php
/** Ruta del trámite de grado por etapas, como «Estado de mi trámite» de licenciatura. Variables: $t, $ev, $esDueno. */
use App\Modules\Posgrado\Catalogo;

include dirname(__DIR__, 2) . '/Titulacion/views/_estilos.php';

$base = 'posgrado/tramite/' . (int) $t['id'];
$momentos = Catalogo::momentos();
$pv = $ev['previo'];
$pasos = [];
$paso = static function (int $n, string $titulo, bool $hecho, string $nota = '') use (&$pasos, $momentos): void {
    $pasos[] = ['etapa' => ($n ? $n . '. ' : '') . $momentos[$n]['titulo'], 'titulo' => $titulo, 'estado' => $hecho ? 'hecho' : 'pendiente', 'nota' => $nota, 'archivos' => []];
};
$docs = static fn(array $filas): string => count(array_filter($filas, static fn(array $r): bool => ($r['cuenta'] ?? true) && $r['listo'])) . ' de ' . count(array_filter($filas, static fn(array $r): bool => $r['cuenta'] ?? true)) . ' listos';

$paso(0, 'Propón fecha y sínodo, y envíalos a firma', $pv['hecho'] || $pv['propuestaEnviada']);
$paso(0, 'Sube y envía los requisitos del previo', $pv['hecho'] || $pv['requisitosOk'], $pv['hecho'] ? '' : (int) $pv['listos'] . ' de ' . (int) $pv['total'] . ' listos');
$paso(0, 'Presenta tu examen previo', $pv['hecho']);
$paso(1, 'Captura tus datos y los de tu director', !$ev['faltanDatos']);
$paso(1, 'Sube tus documentos y envíalos a validación', $ev['hecho'][1] || $ev['requisitosCompletos'], $docs($ev['requisitos']));
$paso(1, 'Cotejo de originales con la Auxiliar de Estudios Avanzados', isset($ev['hitos']['cotejo']));
$paso(2, 'Propón tu sínodo y la fecha del examen', $ev['hecho'][2] || $ev['propuestaEnviada']);
$paso(2, 'Firmas de tu director y tu sínodo', $ev['hecho'][2] || $ev['firmasM2']);
$paso(2, 'La Auxiliar de Estudios Avanzados programa tu examen', $ev['hecho'][2]);
$paso(3, 'Invitaciones firmadas y acuses del sínodo', $ev['hecho'][3]);
$paso(4, 'Presenta tu examen de grado', isset($ev['hitos']['resultado']));
$paso(4, 'La Auxiliar de Estudios Avanzados integra tu expediente', $ev['hecho'][4]);
foreach ($pasos as $k => $p) {
    if ($p['estado'] !== 'hecho') {
        $pasos[$k]['estado'] = 'actual';
        break;
    }
}
?>
<div class="tit-cabecera">
  <div>
    <h1 style="margin:0 0 4px">Estado de mi trámite de grado</h1>
    <p class="texto-secundario" style="margin:0">Folio <strong><?= e($t['folio']) ?></strong><?= $t['titulo'] ? ' · «' . e(mb_strimwidth((string) $t['titulo'], 0, 110, '…')) . '»' : '' ?></p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn btn-primario" href="<?= url($base) ?>">Ir a mi trámite</a>
    <a class="btn" href="<?= url($base) ?>#checklist">Documentos que me faltan</a>
  </div>
</div>
<section class="tarjeta">
  <h2>Ruta del trámite</h2>
  <p><strong><?= e($ev['paso']['titulo']) ?>.</strong> <?= e($ev['paso']['texto']) ?></p>
  <?php include dirname(__DIR__, 2) . '/Titulacion/views/_ruta.php'; ?>
</section>
