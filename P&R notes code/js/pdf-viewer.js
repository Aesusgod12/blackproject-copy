/* P&R Notes — Inline PDF viewer (PDF.js)
   Renders the PDF onto <canvas> so the browser's built-in PDF plugin
   (and its download toolbar) never appears. Works in all browsers. */
(function () {
  'use strict';

  // Only proceed if the container exists.
  var container = document.getElementById('pdf-viewer');
  if (!container) return;

  var src = container.getAttribute('data-src');

  // Derive the app root from the data-src (e.g. "/blackproject/uploads/x.pdf"
  // -> "/blackproject/"). This works from both the site root and /admin.
  var root = src.substring(0, src.indexOf('/uploads/'));

  // Configure PDF.js worker (must be same origin).
  pdfjsLib.GlobalWorkerOptions.workerSrc = root + '/vendor/pdfjs/pdf.worker.min.js';

  var canvas = document.getElementById('pdf-canvas');
  var ctx = canvas.getContext('2d');
  var pageNumLabel = document.getElementById('pdf-page-num');
  var totalLabel = document.getElementById('pdf-total-pages');
  var btnPrev = document.getElementById('pdf-prev');
  var btnNext = document.getElementById('pdf-next');

  var pdfDoc = null;
  var pageNum = 1;
  var pageRendering = false;
  var pageNumPending = null;
  var scale = 1.4;

  // ---- Render a specific page ----
  function renderPage(num) {
    pageRendering = true;
    pdfDoc.getPage(num).then(function (page) {
      var viewport = page.getViewport({ scale: scale });
      canvas.height = viewport.height;
      canvas.width = viewport.width;
      var renderTask = page.render({ canvasContext: ctx, viewport: viewport });
      renderTask.promise.then(function () {
        pageRendering = false;
        if (pageNumPending !== null) {
          renderPage(pageNumPending);
          pageNumPending = null;
        }
      });
    });
    if (pageNumLabel) pageNumLabel.textContent = num;
  }

  function queueRenderPage(num) {
    if (pageRendering) {
      pageNumPending = num;
    } else {
      renderPage(num);
    }
  }

  function onPrev() {
    if (!pdfDoc || pageNum <= 1) return;
    pageNum--;
    queueRenderPage(pageNum);
  }
  function onNext() {
    if (!pdfDoc || pageNum >= pdfDoc.numPages) return;
    pageNum++;
    queueRenderPage(pageNum);
  }

  if (btnPrev) btnPrev.addEventListener('click', onPrev);
  if (btnNext) btnNext.addEventListener('click', onNext);

  // ---- Load the PDF ----
  try {
    pdfjsLib.getDocument(src).promise.then(function (doc) {
      pdfDoc = doc;
      if (totalLabel) totalLabel.textContent = pdfDoc.numPages;
      renderPage(pageNum);
    }).catch(function (err) {
      console.error('PDF.js error:', err);
      var el = document.getElementById('pdf-error');
      if (el) el.style.display = 'block';
    });
  } catch (e) {
    console.error('PDF.js init error:', e);
    var el = document.getElementById('pdf-error');
    if (el) el.style.display = 'block';
  }
})();
