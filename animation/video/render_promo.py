"""Render ../aun-care-promo.html to MP4, frame by frame (every animation clock set by hand).

usage: python render_promo.py --stills 16:9 15 16.9 17.3     -> _stills/*.png
       python render_promo.py 16:9 9:16                       -> aun-care-<ar>-night.mp4

16:9 -> 2560x1440, 9:16 -> 1080x1920, 60 fps, night room, English captions. The stage is
scaled with CSS zoom (the page's own fullscreen mode), never deviceScaleFactor: a 3D layer
rasterises at its CSS size, so zoom is what keeps the phone sharp.
"""
import os, pathlib, shutil, subprocess, sys
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
SIZE = {"16:9": (2560, 1440), "9:16": (1080, 1920)}
NAME = {"16:9": "16x9", "9:16": "9x16"}
FPS = 60
LANG = os.environ.get("PROMO_LANG", "en")          # PROMO_LANG=bn -> Bangla captions, *-bn.mp4
SUF = "" if LANG == "en" else f"-{LANG}"
# Bangla uses its own copy with the Bangla app screens (made by playstore/src/make_bn_html.py).
SRC = HERE.parent / ("aun-care-promo-bn.html" if LANG == "bn" else "aun-care-promo.html")


def open_stage(p, ar, lang="en"):
    w, h = SIZE[ar]
    b = p.chromium.launch(channel="chrome", headless=True)
    pg = b.new_page(viewport={"width": w, "height": h}, device_scale_factor=1)
    pg.goto(SRC.as_uri())
    pg.wait_for_load_state("load")
    pg.evaluate("document.fonts.ready")
    pg.click(f'.bar button[data-ar="{ar}"]')
    pg.click('.bar button[data-mood="night"]')
    pg.click(f'.bar button[data-lang="{lang}"]')
    pg.click("#big")                       # fullscreen stage, zoomed to the viewport
    pg.wait_for_timeout(1500)
    pg.evaluate("window.__A = document.getAnimations(); __A.forEach(a => a.pause())")
    dur = pg.evaluate("Math.max(...__A.map(a => a.effect.getTiming().duration))") / 1000
    return b, pg, dur


def seek(pg, t):
    pg.evaluate(f"__A.forEach(a => a.currentTime = {t * 1000:.3f})")


with sync_playwright() as p:
    if sys.argv[1] == "--stills":
        ar, times = sys.argv[2], sys.argv[3:]
        out = HERE / "_stills"
        out.mkdir(exist_ok=True)
        b, pg, dur = open_stage(p, ar, LANG)
        print("duration", dur)
        for t in times:
            seek(pg, float(t))
            f = out / f"{NAME[ar]}{SUF}_{t}.png"
            pg.screenshot(path=str(f))
            print(f)
        b.close()
        sys.exit()

    for ar in sys.argv[1:]:
        b, pg, dur = open_stage(p, ar, LANG)
        frames = HERE / f"_frames_{NAME[ar]}{SUF}"
        shutil.rmtree(frames, ignore_errors=True)
        frames.mkdir()
        n = int(round(dur * FPS))
        for i in range(n):
            seek(pg, i / FPS)
            pg.screenshot(path=str(frames / f"f_{i:05d}.jpg"), type="jpeg", quality=94)
        b.close()
        out = HERE / f"aun-care-{NAME[ar]}-night{SUF}.mp4"
        r = subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-framerate", str(FPS),
                            "-i", str(frames / "f_%05d.jpg"),
                            "-vf", "scale=in_range=pc:out_range=tv:out_color_matrix=bt709,format=yuv420p",
                            "-color_range", "tv", "-colorspace", "bt709", "-color_primaries", "bt709", "-color_trc", "bt709",
                            "-c:v", "libx264", "-preset", "slow", "-crf", "18", "-r", str(FPS),
                            "-movflags", "+faststart", str(out)], capture_output=True, text=True)
        if r.returncode:
            sys.exit(r.stderr[-3000:])
        shutil.rmtree(frames, ignore_errors=True)
        print(out)
