/* checkin-notify.js — app-style check-in alerts (v0.24.20).
   Reads window.EAV_CHECKIN = { role, chime, items[] } rendered by PHP from
   checkin_notifications_feed(). Each item has pre_at / due_at (unix seconds):
   the bubble appears at 10 minutes before check-in and again at check-in time,
   once per browser session, with an optional chime. Email + persistent stamps
   are handled server-side by checkin-cron.php. */
(function () {
  var cfg = window.EAV_CHECKIN;
  if (!cfg || !cfg.items || !cfg.items.length) return;
  var role = cfg.role === 'admin' ? 'admin' : 'guest';
  var storePrefix = 'eavCheckinFired.v1.' + role + '.';
  var mem = {};

  function seen(id) {
    try { return sessionStorage.getItem(storePrefix + id) === '1'; } catch (e) { return !!mem[id]; }
  }
  function mark(id) {
    mem[id] = 1;
    try { sessionStorage.setItem(storePrefix + id, '1'); } catch (e) {}
  }
  function stack() {
    var el = document.getElementById('eavCkStack');
    if (!el) {
      el = document.createElement('div');
      el.id = 'eavCkStack';
      el.className = 'eav-ck-stack';
      document.body.appendChild(el);
    }
    return el;
  }
  function iconSvg(phase) {
    var paths = phase === 'due'
      ? '<path d="M5 12.5 10 17l9-10"/><path d="M4 20h16"/>'
      : '<path d="M12 3a6 6 0 0 0-6 6c0 5-2 6-2 6h16s-2-1-2-6a6 6 0 0 0-6-6Z"/><path d="M10 20a2.2 2.2 0 0 0 4 0"/>';
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + paths + '</svg>';
  }
  function dismiss(el) {
    if (!el || !el.parentNode) return;
    el.classList.remove('in');
    setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 280);
  }
  function fire(item, phase) {
    var id = item.key + '-' + phase;
    if (seen(id)) return;
    mark(id);
    var isDue = phase === 'due';
    var el = document.createElement('div');
    el.className = 'eav-cknote eav-cknote--' + phase;
    el.setAttribute('role', 'status');

    var ic = document.createElement('span');
    ic.className = 'eav-cknote__ic';
    ic.innerHTML = iconSvg(phase);
    el.appendChild(ic);

    var body = document.createElement('div');
    body.className = 'eav-cknote__body';
    var eyebrow = document.createElement('span');
    eyebrow.className = 'eav-cknote__eyebrow';
    eyebrow.textContent = 'Check-in alert' + (item.ref ? ' · ' + item.ref : '');
    var title = document.createElement('b');
    title.className = 'eav-cknote__title';
    title.textContent = isDue ? (item.title_due || 'Check-in time now') : (item.title_pre || 'Check-in in 10 minutes');
    var text = document.createElement('span');
    text.className = 'eav-cknote__text';
    text.textContent = isDue ? (item.body_due || '') : (item.body_pre || '');
    body.appendChild(eyebrow);
    body.appendChild(title);
    body.appendChild(text);

    if (role === 'admin' && item.ref) {
      var link = document.createElement('a');
      link.className = 'eav-cknote__link';
      link.href = 'bookings.php?q=' + encodeURIComponent(item.ref);
      link.textContent = 'Open booking desk →';
      body.appendChild(link);
    }
    el.appendChild(body);

    var x = document.createElement('button');
    x.type = 'button';
    x.className = 'eav-cknote__x';
    x.setAttribute('aria-label', 'Dismiss notification');
    x.innerHTML = '&times;';
    el.appendChild(x);

    var timer = setTimeout(function () { dismiss(el); }, isDue ? 16000 : 12000);
    x.addEventListener('click', function () { clearTimeout(timer); dismiss(el); });
    el.addEventListener('click', function (ev) {
      if (ev.target && ev.target.closest && ev.target.closest('a')) { clearTimeout(timer); dismiss(el); }
    });

    stack().appendChild(el);
    requestAnimationFrame(function () { el.classList.add('in'); });
    if (cfg.chime !== false && typeof window.EAVChime === 'function') {
      try { window.EAVChime(function () {}); } catch (e) {}
    }
  }
  function parseTs(v) { var n = parseInt(v, 10); return isNaN(n) ? 0 : n * 1000; }
  function check() {
    var now = Date.now();
    cfg.items.forEach(function (item) {
      var pre = parseTs(item.pre_at), due = parseTs(item.due_at);
      if (!pre || !due) return;
      if (now >= due) fire(item, 'due');
      else if (now >= pre) fire(item, 'pre');
    });
  }
  function scheduleNext() {
    var now = Date.now(), next = null;
    cfg.items.forEach(function (item) {
      var times = [parseTs(item.pre_at), parseTs(item.due_at)];
      times.forEach(function (t) {
        if (t && t > now && (next === null || t < next)) next = t;
      });
    });
    if (next !== null) {
      var delay = Math.min(Math.max(next - now + 300, 300), 3600000);
      setTimeout(function () { check(); scheduleNext(); }, delay);
    }
  }

  check();
  scheduleNext();
  setInterval(check, 30000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); });
  window.addEventListener('focus', check);
})();
