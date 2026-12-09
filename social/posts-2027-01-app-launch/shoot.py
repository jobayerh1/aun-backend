"""Render launch.html slides to out/: python shoot.py [ids...]"""
import pathlib, sys
from playwright.sync_api import sync_playwright
HERE = pathlib.Path(__file__).resolve().parent
ids = sys.argv[1:] or ["teaser", "story", "c1", "c2", "c3", "c4", "c5", "c6", "manifesto"]
with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome", headless=True)
    for sid in ids:
        h = 1920 if sid == "story" else 1350
        pg = b.new_page(viewport={"width": 1080, "height": h})
        pg.goto((HERE / "launch.html").as_uri() + f"?s={sid}")
        pg.wait_for_load_state("load"); pg.evaluate("document.fonts.ready"); pg.wait_for_timeout(400)
        pg.screenshot(path=str(HERE / "out" / f"{sid}.png")); pg.close(); print(sid)
    b.close()
