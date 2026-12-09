"""Bangla versions of the Play feature graphic, the YouTube thumbnail and the Reel cover.

No source files exist for these three, so they are PATCHED, not redesigned:
  * the English words are wiped (harmonic fill from bn_08.py, so the glow stays seamless)
    and the Bangla words are drawn by Chrome in the same colours and positions;
  * the phone screen (English dark home, Screenshot_20260817-185608.png) is located in each
    image by fitting a perspective transform to it, and the Bangla dark home
    (bn-screens/home-1-dark.png, A004 Pro, 5:07 status bar) is warped into the same spot.

usage: python -I bn_thumbs.py   ->  ../listing-2.8.0-bn/{play-feature-graphic,thumb-*}.png
"""
import json, pathlib, sys, urllib.parse
sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))   # for bn_08 under python -I
import numpy as np
from PIL import Image, ImageDraw, ImageFilter
from scipy.optimize import least_squares
from playwright.sync_api import sync_playwright
from bn_08 import harmonic

HERE = pathlib.Path(__file__).resolve().parent
PS = HERE.parent
ANIM = PS.parent
OUTDIR = PS / "listing-2.8.0-bn"
TMP = HERE / "_tmp"
EN_HOME = ANIM / "Screenshot_20260817-185608.png"
BN_HOME = ANIM / "bn-screens" / "home-1-dark.png"

GOLD = "rgb(255,196,107)"
PILL_INK = "rgb(40,28,10)"

# Each job: source image, wipe boxes (x0,x1,y0,y1), text items, phone points (raw -> image)
JOBS = {
    "play-feature-graphic-1024x500.png": dict(
        wipe=[(244, 840, 258, 340)],
        text=[
            dict(t="ওয়ারেন্টি, স্পেয়ার পার্টস, রিপেয়ার, সাপোর্ট —", x=250, y=279, size=30, color="rgb(199,216,236)"),
            dict(t="আর আপনার ফোনই রিমোট।", x=250, y=320, size=30, color="rgb(199,216,236)"),
        ],
        phone=None,
    ),
    "thumb-youtube-1280x720.png": dict(
        wipe=[(62, 700, 62, 124), (58, 716, 150, 560)],
        text=[
            dict(pill="বাংলাদেশে প্রথম", x=68, y=93, size=30, h=53),
            dict(t="আপনার", x=66, y=203, size=88, weight=700, color="#fff"),
            dict(t="প্রজেক্টর,", x=66, y=303, size=88, weight=700, color="#fff"),
            dict(t="নিশ্চিন্ত।", x=66, y=403, size=88, weight=700, color=GOLD),
            dict(t="ওয়ারেন্টি · পার্টস · রিপেয়ার · সাপোর্ট · রিমোট", x=68, y=498, size=31, color="rgb(191,214,239)"),
            dict(t="সবকিছু এক অ্যাপে", x=68, y=536, size=31, color="rgb(143,182,223)"),
        ],
        # (raw x, raw y) -> (image x, image y): avatar, bell, "Add your projector" icon, spare-parts icon
        phone=[((105, 276), (800, 196)), ((972, 276), (1105, 165)),
               ((156, 1227), (853, 532)), ((879, 1515), (1117, 603))],
    ),
    "thumb-reel-cover-1080x1920.png": dict(
        wipe=[(300, 780, 140, 238), (60, 1020, 270, 645)],
        text=[
            dict(pill="বাংলাদেশে প্রথম", x=540, y=189, size=40, h=78, center=True),
            dict(t="আপনার প্রজেক্টর,", x=540, y=356, size=104, weight=700, color="#fff", center=True),
            dict(t="নিশ্চিন্ত।", x=540, y=492, size=118, weight=700, color=GOLD, center=True),
            dict(t="ওয়ারেন্টি · পার্টস · রিপেয়ার · সাপোর্ট · রিমোট", x=540, y=618, size=40, color="rgb(191,214,239)", center=True),
        ],
        phone=[((105, 276), (278, 1060)), ((972, 276), (801, 1060)),
               ((156, 1227), (309, 1633)), ((879, 1515), (745, 1806))],
    ),
}

