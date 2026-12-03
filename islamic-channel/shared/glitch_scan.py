"""Scan a rendered video for glitch frames: a frame that differs from BOTH neighbours while the neighbours agree.
usage: python shared/glitch_scan.py <video.mp4>      (0 glitches = clean; run after every full render)
Why: ep7 v2 (2026-12-03) had a flash on every 6th frame — one of render.py's 6 Chrome workers lost a stored
offscreen canvas and the frame wasn't cleared, so the lamp glow piled up. Fix: clear each frame, redraw static layers."""
import subprocess, sys, numpy as np
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
raw = subprocess.run([FF, "-loglevel", "error", "-i", sys.argv[1], "-vf", "scale=108:192,format=gray", "-f", "rawvideo", "-"],
                     capture_output=True).stdout
a = np.frombuffer(raw, np.uint8).reshape(-1, 192, 108).astype(float)
dp = np.abs(a[1:-1] - a[:-2]).mean((1, 2)); dn = np.abs(a[1:-1] - a[2:]).mean((1, 2)); nb = np.abs(a[2:] - a[:-2]).mean((1, 2))
s = np.minimum(dp, dn) - nb; bad = np.where(s > 1.0)[0] + 1
print(f"{len(a)} frames; glitch frames: {len(bad)}", [round(i / 30, 2) for i in bad[:20]], f"worst score {s.max():.2f}")
sys.exit(1 if len(bad) else 0)
