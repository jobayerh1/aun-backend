"""Tempo + beat grid + energy map for a music file.  usage: python beats.py file.mp3 [more...]"""
import subprocess, sys, json
import numpy as np

FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
SR = 22050


def load(p):
    raw = subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-i", p, "-ac", "1", "-ar", str(SR), "-f", "f32le", "-"],
                         capture_output=True, check=True).stdout
    return np.frombuffer(raw, np.float32).astype(np.float64)


def analyse(p):
    a = load(p)
    n, hop = 1024, 256
    win = np.hanning(n)
    frames = np.lib.stride_tricks.sliding_window_view(a, n)[::hop] * win
    mag = np.abs(np.fft.rfft(frames, axis=1))
    logm = np.log1p(10 * mag)
    flux = np.maximum(0, np.diff(logm, axis=0)).sum(1)
    flux = np.concatenate([[0], flux])
    flux -= np.convolve(flux, np.ones(16) / 16, "same")
    flux = np.maximum(flux, 0)
    fps = SR / hop
    # tempo: autocorrelation of the onset envelope, 70–180 BPM
    ac = np.correlate(flux, flux, "full")[len(flux) - 1:]
    lags = np.arange(len(ac)) / fps
    bpms = 60 / lags[1:]
    ok = (bpms > 70) & (bpms < 180)
    lag = np.argmax(np.where(ok, ac[1:], 0)) + 1
    bpm = 60 * fps / lag
    # refine around the peak with parabolic interpolation
    y0, y1, y2 = ac[lag - 1], ac[lag], ac[lag + 1]
    lagf = lag + 0.5 * (y0 - y2) / (y0 - 2 * y1 + y2 + 1e-12)
    period = lagf / fps
    bpm = 60 / period
    # beat phase: comb-filter the envelope
    best, phase = -1, 0
    for ph in np.linspace(0, period, 60, endpoint=False):
        idx = (np.arange(ph, len(flux) / fps, period) * fps).astype(int)
        idx = idx[idx < len(flux)]
        sc = flux[idx].sum()
        if sc > best:
            best, phase = sc, ph
    # energy per 2 s
    sec = 2.0
    blk = int(sec * SR)
    rms = [20 * np.log10(np.sqrt(np.mean(a[i:i + blk] ** 2)) + 1e-9) for i in range(0, len(a) - blk, blk)]
    return dict(file=p, dur=len(a) / SR, bpm=round(bpm, 2), period=round(period, 4), phase=round(phase, 3),
                rms2s=[round(x, 1) for x in rms])


for f in sys.argv[1:]:
    r = analyse(f)
    print(f"{r['file']}: dur {r['dur']:.1f}s  bpm {r['bpm']}  beat0 {r['phase']}s")
    print("   energy/2s:", " ".join(f"{x:.0f}" for x in r["rms2s"][:60]))
