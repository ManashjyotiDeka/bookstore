/*
 * Product form: image previews, pasted-URL previews and an upload progress bar.
 * Without JavaScript the form still posts normally.
 */
(function () {
  'use strict';
  var form = document.getElementById('book-form');
  if (!form || !window.FormData || !window.XMLHttpRequest) return;

  var maxImages = parseInt(form.getAttribute('data-max-images'), 10) || 5;
  var existing = parseInt(form.getAttribute('data-existing'), 10) || 0;
  var fileLimit = parseInt(form.getAttribute('data-file-limit'), 10) || 5 * 1048576;
  var postLimit = parseInt(form.getAttribute('data-post-limit'), 10) || 0;
  var input = form.querySelector('.upload-input');
  var zone = form.querySelector('[data-dropzone]');
  var list = form.querySelector('[data-upload-list]');
  var urlRows = form.querySelector('[data-url-rows]');
  var addUrlBtn = form.querySelector('[data-add-url]');
  var slotLabel = form.querySelector('[data-slot-label]');
  var progress = form.querySelector('[data-progress]');
  var fill = form.querySelector('[data-progress-fill]');
  var ptext = form.querySelector('[data-progress-text]');
  var saveBtn = form.querySelector('[data-save-btn]');
  var formError = form.querySelector('[data-form-error]');
  var allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
  var picked = []; // {file, el, bar, meta}

  form.setAttribute('data-xhr', '1');

  function fmtSize(b) {
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b / 1024).toFixed(0) + ' KB';
    return (b / 1048576).toFixed(1) + ' MB';
  }
  function urlCount() {
    if (!urlRows) return 0;
    return Array.prototype.filter.call(urlRows.querySelectorAll('input'), function (i) { return i.value.trim() !== ''; }).length;
  }
  function used() { return existing + picked.length + urlCount(); }
  function refreshSlots() {
    var n = used();
    if (slotLabel) slotLabel.textContent = Math.min(n, maxImages) + '/' + maxImages + ' used';
    var full = n >= maxImages;
    if (zone) zone.classList.toggle('is-full', full && picked.length + existing >= maxImages);
    if (addUrlBtn) addUrlBtn.disabled = full;
  }
  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  }

  /* ---------- picking files ---------- */
  function addFiles(files) {
    var rejected = [];
    Array.prototype.forEach.call(files, function (f) {
      if (used() >= maxImages) { rejected.push(f.name + ': image limit reached'); return; }
      if (allowed.indexOf(f.type) === -1) { rejected.push(f.name + ': not a JPG/PNG/WebP/GIF'); return; }
      if (f.size > fileLimit) { rejected.push(f.name + ': larger than ' + fmtSize(fileLimit)); return; }
      var li = el('li', 'upload-item');
      var img = el('img');
      img.alt = '';
      img.src = URL.createObjectURL(f);
      img.onload = function () { URL.revokeObjectURL(img.src); };
      var main = el('div', 'upload-item-main');
      main.appendChild(el('div', 'upload-item-name', f.name));
      var meta = el('div', 'upload-item-meta', fmtSize(f.size) + ' · ready');
      main.appendChild(meta);
      var track = el('div', 'mini-track');
      var bar = el('div', 'mini-fill');
      track.appendChild(bar);
      main.appendChild(track);
      var rm = el('button', 'chip-btn chip-danger', '✕');
      rm.type = 'button';
      rm.setAttribute('aria-label', 'Remove ' + f.name);
      var entry = { file: f, el: li, bar: bar, meta: meta };
      rm.addEventListener('click', function () {
        picked = picked.filter(function (p) { return p !== entry; });
        li.remove();
        refreshSlots();
      });
      li.appendChild(img); li.appendChild(main); li.appendChild(rm);
      list.appendChild(li);
      picked.push(entry);
    });
    if (rejected.length) showError('Some files were skipped:\n• ' + rejected.join('\n• '));
    refreshSlots();
  }

  if (input) {
    input.addEventListener('change', function () {
      addFiles(input.files);
      input.value = ''; // we manage the list ourselves
    });
  }
  if (zone && input) {
    ['dragenter', 'dragover'].forEach(function (ev) {
      zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.add('is-drag'); });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      zone.addEventListener(ev, function (e) { e.preventDefault(); zone.classList.remove('is-drag'); });
    });
    zone.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.files) addFiles(e.dataTransfer.files); });
  }

  /* ---------- pasted URLs ---------- */
  function wireUrlRow(row) {
    var inp = row.querySelector('input');
    var thumb = row.querySelector('.url-thumb');
    var t;
    inp.addEventListener('input', function () {
      clearTimeout(t);
      t = setTimeout(function () {
        var v = inp.value.trim();
        thumb.classList.remove('is-ok', 'is-bad');
        thumb.style.backgroundImage = '';
        if (!v) { refreshSlots(); return; }
        if (!/^https?:\/\/\S+$/i.test(v)) { thumb.classList.add('is-bad'); refreshSlots(); return; }
        var probe = new Image();
        probe.referrerPolicy = 'no-referrer';
        probe.onload = function () { thumb.classList.add('is-ok'); thumb.style.backgroundImage = 'url("' + v.replace(/"/g, '%22') + '")'; };
        probe.onerror = function () { thumb.classList.add('is-bad'); };
        probe.src = v;
        refreshSlots();
      }, 350);
    });
  }
  if (urlRows) Array.prototype.forEach.call(urlRows.querySelectorAll('.url-row'), wireUrlRow);
  if (addUrlBtn) {
    addUrlBtn.addEventListener('click', function () {
      if (used() >= maxImages) return;
      var row = urlRows.querySelector('.url-row').cloneNode(true);
      var inp = row.querySelector('input');
      inp.value = '';
      var th = row.querySelector('.url-thumb');
      th.className = 'url-thumb';
      th.style.backgroundImage = '';
      urlRows.appendChild(row);
      wireUrlRow(row);
      inp.focus();
    });
  }

  /* ---------- errors ---------- */
  function showError(msg, fieldErrors) {
    formError.textContent = msg;
    formError.style.whiteSpace = 'pre-line';
    formError.hidden = false;
    Array.prototype.forEach.call(form.querySelectorAll('.field-error.js'), function (n) { n.remove(); });
    Array.prototype.forEach.call(form.querySelectorAll('.has-error'), function (n) { n.classList.remove('has-error'); });
    if (fieldErrors) {
      Object.keys(fieldErrors).forEach(function (name) {
        var f = form.querySelector('[name="' + name + '"]');
        if (!f) return;
        var wrap = f.closest('.field');
        if (!wrap) return;
        wrap.classList.add('has-error');
        var p = el('p', 'field-error js', fieldErrors[name]);
        wrap.appendChild(p);
      });
    }
    formError.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  /* ---------- submit with progress ---------- */
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    formError.hidden = true;

    var fd = new FormData(form);
    fd.delete('images[]');
    var total = 0;
    picked.forEach(function (p) { fd.append('images[]', p.file, p.file.name); total += p.file.size; });

    if (postLimit && total > postLimit * 0.95) {
      showError('These images add up to ' + fmtSize(total) + ', but the server accepts about ' + fmtSize(postLimit) +
        ' per save. Remove a few images and add them in a second save.');
      return;
    }

    var xhr = new XMLHttpRequest();
    xhr.open('POST', form.getAttribute('action') || window.location.href, true);
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.setRequestHeader('Accept', 'application/json');

    saveBtn.disabled = true;
    saveBtn.classList.add('is-loading');
    progress.hidden = false;
    fill.classList.remove('is-processing');
    fill.style.width = '0%';
    var started = Date.now();

    xhr.upload.addEventListener('progress', function (ev) {
      if (!ev.lengthComputable) return;
      var pct = Math.round((ev.loaded / ev.total) * 100);
      fill.style.width = pct + '%';
      var secs = (Date.now() - started) / 1000;
      var speed = secs > 0.3 ? fmtSize(ev.loaded / secs) + '/s' : '';
      ptext.textContent = '';
      ptext.appendChild(el('span', null, picked.length ? 'Uploading ' + picked.length + ' image' + (picked.length > 1 ? 's' : '') + '… ' + pct + '%' : 'Saving… ' + pct + '%'));
      ptext.appendChild(el('span', 'muted', fmtSize(ev.loaded) + ' / ' + fmtSize(ev.total) + (speed ? ' · ' + speed : '')));
      // per-file bars: files are sent in order, so map cumulative bytes onto each file
      var overhead = Math.max(0, ev.total - total);
      var sent = Math.max(0, ev.loaded - overhead);
      picked.forEach(function (p) {
        var part = Math.max(0, Math.min(p.file.size, sent));
        sent -= p.file.size;
        var fp = p.file.size ? Math.round((part / p.file.size) * 100) : 100;
        p.bar.style.width = fp + '%';
        p.meta.textContent = fmtSize(p.file.size) + ' · ' + (fp >= 100 ? 'uploaded' : fp + '%');
      });
    });
    xhr.upload.addEventListener('load', function () {
      fill.style.width = '100%';
      fill.classList.add('is-processing');
      ptext.textContent = picked.length ? 'Upload complete — optimising images…' : 'Saving…';
    });

    function fail(msg, errs) {
      saveBtn.disabled = false;
      saveBtn.classList.remove('is-loading');
      fill.classList.remove('is-processing');
      progress.hidden = true;
      picked.forEach(function (p) { p.bar.style.width = '0%'; p.meta.textContent = fmtSize(p.file.size) + ' · ready'; });
      showError(msg, errs);
    }

    xhr.addEventListener('load', function () {
      var data = null;
      try { data = JSON.parse(xhr.responseText); } catch (err) { /* non-JSON */ }
      if (xhr.status >= 200 && xhr.status < 300 && data && data.ok) {
        picked.forEach(function (p) { p.el.classList.add('is-done'); p.meta.textContent = 'saved'; });
        fill.classList.remove('is-processing');
        ptext.textContent = 'Saved ✓';
        window.location.href = data.redirect;
        return;
      }
      if (xhr.status === 401 && data && data.login) {
        fail('Your session has expired. Open the sign-in page in a new tab, sign in, then press Save again.');
        return;
      }
      if (xhr.status === 413) { fail('The upload is too large for the server. Try fewer or smaller images.'); return; }
      fail((data && data.error) || ('Saving failed (HTTP ' + xhr.status + '). Please try again.'), data && data.errors);
    });
    xhr.addEventListener('error', function () { fail('Network error — check your connection and try again.'); });
    xhr.addEventListener('abort', function () { fail('Upload cancelled.'); });
    xhr.send(fd);
  });

  refreshSlots();

  /* ---------- contributors: add / remove rows ---------- */
  var cRows = form.querySelector('[data-contrib-rows]');
  var cAdd = form.querySelector('[data-contrib-add]');
  if (cRows && cAdd) {
    cAdd.addEventListener('click', function () {
      if (cRows.children.length >= 12) return;
      var row = cRows.querySelector('.contrib-row').cloneNode(true);
      row.querySelector('input').value = '';
      row.querySelector('select').selectedIndex = 0;
      cRows.appendChild(row);
      row.querySelector('input').focus();
    });
    cRows.addEventListener('click', function (e) {
      var b = e.target.closest('[data-contrib-remove]');
      if (!b) return;
      var row = b.closest('.contrib-row');
      if (cRows.children.length > 1) row.remove(); else row.querySelector('input').value = '';
    });
  }

  /* ---------- "already in the master?" live check (title / ISBN) ---------- */
  var dupBox = form.querySelector('[data-dup-box]');
  var searchUrl = form.getAttribute('data-search-url');
  var editionId = form.getAttribute('data-edition');
  if (dupBox && searchUrl) {
    var timer, lastQ = '';
    var check = function () {
      var t = (form.querySelector('[name=title]') || {}).value || '';
      var i = (form.querySelector('[name=isbn]') || {}).value || '';
      var q = i.replace(/[^0-9Xx]/g, '').length >= 10 ? i : t;
      q = q.trim();
      if (q.length < 3 || q === lastQ) { if (q.length < 3) dupBox.hidden = true; return; }
      lastQ = q;
      var xhr = new XMLHttpRequest();
      xhr.open('GET', searchUrl + '?q=' + encodeURIComponent(q) + '&exclude=' + editionId);
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.onload = function () {
        var d; try { d = JSON.parse(xhr.responseText); } catch (e) { return; }
        dupBox.textContent = '';
        if (!d.results || !d.results.length) { dupBox.hidden = true; return; }
        dupBox.appendChild(el('p', 'dup-head', 'Already in the book master — use it instead of adding a duplicate:'));
        d.results.forEach(function (r) {
          var a = el('a', 'dup-item');
          a.href = r.url;
          a.appendChild(el('b', null, r.title));
          a.appendChild(el('span', 'muted', ' ' + r.detail));
          dupBox.appendChild(a);
        });
        dupBox.hidden = false;
      };
      xhr.send();
    };
    Array.prototype.forEach.call(form.querySelectorAll('[data-dup-check]'), function (inp) {
      inp.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(check, 400); });
    });
    check();
  }
})();
