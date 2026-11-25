"""Prepare November assets: product cutouts (transparent PNG) + resized photos. Run once: python prep.py"""
import pathlib
import numpy as np
from PIL import Image, ImageFilter
from scipy import ndimage

HERE = pathlib.Path(__file__).resolve().parent
B = HERE.parents[1]                      # breo/
PIC = B / "Product Pic & Video"
DESC = B / "Product Description & Main Images"
MEDIA = B / "breo-bd-store" / "assets" / "media"
A = HERE / "assets"


def trim(im, pad=8):
    bb = im.getchannel("A").point(lambda v: 255 if v > 12 else 0).getbbox()
    im = im.crop(bb)
    out = Image.new("RGBA", (im.width + 2 * pad, im.height + 2 * pad), (0, 0, 0, 0))
    out.paste(im, (pad, pad))
    return out


def cut_png(src, name, size=1200):
    im = Image.open(src).convert("RGBA")
    im = trim(im)
    im.thumbnail((size, size), Image.LANCZOS)
    im.save(A / f"{name}.png", optimize=True)
    print(name, im.size)


def cut_white(src, name, size=1200, thr=242):
    """Remove a white studio background that touches the border (keeps white parts inside the product)."""
    im = Image.open(src).convert("RGB")
    im.thumbnail((2400, 2400), Image.LANCZOS)
    a = np.asarray(im).astype(int)
    white = (a.min(axis=2) >= thr)
    lab, n = ndimage.label(white)
    edge = set(np.unique(np.concatenate([lab[0], lab[-1], lab[:, 0], lab[:, -1]]))) - {0}
    bg = np.isin(lab, list(edge))
    bg = ndimage.binary_opening(bg, iterations=2)
    alpha = (~bg).astype(np.uint8) * 255
    m = Image.fromarray(alpha).filter(ImageFilter.GaussianBlur(1.2))
    rgba = im.convert("RGBA")
    rgba.putalpha(m)
    rgba = trim(rgba)
    rgba.thumbnail((size, size), Image.LANCZOS)
    rgba.save(A / f"{name}.png", optimize=True)
    print(name, rgba.size)


def photo(src, name, size=1600, crop=None):
    im = Image.open(src)
    if im.format == "JPEG":
        im.draft("RGB", (size * 2, size * 2))
    im = im.convert("RGB")
    if crop:                                  # fractions x0,y0,x1,y1
        w, h = im.size
        im = im.crop((int(crop[0] * w), int(crop[1] * h), int(crop[2] * w), int(crop[3] * h)))
    im.thumbnail((size, size), Image.LANCZOS)
    im.save(A / f"{name}.jpg", quality=90)
    print(name, im.size)


N6M = PIC / "N6 Mini" / "Model Picture"
n6 = lambda k: N6M / f"倍轻松N6模特图-精修大图-{k}.jpg"
NO7M = PIC / "No.7" / "Model Picture"
NO7W = PIC / "No.7" / "White Background Picture" / "Creame, White"
SKE = DESC / "See KE" / "breo_seeke_eye_massager_with_hot_compress_stimulat"

# cutouts
cut_png(PIC / "N6 Mini" / "White Background Picture" / "N6mini.png", "cut-n6")
cut_png(PIC / "N6 Mini" / "White Background Picture" / "1.1600.png", "cut-n6-side")
cut_png(NO7W / "White&Creame (5).png", "cut-no7")
cut_png(NO7W / "White&Creame (2).png", "cut-no7-heads-a")
cut_png(NO7W / "White&Creame (3).png", "cut-no7-heads-b")
cut_white(SKE / "main_images" / "SEE KE Grey.png", "cut-ske")
cut_white(PIC / "P2" / "White Background Picture" / "Grey" / "5W9A5025.JPG", "cut-p2")
cut_white(PIC / "P2" / "White Background Picture" / "Grey" / "5W9A5000(1).jpg", "cut-p2-front")

# photos
photo(n6(2), "n6-couple")
photo(n6(6), "n6-sofa-read")
photo(n6(8), "n6-table")
photo(n6(9), "n6-desk-product")
photo(NO7M / "No.7 (10).jpg", "no7-sit")
photo(NO7M / "No.7 (2).jpg", "no7-desk")
photo(NO7M / "No.7 (5).jpg", "no7-flatlay")
photo(NO7M / "No.7 (1).jpg", "no7-stand")
for f in ("p2-g-rug", "p2-hug", "p2-g-lift", "p2-neck"):
    Image.open(MEDIA / f"{f}.webp").convert("RGB").save(A / f"{f}.jpg", quality=92)
    print(f)
Image.open(MEDIA / "ske-inside.webp").convert("RGB").save(A / "ske-inside.jpg", quality=92)
photo(SKE / "description_images" / "4.jpg", "ske-dry", crop=(0.33, 0.22, 1.0, 1.0))
photo(SKE / "description_images" / "5.jpg", "ske-night", crop=(0.0, 0.30, 1.0, 1.0))
