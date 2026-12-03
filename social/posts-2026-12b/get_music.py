"""Download Kevin MacLeod tracks from Wikimedia Commons and record their licence (from the Commons API)."""
import json, pathlib, time, urllib.parse, urllib.request

HERE = pathlib.Path(__file__).resolve().parent
UA = {"User-Agent": "AUNProjectorSocial/1.0 (https://aun-projector.com.bd; social posts) python-urllib"}
TRACKS = {
    "inspired.mp3": "File:Inspired (ISRC USUAN1600022).mp3",
    "move-forward.mp3": "File:Move Forward (ISRC USUAN1300018).mp3",
    "motivator.mp3": "File:Motivator (ISRC USUAN1100803).mp3",
    "rising-game.mp3": "File:Rising Game (ISRC USUAN1100593).mp3",
    "pride.mp3": "File:Pride (ISRC USUAN1100106).mp3",
    "shiny-tech.mp3": "File:Shiny Tech (ISRC USUAN1100078).mp3",
    "on-my-way.mp3": "File:On My Way (ISRC USUAN1600062).mp3",
    "porch-swing-days-faster.mp3": "File:Porch Swing Days - faster (ISRC USUAN1100716).mp3",
    "show-your-moves.mp3": "File:Show Your Moves (ISRC USUAN1100751).mp3",
    "funkorama.mp3": "File:Funkorama (ISRC USUAN1100474).mp3",
    "laid-back-guitars.mp3": "File:Laid Back Guitars (ISRC USUAN1100181).mp3",
    "smooth-move.mp3": "File:Smooth Move (ISRC USUAN1100528).mp3",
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
