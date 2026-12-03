"""Cut each track on the beat (start found with tempo.py + phase.py), render the reel, then make the <10 MB upload copy.
usage: python build_reels.py [name ...]   (default: all)"""
import json, pathlib, subprocess, sys
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
# page, track, cut start (s), phase.py result
REELS = {
    "m18-reel-pillow": ("m18-pillow.html", "merry-go", 20.11),            # 66 BPM, phase.py best 0
    "v20-reel-luxtote": ("v20-luxtote.html", "feelin-good", 20.61),       # 65.5 BPM, best 0
    "m24-reel-handbag": ("m24-handbag.html", "carpe-diem", 20.02),        # 96 BPM, best 0
    "v26-reel-softpu": ("v26-softpu.html", "vibe-ace", 20.75),            # 65 BPM, best 0
    "m30-reel-budget": ("m30-budget.html", "dispersion-relation", 20.38), # 103 BPM, best 0
}


def duration(page):
    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome", headless=True)
        pg = b.new_page(viewport={"width": 1080, "height": 1920})
        pg.goto((HERE / page).as_uri())
        pg.wait_for_load_state("load")
        d = pg.evaluate("window.__DURATION")
        b.close()
    return d


def run(cmd):
    r = subprocess.run(cmd, capture_output=True, text=True)
    if r.returncode:
        sys.exit(r.stderr[-1500:])
    return r


for name in sys.argv[1:] or REELS:
    page, track, start = REELS[name]
    dur = duration(page)
    wav = HERE / f"{name}.wav"
    run([FF, "-hide_banner", "-loglevel", "error", "-y", "-ss", f"{start:.3f}", "-t", f"{dur + 0.05:.3f}", "-i", str(HERE / "music" / f"{track}.mp3"),
         "-af", f"afade=t=in:d=0.12,afade=t=out:st={dur - 1.4:.3f}:d=1.4,loudnorm=I=-14:TP=-1.5:LRA=11", "-ar", "48000", "-ac", "2", str(wav)])
    hq = f"out/{name}-hq.mp4"
    run([sys.executable, "-X", "utf8", str(HERE / "render_reel.py"), page, hq, str(wav)])
    up = HERE / "out" / f"{name}.mp4"
    run([FF, "-hide_banner", "-loglevel", "error", "-y", "-i", str(HERE / hq), "-c:v", "libx264", "-preset", "slow", "-crf", "22",
         "-pix_fmt", "yuv420p", "-c:a", "copy", "-movflags", "+faststart", str(up)])
    print(json.dumps({"reel": name, "dur": round(dur, 2), "track": track, "start": start, "upload_MB": round(up.stat().st_size / 1e6, 2)}), flush=True)
