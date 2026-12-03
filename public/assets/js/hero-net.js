/* Sfondo interattivo della homepage: rete neurale che reagisce al puntatore.
   Solo decorativo (aria-hidden); senza JS resta la griglia CSS. */
(function () {
  var canvas = document.querySelector('.hero-net');
  if (!canvas || !canvas.getContext) return;
  var hero = canvas.parentElement;
  var ctx = canvas.getContext('2d');
  var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var LINK = 140, REACH = 190;
  var w = 0, h = 0, nodes = [], colors = {}, pointer = null, running = false, visible = true;

  function readColors() {
    var cs = getComputedStyle(document.documentElement);
    colors.accent = cs.getPropertyValue('--accent').trim() || '#D64238';
    colors.line = cs.getPropertyValue('--muted').trim() || '#A3A19C';
  }

  function resize() {
    var dpr = Math.min(window.devicePixelRatio || 1, 2);
    w = hero.clientWidth; h = hero.clientHeight;
    canvas.width = w * dpr; canvas.height = h * dpr;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    var count = Math.min(110, Math.round(w * h / 11000));
    nodes = [];
    for (var i = 0; i < count; i++) {
      nodes.push({ x: Math.random() * w, y: Math.random() * h,
        vx: (Math.random() - .5) * .35, vy: (Math.random() - .5) * .35, r: 1.2 + Math.random() * 1.6 });
    }
    draw();
  }

  function draw() {
    ctx.clearRect(0, 0, w, h);
    var i, j, a, b, dx, dy, dist, near;
    for (i = 0; i < nodes.length; i++) {
      a = nodes[i];
      for (j = i + 1; j < nodes.length; j++) {
        b = nodes[j]; dx = a.x - b.x; dy = a.y - b.y; dist = Math.sqrt(dx * dx + dy * dy);
        if (dist < LINK) {
          ctx.globalAlpha = (1 - dist / LINK) * .35;
          ctx.strokeStyle = colors.line; ctx.lineWidth = 1;
          ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y); ctx.stroke();
        }
      }
    }
    for (i = 0; i < nodes.length; i++) {
      a = nodes[i]; near = 0;
      if (pointer) {
        dx = a.x - pointer.x; dy = a.y - pointer.y; dist = Math.sqrt(dx * dx + dy * dy);
        if (dist < REACH) {
          near = 1 - dist / REACH;
          ctx.globalAlpha = near * .8; ctx.strokeStyle = colors.accent; ctx.lineWidth = 1.2;
          ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(pointer.x, pointer.y); ctx.stroke();
        }
      }
      ctx.globalAlpha = near ? .55 + near * .45 : .5;
      ctx.fillStyle = near ? colors.accent : colors.line;
      ctx.beginPath(); ctx.arc(a.x, a.y, a.r + near * 2.2, 0, Math.PI * 2); ctx.fill();
    }
    ctx.globalAlpha = 1;
  }

  function step() {
    if (!running) return;
    for (var i = 0; i < nodes.length; i++) {
      var n = nodes[i];
      n.x += n.vx; n.y += n.vy;
      if (n.x < 0 || n.x > w) n.vx *= -1;
      if (n.y < 0 || n.y > h) n.vy *= -1;
    }
    draw();
    requestAnimationFrame(step);
  }

  function setRunning(on) {
    on = on && visible && !still;
    if (on && !running) { running = true; requestAnimationFrame(step); }
    running = on;
  }

  function move(e) {
    var r = hero.getBoundingClientRect();
    pointer = { x: e.clientX - r.left, y: e.clientY - r.top };
    if (still) draw();
  }
  hero.addEventListener('pointermove', move, { passive: true });
  hero.addEventListener('pointerdown', move, { passive: true });
  hero.addEventListener('pointerleave', function () { pointer = null; if (still) draw(); });

  // Il tema chiaro/scuro cambia i colori
  new MutationObserver(function () { readColors(); draw(); })
    .observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });

  // Fermo quando l'hero non è visibile
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(function (en) { visible = en[0].isIntersecting; setRunning(true); }).observe(hero);
  }

  var t;
  window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(resize, 150); });
  readColors();
  resize();
  setRunning(true);
})();
