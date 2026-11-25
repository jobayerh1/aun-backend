/* Smart Living Group Buy — front-end.
   Pages arrive fully rendered (and may be cached); this script adds the live
   parts: fresh counts and prices, countdowns, the hero animation, banners,
   the join sheet with phone sign-in, votes, notify-me, requests and tracking. */
(function () {
"use strict";
var C = window.SLGB || {}, T = C.T || {}, LANG = C.lang || "en";
var doc = document, root = doc.documentElement;
root.classList.add("gb-ok");
var reduce = window.matchMedia && matchMedia("(prefers-reduced-motion: reduce)").matches;

/* ---------- helpers ---------- */
function t(k, v) { var s = T[k] || k; if (v) Object.keys(v).forEach(function (x) { s = s.split("{" + x + "}").join(v[x]); }); return s; }
function num(n) { return Number(n).toLocaleString(LANG === "bn" ? "bn-BD" : "en-US", { maximumFractionDigits: 0 }); }
function tk(n) { return "৳" + num(Math.round(n)); }
function dg(x) { return LANG === "bn" ? String(x).replace(/\d/g, function (c) { return "০১২৩৪৫৬৭৮৯"[c]; }) : String(x); }
function $(s, r) { return (r || doc).querySelector(s); }
function $$(s, r) { return Array.prototype.slice.call((r || doc).querySelectorAll(s)); }
function esc(s) { return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); }
function strip(s) { var d = doc.createElement("div"); d.innerHTML = s; return d.textContent; }
var IC = {
  check: '<path d="M20 6 9 17l-5-5"/>', x: '<path d="M18 6 6 18M6 6l12 12"/>', lock: '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/>',
  shield: '<path d="M12 2.5 4 6v6c0 4.8 3.3 8.5 8 9.5 4.7-1 8-4.7 8-9.5V6z"/><path d="M9 12l2 2 4-4"/>', up: '<path d="M12 19V5M5 12l7-7 7 7"/>',
  chev: '<path d="M15 18l-6-6 6-6"/>', box: '<path d="M3 7l9-4 9 4v10l-9 4-9-4z"/><path d="M3 7l9 4 9-4M12 11v10"/>'
};
function ic(k) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (IC[k] || "") + "</svg>"; }

var S = { nonce: "", logged: false, phoneOk: false, phone: "", addr: null, votes: [], watches: [] };
function post(op, data, retried) {
  var fd = new FormData();
  fd.append("action", "slgb"); fd.append("op", op); fd.append("lang", LANG); fd.append("nonce", S.nonce);
  Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
  return fetch(C.ajax, { method: "POST", body: fd, credentials: "same-origin" })
    .then(function (r) {
      /* A tab left open past the security token's life: fetch a fresh one and try once more. */
      if (r.status === 403 && !retried && op !== "session") {
        return post("session").then(function (x) { if (x && x.ok) { S.nonce = x.nonce; } return post(op, data, true); });
      }
      return r.json().catch(function () { return { ok: false, error: t("err.generic") }; });
    })
    .catch(function () { return { ok: false, error: t("err.net") }; });
}
/* Message for a Google / Facebook sign-in failure code (Group Buy Social Login). */
function slMsg(code) { return T["sl." + code] || t("err.generic"); }
function toast(msg) {
  var el = $("#gb-toast"); if (!el) return;
  el.textContent = strip(msg); el.hidden = false; clearTimeout(toast.t);
  toast.t = setTimeout(function () { el.hidden = true; }, 3200);
}
function busy(btn, on) { if (!btn) return; btn.disabled = on; btn.classList.toggle("is-busy", on); }

/* ---------- session (never in the cached page) ---------- */
function paintAcct() {
  var a = $("[data-acct]"); if (!a) return;
  var tx = $("[data-acct-t]", a), av = $("[data-acct-av]", a);
  a.classList.toggle("is-in", S.logged);
  if (!S.logged) { tx.textContent = strip(t("acct.in")); return; }
  var nm = (S.name || "").trim().split(/\s+/)[0];
  tx.textContent = nm || strip(t("acct.me"));
  if (S.avatar) av.innerHTML = '<img src="' + esc(S.avatar) + '" alt="">';
  else if (nm) av.textContent = nm.charAt(0).toUpperCase();
}
function applySession(r) {
  if (!r || !r.ok) return;
  S.nonce = r.nonce; S.logged = r.logged; S.phoneOk = !!r.phoneOk; S.phone = r.phone; S.addr = r.addr; S.votes = r.votes || []; S.watches = r.watches || [];
  S.name = r.name || ""; S.avatar = r.avatar || ""; S.mine = r.mine || [];
  paintAcct();
  var mine = $("[data-trk-mine]");
  if (mine && S.mine.length) {
    mine.hidden = false;
    S.mine.forEach(function (m) { var b = doc.createElement("button"); b.type = "button"; b.className = "gb-chip"; b.setAttribute("data-trk-q", m[0]); b.textContent = m[0] + (m[1] ? " · " + m[1] : ""); mine.appendChild(b); });
  }
  $$("[data-vote]").forEach(function (b) { if (S.votes.indexOf(+b.getAttribute("data-vote")) > -1) b.setAttribute("aria-pressed", "true"); });
  $$("[data-notify]").forEach(function (b) { if (S.watches.indexOf(+b.getAttribute("data-notify")) > -1) markNotified(b); });
}
var ready = post("session").then(function (r) {
  applySession(r);
  var si = $("[data-signin-body]"); if (si && (!S.logged || !S.phoneOk)) drawSignin(si, function () { location.reload(); });
  /* Back from a Google / Facebook page that could not use a popup. */
  var q = new URLSearchParams(location.search), err = q.get("gb_sl_error"), m = location.hash.match(/gbc=(?:j(\d+)|s)/);
  if (err) { toast(slMsg(err)); q.delete("gb_sl_error"); history.replaceState(null, "", location.pathname + (q.toString() ? "?" + q : "") + location.hash); }
  if (m) {
    history.replaceState(null, "", location.pathname + location.search);
    if (m[1]) openJoin(m[1]); else if (S.logged && !S.phoneOk) needSignin(function () {});
  }
});

/* Google / Facebook finished in a popup (or Google's own dialog): carry on in place. */
window.gbSlDone = function (d) {
  if (!d || !d.ok) { toast(slMsg(d && d.code)); return; }
  post("session").then(function (r) {
    applySession(r);
    if (!SH) { location.reload(); return; }
    toast(t("s.signedin"));
    if (!S.phoneOk) { SH.otp = false; SH.step = 2; draw(); return; }
    if (SH.kind === "signin") { var then = SH.then; closeSheet(); if (then) then(); return; }
    prefill(); SH.step = 3; draw();
  });
};
function socialRow() {
  var tpl = $("#gb-sl-tpl");
  return tpl && !S.logged && tpl.innerHTML.trim() ? '<div class="gb-social">' + tpl.innerHTML + '</div><div class="gb-or"><span>' + t("s.or.phone") + "</span></div>" : "";
}
/* Point the buttons back here (with what to continue), then let Google draw its own button. */
function wireSocial(box, cont) {
  $$("a.gb-sl-btn", box).forEach(function (a) {
    try { var u = new URL(a.href); u.searchParams.set("redirect_to", location.href.split("#")[0] + "#gbc=" + cont); a.href = u.toString(); } catch (e) {}
  });
  if (typeof window.gbSlMount === "function") { try { window.gbSlMount(); } catch (e) {} }
}

