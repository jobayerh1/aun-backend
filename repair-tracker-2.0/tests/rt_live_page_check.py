"""AUN Repair Tracker 2.0 — checked INSIDE the live /repair-status/ page (real Flatsome + WP Rocket).
The page arrives from the live site; this script swaps the old tracker for the bench-rendered new
one, and every search / photo request is answered by the REAL plugin code on the bench
(tests/rt-bridge.php) against made-up jobs. Nothing reaches the live site's tracker or the ERP.
    python rt_live_page_check.py <shots dir>
"""
import json, os, re, subprocess, sys
from playwright.sync_api import sync_playwright

SHOTS = sys.argv[1]; os.makedirs(SHOTS, exist_ok=True)
BENCH = r'C:\Users\Jobayer Hossain\wp-local'
OUT = os.path.join(BENCH, 'tests', 'out')
LIVE = 'https://aun-projector.com.bd'
URL = {'en': LIVE + '/repair-status/', 'bn': LIVE + '/bn/repair-status/'}
SCRIPT = open(os.path.join(OUT, 'rt-script.html'), encoding='utf-8').read()
passed = failed = 0
def ok(c, label):
    global passed, failed
    if c: passed += 1; print('  PASS ', label)
    else: failed += 1; print('  FAIL ', label)

def cli(script, env=None):
    e = dict(os.environ); e.update(env or {})
    return subprocess.run(['php', '-c', 'php.ini', 'wp-cli.phar', '--path=site', 'eval-file', 'tests/' + script, '--skip-themes'],
                          cwd=BENCH, env=e, capture_output=True).stdout

def swap(html, new):
    i = html.find('<div class="slb-repair-wrap">')
    if i < 0: i = html.find('<div class="slb-rt ')          # the live site already runs 2.x
    if i < 0: return None
    depth = 0
    for m in re.finditer(r'<div\b|</div>', html[i:]):
        depth += 1 if m.group(0) == '<div' else -1
        if depth == 0:
            html = html[:i] + new + html[i + m.end():]; break
    html = re.sub(r'<script[^>]*id="slb-repair-tracker-inline-js-(?:extra|after)"[^>]*>.*?</script>', '', html, flags=re.S)
    html = re.sub(r'<style[^>]*id="slb-repair-tracker-inline-inline-css"[^>]*>.*?</style>', '', html, flags=re.S)
    html = re.sub(r'<script[^>]*id="slb-repair-tracker-js"[^>]*>.*?</script>', '', html, flags=re.S)
    html = re.sub(r'<style[^>]*id="slb-rt-css"[^>]*>.*?</style>', '', html, count=1, flags=re.S) if html.count('id="slb-rt-css"') > 1 else html
    return html.replace('</body>', SCRIPT + '</body>')

