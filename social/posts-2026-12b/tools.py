"""Helpers for the AUN posts, 16–29 Nov 2026.

python tools.py music <in.mp3> <start_s> <dur_s> <out.wav>      cut a music section: 40 ms fade-in, 1.4 s fade-out, -14 LUFS
python tools.py clip  <src.mp4> <start_s> <dur_s> <out.mp4>     cut a clip (upscaled to 1080 wide), all-intra
                                                                 (every frame a keyframe → instant, exact seeks in Chrome)
"""
import pathlib, subprocess, sys

FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
HERE = pathlib.Path(__file__).resolve().parent


def run(args):
    r = subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", *args], capture_output=True, text=True)
    if r.returncode:
        sys.exit(r.stderr[-2000:])


cmd = sys.argv[1]
if cmd == "music":
    src, s, d, out = sys.argv[2], float(sys.argv[3]), float(sys.argv[4]), sys.argv[5]
    run(["-ss", f"{s:.3f}", "-t", f"{d:.3f}", "-i", src, "-af",
         f"afade=t=in:d=0.04,afade=t=out:st={d - 1.4:.3f}:d=1.4,loudnorm=I=-14:TP=-1.2:LRA=9,aresample=48000",
         "-ac", "2", "-c:a", "pcm_s16le", out])
elif cmd == "clip":
    src, s, d, out = sys.argv[2], float(sys.argv[3]), float(sys.argv[4]), sys.argv[5]
    run(["-ss", f"{s:.3f}", "-t", f"{d:.3f}", "-i", src, "-an", "-vf",
         "fps=30,scale=1080:-2:flags=lanczos,unsharp=5:5:0.6", "-c:v", "libx264", "-preset", "fast",
         "-crf", "16", "-g", "1", "-pix_fmt", "yuv420p", "-movflags", "+faststart", out])
print("ok", sys.argv[-1])
