"""Bangla version of listing image 08 ("Most brands sell you a box").

The English art has no source file, so this PATCHES it: the English words are wiped
(re-filled with a smooth 2-D estimate of the background glow),
then the Bangla words are drawn by Chrome (PIL can't shape Bangla) in the same colours.
Circles, ticks, timeline, logo and URL stay untouched.

usage: python -I bn_08.py   ->  ../listing-2.8.0-bn/08-most-brands-sell-a-box.png
"""
import json, pathlib
import numpy as np
from PIL import Image
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
SRC = HERE.parent / "listing-2.8.0" / "08-most-brands-sell-a-box.png"
OUT = HERE.parent / "listing-2.8.0-bn" / "08-most-brands-sell-a-box.png"
TMP = HERE / "_tmp"

# (x0, x1, y0, y1) boxes to wipe; the background is sampled at x0-4 and x1+4.
WIPE = [
    (80, 1010, 195, 512),     # "Most brands sell you a box." + "AUN stays / after the sale."
    (186, 1010, 606, 690),    # "You buy your projector"
    (95, 1000, 740, 792),     # "most brands stop here" + dashed line (redrawn below)
    (186, 1010, 835, 1612),   # the six tick lines
]

# Bangla copy. Same words as the Bangla promo video's closing caption.
TEXT = {
    "l1": "অন্যরা শুধু বক্স বিক্রি করে।",
    "h1": 'AUN <b>পাশে থাকে</b>',
    "h2": "বিক্রির পরেও।",
    "step": "আপনি প্রজেক্টর কিনলেন",
    "stop": "বেশিরভাগ ব্র্যান্ড এখানেই থামে",
    "ticks": [
        ["ওয়ারেন্টির প্রতিটা দিনের হিসাব"],
        ["ফার্মওয়্যার আর গাইড —", "ঠিক আপনার মডেলের"],
        ["স্পেয়ার পার্টস আপনার দরজায়"],
        ["রিপেয়ারের প্রতিটা ধাপ দেখুন"],
        ["সাপোর্ট, যেখানে উত্তর মেলে"],
        ["আপনার ফোনই রিমোট"],
    ],
}
# centre rows of the English tick lines (circle centres; item 2 has two lines)
TICK_Y = [[861], [990, 1058], [1178], [1306], [1435], [1564]]

HTML = """<!doctype html><meta charset=utf-8><style>
html,body{margin:0;width:1080px;height:1920px;background:transparent;overflow:hidden}
*{font-family:'Nirmala UI',sans-serif}
.t{position:absolute;white-space:nowrap;line-height:1;transform:translateY(-50%)}
#l1{left:86px;font-size:54px;color:rgb(143,169,198)}
.h{left:84px;font-size:104px;font-weight:700;color:#fff;letter-spacing:-1px}
.h b{color:rgb(255,196,107)}
#step{left:192px;font-size:50px;color:rgb(126,147,172)}
#stop{left:101px;font-size:34px;color:rgb(143,169,198)}
.k{left:192px;font-size:48px;font-weight:700;color:#fff}
</style><body></body><script>
const T = JSON.parse(decodeURIComponent(location.hash.slice(1)));
function add(cls, id, html, y){const d=document.createElement('div');d.className='t '+cls;if(id)d.id=id;
  d.innerHTML=html;d.style.top=y+'px';document.body.appendChild(d);return d;}
add('','l1',T.l1,T.y.l1); add('h','',T.h1,T.y.h1); add('h','',T.h2,T.y.h2);
add('','step',T.step,T.y.step); const s=add('','stop',T.stop,T.y.stop);
T.ticks.forEach((lines,i)=>lines.forEach((ln,j)=>add('k','',ln,T.y.ticks[i][j])));
window.stopEnd = s.getBoundingClientRect().right;
window.maxRight = Math.max(...[...document.querySelectorAll('.t')].map(e=>e.getBoundingClientRect().right));
</script>"""


