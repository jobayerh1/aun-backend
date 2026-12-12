"""python finish.py <ep dir> <name>: full render -> upload encode -> glitch scan -> Whisper of every Arabic segment in the upload mix."""
import json, pathlib, subprocess, sys
import numpy as np
sys.stdout.reconfigure(encoding="utf-8")
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
ep, name = pathlib.Path(sys.argv[1]), sys.argv[2]
subprocess.run([sys.executable, "render.py"], cwd=ep, check=True, capture_output=True)
up = ep / "output" / f"{name}-upload.mp4"
subprocess.run([FF, "-v", "error", "-y", "-i", str(ep / "output" / f"{name}-9x16.mp4"), "-c:v", "libx264", "-preset", "slow", "-crf", "24",
                "-maxrate", "1200k", "-bufsize", "2400k", "-pix_fmt", "yuv420p", "-c:a", "aac", "-b:a", "128k", "-movflags", "+faststart", str(up)], check=True)
print(subprocess.run([sys.executable, str(ep.parent / "shared" / "glitch_scan.py"), str(up)], capture_output=True, text=True).stdout.strip().splitlines()[-1])
print("size MB", round(up.stat().st_size / 1e6, 1))
from faster_whisper import WhisperModel
m = WhisperModel("large-v3-turbo", device="cpu", compute_type="int8")
for s in json.loads((ep / "timeline.json").read_text("utf-8"))["segments"]:
    if not s["words"]: continue
    raw = subprocess.run([FF, "-v", "error", "-ss", str(max(0, s["start"] - .3)), "-to", str(s["end"] + .3), "-i", str(up), "-vn",
                          "-f", "f32le", "-ac", "1", "-ar", "16000", "-"], capture_output=True).stdout
    segs, _ = m.transcribe(np.frombuffer(raw, np.float32), language="ar", beam_size=5)
    print(f"[{s['key']}] MIX ar:", " ".join(x.text.strip() for x in segs))
