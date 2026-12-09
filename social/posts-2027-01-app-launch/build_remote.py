"""Build the Jan 5 'phone is the remote' Reel from the owner's A005 test video.
python build_remote.py  ->  remote-reel-bn.mp4 (1080x1920, 24 s, Ray Of Light audio)"""
import pathlib, subprocess
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
FF = r"C:\Users\Jobayer Hossain\AppData\Local\Programs\Python\Python313\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe"
SRC = HERE / "remote-src" / "a005-remote-test.f308.webm"
AUDIO = HERE.parent.parent / "animation" / "video" / "aun-care-9x16-night-bn_audio.mp4"  # "Ray Of Light" by IMG (Uppbeat)
L = HERE / "remote-src" / "layers"; L.mkdir(exist_ok=True)

# (source start, duration) — every cut shows the projector reacting to the phone
SEGS = [(57.0, 4.0), (70.5, 4.0), (76.5, 5.0), (82.0, 4.0), (94.5, 3.5), (98.0, 3.5)]
CAPS = ["cap1", "cap2", "cap3", "cap4", "cap5"]          # one per segment; last segment = end card
END_AT = sum(d for _, d in SEGS[:-1])                     # 20.5 s
TOTAL = sum(d for _, d in SEGS)                           # 24.0 s

with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome", headless=True)
    pg = b.new_page(viewport={"width": 1080, "height": 1920})
    for sid in ["bg", "ring", "end"] + CAPS:
        pg.goto((HERE / "remote.html").as_uri() + f"?s={sid}")
        pg.wait_for_load_state("load"); pg.evaluate("document.fonts.ready"); pg.wait_for_timeout(300)
        pg.screenshot(path=str(L / f"{sid}.png"), omit_background=True)
    b.close()

# footage: crop 1840x1440 (keeps the projector screen + the phone), scale into the 1000x783 hole
ins, fc, vlabels = [], [], []
for i, (ss, d) in enumerate(SEGS):
    ins += ["-ss", str(ss), "-t", str(d), "-i", str(SRC)]
    fc.append(f"[{i}:v]crop=1840:1440:440:0,scale=1000:783,fps=30,setpts=PTS-STARTPTS[v{i}]")
    vlabels.append(f"[v{i}]")
n = len(SEGS)
fc.append("".join(vlabels) + f"concat=n={n}:v=1:a=0[foot]")
fc.append(f"color=c=0x050c1a:s=1080x1920:r=30:d={TOTAL}[base]")
fc.append("[base][foot]overlay=40:580[v]")

idx = n
fc.append(f"[v][{idx}:v]overlay=0:0[v]"); ins += ["-loop", "1", "-t", str(TOTAL), "-i", str(L / "bg.png")]; idx += 1
fc.append(f"[v][{idx}:v]overlay=0:0:enable='lt(t,{END_AT})'[v]"); ins += ["-loop", "1", "-t", str(TOTAL), "-i", str(L / "ring.png")]; idx += 1
t = 0.0
for k, cap in enumerate(CAPS):
    d = SEGS[k][1]
    ins += ["-loop", "1", "-t", str(TOTAL), "-i", str(L / f"{cap}.png")]
    fc.append(f"[{idx}:v]format=rgba,fade=in:st={t+0.15}:d=0.35:alpha=1,fade=out:st={t+d-0.3}:d=0.3:alpha=1[c{k}]")
    fc.append(f"[v][c{k}]overlay=0:0:enable='between(t,{t},{t+d})'[v]")
    idx += 1; t += d
ins += ["-loop", "1", "-t", str(TOTAL), "-i", str(L / "end.png")]
fc.append(f"[{idx}:v]format=rgba,fade=in:st={END_AT}:d=0.5:alpha=1[e]")
fc.append(f"[v][e]overlay=0:0:enable='gte(t,{END_AT})',format=yuv420p[vout]")
idx += 1
ins += ["-i", str(AUDIO)]
# every intermediate label must be unique for ffmpeg: rename the [v] chain
out, k = [], 0
for line in fc:
    if line.startswith("[v]") or "[v]" in line:
        src = f"[v{k}x]" if k else "[v]"
        line = line.replace("[v][", f"{src}[", 1) if line.startswith("[v][") else line
        if line.endswith("[v]"):
            k += 1; line = line[:-3] + f"[v{k}x]"
    out.append(line)
filt = ";".join(out).replace("[v0x]", "[v]")
cmd = [FF, "-y", "-loglevel", "error", *ins, "-filter_complex", filt,
       "-map", "[vout]", "-map", f"{idx}:a", "-t", str(TOTAL),
       "-c:v", "libx264", "-preset", "slow", "-b:v", "2900k", "-maxrate", "3500k", "-bufsize", "6000k",
       "-c:a", "aac", "-b:a", "128k", "-movflags", "+faststart", str(HERE / "remote-reel-bn.mp4")]
subprocess.run(cmd, check=True)
print("remote-reel-bn.mp4")
