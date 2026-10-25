"""Preview the designed catalogue on the REAL Flatsome markup: take a saved copy of a live category page and graft
in what aunstore-core would print (hero, card additions, CSS), rendered on the bench.

usage: python aunstore/tools/shop-preview.py [category-slug]     → aunstore/tools/_live/<slug>-preview.html
"""
import json, pathlib, re, subprocess, sys, urllib.request

ROOT = pathlib.Path(__file__).resolve().parent
LIVE = ROOT / "_live"
LIVE.mkdir(exist_ok=True)
slug = sys.argv[1] if len(sys.argv) > 1 else "projectors"
UA = {"User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130 Safari/537.36"}

src = urllib.request.urlopen(urllib.request.Request(f"https://aunstore.com/product-category/{slug}/", headers=UA), timeout=60).read().decode("utf-8")
bench = pathlib.Path.home() / "wp-local" / "site"
raw = subprocess.run(["php", "-c", "../php.ini", "../wp-cli.phar", "eval-file", "../tests/shop-fragments.php", slug, "--skip-themes"],
                     cwd=bench, capture_output=True, text=True, encoding="utf-8").stdout
frag = json.loads(raw[raw.index("{"):])

html = src
html = html.replace("<body class=\"", "<body class=\"aunx-shop ", 1)
html = html.replace("</head>", '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"><style>' + frag["css"] + "</style></head>", 1)
html = re.sub(r"(</header>)", lambda m: m.group(1) + frag["hero"], html, count=1)


def card(m):
    block = m.group(0)
    t = re.search(r'woocommerce-loop-product__title"><a[^>]*>([^<]*)</a>', block)
    f = frag["cards"].get(t.group(1).replace("&#8211;", "–")) if t else None
    if not f:
        return block
    block = block.replace('<div class="title-wrapper">', '<div class="title-wrapper">' + f["model"], 1)
    block = re.sub(r'(woocommerce-loop-product__title"><a[^>]*>[^<]*</a></p>)', lambda x: x.group(1) + f["facts"], block, count=1)
    if f["stage"]:
        block = re.sub(r'(<a href="[^"]+">)\s*<img[^>]+attachment-woocommerce_thumbnail[^>]*>(?:<img[^>]*back-image[^>]*>)?', lambda x: x.group(1) + f["stage"], block, count=1)
    return block


html = re.sub(r'<div class="product-small col.*?aun-compare--shop.*?</a>\s*</div>\s*</div>', card, html, flags=re.S)
# the bench server needn't be running: point plugin assets at the files on disk
html = re.sub(r"https?://(?:127\.0\.0\.1|localhost):8080/wp-content/plugins/aunstore-core/", (ROOT.parent / "aunstore-core").as_uri() + "/", html)
out = LIVE / f"{slug}-preview.html"
out.write_text(html, encoding="utf-8")
print(out, len(frag["cards"]), "cards rendered")
