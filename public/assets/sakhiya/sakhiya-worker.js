/* Sakhiya v2b narration worker for Nishkarsha News.
 *
 * Runs the real Sakhiya-New v2b Nepali TTS pipeline (text normaliser -> G2P -> per-token prosody -> 9.7M INT8 ONNX
 * single-graph model, 24 kHz) entirely on the reader's device, off the main thread, so scrolling and tapping never block.
 *
 *  - Everything (engine, model, lexicon) is self-hosted and kept in the Cache Storage, so it downloads once and then
 *    works offline.
 *  - Text arrives sentence by sentence; each sentence is returned as soon as it is ready (streaming). All sentences use the
 *    same voice controls, the same loudness and a fixed pause hierarchy, so the voice stays steady through a long story.
 */
'use strict';
self.window = self;

var BASE = '', VER = '', CACHE = '';
var MANIFEST = [   // [path, decoded bytes (for the progress bar), content type]
  ['engine/ort.wasm.min.js', 49026, 'text/javascript'],
  ['engine/ort-wasm-simd-threaded.mjs', 24618, 'text/javascript'],
  ['engine/ort-wasm-simd-threaded.wasm', 11246032, 'application/wasm'],
  ['engine/g2p.js', 34699, 'text/javascript'],
  ['engine/voca_frontend.js', 26779, 'text/javascript'],
  ['engine/prosody.js', 14894, 'text/javascript'],
  ['engine/tts.js', 37488, 'text/javascript'],
  ['model/v2b/config.json', 1355, 'application/json'],
  ['model/v2b/frontend.json', 3973383, 'application/json'],
  ['model/v2b/model.int8.onnx', 10503489, 'application/octet-stream']
];
var TOTAL = MANIFEST.reduce(function (a, m) { return a + m[1]; }, 0);
var SPEAKER = 2, BASE_RATE = 1.12;   // v2b ships the Sakhiya voice as speaker 2; 1.12 is the tempo the v2b family is tuned for
/* Steady news-reader voice.  Every sentence is synthesised with IDENTICAL voice controls, so the reader sounds like the same
 * person from the first paragraph to the last (earlier builds gave each sentence its own pitch/tempo offset, which made the voice
 * rise and fall in a repeating pattern in every paragraph).  PITCH_SCALE narrows the intonation range: at the Studio default of 1.12
 * every sentence began ~7 semitones above the voice's centre (325 Hz vs 210 Hz); at 0.55 it begins ~4 semitones above, which reads
 * as a calm bulletin voice. */
var PITCH_SHIFT = -0.02, PITCH_SCALE = 0.55, TARGET_RMS = 0.085, LIMIT_KNEE = 0.8;

var mem = {};            // in-memory fallback when Cache Storage is unavailable
var tts = null, loaded = {};

function post(m, tr) { self.postMessage(m, tr || []); }
function abs(path) { return new URL(path, BASE).href + '?v=' + encodeURIComponent(VER); }

async function openCache() { return (typeof caches !== 'undefined') ? caches.open(CACHE) : null; }

async function download(m, c, onBytes) {
  var url = abs(m[0]), hit = c ? await c.match(url) : null;
  if (hit || (!c && mem[m[0]])) { onBytes(m[1] - (loaded[m[0]] || 0)); loaded[m[0]] = m[1]; return; }
  var r = await fetch(url, { credentials: 'same-origin' });
  if (!r.ok) throw new Error('HTTP ' + r.status + ' ' + m[0]);
  var parts = [], got = 0;
  if (r.body && r.body.getReader) {
    var rd = r.body.getReader();
    for (;;) { var s = await rd.read(); if (s.done) break; parts.push(s.value); got += s.value.length; onBytes(s.value.length); loaded[m[0]] = got; }
  } else { var ab = await r.arrayBuffer(); parts.push(new Uint8Array(ab)); got = ab.byteLength; onBytes(got); loaded[m[0]] = got; }
  var blob = new Blob(parts, { type: m[2] });
  if (c) await c.put(url, new Response(blob, { headers: { 'content-type': m[2] } })); else mem[m[0]] = blob;
}

