"""Voice track for episode 3 (dua before entering the toilet): Bangla narration (bn-BD-PradeepNeural) + Arabic dua
(ar-SA-HamedNeural) with per-word timings, soft wind ambience (no music) -> soundtrack.wav + timeline.json.

Text sources (see memory: feedback_dua_master_source):
  dua        اللَّهُمَّ إِنِّي أَعُوذُ بِكَ مِنَ الْخُبْثِ وَالْخَبَائِثِ   (Bukhari/Muslim wording, no بِسْمِ اللَّهِ — owner)
             Sahih al-Bukhari 142 (Arabic from sunnah.com) = Hisnul Muslim 10 (book p.16 prints the same الْخُبُثِ);
             opening بِسْمِ اللَّهِ = the book's bracketed addition (Sa'id ibn Mansur, Fath al-Bari 1/244)
  pronunciation + meaning + references   Hisnul Muslim (Bangla, Dr. Abu Bakr Muhammad Zakaria) dua 10, p.16:
             Bukhari 142, Muslim 375.  "before entering": Bukhari 142, Sa'id ibn Zayd's wording إِذَا أَرَادَ أَنْ يَدْخُلَ

NOTE: edge-tts is Microsoft Edge's read-aloud endpoint — fine for samples; for published videos use Azure Speech
(same voices) under the owner's own account.

usage: python build_audio.py
"""
import asyncio, json, pathlib, subprocess, sys, wave
import numpy as np
import edge_tts

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
BN, AR = "bn-BD-PradeepNeural", "ar-SA-HamedNeural"
SR = 48000

DUA = "اللَّهُمَّ إِنِّي أَعُوذُ بِكَ مِنَ الْخُبْثِ وَالْخَبَائِثِ"

# (key, voice, rate, text, gap after) — names in Bangla TTS text are spelt phonetically where needed, see memory
SCRIPT = [
    ("intro",    BN, "-8%",  "টয়লেটে ঢোকার আগে, এই ছোট্ট দোয়াটি পড়ুন।", 0.8),
    ("context",  BN, "-8%",  "আনাস রাদিয়াল্লাহু আনহু বলেন, নবী সাল্লাল্লাহু আলাইহি ওয়াসাল্লাম যখন পায়খানায় প্রবেশ করতেন, তখন বলতেন।", 0.9),
    ("arabic2",  AR, "-30%", DUA, 1.0),
    ("meaning",  BN, "-8%",  "অর্থ: হে আল্লাহ! আমি আপনার নিকট অপবিত্র নর জিন্ন ও নারী জিন্ন থেকে আশ্রয় চাই।", 1.0),
    ("link",     BN, "-8%",  "বুখারীর এক বর্ণনায় এসেছে, যখন প্রবেশ করতে চাইতেন। তাই টয়লেটে ঢোকার আগেই দোয়াটি পড়ুন।", 0.9),
    ("share",    BN, "-8%",  "দোয়াটি মুখস্থ করে নিন, আর প্রিয়জনদের সাথে শেয়ার করুন।", 0.9),
    ("outro",    BN, "-8%",  "পরের ভিডিওতে, টয়লেট থেকে বের হওয়ার দোয়া। ইনশাআল্লাহ।", 0.9),
    ("logo",     None, None, 4.2, 0),          # silent slot for shared/logo-outro.js (LOGO_OUTRO_DURATION)
]
LEAD, TAIL = 0.5, 0.2


def decode(path):
    raw = subprocess.run([FF, "-v", "error", "-i", str(path), "-f", "s16le", "-ac", "1", "-ar", str(SR), "-"],
                         capture_output=True, check=True).stdout
    return np.frombuffer(raw, np.int16).astype(np.float32) / 32768


