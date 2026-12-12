import subprocess, sys, numpy as np
from faster_whisper import WhisperModel
sys.stdout.reconfigure(encoding="utf-8")
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
m = WhisperModel("large-v3-turbo", device="cpu", compute_type="int8")
for f in sys.argv[1:]:
    raw = subprocess.run([FF, "-v", "error", "-i", f, "-f", "f32le", "-ac", "1", "-ar", "16000", "-"], capture_output=True).stdout
    for lang in ("bn", "hi"):
        segs, _ = m.transcribe(np.frombuffer(raw, np.float32), language=lang, beam_size=5)
        print(f[-12:], lang, " | ".join(s.text.strip() for s in segs))
