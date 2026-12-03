// Builder visuale delle pagine (LibreCMS). Struttura: sezioni → colonne → widget, salvata come JSON nel
// campo nascosto «builder». Il server rifà sempre la validazione (GF\Builder\Builder::sanitize).
// Anteprima live: il server rende le sezioni inviate (POST «anteprima-builder») senza salvarle.
// Trascinamento: componenti dalla barra alle colonne, componenti tra colonne, sezioni con la maniglia ⠿.
// Niente stili inline (CSP): solo classi definite in admin.css.
(function () {
  'use strict';
  var root = document.querySelector('[data-builder]');
  if (!root) return;
  var schema = JSON.parse(root.querySelector('[data-builder-schema]').textContent);
  var store = root.querySelector('[data-builder-json]');
  var previewUrl = root.getAttribute('data-preview') || '';
  var sections;
  try { sections = JSON.parse(store.value) || []; } catch (e) { sections = []; }
  var sel = null; // {s, c, w} per un componente, {s} per una sezione
  // {kind: 'widget', s, c, w} | {kind: 'section', s} | {kind: 'new', type}
  var drag = null;
  var previewTimer = null;
  var previewSeq = 0;

  // --- utilità --------------------------------------------------------------------------------
  function h(tag, attrs, kids) {
    var el = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      var v = attrs[k];
      if (k === 'text') el.textContent = v;
      else if (k === 'on') Object.keys(v).forEach(function (ev) { el.addEventListener(ev, v[ev]); });
      else if (v !== false && v != null) el.setAttribute(k, v === true ? '' : v);
    });
    (kids || []).forEach(function (k) { if (k) el.appendChild(typeof k === 'string' ? document.createTextNode(k) : k); });
    return el;
  }
  function btn(label, title, fn, cls) {
    return h('button', { type: 'button', class: 'bld-btn' + (cls ? ' ' + cls : ''), title: title, 'aria-label': title, text: label,
      on: { click: function (e) { e.preventDefault(); e.stopPropagation(); fn(); } } });
  }
  function clone(o) { return JSON.parse(JSON.stringify(o)); }
  function ncols(layout) { return layout.split('-').length; }
  function first(opts) { return Object.keys(opts)[0]; }
  function layoutName(l) { return l === '1' ? '1 colonna' : l.replace(/-/g, ' : '); }
  function defaults(fields) {
    var o = {};
    Object.keys(fields).forEach(function (k) {
      var f = fields[k];
      o[k] = f[0] === 'select' ? first(f[2]) : f[0] === 'number' ? Math.min(f[2][1], 3) : f[0] === 'list' ? [defaults(f[2])] : '';
    });
    return o;
  }
  function newWidget(type) { var w = defaults(schema.widgets[type].fields); w.type = type; return w; }
  function newSection(layout) {
    var s = { layout: layout, columns: [] };
    Object.keys(schema.section).forEach(function (k) { s[k] = first(schema.section[k]); });
    for (var i = 0; i < ncols(layout); i++) s.columns.push({ widgets: [] });
    return s;
  }
  function setLayout(s, layout) {
    var n = ncols(layout);
    var keep = s.columns.slice(0, n);
    while (keep.length < n) keep.push({ widgets: [] });
    // I componenti delle colonne tolte finiscono nell'ultima rimasta.
    s.columns.slice(n).forEach(function (c) { keep[n - 1].widgets = keep[n - 1].widgets.concat(c.widgets); });
    s.columns = keep;
    s.layout = layout;
  }
  function move(arr, i, d) { var j = i + d; if (j < 0 || j >= arr.length) return; var t = arr[i]; arr[i] = arr[j]; arr[j] = t; }
  function summary(w) {
    var t = w.text || w.title || w.label || w.caption || w.url || '';
    if (!t && w.html) t = w.html.replace(/<[^>]+>/g, ' ');
    if (!t && w.items) t = w.items.length + ' voci';
    if (!t && w.slides) t = w.slides.length + ' slide';
    if (!t && w.images) t = w.images.length + ' immagini';
    t = String(t).replace(/\s+/g, ' ').trim();
    return t.length > 70 ? t.slice(0, 69) + '…' : t;
  }
  function csrf() {
    var f = root.closest('form');
    var i = f && f.querySelector('input[name="_csrf"]');
    return i ? i.value : '';
  }
  function save() { store.value = JSON.stringify(sections); refreshPreview(); }
  function changed(full) { save(); if (full) draw(); else drawCanvas(); }

  // Anteprima live: dopo una breve pausa chiede al server la resa delle sezioni correnti.
  // Le risposte arrivate in ritardo vengono scartate (seq).
  function refreshPreview() {
    if (!previewUrl || !previewOn.checked) return;
    clearTimeout(previewTimer);
    previewTimer = setTimeout(function () {
      var seq = ++previewSeq;
      var body = new URLSearchParams();
      body.set('_csrf', csrf());
      body.set('builder', store.value);
      fetch(previewUrl, { method: 'POST', body: body, credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
        // Il tipo di HTML è quello già servito al sito: il server lo ripulisce con HtmlCleaner.
        .then(function (html) { if (seq === previewSeq) preview.innerHTML = '<div class="builder-page">' + html + '</div>'; })
        .catch(function () { if (seq === previewSeq) preview.textContent = 'Anteprima non disponibile in questo momento.'; });
    }, 350);
  }

  // --- struttura dell'interfaccia ---------------------------------------------------------------
  var bar = h('div', { class: 'bld-bar', role: 'toolbar', 'aria-label': 'Builder' });
  var canvas = h('div', { class: 'bld-canvas' });
  var panel = h('aside', { class: 'bld-panel', 'aria-label': 'Proprietà' });
  var preview = h('div', { class: 'bld-preview-pane', role: 'region', 'aria-label': 'Anteprima della pagina', text: 'Caricamento anteprima…' });
  var previewOn = h('input', { type: 'checkbox' });
  previewOn.checked = true;
  root.appendChild(bar);
  root.appendChild(h('div', { class: 'bld-body' }, [canvas, preview, panel]));
  root.appendChild(h('datalist', { id: 'bld-media' }, (schema.media || []).map(function (m) { return h('option', { value: m }); })));

  function drawBar() {
    var layoutSel = h('select', { 'aria-label': 'Struttura della nuova sezione' }, schema.layouts.map(function (l) { return h('option', { value: l, text: layoutName(l) }); }));
    var tplSel = h('select', { 'aria-label': 'Aggiungi un modello' }, [h('option', { value: '', text: 'Aggiungi un modello…' })]
      .concat(Object.keys(schema.templates).map(function (k) { return h('option', { value: k, text: schema.templates[k].label }); })));
    tplSel.addEventListener('change', function () {
      if (!tplSel.value) return;
      clone(schema.templates[tplSel.value].sections).forEach(function (s) {
        var full = newSection(s.layout);
        Object.keys(s).forEach(function (k) { full[k] = s[k]; });
        sections.push(full);
      });
      tplSel.value = '';
      changed(true);
    });
    bar.appendChild(h('span', { class: 'bld-group' }, [layoutSel, btn('+ Sezione', 'Aggiungi una sezione con la struttura scelta', function () {
      sections.push(newSection(layoutSel.value)); sel = { s: sections.length - 1 }; changed(true);
    }, 'bld-primary')]));
    bar.appendChild(tplSel);
    previewOn.addEventListener('change', function () { root.classList.toggle('bld-no-preview', !previewOn.checked); refreshPreview(); });
    bar.appendChild(h('label', { class: 'check bld-toggle' }, [previewOn, ' Anteprima live']));
    bar.appendChild(h('span', { class: 'bld-hint', text: 'Trascina un componente dalla barra in una colonna; sposta le sezioni con ⠿. Fai clic su un elemento per modificarlo.' }));
    drawPalette();
  }

  // Componenti da trascinare: un tipo alla volta nella colonna scelta (il menu «+ Componente» resta per la tastiera).
  function drawPalette() {
    var box = h('div', { class: 'bld-palette', role: 'list', 'aria-label': 'Componenti da trascinare nelle colonne' }, Object.keys(schema.widgets).map(function (type) {
      var chip = h('span', { class: 'bld-chip', draggable: 'true', role: 'listitem', title: 'Trascina in una colonna', text: schema.widgets[type].label });
      chip.addEventListener('dragstart', function (e) { drag = { kind: 'new', type: type }; e.dataTransfer.effectAllowed = 'copy'; e.dataTransfer.setData('text/plain', type); });
      chip.addEventListener('dragend', function () { drag = null; });
      return chip;
    }));
    bar.insertAdjacentElement('afterend', box);
  }

  function clearSectionMarks() {
    canvas.querySelectorAll('.is-drop-before, .is-drop-after').forEach(function (el) { el.classList.remove('is-drop-before', 'is-drop-after'); });
  }
  function moveSection(from, to) {
    drag = null;
    clearSectionMarks();
    if (to === from || to === from + 1) return;
    var moved = sections.splice(from, 1)[0];
    sections.splice(to > from ? to - 1 : to, 0, moved);
    sel = null;
    changed(true);
  }

  function drawCanvas() {
    canvas.textContent = '';
    if (!sections.length) canvas.appendChild(h('p', { class: 'bld-empty', text: 'La pagina è vuota: aggiungi una sezione o scegli un modello.' }));
    sections.forEach(function (s, si) {
      var secActive = sel && sel.s === si && sel.c == null;
      var box = h('div', { class: 'bld-section bld-bg-' + s.bg + (secActive ? ' is-active' : '') });
      var handle = h('span', { class: 'bld-handle', draggable: 'true', title: 'Trascina per spostare la sezione', 'aria-label': 'Trascina per spostare la sezione', text: '⠿' });
      handle.addEventListener('dragstart', function (e) { drag = { kind: 'section', s: si }; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', 'section'); e.dataTransfer.setDragImage(box, 24, 16); });
      handle.addEventListener('dragend', function () { drag = null; clearSectionMarks(); });
      var head = h('div', { class: 'bld-sec-head' }, [
        handle,
        h('button', { type: 'button', class: 'bld-sec-title', text: 'Sezione ' + (si + 1) + ' · ' + layoutName(s.layout) + ' · sfondo ' + String(schema.section.bg[s.bg]).toLowerCase(),
          on: { click: function () { sel = { s: si }; draw(); } } }),
        btn('↑', 'Sposta la sezione su', function () { move(sections, si, -1); sel = null; changed(true); }),
        btn('↓', 'Sposta la sezione giù', function () { move(sections, si, 1); sel = null; changed(true); }),
        btn('⧉', 'Duplica la sezione', function () { sections.splice(si + 1, 0, clone(s)); changed(true); }),
        btn('✕', 'Elimina la sezione', function () { if (window.confirm('Eliminare questa sezione e i suoi componenti?')) { sections.splice(si, 1); sel = null; changed(true); } }, 'bld-danger'),
      ]);
      var row = h('div', { class: 'bld-row bld-l-' + s.layout });
      s.columns.forEach(function (c, ci) {
        var col = h('div', { class: 'bld-col' });
        col.addEventListener('dragover', function (e) { if (drag && drag.kind !== 'section') { e.preventDefault(); col.classList.add('is-over'); } });
        col.addEventListener('dragleave', function () { col.classList.remove('is-over'); });
        col.addEventListener('drop', function (e) {
          col.classList.remove('is-over');
          if (!drag || drag.kind === 'section') return; // le sezioni le gestisce la sezione stessa
          e.preventDefault();
          var w = drag.kind === 'new' ? newWidget(drag.type) : sections[drag.s].columns[drag.c].widgets.splice(drag.w, 1)[0];
          // Inserimento nella metà superiore o inferiore del componente sotto il puntatore.
          var over = e.target.closest('[data-w]');
          var at = c.widgets.length;
          if (over && over.parentNode === col) {
            var r = over.getBoundingClientRect();
            at = +over.getAttribute('data-w') + (e.clientY > r.top + r.height / 2 ? 1 : 0);
          }
          if (drag.kind === 'widget' && drag.s === si && drag.c === ci && drag.w < at) at--;
          c.widgets.splice(Math.max(0, at), 0, w);
          sel = { s: si, c: ci, w: Math.max(0, at) };
          drag = null;
          changed(true);
        });
        c.widgets.forEach(function (w, wi) {
          var active = sel && sel.s === si && sel.c === ci && sel.w === wi;
          var thumb = w.src || w.image || (w.images && w.images[0] && w.images[0].src) || (w.slides && w.slides[0] && w.slides[0].image) || '';
          var chip = h('div', { class: 'bld-widget' + (active ? ' is-active' : ''), draggable: 'true', 'data-w': wi, tabindex: '0', role: 'button', 'aria-pressed': active ? 'true' : 'false' }, [
            thumb ? h('img', { src: thumb, alt: '', class: 'bld-thumb' }) : null,
            h('span', { class: 'bld-wlabel' }, [h('strong', { text: schema.widgets[w.type] ? schema.widgets[w.type].label : w.type }), h('span', { text: summary(w) })]),
            btn('↑', 'Sposta su', function () { move(c.widgets, wi, -1); sel = null; changed(true); }),
            btn('↓', 'Sposta giù', function () { move(c.widgets, wi, 1); sel = null; changed(true); }),
            btn('⧉', 'Duplica', function () { c.widgets.splice(wi + 1, 0, clone(w)); changed(true); }),
            btn('✕', 'Elimina', function () { c.widgets.splice(wi, 1); sel = null; changed(true); }, 'bld-danger'),
          ]);
          chip.addEventListener('dragstart', function (e) { drag = { kind: 'widget', s: si, c: ci, w: wi }; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', 'widget'); });
          chip.addEventListener('dragend', function () { drag = null; });
          chip.addEventListener('click', function () { sel = { s: si, c: ci, w: wi }; draw(); });
          chip.addEventListener('keydown', function (e) { if (e.target === chip && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); sel = { s: si, c: ci, w: wi }; draw(); } });
          col.appendChild(chip);
        });
        var add = h('select', { class: 'bld-add', 'aria-label': 'Aggiungi un componente alla colonna ' + (ci + 1) }, [h('option', { value: '', text: '+ Componente' })]
          .concat(Object.keys(schema.widgets).map(function (k) { return h('option', { value: k, text: schema.widgets[k].label }); })));
        add.addEventListener('change', function () { if (!add.value) return; c.widgets.push(newWidget(add.value)); sel = { s: si, c: ci, w: c.widgets.length - 1 }; changed(true); });
        col.appendChild(add);
        row.appendChild(col);
      });
      // Trascinamento della sezione: la metà superiore o inferiore decide dove finisce.
      box.addEventListener('dragover', function (e) {
        if (!drag || drag.kind !== 'section') return;
        e.preventDefault();
        var after = e.clientY > box.getBoundingClientRect().top + box.offsetHeight / 2;
        clearSectionMarks();
        box.classList.add(after ? 'is-drop-after' : 'is-drop-before');
      });
      box.addEventListener('drop', function (e) {
        if (!drag || drag.kind !== 'section') return;
        e.preventDefault();
        var after = e.clientY > box.getBoundingClientRect().top + box.offsetHeight / 2;
        moveSection(drag.s, si + (after ? 1 : 0));
      });
      box.appendChild(head);
      box.appendChild(row);
      canvas.appendChild(box);
    });
  }

  // --- pannello proprietà -----------------------------------------------------------------------
  function field(label, input) { return h('label', { class: 'field' }, [label, input]); }

  function control(f, value, set) {
    var type = f[0], el;
    if (type === 'select') {
      el = h('select', {}, Object.keys(f[2]).map(function (k) { return h('option', { value: k, text: f[2][k], selected: String(value) === k }); }));
      el.addEventListener('change', function () { set(el.value); });
    } else if (type === 'textarea') {
      el = h('textarea', { rows: 3 });
      el.value = value || '';
      el.addEventListener('input', function () { set(el.value); });
    } else if (type === 'html') {
      el = h('textarea', { rows: 6, 'aria-label': f[1] });
      el.value = value || '';
      el.addEventListener('input', function () { set(el.value); });
      setTimeout(function () { if (window.gfEditor) window.gfEditor(el); }, 0);
    } else if (type === 'number') {
      el = h('input', { type: 'number', min: f[2][0], max: f[2][1] });
      el.value = value;
      el.addEventListener('input', function () { set(+el.value); });
    } else if (type === 'image') {
      var img = h('img', { alt: '', class: 'bld-preview', src: value || false, hidden: !value });
      var inp = h('input', { list: 'bld-media', placeholder: '/media/uploads/…', class: 'mono' });
      inp.value = value || '';
      inp.addEventListener('input', function () { set(inp.value); img.hidden = !inp.value; if (inp.value) img.src = inp.value; });
      return h('span', { class: 'bld-image' }, [inp, img]);
    } else {
      el = h('input', { type: 'text', placeholder: type === 'url' ? '/pagina/ oppure https://…' : '' });
      el.value = value || '';
      el.addEventListener('input', function () { set(el.value); });
    }
    return el;
  }

  function fields(defs, obj, box) {
    Object.keys(defs).forEach(function (k) {
      var f = defs[k];
      if (f[0] !== 'list') {
        box.appendChild(field(f[1], control(f, obj[k], function (v) { obj[k] = v; changed(false); })));
        return;
      }
      obj[k] = obj[k] || [];
      var fs = h('fieldset', { class: 'bld-list' }, [h('legend', { text: f[1] })]);
      obj[k].forEach(function (item, i) {
        var it = h('div', { class: 'bld-item' }, [h('div', { class: 'bld-item-head' }, [
          h('strong', { text: '#' + (i + 1) }),
          btn('↑', 'Sposta su', function () { move(obj[k], i, -1); changed(true); }),
          btn('↓', 'Sposta giù', function () { move(obj[k], i, 1); changed(true); }),
          btn('✕', 'Elimina', function () { obj[k].splice(i, 1); changed(true); }, 'bld-danger'),
        ])]);
        fields(f[2], item, it);
        fs.appendChild(it);
      });
      fs.appendChild(btn('+ Aggiungi', 'Aggiungi una voce', function () { obj[k].push(defaults(f[2])); changed(true); }));
      box.appendChild(fs);
    });
  }

  function drawPanel() {
    panel.textContent = '';
    var s = sel && sections[sel.s];
    if (!s) {
      panel.appendChild(h('p', { class: 'hint', text: 'Seleziona una sezione o un componente per modificarne le proprietà.' }));
      return;
    }
    if (sel.c == null) {
      panel.appendChild(h('h3', { text: 'Sezione ' + (sel.s + 1) }));
      var lay = h('select', {}, schema.layouts.map(function (l) { return h('option', { value: l, selected: l === s.layout, text: layoutName(l) }); }));
      lay.addEventListener('change', function () { setLayout(s, lay.value); changed(true); });
      panel.appendChild(field('Struttura', lay));
      var names = { width: 'Larghezza', bg: 'Sfondo', pad: 'Spaziatura', align: 'Allineamento del testo', valign: 'Allineamento verticale' };
      Object.keys(schema.section).forEach(function (k) {
        panel.appendChild(field(names[k] || k, control(['select', '', schema.section[k]], s[k], function (v) { s[k] = v; changed(k === 'bg'); })));
      });
      if (s.bg === 'image') panel.appendChild(field('Immagine di sfondo', control(['image'], s.bg_image, function (v) { s.bg_image = v; changed(false); })));
      var anchor = h('input', { pattern: '[a-z0-9-]*', placeholder: 'es. servizi' });
      anchor.value = s.anchor || '';
      anchor.addEventListener('input', function () { s.anchor = anchor.value; changed(false); });
      panel.appendChild(field('Ancora (per i link #…)', anchor));
      return;
    }
    var w = s.columns[sel.c] && s.columns[sel.c].widgets[sel.w];
    if (!w) return;
    var def = schema.widgets[w.type];
    panel.appendChild(h('h3', { text: def ? def.label : w.type }));
    if (def) fields(def.fields, w, panel);
  }

  function draw() { drawCanvas(); drawPanel(); }

  // Interruttore editor classico / builder.
  function applyMode() {
    var on = document.querySelector('[data-mode-switch] input[name="mode"]:checked');
    var mode = on ? on.value : 'classic';
    document.querySelectorAll('[data-mode-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-mode-panel') !== mode; });
  }
  document.querySelectorAll('[data-mode-switch] input[name="mode"]').forEach(function (r) { r.addEventListener('change', applyMode); });
  applyMode();

  drawBar();
  draw();
  save();
})();
