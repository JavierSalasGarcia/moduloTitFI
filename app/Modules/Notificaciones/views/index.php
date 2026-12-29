<?php
use App\Core\Auth;
// Cómo se presenta el origen de cada notificación: [categoría, ícono]. Uno sin fila aquí se muestra con su propio nombre.
$categorias = ['reinscripciones' => ['Reinscripciones', 'flujo'], 'avisos' => ['Avisos', 'alerta'], 'titulacion' => ['Titulación', 'academia'], 'posgrado' => ['Obtención de grado', 'premio'],
    'concursos' => ['Concursos', 'premio'], 'recordatorio' => ['Recordatorio', 'reloj'], 'asuntos' => ['Seguimiento de casos', 'lista'], 'oficios' => ['Oficios', 'enviar'], 'perfil' => ['Mi perfil', 'usuario'],
    'tickets' => ['Tickets', 'lista'], 'comisiones' => ['Comisiones', 'lista'], 'acreditaciones' => ['Acreditaciones', 'premio'], 'documentos' => ['Documentos', 'lista'], 'teams' => ['Teams', 'lista'],
    'padron' => ['Números de cuenta', 'usuario'], 'concesiones' => ['Accesos especiales', 'usuario'], 'profesores' => ['Profesores', 'usuario'], 'reuniones' => ['Reuniones', 'reloj'], 'grupos' => ['Mis clases', 'academia']];
