"""Find bar downbeats: python bars.py track.mp3 BPM BEAT0 [from_s] [to_s]
Prints which of the 4 beat positions carries the strongest low-frequency onsets (kick = beat 1),
then candidate start times (downbeats) with the onset strength of the following 8 bars."""
import subprocess, sys
import numpy as np

FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
SR = 22050
path, bpm, b0 = sys.argv[1], float(sys.argv[2]), float(sys.argv[3])
lo, hi = (float(sys.argv[4]), float(sys.argv[5])) if len(sys.argv) > 5 else (0, 1e9)
raw = subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-i", path, "-ac", "1", "-ar", str(SR), "-f", "f32le", "-"],
                     capture_output=True, check=True).stdout
a = np.frombuffer(raw, np.float32).astype(np.float64)
n, hop = 2048, 256
fr = np.lib.stride_tricks.sliding_window_view(a, n)[::hop] * np.hanning(n)
mag = np.abs(np.fft.rfft(fr, axis=1))
freqs = np.fft.rfftfreq(n, 1 / SR)
low = np.log1p(10 * mag[:, freqs < 180]).sum(1)
full = np.log1p(10 * mag).sum(1)
def flux(x):
    f = np.maximum(0, np.diff(x, prepend=x[0])); return f
fl, ff = flux(low), flux(full)
fps = SR / hop
P = 60 / bpm
beats = np.arange(b0, len(a) / SR - P, P)
def at(env, t):
    i = int(t * fps); return env[max(0, i - 2): i + 3].max()
lowb = np.array([at(fl, t) for t in beats]); fullb = np.array([at(ff, t) for t in beats])
for k in range(4):
    print(f"beat pos {k}: low {lowb[k::4].mean():8.2f}  full {fullb[k::4].mean():8.2f}")
k = int(np.argmax([lowb[j::4].mean() + 0.3 * fullb[j::4].mean() for j in range(4)]))
print("downbeat position =", k)
down = beats[k::4]
print("candidate downbeats (time: strength of next 8 bars):")
for t in down:
    if lo <= t <= hi:
        seg = fullb[(beats >= t) & (beats < t + 32 * P)]
        print(f"  {t:7.3f}s  {seg.mean():7.1f}")