ip_n = [20]
def context(browser, lang, width):
    ip_n[0] += 1; ip = '198.51.100.%d' % ip_n[0]
    mobile = width < 600
    ctx = browser.new_context(viewport={'width': width, 'height': 820 if mobile else 900}, device_scale_factor=2 if mobile else 1,
                              is_mobile=mobile, has_touch=mobile, locale='bn-BD' if lang == 'bn' else 'en-US')
    form = open(os.path.join(OUT, 'rt-form-%s.html' % lang), encoding='utf-8').read().replace('http://127.0.0.1:8080', LIVE)
    state = {'swapped': 0, 'errors': [], 'finds': 0}
    def handle(route):
        req = route.request; url = req.url
        if req.resource_type == 'document' and '/repair-status/' in url:
            r = route.fetch(); body = swap(r.text(), form)
            if body is None: return route.fulfill(response=r)
            state['swapped'] += 1
            return route.fulfill(status=200, content_type='text/html; charset=utf-8', body=body)
        if '/slb/v1/repair/find' in url and req.method == 'POST':
            state['finds'] += 1
            raw = cli('rt-bridge.php', {'RT_CALL': json.dumps({'route': 'find', 'ip': ip, 'body': json.loads(req.post_data or '{}')})})
            d = json.loads(raw.split(b'@@JSON@@')[-1].decode('utf-8'))
            return route.fulfill(status=d['status'], content_type='application/json', body=json.dumps(d['data']).replace('http:\\/\\/127.0.0.1:8080', LIVE.replace('/', '\\/')))
        if '/slb/v1/repair-image' in url:
            q = dict(re.findall(r'[?&]([a-z]+)=([^&]*)', url))
            from urllib.parse import unquote
            raw = cli('rt-bridge.php', {'RT_CALL': json.dumps({'route': 'image', 'ip': ip, 'query': {k: unquote(v) for k, v in q.items()}})})
            img = raw.split(b'@@IMG@@')[-1]
            if img[:3] == b'ERR' or not img: return route.fulfill(status=403, body='')
            return route.fulfill(status=200, content_type='image/jpeg', body=img)
        return route.continue_()
    ctx.route('**/*', handle)
    # The site's campaign popup opens over the page after a few seconds and would take the test's clicks.
    ctx.add_init_script("document.addEventListener('DOMContentLoaded', function () { var s = document.createElement('style'); s.textContent = '#aun-cb-pop{display:none!important}'; document.head.appendChild(s); });")
    page = ctx.new_page()
    page.on('pageerror', lambda e: state['errors'].append(str(e)) if 'omnisnippet' not in (e.stack or '') else None)
    return ctx, page, state

def type_code(page, digits):
    page.locator('.slb-rt-gate .slb-rt-box').first.click()
    page.keyboard.type(digits)

