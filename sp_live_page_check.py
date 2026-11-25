"""Spare parts 0.51.5 — the "What do you need?" choice, checked INSIDE the live /spare-parts/
page (real Flatsome + WP Rocket + fonts). The page arrives from the live site; this script
swaps in the bench-rendered form and serves the new sp-form.css / sp-form.js instead of the
live files, and answers admin-ajax itself, so nothing reaches the site. Read-only.
    python sp0515_live.py <plugin dir> <dump dir> <shots dir>
"""
import json, os, re, sys
from playwright.sync_api import sync_playwright

PLUGIN, DUMP, SHOTS = sys.argv[1], sys.argv[2], sys.argv[3]
os.makedirs(SHOTS, exist_ok=True)
CSS = open(os.path.join(PLUGIN, 'assets', 'sp-form.css'), encoding='utf-8').read()
JS = open(os.path.join(PLUGIN, 'assets', 'sp-form.js'), encoding='utf-8').read()
URL = {'en': 'https://aun-projector.com.bd/spare-parts/', 'bn': 'https://aun-projector.com.bd/bn/spare-parts/'}
passed = failed = 0
def ok(c, label):
    global passed, failed
    if c: passed += 1; print('  PASS ', label)
    else: failed += 1; print('  FAIL ', label)

MATCH = {'source': 'dealer', 'kind': 'dealer', 'order_number': 'd0123456789ab', 'model': 'AKEY9S Projector', 'purchase_date': '',
         'warranty': {'known': True, 'in_warranty': True, 'ends': '', 'label': 'In warranty'},
         'masked_phone': '', 'masked_address': '', 'has_address': False, 'can_register': False, 'need_model': False,
         'reg_min': '2026-09-01', 'reg_max': '2026-11-05'}

def swap_form(html, form):
    i = html.find('<div class="aun-sp ')
    if i < 0: return None
    depth = 0
    for m in re.finditer(r'<div\b|</div>', html[i:]):
        depth += 1 if m.group(0) == '<div' else -1
        if depth == 0:
            return html[:i] + form + html[i + m.end():]
    return None

