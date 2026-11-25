<?php
/**
 * AUN Repair Tracker 2.3.0 — repair quotations: who sees them, who may answer, what reaches the ERP.
 * The ERP is the bench stand-in (mu-plugins/zz-repair-erp-mock.php): job 2026/0112 has quotation 501.
 *
 * Run:  cd ~/wp-local && php -c php.ini wp-cli.phar --path=site eval-file tests/test-repair-tracker-quote.php --skip-themes
 */
$GLOBALS['g_pass'] = 0; $GLOBALS['g_fail'] = 0;
function ok($c, $l) { if ($c) { $GLOBALS['g_pass']++; echo "  PASS  $l\n"; } else { $GLOBALS['g_fail']++; echo "  FAIL  $l\n"; } }
function section($t) { echo "\n$t\n"; }
if (!class_exists('SLB_Repair_Tracker') || !function_exists('slb_mock_quote_post')) { echo "tracker 2.3.0 or the ERP stand-in (with quotations) is not loaded\n"; exit(1); }

global $wpdb;
$GLOBALS['ip_n'] = 40;
function wipe() {
    global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%\\_transient\\_%slb\\_erp%' OR option_name LIKE '%\\_transient\\_%slb\\_rt%'");
    wp_cache_flush();
}
function visitor() { $GLOBALS['ip_n']++; $_SERVER['REMOTE_ADDR'] = '198.51.100.' . $GLOBALS['ip_n']; }
function reset_quote($state = 'waiting') { update_option('slb_mock_quote', ['id' => 501, 'state' => $state, 'decided_at' => null, 'reason' => ''], false); update_option('slb_mock_quote_posts', [], false); delete_option('slb_mock_quote_mode'); update_option('slb_mock_erp_mode', 'v2', false); wipe(); }
function rest($route, $body) {
    $r = new WP_REST_Request('POST', $route);
    $r->set_header('content-type', 'application/json');
    $r->set_body(wp_json_encode($body));
    $res = rest_do_request($r);
    return ['http' => $res->get_status()] + (array) $res->get_data();
}
function posts() { wp_cache_flush(); return (array) get_option('slb_mock_quote_posts', []); }
$SN = '293133329991';
$old_opts = get_option('slb_repair_opts', null);
update_option('slb_repair_opts', ['privacy' => 'owner']);

// ---------------------------------------------------------------------------------------
section('Who sees the quotation');
reset_quote(); visitor();
$r = rest('/slb/v1/repair/find', ['q' => '2026/0112']);
$j = $r['job'] ?? [];
ok('public' === ($j['view'] ?? '') && ($j['quote'] ?? null) === ['waiting' => true], 'a job number alone: only "a quotation is waiting" (no lines, no prices, no id)');
ok(false === strpos(wp_json_encode($r), '5,801') && false === strpos(wp_json_encode($r), 'LCD burnt'), '...the amounts and the technician note are nowhere in the answer');
$r = rest('/slb/v1/repair/find', ['q' => '2026/0112', 'sn' => $SN]);
$j = $r['job'] ?? []; $q = $j['quote'] ?? [];
$tok = (string) ($r['token'] ?? '');
ok('full' === ($j['view'] ?? '') && 501 === ($q['id'] ?? 0) && 'waiting' === ($q['state'] ?? '') && '' !== $tok, 'the SMS link (job + serial): the whole quotation, and a token for this phone');
ok(4 === count($q['lines'] ?? []) && '৳ 5,801' === ($q['total'] ?? '') && '৳ 650.50' === ($q['lines'][1]['each'] ?? '') && '2' === ($q['lines'][1]['qty'] ?? '') && '৳ 1,301' === ($q['lines'][1]['total'] ?? ''), 'lines with quantity, price each and line total; total ৳ 5,801');
ok(!empty($q['lines'][2]['covered']) && 'service' === ($q['lines'][3]['kind'] ?? '') && false !== strpos((string) ($q['lines'][0]['img'] ?? ''), 'repair-image') && '' === ($q['lines'][3]['img'] ?? 'x'), 'covered line flagged; the service line keeps its icon; a part picture becomes a signed thumbnail');
ok('23 Nov 2026' === ($q['by'] ?? '') && false !== strpos($q['note'] ?? '', 'LCD burnt'), 'the date to answer by (' . ($q['by'] ?? '') . ') and the technician note');
$r = rest('/slb/v1/repair/find', ['q' => '2026/0112', 'sn' => $SN, 'lang' => 'bn']);
ok('৳ ৫,৮০১' === ($r['job']['quote']['total'] ?? ''), 'Bangla page: Bangla digits (' . ($r['job']['quote']['total'] ?? '') . ')');

