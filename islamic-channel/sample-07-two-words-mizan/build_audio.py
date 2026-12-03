"""Voice track for episode 7 (two words heavy on the Mizan): Bangla narration (bn-BD-PradeepNeural) + Arabic
(ar-SA-HamedNeural) with per-word timings; ambience = soft evening wind (no music), ducked under the Arabic
-> soundtrack.wav + timeline.json.

Text sources — owner's authenticity policy (memory feedback_dua_master_source), checked 2026-12-03:
  arabic1   سُبْحَانَ اللَّهِ وَبِحَمْدِهِ، سُبْحَانَ اللَّهِ الْعَظِيمِ — the wording of Sahih al-Bukhari 6682 + 7563 and Sahih
            Muslim 2694 (sunnah.com, identical letter for letter) = Hisnul Muslim 256 (book p.133-134). Bukhari 6406 has
            the two phrases in the reverse order, so it is not cited. 7563 = the LAST hadith of Sahih al-Bukhari
            (Book 97 ends at 7563; bukhari:7564 is a 404).
  context   Hisnul Muslim 256 Bangla (Dr. Abu Bakr Muhammad Zakaria), verbatim; narrator line from Tawheed Publications
            (ihadis.com bukhari 7563: "আবূ হুরায়রা (রাঃ) হতে বর্ণিত").
  pronunciation + meaning   Hisnul Muslim 256, verbatim from the page image.
  Bangla TTS: মীযান is voiced as "মীজান" (the voice reads য between vowels as য়).

usage: python build_audio.py
"""
import asyncio, json, pathlib, subprocess, sys, wave
import numpy as np
import edge_tts

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
BN, AR = "bn-BD-PradeepNeural", "ar-SA-HamedNeural"
SR = 48000

DUA1 = "سُبْحَانَ اللَّهِ وَبِحَمْدِهِ، سُبْحَانَ اللَّهِ الْعَظِيمِ"

# (key, voice, rate, text, gap after) — names in Bangla TTS text are spelt phonetically where needed, see memory
SCRIPT = [
    ("context",  BN, "+5%",  "আবূ হুরায়রা রাদিয়াল্লাহু আনহু থেকে বর্ণিত, রাসূলুল্লাহ সাল্লাল্লাহু আলাইহি ওয়াসাল্লাম বলেছেন, দুটি বাক্য এমন রয়েছে, যা যবানে সহজ, মীজানের পাল্লায় ভারী, এবং করুণাময় আল্লাহর নিকট অতি প্রিয়। আর তা হচ্ছে,", 0.6),
    ("arabic1",  AR, "-25%", DUA1, 0.8),
    ("meaning1", BN, "+0%",  "অর্থ: আল্লাহর প্রশংসাসহকারে তাঁর পবিত্রতা ও মহিমা বর্ণনা করছি। মহান আল্লাহর পবিত্রতা ও মহিমা ঘোষণা করছি।", 0.7),
    # when / how many — owner 2026-12-03: every episode says it; this hadith fixes no time or number
    ("when",     BN, "+0%",  "এই হাদিসে নির্দিষ্ট কোনো সময় বা সংখ্যা নেই, যেকোনো সময় বলা যায়।", 0.5),
    # Hisnul Muslim 254 = Bukhari 6405 / Muslim 2691 (book Bangla, verbatim from "যে ব্যক্তি")
    ("count1",   BN, "+10%",  "আর শুধু প্রথম বাক্যটি, যে ব্যক্তি দৈনিক একশো বার বলে, তার পাপসমূহ মুছে ফেলা হয়, যদিও তা সাগরের ফেনারাশির সমান হয়ে থাকে।", 0.5),
    # Hisnul Muslim footnote 126 = Muslim 2692 (book Bangla, verbatim)
    ("count2",   BN, "+10%",  "আর যে ব্যক্তি তা সকালে একশত বার ও বিকালে একশত বার বলবে, কিয়ামতের দিন তার চেয়ে বেশি উৎকৃষ্ট কিছু কেউ নিয়ে আসতে পারবে না, তবে সে ব্যক্তি যে তার মত বলবে, বা তার চেয়ে বেশি আমল করবে।", 0.7),
    ("outro",    BN, "+0%",  "শেয়ার করুন। পরের ভিডিওতে, ঘরে প্রবেশের সুন্নাহ, ইনশাআল্লাহ।", 0.7),
    ("logo",     None, None, 4.2, 0),          # silent slot for shared/logo-outro.js (LOGO_OUTRO_DURATION)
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