def run(browser, lang, width, tag):
    print('\n== %s %dpx ==' % (lang, width))
    mobile = width < 600
    ctx = browser.new_context(viewport={'width': width, 'height': 820 if mobile else 900}, device_scale_factor=2 if mobile else 1,
                              is_mobile=mobile, has_touch=mobile, locale='bn-BD' if lang == 'bn' else 'en-US')
    page = ctx.new_page(); errors = []; swapped = {'n': 0}
    page.on('pageerror', lambda e: errors.append(str(e)) if 'omnisnippet' not in (e.stack or '') else None)
    form = open(os.path.join(DUMP, 'sp-form-%s.html' % lang), encoding='utf-8').read()
    form = form.replace('http://127.0.0.1:8080/', 'https://aun-projector.com.bd/')

    def handle(route):
        req = route.request; url = req.url
        if req.resource_type == 'document' and '/spare-parts/' in url:
            r = route.fetch(); body = swap_form(r.text(), form)
            if body is None: return route.fulfill(response=r)
            swapped['n'] += 1
            return route.fulfill(status=200, content_type='text/html; charset=utf-8', body=body)
        if '/aun-spare-parts/assets/sp-form.css' in url:
            return route.fulfill(status=200, content_type='text/css', body=CSS)
        if '/aun-spare-parts/assets/sp-form.js' in url:
            return route.fulfill(status=200, content_type='application/javascript', body=JS)
        if 'admin-ajax.php' in url and req.method == 'POST':
            txt = (req.post_data_buffer or b'').decode('utf-8', 'replace')
            act = re.search(r'name="action"\r\n\r\n([a-z_]+)', txt)
            act = act.group(1) if act else ''
            if act == 'aun_sp_find':
                return route.fulfill(status=200, content_type='application/json', body=json.dumps({'success': True, 'data': {'matches': [MATCH], 'ongoing': []}}))
            if act.startswith('aun_sp_'):
                return route.fulfill(status=200, content_type='application/json', body='{"success":true,"data":{}}')
        return route.continue_()
    page.route('**/*', handle)
    page.goto(URL[lang], wait_until='domcontentloaded', timeout=90000)
    ok(swapped['n'] == 1, 'the live page arrived and the new form was swapped in')
    page.wait_for_selector('.aun-sp .aun-sp-q', timeout=30000)
    page.mouse.move(5, 5); page.wait_for_timeout(1200)   # let WP Rocket release its delayed scripts
    g = lambda js: page.evaluate(js)

    page.fill('.aun-sp-q', '293133329991'); page.click('.aun-sp-find-btn')
    page.wait_for_selector('.aun-sp-fork', state='visible', timeout=15000)
    page.wait_for_timeout(1100)   # the smooth scroll
    fork = g("(() => { const f = document.querySelector('.aun-sp-fork').getBoundingClientRect(); return [f.top, f.bottom, innerHeight]; })()")
    hdr = g("(() => { const h = document.querySelector('.header-wrapper'); if (!h) return 0; const r = h.getBoundingClientRect(); return getComputedStyle(h).position === 'fixed' || h.classList.contains('stuck') ? r.bottom : 0; })()")
    ok(fork[0] >= hdr - 1 and fork[1] <= fork[2] + 1, 'after Find the whole choice is on screen, clear of the sticky header (top %d, bottom %d of %d, header %d)' % (fork[0], fork[1], fork[2], hdr))

    want = {'en': ('Step 2 of 3', 'What do you need?', 'Tap one to continue.'), 'bn': ('ধাপ ২ / ৩', 'আপনার কী দরকার?', 'এগিয়ে যেতে একটিতে চাপ দিন।')}[lang]
    got = g("['.aun-sp-fork-step', '.aun-sp-fork-h', '.aun-sp-fork-hint'].map(s => document.querySelector(s).textContent.trim())")
    ok(tuple(got) == want, 'a numbered step, the question and the instruction: %s' % ' | '.join(got))
    ok(g("getComputedStyle(document.querySelector('.aun-sp-fork-step')).textTransform") == 'uppercase', '(the step chip is in capitals on purpose)')

    st = g("""[...document.querySelectorAll('.aun-sp-fork-card')].map(c => { const t = c.querySelector('.aun-sp-fork-title'), s = c.querySelector('.aun-sp-fork-sub');
        return [getComputedStyle(t).textTransform, getComputedStyle(s).textTransform, getComputedStyle(t).fontSize, getComputedStyle(t).fontWeight, getComputedStyle(c).marginBottom, Math.round(c.getBoundingClientRect().width)]; })""")
    ok(all(x[0] == 'none' and x[1] == 'none' for x in st), 'theme bug fixed: neither card is forced into CAPITALS (%s)' % [x[:2] for x in st])
    ok(st[0][2:4] == st[1][2:4], 'both titles look the same (button and link): %s / %s' % (st[0][2:4], st[1][2:4]))
    ok(st[0][4] == '0px' and st[0][5] == st[1][5], 'no theme margin under the button, both rows equally wide (%s, %d/%d)' % (st[0][4], st[0][5], st[1][5]))

    ctr = g("""[...document.querySelectorAll('.aun-sp-fork-go')].map(c => { const a = c.getBoundingClientRect(), p = c.querySelector('path').getBoundingClientRect();
        return [Math.abs((a.left + a.width / 2) - (p.left + p.width / 2)), Math.abs((a.top + a.height / 2) - (p.top + p.height / 2)), Math.round(a.width), Math.round(a.height)]; })""")
    ok(len(ctr) == 2 and all(x[0] <= 0.6 and x[1] <= 0.6 for x in ctr), 'the arrow sits dead centre in its circle (off by %s px)' % [(round(x[0], 2), round(x[1], 2)) for x in ctr])
    ok(all(x[2] == x[3] for x in ctr), 'and the circle is a circle (%s)' % [(x[2], x[3]) for x in ctr])
    LOOK = """(sel) => { const c = document.querySelector(sel), s = getComputedStyle(c), go = getComputedStyle(c.querySelector('.aun-sp-fork-go'));
        return [s.borderTopColor, s.borderTopWidth, s.backgroundColor, go.backgroundColor].join(' | '); }"""
    look = lambda sel: page.evaluate(LOOK, sel)
    BLUE = 'rgb(1, 136, 254)'
    if not mobile: page.mouse.move(5, 5); page.wait_for_timeout(300)   # the mouse was left over a row by the Find click
    rest = (look('.aun-sp-choose-parts'), look('.aun-sp-choose-service'))
    ok(rest[0] == rest[1] and BLUE not in rest[0], 'at rest both rows look the SAME, neither blue (owner saw the first one "still selected"): %s' % rest[0])
    picked = lambda: g("[...document.querySelectorAll('.aun-sp-fork-card')].map(c => c.classList.contains('is-picked'))")
    ok(g("document.querySelector('.aun-sp-choose-service').getAttribute('href')").rstrip('/').endswith('send-projector') or 'send' in g("document.querySelector('.aun-sp-choose-service').getAttribute('href')"), 'the service row still goes to the send-for-service page')
    ok(not g("!!document.querySelector('.aun-sp-summary .aun-sp-dealer-note')"), 'the "sold through a dealer, your details below" line is no longer in the found box')

    if not mobile:
        page.hover('.aun-sp-choose-service'); page.wait_for_timeout(250)
        hv = g("(() => { const c = document.querySelector('.aun-sp-choose-service'), s = getComputedStyle(c); return [s.boxShadow, s.borderTopColor, getComputedStyle(c.querySelector('.aun-sp-fork-title')).color]; })()")
        ok('inset' not in hv[0] and hv[1] == BLUE, 'hover: blue border, no dark theme overlay (%s)' % hv[0][:40])
        ok(BLUE in look('.aun-sp-choose-service').split(' | ')[3] and look('.aun-sp-choose-parts') == rest[0],
           'hovering the SECOND row: only it turns blue (arrow fills), the first stays plain')
        page.hover('.aun-sp-choose-parts'); page.wait_for_timeout(250)
        ok(look('.aun-sp-choose-service') == rest[1], 'mouse moves to the first row: the second goes back to plain')
        hv2 = g("getComputedStyle(document.querySelector('.aun-sp-choose-parts .aun-sp-fork-title')).color")
        ok(hv2 == 'rgb(15, 23, 42)', 'hover on the button keeps its dark text (the theme turns button text white): %s' % hv2)
        page.mouse.move(5, 5); page.wait_for_timeout(250)

    if mobile:
        bg = g("getComputedStyle(document.querySelector('.aun-sp-choose-service')).backgroundColor")
        ok(bg == 'rgb(255, 255, 255)', 'phone: no stuck hover colour on the service row (%s)' % bg)
        sw = g("Math.round(document.querySelector('.aun-sp-choose-parts .aun-sp-fork-sub').getBoundingClientRect().width)")
        ok(sw >= 180, 'phone: the explanation runs full width under the title (%dpx, was ~120px)' % sw)
    ok(g('document.documentElement.scrollWidth <= innerWidth + 1'), 'no sideways scrolling')
    page.locator('.aun-sp-found').screenshot(path=os.path.join(SHOTS, '%s-choice.png' % tag))

    # Click the SERVICE row (it opens another page: stop the navigation here, keep the click).
    g("document.addEventListener('click', e => { if (e.target.closest('.aun-sp-choose-service')) e.preventDefault(); }, true)")
    page.click('.aun-sp-choose-service .aun-sp-fork-title'); page.wait_for_timeout(250)
    page.mouse.move(5, 5) if not mobile else None; page.wait_for_timeout(250)
    ok(picked() == [False, True] and BLUE in look('.aun-sp-choose-service') and look('.aun-sp-choose-parts') == rest[0],
       'clicking the SECOND row: it stays blue while its page loads, the first is plain (%s)' % picked())
    page.locator('.aun-sp-found').screenshot(path=os.path.join(SHOTS, '%s-picked-service.png' % tag))
    rocket = g("(() => { let hit = 0; window.addEventListener('pageshow', () => hit++); window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })); return hit; })()")
    print('    (a plain pageshow listener on this page heard the event %d time(s): WP Rocket %s it)' % (rocket, 'leaves' if rocket else 'intercepts'))
    g("window.dispatchEvent(new PageTransitionEvent('pagehide', { persisted: true }))"); page.wait_for_timeout(200)
    ok(picked() == [False, False] and look('.aun-sp-choose-service') == rest[1], 'leaving for the service page clears the pick, so coming BACK shows no row picked')

    # tap the TEXT of the row (not the arrow): the whole row is the button
    page.click('.aun-sp-choose-parts .aun-sp-fork-sub')
    page.wait_for_selector('.aun-sp-parts-panel', state='visible', timeout=5000)
    ok(not page.locator('.aun-sp-fork').is_visible(), 'tapping anywhere on the row opens the parts form and the choice goes away')
    note = page.locator('.aun-sp-parts-panel .aun-sp-dealer-note')
    ok(note.is_visible() and note.evaluate('e => e.getBoundingClientRect().top') < page.locator('.aun-sp-parts-panel legend').first.evaluate('e => e.getBoundingClientRect().top'),
       'the dealer line now opens the details step, above "Delivery details"')
    ok(not errors, 'no script errors' + ('' if not errors else ': %s' % errors[:3]))
    page.wait_for_timeout(700)
    page.locator('.aun-sp-found').screenshot(path=os.path.join(SHOTS, '%s-details.png' % tag))
    ctx.close()

with sync_playwright() as p:
    b = p.chromium.launch(channel='chrome', headless=True)
    for lang, w in (('en', 1366), ('en', 390), ('bn', 390), ('bn', 1366)):
        run(b, lang, w, '%s-%s' % (lang, 'phone' if w < 600 else 'computer'))
    b.close()
print('\n%d passed, %d failed' % (passed, failed))