/* ---------- live counts + prices ---------- */
var DEALS = {};
function liveRefresh() {
  var ids = {}; $$("[data-deal]").forEach(function (c) { ids[c.getAttribute("data-deal")] = 1; });
  var dp = $("[data-deal-page]"); if (dp) ids[dp.getAttribute("data-deal-page")] = 1;
  var list = Object.keys(ids); if (!list.length) return Promise.resolve();
  return post("live", { ids: list.join(",") }).then(function (r) {
    if (!r || !r.ok) return;
    Object.keys(r.deals).forEach(function (id) {
      var x = r.deals[id]; DEALS[id] = x.sheet;
      $$('[data-deal="' + id + '"]').forEach(function (c) {
        var p = $("[data-live-prog]", c); if (p) p.innerHTML = x.prog;
        var pr = $("[data-live-price]", c); if (pr) pr.innerHTML = x.price;
      });
      if (dp && dp.getAttribute("data-deal-page") === id) { var b = $("[data-live-box]"); if (b) b.innerHTML = x.box; updateBuy(); }
    });
    tick();
  });
}

/* ---------- countdowns ---------- */
var H = 36e5, D = 24 * H;
function leftLabel(ms) {
  var s = Math.max(0, ms - Date.now()), d = Math.floor(s / D), h = Math.floor(s % D / H), m = Math.floor(s % H / 6e4);
  return strip(d > 0 ? t("card.left", { d: num(d), h: num(h) }) : t("card.lefth", { h: num(h), m: num(m) }));
}
function tick() {
  $$("[data-until]").forEach(function (b) {
    var l = Math.ceil((+b.getAttribute("data-until") - Date.now()) / 1000);
    if (l > 0) { b.disabled = true; b.textContent = strip(t("s.resend.in", { s: num(l) })); }
    else { b.disabled = false; b.textContent = strip(t("s.resend")); b.removeAttribute("data-until"); }
  });
  $$("[data-left]").forEach(function (el) { el.lastChild.textContent = leftLabel(+el.getAttribute("data-left")); });
  $$("[data-clock]").forEach(function (el) {
    var s = Math.max(0, +el.getAttribute("data-clock") - Date.now());
    var parts = [[Math.floor(s / D), "d.days"], [Math.floor(s % D / H), "d.hrs"], [Math.floor(s % H / 6e4), "d.min"], [Math.floor(s % 6e4 / 1e3), "d.sec"]];
    el.innerHTML = parts.map(function (p) { return "<span>" + dg(("0" + p[0]).slice(-2)) + "<small>" + t(p[1]) + "</small></span>"; }).join("");
  });
}
setInterval(tick, 1000);

/* ---------- hero stage: the group forms ---------- */
function startStage() {
  /* Hero story, one product per loop: 1) people join  2) goal reached
     3) everyone pays the group price — then cross-fade to the next product.
     The page arrives showing item 1 finished, so it reads fine without this. */
  var el = $("#gb-stage"); if (!el || reduce) return;
  var items = []; try { items = JSON.parse(el.getAttribute("data-items") || "[]"); } catch (e) {}
  if (!items.length) return;
  var slots = $$(".gb-hs__p", el).filter(function (s) { return s.offsetParent !== null; });
  var fill = $("#gb-hs-fill", el), sn = $("#gb-sn", el), more = $("#gb-hs-more", el), plus = $("#gb-hs-plus", el),
      beats = $$("[data-beat]", el), swap = $(".gb-hs__swap", el), art = $("[data-hs-art]", el), link = $(".gb-hs__link", el),
      pager = $$(".gb-hs__pager i", el), mktBox = $(".gb-hs__pr--mkt", el), k = 0, it = items[0];
  function set(name, v) { var x = $('[data-hs="' + name + '"]', el); if (x) x.textContent = v; }
  function load(i) {
    it = items[i];
    set("t", it.t); set("dep", it.dep); set("p", it.p); set("m", it.m); set("s", it.s); set("lock", it.lock); set("of", it.of);
    mktBox.hidden = !it.m;
    art.style.background = "linear-gradient(145deg," + it.bg[0] + "," + it.bg[1] + ")";
    art.classList.toggle("gb-art--img", !!it.img);
    art.innerHTML = it.img ? '<img src="' + esc(it.img) + '" alt="">' : '<svg class="gb-ill" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + it.ill + "</svg>";
    if (link && it.url) { link.href = it.url; link.setAttribute("aria-label", it.t); }
    pager.forEach(function (p, j) { p.classList.toggle("on", j === i); });
  }
  function beat(n) {
    beats.forEach(function (b) { var x = +b.getAttribute("data-beat"); b.classList.toggle("on", x === n); b.classList.toggle("done", x < n); });
  }
  function show(n) {
    var g = it.g, f = Math.min(1, n / g), on = Math.min(slots.length, Math.round(f * slots.length));
    fill.style.width = (f * 100) + "%";
    sn.textContent = num(n);
    slots.forEach(function (s, i) { s.classList.toggle("on", i < on); });
    plus.textContent = n > on ? "+" + num(n - on) : "";
    more.textContent = n >= g ? more.getAttribute("data-won") : strip(it.more.replace("{k}", num(g - n)));
  }
  function run() {
    var g = it.g, n = Math.max(1, Math.round(g * 0.06)), step = Math.max(1, Math.round(g / 38));
    el.classList.remove("is-done", "is-won"); beat(1); show(n);
    var iv = setInterval(function () {
      n += step + Math.round(Math.random() * step);
      if (n < g) { show(n); return; }
      clearInterval(iv); show(g); beat(2); el.classList.add("is-won");
      setTimeout(function () { beat(3); el.classList.add("is-done"); }, 1400);
      setTimeout(next, 6200);
    }, 190);
  }
  /* Fade the card out, change product while it is invisible, fade back in, start again. */
  function next() {
    el.classList.add("is-swapping");
    setTimeout(function () {
      k = (k + 1) % items.length; load(k);
      el.classList.remove("is-done", "is-won"); beat(1); show(Math.max(1, Math.round(it.g * 0.06)));
      el.classList.remove("is-swapping");
      setTimeout(run, 500);
    }, 450);
  }
  load(0);
  setTimeout(run, 700);
}

/* ---------- banners ---------- */
function startBanners() {
  var b = $("#gb-ban"); if (!b) return;
  var s = $("#gb-slides"), n = +b.getAttribute("data-n") || 1, i = 0, iv = null;
  function go(k) {
    i = (k + n) % n; s.style.transform = "translateX(-" + (i * 100) + "%)"; b.setAttribute("data-on", i);
    $$("[data-ban]", b).forEach(function (d, j) { if (j === i) d.setAttribute("aria-current", "true"); else d.removeAttribute("aria-current"); });
  }
  if (n < 2) return;
  if (!reduce) iv = setInterval(function () { go(i + 1); }, 5500);
  b.addEventListener("mouseenter", function () { clearInterval(iv); });
  b.addEventListener("click", function (e) { var d = e.target.closest("[data-ban]"); if (d) { clearInterval(iv); go(+d.getAttribute("data-ban")); } });
  var x0 = null;
  b.addEventListener("touchstart", function (e) { x0 = e.touches[0].clientX; clearInterval(iv); }, { passive: true });
  b.addEventListener("touchend", function (e) { if (x0 === null) return; var dx = e.changedTouches[0].clientX - x0; if (Math.abs(dx) > 40) go(i + (dx < 0 ? 1 : -1)); x0 = null; });
}

