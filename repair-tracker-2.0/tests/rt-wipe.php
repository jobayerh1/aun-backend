<?php
// Browser-test reset: forget limits, wrong tries, SMS codes and saved ERP answers; ERP stand-in back to "new file".
global $wpdb;
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%\_transient\_%slb\_erp%' OR option_name LIKE '%\_transient\_%slb\_rt%' OR option_name LIKE '%aun\_app\_otp\_%'");
update_option('slb_mock_erp_mode', 'v2', false);
update_option('slb_repair_opts', ['privacy' => 'owner']);
wp_cache_flush();
echo "wiped\n";
