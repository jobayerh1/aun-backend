"""Voice track for episode 10 (Sayyidul Istighfar): Bangla narration (bn-BD-PradeepNeural) + Arabic (ar-SA-HamedNeural)
with per-word timings; ambience = soft air (no music), ducked under the Arabic.

Text sources — owner's authenticity policy (memory feedback_dua_master_source), checked 2026-12-04:
  arabic  Hisnul Muslim 79 (book p.56, footnote 109 = Bukhari 6306) = Sahih al-Bukhari 6306, Shaddad ibn Aws (RA):
          «أَبُوءُ لَكَ بِنِعْمَتِكَ عَلَيَّ، وَأَبُوءُ بِذَنْبِي» — the second clause WITHOUT «لَكَ», as the book prints it.
          Checked 2026-12-04 after the owner questioned «لَكَ»: Qastallani (Irshad al-Sari) gives Bukhari's base text as
          «وَأَبُوءُ بِذَنْبِي» and notes «وَأَبُوءُ لَكَ بِذَنْبِي» only for Abu Dharr from al-Kushmihani; Ibn Allan: «لَكَ» is
          omitted in Riyad al-Salihin "and likewise in al-Bukhari, Kitab al-Da'awat"; Abu Dawud 5070 (Sahih, Albani) also
          «وَأَبُوءُ بِذَنْبِي». (sunnah.com / Fath al-Bari / Tawheed prints follow the Kushmihani reading with «لَكَ».)
  context Hadith Academy (Tawheed) Bangla of Bukhari 6306: "সাইয়্যিদুল ইস্তিগফার হলো বান্দার এ দোয়া পড়া-".
  pronunciation Hisnul Muslim 79 (book image), verbatim.  meaning Hisnul Muslim 79 (book), verbatim.
  virtue  Hadith Academy (Tawheed) Bangla of Bukhari 6306, verbatim (the translator's bracketed "(সকালে)" / "(প্রথম ভাগে)"
          are shown on screen, not voiced).
  when    morning and evening (the hadith: by day / by night; Hisnul Muslim places it in the morning-and-evening adhkar,
          footnote 109: "অর্থ বুঝে দৃঢ় বিশ্বাসসহকারে"). No number is given -> not mentioned (owner rule 2026-12-04).
          No next-episode teaser.

usage: python build_audio.py
"""
import asyncio, json, pathlib, subprocess, sys, wave
import numpy as np
import edge_tts

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
BN, AR = "bn-BD-PradeepNeural", "ar-SA-HamedNeural"
SR = 48000

# the dua is recited in its 7 phrases (one on-screen card each: Arabic + book pronunciation + book meaning of that phrase).
# The meaning is shown, not voiced — voicing the whole book meaning (28 s) made the video 79 s (> 60 s Shorts limit).
PHRASES = [
    "اللَّهُمَّ أَنْتَ رَبِّي لاَ إِلَهَ إِلاَّ أَنْتَ",
    "خَلَقْتَنِي وَأَنَا عَبْدُكَ",
    "وَأَنَا عَلَى عَهْدِكَ وَوَعْدِكَ مَا اسْتَطَعْتُ",
    "أَعُوذُ بِكَ مِنْ شَرِّ مَا صَنَعْتُ",
    "أَبُوءُ لَكَ بِنِعْمَتِكَ عَلَيَّ",
    "وَأَبُوءُ بِذَنْبِي",
    "فَاغْفِرْ لِي فَإِنَّهُ لاَ يَغْفِرُ الذُّنُوبَ إِلاَّ أَنْتَ",
]

