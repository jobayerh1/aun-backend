"""2.8.0: add the phone remote to the feature graphic, the Reel cover and the YouTube thumbnail.

Originals are kept in ../_old/. Run from anywhere: python patch_remote_assets.py
"""
import pathlib, shutil
import numpy as np
from PIL import Image, ImageDraw, ImageFont

HERE = pathlib.Path(__file__).resolve().parent
PS = HERE.parent
OLD = PS / "_old"
SEMIBOLD = "C:/Windows/Fonts/seguisb.ttf"


def original(name):
    """Always patch the pre-remote original (kept in _old/)."""
    src = OLD / name
    if not src.exists():
        shutil.copy2(PS / name, src)
    return Image.open(src).convert("RGB")


def clear_rows(im, x0, x1, y0, y1, above_only=False):
    """Repaint a text band with the background, interpolated per column from just above and below.
    above_only: the rows below hold other text (the Reel cover's Bangla line) — copy from above only."""
    a = np.asarray(im).astype(float)
    top = a[y0 - 3:y0, x0:x1].mean(0)
    bot = top if above_only else a[y1 + 1:y1 + 4, x0:x1].mean(0)
    for i, y in enumerate(range(y0, y1 + 1)):
        t = (i + 1) / (y1 - y0 + 2)
        a[y, x0:x1] = top * (1 - t) + bot * t
    return Image.fromarray(a.clip(0, 255).astype("uint8"))


def text_at(draw, s, font, left=None, centre=None, top=0, fill=(255, 255, 255)):
    b = font.getbbox(s)
    w = b[2] - b[0]
    x = left if left is not None else round(centre - w / 2)
    draw.text((x - b[0], top - b[1]), s, font=font, fill=fill)
    return x, x + w


# --- feature graphic: subtitle lines at y 264 and 304, left 250 ---
fg = original("play-feature-graphic-1024x500.png")
fg = clear_rows(fg, 240, 900, 258, 340)
d = ImageDraw.Draw(fg)
f31 = ImageFont.truetype(SEMIBOLD, 31)
print("fg l1", text_at(d, "Warranty, spare parts, repairs, support \u2014", f31, left=250, top=264, fill=(199, 216, 236)))
print("fg l2", text_at(d, "and your phone as the remote.", f31, left=250, top=304, fill=(199, 216, 236)))
fg.save(PS / "play-feature-graphic-1024x500.png")

# --- Reel cover: the line under the headline, centred at 540, top 602 ---
rc = original("thumb-reel-cover-1080x1920.png")
rc = clear_rows(rc, 120, 960, 596, 642, above_only=True)  # Bangla ি hook starts at row 645
d = ImageDraw.Draw(rc)
f40 = ImageFont.truetype(SEMIBOLD, 40)
print("reel", text_at(d, "Warranty \u00b7 Parts \u00b7 Repairs \u00b7 Support \u00b7 Remote", f40, centre=540, top=602, fill=(191, 214, 239)))
rc.save(PS / "thumb-reel-cover-1080x1920.png")

# --- YouTube thumbnail: same design, "Remote" added to the feature line (left 68, top 484) ---
yt = original("thumb-youtube-1280x720.png")
yt = clear_rows(yt, 60, 760, 480, 512, above_only=True)  # Bangla starts at row 514
d = ImageDraw.Draw(yt)
f29 = ImageFont.truetype(SEMIBOLD, 29)
print("yt", text_at(d, "Warranty · Parts · Repairs · Support · Remote", f29, left=68, top=484, fill=(191, 214, 239)))
yt.save(PS / "thumb-youtube-1280x720.png")
