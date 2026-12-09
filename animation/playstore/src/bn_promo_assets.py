"""Cut the Bangla captures (bn-screens/, made by bn_prep.py) into the pieces the
promo animation uses, in the same sizes as the English ones.

    python bn_promo_assets.py
      -> animation/bn-promo/<name>.jpg          (for aun-care-promo-bn.html / the MP4s)
      -> aun-care-promo/assets/bn/<name>.webp   (for the website plugin, /bn/ visitors)

Geometry of the emulator captures (1080 x 2424):
  rows 0..TOP-1      status bar (owner's 5:07 bar, drawn by bn_prep.py)
  rows NAV..2423     bottom navigation
The animation measures its top/nav overlays, so these need not match the
English crops (which came from the owner's phone, with a taller status bar).
"""
import pathlib
import numpy as np
from PIL import Image

ANIM = pathlib.Path(__file__).resolve().parents[2]
SRC = ANIM / "bn-screens"
OUT_JPG = ANIM / "bn-promo"
OUT_WEBP = ANIM.parent / "aun-care-promo" / "assets" / "bn"

TOP = 96
NAV = 2170
W, H = 1080, 2424


def load(n):
    im = Image.open(SRC / n).convert("RGB")
    assert im.size == (W, H), n
    return im


def scroll_offset(a, b, y0=TOP + 40, y1=NAV - 40):
    """How far b is scrolled relative to a: b[y] == a[y + d]."""
    A = np.asarray(a.convert("L")).astype(float)
    B = np.asarray(b.convert("L")).astype(float)
    best = None
    probe = B[y0:y0 + 300]                          # the top band of b's content
    for d in range(60, y1 - y0 - 300):
        s = y0 + d
        err = np.abs(A[s:s + 300] - probe).mean()
        if best is None or err < best[0]:
            best = (err, d)
    return best


def stitch(n1, n2, y0=TOP + 40):
    a, b = load(n1), load(n2)
    err, d = scroll_offset(a, b, y0=y0)
    assert err < 3, (n1, n2, err, d)
    out = Image.new("RGB", (W, NAV - TOP + d))
    out.paste(a.crop((0, TOP, W, NAV)), (0, 0))
    out.paste(b.crop((0, NAV - d, W, NAV)), (0, NAV - TOP))
    print(f"  stitched {n1} + {n2}: scroll {d}px (err {err:.2f}) -> {out.size}")
    return out


def pieces():
    home1 = load("home-1-light.png")
    dev = load("my-devices-light.png")
    fw = load("detail-firmware-light.png")
    help_ = load("detail-help-light.png")
    sup1 = load("support-1-light.png")
    rem = load("remote-a004pro-light.png")
    pad = load("remote-a004pro-touchpad.png")
    return [
        # name, image, output width
        ("home", stitch("home-1-light.png", "home-2-light.png"), 810),
        ("home-top", home1.crop((0, 0, W, TOP)), 810),
        ("home-nav", home1.crop((0, NAV, W, H)), 810),
        ("devices", dev.crop((0, TOP, W, NAV)), 810),
        ("devices-top", dev.crop((0, 0, W, TOP)), 810),
        ("devices-nav", dev.crop((0, NAV, W, H)), 810),
        ("detail-firmware", fw.crop((0, TOP, W, H)), 810),
        ("detail-help", help_.crop((0, TOP, W, H)), 810),
        ("detail-top", fw.crop((0, 0, W, TOP)), 810),
        ("remote", rem, 720),
        ("remote-pad", pad, 720),
        # The Support title bar is pinned, so match below it.
        ("support", stitch("support-1-light.png", "support-2-light.png", y0=260), 810),
        ("support-top", sup1.crop((0, 0, W, TOP)), 810),
        ("support-nav", sup1.crop((0, NAV, W, H)), 810),
    ]


def main():
    OUT_JPG.mkdir(exist_ok=True)
    OUT_WEBP.mkdir(exist_ok=True)
    for name, im, w in pieces():
        h = round(im.height * w / im.width)
        small = im.resize((w, h), Image.LANCZOS)
        small.save(OUT_JPG / f"{name}.jpg", quality=90)
        small.save(OUT_WEBP / f"{name}.webp", quality=85, method=6)
        print(f"{name:16s} {small.size}")


if __name__ == "__main__":
    main()
