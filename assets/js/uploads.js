(function () {
  'use strict';
  var viewer, viewerImage, viewerTitle, returnFocus;
  function closeViewer() { if (viewer && viewer.open) viewer.close(); }
  window.EAVPreview = function (src, title, trigger) {
    if (!src) return;
    if (!viewer) {
      viewer = document.createElement('dialog'); viewer.className = 'upload-viewer';
      viewer.setAttribute('aria-label', 'Photo preview');
      var close = document.createElement('button'); close.type = 'button'; close.className = 'upload-viewer__close'; close.textContent = 'Close preview';
      viewerImage = document.createElement('img'); viewerTitle = document.createElement('p');
      viewer.append(close, viewerImage, viewerTitle);
      close.addEventListener('click', closeViewer);
      viewer.addEventListener('click', function (e) { if (e.target === viewer) closeViewer(); });
      viewer.addEventListener('keydown', function (e) { if (e.key === 'Escape') e.stopPropagation(); });
      viewer.addEventListener('close', function () {
        viewerImage.removeAttribute('src'); document.body.classList.remove('upload-viewing');
        if (returnFocus && returnFocus.isConnected) returnFocus.focus();
      });
    }
    returnFocus = trigger || document.activeElement;
    var host = returnFocus && returnFocus.closest('.modal-content');
    (host || document.body).appendChild(viewer);
    viewerImage.src = src; viewerImage.alt = title || 'Selected photo'; viewerTitle.textContent = title || '';
    document.body.classList.add('upload-viewing'); viewer.showModal();
  };
  document.addEventListener('click', function (e) {
    var button = e.target.closest('[data-upload-view]');
    if (!button) return;
    e.preventDefault(); e.stopPropagation();
    window.EAVPreview(button.getAttribute('data-upload-view'), button.getAttribute('data-upload-caption'), button);
  });
  function init() {
    document.querySelectorAll('input[type="file"]').forEach(function (input) {
      if (input.id === 'proofInput' || input.eavUpload) return;
      var files = [], urls = [], version = 0;
      var panel = document.createElement('div'); panel.className = 'upload-preview'; panel.setAttribute('aria-live', 'polite');
      var avatarRow = input.closest('.set-avatar-row');
      var avatar = input.hasAttribute('data-profile-photo')
        ? (avatarRow ? avatarRow.querySelector('[data-avatar-prev]') : null)
        : (input.id === 'photoInput' ? document.getElementById('avatarPrev') : null);
      // Settings and the Users editor share the avatar picker: keep previews out of its nowrap row.
      var profileRow = (avatar || input.hasAttribute('data-profile-photo')) ? avatarRow : null;
      var label = input.closest('label'); (profileRow || label || input).insertAdjacentElement('afterend', panel);
      var current = input.getAttribute('data-current-image') || '';
      var currentLabel = input.getAttribute('data-current-label') || 'Current saved photo';
      var removalName = input.getAttribute('data-remove-current');
      var removal = removalName && input.form ? input.form.elements.namedItem(removalName) : null;
      if (removal) removal.addEventListener('change', render);
      var message = document.createElement('p'); message.className = 'upload-message'; message.hidden = true;
      panel.insertAdjacentElement('afterend', message);
      function notify(replacement) { input.dispatchEvent(new CustomEvent('upload:change', { bubbles: true, detail: { replacement: !!replacement } })); }
      function release() { urls.forEach(function (url) { URL.revokeObjectURL(url); }); urls = []; }
      function assign(next) {
        if (!next.length) input.value = '';
        else {
          var dt = new DataTransfer(); next.forEach(function (file) { dt.items.add(file); }); input.files = dt.files;
        }
        files = next; version++; input.dataset.uploadVersion = String(version); render(); notify();
      }
      function tile(src, text, index) {
        var card = document.createElement('div'); card.className = 'upload-tile';
        var view = document.createElement('button'); view.type = 'button'; view.className = 'upload-thumb'; view.setAttribute('aria-label', 'Enlarge ' + text);
        var image = document.createElement('img'); image.src = src; image.alt = text; view.appendChild(image);
        view.addEventListener('click', function () { window.EAVPreview(src, text, view); });
        var name = document.createElement('span'); name.className = 'upload-filename'; name.textContent = text;
        card.append(view, name);
        if (index !== null) {
          var remove = document.createElement('button'); remove.type = 'button'; remove.className = 'upload-remove'; remove.textContent = 'Remove selection';
          remove.addEventListener('click', function () {
            assign(files.filter(function (_, i) { return i !== index; })); input.focus();
          }); card.appendChild(remove);
        }
        panel.appendChild(card);
      }
      function render() {
        release(); panel.replaceChildren();
        if (!files.length && current && !avatar) {
          tile(current, currentLabel + (removal && removal.checked ? ' — remove on save' : ''), null);
          if (removal && removal.checked) {
            var undo = document.createElement('button'); undo.type = 'button'; undo.className = 'upload-remove'; undo.textContent = 'Undo removal';
            undo.addEventListener('click', function () { removal.checked = false; render(); }); panel.firstElementChild.appendChild(undo);
          }
        }
        files.forEach(function (file, index) {
          var url = URL.createObjectURL(file); urls.push(url);
          tile(url, file.name + ' · ' + (file.size / 1048576).toFixed(1) + ' MB', index);
        });
        if (avatar) {
          var src = urls[0] || current; avatar.hidden = !src;
          if (src) avatar.src = src; else avatar.removeAttribute('src');
          var initial = document.getElementById('avatarInitial') || (avatarRow && avatarRow.querySelector('[data-avatar-initial]')); if (initial) initial.style.display = src ? 'none' : '';
        }
      }
      input.addEventListener('change', function () {
        var chosen = Array.from(input.files || []);
        var bad = chosen.find(function (f) { return f.size > 52428800 || !/\.(jpe?g|png|webp)$/i.test(f.name); });
        message.hidden = !bad; message.textContent = bad ? 'Choose JPG, PNG or WebP files up to 50 MB each.' : '';
        if (bad) { assign(files); return; }
        var next = input.multiple ? files.concat(chosen).filter(function (f, i, all) {
          return all.findIndex(function (x) { return x.name === f.name && x.size === f.size && x.lastModified === f.lastModified; }) === i;
        }) : chosen;
        try { assign(next); } catch (e) {
          files = chosen; version++; input.dataset.uploadVersion = String(version); render(); notify();
          message.hidden = false; message.textContent = 'This browser replaces the whole selection. Choose all photos for this area together.';
        }
      });
      input.addEventListener('upload:replace', function () { files = Array.from(input.files || []); version++; input.dataset.uploadVersion = String(version); render(); notify(true); });
      input.eavUpload = { files: function () { return files.slice(); }, clear: function () { assign([]); }, refresh: render, set: assign };
      if (input.form) input.form.addEventListener('reset', function () { closeViewer(); assign([]); message.hidden = true; queueMicrotask(render); });
      window.addEventListener('pagehide', function (e) { if (!e.persisted) release(); });
      render();
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