async function asset(path) {   // -> Response from the on-device cache
  var m = MANIFEST.find(function (x) { return x[0] === path; }), c = await openCache();
  if (c) { var r = await c.match(abs(path)); if (r) return r; }
  else if (mem[path]) return new Response(mem[path], { headers: { 'content-type': m ? m[2] : 'application/octet-stream' } });
  if (m) { await download(m, c, function () {}); return asset(path); }
  throw new Error('missing asset ' + path);
}

async function fetchAll() {
  var c = await openCache(), done = 0, last = 0;
  if (c) { try { var ks = await caches.keys(); await Promise.all(ks.filter(function (k) { return k.indexOf('sakhiya-v2b-') === 0 && k !== CACHE; }).map(function (k) { return caches.delete(k); })); } catch (e) {} }
  function onBytes(n) { done += n; var now = Date.now(); if (now - last > 120 || done >= TOTAL) { last = now; post({ t: 'progress', phase: 'download', pct: Math.min(1, done / TOTAL) }); } }
  // The big files stream in parallel with the small ones; nothing is half-cached because each entry is written whole.
  await Promise.all(MANIFEST.map(function (m) { return download(m, c, onBytes); }));
}

async function loadScript(path) {
  var t = await (await asset(path)).text();
  importScripts(URL.createObjectURL(new Blob([t + '\n//# sourceURL=sakhiya/' + path], { type: 'text/javascript' })));
}

async function init(msg) {
  BASE = msg.base; VER = msg.ver; CACHE = 'sakhiya-v2b-' + VER;
  var t0 = Date.now();
  await fetchAll();
  post({ t: 'progress', phase: 'init', pct: 1 });
  // every request the engine makes under BASE is answered from the on-device cache
  var realFetch = self.fetch.bind(self);
  self.fetch = function (input, init2) {
    var u = typeof input === 'string' ? input : (input && input.url) || '';
    if (u.indexOf(BASE) === 0) return asset(u.slice(BASE.length).split('?')[0]);
    return realFetch(input, init2);
  };
  self.MC = { get: async function (url) { return (await asset(url.slice(BASE.length).split('?')[0])).arrayBuffer(); } };
  self.SAKHIYA_WASM_PATHS = {
    mjs: URL.createObjectURL(await (await asset('engine/ort-wasm-simd-threaded.mjs')).blob()),
    wasm: URL.createObjectURL(await (await asset('engine/ort-wasm-simd-threaded.wasm')).blob())
  };
  await loadScript('engine/ort.wasm.min.js');
  for (var f of ['g2p.js', 'voca_frontend.js', 'prosody.js', 'tts.js']) await loadScript('engine/' + f);
  // Latin letters fall back to Sakhiya's lexicon + rule transliterator (the 20 MB neural transliterator of the Studio is not shipped)
  self.SK.normalizeAsync = async function (text, lang) { return self.SK.normalize(self.SK.expand(text), lang); };
  await self.SK.load(BASE + 'model/v2b/frontend.json');
  tts = new self.SakhiyaWeb();
  await tts.init('tiny', BASE + 'model/v2b/');
  post({ t: 'ready', ms: Date.now() - t0, sr: tts.cfg.sample_rate });
}

function clamp(v, lo, hi) { return Math.min(hi, Math.max(lo, v)); }
function noise(n, seed, lp) {   // deterministic coloured noise (same generator as prosody.js)
  var o = new Float32Array(n), s = seed >>> 0 || 1, y = 0;
  for (var i = 0; i < n; i++) { s ^= s << 13; s >>>= 0; s ^= s >>> 17; s ^= s << 5; s >>>= 0; y += lp * ((s / 2147483648) - 1 - y); o[i] = y; }
  return o;
}

function pauseMs(kind, words, paraEnd) {   // fixed pause hierarchy (no per-sentence jitter): sentence < question / exclamation < paragraph
  var ms = paraEnd ? 820 : (kind === 'q' ? 300 : (kind === 'excl' ? 280 : 250));
  if (!paraEnd && words >= 14) ms += 70;
  return ms;
}
function soften(x) {   // transparent soft limiter: leaves everything below the knee untouched, never rescales a whole sentence
  var ax = Math.abs(x);
  if (ax <= LIMIT_KNEE) return x;
  var o = LIMIT_KNEE + (0.97 - LIMIT_KNEE) * Math.tanh((ax - LIMIT_KNEE) / (0.97 - LIMIT_KNEE));
  return x < 0 ? -o : o;
}

