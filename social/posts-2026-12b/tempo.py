"""Brute-force tempo + phase: python tempo.py track.mp3 START DUR BPM_LO BPM_HI -> best (bpm, phase) by onset strength on the grid."""
import subprocess, sys, numpy as np
FF=r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
SR=22050
p,ss,dur,lo,hi=sys.argv[1],float(sys.argv[2]),float(sys.argv[3]),float(sys.argv[4]),float(sys.argv[5])
raw=subprocess.run([FF,"-hide_banner","-loglevel","error","-ss",str(ss),"-t",str(dur),"-i",p,"-ac","1","-ar",str(SR),"-f","f32le","-"],capture_output=True).stdout
a=np.frombuffer(raw,np.float32).astype(float)
n,hop=1024,128
fr=np.lib.stride_tricks.sliding_window_view(a,n)[::hop]*np.hanning(n)
e=np.log1p(10*np.abs(np.fft.rfft(fr,axis=1))).sum(1); fl=np.maximum(0,np.diff(e,prepend=e[0])); fps=SR/hop
best=[]
for bpm in np.arange(lo,hi,0.05):
    P=60/bpm
    for ph in np.arange(0,P,0.01):
        idx=(np.arange(ph,dur-0.2,P)*fps).astype(int)
        sc=np.mean([fl[max(0,i-1):i+2].max() for i in idx])
        best.append((sc,bpm,ph))
best.sort(reverse=True)
for sc,bpm,ph in best[:5]: print(f"bpm {bpm:.2f} phase {ph:.3f}s score {sc:.1f}")
