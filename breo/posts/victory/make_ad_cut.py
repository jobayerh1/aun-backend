"""Day-neutral ad cut of v1-announce.mp4 for the 16-18 Dec Meta ad.

v1 has a scene "আজ রাত ১২টা থেকে" (from midnight tonight) at about 2.8s-5.0s that is only true on 15 Dec.
This drops that scene and joins the rest with a 0.3s video + audio crossfade.
Output: out/v1-ad-16-18.mp4 and out/v1-ad-16-18-cover.jpg (frame with all four offer prices).
Run:  python -I make_ad_cut.py
"""
import os
import subprocess
import imageio_ffmpeg

HERE = os.path.dirname(os.path.abspath(__file__))
SRC = os.path.join(HERE, 'out', 'v1-announce.mp4')
OUT = os.path.join(HERE, 'out', 'v1-ad-16-18.mp4')
COVER = os.path.join(HERE, 'out', 'v1-ad-16-18-cover.jpg')
FF = imageio_ffmpeg.get_ffmpeg_exe()

CUT_A = 2.8   # end of part 1 (title card)
CUT_B = 5.0   # start of part 2 ("১০% ছাড়!" onward)
XF = 0.3      # crossfade length

END1 = round(CUT_A + XF, 3)
flt = (
    "[0:v]split[va][vb];[0:a]asplit[aa][ab];"
    f"[va]trim=end={END1},setpts=PTS-STARTPTS,fps=30[v1];"
    f"[vb]trim=start={CUT_B},setpts=PTS-STARTPTS,fps=30[v2];"
    f"[v1][v2]xfade=transition=fade:duration={XF}:offset={CUT_A}[v];"
    f"[aa]atrim=end={END1},asetpts=PTS-STARTPTS[a1];"
    f"[ab]atrim=start={CUT_B},asetpts=PTS-STARTPTS[a2];"
    f"[a1][a2]acrossfade=d={XF}[a]"
)
subprocess.run([FF, '-y', '-i', SRC, '-filter_complex', flt, '-map', '[v]', '-map', '[a]',
                '-c:v', 'libx264', '-preset', 'slow', '-crf', '19', '-pix_fmt', 'yuv420p', '-r', '30',
                '-c:a', 'aac', '-b:a', '192k', '-movflags', '+faststart', OUT], check=True, capture_output=True)

# All four prices are on screen around 13s in the original = about 10.8s in the cut.
subprocess.run([FF, '-y', '-ss', '10.8', '-i', OUT, '-frames:v', '1', '-q:v', '2', COVER], check=True, capture_output=True)

r = subprocess.run([FF, '-i', OUT], capture_output=True, text=True).stderr
print([l.strip() for l in r.splitlines() if 'Duration' in l or 'Stream' in l])
print(os.path.getsize(OUT), 'bytes')
