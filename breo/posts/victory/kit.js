// Shared helpers for Breo motion pages (window.__render(t) is defined per page).
const $ = id => document.getElementById(id);
const cl = (x, a = 0, b = 1) => Math.min(b, Math.max(a, x));
const eo = x => 1 - Math.pow(1 - cl(x), 3);                       // ease-out cubic
const eio = x => { x = cl(x); return x < .5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2; };
const back = (x, c = 1.6) => { x = cl(x); return 1 + (c + 1) * Math.pow(x - 1, 3) + c * Math.pow(x - 1, 2); };
const BN = s => String(s).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]);
const tk = n => '৳' + BN(Number(n).toLocaleString('en-IN'));
// fade a scene in at a and out at b (seconds); fi/fo = fade lengths
const win = (t, a, b, fi = .2, fo = .18) => t < a || t > b ? 0 : Math.min(cl((t - a) / fi), cl((b - t) / fo));
// pop element in: opacity + scale/translate with overshoot, starting at time a
function pop(el, t, a, { d = .4, y = 40, s0 = .85, x = 0 } = {}) {
  const p = back((t - a) / d);
  el.style.opacity = cl((t - a) / .12);
  el.style.transform = `translate(${x * (1 - p)}px, ${(1 - p) * y}px) scale(${s0 + (1 - s0) * p})`;
}
let __seed = 7;
const rnd = () => { __seed = (__seed * 16807) % 2147483647; return __seed / 2147483647; };
