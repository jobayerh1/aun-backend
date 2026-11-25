"""Render the transparent podium + bags for the sale page hero -> kohthai-sale-page/assets/hero-bags.webp"""
import pathlib
from playwright.sync_api import sync_playwright
from PIL import Image

HERE = pathlib.Path(__file__).resolve().parent
PNG = HERE / 'out' / 'hero-bags.png'
WEBP = HERE.parents[2] / 'Kohthai' / 'kohthai-sale-page' / 'assets' / 'hero-bags.webp'
WEBP.parent.mkdir(parents=True, exist_ok=True)
with sync_playwright() as p:
    b = p.chromium.launch(channel='chrome', headless=True)
    pg = b.new_page(viewport={'width': 1080, 'height': 680})
    pg.goto((HERE / 'popup.html').as_uri() + '?lang=en&shape=art')
    pg.wait_for_selector('body[data-ready="1"]', timeout=30000)
    pg.wait_for_timeout(400)
    pg.screenshot(path=str(PNG), omit_background=True)
    b.close()
Image.open(PNG).save(WEBP, 'WEBP', quality=84, method=6)
print(PNG.name, PNG.stat().st_size // 1024, 'KB ->', WEBP, WEBP.stat().st_size // 1024, 'KB')
