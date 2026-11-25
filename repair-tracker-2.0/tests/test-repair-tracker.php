<?php
/**
 * AUN Repair Tracker 2.0 — search detection, the privacy rules, the SMS code, outages.
 * The ERP is the bench stand-in (mu-plugins/zz-repair-erp-mock.php); nothing leaves the bench.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file tests/test-repair-tracker.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok($c, $l) { if ($c) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
function section($t) { echo "\n$t\n"; }
if (!class_exists('SLB_Repair_Tracker') || !function_exists('slb_mock_jobs')) { echo "repair tracker 2.0 or the ERP stand-in is not loaded\n"; exit(1); }

global $wpdb;
$GLOBALS['old_opts'] = get_option('slb_repair_opts', null);
$GLOBALS['ip_n'] = 10;
function wipe() {
    global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%\\_transient\\_%slb\\_erp%' OR option_name LIKE '%\\_transient\\_%slb\\_rt%' OR option_name LIKE '%aun\\_app\\_otp\\_%'");
    wp_cache_flush();
}
/** A fresh visitor (their own rate limits), or the same one again. */
function visitor($new = true) { if ($new) { $GLOBALS['ip_n']++; } $_SERVER['REMOTE_ADDR'] = '203.0.113.' . $GLOBALS['ip_n']; unset($_SERVER['HTTP_CF_CONNECTING_IP']); }
function mode($m) { update_option('slb_mock_erp_mode', $m, false); }
function calls() { wp_cache_flush(); return (int) get_option('slb_mock_erp_calls', 0); }
function find($body) {
    $r = new WP_REST_Request('POST', '/slb/v1/repair/find');
    $r->set_header('content-type', 'application/json');
    $r->set_body(wp_json_encode($body));
    $res = rest_do_request($r);
    return ['http' => $res->get_status()] + (array) $res->get_data();
}
update_option('slb_repair_opts', ['privacy' => 'owner']);
update_option('slb_repair_erp_v', 0, false);
mode('v2'); wipe();

// ---------------------------------------------------------------------------------------
section('One box: what did the customer type?');
$y = (int) current_time('Y');
$cases = [
    ['2026/0112', 'job', '2026/0112'], ['2026-112', 'job', '2026/0112'], ['2026 0112', 'job', '2026/0112'], ['20260112', 'job', '2026/0112'],
    ['২০২৬/০১১২', 'job', '2026/0112'], ['Job sheet: 2026/0112', 'job', '2026/0112'], ['112', 'job', $y . '/0112'], ['#2026/7', 'job', '2026/0007'],
    ['01711222333', 'phone', '01711222333'], ['+880 1711-222333', 'phone', '01711222333'], ['8801711222333', 'phone', '01711222333'], ['০১৭১১২২২৩৩৩', 'phone', '01711222333'], ['1711222333', 'phone', '01711222333'],
    ['293133329991', 'serial', '293133329991'], ['2931 3332 9991', 'serial', '293133329991'], ['ab12345678', 'serial', 'AB12345678'],
    ['hello', '', ''], ['', '', ''], ['<script>', '', ''],
];
$bad = [];
foreach ($cases as $c) { $d = SLB_Repair_Tracker::detect($c[0]); if ($d['type'] !== $c[1] || $d['value'] !== $c[2]) { $bad[] = $c[0] . ' -> ' . $d['type'] . ':' . $d['value']; } }
ok(!$bad, count($cases) . ' ways of typing a job sheet, mobile or serial number are understood' . ($bad ? ' | wrong: ' . implode(', ', $bad) : ''));

