"""Spare parts 0.52.0 — the TRACKING page, checked inside the live /spare-parts-status/ page
(real Flatsome + WP Rocket). The page arrives from the live site; this script swaps in the
bench-rendered tracker and the new sp-track.js / sp-form.css, and every search is answered by
the REAL plugin code on the bench (tests/sp-track-bridge.php) with bench requests.
    python sp_track_live_check.py <plugin dir> <shots dir>
"""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright

PLUGIN, SHOTS = sys.argv[1], sys.argv[2]; os.makedirs(SHOTS, exist_ok=True)
BENCH = r'C:\Users\Jobayer Hossain\wp-local'
OUT = os.path.join(BENCH, 'tests', 'out')
LIVE = 'https://aun-projector.com.bd'
URL = {'en': LIVE + '/spare-parts-status/', 'bn': LIVE + '/bn/spare-parts-status/'}
CSS = open(os.path.join(PLUGIN, 'assets', 'sp-form.css'), encoding='utf-8').read()
JS = open(os.path.join(PLUGIN, 'assets', 'sp-track.js'), encoding='utf-8').read()
passed = failed = 0
def ok(c, label):
    global passed, failed
    if c: passed += 1; print('  PASS ', label)
    else: failed += 1; print('  FAIL ', label)

def cli(call):
    e = dict(os.environ); e['SP_CALL'] = json.dumps(call)
    return subprocess.run(['php', '-c', 'php.ini', 'wp-cli.phar', '--path=site', 'eval-file', 'tests/sp-track-bridge.php', '--skip-themes'],
                          cwd=BENCH, env=e, capture_output=True).stdout

def swap(html, new):
    i = html.find('<div class="aun-sp aun-sp-track')
    if i < 0: return None
    depth = 0
    for m in re.finditer(r'<div\b|</div>', html[i:]):
        depth += 1 if m.group(0) == '<div' else -1
        if depth == 0: return html[:i] + new + html[i + m.end():]
    return None