/* ---------- reveal on scroll + count-up ---------- */
function countUp(el) {
  var to = +el.getAttribute("data-to"); if (!to || el.getAttribute("data-done")) return;
  el.setAttribute("data-done", "1"); var isTk = el.hasAttribute("data-tk"), t0 = performance.now();
  (function step(now) { var k = Math.min(1, (now - t0) / 1100); k = 1 - Math.pow(1 - k, 3); var v = Math.round(to * k);
    el.textContent = isTk ? tk(v) : num(v); if (k < 1) requestAnimationFrame(step); })(t0);
}
function armReveal() {
  if (!root.classList.contains("gb-rv-on")) { $$("[data-to]").forEach(countUp); return; }
  var io = new IntersectionObserver(function (es) {
    es.forEach(function (e) { if (!e.isIntersecting) return; e.target.classList.add("in"); $$("[data-to]", e.target).forEach(countUp); io.unobserve(e.target); });
  }, { rootMargin: "0px 0px -6% 0px", threshold: .1 });
  $$(".gb-rv, .gb-card, .gb-step, .gb-up, .gb-spot, .gb-sim").forEach(function (el) {
    el.classList.add("gb-rv");
    if (el.getBoundingClientRect().top < innerHeight * .95) { el.classList.add("in"); $$("[data-to]", el).forEach(countUp); } else io.observe(el);
  });
}

/* ---------- "X from Y joined" — real joins only ---------- */
function liveNotices() {
  var box = $("#gb-live"); if (!box || !($(".gb-r-home") || $(".gb-r-deal"))) return;
  post("recent").then(function (r) {
    var items = (r && r.ok && r.items) || []; if (!items.length) return;
    var k = 0;
    (function next() {
      if (!$("#gb-sheet").hidden) { setTimeout(next, 6000); return; }
      var x = items[k++ % items.length];
      var art = x.img ? '<div class="gb-art gb-art--img"><img src="' + esc(x.img) + '" alt=""></div>' : '<div class="gb-art" style="background:linear-gradient(145deg,' + x.bg[0] + "," + x.bg[1] + ')">' + ic("box") + "</div>";
      box.innerHTML = art + '<div><a href="' + esc(x.url) + '">' + t("live.joined", { name: esc(x.name), city: esc(x.city), deal: "<b>" + esc(x.deal) + "</b>" }) + "</a><small>" + esc(strip(x.ago)) + "</small></div>";
      box.classList.add("on");
      setTimeout(function () { box.classList.remove("on"); }, 4800);
      if (k < items.length * 2) setTimeout(next, 14000);
    })();
  });
}

/* ---------- deal page: quantity, pay-how, gallery ---------- */
var Q = 1, MODE = "dep";
function curDeal() { var dp = $("[data-deal-page]"); return dp ? DEALS[dp.getAttribute("data-deal-page")] : null; }
function dueNow(d) { return (MODE === "full" || d.pct >= 100 ? d.price : d.dep) * Q; }
function updateBuy() {
  var d = curDeal(); if (!d) return;
  Q = Math.max(1, Math.min(d.max, d.left > -1 ? Math.max(1, d.left) : d.max, Q));
  $$("[data-qout]").forEach(function (o) { o.textContent = num(Q); });
  var dv = $('[data-v="dep"]'), fv = $('[data-v="full"]');
  if (dv) dv.textContent = tk(d.dep * Q); if (fv) fv.textContent = tk(d.price * Q);
  $$("[data-joinlabel]").forEach(function (b) { b.textContent = strip(t("d.join", { tk: tk(dueNow(d)) })); });
  var g = $("[data-guard]"); if (g) g.innerHTML = t("d.guard", { g: num(d.goal), date: esc(d.endsTx), tk: tk(dueNow(d)) });
  $$("[data-mode]").forEach(function (b) { b.setAttribute("aria-checked", String(b.getAttribute("data-mode") === MODE)); });
}

/* ---------- the join sheet ---------- */
var sheet = $("#gb-sheet"), panel = $("#gb-sheet-p"), SH = null;
function openSheet(state) { SH = state; draw(); sheet.hidden = false; doc.body.style.overflow = "hidden"; }
function closeSheet() { sheet.hidden = true; doc.body.style.overflow = ""; SH = null; }
function art(d) {
  if (d.img) return '<div class="gb-art gb-art--img"><img src="' + esc(d.img) + '" alt=""></div>';
  var pic = d.svg ? '<svg class="gb-ill" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d.svg + "</svg>" : ic("box");
  return '<div class="gb-art" style="background:linear-gradient(145deg,' + d.bg[0] + "," + d.bg[1] + ')">' + pic + "</div>";
}

function openJoin(id) {
  var go = function () {
    var d = DEALS[id]; if (!d) { toast(t("err.generic")); return; }
    if (!d.full && d.pct < 100) MODE = "dep"; if (d.pct >= 100) MODE = "full";
    var a = S.addr || {};
    openSheet({ kind: "join", d: d, step: 1, otp: false, phone: "", f: { name: a.name || "", district: a.district || "Dhaka", area: a.area || "", addr: a.addr || "", pickup: a.pickup ? 1 : 0 } });
  };
  if (DEALS[id]) go(); else liveRefresh().then(go);
}
/* Sign-in only (votes, notify me, requests). then() runs after a successful sign-in. */
function needSignin(then) {
  if (S.logged && S.phoneOk) { then(); return; }
  openSheet({ kind: "signin", step: 2, otp: false, phone: "", then: then });
}

function lines(rows) { return '<div class="gb-lines">' + rows.map(function (r) { return "<div" + (r[2] ? ' class="' + r[2] + '"' : "") + "><span>" + r[0] + "</span><span>" + r[1] + "</span></div>"; }).join("") + "</div>"; }

function phoneStep(s) {
  return !s.otp
    ? '<div class="gb-stack"><div class="gb-field"><label for="gb-ph">' + t("s.phone") + '</label><div class="gb-phone"><span>+88</span><input id="gb-ph" inputmode="tel" autocomplete="tel-national" maxlength="14" placeholder="01XXXXXXXXX" value="' + esc(s.phone) + '"></div></div>' +
      '<p class="gb-hint">' + t("s.phone.p") + '</p><button class="gb-btn gb-btn--pri gb-btn--block" type="button" data-sendotp>' + t("s.send") + "</button></div>"
    : '<div class="gb-stack"><p>' + t("s.code", { p: esc(s.phone.slice(0, 3) + "•••" + s.phone.slice(-3)) }) + "</p>" +
      '<div class="gb-otp">' + [0, 1, 2, 3, 4, 5].map(function (i) { return '<input inputmode="numeric" autocomplete="' + (i ? "off" : "one-time-code") + '" aria-label="' + (i + 1) + '" data-otp="' + i + '">'; }).join("") + "</div>" +
      '<p class="gb-hint"><button class="gb-link" type="button" data-resend' + (s.until > Date.now() ? ' disabled data-until="' + s.until + '">' + strip(t("s.resend.in", { s: num(Math.ceil((s.until - Date.now()) / 1000)) })) : ">" + t("s.resend")) + '</button> · <button class="gb-link" type="button" data-chg>' + t("s.change") + "</button></p>" +
      '<button class="gb-btn gb-btn--pri gb-btn--block" type="button" data-verify>' + t("s.verify") + "</button></div>";
}

