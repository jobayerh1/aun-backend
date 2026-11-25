"""Download Kevin MacLeod tracks from Wikimedia Commons and record their licence (from the Commons API)."""
import json, pathlib, time, urllib.parse, urllib.request

HERE = pathlib.Path(__file__).resolve().parent
UA = {"User-Agent": "AUNProjectorSocial/1.0"}
TRACKS = {
    "beachfront-celebration.mp3": "File:Beachfront Celebration (ISRC USUAN1200022).mp3",
    "pump.mp3": "File:Pump (ISRC USUAN1200012).mp3",
    "hustle.mp3": "File:Hustle (ISRC USUAN1100793).mp3",
    "cool-vibes.mp3": "File:Cool Vibes (ISRC USUAN1100863).mp3",
    "local-forecast.mp3": "File:Local Forecast (ISRC USUAN1300010).mp3",
    "daily-beetle.mp3": "File:Daily Beetle (ISRC USUAN1500025).mp3",
    "hyperfun.mp3": "File:Hyperfun (ISRC USUAN1400038).mp3",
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
