"""Find + download Kevin MacLeod tracks from Wikimedia Commons, licence read from the Commons API.
If upload.wikimedia.org refuses (429), the same track is fetched from incompetech.com (the composer's own site).
python get_music.py "Title One" "Title Two" ...
"""
import json, pathlib, re, sys, time, urllib.parse, urllib.request

HERE = pathlib.Path(__file__).resolve().parent
UA = {"User-Agent": "BreoSocialMusicFetcher/1.0 (social media production script)"}
API = "https://commons.wikimedia.org/w/api.php?"


def get(url):
    return urllib.request.urlopen(urllib.request.Request(url, headers=UA), timeout=60)


meta_path = HERE / "music" / "commons-meta.json"
meta = json.loads(meta_path.read_text(encoding="utf-8")) if meta_path.exists() else {}
for title in sys.argv[1:]:
    q = urllib.parse.urlencode({"action": "query", "list": "search", "srnamespace": 6, "srlimit": 5, "format": "json",
                                "srsearch": f'"{title}" Kevin MacLeod mp3'})
    hits = [h["title"] for h in json.load(get(API + q))["query"]["search"]]
    pick = next((h for h in hits if h.lower().startswith(f"file:{title.lower()} (isrc") and h.endswith(".mp3")), None)         or next((h for h in hits if title.lower() in h.lower() and "macleod" in h.lower() and h.endswith((".ogg", ".mp3", ".oga"))), None)
    if not pick:
        print("NOT FOUND", title, hits); continue
    q = urllib.parse.urlencode({"action": "query", "titles": pick, "prop": "imageinfo", "iiprop": "url|extmetadata", "format": "json"})
    ii = next(iter(json.load(get(API + q))["query"]["pages"].values()))["imageinfo"][0]
    em = ii["extmetadata"]
    lic = em.get("LicenseShortName", {}).get("value", "")
    artist = re.sub("<[^>]+>", "", em.get("Artist", {}).get("value", ""))
    name = re.sub(r"[^a-z0-9]+", "-", title.lower()).strip("-") + ".mp3"
    out = HERE / "music" / name
    if not out.exists():
        src = None
        for url in ("https://incompetech.com/music/royalty-free/mp3-royaltyfree/" + urllib.parse.quote(title) + ".mp3", ii["url"]):
            try:
                out.write_bytes(get(url).read()); src = url.split("/")[2]; break
            except Exception as e:
                print("  fail", url[:70], e); time.sleep(3)
        if not src:
            continue
    else:
        src = "cached"
    meta[name] = {"title": title, "commons_file": pick, "page": ii["descriptionurl"], "license": lic, "artist": artist}
    print(f"{name}: {lic} | {artist.strip()[:40]} | {out.stat().st_size / 1e6:.1f} MB | {src}")
    time.sleep(2)
meta_path.write_text(json.dumps(meta, indent=1, ensure_ascii=False), encoding="utf-8")
