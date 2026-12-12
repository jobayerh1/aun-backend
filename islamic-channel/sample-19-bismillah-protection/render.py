"""Render video.html frame by frame (window.seek(t)) with the installed Chrome, then mux soundtrack.wav.

usage: python render.py                     -> output/bismillah-protection-9x16.mp4
       python render.py --stills 3 9 15 21 27 32 37    -> _stills/*.png
"""
import json, pathlib, shutil, subprocess, sys
from multiprocessing import Pool
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
FPS, WORKERS = 30, 6
TL = json.loads((HERE / "timeline.json").read_text("utf-8"))
FRAMES = HERE / "_frames"


def open_page(p):
    b = p.chromium.launch(channel="chrome", headless=True)
    pg = b.new_page(viewport={"width": 1080, "height": 1920}, device_scale_factor=1)
    pg.add_init_script(f"window.TL = {json.dumps(TL)};")
    pg.goto((HERE / "video.html").as_uri())
    pg.wait_for_load_state("networkidle")
    # load every face we use explicitly, with text from its script (subsets load per unicode-range)
    missing = pg.evaluate("""async () => {
        const want = [['700 124px Amiri', 'سُبْحَانَ اللَّهِ وَبِحَمْدِهِ الْعَظِيمِ ﷺ'], ['500 40px "Noto Sans Bengali"', 'অর্থ ঘুমানোর'],
                      ['600 40px "Noto Sans Bengali"', 'বিসমিকা'], ['700 40px "Noto Serif Bengali"', 'দোয়া'],
                      ['600 40px "Noto Serif Bengali"', 'দোয়া'], ['150px Galada', 'সুন্নাহ প্রতিদিন']];
        const bad = [];
        for (const [f, s] of want) { const r = await document.fonts.load(f, s); if (!r.length) bad.push(f); }
        await document.fonts.ready; return bad; }""")
    if missing:
        raise SystemExit(f"fonts not loaded: {missing}")
    return b, pg


def chunk(idx):
    with sync_playwright() as p:
        b, pg = open_page(p)
        for i in idx:
            pg.evaluate(f"seek({i / FPS:.4f})")
            pg.screenshot(path=str(FRAMES / f"f_{i:05d}.jpg"), type="jpeg", quality=94)
        b.close()


if __name__ == "__main__":
    if sys.argv[1:2] == ["--stills"]:
        out = HERE / "_stills"; out.mkdir(exist_ok=True)
        with sync_playwright() as p:
            b, pg = open_page(p)
            for t in sys.argv[2:]:
                pg.evaluate(f"seek({float(t)})")
                pg.screenshot(path=str(out / f"t_{t}.png"))
                print(out / f"t_{t}.png")
            b.close()
        sys.exit()

    shutil.rmtree(FRAMES, ignore_errors=True); FRAMES.mkdir()
    n = int(round(TL["duration"] * FPS))
    with Pool(WORKERS) as pool:
        pool.map(chunk, [list(range(k, n, WORKERS)) for k in range(WORKERS)])
    (HERE / "output").mkdir(exist_ok=True)
    out = HERE / "output" / "bismillah-protection-9x16.mp4"
    r = subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-framerate", str(FPS), "-i", str(FRAMES / "f_%05d.jpg"),
                        "-i", str(HERE / "soundtrack.wav"), "-t", f"{TL['duration']:.3f}",
                        "-vf", "scale=in_range=pc:out_range=tv:out_color_matrix=bt709,format=yuv420p",
                        "-color_range", "tv", "-colorspace", "bt709", "-color_primaries", "bt709", "-color_trc", "bt709",
                        "-c:v", "libx264", "-preset", "slow", "-crf", "17", "-r", str(FPS),
                        "-c:a", "aac", "-b:a", "192k", "-movflags", "+faststart", str(out)], capture_output=True, text=True)
    if r.returncode:
        sys.exit(r.stderr[-3000:])
    shutil.rmtree(FRAMES, ignore_errors=True)
    print(out)
