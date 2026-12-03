/* Applica il tema salvato prima del rendering (evita il flash). Script esterno: la CSP vieta gli inline. */
(function () {
  var d = document.documentElement;
  d.classList.add('js');
  try {
    var t = localStorage.getItem('gf-theme');
    if (t === 'light' || t === 'dark') d.setAttribute('data-theme', t);
  } catch (e) {}
})();
