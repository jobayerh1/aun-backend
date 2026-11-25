"""Download Kevin MacLeod tracks from Wikimedia Commons and record their licence (from the Commons API)."""
import json, pathlib, time, urllib.parse, urllib.request

HERE = pathlib.Path(__file__).resolve().parent
UA = {"User-Agent": "AUNProjectorSocial/1.0 (https://aun-projector.com.bd; social posts) python-urllib"}
TRACKS = {
    "fresh-air.mp3": "File:Fresh Air (ISRC USUAN1500084).mp3",
    "crowd-hammer.mp3": "File:Crowd Hammer (ISRC USUAN1500064).mp3",
    "funky-chunk.mp3": "File:Funky Chunk (ISRC USUAN1500054).mp3",
    "highlight-reel.mp3": "File:Highlight Reel (ISRC USUAN1100205).mp3",
    "daily-beetle.mp3": "File:Daily Beetle (ISRC USUAN1500025).mp3",
}
meta = {}
for name, title in TRACKS.items():
    q = urllib.parse.urlencode({"action": "query", "titles": title, "prop": "imageinfo", "iiprop": "url|extmetadata", "format": "json"})
    for attempt in range(6):
        try:
            d = json.load(urllib.request.urlopen(urllib.request.Request("https://commons.wikimedia.org/w/api.php?" + q, headers=UA)))
            break
        except Exception as e:
            print("retry", name, e); time.sleep(10 * (attempt + 1))
    page = next(iter(d["query"]["pages"].values()))
    ii = page["imageinfo"][0]
    em = ii["extmetadata"]
    info = {k: em.get(k, {}).get("value", "") for k in ("LicenseShortName", "Artist", "ObjectName", "LicenseUrl")}
    info["url"], info["page"] = ii["url"], ii["descriptionurl"]
    meta[name] = info
    out = HERE / "music" / name
    if not out.exists():
        time.sleep(3)
        for attempt in range(6):
            try:
                data = urllib.request.urlopen(urllib.request.Request(ii["url"], headers=UA)).read(); break
            except Exception as e:
                print("retry dl", name, e); time.sleep(10 * (attempt + 1))
        out.write_bytes(data)
    print(name, info["LicenseShortName"], "|", info["Artist"][:60], "|", f"{out.stat().st_size / 1e6:.1f} MB")
    time.sleep(4)
(HERE / "music" / "commons-meta.json").write_text(json.dumps(meta, indent=1, ensure_ascii=False), encoding="utf-8")
