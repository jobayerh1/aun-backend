"""Soundtrack for reel-a005.html (22 s, 120 BPM, no voice), using the instruments from aun-5pct-oct/music.py.
usage: python reel_music.py  -> reel-a005.wav (-14 LUFS)
"""
import pathlib, subprocess
import numpy as np

HERE = pathlib.Path(__file__).resolve().parent
src = (HERE.parent / "aun-5pct-oct" / "music.py").read_text(encoding="utf-8")
exec(src[: src.index("# ---------------------------------------------------------------- arrangement")])   # helpers + instruments

DUR = 22.0
N = int(SR * DUR)
BEAT = 0.5
# cues — same numbers as T in reel-a005.html
HOOK_POP, DEMO, BEAM, GROW0, GROW1, HIT100 = 0.35, 2.3, 3.0, 3.3, 7.8, 6.45
CHART, ROWS, REAL, PROD, PRICE, CHIPS, CTA, FINAL = 9.0, [9.5, 10.0, 10.5, 11.0], 13.0, 15.5, 16.0, [16.6, 16.95, 17.3, 17.65], 19.0, 20.0
CH = [[53, 57, 60, 65], [55, 59, 62, 67], [57, 60, 64, 69], [48, 55, 60, 64]]     # F G Am C
RT = [41, 43, 45, 36]

drums, music, fx, plucks = (np.zeros((2, N)) for _ in range(4))
quiet = lambda t: REAL <= t < PROD          # drums drop out under the real photo

for b in range(11):
    t0 = b * 4 * BEAT
    ch, rt = CH[b % 4], RT[b % 4]
    if b == 10:
        ch, rt = CH[3], RT[3]
    d = (4 * BEAT + 0.5) if b < 10 else DUR - t0
    place(music, pad(ch, d, level=0.55 if b == 0 or quiet(t0) else 0.75, bright=0.6 if b == 0 else 1.0), t0)
    if b == 0 or t0 >= FINAL:
        continue
    for beat in range(4):
        t = t0 + beat * BEAT
        if quiet(t):
            continue
        place(drums, kick(), t)
        if beat in (1, 3):
            place(drums, clap(), t, gain=0.75)
        place(drums, hat(open_=True), t + BEAT / 2, gain=0.45, pan=0.25)
        place(drums, hat(), t + BEAT / 4, gain=0.25, pan=-0.25)
        place(drums, hat(), t + 3 * BEAT / 4, gain=0.25, pan=-0.25)
        place(music, bass(rt + 12 * (rt < 40), BEAT / 2 * 0.9), t + BEAT / 2)

# hook: build under the words, punch on "১০০ ইঞ্চি", the shake gets a second hit
for i in range(4):
    place(drums, fft_filter(kick(0.55), hi=400), i * BEAT)
place(fx, impact(1.0), HOOK_POP)
place(drums, crash(), HOOK_POP, gain=0.6)
place(fx, impact(0.4), 0.7)
place(fx, riser(1.5, 400, 6000), DEMO - 1.5, gain=0.4)
place(fx, whoosh(), DEMO - 0.33, gain=0.55)
place(drums, crash(), 2.0, gain=0.5)
place(fx, zap(), BEAM, gain=0.8)
# screen growing: rising plucks on 16ths, a bell when it reaches 100"
scale = [65, 67, 69, 72, 74, 76, 77, 79, 81, 84, 86, 88, 89, 91, 93, 96]
for i in range(16):
    t = GROW0 + i * (GROW1 - GROW0) / 16
    place(plucks, pluck(scale[i], 0.3, 0.55), t, pan=-0.5 + i / 15)
place(plucks, bell(93, 1.6, 0.8), HIT100)
place(plucks, bell(100, 1.4, 0.4), HIT100 + 0.1)
# chart
place(fx, whoosh(), CHART - 0.33, gain=0.55)
place(drums, crash(), CHART, gain=0.55)
for i, t in enumerate(ROWS):
    place(plucks, bell([84, 88, 91, 96][i], 1.0, 0.55 if i != 2 else 0.85), t, pan=-0.3 + 0.2 * i)
# real photo: calm, then a riser into the product
place(fx, whoosh(), REAL - 0.33, gain=0.45)
place(plucks, bell(88, 2.4, 0.35), REAL + 0.2)
place(fx, riser(1.4, 500, 7000), PROD - 1.4, gain=0.5)
place(fx, impact(0.9), PROD)
place(drums, crash(), PROD, gain=0.7)
place(plucks, bell(96, 1.5, 0.8), PRICE)
place(plucks, bell(100, 1.5, 0.45), PRICE + 0.1)
for i, t in enumerate(CHIPS):
    place(plucks, pluck([81, 84, 88, 91][i], 0.4, 0.8), t, pan=-0.45 + 0.3 * i)
# call to action + resolve
place(fx, whoosh(), CTA - 0.33, gain=0.5)
place(fx, impact(0.7), CTA)
place(drums, kick(1.1), FINAL)
place(drums, crash(2.0), FINAL, gain=0.85)
for i, m in enumerate([84, 88, 91, 96]):
    place(plucks, bell(m, 2.0, 0.35), FINAL + 0.4 + i * 0.12, pan=-0.45 + 0.3 * i)

dly = int(0.375 * SR)
echo = np.zeros_like(plucks)
for k in range(1, 4):
    sh = np.roll(plucks, dly * k, axis=1) * (0.33 ** k)
    sh[:, : dly * k] = 0
    echo[k % 2] += sh[k % 2]
plucks = plucks + echo
wet = reverb(music * 0.6 + plucks + fx * 0.8 + drums * 0.15)
mix = drums * 0.62 + music * 0.85 + plucks * 0.6 + fx * 0.75 + wet * 0.7
mix = fft_filter(mix, lo=30)
mix *= np.clip((DUR - np.arange(N) / SR) / 1.2, 0, 1)
mix /= np.abs(mix).max() * 1.12

raw = HERE / "_reel-raw.wav"
subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-f", "f32le", "-ar", str(SR), "-ac", "2", "-i", "-", str(raw)],
               input=mix.astype(np.float32).T.copy().tobytes(), check=True)
subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-i", str(raw), "-af", "loudnorm=I=-14:TP=-1.2:LRA=9,aresample=48000",
                "-c:a", "pcm_s16le", str(HERE / "reel-a005.wav")], check=True)
raw.unlink()
print("ok")
