"""Cut product photos shot on pure white into transparent PNGs.

1. Background = near-white pixels CONNECTED TO THE BORDER, so white parts inside a bag stay.
2. Handle holes (white enclosed by a strap) are found separately: flat, pure-white islands.
3. The one-pixel ring where bag meets white is half-transparent and un-blended from white,
   so the cut-out has no light halo on a dark background.

4. Optional grow: eat light-grey studio shadow / rim pixels next to the background, up to
   GROW px deep, only below FROM_Y (fraction of height) so a light scarf higher up is safe.

usage: python cutout.py <in.jpg> <out.png> [threshold=232] [grow=0] [from_y=0]
"""
import sys
import numpy as np
from PIL import Image
from scipy import ndimage

src, dst = sys.argv[1], sys.argv[2]
lo = int(sys.argv[3]) if len(sys.argv) > 3 else 232
grow = int(sys.argv[4]) if len(sys.argv) > 4 else 0
from_y = float(sys.argv[5]) if len(sys.argv) > 5 else 0.0

im = np.asarray(Image.open(src).convert('RGB')).astype(np.float32)
minc = im.min(axis=2)

lab, _ = ndimage.label(minc >= lo)
edge = np.unique(np.concatenate([lab[0], lab[-1], lab[:, 0], lab[:, -1]]))
bg = np.isin(lab, edge[edge > 0])

# handle holes: islands of studio white, big enough and flat (a print or a highlight is not)
hl, n = ndimage.label((minc >= 247) & ~bg)
if n:
    idx = np.arange(1, n + 1)
    area = ndimage.sum(np.ones_like(minc), hl, idx)
    sd = ndimage.standard_deviation(minc, hl, idx)
    holes = idx[(area >= minc.size * 0.004) & (sd < 2.5)]  # 0.4%: a white patch on a scarf is smaller
    if len(holes):
        hole = np.isin(hl, holes)
        bg |= ndimage.binary_dilation(hole, iterations=2) & (minc >= lo)

if grow:
    sat = im.max(axis=2) - minc
    greyish = (minc >= 150) & (sat < 30)
    greyish[: int(from_y * minc.shape[0])] = False
    for _ in range(grow):
        bg |= ndimage.binary_dilation(bg) & greyish

solid = ~bg
inner = ndimage.binary_erosion(solid, iterations=1)
a = inner.astype(np.float32) + 0.5 * (solid & ~inner)

ring = solid & ~inner
rgb = im.copy()
rgb[ring] = np.clip(2 * im[ring] - 255, 0, 255)
rgba = np.dstack([rgb, a * 255]).astype(np.uint8)

ys, xs = np.where(a > 0)
pad = 4
y0, y1 = max(ys.min() - pad, 0), min(ys.max() + pad, a.shape[0] - 1)
x0, x1 = max(xs.min() - pad, 0), min(xs.max() + pad, a.shape[1] - 1)
Image.fromarray(rgba[y0:y1 + 1, x0:x1 + 1], 'RGBA').save(dst, optimize=True)
print(dst, x1 - x0 + 1, 'x', y1 - y0 + 1)
