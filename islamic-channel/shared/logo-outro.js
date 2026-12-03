/* সুন্নাহ প্রতিদিন — animated logo outro, shared by every video.
 *
 * Include after the page's own markup:  <script src="../shared/logo-outro.js"></script>
 * then call  logoOutro(u)  from the page's seek(t), with u = seconds since the outro started (negative = hidden).
 * Fully deterministic (no CSS animations), so frame-by-frame rendering is exact.
 * Needs the Galada + Noto Sans Bengali fonts loaded by the page.
 *
 * Timeline (u, seconds): 0.15–1.2 the two squares of the 8-point star draw themselves, the second one turning 45°;
 * 0.9–1.5 frame fills and rings draw; 1.25 a burst of gold light; 1.15–1.85 crescent and star appear;
 * 1.3–2.0 the book opens; 1.8–2.4 name rises in; 2.3–3.3 a light sweep crosses the name; 2.5–3.0 tagline.
 */
(function () {
  const W = 1080, H = 1920, CX = 540, CY = 740, SIZE = 560;
  window.LOGO_OUTRO_DURATION = 4.2;

  const css = `
  #logoOutro { position:absolute; inset:0; opacity:0; pointer-events:none; }
  #logoOutro canvas { position:absolute; inset:0; }
  #logoOutro .lo-emblem { position:absolute; left:${CX - SIZE / 2}px; top:${CY - SIZE / 2}px; width:${SIZE}px; height:${SIZE}px; }
  #logoOutro .lo-text { position:absolute; left:0; right:0; top:${CY + SIZE / 2 + 20}px; display:flex; flex-direction:column; align-items:center; }
  #logoOutro .lo-word { font-family:"Galada",serif; font-size:150px; line-height:1.25; white-space:nowrap;
      padding:.32em .1em .12em; margin:-.32em 0 -.12em;          /* room for the tall ি loop: background-clip clips to the box */
      background-image:linear-gradient(100deg,#d9ae5c 0%,#f6dd9c 35%,#fff6dc 47%,#ffffff 50%,#fff6dc 53%,#f6dd9c 65%,#d9ae5c 100%);
      background-size:300% 100%; -webkit-background-clip:text; background-clip:text; -webkit-text-fill-color:transparent;
      filter:drop-shadow(0 0 30px rgba(232,199,122,.35)); }
  #logoOutro .lo-rule { display:flex; align-items:center; gap:18px; width:640px; margin-top:6px; }
  #logoOutro .lo-rule i { height:2px; flex:1; background:linear-gradient(90deg,transparent,rgba(232,199,122,.85)); }
  #logoOutro .lo-rule i:last-child { transform:scaleX(-1); }
  #logoOutro .lo-rule b { width:16px; height:16px; background:#e8c77a; transform:rotate(45deg); }
  #logoOutro .lo-tag { font:500 50px/1.5 "Noto Sans Bengali",sans-serif; color:#f7efd9; margin-top:22px; white-space:nowrap; }
  `;
  const svg = `
  <svg viewBox="-100 -100 200 200" width="${SIZE}" height="${SIZE}" style="overflow:visible">
    <defs>
      <linearGradient id="loG" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f8e2a6"/><stop offset="1" stop-color="#d4a552"/></linearGradient>
      <radialGradient id="loIn" cx=".5" cy=".42" r=".6"><stop offset="0" stop-color="#1d2a66"/><stop offset="1" stop-color="#0a1233"/></radialGradient>
      <mask id="loCres" maskUnits="userSpaceOnUse" x="-100" y="-100" width="200" height="200">
        <rect x="-100" y="-100" width="200" height="200" fill="#fff"/><circle cx="-2" cy="-34" r="19" fill="#000"/></mask>
    </defs>
    <g id="loFill" opacity="0">
      <rect x="-70" y="-70" width="140" height="140" fill="url(#loIn)"/>
      <rect x="-70" y="-70" width="140" height="140" fill="url(#loIn)" transform="rotate(45)"/>
    </g>
    <rect id="loSq1" x="-70" y="-70" width="140" height="140" fill="none" stroke="url(#loG)" stroke-width="4.5" stroke-linejoin="round" stroke-dasharray="560" stroke-dashoffset="560"/>
    <rect id="loSq2" x="-70" y="-70" width="140" height="140" fill="none" stroke="url(#loG)" stroke-width="4.5" stroke-linejoin="round" stroke-dasharray="560" stroke-dashoffset="560"/>
    <circle id="loDisc" r="63" fill="url(#loIn)" opacity="0"/>
    <circle id="loRing1" r="63" fill="none" stroke="url(#loG)" stroke-width="2" opacity=".75" stroke-dasharray="396" stroke-dashoffset="396" transform="rotate(-90)"/>
    <circle id="loRing2" r="57" fill="none" stroke="url(#loG)" stroke-width="1" opacity=".45" stroke-dasharray="359" stroke-dashoffset="359" transform="rotate(90)"/>
    <g id="loCresG" opacity="0"><circle cx="-12" cy="-26" r="22" fill="url(#loG)" mask="url(#loCres)"/></g>
    <g id="loStarG" opacity="0"><path d="M 0 -8 l 3 5 5 3 -5 3 -3 5 -3 -5 -5 -3 5 -3 Z" fill="url(#loG)" transform="scale(1.6)"/></g>
    <g fill="none" stroke="url(#loG)" stroke-width="4" stroke-linecap="round" stroke-linejoin="round">
      <g id="loPageL" transform="scale(0 1)"><path d="M 0 40 C -12 32 -30 30 -46 33 L -46 8 C -30 5 -12 7 0 15 Z" fill="url(#loG)" fill-opacity=".16"/></g>
      <g id="loPageR" transform="scale(0 1)"><path d="M 0 40 C 12 32 30 30 46 33 L 46 8 C 30 5 12 7 0 15 Z" fill="url(#loG)" fill-opacity=".16"/></g>
      <path id="loSpine" d="M 0 15 L 0 40" opacity="0"/>
      <path id="loBase" d="M -50 14 L -50 39 C -32 36 -14 38 0 46 C 14 38 32 36 50 39 L 50 14" stroke-width="3" opacity=".8"
            stroke-dasharray="170" stroke-dashoffset="170"/>
    </g>
  </svg>`;

  const root = document.createElement("div");
  root.id = "logoOutro";
  root.innerHTML = `<style>${css}</style><canvas id="loFx" width="${W}" height="${H}"></canvas>
    <div class="lo-emblem" id="loEmblem">${svg}</div>
    <div class="lo-text"><div class="lo-word" id="loWord">সুন্নাহ প্রতিদিন</div>
      <div class="lo-rule" id="loRule"><i></i><b></b><i></i></div>
      <div class="lo-tag" id="loTag">সহীহ দোয়া ও হাদিস — প্রতিটি দলিলসহ</div></div>`;
  document.body.appendChild(root);

  const $ = id => document.getElementById(id);
  const fx = $("loFx").getContext("2d");
  const clamp = (x, a = 0, b = 1) => Math.max(a, Math.min(b, x));
  const ease = (a, b, x) => { const t = clamp((x - a) / (b - a)); return 1 - Math.pow(1 - t, 3); };          // ease-out
  const smooth = (a, b, x) => { const t = clamp((x - a) / (b - a)); return t * t * (3 - 2 * t); };
  const back = (a, b, x) => { const t = clamp((x - a) / (b - a)); const c = 1.9; return 1 + (c + 1) * Math.pow(t - 1, 3) + c * Math.pow(t - 1, 2); };

  // gold sparks for the burst, fixed seed so every render is identical
  let s = 977; const r = () => ((s = (s * 1664525 + 1013904223) >>> 0) / 4294967296);
  const sparks = Array.from({length: 70}, () => ({a: r() * 6.283, v: 260 + r() * 520, sz: 1.5 + r() * 3.5, life: .9 + r() * 1.1}));
  const motes = Array.from({length: 26}, () => ({x: r() * W, y: 300 + r() * 1300, sz: 1 + r() * 2.5, sp: 18 + r() * 30, ph: r() * 6.283}));

  function drawFx(u) {
    fx.clearRect(0, 0, W, H);
    // soft rotating light rays behind the emblem
    const ra = smooth(.8, 1.7, u) * (1 - .25 * smooth(3.2, 4.2, u));
    if (ra > 0) {
      fx.save(); fx.translate(CX, CY); fx.rotate(u * .12);
      for (let i = 0; i < 16; i++) {
        fx.rotate(Math.PI / 8);
        const g = fx.createLinearGradient(0, 0, 0, -620);
        g.addColorStop(0, `rgba(255,214,140,${.10 * ra})`); g.addColorStop(1, "rgba(255,214,140,0)");
        fx.fillStyle = g; fx.beginPath(); fx.moveTo(-18, 0); fx.lineTo(0, -620); fx.lineTo(18, 0); fx.fill();
      }
      fx.restore();
      const halo = fx.createRadialGradient(CX, CY, 40, CX, CY, 420);
      halo.addColorStop(0, `rgba(255,210,130,${.22 * ra})`); halo.addColorStop(1, "rgba(255,210,130,0)");
      fx.fillStyle = halo; fx.fillRect(0, 0, W, H);
    }
    // burst of sparks when the frame completes
    const bt = u - 1.25;
    if (bt > 0) for (const p of sparks) {
      if (bt > p.life) continue;
      const k = bt / p.life, d = p.v * (1 - Math.pow(1 - k, 3)) * .9 + 150;
      fx.globalAlpha = (1 - k) * .9; fx.fillStyle = "#ffe2a0"; fx.shadowColor = "#ffcf7a"; fx.shadowBlur = 14;
      fx.beginPath(); fx.arc(CX + Math.cos(p.a) * d, CY + Math.sin(p.a) * d, p.sz * (1 - .5 * k), 0, 7); fx.fill();
    }
    // slow floating motes
    const ma = smooth(1.4, 2.4, u);
    for (const m of motes) {
      fx.globalAlpha = ma * (.3 + .4 * (.5 + .5 * Math.sin(u * 2 + m.ph))); fx.fillStyle = "#ffd58a"; fx.shadowBlur = 10;
      fx.beginPath(); fx.arc(m.x + Math.sin(u + m.ph) * 12, m.y - u * m.sp, m.sz, 0, 7); fx.fill();
    }
    fx.globalAlpha = 1; fx.shadowBlur = 0;
  }

  window.logoOutro = function (u) {
    if (u < 0) { root.style.opacity = 0; return; }
    root.style.opacity = smooth(0, .35, u).toFixed(3);
    drawFx(u);
    // the two squares draw themselves; the second turns from 0° to 45° as it draws
    const d1 = ease(.15, 1.05, u), d2 = ease(.3, 1.2, u);
    $("loSq1").setAttribute("stroke-dashoffset", (560 * (1 - d1)).toFixed(1));
    $("loSq2").setAttribute("stroke-dashoffset", (560 * (1 - d2)).toFixed(1));
    $("loSq2").setAttribute("transform", `rotate(${(45 * ease(.3, 1.35, u)).toFixed(2)})`);
    $("loFill").setAttribute("opacity", smooth(.95, 1.45, u).toFixed(3));
    $("loDisc").setAttribute("opacity", smooth(.95, 1.45, u).toFixed(3));
    $("loRing1").setAttribute("stroke-dashoffset", (396 * (1 - ease(.9, 1.5, u))).toFixed(1));
    $("loRing2").setAttribute("stroke-dashoffset", (359 * (1 - ease(1.0, 1.6, u))).toFixed(1));
    // crescent rises with a little overshoot, star pops and twinkles
    const c = back(1.15, 1.75, u);
    $("loCresG").setAttribute("opacity", smooth(1.15, 1.45, u).toFixed(3));
    $("loCresG").setAttribute("transform", `translate(-12 -26) scale(${(.4 + .6 * c).toFixed(3)}) translate(12 26) translate(0 ${(14 * (1 - c)).toFixed(2)})`);
    const st = back(1.45, 1.85, u), tw = 1 + .12 * Math.sin(u * 5) * smooth(1.9, 2.3, u);
    $("loStarG").setAttribute("opacity", smooth(1.45, 1.6, u).toFixed(3));
    $("loStarG").setAttribute("transform", `translate(22 -36) rotate(${(90 * (1 - st) + u * 8).toFixed(1)}) scale(${(st * tw).toFixed(3)})`);
    // the book opens from the spine
    const pl = ease(1.3, 1.9, u), pr = ease(1.38, 1.98, u);
    $("loPageL").setAttribute("transform", `scale(${pl.toFixed(3)} 1)`);
    $("loPageR").setAttribute("transform", `scale(${pr.toFixed(3)} 1)`);
    $("loSpine").setAttribute("opacity", smooth(1.3, 1.5, u).toFixed(3));
    $("loBase").setAttribute("stroke-dashoffset", (170 * (1 - ease(1.5, 2.05, u))).toFixed(1));
    // emblem: glow peaks with the burst, then a slow breath
    const glow = 14 + 40 * Math.exp(-Math.pow((u - 1.35) / .35, 2)) + 8 * smooth(2, 3, u);
    const em = $("loEmblem");
    em.style.filter = `drop-shadow(0 0 ${glow.toFixed(1)}px rgba(232,199,122,.55))`;
    em.style.transform = `scale(${(.92 + .08 * ease(0, 1.6, u) + .015 * smooth(2.4, 4.2, u)).toFixed(4)})`;
    // name, light sweep, rule, tagline
    const wd = ease(1.8, 2.45, u);
    const word = $("loWord");
    word.style.opacity = smooth(1.8, 2.3, u).toFixed(3);
    word.style.transform = `translateY(${(40 * (1 - wd)).toFixed(1)}px)`;
    word.style.backgroundPosition = `${(100 - 100 * smooth(2.3, 3.3, u)).toFixed(1)}% 0`;
    const rule = $("loRule");
    rule.style.opacity = smooth(2.15, 2.5, u).toFixed(3);
    rule.style.transform = `scaleX(${ease(2.15, 2.75, u).toFixed(3)})`;
    const tag = $("loTag");
    tag.style.opacity = smooth(2.5, 3.0, u).toFixed(3);
    tag.style.transform = `translateY(${(24 * (1 - ease(2.5, 3.0, u))).toFixed(1)}px)`;
  };
})();
