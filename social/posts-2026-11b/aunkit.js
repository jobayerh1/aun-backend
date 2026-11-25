// AUN video-edit engine for render_reel.py: window.__render(t) returns a Promise (frame-accurate video seeks).
// CFG = { bpm, ribbon?, segs:[{src, in, beats, layout:'fill'|'win', pos:'50% 50%', zoom:[from,to], kick, title, sub, hook}],
//         end:{beats, html} }   — every duration is in BEATS, so each cut lands on the music grid.
(function () {
  const cl = (x, a = 0, b = 1) => Math.min(b, Math.max(a, x)), oc = t => 1 - Math.pow(1 - cl(t), 3);
  const back = x => { x = cl(x); const c = 1.6; return 1 + (c + 1) * Math.pow(x - 1, 3) + c * Math.pow(x - 1, 2); };
  const beat = 60 / CFG.bpm;
  const stage = document.getElementById('stage');
  let T = 0;
  CFG.segs.forEach((s, i) => {
    s.dur = s.beats * beat; s.t0 = T; T += s.dur; s.t1 = T;
    const box = document.createElement('div'); box.className = 'seg ' + (s.layout || 'fill');
    box.innerHTML = `<div class="clip"><video src="${s.src}" muted playsinline preload="auto"></video></div>
      ${s.hook ? `<div class="hook">${s.hook}</div>` : ''}
      <div class="cap">${s.kick ? `<div class="kick">${s.kick}</div>` : ''}${s.title ? `<div class="title">${s.title}</div>` : ''}
      ${s.sub ? `<div class="sub">${s.sub}</div>` : ''}</div>`;
    stage.appendChild(box); s.el = box; s.v = box.querySelector('video');
    if (s.pos) s.v.style.objectPosition = s.pos;
  });
  const e = CFG.end, endEl = document.getElementById('end');
  endEl.innerHTML = `<div class="inner">${e.html}</div>`;
  e.dur = e.beats * beat; e.t0 = T; T += e.dur; e.t1 = T;
  window.__DURATION = T;
  if (CFG.ribbon) { const r = document.getElementById('ribbon'); r.innerHTML = CFG.ribbon; r.style.display = 'block'; }
  const seek = (v, t) => new Promise(r => {
    if (Math.abs(v.currentTime - t) < 0.001 && v.readyState >= 2) return r();
    const done = () => { v.removeEventListener('seeked', done); r(); };
    v.addEventListener('seeked', done); v.currentTime = t;
  });
  const ready = Promise.all(CFG.segs.map(s => new Promise(r => s.v.readyState >= 2 ? r() : s.v.addEventListener('loadeddata', r, { once: true }))));
  window.__render = async function (t) {
    await ready;
    const jobs = [];
    CFG.segs.forEach((s, i) => {
      const on = t >= s.t0 && t < s.t1;
      s.el.style.display = on ? 'block' : 'none';
      if (!on) return;
      const k = (t - s.t0) / s.dur, z = s.zoom || [1.0, 1.06];
      s.v.style.transform = `scale(${z[0] + (z[1] - z[0]) * k})`;
      // a quick white "flash" + punch on every cut (except the very first frame)
      const pk = i === 0 ? 1 : oc((t - s.t0) / 0.18);
      s.el.querySelector('.clip').style.filter = i === 0 ? '' : `brightness(${1 + 0.6 * (1 - pk)})`;
      const cap = s.el.querySelector('.cap'), a = back((t - s.t0 - 0.06) / 0.38);
      cap.style.opacity = cl((t - s.t0 - 0.06) / 0.15); cap.style.transform = `translateY(${(1 - a) * 60}px) scale(${0.92 + 0.08 * a})`;
      const hk = s.el.querySelector('.hook');
      if (hk) { const h = back((t - s.t0) / 0.45); hk.style.opacity = cl((t - s.t0) / 0.12); hk.style.transform = `scale(${0.7 + 0.3 * h})`; }
      jobs.push(seek(s.v, s.in + (t - s.t0)));
    });
    const last = CFG.segs[CFG.segs.length - 1];
    if (t >= e.t0) {
      last.el.style.display = 'block'; last.el.querySelector('.cap').style.opacity = 0;
      const lh = last.el.querySelector('.hook'); if (lh) lh.style.opacity = 0;
      jobs.push(seek(last.v, last.in + last.dur - 0.04));
      const a = oc((t - e.t0) / 0.45);
      endEl.style.display = 'flex'; endEl.style.opacity = a;
      [...endEl.querySelectorAll('[data-in]')].forEach(x => {
        const d = parseFloat(x.dataset.in) * beat, q = back((t - e.t0 - d) / 0.42);
        x.style.opacity = cl((t - e.t0 - d) / 0.12); x.style.transform = `translateY(${(1 - q) * 50}px) scale(${0.9 + 0.1 * q})`;
      });
      const btn = endEl.querySelector('.btn');
      if (btn) { const pb = (t - e.t0) / beat; btn.style.transform = `scale(${1 + 0.05 * Math.max(0, Math.cos(pb * Math.PI)) * (pb > 2 ? 1 : 0)})`; }
    } else endEl.style.display = 'none';
    await Promise.all(jobs);
  };
})();