// ---------------------------------------------------------------------------------------
section('A job sheet number alone: the status, nothing private');
visitor();
$r = find(['q' => '2026-112']);
$j = $r['job'] ?? [];
ok(!empty($r['ok']) && 'public' === ($j['view'] ?? '') && '2026/0112' === ($j['no'] ?? ''), 'found from "2026-112", as the public view');
ok(!isset($j['name']) && !isset($j['order']) && !isset($j['photos']) && !isset($j['cost']), 'no name, order number, cost or photos');
ok('••••9991' === ($j['serial'] ?? ''), 'the serial shows its last 4 only: ' . ($j['serial'] ?? ''));
ok(false === strpos(wp_json_encode($r), '222333') && false === strpos(wp_json_encode($r), 'karim@'), 'the customer\'s mobile number and email are nowhere in the answer, not even inside a note');
ok(false !== strpos($j['log'][0]['note'] ?? '', '017•••••333') && false !== strpos($j['log'][0]['note'], 'DA200826WQJCJ5'), 'the note keeps its text and courier ID, with the number written as 017•••••333');
ok(3 === ($j['stage'] ?? 0) && 'wait' === ($j['tone'] ?? '') && false !== strpos($j['explain'] ?? '', 'on its way'), 'plain words for the status: "' . ($j['explain'] ?? '') . '" (step 3 of 5)');
ok('28 Nov 2026' === ($j['due'] ?? '') && '2 Nov 2026, 11:05 am' === ($j['received'] ?? ''), 'dates read like dates: received ' . ($j['received'] ?? '') . ', expected by ' . ($j['due'] ?? ''));
ok(!empty($r['gate']['last4']), 'and it offers the "last 4 digits" step');
$bn = find(['q' => '2026/0112', 'lang' => 'bn']);
ok(false !== strpos($bn['job']['explain'] ?? '', 'পার্টস') && '২৮ নভেম্বর ২০২৬' === ($bn['job']['due'] ?? ''), 'Bangla: ' . ($bn['job']['explain'] ?? '') . ' / ' . ($bn['job']['due'] ?? ''));

section('The last 4 digits of the mobile number open it');
$w = find(['q' => '2026/0112', 'last4' => '0000']);
ok(empty($w['ok']) && 'last4_wrong' === ($w['code'] ?? '') && 4 === ($w['left'] ?? 0) && empty($w['job']), 'wrong digits: refused, 4 tries left, no data');
$g = find(['q' => '2026/0112', 'last4' => '২৩৩৩']);
$f = $g['job'] ?? [];
ok(!empty($g['ok']) && 'full' === ($f['view'] ?? '') && 'Karim Uddin' === ($f['name'] ?? '') && 'SLA001234' === ($f['order'] ?? '') && '293133329991' === ($f['serial'] ?? ''), 'right digits (typed in Bangla): name, order number and full serial');
ok('৳ 2,500' === ($f['cost'] ?? '') && 2 === count($f['photos'] ?? []), 'cost ' . ($f['cost'] ?? '') . ' and 2 photos (the PDF attachment is left out)');
ok(false !== strpos($f['log'][0]['note'] ?? '', '01711222333'), 'the owner sees their own note in full');
ok(false === strpos(wp_json_encode($g), '+880 1711'), 'the ERP\'s copy of the mobile number still never reaches the browser');
$tok = (string) ($g['token'] ?? '');
ok('' !== $tok, 'and a "remembered on this phone" token is issued');
visitor();
$again = find(['q' => '2026/0112', 'tok' => [$tok]]);
ok('full' === ($again['job']['view'] ?? ''), 'next visit (even from another network): open at once, no digits asked');
$other = find(['q' => '2026/0105', 'tok' => [$tok]]);
ok('public' === ($other['job']['view'] ?? ''), 'that token does not open another customer\'s job');
$forged = find(['q' => '2026/0105', 'tok' => [preg_replace('/\.[a-f0-9]+$/', '.' . str_repeat('a', 32), $tok), 'x.y', 123]]);
ok('public' === ($forged['job']['view'] ?? ''), 'a forged token opens nothing');
visitor();
for ($i = 0; $i < 5; $i++) { $l = find(['q' => '2026/0105', 'last4' => '111' . $i]); }
$l6 = find(['q' => '2026/0105', 'last4' => '8777']);
ok('last4_locked' === ($l6['code'] ?? ''), 'guessing: after 5 wrong tries the job locks for an hour, even for the right digits');

