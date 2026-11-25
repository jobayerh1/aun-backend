"""Music for Breo posts — licensed free tracks only (owner, 2026-10-27: no self-generated music).

python music.py cut in.mp3 START DUR out.wav     cut a section: 40 ms fade-in, 1.4 s fade-out, -14 LUFS
Tracks + licences: music/LICENSE-CREDITS.md. Beat grid: python beats.py music/x.mp3
"""
import pathlib, subprocess, sys

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"

if sys.argv[1] == "cut":
    src, s, d, out = sys.argv[2], float(sys.argv[3]), float(sys.argv[4]), sys.argv[5]
    subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-ss", f"{s:.3f}", "-t", f"{d:.3f}", "-i", src, "-af",
                    f"afade=t=in:d=0.04,afade=t=out:st={d - 1.4:.3f}:d=1.4,loudnorm=I=-14:TP=-1.2:LRA=9,aresample=48000",
                    "-ac", "2", "-c:a", "pcm_s16le", str(HERE / out)], check=True)
    print("ok", out)
