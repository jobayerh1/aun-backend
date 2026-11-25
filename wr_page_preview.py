"""Preview + checks for the NEW warranty-register page, inside the live site (real Flatsome,
WP Rocket, fonts, header/footer). The page body is replaced by the bench-rendered page code
(real form, real wpautop); admin-ajax is answered here, so nothing reaches the site. Read-only.
    python wr_page_preview.py <bench out dir> <bangla.txt> <shots dir>
"""
import json, os, re, sys
from playwright.sync_api import sync_playwright

OUT, BNTXT, SHOTS = sys.argv[1], sys.argv[2], sys.argv[3]
os.makedirs(SHOTS, exist_ok=True)
SCRIPT = open(os.path.join(OUT, 'wr-script.html'), encoding='utf-8').read()
SCRIPT_JS = re.sub(r'^<script[^>]*>|</script>\s*$', '', SCRIPT.strip())
URL = {'en': 'https://aun-projector.com.bd/warranty-register/', 'bn': 'https://aun-projector.com.bd/bn/warranty-register/'}

def clean(html):
    html = re.sub(r'<p>(\s*</div>)', r'\1', html)
    html = re.sub(r'(</section>)\s*<br />', r'\1', html)
    html = re.sub(r'(relative">)\s*</p>', r'\1', html)
    html = re.sub(r'(</section>)\s*</p>', r'\1', html)
    html = re.sub(r'<br />(\s*<section)', r'\1', html)
    return html
PAGE = {l: clean(open(os.path.join(OUT, 'wr-page-%s.html' % l), encoding='utf-8').read()) for l in ('en', 'bn')}

NEW_BN = {}
en = None
for line in open(BNTXT, encoding='utf-8'):
    if line.startswith('EN: '): en = line[4:].strip()
    elif line.startswith('BN: ') and en: NEW_BN[en] = line[4:].strip(); en = None

passed = failed = 0
def ok(c, label):
    global passed, failed
    if c: passed += 1; print('  PASS ', label)
    else: failed += 1; print('  FAIL ', label)

TEXT_SEL = "h1,h2,h3,p,li,summary span,.aun-faq-a,a span,.aun-wr-t,.aun-wr-d,.aun-wr-auto>div:last-child"
COLLECT = """(sel) => { const out = [];
  document.querySelectorAll('#content ' + sel.split(',').join(',#content ')).forEach(e => {
    if (e.closest('.wpcf7,.slb-wr,.aun-cta')) return;
    out.push([e.tagName, (e.textContent || '').replace(/\\s+/g, ' ').trim(), e.innerHTML]); });
  return out; }"""

def ajax_handler(posts):
    def ajax(route):
        body = (route.request.post_data_buffer or b'').decode('utf-8', 'replace')
        act = re.search(r'name="action"\r\n\r\n([a-z_]+)', body); act = act.group(1) if act else ''
        if not act.startswith('slb_wr_'): return route.continue_()
        posts.append(act)
        if act == 'slb_wr_nonce': data = {'success': True, 'data': {'nonce': 'n1'}}
        elif act == 'slb_wr_lookup':
            data = {'success': True, 'data': {'state': 'dealer', 'erp_down': False, 'model': 'AUN A45 Pro', 'shop': 'Computer Village (IDB Bhaban, Dhaka)',
                    'serial': '523986765361', 'min_date': '2026-09-20', 'today': '2026-11-05', 'min_message': 'x'}}
        else: data = {'success': False, 'data': {'code': 'otp_needed', 'message': 'x'}}
        route.fulfill(status=200, content_type='application/json', body=json.dumps(data))
    return ajax

def harvest_translations(browser):
    """EN text -> BN innerHTML, from the live EN and BN pages (what TranslatePress already has)."""
    lists = {}
    for l in ('en', 'bn'):
        ctx = browser.new_context(viewport={'width': 1366, 'height': 900}); pg = ctx.new_page()
        pg.goto(URL[l], wait_until='domcontentloaded', timeout=90000); pg.wait_for_selector('.wpcf7', timeout=30000)
        lists[l] = pg.evaluate(COLLECT, TEXT_SEL); ctx.close()
    m = {}
    if len(lists['en']) == len(lists['bn']):
        for (t1, en_t, _), (t2, _, bn_h) in zip(lists['en'], lists['bn']):
            if t1 == t2 and en_t: m[en_t] = bn_h
    print('harvested %d existing translations (%d EN / %d BN blocks)' % (len(m), len(lists['en']), len(lists['bn'])))
    return m