# (key, voice, rate, text, gap after) — voice text: "আল্লাহ্‌র" written plain as "আল্লাহর"
SCRIPT = [
    ("context", BN, "+5%",  "শাদ্দাদ ইবনু আউস রাদিয়াল্লাহু আনহু থেকে বর্ণিত, নবী সাল্লাল্লাহু আলাইহি ওয়াসাল্লাম বলেছেন, সাইয়্যিদুল ইস্তিগফার হলো, বান্দার এ দোয়া পড়া,", 0.6),
    *[(f"ar{k + 1}", AR, "-22%", ph, 0.9 if k == 6 else 0.75) for k, ph in enumerate(PHRASES)],
    ("virtue",  BN, "+8%",  "যে ব্যক্তি দিনে দৃঢ় বিশ্বাসের সঙ্গে এ ইসতিগফার পড়বে, আর সন্ধ্যা হবার আগেই সে মারা যাবে, সে জান্নাতী হবে। আর যে ব্যক্তি রাতে দৃঢ় বিশ্বাসের সঙ্গে এ দোয়া পড়ে নেবে, আর সে ভোর হবার আগেই মারা যাবে, সে জান্নাতী হবে।", 0.5),
    ("when",    BN, "+5%",  "কখন? সকালে ও সন্ধ্যায়, অর্থ বুঝে, দৃঢ় বিশ্বাসের সাথে।", 0.5),
    ("outro",   BN, "+5%",  "দোয়াটি মুখস্থ করে নিন, আর প্রিয়জনদের সাথে শেয়ার করুন।", 0.7),
    ("logo",    None, None, 4.2, 0),          # silent slot for shared/logo-outro.js
]
LEAD, TAIL = 0.4, 0.2
JOIN_NEXT = {"ar5": PHRASES[5]}       # clips synthesized running into the next phrase (see main)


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
    # দৃঢ় (owner 2026-12-04: wrong). Its ঢ় is two code points (ঢ + nukta) -> the voice says "দ্রিত"; the one-code-point
    # ঢ় (U+09DD) gets dropped ("দী"). Speak it as "দ্রিড়ো" with the ONE-code-point ড় (U+09DC): Whisper "দ্রিরো" / "द्रीरो"
    # in both lines. (Two-code-point ড় is read as a hard ড: "দ্রিডো".) Screen text keeps দৃঢ়.
    for d in ("দৃঢ়", "দৃঢ়"):
        text = text.replace(d, "দ্রিড়ো")
    # Arabic: the source prints the old placement لاَ / إِلاَّ (fatha — and shadda — written AFTER the alif). The Arabic
    # voice then says "إله لِي الله" and "لا أَشريك" (Whisper, 2026-11-28). Move the marks onto the lam (لَا / إِلَّا),
    # the standard order — same reading; the screen keeps the source text.
    if voice == AR:
        import re
        text = re.sub("لا([َّ]+)",
                      lambda m: "ل" + "".join(sorted(m.group(1), key=lambda c: c != "ّ")) + "ا", text)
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
            # phrase-final «عَلَيَّ» comes out as "ʿalayk" (Whisper: عليك even when prompted with علي; the word alone and the
            # word mid-sentence are read right — 2026-12-04). Synthesize it running into the next phrase, keep only its part.
            jmp3, jwj = clips / f"{key}_joined.mp3", clips / f"{key}_joined.words.json"
            asyncio.run(tts(text + "، " + JOIN_NEXT[key], voice, rate, jmp3, jwj))
            jw = json.loads(jwj.read_text("utf-8"))
            n_own = len(text.split())
            cut = (jw[n_own - 1]["t"] + jw[n_own - 1]["d"] + jw[n_own]["t"]) / 2      # middle of the pause
            subprocess.run([FF, "-y", "-v", "error", "-i", str(jmp3), "-t", f"{cut:.3f}", "-c:a", "libmp3lame",
                            "-b:a", "192k", str(mp3)], check=True)
            wj.write_text(json.dumps(jw[:n_own], ensure_ascii=False), "utf-8")
            meta.write_text(f"{voice}|{rate}|{text}", "utf-8")
            print(f"{key}: joined clip cut at {cut:.3f}s (next word starts {jw[n_own]['t']:.3f}s)")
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
    
    # duck the ambience under every Arabic recitation (ep 9: a fountain hiss masked the final ك burst of غُفْرَانَكَ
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
