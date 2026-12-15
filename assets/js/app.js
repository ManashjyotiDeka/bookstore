/* BookBazaar — small progressive enhancements (no inline JS anywhere; CSP friendly). */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  /* ---- drawer menu (admin panels) ---- */
  var drawer = $('#panel-drawer');
  var scrim = $('.drawer-scrim');
  function setDrawer(open) {
    if (!drawer) return;
    drawer.classList.toggle('is-open', open);
    if (scrim) scrim.hidden = !open;
    document.body.style.overflow = open ? 'hidden' : '';
    if (open) { var f = drawer.querySelector('a,button'); if (f) f.focus(); }
  }
  $$('[data-drawer-open]').forEach(function (b) { b.addEventListener('click', function () { setDrawer(true); }); });
  $$('[data-drawer-close]').forEach(function (b) { b.addEventListener('click', function () { setDrawer(false); }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setDrawer(false); });

  /* ---- confirmations: <form data-confirm="Are you sure?"> ---- */
  document.addEventListener('submit', function (e) {
    var form = e.target;
    var msg = form.getAttribute('data-confirm');
    // A button outside the form (form="id") submits that form — check it too.
    if (msg && !window.confirm(msg)) { e.preventDefault(); return; }
    var btn = e.submitter;
    if (btn && btn.getAttribute('data-confirm') && !window.confirm(btn.getAttribute('data-confirm'))) { e.preventDefault(); return; }
    // prevent double submits on ordinary forms
    if (!form.hasAttribute('data-xhr') && !e.defaultPrevented) {
      window.setTimeout(function () { $$('button[type=submit]', form).forEach(function (b) { b.classList.add('is-loading'); }); }, 0);
    }
  }, true);

  /* ---- bar heights: <div data-h="40"> (CSP forbids style="") ---- */
  $$('[data-h]').forEach(function (b) { b.style.height = Math.max(2, parseInt(b.getAttribute('data-h'), 10) || 0) + '%'; });

  /* ---- live selling price: MRP − discount ---- */
  $$('[data-price-calc]').forEach(function (box) {
    var mrp = parseFloat(box.getAttribute('data-mrp')) || 0;
    var inp = box.querySelector('[data-discount]');
    var out = box.querySelector('[data-price-out]');
    if (!inp || !out) return;
    var fmt = function (n) { return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 }); };
    inp.addEventListener('input', function () {
      var d = parseFloat(inp.value.replace(/[,₹\s]/g, '')) || 0;
      out.textContent = d > mrp ? 'more than MRP!' : fmt(Math.max(0, mrp - d)) + (d > 0 ? ' (' + Math.round(d / mrp * 100) + '% off)' : '');
    });
  });

  /* ---- auto-submit filter selects: <select data-autosubmit> ---- */
  $$('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () { if (el.form) el.form.submit(); });
  });

  /* ---- quantity steppers ---- */
  $$('[data-qty]').forEach(function (box) {
    var input = box.querySelector('input');
    var min = parseInt(input.min || '1', 10), max = parseInt(input.max || '99', 10);
    box.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-step]');
      if (!b) return;
      e.preventDefault();
      var v = (parseInt(input.value, 10) || min) + parseInt(b.getAttribute('data-step'), 10);
      input.value = Math.max(min, Math.min(max, v));
      if (box.hasAttribute('data-qty-submit') && input.form) input.form.submit();
    });
  });

  /* ---- product gallery thumbnails ---- */
  var track = $('[data-gallery]');
  if (track) {
    var thumbs = $$('[data-gallery-thumb]');
    thumbs.forEach(function (t, i) {
      t.addEventListener('click', function (e) {
        e.preventDefault();
        track.scrollTo({ left: track.clientWidth * i, behavior: 'smooth' });
      });
    });
    track.addEventListener('scroll', function () {
      var i = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
      thumbs.forEach(function (t, j) { t.classList.toggle('is-active', i === j); });
    }, { passive: true });
  }

  /* ---- broken external images → placeholder ---- */
  $$('img[data-fallback]').forEach(function (img) {
    function swap() {
      var fb = img.getAttribute('data-fallback');
      if (fb && img.src.indexOf(fb) === -1) img.src = fb;
    }
    img.addEventListener('error', swap);
    if (img.complete && img.naturalWidth === 0 && img.src) swap(); // failed before JS loaded
  });

  /* ---- copy to clipboard: <button data-copy="text"> ---- */
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!navigator.clipboard) return;
      navigator.clipboard.writeText(b.getAttribute('data-copy')).then(function () {
        var t = b.textContent; b.textContent = 'Copied ✓';
        setTimeout(function () { b.textContent = t; }, 1500);
      });
    });
  });

  /* ---- OTP resend countdown: <button data-countdown="60"> ---- */
  $$('[data-countdown]').forEach(function (b) {
    var left = parseInt(b.getAttribute('data-countdown'), 10) || 0;
    if (left <= 0) return;
    var label = b.textContent;
    b.disabled = true;
    var t = setInterval(function () {
      left--;
      b.textContent = label + ' (' + left + 's)';
      if (left <= 0) { clearInterval(t); b.disabled = false; b.textContent = label; }
    }, 1000);
  });
})();

/* Re-enable buttons when the page is restored from the back/forward cache. */
window.addEventListener('pageshow', function (e) {
  if (e.persisted) {
    Array.prototype.forEach.call(document.querySelectorAll('.is-loading'), function (b) { b.classList.remove('is-loading'); });
  }
});
