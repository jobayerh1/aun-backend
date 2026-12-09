"""Voice track for episode 8 (the sunnah of entering the home): Bangla narration only (bn-BD-PradeepNeural) with
per-word timings; ambience = soft night wind (no music) -> soundtrack.wav + timeline.json.

Text sources — owner's authenticity policy (memory feedback_dua_master_source), checked 2026-12-03:
  h1-h3   Sahih Muslim 2018a (sunnah.com; Book 36 Hadith 136), Jabir ibn Abdullah (RA). Bangla = Hadith Academy translation,
          verbatim (ihadis.com/muslim/hadith/5157 = sunnah 2018a; I.F. 5091). Same hadith is footnote 32 of Hisnul Muslim
          (book p.19), whose Bangla of the first half agrees in meaning.
  quran   Qur'an 24:61 (an-Nur), the salam part only: فَإِذَا دَخَلْتُم بُيُوتًا فَسَلِّمُوا عَلَىٰ أَنفُسِكُمْ تَحِيَّةً مِّنْ عِندِ
          اللَّهِ مُبَارَكَةً طَيِّبَةً — Bangla = Dr. Abu Bakr Muhammad Zakaria (quran.com translation 213), verbatim from "যখন".
          Not voiced in Arabic (no TTS Qur'an recitation); the Arabic is shown on screen.
  NOT used: Hisnul Muslim 18 «بِسْمِ اللَّهِ وَلَجْنَا…» = Abu Dawud 5096 — Da'if (Albani) vs isnad hasan (Ibn Baz, Tuhfat
          al-Akhyar p.28, per the book's footnote 32): graders differ -> left out unless the owner decides otherwise.
  when    every time one enters. No number is given -> not mentioned (owner rule 2026-12-04; was said in v1).

usage: python build_audio.py
"""
import asyncio, json, pathlib, subprocess, sys, wave
import numpy as np
import edge_tts

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
BN, AR = "bn-BD-PradeepNeural", "ar-SA-HamedNeural"
SR = 48000

# (key, voice, rate, text, gap after) — voice text: "আল্লাহ্‌র" written plain as "আল্লাহর"
SCRIPT = [
    ("context", BN, "+5%",  "জাবির ইবনু আবদুল্লাহ রাদিয়াল্লাহু আনহু থেকে বর্ণিত, তিনি নবী সাল্লাল্লাহু আলাইহি ওয়াসাল্লামকে বলতে শুনেছেন,", 0.4),
    ("h1",      BN, "+8%",  "যখন কোন ব্যক্তি তার ঘরে প্রবেশের এবং খাবার গ্রহণের সময় আল্লাহর নাম স্মরণ করে, তখন শয়তান হতাশ হয়ে তার সঙ্গীদের বলে, তোমাদের এখানে রাত্রি যাপনও নেই, খাওয়াও নেই।", 0.5),
    ("h2",      BN, "+8%",  "আর যখন সে প্রবেশ করে এবং প্রবেশকালে আল্লাহর নাম স্মরণ না করে, তখন শয়তান বলে, তোমরা থাকার স্থান পেয়ে গেলে।", 0.4),
    ("h3",      BN, "+8%",  "আর যখন সে খাবারের সময় আল্লাহর নাম স্মরণ না করে, তখন সে বলে, তোমাদের নিশি যাপন ও রাতের খাওয়ার আয়োজন হলো।", 0.6),
    ("when",    BN, "+5%",  "কখন? প্রতিবার ঘরে প্রবেশের সময়। আল্লাহর নাম স্মরণ করাই সুন্নাহ।", 0.5),
    ("quran",   BN, "+5%",  "আর আল্লাহ বলেন, যখন তোমরা কোনো ঘরে প্রবেশ করবে তখন তোমরা পরস্পরের প্রতি সালাম করবে, অভিবাদনস্বরূপ যা আল্লাহর কাছ থেকে কল্যাণময় ও পবিত্র।", 0.6),
    ("outro",   BN, "+5%",  "শেয়ার করুন। পরের ভিডিওতে, মসজিদে প্রবেশ ও বের হওয়ার দোয়া, ইনশাআল্লাহ।", 0.7),
    ("logo",    None, None, 4.2, 0),          # silent slot for shared/logo-outro.js
]
LEAD, TAIL = 0.4, 0.2


def decode(path):
    raw = subprocess.run([FF, "-v", "error", "-i", str(path), "-f", "s16le", "-ac", "1", "-ar", str(SR), "-"],
                         capture_output=True, check=True).stdout
    return np.frombuffer(raw, np.int16).astype(np.float32) / 32768


async def tts(text, voice, rate, mp3, words_json):
    # the Bangla voice reads the two-character য় (য + nukta) as "জ" (টয়লেট -> "তজলেট"); the single code point
    # U+09DF is read correctly. Screen text keeps its normal spelling — only the voice text is converted.
    text = text.replace("য়", "য়")
    # the Bangla voice reads স্মরণ letter by letter as "smaron" (owner 2026-12-03: wrong). Correct speech = "শঁরোন" (initial
    # স্ম -> শঁ, ম silent + nasal). Whisper: স্মরণ -> "smaron", শঁরোন -> "sharon". Screen text keeps স্মরণ.
    text = text.replace("স্মরণ", "শঁরোন")
    # Arabic: the source prints the old placement لاَ / إِلاَّ (fatha — and shadda — written AFTER the alif). The Arabic
    # voice then says "إله لِي الله" and "لا أَشريك" (Whisper, 2026-11-28). Move the marks onto the lam (لَا / إِلَّا),
    # the standard order — same reading; the screen keeps the source text.
    if voice == AR:
        import re
        text = re.sub("لا([َّ]+)",
                      lambda m: "ل" + "".join(sorted(m.group(1), key=lambda c: c != "ّ")) + "ا", text)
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
    def band(x, lo, hi):
        X = np.fft.rfft(x); f = np.fft.rfftfreq(len(x), 1 / SR)
        X[(f < lo) | (f > hi)] = 0
        return np.fft.irfft(X, len(x)).astype(np.float32)
    amb = np.stack([wind(), wind()], 1) * 0.045
    def trickle():                                   # small fountain: bright filtered noise with a slow flutter
        w = band(rng.standard_normal(n).astype(np.float32), 700, 5200)
        fl = np.convolve(rng.standard_normal(n // 2400 + 2), np.ones(3) / 3, mode="same")
        fl = np.interp(np.arange(n), np.arange(len(fl)) * 2400, fl)
        w *= 0.7 + 0.3 * np.tanh(fl)
        return w / np.abs(w).max()
    
    # duck the ambience under every Arabic recitation: the trickle's hiss masked the final ك burst of غُفْرَانَكَ
    # (Whisper heard "غفرانت" in the mix but "غفرانك" in the clean clip)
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