ipn = [60]
def run(browser, lang, width, tag):
    print('\n== %s %dpx ==' % (lang, width))
    ipn[0] += 1; ip = '198.51.100.%d' % ipn[0]; mobile = width < 600
    ctx = browser.new_context(viewport={'width': width, 'height': 820 if mobile else 900}, device_scale_factor=2 if mobile else 1,
                              is_mobile=mobile, has_touch=mobile, locale='bn-BD' if lang == 'bn' else 'en-US')
    form = open(os.path.join(OUT, 'sp-track-%s.html' % lang), encoding='utf-8').read().replace('http://127.0.0.1:8080', LIVE)
    st = {'swapped': 0, 'errors': [], 'tracks': []}
    def handle(route):
        req = route.request; url = req.url
        if req.resource_type == 'document' and '/spare-parts-status/' in url:
            r = route.fetch(); body = swap(r.text(), form)
            if body is None: return route.fulfill(response=r)
            st['swapped'] += 1
            return route.fulfill(status=200, content_type='text/html; charset=utf-8', body=body)
        if '/aun-spare-parts/assets/sp-form.css' in url: return route.fulfill(status=200, content_type='text/css', body=CSS)
        if '/aun-spare-parts/assets/sp-track.js' in url: return route.fulfill(status=200, content_type='application/javascript', body=JS)
        if 'admin-ajax.php' in url and req.method == 'POST':
            txt = (req.post_data_buffer or b'').decode('utf-8', 'replace')
            post = dict(re.findall(r'name="([^"]+)"\r\n\r\n([^\r]*)', txt))
            if not post.get('action', '').startswith('aun_sp_'): return route.continue_()
            if post['action'] == 'aun_sp_track': st['tracks'].append(post)
            raw = cli({'ip': ip, 'post': post})
            return route.fulfill(status=200, content_type='application/json', body=raw.split(b'@@JSON@@')[-1].decode('utf-8'))
        return route.continue_()
    ctx.route('**/*', handle)
    ctx.add_init_script("document.addEventListener('DOMContentLoaded', function () { var s = document.createElement('style'); s.textContent = '#aun-cb-pop{display:none!important}'; document.head.appendChild(s); });")
    page = ctx.new_page()
    page.on('pageerror', lambda e: st['errors'].append(str(e)) if 'omnisnippet' not in (e.stack or '') else None)
    g = lambda js: page.evaluate(js)

    page.goto(URL[lang], wait_until='domcontentloaded', timeout=90000)
    page.wait_for_selector('.aun-sp-track .aun-sp-tq', timeout=60000); page.mouse.move(5, 5); page.wait_for_timeout(1200)
    ok(st['swapped'] == 1, 'the live tracking page arrived and the new tracker was swapped in')
    ok(page.locator('.aun-sp-ttab').count() == 0 and page.locator('.aun-sp-tq').count() == 1, 'one search box, the two tabs are gone')
    ph = page.locator('.aun-sp-tq').get_attribute('placeholder')
    ok(('SP-' in ph) and page.locator('.aun-sp-track-help').is_visible(), 'the box says what to type ("%s") with a help line under it' % ph)
    h = g("Math.round(document.querySelector('.aun-sp-tq').getBoundingClientRect().height)")
    ok(h >= 40 and g('document.documentElement.scrollWidth <= innerWidth + 1'), 'box is %dpx tall under the theme, no sideways scrolling' % h)
    page.locator('.aun-sp-track').screenshot(path=os.path.join(SHOTS, '%s-0-search.png' % tag))

    # a reference: straight in
    page.fill('.aun-sp-tq', 'sp-2026-bench1'); page.click('.aun-sp-track-btn')
    page.wait_for_function("() => document.querySelector('.aun-sp-track-results').children.length > 0", timeout=60000)
    ok('SP-2026-BENCH1' in page.locator('.aun-sp-track-results').inner_text() and page.locator('.aun-sp-otp-box').count() == 0, 'a reference opens its request at once, no code')

    # a mobile number: the code
    page.fill('.aun-sp-tq', '01799 550009'); page.keyboard.press('Enter')
    page.wait_for_selector('.aun-sp-track-otp .aun-sp-otp-box', timeout=60000)
    n = page.locator('.aun-sp-otp-box').count()
    card = page.locator('.aun-sp-track-otp')
    code = re.sub(r'\D', '', card.locator('.aun-sp-otp-err').inner_text())
    ok(n == 4 and len(code) == 4 and 'SP-2026-BENCH' not in page.locator('.aun-sp-track-results').inner_text(), 'a mobile number: 4 code boxes, and no request shown before the code')
    ok('01799550009' in card.inner_text() and card.locator('.aun-sp-otp-resend').first.is_disabled(), 'it names the number and counts down before "Send a new code"')
    bh = g("Math.round(document.querySelector('.aun-sp-otp-box').getBoundingClientRect().height)")
    ok(bh >= 56 and g("document.activeElement.classList.contains('aun-sp-otp-box')"), 'boxes are full size under the theme (%dpx), cursor in the first' % bh)
    page.locator('.aun-sp-track').screenshot(path=os.path.join(SHOTS, '%s-1-code.png' % tag))
    wrong = '0000' if code != '0000' else '1111'
    page.keyboard.type(wrong)
    page.wait_for_function("() => { const b = document.querySelector('.aun-sp-otp-boxes'); return b && b.classList.contains('is-bad'); }", timeout=60000)
    err = card.locator('.aun-sp-otp-err').inner_text()
    ok(page.locator('.aun-sp-otp-box').count() == 4 and g("[...document.querySelectorAll('.aun-sp-otp-box')].every(b => b.value === '')") and err.strip() != '' and 'TEST SITE' not in err, 'a wrong code: the box stays, clears, and says "%s"' % err.strip())
    page.keyboard.type(code)
    page.wait_for_function("() => /SP-2026-BENCH/.test(document.querySelector('.aun-sp-track-results').innerText)", timeout=60000)
    txt = page.locator('.aun-sp-track-results').inner_text()
    ok('SP-2026-BENCH1' in txt and 'SP-2026-BENCH2' in txt and page.locator('.aun-sp-otp-box').count() == 0, 'the right code, checked on the 4th digit: both requests of this number are listed')
    ok(any(t.get('otp') == code for t in st['tracks']) and g("JSON.parse(localStorage.getItem('aunSpTok') || '[]').length") == 1, 'and this phone now remembers the number')
    page.locator('.aun-sp-track').screenshot(path=os.path.join(SHOTS, '%s-2-list.png' % tag))

    # come back: the SMS-style link and a new search, no code
    before = len(st['tracks'])
    page.goto(URL[lang] + '?phone=01799550009', wait_until='domcontentloaded', timeout=90000)
    page.wait_for_function("() => /SP-2026-BENCH/.test((document.querySelector('.aun-sp-track-results') || {}).innerText || '')", timeout=60000)
    ok(page.locator('.aun-sp-otp-box').count() == 0 and len(st['tracks']) == before + 1, 'next visit from this phone: the requests open with no new code')
    page.fill('.aun-sp-tq', 'SP-2026-NOPE99'); page.click('.aun-sp-track-btn'); page.wait_for_timeout(300)
    page.wait_for_function("() => document.querySelector('.aun-sp-track-msg').classList.contains('is-error')", timeout=60000)
    ok(page.locator('.aun-sp-track-msg').inner_text().strip() != '', 'an unknown reference: a clear "not found" line')
    ok(not st['errors'], 'no script errors' + ('' if not st['errors'] else ': %s' % st['errors'][:2]))
    ctx.close()

for l in ('en', 'bn'): cli({'dump': l})
with sync_playwright() as p:
    b = p.chromium.launch(channel='chrome', headless=True)
    for lang, w in (('en', 1366), ('en', 390), ('bn', 390)):
        cli({'wipe': 1})
        run(b, lang, w, '%s-%s' % (lang, 'phone' if w < 600 else 'computer'))
    b.close()
cli({'wipe': 1})
print('\n%d passed, %d failed' % (passed, failed))
