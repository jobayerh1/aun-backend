"""Bangla Play Store screenshots 01-07, made FROM the English ones in listing-2.8.0/.

Each English image keeps its exact background, phone frame and camera. Only two
things change:
  1. the app screen: the English capture is located inside the image (scale +
     position found by matching), and the Bangla capture from bn-screens/ is
     pasted over exactly those pixels (frame edges and the camera stay on top);
  2. the headline: wiped to the background and redrawn in Bangla by Chrome
     (PIL cannot shape Bangla), in the colours sampled from the English words.

    python bn_listing.py            -> playstore/listing-2.8.0-bn/0N-....png
"""
import json, pathlib, urllib.parse
import numpy as np
from PIL import Image
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
PS = HERE.parent
ANIM = PS.parent
EN_DIR = PS / "listing-2.8.0"
OUT = PS / "listing-2.8.0-bn"
BN = ANIM / "bn-screens"

# file, English capture used in it, Bangla capture, Bangla headline lines
SHOTS = [
    ("01-everything-after-you-buy.png", ANIM / "Screenshot_20260817-185608.png", "home-1-dark.png",
     ["কেনার পরের সবকিছু", "এক অ্যাপে"]),
    ("02-your-phone-is-the-remote.png", ANIM / "remote-raw" / "a005-light-en.png", "remote-a004pro-light.png",
     ["রিমোট হারিয়েছে?", "আপনার ফোনই রিমোট"]),
    ("03-your-warranty.png", ANIM / "My devices tab 2.8.0.png", "my-devices-light.png",
     ["আপনার ওয়ারেন্টি", "সবসময় পকেটে"]),
    ("04-parts-and-repairs.png", ANIM / "support tab_2.png", "support-2-light.png",
     ["পার্টস আর রিপেয়ার", "দরজা পর্যন্ত ট্র্যাকিং"]),
    ("05-ask-in-the-app.png", ANIM / "Screenshot_20260817-185721.png", "new-ticket-dark.png",
     ["অ্যাপেই জিজ্ঞেস করুন", "কিছুই হারায় না"]),
    ("06-for-your-exact-model.png", ANIM / "My devices tab_details_1 2.8.0.png", "detail-firmware-light.png",
     ["আপনার মডেলের", "ফার্মওয়্যার, ম্যানুয়াল", "আর ভিডিও"]),
    ("07-see-what-screen-size.png", ANIM / "Screenshot_20260817-185647.png", "planner-dark.png",
     ["আপনার ঘরে কত বড়", "পর্দা হবে, দেখে নিন"]),
]


def gray(im):
    return np.asarray(im.convert("L")).astype(np.float32)