function draw() {
  var s = SH; if (!s) return;
  if (s.kind === "report") { drawReport(); return; }
  var head, body = "";
  if (s.kind === "signin") {
    head = '<div class="gb-sheet__top">' + (s.otp ? '<button class="gb-x" type="button" data-back aria-label="' + t("s.back") + '">' + ic("chev") + "</button>" : "") + '<h3 id="gb-sheet-h">' + t(S.logged ? "s.confirm.h" : "s.signin") + '</h3><button class="gb-x" type="button" data-close aria-label="Close">' + ic("x") + "</button></div>";
    panel.innerHTML = head + '<p class="gb-hint" style="margin-bottom:12px">' + t(S.logged ? "s.confirm.p" : "s.signin.p") + "</p>" + (s.otp ? "" : socialRow()) + phoneStep(s);
    wireSocial(panel, "s");
    focusFirst(); return;
  }
  var d = s.d, p = d.price, now = dueNow(d), pick = !!s.f.pickup && C.pickup;
  var del = pick ? 0 : (s.f.district === "Dhaka" ? d.feeD : d.feeO);
  var steps = S.logged && S.phoneOk ? [1, 3, 4] : [1, 2, 3, 4], titles = { 1: "s.h1", 2: S.logged ? "s.confirm.h" : "s.h2", 3: "s.h3", 4: "s.h4" };
  head = '<div class="gb-sheet__top">' + (s.step > 1 && s.step < 5 ? '<button class="gb-x" type="button" data-back aria-label="' + t("s.back") + '">' + ic("chev") + "</button>" : "") +
    '<h3 id="gb-sheet-h">' + (s.step < 5 ? t(titles[s.step]) : "") + '</h3><button class="gb-x" type="button" data-close aria-label="Close">' + ic("x") + "</button></div>" +
    (s.step < 5 ? '<div class="gb-dots">' + steps.map(function (i) { return '<i class="' + (i <= s.step ? "on" : "") + '"></i>'; }).join("") + "</div>" : "");
  var sum = '<div class="gb-sum">' + art(d) + '<div><div class="gb-sum__t">' + esc(d.title) + '</div><div class="gb-sum__m">' + tk(p) + " × " + num(Q) + " · " + (MODE === "dep" ? t("d.dep.k", { pct: num(d.pct) }) : t("d.full.k")) + "</div></div></div>";
  if (s.step === 1) {
    body = '<div class="gb-stack">' + sum +
      '<div class="gb-row"><span class="gb-k">' + t("d.qty") + ' <span style="font-weight:500;color:var(--ink-3)">· ' + t("d.max", { n: num(d.max) }) + '</span></span><span class="gb-qty"><button type="button" data-q="-1">−</button><output data-qout>' + num(Q) + '</output><button type="button" data-q="1">+</button></span></div>' +
      (d.full && d.pct < 100 ? '<div class="gb-opts" role="radiogroup">' +
        '<button type="button" class="gb-opt" role="radio" data-mode="dep" aria-checked="' + (MODE === "dep") + '"><span class="gb-opt__k">' + t("d.dep.k", { pct: num(d.pct) }) + '</span><span class="gb-opt__v">' + tk(d.dep * Q) + '</span><span class="gb-opt__s">' + t("d.dep.s") + "</span></button>" +
        '<button type="button" class="gb-opt" role="radio" data-mode="full" aria-checked="' + (MODE === "full") + '"><span class="gb-opt__k">' + t("d.full.k") + '</span><span class="gb-opt__v">' + tk(p * Q) + '</span><span class="gb-opt__s">' + t("d.full.s") + "</span></button></div>" : "") +
      '<button class="gb-btn gb-btn--pri gb-btn--block" type="button" data-next>' + t("s.cont") + "</button></div>";
  } else if (s.step === 2) {
    body = (S.logged ? '<p class="gb-hint" style="margin-bottom:12px">' + t("s.confirm.p") + "</p>" : (s.otp ? "" : socialRow())) + phoneStep(s);
  } else if (s.step === 3) {
    var opts = (C.districts || []).map(function (x) { return '<option value="' + esc(x[0]) + '"' + (x[0] === s.f.district ? " selected" : "") + ">" + esc(x[1]) + "</option>"; }).join("");
    body = '<div class="gb-stack">' +
      '<div class="gb-field"><label for="gb-nm">' + t("s.name") + '</label><input id="gb-nm" autocomplete="name" value="' + esc(s.f.name) + '"></div>' +
      '<div class="gb-field"><label for="gb-di">' + t("s.district") + '</label><select id="gb-di">' + opts + "</select></div>" +
      '<div data-addr' + (pick ? " hidden" : "") + ' class="gb-stack"><div class="gb-field"><label for="gb-ar">' + t("s.area") + '</label><input id="gb-ar" value="' + esc(s.f.area) + '"></div>' +
      '<div class="gb-field"><label for="gb-ad">' + t("s.addr") + '</label><input id="gb-ad" autocomplete="street-address" value="' + esc(s.f.addr) + '"></div></div>' +
      (C.pickup ? '<label class="gb-hint" style="display:flex;gap:10px;align-items:center;cursor:pointer"><input type="checkbox" id="gb-pk"' + (pick ? " checked" : "") + ' style="width:18px;height:18px;accent-color:var(--teal)">' + t("s.pickup") + "</label>" : "") +
      '<button class="gb-btn gb-btn--pri gb-btn--block" type="button" data-next>' + t("s.cont") + "</button></div>";
  } else if (s.step === 4) {
    var rows = MODE === "dep"
      ? [[t("s.price", { q: num(Q) }), tk(p * Q)], [t("s.dep", { pct: num(d.pct) }), tk(now)], [t("s.later"), tk(p * Q - now + del), "gb-later"], [t("s.total"), tk(now), "gb-tot"]]
      : [[t("s.price", { q: num(Q) }), tk(p * Q)], [t("s.del"), tk(del)], [t("s.total"), tk(now + del), "gb-tot"]];
    var pay = MODE === "dep" ? now : now + del;
    body = '<div class="gb-stack">' + sum + lines(rows) +
      (pick ? '<p class="gb-hint">' + t("s.pickup.at", { a: esc(C.pickupAt) }) + "</p>" : "") +
      (d.ends ? '<div class="gb-guard">' + ic("shield") + "<span>" + t("d.guard", { g: num(d.goal), date: esc(d.endsTx), tk: tk(pay) }) + "</span></div>" : "") +
      '<button class="gb-btn gb-btn--pri gb-btn--block" type="button" data-pay-now>' + ic("lock") + "<span>" + t("s.pay", { tk: tk(pay) }) + "</span></button>" +
      '<p class="gb-ssl">' + ic("lock") + t("s.ssl") + "</p></div>";
  } else {
    body = '<div class="gb-redir"><div class="gb-spin"></div><b>' + t("s.redir") + "</b></div>";
  }
  panel.innerHTML = head + body;
  if (s.step === 2) wireSocial(panel, "j" + d.id);
  focusFirst();
}
function prefill() {
  var a = S.addr || {};
  SH.f = { name: SH.f.name || a.name || "", district: SH.f.district || a.district || "Dhaka", area: SH.f.area || a.area || "", addr: SH.f.addr || a.addr || "", pickup: SH.f.pickup };
}
function focusFirst() { var f = $("input:not([type=checkbox]),[data-next],[data-pay-now]", panel); if (f && SH && SH.step !== 5) setTimeout(function () { f.focus(); }, 40); }
function nextStep() {
  var s = SH;
  if (s.step === 1) s.step = S.logged && S.phoneOk ? 3 : 2;
  else if (s.step === 2) s.step = 3;
  else if (s.step === 3) {
    s.f.name = $("#gb-nm").value.trim(); s.f.district = $("#gb-di").value;
    s.f.area = ($("#gb-ar") || {}).value || ""; s.f.addr = ($("#gb-ad") || {}).value || "";
    s.f.pickup = $("#gb-pk") && $("#gb-pk").checked ? 1 : 0;
    if (!s.f.name) { toast(t("s.need", { f: t("s.name") })); $("#gb-nm").focus(); return; }
    if (!s.f.pickup && (!s.f.area.trim() || !s.f.addr.trim())) { toast(t("s.need", { f: t("s.addr") })); (s.f.area.trim() ? $("#gb-ad") : $("#gb-ar")).focus(); return; }
    s.step = 4;
  }
  draw();
}
function prevStep() {
  var s = SH;
  if (s.otp) { s.otp = false; } else if (s.step === 3) { s.step = S.logged && S.phoneOk ? 1 : 2; } else { s.step--; }
  if (s.kind === "signin" && s.step < 2) { closeSheet(); return; }
  draw();
}

