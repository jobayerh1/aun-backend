"""Check that cut times land on music onsets: python synccheck.py audio.wav BPM t1 t2 ...
For each cut: nearest strong onset and offset in ms. Also the beat-grid score vs a half-beat-shifted grid."""
import subprocess, sys
import numpy as np

FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
SR = 22050
path, bpm = sys.argv[1], float(sys.argv[2])
cuts = [float(x) for x in sys.argv[3:]]
raw = subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-i", path, "-ac", "1", "-ar", str(SR), "-f", "f32le", "-"],
                     capture_output=True, check=True).stdout
a = np.frombuffer(raw, np.float32).astype(np.float64)
n, hop = 1024, 128
fr = np.lib.stride_tricks.sliding_window_view(a, n)[::hop] * np.hanning(n)
env = np.log1p(10 * np.abs(np.fft.rfft(fr, axis=1))).sum(1)
fl = np.maximum(0, np.diff(env, prepend=env[0]))
fps = SR / hop
thr = np.percentile(fl, 92)
peaks = [i for i in range(2, len(fl) - 2) if fl[i] > thr and fl[i] == fl[i - 2:i + 3].max()]
pt = np.array(peaks) / fps
for c in cuts:
    d = pt - c
    j = np.argmin(np.abs(d))
    print(f"cut {c:6.3f}s  nearest onset {pt[j]:6.3f}s  offset {d[j] * 1000:+5.0f} ms")
P = 60 / bpm
def score(off):
    ts = np.arange(off, len(a) / SR - 0.1, P)
    return np.mean([fl[max(0, int(t * fps) - 3): int(t * fps) + 4].max() for t in ts])
print(f"grid score on-beat {score(0):.1f} vs half-beat shifted {score(P / 2):.1f}")
