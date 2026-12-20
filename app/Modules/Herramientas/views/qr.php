<?php
/** Generador de QR: todo ocurre en el navegador (public/assets/js/herramienta-qr.js). Los campos no llevan `name` ni formulario: no hay nada que enviar. */
/** @var array $misDatos */
$raiz = dirname(__DIR__, 4) . '/public/';
$v = static fn(string $r): string => url($r . '?v=' . (string) filemtime($raiz . $r));
$campo = static function (string $id, string $etiqueta, string $atributos = '', string $ayuda = '', bool $ancho = true): void {
    echo '<label class="qr-campo' . ($ancho ? ' qr-ancho' : '') . '" for="qr-' . $id . '"><span>' . e($etiqueta) . '</span><input id="qr-' . $id . '" autocomplete="off" ' . $atributos . '>'
        . ($ayuda !== '' ? '<small>' . e($ayuda) . '</small>' : '') . '</label>';
};
$area = static function (string $id, string $etiqueta, int $max, string $ejemplo = ''): void {
    echo '<label class="qr-campo qr-ancho" for="qr-' . $id . '"><span>' . e($etiqueta) . '</span><textarea id="qr-' . $id . '" rows="3" maxlength="' . $max . '" autocomplete="off" placeholder="' . e($ejemplo) . '"></textarea></label>';
};
$tel = 'type="tel" inputmode="tel" maxlength="20" placeholder="722 123 4567"';
$ayudaTel = '10 dígitos. Si es de otro país, empieza con + y su clave.';
$tipos = ['url' => 'Enlace', 'wifi' => 'Wi-Fi', 'contacto' => 'Contacto', 'whatsapp' => 'WhatsApp', 'evento' => 'Evento', 'ubicacion' => 'Ubicación', 'correo' => 'Correo', 'telefono' => 'Teléfono', 'sms' => 'SMS', 'texto' => 'Texto'];
?>
<div class="qr-herramienta" id="qr-herramienta" data-mis-datos="<?= e((string) json_encode($misDatos, JSON_UNESCAPED_UNICODE)) ?>" data-escudo="<?= e(url('assets/img/identidad/escudo-fi.png')) ?>">
  <p class="qr-intro">Elige qué quieres compartir, escribe los datos y descarga tu código. Se crea en tu dispositivo: Traza FI no recibe ni guarda lo que escribes ni el QR.</p>

  <div class="qr-columnas">
    <div class="qr-datos">
      <section class="card qr-tarjeta">
        <fieldset class="qr-tipos">
          <legend>1. ¿Qué quieres compartir?</legend>
          <?php foreach ($tipos as $clave => $nombre): ?>
            <label><input type="radio" name="qr-tipo" value="<?= $clave ?>" autocomplete="off"<?= $clave === 'url' ? ' checked' : '' ?>><span><?= e($nombre) ?></span></label>
          <?php endforeach; ?>
        </fieldset>

        <h2 class="qr-paso">2. Escribe los datos</h2>
        <div class="qr-panel" data-panel="url">
          <?php $campo('url', 'Dirección de la página o documento', 'type="text" inputmode="url" autocapitalize="none" spellcheck="false" maxlength="1500" placeholder="https://ejemplo.com"', 'Sirve para páginas, formularios, carpetas de Teams, videos o documentos compartidos.'); ?>
        </div>
        <div class="qr-panel" data-panel="wifi" hidden>
          <?php $campo('wifi-red', 'Nombre de la red', 'type="text" autocapitalize="none" spellcheck="false" maxlength="64"', 'Escríbelo igual que aparece en tu celular, con mayúsculas y espacios.'); ?>
          <label class="qr-campo" for="qr-wifi-tipo"><span>Seguridad</span><select id="qr-wifi-tipo" autocomplete="off"><option value="WPA">WPA, WPA2 o WPA3 (la más común)</option><option value="WEP">WEP (redes antiguas)</option><option value="nopass">Sin contraseña</option></select></label>
          <?php $campo('wifi-clave', 'Contraseña de la red', 'type="text" autocapitalize="none" spellcheck="false" maxlength="64"', 'Quien escanee el código podrá verla.', false); ?>
          <label class="qr-casilla qr-ancho"><input type="checkbox" id="qr-wifi-oculta" autocomplete="off"><span>La red está oculta (no aparece en la lista de redes)</span></label>
        </div>
        <div class="qr-panel" data-panel="contacto" hidden>
          <p class="qr-ancho qr-sin-margen"><button type="button" class="btn" id="qr-mis-datos">Usar mis datos</button></p>
          <?php $campo('c-nombre', 'Nombre completo', 'type="text" maxlength="120"');
            $campo('c-cargo', 'Cargo', 'type="text" maxlength="100"', '', false);
            $campo('c-org', 'Institución o empresa', 'type="text" maxlength="120"', '', false);
            $campo('c-tel', 'Teléfono', $tel, $ayudaTel, false);
            $campo('c-correo', 'Correo', 'type="email" maxlength="150"', '', false);
            $campo('c-web', 'Página web', 'type="text" inputmode="url" autocapitalize="none" maxlength="300"', '', false);
            $campo('c-dir', 'Dirección', 'type="text" maxlength="200"', '', false); ?>
        </div>
        <div class="qr-panel" data-panel="whatsapp" hidden>
          <?php $campo('w-tel', 'Número de WhatsApp', $tel, $ayudaTel); $area('w-texto', 'Mensaje que aparecerá escrito (opcional)', 500, 'Hola, quiero información sobre…'); ?>
        </div>
        <div class="qr-panel" data-panel="evento" hidden>
          <?php $campo('e-titulo', 'Nombre del evento', 'type="text" maxlength="150"');
            $campo('e-inicio', 'Empieza', 'type="datetime-local"', '', false);
            $campo('e-fin', 'Termina (opcional)', 'type="datetime-local"', 'Si lo dejas vacío, durará una hora.', false);
            $campo('e-lugar', 'Lugar (opcional)', 'type="text" maxlength="200"');
            $area('e-notas', 'Notas (opcional)', 400); ?>
        </div>
        <div class="qr-panel" data-panel="ubicacion" hidden>
          <?php $campo('lugar', 'Dirección, coordenadas o enlace de mapas', 'type="text" maxlength="1000" placeholder="Facultad de Ingeniería UAEMéx, Toluca"', 'Coordenadas: latitud y longitud separadas por una coma, por ejemplo 19.4326, -99.1332.'); ?>
        </div>
        <div class="qr-panel" data-panel="correo" hidden>
          <?php $campo('m-para', 'Correo de destino', 'type="email" autocapitalize="none" maxlength="150"'); $campo('m-asunto', 'Asunto (opcional)', 'type="text" maxlength="150"'); $area('m-cuerpo', 'Mensaje (opcional)', 600); ?>
        </div>
        <div class="qr-panel" data-panel="telefono" hidden><?php $campo('t-tel', 'Teléfono', $tel, $ayudaTel); ?></div>
        <div class="qr-panel" data-panel="sms" hidden><?php $campo('s-tel', 'Teléfono', $tel, $ayudaTel); $area('s-texto', 'Mensaje (opcional)', 300); ?></div>
        <div class="qr-panel" data-panel="texto" hidden><?php $area('texto', 'Texto', 2000, 'Escribe el texto que se leerá al escanear'); ?></div>
      </section>

      <details class="card qr-tarjeta qr-diseno">
        <summary>3. Personaliza tu QR (opcional)</summary>
        <div class="qr-panel">
          <label class="qr-campo" for="qr-color"><span>Color del código</span><input type="color" id="qr-color" value="#000000" autocomplete="off"></label>
          <label class="qr-campo" for="qr-fondo"><span>Color del fondo</span><input type="color" id="qr-fondo" value="#ffffff" autocomplete="off"></label>
          <label class="qr-casilla qr-ancho"><input type="checkbox" id="qr-transparente" autocomplete="off"><span>Fondo transparente</span></label>
          <label class="qr-campo" for="qr-forma"><span>Forma</span><select id="qr-forma" autocomplete="off"><option value="cuadros">Cuadros</option><option value="puntos">Puntos</option></select></label>
          <label class="qr-campo" for="qr-margen"><span>Margen</span><select id="qr-margen" autocomplete="off"><option value="4">Normal (recomendado)</option><option value="2">Delgado</option><option value="8">Amplio</option></select></label>
          <label class="qr-campo" for="qr-logo"><span>Imagen al centro</span><select id="qr-logo" autocomplete="off"><option value="">Ninguna</option><option value="fi">Escudo de la Facultad de Ingeniería</option><option value="propia">Elegir una imagen…</option></select></label>
          <label class="qr-campo" for="qr-nivel"><span>Resistencia a daños</span><select id="qr-nivel" autocomplete="off"><option value="L">Baja</option><option value="M" selected>Normal</option><option value="Q">Alta</option><option value="H">Muy alta</option></select><small>Cuanto más alta, mejor se lee si se mancha o se raya, pero tiene más cuadros. Con imagen al centro siempre es muy alta.</small></label>
          <label class="qr-campo qr-ancho" for="qr-archivo" id="qr-archivo-campo" hidden><span>Tu imagen (PNG, JPG o WebP)</span><input type="file" id="qr-archivo" accept="image/png,image/jpeg,image/webp" data-sin-mejora><small>Se usa solo en tu dispositivo; no se sube.</small></label>
          <?php $campo('leyenda', 'Texto debajo del código', 'type="text" maxlength="45" placeholder="Escanéame"'); ?>
        </div>
      </details>
    </div>

    <section class="card qr-tarjeta qr-resultado" aria-labelledby="qr-titulo-resultado">
      <h2 class="qr-paso" id="qr-titulo-resultado">Tu código QR</h2>
      <div class="qr-vista" id="qr-vista" role="img" aria-label="Aún no hay código"><p>Aquí aparecerá tu QR en cuanto escribas los datos.</p></div>
      <p class="qr-estado" id="qr-estado" role="status" aria-live="polite"></p>
      <ul class="qr-avisos" id="qr-avisos" aria-live="polite"></ul>
      <label class="qr-campo" for="qr-tamano"><span>Tamaño de la imagen PNG</span><select id="qr-tamano" autocomplete="off"><option value="512">Pequeña: pantalla o mensajes (512 px)</option><option value="1024" selected>Mediana: documentos (1024 px)</option><option value="2048">Grande: carteles (2048 px)</option><option value="4096">Muy grande: lonas (4096 px)</option></select></label>
      <div class="qr-botones">
        <button type="button" class="btn btn-primario" id="qr-png" disabled>Descargar PNG</button>
        <button type="button" class="btn" id="qr-svg" disabled title="Se puede ampliar sin perder calidad; útil para imprenta y diseño">Descargar SVG</button>
        <button type="button" class="btn" id="qr-copiar" disabled hidden>Copiar imagen</button>
        <button type="button" class="btn" id="qr-compartir" disabled hidden>Compartir</button>
      </div>
      <p class="texto-suave qr-consejo">Pruébalo con tu celular antes de imprimirlo. Al salir de esta página, el código se borra: descárgalo si lo vas a usar.</p>
    </section>
  </div>
</div>
<script src="<?= $v('assets/vendor/qrcode/qrcode.js') ?>"></script>
<script src="<?= $v('assets/js/herramienta-qr.js') ?>"></script>