section('The SMS link, a serial number');
visitor();
$sl = find(['q' => '2026/0112', 'sn' => '293133329991']);
ok('full' === ($sl['job']['view'] ?? '') && !empty($sl['token']), 'link with job number + serial: opens in full, no typing');
$sw = find(['q' => '2026/0112', 'sn' => '293133329990']);
ok('public' === ($sw['job']['view'] ?? ''), 'link with a wrong serial: the status only');
$se = find(['q' => '2931 3332 9991']);
ok('public' === ($se['job']['view'] ?? '') && '2026/0112' === ($se['job']['no'] ?? '') && 'serial' === ($se['kind'] ?? ''), 'a serial number alone finds the job, as the public view');
$nf = find(['q' => '2026/9999']);
ok(empty($nf['ok']) && 'not_found' === ($nf['code'] ?? ''), 'unknown job: "not found"');
$inv = find(['q' => 'hello there']);
ok('invalid' === ($inv['code'] ?? ''), 'nonsense: asked to enter a job sheet, mobile or serial number');

section('A mobile number: an SMS code, then every repair of that number');
visitor(); $GLOBALS['sms'] = 0;
$none = find(['q' => '01700000000']);
ok('not_found' === ($none['code'] ?? '') && empty($none['dev_otp']), 'a number with no repair: "not found", and NO code is sent to it');
$o = find(['q' => '+880 1711 222333']);
ok(empty($o['ok']) && 'otp_sent' === ($o['code'] ?? '') && '01711222333' === ($o['phone'] ?? '') && empty($o['job']), 'a number with repairs: a code is sent, nothing shown yet');
$code = (string) ($o['dev_otp'] ?? '');
ok('' !== $code && (int) ($o['length'] ?? 0) === strlen($code), 'the code box matches the site\'s code length (' . ($o['length'] ?? '?') . ')');
$wrong = find(['q' => '01711222333', 'otp' => str_repeat('0' === $code[0] ? '1' : '0', strlen($code))]);
ok('otp_wrong' === ($wrong['code'] ?? '') && empty($wrong['job']), 'a wrong code: refused');
$v = find(['q' => '01711222333', 'otp' => $code]);
ok(!empty($v['ok']) && 'full' === ($v['job']['view'] ?? '') && '2026/0112' === ($v['job']['no'] ?? ''), 'the right code: the newest repair, in full');
ok(2 === count($v['jobs'] ?? []) && '2026/0098' === ($v['jobs'][1]['no'] ?? '') && !empty($v['jobs'][1]['done']), 'and BOTH repairs of this number are listed (before: only the last one)');
$ptok = (string) ($v['token'] ?? '');
$pick = find(['q' => '01711222333', 'tok' => [$ptok], 'job' => '2026/0098']);
ok('2026/0098' === ($pick['job']['no'] ?? '') && 'full' === ($pick['job']['view'] ?? '') && 6 === ($pick['job']['stage'] ?? 0), 'picking the older one opens it (completed), with no new code');
$steal = find(['q' => '01711222333', 'tok' => [$ptok], 'job' => '2026/0105']);
ok('2026/0112' === ($steal['job']['no'] ?? ''), 'asking for someone else\'s job through "my list" is ignored');
visitor();
$mine = find(['q' => '2026/0098', 'tok' => [$ptok]]);
$notmine = find(['q' => '2026/0105', 'tok' => [$ptok]]);
ok('full' === ($mine['job']['view'] ?? '') && 'public' === ($notmine['job']['view'] ?? ''), 'a confirmed number opens its own job sheets in full, and only its own');