// Bandeja por fecha; la consulta ya viene de la más reciente a la más antigua.
$hoy = strtotime('today');
$porFecha = [];
foreach ($lista as $n) {
    $t = (int) strtotime((string) $n['creado_en']);
    $porFecha[$t >= $hoy ? 'Hoy' : ($t >= strtotime('-1 day', $hoy) ? 'Ayer' : ($t >= strtotime('-6 days', $hoy) ? 'Últimos 7 días' : 'Anteriores'))][] = $n;
}
?>
<style>
.ntf{display:grid;grid-template-columns:minmax(0,2fr) minmax(250px,1fr);gap:18px;align-items:start}
.ntf-lista{list-style:none;margin:0;padding:0;display:grid;gap:10px}
.ntf-bandeja{padding:0 12px 14px}
.ntf-item{display:block;padding:12px 14px;border:1px solid #b9c7bd;border-radius:10px;background:#fff;box-shadow:0 1px 3px #20392b1f;text-decoration:none;color:var(--texto);line-height:1.4}
.ntf-item:hover{border-color:var(--verde-700);background:var(--verde-050);text-decoration:none}
.ntf-item strong{font-weight:500;overflow-wrap:anywhere}
.ntf-item.nueva{border-left:5px solid var(--oro);background:#fffaf0}
.ntf-item.nueva strong{font-weight:700;color:var(--verde-900)}
.ntf-item.sel{border:2px solid var(--verde-700);background:var(--verde-050)}
.ntf-item time{display:block;margin-top:4px;font-size:13px;color:var(--gris-600)}
.ntf-fecha{margin:14px 12px 8px;font-size:14px;font-weight:700;color:var(--verde-900)}
.ntf-cat{display:flex;align-items:center;gap:6px;margin-bottom:4px;font-size:13px;color:var(--gris-600)}
.ntf-cat .icono{flex:0 0 auto;color:var(--verde-700)}
.ntf-item .ntf-sinleer{font-weight:700;color:#6b4e00}
@media (max-width:900px){.ntf{grid-template-columns:1fr}}
</style>
<?php if (!empty($pendientes)): $totalPend = array_sum(array_map(static fn(array $g): int => count($g['items']), $pendientes)); ?>
<section class="tarjeta" style="margin-bottom:16px">
  <h2 style="margin-top:0;font-size:18px">Pendientes por hacer <span class="badge badge-oro"><?= (int) $totalPend ?></span></h2>
  <p class="texto-secundario" style="margin-top:0">Todo lo que te toca hacer en cualquier módulo, en un solo lugar: elige uno para ir directo.</p>
  <?php foreach ($pendientes as $g): ?>
    <h3 style="font-size:14px;margin:18px 0 8px;color:var(--oro-texto,#7a5c00);text-transform:uppercase;letter-spacing:.4px"><?= e($g['nombre']) ?></h3>
    <ul class="ntf-lista">
      <?php foreach ($g['items'] as $i): ?>
        <li>
          <a class="ntf-item" href="<?= url((string) $i['enlace']) ?>"><span class="badge"><?= e((string) ($i['tipo'] ?? '')) ?></span> <?= e((string) $i['texto']) ?><?= !empty($i['folio']) ? ' <small class="texto-secundario">· ' . e((string) $i['folio']) . '</small>' : '' ?></a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endforeach; ?>
</section>
<?php elseif ($abierta === null): ?>
<p class="texto-secundario" style="margin:0 0 12px">No tienes pendientes por hacer en ningún módulo.</p>
<?php endif; ?>
<div class="ntf">
  <section class="tarjeta">
    <?php if ($abierta): ?>
      <h2 style="margin-top:0"><?= e($abierta['titulo']) ?></h2>
      <p class="texto-secundario"><?= e(fecha_corta((string) $abierta['creado_en'])) ?></p>
      <div style="line-height:1.55"><?= texto_enlazado((string) $abierta['cuerpo']) ?></div>
      <?php if ($abierta['enlace']): ?><p style="margin-top:14px"><a class="btn btn-primario" href="<?= e(preg_match('#^(https?://|/)#i', (string) $abierta['enlace']) ? (string) $abierta['enlace'] : url((string) $abierta['enlace'])) ?>">Ir</a></p><?php endif; ?>
    <?php elseif (!$lista): ?>
      <div class="ux-empty">No tienes notificaciones.</div>
    <?php else: ?>
      <p class="texto-secundario">Todos los avisos de la plataforma llegan aquí; el correo solo te alerta. Elige una notificación para leerla.</p>
    <?php endif; ?>
  </section>
  <aside class="tarjeta" style="padding:0">
    <div style="display:flex;justify-content:space-between;align-items:center;padding:12px 12px 8px;gap:8px;flex-wrap:wrap">
      <h2 style="font-size:16px;margin:0">Bandeja</h2>
      <?php if (array_filter($lista, static fn(array $n): bool => $n['leida_en'] === null)): ?>
        <form method="post" action="<?= url('notificaciones/leidas') ?>"><input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>"><button class="btn btn-mini" type="submit">Marcar todo como leído</button></form>
      <?php endif; ?>
    </div>
    <?php foreach ($porFecha as $cuando => $grupo): ?>
    <h3 class="ntf-fecha"><?= e($cuando) ?></h3>
    <ul class="ntf-lista ntf-bandeja">
      <?php foreach ($grupo as $n): [$categoria, $iconoCat] = $categorias[(string) $n['origen']] ?? [ucfirst(str_replace(['_', '-'], ' ', (string) $n['origen'])), 'alerta']; ?>
      <li><a class="ntf-item <?= $n['leida_en'] === null ? 'nueva' : '' ?> <?= $abierta && (int) $abierta['id'] === (int) $n['id'] ? 'sel' : '' ?>" href="<?= url('notificaciones/' . (int) $n['id']) ?>">
        <?php if ($categoria !== ''): ?><span class="ntf-cat"><?= icono($iconoCat, 16) ?><?= e($categoria) ?></span><?php endif; ?>
        <strong><?= e($n['titulo']) ?></strong><time><?= e(fecha_corta((string) $n['creado_en'])) ?><?php if ($n['leida_en'] === null): ?> · <span class="ntf-sinleer">Sin leer</span><?php endif; ?></time></a></li>
      <?php endforeach; ?>
    </ul>
    <?php endforeach; ?>
  </aside>
</div>
