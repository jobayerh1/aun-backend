"""AUN Repair Tracker 2.3.0 — the repair quotation, checked INSIDE the live /repair-status/ page
(real Flatsome + WP Rocket). The page arrives from the live site (read only); the tracker in it is
swapped for the bench-rendered 2.3.0, and every search / answer / photo is handled by the REAL plugin
code on the bench (rt-bridge.php) against the bench ERP stand-in. Nothing reaches the live ERP.
    python rt_quote_check.py <shots dir>
"""
import json, os, re, subprocess, sys
from urllib.parse import unquote
from playwright.sync_api import sync_playwright
sys.stdout.reconfigure(encoding='utf-8')

SHOTS = sys.argv[1]; os.makedirs(SHOTS, exist_ok=True)
BENCH = r'C:\Users\Jobayer Hossain\wp-local'
OUT = os.path.join(BENCH, 'tests', 'out')
LIVE = 'https://aun-projector.com.bd'
SN = '293133329991'
passed = failed = 0
def ok(c, label):
    global passed, failed
    if c: passed += 1; print('  PASS ', label)
    else: failed += 1; print('  FAIL ', label)

def cli(script, env=None, eval_code=None):
    e = dict(os.environ); e.update(env or {})
    args = ['php', '-c', 'php.ini', 'wp-cli.phar', '--path=site'] + (['eval', eval_code] if eval_code else ['eval-file', 'tests/' + script]) + ['--skip-themes']
    return subprocess.run(args, cwd=BENCH, env=e, capture_output=True).stdout

def state(st, via=None):
    cli(None, eval_code="update_option('slb_mock_quote', ['id' => 501, 'state' => '%s', 'via' => %s, 'decided_at' => %s, 'reason' => ''], false); update_option('slb_mock_quote_posts', [], false); global $wpdb; $wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%%\\\\_transient\\\\_%%slb%%'\");"
        % (st, "'%s'" % via if via else 'null', "'2026-11-12 11:30:00'" if st != 'waiting' else 'null'))

for lang in ('en', 'bn'):
    subprocess.run(['php', '-c', 'php.ini', 'wp-cli.phar', '--path=site', 'eval-file', 'tests/dump-repair-tracker.php', '--skip-themes'], cwd=BENCH, env=dict(os.environ, RT_LANG=lang), capture_output=True)
SCRIPT = open(os.path.join(OUT, 'rt-script.html'), encoding='utf-8').read()

def swap(html, new):
    i = html.find('<div class="slb-rt ')
    if i < 0: i = html.find('<div class="slb-repair-wrap">')
    if i < 0: return None
    depth = 0
    for m in re.finditer(r'<div\b|</div>', html[i:]):
        depth += 1 if m.group(0) == '<div' else -1
        if depth == 0:
            html = html[:i] + new + html[i + m.end():]; break
    html = re.sub(r'<script[^>]*id="slb-repair-tracker-js"[^>]*>.*?</script>', '', html, flags=re.S)
    html = re.sub(r'<style[^>]*id="slb-rt-css"[^>]*>.*?</style>', '', html, count=1, flags=re.S) if html.count('id="slb-rt-css"') > 1 else html
    return html.replace('</body>', SCRIPT + '</body>')

ip_n = [60]
def context(browser, lang, width):
    ip_n[0] += 1; ip = '198.51.100.%d' % ip_n[0]
    mobile = width < 600
    ctx = browser.new_context(viewport={'width': width, 'height': 860}, device_scale_factor=2 if mobile else 1, is_mobile=mobile, has_touch=mobile)
    form = open(os.path.join(OUT, 'rt-form-%s.html' % lang), encoding='utf-8').read().replace('http://127.0.0.1:8080', LIVE)
    st = {'swapped': 0, 'quotes': []}
    def handle(route):
        req = route.request; url = req.url
        if req.resource_type == 'document' and '/repair-status/' in url:
            r = route.fetch(); body = swap(r.text(), form)
            if body is None: return route.fulfill(response=r)
            st['swapped'] += 1
            return route.fulfill(status=200, content_type='text/html; charset=utf-8', body=body)
        for name in ('find', 'quote'):
            if ('/slb/v1/repair/' + name) in url and req.method == 'POST':
                body = json.loads(req.post_data or '{}')
                if name == 'quote': st['quotes'].append(body)
                raw = cli('rt-bridge.php', {'RT_CALL': json.dumps({'route': name, 'ip': ip, 'body': body})})
                d = json.loads(raw.split(b'@@JSON@@')[-1].decode('utf-8'))
                return route.fulfill(status=d['status'], content_type='application/json', body=json.dumps(d['data']).replace('http:\\/\\/127.0.0.1:8080', LIVE.replace('/', '\\/')))
        if '/slb/v1/repair-image' in url:
            q = dict(re.findall(r'[?&]([a-z]+)=([^&]*)', url))
            raw = cli('rt-bridge.php', {'RT_CALL': json.dumps({'route': 'image', 'ip': ip, 'query': {k: unquote(v) for k, v in q.items()}})})
            img = raw.split(b'@@IMG@@')[-1]
            if img[:3] == b'ERR' or not img: return route.fulfill(status=403, body='')
            return route.fulfill(status=200, content_type='image/jpeg', body=img)
        return route.continue_()
    ctx.route('**/*', handle)
    ctx.add_init_script("try{localStorage.clear()}catch(e){}; document.addEventListener('DOMContentLoaded',function(){var s=document.createElement('style');s.textContent='#aun-cb-pop,.aun-cb-pop{display:none!important}';document.head.appendChild(s)});")
    return ctx, st

