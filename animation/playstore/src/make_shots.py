"""Render Play Store screenshots (1080x1920) from shot.html + real emulator captures.

usage: python make_shots.py            -> writes the PNGs listed in SHOTS into ../
"""
import pathlib, urllib.parse
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
RAW = HERE.parent.parent / "remote-raw"

SHOTS = [
    ("03-your-warranty.png", HERE.parent.parent / "My devices tab 2.8.0.png",
     "Your warranty", "always in your pocket", {}),
    # file, image, line 1, line 2, colours
    ("02-your-phone-is-the-remote.png", RAW / "a005-light-en.png",
     "Remote lost?", "Your phone is the remote", {}),
    ("02-your-phone-is-the-remote-bn.png", RAW / "a005-light-bn.png",
     "রিমোট হারিয়েছে?", "আপনার ফোনই রিমোট", {}),
]


def render(only=None):
    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome", headless=True)
        pg = b.new_page(viewport={"width": 1080, "height": 1920}, device_scale_factor=1)
        for name, img, l1, l2, colours in SHOTS:
            if only and name not in only:
                continue
            if not img.exists():
                print("skip (no capture):", img.name)
                continue
            q = {"img": img.as_uri(), "l1": l1, "l2": l2, **colours}
            pg.goto((HERE / "shot.html").as_uri() + "?" + urllib.parse.urlencode(q))
            pg.wait_for_load_state("load")
            pg.evaluate("document.fonts.ready")
            pg.evaluate("() => new Promise(r => { const i = document.getElementById('img'); i.complete ? r() : (i.onload = r) })")
            out = HERE.parent / name
            pg.screenshot(path=str(out))
            print(out)
        b.close()


if __name__ == "__main__":
    import sys
    render(sys.argv[1:] or None)
