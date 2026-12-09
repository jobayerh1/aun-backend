"""Voice track for episode 9 (entering + leaving the mosque): Bangla narration (bn-BD-PradeepNeural) + Arabic
(ar-SA-HamedNeural) with per-word timings; ambience = soft evening air (no music), ducked under the Arabic.

Text sources — owner's authenticity policy (memory feedback_dua_master_source), checked 2026-12-03:
  arabic1/arabic2  EXACT text of Sahih Muslim 713a (sunnah.com; Book 6 Hadith 82; ihadis/Hadith Academy 1537), narrated by
          Abu Humaid OR Abu Usaid (RA) (the narrator's doubt is in the isnad):
            اللَّهُمَّ افْتَحْ لِي أَبْوَابَ رَحْمَتِكَ  /  اللَّهُمَّ إِنِّي أَسْأَلُكَ مِنْ فَضْلِكَ
          Same as Hisnul Muslim 20/21 (book pp.21-22) — the book/hisnmuslim print فَضْلِك without the final fatha; the
          collection's text is used.
  context/exit  Hadith Academy Bangla of Muslim 713a (verbatim wording "তোমাদের কেউ যখন মসজিদে প্রবেশ করবে তখন বলবে").
  pronunciation Hisnul Muslim 20/21 (book image).  meaning1 Hisnul Muslim 20 (book).
  meaning2 Hadith Academy ("আমি আপনার কাছে আপনার অনুগ্রহ প্রার্থী") with "হে আল্লাহ!" for اللَّهُمَّ — the book's Bangla for
          no. 21 ("আপনি আমার গুনাসমূহ মাফ করে দিন … দয়ার দরজাগুলো খুলে দিন") does NOT match أَسْأَلُكَ مِنْ فَضْلِكَ (it
          renders the Ibn Majah wording) -> flagged to the owner.
  feet    Hisnul Muslim footnote 37 verbatim: Anas (RA) "সুন্নাত হচ্ছে…" — al-Hakim 1/218 (sahih on Muslim's condition,
          al-Dhahabi agreed), al-Bayhaqi 2/442; al-Albani: HASAN (Silsila Sahiha 2478).
  when    every time one enters / leaves. No number is given -> not mentioned (owner rule 2026-12-04). No next-episode teaser
          (owner 2026-12-04: the "another mosque dua" teaser removed).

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
DUA1 = "اللَّهُمَّ افْتَحْ لِي أَبْوَابَ رَحْمَتِكَ"
DUA2 = "اللَّهُمَّ إِنِّي أَسْأَلُكَ مِنْ فَضْلِكَ"

# (key, voice, rate, text, gap after) — voice text: "আল্লাহ্‌র" written plain as "আল্লাহর"
SCRIPT = [
    ("context",  BN, "+5%",  "আবু হুমাইদ অথবা আবু উসাইদ রাদিয়াল্লাহু আনহু থেকে বর্ণিত, রাসূলুল্লাহ সাল্লাল্লাহু আলাইহি ওয়াসাল্লাম বলেছেন, তোমাদের কেউ যখন মসজিদে প্রবেশ করবে, তখন বলবে,", 0.5),
    ("arabic1",  AR, "-25%", DUA1, 0.8),
    ("meaning1", BN, "+0%",  "অর্থ: হে আল্লাহ! আপনি আমার জন্য আপনার রহমতের দরজাসমূহ খুলে দিন।", 0.7),
    ("exit",     BN, "+5%",  "আর যখন বের হয়ে যাবে, তখন বলবে,", 0.4),
    ("arabic2",  AR, "-25%", DUA2, 0.8),
    ("meaning2", BN, "+0%",  "অর্থ: হে আল্লাহ! আমি আপনার কাছে আপনার অনুগ্রহ প্রার্থী।", 0.7),
    ("feet",     BN, "+5%",  "আনাস রাদিয়াল্লাহু আনহু বলেন, সুন্নাত হচ্ছে, যখন তুমি মসজিদে প্রবেশ করবে, তখন তোমার ডান পা দিয়ে ঢুকবে, আর যখন বের হবে, তখন বাম পা দিয়ে বের হবে।", 0.5),
    ("when",     BN, "+5%",  "কখন? প্রতিবার মসজিদে প্রবেশ ও বের হওয়ার সময়।", 0.5),
    ("outro",    BN, "+5%",  "দোয়া দুটি মুখস্থ করে নিন, আর প্রিয়জনদের সাথে শেয়ার করুন।", 0.7),
    ("logo",     None, None, 4.2, 0),          # silent slot for shared/logo-outro.js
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
