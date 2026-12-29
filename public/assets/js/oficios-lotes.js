/* Renglones de lote en «Emitir oficio» y «Firmar en lote»: al pulsar cualquier parte del renglón se abren o cierran sus oficios. */
(function () {
  'use strict';
  function boton(cab) { return cab.querySelector('.lote-abrir'); }
  function abrir(cab, si) {
    document.getElementById(cab.getAttribute('data-lote')).hidden = !si;
    boton(cab).setAttribute('aria-expanded', si ? 'true' : 'false');
  }
  document.querySelectorAll('tr[data-lote]').forEach(function (cab) {
    cab.addEventListener('click', function (ev) {
      if (ev.target.closest('input, label') || (ev.target.closest('td') || {}).cellIndex === 0 && cab.querySelector('td input')) return;
      ev.preventDefault();
      abrir(cab, boton(cab).getAttribute('aria-expanded') !== 'true');
    });
  });
  window.OficiosLotes = { abrir: abrir };
})();
