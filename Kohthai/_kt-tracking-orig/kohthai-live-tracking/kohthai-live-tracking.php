<?php
/**
 * Plugin Name: Kohthai Live Tracking (Pathao)
 * Description: Live order tracking via API. Features public tracking links, smart phone search, robust security, and a beautiful timeline.
 * Version: 2.9.8
 * Author: Smart Living Bangladesh
 */

if (!defined('ABSPATH')) exit;

class Kohthai_Pathao_Live_Tracking {

    public static function init() {
        add_shortcode('kohthai_live_tracking', [__CLASS__, 'render_tracking_form']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_scripts']);
        
        // AJAX Endpoints
        add_action('wp_ajax_kohthai_track_order', [__CLASS__, 'handle_ajax_tracking']);
        add_action('wp_ajax_nopriv_kohthai_track_order', [__CLASS__, 'handle_ajax_tracking']);
    }

    public static function enqueue_scripts() {
        wp_register_script('kohthai-tracking-js', false);
        wp_localize_script('kohthai-tracking-js', 'kohthai_tracking_obj', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('kohthai_tracking_nonce')
        ]);
        wp_enqueue_script('kohthai-tracking-js');
    }

    public static function render_tracking_form() {
        ob_start();
        ?>
        <div class="kohthai-tracking-wrapper">
            <h3 style="margin-top:0; margin-bottom: 20px; font-size: 20px; color:#3e342d; text-align:center;">Track Your Order</h3>
            <div class="kohthai-tracking-form">
                <input type="text" id="kohthai-tracking-search" placeholder="Enter Order ID or Phone Number" />
                <button id="kohthai-track-btn">Track Order</button>
            </div>
            <div id="kohthai-tracking-result"></div>
        </div>

        <style>
            .kohthai-tracking-wrapper { max-width: 650px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 24px; box-shadow: 0 4px 15px rgba(0,0,0,0.04); border: 1px solid rgba(139,94,60,.15); font-family: inherit; }
            .kohthai-tracking-form { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; align-items: stretch; }
            .kohthai-tracking-form input { flex: 1; min-width: 200px; padding: 0 16px; height: 48px; border: 1px solid rgba(139,94,60,.25); border-radius: 8px; font-size: 15px; outline: none; transition: border-color 0.2s; box-sizing: border-box; }
            .kohthai-tracking-form input:focus { border-color: #8b5e3c; }
            .kohthai-tracking-form button { padding: 0 24px; height: 48px; background: #8b5e3c; color: #fff; border: 1px solid #8b5e3c; border-radius: 8px; font-size: 15px; font-weight: 600; cursor: pointer; transition: background 0.2s; white-space: nowrap; box-sizing: border-box; display: flex; align-items: center; justify-content: center; }
            .kohthai-tracking-form button:hover { background: #6f4b36; border-color: #6f4b36; }
            .kohthai-tracking-form button:disabled { background: #d8c5b5; border-color: #d8c5b5; cursor: not-allowed; }

            .kohthai-order-meta-header { background: #faf7f4; padding: 14px; border-radius: 8px; border: 1px dashed rgba(139,94,60,.3); margin-bottom: 24px; text-align: center; font-size: 15px; color: #6b5b4d; }
            .kohthai-order-meta-header strong { color: #3e342d; }

            .kohthai-tracking-card { border-top: 1px solid #3e342d; padding-top: 10px; margin-top: 10px; }
            .kohthai-tracking-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 10px; }
            .kohthai-tracking-header h4 { margin: 0; font-size: 16px; color: #3e342d; font-weight: 700; }
            .kohthai-badge { background: #f3e9e2; color: #8b5e3c; padding: 4px 12px; border-radius: 20px; font-size: 13px; font-weight: 700; }
            
            .kohthai-timeline { padding: 0 0 0 20px; margin: 0; list-style: none; position: relative; }
            .kohthai-timeline-step { position: relative; padding-bottom: 35px; }
            .kohthai-timeline-step:last-child { padding-bottom: 0; }
            
            .kohthai-timeline-step::before { content: ''; position: absolute; left: 14px; top: 32px; bottom: 0; width: 3px; background: #e8ddd4; border-radius: 3px; }
            .kohthai-timeline-step:last-child::before { display: none; }
            .kohthai-timeline-step.completed::before { background: #8b5e3c; }

            .kohthai-timeline-icon { position: absolute; left: 0; top: 0; width: 32px; height: 32px; border-radius: 50%; background: #f5efe9; color: #a18a78; display: flex; align-items: center; justify-content: center; z-index: 2; font-size: 14px; border: 3px solid #fff; box-shadow: 0 0 0 1px #e8ddd4;}
            .kohthai-timeline-step.completed .kohthai-timeline-icon { background: #8b5e3c; color: #fff; box-shadow: 0 0 0 1px #8b5e3c; border-color: #fff; }
            
            .kohthai-timeline-content { padding-left: 50px; padding-top: 0px; font-size: 15px; color: #7a6a5d; font-weight: 500; }
            .kohthai-timeline-step.completed .kohthai-timeline-content { color: #3e342d; font-weight: 700; }
            .kohthai-timeline-title { display: flex; align-items: center; min-height: 32px; font-size: 16px; font-weight: 700; margin-bottom: 2px; }			
            .kohthai-timeline-desc { font-size: 13px; color: #8c7b6d; font-weight: normal; margin-top: 0px; }
            .kohthai-timeline-date { font-size: 12px; color: #f5efe9; margin-top: 5px; font-weight: 600; display: inline-flex; align-items: center; gap: 4px; background: #7a6a5d; padding: 2px 8px; border-radius: 10px;}

            /* Professional Order Details Grid */
            .kohthai-tracking-details-grid { display: grid; grid-template-columns: 1fr; gap: 15px; margin-top: 30px; }
            @media(min-width: 500px) { .kohthai-tracking-details-grid { grid-template-columns: 1fr 1fr; } }
            .kohthai-detail-box { background: #faf7f4; border: 1px solid #e8ddd4; border-radius: 8px; padding: 16px; font-size: 14px; text-align: left; }
            .kohthai-detail-box h5 { margin: 0 0 12px 0; font-size: 15px; color: #3e342d; display: flex; align-items: center; gap: 8px; border-bottom: 1px solid #e8ddd4; padding-bottom: 8px; font-weight: 700; }
            .kohthai-detail-box p { margin: 6px 0; color: #6b5b4d; line-height: 1.4; }
            .kohthai-detail-box p strong { color: #3e342d; font-weight: 600; }
            .kohthai-product-list { list-style: none; padding: 0; margin: 10px 0 0 0; }
            .kohthai-product-list li { padding: 6px 0; border-top: 1px dashed #e0d6cc; color: #6b5b4d; display: flex; align-items: flex-start; gap: 6px; }
            .kohthai-product-list li:first-child { border-top: none; padding-top: 0; }
            .kohthai-product-qty { font-weight: 700; color: #8b5e3c; min-width: 20px; }
            .kohthai-product-link { color: #6b5b4d; text-decoration: none; border-bottom: 1px dotted #cbd5e1; transition: color 0.2s, border-color 0.2s; }
            .kohthai-product-link:hover { color: #8b5e3c; border-bottom-color: #8b5e3c; }

            .kohthai-tracking-footer { margin-top: 30px; text-align: center; }
            .kohthai-external-btn { display: inline-flex; align-items: center; gap: 8px; font-size: 14px; color: #8b5e3c; text-decoration: none; font-weight: 700; background: #f5efe9; padding: 10px 20px; border-radius: 8px; transition: background 0.2s; border: 1px solid #e8ddd4; }
            .kohthai-external-btn:hover { background: #efe5dd; }

            .kohthai-notice { padding: 14px; border-radius: 8px; margin-top: 20px; font-size: 14px; line-height: 1.5; }
            .kohthai-info { background: #faf7f4; color: #5a4c41; border-left: 4px solid #8b5e3c; }
            .kohthai-error { background: #fff4f4; color: #b91c1c; border-left: 4px solid #dc2626; }
        </style>

        <script>
            jQuery(document).ready(function($) {
                $('#kohthai-track-btn').click(function(e) {
                    e.preventDefault();
                    var search = $('#kohthai-tracking-search').val().trim();
                    if (!search) {
                        alert('Please enter an Order ID or Phone Number');
                        return;
                    }

                    var btn = $(this);
                    btn.text('Tracking...').prop('disabled', true);
                    $('#kohthai-tracking-result').html('<div class="kohthai-notice kohthai-info"><i class="fa-solid fa-spinner fa-spin"></i> Fetching your delivery updates...</div>');
                    
                    $.ajax({
                        url: kohthai_tracking_obj.ajax_url,
                        type: 'POST',
                        data: {
                            action: 'kohthai_track_order',
                            search: search,
                            nonce: kohthai_tracking_obj.nonce
                        },
                        success: function(res) {
                            btn.text('Track Order').prop('disabled', false);
                            if (res.success) {
                                $('#kohthai-tracking-result').html(res.data.html);
                            } else {
                                $('#kohthai-tracking-result').html('<div class="kohthai-notice kohthai-error"><i class="fa-solid fa-circle-exclamation"></i> ' + res.data + '</div>');
                            }
                        },
                        error: function() {
                            btn.text('Track Order').prop('disabled', false);
                            $('#kohthai-tracking-result').html('<div class="kohthai-notice kohthai-error">Connection error. Please try again.</div>');
                        }
                    });
                });
            });
        </script>
        <?php
        return ob_get_clean();
    }

    /**
     * Smartly gets the Pathao token strictly from the official Pathao plugin.
     */
    private static function get_pathao_token() {
        if (function_exists('pt_hms_get_token')) {
            $official_token = pt_hms_get_token(true);
            if (!empty($official_token)) {
                return $official_token;
            }
        }
        return new WP_Error('plugin_missing', 'The official Pathao Courier plugin is either inactive or not configured properly.');
    }

    /**
     * Forces WordPress HTTP API to use IPv4 to bypass strict server firewalls and fix timeout issues.
     */
    public static function force_ipv4_curl($handle) {
        curl_setopt($handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    }

    /**
     * Handle the AJAX Request
     */
    public static function handle_ajax_tracking() {
        check_ajax_referer('kohthai_tracking_nonce', 'nonce');
        
        // --- SECURITY: IP Rate Limiting ---
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $rate_key = 'kohthai_trk_limit_' . md5($ip);
        $attempts = (int) get_transient($rate_key);
        if ($attempts > 20) {
            wp_send_json_error('Security limit reached. Please wait a few minutes before trying again.');
        }
        set_transient($rate_key, $attempts + 1, MINUTE_IN_SECONDS * 5); // 5 min block after 20 hits
        
        $search = sanitize_text_field($_POST['search']);
        if (empty($search)) {
            wp_send_json_error('Please enter an Order ID or Phone Number.');
        }

        $order = null;

        // Reusable closure to safely extract tracking ID from an order
        $get_tid = function($o) {
            $keys = ['pathao_consignment_id', '_pathao_consignment_id', '_tracking_number', 'tracking_number'];
            foreach ($keys as $k) {
                if ($v = $o->get_meta($k)) return $v;
            }
            $ast = $o->get_meta('_wc_shipment_tracking_items');
            if (!empty($ast) && is_array($ast) && !empty($ast[0]['tracking_number'])) {
                return $ast[0]['tracking_number'];
            }
            return '';
        };

        // Try searching strictly as an Order ID first (Allows longer IDs now)
        if (is_numeric($search) && strlen($search) < 15) {
            $order = wc_get_order($search);
            // Verify it's actually an order and not just a random post
            if ($order && !is_a($order, 'WC_Order')) {
                $order = null;
            }
        }

        // --- SMART PHONE NUMBER SEARCH (HPOS & Legacy Compatible) ---
        if (!$order) {
            $clean_phone = preg_replace('/[^0-9]/', '', $search);
            
            if (strlen($clean_phone) >= 10) {
                // Grab strictly the last 10 digits (e.g. 1712345678)
                $last_10 = substr($clean_phone, -10);

                global $wpdb;
                $found_order_ids = [];
                
                // Check if HPOS is active
                $hpos_enabled = false;
                if (class_exists('Automattic\WooCommerce\Utilities\OrderUtil') && Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
                    $hpos_enabled = true;
                }

                // ADVANCED DIRECT DATABASE QUERY:
                // This strips spaces, dashes, plus signs, and parentheses directly from the database row so any format perfectly matches.
                if ($hpos_enabled) {
                    $table = $wpdb->prefix . 'wc_order_addresses';
                    $sql = $wpdb->prepare("SELECT order_id FROM {$table} WHERE address_type = 'billing' AND REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') LIKE %s ORDER BY order_id DESC LIMIT 10", '%' . $wpdb->esc_like($last_10) . '%');
                    $found_order_ids = $wpdb->get_col($sql);
                } else {
                    $sql = $wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_billing_phone' AND REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(meta_value, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') LIKE %s ORDER BY post_id DESC LIMIT 10", '%' . $wpdb->esc_like($last_10) . '%');
                    $found_order_ids = $wpdb->get_col($sql);
                }

                if (!empty($found_order_ids)) {
                    $orders = [];
                    
                    // Directly fetch exactly these specific orders found in the database
                    foreach ($found_order_ids as $fid) {
                        $fetched_order = wc_get_order($fid);
                        if ($fetched_order && is_a($fetched_order, 'WC_Order')) {
                            $orders[] = $fetched_order;
                        }
                    }

                    if (!empty($orders)) {
                        // Smart Logic: Iterate through their orders and grab the MOST RECENT one that ACTUALLY has a tracking number
                        $found_tracked_order = null;
                        foreach ($orders as $potential_order) {
                            if (!empty($get_tid($potential_order))) {
                                $found_tracked_order = $potential_order;
                                break;
                            }
                        }
                        // Fallback to the newest order if no tracking numbers exist yet
                        $order = $found_tracked_order ? $found_tracked_order : reset($orders);
                    }
                }
            }
        }

        if (!$order) {
            wp_send_json_error('We could not find any order with that ID or Phone Number. Please double-check and try again.');
        }

        // --- GET CUSTOMER & ORDER DETAILS FROM WOOCOMMERCE ---
        $customer_name = $order->get_formatted_billing_full_name();
        $raw_billing_phone = $order->get_billing_phone();
        $customer_city = $order->get_shipping_city() ?: $order->get_billing_city();
        
        $order_total_html = $order->get_formatted_order_total();
        $payment_method = $order->get_payment_method_title();
		
        // Smart Payment Status handling for Failed / Cancelled orders
        $order_status_raw = $order->get_status();
        $payment_method_id = $order->get_payment_method(); // e.g., 'cod', 'bacs', 'sslcommerz'
        
        if (in_array($order_status_raw, ['cancelled', 'failed'])) {
            if ($payment_method_id === 'cod') {
                $payment_method = ($payment_method ?: 'Cash on Delivery') . ' <strong style="color:#ef4444;">(Cancelled)</strong>';
            } else {
                $payment_method = ($payment_method ?: 'Online Payment') . ' <strong style="color:#ef4444;">(Unpaid / Cancelled)</strong>';
            }
        } elseif ($order_status_raw === 'refunded') {
            $payment_method = ($payment_method ?: 'Online Payment') . ' <strong style="color:#f59e0b;">(Refunded)</strong>';
        }		
		
        $order_items = $order->get_items();
        
        $order_num = $order->get_order_number();
        $order_date = wp_date('F j, Y', $order->get_date_created()->getOffsetTimestamp());

        // Privacy: Safely mask the phone number and address for the frontend display
        $masked_phone = 'N/A';
        if (!empty($raw_billing_phone)) {
            $cl_phone = preg_replace('/[^0-9]/', '', $raw_billing_phone);
            if (strlen($cl_phone) >= 11) {
                $masked_phone = substr($cl_phone, 0, 3) . str_repeat('*', strlen($cl_phone) - 6) . substr($cl_phone, -3);
            } else {
                $masked_phone = '***';
            }
        }
        
        // Ensure Address is professionally hidden
        $masked_address = '*** (Hidden for privacy), ' . ($customer_city ?: 'City not specified');

        // Extract tracking ID
        $tracking_id = $get_tid($order);

        // --- CLEANUP TRACKING ID ---
        if (!empty($tracking_id) && is_string($tracking_id)) {
            if (strpos($tracking_id, '&') !== false) {
                $tracking_id = explode('&', $tracking_id)[0];
            }
            if (strpos($tracking_id, '?') !== false) {
                $tracking_id = explode('?', $tracking_id)[0];
            }
            $tracking_id = trim($tracking_id);
        }

        // --- SMART IN-HOUSE / ALTERNATIVE COURIER FALLBACK ---
        if (empty($tracking_id)) {
            $status = $order->get_status();
            $status_name = wc_get_order_status_name($status);
            $is_completed = in_array($status, ['completed', 'shipped', 'delivered']);
            $is_cancelled = in_array($status, ['cancelled', 'failed', 'refunded']);
            
            if ($is_completed) {
                $msg_title = 'Delivered Successfully';
                $msg_desc = 'This order was delivered securely by our in-house team or a partner courier.';
                $icon = 'fa-check-circle';
                $color = '#10b981';
            } elseif ($is_cancelled) {
                $msg_title = 'Order ' . esc_html($status_name);
                $msg_desc = 'This order has been ' . strtolower($status_name) . '. If you believe this is a mistake, please contact our support team.';
                $icon = 'fa-xmark-circle';
                $color = '#ef4444';
            } else {
                $msg_title = 'Processing Order';
                $msg_desc = 'Your order is currently being prepared. A tracking link will be available once it ships.';
                $icon = 'fa-box-open';
                $color = '#0188fe';
            }


            ob_start();
            ?>
            <div class="kohthai-order-meta-header">
                Order <strong>#<?php echo esc_html($order_num); ?></strong> placed on <strong><?php echo esc_html($order_date); ?></strong>
            </div>
            <div class="kohthai-tracking-card">
                <div style="text-align:center; padding: 20px 10px 40px;">
                    <i class="fa-solid <?php echo esc_attr($icon); ?>" style="font-size: 40px; color: <?php echo esc_attr($color); ?>; margin-bottom: 15px;"></i>
                    <h4 style="margin:0 0 10px 0; font-size: 18px; color:#334155;"><?php echo esc_html($msg_title); ?></h4>
                    <p style="margin:0; color:#64748b; font-size:14px;"><?php echo esc_html($msg_desc); ?></p>
                </div>
                <?php echo self::generate_details_grid_html($order_num, $order_date, $customer_name, $masked_phone, $masked_address, $order_total_html, $payment_method, $order_items, ''); ?>
            </div>
            <?php
            $html = ob_get_clean();
            wp_send_json_success(['html' => $html]);
        }

        $token = self::get_pathao_token();
        if (is_wp_error($token)) {
            wp_send_json_error('Auth Error: ' . $token->get_error_message());
        }

        // Dynamically grab the API base URL
        $pathao_options = get_option('pt_hms_settings');
        $is_staging = (is_array($pathao_options) && isset($pathao_options['environment']) && $pathao_options['environment'] === 'staging');
        $base_url = $is_staging ? 'https://api-hermes-staging.pathao.com' : 'https://api-hermes.pathao.com';

        $url = $base_url . '/aladdin/api/v1/orders/' . $tracking_id;

        // Hook in to force IPv4 connection securely
        add_action('http_api_curl', [__CLASS__, 'force_ipv4_curl']);

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Accept'        => 'application/json'
            ],
            'timeout' => 30
        ]);

        remove_action('http_api_curl', [__CLASS__, 'force_ipv4_curl']);

        if (is_wp_error($response)) {
            wp_send_json_error('<div style="text-align:left;"><strong>API Connection Failed:</strong> ' . $response->get_error_message() . '</div>');
        }

        $raw_body = wp_remote_retrieve_body($response);
        $body = json_decode($raw_body, true);

        // --- GRACEFUL ERROR HANDLING (Orders with empty data or archived by Pathao) ---
        if (!$body || (isset($body['type']) && $body['type'] === 'error') || empty($body['data'])) {
            $html = '<div class="kohthai-notice kohthai-info" style="text-align:center;">';
            $html .= '<p><i class="fa-solid fa-clock" style="font-size:24px; color:#0188fe; margin-bottom:10px;"></i></p>';
            $html .= '<strong>Tracking ID Assigned: ' . esc_html($tracking_id) . '</strong><br><br>';
            $html .= 'Your tracking number has been generated, but live tracking data is not currently available from the Pathao hub.<br><small>(Note: Pathao automatically archives tracking data for old/completed orders from this live system.)</small>';
            $html .= '</div>';
            
            // Still show the order details grid beneath the notice for a great user experience
            $html .= self::generate_details_grid_html($order_num, $order_date, $customer_name, $masked_phone, $masked_address, $order_total_html, $payment_method, $order_items, $tracking_id);
            
            wp_send_json_success(['html' => $html]);
        }

        $pathao_data = $body['data'];
        $order_status = $pathao_data['order_status'] ?? 'Pending';
        
                // --- SMART REGEX CASCADE ENGINE ---
        $order_status = trim($pathao_data['order_status'] ?? 'Pending');
        $p_status = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($order_status)), '_');

        // Format dates from WooCommerce for fallbacks
        $placed_date = wp_date('M d, Y h:i A', $order->get_date_created()->getOffsetTimestamp());

        // Grabbing EXACT timestamps provided natively by Pathao
        $api_created_at = !empty($pathao_data['order_created_at']) ? wp_date('M d, Y h:i A', strtotime($pathao_data['order_created_at'])) : $placed_date;
        $api_updated_at = !empty($pathao_data['order_status_updated_at']) ? wp_date('M d, Y h:i A', strtotime($pathao_data['order_status_updated_at'])) : '';

        // Determine Level via Smart Keywords
        $status_level = 0;
        if (preg_match('/pending|accept|assign/i', $p_status)) $status_level = 1;
        if (preg_match('/pick/i', $p_status)) $status_level = 2;
        if (preg_match('/transit/i', $p_status)) $status_level = 3;
        if (preg_match('/hub|ready|out_for|delivery/i', $p_status)) $status_level = 4;
        if (preg_match('/delivered|success|payment/i', $p_status)) $status_level = 5;

        // Base Timeline Definition
        $timeline = [
            ['label' => 'Accepted', 'desc' => 'Order confirmed and pickup requested', 'active' => false, 'icon' => 'fa-clipboard-check', 'date' => $api_created_at],
            ['label' => 'Picked Up', 'desc' => 'Courier has collected the package', 'active' => false, 'icon' => 'fa-truck-loading', 'date' => ($status_level === 2) ? $api_updated_at : ''],
            ['label' => 'In Transit', 'desc' => 'Package is on the way to the destination', 'active' => false, 'icon' => 'fa-truck-fast', 'date' => ($status_level === 3) ? $api_updated_at : ''],
            ['label' => 'Ready For Delivery', 'desc' => 'Package is preparing for final delivery', 'active' => false, 'icon' => 'fa-building', 'date' => ($status_level === 4) ? $api_updated_at : ''],
            ['label' => 'Delivered', 'desc' => 'Package handed over to the customer', 'active' => false, 'icon' => 'fa-check-circle', 'date' => ($status_level === 5) ? $api_updated_at : '']
        ];

        // Apply Cascade Activation mathematically
        for ($i = 0; $i < $status_level; $i++) {
            $timeline[$i]['active'] = true;
        }

        // Overrides for Cancelled / Returned using Regex
        if (preg_match('/cancel|fail/i', $p_status)) {
            $timeline = [
                ['label' => 'Accepted', 'desc' => 'Order was placed', 'active' => true, 'icon' => 'fa-clipboard-check', 'date' => $api_created_at],
                ['label' => 'Cancelled', 'desc' => 'This shipment has been cancelled', 'active' => true, 'icon' => 'fa-xmark-circle', 'color' => '#ef4444', 'date' => $api_updated_at]
            ];
        } elseif (preg_match('/return/i', $p_status)) {
            $timeline[4] = ['label' => 'Returned', 'desc' => 'Package has been returned to sender', 'active' => true, 'icon' => 'fa-rotate-left', 'color' => '#ef4444', 'date' => $api_updated_at];
        }

        $badge_text = ucwords(str_replace('_', ' ', preg_replace('/[^a-zA-Z0-9]+/', '_', trim($order_status))));

        ob_start();
        ?>
        
        <!-- Beautiful Informative Header -->
        <div class="kohthai-order-meta-header">
            Order <strong>#<?php echo esc_html($order_num); ?></strong> placed on <strong><?php echo esc_html($order_date); ?></strong>
        </div>

        <div class="kohthai-tracking-card">
            
            <div class="kohthai-tracking-header">
                <h4>Tracking ID: <?php echo esc_html($tracking_id); ?></h4>
                <span class="kohthai-badge" <?php echo (preg_match('/cancel|fail|return/i', $p_status)) ? 'style="background:#fef2f2; color:#ef4444;"' : ''; ?>><?php echo esc_html($badge_text); ?></span>
            </div>
            
            <div class="kohthai-tracking-body">
                <ul class="kohthai-timeline">
                    <?php foreach($timeline as $index => $step): 
                        $color_style = !empty($step['color']) && $step['active'] ? 'background-color:'.$step['color'].'; border-color:'.$step['color'].'; box-shadow: 0 0 0 1px '.$step['color'].';' : '';
                        $text_color = !empty($step['color']) && $step['active'] ? 'color:'.$step['color'].';' : '';
                    ?>
                    <li class="kohthai-timeline-step <?php echo $step['active'] ? 'completed' : ''; ?>">
                        <div class="kohthai-timeline-icon" style="<?php echo $color_style; ?>">
                            <i class="fa-solid <?php echo esc_attr($step['icon']); ?>"></i>
                        </div>
                        <div class="kohthai-timeline-content" style="<?php echo $text_color; ?>">
                            <div class="kohthai-timeline-title"><?php echo esc_html($step['label']); ?></div>
                            
                            <?php if ($step['active']): ?>
                                <div class="kohthai-timeline-desc"><?php echo esc_html($step['desc']); ?></div>
                                <?php if (!empty($step['date'])): ?>
                                    <div class="kohthai-timeline-date"><i class="fa-regular fa-clock"></i> <?php echo esc_html($step['date']); ?></div>
                                <?php endif; ?>
                            <?php endif; ?>

                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <?php echo self::generate_details_grid_html($order_num, $order_date, $customer_name, $masked_phone, $masked_address, $order_total_html, $payment_method, $order_items, $tracking_id); ?>

        </div>
        <?php
        $html = ob_get_clean();
        wp_send_json_success(['html' => $html]);
    }

    /**
     * Helper Function to keep HTML clean and reusable
     */
    private static function generate_details_grid_html($order_num, $order_date, $customer_name, $masked_phone, $masked_address, $order_total_html, $payment_method, $order_items, $tracking_id) {
        ob_start();
        ?>
        <!-- Professional Order Details Grid -->
        <div class="kohthai-tracking-details-grid">
            
            <div class="kohthai-detail-box">
                <h5><i class="fa-regular fa-address-card"></i> Customer Info</h5>
                <p><strong>Name:</strong> <?php echo esc_html($customer_name ?: 'N/A'); ?></p>
                <p><strong>Phone:</strong> <span title="Hidden for privacy"><?php echo esc_html($masked_phone); ?></span></p>
                <p><strong>Address:</strong> <span title="Hidden for privacy"><?php echo esc_html($masked_address); ?></span></p>
            </div>

            <div class="kohthai-detail-box">
                <h5><i class="fa-solid fa-box-open"></i> Order Summary</h5>
                <p><strong>Order ID:</strong> #<?php echo esc_html($order_num); ?></p>
                <p><strong>Total:</strong> <?php echo wp_kses_post($order_total_html); ?></p>
                <p><strong>Payment:</strong> <?php echo wp_kses_post($payment_method ?: 'N/A'); ?></p>
                
                <div style="margin-top: 10px; padding-top: 6px; border-top: 1px solid #e2e8f0;">
                    <ul class="kohthai-product-list">
                        <?php foreach ($order_items as $item): 
                            $product = $item->get_product();
                            
                            // Clean the variant text by removing ONLY HTML tags (like <span>), keeping the variant string (- White)
                            $product_name = $item->get_name();
                            $product_name = wp_strip_all_tags(str_replace(['<span>', '</span>'], '', html_entity_decode($product_name)));
                            
                            $product_url = $product ? $product->get_permalink() : '';
                        ?>
                            <li>
                                <span class="kohthai-product-qty"><?php echo esc_html($item->get_quantity()); ?>x</span>
                                <span style="flex:1;">
                                    <?php if ($product_url): ?>
                                        <a href="<?php echo esc_url($product_url); ?>" target="_blank" class="kohthai-product-link"><?php echo esc_html($product_name); ?></a>
                                    <?php else: ?>
                                        <?php echo esc_html($product_name); ?>
                                    <?php endif; ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

        </div>
        
        <?php if (!empty($tracking_id)): ?>
        <div class="kohthai-tracking-footer">
            <!-- Switched to Public Tracking Link for Privacy -->
            <a href="https://merchant.pathao.com/public-tracking?consignment_id=<?php echo esc_attr($tracking_id); ?>" target="_blank" class="kohthai-external-btn">
                View Detailed History <i class="fa-solid fa-arrow-up-right-from-square"></i>
            </a>
        </div>
        <?php endif; ?>

        <?php
        return ob_get_clean();
    }
}

Kohthai_Pathao_Live_Tracking::init();