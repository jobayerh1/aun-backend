"""Ken Burns clip from a still photo, smooth (sub-pixel via PIL affine), all-intra so the page can seek any frame.
  python mkzoom.py SRC OUT.mp4 WxH DUR  z0 z1  fx0 fy0  fx1 fy1
z = zoom (1 = the largest WxH-shaped crop that fits the photo), fx/fy = crop centre as a fraction of the photo.
"""
import subprocess, sys
from PIL import Image

FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
src, out, size, dur = sys.argv[1], sys.argv[2], sys.argv[3], float(sys.argv[4])
z0, z1, fx0, fy0, fx1, fy1 = map(float, sys.argv[5:11])
W, H = map(int, size.split("x"))
im = Image.open(src).convert("RGB")
# pre-shrink huge camera originals so each frame is cheap but still sharp at 1.5x zoom
if im.width > 3 * W:
    k = 3 * W / im.width
    im = im.resize((round(im.width * k), round(im.height * k)), Image.LANCZOS)
iw, ih = im.size
base = min(iw / W, ih / H)          # photo pixels per output pixel at zoom 1
n = round(dur * 30)
ease = lambda k: k * k * (3 - 2 * k)
p = subprocess.Popen([FF, "-y", "-loglevel", "error", "-f", "rawvideo", "-pix_fmt", "rgb24", "-s", f"{W}x{H}", "-r", "30", "-i", "-",
                      "-c:v", "libx264", "-g", "1", "-crf", "15", "-preset", "medium", "-pix_fmt", "yuv420p", "-movflags", "+faststart", out],
                     stdin=subprocess.PIPE)
for i in range(n):
    k = ease(i / max(1, n - 1))
    z = z0 + (z1 - z0) * k
    s = base / z                     # photo pixels per output pixel
    cw, ch = W * s, H * s
    cx = min(max((fx0 + (fx1 - fx0) * k) * iw, cw / 2), iw - cw / 2)
    cy = min(max((fy0 + (fy1 - fy0) * k) * ih, ch / 2), ih - ch / 2)
    fr = im.transform((W, H), Image.AFFINE, (s, 0, cx - cw / 2, 0, s, cy - ch / 2), resample=Image.BICUBIC)
    p.stdin.write(fr.tobytes())
p.stdin.close(); p.wait()
print(out, n, "frames")