def wipe(a):
    a = a.copy()
    # The background is a soft radial glow, so a straight left-right blend shows as a lighter
    # box. Instead each box is filled with the smooth (harmonic) surface that meets the real
    # background on all four sides, solved coarse-to-fine, plus the art's own fine grain.
    hole = np.zeros(a.shape[:2], bool)
    for x0, x1, y0, y1 in WIPE:
        hole[y0:y1, x0:x1] = True
    # the bright timeline circles must not act as "background" for the solver (they would
    # bleed a blue glow into the fill), so they are solved over too -- but never replaced
    solve = hole.copy()
    solve[590:1630, 84:186] = True
    a[hole] = harmonic(a, solve)[hole]
    rng = np.random.default_rng(8)
    a[hole] += rng.normal(0, 0.5, (hole.sum(), 3))
    return a


def harmonic(img, hole, iters=60):
    """Fill `hole` by solving Laplace's equation, starting from a coarser solution."""
    H, W = hole.shape
    if min(H, W) > 40:
        h2, w2 = (H + 1) // 2, (W + 1) // 2
        pad = lambda x: np.pad(x, [(0, h2 * 2 - H), (0, w2 * 2 - W)] + [(0, 0)] * (x.ndim - 2), mode="edge")
        k = pad((~hole).astype(float))
        im = pad(img * (~hole)[..., None])
        ks = k.reshape(h2, 2, w2, 2).sum((1, 3))
        ims = im.reshape(h2, 2, w2, 2, 3).sum((1, 3))
        small_hole = ks < 4                      # any unknown pixel -> unknown at the coarse level
        small = np.where(ks[..., None] > 0, ims / np.maximum(ks, 1)[..., None], 0)
        coarse = harmonic(small, small_hole, iters)
        init = coarse.repeat(2, 0).repeat(2, 1)[:H, :W]
        out = img.copy()
        out[hole] = init[hole]
        iters_here = iters
    else:
        out = img.copy()
        out[hole] = img[~hole].mean(0)
        iters_here = 4000
    for _ in range(iters_here):
        p = np.pad(out, [(1, 1), (1, 1), (0, 0)], mode="edge")
        avg = (p[:-2, 1:-1] + p[2:, 1:-1] + p[1:-1, :-2] + p[1:-1, 2:]) / 4
        out[hole] = avg[hole]
    return out


def main():
    src = np.asarray(Image.open(SRC).convert("RGB")).astype(float)
    base = wipe(src)
    T = dict(TEXT, y={"l1": 240, "h1": 352, "h2": 462, "step": 642, "stop": 763, "ticks": TICK_Y})
    TMP.mkdir(exist_ok=True)
    page = TMP / "bn08.html"
    page.write_text(HTML, encoding="utf-8")
    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome", headless=True)
        pg = b.new_page(viewport={"width": 1080, "height": 1920}, device_scale_factor=1)
        import urllib.parse
        pg.goto(page.as_uri() + "?v=1#" + urllib.parse.quote(json.dumps(T, ensure_ascii=False)))
        pg.evaluate("document.fonts.ready")
        stop_end, max_right = pg.evaluate("[window.stopEnd, window.maxRight]")
        shot = TMP / "bn08-text.png"
        pg.screenshot(path=str(shot), omit_background=True)
        b.close()
    print("stop text ends at", round(stop_end), "widest line ends at", round(max_right))
    if max_right > 1010:
        raise SystemExit("text too wide")

    # dashed line, same colour/pattern as the English one: 8 on, 4 off, rows 760-763, to x=995
    dash = np.array([53, 80, 110], float)
    x = int(stop_end) + 22
    while x < 996:
        base[760:764, x:min(x + 8, 996)] = dash
        x += 12

    txt = Image.open(shot).convert("RGBA")
    out = Image.alpha_composite(Image.fromarray(base.clip(0, 255).astype(np.uint8)).convert("RGBA"), txt)
    OUT.parent.mkdir(exist_ok=True)
    out.convert("RGB").save(OUT)
    print(OUT)


if __name__ == "__main__":
    main()