HTML = """<!doctype html><meta charset=utf-8><style>
html,body{margin:0;background:transparent;overflow:hidden}
*{font-family:'Nirmala UI',sans-serif}
.t{position:absolute;white-space:nowrap;line-height:1;transform:translateY(-50%)}
.c{transform:translate(-50%,-50%)}
.p{display:flex;align-items:center;justify-content:center;border-radius:999px;background:rgb(255,196,107);
   color:rgb(40,28,10);font-weight:700;letter-spacing:1px}
</style><body></body><script>
const J = JSON.parse(decodeURIComponent(location.hash.slice(1)));
document.body.style.width = J.w + 'px'; document.body.style.height = J.h + 'px';
for (const it of J.items) {
  const d = document.createElement('div');
  d.className = 't' + (it.center ? ' c' : '') + (it.pill ? ' p' : '');
  d.textContent = it.pill || it.t;
  Object.assign(d.style, {left: it.x + 'px', top: it.y + 'px', fontSize: it.size + 'px',
    fontWeight: it.weight || 400, color: it.pill ? '' : it.color});
  if (it.pill) Object.assign(d.style, {height: it.h + 'px', padding: '0 ' + Math.round(it.h * 0.45) + 'px'});
  document.body.appendChild(d);
}
window.boxes = [...document.querySelectorAll('.t')].map(e => { const r = e.getBoundingClientRect();
  return [e.textContent, Math.round(r.left), Math.round(r.right), Math.round(r.top), Math.round(r.bottom)]; });
</script>"""


def homography(src, dst):
    A = []
    for (x, y), (u, v) in zip(src, dst):
        A.append([x, y, 1, 0, 0, 0, -u * x, -u * y, -u])
        A.append([0, 0, 0, x, y, 1, -v * x, -v * y, -v])
    _, _, vt = np.linalg.svd(np.array(A, float))
    H = vt[-1].reshape(3, 3)
    return H / H[2, 2]


def warp(img, H, size):
    """Warp `img` (raw frame) into an image of `size` with H (raw -> image)."""
    Hi = np.linalg.inv(H)
    Hi = Hi / Hi[2, 2]
    return img.transform(size, Image.PERSPECTIVE, tuple(Hi.flatten()[:8]), Image.BICUBIC)


def fit_phone(target, raw, pts):
    """Refine the 4-point homography by matching the English capture to the image pixels."""
    H0 = homography([p[0] for p in pts], [p[1] for p in pts])
    tgt = np.asarray(target.convert("L"), float)
    rawL = raw.convert("L")
    W, Hh = target.size
    # compare on a grid of raw-frame points that are inside the image
    gx, gy = np.meshgrid(np.arange(40, 1040, 12), np.arange(160, 2300, 12))
    P = np.stack([gx.ravel(), gy.ravel(), np.ones(gx.size)], 1)
    rawa = np.asarray(rawL.filter(ImageFilter.GaussianBlur(2)), float)
    tgtb = np.asarray(target.convert("L").filter(ImageFilter.GaussianBlur(2)), float)
    rv = rawa[P[:, 1].astype(int), P[:, 0].astype(int)]

    def sample(H):
        q = P @ H.T
        u, v = q[:, 0] / q[:, 2], q[:, 1] / q[:, 2]
        ok = (u > 1) & (v > 1) & (u < W - 2) & (v < Hh - 2)
        u0, v0 = np.floor(u).astype(int).clip(0, W - 2), np.floor(v).astype(int).clip(0, Hh - 2)
        fu, fv = u - u0, v - v0
        val = (tgtb[v0, u0] * (1 - fu) * (1 - fv) + tgtb[v0, u0 + 1] * fu * (1 - fv)
               + tgtb[v0 + 1, u0] * (1 - fu) * fv + tgtb[v0 + 1, u0 + 1] * fu * fv)
        return val, ok

    _, ok0 = sample(H0)

    def resid(h):
        H = np.append(h, 1).reshape(3, 3)
        val, ok = sample(H)
        r = (val - rv) * ok0
        return r

    res = least_squares(resid, H0.flatten()[:8], x_scale=np.abs(H0.flatten()[:8]) + 1e-4, diff_step=1e-4)
    H = np.append(res.x, 1).reshape(3, 3)
    before = np.abs(resid(H0.flatten()[:8])).sum() / ok0.sum()
    after = np.abs(resid(res.x)).sum() / ok0.sum()
    print(f"   phone fit: mean abs diff {before:.1f} -> {after:.1f}")
    return H


