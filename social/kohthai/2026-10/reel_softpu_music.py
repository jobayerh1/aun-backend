"""Soundtrack for reel-softpu.html (15 s, 120 BPM half-time, warm/festive, no voice).
Instruments come from social/aun-5pct-oct/music.py.  usage: python reel_softpu_music.py -> reel-softpu.wav (-14 LUFS)
"""
import pathlib, subprocess
import numpy as np

HERE = pathlib.Path(__file__).resolve().parent
src = (HERE.parents[1] / "aun-5pct-oct" / "music.py").read_text(encoding="utf-8")
exec(src[: src.index("# ---------------------------------------------------------------- arrangement")])   # helpers + instruments

DUR = 15.0
N = int(SR * DUR)
BEAT = 0.5
# cues — same numbers as reel-softpu.html
HOOK, COLOURS, INSIDE, TWOWAYS, END = 0.35, [3.2, 4.2, 5.2], 6.5, 9.0, 11.5
CH = [[60, 64, 67, 71], [57, 60, 64, 67], [53, 57, 60, 64], [55, 59, 62, 67]]     # Cmaj7 Am7 Fmaj7 G
RT = [36, 45, 41, 43]

drums, music, fx, plucks = (np.zeros((2, N)) for _ in range(4))
for b in range(8):
    t0 = b * 4 * BEAT
    ch, rt = (CH[b % 4], RT[b % 4]) if b < 6 else (CH[0], RT[0])
    d = min(4 * BEAT + 0.5, DUR - t0)
    place(music, pad(ch, d, level=0.5 if b == 0 else 0.65, bright=0.55), t0)
    if b == 0 or t0 >= END + 1.5:
        continue
    for beat in range(4):
        t = t0 + beat * BEAT
        if beat in (0, 2):
            place(drums, kick(0.7), t)
            place(music, bass(rt + 12 * (rt < 40), BEAT * 1.6), t)
        if beat == 2:
            place(drums, clap(), t, gain=0.45)
        place(drums, hat(), t + BEAT / 2, gain=0.22, pan=0.3)
# hook: soft impact + bell arpeggio under "উৎসবের রঙ লাল"
place(fx, impact(0.5), HOOK)
for i, m in enumerate([72, 76, 79, 84]):
    place(plucks, bell(m, 1.6, 0.45), HOOK + 0.15 + i * 0.25, pan=-0.4 + 0.27 * i)
# colour swaps: a whoosh + a pluck per colour
for i, t in enumerate(COLOURS):
    place(fx, whoosh(0.45, 0.5), t - 0.25, gain=0.35)
    place(plucks, pluck([79, 83, 86][i], 0.45, 0.8), t + 0.1, pan=-0.3 + 0.3 * i)
# inside / two ways: gentle transitions
for t in (INSIDE, TWOWAYS):
    place(fx, whoosh(), t - 0.33, gain=0.4)
    place(plucks, bell(84, 1.8, 0.35), t + 0.35)
# end card: riser, resolve on C
place(fx, riser(1.2, 500, 6000), END - 1.2, gain=0.35)
place(fx, impact(0.6), END)
place(drums, crash(2.2), END, gain=0.5)
for i, m in enumerate([72, 76, 79, 84, 88]):
    place(plucks, bell(m, 2.2, 0.35), END + 1.1 + i * 0.14, pan=-0.45 + 0.22 * i)

dly = int(0.375 * SR)
echo = np.zeros_like(plucks)
for k in range(1, 4):
    sh = np.roll(plucks, dly * k, axis=1) * (0.33 ** k)
    sh[:, : dly * k] = 0
    echo[k % 2] += sh[k % 2]
plucks = plucks + echo
wet = reverb(music * 0.6 + plucks + fx * 0.8 + drums * 0.15)
mix = drums * 0.5 + music * 0.85 + plucks * 0.65 + fx * 0.6 + wet * 0.75
mix = fft_filter(mix, lo=30)
mix *= np.clip((DUR - np.arange(N) / SR) / 1.2, 0, 1)
mix /= np.abs(mix).max() * 1.12

raw = HERE / "_reel-raw.wav"
subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-f", "f32le", "-ar", str(SR), "-ac", "2", "-i", "-", str(raw)],
               input=mix.astype(np.float32).T.copy().tobytes(), check=True)
subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-i", str(raw), "-af", "loudnorm=I=-14:TP=-1.2:LRA=9,aresample=48000",
                "-c:a", "pcm_s16le", str(HERE / "reel-softpu.wav")], check=True)
raw.unlink()
print("ok")
