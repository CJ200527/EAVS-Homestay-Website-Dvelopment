'use strict';
// Dependency-free browser/canvas contract tests; run: node tools/test-receipt.js
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const script = path.join(__dirname, '../assets/js/receipt.js');
assert.ok(fs.existsSync(script), 'Shared receipt exporter must exist');
const listeners = {}, canvases = [], downloads = [], toasts = [], imagePaths = [];
let failExport = false;
const document = {
  addEventListener(type, callback) { listeners[type] = callback; },
  createElement(tag) {
    if (tag === 'a') return { click() { downloads.push({ name: this.download, href: this.href }); } };
    assert.equal(tag, 'canvas');
    const texts = [];
    const context = new Proxy({
      fillText(text) { texts.push(String(text)); },
      measureText(text) { return { width: String(text).length * 8 }; },
      createLinearGradient() { return { addColorStop() {} }; }
    }, { get(target, key) { return key in target ? target[key] : () => {}; } });
    const canvas = { texts, getContext() { return context; }, toDataURL(type) {
      assert.equal(type, 'image/png');
      if (failExport) throw new Error('Canvas export blocked');
      return 'data:image/png;base64,receipt';
    } };
    canvases.push(canvas);
    return canvas;
  }
};
class Image {
  constructor() { this.width = 800; this.height = 600; }
  set src(value) { imagePaths.push(value); queueMicrotask(() => this.onload()); }
}
vm.runInNewContext(fs.readFileSync(script, 'utf8'), {
  document, Image, window: { showToast: (...args) => toasts.push(args) }, console, setTimeout, clearTimeout
}, { filename: script });
function receipt(id, guest, prefix = '') {
  const data = { id: String(id), ref: 'BKNG-' + id, guest, room: 'Room ' + id,
    phone: '+63 917 123 4567', email: guest + '@example.test', ci: 'Dec 8, 2026', co: 'Dec 9, 2026',
    nights: '1', guests: '2', ciT: '2:00 PM', coT: '11:00 AM', total: '₱3,000.00', fee: '₱1,000.00',
    paid: '₱0.00', bal: '₱2,000.00', title: 'Booking confirmation', pending: true,
    balLabel: 'Expected balance', note: 'Payment awaiting verification.', footTitle: 'Booking confirmed.',
    site: "EAV's Homestay", addr: 'Test address', pay: 'Reservation fee via GCash',
    status: 'Confirmed · Awaiting verification', img: prefix + 'assets/room.jpg', logo: prefix + 'assets/logo.jpg' };
  const payload = { textContent: JSON.stringify(data) };
  const root = {
    querySelector(selector) { assert.equal(selector, '[data-receipt-data]'); return payload; },
    get textContent() { throw new Error('History/DOM text must never be exported'); },
    get innerHTML() { throw new Error('History/DOM HTML must never be exported'); }
  };
  const button = { disabled: false, textContent: 'Save as PNG',
    closest(selector) {
      if (selector === '[data-save-receipt]') return button;
      assert.equal(selector, '[data-booking-receipt]'); return root;
    }
  };
  return { button, payload };
}
async function click(button) {
  let prevented = false;
  // Exercise delegation from a nested icon, not just the button itself.
  await listeners.click({ target: { closest(selector) { assert.equal(selector, '[data-save-receipt]'); return button; } },
    preventDefault() { prevented = true; } });
  assert.ok(prevented, 'Export must not submit its containing form');
}
(async () => {
  assert.equal(typeof listeners.click, 'function', 'Export uses delegated clicks');
  const first = receipt(11, 'Alice'), second = receipt(22, 'Bob', '../');
  await click(second.button);
  await click(first.button);
  assert.deepEqual(downloads.map(d => d.name), ['booking-22.png', 'booking-11.png']);
  assert.ok(canvases[0].texts.includes('Bob'));
  assert.ok(!canvases[0].texts.includes('Alice'));
  assert.ok(canvases[1].texts.includes('Alice'));
  assert.deepEqual([canvases[0].width, canvases[0].height], [900, 980]);
  assert.ok(imagePaths.includes('../assets/logo.jpg') && imagePaths.includes('../assets/room.jpg'));
  assert.equal(first.button.disabled, false);
  assert.equal(first.button.textContent, 'Save as PNG');
  console.log('PASS: multiple receipts use their own payload; history is never read; 900x980 canvas preserved');
  failExport = true;
  await click(first.button);
  assert.equal(first.button.disabled, false);
  assert.equal(first.button.textContent, 'Save as PNG');
  assert.equal(toasts.length, 1);
  assert.equal(downloads.length, 2);
  failExport = false;
  await click(first.button);
  assert.equal(downloads.length, 3);
  console.log('PASS: canvas failure restores button, reports error, and allows retry');
  second.payload.textContent = '{broken';
  await click(second.button);
  assert.equal(second.button.disabled, false);
  assert.equal(second.button.textContent, 'Save as PNG');
  assert.equal(toasts.length, 2);
  console.log('PASS: malformed payload also restores button and reports error');
})().catch(error => { console.error(error); process.exitCode = 1; });
