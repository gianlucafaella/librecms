// Negozio: ordinamento applicato appena cambia, variante scelta con prezzo e disponibilità, totali della cassa
// ricalcolati al cambio di paese o spedizione. Senza JS restano i pulsanti «Applica» e «Aggiorna i totali».
(function () {
  'use strict';
  document.querySelectorAll('select[data-autosubmit]').forEach(function (s) {
    var btn = s.form.querySelector('[data-autosubmit-button]');
    if (btn) btn.hidden = true;
    s.addEventListener('change', function () { s.form.submit(); });
  });

  var data = document.querySelector('script[data-variants]');
  var form = document.querySelector('[data-add-to-cart]');
  if (data && form) {
    var variants = JSON.parse(data.textContent);
    var selects = Array.prototype.slice.call(form.querySelectorAll('select[data-attr]'));
    var status = form.querySelector('[data-variant-status]');
    var button = form.querySelector('button');
    var qty = form.querySelector('input[name="qty"]');
    var update = function () {
      var chosen = {};
      var complete = selects.every(function (s) { chosen[s.getAttribute('data-attr')] = s.value; return s.value !== ''; });
      var match = complete ? variants.filter(function (v) {
        return Object.keys(chosen).every(function (k) { return v.a[k] === chosen[k]; });
      })[0] : null;
      status.textContent = !complete ? '' : (match ? match.text : 'Combinazione non disponibile');
      button.disabled = complete && (!match || !match.ok);
      if (match) {
        qty.max = match.max;
        if (+qty.value > match.max) qty.value = Math.max(1, match.max);
      }
    };
    selects.forEach(function (s) { s.addEventListener('change', update); });
  }

  var checkout = document.querySelector('[data-checkout]');
  if (checkout) {
    var recalc = checkout.querySelector('[data-update]');
    checkout.querySelectorAll('[data-recalc]').forEach(function (el) {
      el.addEventListener('change', function () { recalc.click(); });
    });
    var toggle = checkout.querySelector('[data-toggle]');
    if (toggle) {
      var box = document.getElementById(toggle.getAttribute('data-toggle'));
      box.hidden = !toggle.checked;
    }
  }
})();
