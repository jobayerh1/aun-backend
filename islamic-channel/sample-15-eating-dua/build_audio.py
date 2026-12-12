"""Voice track for episode 15 (the eating cycle: Bismillah before, the fallback if forgotten, the hamd after = past sins forgiven):
Bangla narration (bn-BD-PradeepNeural) + the duas in Arabic (ar-SA-HamedNeural) with per-word timings; ambience = quiet
evening room tone (no music), ducked under the Arabic.

Text sources — owner's authenticity policy (memory feedback_dua_master_source), checked 2026-12-10:
  before  Hisnul Muslim 178 (book p.104; fn 224: আবূ দাউদ ৩৭৬৭; তিরমিযী ১৮৫৮; সহীহুত তিরমিযী ২/১৬৭).
          Bangla + pronunciation + meaning = the book, verbatim. Arabic «بِسْمِ اللَّهِ» / «بِسْمِ اللَّهِ فِي أَوَّلِهِ وَآخِرِهِ»
          = book image = hisnmuslim 178 = sunnah.com tirmidhi:1858 (Sahih, Darussalam). Abu Dawud 3767 words it
          «بِسْمِ اللَّهِ أَوَّلَهُ وَآخِرَهُ» -> the book's (Tirmidhi's) wording is used.
  after   Hisnul Muslim 180 (book p.105; fn 226: আবূ দাউদ ৪০২৫; তিরমিযী ৩৪৫৮; ইবন মাজাহ ৩২৮৫; সহীহুত তিরমিযী ৩/১৫৯).
          Arabic = book = hisnmuslim 180 = sunnah.com tirmidhi:3458 (Hasan, Darussalam; at-Tirmidhi: hasan gharib).
          Meaning = the book, verbatim.
  virtue  Tirmidhi 3458 «غُفِرَ لَهُ مَا تَقَدَّمَ مِنْ ذَنْبِهِ», Bangla = ihadis (Hussain al-Madani): "তার আগের সকল অপরাধ
          ক্ষমা করা হয়" — voiced without "সকল" (the Arabic has no "all"). Albani: হাসান. The extra «وَمَا تَأَخَّرَ»
          in Abu Dawud's wording is NOT used (not established).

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

DUA1 = "بِسْمِ اللَّهِ"
DUA2 = "بِسْمِ اللَّهِ فِي أَوَّلِهِ وَآخِرِهِ"
DUA3 = "الْحَمْدُ لِلَّهِ الَّذِي أَطْعَمَنِي هَذَا، وَرَزَقَنِيهِ، مِنْ غَيْرِ حَوْلٍ مِنِّي وَلاَ قُوَّةٍ"

# (key, voice, rate, text, gap after)
SCRIPT = [
    ("hook",    BN, "+5%",  "খাওয়ার পর একটি দোয়া, আর আগের গুনাহ ক্ষমা।", 0.6),
    ("start",   BN, "+5%",  "রাসূলুল্লাহ সাল্লাল্লাহু আলাইহি ওয়াসাল্লাম বলেন, যখন তোমাদের কেউ আহার শুরু করে, তখন সে যেন বলে,", 0.45),
    ("ar1",     AR, "-22%", DUA1, 0.5),
    ("forgot",  BN, "+5%",  "আল্লাহর নামে। আর শুরুতে বলতে ভুলে গেলে যেন বলে,", 0.45),
    ("ar2",     AR, "-22%", DUA2, 0.5),
    ("m2",      BN, "+5%",  "এর শুরু ও শেষ আল্লাহর নামে।", 0.7),
    ("after",   BN, "+5%",  "আর খাওয়া শেষে, রাসূলুল্লাহ সাল্লাল্লাহু আলাইহি ওয়াসাল্লাম বলেছেন, যে লোক আহার করার পর বলল,", 0.45),
    ("ar3",     AR, "-20%", DUA3, 0.6),
    ("m3",      BN, "+5%",  "সকল প্রশংসা আল্লাহর জন্য, যিনি আমাকে এ আহার করালেন এবং এ রিযিক দিলেন, যাতে ছিল না আমার পক্ষ থেকে কোনো উপায়, "
                            "ছিল না কোনো শক্তি-সামর্থ্য।", 0.4),
    ("virtue",  BN, "+3%",  "তার আগের অপরাধ ক্ষমা করা হয়।", 0.7),
    ("outro",   BN, "+5%",  "খাবারের আগে ও পরে পড়ুন, আর প্রিয়জনদের সাথে শেয়ার করুন।", 0.7),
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

    # ambience: brown noise, low-passed, slow gusts -> quiet evening room tone (not music)
    rng = np.random.default_rng(15)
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
