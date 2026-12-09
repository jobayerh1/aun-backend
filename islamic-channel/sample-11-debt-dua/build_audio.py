"""Voice track for episode 11 (birds hadith + the debt dua): Bangla narration (bn-BD-PradeepNeural) + Arabic
(ar-SA-HamedNeural) with per-word timings; ambience = soft open-air wind (no music), ducked under the Arabic.

Text sources — owner's authenticity policy (memory feedback_dua_master_source), checked 2026-12-04:
  birds   Jami' al-Tirmidhi 2344, Umar ibn al-Khattab (RA): «لَوْ أَنَّكُمْ كُنْتُمْ تَوَكَّلُونَ عَلَى اللَّهِ حَقَّ تَوَكُّلِهِ لَرُزِقْتُمْ
          كَمَا تُرْزَقُ الطَّيْرُ تَغْدُو خِمَاصًا وَتَرُوحُ بِطَانًا». Tirmidhi: hasan sahih. Albani: Sahih (Sahih al-Tirmidhi, Sahih
          Ibn Majah, Sahih al-Jami' — dorar.net). Shu'ayb al-Arna'ut: Sahih. Parallel: Ibn Majah 4164, Ahmad 205.
          Bangla = Hussain al-Madani translation (ihadis.com/tirmidhi/hadith/2344), verbatim.
  debt    Jami' al-Tirmidhi 3563, Ali (RA) = Hisnul Muslim 136 (book p.86, chapter ৪১ "ঋণ মুক্তির জন্য দো'আ", footnote 179:
          তিরমিযী ৫/৫৬০ নং ৩৫৬৩; সহীহুত তিরমিযী ৩/১৮০). Tirmidhi: hasan gharib; Albani: Hasan (Ta'liq al-Raghib 2/40,
          al-Kalim al-Tayyib 143/99). Story + virtue = Hussain al-Madani Bangla (ihadis.com/tirmidhi/hadith/3563), verbatim
          (its "অপরাগ" spelled অপারগ; the translator's bracket "(সাবীর)" shown on screen, not voiced).
  arabic  Hisnul Muslim 136 (book image) — «بِفَضْلِكَ» with fatha as the book prints it (hisnmuslim.com's «بِفَضْلِكِ» is a typo).
  pronunciation + meaning  Hisnul Muslim 136 (book), verbatim.
  when    the book's chapter: a dua for freedom from debt. No number of times in the source -> none mentioned. No teaser.

usage: python build_audio.py
"""
import asyncio, json, pathlib, re, subprocess, sys, wave
import numpy as np
import edge_tts

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
BN, AR = "bn-BD-PradeepNeural", "ar-SA-HamedNeural"
SR = 48000

# the dua, in its two phrases (one on-screen card each: Arabic + book pronunciation + book meaning of that phrase)
PHRASES = [
    "اَللَّهُمَّ اكْفِنِي بِحَلاَلِكَ عَنْ حَرَامِكَ",
    "وَأَغْنِنِي بِفَضْلِكَ عَمَّنْ سِوَاكَ",
]

