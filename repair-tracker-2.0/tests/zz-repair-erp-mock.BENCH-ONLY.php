<?php
/**
 * BENCH ONLY — a stand-in for the ERP's /api/repair-status and /uploads/media, so the repair
 * tracker can be tested end to end with made-up jobs. Never upload this to the live site.
 *
 * option slb_mock_erp_mode: v2 (default) | v1 (the old ERP file) | down | 500 | html | 401
 * option slb_mock_erp_calls: how many times the "ERP" was asked.
 * Quotations (Nov 2026): job 2026/0112 has quotation id 501 (option slb_mock_quote = its state);
 * POST .../api/repair-quote answers like the ERP (key, job + serial, latest quotation, once).
 * option slb_mock_quote_posts: every POST received; slb_mock_quote_mode: '' | down | 500.
 */
if (!defined('ABSPATH')) { exit; }
if (!defined('SLB_ERP_API_KEY')) { define('SLB_ERP_API_KEY', 'bench-key'); }

function slb_mock_jobs() {
    $log = function ($rows) {
        $out = [];
        foreach ($rows as $r) { $out[] = ['date' => $r[0], 'action' => 'Status changed to "' . $r[1] . '"', 'status' => $r[1], 'by' => 'Mr Rakib Hasan', 'note' => $r[2]]; }
        return $out;
    };
    $jobs = [
        '2026/0112' => [
            'customer_name' => 'Karim Uddin', 'customer_mobile' => '+880 1711-222333', 'job_sheet_no' => '2026/0112',
            'status' => 'Parts In Transit', 'status_color' => '#003366', 'status_completed' => false,
            'serial_number' => '293133329991', 'device' => 'AUN Projector', 'device_model' => 'AKEY9S Projector',
            'problem_reported' => ['No display', 'Fan noise'], 'delivery_date' => '2026-11-28 00:00:00', 'estimated_cost' => '2500.0000',
            'created_at' => '2026-11-02 11:05:44', 'accessories_received' => 'Remote, power cable', 'warranty' => 'Out of warranty', 'order_number' => 'SLA001234',
            'documents' => ['https://erp.test/uploads/media/1762000001_111_front.jpg', 'https://erp.test/uploads/media/1762000002_222_board.jpg', 'https://erp.test/uploads/media/1762000003_333_slip.pdf'],
            'activities' => $log([
                ['2026-11-08 16:40:10', 'Parts In Transit', "The LCD has shipped from the factory.\nPathao DA200826WQJCJ5. We called 01711222333 to confirm, and emailed karim@example.com. This note is long on purpose so that the show more link appears on the page for the customer to open."],
                ['2026-11-05 10:12:00', 'Parts Requested from Factory', 'LCD panel ordered.'],
                ['2026-11-03 15:30:00', 'Issue Identified – Parts Diagnosis', ''],
                ['2026-11-02 11:06:00', 'Received – Inspection Pending', 'Received by courier.'],
            ]),
        ],
        '2026/0098' => [
            'customer_name' => 'Karim Uddin', 'customer_mobile' => '+880 1711-222333', 'job_sheet_no' => '2026/0098',
            'status' => 'Delivered / Collected', 'status_color' => '#198754', 'status_completed' => true,
            'serial_number' => '523986765361', 'device' => 'AUN Projector', 'device_model' => 'AUN A45 Pro',
            'parts_used' => [['name' => 'LCD Panel 4.5 inch', 'quantity' => 1, 'unit' => 'Pc(s)', 'image' => 'https://erp.test/uploads/img/1700000000_lcd%20panel.jpg'], ['name' => 'Cooling Fan - 12V', 'quantity' => 2.0, 'unit' => 'Pc(s)', 'image' => 'https://erp.test/uploads/media/1700000001_99_fan12v.jpg'], ['name' => 'Power Board', 'quantity' => 1, 'image' => ''], ['name' => 'Service Charge - Free', 'quantity' => 1, 'unit' => 'Pc(s)'], ['name' => '', 'quantity' => 1]],
            'problem_reported' => ['Remote not working'], 'delivery_date' => '2026-09-20 00:00:00', 'estimated_cost' => '', 'created_at' => '2026-09-10 10:00:00',
            'accessories_received' => '', 'warranty' => 'In warranty', 'order_number' => '', 'documents' => [],
            'activities' => $log([['2026-09-19 12:00:00', 'Delivered / Collected', 'Sent by Pathao.'], ['2026-09-10 10:01:00', 'Received – Inspection Pending', '']]),
        ],
        '2026/0105' => [
            'customer_name' => 'Nasrin Akter', 'customer_mobile' => '01999888777', 'job_sheet_no' => '2026/0105',
            'status' => 'Unrepairable – Parts Not Available', 'status_color' => '#d9534f', 'status_completed' => false,
            'serial_number' => '777000111222', 'device' => 'AUN Projector', 'device_model' => 'AUN A004 Pro',
            'problem_reported' => [], 'delivery_date' => '', 'estimated_cost' => '0', 'created_at' => '2026-10-20 09:00:00',
            'accessories_received' => '', 'warranty' => '', 'order_number' => '', 'documents' => [],
            'activities' => $log([['2026-10-25 09:00:00', 'Unrepairable – Parts Not Available', 'The board is no longer made.']]),
        ],
    ];
    // A contact whose number was typed with the country code (the old ERP file matches exactly).
    $jobs['2026/0101'] = array_merge($jobs['2026/0105'], ['customer_name' => 'Rafiq Islam', 'customer_mobile' => '8801555000111', 'job_sheet_no' => '2026/0101', 'serial_number' => '888000111222', 'status' => 'Repaired', 'status_color' => '#145a32',
        'activities' => $log([['2026-10-30 09:00:00', 'Repaired', 'Final test passed.']])]);
    // Plain jobs 2026/0001..0012, for the "reading one job after another" rule.
    for ($i = 1; $i <= 12; $i++) {
        $no = '2026/' . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
        $jobs[$no] = [
            'customer_name' => 'Customer ' . $i, 'customer_mobile' => '0181000' . str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'job_sheet_no' => $no,
            'status' => 'Initial Testing in Progress', 'status_color' => '#17a2b8', 'status_completed' => false, 'serial_number' => '9000000000' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'device' => 'AUN Projector', 'device_model' => 'AUN A45 Pro', 'problem_reported' => ['Blurry'], 'delivery_date' => '', 'estimated_cost' => '', 'created_at' => '2026-01-05 10:00:00',
            'accessories_received' => '', 'warranty' => '', 'order_number' => '', 'documents' => [], 'activities' => [],
        ];
    }
    // The repair quotation of 2026/0112 (state kept in an option, like the ERP's activity log).
    $qs = get_option('slb_mock_quote', ['id' => 501, 'state' => 'waiting', 'decided_at' => null, 'reason' => '']);
    if (is_array($qs) && !empty($qs['id'])) {
        $jobs['2026/0112']['quote'] = [
            'id' => (int) $qs['id'], 'no' => 1, 'sent_at' => '2026-11-09 15:05:00', 'currency' => 'BDT',
            'lines' => [
                ['name' => 'LCD Panel 4.5 inch', 'unit' => 'Pc(s)', 'qty' => 1, 'unit_price' => 4000, 'total' => 4000, 'covered' => false, 'image' => 'https://erp.test/uploads/img/1700000000_lcd%20panel.jpg'],
                ['name' => 'Cooling Fan - 12V', 'unit' => 'Pc(s)', 'qty' => 2, 'unit_price' => 650.5, 'total' => 1301, 'covered' => false, 'image' => ''],
                ['name' => 'Power Board', 'unit' => 'Pc(s)', 'qty' => 1, 'unit_price' => 1800, 'total' => 0, 'covered' => true, 'image' => ''],
                ['name' => 'Service Charge - Standard', 'unit' => 'srv', 'qty' => 1, 'unit_price' => 500, 'total' => 500, 'covered' => false, 'image' => ''],
            ],
            'total' => 5801, 'note' => "LCD burnt by overheating. Fan noisy.\nPower board covered by warranty.", 'state' => $qs['state'],
            'decided_at' => $qs['decided_at'], 'via' => $qs['state'] === 'waiting' ? null : ($qs['via'] ?? 'website'), 'reason' => $qs['reason'], 'deadline' => '2026-11-23 15:05:00', 'reminders' => 0,
        ];
        if ('approved' === $qs['state']) { $jobs['2026/0112']['status'] = 'Parts Received – Repair in Progress'; }
        if ('declined' === $qs['state']) { $jobs['2026/0112']['status'] = 'Repair Declined – Returned Without Repair'; }
    }
    return $jobs;
}

