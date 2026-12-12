"""Voice track for episode 21 (sneezing — the full cycle: «الْحَمْدُ لِلَّهِ» → «يَرْحَمُكَ اللَّهُ» → «يَهْدِيكُمُ اللَّهُ وَيُصْلِحُ بَالَكُمْ»):
Bangla narration (bn-BD-PradeepNeural) + each reply in Arabic (ar-SA-HamedNeural) with per-word timings; ambience =
evening street murmur at a tea stall (low noise, no music), ducked under the Arabic.

Text sources — owner's authenticity policy (memory feedback_dua_master_source), checked 2026-12-10:
  words   Hisnul Muslim 188 (book pp.107–108). Arabic = book image = hisnmuslim 188 = sunnah.com bukhari:6224
          (Abu Hurayrah). Narration = the book's Bangla, verbatim, in the hadith's order; pronunciation on screen = book.
          The book's footnote 234 reads "বুখারী ৭/১২৫, নং ৫৮৭০" (another numbering); sunnah.com / Fath al-Bari = 6224.

usage: python build_audio.py
"""
import asyncio, json, pathlib, re, subprocess, sys, wave
import numpy as np
import edge_tts

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent.parent / "shared"))
from voice_fixes import fix   # noqa: E402

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
BN, AR = "bn-BD-PradeepNeural", "ar-SA-HamedNeural"
SR = 48000

# (key, voice, rate, text, gap after)
SCRIPT = [
    ("hook",    BN, "+5%",  "হাঁচি দিলে কী বলবেন? আর শুনলে কী বলবেন? দুজনের জন্যই সুন্নাহ আছে।", 0.6),
    ("ctx",     BN, "+3%",  "নবী সাল্লাল্লাহু আলাইহি ওয়াসাল্লাম বলেছেন, তোমাদের কেউ হাঁচি দিলে বলবে,", 0.4),
    ("ar1",     AR, "-15%", "الْحَمْدُ لِلَّهِ", 0.4),
    ("m1",      BN, "+3%",  "সকল প্রশংসা আল্লাহর। এবং তার মুসলিম ভাই বা সাথী যেন অবশ্যই বলে,", 0.4),
    ("ar2",     AR, "-15%", "يَرْحَمُكَ اللَّهُ", 0.4),
    ("m2",      BN, "+3%",  "আল্লাহ আপনাকে রহমত করুন। যখন তাকে ইয়ারহামুকাল্লাহ বলা হয়, তখন হাঁচিদাতা যেন তার উত্তরে বলে,", 0.4),
    ("ar3",     AR, "-15%", "يَهْدِيكُمُ اللَّهُ وَيُصْلِحُ بَالَكُمْ", 0.4),
    ("m3",      BN, "+3%",  "আল্লাহ আপনাদেরকে সৎপথ প্রদর্শন করুন এবং আপনাদের অবস্থা উন্নত করুন।", 0.7),
    ("outro",   BN, "+5%",  "আজ থেকেই আমল শুরু করুন, আর প্রিয়জনদের সাথে শেয়ার করুন।", 0.7),
    ("logo",    None, None, 4.2, 0),          # silent slot for shared/logo-outro.js
]
LEAD, TAIL = 0.4, 0.2
JOIN_NEXT = {}                                # clips to synthesize running into a following phrase (see ep 10)


def decode(path):
    raw = subprocess.run([FF, "-v", "error", "-i", str(path), "-f", "s16le", "-ac", "1", "-ar", str(SR), "-"],
                         capture_output=True, check=True).stdout
    return np.frombuffer(raw, np.int16).astype(np.float32) / 32768


async def tts(text, voice, rate, mp3, words_json):
    # voice-only pronunciation fixes: ALL live in ../shared/voice_fixes.py (applied in main, before the cache check)
    for attempt in range(15):             # the service drops a request now and then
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
            await asyncio.sleep(3)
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
        text = fix(text, voice)                                  # voice spelling; the cache keys on it, so new fixes regenerate
        stale = not (mp3.exists() and meta.exists() and meta.read_text("utf-8") == f"{voice}|{rate}|{text}")
        if stale and key in JOIN_NEXT:
            jmp3, jwj = clips / f"{key}_joined.mp3", clips / f"{key}_joined.words.json"
            asyncio.run(tts(text + "، " + fix(JOIN_NEXT[key], voice), voice, rate, jmp3, jwj))
            jw = json.loads(jwj.read_text("utf-8"))
            n_own = len(text.split())
            cut = (jw[n_own - 1]["t"] + jw[n_own - 1]["d"] + jw[n_own]["t"]) / 2      # middle of the pause
            subprocess.run([FF, "-y", "-v", "error", "-i", str(jmp3), "-t", f"{cut:.3f}", "-c:a", "libmp3lame",
                            "-b:a", "192k", str(mp3)], check=True)
            wj.write_text(json.dumps(jw[:n_own], ensure_ascii=False), "utf-8")
            meta.write_text(f"{voice}|{rate}|{text}", "utf-8")
            print(f"{key}: joined clip cut at {cut:.3f}s")
        elif stale:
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
        timeline.append({"key": key, "start": round(t, 3), "end": round(t + dur, 3), "words": words if voice == AR else [],
                         "bw": words if voice == BN else []})          # Bangla word times (for cues)
        t += dur + gap
    total = t + TAIL

    n = int(total * SR)
    voice = np.zeros(n, np.float32)
    for start, a in parts:
        i = int(start * SR)
        voice[i:i + len(a)] += a[: n - i]
    voice *= 0.89 / max(np.abs(voice).max(), 1e-6)

    # ambience: brown noise, low-passed, slow gusts -> evening street murmur at a tea stall (not music)
    rng = np.random.default_rng(21)
    def wind():
        w = np.cumsum(rng.standard_normal(n)).astype(np.float32)
        w -= np.convolve(w, np.ones(4801) / 4801, mode="same")
        k = np.exp(-np.arange(2400) / 500.0); k /= k.sum()
        w = np.convolve(w, k, mode="same")
        tt = np.arange(n) / SR
        w *= 0.55 + 0.45 * np.sin(2 * np.pi * tt / 9.0 + 1.3) * np.sin(2 * np.pi * tt / 23.0)
        return w / np.abs(w).max()
    def band(x, lo, hi):
        X = np.fft.rfft(x); f = np.fft.rfftfreq(len(x), 1 / SR)
        X[(f < lo) | (f > hi)] = 0
        return np.fft.irfft(X, len(x)).astype(np.float32)
    amb = np.stack([wind(), wind()], 1) * 0.035

    # duck the ambience under every Arabic recitation (ep 9: hiss masked a final ك)
    duck = np.ones(n, np.float32)
    tt = np.arange(n) / SR
    for s in timeline:
        if s["words"]:
            a0, a1 = s["start"] - 0.5, s["end"] + 0.5
            duck = np.minimum(duck, 1 - 0.9 * np.clip(np.minimum((tt - a0) / 0.35, (a1 - tt) / 0.35), 0, 1))
    amb *= duck[:, None]
    fade = np.minimum(1, np.minimum(np.arange(n) / (2 * SR), (n - np.arange(n)) / (2 * SR)))[:, None]
    mix = amb * fade + voice[:, None]

    # logo outro sound: an airy swell while the star draws + a soft shimmer at the light burst (filtered noise, no music)
    logo = next((s for s in timeline if s["key"] == "logo"), None)
    if logo:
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
