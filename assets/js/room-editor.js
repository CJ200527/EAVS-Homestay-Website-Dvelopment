(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function () {
    var catalogNode = document.getElementById('roomAmenityCatalog');
    if (!catalogNode) return;
    var catalog = JSON.parse(catalogNode.textContent);
    var areas = ['outside', 'room', 'dining', 'bathroom', 'kitchen'];
    document.querySelectorAll('form.room-editor').forEach(function (form) {
      form.classList.add('is-enhanced');
      form.querySelectorAll('[data-amenity-placeholder]').forEach(function (row) { row.remove(); });
      var inputs = Array.from(form.querySelectorAll('input[type="file"]'));
      var cards = Array.from(form.querySelectorAll('[data-saved-photo]'));
      var previous = new Map(), restoring = false;
      var errorBox = form.querySelector('[data-editor-error]');
      function files(input) { return input.eavUpload ? input.eavUpload.files() : Array.from(input.files || []); }
      function field(input) { return input.name.replace(/\[\]$/, ''); }
      function error(message) {
        errorBox.textContent = message || ''; errorBox.hidden = !message;
        if (message && window.showToast) window.showToast(message, 'error');
      }
      function counts() {
        var result = { outside: 0, room: 0, dining: 0, bathroom: 0, kitchen: 0 };
        cards.forEach(function (card) {
          if (!card.querySelector('[name="remove_images[]"]').checked) result[card.querySelector('[data-photo-area]').value]++;
        });
        inputs.forEach(function (input) { if (input.dataset.uploadArea) result[input.dataset.uploadArea] += files(input).length; });
        return result;
      }
      function changedGallery() {
        return cards.some(function (card) {
          return card.querySelector('[name="remove_images[]"]').checked || card.querySelector('[data-photo-area]').value !== card.dataset.originalArea;
        }) || inputs.some(function (input) { return input.dataset.uploadArea && files(input).length; });
      }
      function requestProblem() {
        var all = []; inputs.forEach(function (input) { all = all.concat(files(input)); });
        if (all.length > Number(form.dataset.maxFiles)) return 'Choose at most ' + form.dataset.maxFiles + ' new files per save, including front and cover. Save main photos first if needed.';
        if (all.some(function (file) { return !file.size || file.size > Number(form.dataset.maxFile) || !/\.(jpe?g|png|webp)$/i.test(file.name); })) return 'Choose nonempty JPG, PNG or WebP files within the displayed file limit.';
        var bytes = 8192;
        // Reserve multipart headers as well as UTF-8 form values, not only image bytes.
        new FormData(form).forEach(function (value, name) {
          bytes += 1024 + new TextEncoder().encode(name).length;
          bytes += typeof value === 'string' ? new TextEncoder().encode(value).length : value.size + new TextEncoder().encode(value.name).length;
        });
        if (Number(form.dataset.maxPost) > 0 && bytes > Number(form.dataset.maxPost)) return 'This selection is too large for one request. Choose fewer or smaller files; room details and upload headers also need space.';
        return '';
      }
      function refresh() {
        var result = counts();
        form.querySelectorAll('[data-area-count]').forEach(function (badge) {
          var n = result[badge.dataset.areaCount]; badge.textContent = n + ' of 4'; badge.classList.toggle('is-over', n > 4);
        });
        form.querySelector('[data-gallery-total]').textContent = Object.values(result).reduce(function (a, b) { return a + b; }, 0) + ' of 20';
        cards.forEach(function (card) {
          var removed = card.querySelector('[name="remove_images[]"]').checked;
          card.classList.toggle('is-pending-remove', removed);
          card.querySelector('[data-remove-text]').textContent = removed ? 'Undo removal (pending Save)' : 'Remove on Save';
        });
        inputs.forEach(function (input) { form.elements.namedItem('upload_expected[' + field(input) + ']').value = String(files(input).length); });
        var frontCheck = form.querySelector('[name="remove_profile"]');
        if (frontCheck) {
          var panel = frontCheck.closest('[data-main-photo]');
          panel.classList.toggle('is-pending-remove', frontCheck.checked);
          panel.classList.toggle('has-new-photo', files(panel.querySelector('input[type="file"]')).length > 0);
          panel.querySelector('[data-front-pending]').hidden = !frontCheck.checked;
          panel.querySelector('[data-remove-text]').textContent = frontCheck.checked ? 'Undo saved-front removal' : 'Remove saved front on Save';
        }
      }
      function restore(input, prior) {
        restoring = true;
        try {
          if (input.eavUpload) input.eavUpload.set(prior);
          else {
            var dt = new DataTransfer(); prior.forEach(function (file) { dt.items.add(file); }); input.files = dt.files;
          }
        } catch (e) {
          input.value = '';
          if (input.eavUpload) input.eavUpload.clear();
          previous.set(input, []);
          error('This browser could not restore the previous selection. Please reselect those unsaved files; saved photos are unchanged.');
        } finally { restoring = false; }
      }
      function selectionChanged(input) {
        if (restoring) return;
        var prior = previous.get(input) || [];
        var problem = requestProblem();
        if (input.dataset.uploadArea && counts()[input.dataset.uploadArea] > 4 && files(input).length > prior.length) problem = 'That area has room for four gallery photos. The last batch was not added; remove or move a saved photo first.';
        if (problem) { error(problem); restore(input, prior); }
        else { previous.set(input, files(input)); error(''); }
        refresh();
      }
      inputs.forEach(function (input) { previous.set(input, files(input)); });
      cards.forEach(function (card) { card.querySelector('[data-photo-area]').dataset.previousArea = card.querySelector('[data-photo-area]').value; });
      form.elements.namedItem('upload_enhanced').value = '1';
      // uploads.js may initialize after us; resolve its controller at event time.
      form.addEventListener('upload:change', function (event) {
        if (event.target.matches('input[type="file"]')) selectionChanged(event.target);
      });
      form.addEventListener('change', function (event) {
        var target = event.target;
        if (target.matches('input[type="file"]') && !target.eavUpload) selectionChanged(target);
        if (target.matches('[data-photo-area]')) {
          var card = target.closest('[data-saved-photo]');
          if (!card.querySelector('[name="remove_images[]"]').checked && counts()[target.value] > 4 && target.value !== target.dataset.previousArea) {
            target.value = target.dataset.previousArea; error('That area is full. Remove or move a photo out before moving this one in.');
          } else {
            target.dataset.previousArea = target.value; error('');
            form.querySelector('[data-saved-area="' + target.value + '"]').appendChild(card);
            activate(target.value, false); target.focus();
          }
        }
        if (target.matches('[name="remove_images[]"]') && !target.checked) {
          var selectedArea = target.closest('[data-saved-photo]').querySelector('[data-photo-area]').value;
          if (counts()[selectedArea] > 4 && changedGallery()) { target.checked = true; error('There is no free slot to undo this removal. Remove or move another photo first.'); }
          else error('');
        }
        if (target.matches('[name="amenity_icon[]"]')) target.closest('[data-amenity-row]').querySelector('[data-amenity-preview]').innerHTML = catalog[target.value].svg;
        refresh();
      });
      var tabs = Array.from(form.querySelectorAll('[data-gallery-tab]'));
      form.querySelector('[data-gallery-tabs]').setAttribute('role', 'tablist');
      function activate(area, focus) {
        tabs.forEach(function (tab) {
          var active = tab.dataset.galleryTab === area;
          tab.setAttribute('role', 'tab'); tab.setAttribute('aria-selected', String(active)); tab.tabIndex = active ? 0 : -1;
          if (active && focus) tab.focus();
        });
        form.querySelectorAll('[data-gallery-panel]').forEach(function (panel) {
          panel.setAttribute('role', 'tabpanel'); panel.setAttribute('aria-labelledby', tabs[areas.indexOf(panel.dataset.galleryPanel)].id);
          panel.tabIndex = 0; panel.hidden = panel.dataset.galleryPanel !== area;
        });
      }
      tabs.forEach(function (tab, index) {
        tab.addEventListener('click', function () { activate(tab.dataset.galleryTab, false); });
        tab.addEventListener('keydown', function (event) {
          var next = event.key === 'ArrowRight' ? (index + 1) % tabs.length : event.key === 'ArrowLeft' ? (index + tabs.length - 1) % tabs.length : event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : -1;
          if (next >= 0) { event.preventDefault(); activate(tabs[next].dataset.galleryTab, true); }
        });
      });
      cards.forEach(function (card) { form.querySelector('[data-saved-area="' + card.querySelector('[data-photo-area]').value + '"]').appendChild(card); });
      activate('outside', false);
      form.addEventListener('click', function (event) {
        var remove = event.target.closest('[data-amenity-remove]');
        if (remove) { var row = remove.closest('[data-amenity-row]'); row.remove(); form.querySelector('[data-amenity-add]').focus(); }
        if (event.target.closest('[data-amenity-add]')) {
          var preset = form.querySelector('[data-amenity-preset]').value;
          var icon = preset || 'check';
          var row = document.createElement('div'); row.className = 're-amenity'; row.setAttribute('data-amenity-row', '');
          var preview = document.createElement('span'); preview.setAttribute('data-amenity-preview', ''); preview.innerHTML = catalog[icon].svg;
          var textLabel = document.createElement('label'); textLabel.textContent = 'Amenity text';
          var text = document.createElement('input'); text.name = 'amenity_label[]'; text.className = 'form-control'; text.value = preset ? catalog[preset].label : ''; textLabel.appendChild(text);
          var iconLabel = document.createElement('label'); iconLabel.textContent = 'Bullet icon';
          var select = document.createElement('select'); select.name = 'amenity_icon[]'; select.className = 'form-select';
          Object.keys(catalog).forEach(function (key) { var option = document.createElement('option'); option.value = key; option.textContent = catalog[key].label; select.appendChild(option); }); select.value = icon; iconLabel.appendChild(select);
          var button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-sm btn-outline-secondary'; button.setAttribute('data-amenity-remove', ''); button.textContent = 'Remove';
          row.append(preview, textLabel, iconLabel, button); form.querySelector('[data-amenity-rows]').appendChild(row); text.focus();
        }
      });
      form.addEventListener('submit', function (event) {
        refresh(); var problem = requestProblem(); var current = counts();
        if (!problem && changedGallery() && areas.some(function (area) { return current[area] > 4; })) problem = 'Each gallery area must have at most four photos after changes. Remove or move the excess photos before saving.';
        if (problem) { event.preventDefault(); error(problem); errorBox.scrollIntoView({ block: 'nearest' }); return; }
        error('');
      });
      refresh();
    });
  });
})();
