"""Cut an all-intra clip (every frame a keyframe -> exact seeks in Chrome): python clip.py SRC START DUR OUT"""
import subprocess, sys
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
src, s, d, out = sys.argv[1], float(sys.argv[2]), float(sys.argv[3]), sys.argv[4]
r = subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-ss", f"{s:.3f}", "-t", f"{d:.3f}", "-i", src, "-an", "-vf", "fps=30",
                    "-c:v", "libx264", "-preset", "fast", "-crf", "15", "-g", "1", "-pix_fmt", "yuv420p", "-movflags", "+faststart", out],
                   capture_output=True, text=True)
print("ok" if r.returncode == 0 else r.stderr[-800:], out)