// ---------------------------------------------------------------------------------------
section('Who may answer');
reset_quote(); visitor();
$r = rest('/slb/v1/repair/quote', ['q' => '2026/0112', 'quote' => 501, 'decision' => 'approve']);
ok('verify' === ($r['code'] ?? '') && !posts(), 'no proof at all: asked to confirm it is theirs; NOTHING sent to the ERP');
$r = rest('/slb/v1/repair/quote', ['q' => '2026/0112', 'sn' => '293133329990', 'quote' => 501, 'decision' => 'approve']);
ok('verify' === ($r['code'] ?? '') && !posts(), 'a wrong serial: refused, nothing sent');
$r = rest('/slb/v1/repair/quote', ['q' => '2026/0112', 'tok' => ['forged.0123456789abcdef0123456789abcdef'], 'quote' => 501, 'decision' => 'approve']);
ok('verify' === ($r['code'] ?? '') && !posts(), 'a forged token: refused, nothing sent');
$r = rest('/slb/v1/repair/quote', ['q' => '2026/0098', 'tok' => [$tok], 'quote' => 501, 'decision' => 'approve']);
ok('verify' === ($r['code'] ?? '') && !posts(), 'a token for ANOTHER job sheet: refused');
foreach ([['q' => 'hello', 'quote' => 501, 'decision' => 'approve'], ['q' => '2026/0112', 'quote' => 0, 'decision' => 'approve'], ['q' => '2026/0112', 'quote' => 501, 'decision' => 'maybe']] as $bad) {
    $r = rest('/slb/v1/repair/quote', $bad + ['sn' => $SN]);
    ok('invalid' === ($r['code'] ?? '') && !posts(), 'bad request ' . wp_json_encode($bad) . ': invalid, nothing sent');
}
update_option('slb_repair_opts', ['privacy' => 'open']);
$r = rest('/slb/v1/repair/quote', ['q' => '2026/0112', 'quote' => 501, 'decision' => 'approve']);
ok('verify' === ($r['code'] ?? '') && !posts(), 'privacy "anyone with the number": everyone SEES it, but answering still needs proof');
update_option('slb_repair_opts', ['privacy' => 'owner']);

// ---------------------------------------------------------------------------------------
section('Approving');
$gen = (int) get_option('slb_erp_gen', 0);
$r = rest('/slb/v1/repair/quote', ['q' => '2026/0112', 'tok' => [$tok], 'quote' => 501, 'decision' => 'approve']);
$p = posts();
ok(!empty($r['ok']) && 'approved' === ($r['job']['quote']['state'] ?? '') && 'ok' === ($r['result'] ?? ''), 'with the remembered token: approved');
ok(false !== strpos((string) ($r['notice'] ?? ''), 'approval is saved') && false !== strpos((string) ($r['job']['status'] ?? ''), 'Repair in Progress'), 'thank-you notice, and the FRESH status (not the 2-minute copy): ' . ($r['job']['status'] ?? ''));
ok(1 === count($p) && 'bench-key' === $p[0]['key'] && ['job_sheet_no' => '2026/0112', 'serial' => $SN, 'quote_id' => 501, 'decision' => 'approve', 'reason' => '', 'channel' => 'website'] === array_diff_key($p[0]['body'], ['client_ip' => 1])
   && '198.51.100.' . $GLOBALS['ip_n'] === ($p[0]['body']['client_ip'] ?? ''), 'exactly ONE call to the ERP: the key, job + serial (from the ERP itself), quote 501, approve, the visitor IP');
ok((int) get_option('slb_erp_gen', 0) === $gen + 1, 'every remembered ERP answer is now old (a mobile-number search shows the new state too)');
$r = rest('/slb/v1/repair/quote', ['q' => '2026/0112', 'tok' => [$tok], 'quote' => 501, 'decision' => 'decline']);
ok(!empty($r['ok']) && 'already' === ($r['result'] ?? '') && 'approved' === ($r['job']['quote']['state'] ?? '') && false !== strpos((string) ($r['notice'] ?? ''), 'already answered'), 'declining after approving: told it was already answered, stays approved');