def link_flow(browser, lang, width, tag):
    print('\n== SMS link: %s %dpx ==' % (lang, width))
    ctx, page, st = context(browser, lang, width); mobile = width < 600
    g = lambda js: page.evaluate(js)
    page.goto(URL[lang] + '?job=2026/0112', wait_until='domcontentloaded', timeout=90000)
    page.wait_for_selector('.slb-rt-main', timeout=60000)
    ok(st['swapped'] == 1 and st['finds'] == 1, 'the live page arrived, the new tracker was swapped in, and the SMS link searched by itself (no tap)')
    ok(not g("!!document.querySelector('.slb-repair-wrap, #slb_check_btn')"), 'the old form (Search By list, optional serial box) is gone')
    main = page.locator('.slb-rt-main')
    ok('is-wait' in main.get_attribute('class') and page.locator('.slb-rt-badge').inner_text().strip() == ('পার্টস আসার পথে' if lang == 'bn' else 'Parts In Transit'), 'status badge "' + page.locator('.slb-rt-badge').inner_text().strip() + '", in the waiting colour')
    explain = page.locator('.slb-rt-explain').inner_text()
    ok(('on its way' in explain) if lang == 'en' else ('পার্টস' in explain), 'plain words under it: ' + explain)
    steps = g("[...document.querySelectorAll('.slb-rt-steps li')].map(l => (l.classList.contains('is-done') ? 'done' : l.classList.contains('is-now') ? 'now' : '-'))")
    ok(steps == ['done', 'done', 'now', '-', '-'], '5-step progress bar: %s' % steps)
    facts = g("[...document.querySelectorAll('.slb-rt-main .slb-rt-k')].map(e => e.textContent)")
    ok(len(facts) == 4, 'facts before proof: %s (no cost)' % ', '.join(facts))
    ok(page.locator('.slb-rt-pill').count() == 2, 'the 2 reported problems as chips')
    ok(page.locator('.slb-rt-tl > li').count() == 4 and page.locator('.slb-rt-new').count() == 1, 'updates as a timeline of 4, the newest marked')
    note = page.locator('.slb-rt-tn').first
    ok('017•••••333' in note.inner_text() and '01711222333' not in page.content(), 'the mobile number inside a note is hidden, and is nowhere in the page')
    chip = page.locator('.slb-rt-chip').first
    ok(chip.count() == 1 and 'consignment_id=DA200826WQJCJ5' in chip.get_attribute('href') and chip.locator('svg').count() == 1, 'the Pathao ID in the note is a tappable tracking chip (drawn icon, no icon font)')
    more = page.locator('.slb-rt-more').first; before = len(note.inner_text()); more.click()
    ok(len(note.inner_text()) > before and more.get_attribute('aria-expanded') == 'true', '"Show more" opens the long note')
    ok(page.locator('.slb-rt-gate .slb-rt-box').count() == 4 and page.locator('.slb-rt-ph').count() == 0 and 'Karim' not in page.locator('.slb-rt-out').inner_text(), 'private part closed: 4 boxes for the last 4 digits, no photos, no name')
    css = g("""(() => { const i = document.querySelector('.slb-rt-q'), b = document.querySelector('.slb-rt-go'), li = document.querySelector('.slb-rt-steps li'), tl = document.querySelector('.slb-rt-tl li'), bx = document.querySelector('.slb-rt-box');
        return [Math.round(i.getBoundingClientRect().height), getComputedStyle(b).textTransform, getComputedStyle(li).marginLeft, getComputedStyle(tl).marginLeft, Math.round(bx.getBoundingClientRect().height), getComputedStyle(b).marginBottom]; })()""")
    ok(css[0] >= 50 and css[1] == 'none' and css[2] == '0px' and css[3] == '0px' and css[4] >= 56 and css[5] == '0px', 'under the theme: box %dpx tall, button not in capitals, no list indent, digit boxes %dpx (%s)' % (css[0], css[4], css))
    ok(g('document.documentElement.scrollWidth <= innerWidth + 1'), 'no sideways scrolling')
    ok(page.locator('.slb-rt-kind').inner_text().strip() != '' , 'the box says what it understood: ' + page.locator('.slb-rt-kind').inner_text().strip())
    page.locator('.slb-rt').screenshot(path=os.path.join(SHOTS, '%s-1-status.png' % tag))

    type_code(page, '0000')
    page.wait_for_function("() => !document.querySelector('.slb-rt-gate .slb-rt-err').hidden", timeout=30000)
    err = page.locator('.slb-rt-gate .slb-rt-err').inner_text()
    ok(re.search(r'[1-4১-৪]', err) and g("[...document.querySelectorAll('.slb-rt-box')].every(b => b.value === '')") and g("document.activeElement.classList.contains('slb-rt-box')"), 'wrong digits: "' + err + '", boxes cleared, cursor back in the first')
    page.keyboard.type('২৩৩৩' if lang == 'bn' else '2333')
    page.wait_for_selector('.slb-rt-ph', timeout=60000)
    txt = page.locator('.slb-rt-out').inner_text()
    ok('Karim Uddin' in txt and 'SLA001234' in txt and '293133329991' in txt and page.locator('.slb-rt-gate').count() == 0, 'right digits, checked on the 4th with no button: name, order number, full serial')
    ok(('৳ 2,500' in txt) or ('৳ ২,৫০০' in txt), 'and the estimated cost')
    page.wait_for_function("() => [...document.querySelectorAll('.slb-rt-ph img')].every(i => i.complete && i.naturalWidth > 0)", timeout=90000)
    dims = g("[...document.querySelectorAll('.slb-rt-ph img')].map(i => i.naturalWidth + 'x' + i.naturalHeight)")
    ok(len(dims) == 2 and all(d == '360x240' for d in dims), '2 photos, each a small %s thumbnail (the originals are 3000x2000)' % dims[0])
    page.locator('.slb-rt-ph').first.click()
    page.wait_for_function("() => { const i = document.querySelector('.slb-rt-lb img'); return i && i.complete && i.naturalWidth > 0; }", timeout=90000)
    big = g("document.querySelector('.slb-rt-lb img').naturalWidth")
    first = g("document.querySelector('.slb-rt-lb img').src")
    page.keyboard.press('ArrowRight'); page.wait_for_timeout(300)
    moved = g("document.querySelector('.slb-rt-lb img').src") != first
    page.keyboard.press('Escape'); page.wait_for_timeout(200)
    ok(big == 1600 and moved and g("document.querySelector('.slb-rt-lb').hidden") and g("document.activeElement.classList.contains('slb-rt-ph')"), 'tap a photo: full screen at 1600px, arrow key moves on, Esc closes, focus returns to the thumbnail')
    wa = page.locator('.slb-rt-wa').get_attribute('href')
    ok('wa.me/8801787698268' in wa and '2026%2F0112' in wa, 'WhatsApp button opens a chat that already names the job sheet')
    page.locator('.slb-rt').screenshot(path=os.path.join(SHOTS, '%s-2-full.png' % tag))

    page.goto(URL[lang] + '?job=2026/0112', wait_until='domcontentloaded', timeout=90000)
    page.wait_for_selector('.slb-rt-main', timeout=60000); page.wait_for_timeout(300)
    ok(page.locator('.slb-rt-gate').count() == 0 and 'Karim Uddin' in page.locator('.slb-rt-out').inner_text(), 'the next SMS link on this phone opens in full straight away (the digits are remembered)')
    ok(not st['errors'], 'no script errors' + ('' if not st['errors'] else ': %s' % st['errors'][:2]))
    ctx.close()