section('Parts we replaced');
visitor();
$pp = find(['q' => '2026/0098']); $pb = find(['q' => '2026/0098', 'lang' => 'bn']); $p0 = find(['q' => '2026/0112']);
$pt = $pp['job']['parts'] ?? [];
ok(['LCD Panel 4.5 inch:1:part', 'Cooling Fan - 12V:2:part', 'Power Board:1:part', 'Service Charge - Free:1:service'] === array_map(function ($x) { return $x['name'] . ':' . $x['qty'] . ':' . $x['kind']; }, $pt), 'the lines added on the job sheet, with quantity: parts marked as parts, the service charge as service; a nameless line is left out');
ok(false !== strpos($pt[0]['img'] ?? '', 'd=img') && false !== strpos($pt[0]['img'], 'w=120') && false !== strpos($pt[0]['img'], 'lcd%20panel.jpg'), 'a part with a PRODUCT picture: a small signed thumbnail address from the product folder');
ok(false !== strpos($pt[1]['img'] ?? '', 'fan12v.jpg') && false === strpos($pt[1]['img'], 'd=img'), 'a part with its VARIATION\'s own picture: from the media folder');
ok('' === ($pt[2]['img'] ?? 'x') && '' === ($pt[3]['img'] ?? 'x'), 'no picture in the ERP (and the service charge): no address, the icon stays');
ok(false === strpos(wp_json_encode($pt), 'erp.test'), 'the ERP\'s own address never reaches the browser');
parse_str((string) parse_url($pt[0]['img'], PHP_URL_QUERY), $iq);
$bad = new WP_REST_Request('GET', '/slb/v1/repair-image'); $bad->set_query_params(['f' => $iq['f'], 'w' => 120, 'sig' => $iq['sig']]);
ok(403 === rest_do_request($bad)->get_status(), 'a product-folder signature does not open the same file name in the other folder');
ok('২' === ($pb['job']['parts'][1]['qty'] ?? ''), 'Bangla page: the quantity in Bangla digits');
ok([] === ($p0['job']['parts'] ?? null), 'a job with no parts added: no list');

section('Reading one job after another');
visitor(); $views = [];
for ($i = 1; $i <= 8; $i++) { $x = find(['q' => '2026/' . str_pad((string) $i, 4, '0', STR_PAD_LEFT)]); $views[] = !empty($x['confirm']) ? 'ask' : (isset($x['job']) ? 'status' : '?'); }
ok(array_slice($views, 0, 6) === array_fill(0, 6, 'status') && 'ask' === $views[6] && 'ask' === $views[7], 'one address gets 6 different jobs a day by number alone; the 7th asks for proof and shows nothing (' . implode(',', $views) . ')');
$re = find(['q' => '2026/0003']);
ok(isset($re['job']), 'a job already seen today still opens (a customer re-checking is never blocked)');
visitor(false); $n = 0; $last = [];
for ($i = 0; $i < 14; $i++) { $last = find(['q' => '2026/0003']); if (429 === $last['http']) { $n++; } }
ok($n >= 1 && 'rate' === ($last['code'] ?? ''), 'more than 12 searches a minute from one address: slowed down');
$_SERVER['HTTP_CF_CONNECTING_IP'] = '8.8.8.8';
$sp = find(['q' => '2026/0003']);
ok(429 === $sp['http'], 'a made-up "CF-Connecting-IP" header does not reset the limit (it used to)');
unset($_SERVER['HTTP_CF_CONNECTING_IP']);

section('Setting: "anyone who has the number"');
update_option('slb_repair_opts', ['privacy' => 'open']); visitor();
$op = find(['q' => '2026/0112']);
ok('full' === ($op['job']['view'] ?? '') && empty($op['gate']), 'switched to open: the number alone shows everything, as before 2.0');
update_option('slb_repair_opts', ['privacy' => 'owner']);

section('When the ERP is unwell');
wipe(); visitor(); mode('v2');
$fresh = find(['q' => '2026/0112']);
// Forget the 2-minute answers, keep the long-lived "last good" copies.
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%\\_transient\\_slb\\_erp\\_%' AND option_name NOT LIKE '%stale%'"); wp_cache_flush();
mode('down'); $c0 = calls();
$st = find(['q' => '2026/0112']);
ok(!empty($st['ok']) && !empty($st['stale']) && 'Parts In Transit' === ($st['job']['status'] ?? ''), 'ERP unreachable: the last good answer is shown, marked as possibly out of date');
$c1 = calls();
$st2 = find(['q' => '2026/0112']); $dn = find(['q' => '2026/0105']);
ok(calls() === $c1 && !empty($st2['stale']) && 'down' === ($dn['code'] ?? ''), 'for the next 30 seconds nobody waits on the ERP again (0 more calls): saved copy, or a clear "try again shortly"');
ok($c1 - $c0 === 2, 'the failing call itself was tried twice, then given up');
foreach (['500' => 'a server error', '401' => 'a refused key', 'html' => 'a web page instead of data'] as $m => $what) {
    wipe(); visitor(); mode($m);
    $e = find(['q' => '2026/0112']);
    ok(empty($e['ok']) && 'down' === ($e['code'] ?? '') && false === stripos((string) ($e['message'] ?? ''), 'unauthor') && false === stripos((string) ($e['message'] ?? ''), 'server error'), "the ERP answering with $what is an outage, not an answer shown to the customer");
}
wipe(); visitor(); mode('v2'); $c = calls();
find(['q' => '2026/9999']); find(['q' => '2026/9999']);
ok(calls() - $c === 1, '"not found" is remembered for a moment: asked twice, the ERP was asked once');