section('Declining, with a reason; a phone token');
reset_quote(); visitor();
$ph = (new ReflectionMethod('SLB_Repair_Tracker', 'phone_token'));
$ph->setAccessible(true);
$ptok = $ph->invoke(new SLB_Repair_Tracker(), '01711222333');
$r = rest('/slb/v1/repair/quote', ['q' => '2026/0112', 'tok' => [$ptok], 'quote' => 501, 'decision' => 'decline', 'reason' => str_repeat('Too expensive. ', 40)]);
$p = posts();
ok(!empty($r['ok']) && 'declined' === ($r['job']['quote']['state'] ?? ''), 'the token from a mobile-number search (SMS code) of the same customer: declined');
ok(300 >= mb_strlen((string) ($p[0]['body']['reason'] ?? '')) && 0 === strpos((string) $p[0]['body']['reason'], 'Too expensive.'), 'the reason reaches the ERP, cut to 300 characters');
ok(false !== strpos((string) ($r['notice'] ?? ''), 'team will contact you'), 'notice: our team will contact you');

section('Trouble');
reset_quote(); visitor();
$r = rest('/slb/v1/repair/quote', ['q' => '2026/0112', 'sn' => $SN, 'quote' => 400, 'decision' => 'approve']);
ok(!empty($r['ok']) && 'replaced' === ($r['result'] ?? '') && 'waiting' === ($r['job']['quote']['state'] ?? '') && false !== strpos((string) ($r['notice'] ?? ''), 'updated this quotation'), 'an old quotation (the page was open for days): told to look at the new one, which is shown');
reset_quote(); visitor();
update_option('slb_mock_quote_mode', 'down', false);
$r = rest('/slb/v1/repair/quote', ['q' => '2026/0112', 'sn' => $SN, 'quote' => 501, 'decision' => 'approve']);
ok('quote_failed' === ($r['code'] ?? '') && 'waiting' === (get_option('slb_mock_quote')['state'] ?? ''), 'the ERP does not take the answer: "could not save, try again", nothing changed');
reset_quote(); visitor();
update_option('slb_mock_erp_mode', 'down', false);
$r = rest('/slb/v1/repair/quote', ['q' => '2026/0112', 'sn' => $SN, 'quote' => 501, 'decision' => 'approve']);
ok('down' === ($r['code'] ?? '') && !posts(), 'the ERP is down: never answered from an old copy, nothing sent');
reset_quote(); visitor();
$n = 0;
for ($i = 0; $i < 11; $i++) { $r = rest('/slb/v1/repair/quote', ['q' => '2026/0112', 'quote' => 501, 'decision' => 'approve']); if (429 === ($r['http'] ?? 0)) { $n++; } }
ok(1 === $n, 'one visitor: at most 10 answers an hour (the 11th is refused)');

reset_quote(); visitor();
update_option('slb_mock_quote_mode', 'closed', false);
$r = rest('/slb/v1/repair/quote', ['q' => '2026/0112', 'sn' => $SN, 'quote' => 501, 'decision' => 'approve']);
ok(!empty($r['ok']) && 'closed' === ($r['result'] ?? '') && false !== strpos((string) ($r['notice'] ?? ''), 'already complete'), 'the repair is already complete (ERP: closed): "can no longer be answered, contact us" - not "already answered"');

section('Closed with no answer');
update_option('slb_mock_quote', ['id' => 501, 'state' => 'declined', 'via' => 'no_answer', 'decided_at' => '2026-11-23 15:05:00', 'reason' => ''], false); wipe(); visitor();
$r = rest('/slb/v1/repair/find', ['q' => '2026/0112', 'sn' => $SN]);
ok('no_answer' === ($r['job']['quote']['via'] ?? '') && 'declined' === ($r['job']['quote']['state'] ?? ''), 'a quotation closed for no answer arrives as such (the page says "Closed: no answer")');
$r = rest('/slb/v1/repair/find', ['q' => '2026/0112']);
ok(!isset($r['job']['quote']), '...and a stranger learns nothing about it');

reset_quote();
if (null === $old_opts) { delete_option('slb_repair_opts'); } else { update_option('slb_repair_opts', $old_opts); }
echo "\n== repair-tracker quotations: {$GLOBALS['g_pass']} passed, {$GLOBALS['g_fail']} failed\n";
