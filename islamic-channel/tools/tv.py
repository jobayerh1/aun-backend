"""python tv.py "<sentence with {}>" word1 word2 ... -> Whisper hi/bn of each variant in the sentence"""
import asyncio, subprocess, sys, numpy as np, edge_tts
from faster_whisper import WhisperModel
sys.stdout.reconfigure(encoding="utf-8")
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
m = WhisperModel("large-v3-turbo", device="cpu", compute_type="int8")
async def go(t, f):
    a = bytearray()
    async for ch in edge_tts.Communicate(t.replace("\u09af\u09bc", "\u09df"), "bn-BD-PradeepNeural", rate="+5%").stream():
        if ch["type"] == "audio": a += ch["data"]
    open(f, "wb").write(a)
for i, v in enumerate(sys.argv[2:]):
    asyncio.run(go(sys.argv[1].format(v), f"tv_{i}.mp3"))
    raw = subprocess.run([FF, "-v", "error", "-i", f"tv_{i}.mp3", "-f", "f32le", "-ac", "1", "-ar", "16000", "-"], capture_output=True).stdout
    out = []
    for lang in ("hi", "bn"):
        segs, _ = m.transcribe(np.frombuffer(raw, np.float32), language=lang, beam_size=5)
        out.append(" ".join(s.text.strip() for s in segs))
    print(v, "|", " || ".join(out))
