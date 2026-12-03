/* Area riservata: conferme, riordino elementi ripetibili, slug, contatori SEO, anteprima copertina. Nessun inline script (CSP). */
(function () {
  // Conferma prima delle azioni distruttive.
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  // Riordino: sposta l'elemento nel DOM; l'ordine di invio del form determina l'ordine salvato.
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-move]');
    if (!b) return;
    var item = b.closest('.repeat-item');
    if (+b.getAttribute('data-move') < 0) {
      if (item.previousElementSibling) item.parentNode.insertBefore(item, item.previousElementSibling);
    } else {
      var next = item.nextElementSibling;
      if (next && !next.classList.contains('is-new')) item.parentNode.insertBefore(next, item);
    }
    b.focus();
  });

  // Slug automatico dal titolo finché l'utente non lo modifica (solo contenuti nuovi).
  var src = document.querySelector('[data-slug-source]'), slug = document.querySelector('[data-slug]');
  if (src && slug && !slug.hasAttribute('data-locked')) {
    var touched = slug.value !== '';
    slug.addEventListener('input', function () { touched = true; });
    src.addEventListener('input', function () {
      if (touched) return;
      slug.value = src.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 120);
    });
  }

  // Contatori caratteri per i campi SEO.
  document.querySelectorAll('[data-count]').forEach(function (el) {
    var max = +el.getAttribute('data-count');
    var out = document.createElement('span');
    out.className = 'hint';
    el.insertAdjacentElement('afterend', out);
    var upd = function () {
      var n = el.value.length;
      out.textContent = n + ' / ' + max + ' caratteri' + (n > max ? ' — troppo lungo, verrà troncato nei risultati' : '');
    };
    el.addEventListener('input', upd);
    upd();
  });

  // Anteprima della copertina selezionata.
  var sel = document.querySelector('[data-cover-select]'), img = document.querySelector('[data-cover-preview]');
  if (sel && img) {
    var show = function () {
      var o = sel.options[sel.selectedIndex], s = o && o.getAttribute('data-src');
      img.hidden = !s;
      if (s) img.src = s;
    };
    sel.addEventListener('change', show);
    show();
  }

  // Copia URL media.
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = b.getAttribute('data-copy');
      (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () {
        b.textContent = 'Copiato ✓';
        setTimeout(function () { b.textContent = 'Copia URL'; }, 1500);
      }, function () { window.prompt('URL del file:', t); });
    });
  });

  // Drag & drop sul campo di upload.
  var drop = document.querySelector('.drop');
  if (drop) {
    var input = drop.querySelector('input[type=file]'), label = drop.querySelector('span');
    ['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function () { drop.classList.remove('is-over'); }); });
    drop.addEventListener('drop', function (e) { e.preventDefault(); input.files = e.dataTransfer.files; input.dispatchEvent(new Event('change')); });
    input.addEventListener('change', function () { label.textContent = input.files.length + ' file selezionati'; });
  }
})();
