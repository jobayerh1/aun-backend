"""usage: python render_stills.py p1s1 p1s2 ...  -> out/<id>.jpg (1080x1350)"""
import pathlib, sys
from playwright.sync_api import sync_playwright
HERE = pathlib.Path(__file__).resolve().parent
(HERE / "out").mkdir(exist_ok=True)
with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome", headless=True)
    pg = b.new_page(viewport={"width": 1080, "height": 1350})
    for sid in sys.argv[1:]:
        pg.goto((HERE / "stills.html").as_uri() + "?p=" + sid)
        pg.wait_for_load_state("networkidle")
        pg.evaluate("document.fonts.ready")
        pg.wait_for_timeout(300)
        pg.screenshot(path=str(HERE / "out" / f"{sid}.jpg"), type="jpeg", quality=93)
        print("out/" + sid + ".jpg")
    b.close()
