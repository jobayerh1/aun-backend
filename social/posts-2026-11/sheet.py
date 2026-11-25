"""Contact sheet of the teardown: python sheet.py <start_s> <dur_s> <every_s> <cols> <out.jpg>"""
import subprocess, sys, shutil
from pathlib import Path
from tools import FF, SRC

HERE = Path(__file__).parent
font = HERE / "_sheets" / "arial.ttf"
font.parent.mkdir(exist_ok=True)
if not font.exists():
    shutil.copy(r"C:\Windows\Fonts\arial.ttf", font)

s, d, every, cols, out = float(sys.argv[1]), float(sys.argv[2]), float(sys.argv[3]), int(sys.argv[4]), sys.argv[5]
n = int(d // every)
rows = -(-n // cols)
vf = (f"fps=1/{every},scale=320:-1,"
      f"drawtext=fontfile=_sheets/arial.ttf:text='%{{pts\\:hms\\:{s}}}':x=5:y=5:fontsize=22:fontcolor=yellow:box=1:boxcolor=black,"
      f"tile={cols}x{rows}")
subprocess.run([FF, "-loglevel", "error", "-y", "-ss", str(s), "-i", SRC, "-t", str(d), "-vf", vf, "-frames:v", "1", out],
               check=True, cwd=HERE)
print(out)
