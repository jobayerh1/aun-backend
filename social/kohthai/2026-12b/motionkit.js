// Beat-cut "motion graphic" engine for render_reel.py (house style of m18-luxtote.html, made reusable).
// CFG = {bpm, scenes:[{beats, kind:'photo'|'grid'|'cta', ...}]}
//   photo: {img, pos, from, to, origin, bg, contain, label, title, sub, chips:[[name,color]], num}
//   grid : {head, label, items:[{img, name, price, bg}]}          — one item pops in per beat
//   cta  : {img, label, title, sub, price, note}
(function () {
  const cl = (x, a = 0, b = 1) => Math.min(b, Math.max(a, x));
  const oc = t => 1 - Math.pow(1 - t, 3), io = t => t < .5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
  const seg = (t, a, b) => cl((t - a) / (b - a));
  const B = 60 / CFG.bpm, stage = document.getElementById('stage');
  let T = 0;
  const chipsHtml = c => c ? `<div class="chips">${c.map(x => `<span class="chip"><i style="background:${x[1]}"></i>${x[0]}</span>`).join('')}</div>` : '';
  CFG.scenes.forEach((s, i) => {
    s.t0 = T; T += s.beats * B; s.t1 = T;
    const el = document.createElement('div'); el.className = 'scene k-' + s.kind; s.el = el;
    if (s.kind === 'photo') {
      el.innerHTML = `${s.num ? `<div class="num">${s.num}</div>` : ''}
        <div class="ph" style="background:${s.bg || '#fff'}"><img src="${s.img}" style="object-position:${s.pos || '50% 50%'};${s.contain ? 'object-fit:contain;padding:60px;mix-blend-mode:multiply' : ''}"></div>
        <div class="cap">${s.label ? `<div class="lbl r">${s.label}</div>` : ''}<div class="t r">${s.title || ''}</div>
        ${s.sub ? `<div class="s r">${s.sub}</div>` : ''}${s.chips ? `<div class="r">${chipsHtml(s.chips)}</div>` : ''}</div>`;
    } else if (s.kind === 'grid') {
      el.innerHTML = `<div class="ghead"><div class="lbl r">${s.label || ''}</div><div class="t r">${s.head}</div></div>
        <div class="grid n${s.items.length}">${s.items.map(it => `<div class="card pop"><div class="cimg${it.cover ? ' cover' : ''}" style="background:${it.bg || '#fff'}"><img src="${it.img}" style="object-position:${it.pos || '50% 50%'}"></div>
        <div class="cname">${it.name}</div><div class="cprice">${it.price}</div></div>`).join('')}</div>`;
    } else {
      el.innerHTML = `${s.img ? `<div class="disc"><img src="${s.img}"></div>` : ''}<div class="ctawrap">
        ${s.label ? `<div class="lbl r">${s.label}</div>` : ''}<div class="t r">${s.title || ''}</div>${s.sub ? `<div class="s r">${s.sub}</div>` : ''}
        ${s.price ? `<div class="price r">${s.price}</div>` : ''}<div class="url r">KOHTHAIBD.COM</div>
        <div class="note r">${s.note || 'ক্যাশ অন ডেলিভারি · সারা বাংলাদেশে'}</div></div>`;
    }
    stage.appendChild(el);
  });
  window.__DURATION = T;
  const imgs = [...document.images];
  const ready = Promise.all(imgs.map(im => im.complete ? 0 : new Promise(r => im.onload = im.onerror = r)));
  window.__render = async function (t) {
    await ready;
    CFG.scenes.forEach((s, i) => {
      const on = t >= s.t0 - 0.3 && t < s.t1 + 0.001;
      if (!on) { s.el.style.opacity = 0; return; }
      const last = i === CFG.scenes.length - 1;
      const fin = i === 0 ? 1 : seg(t, s.t0, s.t0 + .3), fout = last ? 1 : 1 - seg(t, s.t1 - .3, s.t1);
      s.el.style.opacity = Math.min(fin, fout);
      const k = seg(t, s.t0, s.t1);
      const im = s.el.querySelector('.ph img, .disc img');
      if (im && s.kind === 'photo') { const a = s.from || 1.12, b = s.to || 1.02; im.style.transformOrigin = s.origin || '50% 50%'; im.style.transform = `scale(${a + (b - a) * io(k)})`; }
      if (im && s.kind === 'cta') im.style.transform = `scale(${0.85 + 0.15 * oc(seg(t, s.t0, s.t0 + .7))})`;
      // text rises one line per half-beat; grid cards pop one per beat
      [...s.el.querySelectorAll('.r')].forEach((r, j) => { const a = s.t0 + .15 + j * B * .5, q = oc(seg(t, a, a + .5)); r.style.opacity = q; r.style.transform = `translateY(${(1 - q) * 50}px)`; });
      [...s.el.querySelectorAll('.pop')].forEach((c, j) => { const a = s.t0 + B * (1 + j), q = oc(seg(t, a, a + .4)); c.style.opacity = q; c.style.transform = `scale(${0.6 + 0.4 * q})`; });
    });
  };
  window.__render(0);
})();
