"""Screenshot vstills.html slides: python shoot.py <slide-id> <out.png> [height]"""
import pathlib, sys
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
sid, out = sys.argv[1], sys.argv[2]
h = int(sys.argv[3]) if len(sys.argv) > 3 else 1350
with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome", headless=True)
    pg = b.new_page(viewport={"width": 1080, "height": h}, device_scale_factor=1)
    pg.goto((HERE / "vstills.html").as_uri() + f"?s={sid}")
    pg.wait_for_load_state("load")
    pg.evaluate("document.fonts.ready")
    pg.wait_for_selector('body[data-ready="1"]'); pg.wait_for_timeout(300)
    pg.screenshot(path=str(HERE / out))
    b.close()
print(out)
