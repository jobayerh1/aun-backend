"""Beat-phase scan of a music cut: python phase.py track.mp3 BPM START [DUR]. Prints onset strength at 16 sub-beat offsets
(full band and <150 Hz); offset 0 = the grid the animation uses. Best should be 0 (or 15/1)."""
import subprocess, sys, numpy as np
FF=r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
SR=22050
p,bpm,ss=sys.argv[1],float(sys.argv[2]),float(sys.argv[3]); dur=float(sys.argv[4]) if len(sys.argv)>4 else 18
raw=subprocess.run([FF,"-hide_banner","-loglevel","error","-ss",str(ss),"-t",str(dur),"-i",p,"-ac","1","-ar",str(SR),"-f","f32le","-"],capture_output=True).stdout
a=np.frombuffer(raw,np.float32).astype(float)
n,hop=1024,128
fr=np.lib.stride_tricks.sliding_window_view(a,n)[::hop]*np.hanning(n)
m=np.abs(np.fft.rfft(fr,axis=1)); f=np.fft.rfftfreq(n,1/SR); fps=SR/hop
P=60/bpm
for lab,mm in (("full",m),("low",m[:,f<150])):
    e=np.log1p(10*mm).sum(1); fl=np.maximum(0,np.diff(e,prepend=e[0]))
    sc=[]
    for k in range(16):
        ts=np.arange(k*P/16+0.02,dur-0.3,P)
        sc.append(np.mean([fl[max(0,int(t*fps)-2):int(t*fps)+3].max() for t in ts]))
    print(lab,[round(x) for x in sc],"best",int(np.argmax(sc)))
