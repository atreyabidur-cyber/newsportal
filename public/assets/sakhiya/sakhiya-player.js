/* Sakhiya news reader for Nishkarsha News ("यो समाचार सुन्नुहोस्").
 * Speech is synthesised in the worker sentence by sentence; playback begins only after the complete story is ready.
 * Nothing is downloaded until the reader taps the button.
 */
(function () {
  'use strict';
  var root = document.querySelector('[data-sakhiya-reader]');
  if (!root) return;

  /* ---------- capability gate: unsupported / very weak devices simply never see the button ---------- */
  var AC = window.AudioContext || window.webkitAudioContext;
  function simd() { try { return WebAssembly.validate(new Uint8Array([0, 97, 115, 109, 1, 0, 0, 0, 1, 5, 1, 96, 0, 1, 123, 3, 2, 1, 0, 10, 10, 1, 8, 0, 65, 0, 253, 15, 253, 98, 11])); } catch (e) { return false; } }
  function lookbehind() { try { new RegExp('(?<=a)b'); return true; } catch (e) { return false; } }   // the engine's text rules need it (Chrome 62+, Safari 16.4+, Firefox 78+)
  if (!(window.Worker && window.WebAssembly && window.Promise && AC && simd() && lookbehind()) || (navigator.deviceMemory && navigator.deviceMemory < 1)) { if (root.parentNode) root.parentNode.removeChild(root); return; }

  var BASE = new URL(root.getAttribute('data-base') || '/assets/sakhiya/', location.href).href;
  var VER = root.getAttribute('data-ver') || '1';
  var REV = root.getAttribute('data-rev') || VER;   // worker script revision: a code fix reaches readers at once without re-downloading the 14 MB voice
  var CACHE = 'sakhiya-v2b-' + VER;
  var DOWNLOAD_MB = 14;
  var SPEEDS = [0.85, 1, 1.15, 1.3];
  var DIG = '०१२३४५६७८९';
  function ne(n) { return String(n).replace(/\d/g, function (d) { return DIG[d]; }); }

  var S = {
    status: 'idle', segs: [], cum: [], total: 0, cur: -1, next: 0, gen: 0, busy: false, ready: false, worker: null,
    ctx: null, out: null, audio: null, nextStart: 0, pieces: {}, speed: 1, dl: 0, idleT: 0, wantPlay: false, cached: null, sr: 24000
  };
  S.buffers = []; S.prepared = false; S.bufferSpeed = null;
  try { var sv = parseFloat(localStorage.getItem('sk-speed')); if (SPEEDS.indexOf(sv) >= 0) S.speed = sv; } catch (e) {}

  /* ---------- UI ---------- */
  var ICON = {
    play: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l11-6.5z"/></svg>',
    pause: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.5 5h4v14h-4zM13.5 5h4v14h-4z"/></svg>',
    prev: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6h2.2v12H6zM9.6 12l8.4-6v12z"/></svg>',
    next: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15.8 6H18v12h-2.2zM6 18V6l8.4 6z"/></svg>',
    close: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.5 6.5l11 11M17.5 6.5l-11 11" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" fill="none"/></svg>',
    wave: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10v4M8 7v10M12 4v16M16 8v8M20 10.5v3" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" fill="none"/></svg>',
    again: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5a7 7 0 1 0 6.6 9.3h-2.2A5 5 0 1 1 12 7c1.4 0 2.6.6 3.5 1.5L13 11h6V5l-2.2 2.2A7 7 0 0 0 12 5z"/></svg>'
  };
  root.className = 'sk-reader';
  root.innerHTML =
    '<div class="sk-card"><div class="sk-row">' +
      '<button type="button" class="sk-main" aria-label="यो समाचार सुन्नुहोस्"><span class="sk-ico"></span><span class="sk-spin" aria-hidden="true"></span></button>' +
      '<div class="sk-meta"><strong class="sk-title">यो समाचार सुन्नुहोस्</strong><span class="sk-sub"></span></div>' +
      '<div class="sk-extra">' +
        '<button type="button" class="sk-btn sk-prev" aria-label="अघिल्लो अनुच्छेद">' + ICON.prev + '</button>' +
        '<button type="button" class="sk-btn sk-next" aria-label="अर्को अनुच्छेद">' + ICON.next + '</button>' +
        '<button type="button" class="sk-btn sk-speed" aria-label="बोल्ने गति"></button>' +
        '<button type="button" class="sk-btn sk-close" aria-label="बन्द गर्नुहोस्">' + ICON.close + '</button>' +
      '</div>' +
    '</div>' +
    '<div class="sk-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-label="समाचार प्रगति"><i></i></div>' +
    '<p class="sk-note" role="status" aria-live="polite"></p></div>';
  var $ = function (s) { return root.querySelector(s); };
  var card = $('.sk-card'), el = { main: $('.sk-main'), ico: $('.sk-ico'), title: $('.sk-title'), sub: $('.sk-sub'), bar: $('.sk-bar'), fill: $('.sk-bar i'), note: $('.sk-note'), speed: $('.sk-speed'), prev: $('.sk-prev'), next: $('.sk-next'), close: $('.sk-close') };
  root.hidden = false;

  /* ---------- article text -> sentences ---------- */
  function clean(t, skipDateline) {
    t = t.replace(/<[^>]*>/g, ' ').replace(/\*\*/g, '').replace(/https?:\/\/\S+/g, ' ').replace(/\[\d+\]/g, '').replace(/[\u200b\u00a0]+/g, ' ');
    if (skipDateline) t = t.replace(/^\s*[\u0900-\u097F][\u0900-\u097F\s।-]{0,30}\/\s*/u, '');
    return t.replace(/\s+/g, ' ').trim();
  }
  function collect() {
    var art = root.closest('article') || document, blocks = [], h1 = art.querySelector('h1'), body = art.querySelector('.article-body');
    if (h1) blocks.push([h1, true]);
    if (body) {
      var nodes = body.querySelectorAll('p,h2,h3,h4,li,blockquote');
      var skipSel = 'figure,figcaption,table,.wp-caption,.audio-box,.sk-reader,.article-share,.daily-quiz,script,style,iframe,noscript';
      for (var i = 0; i < nodes.length; i++) {
        var n = nodes[i];
        if (n.closest(skipSel)) continue;
        if ((n.tagName === 'BLOCKQUOTE' && n.querySelector('p,li')) || (n.tagName === 'LI' && n.querySelector('p'))) continue;       // its paragraphs are read on their own
        blocks.push([n, /^H\d$/.test(n.tagName)]);
      }
      if (blocks.length <= 1) {   // no real paragraphs found (e.g. Gmail paste = nested <div>s only) -> read the leaf divs
        var leaves = body.querySelectorAll('div');
        for (var L = 0; L < leaves.length; L++) {
          var d = leaves[L];
          if (d.children.length) continue;                                  // leaf only, so nothing is read twice
          if (d.closest(skipSel)) continue;
          blocks.push([d, false]);
        }
      }
    }
    var segs = [], pi = 0, firstParagraph = true;
    for (var b = 0; b < blocks.length; b++) {
      var isParagraph = blocks[b][0].tagName === 'P';
      var text = clean(blocks[b][0].textContent || '', isParagraph && firstParagraph);
      if (isParagraph) firstParagraph = false;
      if (!/[\u0900-\u097F\w]/.test(text)) continue;
      if (!/[।॥.?!]["'”’)]?$/.test(text)) text += '।';
      var sents = text.replace(/([।॥]+|[.?!]+(?=\s|$))\s*/g, '$1\u0001').split('\u0001').map(function (s) { return s.trim(); }).filter(function (s) { return /[\u0900-\u097F\w]/.test(s); });
      for (var s = 0; s < sents.length; s++) {
        var t = sents[s];
        segs.push({ text: t, el: blocks[b][0], pi: pi, si: s, n: sents.length, paraEnd: s === sents.length - 1, kind: /\?$/.test(t) ? 'q' : (/!$/.test(t) ? 'excl' : 'sent'), k: segs.length });
      }
      pi++;
    }
    S.segs = segs; S.cum = []; var c = 0;
    for (var q = 0; q < segs.length; q++) { c += segs[q].text.length; S.cum.push(c); }
    S.total = c || 1;
  }
  function estimateMinutes() {
    var art = root.closest('article') || document, body = art.querySelector('.article-body'), w = body ? (body.textContent || '').trim().split(/\s+/).length : 0;
    return Math.max(1, Math.round(w / 160 / Math.max(S.speed, 0.5)));
  }

  /* ---------- render ---------- */
  function render() {
    var st = S.status, busy = st === 'loading' || st === 'buffering';
    root.setAttribute('data-state', st);
    var active = st !== 'idle';
    if (active !== root.classList.contains('sk-active')) {   // the card floats over the page while listening; keep its slot so the story never jumps
      root.style.height = active ? card.offsetHeight + 'px' : '';
      root.classList.toggle('sk-active', active); document.documentElement.classList.toggle('sk-has-bar', active);
    }
    el.ico.innerHTML = st === 'playing' ? ICON.pause : (st === 'ended' ? ICON.again : (st === 'paused' || st === 'error' || st === 'idle' ? ICON.play : ICON.wave));
    el.main.setAttribute('aria-label', st === 'playing' ? 'रोक्नुहोस्' : (st === 'ended' ? 'फेरि सुन्नुहोस्' : 'सुन्नुहोस्'));
    el.main.setAttribute('aria-busy', busy ? 'true' : 'false');
    el.main.disabled = st === 'loading' || st === 'buffering';
    var sub = '', title = 'यो समाचार सुन्नुहोस्', note = '', pct = null;
    if (st === 'idle') { sub = 'सखिया आवाजमा · लगभग ' + ne(estimateMinutes()) + ' मिनेट'; if (S.cached === false) note = 'पहिलो पटक मात्र करिब ' + ne(DOWNLOAD_MB) + ' MB डाउनलोड हुन्छ। त्यसपछि इन्टरनेट नभए पनि सुन्न मिल्छ।'; }
    else if (st === 'loading') { title = 'सखिया तयार हुँदैछ'; sub = S.dl < 1 ? 'आवाज डाउनलोड हुँदैछ · ' + ne(Math.round(S.dl * 100)) + '%' : 'आवाज खोल्दै…'; pct = S.dl < 1 ? S.dl : null; }
    else if (st === 'buffering') { title = 'समाचार तयार हुँदैछ'; sub = 'प्ले सुरु हुनुअघि पूरा समाचार तयार गरिँदैछ · ' + ne(S.segs.length ? Math.round(S.next / S.segs.length * 100) : 0) + '%'; pct = S.segs.length ? S.next / S.segs.length : 0; }
    else if (st === 'playing' || st === 'paused') { title = st === 'playing' ? 'सुन्दै हुनुहुन्छ' : 'रोकिएको'; sub = 'सखिया · ' + ne(Math.max(1, S.cur + 1)) + '/' + ne(S.segs.length) + ' वाक्य'; pct = S.cur < 0 ? 0 : S.cum[S.cur] / S.total; }
    else if (st === 'ended') { title = 'समाचार समाप्त'; sub = 'फेरि सुन्न थिच्नुहोस्'; pct = 1; }
    else if (st === 'error') { title = 'सुनाउन सकिएन'; sub = 'फेरि प्रयास गर्न थिच्नुहोस्'; note = S.err || 'इन्टरनेट वा उपकरणको समस्या भयो।'; }
    el.title.textContent = title; el.sub.textContent = sub; el.note.textContent = note; el.note.hidden = !note;
    el.speed.textContent = (S.speed === 1 ? '१' : ne(String(S.speed))) + '×';
    el.bar.hidden = pct === null && st !== 'loading';
    el.fill.style.transform = 'scaleX(' + (pct === null ? 0 : Math.max(0, Math.min(1, pct))) + ')';
    el.fill.className = pct === null && st === 'loading' ? 'sk-indet' : '';
    el.bar.setAttribute('aria-valuenow', pct === null ? '' : String(Math.round(pct * 100)));
    el.prev.disabled = el.next.disabled = !S.prepared;
    el.speed.disabled = !S.prepared && (st === 'loading' || st === 'buffering');
  }
  function setStatus(s, err) { S.status = s; S.err = err || ''; render(); setSession(); }

  /* ---------- reading position ---------- */
  var hl = null;
  function highlight(seg) {
    var e = seg ? seg.el : null;
    if (e === hl) return;
    if (hl) hl.classList.remove('sk-now');
    hl = e;
    if (e) e.classList.add('sk-now');
  }
  /* ---------- audio graph ---------- */
  function ensureAudio() {
    if (S.ctx) return;
    try { S.ctx = new AC({ latencyHint: 'playback', sampleRate: 24000 }); } catch (e) { S.ctx = new AC(); }
    S.out = S.ctx.destination;
    // Routing through a media element makes lock-screen / notification controls and background playback work on phones
    if (S.ctx.createMediaStreamDestination && window.Audio) {
      try {
        var d = S.ctx.createMediaStreamDestination(), a = new Audio();
        a.srcObject = d.stream; a.setAttribute('playsinline', ''); S.audio = a; S.out = d;
        a.addEventListener('pause', function () { if (S.status === 'playing' && !S.pausing) pause(); });
        var pr = a.play(); if (pr && pr.catch) pr.catch(function () { S.audio = null; S.out = S.ctx.destination; });
      } catch (e) { S.audio = null; S.out = S.ctx.destination; }
    }
  }
  function stopSources(fromIdx) {
    Object.keys(S.pieces).forEach(function (k) {
      var p = S.pieces[k]; if (+k < fromIdx) return;
      if (p.src) { p.src.onended = null; try { p.src.stop(); } catch (e) {} try { p.src.disconnect(); } catch (e) {} }
      delete S.pieces[k];
    });
  }

  /* ---------- worker ---------- */
  function startWorker() {
    if (S.worker) return;
    var w;
    try { w = new Worker(BASE + 'sakhiya-worker.js?r=' + encodeURIComponent(REV)); } catch (e) { return fail('इस ब्राउजरमा आवाज चल्न सकेन।'); }
    S.worker = w; S.ready = false; S.dl = S.cached ? 1 : 0;
    w.onmessage = function (ev) {
      var m = ev.data;
      if (m.t === 'progress') { if (m.phase === 'download') { S.dl = m.pct; if (S.status === 'loading') render(); } }
      else if (m.t === 'ready') { S.ready = true; S.sr = m.sr || 24000; if (S.wantPlay) { if (S.status === 'loading') setStatus('buffering'); pump(); } }
      else if (m.t === 'audio') onAudio(m);
      else if (m.t === 'error') {
        if (m.where === 'init') { killWorker(); fail('आवाज तयार गर्न सकिएन — इन्टरनेट जाँचेर फेरि प्रयास गर्नुहोस्।'); }
        else if (m.gen === S.gen) {
          S.busy = false; storeBuffer(m.idx, new Float32Array(Math.round(0.15 * S.sr))); S.next = Math.max(S.next, m.idx + 1);
          if (S.next >= S.segs.length) startPrepared(0); else { render(); pump(); }
        }
      }
    };
    w.onerror = function () { killWorker(); fail('आवाज चलाउन सकिएन।'); };
    w.postMessage({ t: 'init', base: BASE, ver: VER });
  }
  function killWorker() { if (S.worker) { try { S.worker.terminate(); } catch (e) {} } S.worker = null; S.ready = false; S.busy = false; }
  function fail(msg) { S.wantPlay = false; stopSources(0); if (S.ctx && S.ctx.state === 'running') S.ctx.suspend(); setStatus('error', msg); }
  function armIdle() { clearTimeout(S.idleT); S.idleT = setTimeout(function () { if (S.status !== 'playing' && S.status !== 'buffering') killWorker(); }, 90000); }   // free ~100+ MB of RAM when not listening

  function pump() {
    if (!S.ready || !S.worker || S.busy || !S.wantPlay) return;
    if (S.next >= S.segs.length) return;
    var g = S.segs[S.next];
    S.busy = true;
    S.worker.postMessage({ t: 'speak', gen: S.gen, idx: S.next, text: g.text, kind: g.kind, k: g.k, si: g.si, n: g.n, paraEnd: g.paraEnd, last: S.next === S.segs.length - 1, speed: S.speed, reset: S.resetGain });
    S.resetGain = false;
  }

  function onAudio(m) {
    if (m.gen !== S.gen) return;                                  // stale (user jumped / changed speed meanwhile)
    S.busy = false;
    storeBuffer(m.idx, m.pcm);
    S.next = m.idx + 1;
    if (S.next >= S.segs.length) startPrepared(0);
    else { render(); pump(); }
  }
  function storeBuffer(idx, pcm) {
    var buf = S.ctx.createBuffer(1, pcm.length, S.sr);
    if (buf.copyToChannel) buf.copyToChannel(pcm, 0); else buf.getChannelData(0).set(pcm);
    S.buffers[idx] = buf;
  }
  function startPrepared(idx) {
    if (S.buffers.length < S.segs.length) return;
    for (var check = 0; check < S.segs.length; check++) if (!S.buffers[check]) return;
    if (S.ctx.state === 'suspended') S.ctx.resume();
    if (S.audio && S.audio.paused) { var playAudio = S.audio.play(); if (playAudio && playAudio.catch) playAudio.catch(function () {}); }
    stopSources(0); S.nextStart = S.ctx.currentTime + 0.08;
    for (var i = idx; i < S.segs.length; i++) {
      var buf = S.buffers[i], src = S.ctx.createBufferSource(), start = S.nextStart;
      src.buffer = buf; src.connect(S.out); src.onended = (function (index) { return function () { onEnded(index); }; })(i);
      src.start(start);
      S.pieces[i] = { src: src, start: start, end: start + buf.duration };
      S.nextStart += buf.duration;
    }
    S.prepared = true; S.bufferSpeed = S.speed; S.cur = idx; S.wantPlay = true;
    setStatus('playing'); showCurrent(idx);
  }
  function showCurrent(idx) { S.cur = idx; highlight(S.segs[idx]); render(); setSession(); }
  function onEnded(idx) {
    delete S.pieces[idx];
    if (idx >= S.segs.length - 1) return finish();
    if (S.pieces[idx + 1]) showCurrent(idx + 1);
    else if (S.status === 'playing') { S.cur = idx; setStatus('error', 'समाचारको अडियो पूरा तयार हुन सकेन। फेरि प्रयास गर्नुहोस्।'); }
    pump();
  }
  function finish() { S.wantPlay = false; highlight(null); setStatus('ended'); S.cur = S.segs.length - 1; render(); armIdle(); }

  /* ---------- transport ---------- */
  function begin(idx) {   // (re)start the stream at sentence idx
    S.gen++; S.busy = false; stopSources(0); S.nextStart = 0; S.cur = idx; S.resetGain = true; S.wantPlay = true;
    if (S.ctx.state === 'suspended') S.ctx.resume();
    if (S.audio && S.audio.paused) { var p = S.audio.play(); if (p && p.catch) p.catch(function () {}); }
    clearTimeout(S.idleT);
    if (!S.segs.length) collect();
    if (!S.segs.length) return fail('यो समाचारमा पढ्न मिल्ने पाठ भेटिएन।');
    if (S.prepared && S.bufferSpeed === S.speed) { startPrepared(idx); return; }
    S.prepared = false; S.buffers = []; S.next = 0;
    highlight(S.segs[idx]);
    if (!S.worker) { setStatus('loading'); startWorker(); }
    else if (!S.ready) setStatus('loading');
    else { setStatus('buffering'); pump(); }
  }
  function paraStart(i) { var p = S.segs[i].pi; while (i > 0 && S.segs[i - 1].pi === p) i--; return i; }
  function seekPara(dir) {
    if (!S.prepared || !S.segs.length) return;
    var cur = Math.max(0, S.cur), start = paraStart(cur), target;
    if (dir < 0) target = (cur > start) ? start : (start > 0 ? paraStart(start - 1) : 0);
    else { target = cur; while (target < S.segs.length && S.segs[target].pi === S.segs[cur].pi) target++; if (target >= S.segs.length) return; }
    begin(target);
  }
  function pause() {
    if (S.status !== 'playing') return;
    S.pausing = true; S.wantPlay = false;
    if (S.ctx) S.ctx.suspend();
    if (S.audio) S.audio.pause();
    setTimeout(function () { S.pausing = false; }, 50);
    setStatus('paused'); armIdle();
  }
  function resume() {
    clearTimeout(S.idleT); S.wantPlay = true;
    if (S.prepared) {
      S.ctx.resume(); if (S.audio) { var readyPlay = S.audio.play(); if (readyPlay && readyPlay.catch) readyPlay.catch(function () {}); }
      setStatus('playing'); return;
    }
    if (!S.worker) { S.ready = false; setStatus('loading'); startWorker(); S.ctx.resume(); if (S.audio) S.audio.play().catch(function () {}); return; }
    S.ctx.resume(); if (S.audio) { var p = S.audio.play(); if (p && p.catch) p.catch(function () {}); }
    setStatus(S.cur >= 0 && S.pieces[S.cur] ? 'playing' : 'buffering'); pump();
  }
  function stop() {
    S.gen++; S.wantPlay = false; S.busy = false; stopSources(0); S.nextStart = 0; S.cur = -1; highlight(null);
    if (S.ctx) S.ctx.suspend(); if (S.audio) S.audio.pause();
    setStatus('idle'); armIdle();
  }
  function setSpeed() {
    S.speed = SPEEDS[(SPEEDS.indexOf(S.speed) + 1) % SPEEDS.length];
    try { localStorage.setItem('sk-speed', String(S.speed)); } catch (e) {}
    if (S.status === 'playing' || S.status === 'paused') begin(0);
    render();
  }

  /* ---------- button wiring ---------- */
  el.main.addEventListener('click', function () {
    ensureAudio();                                  // inside the tap: unlocks audio on iOS / Android
    var st = S.status;
    if (st === 'idle' || st === 'error' || st === 'ended') {
      if (st === 'idle' && S.cached === false && navigator.connection && navigator.connection.saveData && !window.confirm('डाटा बचत मोड खुला छ। सखियाको आवाज (करिब ' + ne(DOWNLOAD_MB) + ' MB) एक पटक डाउनलोड गर्ने?')) return;
      begin(0);
    }
    else if (st === 'playing') pause();
    else if (st === 'paused') resume();
  });
  el.prev.addEventListener('click', function () { ensureAudio(); seekPara(-1); });
  el.next.addEventListener('click', function () { ensureAudio(); seekPara(1); });
  el.speed.addEventListener('click', setSpeed);
  el.close.addEventListener('click', stop);
  el.bar.addEventListener('click', function (ev) {
    if (!S.prepared || !S.segs.length || (S.status !== 'playing' && S.status !== 'paused')) return;
    var r = el.bar.getBoundingClientRect(), f = Math.max(0, Math.min(1, (ev.clientX - r.left) / r.width)), target = f * S.total, i = 0;
    while (i < S.cum.length - 1 && S.cum[i] < target) i++;
    ensureAudio(); begin(i);
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && S.status !== 'idle') stop();
  });

  /* ---------- lock screen / notification controls ---------- */
  function setSession() {
    if (!('mediaSession' in navigator)) return;
    try {
      var h1 = document.querySelector('article h1');
      if (window.MediaMetadata && !S.metaSet && S.status !== 'idle') {
        navigator.mediaSession.metadata = new MediaMetadata({ title: h1 ? h1.textContent.trim() : document.title, artist: 'सखिया · निष्कर्ष न्यूज', album: 'समाचार वाचन', artwork: [{ src: '/assets/niskarsha-logo-2026.png', sizes: '512x512', type: 'image/png' }] });
        S.metaSet = true;
        navigator.mediaSession.setActionHandler('play', function () { if (S.status === 'paused') resume(); else if (S.status === 'ended') begin(0); });
        navigator.mediaSession.setActionHandler('pause', pause);
        navigator.mediaSession.setActionHandler('previoustrack', function () { seekPara(-1); });
        navigator.mediaSession.setActionHandler('nexttrack', function () { seekPara(1); });
      }
      navigator.mediaSession.playbackState = S.status === 'playing' ? 'playing' : (S.status === 'paused' ? 'paused' : 'none');
    } catch (e) {}
  }

  /* ---------- first paint: is the voice already on this device? ---------- */
  function detectCache() {
    if (typeof caches === 'undefined') { S.cached = false; return render(); }
    var model = new URL('model/v2b/model.int8.onnx', BASE).href + '?v=' + encodeURIComponent(VER);
    caches.has(CACHE).then(function (has) { return has ? caches.open(CACHE).then(function (c) { return c.match(model); }) : null; })
      .then(function (hit) { S.cached = !!hit; if (S.status === 'idle') render(); }, function () { S.cached = false; render(); });
  }
  render();
  (window.requestIdleCallback || function (f) { setTimeout(f, 300); })(detectCache);
  window.addEventListener('pagehide', function () { killWorker(); });
})();