# (key, voice, rate, text, gap after)
SCRIPT = [
    ("birds",   BN, "+6%",  "উমার ইবনুল খাত্তাব রাদিয়াল্লাহু আনহু থেকে বর্ণিত, রাসূলুল্লাহ সাল্লাল্লাহু আলাইহি ওয়াসাল্লাম বলেছেন, "
                            "তোমরা যদি প্রকৃতভাবেই আল্লাহ তাআলার উপর নির্ভরশীল হতে, তাহলে পাখিদের যেভাবে রিজিক দেয়া হয়, "
                            "সেভাবে তোমাদেরকেও রিজিক দেয়া হতো। এরা সকালবেলা খালি পেটে বের হয়, এবং সন্ধ্যা বেলায় ভরা পেটে ফিরে আসে।", 0.7),
    ("story",   BN, "+6%",  "আলী রাদিয়াল্লাহু আনহুর নিকটে একটি চুক্তিবদ্ধ গোলাম এসে বলে, আমার চুক্তির অর্থ পরিশোধ করতে আমি অপারগ হয়ে পড়েছি।", 0.35),
    ("virtue",  BN, "+6%",  "তিনি বললেন, আমি তোমাকে কি এমন একটি বাক্য শিখিয়ে দিব না, যা আমাকে রাসূলুল্লাহ সাল্লাল্লাহু আলাইহি ওয়াসাল্লাম শিখিয়েছিলেন? "
                            "যদি তোমার উপর সীর পর্বত পরিমাণ ঋণও থাকে, তবে আল্লাহ তাআলা তোমাকে তা পরিশোধের ব্যবস্থা করে দিবেন। তুমি বল,", 0.6),
    ("ar1",     AR, "-22%", PHRASES[0], 0.75),
    ("ar2",     AR, "-22%", PHRASES[1], 0.8),
    ("when",    BN, "+5%",  "কখন? ঋণের দুশ্চিন্তায়, আর হালাল রিজিকের জন্য।", 0.5),
    ("outro",   BN, "+5%",  "দোয়াটি মুখস্থ করে নিন, আর প্রিয়জনদের সাথে শেয়ার করুন।", 0.7),
    ("logo",    None, None, 4.2, 0),          # silent slot for shared/logo-outro.js
]
LEAD, TAIL = 0.4, 0.2
JOIN_NEXT = {}                                # clips to synthesize running into a following phrase (see ep 10)


def decode(path):
    raw = subprocess.run([FF, "-v", "error", "-i", str(path), "-f", "s16le", "-ac", "1", "-ar", str(SR), "-"],
                         capture_output=True, check=True).stdout
    return np.frombuffer(raw, np.int16).astype(np.float32) / 32768


async def tts(text, voice, rate, mp3, words_json):
    # voice-only fixes carried from earlier episodes (screen text keeps normal spelling):
    text = text.replace("য়", "য়")       # two-code-point য় is read "জ"; U+09DF is read right
    text = text.replace("স্মরণ", "শঁরোন")               # স্মরণ is read letter by letter
    for d in ("দৃঢ়", "দৃঢ়"):
        text = text.replace(d, "দ্রিড়ো")   # দৃঢ় is read "দ্রিত" -> দ্রিড়ো (one-code-point ড়)
    text = text.replace("ঋণ", "রিণ")   # ঋণ is read "লিন" (Whisper 2026-12-04) -> রিণ ("রিন")
    # ep11 (owner 2026-12-04): the voice said "নিক্টে", "দিবনা", "বল" (bɔl). Spoken = নিকোটে, দিবো না, বোলো (Whisper: "बोलो"; বলো gave "बालो").
    for a, b in (("নিকটে", "নিকোটে"), ("দিব না", "দিবো না"), ("তুমি বল,", "তুমি বোলো,")):
        text = text.replace(a, b)
    if voice == AR:
        # old placement لاَ / إِلاَّ (marks after the alif) -> marks on the lam, the standard order (same reading)
        text = re.sub("لا([َّ]+)",
                      lambda m: "ل" + "".join(sorted(m.group(1), key=lambda c: c != "ّ")) + "ا", text)
        text = text.replace("اَللَّهُمَّ", "اللَّهُمَّ")     # the book's fatha on the hamzat al-wasl alif: drop for the voice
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
        stale = not (mp3.exists() and meta.exists() and meta.read_text("utf-8") == f"{voice}|{rate}|{text}")
        if stale and key in JOIN_NEXT:
            jmp3, jwj = clips / f"{key}_joined.mp3", clips / f"{key}_joined.words.json"
            asyncio.run(tts(text + "، " + JOIN_NEXT[key], voice, rate, jmp3, jwj))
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

    # ambience: brown noise, low-passed, slow gusts -> soft open-air wind over the fields (not music)
    rng = np.random.default_rng(11)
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
    amb = np.stack([wind(), wind()], 1) * 0.05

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
