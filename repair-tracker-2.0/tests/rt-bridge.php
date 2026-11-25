<?php
/**
 * Browser-test bridge: answers ONE repair-tracker REST call from the command line, so the
 * browser check does not depend on the bench's slow one-at-a-time web server.
 *   RT_CALL='{"route":"find","ip":"198.51.100.7","body":{...}}'  -> prints "\n@@JSON@@" + json
 *   RT_CALL='{"route":"image","ip":"...","query":{"f":..,"w":..,"sig":..},"etag":""}' -> prints "\n@@IMG@@" + bytes
 */
$call = json_decode((string) getenv('RT_CALL'), true);
$_SERVER['REMOTE_ADDR'] = (string) ($call['ip'] ?? '198.51.100.1');
if ('image' === ($call['route'] ?? '')) {
    if (!empty($call['etag'])) { $_SERVER['HTTP_IF_NONE_MATCH'] = (string) $call['etag']; }
    $r = new WP_REST_Request('GET', '/slb/v1/repair-image');
    $r->set_query_params((array) ($call['query'] ?? []));
    echo "\n@@IMG@@";
    $res = rest_do_request($r);   // prints the picture and exits when all is well
    echo 'ERR' . $res->get_status();
    return;
}
// 2.3.0: the customer's answer to a quotation goes through the same bridge
$r = new WP_REST_Request('POST', 'quote' === ($call['route'] ?? '') ? '/slb/v1/repair/quote' : '/slb/v1/repair/find');
$r->set_header('content-type', 'application/json');
$r->set_body(wp_json_encode((array) ($call['body'] ?? [])));
$res = rest_do_request($r);
echo "\n@@JSON@@" . wp_json_encode(['status' => $res->get_status(), 'data' => $res->get_data()]);