section('With the OLD ERP file (before the new one is uploaded)');
wipe(); visitor(); mode('v1'); update_option('slb_repair_erp_v', 0, false);
$o1 = find(['q' => '2026/0112']);
ok('public' === ($o1['job']['view'] ?? '') && empty($o1['gate']['last4']) && 'Parts In Transit' === ($o1['job']['log'][0]['status'] ?? ''), 'a job sheet number still shows the status and updates; the "last 4 digits" step is simply not offered');
$o2 = find(['q' => '2026/0112', 'last4' => '2333']);
ok('last4_wrong' === ($o2['code'] ?? ''), 'and digits cannot be guessed against it');
$o3 = find(['q' => '01555000111']);
ok('otp_sent' === ($o3['code'] ?? ''), 'a number the ERP stores as 8801... is still found (the tracker tries each spelling)');
$o4 = find(['q' => '01555000111', 'otp' => (string) ($o3['dev_otp'] ?? '')]);
ok('full' === ($o4['job']['view'] ?? '') && 'Rafiq Islam' === ($o4['job']['name'] ?? '') && empty($o4['jobs']), 'with the SMS code it opens in full');

section('The old address (pages cached before 2.0) and photos');
wipe(); visitor(); mode('v2');
$lr = new WP_REST_Request('GET', '/slb/v1/repair-status'); $lr->set_query_params(['search_by' => 'job_sheet', 'query' => '2026/0112']);
$ld = (array) rest_do_request($lr)->get_data();
ok(!empty($ld['success']) && '' === ($ld['data']['customer_name'] ?? 'x') && [] === ($ld['data']['documents'] ?? null) && '••••9991' === ($ld['data']['serial_number'] ?? ''), 'old script: gets the status, with no name, no photos, serial hidden');
$lm = new WP_REST_Request('GET', '/slb/v1/repair-status'); $lm->set_query_params(['search_by' => 'mobile', 'query' => '01711222333']);
$lmd = (array) rest_do_request($lm)->get_data();
ok(empty($lmd['success']) && empty($lmd['data']), 'old script by mobile number: told to reload, nothing shown');
$ls = new WP_REST_Request('GET', '/slb/v1/repair-status'); $ls->set_query_params(['search_by' => 'serial', 'query' => '293133329991']);
ok(empty(((array) rest_do_request($ls)->get_data())['success']), 'search types the form never offered are no longer passed to the ERP');
$im = new WP_REST_Request('GET', '/slb/v1/repair-image'); $im->set_query_params(['f' => '1762000001_111_front.jpg', 'w' => 360, 'sig' => 'aaaaaaaaaaaaaaaaaaaaaaaa']);
ok(403 === rest_do_request($im)->get_status(), 'a photo address without this site\'s signature is refused (it used to fetch any image from the ERP)');
$im2 = new WP_REST_Request('GET', '/slb/v1/repair-image'); $im2->set_query_params(['file' => '1762000001_111_front.jpg']);
ok(403 === rest_do_request($im2)->get_status(), 'the old unsigned photo address is refused too');

// ---------------------------------------------------------------------------------------
wipe(); mode('v2');
if (null === $GLOBALS['old_opts']) { delete_option('slb_repair_opts'); } else { update_option('slb_repair_opts', $GLOBALS['old_opts']); }
echo "\n== repair-tracker: {$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";
