<?php /* Visor de imágenes, cámara y estilos que comparten la ficha del caso y las pantallas de la persona. */ ?>
<dialog class="visor" data-visor aria-label="Imagen del expediente">
  <img alt="">
  <p>
    <a class="btn btn-primario" data-visor-descarga download>Descargar</a>
    <button class="btn" type="button" data-visor-cerrar>Cerrar</button>
  </p>
</dialog>

<style>
.expediente{display:flex;flex-direction:column;gap:18px;max-width:860px}
.expediente details>summary{cursor:pointer;min-height:44px;display:flex;align-items:center}
.adjuntos{list-style:none;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:14px}
.adjuntos li{display:flex;flex-direction:column;gap:4px;overflow-wrap:anywhere}
.miniatura img{width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:8px;display:block}
.adjunto-nombre{min-height:44px;display:flex;align-items:center}
[data-persona-campo]{display:flex;flex-direction:column;gap:6px}
.avance{border-top:1px solid #d8d8d0;padding-top:10px;margin-top:10px}
.adjuntar{display:flex;flex-direction:column;gap:14px}
.fotos-pendientes{list-style:none;padding:0;display:flex;flex-wrap:wrap;gap:10px}
.fotos-pendientes li{display:flex;flex-direction:column;gap:4px;align-items:center}
.fotos-pendientes canvas{border-radius:8px}
.visor{border:0;border-radius:12px;padding:12px;max-width:96vw;max-height:94vh}
.visor img{max-width:100%;max-height:75vh;display:block;margin:auto}
.visor::backdrop{background:rgba(0,0,0,.75)}
</style>

<script>
(function () {
  const visor = document.querySelector('[data-visor]');
  document.querySelectorAll('[data-ver]').forEach(a => a.addEventListener('click', e => {
    if (!visor.showModal) return;
    e.preventDefault();
    visor.querySelector('img').src = a.href;
    visor.querySelector('[data-visor-descarga]').href = a.dataset.descarga;
    visor.showModal();
  }));
  visor.querySelector('[data-visor-cerrar]').addEventListener('click', () => visor.close());

  // Un nombre o correo escrito y no elegido tampoco se pierde al guardar.
  document.querySelectorAll('[data-persona-campo] [data-selector-personas]').forEach(caja => {
    caja.closest('form').addEventListener('submit', () => {
      const q = caja.querySelector('.sp-q'), texto = q ? q.value.trim() : '';
      const correo = caja.dataset.libre === 'correo';
      if (!texto || (correo && !texto.includes('@'))) return;
      SelectorPersonas.agregar(caja, correo ? {nombre: texto, email: texto} : {nombre: texto});
      q.value = '';
    });
  });

  // Cámara: cada foto va en su propio campo; se reduce en el teléfono (y así sale sin los metadatos de ubicación).
  document.querySelectorAll('[data-adjuntar]').forEach(caja => {
    const form = caja.closest('form'), lista = caja.querySelector('[data-fotos]'), estado = caja.querySelector('[data-estado]');
    let pendientes = 0;
    form.addEventListener('submit', e => { if (pendientes) { e.preventDefault(); estado.textContent = 'Espera a que termine de prepararse la foto.'; } });
    caja.querySelector('[data-camara]').addEventListener('click', () => {
      const campo = document.createElement('input');
      campo.type = 'file'; campo.name = 'fotos[]'; campo.accept = 'image/*'; campo.setAttribute('capture', 'environment'); campo.hidden = true;
      caja.appendChild(campo);
      campo.addEventListener('change', async () => {
        const original = campo.files[0];
        if (!original) { campo.remove(); return; }
        pendientes++; estado.textContent = 'Preparando la foto…';
        const li = document.createElement('li'), vista = document.createElement('canvas'), quitar = document.createElement('button');
        quitar.type = 'button'; quitar.className = 'btn'; quitar.textContent = 'Quitar';
        quitar.addEventListener('click', () => { campo.remove(); li.remove(); });
        try {
          const imagen = await createImageBitmap(original, {imageOrientation: 'from-image'});
          const escala = Math.min(1, 2000 / Math.max(imagen.width, imagen.height));
          const lienzo = document.createElement('canvas');
          lienzo.width = Math.round(imagen.width * escala); lienzo.height = Math.round(imagen.height * escala);
          lienzo.getContext('2d').drawImage(imagen, 0, 0, lienzo.width, lienzo.height);
          const blob = await new Promise(ok => lienzo.toBlob(ok, 'image/jpeg', 0.85));
          const datos = new DataTransfer();
          const marca = new Date().toISOString().replace(/\D/g, '').slice(0, 14);
          datos.items.add(new File([blob], 'foto-' + marca + '.jpg', {type: 'image/jpeg'}));
          campo.files = datos.files;
          vista.height = 90; vista.width = Math.round(90 * lienzo.width / lienzo.height);
          vista.getContext('2d').drawImage(lienzo, 0, 0, vista.width, vista.height);
          li.append(vista, quitar);
        } catch (x) {
          li.append(document.createTextNode(original.name), quitar);   // sin reducir: se sube tal cual
        }
        lista.appendChild(li);
        pendientes--; estado.textContent = 'Foto lista. Se anexa al guardar.';
      });
      campo.click();
    });
  });
})();
</script>
