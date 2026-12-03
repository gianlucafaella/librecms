/*
 * LibreCMS — player audio con coda di ascolto.
 * - [data-track] contiene i dati della traccia (JSON); [data-play] la riproduce, [data-enqueue] la aggiunge alla coda,
 *   [data-play-all] sostituisce la coda con tutte le tracce del [data-tracklist] che lo contiene.
 * - Coda, posizione e volume restano nel browser (localStorage, nulla va al server).
 * - Con body[data-spa] (configurazione Podcast) i link interni sostituiscono solo <main>: l'audio continua.
 * Senza JavaScript le pagine restano complete (link e <noscript> con l'audio nativo).
 */
(function () {
  'use strict';
  var root = document.querySelector('[data-player]');
  if (!root) return;
  var audio = root.querySelector('[data-audio]');
  var $ = function (s) { return root.querySelector(s); };
  var ui = {
    cover: $('[data-p-cover]'), title: $('[data-p-title]'), by: $('[data-p-by]'), play: $('[data-p-play]'),
    prev: $('[data-p-prev]'), next: $('[data-p-next]'), seek: $('[data-p-seek]'), cur: $('[data-p-cur]'), dur: $('[data-p-dur]'),
    vol: $('[data-p-vol]'), toggle: $('[data-p-queue-toggle]'), queue: $('[data-p-queue]'), list: $('[data-p-list]'),
    count: $('[data-p-count]'), clear: $('[data-p-clear]'), live: $('[data-p-live]')
  };
  // Copertina non più disponibile (es. contenuto eliminato rimasto nella coda salvata): niente immagine rotta.
  ui.cover.addEventListener('error', function () { ui.cover.hidden = true; });
  var KEY = 'eu-player';
  var state = { queue: [], index: -1, time: 0, volume: 1 };
  var seeking = false;
  var loaded = null; // traccia caricata nell'elemento audio

  function save() {
    try { localStorage.setItem(KEY, JSON.stringify({ queue: state.queue, index: state.index, time: audio.currentTime || state.time, volume: audio.volume })); } catch (e) {}
  }
  function load() {
    try {
      var s = JSON.parse(localStorage.getItem(KEY) || 'null');
      if (s && Array.isArray(s.queue)) {
        state.queue = s.queue.filter(valid);
        state.index = Math.min(s.index | 0, state.queue.length - 1);
        state.time = +s.time || 0;
        state.volume = typeof s.volume === 'number' ? Math.max(0, Math.min(1, s.volume)) : 1;
      }
    } catch (e) {}
  }
  // Solo audio del sito o https: dati da localStorage o dalla pagina, mai eseguiti.
  function valid(t) {
    return t && typeof t.src === 'string' && /^(\/media\/|https:\/\/)/.test(t.src) && typeof t.title === 'string';
  }
  function parse(el) {
    try { var t = JSON.parse(el.getAttribute('data-track')); return valid(t) ? t : null; } catch (e) { return null; }
  }
  function fmt(s) {
    if (!isFinite(s) || s < 0) s = 0;
    var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = Math.floor(s % 60);
    return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(x).padStart(2, '0');
  }
  function current() { return state.queue[state.index] || null; }
  function indexOf(t) {
    for (var i = 0; i < state.queue.length; i++) if (state.queue[i].src === t.src && state.queue[i].url === t.url) return i;
    return -1;
  }
  function announce(msg) { ui.live.textContent = ''; setTimeout(function () { ui.live.textContent = msg; }, 30); }

  function show(t) {
    root.hidden = false;
    document.body.classList.add('has-player');
    ui.title.textContent = t.title;
    ui.title.href = t.url || '/';
    ui.by.textContent = t.by || '';
    if (t.cover) { ui.cover.src = t.cover; ui.cover.hidden = false; } else { ui.cover.hidden = true; ui.cover.removeAttribute('src'); }
    if ('mediaSession' in navigator) {
      navigator.mediaSession.metadata = new MediaMetadata({ title: t.title, artist: t.by || '', artwork: t.cover ? [{ src: t.cover, sizes: '512x512' }] : [] });
    }
  }
  function select(i, autoplay, at) {
    var t = state.queue[i];
    if (!t) return;
    state.index = i;
    show(t);
    if (loaded !== t) { // nuova traccia (anche se usa lo stesso file di quella precedente): si riparte da capo
      loaded = t;
      if (audio.getAttribute('src') !== t.src) {
        audio.src = t.src;
        if (at) audio.addEventListener('loadedmetadata', function once() { audio.removeEventListener('loadedmetadata', once); audio.currentTime = at; });
      } else {
        audio.currentTime = at || 0;
      }
    }
    if (autoplay) {
      var p = audio.play();
      if (p && p.catch) p.catch(function () {});
      announce('In riproduzione: ' + t.title);
    }
    render();
    save();
  }
  function playTrack(t) {
    var i = indexOf(t);
    if (i < 0) { state.queue.splice(state.index + 1, 0, t); i = state.index + 1; }
    if (i === state.index && loaded === state.queue[i]) { toggle(); return; }
    select(i, true);
  }
  function enqueue(t) {
    if (indexOf(t) < 0) state.queue.push(t);
    if (state.index < 0) select(0, false); else { render(); save(); }
    announce('Aggiunto alla coda: ' + t.title);
    root.hidden = false;
    document.body.classList.add('has-player');
  }
  function toggle() {
    if (!current()) return;
    if (audio.paused) { var p = audio.play(); if (p && p.catch) p.catch(function () {}); } else audio.pause();
  }
  function step(d) {
    if (d < 0 && audio.currentTime > 3) { audio.currentTime = 0; return; }
    var i = state.index + d;
    if (i >= 0 && i < state.queue.length) select(i, true);
  }

  function render() {
    ui.count.textContent = state.queue.length;
    ui.prev.disabled = state.index <= 0 && audio.currentTime <= 3;
    ui.next.disabled = state.index >= state.queue.length - 1;
    ui.list.replaceChildren.apply(ui.list, state.queue.map(function (t, i) {
      var li = document.createElement('li');
      if (i === state.index) li.className = 'is-current';
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'q-play'; b.textContent = t.title;
      b.setAttribute('aria-label', 'Riproduci ' + t.title + (t.by ? ', ' + t.by : ''));
      b.addEventListener('click', function () { select(i, true); });
      var by = document.createElement('span'); by.className = 'q-by'; by.textContent = t.by || '';
      var x = document.createElement('button');
      x.type = 'button'; x.className = 'q-remove'; x.textContent = '×'; x.setAttribute('aria-label', 'Togli ' + t.title + ' dalla coda');
      x.addEventListener('click', function () { remove(i); });
      li.append(b, by, x);
      return li;
    }));
    var cur = current();
    document.querySelectorAll('[data-track]').forEach(function (el) {
      var t = parse(el);
      var on = !!(cur && t && t.src === cur.src && t.url === cur.url);
      el.classList.toggle('is-current', on);
      el.classList.toggle('is-playing', on && !audio.paused);
    });
  }
  function remove(i) {
    var wasCurrent = i === state.index;
    state.queue.splice(i, 1);
    if (i < state.index) state.index--;
    if (wasCurrent) {
      audio.pause();
      if (state.queue.length) select(Math.min(i, state.queue.length - 1), false);
      else { state.index = -1; loaded = null; audio.removeAttribute('src'); audio.load(); root.hidden = true; document.body.classList.remove('has-player'); }
    }
    render(); save();
  }

  // Comandi del player
  ui.play.addEventListener('click', toggle);
  ui.prev.addEventListener('click', function () { step(-1); });
  ui.next.addEventListener('click', function () { step(1); });
  ui.seek.addEventListener('input', function () { seeking = true; ui.cur.textContent = fmt(ui.seek.value / 1000 * (audio.duration || 0)); });
  ui.seek.addEventListener('change', function () { if (audio.duration) audio.currentTime = ui.seek.value / 1000 * audio.duration; seeking = false; });
  ui.vol.addEventListener('input', function () { audio.volume = ui.vol.value / 100; save(); });
  ui.toggle.addEventListener('click', function () {
    var open = ui.queue.hidden;
    ui.queue.hidden = !open;
    ui.toggle.setAttribute('aria-expanded', String(open));
  });
  ui.clear.addEventListener('click', function () {
    audio.pause(); state.queue = []; state.index = -1; loaded = null; audio.removeAttribute('src'); audio.load();
    root.hidden = true; document.body.classList.remove('has-player'); render(); save();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !ui.queue.hidden) ui.toggle.click(); });

  audio.addEventListener('play', function () { root.classList.add('is-playing'); ui.play.setAttribute('aria-label', 'Pausa'); render(); });
  audio.addEventListener('pause', function () { root.classList.remove('is-playing'); ui.play.setAttribute('aria-label', 'Riproduci'); render(); save(); });
  audio.addEventListener('loadedmetadata', function () { ui.dur.textContent = fmt(audio.duration); });
  var lastSave = 0;
  audio.addEventListener('timeupdate', function () {
    if (!seeking && audio.duration) ui.seek.value = Math.round(audio.currentTime / audio.duration * 1000);
    ui.cur.textContent = fmt(audio.currentTime);
    if (Date.now() - lastSave > 5000) { lastSave = Date.now(); save(); }
  });
  audio.addEventListener('ended', function () {
    if (state.index < state.queue.length - 1) select(state.index + 1, true); else { audio.currentTime = 0; save(); }
  });
  audio.addEventListener('error', function () { if (current()) announce('Audio non disponibile: ' + current().title); });
  window.addEventListener('pagehide', save);

  if ('mediaSession' in navigator) {
    var ms = navigator.mediaSession;
    ms.setActionHandler('play', toggle);
    ms.setActionHandler('pause', toggle);
    ms.setActionHandler('previoustrack', function () { step(-1); });
    ms.setActionHandler('nexttrack', function () { step(1); });
  }

  // Pulsanti nelle pagine (delegati: funzionano anche dopo la navigazione interna)
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-play],[data-enqueue],[data-play-all]');
    if (!b || root.contains(b)) return;
    if (b.hasAttribute('data-play-all')) {
      var box = b.closest('[data-tracklist]');
      var list = box ? Array.prototype.map.call(box.querySelectorAll('[data-track]'), parse).filter(Boolean) : [];
      if (list.length) { state.queue = list; select(0, true); }
      return;
    }
    var host = b.closest('[data-track]');
    var t = host && parse(host);
    if (!t) return;
    if (b.hasAttribute('data-play')) playTrack(t); else enqueue(t);
  });

  // Stato salvato: il player ricompare in pausa dove si era fermato.
  load();
  audio.volume = state.volume;
  ui.vol.value = Math.round(state.volume * 100);
  if (state.queue.length && state.index >= 0) select(state.index, false, state.time);
  render();

  // ---- Navigazione interna senza ricaricare la pagina (solo configurazione Podcast) ----
  if (!document.body.hasAttribute('data-spa') || !window.fetch || !window.history.pushState || !window.DOMParser) return;
  var main = document.getElementById('main');
  var busy = null;

  function internal(url) {
    return url.origin === location.origin && !/^\/(admin|api|media|assets|install|stripe)(\/|$)/.test(url.pathname)
      && !/\.[a-z0-9]{2,5}$/i.test(url.pathname) && !/\/pdf\/?$/.test(url.pathname);
  }
  function navigate(url, push) {
    if (busy) busy.abort();
    var ctrl = window.AbortController ? new AbortController() : null;
    busy = ctrl;
    document.documentElement.classList.add('is-loading');
    fetch(url.href, { credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined, headers: { Accept: 'text/html' } })
      .then(function (r) {
        var type = r.headers.get('Content-Type') || '';
        if (r.redirected && !internal(new URL(r.url))) throw new Error('esterno');
        if (type.indexOf('text/html') !== 0 || (r.status >= 400 && r.status !== 404 && r.status !== 410)) throw new Error('fallback');
        return r.text().then(function (html) { return { html: html, url: r.url }; });
      })
      .then(function (res) {
        var doc = new DOMParser().parseFromString(res.html, 'text/html');
        var next = doc.getElementById('main');
        if (!next) throw new Error('fallback');
        if (push) history.pushState({ eu: 1 }, '', res.url + url.hash);
        document.title = doc.title;
        ['description'].forEach(function (n) {
          var a = document.querySelector('meta[name="' + n + '"]'), b = doc.querySelector('meta[name="' + n + '"]');
          if (a && b) a.setAttribute('content', b.getAttribute('content'));
        });
        var canon = document.querySelector('link[rel="canonical"]'), canon2 = doc.querySelector('link[rel="canonical"]');
        if (canon && canon2) canon.href = canon2.href;
        main.replaceChildren.apply(main, Array.prototype.slice.call(next.childNodes).map(function (n) { return document.importNode(n, true); }));
        afterSwap(url);
      })
      .catch(function (err) { if (err && err.name === 'AbortError') return; location.href = url.href; })
      .then(function () { document.documentElement.classList.remove('is-loading'); });
  }
  function afterSwap(url) {
    var path = location.pathname;
    document.querySelectorAll('.nav-list a').forEach(function (a) {
      var href = a.getAttribute('href') || '';
      if (href !== '/' && path.indexOf(href) === 0) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    var toggleNav = document.querySelector('.nav-toggle'); if (toggleNav) toggleNav.open = false;
    main.querySelectorAll('.reveal').forEach(function (el) { el.classList.add('is-visible'); });
    // Embed (modulo embeds): stesso comportamento di site.js, caricati solo dopo il clic.
    main.querySelectorAll('figure[data-embed-src] .embed-load').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var fig = btn.closest('figure'), f = document.createElement('iframe');
        f.src = fig.getAttribute('data-embed-src'); f.title = fig.getAttribute('data-embed-title') || '';
        f.setAttribute('allow', 'autoplay; encrypted-media; fullscreen; picture-in-picture'); f.setAttribute('allowfullscreen', '');
        f.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin'); fig.replaceChildren(f); fig.classList.add('is-loaded');
      });
    });
    var target = url.hash ? document.getElementById(decodeURIComponent(url.hash.slice(1))) : null;
    if (target) target.scrollIntoView(); else window.scrollTo(0, 0);
    main.focus({ preventScroll: true });
    announce('Pagina caricata: ' + document.title);
    render();
  }

  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest('a[href]');
    if (!a || a.target || a.hasAttribute('download') || root.contains(a) && !a.matches('[data-p-title]')) return;
    var url = new URL(a.href, location.href);
    if (!internal(url)) return;
    if (url.pathname === location.pathname && url.search === location.search && url.hash) return; // ancora nella stessa pagina
    e.preventDefault();
    navigate(url, true);
  });
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || (f.method || 'get').toLowerCase() !== 'get') return;
    var url = new URL(f.action, location.href);
    if (!internal(url)) return;
    e.preventDefault();
    url.search = new URLSearchParams(new FormData(f)).toString();
    navigate(url, true);
  });
  history.replaceState({ eu: 1 }, '');
  window.addEventListener('popstate', function () { navigate(new URL(location.href), false); });
})();