/* phone + code, shared by the sheet and the orders page */
function sendCode(btn, ph, done) {
  ph = ph.replace(/[^\d০-৯]/g, "").replace(/[০-৯]/g, function (c) { return "০১২৩৪৫৬৭৮৯".indexOf(c); }).replace(/^8?8/, "");
  if (!/^01[3-9]\d{8}$/.test(ph)) { toast(t("s.bad.phone")); return; }
  busy(btn, true);
  ready.then(function () { return post("otp_send", { phone: ph }); }).then(function (r) {
    busy(btn, false);
    if (!r.ok) { toast(r.error); return; }
    toast(t("s.code.sent")); done(ph, Date.now() + (r.wait || 30) * 1000);
  });
}
function verifyCode(btn, ph, box, done) {
  var code = $$("[data-otp]", box).map(function (i) { return i.value; }).join("");
  if (!/^\d{6}$/.test(code)) { toast(t("s.bad.code")); return; }
  busy(btn, true);
  post("otp_verify", { phone: ph, code: code }).then(function (r) {
    busy(btn, false);
    if (!r.ok) { toast(r.error); $$("[data-otp]", box).forEach(function (i) { i.value = ""; }); var f = $("[data-otp]", box); if (f) f.focus(); return; }
    var linking = S.logged;
    S.logged = true; S.phoneOk = true; S.nonce = r.nonce; S.addr = r.addr; toast(t(linking ? "s.linked" : "s.signedin"));
    post("session").then(function (x) { applySession(x); });
    done();
  });
}
function drawSignin(host, done) {
  var st = { otp: false, phone: "" };
  function paint() {
    host.innerHTML = phoneStep(st);
    host.onclick = function (e) {
      var b;
      if ((b = e.target.closest("[data-sendotp]"))) sendCode(b, $("#gb-ph", host).value, function (ph, until) { st.phone = ph; st.otp = true; st.until = until; paint(); var f = $("[data-otp]", host); if (f) f.focus(); });
      else if ((b = e.target.closest("[data-resend]"))) sendCode(b, st.phone, function (ph, until) { st.until = until; b.setAttribute("data-until", until); b.disabled = true; });
      else if (e.target.closest("[data-chg]")) { st.otp = false; paint(); }
      else if ((b = e.target.closest("[data-verify]"))) verifyCode(b, st.phone, host, done);
    };
  }
  paint();
}