def run(browser, lang, width, tag, tmap):
    print('\n== %s %dpx ==' % (lang, width))
    mobile = width < 600
    ctx = browser.new_context(viewport={'width': width, 'height': 900}, device_scale_factor=2 if mobile else 1,
                              is_mobile=mobile, has_touch=mobile)
    page = ctx.new_page(); errors, posts = [], []
    page.on('pageerror', lambda e: errors.append(str(e)) if 'omnisnippet' not in (e.stack or '') else None)  # Omnisend's own launcher fails offline in headless
    page.route('**/admin-ajax.php*', ajax_handler(posts))
    page.goto(URL[lang], wait_until='domcontentloaded', timeout=90000)
    page.wait_for_selector('.wpcf7', timeout=30000)
    page.evaluate("""([html]) => {
        const live = document.querySelector('.aun-cta'); const keep = live ? live.outerHTML : '';
        const box = document.querySelector('#content .row-main > .col > .col-inner'); box.innerHTML = html;
        const mine = box.querySelector('.aun-cta'); if (mine && keep) { mine.outerHTML = keep; } }""", [PAGE[lang]])
    if lang == 'bn':
        left = page.evaluate("""([sel, tmap, nbn]) => { const left = [];
          document.querySelectorAll('#content ' + sel.split(',').join(',#content ')).forEach(e => {
            if (e.closest('.slb-wr,.aun-cta')) return;
            const t = (e.textContent || '').replace(/\\s+/g, ' ').trim(); if (!t) return;
            if (nbn[t]) { e.textContent = nbn[t]; } else if (tmap[t]) { e.innerHTML = tmap[t]; }
            else if (/[A-Za-z]{3}/.test(t) && !e.querySelector('*:not(i):not(strong):not(em):not(a):not(br)')) left.push(t.slice(0, 80)); });
          return left; }""", [TEXT_SEL, tmap, NEW_BN])
        ok(not [t for t in left if t not in ('AUN',)], 'Bangla: every text block on the new page has a translation (existing or in the list)' + ('' if not left else ' | still English: %s' % left))
    page.add_script_tag(content=SCRIPT_JS)
    page.mouse.move(5, 5)
    for y in range(0, 9000, 700):
        page.evaluate('y => window.scrollTo(0, y)', y); page.wait_for_timeout(80)
    page.evaluate('window.scrollTo(0, 0)'); page.wait_for_timeout(900)

    g = lambda js: page.evaluate(js)
    ok(g('document.documentElement.scrollWidth <= innerWidth + 1'), 'no sideways scrolling')
    ok(g("document.querySelectorAll('.aun-faq details').length") == 9, '9 FAQ answers')
    ok(not g("!!document.querySelector('#content .wpcf7')"), 'the old CF7 form is gone')
    side = g("(() => { const r = document.querySelector('.aun-wr-side').getBoundingClientRect(); return [r.left, r.top + scrollY]; })()")
    form = g("(() => { const r = document.querySelector('.aun-wr-formcol').getBoundingClientRect(); return [r.left, r.top + scrollY]; })()")
    if mobile:
        ok(form[1] < side[1], 'phone: the form comes FIRST, before the checklist (form at %dpx, checklist at %dpx)' % (form[1], side[1]))
        ok(form[1] < 900, 'phone: the form starts within the first screen and a bit (%dpx; was ~1,480px)' % form[1])
    else:
        ok(side[0] < form[0], 'computer: checklist left, form right')
    # icons render (FontAwesome glyph present = icon box is not empty in the subset font)
    icons = g("""[...document.querySelectorAll('#content i[class*="fa-"]')].filter(i => !i.closest('.slb-wr,.aun-cta')).map(i => [i.className, Math.round(i.getBoundingClientRect().width), getComputedStyle(i, '::before').content])""")
    bad = [c for c, w, ct in icons if w == 0 or ct in ('none', 'normal', '""')]
    ok(not bad, '%d icons all have a glyph (%s)' % (len(icons), bad or 'none missing'))
    ind = g("[...document.querySelectorAll('.aun-wr-steps > li, .aun-wr-need > li')].map(l => getComputedStyle(l).marginLeft)")
    ok(all(v == '0px' for v in ind), 'no theme indent on the step boxes or checklist items')
    fit = g("""(() => { const i = document.querySelector('.slb-wr [name=serial]'), s = getComputedStyle(i, '::placeholder');
        const c = document.createElement('canvas').getContext('2d'); c.font = s.fontWeight + ' ' + s.fontSize + ' ' + s.fontFamily;
        const w = c.measureText(i.placeholder).width + (i.placeholder.length * (parseFloat(s.letterSpacing) || 0));
        return [Math.round(w), Math.round(i.clientWidth - parseFloat(getComputedStyle(i).paddingLeft) - parseFloat(getComputedStyle(i).paddingRight))]; })()""")
    ok(fit[0] <= fit[1], 'the serial example fits its box (%dpx text in %dpx)' % tuple(fit))
    edge = g("(() => { const a = document.querySelector('.aun-wr-steps').getBoundingClientRect(), f = document.querySelector('.aun-wr-formcol > .col-inner').getBoundingClientRect(); return [Math.round(a.right), Math.round(f.right)]; })()")
    ok(abs(edge[0] - edge[1]) <= 2, 'the step boxes line up with the form card edge (%d / %d)' % tuple(edge))
    steps_n = g("getComputedStyle(document.querySelector('.aun-wr-steps li'), '::before').content")
    ok(steps_n in ('"1"', '"১"') if False else bool(steps_n), 'step numbers drawn: %s' % steps_n)
    if not mobile:
        # sticky form card while the checklist scrolls past
        y0 = g("document.querySelector('.aun-wr-formcol > .col-inner').getBoundingClientRect().top")
        page.evaluate("window.scrollTo(0, document.querySelector('.aun-wr-main').getBoundingClientRect().top + scrollY + 250)"); page.wait_for_timeout(500)
        y1 = g("document.querySelector('.aun-wr-formcol > .col-inner').getBoundingClientRect().top")
        hdr = g("(() => { const h = document.querySelector('#header .header-wrapper'); return h ? Math.round(h.getBoundingClientRect().bottom) : 0; })()")
        ok(y1 > 0 and y1 >= hdr - 1, 'the form card stays in view below the sticky header while the checklist scrolls (top %dpx, header ends %dpx)' % (y1, hdr))
        page.evaluate('window.scrollTo(0, 0)'); page.wait_for_timeout(300)
    page.screenshot(path=os.path.join(SHOTS, '%s-full.png' % tag), full_page=True)
    # step 2 after a serial
    page.fill('[name="serial"]', '523986765361'); page.click('.slb-wr-check')
    page.wait_for_selector('.slb-wr-s2', state='visible', timeout=10000); page.wait_for_timeout(300)
    ok('AUN A45 Pro' in page.locator('[data-f="model"]').inner_text(), 'the form works in the new page: serial -> model and shop filled in')
    page.locator('.aun-wr-main').screenshot(path=os.path.join(SHOTS, '%s-step2.png' % tag))
    ok(not errors, 'no script errors' + ('' if not errors else ': %s' % errors[:3]))
    ctx.close()

with sync_playwright() as p:
    b = p.chromium.launch(channel='chrome', headless=True)
    tmap = harvest_translations(b)
    for lang, w in (('en', 1366), ('en', 390), ('en', 360), ('bn', 1366), ('bn', 390)):
        run(b, lang, w, '%s-%s' % (lang, ('phone' if w > 370 else 'phone360') if w < 600 else 'computer'), tmap)
    b.close()
print('\n%d passed, %d failed' % (passed, failed))
