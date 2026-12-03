"""Licence from the Commons API (CC BY check) + audio from Commons, falling back to incompetech.com (same track).
Skips tracks already recorded; saves meta after every track; backs off on 429."""
import json, pathlib, time, urllib.parse, urllib.request

HERE = pathlib.Path(__file__).resolve().parent
UA = "KohthaiSocialMusic/1.0 (social media posts; contact via kohthaibd.com)"
T = {"vibe-ace.mp3": ("File:Vibe Ace (ISRC USUAN1100360).mp3", "Vibe Ace"),
     "feelin-good.mp3": ("File:Feelin Good (ISRC USUAN1100475).mp3", "Feelin Good"),
     "carpe-diem.mp3": ("File:Carpe Diem (ISRC USUAN1600023).mp3", "Carpe Diem"),
     "dispersion-relation.mp3": ("File:Dispersion Relation (ISRC USUAN1100258).mp3", "Dispersion Relation"),
     "merry-go.mp3": ("File:Merry Go (ISRC USUAN1100731).mp3", "Merry Go")}
meta_f = HERE / "music" / "commons-meta.json"
meta = json.loads(meta_f.read_text(encoding="utf-8")) if meta_f.exists() else {}


def get(url, ua, tries=5):
    for i in range(tries):
        try:
            return urllib.request.urlopen(urllib.request.Request(url, headers={"User-Agent": ua}), timeout=120).read()
        except urllib.error.HTTPError as e:
            if e.code != 429 or i == tries - 1:
                raise
            time.sleep(20 * (i + 1))


for f, (t, name) in T.items():
    dst = HERE / "music" / f
    if f in meta and dst.exists() and dst.stat().st_size > 500000:
        print(f, "done already", meta[f]["LicenseShortName"])
        continue
    q = urllib.parse.urlencode({"action": "query", "titles": t, "prop": "imageinfo", "iiprop": "url|extmetadata", "format": "json"})
    d = json.loads(get("https://commons.wikimedia.org/w/api.php?" + q, UA))
    ii = next(iter(d["query"]["pages"].values()))["imageinfo"][0]
    em = ii["extmetadata"]
    m = {k: em.get(k, {}).get("value", "") for k in ("LicenseShortName", "Artist", "ObjectName", "LicenseUrl")}
    m.update(page=ii["descriptionurl"], title=t)
    src = None
    for url, ua in ((ii["url"], UA), ("https://incompetech.com/music/royalty-free/mp3-royaltyfree/" + urllib.parse.quote(name) + ".mp3", "Mozilla/5.0 Chrome/130")):
        try:
            data = get(url, ua, tries=2)
            if len(data) > 500000:
                dst.write_bytes(data)
                src = url
                break
        except Exception as e:  # noqa: BLE001
            print("  ", f, url[:45], e)
    m["audio_from"] = src
    meta[f] = m
    meta_f.write_text(json.dumps(meta, indent=1, ensure_ascii=False), encoding="utf-8")
    print(f, m["LicenseShortName"], "from", (src or "FAILED")[:45])
    time.sleep(8)
