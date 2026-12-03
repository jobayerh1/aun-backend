// Breo clip-edit engine. Durations are in BEATS so every cut lands on the music grid.
// CFG = { bpm, theme:'cream'|'night', hook, segs:[{src, in, beats, title, sub, h (window height), zoom:[a,b], origin:'50% 0%', rate}],
//         end:{beats, html}, ribbon? }
(function () {
  const beat = 60 / CFG.bpm, stage = $('stage');
  let T = 0;
  CFG.segs.forEach((s, i) => {
    s.dur = s.beats * beat; s.t0 = T; T += s.dur; s.t1 = T;
    const box = document.createElement('div'); box.className = 'seg';
    box.innerHTML = `<div class="cap bn">${s.kick ? `<div class="kick pill">${s.kick}</div>` : ''}<div class="title">${s.title || ''}</div>
        ${s.sub ? `<div class="sub">${s.sub}</div>` : ''}</div>
      <div class="win" style="height:${s.h || 620}px"><video src="${s.src}" muted playsinline preload="auto"></video></div>`;
    stage.appendChild(box); s.el = box; s.v = box.querySelector('video');
    const h = s.h || 620, top = Math.max(400, (1920 - h - 380) / 2);
    box.querySelector('.win').style.top = top + 'px'; box.querySelector('.cap').style.top = (top + h + 60) + 'px';
    s.v.style.transformOrigin = s.origin || '50% 50%';
    if (s.fit) s.v.style.objectFit = s.fit;
  });
  const e = CFG.end, endEl = $('end');
  endEl.innerHTML = `<div class="inner">${e.html}</div>`;
  e.dur = e.beats * beat; e.t0 = T; T += e.dur;
  window.__DURATION = T;
  if (CFG.hook) $('hook').innerHTML = CFG.hook;
  if (CFG.ribbon) { $('ribbon').innerHTML = CFG.ribbon; $('ribbon').style.display = 'block'; document.body.classList.add('has-ribbon'); }
  const seek = (v, t) => new Promise(r => {
    if (Math.abs(v.currentTime - t) < 0.001 && v.readyState >= 2) return r();
    const done = () => { v.removeEventListener('seeked', done); r(); };
    v.addEventListener('seeked', done); v.currentTime = t;
  });
  const ready = Promise.all(CFG.segs.map(s => new Promise(r => s.v.readyState >= 2 ? r() : s.v.addEventListener('loadeddata', r, { once: true }))));
  window.__render = async function (t) {
    await ready;
    const jobs = [];
    const hk = $('hook'); hk.style.opacity = cl(((CFG.hookEnd || CFG.segs[0].t1) - t) / .2);
    CFG.segs.forEach((s, i) => {
      const on = t >= s.t0 && t < s.t1;
      s.el.style.display = on ? 'block' : 'none';
      if (!on) return;
      const k = (t - s.t0) / s.dur, z = s.zoom || [1.0, 1.06];
      s.v.style.transform = `scale(${z[0] + (z[1] - z[0]) * k})`;
      const w = s.el.querySelector('.win'), pw = eo((t - s.t0) / .3);
      w.style.transform = i === 0 ? '' : `translateY(${(1 - pw) * 60}px) scale(${.94 + .06 * pw})`;
      w.style.opacity = i === 0 ? 1 : cl((t - s.t0) / .12);
      if (i === 0 && t < .05) { const c = s.el.querySelector('.cap'); c.style.opacity = 1; c.style.transform = ''; } else pop(s.el.querySelector('.cap'), t, s.t0 + .05, { d: .4, y: 40, s0: .92 });
      jobs.push(seek(s.v, Math.min(s.in + (t - s.t0) * (s.rate || 1), s.v.duration - 0.05)));
    });
    if (t >= e.t0) {
      const a = eo((t - e.t0) / .4);
      endEl.style.display = 'flex'; endEl.style.opacity = a;
      [...endEl.querySelectorAll('[data-in]')].forEach(x => pop(x, t, e.t0 + parseFloat(x.dataset.in) * beat, { d: .42, y: 50, s0: .9 }));
      const btn = endEl.querySelector('.btn');
      if (btn) { const pb = (t - e.t0) / beat - 3; if (pb > 0) btn.style.transform = `scale(${1 + .05 * Math.pow(Math.max(0, Math.cos(pb * Math.PI)), 6)})`; }
    } else endEl.style.display = 'none';
    await Promise.all(jobs);
  };
})();
