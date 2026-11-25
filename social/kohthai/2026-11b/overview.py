"""One overview sheet of the 16–30 Nov batch: a frame from each reel + each still, labelled with date and format."""
import pathlib, subprocess
from PIL import Image, ImageDraw, ImageFont

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
POSTS = [("Mon 16 Nov · PHOTO", "out/p16.jpg", None), ("Wed 18 Nov · MOTION", "out/m18-reel-luxtote.mp4", 1.8),
         ("Fri 20 Nov · VIDEO", "out/v20-reel-pillow.mp4", 12.0), ("Sun 22 Nov · CAROUSEL", "out/g1.jpg", None),
         ("Tue 24 Nov · MOTION", "out/m24-reel-sizetool.mp4", 12.6), ("Thu 26 Nov · VIDEO", None, None),
         ("Sat 28 Nov · PHOTO", "out/p28.jpg", None), ("Mon 30 Nov · MOTION", "out/m30-reel-pu.mp4", 9.5)]
TW, TH = 330, 520
font = ImageFont.truetype(r"C:\Windows\Fonts\segoeuib.ttf", 20)
small = ImageFont.truetype(r"C:\Windows\Fonts\segoeui.ttf", 18)
sheet = Image.new("RGB", (4 * (TW + 20) + 20, 2 * (TH + 60) + 20), (250, 246, 240))
d = ImageDraw.Draw(sheet)
for i, (label, src, at) in enumerate(POSTS):
    x, y = 20 + (i % 4) * (TW + 20), 20 + (i // 4) * (TH + 60)
    d.text((x, y), label, fill=(74, 47, 23), font=font)
    box = Image.new("RGB", (TW, TH), (239, 230, 218))
    if src and at is not None:
        tmp = HERE / f"_ov{i}.png"
        subprocess.run([FF, "-hide_banner", "-loglevel", "error", "-y", "-ss", str(at), "-i", str(HERE / src), "-frames:v", "1", str(tmp)], check=True)
        im = Image.open(tmp).convert("RGB")
        tmp.unlink()
    elif src:
        im = Image.open(HERE / src).convert("RGB")
    else:
        im = None
    if im:
        im.thumbnail((TW, TH))
        box.paste(im, ((TW - im.width) // 2, (TH - im.height) // 2))
    else:
        bd = ImageDraw.Draw(box)
        bd.text((40, TH // 2 - 40), "Woven video\nneeds the YouTube clip\n(GDLyo37Umg0)", fill=(101, 67, 33), font=font, spacing=8)
    sheet.paste(box, (x, y + 34))
    if src and src.endswith(".mp4"):
        d.text((x + 8, y + 34 + TH - 28), "REEL", fill=(255, 255, 255), font=small)
sheet.save(HERE / "batch4-overview.jpg", quality=86)
print(sheet.size)