def phone_flow(browser, lang, width, tag):
    print('\n== Mobile number, not found, come back: %s %dpx ==' % (lang, width))
    ctx, page, st = context(browser, lang, width)
    g = lambda js: page.evaluate(js)
    page.goto(URL[lang], wait_until='domcontentloaded', timeout=90000)
    page.wait_for_selector('.slb-rt-q', timeout=60000); page.mouse.move(5, 5); page.wait_for_timeout(800)
    ok(st['finds'] == 0 and not page.locator('.slb-rt-again').is_visible(), 'a first visit: one box, nothing searched, no "check again" yet')
    page.locator('.slb-rt').screenshot(path=os.path.join(SHOTS, '%s-0-search.png' % tag))
    page.fill('.slb-rt-q', 'hello'); page.click('.slb-rt-go'); page.wait_for_function("() => !document.querySelector('.slb-rt-msg').hidden", timeout=30000)
    ok(page.locator('.slb-rt-out').inner_text().strip() == '', 'nonsense: a line under the box says what to enter')
    page.fill('.slb-rt-q', '01711 222333')
    ok(page.locator('.slb-rt-kind').is_visible(), 'typing a number: the box says "' + page.locator('.slb-rt-kind').inner_text().strip() + '"')
    page.keyboard.press('Enter')
    page.wait_for_selector('.slb-rt-gate .slb-rt-box', timeout=60000)
    n = page.locator('.slb-rt-gate .slb-rt-box').count()
    code = re.sub(r'\D', '', page.locator('.slb-rt-gate .slb-rt-err').inner_text())
    ok(n == len(code) and n in (4, 6) and page.locator('.slb-rt-main').count() == 0, 'a mobile number: an SMS-code box with %d digits (the site setting), nothing shown before the code' % n)
    ok('01711222333' in page.locator('.slb-rt-gate').inner_text() and page.locator('.slb-rt-resend').is_disabled(), 'it names the number and counts down before "Send a new code"')
    page.locator('.slb-rt').screenshot(path=os.path.join(SHOTS, '%s-1-code.png' % tag))
    type_code(page, code)
    page.wait_for_selector('.slb-rt-job', timeout=60000)
    jobs = g("[...document.querySelectorAll('.slb-rt-job')].map(b => b.querySelector('b').textContent + (b.classList.contains('is-on') ? '*' : ''))")
    ok(jobs == ['2026/0112*', '2026/0098'] and 'Karim Uddin' in page.locator('.slb-rt-out').inner_text(), 'the right code: both repairs of this number listed (%s), the newest open in full' % ', '.join(jobs))
    page.locator('.slb-rt').screenshot(path=os.path.join(SHOTS, '%s-2-list.png' % tag))
    page.locator('.slb-rt-job').nth(1).click()
    page.wait_for_function("() => { const n = document.querySelector('.slb-rt-no b'); return n && n.textContent === '2026/0098'; }", timeout=60000)
    done = g("[...document.querySelectorAll('.slb-rt-steps li')].every(l => l.classList.contains('is-done'))")
    ok(done and 'is-done' in page.locator('.slb-rt-main').get_attribute('class'), 'tap the older repair: it opens, all 5 steps ticked, marked complete')
    parts = g("[...document.querySelectorAll('.slb-rt-parts li')].map(l => l.querySelector('.slb-rt-part-n').textContent + ' ' + l.querySelector('.slb-rt-part-q').textContent)")
    page.wait_for_function("() => [...document.querySelectorAll('.slb-rt-part-ic img')].every(i => i.complete && i.naturalWidth > 0)", timeout=90000)
    kinds = g("[...document.querySelectorAll('.slb-rt-parts li')].map(l => { const im = l.querySelector('.slb-rt-part-ic img'); return im ? 'photo ' + im.naturalWidth + 'px' : (l.classList.contains('is-service') ? 'tools' : 'chip'); })")
    ok(len(parts) == 4 and kinds == ['photo 120px', 'photo 120px', 'chip', 'tools'] and g("getComputedStyle(document.querySelector('.slb-rt-parts li')).marginLeft") == '0px', 'parts with a picture in the ERP show it (small), the others keep their icon: %s' % list(zip(parts, kinds)))
    tile = g("(() => { const t = document.querySelector('.slb-rt-part-ic.has-img'), r = t.getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height), getComputedStyle(t).cursor, !!t.closest('a,button')]; })()")
    ok(tile[0] == 44 and tile[1] == 44 and tile[2] != 'zoom-in' and not tile[3], 'the picture is a 44px tile, not a link or button (no full screen): %s' % tile)
    page.locator('.slb-rt-part-ic.has-img').first.click(); page.wait_for_timeout(300)
    ok(g("!document.querySelector('.slb-rt-lb') || document.querySelector('.slb-rt-lb').hidden"), 'tapping it opens nothing')
    page.locator('.slb-rt').screenshot(path=os.path.join(SHOTS, '%s-3-parts.png' % tag))
    page.fill('.slb-rt-q', '2026/9999'); page.click('.slb-rt-go')
    page.wait_for_selector('.slb-rt-tips', timeout=60000)
    ok(page.locator('.slb-rt-tips li').count() == 3 and page.locator('.slb-rt-wa').count() == 1, 'not found: 3 tips on what to check, and a WhatsApp button (not a red error)')
    page.goto(URL[lang], wait_until='domcontentloaded', timeout=90000)
    page.wait_for_selector('.slb-rt-again', state='visible', timeout=60000)
    ok('2026/0098' in page.locator('.slb-rt-again').inner_text(), 'coming back later: "' + page.locator('.slb-rt-again').inner_text() + '" is one tap')
    page.click('.slb-rt-again'); page.wait_for_selector('.slb-rt-main', timeout=60000)
    ok(page.locator('.slb-rt-no b').inner_text() == '2026/0098' and page.locator('.slb-rt-gate').count() == 0, 'and it opens in full with no code (this phone was confirmed)')
    ok(not st['errors'], 'no script errors' + ('' if not st['errors'] else ': %s' % st['errors'][:2]))
    ctx.close()

cli('rt-wipe.php')
with sync_playwright() as p:
    b = p.chromium.launch(channel='chrome', headless=True)
    link_flow(b, 'en', 1366, 'en-computer')
    link_flow(b, 'en', 390, 'en-phone')
    link_flow(b, 'bn', 390, 'bn-phone')
    cli('rt-wipe.php')
    phone_flow(b, 'en', 390, 'en-phone-number')
    cli('rt-wipe.php')
    phone_flow(b, 'bn', 1366, 'bn-computer-number')
    b.close()
cli('rt-wipe.php')
print('\n%d passed, %d failed' % (passed, failed))
