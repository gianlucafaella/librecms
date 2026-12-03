/* Miglioramenti progressivi: il sito funziona completamente senza JavaScript. */
(function () {
  var d = document.documentElement;

  // Tema chiaro/scuro
  var btn = document.querySelector('[data-theme-toggle]');
  if (btn) {
    btn.hidden = false;
    btn.addEventListener('click', function () {
      var next = d.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
      d.setAttribute('data-theme', next);
      try { localStorage.setItem('gf-theme', next); } catch (e) {}
    });
  }

  // Header con bordo dopo lo scroll
  var header = document.querySelector('.site-header');
  var onScroll = function () { header && header.classList.toggle('is-scrolled', window.scrollY > 8); };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  // Comparsa degli elementi allo scroll
  var items = document.querySelectorAll('.reveal');
  if (!('IntersectionObserver' in window)) {
    items.forEach(function (el) { el.classList.add('is-visible'); });
    return;
  }
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (en) {
      if (en.isIntersecting) { en.target.classList.add('is-visible'); io.unobserve(en.target); }
    });
  }, { rootMargin: '0px 0px -8% 0px', threshold: 0.05 });
  items.forEach(function (el, i) {
    el.style.transitionDelay = (i % 4) * 70 + 'ms';
    io.observe(el);
  });

  // Modulo embeds: il lettore esterno si carica solo dopo il clic (nessuna richiesta a terzi prima del consenso)
  document.querySelectorAll('figure[data-embed-src]').forEach(function (fig) {
    var btn = fig.querySelector('.embed-load');
    if (!btn) return;
    btn.addEventListener('click', function () {
      var f = document.createElement('iframe');
      f.src = fig.getAttribute('data-embed-src');
      f.title = fig.getAttribute('data-embed-title') || '';
      f.setAttribute('allow', 'autoplay; encrypted-media; fullscreen; picture-in-picture');
      f.setAttribute('allowfullscreen', '');
      f.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
      f.loading = 'lazy';
      fig.replaceChildren(f);
      fig.classList.add('is-loaded');
    });
  });

  // Modulo copyprotect: deterrente sul testo degli articoli (selezione, copia, menu contestuale, trascinamento).
  // Non è una protezione reale (il testo resta nel codice della pagina): per citare c'è il PDF.
  document.querySelectorAll('[data-protect]').forEach(function (el) {
    var note = null;
    function warn(e) {
      e.preventDefault();
      if (!note) {
        note = document.createElement('p');
        note.className = 'protect-note';
        note.setAttribute('role', 'status');
        note.textContent = 'Il testo è protetto. Per citarlo scarica il PDF o usa il link della pagina, indicando autore e fonte.';
        el.after(note);
      }
      note.classList.add('is-visible');
      clearTimeout(note._t);
      note._t = setTimeout(function () { note.classList.remove('is-visible'); }, 4000);
    }
    ['copy', 'cut', 'contextmenu', 'dragstart', 'selectstart'].forEach(function (ev) { el.addEventListener(ev, warn); });
  });

  // Chiude il menu mobile quando si sceglie una voce
  document.querySelectorAll('.nav-list a').forEach(function (a) {
    a.addEventListener('click', function () { var t = document.querySelector('.nav-toggle'); if (t) t.open = false; });
  });
})();