/* ---------- clicks ---------- */
doc.addEventListener("click", function (e) {
  var el = e.target.closest ? e.target : null; if (!el) return;
  var b;
  if ((b = el.closest("[data-join]"))) { e.preventDefault(); ready.then(function () { openJoin(b.getAttribute("data-join")); }); return; }
  if ((b = el.closest("[data-close]"))) { e.preventDefault(); var rl = b.hasAttribute("data-reload") || (SH && SH.kind === "report" && SH.done); closeSheet(); if (rl) location.reload(); return; }
  if ((b = el.closest("[data-report]"))) { openSheet({ kind: "report", order: b.getAttribute("data-report"), key: b.getAttribute("data-key") || "", type: "", text: "", files: [] }); return; }
  if (SH && SH.kind === "report") {
    if ((b = el.closest("[data-rtype]"))) { SH.text = ($("#rp-text") || {}).value || SH.text; SH.type = b.getAttribute("data-rtype"); drawReport(); return; }
    if ((b = el.closest("[data-rrm]"))) { SH.text = ($("#rp-text") || {}).value || SH.text; var gone = SH.files.splice(+b.getAttribute("data-rrm"), 1)[0]; if (gone) URL.revokeObjectURL(gone.url); drawReport(); return; }
    if ((b = el.closest("[data-rsend]"))) { SH.text = ($("#rp-text") || {}).value || ""; rpSend(b); return; }
  }
  if ((b = el.closest("[data-cat]"))) {
    var cat = b.getAttribute("data-cat"), shown = 0;
    $$(".gb-chip[data-cat]").forEach(function (c) { c.setAttribute("aria-pressed", String(c.getAttribute("data-cat") === cat)); });
    $$("#live .gb-card").forEach(function (c) { var on = cat === "all" || (" " + c.getAttribute("data-cats") + " ").indexOf(" " + cat + " ") > -1; c.hidden = !on; if (on) { shown++; c.classList.add("in"); } });
    var em = $("#live .gb-empty"); if (em) em.hidden = shown > 0;
    if (b.hasAttribute("data-jump")) { var lv = $("#live"); if (lv) lv.scrollIntoView({ behavior: reduce ? "auto" : "smooth" }); }
    return;
  }
  if ((b = el.closest("[data-mode]"))) { MODE = b.getAttribute("data-mode"); if (SH) draw(); else updateBuy(); return; }
  if ((b = el.closest("[data-q]"))) {
    var d = SH ? SH.d : curDeal(); if (!d) return;
    var cap = d.left > -1 ? Math.min(d.max, d.left) : d.max;
    Q = Math.max(1, Math.min(cap, Q + +b.getAttribute("data-q"))); if (SH) draw(); updateBuy(); return;
  }
  if ((b = el.closest("[data-img]"))) {
    var main = $(".gb-gal > .gb-art img"); if (main) main.src = b.getAttribute("data-img");
    $$(".gb-thumbs [data-img]").forEach(function (x) { if (x === b) x.setAttribute("aria-current", "true"); else x.removeAttribute("aria-current"); });
    return;
  }
  if ((b = el.closest("[data-vote]"))) {
    ready.then(function () { needSignin(function () {
      busy(b, true);
      post("vote", { id: b.getAttribute("data-vote") }).then(function (r) {
        busy(b, false); if (!r.ok) { toast(r.error); return; }
        b.setAttribute("aria-pressed", String(r.on)); $("b", b).textContent = r.n;
        var m = $(".gb-req__m", b.closest(".gb-req")); if (m) m.innerHTML = r.label;
        if (r.on) toast(t("r.voted"));
      });
    }); });
    return;
  }
  if ((b = el.closest("[data-notify]"))) {
    ready.then(function () { needSignin(function () {
      busy(b, true);
      post("watch", { id: b.getAttribute("data-notify") }).then(function (r) {
        busy(b, false); if (!r.ok) { toast(r.error); return; }
        markNotified(b); toast(t("t.notify"));
        $$('[data-watch-n="' + b.getAttribute("data-notify") + '"]').forEach(function (m) { m.innerHTML = r.label; });
      });
    }); });
    return;
  }
  if ((b = el.closest("[data-copy]"))) {
    e.preventDefault(); var u = b.getAttribute("data-copy") || location.href;
    if (navigator.share && matchMedia("(pointer:coarse)").matches) { navigator.share({ url: u, title: doc.title }).catch(function () {}); return; }
    (navigator.clipboard ? navigator.clipboard.writeText(u) : Promise.reject()).then(function () { toast(t("d.copied")); }, function () { window.prompt("", u); });
    return;
  }
  if ((b = el.closest("[data-cancel]"))) {
    if (!window.confirm(strip(t("cancel.ask")))) return;
    busy(b, true);
    ready.then(function () { return post("cancel", { order: b.getAttribute("data-order"), key: b.getAttribute("data-key") || "" }); }).then(function (r) {
      if (!r.ok) { busy(b, false); toast(r.error); return; }
      toast(t("cancel.done")); setTimeout(function () { location.reload(); }, 900);
    });
    return;
  }
  if ((b = el.closest("[data-pay]"))) {
    busy(b, true);
    ready.then(function () { return post("pay", { order: b.getAttribute("data-order"), key: b.getAttribute("data-key") || "" }); }).then(function (r) {
      if (!r.ok) { busy(b, false); toast(r.error); return; }
      location.href = r.redirect;
    });
    return;
  }
  if ((b = el.closest("[data-atab]"))) {
    var tab = b.getAttribute("data-atab");
    $$("[data-atab]").forEach(function (x) { x.setAttribute("aria-selected", String(x === b)); });
    $$("[data-apanel]").forEach(function (p) { p.hidden = p.getAttribute("data-apanel") !== tab; });
    if (history.replaceState) { var q = new URLSearchParams(location.search); q.set("tab", tab); history.replaceState(null, "", location.pathname + "?" + q); }
    return;
  }
  if ((b = el.closest("[data-ofilter]"))) {
    var f = b.getAttribute("data-ofilter");
    $$("[data-ofilter]").forEach(function (x) { x.setAttribute("aria-pressed", String(x === b)); });
    $$("[data-og]").forEach(function (o) { o.hidden = f !== "all" && o.getAttribute("data-og") !== f; });
    return;
  }
  if ((b = el.closest("[data-delreq]"))) {
    if (!window.confirm(strip(t("acc.del.ask")))) return;
    busy(b, true);
    post("delreq").then(function (r) { busy(b, false); if (!r.ok) { toast(r.error); return; } b.disabled = true; b.textContent = r.msg; toast(r.msg); });
    return;
  }
  if ((b = el.closest("[data-trk-q]"))) {
    var tq = $("#gb-tq"); if (tq) { tq.value = b.getAttribute("data-trk-q"); $("#gb-trkform").dispatchEvent(new Event("submit", { cancelable: true, bubbles: true })); }
    return;
  }
  if ((b = el.closest("[data-logout]"))) { post("logout").then(function () { location.href = C.urls.home; }); return; }

  if (!SH) return;
  if (el.closest("[data-next]")) { nextStep(); return; }
  if (el.closest("[data-back]")) { prevStep(); return; }
  if ((b = el.closest("[data-sendotp]"))) { sendCode(b, $("#gb-ph").value, function (ph, until) { SH.phone = ph; SH.otp = true; SH.until = until; draw(); }); return; }
  if ((b = el.closest("[data-resend]"))) { sendCode(b, SH.phone, function (ph, until) { SH.until = until; b.setAttribute("data-until", until); b.disabled = true; }); return; }
  if (el.closest("[data-chg]")) { SH.otp = false; draw(); return; }
  if ((b = el.closest("[data-verify]"))) {
    verifyCode(b, SH.phone, panel, function () {
      if (SH.kind === "signin") { var then = SH.then; closeSheet(); if (then) then(); return; }
      prefill(); SH.otp = false; SH.step = 3; draw();
    });
    return;
  }
  if ((b = el.closest("[data-pay-now]"))) {
    var s = SH, f = s.f; busy(b, true);
    post("join", { deal: s.d.id, qty: Q, mode: MODE, name: f.name, district: f.district, area: f.area, addr: f.addr, pickup: f.pickup ? "1" : "0" }).then(function (r) {
      if (!r.ok) {
        busy(b, false); toast(r.error);
        if (r.need === "phone") { S.phoneOk = false; s.otp = false; s.step = 2; draw(); }
        else if (/sign|লগইন/i.test(r.error)) { S.logged = false; s.step = 2; draw(); }
        return;
      }
      s.step = 5; draw(); location.href = r.redirect;
    });
  }
});
function markNotified(b) { b.disabled = true; var sp = $("span", b); if (sp) sp.textContent = strip(t("up.notified")); }

doc.addEventListener("change", function (e) {
  if (e.target.id === "rp-file" && SH && SH.kind === "report") {
    var picked = Array.prototype.slice.call(e.target.files || [], 0, RP_MAX - SH.files.length), s = SH;
    s.text = ($("#rp-text") || {}).value || s.text;
    Promise.all(picked.map(rpShrink)).then(function (blobs) {
      var skipped = 0;
      blobs.forEach(function (b) { if (b && s.files.length < RP_MAX) s.files.push({ blob: b, url: URL.createObjectURL(b) }); else skipped++; });
      if (skipped) toast(t("rp.err.kind"));
      if (SH === s) drawReport();
    });
    return;
  }
  var pr = e.target.getAttribute && e.target.getAttribute("data-pref");
  if (pr) {
    var box = e.target; box.disabled = true;
    post("pref", { key: pr, on: box.checked ? "1" : "0" }).then(function (r) { box.disabled = false; if (!r.ok) { box.checked = !box.checked; toast(r.error); return; } toast(r.msg); });
    return;
  }
  if (e.target.id === "gb-pk" && SH) { var a = $("[data-addr]", panel); if (a) a.hidden = e.target.checked; }
});
doc.addEventListener("keydown", function (e) {
  if (e.key === "Escape" && SH) closeSheet();
  if (e.key === "Backspace" && e.target.hasAttribute && e.target.hasAttribute("data-otp") && !e.target.value) {
    var p = e.target.previousElementSibling; if (p) { p.focus(); p.value = ""; }
  }
  if (e.key === "Enter" && e.target.id === "gb-ph") { var s = e.target.closest(".gb-stack"); var btn = s && $("[data-sendotp]", s); if (btn) btn.click(); }
});
doc.addEventListener("input", function (e) {
  if (e.target.id === "rp-text" && SH && SH.kind === "report") { SH.text = e.target.value; return; }
  var el = e.target; if (!el.hasAttribute || !el.hasAttribute("data-otp")) return;
  var v = el.value.replace(/[০-৯]/g, function (c) { return "০১২৩৪৫৬৭৮৯".indexOf(c); }).replace(/\D/g, "");
  if (v.length > 1) { // pasted or autofilled the whole code
    var box = el.parentNode, ins = $$("[data-otp]", box);
    v.slice(0, 6).split("").forEach(function (c, i) { if (ins[i]) ins[i].value = c; });
    var btn = box.parentNode.querySelector("[data-verify]"); if (v.length >= 6 && btn) btn.click(); return;
  }
  el.value = v;
  if (v && el.nextElementSibling) el.nextElementSibling.focus();
  if (v && !el.nextElementSibling) { var vb = el.parentNode.parentNode.querySelector("[data-verify]"); if (vb) vb.click(); }
});

