"""Render a procedural reel page (window.__render(t), window.__DURATION) to MP4 frame by frame.

usage: python render_reel.py reel-a005.html out.mp4 [audio.wav]
       python render_reel.py reel-a005.html --stills 1 4 8 ...
"""
import pathlib, shutil, subprocess, sys
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
FPS = 30
page_file, mode = sys.argv[1], sys.argv[2]

with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome", headless=True)
    pg = b.new_page(viewport={"width": 1080, "height": 1920}, device_scale_factor=1)
    pg.goto((HERE / page_file).as_uri())
    pg.wait_for_load_state("load")
    pg.evaluate("document.fonts.ready")
    pg.evaluate("""() => Promise.all([...document.images].map(i => i.complete ? 0 : new Promise(r => i.onload = i.onerror = r)))""")
    pg.wait_for_timeout(400)
    if mode == "--stills":
        out = HERE / "_stills"
        out.mkdir(exist_ok=True)
        for t in sys.argv[3:]:
            pg.evaluate(f"window.__render({float(t)})")
            pg.screenshot(path=str(out / f"reel_{t}.png"))
        b.close()
        sys.exit()
    dur = pg.evaluate("window.__DURATION")
    frames = HERE / "_frames_reel"
    shutil.rmtree(frames, ignore_errors=True)
    frames.mkdir()
    for i in range(int(round(dur * FPS))):
        pg.evaluate(f"window.__render({i / FPS})")
        pg.screenshot(path=str(frames / f"f_{i:04d}.jpg"), type="jpeg", quality=95)
    b.close()

audio = sys.argv[3] if len(sys.argv) > 3 else None
a_in = ["-i", audio] if audio else ["-f", "lavfi", "-i", "anullsrc=r=48000:cl=stereo"]
r = subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-framerate", str(FPS), "-i", str(frames / "f_%04d.jpg"), *a_in,
                    "-t", f"{dur:.3f}", "-vf", "scale=in_range=pc:out_range=tv:out_color_matrix=bt709,format=yuv420p",
                    "-color_range", "tv", "-colorspace", "bt709", "-c:v", "libx264", "-preset", "slow", "-crf", "21", "-r", str(FPS),
                    "-c:a", "aac", "-b:a", "192k", "-movflags", "+faststart", str(HERE / mode)], capture_output=True, text=True)
if r.returncode:
    sys.exit(r.stderr[-2000:])
shutil.rmtree(frames, ignore_errors=True)
print(HERE / mode)
