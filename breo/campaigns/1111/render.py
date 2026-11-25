"""Render the 11.11 popup banners with the installed Chrome (fonts, Bangla Taka sign and
gradients exactly as a browser draws them).   python render.py"""
import os
from PIL import Image
from playwright.sync_api import sync_playwright

HERE = os.path.dirname(os.path.abspath(__file__))
url = 'file:///' + os.path.join(HERE, 'popup.html').replace(os.sep, '/')

with sync_playwright() as p:
    b = p.chromium.launch(channel='chrome')
    for name, q, w, h in (('popup-main', '', 1080, 1080), ('popup-phone', '?phone', 1080, 1350)):
        pg = b.new_page(viewport={'width': w, 'height': h}, device_scale_factor=1)
        pg.goto(url + q, wait_until='load')
        pg.evaluate('document.fonts.ready')
        pg.wait_for_timeout(400)
        png = os.path.join(HERE, name + '.png')
        pg.screenshot(path=png)
        pg.close()
        im = Image.open(png).convert('RGB')
        im.save(os.path.join(HERE, name + '.jpg'), 'JPEG', quality=92, optimize=True, progressive=True, subsampling=0)
        im.save(os.path.join(HERE, name + '.webp'), 'WEBP', quality=90, method=6)
        os.remove(png)
        for ext in ('jpg', 'webp'):
            f = os.path.join(HERE, name + '.' + ext)
            print('%-18s %dx%d %5.0f KB' % (name + '.' + ext, w, h, os.path.getsize(f) / 1024))
    b.close()