async function speak(j) {
  var SK = self.SK, sr = tts.cfg.sample_rate, w, i;
  try {
    var r = await tts.say(j.text, {
      lang: 'ne', spk: SPEAKER, style: 'neutral', _long: false, plan_index: 0,
      rate: BASE_RATE * j.speed, pitch_shift: PITCH_SHIFT, pitch_scale: PITCH_SCALE, energy_scale: 1.0, pause_scale: 1.0
    });
    w = r.wav;
  } catch (e) { w = new Float32Array(0); }
  if (!w || w.length < 64) w = new Float32Array(Math.round(0.15 * sr));
  else {
    // trim silence, bring EVERY sentence to the same loudness (no carry-over from the previous one), soft edges
    var a0 = 0, a1 = w.length, pk0 = 1e-6;
    for (i = 0; i < w.length; i++) { var v = Math.abs(w[i]); if (v > pk0) pk0 = v; }
    var th = pk0 * 0.01;
    while (a0 < a1 && Math.abs(w[a0]) < th) a0++;
    while (a1 > a0 && Math.abs(w[a1 - 1]) < th) a1--;
    a0 = Math.max(0, a0 - Math.round(0.025 * sr)); a1 = Math.min(w.length, a1 + Math.round(0.09 * sr));
    w = w.slice(a0, a1);
    var e = 0; for (i = 0; i < w.length; i++) e += w[i] * w[i];
    var rms = Math.sqrt(e / Math.max(1, w.length)) + 1e-9, g = clamp(TARGET_RMS / rms, 0.5, 2.0);
    var nf = Math.min(Math.round(0.045 * sr), w.length >> 1), ni = Math.min(Math.round(0.006 * sr), w.length >> 1);
    for (i = 0; i < w.length; i++) w[i] = soften(w[i] * g);
    for (i = 0; i < nf; i++) w[w.length - 1 - i] *= 0.5 - 0.5 * Math.cos(Math.PI * i / nf);
    for (i = 0; i < ni; i++) w[i] *= 0.5 - 0.5 * Math.cos(Math.PI * i / ni);
  }
  var gap = 0, seg = null;
  if (!j.last) {
    var words = j.text.split(/\s+/).length;
    gap = Math.round(pauseMs(j.kind, words, j.paraEnd) * sr / 1000); seg = new Float32Array(gap);
    if (j.paraEnd) {   // a soft breath between paragraphs only
      var bl = Math.round(0.34 * sr), amp = Math.pow(10, -40 / 20) * 3.2, nz = noise(bl, 17 + j.k, 0.35), st = gap - bl - Math.round(0.08 * sr);
      if (st > 0) for (var q = 0; q < bl; q++) { var t = q / bl, env = Math.pow(t < 0.55 ? 0.5 - 0.5 * Math.cos(Math.PI * t / 0.55) : 0.5 + 0.5 * Math.cos(Math.PI * (t - 0.55) / 0.45), 1.5); seg[st + q] += nz[q] * env * amp; }
    }
  }
  var out = new Float32Array(w.length + gap); out.set(w, 0); if (seg) out.set(seg, w.length);
  post({ t: 'audio', gen: j.gen, idx: j.idx, pcm: out, sr: sr, speechSamples: w.length }, [out.buffer]);
}

var chain = Promise.resolve(), newestGen = 0;
self.onmessage = function (ev) {
  var m = ev.data;
  if (m.t === 'init') init(m).catch(function (e) { post({ t: 'error', where: 'init', message: String((e && e.message) || e) }); });
  else if (m.t === 'speak') {
    newestGen = Math.max(newestGen, m.gen);
    // one sentence at a time through the ONNX session; jobs the listener has already jumped past are dropped unrun
    chain = chain.then(function () { if (m.gen < newestGen) return; return speak(m); })
      .catch(function (e) { post({ t: 'error', where: 'speak', gen: m.gen, idx: m.idx, message: String((e && e.message) || e) }); });
  }
};
