/* ==========================================================================
   file-to-link — client script (theme toggle, uploader, copy helpers)
   ========================================================================== */
(function () {
  'use strict';

  var root = document.documentElement;

  /* ---------- theme toggle ---------- */
  var toggle = document.getElementById('themeToggle');
  if (toggle) {
    toggle.addEventListener('click', function () {
      var next = root.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
      root.classList.add('tz');
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('fs_theme', next); } catch (e) {}
      window.setTimeout(function () { root.classList.remove('tz'); }, 450);
    });
  }

  /* ---------- shared helpers ---------- */
  function copyToClipboard(text, done) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, done);
      return;
    }
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    ta.remove();
    done();
  }

  function flash(btn, label) {
    var old = btn.textContent;
    btn.textContent = label;
    window.setTimeout(function () { btn.textContent = old; }, 1200);
  }

  /* ---------- home / uploader ---------- */
  var drop = document.getElementById('drop');
  if (drop) {
    initUploader(drop);
  }

  function initUploader(drop) {
    var MAX = parseInt(drop.getAttribute('data-max') || '0', 10) || 0;
    var fileInput   = document.getElementById('file');
    var text        = document.getElementById('text');
    var count       = document.getElementById('count');
    var progress    = document.getElementById('progress');
    var fill        = document.getElementById('fill');
    var pct         = document.getElementById('pct');
    var psize       = document.getElementById('psize');
    var result      = document.getElementById('result');
    var resultLabel = document.getElementById('resultLabel');
    var linkRow     = document.getElementById('linkRow');
    var errMsg      = document.getElementById('errMsg');
    var linkInput   = document.getElementById('linkInput');
    var copyBtn     = document.getElementById('copyBtn');
    var openBtn     = document.getElementById('openBtn');
    var saveText    = document.getElementById('saveText');
    var uploadUrl   = drop.getAttribute('data-url');

    function fmt(n) {
      if (n < 1024) return n + ' B';
      if (n < 1048576) return (n / 1024).toFixed(1) + ' KB';
      return (n / 1048576).toFixed(2) + ' MB';
    }

    text.addEventListener('input', function () {
      count.textContent = text.value.length.toLocaleString() + ' chars';
    });

    ['dragenter', 'dragover'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) {
        e.preventDefault();
        drop.classList.add('over');
      });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) {
        e.preventDefault();
        drop.classList.remove('over');
      });
    });
    drop.addEventListener('drop', function (e) {
      var f = e.dataTransfer && e.dataTransfer.files[0];
      if (f) doFile(f);
    });
    drop.addEventListener('click', function () { fileInput.click(); });
    fileInput.addEventListener('change', function () {
      if (fileInput.files && fileInput.files[0]) doFile(fileInput.files[0]);
    });

    saveText.addEventListener('click', function () {
      if (!text.value.trim()) {
        showErr('type some text first');
        return;
      }
      var fd = new FormData();
      fd.append('text', text.value);
      send(fd, 'saving text');
    });

    function doFile(f) {
      if (MAX && f.size > MAX) {
        showErr('file is ' + fmt(f.size) + ', max ' + fmt(MAX));
        return;
      }
      var fd = new FormData();
      fd.append('file', f);
      send(fd, f.name);
    }

    function send(fd, label) {
      result.className = 'result';
      progress.classList.add('on');
      fill.style.width = '0%';
      pct.textContent = '0%';
      psize.textContent = label;

      var xhr = new XMLHttpRequest();
      xhr.open('POST', uploadUrl);
      xhr.upload.onprogress = function (e) {
        if (!e.lengthComputable) return;
        var p = Math.round((e.loaded / e.total) * 100);
        fill.style.width = p + '%';
        pct.textContent = p + '%';
        psize.textContent = fmt(e.loaded) + ' / ' + fmt(e.total);
      };
      xhr.onload = function () {
        progress.classList.remove('on');
        var raw = xhr.responseText || '';
        var data = null;
        try { data = JSON.parse(raw); } catch (err) { data = null; }
        if (data === null || typeof data !== 'object') {
          showErr(describeBadReply(xhr, raw));
          return;
        }
        if (!data.ok) { showErr(data.error || 'upload failed'); return; }
        showOk(data);
      };
      xhr.onerror = function () {
        progress.classList.remove('on');
        showErr('network error');
      };
      xhr.send(fd);
    }

    /* The server was supposed to answer with JSON. Explain what came back
     * instead: the HTTP status, and the start of the text with tags removed. */
    function describeBadReply(xhr, raw) {
      if (xhr.status === 413) {
        return 'the server rejected the file as too large (HTTP 413)';
      }
      if (!raw.trim()) {
        return 'the server sent an empty reply (HTTP ' + xhr.status + ')';
      }
      var text = raw
        .replace(/<(script|style)[\s\S]*?<\/\1>/gi, ' ')
        .replace(/<[^>]+>/g, ' ')
        .replace(/\s+/g, ' ')
        .trim()
        .slice(0, 200);
      return 'the server replied with something other than JSON (HTTP ' + xhr.status + ')' +
             (text ? ': ' + text : '');
    }

    function showOk(data) {
      var full = new URL(data.url, location.href).href;
      linkInput.value = full;
      openBtn.href = full;
      linkRow.hidden = false;
      errMsg.hidden = true;
      errMsg.textContent = '';
      resultLabel.textContent = 'link';
      result.className = 'result on ok';
      linkInput.select();
    }

    function showErr(msg) {
      errMsg.textContent = msg;
      errMsg.hidden = false;
      linkRow.hidden = true;
      resultLabel.textContent = 'error';
      result.className = 'result on err';
    }

    copyBtn.addEventListener('click', function () {
      copyToClipboard(linkInput.value, function () { flash(copyBtn, 'copied'); });
    });
  }

  /* ---------- view page: copy snippet ---------- */
  var copyTextBtn = document.getElementById('copyText');
  if (copyTextBtn) {
    copyTextBtn.addEventListener('click', function () {
      var pre = document.getElementById('preview');
      copyToClipboard(pre ? pre.textContent : '', function () {
        flash(copyTextBtn, 'copied');
      });
    });
  }
})();
