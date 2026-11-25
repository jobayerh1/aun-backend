"""Render the Kohthai 11.11 popup banners (EN/BN x square/phone) with the installed Chrome."""
import pathlib, sys
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
OUT = HERE / 'out'
OUT.mkdir(exist_ok=True)
JOBS = [('en', 'square', 1080), ('en', 'phone', 1350), ('bn', 'square', 1080), ('bn', 'phone', 1350)]
only = sys.argv[1:]

with sync_playwright() as p:
    b = p.chromium.launch(channel='chrome', headless=True)
    for lang, shape, h in JOBS:
        if only and f'{lang}-{shape}' not in only:
            continue
        pg = b.new_page(viewport={'width': 1080, 'height': h}, device_scale_factor=1)
        pg.goto((HERE / 'popup.html').as_uri() + f'?lang={lang}&shape={shape}')
        pg.wait_for_selector('body[data-ready="1"]', timeout=30000)
        pg.wait_for_timeout(400)
        png = OUT / f'kohthai-1111-popup-{lang}-{shape}.png'
        pg.screenshot(path=str(png), clip={'x': 0, 'y': 0, 'width': 1080, 'height': h})
        print(png.name)
    b.close()
