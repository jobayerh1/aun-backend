"""Contact sheet + metadata for every clip in video-src/: python vsheet.py"""
import json, subprocess, shutil
from pathlib import Path

FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
HERE = Path(__file__).parent
SRC = HERE / "video-src"
OUT = HERE / "_sheets"
OUT.mkdir(exist_ok=True)
if not (OUT / "arial.ttf").exists():
    shutil.copy(r"C:\Windows\Fonts\arial.ttf", OUT / "arial.ttf")


def probe(p):
    r = subprocess.run([FF, "-hide_banner", "-i", str(p)], capture_output=True, text=True, encoding="utf-8", errors="replace")
    dur = vid = aud = ""
    for line in r.stderr.splitlines():
        line = line.strip()
        if line.startswith("Duration:"):
            dur = line.split(",")[0].split("Duration:")[1].strip()
        if "Video:" in line and not vid:
            vid = line.split("Video:")[1][:90]
        if "Audio:" in line and not aud:
            aud = "audio"
    return dur, vid, aud


for p in sorted(SRC.glob("*.mp4")):
    dur, vid, aud = probe(p)
    h, m, s = dur.split(":")
    secs = int(h) * 3600 + int(m) * 60 + float(s)
    every = max(1.0, secs / 12)
    vf = (f"fps=1/{every:.3f},scale=240:-2,"
          f"drawtext=fontfile=_sheets/arial.ttf:text='%{{pts\\:hms}}':x=4:y=4:fontsize=18:fontcolor=yellow:box=1:boxcolor=black,"
          f"tile=6x2")
    subprocess.run([FF, "-loglevel", "error", "-y", "-i", str(p), "-vf", vf, "-frames:v", "1", str(OUT / f"{p.stem}.jpg")],
                   check=True, cwd=HERE)
    print(f"{p.stem:12} {dur:12} {aud:6} {vid}")
