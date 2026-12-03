"""Find + download Kevin MacLeod tracks on Wikimedia Commons and record each licence from the Commons API.
usage: python get_music.py search "Bossa Antigua" "Sweeter Vermouth" ...   (lists matching files + licence)
       python get_music.py get name.mp3="File:Title (ISRC ...).mp3" ...    (downloads, writes music/commons-meta.json)
"""
import json, pathlib, sys, time, urllib.parse, urllib.request

HERE = pathlib.Path(__file__).resolve().parent
UA = {"User-Agent": "KohthaiSocialMusic/1.0 (social media posts; contact via kohthaibd.com)"}
API = "https://commons.wikimedia.org/w/api.php?"


def api(params):
    q = urllib.parse.urlencode({**params, "format": "json"})
    for attempt in range(4):
        try:
            return json.load(urllib.request.urlopen(urllib.request.Request(API + q, headers=UA), timeout=30))
        except Exception as e:  # noqa: BLE001
            print("  retry", e)
            time.sleep(4 * (attempt + 1))
    raise SystemExit("Commons API unreachable")


def info(title):
    d = api({"action": "query", "titles": title, "prop": "imageinfo", "iiprop": "url|extmetadata|size"})
    page = next(iter(d["query"]["pages"].values()))
    ii = page["imageinfo"][0]
    em = ii["extmetadata"]
    out = {k: em.get(k, {}).get("value", "") for k in ("LicenseShortName", "Artist", "ObjectName", "LicenseUrl")}
    out.update(url=ii["url"], page=ii["descriptionurl"], title=title)
    return out


mode, args = sys.argv[1], sys.argv[2:]
if mode == "search":
    for name in args:
        d = api({"action": "list" and "query", "list": "search", "srnamespace": 6, "srlimit": 5,
                 "srsearch": f'intitle:"{name}" Kevin MacLeod mp3'})
        hits = [h["title"] for h in d["query"]["search"] if h["title"].lower().endswith((".mp3", ".ogg"))]
        print(name, "->", hits[:3])
        time.sleep(1)
elif mode == "get":
    meta_file = HERE / "music" / "commons-meta.json"
    meta = json.loads(meta_file.read_text(encoding="utf-8")) if meta_file.exists() else {}
    for pair in args:
        fname, title = pair.split("=", 1)
        m = info(title)
        meta[fname] = m
        dst = HERE / "music" / fname
        if not dst.exists():
            time.sleep(1.5)
            dst.write_bytes(urllib.request.urlopen(urllib.request.Request(m["url"], headers=UA), timeout=120).read())
        artist = "".join(ch for ch in m["Artist"] if ch.isprintable())
        print(fname, "|", m["LicenseShortName"], "|", artist[:70], "|", f"{dst.stat().st_size / 1e6:.1f} MB")
        time.sleep(1.5)
    meta_file.write_text(json.dumps(meta, indent=1, ensure_ascii=False), encoding="utf-8")