/** The ERP's POST /api/repair-quote, as RepairQuoteApiController answers it. */
function slb_mock_quote_post($args, $reply) {
    $body = is_array($args['body'] ?? null) ? $args['body'] : [];
    $posts = (array) get_option('slb_mock_quote_posts', []);
    $posts[] = ['body' => $body, 'key' => (string) (($args['headers'] ?? [])['X-API-KEY'] ?? '')];
    update_option('slb_mock_quote_posts', $posts, false);
    $mode = (string) get_option('slb_mock_quote_mode', '');
    if ('down' === $mode) { return new WP_Error('http_request_failed', 'cURL error 28: timed out'); }
    if ('500' === $mode) { return $reply(500, '{"success":false,"code":"error"}'); }
    if ('closed' === $mode) { return $reply(409, '{"success":false,"code":"closed","quote":null}'); }
    if ('bench-key' !== (($args['headers'] ?? [])['X-API-KEY'] ?? '')) { return $reply(401, '{"success":false,"code":"unauthorized"}'); }
    $jobs = slb_mock_jobs();
    $job  = $jobs[(string) ($body['job_sheet_no'] ?? '')] ?? null;
    if (!$job || preg_replace('/\s+/', '', (string) ($body['serial'] ?? '')) !== $job['serial_number']) { return $reply(404, '{"success":false,"code":"not_found"}'); }
    $q = $job['quote'] ?? null;
    $want = ['approve' => 'approved', 'decline' => 'declined'][(string) ($body['decision'] ?? '')] ?? '';
    if (!$q || '' === $want) { return $reply(422, '{"success":false,"code":"bad"}'); }
    if ((int) ($body['quote_id'] ?? 0) !== (int) $q['id']) { return $reply(409, wp_json_encode(['success' => false, 'code' => 'replaced', 'quote' => $q])); }
    if ('waiting' !== $q['state']) {
        return $q['state'] === $want ? $reply(200, wp_json_encode(['success' => true, 'code' => 'ok', 'quote' => $q])) : $reply(409, wp_json_encode(['success' => false, 'code' => 'already', 'quote' => $q]));
    }
    update_option('slb_mock_quote', ['id' => (int) $q['id'], 'state' => $want, 'decided_at' => '2026-11-10 11:30:00', 'reason' => (string) ($body['reason'] ?? '')], false);
    return $reply(200, wp_json_encode(['success' => true, 'code' => 'ok']));
}

