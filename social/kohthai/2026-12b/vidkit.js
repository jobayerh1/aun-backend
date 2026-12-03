// Tiny frame-accurate "video edit" engine for render_reel.py (window.__render(t) may return a Promise).
// CFG = {segs:[{src, in, dur, pos, layout:'square'|'full'|'tall'|'wide', kick, title, sub, chips:[[label,color]]}], end:{dur, title, sub, price, url}}
(function () {
  const cl = (x, a = 0, b = 1) => Math.min(b, Math.max(a, x)), oc = t => 1 - Math.pow(1 - t, 3);
  const stage = document.getElementById('stage');
  let T = 0;
  CFG.segs.forEach((s, i) => {
    s.t0 = T; T += s.dur; s.t1 = T;
    const box = document.createElement('div'); box.className = 'seg ' + (s.layout || 'square'); box.id = 'seg' + i;
    const media = s.img ? `<img src="${s.img}" style="width:100%;height:100%;object-fit:cover;display:block;object-position:${s.pos || '50% 50%'}">`
                        : `<video src="${s.src}" muted playsinline preload="auto" style="object-position:${s.pos || '50% 50%'}"></video>`;
    box.innerHTML = `<div class="clip">${media}</div>${s.badge ? `<div class="badge">${s.badge}</div>` : ''}
      <div class="cap">${s.kick ? `<div class="kick">${s.kick}</div>` : ''}<div class="title">${s.title || ''}</div>
      ${s.sub ? `<div class="sub">${s.sub}</div>` : ''}
      ${s.chips ? `<div class="chips">${s.chips.map(c => `<span class="chip"><i style="background:${c[1]}"></i>${c[0]}</span>`).join('')}</div>` : ''}</div>`;
    stage.appendChild(box); s.el = box; s.v = box.querySelector('video'); s.im = box.querySelector('.clip img');
  });
  const e = CFG.end, endEl = document.getElementById('end');
  e.t0 = T; T += e.dur; e.t1 = T;
  window.__DURATION = T;
  const seek = (v, t) => new Promise(r => {
    if (Math.abs(v.currentTime - t) < 0.001 && v.readyState >= 2) return r();
    const done = () => { v.removeEventListener('seeked', done); r(); };
    v.addEventListener('seeked', done); v.currentTime = t;
  });
  const ready = Promise.all(CFG.segs.map(s => new Promise(r => {
    if (s.im) return s.im.complete ? r() : s.im.addEventListener('load', r, { once: true });
    return s.v.readyState >= 2 ? r() : s.v.addEventListener('loadeddata', r, { once: true });
  })));
  window.__render = async function (t) {
    await ready;
    let jobs = [];
    CFG.segs.forEach((s, i) => {
      const on = t >= s.t0 && t < s.t1;
      s.el.style.display = on ? 'block' : 'none';
      if (!on) return;
      const k = (t - s.t0) / s.dur;
      const fadeIn = i === 0 ? 1 : cl((t - s.t0) / 0.25);
      s.el.style.opacity = fadeIn;
      (s.im || s.v).style.transform = `scale(${1.0 + 0.05 * k})`;
      const cap = s.el.querySelector('.cap'), a = oc(cl((t - s.t0 - 0.15) / 0.5));
      cap.style.opacity = a; cap.style.transform = `translateY(${(1 - a) * 40}px)`;
      if (s.v) jobs.push(seek(s.v, s.in + (t - s.t0)));
    });
    // end card freezes the last segment's last frame underneath
    const last = CFG.segs[CFG.segs.length - 1];
    if (t >= e.t0) {
      last.el.style.display = 'block'; last.el.style.opacity = 1;
      if (last.v) jobs.push(seek(last.v, last.in + last.dur - 0.04));
      last.el.querySelector('.cap').style.opacity = 0;
      const a = oc(cl((t - e.t0) / 0.5));
      endEl.style.display = 'flex'; endEl.style.opacity = a; endEl.firstElementChild.style.transform = `translateY(${(1 - a) * 50}px)`;
    } else endEl.style.display = 'none';
    await Promise.all(jobs);
  };
})();
