"""Soundtrack for reel-a005.html (22 s, 120 BPM, no voice), using the instruments from aun-5pct-oct/music.py.
usage: python reel_music.py  -> reel-a005.wav (-14 LUFS)
"""
import pathlib, subprocess
import numpy as np

HERE = pathlib.Path(__file__).resolve().parent
src = (HERE.parent / "aun-5pct-oct" / "music.py").read_text(encoding="utf-8")
exec(src[: src.index("# ---------------------------------------------------------------- arrangement")])   # helpers + instruments

DUR = 16.0
N = int(SR * DUR)
BEAT = 0.5


CH = [[53, 57, 60, 65], [55, 59, 62, 67], [57, 60, 64, 69], [48, 55, 60, 64]]     # F G Am C
RT = [41, 43, 45, 36]
H2, CMP, BEAM, G0, G1, TILES0, BIG, PROD, P1, P2, CTA, FINAL = .45, 2.3, 3.0, 3.2, 5.2, 5.6, 8.75, 9.5, 10.1, 10.6, 13.0, 14.0
drums, music, fx, plucks = (np.zeros((2, N)) for _ in range(4))
for b in range(8):
    t0 = b * 4 * BEAT
    ch, rt = (CH[3], RT[3]) if b == 7 else (CH[b % 4], RT[b % 4])
    place(music, pad(ch, (4 * BEAT + .5) if b < 7 else DUR - t0, level=.55 if b == 0 else .75, bright=.6 if b == 0 else 1.0), t0)
    if b == 0 or t0 >= FINAL:
        continue
    for beat in range(4):
        t = t0 + beat * BEAT
        place(drums, kick(), t)
        if beat in (1, 3): place(drums, clap(), t, gain=.75)
        place(drums, hat(open_=True), t + BEAT / 2, gain=.45, pan=.25)
        place(drums, hat(), t + BEAT / 4, gain=.25, pan=-.25); place(drums, hat(), t + 3 * BEAT / 4, gain=.25, pan=-.25)
        place(music, bass(rt + 12 * (rt < 40), BEAT / 2 * .9), t + BEAT / 2)
for i in range(4): place(drums, fft_filter(kick(.55), hi=400), i * BEAT)
place(fx, impact(1.0), H2); place(drums, crash(), H2, gain=.6)
place(fx, riser(1.5, 400, 6000), CMP - 1.5, gain=.4); place(fx, whoosh(), CMP - .33, gain=.55); place(drums, crash(), 2.0, gain=.5)
place(fx, zap(), BEAM, gain=.8)
sc = [65, 67, 69, 72, 74, 76, 77, 79, 81, 84, 86, 88]
for i in range(12): place(plucks, pluck(sc[i], .3, .55), G0 + i * (G1 - G0) / 12, pan=-.5 + i / 11)
place(plucks, bell(93, 1.4, .7), G1)
for i in range(9): place(plucks, pluck([81, 84, 86, 88, 91, 93, 96, 98, 100][i], .45, .85), TILES0 + i * .35, pan=-.6 + .15 * i)
place(fx, impact(.8), BIG); place(drums, crash(), BIG, gain=.6); place(plucks, bell(100, 1.6, .6), BIG)
place(fx, whoosh(), PROD - .33, gain=.55); place(fx, impact(.7), PROD)
place(plucks, bell(91, 1.2, .55), P1); place(plucks, bell(96, 1.5, .8), P2); place(plucks, bell(100, 1.5, .45), P2 + .1)
place(fx, whoosh(), CTA - .33, gain=.5); place(fx, impact(.7), CTA)
place(drums, kick(1.1), FINAL); place(drums, crash(2.0), FINAL, gain=.85)
for i, m in enumerate([84, 88, 91, 96]): place(plucks, bell(m, 2.0, .35), FINAL + .4 + i * .12, pan=-.45 + .3 * i)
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

raw = HERE / "_reel2-raw.wav"
subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-f", "f32le", "-ar", str(SR), "-ac", "2", "-i", "-", str(raw)],
               input=mix.astype(np.float32).T.copy().tobytes(), check=True)
subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-i", str(raw), "-af", "loudnorm=I=-14:TP=-1.2:LRA=9,aresample=48000",
                "-c:a", "pcm_s16le", str(HERE / "reel-tv-vs.wav")], check=True)
raw.unlink()
print("ok")