def locate(L, R):
    """Scale s and top-left (x0, y0) at which capture R (1080x2424) sits in listing L."""
    Lg = gray(L)
    Rg = gray(R)
    q = 4
    Lq = gray(L.resize((L.width // q, L.height // q), Image.BILINEAR))
    ys, xs = np.mgrid[300:1800:30, 60:1020:30]            # content sample points (capture px)
    best = None
    for s in np.arange(0.45, 0.80, 0.0025):
        Rq = gray(R.resize((max(1, round(1080 * s / q)), max(1, round(2424 * s / q))), Image.BILINEAR))
        py = np.clip((ys * s / q).astype(int), 0, Rq.shape[0] - 1)
        px = np.clip((xs * s / q).astype(int), 0, Rq.shape[1] - 1)
        vals = Rq[py, px]
        cx = (Lq.shape[1] - Rq.shape[1]) // 2
        for ox in range(cx - 3, cx + 4):
            for oy in range(0, Lq.shape[0] - int(py.max()) - 1):
                err = np.abs(Lq[oy + py, ox + px] - vals).mean()
                if best is None or err < best[0]:
                    best = (err, s, ox * q, oy * q)
    _, s0, x0, y0 = best
    # refine at full resolution
    ys, xs = np.mgrid[300:1800:12, 60:1020:12]
    best = None
    for s in np.arange(s0 - 0.004, s0 + 0.0041, 0.0005):
        Rs = gray(R.resize((round(1080 * s), round(2424 * s)), Image.BILINEAR))
        py = np.clip((ys * s).astype(int), 0, Rs.shape[0] - 1)
        px = np.clip((xs * s).astype(int), 0, Rs.shape[1] - 1)
        vals = Rs[py, px]
        for ox in range(x0 - 8, x0 + 9):
            for oy in range(y0 - 8, y0 + 9):
                if oy < 0 or oy + py.max() >= Lg.shape[0]:
                    continue
                err = np.abs(Lg[oy + py, ox + px] - vals).mean()
                if best is None or err < best[0]:
                    best = (err, s, ox, oy)
    return best


def screen_alpha(L, s, x0, y0):
    """Coverage (0..1) of the phone screen in L: the capture's rectangle with the
    frame's rounded top corners (radius 60 at this scale), minus the camera dot,
    which is kept from the English image (returned separately)."""
    H, W = L.height, L.width
    w = round(1080 * s)
    yy, xx = np.mgrid[0:H, 0:W].astype(np.float32)
    inside = (xx >= x0) & (xx < x0 + w) & (yy >= y0)
    alpha = inside.astype(np.float32)
    r = 60.0
    for cx in (x0 + r, x0 + w - r):
        cy = y0 + r
        corner = (yy < cy) & (np.abs(xx - cx) > 0) & (((xx < cx) & (cx == x0 + r)) | ((xx > cx) & (cx != x0 + r)))
        d = np.sqrt((xx - cx) ** 2 + (yy - cy) ** 2)
        alpha = np.where(corner, np.clip(r + 0.5 - d, 0, 1) * inside, alpha)
    cam = np.clip(17.5 - np.sqrt((xx - (x0 + w / 2)) ** 2 + (yy - (y0 + 25)) ** 2), 0, 1)
    return alpha, cam


def bg_fill(a, y_end):
    """Wipe rows 0..y_end to the background: per row, blend the colours at the far left/right."""
    out = a.copy()
    W = a.shape[1]
    t = np.linspace(0, 1, W)[None, :, None]
    left = a[:y_end, 6:14].mean(axis=1)[:, None, :]
    right = a[:y_end, W - 14:W - 6].mean(axis=1)[:, None, :]
    out[:y_end] = left * (1 - t) + right * t
    return out


def headline_info(a, y_end):
    """Rows the English headline occupies and the ink colour of each text line."""
    bgc = (a[:y_end, 6:14].mean(axis=1))
    diff = np.abs(a[:y_end] - bgc[:, None, :]).sum(axis=2)
    rows = np.where((diff > 120).sum(axis=1) > 3)[0]
    lines = []
    for y in rows:
        if lines and y <= lines[-1][1] + 6:
            lines[-1][1] = y
        else:
            lines.append([y, y])
    lines = [l for l in lines if l[1] - l[0] >= 20]        # real text lines only
    inks = []
    for y0, y1 in lines:
        band = a[y0:y1 + 1]
        dd = diff[y0:y1 + 1]
        sel = band[dd >= max(np.percentile(dd, 99.5), 1)]
        inks.append(tuple(int(v) for v in sel.mean(axis=0)))
    return lines, inks


TEXT_HTML = """<!doctype html><html><head><meta charset="utf-8"><style>
html,body{margin:0;width:1080px;height:1920px;overflow:hidden;background:transparent}
#bg{position:absolute;inset:0}
.hl{position:absolute;left:40px;right:40px;text-align:center;font-family:"Nirmala UI","Segoe UI",sans-serif;
  font-weight:700;letter-spacing:0;white-space:nowrap}
</style></head><body><img id="bg"><div class="hl" id="hl"></div>
<script>
const q=JSON.parse(decodeURIComponent(location.hash.slice(1)));
document.getElementById('bg').src=q.bg;
const hl=document.getElementById('hl');
hl.style.top=q.top+'px'; hl.style.fontSize=q.size+'px'; hl.style.lineHeight=q.lh+'px';
q.lines.forEach((t,i)=>{const d=document.createElement('div');d.textContent=t;d.style.color=q.inks[Math.min(i,q.inks.length-1)];hl.appendChild(d);});
</script></body></html>"""


def main():
    OUT.mkdir(exist_ok=True)
    tmp = HERE / "_tmp"
    tmp.mkdir(exist_ok=True)
    (tmp / "text.html").write_text(TEXT_HTML, encoding="utf-8")
    report = {}
    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome", headless=True)
        pg = b.new_page(viewport={"width": 1080, "height": 1920}, device_scale_factor=1)
        for name, en_raw, bn_raw, lines in SHOTS:
            L = Image.open(EN_DIR / name).convert("RGB")
            R = Image.open(en_raw).convert("RGB")
            err, s, x0, y0 = locate(L, R)
            alpha, cam = screen_alpha(L, s, x0, y0)
            en = np.asarray(L).astype(np.float32)
            B = Image.open(BN / bn_raw).convert("RGB").resize((round(1080 * s), round(2424 * s)), Image.LANCZOS)
            Bfull = np.zeros_like(en)
            h = min(B.height, L.height - y0)
            Bfull[y0:y0 + h, x0:x0 + B.width] = np.asarray(B).astype(np.float32)[:h]
            a = en * (1 - alpha[..., None]) + Bfull * alpha[..., None]
            a = a * (1 - cam[..., None]) + en * cam[..., None]          # camera stays on top
            # headline: everything above the phone
            phone_top = y0 - 40
            hl_end = max(60, phone_top - 10)
            hl_lines, inks = headline_info(np.asarray(L).astype(np.float32), hl_end)
            a = bg_fill(a, hl_end)
            base = tmp / name
            Image.fromarray(np.clip(a, 0, 255).astype(np.uint8)).save(base)
            # Bangla text: same block centre as the English headline
            top_e, bot_e = hl_lines[0][0], hl_lines[-1][1]
            n_en = len(hl_lines)
            pitch = (bot_e - top_e) / max(1, n_en - 1) if n_en > 1 else 90
            size = 70 if len(lines) <= 2 else 64
            lh = round(size * 1.32)
            block = lh * len(lines)
            centre = (top_e + bot_e) / 2
            top = round(centre - block / 2 - size * 0.05)
            q = {"bg": base.as_uri(), "lines": lines, "inks": ["rgb(%d,%d,%d)" % c for c in inks],
                 "top": top, "size": size, "lh": lh}
            # a new query string per image: a hash-only change would not reload the page
            pg.goto((tmp / "text.html").as_uri() + "?n=" + urllib.parse.quote(name) + "#" + urllib.parse.quote(json.dumps(q)))
            pg.wait_for_load_state("load")
            pg.evaluate("document.fonts.ready")
            pg.evaluate("() => new Promise(r => { const i = document.getElementById('bg'); i.complete ? r() : (i.onload = r) })")
            pg.screenshot(path=str(OUT / name))
            report[name] = {"match_err": round(float(err), 2), "scale": round(float(s), 4), "x0": x0, "y0": y0,
                            "en_lines": len(hl_lines), "inks": q["inks"], "pitch": pitch}
            print(name, report[name])
        b.close()
    (HERE / "_tmp" / "bn_listing-report.json").write_text(json.dumps(report, indent=1), encoding="utf-8")


if __name__ == "__main__":
    main()
