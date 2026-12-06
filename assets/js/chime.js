/* chime.js — short confirmation chime, generated with Web Audio (v0.23.5).
   No sound files, no CDN: works offline. Browsers that block autoplay call the
   onFail callback so the page can offer a tap-to-hear button instead. */
(function () {
  var ctx = null;
  function note(c, freq, at, dur, gain) {
    var o = c.createOscillator(), g = c.createGain();
    o.type = 'sine';
    o.frequency.value = freq;
    g.gain.setValueAtTime(0.0001, at);
    g.gain.exponentialRampToValueAtTime(gain, at + 0.02);
    g.gain.exponentialRampToValueAtTime(0.0001, at + dur);
    o.connect(g); g.connect(c.destination);
    o.start(at); o.stop(at + dur + 0.02);
  }
  function play(onFail) {
    try {
      var AC = window.AudioContext || window.webkitAudioContext;
      if (!AC) { if (onFail) onFail(); return; }
      ctx = ctx || new AC();
      var run = function () {
        var t = ctx.currentTime + 0.02;
        note(ctx, 659.25, t, 0.16, 0.18);        // E5
        note(ctx, 880.00, t + 0.14, 0.20, 0.16); // A5
        note(ctx, 1318.51, t + 0.30, 0.34, 0.12); // E6
      };
      if (ctx.state === 'suspended') {
        var p = ctx.resume();
        if (p && p.then) p.then(run).catch(function () { if (onFail) onFail(); });
        else run();
      } else run();
    } catch (e) { if (onFail) onFail(); }
  }
  window.EAVChime = play;
})();