def screen_mask(H, size, raw_size=(1080, 2424), radius=110):
    """Screen area in the image: the raw frame with rounded corners, warped by H."""
    m = Image.new("L", (raw_size[0] * 2, raw_size[1] * 2), 0)
    ImageDraw.Draw(m).rounded_rectangle([0, 0, raw_size[0] * 2 - 1, raw_size[1] * 2 - 1], radius * 2, fill=255)
    m = m.resize(raw_size, Image.LANCZOS)
    return warp(m, H, size)


def render_text(name, size, items):
    TMP.mkdir(exist_ok=True)
    page = TMP / "bnthumb.html"
    page.write_text(HTML, encoding="utf-8")
    J = {"w": size[0], "h": size[1], "items": items}
    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome", headless=True)
        pg = b.new_page(viewport={"width": size[0], "height": size[1]}, device_scale_factor=1)
        pg.goto(page.as_uri() + "?n=" + name + "#" + urllib.parse.quote(json.dumps(J, ensure_ascii=False)))
        pg.evaluate("document.fonts.ready")
        boxes = pg.evaluate("window.boxes")
        shot = TMP / ("txt-" + name)
        pg.screenshot(path=str(shot), omit_background=True)
        b.close()
    for bx in boxes:
        print("   text box", bx[1:])
    return Image.open(shot).convert("RGBA"), boxes


def main(only=None):
    en = Image.open(EN_HOME).convert("RGB")
    bn = Image.open(BN_HOME).convert("RGB")
    for name, job in JOBS.items():
        if only and name not in only:
            continue
        print(name)
        src = Image.open(PS / name).convert("RGB")
        a = np.asarray(src).astype(float)
        hole = np.zeros(a.shape[:2], bool)
        for x0, x1, y0, y1 in job["wipe"]:
            hole[y0:y1, x0:x1] = True
        solve = hole.copy()
        if job["phone"]:
            H = fit_phone(src, en, job["phone"])
            pm = np.asarray(screen_mask(H, src.size)) > 0
            solve |= pm                      # the bright phone must not tint the fill
        a[hole] = harmonic(a, solve)[hole]
        a[hole] += np.random.default_rng(8).normal(0, 0.5, (hole.sum(), 3))
        out = Image.fromarray(a.clip(0, 255).astype(np.uint8))
        if job["phone"]:
            scr = warp(bn, H, src.size)
            m = screen_mask(H, src.size)
            # keep the frame's own camera hole from the English art
            m = keep_camera(src, en, H, m)
            out = Image.composite(scr, out, m)
        txt, boxes = render_text(name, src.size, job["text"])
        out = Image.alpha_composite(out.convert("RGBA"), txt).convert("RGB")
        OUTDIR.mkdir(exist_ok=True)
        out.save(OUTDIR / name)
        print("  ", OUTDIR / name)


def keep_camera(src, en, H, m):
    """The camera hole is drawn ON the phone frame (raw-frame centre 540,30): keep it from
    the original art. A fixed circle -- a pixel diff would also keep the English status bar."""
    hole = Image.new("L", (1080, 2424), 0)
    ImageDraw.Draw(hole).ellipse([540 - 27, 30 - 27, 540 + 27, 30 + 27], fill=255)
    hole = warp(hole.filter(ImageFilter.GaussianBlur(1.5)), H, src.size)
    q = np.array([540, 30, 1.0]) @ H.T
    print(f"   camera at {q[0] / q[2]:.0f},{q[1] / q[2]:.0f}")
    mm = np.asarray(m, float) * (1 - np.asarray(hole, float) / 255)
    return Image.fromarray(mm.astype(np.uint8))


if __name__ == "__main__":
    import sys
    main(sys.argv[1:] or None)
