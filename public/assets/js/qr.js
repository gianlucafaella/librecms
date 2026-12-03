/* Disegna il QR code della 2FA come SVG creato via DOM (compatibile con la CSP, nessun innerHTML). */
(function () {
  var NS = 'http://www.w3.org/2000/svg';
  document.querySelectorAll('[data-qr]').forEach(function (box) {
    if (typeof qrcode !== 'function') return;
    var qr = qrcode(0, 'M');
    qr.addData(box.getAttribute('data-qr'));
    qr.make();
    var n = qr.getModuleCount(), m = 4, size = n + m * 2;
    var svg = document.createElementNS(NS, 'svg');
    svg.setAttribute('viewBox', '0 0 ' + size + ' ' + size);
    svg.setAttribute('width', '200');
    svg.setAttribute('height', '200');
    svg.setAttribute('shape-rendering', 'crispEdges');
    var d = '';
    for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) if (qr.isDark(r, c)) d += 'M' + (c + m) + ' ' + (r + m) + 'h1v1h-1z';
    var path = document.createElementNS(NS, 'path');
    path.setAttribute('d', d);
    path.setAttribute('fill', '#1E1E1E');
    svg.appendChild(path);
    box.appendChild(svg);
  });
})();
