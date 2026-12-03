"""Replace the audio of a rendered reel: python mux.py video.mp4 audio.wav"""
import subprocess, sys, pathlib, os
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
v, a = sys.argv[1], sys.argv[2]
tmp = v + ".tmp.mp4"
subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-i", v, "-i", a, "-map", "0:v", "-map", "1:a", "-c:v", "copy",
                "-c:a", "aac", "-b:a", "192k", "-shortest", "-movflags", "+faststart", tmp], check=True)
os.replace(tmp, v); print("ok", v)
