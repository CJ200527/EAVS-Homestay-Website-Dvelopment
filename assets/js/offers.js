(function () {
  'use strict';
  var root = document.querySelector('[data-offers]'); if (!root) return;
  var slides = Array.from(root.querySelectorAll('[data-offer-slide]')); if (!slides.length) return;
  var controls = root.querySelector('[data-offer-controls]'), indicators = root.querySelector('[data-offer-indicators]');
  var play = root.querySelector('[data-offer-play]'), status = root.querySelector('[data-offer-status]');
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
  var photos = slides.map(function (slide) { return Array.from(slide.querySelectorAll('[data-offer-photo]')); });
  var positions = slides.map(function () { return 0; });
  var current = 0, playing = !reduced.matches, hover = false, focused = false, roomElapsed = 0, photoElapsed = 0, lastTime = performance.now();
  var canRotate = slides.length > 1 || photos.some(function (list) { return list.length > 1; });
  controls.hidden = false; indicators.hidden = slides.length < 2;
  root.classList.add('offers-enhanced');
  root.querySelectorAll('[data-room-step]').forEach(function (button) { button.hidden = slides.length < 2; });
  play.hidden = !canRotate;
  function announce() { status.textContent = playing ? 'Slideshow on; pauses while you browse.' : 'Slideshow paused.'; }
  function paint() {
    slides.forEach(function (slide, index) {
      slide.hidden = index !== current;
      photos[index].forEach(function (photo, pi) { photo.hidden = pi !== positions[index]; });
      var toolbar = slide.querySelector('.offer-photo-controls'); toolbar.hidden = photos[index].length < 2;
      slide.querySelector('[data-photo-count]').textContent = photos[index].length ? (positions[index] + 1) + ' / ' + photos[index].length : '';
    });
    indicators.querySelectorAll('button').forEach(function (button, index) { button.setAttribute('aria-pressed', String(index === current)); });
    root.querySelector('[data-room-count]').textContent = (current + 1) + ' / ' + slides.length;
    play.textContent = playing ? 'Pause slideshow' : 'Play slideshow'; play.setAttribute('aria-pressed', String(playing));
  }
  function changeRoom(index) {
    current = (index + slides.length) % slides.length; roomElapsed = 0; photoElapsed = 0; paint();
  }
  function changePhoto(step) {
    var count = photos[current].length; if (count < 2) return;
    positions[current] = (positions[current] + step + count) % count; photoElapsed = 0; paint();
  }
  root.addEventListener('click', function (e) {
    var roomStep = e.target.closest('[data-room-step]'), roomIndex = e.target.closest('[data-room-index]'), photoStep = e.target.closest('[data-photo-step]');
    if (roomStep) changeRoom(current + Number(roomStep.dataset.roomStep));
    if (roomIndex) changeRoom(Number(roomIndex.dataset.roomIndex));
    if (photoStep) changePhoto(Number(photoStep.dataset.photoStep));
    if (e.target.closest('[data-offer-play]')) { playing = !playing; roomElapsed = photoElapsed = 0; paint(); announce(); }
  });
  root.addEventListener('mouseenter', function () { hover = true; });
  root.addEventListener('mouseleave', function () { hover = false; });
  root.addEventListener('focusin', function () { focused = true; });
  root.addEventListener('focusout', function (e) { focused = root.contains(e.relatedTarget); });
  reduced.addEventListener('change', function () { playing = !reduced.matches; roomElapsed = photoElapsed = 0; paint(); announce(); });
  document.addEventListener('visibilitychange', function () { lastTime = performance.now(); });
  window.setInterval(function () {
    var now = performance.now(), elapsed = Math.min(now - lastTime, 1000); lastTime = now;
    if (!playing || hover || focused || document.hidden || document.body.classList.contains('lb-open') || document.body.classList.contains('upload-viewing')) return;
    roomElapsed += elapsed; photoElapsed += elapsed;
    if (slides.length > 1 && roomElapsed >= 10000) changeRoom(current + 1);
    else if (photoElapsed >= 3000) changePhoto(1);
  }, 250);
  paint(); announce();
})();
