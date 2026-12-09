"""Prepare the Bangla app captures (emulator, 2026-12-09) for the promo + Play images.

Every capture gets the SAME status bar as the English set: the owner's phone,
5:07, signal / Wi-Fi / battery. The emulator's own bar (its clock, a shield and
a VPN-like icon) is erased first.

    python bn_prep.py            -> animation/bn-screens/*.png  (1080 x 2424)

Inputs: animation/bn-raw/*.png (raw emulator captures, 1080 x 2424).
"""
import pathlib
import numpy as np
from PIL import Image

ANIM = pathlib.Path(__file__).resolve().parents[2]
RAW = ANIM / "bn-raw"
OUT = ANIM / "bn-screens"

# Owner's status bar glyphs: rows 71..104 of his phone's capture, columns as-is.
EN_BAR_SRC = ANIM / "My devices tab 2.8.0.png"
EN_Y0, EN_Y1 = 66, 110          # a little margin around the glyph rows
BN_GLYPH_TOP = 20               # emulator glyphs sit at rows 20..55
SHIFT = 71 - BN_GLYPH_TOP       # move the owner's glyphs up by this much
ERASE_TO = 72                   # rows 0..ERASE_TO-1 hold the emulator's bar
CLEAN_ROW = 82                  # a clean background row under the bar

# (raw file, output file, dark?)
SCREENS = [
    ("home-1-light.png", "home-1-light.png", False),
    ("home-2-light.png", "home-2-light.png", False),
    ("my-devices-light.png", "my-devices-light.png", False),
    ("detail-firmware-light.png", "detail-firmware-light.png", False),
    ("detail-help-light.png", "detail-help-light.png", False),
    ("support-1-light.png", "support-1-light.png", False),
    ("support-2-light.png", "support-2-light.png", False),
    ("remote-a004pro-light.png", "remote-a004pro-light.png", False),
    ("remote-a004pro-touchpad.png", "remote-a004pro-touchpad.png", False),
    ("home-1-dark.png", "home-1-dark.png", True),
    ("new-ticket-dark.png", "new-ticket-dark.png", True),
    ("planner-dark.png", "planner-dark.png", True),
]


def glyph_alpha():
    """Alpha mask (0..1) of the owner's status-bar glyphs, from a light capture."""
    a = np.asarray(Image.open(EN_BAR_SRC).convert("RGB")).astype(float)
    band = a[EN_Y0:EN_Y1]
    bg = a[EN_Y1 + 20]                                   # clean row under the bar, per column
    lum = band.mean(axis=2)
    bgl = bg.mean(axis=1)[None, :]
    ink = 28.0                                           # glyph colour (near black)
    alpha = np.clip((bgl - lum) / np.maximum(bgl - ink, 1), 0, 1)
    alpha[alpha < 0.04] = 0
    return alpha


def apply_bar(img, dark, alpha):
    a = np.asarray(img.convert("RGB")).astype(float)
    # 1. erase the emulator bar: every column takes its clean background colour
    a[:ERASE_TO] = a[CLEAN_ROW][None, :, :]
    if dark:
        # the dark header has stars and a thin diagonal light streak; copied straight up,
        # they become vertical lines -- use a horizontally smoothed background row instead
        from scipy.ndimage import median_filter
        row = np.median(a[CLEAN_ROW - 6:CLEAN_ROW + 6], axis=0)
        row = np.stack([median_filter(row[:, c], 41, mode="nearest") for c in range(3)], 1)
        a[:ERASE_TO] = row[None, :, :]
    # 2. draw the owner's glyphs
    y0 = EN_Y0 - SHIFT
    h = alpha.shape[0]
    ink = np.array([255.0, 255.0, 255.0]) if dark else np.array([28.0, 28.0, 30.0])
    region = a[y0:y0 + h]
    region[:] = region * (1 - alpha[..., None]) + ink[None, None, :] * alpha[..., None]
    return Image.fromarray(np.clip(a, 0, 255).astype(np.uint8))


def main():
    OUT.mkdir(exist_ok=True)
    alpha = glyph_alpha()
    for src, dst, dark in SCREENS:
        im = Image.open(RAW / src)
        assert im.size == (1080, 2424), (src, im.size)
        apply_bar(im, dark, alpha).save(OUT / dst)
        print(OUT / dst)


if __name__ == "__main__":
    main()
