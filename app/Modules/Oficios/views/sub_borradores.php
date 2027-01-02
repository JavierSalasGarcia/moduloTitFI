<?php
/** Borradores compartidos: lista a un lado y hoja editable al otro (docs/OFICIOS.md, «Borradores»). Variables: BorradoresController::index. */
use App\Core\Auth;
use App\Modules\Oficios\Services\Lote;
use App\Modules\Oficios\Services\OficiosSub;
use App\Modules\Oficios\Services\Plantillas;
$enlace = static fn(array $x = []): string => url('oficios/subdireccion/borradores?' . http_build_query(array_filter($x + ['estado' => $estado === 'borrador' ? '' : $estado, 'q' => $q, 'acta' => $acta, 'ver' => $soloNuevos ? 'cambios' : ''], static fn($v): bool => $v !== '' && $v !== null)));
$cuando = static function (string $f): string {
    $t = strtotime($f);
    return date('Y-m-d', $t) === date('Y-m-d') ? 'hoy a las ' . date('H:i', $t) : date('d/m/Y H:i', $t);
};
$tipos3 = ['oficio' => 'Oficio', 'comision' => 'Comisión', 'constancia' => 'Constancia'];
$img = static fn(string $n): string => 'data:image/png;base64,' . base64_encode((string) file_get_contents(dirname(__DIR__, 2) . '/Mcp/lienzo/' . $n . '.png'));
$js = static fn(string $f): string => url('assets/js/' . $f . '?v=' . (string) filemtime(dirname(__DIR__, 4) . '/public/assets/js/' . $f));
$id = $o ? (int) $o['id'] : 0;
$csrf = '<input type="hidden" name="_csrf" value="' . e(Auth::csrfToken()) . '">';
?>
<style>
  .bd{display:grid;grid-template-columns:minmax(260px,330px) minmax(0,1fr);gap:16px;align-items:start}
  .bd-lista{position:sticky;top:72px;max-height:calc(100vh - 84px);display:flex;flex-direction:column;background:#fff;border:1px solid var(--gris-100,#e5e7eb);border-radius:10px;overflow:hidden}
  .bd-cab{padding:12px;border-bottom:1px solid var(--gris-100,#e5e7eb);display:grid;gap:8px}
  .bd-cab input,.bd-cab select{width:100%}
  .bd-tabs{display:flex;flex-wrap:wrap;gap:6px}
  .bd-items{overflow:auto;list-style:none;margin:0;padding:0}
  .bd-items a{display:block;padding:10px 12px;border-bottom:1px solid var(--gris-100,#e5e7eb);border-left:4px solid transparent;color:inherit;text-decoration:none}
  .bd-items a:hover{background:#f6f9f6}
  .bd-items a[aria-current]{background:#eef4ef;border-left-color:#2c5234}
  .bd-items strong{display:block;line-height:1.3}
  .bd-items small{display:block;color:#52635a}
  .bd-cambio{display:inline-block;background:#fff4d6;color:#6b4e00;border-radius:6px;padding:1px 7px;font-size:12.5px;font-weight:600;margin-top:3px}
  .bd-barra{position:sticky;top:68px;z-index:6;display:flex;flex-wrap:wrap;gap:8px;align-items:center;background:#fff;border:1px solid var(--gris-100,#e5e7eb);border-radius:10px;padding:8px 12px;margin-bottom:10px}
  .bd-barra .btn{min-height:40px}
  .bd-estado{margin-left:auto;font-size:14px;color:#52635a}
  .bd-estado.mal{color:#b91c1c;font-weight:600}
  .bd-aviso{border:1px solid #e6d28a;background:#fff8df;color:#5f4a07;border-radius:10px;padding:10px 14px;margin:0 0 10px}
  .bd-aviso summary{cursor:pointer;font-weight:600}
  .bd-aviso .acc{display:flex;gap:8px;flex-wrap:wrap;margin-top:8px}
  .dif{background:#fff;color:#191919;border-radius:8px;padding:4px 14px 10px;margin-top:8px;max-height:46vh;overflow:auto}
  .dif h4{margin:10px 0 2px;font-size:14px}.dif p{margin:0 0 4px}
  .dif ins{background:#d9f2df;color:#14532d;text-decoration:none;border-bottom:2px solid #15803d}.dif del{background:#fde2e2;color:#7f1d1d}
  .dif .ver-nota{color:#6b7280;font-size:13px}
  .bd-datos{display:flex;flex-wrap:wrap;gap:8px 14px;margin-bottom:10px;align-items:end}
  .bd-datos label{font-size:14px;font-weight:600;display:grid;gap:2px;flex:1 1 200px}.bd-datos label.ancho{flex-basis:340px}
  .bd-datos label.casilla{display:flex;gap:8px;align-items:center;font-weight:400;flex:1 1 300px;min-height:40px}
  .bd-hoja{position:relative;max-width:816px;min-height:900px;margin:0 auto;background:#fff;color:#191919;box-shadow:0 1px 3px rgba(0,0,0,.18),0 8px 24px rgba(0,0,0,.08);padding:36px 11.6% 110px;font-family:'DM Sans',Arial,sans-serif;font-size:14.6px;line-height:1.32}
  .bd-hoja p{margin:0 0 1px}
  .bd-hoja .escudo{display:block;width:270px;max-width:60%;margin:0 auto 26px}.bd-hoja .pie{position:absolute;left:7.2%;bottom:22px;width:400px;max-width:70%}
  .bd-hoja input[type=text],.bd-hoja input[type=email],.bd-hoja textarea,.bd-hoja .of-lienzo{width:calc(100% + 10px);margin:0 -5px;padding:1px 4px!important;min-height:0!important;height:auto;border:1px dashed #c9d5cc;border-radius:4px!important;background:transparent;color:#191919;font:inherit;line-height:1.32;box-shadow:none}
  .bd-hoja textarea{resize:none;overflow:hidden;display:block}
  .bd-hoja input:focus,.bd-hoja textarea:focus,.bd-hoja .of-lienzo:focus{border:1px solid #2c5234;background:#f8fbf8;outline:none}
  .bd-hoja .der{text-align:right}.bd-hoja .cen{text-align:center}
  .bd-asunto{margin:0 0 16px 46%;display:flex;gap:6px;font-weight:700}.bd-asunto textarea{font-weight:700;margin:0;flex:1;min-width:0}
  .bd-hoja #dest-nombre{font-weight:700;text-transform:uppercase}
  .bd-hoja .of-lienzo{min-height:220px!important;margin:12px -5px;text-align:justify}
  .bd-hoja .of-lienzo:empty:before{content:attr(data-vacio);color:#6b786f}
  .bd-hoja .of-lienzo table{border-collapse:collapse;width:100%;margin:6px 0;font-size:13.3px;text-align:left}
  .bd-hoja .of-lienzo td,.bd-hoja .of-lienzo th{border:1px solid #787878;padding:3px 6px;vertical-align:top;min-width:24px;height:1.9em}
  .bd-firmas{display:flex;gap:20px;justify-content:center;margin-top:60px;font-weight:700;text-align:center}.bd-firmas>div{flex:0 1 300px}
  .bd-copias{margin-top:20px;font-size:13px}
  .ccp-fila input{width:100%}
  .ccp-fila{display:grid;grid-template-columns:1fr 1fr auto;gap:12px;align-items:start;margin:0 0 4px}
  .dest-pos{position:relative}
  .dest-lista{position:absolute;z-index:20;left:0;right:0;top:100%;background:#fff;border:1px solid #b9c5bc;border-radius:8px;box-shadow:0 8px 20px rgba(0,0,0,.15);max-height:260px;overflow:auto}
  .dest-op{display:block;width:100%;text-align:left;border:0;background:none;padding:10px 12px;cursor:pointer;font-size:14px}.dest-op:hover,.dest-op:focus{background:#eef4ef}.dest-op small{display:block;color:#5b6b60}
  .bd-hoja .dest-aviso{background:#fff8df;border:1px solid #e6d28a;border-radius:6px;padding:4px 8px;font-size:13px;margin:4px 0}
  .bd-tabla{display:inline-flex;gap:4px;flex-wrap:wrap}.bd-tabla[hidden]{display:none}
  .bd-cambios{background:#fff;border:1px solid var(--gris-100,#e5e7eb);border-radius:10px;padding:12px 14px;margin:0 0 10px}
  .bd-vers{display:flex;gap:6px;flex-wrap:wrap;max-height:130px;overflow:auto}
  .bd-volver{display:none}
  @media (max-width:1050px){.bd{grid-template-columns:minmax(0,1fr)}.bd-lista{position:static;max-height:none}.bd-items{max-height:none}.bd.con-oficio .bd-lista{display:none}.bd-volver{display:inline-flex}.bd-hoja{padding-left:6%;padding-right:6%}.bd-asunto{margin-left:10%}.ccp-fila{grid-template-columns:1fr}}
</style>
<p style="margin:0 0 10px;display:flex;gap:8px;flex-wrap:wrap;justify-content:space-between;align-items:center"><a href="<?= e(url('oficios/subdireccion')) ?>">← Oficios</a><a class="btn" href="<?= e(url('oficios/subdireccion/nuevo')) ?>">+ Emitir oficio</a></p>
<div class="bd<?= $o ? ' con-oficio' : '' ?>" id="bd" data-huella="<?= e($huella) ?>" data-estado="<?= e(url('oficios/subdireccion/borradores/estado')) ?>"<?php if ($o): ?> data-id="<?= $id ?>" data-token="<?= e($token) ?>" data-base="<?= e(url('oficios/subdireccion/' . $id)) ?>" data-csrf="<?= e(Auth::csrfToken()) ?>"<?= $editable ? ' data-editable="1"' : '' ?><?php endif; ?>>
  <aside class="bd-lista" id="bd-lista" aria-label="Lista de oficios">
    <div class="bd-cab">
      <nav class="bd-tabs" aria-label="Estado">
        <?php foreach (['borrador' => 'Borradores', 'en_firma' => 'En firma', 'firmado' => 'Firmados', 'cancelado' => 'Cancelados'] as $k => $t): if ($k === 'cancelado' && empty($conteos[$k])) continue; ?><a class="chip<?= $estado === $k ? ' estado-en_atencion' : '' ?>"<?= $estado === $k ? ' aria-current="true"' : '' ?> href="<?= e($enlace(['estado' => $k, 'ver' => ''])) ?>"><?= e($t) ?> <strong><?= (int) ($conteos[$k] ?? 0) ?></strong></a><?php endforeach; ?>
      </nav>
      <form method="get" action="<?= e(url('oficios/subdireccion/borradores')) ?>" role="search" style="display:grid;gap:8px">
        <input type="hidden" name="estado" value="<?= e($estado) ?>">
        <input type="search" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Número, persona o texto" aria-label="Buscar oficios">
        <?php if ($actas): ?><select name="acta" aria-label="Acta o sesión" onchange="this.form.submit()"><option value="">Todas las actas</option><?php foreach ($actas as $a): ?><option<?= $a === $acta ? ' selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select><?php endif; ?>
      </form>
      <?php if ($nuevos || $soloNuevos): ?><a href="<?= e($enlace(['ver' => $soloNuevos ? '' : 'cambios'])) ?>"><?= $soloNuevos ? 'Ver todos' : 'Ver solo los que cambió otra persona (' . $nuevos . ')' ?></a><?php endif; ?>
    </div>
    <?php if (!$filas): ?><p class="texto-suave" style="margin:0;padding:14px"><?= $q !== '' || $acta !== '' ? 'Nada coincide aquí. Revisa los números de las otras pestañas.' : 'No hay oficios en este estado.' ?></p><?php endif; ?>
    <ul class="bd-items">
      <?php foreach ($filas as $f): $dest = json_decode((string) $f['destinatarios'], true) ?: []; $n = $novedades[(int) $f['id']] ?? null; ?>
        <li><a href="<?= e($enlace(['id' => (int) $f['id']])) ?>"<?= (int) $f['id'] === $id ? ' aria-current="page"' : '' ?>>
          <small><?= e(implode(' · ', array_filter([$f['numero_texto'] ?: ($tipos3[$f['tipo']] ?? 'Oficio') . ' sin número', $f['caso'], $f['lote'] ? 'Lote ' . $f['lote'] : '', $acta === '' ? $f['acta'] : '']))) ?></small>
          <strong><?= e((string) ($dest[0]['nombre'] ?? 'Sin destinatario')) ?></strong>
          <span><?= e($f['asunto']) ?></span>
          <small><?= $n ? e('Lo cambió ' . ($n['nombre'] ?: 'otra persona') . ' ' . $cuando($n['en'])) : e('Lo creó ' . $f['autor'] . ' ' . $cuando((string) $f['creado_en'])) ?></small>
          <?php if (!empty($n['nuevo'])): ?><span class="bd-cambio">Cambió desde que lo viste</span><?php endif; ?>
          <?php if ($f['estado'] === 'borrador' && $f['observacion']): ?><span class="bd-cambio">Hay que corregirlo</span><?php endif; ?>
        </a></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($paginas > 1): ?><div style="display:flex;gap:10px;align-items:center;padding:10px 12px"><?php if ($pagina > 1): ?><a href="<?= e($enlace(['pagina' => $pagina - 1])) ?>">Anterior</a><?php endif; ?><span><?= $pagina ?> de <?= $paginas ?></span><?php if ($pagina < $paginas): ?><a href="<?= e($enlace(['pagina' => $pagina + 1])) ?>">Siguiente</a><?php endif; ?></div><?php endif; ?>
  </aside>

  <section id="bd-oficio" style="min-width:0">
  <?php if (!$o): ?>
    <div class="card"><h2 style="margin:0 0 6px;font-size:20px"><?= (int) ($conteos['borrador'] ?? 0) ?> borradores por revisar</h2><p class="texto-suave" style="margin:0">Elige uno de la lista para leerlo y corregirlo en la hoja. Se guarda solo, y quienes trabajan en los oficios de tu área ven qué cambió.</p></div>
  <?php else: ?>
    <div class="bd-barra">
      <a class="btn bd-volver" href="<?= e($enlace()) ?>">← Lista</a>
      <?php if ($lugar): ?><a class="btn" <?= $antes ? 'href="' . e($enlace(['id' => $antes])) . '"' : 'aria-disabled="true" style="opacity:.45"' ?> aria-label="Oficio anterior">‹</a><span><?= $lugar ?> de <?= $total ?></span><a class="btn" <?= $despues ? 'href="' . e($enlace(['id' => $despues])) . '"' : 'aria-disabled="true" style="opacity:.45"' ?> aria-label="Oficio siguiente">›</a><?php endif; ?>
      <span class="chip"><?= e(OficiosSub::ESTADOS[$o['estado']]) ?></span>
      <?php if ($editable): ?>
        <button type="button" class="btn" data-cmd="bold" title="Negritas (Ctrl+B)" aria-label="Negritas"><b>N</b></button><button type="button" class="btn" data-cmd="italic" title="Cursivas (Ctrl+I)" aria-label="Cursivas"><i>C</i></button>
        <span class="bd-tabla" id="bd-tabla" role="group" aria-label="Tabla" hidden><button type="button" class="btn" data-tabla="fila">+ Fila</button><button type="button" class="btn" data-tabla="quitar-fila">− Fila</button><button type="button" class="btn" data-tabla="columna">+ Columna</button><button type="button" class="btn" data-tabla="quitar-columna">− Columna</button></span>
      <?php endif; ?>
      <?php if ($redacta): ?><button type="button" class="btn" id="bd-cambios-abrir" aria-expanded="false">Cambios</button><?php endif; ?>
      <a class="btn" id="bd-pdf" href="<?= e(url('oficios/subdireccion/' . $id . '/pdf')) ?>" target="_blank" rel="noopener">Ver PDF</a>
      <a class="btn" href="<?= e(url('oficios/subdireccion/' . $id)) ?>">Detalle</a>
      <?php if ($redacta && $o['estado'] === 'borrador'): ?>
        <form method="post" id="bd-enviar" action="<?= e(url('oficios/subdireccion/' . $id . '/enviar')) ?>"><?= $csrf ?><input type="hidden" name="volver" value="borradores"><button class="btn btn-primario" type="submit">Enviar a firma</button></form>
      <?php endif; ?>
      <?php if ($editable): ?><span class="bd-estado" id="bd-estado" role="status" aria-live="polite">Guardado</span><?php endif; ?>
    </div>
    <p id="bd-presentes" class="texto-suave" role="status" style="margin:0 0 8px" hidden></p>
    <div id="bd-conflicto" class="bd-aviso" role="alert" hidden></div>
    <?php if ($o['observacion'] && $o['estado'] === 'borrador'): ?><p class="bd-aviso"><strong>Hay que corregir:</strong> <?= e($o['observacion']) ?></p><?php endif; ?>
    <?php if ($desde !== ''): ?><details class="bd-aviso" open><summary><?= e($ultimo['nombre'] ?: 'Otra persona') ?> lo cambió <?= e($cuando($ultimo['en'])) ?>. Esto es lo nuevo desde que lo viste</summary><div class="dif"><?= $desde ?></div></details><?php endif; ?>
    <div class="bd-cambios" id="bd-cambios" hidden><h3 style="margin:0 0 6px;font-size:16px">Cambios de este oficio</h3><div class="bd-vers" id="bd-vers"></div><div class="dif" id="bd-dif" style="padding-left:0"></div><button type="button" class="btn" id="bd-recuperar" hidden>Volver a esta versión</button></div>

    <?php if ($editable): ?>
    <form id="form-oficio" method="post" action="<?= e(url('oficios/subdireccion/' . $id . '/borrador')) ?>" data-url-personas="<?= e(url('oficios/subdireccion/personas')) ?>" data-url-sugerencia="<?= e(url('oficios/subdireccion/destinatarios/sugerencia/')) ?>">
      <input type="hidden" name="cuerpo_html" id="cuerpo_html">
      <?php if ($firmas || $esLibre): ?>
      <div class="bd-datos card">
        <?php if ($firmas): ?>
          <label>Tipo de documento<select name="tipo" data-sin-filtro><?php foreach ($tipos as $k => $t): ?><option value="<?= e($k) ?>"<?= $c['tipo'] === $k ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></label>
          <label class="ancho">Quién firma<select name="firmas" data-sin-filtro><?php foreach ($firmas as $k => $t): ?><option value="<?= e($k) ?>"<?= $c['modo'] === $k ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></label>
        <?php endif; ?>
        <?php if ($esLibre): ?>
          <label>Fecha del oficio<input type="date" name="fecha_oficio" value="<?= e($c['fecha']) ?>" title="Vacía: la del día en que se envía a firma"></label>
          <label>Acta o sesión<input type="text" name="acta" maxlength="120" value="<?= e($c['acta']) ?>"></label>
          <label>Caso<input type="text" name="caso" maxlength="40" value="<?= e($c['caso']) ?>"></label>
        <?php endif; ?>
        <?php if ($firmas): ?><label class="casilla"><input type="checkbox" name="firma_consejos" value="1"<?= $c['consejos'] ? ' checked' : '' ?>> Firman como Secretario y Presidente de los H. H. Consejos</label><?php endif; ?>
      </div>
      <?php endif; ?>
      <?php if ($esLibre): ?>
      <div class="card" style="margin-bottom:10px">
        <h3 style="margin:0 0 4px;font-size:16px">A quién le llega al firmarse</h3>
        <p class="texto-suave" style="margin:0 0 8px;font-size:14px">No se imprime. Con la última firma, cada persona lo recibe en su buzón de Oficios y por correo, sin ver los correos de las demás. Si la lista está vacía, solo le llega al destinatario.</p>
        <input type="hidden" name="implicados[0][nombre]" value="">
        <div id="imp-filas" data-iniciales="<?= e(json_encode($c['implicados'], JSON_UNESCAPED_UNICODE)) ?>"></div>
        <button type="button" class="btn btn-mini" id="imp-agregar">+ Agregar persona</button> <strong id="imp-aviso" role="status" style="color:#92400e;font-size:14px"></strong>
      </div>
      <?php endif; ?>
      <div class="bd-hoja">
        <img class="escudo" src="<?= $img('escudo') ?>" alt="Universidad Autónoma del Estado de México">
        <p class="der" id="h-fecha"><?= e($hoja['fecha']) ?></p>
        <p class="der"><strong>Oficio No. <span id="h-numero"><?= e($hoja['numero']) ?></span></strong></p>
        <div class="bd-asunto"><label for="asunto">Asunto:</label><textarea id="asunto" name="asunto" rows="1" maxlength="250"><?= e($c['asunto']) ?></textarea></div>
        <div class="dest-pos"><input type="text" id="dest-nombre" name="dest_nombre" maxlength="160" autocomplete="off" value="<?= e($c['nombre']) ?>" placeholder="Nombre del destinatario" aria-label="Nombre del destinatario"><div class="dest-lista" hidden></div></div>
        <textarea id="dest-cargo" name="dest_cargo" rows="1" maxlength="900" placeholder="Cargo y dependencia" aria-label="Cargo del destinatario"><?= e($c['cargo']) ?></textarea>
        <input type="email" id="dest-correo" name="dest_correo" maxlength="190" autocomplete="off" value="<?= e($c['correo']) ?>" placeholder="Correo del destinatario (no se imprime)" aria-label="Correo del destinatario; no se imprime" style="color:#52635a;font-size:13px">
        <p class="dest-aviso" id="dest-aviso" hidden>Sin correo: al firmarse no se enviará solo.</p>
        <p style="margin-top:8px"><strong>P R E S E N T E</strong></p>
        <div id="lienzo" class="of-lienzo" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Texto del oficio" data-vacio="Escribe aquí el oficio. Una tabla se copia de Word o Excel y se pega con Ctrl+V."><?= $c['cuerpo'] ?></div>
        <p class="cen"><strong>A T E N T A M E N T E<br>PATRIA, CIENCIA Y TRABAJO</strong><br><em id="h-lema"><?= e($hoja['lema']) ?></em></p>
        <div class="bd-firmas" id="h-firmas"><?php foreach ($hoja['firmantes'] as $f): ?><div><?= e($f['nombre']) ?><br><small><?= e($f['cargo']) ?></small></div><?php endforeach; ?></div>
        <div class="bd-copias"><p>c.c.p.</p><div id="ccp-filas" data-iniciales="<?= e(json_encode($c['copias'], JSON_UNESCAPED_UNICODE)) ?>"></div><button type="button" class="btn btn-mini" id="ccp-agregar">+ Agregar una copia</button></div>
        <img class="pie" src="<?= $img('pie') ?>" alt="Facultad de Ingeniería">
      </div>
    </form>
    <?php else: ?>
      <?php if ($redacta && $o['estado'] === 'en_firma'): ?>
        <div class="bd-aviso">Está en firma, así que aquí solo se lee. Para corregirlo hay que regresarlo a borrador: conserva su número y se firma otra vez desde la primera persona.
          <form method="post" class="acc" action="<?= e(url('oficios/subdireccion/' . $id . '/a-borrador')) ?>" onsubmit="return confirm('El oficio <?= e((string) $o['numero_texto']) ?> saldrá de «Por firmar» y volverá a borrador. ¿Continuar?')"><?= $csrf ?><button class="btn" type="submit">Regresar a borrador para corregirlo</button></form></div>
      <?php elseif ($redacta && $o['estado'] === 'borrador'): ?><p class="bd-aviso">El justificante de faltas se corrige en <a href="<?= e(url('oficios/subdireccion/' . $id . '/editar')) ?>">su formulario</a>.</p><?php endif; ?>
      <iframe title="Oficio" src="<?= e(url('oficios/subdireccion/' . $id . '/pdf')) ?>" style="width:100%;height:80vh;border:1px solid var(--gris-300,#cbd5e1);border-radius:8px;background:#fff"></iframe>
    <?php endif; ?>
  <?php endif; ?>
  </section>
</div>
<?php if ($o && $editable): ?><script src="<?= e($js('oficios-lienzo.js')) ?>"></script><?php endif; ?>
<script src="<?= e($js('oficios-borradores.js')) ?>"></script>