/* ---------- forms ---------- */
doc.addEventListener("submit", function (e) {
  var f = e.target;
  if (f.id === "gb-trkform") {
    e.preventDefault();
    var q = $("#gb-tq").value.trim(), out = $("#gb-trkres"), btn = $("button[type=submit]", f); if (!q) return;
    busy(btn, true);
    post("track", { q: q }).then(function (r) {
      busy(btn, false);
      out.innerHTML = r.ok ? r.html : '<div class="gb-alert"><p>' + esc(r.error) + "</p></div>";
      if (r.ok && history.replaceState) history.replaceState(null, "", "?q=" + encodeURIComponent(q));
    });
    return;
  }
  if (f.id === "gb-profile") {
    e.preventDefault();
    var btn = $("button[type=submit]", f), fd = new FormData(f), data = {};
    fd.forEach(function (v, k) { data[k] = v; }); data.pickup = f.pickup && f.pickup.checked ? "1" : "0";
    busy(btn, true);
    post("profile", data).then(function (r) { busy(btn, false); if (!r.ok) { toast(r.error); return; } toast(r.msg); S.name = data.name; S.addr = { name: data.name, district: data.district, area: data.area, addr: data.addr, pickup: data.pickup === "1" }; paintAcct(); });
    return;
  }
  if (f.id === "gb-reqform") {
    e.preventDefault();
    var w = $("#rq-what"); if (w.value.trim().length < 3) { toast(t("s.need", { f: t("r.form.what") })); w.focus(); return; }
    ready.then(function () { needSignin(function () {
      var btn = $("button[type=submit]", f); busy(btn, true);
      post("request", { what: w.value.trim(), link: $("#rq-link").value.trim(), price: $("#rq-price").value.trim(), note: $("#rq-note").value.trim() }).then(function (r) {
        busy(btn, false); if (!r.ok) { toast(r.error); return; }
        toast(t("r.sent")); f.reset();
      });
    }); });
  }
});


/* ---------- email button: the address is assembled here, never in the page source ---------- */
$$("[data-mu]").forEach(function (a) {
  var r = function (s) { return s.split("").reverse().join(""); };
  a.href = "mailto:" + r(a.getAttribute("data-mu")) + "@" + r(a.getAttribute("data-md"));
});

/* ---------- price-drop simulator ---------- */
function startSim() {
  var box = $(".gb-sim"); if (!box) return;
  var tiers = JSON.parse(box.getAttribute("data-tiers") || "[]"); if (!tiers.length) return;
  var mkt = +box.getAttribute("data-mkt"), max = +box.getAttribute("data-max");
  var range = $("input[type=range]", box), dots = $$(".gb-sim__dots i", box), per = max / dots.length;
  var outN = $("[data-sim-n]", box), outP = $("[data-sim-p]", box), msg = $("[data-sim-msg]", box), save = $("[data-sim-save]", box), note = $("[data-sim-note]", box);
  tiers.forEach(function (t) { var k = Math.min(dots.length - 1, Math.ceil(t[0] / per) - 1); if (dots[k]) dots[k].classList.add("tier"); });
  function show(n) {
    var price = tiers[0][1], idx = -1;
    tiers.forEach(function (t, i) { if (n >= t[0]) { price = t[1]; idx = i; } });
    var below = idx < 0;
    box.classList.toggle("is-below", below);
    outN.textContent = num(n);
    outP.textContent = tk(price);
    msg.textContent = below ? strip(t("sim.wait")) : strip(t("d.group"));
    save.textContent = !below && mkt > price ? strip(t("sim.save", { tk: tk(mkt - price) })) : "";
    var next = tiers[idx + 1];
    note.innerHTML = below ? t("sim.below", { k: num(tiers[0][0] - n) })
      : next ? t("sim.at") + " " + t("sim.next", { k: num(next[0] - n), tk: tk(next[1]) }) : t("sim.at") + " " + t("sim.best");
    dots.forEach(function (d, i) { d.classList.toggle("on", (i + 1) * per <= n + per / 2); });
    $$(".gb-sim__chip", box).forEach(function (c) { c.classList.toggle("on", n >= +c.getAttribute("data-q")); });
    range.style.setProperty("--v", (n / max * 100) + "%");
  }
  range.addEventListener("input", function () { show(+range.value); });
  show(+range.value);
  // Once visible, play it once: people join up to the first price drop.
  if (!reduce && "IntersectionObserver" in window) {
    var played = false, io = new IntersectionObserver(function (es) {
      if (played || !es[0].isIntersecting) return; played = true; io.disconnect();
      var from = +range.value, to = Math.min(max, (tiers[1] || tiers[0])[0] + Math.round(per)), t0 = performance.now();
      (function step(now) {
        var k = Math.min(1, (now - t0) / 2600); k = 1 - Math.pow(1 - k, 3);
        range.value = Math.round(from + (to - from) * k); show(+range.value);
        if (k < 1 && !box.hasAttribute("data-touched")) requestAnimationFrame(step);
      })(t0);
    }, { threshold: .45 });
    io.observe(box);
    range.addEventListener("pointerdown", function () { box.setAttribute("data-touched", "1"); });
  }
}


/* ---------- /deals/: tabs, category, sort ---------- */
function startAll() {
  var root = $("#gb-all"); if (!root) return;
  var grid = $(".gb-all__grid", root), empty = $(".gb-all__empty", root), sort = $("#gb-sort");
  var cards = $$(".gb-card", grid);
  function apply(push) {
    var tab = root.getAttribute("data-tab"), cat = root.getAttribute("data-cat") || "all", by = sort.value, shown = 0;
    $$(".gb-tab", root).forEach(function (b) { b.setAttribute("aria-selected", String(b.getAttribute("data-tab") === tab)); });
    $$("[data-acat]", root).forEach(function (b) { b.setAttribute("aria-pressed", String(b.getAttribute("data-acat") === cat)); });
    var key = function (c) {
      var a = function (k) { return +c.getAttribute("data-" + k) || 0; };
      if (by === "save") return -a("off");
      if (by === "pop") return -a("n");
      if (by === "new") return -a("new");
      return tab === "ended" ? -a("ends") : (a("ends") || 9e12);
    };
    cards.slice().sort(function (x, y) { return key(x) - key(y); }).forEach(function (c) {
      var on = c.getAttribute("data-st") === tab && (cat === "all" || (" " + c.getAttribute("data-cats") + " ").indexOf(" " + cat + " ") > -1);
      c.hidden = !on; if (on) { shown++; c.classList.add("in"); }
      grid.appendChild(c);
    });
    empty.hidden = shown > 0;
    if (push && history.replaceState) {
      var q = new URLSearchParams(location.search); q.set("tab", tab); if (cat === "all") q.delete("cat"); else q.set("cat", cat);
      history.replaceState(null, "", location.pathname + "?" + q.toString());
    }
  }
  root.addEventListener("click", function (e) {
    var b = e.target.closest(".gb-tab"); if (b) { root.setAttribute("data-tab", b.getAttribute("data-tab")); apply(true); return; }
    b = e.target.closest("[data-acat]"); if (b) { root.setAttribute("data-cat", b.getAttribute("data-acat")); apply(true); }
  });
  sort.addEventListener("change", function () { apply(false); });
  apply(false);
}


