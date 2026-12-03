"""Render the brand assets from brand.html -> out/*.png (+ .jpg for the banners).

usage: python render_brand.py [avatar avatar2 banner fb lockup watermark]
"""
import pathlib, sys
from playwright.sync_api import sync_playwright
from PIL import Image

HERE = pathlib.Path(__file__).resolve().parent
OUT = HERE / "out"
NAMES = {"avatar": "profile-picture", "avatar2": "profile-picture-with-name", "banner": "youtube-banner-2560x1440",
         "fb": "facebook-cover-1640x624", "lockup": "logo-transparent", "watermark": "youtube-watermark"}

assets = sys.argv[1:] or list(NAMES)
OUT.mkdir(exist_ok=True)
with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome", headless=True)
    for a in assets:
        pg = b.new_page(viewport={"width": 400, "height": 400})
        pg.goto((HERE / "brand.html").as_uri() + f"?a={a}")
        pg.wait_for_load_state("networkidle")
        pg.evaluate("""async () => { await document.fonts.load('100px Galada', 'সুন্নাহ প্রতিদিন');
                                     await document.fonts.load('500 40px "Noto Sans Bengali"', 'সহীহ দোয়া ও হাদিস'); await document.fonts.ready; }""")
        w, h = pg.evaluate("window.__SIZE")
        pg.set_viewport_size({"width": w, "height": h})
        pg.wait_for_timeout(300)
        png = OUT / f"{NAMES[a]}.png"
        pg.screenshot(path=str(png), omit_background=a in ("lockup", "watermark"))
        if a in ("banner", "fb"):               # platforms prefer small JPGs for covers (YouTube limit 6 MB)
            Image.open(png).convert("RGB").save(OUT / f"{NAMES[a]}.jpg", quality=92)
        print(png)
        pg.close()
    b.close()
