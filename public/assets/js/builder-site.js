// Pagine del builder: slider (frecce, tastiera, scorrimento automatico) e linguette accessibili.
// Senza JS lo slider resta scorrevole con il dito e le linguette mostrano tutti i pannelli.
(function () {
  'use strict';
  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  document.querySelectorAll('[data-slider]').forEach(function (s) {
    var track = s.querySelector('.b-slides');
    var count = track.children.length;
    function index() { return Math.round(track.scrollLeft / track.clientWidth); }
    function go(i) { track.scrollTo({ left: ((i + count) % count) * track.clientWidth, behavior: reduce ? 'auto' : 'smooth' }); }
    var prev = s.querySelector('.b-prev'), next = s.querySelector('.b-next');
    if (prev) prev.addEventListener('click', function () { go(index() - 1); });
    if (next) next.addEventListener('click', function () { go(index() + 1); });
    s.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft') go(index() - 1);
      if (e.key === 'ArrowRight') go(index() + 1);
    });
    if (s.hasAttribute('data-autoplay') && !reduce && count > 1) {
      var paused = false;
      ['mouseenter', 'focusin', 'touchstart'].forEach(function (ev) { s.addEventListener(ev, function () { paused = true; }, { passive: true }); });
      ['mouseleave', 'focusout'].forEach(function (ev) { s.addEventListener(ev, function () { paused = false; }); });
      setInterval(function () { if (!paused && !document.hidden) go(index() + 1); }, 6000);
    }
  });

  document.querySelectorAll('[data-tabs]').forEach(function (t) {
    var tabs = Array.prototype.slice.call(t.querySelectorAll('[role="tab"]'));
    var panels = Array.prototype.slice.call(t.querySelectorAll('[role="tabpanel"]'));
    function select(i, focus) {
      tabs.forEach(function (b, j) {
        b.setAttribute('aria-selected', String(i === j));
        b.tabIndex = i === j ? 0 : -1;
        panels[j].hidden = i !== j;
      });
      if (focus) tabs[i].focus();
    }
    tabs.forEach(function (b, i) {
      b.addEventListener('click', function () { select(i, false); });
      b.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowRight') select((i + 1) % tabs.length, true);
        if (e.key === 'ArrowLeft') select((i - 1 + tabs.length) % tabs.length, true);
      });
    });
    t.classList.add('is-ready');
    select(0, false);
  });
})();