add_filter('pre_http_request', function ($pre, $args, $url) {
    if (false !== $pre) { return $pre; }   // another test already scripted this call: leave it alone
    $url   = (string) $url;
    $reply = function ($code, $body, $type = 'application/json') {
        return ['response' => ['code' => $code, 'message' => ''], 'body' => $body, 'headers' => new WpOrg\Requests\Utility\CaseInsensitiveDictionary(['content-type' => $type]), 'cookies' => []];
    };
    if (false !== strpos($url, '/uploads/media/') || false !== strpos($url, '/uploads/img/')) {
        if (false !== strpos($url, 'missing')) { return $reply(404, 'nope', 'text/html'); }
        if (!preg_match('/\.jpe?g$/i', (string) parse_url($url, PHP_URL_PATH))) { return $reply(200, '%PDF-1.4', 'application/pdf'); }
        $im = imagecreatetruecolor(3000, 2000);
        imagefill($im, 0, 0, imagecolorallocate($im, 40, 110, 190));
        imagefilledrectangle($im, 600, 500, 2400, 1500, imagecolorallocate($im, 235, 238, 244));
        ob_start(); imagejpeg($im, null, 92); $jpg = ob_get_clean(); imagedestroy($im);
        return $reply(200, $jpg, 'image/jpeg');
    }
    if (false !== strpos($url, 'repair-quote')) { return slb_mock_quote_post($args, $reply); }
    if (false === strpos($url, 'repair-status')) { return $pre; }

    update_option('slb_mock_erp_calls', (int) get_option('slb_mock_erp_calls', 0) + 1, false);
    $mode = (string) get_option('slb_mock_erp_mode', 'v2');
    if ('down' === $mode) { return new WP_Error('http_request_failed', 'cURL error 28: timed out'); }
    if ('500' === $mode) { return $reply(500, '{"success":false,"message":"Server error"}'); }
    if ('401' === $mode) { return $reply(401, '{"success":false,"message":"Unauthorized"}'); }
    if ('html' === $mode) { return $reply(200, '<html><body>Checking your browser</body></html>', 'text/html'); }

    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $jobs  = slb_mock_jobs();
    $by    = (string) ($q['search_by'] ?? '');
    $query = (string) ($q['query'] ?? '');
    $hits  = [];
    foreach ($jobs as $no => $j) {
        if ('job_sheet' === $by && $no === $query) { $hits[] = $j; }
        if ('serial' === $by && $j['serial_number'] === $query) { $hits[] = $j; }
        if ('mobile' === $by) {
            $stored = (string) $j['customer_mobile'];
            $same   = 'v1' === $mode ? ($stored === $query) : (substr(preg_replace('/\D+/', '', $stored), -10) === substr(preg_replace('/\D+/', '', $query), -10));
            if ($same) { $hits[] = $j; }
        }
    }
    if (!$hits) { return $reply(404, '{"success":false,"message":"No record found"}'); }
    usort($hits, function ($a, $b) { return strcmp($b['job_sheet_no'], $a['job_sheet_no']); });
    $data = $hits[0];
    $out  = ['success' => true, 'data' => $data];
    if ('v1' === $mode) {
        unset($out['data']['customer_mobile'], $out['data']['status_color'], $out['data']['parts_used']);
        foreach ($out['data']['activities'] as &$a) { unset($a['status']); }
    } else {
        $out['api_version'] = 2;
        if ('1' === (string) ($q['all'] ?? '')) {
            $out['jobs'] = array_map(function ($j) {
                return ['job_sheet_no' => $j['job_sheet_no'], 'status' => $j['status'], 'status_color' => $j['status_color'], 'status_completed' => $j['status_completed'], 'device_model' => $j['device_model'], 'serial_number' => $j['serial_number'], 'created_at' => $j['created_at']];
            }, $hits);
        }
    }
    return $reply(200, wp_json_encode($out));
}, 5, 3);
