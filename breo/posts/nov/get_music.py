"""Download Kevin MacLeod tracks from Wikimedia Commons and record their licence (from the Commons API)."""
import json, pathlib, time, urllib.parse, urllib.request

HERE = pathlib.Path(__file__).resolve().parent
UA = {"User-Agent": "BreoBangladeshSocial/1.0 (jobayerh@gmail.com)"}
TRACKS = {
    "easy-lemon.mp3": "File:Easy Lemon (ISRC USUAN1200076).mp3",
    "sunshine.mp3": "File:Sunshine (ISRC USUAN1100517).mp3",
    "happy-alley.mp3": "File:Happy Alley (ISRC USUAN1100482).mp3",
    "wallpaper.mp3": "File:Wallpaper (ISRC USUAN1100843).mp3",
    "bright-wish.mp3": "File:Bright Wish (ISRC USUAN1100377).mp3",
    "lobby-time.mp3": "File:Lobby Time (ISRC USUAN1600054).mp3",
    "dreamer.mp3": "File:Dreamer (ISRC USUAN1600043).mp3",
    "life-of-riley.mp3": "File:Life of Riley (ISRC USUAN1400054).mp3",
}
meta = {}
for name, title in TRACKS.items():
    q = urllib.parse.urlencode({"action": "query", "titles": title, "prop": "imageinfo", "iiprop": "url|extmetadata", "format": "json"})
    for attempt in range(4):
        try:
            d = json.load(urllib.request.urlopen(urllib.request.Request("https://commons.wikimedia.org/w/api.php?" + q, headers=UA)))
            break
        except Exception as e:
            print("retry", name, e); time.sleep(5 * (attempt + 1))
    page = next(iter(d["query"]["pages"].values()))
    ii = page["imageinfo"][0]
    em = ii["extmetadata"]
    info = {k: em.get(k, {}).get("value", "") for k in ("LicenseShortName", "Artist", "ObjectName", "LicenseUrl")}
    info["url"], info["page"] = ii["url"], ii["descriptionurl"]
    meta[name] = info
    out = HERE / "music" / name
    if not out.exists():
        time.sleep(2)
        data = urllib.request.urlopen(urllib.request.Request(ii["url"], headers=UA)).read()
        out.write_bytes(data)
    print(name, info["LicenseShortName"], "|", info["Artist"][:60], "|", f"{out.stat().st_size / 1e6:.1f} MB")
    time.sleep(2)
(HERE / "music" / "commons-meta.json").write_text(json.dumps(meta, indent=1, ensure_ascii=False), encoding="utf-8")