/* ---------- "Report a problem" on a delivered order ----------
   Photos are shrunk in the browser first (≤2048 px JPEG) so a 10 MB phone photo
   never hits the host's upload limit; the server then validates and compresses
   them to WebP. No `capture` attribute: customers can pick from the gallery. */
var RP_MAX = 5;
function rpShrink(file) {
  var keep = /^image\/(jpeg|png|webp)$/.test(file.type) && file.size <= 1.5 * 1024 * 1024;
  if (keep) return Promise.resolve(file);
  var decode = window.createImageBitmap
    ? createImageBitmap(file, { imageOrientation: "from-image" })
    : new Promise(function (res, rej) { var i = new Image(); i.onload = function () { res(i); }; i.onerror = rej; i.src = URL.createObjectURL(file); });
  return decode.then(function (img) {
    var w = img.width, h = img.height, k = Math.min(1, 2048 / Math.max(w, h));
    var c = doc.createElement("canvas"); c.width = Math.round(w * k); c.height = Math.round(h * k);
    c.getContext("2d").drawImage(img, 0, 0, c.width, c.height);
    return new Promise(function (res) { c.toBlob(function (b) { res(b || file); }, "image/jpeg", 0.85); });
  }).catch(function () {
    /* Can't decode (e.g. HEIC outside Safari): only send it if the server can read it. */
    return /^image\/(jpeg|png|webp)$/.test(file.type) ? file : null;
  });
}
function drawReport() {
  var s = SH, types = ["faulty", "damaged", "missing", "wrong", "other"];
  var head = '<div class="gb-sheet__top"><h3 id="gb-sheet-h">' + t("rp.h") + '</h3><button class="gb-x" type="button" data-close aria-label="Close">' + ic("x") + "</button></div>";
  if (s.done) {
    panel.innerHTML = head + '<div class="gb-done"><div class="gb-done__ic">' + ic("check") + "</div><h3>" + t("rp.done") + "</h3><p>" + esc(s.done) + '</p><button class="gb-btn gb-btn--ghost gb-btn--block" type="button" data-close data-reload>' + t("s.done.see") + "</button></div>";
    return;
  }
  var thumbs = s.files.map(function (f, i) {
    return '<span class="gb-rp__th"><img src="' + f.url + '" alt=""><button type="button" data-rrm="' + i + '" aria-label="Remove">' + ic("x") + "</button></span>";
  }).join("");
  panel.innerHTML = head + '<p class="gb-hint" style="margin-bottom:12px">' + t("rp.p") + "</p>" +
    '<div class="gb-stack"><div><span class="gb-k">' + t("rp.what") + '</span><div class="gb-rp__types" role="radiogroup">' +
      types.map(function (x) { return '<button type="button" class="gb-chip" role="radio" data-rtype="' + x + '" aria-checked="' + (s.type === x) + '" aria-pressed="' + (s.type === x) + '">' + t("rp.t." + x) + "</button>"; }).join("") + "</div></div>" +
    '<div class="gb-field"><label for="rp-text">' + t("rp.text") + '</label><textarea id="rp-text" maxlength="2000" placeholder="' + esc(strip(t("rp.text.p"))) + '">' + esc(s.text) + "</textarea></div>" +
    '<div><span class="gb-k">' + t("rp.photos", { n: num(RP_MAX) }) + '</span><div class="gb-rp__photos">' + thumbs +
      (s.files.length < RP_MAX ? '<label class="gb-rp__add">' + ic("up") + "<span>" + t("rp.add") + '</span><input type="file" id="rp-file" accept="image/*" multiple hidden></label>' : "") +
      '</div><p class="gb-hint">' + t("rp.photos.p") + "</p></div>" +
    '<button class="gb-btn gb-btn--pri gb-btn--block" type="button" data-rsend' + (s.busy ? " disabled" : "") + ">" + (s.busy ? esc(strip(t("rp.sending", { p: num(s.pct || 0) }))) : t("rp.send")) + "</button></div>";
}
function rpSend(btn) {
  var s = SH;
  if (!s.type) { toast(t("rp.err.type")); return; }
  if ((s.text || "").trim().length < 10) { toast(t("rp.err.text")); var ta = $("#rp-text"); if (ta) ta.focus(); return; }
  if (s.type !== "other" && !s.files.length) { toast(t("rp.err.photo")); return; }
  s.busy = true; s.pct = 0; drawReport();
  ready.then(function () { return post("session"); }).then(function (x) {
    if (x && x.ok) S.nonce = x.nonce;
    var fd = new FormData();
    fd.append("action", "slgb"); fd.append("op", "report"); fd.append("lang", LANG); fd.append("nonce", S.nonce);
    fd.append("order", s.order); fd.append("key", s.key || ""); fd.append("type", s.type); fd.append("text", s.text);
    s.files.forEach(function (f, i) { fd.append("photos[]", f.blob, "photo" + (i + 1) + (f.blob.type === "image/png" ? ".png" : f.blob.type === "image/webp" ? ".webp" : ".jpg")); });
    var xhr = new XMLHttpRequest();
    xhr.open("POST", C.ajax);
    xhr.upload.onprogress = function (e) { if (e.lengthComputable && SH === s) { s.pct = Math.round(e.loaded / e.total * 100); var b = $("[data-rsend]", panel); if (b) b.textContent = strip(t("rp.sending", { p: num(s.pct) })); } };
    xhr.onload = function () {
      var r = null; try { r = JSON.parse(xhr.responseText); } catch (e) {}
      s.busy = false;
      if (r && r.ok) { s.done = r.msg; drawReport(); return; }
      drawReport(); toast(r && r.error ? r.error : (xhr.status === 413 ? t("rp.err.big") : t("err.generic")));
    };
    xhr.onerror = function () { s.busy = false; drawReport(); toast(t("err.net")); };
    xhr.send(fd);
  });
}

/* ---------- boot ---------- */
tick(); startStage(); startBanners(); startSim(); startAll(); armReveal();
if ($("[data-deal]") || $("[data-deal-page]")) ready.then(liveRefresh);
setTimeout(liveNotices, 6000);
var tq = $("#gb-tq"); if (tq && tq.value) { var tf = $("#gb-trkform"); if (tf) tf.dispatchEvent(new Event("submit", { cancelable: true, bubbles: true })); }
})();
