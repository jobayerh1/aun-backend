/* সুন্নাহ প্রতিদিন — the channel's reusable faceless figure (owner-approved 2026-11-26).
 *
 * A modest man in a long kurta/thobe and a white tupi (prayer cap), seen FROM BEHIND, drawn as a backlit silhouette:
 * dark body, warm golden rim light, long soft shadow toward the viewer. No face is ever drawn (scholarly middle path
 * for Islamic education content; see memory feedback_islamic_topic_backgrounds).
 *
 *   drawFigure(ctx, {
 *     x, y,            feet position on the canvas (px)
 *     scale = 1,       1 → figure is 380 px tall
 *     phase = 0,       walk-cycle phase in radians (advance it with distance walked)
 *     walking = 0,     0 standing … 1 full stride (blend in/out for smooth starts and stops)
 *     bow = 0,         0 … 1 head lowered (e.g. while a dua is read)
 *     rim = 1,         strength of the golden back-light rim
 *     alpha = 1,
 *     breathe = 0      time in seconds for a subtle idle breathing sway
 *   })
 * Deterministic: same inputs → same pixels, so frame-by-frame rendering is exact.
 */
(function () {
  const BODY_TOP = "#163742", BODY_BOT = "#071419", CAP = "#efe5cf";

  function path(ctx, pts) { ctx.beginPath(); pts.forEach(([x, y], i) => ctx[i ? "lineTo" : "moveTo"](x, y)); ctx.closePath(); }

  function shape(ctx, o) {
    const p = o.phase, w = o.walking;
    const s1 = Math.sin(p), s2 = Math.sin(p + Math.PI);
    const bob = -Math.abs(Math.sin(p)) * 5 * w + Math.sin(o.breathe * 1.6) * 1.2 * (1 - w);
    const sway = Math.sin(p) * 3 * w;                       // weight shifting side to side
    // legs (trousers) + feet, alternately lifting
    for (const [sx, s] of [[-17, s1], [17, s2]]) {
      const lift = Math.max(0, s) * 15 * w;
      ctx.beginPath(); ctx.roundRect(sx - 11 + sway * .3, -52 + bob, 22, 46 - lift * .6, 9); ctx.fill();
      ctx.beginPath(); ctx.ellipse(sx + sway * .3, -6 - lift, 15, 8, 0, 0, 7); ctx.fill();
    }
    // kurta / thobe: rounded shoulders, gentle flare, hem swaying with the stride
    const hem = Math.sin(p * 2) * 4 * w;
    ctx.beginPath();
    ctx.moveTo(-26 + sway, -300 + bob);
    ctx.quadraticCurveTo(-56 + sway, -298 + bob, -56 + sway, -264 + bob);
    ctx.quadraticCurveTo(-56 + sway, -150 + bob, -64 + hem + sway * .5, -44 + bob);
    ctx.quadraticCurveTo(0 + sway * .5, -36 + bob + Math.abs(hem), 64 + hem + sway * .5, -44 + bob);
    ctx.quadraticCurveTo(56 + sway, -150 + bob, 56 + sway, -264 + bob);
    ctx.quadraticCurveTo(56 + sway, -298 + bob, 26 + sway, -300 + bob);
    ctx.closePath(); ctx.fill();
    // arms hang slightly away from the body so the back-light shows between arm and kurta; they swing with the stride
    const hands = [];
    for (const [side, s] of [[-1, s2], [1, s1]]) {
      const a = -side * .15 + s * .12 * w, sx = side * 50 + sway;   // +angle swings a hanging arm toward -x
      ctx.save(); ctx.translate(sx, -282 + bob); ctx.rotate(a);
      ctx.beginPath(); ctx.roundRect(-14, 0, 28, 132, 13); ctx.fill();               // sleeve
      ctx.beginPath(); ctx.ellipse(0, 142, 11, 15, 0, 0, 7); ctx.fill();             // hand (silhouette pass)
      ctx.restore();
      hands.push({sx, sy: -282 + bob, a});
    }
    // neck + head (back of the head: no face, ever)
    const hx = sway * 1.1, hy = -338 + bob + o.bow * 9;
    ctx.beginPath(); ctx.roundRect(-12 + hx, -312 + bob, 24, 18, 6); ctx.fill();
    ctx.save(); ctx.translate(hx, hy); ctx.rotate(0);
    ctx.beginPath(); ctx.ellipse(0, 0, 30, 36 - o.bow * 3, 0, 0, 7); ctx.fill();
    ctx.restore();
    return {hx, hy, hands};
  }

  // drawn on its own layer, then composited once — so fading the figure fades it as one solid shape
  let layer = null;
  window.drawFigure = function (target, opt) {
    const o = Object.assign({x: 540, y: 1750, scale: 1, phase: 0, walking: 0, bow: 0, rim: 1, alpha: 1, breathe: 0}, opt);
    if (o.alpha <= 0) return;
    const cw = target.canvas.width, ch = target.canvas.height;
    if (!layer || layer.width !== cw || layer.height !== ch || (layer.getContext("2d").isContextLost && layer.getContext("2d").isContextLost())) { layer = document.createElement("canvas"); layer.width = cw; layer.height = ch; }
    const ctx = layer.getContext("2d");
    ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.clearRect(0, 0, cw, ch);
    ctx.setTransform(target.getTransform());
    ctx.save();
    ctx.translate(o.x, o.y); ctx.scale(o.scale, o.scale);

    // long soft shadow falling toward the viewer (the light is beyond the figure)
    const sh = ctx.createLinearGradient(0, 0, 0, 330);
    sh.addColorStop(0, "rgba(0,0,0,.55)"); sh.addColorStop(1, "rgba(0,0,0,0)");
    ctx.fillStyle = sh;
    path(ctx, [[-62, -4], [62, -4], [130, 330], [-130, 330]]); ctx.fill();

    // 1) halo pass: the silhouette drawn with a golden glow = back-light rim
    ctx.save();
    ctx.shadowColor = `rgba(255,205,130,${.85 * o.rim})`; ctx.shadowBlur = 26;
    ctx.fillStyle = "rgba(255,200,120,.9)";
    shape(ctx, o);
    ctx.restore();
    // 2) the body itself, slightly inset so a thin bright rim remains on the edges
    const g = ctx.createLinearGradient(0, -380, 0, 0);
    g.addColorStop(0, BODY_TOP); g.addColorStop(1, BODY_BOT);
    ctx.fillStyle = g;
    ctx.save(); ctx.translate(0, 1.5); ctx.scale(.985, .992);
    const {hx, hy, hands} = shape(ctx, o);
    ctx.restore();
    // hands: warm skin catching the rim light, just below the sleeve cuff
    for (const h of hands) {
      ctx.save(); ctx.translate(h.sx, h.sy + 1.5); ctx.rotate(h.a);
      const hg = ctx.createLinearGradient(0, 130, 0, 156);
      hg.addColorStop(0, "#4a3326"); hg.addColorStop(1, "#7a5638");
      ctx.fillStyle = hg;
      ctx.beginPath(); ctx.ellipse(0, 142, 10, 14, 0, 0, 7); ctx.fill();
      ctx.fillStyle = "#0c1f26";                                                   // cuff edge over the wrist
      ctx.beginPath(); ctx.roundRect(-14.5, 120, 29, 10, 4); ctx.fill();
      ctx.restore();
    }
    // tupi (prayer cap) catching the warm light
    ctx.save(); ctx.translate(hx, hy + 1.5);
    const cg = ctx.createLinearGradient(0, -40, 0, -10);
    cg.addColorStop(0, "#fff6e2"); cg.addColorStop(1, CAP);
    ctx.fillStyle = cg; ctx.shadowColor = `rgba(255,214,150,${.6 * o.rim})`; ctx.shadowBlur = 14;
    ctx.beginPath(); ctx.ellipse(0, -14, 31, 24, 0, Math.PI, 2 * Math.PI); ctx.lineTo(31, -12); ctx.lineTo(-31, -12); ctx.closePath(); ctx.fill();
    ctx.shadowBlur = 0; ctx.strokeStyle = "rgba(200,170,110,.6)"; ctx.lineWidth = 2;
    ctx.beginPath(); ctx.moveTo(-30, -14); ctx.lineTo(30, -14); ctx.stroke();
    ctx.restore();
    ctx.restore();
    target.save(); target.setTransform(1, 0, 0, 1, 0, 0); target.globalAlpha = o.alpha;
    target.drawImage(layer, 0, 0); target.restore();
  };
})();
