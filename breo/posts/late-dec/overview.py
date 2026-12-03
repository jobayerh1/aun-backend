"""Overview sheet of the late-December batch: one tile per post (Reels = 3 frames, carousel = 5 slides)."""
import subprocess, pathlib
from PIL import Image, ImageDraw, ImageFont

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
OUT, TMP = HERE / "out", HERE / "_probe"
font = ImageFont.truetype(r"C:\Windows\Fonts\segoeuib.ttf", 30)
small = ImageFont.truetype(r"C:\Windows\Fonts\segoeui.ttf", 24)


def frame(mp4, t):
    f = TMP / f"ov_{mp4}_{t}.png"
    subprocess.run([FF, "-y", "-loglevel", "error", "-ss", str(t), "-i", str(OUT / f"{mp4}.mp4"), "-frames:v", "1", str(f)], check=True)
    return Image.open(f).convert("RGB")


ROWS = [("Sun 20 Dec · 9 PM · VIDEO · N6 mini year-ending", [frame("r20-yearending", t) for t in (0, 4.5, 13)]),
        ("Tue 22 Dec · 9 PM · PHOTO · P2 after the jam", [Image.open(OUT / "p22.png").convert("RGB")]),
        ("Thu 24 Dec · 9 PM · MOTION · See KE packing list", [frame("r24-packing", t) for t in (0, 6, 9, 13)]),
        ("Sat 26 Dec · 9 PM · VIDEO · No.7 badminton", [frame("r26-badminton", t) for t in (0.6, 4.5, 13)]),
        ("Mon 28 Dec · 9 PM · CAROUSEL · N6 mini vs P2", [Image.open(OUT / f"c{k}.png").convert("RGB") for k in range(1, 6)]),
        ("Thu 31 Dec · 12 PM · MOTION · 2026 in hours", [frame("r31-yearcount", t) for t in (0, 13, 18, 24)])]
TH = 400
sheet = Image.new("RGB", (1900, len(ROWS) * (TH + 70) + 20), "#f4ede4")
d = ImageDraw.Draw(sheet)
y = 15
for label, ims in ROWS:
    d.text((20, y), label, fill="#2e241c", font=font)
    x = 20
    for im in ims:
        w = round(im.width * TH / im.height)
        sheet.paste(im.resize((w, TH), Image.LANCZOS), (x, y + 48)); x += w + 14
    y += TH + 70
sheet.save(OUT / "late-dec-overview.jpg", quality=86)
print(OUT / "late-dec-overview.jpg", sheet.size)