with sync_playwright() as p:
    b = p.chromium.launch(channel='chrome', headless=True)

    # --- the SMS link: the owner sees the quotation and approves it
    state('waiting')
    ctx, st = context(b, 'en', 1280)
    pg = ctx.new_page(); errs = []
    pg.on('pageerror', lambda e: None if 'Failed to fetch' in str(e) else errs.append(str(e)))  # the live site's Omnisend script; every fetch of ours has its own catch
    pg.goto(LIVE + '/repair-status/?job=2026/0112&sn=' + SN, wait_until='domcontentloaded'); pg.wait_for_selector('.slb-rt-quote', timeout=60000); pg.wait_for_timeout(1500)
    card = pg.inner_text('.slb-rt-quote')
    ok(st['swapped'] == 1, 'the live page arrived and carries the bench tracker 2.3.0')
    ok('Repair quotation' in card and 'Waiting for your answer' in card and '৳ 5,801' in card and 'Please answer by 23 Nov 2026.' in card, 'quotation card: state, total ৳ 5,801, the date to answer by')
    ok('Covered by warranty' in card and 'Free' in card and '2 × ৳ 650.50' in card and 'From our technician' in card, 'lines: "2 × ৳ 650.50", the covered part "Free", the technician note')
    ok(pg.locator('.slb-rt-quote').evaluate('e => e.getBoundingClientRect().top') < pg.locator('.slb-rt-main').evaluate('e => e.getBoundingClientRect().bottom') + 40, 'the card sits right under the status (the action comes first)')
    ok(pg.locator('.slb-rt-quote .slb-rt-part-ic.has-img img').count() == 1, 'the part picture is shown')
    pg.screenshot(path=os.path.join(SHOTS, 'quote-waiting-desktop.png'), full_page=True)
    pg.click('.slb-rt-qyes'); pg.wait_for_timeout(300)
    ok(pg.is_visible('.slb-rt-qconfirm') and 'Approve the repair for ৳ 5,801?' in pg.inner_text('.slb-rt-qconfirm') and not pg.is_visible('.slb-rt-qmain'), 'Approve asks once more, with the total')
    pg.click('.slb-rt-qconfirm .slb-rt-qback'); pg.wait_for_timeout(200)
    ok(pg.is_visible('.slb-rt-qmain') and not st['quotes'], 'Go back: nothing sent')
    pg.click('.slb-rt-qyes'); pg.wait_for_timeout(200)
    pg.screenshot(path=os.path.join(SHOTS, 'quote-confirm.png'))
    pg.click('.slb-rt-qconfirm .slb-rt-qgo'); pg.wait_for_selector('.slb-rt-quote.is-approved', timeout=60000); pg.wait_for_timeout(800)
    card = pg.inner_text('.slb-rt-quote')
    ok(len(st['quotes']) == 1 and st['quotes'][0].get('decision') == 'approve' and st['quotes'][0].get('quote') == 501 and st['quotes'][0].get('sn') == SN, 'Yes, approve: ONE answer sent (quote 501, approve, the link\'s serial as proof)')
    ok('Thank you! Your approval is saved.' in card and 'Approved' in card and 'You approved this on 10 Nov 2026' in card and not pg.locator('.slb-rt-qyes').count(), 'the card turns green: thanks, "You approved this on 10 Nov 2026", no more buttons')
    ok('Repair in Progress' in pg.inner_text('.slb-rt-main') or 'repair is under way' in pg.inner_text('.slb-rt-main'), 'the status above follows (repair in progress)')
    pg.screenshot(path=os.path.join(SHOTS, 'quote-approved.png'), full_page=True)
    pg.locator('.slb-rt-quote').screenshot(path=os.path.join(SHOTS, 'card-desktop-approved.png'))
    ok(not errs, 'no script errors' + (': ' + '; '.join(errs) if errs else ''))
    ctx.close()

    # --- phone: declining with a reason
    state('waiting')
    ctx, st = context(b, 'en', 390)
    pg = ctx.new_page(); errs = []
    pg.on('pageerror', lambda e: None if 'Failed to fetch' in str(e) else errs.append(str(e)))  # the live site's Omnisend script; every fetch of ours has its own catch
    pg.goto(LIVE + '/repair-status/?job=2026/0112&sn=' + SN, wait_until='domcontentloaded'); pg.wait_for_selector('.slb-rt-quote', timeout=60000); pg.wait_for_timeout(1500)
    ok(pg.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'), 'phone (390 px): nothing wider than the screen')
    w = pg.locator('.slb-rt-qyes').evaluate('e => [Math.round(e.getBoundingClientRect().width), Math.round(e.parentNode.getBoundingClientRect().width), Math.round(e.closest(".slb-rt-card").getBoundingClientRect().width), innerWidth]')
    ok(abs(w[0] - w[1]) <= 1, 'phone: the buttons take the full width of the card (%s)' % w)
    pg.locator('.slb-rt-quote').scroll_into_view_if_needed()
    pg.screenshot(path=os.path.join(SHOTS, 'quote-waiting-phone.png'), full_page=False)
    pg.locator('.slb-rt-quote').screenshot(path=os.path.join(SHOTS, 'card-phone-waiting.png'))
    pg.click('.slb-rt-qno'); pg.wait_for_timeout(300)
    pg.fill('.slb-rt-qwhy', 'Too expensive for me now.')
    pg.screenshot(path=os.path.join(SHOTS, 'quote-decline-phone.png'), full_page=False)
    pg.click('.slb-rt-qdecline .slb-rt-qgo'); pg.wait_for_selector('.slb-rt-quote.is-declined', timeout=60000); pg.wait_for_timeout(600)
    ok(st['quotes'] and st['quotes'][-1].get('decision') == 'decline' and st['quotes'][-1].get('reason') == 'Too expensive for me now.', 'Decline with a reason: sent once, with the reason')
    ok('team will contact you' in pg.inner_text('.slb-rt-quote') and 'Declined' in pg.inner_text('.slb-rt-quote'), 'declined: "our team will contact you about your projector"')
    ok(not errs, 'no script errors (phone)' + (': ' + '; '.join(errs) if errs else ''))
    ctx.close()

    # --- a stranger with the job number only; then Bangla; then closed for no answer
    state('waiting')
    ctx, st = context(b, 'en', 1280)
    pg = ctx.new_page()
    pg.goto(LIVE + '/repair-status/?job=2026/0112', wait_until='domcontentloaded'); pg.wait_for_selector('.slb-rt-main', timeout=60000); pg.wait_for_timeout(1500)
    q = pg.inner_text('.slb-rt-quote') if pg.locator('.slb-rt-quote').count() else ''
    ok('waiting for your approval' in q and '৳' not in q and not pg.locator('.slb-rt-qyes').count(), 'job number only: "a quotation is waiting, confirm it is yours" - no amounts, no buttons')
    ctx.close()
    ctx, st = context(b, 'bn', 1280)
    pg = ctx.new_page()
    pg.goto(LIVE + '/bn/repair-status/?job=2026/0112&sn=' + SN, wait_until='domcontentloaded'); pg.wait_for_selector('.slb-rt-quote', timeout=60000); pg.wait_for_timeout(1500)
    card = pg.inner_text('.slb-rt-quote')
    ok('মেরামতের কোটেশন' in card and '৳ ৫,৮০১' in card and 'অনুমোদন দিন' in card, 'Bangla page: heading, ৳ ৫,৮০১ and the Approve button in Bangla')
    pg.screenshot(path=os.path.join(SHOTS, 'quote-waiting-bn.png'), full_page=True)
    pg.locator('.slb-rt-quote').screenshot(path=os.path.join(SHOTS, 'card-bn-waiting.png'))
    ctx.close()
    state('declined', 'no_answer')
    ctx, st = context(b, 'en', 1280)
    pg = ctx.new_page()
    pg.goto(LIVE + '/repair-status/?job=2026/0112&sn=' + SN, wait_until='domcontentloaded'); pg.wait_for_selector('.slb-rt-quote', timeout=60000); pg.wait_for_timeout(1500)
    card = pg.inner_text('.slb-rt-quote')
    ok('Closed: no answer' in card and 'We did not hear from you by 12 Nov 2026' in card and not pg.locator('.slb-rt-qyes').count(), 'closed for no answer: says so, no buttons')
    ctx.close()
    state('waiting')
    b.close()
print('\n== repair-tracker quotation page: %d passed, %d failed' % (passed, failed))
