"""Parameterised soundtrack for Kohthai Reels (warm pads + soft beat, transitions on every cut, resolve on the end card).
usage: python edit_music.py out.wav DURATION PROG "cut1,cut2,..." END
PROG: A (Cmaj7 Am7 Fmaj7 G) · B (Fmaj7 G Em7 Am) · C (Dm9 Bbmaj7 F C) · D (Am F C G)
Instruments come from social/aun-5pct-oct/music.py.
"""
import pathlib, subprocess, sys
import numpy as np

HERE = pathlib.Path(__file__).resolve().parent
src = (HERE.parents[1] / "aun-5pct-oct" / "music.py").read_text(encoding="utf-8")
exec(src[: src.index("# ---------------------------------------------------------------- arrangement")])

OUT, DUR, PROG = sys.argv[1], float(sys.argv[2]), sys.argv[3]
CUTS = [float(x) for x in sys.argv[4].split(",") if x]
END = float(sys.argv[5])
N = int(SR * DUR)
BEAT = 0.5
PROGS = {
    "A": ([[60, 64, 67, 71], [57, 60, 64, 67], [53, 57, 60, 64], [55, 59, 62, 67]], [36, 45, 41, 43]),
    "B": ([[53, 57, 60, 64], [55, 59, 62, 67], [52, 55, 59, 62], [57, 60, 64, 69]], [41, 43, 40, 45]),
    "C": ([[50, 53, 57, 64], [46, 50, 53, 57], [53, 57, 60, 65], [48, 52, 55, 60]], [38, 46, 41, 36]),
    "D": ([[57, 60, 64, 69], [53, 57, 60, 65], [48, 52, 55, 60], [55, 59, 62, 67]], [45, 41, 36, 43]),
}
CH, RT = PROGS[PROG]
TOP = [m + 12 for m in CH[0]]

drums, music, fx, plucks = (np.zeros((2, N)) for _ in range(4))
bars = int(np.ceil(DUR / (4 * BEAT)))
for b in range(bars):
    t0 = b * 4 * BEAT
    if t0 >= DUR:
        break
    ch, rt = CH[b % 4], RT[b % 4]
    if t0 >= END:
        ch, rt = CH[0], RT[0]
    d = min(4 * BEAT + 0.5, DUR - t0)
    place(music, pad(ch, d, level=0.5 if b == 0 else 0.65, bright=0.55), t0)
    if b == 0 or t0 >= END + 1.0:
        continue
    for beat in range(4):
        t = t0 + beat * BEAT
        if t >= DUR - 0.3:
            break
        if beat in (0, 2):
            place(drums, kick(0.7), t)
            place(music, bass(rt + 12 * (rt < 40), BEAT * 1.6), t)
        if beat == 2:
            place(drums, clap(), t, gain=0.45)
        place(drums, hat(), t + BEAT / 2, gain=0.22, pan=0.3)
# opening shimmer
place(fx, impact(0.45), 0.25)
for i, m in enumerate(TOP):
    place(plucks, bell(m, 1.6, 0.42), 0.4 + i * 0.25, pan=-0.4 + 0.27 * i)
# a whoosh + pluck on every cut
for i, t in enumerate(CUTS):
    place(fx, whoosh(0.45, 0.5), t - 0.25, gain=0.35)
    place(plucks, pluck(TOP[i % 4] + 12 * (i % 2), 0.45, 0.75), t + 0.05, pan=-0.3 + 0.2 * (i % 4))
# end card: riser into a resolving bell arpeggio
place(fx, riser(1.2, 500, 6000), max(0, END - 1.2), gain=0.35)
place(fx, impact(0.6), END)
place(drums, crash(2.2), END, gain=0.5)
for i, m in enumerate(TOP + [TOP[0] + 12]):
    place(plucks, bell(m, 2.0, 0.35), END + 0.5 + i * 0.14, pan=-0.45 + 0.22 * i)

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
raw = HERE / "_raw.wav"
subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-f", "f32le", "-ar", str(SR), "-ac", "2", "-i", "-", str(raw)],
               input=mix.astype(np.float32).T.copy().tobytes(), check=True)
subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-i", str(raw), "-af", "loudnorm=I=-14:TP=-1.2:LRA=9,aresample=48000",
                "-c:a", "pcm_s16le", str(HERE / OUT)], check=True)
raw.unlink()
print("ok", OUT)
