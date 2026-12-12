"""Whisper check: python wcheck.py <episode dir>  -> clean Arabic clip (ar + hi), Bangla clips (bn + hi), and the
Arabic window cut from the final soundtrack mix."""
import json, pathlib, subprocess, sys, tempfile
from faster_whisper import WhisperModel

sys.stdout.reconfigure(encoding="utf-8")
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
ep = pathlib.Path(sys.argv[1])
m = WhisperModel("large-v3-turbo", device="cpu", compute_type="int8")


import numpy as np
def say(path, lang):
    raw = subprocess.run([FF, "-v", "error", "-i", str(path), "-f", "f32le", "-ac", "1", "-ar", "16000", "-"], capture_output=True, check=True).stdout
    segs, _ = m.transcribe(np.frombuffer(raw, np.float32), language=lang, beam_size=5, vad_filter=False)
    return " ".join(s.text.strip() for s in segs)


tl = json.loads((ep / "timeline.json").read_text("utf-8"))
for s in tl["segments"]:
    mp3 = ep / "_voice" / f"{s['key']}.mp3"
    if not mp3.exists():
        continue
    if s["words"]:
        print(f"[{s['key']}] clean ar:", say(mp3, "ar"))
        print(f"[{s['key']}] clean hi:", say(mp3, "hi"))
        cut = pathlib.Path(tempfile.gettempdir()) / f"_mix_{s['key']}.wav"
        subprocess.run([FF, "-v", "error", "-y", "-ss", str(s["start"] - .3), "-to", str(s["end"] + .3),
                        "-i", str(ep / "soundtrack.wav"), str(cut)], check=True)
        print(f"[{s['key']}] MIX   ar:", say(cut, "ar"))
    else:
        print(f"[{s['key']}] bn:", say(mp3, "bn"))
        print(f"[{s['key']}] hi:", say(mp3, "hi"))
