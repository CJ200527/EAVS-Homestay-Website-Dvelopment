/* chime.js — soft water-droplet confirmation sound, generated with Web Audio (v0.23.7).
   No sound files, no CDN: works offline. play(onFail) returns true when the sound
   was scheduled or is being resumed; if the browser keeps audio blocked (phones
   often leave the context suspended), onFail fires so the page shows a tap-to-hear
   button. A 600 ms guard catches browsers whose resume() promise never settles. */
(function () {
  var ctx = null;
  function drop(c, freq, at, vol) {
    var o = c.createOscillator(), g = c.createGain();
    o.type = 'sine';
    o.frequency.setValueAtTime(freq * 0.72, at);
    o.frequency.exponentialRampToValueAtTime(freq, at + 0.07);
    g.gain.setValueAtTime(0.0001, at);
    g.gain.exponentialRampToValueAtTime(vol, at + 0.012);
    g.gain.exponentialRampToValueAtTime(0.0001, at + 0.34);
    o.connect(g); g.connect(c.destination);
    o.start(at); o.stop(at + 0.36);
    // faint high sparkle makes the drop read as water rather than a beep
    var o2 = c.createOscillator(), g2 = c.createGain();
    o2.type = 'sine';
    o2.frequency.value = freq * 2.02;
    g2.gain.setValueAtTime(0.0001, at);
    g2.gain.exponentialRampToValueAtTime(vol * 0.16, at + 0.01);
    g2.gain.exponentialRampToValueAtTime(0.0001, at + 0.16);
    o2.connect(g2); g2.connect(c.destination);
    o2.start(at); o2.stop(at + 0.18);
  }
  function schedule(c) {
    var t = c.currentTime + 0.03;
    drop(c, 830, t, 0.22);
    drop(c, 1046.5, t + 0.17, 0.15);
    drop(c, 1244.5, t + 0.37, 0.09);
  }
  function play(onFail) {
    var failed = function () { if (onFail) onFail(); };
    try {
      var AC = window.AudioContext || window.webkitAudioContext;
      if (!AC) { failed(); return false; }
      if (!ctx) ctx = new AC();
      if (ctx.state === 'running') { schedule(ctx); return true; }
      var settled = false;
      var guard = setTimeout(function () {
        if (!settled && ctx.state !== 'running') failed();
      }, 600);
      var done = function () {
        settled = true; clearTimeout(guard);
        if (ctx.state === 'running') schedule(ctx); else failed();
      };
      var p = ctx.resume();
      if (p && p.then) p.then(done, done); else done();
      return true;
    } catch (e) { failed(); return false; }
  }
  window.EAVChime = play;
})();
