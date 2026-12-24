<?php
/**
 * Regla de cada programa sobre el director y el codirector como propietarios del sínodo, leída de la configuración vigente.
 * Usa $etapaRegla ('previo' o 'definitivo') y $progSinodo (programa del trámite).
 */
$reglas = \App\Modules\Posgrado\Services\Comites::reglasDireccion($etapaRegla);
$propia = null;
foreach ($reglas as $rg) {
    $propia = $rg['id'] === (int) ($progSinodo['id'] ?? 0) ? $rg : $propia;
}
?>
<?php if ($propia): ?><p class="pos-nota" style="margin:0 0 6px"><strong>Regla de tu programa (<?= e($propia['siglas']) ?>):</strong> <?= e($propia['texto']) ?></p><?php endif; ?>
<?php if ($reglas): ?>
<details class="pos-grupo" style="margin:0 0 8px"><summary>Director y codirector en el sínodo: regla de cada programa</summary>
  <table class="tabla"><thead><tr><th scope="col">Programa</th><th scope="col">Regla</th></tr></thead><tbody>
    <?php foreach ($reglas as $rg): ?><tr><td><?= e($rg['nombre']) ?></td><td><?= e($rg['texto']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</details>
<?php endif; ?>
