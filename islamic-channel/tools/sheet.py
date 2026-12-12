import sys, pathlib
from PIL import Image
d = pathlib.Path(sys.argv[1]) / "_stills"
fs = sorted(d.glob("t_*.png"), key=lambda p: float(p.stem[2:]))
ims = [Image.open(f).resize((360, 640)) for f in fs]
cols = 5; rows = (len(ims) + cols - 1) // cols
sh = Image.new("RGB", (360 * cols, 640 * rows))
for i, im in enumerate(ims): sh.paste(im, ((i % cols) * 360, (i // cols) * 640))
sh.save(d / "sheet.png"); print([f.stem for f in fs])