async def tts(text, voice, rate, mp3, words_json):
    # the Bangla voice reads the two-character য় (য + nukta) as "জ" (টয়লেট -> "তজলেট"); the single code point
    # U+09DF is read correctly. Screen text keeps its normal spelling — only the voice text is converted.
    text = text.replace("য়", "য়")
    for attempt in range(4):              # the service drops a request now and then
        words, audio = [], bytearray()
        try:
            c = edge_tts.Communicate(text, voice, rate=rate, boundary="WordBoundary")
            async for ch in c.stream():
                if ch["type"] == "audio":
                    audio += ch["data"]
                elif ch["type"] == "WordBoundary":
                    words.append({"w": ch["text"], "t": ch["offset"] / 1e7, "d": ch["duration"] / 1e7})
            mp3.write_bytes(audio)
            words_json.write_text(json.dumps(words, ensure_ascii=False), "utf-8")
            return
        except edge_tts.exceptions.NoAudioReceived:
            await asyncio.sleep(2)
    raise SystemExit(f"TTS failed: {text}")


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    clips = HERE / "_voice"
    clips.mkdir(exist_ok=True)
    t, timeline, parts = LEAD, [], []
    for key, voice, rate, text, gap in SCRIPT:
        if voice is None:                                       # silent slot (logo outro)
            timeline.append({"key": key, "start": round(t, 3), "end": round(t + text, 3), "words": []})
            t += text + gap
            continue
        mp3, wj = clips / f"{key}.mp3", clips / f"{key}.words.json"
        meta = clips / f"{key}.txt"
        stale = not (mp3.exists() and meta.exists() and meta.read_text("utf-8") == f"{voice}|{rate}|{text}")
        if stale:
            asyncio.run(tts(text, voice, rate, mp3, wj))
            meta.write_text(f"{voice}|{rate}|{text}", "utf-8")
        a = decode(mp3)
        nz = np.nonzero(np.abs(a) > 0.01)[0]
        head = max(nz[0] - 480, 0)
        a = a[head: nz[-1] + 2400]
        a *= 0.12 / max(np.sqrt(np.mean(a ** 2)), 1e-6)          # same loudness for every line / voice
        dur = len(a) / SR
        words = [{"w": w["w"], "start": round(t + w["t"] - head / SR, 3), "end": round(t + w["t"] - head / SR + w["d"], 3)}
                 for w in json.loads(wj.read_text("utf-8"))]
        parts.append((t, a))
        timeline.append({"key": key, "start": round(t, 3), "end": round(t + dur, 3), "words": words if voice == AR else []})
        t += dur + gap
    total = t + TAIL

    n = int(total * SR)
    voice = np.zeros(n, np.float32)
    for start, a in parts:
        i = int(start * SR)
        voice[i:i + len(a)] += a[: n - i]
    voice *= 0.89 / max(np.abs(voice).max(), 1e-6)

    # ambience: brown noise, low-passed, slow gusts -> soft night wind (not music)
    rng = np.random.default_rng(7)
    def wind():
        w = np.cumsum(rng.standard_normal(n)).astype(np.float32)
        w -= np.convolve(w, np.ones(4801) / 4801, mode="same")
        k = np.exp(-np.arange(2400) / 500.0); k /= k.sum()
        w = np.convolve(w, k, mode="same")
        tt = np.arange(n) / SR
        w *= 0.55 + 0.45 * np.sin(2 * np.pi * tt / 9.0 + 1.3) * np.sin(2 * np.pi * tt / 23.0)
        return w / np.abs(w).max()
    amb = np.stack([wind(), wind()], 1) * 0.06
    fade = np.minimum(1, np.minimum(np.arange(n) / (2 * SR), (n - np.arange(n)) / (2 * SR)))[:, None]
    mix = amb * fade + voice[:, None]

    # logo outro sound: an airy swell while the star draws + a soft shimmer at the light burst (filtered noise, no music)
    logo = next((s for s in timeline if s["key"] == "logo"), None)
    if logo:
        def band(x, lo, hi):
            X = np.fft.rfft(x); f = np.fft.rfftfreq(len(x), 1 / SR)
            X[(f < lo) | (f > hi)] = 0
            return np.fft.irfft(X, len(x)).astype(np.float32)
        def place(sig, at):
            i = int(at * SR); j = min(n, i + len(sig)); mix[i:j] += sig[: j - i]
        L = int(1.6 * SR); tt = np.arange(L) / SR
        sw = np.stack([band(rng.standard_normal(L), 300, 2400), band(rng.standard_normal(L), 300, 2400)], 1)
        env = np.sin(np.pi * np.clip(tt / 1.6, 0, 1)) ** 2
        place(sw / np.abs(sw).max() * env[:, None] * 0.05, logo["start"] + 0.1)
        L = int(1.4 * SR); tt = np.arange(L) / SR
        sh = np.stack([band(rng.standard_normal(L), 4500, 11000), band(rng.standard_normal(L), 4500, 11000)], 1)
        env = (1 - np.exp(-tt / 0.01)) * np.exp(-tt / 0.35)
        place(sh / np.abs(sh).max() * env[:, None] * 0.06, logo["start"] + 1.22)
    mix = np.clip(mix, -1, 1)

    with wave.open(str(HERE / "soundtrack.wav"), "wb") as w:
        w.setnchannels(2); w.setsampwidth(2); w.setframerate(SR)
        w.writeframes((mix * 32767).astype(np.int16).tobytes())
    (HERE / "timeline.json").write_text(json.dumps({"duration": round(total, 3), "segments": timeline},
                                                   ensure_ascii=False, indent=1), "utf-8")
    for s in timeline:
        print(f'{s["key"]:9s} {s["start"]:6.2f} {s["end"]:6.2f}', " ".join(f'{w["w"]}@{w["start"]}' for w in s["words"]))
    print("total", round(total, 2))


main()
