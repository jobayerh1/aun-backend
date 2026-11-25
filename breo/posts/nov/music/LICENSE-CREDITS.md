# Music in Breo November 2026 posts

Owner rule (2026-10-27): no self-generated music. Use free music from the internet, cut to the animation's beat.
All tracks are by **Kevin MacLeod (incompetech.com)**, licensed **CC BY 3.0** (https://creativecommons.org/licenses/by/3.0/).
The licence was read from the Wikimedia Commons API on 2026-10-27 (`commons-meta.json`, LicenseShortName = "CC BY 3.0").
CC BY needs a credit, so each Reel caption ends with:
`🎵 Music: "<Track>" by Kevin MacLeod (incompetech.com), CC BY 3.0`

| File | Tempo used | Cut (start s) | Post |
|---|---|---|---|
| easy-lemon.mp3 | 82.06 BPM | 23.441 | B01 No.7 inside (1 Nov) |
| sunshine.mp3 | 87.94 | 13.628 | B03 Test cricket (5 Nov) |
| life-of-riley.mp3 | 101.97 | 18.231 | B05 11.11 launch (11 Nov) |
| wallpaper.mp3 | 92.92 | 19.997 | B06 N6 offer video (12 Nov) |
| happy-alley.mp3 | 74.34 (swing; true grid fitted with tempo.py) | 10.216 | B07 last day (13 Nov) |
| bright-wish.mp3 | 123.6 (beats.py said 119.9 — wrong) | 1.997 | B09 wedding gift (17 Nov) |
| lobby-time.mp3 | 128.0 | 10.31 | B11 No.7 heads (22 Nov) |
| dreamer.mp3 | 100.05 | 19.20 | B13 N6 winter (26 Nov) |

Sync method: `tempo.py` (brute-force BPM + phase) → `phase.py track BPM START` must print best 0 or 15 → `music.py cut`.
Scene changes are written in beats (`B = 60 / BPM`), so they land on the music grid (measured ±10–35 ms).
