"""Make animation/aun-care-promo-bn.html: the same animation as aun-care-promo.html,
with the Bangla app screens (animation/bn-promo/*.jpg, from bn_promo_assets.py)
and the two detail-screen tap rings moved to where the Bangla layout has them.

    python make_bn_html.py

Regenerate whenever aun-care-promo.html changes. Never hand-edit the -bn file.
"""
import base64, pathlib, re

ANIM = pathlib.Path(__file__).resolve().parents[2]
SRC = ANIM / "aun-care-promo.html"
OUT = ANIM / "aun-care-promo-bn.html"
BN = ANIM / "bn-promo"

# The embedded images, in document order. None = keep the English one (the
# splash screen has no language-specific text).
ORDER = [None, "home", "home-top", "home-nav",
         "devices", "devices-top", "devices-nav",
         "detail-firmware", "detail-help", "detail-top",
         "remote", "remote-pad",
         "support", "support-top", "support-nav"]

# Tap rings on the detail track (track = capture rows 96..2423 of 1080 x 2424):
#   Help tab ("সহায়তা") at x 712, y 895  -> left 65.9%, top 34.3%
#   "Use your phone as the remote" at y 715 -> top 26.6%
TAP_HELP = 'class="tap" id="tap" style="left:65.9%; top:34.3%"'
TAP_REMOTE = 'class="tap" id="tap2" style="left:50%; top:26.6%"'


def main():
    h = SRC.read_text(encoding="utf-8")
    imgs = list(re.finditer(r'src="data:image/(png|jpeg);base64,[A-Za-z0-9+/=]+"', h))
    assert len(imgs) == len(ORDER), f"expected {len(ORDER)} images, found {len(imgs)}"
    out, pos = [], 0
    for m, name in zip(imgs, ORDER):
        out.append(h[pos:m.start()])
        if name is None:
            out.append(m.group(0))
        else:
            b64 = base64.b64encode((BN / f"{name}.jpg").read_bytes()).decode()
            out.append(f'src="data:image/jpeg;base64,{b64}"')
        pos = m.end()
    out.append(h[pos:])
    h = "".join(out)

    for old, new in (('class="tap" id="tap"></div>', TAP_HELP + "></div>"),
                     ('class="tap" id="tap2" style="left:50%; top:29.8%"', TAP_REMOTE)):
        assert h.count(old) == 1, old
        h = h.replace(old, new)
    # Open in Bangla by default.
    assert h.count('data-lang="en" id="stage"') == 1
    h = h.replace('data-lang="en" id="stage"', 'data-lang="bn" id="stage"')
    OUT.write_text(h, encoding="utf-8")
    print(OUT, f"{len(h) // 1024} KB")


if __name__ == "__main__":
    main()
