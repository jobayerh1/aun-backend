<?php
/**
 * Plugin Name: AUN Warranty Registration
 * Description: Warranty registration for AUN projectors. Customers enter the serial number; the model and dealer come from your records, and the dealer list fills itself from the ERP (shortcode [aun_warranty_form]). Auto-approval, SMS and email; dealers, products and serials.
 * Version:     3.2.3
 * Author:      Smart Living Bangladesh
 * License:     GPLv2 or later
 */

if(!defined('ABSPATH')) exit;

/* --- Activation: create tables & indexes --- */
register_activation_hook(__FILE__, 'slb_create_tables');
function slb_create_tables(){
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    $t_serials = $wpdb->prefix . 'slb_serials';
    $t_regs    = $wpdb->prefix . 'slb_registrations';
    $t_dist    = $wpdb->prefix . 'slb_distributors';
    $t_prods   = $wpdb->prefix . 'slb_products';

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

    $sql1 = "CREATE TABLE IF NOT EXISTS $t_dist (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        name varchar(191) NOT NULL,
        address varchar(255) DEFAULT NULL,
        code varchar(100) DEFAULT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY name_unique (name)
    ) $charset_collate;";

    $sql_prod = "CREATE TABLE IF NOT EXISTS $t_prods (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        name varchar(191) NOT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY name_unique (name)
    ) $charset_collate;";

    $sql2 = "CREATE TABLE IF NOT EXISTS $t_serials (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        serial varchar(191) NOT NULL,
        product_sku varchar(100) DEFAULT NULL,
        product_id bigint(20) DEFAULT NULL,
        distributor_id bigint(20) DEFAULT NULL,
        shipped_date date DEFAULT NULL,
        source varchar(100) DEFAULT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        registered tinyint(1) DEFAULT 0,
        registration_id bigint(20) DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY serial_idx (serial),
        KEY distributor_idx (distributor_id)
    ) $charset_collate;";

    $sql3 = "CREATE TABLE IF NOT EXISTS $t_regs (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        serial varchar(191) NOT NULL,
        distributor_id bigint(20) DEFAULT NULL,
        customer_name varchar(191) DEFAULT NULL,
        phone varchar(50) DEFAULT NULL,
        email varchar(191) DEFAULT NULL,
        product_model varchar(191) DEFAULT NULL, 
        invoice_no varchar(100) DEFAULT NULL,
        purchase_date date DEFAULT NULL,
        dealer_name varchar(191) DEFAULT NULL,
        invoice_file varchar(255) DEFAULT NULL,
        product_photo varchar(255) DEFAULT NULL,
        status varchar(30) DEFAULT 'pending',
        notes text,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY serial_unique (serial),
        KEY phone_idx (phone)
    ) $charset_collate;";

    dbDelta($sql1);
    dbDelta($sql_prod);
    dbDelta($sql2);
    dbDelta($sql3);

    // Ensure unique index on serials in regs table
    $table = $wpdb->prefix . 'slb_registrations';
    $index_name = 'serial_unique';
    $exists = $wpdb->get_results($wpdb->prepare("SHOW INDEX FROM $table WHERE Key_name=%s", $index_name));
    if ( empty($exists) ) {
        $wpdb->query( "ALTER TABLE $table ADD UNIQUE KEY {$index_name} (serial)" );
    }

    $defaults = [
        'cf7_form_id'=>0,
        'field_serial'=>'serial-number',
        'field_name'=>'full-name',
        'field_phone'=>'phone',
        'field_email'=>'email',
        'field_model'=>'model',
        'field_invoice'=>'invoice-number',
        'field_date'=>'purchase-date',
        'field_dealer'=>'dealer-name',
        'alpha_api_url'=>'https://api.sms.net.bd/sendsms',
        'alpha_api_key'=>'',
        'alpha_sender'=>'SmartLiving',
        'auto_approve_rule'=>'match_serial_and_distributor',
        'sms_templates'=>[
            'received'=>"SmartLiving: We received your warranty registration for serial {serial}. We will verify and confirm.",
            'approved'=>"SmartLiving: Registration approved for serial {serial}. Warranty starts {start} and ends {end}.",
            'rejected'=>"SmartLiving: Registration for serial {serial} could not be verified. Contact support.",
            'duplicate'=>"SmartLiving: Serial {serial} is already registered under invoice {invoice}.",
        ],
        'email_templates'=>[
            'received'=>"Hello {name},\n\nWe received your warranty registration for serial {serial}. We will verify and respond soon.\n\nInvoice: {invoice}\nRegards,\nSmartLiving",
            'approved'=>"Hello {name},\n\nYour warranty registration for serial {serial} has been approved.\nWarranty period: {start} to {end}.\nInvoice: {invoice}\nRegards,\nSmartLiving",
            'rejected'=>"Hello {name},\n\nWe couldn't verify your registration for serial {serial}. Please contact support.\nRegards,\nSmartLiving",
            'duplicate'=>"Hello {name},\n\nSerial {serial} is already registered under invoice {invoice}. If you think this is a mistake contact support.\nRegards,\nSmartLiving",
        ],
        'rest_secret_key'=> wp_generate_password(24, false, false)
    ];
    if(!get_option('slb_warranty_opts')) update_option('slb_warranty_opts',$defaults);
}

/* --- Admin menu & assets --- */
add_action('admin_menu', function(){
    add_menu_page('SLB Warranty','SLB Warranty','manage_options','slb-warranty','slb_admin_dashboard','dashicons-shield',56);
    add_submenu_page('slb-warranty','Dashboard','Dashboard','manage_options','slb-warranty','slb_admin_dashboard');
    add_submenu_page('slb-warranty','Registrations','Registrations','manage_options','slb-warranty-registrations','slb_admin_registrations');
    add_submenu_page('slb-warranty','Products','Products','manage_options','slb-warranty-products','slb_admin_products');
    add_submenu_page('slb-warranty','Dealers','Dealers','manage_options','slb-warranty-distributors','slb_admin_distributors');
    add_submenu_page('slb-warranty','Serials','Serials','manage_options','slb-warranty-serials','slb_admin_serials');
    add_submenu_page('slb-warranty','Settings','Settings','manage_options','slb-warranty-settings','slb_admin_settings');
});

add_action('admin_enqueue_scripts', function($hook){
    if(strpos($hook,'slb-warranty')===false) return;
    // Modern admin styling — injected inline so the plugin is self-contained
    // (no dependency on external admin.css/admin.js files that may be missing).
    wp_register_style('slb-admin-modern', false);
    wp_enqueue_style('slb-admin-modern');
    wp_add_inline_style('slb-admin-modern', slb_admin_css());
});

function slb_admin_css(): string {
    return <<<'CSS'
    .slb-wrap{max-width:1280px;margin:20px 20px 40px 0}
    .slb-wrap h1.slb-title{font-size:23px;font-weight:600;display:flex;align-items:center;gap:10px;margin-bottom:4px}
    .slb-wrap h1.slb-title .dashicons{color:#2271b1;font-size:28px;width:28px;height:28px}
    .slb-subtitle{color:#646970;margin:0 0 22px;font-size:14px}

    /* Cards */
    .slb-card{background:#fff;border:1px solid #e2e4e7;border-radius:10px;padding:22px 24px;margin-bottom:20px;box-shadow:0 1px 2px rgba(0,0,0,.04)}
    .slb-card h2{margin-top:0;font-size:16px;font-weight:600;color:#1d2327;display:flex;align-items:center;gap:8px}
    .slb-card-accent{border-left:4px solid #2271b1}

    /* Stat tiles */
    .slb-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:24px}
    .slb-stat{background:#fff;border:1px solid #e2e4e7;border-radius:10px;padding:20px 22px;box-shadow:0 1px 2px rgba(0,0,0,.04);transition:transform .15s,box-shadow .15s}
    .slb-stat:hover{transform:translateY(-2px);box-shadow:0 6px 16px rgba(0,0,0,.08)}
    .slb-stat .num{font-size:30px;font-weight:700;line-height:1.1;color:#1d2327}
    .slb-stat .lbl{font-size:13px;color:#646970;margin-top:6px;text-transform:uppercase;letter-spacing:.4px;font-weight:600}
    .slb-stat .dashicons{font-size:22px;width:22px;height:22px;margin-bottom:6px}
    .slb-stat.blue .dashicons{color:#2271b1} .slb-stat.green .dashicons{color:#16a34a}
    .slb-stat.amber .dashicons{color:#d97706} .slb-stat.red .dashicons{color:#dc2626}
    .slb-stat.purple .dashicons{color:#7c3aed}

    /* Modern table */
    .slb-wrap .widefat{border:1px solid #e2e4e7;border-radius:10px;overflow:hidden;box-shadow:0 1px 2px rgba(0,0,0,.04)}
    .slb-wrap .widefat thead th{background:#f6f7f7;font-weight:600;color:#50575e;font-size:12px;text-transform:uppercase;letter-spacing:.4px;padding:12px 14px}
    .slb-wrap .widefat td{padding:12px 14px;vertical-align:middle}
    .slb-wrap .widefat tbody tr:hover{background:#f8fafc}

    /* Badges */
    .slb-badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:700;line-height:1.5}
    .slb-badge-green{background:#dcfce7;color:#166534}
    .slb-badge-amber{background:#fef3c7;color:#92400e}
    .slb-badge-red{background:#fee2e2;color:#991b1b}
    .slb-badge-indigo{background:#e0e7ff;color:#3730a3}
    .slb-badge-grey{background:#f3f4f6;color:#6b7280}
    .slb-badge-blue{background:#dbeafe;color:#1e40af}

    /* Buttons polish */
    .slb-wrap .button{border-radius:6px}

    /* Quick links grid on dashboard */
    .slb-quick{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
    .slb-quick a{display:flex;align-items:center;gap:12px;background:#fff;border:1px solid #e2e4e7;border-radius:10px;padding:16px 18px;text-decoration:none;color:#1d2327;font-weight:600;transition:border-color .15s,box-shadow .15s}
    .slb-quick a:hover{border-color:#2271b1;box-shadow:0 4px 12px rgba(34,113,177,.12)}
    .slb-quick a .dashicons{font-size:24px;width:24px;height:24px;color:#2271b1}

    /* Search bar row */
    .slb-toolbar{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:16px}
    .slb-toolbar input[type=text],.slb-toolbar input[type=search],.slb-toolbar select{height:36px;border-radius:6px}

    /* Registration action buttons — compact grid so they sit side by side */
    .slb-reg-table td{vertical-align:top;padding-top:12px;padding-bottom:12px;line-height:1.45}
    .slb-reg-table th{white-space:nowrap}
    .slb-reg-table .slb-id{color:#646970;font-variant-numeric:tabular-nums}
    .slb-serial{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12.5px;letter-spacing:.02em}
    .slb-sub{color:#646970;font-size:12px}
    .slb-k{display:inline-block;min-width:38px;color:#8c8f94;font-size:11px;text-transform:uppercase;letter-spacing:.04em}
    .slb-badge{display:inline-block;padding:2px 9px;border-radius:12px;font-size:12px;font-weight:700}
    .slb-status-cell{min-width:230px;max-width:330px}
    .slb-why{margin:7px 0 0;padding:0;list-style:none;font-size:12px;color:#50575e}
    .slb-why li{margin:0 0 4px;padding-left:10px;border-left:2px solid #f0b849}
    .slb-flag{display:inline-block;padding:0 6px;border-radius:9px;font-size:11px;font-weight:700;background:#fee2e2;color:#991b1b}
    .slb-flag--warn{background:#fff7ed;color:#9a3412}
    .slb-hist{margin-top:7px;font-size:12px}
    .slb-hist summary{cursor:pointer;color:#2271b1;list-style:revert}
    .slb-hist ol{margin:6px 0 0 18px;padding:0;color:#50575e}
    .slb-hist li{margin-bottom:3px;overflow-wrap:anywhere}
    .slb-hist li.is-decision{color:#1d2327;font-weight:600}
    .slb-thumb img{display:block;max-width:72px;max-height:54px;object-fit:contain;border:1px solid #dcdcde;border-radius:3px;padding:2px;background:#fff}
    /* Two columns of equal buttons: four actions wrap as a tidy block instead of
       leaving "Delete" alone on a second line. */
    .slb-action-group{display:grid;grid-template-columns:repeat(2,max-content);gap:5px}
    .slb-action-group .button{margin:0;text-align:center}
    .slb-btn-reject{color:#b91c1c!important;border-color:#f3c0c0!important}
    .slb-btn-reject:hover{background:#fef2f2!important;border-color:#dc2626!important}
    .slb-btn-delete{color:#6b7280!important}
    .slb-btn-delete:hover{background:#f9fafb!important;color:#dc2626!important}
    CSS;
}

/* -----------------------------------------------------------------------
   Dashboard landing page
   ----------------------------------------------------------------------- */
function slb_admin_dashboard(){
    if(!current_user_can('manage_options')) wp_die('No permission');
    global $wpdb;
    $t_serials = $wpdb->prefix.'slb_serials';
    $t_regs    = $wpdb->prefix.'slb_registrations';
    $t_dist    = $wpdb->prefix.'slb_distributors';
    $t_prods   = $wpdb->prefix.'slb_products';

    $total_serials   = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t_serials");
    $registered      = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t_serials WHERE registered=1");
    $total_regs      = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t_regs");
    $approved        = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t_regs WHERE status=%s",'approved'));
    $pending         = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t_regs WHERE status IN (%s,%s)",'pending','not_found'));
    $total_dist      = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t_dist");
    $total_prods     = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t_prods");

    $recent = $wpdb->get_results("SELECT r.*, d.name as distributor_name FROM $t_regs r LEFT JOIN $t_dist d ON r.distributor_id=d.id ORDER BY r.created_at DESC LIMIT 8");

    $url = fn($p) => admin_url('admin.php?page='.$p);
    ?>
    <div class="wrap slb-wrap">
        <h1 class="slb-title"><span class="dashicons dashicons-shield"></span> Warranty Dashboard</h1>
        <p class="slb-subtitle">Overview of serial inventory, registrations, and partner data.</p>

        <div class="slb-stats">
            <div class="slb-stat blue"><span class="dashicons dashicons-tag"></span><div class="num"><?php echo number_format($total_serials); ?></div><div class="lbl">Total Serials</div></div>
            <div class="slb-stat green"><span class="dashicons dashicons-yes-alt"></span><div class="num"><?php echo number_format($approved); ?></div><div class="lbl">Approved</div></div>
            <div class="slb-stat amber"><span class="dashicons dashicons-clock"></span><div class="num"><?php echo number_format($pending); ?></div><div class="lbl">Pending Review</div></div>
            <div class="slb-stat purple"><span class="dashicons dashicons-businessperson"></span><div class="num"><?php echo number_format($total_dist); ?></div><div class="lbl">Distributors</div></div>
            <div class="slb-stat red"><span class="dashicons dashicons-archive"></span><div class="num"><?php echo number_format($total_prods); ?></div><div class="lbl">Products</div></div>
        </div>

        <div class="slb-card">
            <h2><span class="dashicons dashicons-admin-links"></span> Quick Actions</h2>
            <div class="slb-quick">
                <a href="<?php echo esc_url($url('slb-warranty-registrations')); ?>"><span class="dashicons dashicons-list-view"></span> Review Registrations</a>
                <a href="<?php echo esc_url($url('slb-warranty-distributors')); ?>"><span class="dashicons dashicons-businessperson"></span> Dealers (from ERP)</a>
                <a href="<?php echo esc_url($url('slb-warranty-products')); ?>"><span class="dashicons dashicons-archive"></span> Manage Products</a>
                <a href="<?php echo esc_url($url('slb-warranty-serials')); ?>"><span class="dashicons dashicons-tag"></span> Browse Serials</a>
                <a href="<?php echo esc_url($url('slb-warranty-settings')); ?>"><span class="dashicons dashicons-admin-settings"></span> Settings</a>
            </div>
        </div>

        <div class="slb-card">
            <h2><span class="dashicons dashicons-clock"></span> Recent Registrations</h2>
            <?php if(empty($recent)): ?>
                <p style="color:#888">No registrations yet.</p>
            <?php else: ?>
            <table class="widefat striped">
                <thead><tr><th>Serial</th><th>Customer</th><th>Distributor</th><th>Status</th><th>Date</th></tr></thead>
                <tbody>
                <?php
                $badge = ['approved'=>'slb-badge-green','pending'=>'slb-badge-amber','rejected'=>'slb-badge-red','duplicate'=>'slb-badge-indigo','not_found'=>'slb-badge-grey','mismatch'=>'slb-badge-amber'];
                foreach($recent as $r):
                    $cls = $badge[$r->status] ?? 'slb-badge-grey';
                ?>
                    <tr>
                        <td><strong><?php echo esc_html($r->serial); ?></strong></td>
                        <td><?php echo esc_html($r->customer_name); ?></td>
                        <td><?php echo esc_html($r->distributor_name ?: $r->dealer_name); ?></td>
                        <td><span class="slb-badge <?php echo $cls; ?>"><?php echo esc_html(ucfirst(str_replace('_',' ',$r->status))); ?></span></td>
                        <td style="color:#646970"><?php echo esc_html(date('M j, Y', strtotime($r->created_at))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p style="margin-bottom:0"><a href="<?php echo esc_url($url('slb-warranty-registrations')); ?>" class="button">View all registrations →</a></p>
            <?php endif; ?>
        </div>
    </div>
    <?php
}


/* -----------------------------------------------------------------------
   Settings page
   ----------------------------------------------------------------------- */
function slb_admin_settings(){
    if(!current_user_can('manage_options')) wp_die('No permission');
    global $wpdb;
    $opts = get_option('slb_warranty_opts',[]);
    if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['slb_settings_nonce']) && wp_verify_nonce($_POST['slb_settings_nonce'],'slb_settings_save')){
        $opts['cf7_form_id'] = intval($_POST['cf7_form_id'] ?? 0);
        $opts['field_serial'] = sanitize_text_field($_POST['field_serial'] ?? 'serial-number');
        $opts['field_name'] = sanitize_text_field($_POST['field_name'] ?? 'full-name');
        $opts['field_phone'] = sanitize_text_field($_POST['field_phone'] ?? 'phone');
        $opts['field_email'] = sanitize_text_field($_POST['field_email'] ?? 'email');
        $opts['field_model'] = sanitize_text_field($_POST['field_model'] ?? 'model');
        $opts['field_invoice'] = sanitize_text_field($_POST['field_invoice'] ?? 'invoice-number');
        $opts['field_date'] = sanitize_text_field($_POST['field_date'] ?? 'purchase-date');
        $opts['field_dealer'] = sanitize_text_field($_POST['field_dealer'] ?? 'dealer-name');

        $opts['alpha_api_url'] = esc_url_raw($_POST['alpha_api_url'] ?? '');
        // Only save the API key if a constant isn't already defined — the constant takes precedence
        if ( ! defined('SLB_SMS_API_KEY') ) {
            $opts['alpha_api_key'] = sanitize_text_field($_POST['alpha_api_key'] ?? '');
        }
        $opts['alpha_sender'] = sanitize_text_field($_POST['alpha_sender'] ?? 'SmartLiving');
        $opts['auto_approve_rule'] = in_array($_POST['auto_approve_rule'] ?? '', ['off','match_serial','match_serial_and_distributor']) ? $_POST['auto_approve_rule'] : 'match_serial_and_distributor';
        $opts['support_url'] = esc_url_raw( wp_unslash( $_POST['support_url'] ?? '' ) );
        // The code SMS: without [otp] in it the SMS would carry no code, so the built-in text is used.
        $otp_sms = sanitize_textarea_field( wp_unslash( $_POST['otp_sms'] ?? '' ) );
        $opts['otp_sms'] = false !== strpos( $otp_sms, '[otp]' ) ? $otp_sms : '';

        $templates = $opts['sms_templates'] ?? [];
        foreach(array_keys( slb_message_keys() ) as $k){
            $templates[$k] = sanitize_textarea_field($_POST['sms_'.$k] ?? $templates[$k] ?? '');
        }
        $opts['sms_templates'] = $templates;

        $email_templates = $opts['email_templates'] ?? [];
        foreach(array_keys( slb_message_keys() ) as $k){
            // Fall back to what is already stored when a field is ABSENT from the
            // POST - exactly what the SMS loop above does. Without this, any save
            // that did not carry these fields overwrote the template with an empty
            // string, and an empty template makes slb_send_templated_email() return
            // false without a word: customers simply stop receiving email, with
            // nothing logged anywhere. A field that is present but deliberately
            // cleared is still honoured.
            $email_templates[$k.'_subject'] = isset($_POST['email_'.$k.'_subject'])
                ? sanitize_text_field( $_POST['email_'.$k.'_subject'] )
                : ( $email_templates[$k.'_subject'] ?? '' );
            $email_templates[$k] = isset($_POST['email_'.$k])
                ? wp_kses_post( $_POST['email_'.$k] )
                : ( $email_templates[$k] ?? '' );
        }
        $opts['email_templates'] = $email_templates;

        update_option('slb_warranty_opts',$opts);
        echo '<div class="updated"><p>Settings saved.</p></div>';
    }

    // ── 3.1.2: give old invoice files a name nobody can guess ──
    $private_result = null;
    if ( isset( $_POST['slb_private_invoices_nonce'] ) && wp_verify_nonce( $_POST['slb_private_invoices_nonce'], 'slb_private_invoices' ) ) {
        $private_result = slb_privatize_invoices_batch( 40 );
    }

    // ── Backlog tool: compress already-uploaded invoice files on demand ──
    $bulk_result = null;
    if ( isset($_POST['slb_bulk_compress_nonce']) && wp_verify_nonce($_POST['slb_bulk_compress_nonce'], 'slb_bulk_compress') ) {
        $bulk_result = slb_run_bulk_compression( 15 );
    }

    $templates = $opts['sms_templates'] ?? [];
    $email_templates = $opts['email_templates'] ?? [];

    $cf7_forms = [];
    if ( class_exists('WPCF7_ContactForm') ) {
        $posts = get_posts([
            'post_type' => 'wpcf7_contact_form',
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ]);
        foreach ($posts as $p) $cf7_forms[] = $p;
    }

    ?>
    <div class="wrap"><h1>SLB Warranty - Settings</h1>
    <form method="post">
      <?php wp_nonce_field('slb_settings_save','slb_settings_nonce'); ?>
      <table class="form-table">
    <?php
    echo '<tr><th colspan="2" style="padding-bottom:0"><h2 style="margin:0">Old form (Contact Form 7)</h2><p class="description" style="font-weight:normal">Only used while a page still shows the CF7 form. The new form is the shortcode <code>[aun_warranty_form]</code> and needs none of these.</p></th></tr>';
    echo '<tr><th>Contact Form 7 Form</th><td>';
    if (!empty($cf7_forms)) {
        echo '<select name="cf7_form_id">';
        echo '<option value="">-- Select Contact Form 7 --</option>';
        foreach ($cf7_forms as $f) {
            $selected = (intval($opts['cf7_form_id'] ?? 0) === intval($f->ID)) ? ' selected' : '';
            echo '<option value="' . intval($f->ID) . '"' . $selected . '>' . esc_html($f->ID . ' — ' . $f->post_title) . '</option>';
        }
        echo '</select>';
    } else {
        echo '<input name="cf7_form_id" value="' . esc_attr($opts['cf7_form_id'] ?? '') . '" />';
        echo '<p class="description">No Contact Form 7 forms found. Install/activate CF7 or enter numeric form ID (e.g. 117).</p>';
    }
    echo '</td></tr>';
    ?>

        <tr><th>CF7 field - serial</th><td><input name="field_serial" value="<?php echo esc_attr($opts['field_serial'] ?? 'serial-number'); ?>" /></td></tr>
        <tr><th>CF7 field - name</th><td><input name="field_name" value="<?php echo esc_attr($opts['field_name'] ?? 'full-name'); ?>" /></td></tr>
        <tr><th>CF7 field - phone</th><td><input name="field_phone" value="<?php echo esc_attr($opts['field_phone'] ?? 'phone'); ?>" /></td></tr>
        <tr><th>CF7 field - email</th><td><input name="field_email" value="<?php echo esc_attr($opts['field_email'] ?? 'email'); ?>" /></td></tr>
        <tr><th>CF7 field - product model</th><td><input name="field_model" value="<?php echo esc_attr($opts['field_model'] ?? 'model'); ?>" /></td></tr>
        <tr><th>CF7 field - invoice no</th><td><input name="field_invoice" value="<?php echo esc_attr($opts['field_invoice'] ?? 'invoice-number'); ?>" /></td></tr>
        <tr><th>CF7 field - purchase date</th><td><input name="field_date" value="<?php echo esc_attr($opts['field_date'] ?? 'purchase-date'); ?>" /></td></tr>
        <tr><th>CF7 field - dealer name</th><td><input name="field_dealer" value="<?php echo esc_attr($opts['field_dealer'] ?? 'dealer-name'); ?>" /></td></tr>

        <tr><th colspan="2" style="padding-bottom:0"><h2 style="margin:0">SMS and approval</h2></th></tr>
        <tr><th>Alpha SMS API URL</th><td><input name="alpha_api_url" style="width:100%" value="<?php echo esc_attr($opts['alpha_api_url'] ?? ''); ?>" /></td></tr>
        <tr><th>Alpha SMS API Key</th><td>
            <?php if ( defined('SLB_SMS_API_KEY') ) : ?>
                <input disabled value="••••••••••••••••" style="width:100%;color:#888;" />
                <p class="description">Key is set via <code>define('SLB_SMS_API_KEY', '...')</code> in <code>wp-config.php</code> and cannot be overridden here.</p>
            <?php else : ?>
                <input name="alpha_api_key" style="width:100%" value="<?php echo esc_attr($opts['alpha_api_key'] ?? ''); ?>" />
                <p class="description">For better security, define this as a constant in <code>wp-config.php</code>: <code>define('SLB_SMS_API_KEY', 'your-key');</code></p>
            <?php endif; ?>
        </td></tr>
        <tr><th>SMS Sender ID</th><td><input name="alpha_sender" value="<?php echo esc_attr($opts['alpha_sender'] ?? 'SmartLiving'); ?>" /></td></tr>

        <tr><th>Auto-approve rule</th>
          <td>
            <select name="auto_approve_rule">
              <option value="off" <?php selected($opts['auto_approve_rule'] ?? '', 'off'); ?>>Off (always pending)</option>
              <option value="match_serial" <?php selected($opts['auto_approve_rule'] ?? '', 'match_serial'); ?>>Auto-approve when serial exists (ignore distributor)</option>
              <option value="match_serial_and_distributor" <?php selected($opts['auto_approve_rule'] ?? '', 'match_serial_and_distributor'); ?>>Auto-approve when serial exists AND model matches (dealer from our records; an ERP dealer not in the Dealers list waits for staff)</option>
            </select>
          </td>
        </tr>

        <tr><th>Code SMS text</th><td><textarea name="otp_sms" rows="2" style="width:100%"><?php echo esc_textarea( slb_phone_otp_sms() ); ?></textarea><p class="description">Sent when a customer confirms their mobile number on the warranty form (and when registering a projector on the spare-parts form). <code>[otp]</code> = the 4-digit code (required), <code>[min]</code> = minutes it stays valid. A last line that lets the phone fill the code in is added by itself. Empty it and save to get the built-in text back.</p></td></tr>
        <tr><th>Support link</th><td><input name="support_url" style="width:100%" placeholder="<?php echo esc_attr( home_url( '/contact-us/' ) ); ?>" value="<?php echo esc_attr( $opts['support_url'] ?? '' ); ?>" />
          <p class="description">Where the registration form sends a customer whose model or shop looks wrong (<code>[aun_warranty_form]</code>). Empty = <?php echo esc_html( home_url( '/contact-us/' ) ); ?></p></td></tr>

      </table>

      <h2>SMS Templates (placeholders: {serial}, {start}, {end}, {invoice}, {name}, {phone})</h2>
      <p class="description" style="max-width:760px">Since 3.0 the form fills in the model and shop from your records, so it can no longer get them wrong: the separate &ldquo;not found&rdquo; and &ldquo;mismatch&rdquo; messages are retired, and anything that needs checking sends the one <em>Received</em> message. The customer sees every other answer on screen.</p>
      <?php foreach(array_keys( slb_message_keys() ) as $k): ?>
        <p><strong><?php echo ucwords(str_replace('_',' ',$k)); ?> SMS template</strong> <span class="description"><?php echo esc_html( slb_message_keys()[ $k ] ); ?></span><br/>
        <textarea name="sms_<?php echo $k; ?>" rows="3" style="width:100%"><?php echo esc_textarea($templates[$k] ?? ''); ?></textarea></p>
      <?php endforeach; ?>

      <h2>Email Templates (subject & body allowed — placeholders: {serial}, {start}, {end}, {invoice}, {name}, {phone}, {year})</h2>
      <?php foreach(array_keys( slb_message_keys() ) as $k):
         $label = ucwords(str_replace('_',' ',$k));
         $sub = $email_templates[$k . '_subject'] ?? ($k === 'approved' ? 'Warranty approved for {serial}' : $label.' - Warranty update for {serial}');
         $body = $email_templates[$k] ?? '';
      ?>
        <p><strong><?php echo $label; ?> Email subject</strong> <span class="description"><?php echo esc_html( slb_message_keys()[ $k ] ); ?></span><br/>
        <input name="email_<?php echo $k; ?>_subject" style="width:100%" value="<?php echo esc_attr($sub); ?>" /></p>
        <p><strong><?php echo $label; ?> Email body</strong><br/>
        <textarea name="email_<?php echo $k; ?>" rows="6" style="width:100%"><?php echo esc_textarea($body); ?></textarea></p>
      <?php endforeach; ?>

      <p><input type="submit" class="button-primary" value="Save Settings" /></p>
    </form>

    <hr style="margin:28px 0" />
    <h2>🔒 Rename old invoice files</h2>
    <p class="description" style="max-width:760px">
        Invoices sent through the old form before version 3.1.2 kept the phone camera's file name
        (for example <code>IMG_20261104_153012.jpg</code>), which is a date and time, so someone could guess
        the address of a customer's invoice. This gives each of them a random name and updates the link on
        its registration. Nothing is deleted. It works in batches; keep clicking until it says <em>finished</em>.
    </p>
    <?php
    if ( $private_result ) {
        echo '<div class="notice notice-success" style="max-width:760px"><p>';
        echo 'Renamed <strong>' . (int) $private_result['renamed'] . '</strong> file(s) in this batch'
           . ( $private_result['missing'] ? ', ' . (int) $private_result['missing'] . ' file(s) no longer on the server (left as they are)' : '' )
           . ( $private_result['failed'] ? ', <strong>' . (int) $private_result['failed'] . ' could not be renamed</strong> (check folder permissions)' : '' ) . '. ';
        echo $private_result['left'] ? 'About <strong>' . (int) $private_result['left'] . '</strong> left — click again.' : '✅ <strong>Finished.</strong> Every invoice on record has a private name.';
        echo '</p></div>';
    }
    $private_left = slb_privatize_invoices_left();
    ?>
    <form method="post" style="margin-bottom:24px">
        <?php wp_nonce_field( 'slb_private_invoices', 'slb_private_invoices_nonce' ); ?>
        <p>
            <button type="submit" class="button button-primary" <?php disabled( 0 === $private_left ); ?>>Rename the next 40</button>
            <span style="margin-left:10px;color:#646970"><?php echo 0 === $private_left ? 'Nothing to do: every invoice file already has a private name.' : (int) $private_left . ' invoice file(s) still have a guessable name.'; ?></span>
        </p>
    </form>

    <hr style="margin:28px 0" />
    <h2>🗜️ Compress existing invoice images</h2>
    <p class="description" style="max-width:760px">
        Shrinks invoice files uploaded <strong>before</strong> auto-compression was active (or that the
        background job missed). It runs in small batches so it can't time out — just keep clicking until
        it says <em>finished</em>. Images are resized/re-encoded; PDFs compress if Ghostscript is available.
        Files that are already small are skipped automatically, so it's always safe to run.
    </p>
    <?php
    $t_regs_c    = $wpdb->prefix . 'slb_registrations';
    $total_files = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t_regs_c WHERE invoice_file <> ''" );
    $cursor      = max( 0, (int) get_option( 'slb_compress_cursor', 0 ) );

    if ( $bulk_result ) {
        $saved_h = size_format( $bulk_result['saved'] ?: 0, 2 );
        echo '<div class="notice notice-success" style="max-width:760px"><p>';
        echo 'Batch done: processed <strong>' . intval($bulk_result['done']) . '</strong> file(s), '
           . '<strong>' . intval($bulk_result['shrunk']) . '</strong> shrunk, saving <strong>' . esc_html($saved_h) . '</strong>. ';
        if ( $bulk_result['finished'] ) {
            echo '✅ <strong>All ' . intval($bulk_result['grand_total']) . ' files processed.</strong>';
        } else {
            echo 'Progress: <strong>' . intval($bulk_result['processed']) . ' / ' . intval($bulk_result['grand_total']) . '</strong> — click again to continue.';
        }
        echo '</p></div>';
        $cursor = $bulk_result['finished'] ? 0 : $bulk_result['processed'];
    }
    $remaining = max( 0, $total_files - $cursor );
    ?>
    <form method="post" style="margin-bottom:24px">
        <?php wp_nonce_field('slb_bulk_compress','slb_bulk_compress_nonce'); ?>
        <p>
            <button type="submit" class="button button-primary">Compress next batch (15 files)</button>
            <span style="margin-left:10px;color:#646970">
                <?php echo intval($total_files); ?> invoice file(s) on record<?php
                    if ( $cursor > 0 && $remaining > 0 ) echo ', ~' . intval($remaining) . ' remaining this pass';
                ?>.
            </span>
        </p>
    </form>

    <h2>REST Secret Key</h2>
    <p>Secret key for ERP import (header <code>x-slb-key</code>): <code><?php echo esc_html($opts['rest_secret_key'] ?? ''); ?></code></p>

    </div>
    <?php
}

/* -----------------------------------------------------------------------
   Products admin
   ----------------------------------------------------------------------- */
function slb_admin_products(){
    if(!current_user_can('manage_options')) wp_die('No permission');
    global $wpdb;
    $t_prods = $wpdb->prefix.'slb_products';

    // AUTO-FIX: Check if table exists
    if($wpdb->get_var("SHOW TABLES LIKE '$t_prods'") != $t_prods) {
        $charset_collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE $t_prods (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(191) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY name_unique (name)
        ) $charset_collate;";
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    $has_erp_col = !empty($wpdb->get_results("SHOW COLUMNS FROM $t_prods LIKE 'erp_product_id'"));
    $base_url    = admin_url('admin.php?page=slb-warranty-products');

    // ── Handle Add ──
    if(isset($_POST['add_prod_nonce']) && wp_verify_nonce($_POST['add_prod_nonce'],'slb_add_prod')){
        $name = sanitize_text_field($_POST['prod_name'] ?? '');
        if($name){
            $wpdb->insert($t_prods, ['name'=>$name]);
            $new_id  = $wpdb->insert_id;
            $erp_pid = absint($_POST['prod_erp_id'] ?? 0);
            if($new_id && $erp_pid && $has_erp_col){
                $wpdb->update($t_prods, ['erp_product_id'=>$erp_pid], ['id'=>$new_id], ['%d'], ['%d']);
            }
            wp_safe_redirect(add_query_arg('slb_msg','added',$base_url)); exit;
        }
    }

    // ── Handle Delete ──
    if(isset($_GET['action']) && $_GET['action']=='delete_prod' && isset($_GET['id']) && check_admin_referer('slb_delete_prod','slb_delete_nonce')){
        $wpdb->delete($t_prods, ['id'=>intval($_GET['id'])]);
        wp_safe_redirect(add_query_arg('slb_msg','deleted',$base_url)); exit;
    }

    // ── Handle Edit ──
    if(isset($_POST['edit_prod_nonce']) && wp_verify_nonce($_POST['edit_prod_nonce'],'slb_edit_prod')){
        $id = intval($_POST['prod_edit_id']);
        $name = sanitize_text_field($_POST['prod_edit_name']);
        $wpdb->update($t_prods, ['name'=>$name], ['id'=>$id], ['%s'], ['%d']);
        if($has_erp_col){
            $erp_pid = absint($_POST['prod_erp_id'] ?? 0);
            $wpdb->update($t_prods, ['erp_product_id'=>($erp_pid ?: null)], ['id'=>$id], [$erp_pid ? '%d' : null], ['%d']);
        }
        wp_safe_redirect(add_query_arg('slb_msg','updated',$base_url)); exit;
    }

    // ── Flash message ──
    $msg = sanitize_text_field($_GET['slb_msg'] ?? '');
    $msg_map = ['added'=>'Product added.','updated'=>'Product updated.','deleted'=>'Product deleted.'];
    if(isset($msg_map[$msg])) echo '<div class="notice notice-success is-dismissible"><p>'.esc_html($msg_map[$msg]).'</p></div>';

    // ── Editing? load row ──
    $editing = null;
    if(!empty($_GET['edit_id'])){
        $editing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t_prods WHERE id=%d", intval($_GET['edit_id'])));
    }

    $prods = $wpdb->get_results("SELECT * FROM $t_prods ORDER BY name ASC");
    ?>
    <div class="wrap slb-wrap"><h1 class="slb-title"><span class="dashicons dashicons-archive"></span> Products</h1><p class="slb-subtitle">Product models available for warranty registration.</p>

    <?php if($editing): /* ── EDIT FORM AT TOP ── */
        $current_erp_id = ($has_erp_col && isset($editing->erp_product_id)) ? intval($editing->erp_product_id) : 0;
        ?>
        <div class="card" style="max-width:600px;padding:16px 20px;margin-bottom:20px;border-left:4px solid #2271b1;">
            <h2 style="margin-top:0">Edit Product: <?php echo esc_html($editing->name); ?></h2>
            <form method="post">
              <?php wp_nonce_field('slb_edit_prod','edit_prod_nonce'); ?>
              <input type="hidden" name="prod_edit_id" value="<?php echo intval($editing->id); ?>" />
              <table class="form-table">
                <tr><th>Product Model Name</th><td><input name="prod_edit_name" required value="<?php echo esc_attr($editing->name); ?>" style="width:300px;" /></td></tr>
                <?php if($has_erp_col): ?>
                <tr><th>ERP Product ID</th><td>
                    <input name="prod_erp_id" type="number" min="0" value="<?php echo esc_attr($current_erp_id ?: ''); ?>" placeholder="e.g. 7" style="width:120px;" />
                    <p class="description">From the ERP URL when editing this product, e.g. <code>/products/7</code></p>
                </td></tr>
                <?php endif; ?>
              </table>
              <p>
                <input type="submit" class="button button-primary" value="Save Changes" />
                <a href="<?php echo esc_url($base_url); ?>" class="button">Cancel</a>
              </p>
            </form>
        </div>
    <?php else: /* ── ADD FORM ── */ ?>
        <h2>Add Product Model</h2>
        <form method="post">
          <?php wp_nonce_field('slb_add_prod','add_prod_nonce'); ?>
          <table class="form-table">
            <tr><th>Product Model Name</th><td><input name="prod_name" required placeholder="e.g. A32" /></td></tr>
            <?php if($has_erp_col): ?>
            <tr><th>ERP Product ID</th><td>
                <input name="prod_erp_id" type="number" min="0" placeholder="e.g. 7" style="width:120px;" />
                <p class="description">Product ID from the ERP (visible in the URL when editing the product, e.g. <code>/products/7</code>). Required for automatic serial import.</p>
            </td></tr>
            <?php endif; ?>
          </table>
          <p><input type="submit" class="button button-primary" value="Add Product" /></p>
        </form>
    <?php endif; ?>

    <h2>Product Models List</h2>
    <table class="widefat fixed striped">
        <thead><tr>
            <th style="width:60px">ID</th>
            <th>Name</th>
            <?php if($has_erp_col): ?><th style="width:140px">ERP Product ID</th><?php endif; ?>
            <th style="width:160px">Actions</th>
        </tr></thead>
        <tbody>
        <?php if(empty($prods)): ?>
            <tr><td colspan="<?php echo $has_erp_col ? 4 : 3; ?>" style="text-align:center;color:#888;padding:20px">No products added yet.</td></tr>
        <?php else: foreach($prods as $p):
            $edit_link = add_query_arg(['page'=>'slb-warranty-products','edit_id'=>$p->id], admin_url('admin.php'));
            $delete_link = wp_nonce_url(add_query_arg(['page'=>'slb-warranty-products','action'=>'delete_prod','id'=>$p->id], admin_url('admin.php')), 'slb_delete_prod', 'slb_delete_nonce');
            $erp_id = ($has_erp_col && !empty($p->erp_product_id)) ? intval($p->erp_product_id) : 0;
            ?>
            <tr>
                <td><?php echo intval($p->id); ?></td>
                <td><strong><?php echo esc_html($p->name); ?></strong></td>
                <?php if($has_erp_col): ?>
                <td>
                    <?php if($erp_id): ?>
                        <span style="display:inline-block;background:#dcfce7;color:#166534;padding:2px 10px;border-radius:12px;font-weight:700;font-size:13px"><?php echo $erp_id; ?></span>
                    <?php else: ?>
                        <span style="display:inline-block;background:#f3f4f6;color:#9ca3af;padding:2px 10px;border-radius:12px;font-size:12px">Not set</span>
                    <?php endif; ?>
                </td>
                <?php endif; ?>
                <td>
                    <a class="button" href="<?php echo esc_url($edit_link); ?>">Edit</a>
                    <a class="button button-secondary" href="<?php echo esc_url($delete_link); ?>" onclick="return confirm('Delete this product?')">Delete</a>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>

    </div>
    <?php
}

/* -----------------------------------------------------------------------
   Distributors admin
   ----------------------------------------------------------------------- */
function slb_admin_distributors(){
    if(!current_user_can('manage_options')) wp_die('No permission');
    global $wpdb;
    $t_dist    = $wpdb->prefix.'slb_distributors';
    $t_serials = $wpdb->prefix.'slb_serials';
    $t_regs    = $wpdb->prefix.'slb_registrations';

    // Auto-repair: add address column if missing — runs once per DB version, not on every load
    if ( get_option('slb_db_version', '0') < '1.4' ) {
        $has_col = $wpdb->get_results("SHOW COLUMNS FROM $t_dist LIKE 'address'");
        if(empty($has_col)){
            $wpdb->query("ALTER TABLE $t_dist ADD COLUMN address varchar(255) DEFAULT NULL AFTER name");
        }
        update_option('slb_db_version', '1.4');
    }

    $has_erp_col = in_array( 'erp_customer_id', (array) $wpdb->get_col( "SHOW COLUMNS FROM $t_dist" ), true );
    $base_url    = admin_url('admin.php?page=slb-warranty-distributors');

    // 3.2.0: this list is FILLED FROM THE ERP (AUN App API, daily: the ERP customer group
    // "Dealers"), and customers never choose from it -- the dealer comes from the serial.
    // Typing here is only the fallback for when the ERP cannot fill it.
    $erp_fill = class_exists( 'AUN_App_Directory' );
    $last     = $erp_fill ? get_option( AUN_App_Directory::OPTION ) : null;
    $fill_ok  = is_array( $last ) && ! empty( $last['ok'] );

    // Rows something points at: serials, registrations. Deleting one of those would cut
    // the link (old registrations would lose their dealer), so only an unused row goes.
    $used = function ( $id ) use ( $wpdb, $t_serials, $t_regs ) {
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t_serials WHERE distributor_id=%d", $id ) )
             + (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t_regs WHERE distributor_id=%d", $id ) );
    };

    if(isset($_POST['add_dist_nonce']) && wp_verify_nonce($_POST['add_dist_nonce'],'slb_add_dist')){
        $name    = sanitize_text_field($_POST['dist_name']    ?? '');
        $address = sanitize_text_field($_POST['dist_address'] ?? '');
        $code    = sanitize_text_field($_POST['dist_code']    ?? '');
        if($name){
            $wpdb->insert($t_dist, ['name'=>$name, 'address'=>$address, 'code'=>$code]);
            $new_id  = $wpdb->insert_id;
            $erp_cid = absint($_POST['dist_erp_id'] ?? 0);
            if($new_id && $erp_cid && $has_erp_col){
                $wpdb->update($t_dist, ['erp_customer_id'=>$erp_cid], ['id'=>$new_id], ['%d'], ['%d']);
            }
            wp_safe_redirect(add_query_arg('slb_msg','added',$base_url)); exit;
        }
    }

    if(isset($_GET['action']) && $_GET['action']=='delete_dist' && isset($_GET['id']) && check_admin_referer('slb_delete_dist','slb_delete_nonce')){
        $id = intval($_GET['id']);
        if ( $used( $id ) ) {
            wp_safe_redirect(add_query_arg('slb_msg','in_use',$base_url)); exit;
        }
        $wpdb->delete($t_dist, ['id'=>$id]);
        wp_safe_redirect(add_query_arg('slb_msg','deleted',$base_url)); exit;
    }

    if(isset($_POST['edit_dist_nonce']) && wp_verify_nonce($_POST['edit_dist_nonce'],'slb_edit_dist')){
        $id      = intval($_POST['dist_edit_id']);
        $name    = sanitize_text_field($_POST['dist_edit_name']);
        $address = sanitize_text_field($_POST['dist_edit_address']);
        $wpdb->update($t_dist, ['name'=>$name, 'address'=>$address], ['id'=>$id], ['%s','%s'], ['%d']);
        if($has_erp_col){
            $erp_cid = absint($_POST['dist_erp_id'] ?? 0);
            $wpdb->update($t_dist, ['erp_customer_id'=>($erp_cid ?: null)], ['id'=>$id], [$erp_cid ? '%d' : null], ['%d']);
        }
        wp_safe_redirect(add_query_arg('slb_msg','updated',$base_url)); exit;
    }

    // Flash message
    $msg = sanitize_text_field($_GET['slb_msg'] ?? '');
    $msg_map = ['added'=>'Dealer added.','updated'=>'Dealer updated.','deleted'=>'Dealer deleted.'];
    if(isset($msg_map[$msg])) echo '<div class="notice notice-success is-dismissible"><p>'.esc_html($msg_map[$msg]).'</p></div>';
    if('in_use' === $msg) echo '<div class="notice notice-error is-dismissible"><p>Not deleted: serials or registrations point at this dealer. It stays, so their records keep their dealer.</p></div>';
    $dir_msg = sanitize_text_field($_GET['aun_dir'] ?? '');
    if('ok' === $dir_msg) echo '<div class="notice notice-success is-dismissible"><p>Filled from the ERP.</p></div>';
    if('err' === $dir_msg) echo '<div class="notice notice-error is-dismissible"><p>The ERP fill did not work — see the reason below.</p></div>';

    // Editing? load row
    $editing = null;
    if(!empty($_GET['edit_id'])){
        $editing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t_dist WHERE id=%d", intval($_GET['edit_id'])));
    }

    $dists     = $wpdb->get_results("SELECT * FROM $t_dist ORDER BY name ASC");
    $n_serials = [];
    foreach ( (array) $wpdb->get_results( "SELECT distributor_id d, COUNT(*) n FROM $t_serials WHERE distributor_id IS NOT NULL GROUP BY distributor_id" ) as $r ) { $n_serials[ (int) $r->d ] = (int) $r->n; }
    $n_regs = [];
    foreach ( (array) $wpdb->get_results( "SELECT distributor_id d, COUNT(*) n FROM $t_regs WHERE distributor_id IS NOT NULL GROUP BY distributor_id" ) as $r ) { $n_regs[ (int) $r->d ] = (int) $r->n; }
    $linked = 0;
    foreach ( (array) $dists as $d ) { if ( $has_erp_col && ! empty( $d->erp_customer_id ) ) { $linked++; } }

    // The by-hand tools are folded away while the ERP fill works, open when it does not.
    $manual_open = $editing || ! $erp_fill || ! $fill_ok;
    ?>
    <div class="wrap slb-wrap"><h1 class="slb-title"><span class="dashicons dashicons-businessperson"></span> Dealers</h1>
    <p class="slb-subtitle">Filled automatically from the ERP (customer group <strong>Dealers</strong>) once a day. Customers never choose a dealer: when they enter the serial number, the dealer we supplied it to is shown to them and saved with the registration.</p>

    <div class="slb-card" style="max-width:900px">
        <h2 style="margin-top:0"><span class="dashicons dashicons-update"></span> From the ERP</h2>
        <?php if ( ! $erp_fill ) : ?>
            <p><span style="color:#b45309;font-weight:600">The AUN App API plugin is not active</span>, so this list cannot fill itself. Add dealers by hand below.</p>
        <?php else : ?>
            <p style="margin:0 0 8px">
            <?php
            if ( ! is_array( $last ) ) {
                echo 'Not filled yet — the first daily fill runs soon, or fill it now.';
            } elseif ( $fill_ok ) {
                printf( 'Last fill <strong>%s</strong>: %d dealers added, %d linked, %d filled in.', esc_html( (string) $last['at'] ), (int) $last['dealers_added'], (int) $last['dealers_linked'], (int) $last['dealers_filled'] );
                $dealer_skips = array_values( array_filter( (array) ( $last['skipped'] ?? [] ), function ( $x ) { return 0 === strpos( (string) $x, 'Shop ' ); } ) );
                if ( $dealer_skips ) {
                    echo '<br><span style="color:#b45309;font-weight:600">Not added:</span> ' . esc_html( implode( ' · ', array_slice( $dealer_skips, 0, 8 ) ) );
                }
            } else {
                echo '<span style="color:#b91c1c;font-weight:600">Last fill ' . esc_html( (string) $last['at'] ) . ' failed:</span> ' . esc_html( (string) $last['error'] );
            }
            ?>
            </p>
            <p style="margin:0 0 8px"><?php echo (int) $linked; ?> of <?php echo count( (array) $dists ); ?> dealers are linked to an ERP contact. A dealer missing here is a contact that is not in the ERP's <strong>Dealers</strong> customer group, or is marked inactive there — fix it in the ERP, then fill again.</p>
            <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=aun_app_directory_fill' ), 'aun_app_directory_fill' ) ); ?>">Fill from the ERP now</a>
        <?php endif; ?>
    </div>

    <h2 style="margin-top:24px">Dealers (<?php echo count( (array) $dists ); ?>)</h2>
    <table class="widefat fixed striped">
        <thead><tr>
            <th style="width:50px">ID</th>
            <th>Name</th>
            <th>Address</th>
            <?php if($has_erp_col): ?><th style="width:150px">ERP contact</th><?php endif; ?>
            <th style="width:70px">Serials</th>
            <th style="width:100px">Registrations</th>
            <th style="width:200px">Actions</th>
        </tr></thead>
        <tbody>
        <?php if(empty($dists)): ?>
            <tr><td colspan="<?php echo $has_erp_col ? 7 : 6; ?>" style="text-align:center;color:#888;padding:20px">No dealers yet — fill from the ERP above.</td></tr>
        <?php else: foreach($dists as $d):
            $cs = $n_serials[ (int) $d->id ] ?? 0;
            $cr = $n_regs[ (int) $d->id ] ?? 0;
            $edit_link    = add_query_arg(['page'=>'slb-warranty-distributors','edit_id'=>$d->id], admin_url('admin.php'));
            $delete_link  = wp_nonce_url(add_query_arg(['page'=>'slb-warranty-distributors','action'=>'delete_dist','id'=>$d->id], admin_url('admin.php')), 'slb_delete_dist', 'slb_delete_nonce');
            $serials_link = add_query_arg(['page'=>'slb-warranty-serials','dist_filter'=>$d->id], admin_url('admin.php'));
            $erp_cid = ($has_erp_col && !empty($d->erp_customer_id)) ? intval($d->erp_customer_id) : 0;
            ?>
            <tr>
                <td><?php echo intval($d->id); ?></td>
                <td><strong><?php echo esc_html($d->name); ?></strong></td>
                <td><?php echo esc_html($d->address); ?></td>
                <?php if($has_erp_col): ?>
                <td>
                    <?php if($erp_cid): ?>
                        <span style="display:inline-block;background:#dcfce7;color:#166534;padding:2px 10px;border-radius:12px;font-weight:700;font-size:13px">#<?php echo $erp_cid; ?></span>
                    <?php else: ?>
                        <span title="Typed by hand, and no ERP dealer has this name. Kept because old records may point at it; new sales never use it." style="display:inline-block;background:#fef3c7;color:#92400e;padding:2px 10px;border-radius:12px;font-size:12px">Old entry · not in ERP</span>
                    <?php endif; ?>
                </td>
                <?php endif; ?>
                <td><?php echo intval($cs); ?></td>
                <td><?php echo intval($cr); ?></td>
                <td>
                    <a class="button" href="<?php echo esc_url($serials_link); ?>">Serials</a>
                    <?php if ( $manual_open ) : ?>
                        <a class="button" href="<?php echo esc_url($edit_link); ?>">Edit</a>
                        <?php if ( ! $cs && ! $cr ) : ?>
                            <a class="button button-secondary" href="<?php echo esc_url($delete_link); ?>" onclick="return confirm('Delete this dealer? Nothing points at it.')">Delete</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>

    <details style="margin-top:24px;max-width:900px" <?php echo $manual_open ? 'open' : ''; ?>>
        <summary style="cursor:pointer;font-weight:600;font-size:14px">Add or edit a dealer by hand<?php echo $manual_open ? '' : ' (not needed while the ERP fill works)'; ?></summary>
        <p class="description" style="margin:8px 0 12px">Only for when the ERP cannot fill this list. The daily fill links a hand-typed dealer to the ERP by its exact name, and never renames or deletes anything.</p>
    <?php if($editing): /* ── EDIT FORM ── */
        $current_erp_cid = ($has_erp_col && isset($editing->erp_customer_id)) ? intval($editing->erp_customer_id) : 0;
        ?>
        <div class="card" style="max-width:600px;padding:16px 20px;margin-bottom:20px;border-left:4px solid #2271b1;">
            <h2 style="margin-top:0">Edit dealer: <?php echo esc_html($editing->name); ?></h2>
            <form method="post">
              <?php wp_nonce_field('slb_edit_dist','edit_dist_nonce'); ?>
              <input type="hidden" name="dist_edit_id" value="<?php echo intval($editing->id); ?>" />
              <table class="form-table">
                <tr><th>Name</th><td><input name="dist_edit_name" required value="<?php echo esc_attr($editing->name); ?>" style="width:300px;" />
                    <p class="description">Shown to customers. Pending registrations compare the dealer by this name, so rename only when needed.</p></td></tr>
                <tr><th>Address</th><td><input name="dist_edit_address" value="<?php echo esc_attr($editing->address); ?>" style="width:300px;" /></td></tr>
                <?php if($has_erp_col): ?>
                <tr><th>ERP Contact ID</th><td>
                    <input name="dist_erp_id" type="number" min="0" value="<?php echo esc_attr($current_erp_cid ?: ''); ?>" placeholder="e.g. 160" style="width:120px;" />
                    <p class="description">From the ERP URL when viewing this dealer, e.g. <code>/contacts/160</code></p>
                </td></tr>
                <?php endif; ?>
              </table>
              <p>
                <input type="submit" class="button button-primary" value="Save Changes" />
                <a href="<?php echo esc_url($base_url); ?>" class="button">Cancel</a>
              </p>
            </form>
        </div>
    <?php else: /* ── ADD FORM ── */ ?>
        <div class="slb-card slb-card-accent" style="max-width:600px">
        <h2><span class="dashicons dashicons-plus-alt"></span> Add dealer</h2>
        <form method="post">
          <?php wp_nonce_field('slb_add_dist','add_dist_nonce'); ?>
          <table class="form-table">
            <tr><th>Name</th><td><input name="dist_name" required style="width:300px;" /></td></tr>
            <tr><th>Address / Location</th><td><input name="dist_address" placeholder="e.g. Dhaka, Gulshan" style="width:300px;" /></td></tr>
            <tr><th>Code (optional)</th><td><input name="dist_code" style="width:100px;" /></td></tr>
            <?php if($has_erp_col): ?>
            <tr><th>ERP Contact ID</th><td>
                <input name="dist_erp_id" type="number" min="0" placeholder="e.g. 160" style="width:120px;" />
                <p class="description">The number in the ERP URL when viewing this dealer (e.g. <code>/contacts/160</code>). Without it, the dealer's ERP sales cannot be linked to it.</p>
            </td></tr>
            <?php endif; ?>
          </table>
          <p><input type="submit" class="button button-primary" value="Add dealer" /></p>
        </form>
        </div>
    <?php endif; ?>
    </details>

    </div>
    <?php
}

/* -----------------------------------------------------------------------
   DISTRIBUTOR select handlers (UPDATED: Shows Address in dropdown)
   ----------------------------------------------------------------------- */
add_action( 'wpcf7_init', function() {
    if ( function_exists( 'wpcf7_add_form_tag' ) ) {
        wpcf7_add_form_tag( array( 'slb_distributor_select', 'slb_distributor_select*' ), 'slb_cf7_distributor_tag_handler', array( 'name-attr' => true ) );
        wpcf7_add_form_tag( array( 'slb_product_select', 'slb_product_select*' ), 'slb_cf7_product_tag_handler', array( 'name-attr' => true ) );
    }
} );

function slb_cf7_distributor_tag_handler( $tag ) {
    global $wpdb;
    if ( ! class_exists( 'WPCF7_FormTag' ) ) return '';
    $tag = new WPCF7_FormTag( $tag );
    if ( empty( $tag->name ) ) return '';

    $t_dist = $wpdb->prefix . 'slb_distributors';
    $dists = $wpdb->get_results( "SELECT id, name, address FROM $t_dist ORDER BY name ASC" );

    $id = $tag->get_id_option();
    $classes = $tag->get_class_option();
    $placeholder = 'Select shop';
    if ( ! empty( $tag->options ) ) {
        foreach ( $tag->options as $opt ) {
            if ( strpos( $opt, 'placeholder:' ) === 0 ) {
                $placeholder = substr( $opt, 12 );
            }
        }
    }

    $class = wpcf7_form_controls_class( $tag->type, 'wpcf7-select' );
    if ( $tag->is_required() ) $class .= ' wpcf7-validates-as-required';
    if ( $classes ) $class .= ' ' . $classes;

    $atts = array();
    $atts['class'] = $class;
    $atts['id'] = $id;
    $atts['name'] = $tag->name;
    $atts['aria-required'] = $tag->is_required() ? 'true' : 'false';

    $atts_html = '';
    foreach ( $atts as $key => $val ) {
        if ( isset( $val ) && '' !== $val ) {
            $atts_html .= ' ' . $key . '="' . esc_attr( $val ) . '"';
        }
    }

    $options_html = '<option value="">' . esc_html( $placeholder ) . '</option>';
    foreach ( $dists as $d ) {
        // Concatenate Name and Address if address exists
        $label = $d->name;
        if ( ! empty( $d->address ) ) {
            $label .= ' (' . $d->address . ')';
        }
        $options_html .= '<option value="' . esc_attr( $d->name ) . '">' . esc_html( $label ) . '</option>';
    }

    $html = sprintf( '<select %1$s>%2$s</select>', $atts_html, $options_html );
    $validation_error = wpcf7_get_validation_error( $tag->name );
    $class_wrapper = 'wpcf7-form-control-wrap ' . sanitize_html_class( $tag->name );

    return sprintf(
        '<span class="%1$s" data-name="%2$s">%3$s%4$s</span>',
        esc_attr( $class_wrapper ), esc_attr( $tag->name ), $html, $validation_error
    );
}

// Distributor Validation
add_filter( 'wpcf7_validate_slb_distributor_select', 'slb_cf7_validate_distributor_select', 10, 2 );
add_filter( 'wpcf7_validate_slb_distributor_select*', 'slb_cf7_validate_distributor_select', 10, 2 );

function slb_cf7_validate_distributor_select( $result, $tag ) {
    if ( ! ( $tag instanceof WPCF7_FormTag ) ) $tag = new WPCF7_FormTag( $tag );
    $name  = $tag->name;
    $value = isset( $_POST[$name] ) ? trim( wp_unslash( $_POST[$name] ) ) : '';
    if ( '' === $value ) {
        if ( $tag->is_required() ) {
            $result->invalidate( $tag, 'Please select a distributor.' );
        }
    } elseif ( ! slb_is_known_distributor( $value ) ) {
        // This used to check only that SOMETHING was sent. A stale cached copy of
        // the form, or an edited request, could therefore register against a shop
        // that is not (or no longer) on the list -- "Star Technology" got in this way.
        $result->invalidate( $tag, 'Please choose your shop from the list.' );
    }
    return $result;
}

/** Is this exactly the name of a shop in the distributor list? */
function slb_is_known_distributor( $name ) {
    global $wpdb;
    $name = trim( (string) $name );
    if ( '' === $name ) return false;
    return (bool) $wpdb->get_var( $wpdb->prepare(
        "SELECT 1 FROM {$wpdb->prefix}slb_distributors WHERE name = %s LIMIT 1", $name ) );
}

/** Is this exactly the name of a product in the product list? */
function slb_is_known_product( $name ) {
    global $wpdb;
    $name = trim( (string) $name );
    if ( '' === $name ) return false;
    return (bool) $wpdb->get_var( $wpdb->prepare(
        "SELECT 1 FROM {$wpdb->prefix}slb_products WHERE name = %s LIMIT 1", $name ) );
}

/* -----------------------------------------------------------------------
   PRODUCT select handlers
   ----------------------------------------------------------------------- */
function slb_cf7_product_tag_handler( $tag ) {
    global $wpdb;
    if ( ! class_exists( 'WPCF7_FormTag' ) ) return '';
    $tag = new WPCF7_FormTag( $tag );
    if ( empty( $tag->name ) ) return '';

    $t_prods = $wpdb->prefix . 'slb_products';
    $prods = $wpdb->get_results( "SELECT id, name FROM $t_prods ORDER BY name ASC" );

    $id = $tag->get_id_option();
    $classes = $tag->get_class_option();
    $placeholder = 'Select model';
    if ( ! empty( $tag->options ) ) {
        foreach ( $tag->options as $opt ) {
            if ( strpos( $opt, 'placeholder:' ) === 0 ) {
                $placeholder = substr( $opt, 12 );
            }
        }
    }

    $class = wpcf7_form_controls_class( $tag->type, 'wpcf7-select' );
    if ( $tag->is_required() ) $class .= ' wpcf7-validates-as-required';
    if ( $classes ) $class .= ' ' . $classes;

    $atts = array();
    $atts['class'] = $class;
    $atts['id'] = $id;
    $atts['name'] = $tag->name;
    $atts['aria-required'] = $tag->is_required() ? 'true' : 'false';

    $atts_html = '';
    foreach ( $atts as $key => $val ) {
        if ( isset( $val ) && '' !== $val ) {
            $atts_html .= ' ' . $key . '="' . esc_attr( $val ) . '"';
        }
    }

    $options_html = '<option value="">' . esc_html( $placeholder ) . '</option>';
    foreach ( $prods as $p ) {
        $options_html .= '<option value="' . esc_attr( $p->name ) . '">' . esc_html( $p->name ) . '</option>';
    }

    $html = sprintf( '<select %1$s>%2$s</select>', $atts_html, $options_html );
    $validation_error = wpcf7_get_validation_error( $tag->name );
    $class_wrapper = 'wpcf7-form-control-wrap ' . sanitize_html_class( $tag->name );

    return sprintf(
        '<span class="%1$s" data-name="%2$s">%3$s%4$s</span>',
        esc_attr( $class_wrapper ), esc_attr( $tag->name ), $html, $validation_error
    );
}

// Product Validation
add_filter( 'wpcf7_validate_slb_product_select', 'slb_cf7_validate_product_select', 10, 2 );
add_filter( 'wpcf7_validate_slb_product_select*', 'slb_cf7_validate_product_select', 10, 2 );

function slb_cf7_validate_product_select( $result, $tag ) {
    if ( ! ( $tag instanceof WPCF7_FormTag ) ) $tag = new WPCF7_FormTag( $tag );
    $name  = $tag->name;
    $value = isset( $_POST[$name] ) ? trim( wp_unslash( $_POST[$name] ) ) : '';
    if ( '' === $value ) {
        if ( $tag->is_required() ) {
            $result->invalidate( $tag, 'Please select a product model.' );
        }
    } elseif ( ! slb_is_known_product( $value ) ) {
        $result->invalidate( $tag, 'Please choose your projector model from the list.' );
    }
    return $result;
}

/* -----------------------------------------------------------------------
   Serials admin: prevents deletion if approved registration exists
   ----------------------------------------------------------------------- */
function slb_admin_serials(){
    if(!current_user_can('manage_options')) wp_die('No permission');
    global $wpdb;
    $t_serials = $wpdb->prefix.'slb_serials';
    $t_dist = $wpdb->prefix.'slb_distributors';
    $t_regs = $wpdb->prefix.'slb_registrations';

    $base_url = admin_url('admin.php?page=slb-warranty-serials');

    // handle delete serial via GET (admin nonce) - protected against deleting approved serials
    if(isset($_GET['action']) && $_GET['action']=='delete_serial' && isset($_GET['id']) && check_admin_referer('slb_delete_serial','slb_delete_serial_nonce')){
        $id = intval($_GET['id']);
        $row = $wpdb->get_row($wpdb->prepare("SELECT serial FROM $t_serials WHERE id=%d",$id));
        if($row){
            $approved = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t_regs WHERE serial=%s AND status=%s", $row->serial, 'approved'));
            if($approved > 0){
                wp_safe_redirect(add_query_arg('slb_msg','protected',$base_url)); exit;
            } else {
                $wpdb->delete($t_serials, ['id'=>$id]);
                wp_safe_redirect(add_query_arg('slb_msg','deleted',$base_url)); exit;
            }
        }
    }

    // ── CSV upload (moved here from Distributors page) ──
    if(isset($_POST['ser_csv_nonce']) && wp_verify_nonce($_POST['ser_csv_nonce'],'slb_ser_csv') && !empty($_FILES['ser_csv']['tmp_name']) && !empty($_POST['ser_dist_id'])){
        $dist_id = intval($_POST['ser_dist_id']);
        $csv = array_map('str_getcsv', file($_FILES['ser_csv']['tmp_name']));
        $header = array_map('trim',$csv[0]);
        $count=0; $duplicates=[];
        foreach(array_slice($csv,1) as $r){
            if(count($header) !== count($r)) continue;
            $data = array_combine($header,$r);
            $serial = trim($data['serial'] ?? '');
            if(!$serial) continue;
            $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $t_serials WHERE serial=%s", $serial));
            if($exists){ $duplicates[]=$serial; }
            else {
                $wpdb->insert($t_serials, [
                    'serial'=>$serial,
                    'product_sku'=>sanitize_text_field($data['product_sku'] ?? ''),
                    'product_id'=> !empty($data['product_id']) ? intval($data['product_id']) : null,
                    'distributor_id'=>$dist_id,
                    'shipped_date'=> !empty($data['shipped_date']) ? date('Y-m-d', strtotime($data['shipped_date'])) : null,
                    'source'=>'csv'
                ]);
                $count++;
            }
        }
        set_transient('slb_ser_notice', ['type'=>'csv','count'=>$count,'dups'=>$duplicates], 30);
        wp_safe_redirect($base_url); exit;
    }

    // ── Manual paste (moved here from Distributors page) ──
    if(isset($_POST['ser_manual_nonce']) && wp_verify_nonce($_POST['ser_manual_nonce'],'slb_ser_manual') && !empty($_POST['ser_manual_text'])){
        $dist_id = intval($_POST['ser_manual_dist_id']);
        $lines = preg_split('/\r\n|\r|\n/', trim($_POST['ser_manual_text']));
        $c=0; $duplicates=[];
        foreach($lines as $ln){
            $s = trim($ln);
            if(!$s) continue;
            $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $t_serials WHERE serial=%s", $s));
            if($exists){ $duplicates[]=$s; }
            else { $wpdb->insert($t_serials, ['serial'=>$s, 'distributor_id'=>$dist_id, 'source'=>'manual']); $c++; }
        }
        set_transient('slb_ser_notice', ['type'=>'manual','count'=>$c,'dups'=>$duplicates], 30);
        wp_safe_redirect($base_url); exit;
    }

    $msg = sanitize_text_field($_GET['slb_msg'] ?? '');
    if($msg==='deleted')   echo '<div class="notice notice-success is-dismissible"><p>Serial deleted.</p></div>';
    if($msg==='protected') echo '<div class="notice notice-error is-dismissible"><p>Cannot delete — an approved registration exists for that serial. Protected to ensure warranty integrity.</p></div>';

    // Upload result notice (from transient set before redirect)
    $up = get_transient('slb_ser_notice');
    if($up){
        delete_transient('slb_ser_notice');
        echo '<div class="notice notice-success is-dismissible"><p>Added '.intval($up['count']).' new serial'.($up['count']==1?'':'s').'.</p></div>';
        if(!empty($up['dups'])){
            echo '<div class="notice notice-warning is-dismissible"><p><strong>'.count($up['dups']).' duplicate'.(count($up['dups'])==1?'':'s').' skipped</strong> (already exist): '.esc_html(implode(', ', array_slice($up['dups'],0,30))).(count($up['dups'])>30?'…':'').'</p></div>';
        }
    }

    $q = trim($_GET['q'] ?? '');
    $dist_filter = intval($_GET['dist_filter'] ?? 0);
    $where_clauses = [];
    $params = [];

    if($q){
        $where_clauses[] = '(s.serial LIKE %s OR s.product_sku LIKE %s)';
        $like = '%'.$wpdb->esc_like($q).'%';
        $params[] = $like; $params[] = $like;
    }
    if($dist_filter){
        $where_clauses[] = 's.distributor_id = %d';
        $params[] = $dist_filter;
    }

    $where = $where_clauses ? implode(' AND ', $where_clauses) : '1=1';
    // prepare() with no placeholders raises "called incorrectly" on WP 6.x, and this
    // screen has no filter by default -- so it complained on a plain page load.
    $sql = "SELECT s.*, d.name as distributor_name, d.address as distributor_address FROM $t_serials s LEFT JOIN $t_dist d ON s.distributor_id=d.id WHERE $where ORDER BY s.created_at DESC LIMIT 500";
    $rows = $wpdb->get_results( $params ? $wpdb->prepare( $sql, ...$params ) : $sql );
    $total_count = $wpdb->get_var("SELECT COUNT(*) FROM $t_serials");

    $dists = $wpdb->get_results("SELECT * FROM $t_dist ORDER BY name ASC");
    ?>
    <div class="wrap slb-wrap">
        <h1 class="slb-title"><span class="dashicons dashicons-tag"></span> Serials</h1>
        <p class="slb-subtitle"><?php echo number_format($total_count); ?> serials in inventory<?php echo ($q||$dist_filter)?' — showing filtered results (max 500)':' (showing latest 500)'; ?>.</p>

        <?php if(empty($dists)): ?>
            <div class="notice notice-warning" style="margin:0 0 20px"><p>Add at least one distributor first (in the <a href="<?php echo esc_url(admin_url('admin.php?page=slb-warranty-distributors')); ?>">Distributors</a> page) before uploading serials manually.</p></div>
        <?php else: ?>
        <div class="slb-card slb-card-accent">
            <h2><span class="dashicons dashicons-upload"></span> Add Serials Manually</h2>
            <p style="color:#646970;margin-top:0">Serials from dealer sales are imported automatically via ERP Sync. Use the forms below only for manual additions or bulk CSV imports.</p>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-top:16px">

                <div>
                    <h3 style="margin-top:0">Paste serials (one per line)</h3>
                    <form method="post">
                        <?php wp_nonce_field('slb_ser_manual','ser_manual_nonce'); ?>
                        <p><label>Distributor:<br>
                            <select name="ser_manual_dist_id" style="min-width:260px">
                                <?php foreach($dists as $d) echo '<option value="'.$d->id.'">'.esc_html($d->name . ($d->address ? ' ('.$d->address.')' : '')).'</option>'; ?>
                            </select>
                        </label></p>
                        <p><textarea name="ser_manual_text" rows="6" style="width:100%" placeholder="100000000001&#10;100000000002&#10;100000000003"></textarea></p>
                        <p><input type="submit" class="button button-primary" value="Add Serials" /></p>
                    </form>
                </div>

                <div>
                    <h3 style="margin-top:0">Upload CSV file</h3>
                    <form method="post" enctype="multipart/form-data">
                        <?php wp_nonce_field('slb_ser_csv','ser_csv_nonce'); ?>
                        <p><label>Distributor:<br>
                            <select name="ser_dist_id" style="min-width:260px">
                                <?php foreach($dists as $d) echo '<option value="'.$d->id.'">'.esc_html($d->name . ($d->address ? ' ('.$d->address.')' : '')).'</option>'; ?>
                            </select>
                        </label></p>
                        <p><input type="file" name="ser_csv" accept=".csv" /></p>
                        <p style="color:#646970;font-size:12px">CSV header row: <code>serial,product_sku,product_id,shipped_date</code></p>
                        <p><input type="submit" class="button button-primary" value="Upload CSV" /></p>
                    </form>
                </div>

            </div>
        </div>
        <?php endif; ?>

        <h2 style="margin-top:24px">Serial Inventory</h2>
        <form method="get" class="slb-toolbar">
            <input type="hidden" name="page" value="slb-warranty-serials" />
            <input type="search" name="q" value="<?php echo esc_attr($q); ?>" placeholder="Search serial or SKU…" style="min-width:240px" />
            <select name="dist_filter">
                <option value="0">All distributors</option>
                <?php foreach($dists as $d) echo '<option value="'.$d->id.'"'.selected($dist_filter,$d->id,false).'>'.esc_html($d->name).'</option>'; ?>
            </select>
            <input type="submit" class="button button-primary" value="Search" />
            <?php if($q||$dist_filter): ?><a class="button" href="<?php echo esc_url($base_url); ?>">Clear</a><?php endif; ?>
        </form>

        <table class="widefat striped">
            <thead><tr><th style="width:50px">ID</th><th>Serial</th><th>SKU</th><th>Distributor</th><th style="width:110px">Shipped</th><th style="width:110px">Registered</th><th style="width:90px">Actions</th></tr></thead>
            <tbody>
            <?php if(empty($rows)): ?>
                <tr><td colspan="7" style="text-align:center;color:#888;padding:24px">No serials found.</td></tr>
            <?php else: foreach($rows as $r):
                $del = wp_nonce_url(add_query_arg(['page'=>'slb-warranty-serials','action'=>'delete_serial','id'=>$r->id], admin_url('admin.php')), 'slb_delete_serial', 'slb_delete_serial_nonce');
            ?>
                <tr>
                    <td><?php echo intval($r->id); ?></td>
                    <td><strong><?php echo esc_html($r->serial); ?></strong></td>
                    <td><?php echo esc_html($r->product_sku); ?></td>
                    <td>
                        <?php echo esc_html($r->distributor_name); ?>
                        <?php if(!empty($r->distributor_address)): ?><br><small style="color:#646970"><?php echo esc_html($r->distributor_address); ?></small><?php endif; ?>
                    </td>
                    <td style="color:#646970"><?php echo esc_html($r->shipped_date); ?></td>
                    <td>
                        <?php if($r->registered): ?>
                            <span class="slb-badge slb-badge-green">Registered</span>
                        <?php else: ?>
                            <span class="slb-badge slb-badge-grey">Available</span>
                        <?php endif; ?>
                    </td>
                    <td><a class="button button-small" href="<?php echo esc_url($del); ?>" onclick="return confirm('Delete this serial?')">Delete</a></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}

/* -----------------------------------------------------------------------
   Registrations admin (UPDATED: AUTO-DB REPAIR for product_model)
   ----------------------------------------------------------------------- */
/**
 * Row actions (approve / reject / duplicate / delete), handled BEFORE any output.
 *
 * Previously this lived inside the page renderer and acted on a plain GET, which
 * meant the action URL stayed in the address bar: one press of F5 -- or the back
 * button -- re-ran the decision and sent the customer another SMS and another
 * email. It also threw the admin back to the unfiltered list, so a decision made
 * from the toolbar's filtered view looked like it had done nothing.
 *
 * Now it acts once, then redirects back to the list the admin came from with a
 * short result code. Refreshing that URL repeats nothing.
 */
add_action( 'admin_init', 'slb_handle_registration_action' );
function slb_handle_registration_action() {
    if ( ! isset( $_GET['page'], $_GET['action'], $_GET['id'] ) ) return;
    if ( 'slb-warranty-registrations' !== $_GET['page'] ) return;
    if ( ! current_user_can( 'manage_options' ) ) return;
    check_admin_referer( 'slb_reg_action', 'slb_reg_nonce' );

    global $wpdb;
    $t_regs    = $wpdb->prefix . 'slb_registrations';
    $t_serials = $wpdb->prefix . 'slb_serials';

    $id     = intval( $_GET['id'] );
    $action = sanitize_key( $_GET['action'] );
    $row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t_regs WHERE id=%d", $id ) );

    $code = '';
    $arg  = '';

    if ( ! $row ) {
        $code = 'missing';
    } elseif ( 'released' === $row->status ) {
        // A RELEASED record belongs to nobody until the next owner takes it over
        // (from the app or this site's form). Approving it would silently hand it
        // back to the person who let it go; deleting it would let the serial be
        // registered with a NEW date -- a fresh warranty. Neither is allowed.
        $code = 'released';
    } elseif ( in_array( $action, array( 'approve', 'reject', 'duplicate' ), true ) ) {
        $target = array( 'approve' => 'approved', 'reject' => 'rejected', 'duplicate' => 'duplicate' );
        $want   = $target[ $action ];

        if ( $row->status === $want ) {
            // Already there. Doing it again would only text the customer a second
            // time about a decision that has not changed.
            $code = 'nochange';
            $arg  = $want;
        } elseif ( 'approve' === $action && ! slb_serial_free_for( $row->serial, $id ) ) {
            // One serial, one live warranty. Without this a second registration for
            // the same serial could also be approved, and the serial row would point
            // at whichever was approved last while BOTH claimed to be approved.
            $code = 'taken';
            $arg  = (string) slb_serial_owner( $row->serial );
        } else {
            $data = array( 'status' => $want );
            $data['notes'] = slb_stamp_decision( $row->notes, $want );

            if ( 'approved' === $want ) {
                $srow = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t_serials WHERE serial=%s", $row->serial ) );
                // The auto-approver records which shop the unit actually came from;
                // a manual approval used to leave this unset, so the Distributor
                // column stayed blank on exactly the rows a person had checked.
                if ( $srow && ! empty( $srow->distributor_id ) ) {
                    $data['distributor_id'] = (int) $srow->distributor_id;
                }
            }

            // ⚠️ Save FIRST, prove it saved, and only then tell anyone. 2.9.0
            // ignored this result: a failed write still texted the customer
            // "rejected" and still showed "Registration #N rejected" -- while the
            // row stayed exactly as it was. Re-reading the status (rather than
            // trusting update()'s return) also catches a write that "succeeded"
            // but did not stick.
            $wpdb->update( $t_regs, $data, array( 'id' => $id ) );
            $saved = (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM $t_regs WHERE id=%d", $id ) );

            if ( $saved !== $want ) {
                $code = 'dberror';
                $arg  = $wpdb->last_error ? substr( $wpdb->last_error, 0, 160 ) : 'status is still ' . $saved;
            } else {
                if ( 'approved' === $want ) {
                    $wpdb->update( $t_serials, array( 'registered' => 1, 'registration_id' => $id ), array( 'serial' => $row->serial ) );
                } else {
                    // Rejecting or duplicating a row that HAD the serial must release it,
                    // or the serial stays flagged as registered to a dead claim and the
                    // real owner can never register it.
                    $wpdb->update( $t_serials, array( 'registered' => 0, 'registration_id' => null ), array( 'registration_id' => $id ) );
                }
                slb_notify_decision( $row, $want );
                slb_flush_manual_counts();
                $code = $want;
            }
        }
    } elseif ( 'delete' === $action ) {
        if ( 'approved' === $row->status ) {
            $code = 'nodelete';
        } else {
            $files_removed = 0;
            $gone = $wpdb->delete( $t_regs, array( 'id' => $id ) );
            // Files only once the row is really gone -- removing them first meant a
            // failed delete left a live registration pointing at a deleted invoice.
            if ( $gone ) {
                if ( ! empty( $row->invoice_file ) )  { $files_removed += slb_delete_uploaded_file( $row->invoice_file )  ? 1 : 0; }
                if ( ! empty( $row->product_photo ) ) { $files_removed += slb_delete_uploaded_file( $row->product_photo ) ? 1 : 0; }
            }
            if ( ! $gone ) {
                $code = 'dberror';
                $arg  = $wpdb->last_error ? substr( $wpdb->last_error, 0, 160 ) : 'the row was not removed';
            } else {
                $wpdb->update( $t_serials, array( 'registered' => 0, 'registration_id' => null ), array( 'registration_id' => $id ) );
                slb_flush_manual_counts();
                $code = 'deleted';
                $arg  = (string) $files_removed;
            }
        }
    } else {
        return; // not one of ours
    }

    wp_safe_redirect( slb_registrations_url( array(
        'slb_done' => $code,
        'slb_id'   => $id,
        'slb_arg'  => $arg,
    ) ) );
    exit;
}

/** Is this serial free to be approved for $reg_id (nobody else holds it)? */
function slb_serial_free_for( $serial, $reg_id ) {
    $owner = slb_serial_owner( $serial );
    return ( 0 === $owner || (int) $reg_id === $owner );
}

/** Which registration currently holds this serial, if any. 0 = none. */
function slb_serial_owner( $serial ) {
    global $wpdb;
    $t_regs = $wpdb->prefix . 'slb_registrations';
    if ( '' === (string) $serial ) return 0;
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT id FROM $t_regs WHERE serial=%s AND status='approved' ORDER BY id ASC LIMIT 1", $serial
    ) );
}

/**
 * Append a line to notes saying who decided what, and when. The table had no
 * record of this at all: a rejected registration looked identical whether a
 * person had checked it or the reconciler had.
 */
function slb_stamp_decision( $notes, $status ) {
    $user = wp_get_current_user();
    $who  = ( $user && $user->display_name ) ? $user->display_name : 'admin';
    $line = sprintf( '[DECISION] %s by %s on %s', $status, $who, current_time( 'Y-m-d H:i' ) );
    $notes = (string) $notes;
    return '' === trim( $notes ) ? $line : $notes . ' | ' . $line;
}

/** The one place a decision SMS + email is sent, so every path behaves alike. */
function slb_notify_decision( $row, $status ) {
    $opts  = get_option( 'slb_warranty_opts', array() );
    $tpl   = $opts['sms_templates'][ $status ]   ?? '';
    $eml   = $opts['email_templates'][ $status ] ?? '';
    $start = $row->purchase_date ?: date( 'Y-m-d' );
    $vars  = array(
        'serial'  => $row->serial,
        'invoice' => $row->invoice_no,
        'name'    => $row->customer_name,
        'phone'   => $row->phone,
        'start'   => $start,
        'end'     => slb_warranty_end( $start, $row->serial ),
    );
    if ( $tpl ) slb_send_templated_sms( $row->phone, $tpl, $vars );
    if ( $eml ) slb_send_templated_email( $row->email, $eml, $vars, $status );
}

/** The registrations URL, keeping whatever the admin was filtered/searched on. */
/** The statuses a registration can hold. One list, used by every filter. */
function slb_reg_statuses() {
    return array( 'approved', 'pending', 'rejected', 'duplicate', 'not_found', 'mismatch', 'released' );
}

function slb_registrations_url( $extra = array() ) {
    $keep = array( 'page' => 'slb-warranty-registrations' );
    // Carry the view forward -- but only a VALID view. Copying the raw value let a
    // bogus filter ride along on every action link and survive into the next page.
    $q = sanitize_text_field( wp_unslash( $_GET['search_q'] ?? '' ) );
    if ( '' !== $q ) { $keep['search_q'] = $q; }
    $st = sanitize_key( $_GET['status_filter'] ?? '' );
    if ( in_array( $st, slb_reg_statuses(), true ) ) { $keep['status_filter'] = $st; }
    $pg = absint( $_GET['paged'] ?? 0 );
    if ( $pg > 1 ) { $keep['paged'] = $pg; }
    return add_query_arg( array_filter( array_merge( $keep, $extra ), 'strlen' ), admin_url( 'admin.php' ) );
}

/** Render the result of the last action, carried in the URL after the redirect. */
function slb_render_action_notice() {
    $code = isset( $_GET['slb_done'] ) ? sanitize_key( $_GET['slb_done'] ) : '';
    if ( '' === $code ) return;
    $id  = intval( $_GET['slb_id'] ?? 0 );
    $arg = sanitize_text_field( wp_unslash( $_GET['slb_arg'] ?? '' ) );

    $map = array(
        'approved'  => array( 'success', "Registration #$id approved. The customer has been notified." ),
        'rejected'  => array( 'warning', "Registration #$id rejected. The customer has been notified." ),
        'duplicate' => array( 'warning', "Registration #$id marked as duplicate. The customer has been notified." ),
        'deleted'   => array( 'success', "Registration #$id deleted." . ( $arg > 0 ? ' Uploaded file removed from the server.' : '' ) ),
        'nochange'  => array( 'info',    "Registration #$id was already " . esc_html( $arg ) . " &mdash; nothing changed and no message was sent." ),
        'nodelete'  => array( 'error',   'Cannot delete an approved registration &mdash; warranty integrity is protected.' ),
        'missing'   => array( 'error',   "Registration #$id no longer exists." ),
        'released'  => array( 'warning', "<strong>Registration #$id is released.</strong> Its previous owner let it go; the next owner takes it over (with the remaining warranty) from the app or the registration form. It cannot be approved, rejected or deleted." ),
        'taken'     => array( 'error',   "Serial already approved under registration #" . intval( $arg ) . ". One serial can hold only one live warranty &mdash; mark this one as <em>Duplicate</em>, or reject the other first." ),
        'dberror'   => array( 'error',   "<strong>Registration #$id was NOT changed.</strong> The database refused the update (" . esc_html( $arg ) . "). The customer has not been messaged. Try again; if it repeats, send this message to support." ),
    );
    if ( ! isset( $map[ $code ] ) ) return;
    list( $kind, $text ) = $map[ $code ];
    echo '<div class="notice notice-' . esc_attr( $kind ) . ' is-dismissible"><p>' . $text . '</p></div>';
}

function slb_admin_registrations(){
    if(!current_user_can('manage_options')) wp_die('No permission');
    global $wpdb;
    $t_regs = $wpdb->prefix.'slb_registrations';
    $t_serials = $wpdb->prefix.'slb_serials';
    $t_dist = $wpdb->prefix.'slb_distributors';

    // Auto-repair: add product_model column if missing — runs once per DB version, not on every load
    if ( get_option('slb_db_regs_version', '0') < '1.4' ) {
        $has_col = $wpdb->get_results("SHOW COLUMNS FROM $t_regs LIKE 'product_model'");
        if(empty($has_col)){
            $wpdb->query("ALTER TABLE $t_regs ADD COLUMN product_model varchar(191) DEFAULT NULL AFTER email");
        }
        update_option('slb_db_regs_version', '1.4');
    }

    // Row actions are handled on admin_init (see slb_handle_registration_action)
    // and the result arrives back here as a code in the URL, so refreshing the
    // page cannot repeat the decision.
    slb_render_action_notice();

    // Search / filter
    $search_q    = sanitize_text_field( wp_unslash( $_GET['search_q'] ?? '' ) );
    $status_filter = sanitize_key( $_GET['status_filter'] ?? '' );
    // Only real statuses. Anything else used to run as a filter and return an
    // empty table that looked like "no registrations".
    if ( ! in_array( $status_filter, slb_reg_statuses(), true ) ) {
        $status_filter = '';
    }
    $where_parts = [];
    $where_params = [];
    if ( $search_q ) {
        $like = '%' . $wpdb->esc_like($search_q) . '%';
        // Shop, model and email too: "which ones came from Star Technology?" is a
        // question staff ask, and the box could not answer it.
        $where_parts[]  = '(r.serial LIKE %s OR r.customer_name LIKE %s OR r.phone LIKE %s OR r.invoice_no LIKE %s OR r.dealer_name LIKE %s OR r.product_model LIKE %s OR r.email LIKE %s)';
        for ( $i = 0; $i < 7; $i++ ) { $where_params[] = $like; }
    }
    if ( $status_filter ) {
        $where_parts[]  = 'r.status = %s';
        $where_params[] = $status_filter;
    }
    $where_sql = $where_parts ? 'WHERE ' . implode(' AND ', $where_parts) : '';

    $page_num = max(1, intval($_GET['paged'] ?? 1));
    $per  = 30;
    $offset = ($page_num - 1) * $per;
    $count_sql = $where_params
        ? $wpdb->prepare("SELECT COUNT(*) FROM $t_regs r $where_sql", ...$where_params)
        : "SELECT COUNT(*) FROM $t_regs r";
    $total = $wpdb->get_var($count_sql);

    $data_sql = $where_params
        ? $wpdb->prepare("SELECT r.*, d.name as distributor_name, d.address as distributor_address FROM $t_regs r LEFT JOIN $t_dist d ON r.distributor_id=d.id $where_sql ORDER BY r.created_at DESC LIMIT %d OFFSET %d", ...array_merge($where_params, [$per, $offset]))
        : $wpdb->prepare("SELECT r.*, d.name as distributor_name, d.address as distributor_address FROM $t_regs r LEFT JOIN $t_dist d ON r.distributor_id=d.id ORDER BY r.created_at DESC LIMIT %d OFFSET %d", $per, $offset);
    $rows = $wpdb->get_results($data_sql);

    // Status badge colours
    $status_styles = [
        'approved'   => 'background:#dcfce7;color:#166534;',
        'pending'    => 'background:#fef3c7;color:#92400e;',
        'rejected'   => 'background:#fee2e2;color:#991b1b;',
        'duplicate'  => 'background:#e0e7ff;color:#3730a3;',
        'not_found'  => 'background:#f3f4f6;color:#374151;',
        'mismatch'   => 'background:#fff7ed;color:#9a3412;',
        'released'   => 'background:#ede9fe;color:#5b21b6;',
    ];

    $base_url = add_query_arg(['page' => 'slb-warranty-registrations'], admin_url('admin.php'));

    echo '<div class="wrap slb-wrap"><h1 class="slb-title"><span class="dashicons dashicons-list-view"></span> Warranty Registrations</h1><p class="slb-subtitle">Review and approve customer warranty submissions.</p>';

    // Search bar
    echo '<form method="get" style="margin-bottom:12px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">';
    echo '<input type="hidden" name="page" value="slb-warranty-registrations">';
    echo '<input name="search_q" value="'.esc_attr($search_q).'" placeholder="Search serial, name, phone, invoice, shop, model…" style="min-width:300px;">';
    echo '<select name="status_filter">';
    echo '<option value="">All statuses</option>';
    foreach ( slb_reg_statuses() as $st ) {
        echo '<option value="'.esc_attr($st).'"'.selected($status_filter,$st,false).'>'.ucfirst(str_replace('_',' ',$st)).'</option>';
    }
    echo '</select>';
    echo '<input type="submit" class="button" value="Search">';
    if($search_q || $status_filter) echo ' <a class="button" href="'.esc_url($base_url).'">Clear</a>';
    echo '</form>';

    // Say plainly what this list is showing. Arriving from the toolbar lands on a
    // FILTERED list, and without a line like this it just looks like the same table
    // with most of the rows missing -- as though the two screens disagreed.
    if ( $search_q || $status_filter ) {
        $bits = [];
        if ( $status_filter ) { $bits[] = '<strong>' . esc_html( ucfirst( str_replace('_',' ', $status_filter) ) ) . '</strong>'; }
        if ( $search_q )      { $bits[] = 'matching &ldquo;' . esc_html( $search_q ) . '&rdquo;'; }
        $grand = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t_regs" );
        echo '<p style="margin:-4px 0 12px;color:#4b5563;">Showing ' . implode( ' ', $bits )
            . ' &mdash; <strong>' . intval( $total ) . '</strong> of ' . $grand . ' registrations. '
            . '<a href="' . esc_url( $base_url ) . '">Show all</a></p>';
    }

    // What the ERP actually says about each serial on this page -- one query, not
    // one per row. A mismatch is a disagreement between the customer's claim and
    // this; showing only the claim asked staff to judge half an argument.
    $erp = [];
    $serial_list = array_values( array_unique( array_filter( wp_list_pluck( (array) $rows, 'serial' ) ) ) );
    if ( $serial_list ) {
        $t_prods = $wpdb->prefix . 'slb_products';
        $ph      = implode( ',', array_fill( 0, count( $serial_list ), '%s' ) );
        $erp_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT s.serial, s.shipped_date, d.name AS dist_name, p.name AS prod_name
               FROM $t_serials s
          LEFT JOIN $t_dist d  ON s.distributor_id = d.id
          LEFT JOIN $t_prods p ON s.product_id     = p.id
              WHERE s.serial IN ($ph)", ...$serial_list ) );
        foreach ( (array) $erp_rows as $e ) { $erp[ (string) $e->serial ] = $e; }
    }

    echo '<table class="widefat striped slb-reg-table"><thead><tr>'
        . '<th>ID</th><th>Serial</th><th>Customer</th><th>What they claimed</th><th>Invoice</th><th>Submitted</th><th>Status</th><th>Actions</th>'
        . '</tr></thead><tbody>';

    foreach($rows as $r){
        // Keep the search and the status filter on every action link. Without this a
        // decision taken from the toolbar's filtered view dumped the admin back on the
        // unfiltered list -- which reads as a different table that disagrees with the
        // one they were just looking at.
        $act = function ( $what ) use ( $r ) {
            return wp_nonce_url(
                slb_registrations_url( array( 'action' => $what, 'id' => $r->id ) ),
                'slb_reg_action', 'slb_reg_nonce'
            );
        };
        $approve = $act('approve'); $reject = $act('reject');
        $dup     = $act('duplicate'); $del   = $act('delete');

        $e       = $erp[ (string) $r->serial ] ?? null;
        $r_notes = (string) ( $r->notes ?? '' );

        /* ── customer ── */
        $cust = '<strong>' . esc_html( $r->customer_name ?: '—' ) . '</strong>'
              . '<br><span class="slb-sub">' . esc_html( $r->phone ) . '</span>'
              . ( ! empty( $r->email ) ? '<br><span class="slb-sub">' . esc_html( $r->email ) . '</span>' : '' );

        /* ── claim, with the ERP truth under it where they disagree ── */
        $d_name   = $r->distributor_name ?: $r->dealer_name;
        $claim    = '<span class="slb-k">Model</span> ' . esc_html( $r->product_model ?: '—' )
                  . '<br><span class="slb-k">Shop</span> ' . esc_html( $d_name ?: '—' );
        if ( ! empty( $r->distributor_address ) ) {
            $claim .= '<br><span class="slb-sub">' . esc_html( $r->distributor_address ) . '</span>';
        }

        /* ── invoice ── */
        $file_html = '';
        if ( ! empty( $r->invoice_file ) ) {
            $url = esc_url( $r->invoice_file );
            $ext = strtolower( pathinfo( (string) wp_parse_url( $r->invoice_file, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
            if ( in_array( $ext, [ 'jpg', 'jpeg', 'png', 'gif', 'webp' ], true ) ) {
                $file_html = '<a class="slb-thumb" href="' . $url . '" target="_blank" rel="noopener noreferrer" title="Open the invoice"><img src="' . $url . '" alt="Invoice for ' . esc_attr( $r->serial ) . '" loading="lazy"></a>';
            } else {
                $file_html = '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">Open ' . esc_html( strtoupper( $ext ?: 'file' ) ) . '</a>';
            }
        }
        $inv = esc_html( $r->invoice_no ?: '—' )
             . '<br><span class="slb-sub">Bought ' . esc_html( $r->purchase_date ?: '—' ) . '</span>'
             . ( $file_html ? '<div style="margin-top:5px">' . $file_html . '</div>' : '<br><span class="slb-sub">No file</span>' );

        /* ── submitted ── */
        $sub_ts = $r->created_at ? strtotime( $r->created_at ) : 0;
        $when   = $sub_ts
            ? esc_html( wp_date( 'j M Y', $sub_ts ) ) . '<br><span class="slb-sub">' . esc_html( human_time_diff( $sub_ts, current_time( 'timestamp' ) ) ) . ' ago</span>'
            : '—';

        /* ── status + WHY ── */
        $status_style = $status_styles[ $r->status ] ?? 'background:#f3f4f6;color:#374151;';
        $status_html  = '<span class="slb-badge" style="' . $status_style . '">' . esc_html( ucfirst( str_replace( '_', ' ', $r->status ) ) ) . '</span>';

        $why = [];
        if ( 'mismatch' === $r->status ) {
            // Say WHICH field disagrees, both sides, from the live ERP record -- the
            // stored note is a snapshot from the day they registered.
            if ( $e ) {
                if ( ! empty( $e->prod_name ) && '' !== (string) $r->product_model
                     && slb_norm_match( $r->product_model ) !== slb_norm_match( $e->prod_name ) ) {
                    $why[] = 'Model: they chose <strong>' . esc_html( $r->product_model ) . '</strong>; ERP sold it as <strong>' . esc_html( $e->prod_name ) . '</strong>';
                }
                if ( ! empty( $e->dist_name ) && '' !== (string) $r->dealer_name
                     && slb_norm_match( $r->dealer_name ) !== slb_norm_match( $e->dist_name ) ) {
                    $why[] = 'Shop: they chose <strong>' . esc_html( $r->dealer_name ) . '</strong>; ERP sold it via <strong>' . esc_html( $e->dist_name ) . '</strong>';
                }
            }
            if ( ! $why ) {
                // ERP no longer disagrees (or has no product/shop on file): fall back
                // to the reason recorded at the time, so the row is never unexplained.
                if ( preg_match( '/(MODEL|SHOP) MISMATCH:[^|]*/', $r_notes, $mm ) ) {
                    $why[] = esc_html( trim( $mm[0] ) );
                } else {
                    $why[] = 'The ERP record now matches what they entered &mdash; this can probably be approved.';
                }
            }
        } elseif ( 'not_found' === $r->status ) {
            $why[] = 'Serial not in the ERP yet. It is re-checked automatically when the ERP syncs.';
        }
        $held_at = strrpos( $r_notes, '[HELD FOR REVIEW]' );
        if ( in_array( $r->status, [ 'pending', 'not_found', 'mismatch' ], true ) && false !== $held_at ) {
            $why[] = '<span class="slb-flag">Held for review</span> ' . esc_html( wp_html_excerpt( trim( explode( ' | ', trim( substr( $r_notes, $held_at + 17 ) ) )[0] ), 160, '…' ) );
        }
        if ( in_array( $r->status, [ 'pending', 'not_found', 'mismatch' ], true ) && false !== strpos( $r_notes, 'Conflicting submission from' ) ) {
            $why[] = '<span class="slb-flag slb-flag--warn">Another number also submitted this serial</span>';
        }
        if ( $why ) {
            $status_html .= '<ul class="slb-why"><li>' . implode( '</li><li>', $why ) . '</li></ul>';
        }

        // The whole record of what happened to this row, newest last. The
        // [DECISION] stamps were being written since 2.9.0 and shown nowhere, so
        // "did my Reject actually happen?" had no answer on this screen.
        $events = array_values( array_filter( array_map( 'trim', explode( ' | ', $r_notes ) ) ) );
        if ( $events ) {
            $last_decision = '';
            foreach ( $events as $ev ) {
                if ( 0 === strpos( $ev, '[DECISION]' ) ) { $last_decision = $ev; }
            }
            $hist = '<details class="slb-hist"><summary>History (' . count( $events ) . ')'
                  . ( $last_decision ? ' <span class="slb-sub">&middot; ' . esc_html( wp_html_excerpt( substr( $last_decision, 11 ), 60, '…' ) ) . '</span>' : '' )
                  . '</summary><ol>';
            foreach ( $events as $ev ) {
                $is_dec = ( 0 === strpos( $ev, '[DECISION]' ) );
                $hist  .= '<li' . ( $is_dec ? ' class="is-decision"' : '' ) . ' title="' . esc_attr( $ev ) . '">'
                        . esc_html( wp_html_excerpt( $is_dec ? substr( $ev, 11 ) : $ev, 220, '…' ) ) . '</li>';
            }
            $hist .= '</ol></details>';
            $status_html .= $hist;
        }

        echo '<tr>';
        echo '<td class="slb-id">' . intval( $r->id ) . '</td>';
        echo '<td><span class="slb-serial">' . esc_html( $r->serial ) . '</span></td>';
        echo '<td>' . $cust . '</td>';
        echo '<td>' . $claim . '</td>';
        echo '<td>' . $inv . '</td>';
        echo '<td>' . $when . '</td>';
        echo '<td class="slb-status-cell">' . $status_html . '</td>';
        echo '<td><div class="slb-action-group">';
        if ( $r->status === 'released' ) {
            // Nothing to act on: the next owner takes it over from the app or
            // the form, keeping the original warranty. (The actions are refused
            // for released rows anyway -- these buttons only invited the error.)
            echo '<span style="font-size:12px;color:#5b21b6">Waiting for the next owner</span>';
        } else {
            // Only the decisions that would CHANGE something, and every one that
            // messages the customer asks first -- "Duplicate" used to text them on a
            // single stray click. Approving a MISMATCH overrides the ERP check, so
            // that confirmation names what is being overridden.
            $needs_care  = in_array( $r->status, [ 'mismatch' ], true ) || false !== $held_at;
            $approve_msg = $needs_care
                ? 'Approve despite the ' . ( 'mismatch' === $r->status ? 'mismatch' : 'review hold' ) . '? The customer will be told their warranty is active.'
                : '';
            if ( $r->status !== 'approved' ) {
                echo '<a class="button button-small button-primary" href="' . esc_url( $approve ) . '"'
                   . ( $approve_msg ? ' onclick="return confirm(' . esc_attr( wp_json_encode( $approve_msg ) ) . ')"' : '' ) . '>Approve</a>';
            }
            if ( $r->status !== 'rejected' ) {
                echo '<a class="button button-small slb-btn-reject" href="' . esc_url( $reject ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( 'Reject registration #' . $r->id . '? The customer will be told.' ) ) . ')">Reject</a>';
            }
            if ( $r->status !== 'duplicate' ) {
                echo '<a class="button button-small" href="' . esc_url( $dup ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( 'Mark #' . $r->id . ' as a duplicate? The customer will be told.' ) ) . ')">Duplicate</a>';
            }
            if ( $r->status !== 'approved' ) {
                echo '<a class="button button-small slb-btn-delete" href="' . esc_url( $del ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( 'Delete registration #' . $r->id . ' and its uploaded file? This cannot be undone.' ) ) . ')">Delete</a>';
            }
        }
        echo '</div></td></tr>';
    }
    if ( empty( $rows ) ) {
        // An empty result used to render as bare column headings and nothing else,
        // which reads as a broken table rather than an answered question.
        echo '<tr><td colspan="8" style="padding:22px;text-align:center;color:#6b7280;">'
            . ( ( $search_q || $status_filter )
                ? 'Nothing matches this filter. <a href="' . esc_url( $base_url ) . '">Show all registrations</a>'
                : 'No registrations yet.' )
            . '</td></tr>';
    }
    echo '</tbody></table>';

    $pages = ceil($total/$per);
    if($pages>1){
        echo '<div style="margin-top:12px;">';
        for($i=1;$i<=$pages;$i++){
            $plink = add_query_arg(array_filter(['page'=>'slb-warranty-registrations','paged'=>$i,'search_q'=>$search_q,'status_filter'=>$status_filter]), admin_url('admin.php'));
            $style = ($i===$page_num) ? 'font-weight:bold;margin-right:6px;' : 'margin-right:6px;';
            echo '<a style="'.$style.'" href="'.esc_url($plink).'">'.$i.'</a>';
        }
        echo '</div>';
    }

    echo '</div>';
}

/* -----------------------------------------------------------------------
   Cross-check helpers — verify a registration's model & shop against the
   ERP-synced truth carried on the serial row, so a customer cannot register
   the wrong projector model or claim the wrong shop.
   ----------------------------------------------------------------------- */
function slb_norm_match( $value ) {
    return mb_strtolower( trim( preg_replace( '/\s+/', ' ', (string) $value ) ) );
}

/**
 * For a serial that EXISTS in inventory ($srow must carry serial, product_name,
 * product_id, distributor_name, distributor_id), decide approve vs mismatch.
 *   - Model is cross-checked whenever the serial's real product is known.
 *     (Skipped if the serial has no product on file — i.e. the product has no
 *     ERP Product ID mapped — so we never wrongly reject what we can't verify.)
 *   - Shop is cross-checked when the auto-approve rule requires distributor match.
 * A mismatch is HELD for manual review, never auto-rejected.
 * Returns ['status' => 'approved'|'mismatch', 'note' => string].
 */
function slb_registration_match_status( $model, $dealer_name, $srow, $auto_rule ) {
    if ( $model !== '' && ! empty( $srow->product_name ) ) {
        if ( slb_norm_match( $model ) !== slb_norm_match( $srow->product_name ) ) {
            return [
                'status' => 'mismatch',
                'reason' => 'model',
                'note'   => 'MODEL MISMATCH: registered as "' . $model . '" but serial ' . $srow->serial . ' was sold as "' . $srow->product_name . '".',
            ];
        }
    }

    if ( $auto_rule === 'match_serial_and_distributor'
         && $dealer_name !== '' && ! empty( $srow->distributor_id ) ) {
        if ( slb_norm_match( $dealer_name ) !== slb_norm_match( $srow->distributor_name ) ) {
            return [
                'status' => 'mismatch',
                'reason' => 'shop',
                'note'   => 'SHOP MISMATCH: selected "' . $dealer_name . '" but serial ' . $srow->serial . ' was sold by "' . $srow->distributor_name . '".',
            ];
        }
    }

    return [ 'status' => 'approved', 'reason' => '', 'note' => '' ];
}

/* -----------------------------------------------------------------------
   ONE REGISTRATION, FROM ANY FORM
   -----------------------------------------------------------------------
   The serial-first form (3.0) and the old CF7 form both end here, so every
   rule applies to both: ownership first, then the checks, then ONE message
   for what actually changed. The customer is always told the outcome on
   screen; an SMS / email goes out only when a registration was saved
   (approved, or waiting for a person) or a projector changed hands.
   "Already yours", "already checked", "someone else is being verified" are
   answered on screen alone -- they used to send an SMS (and an email) that
   said the same thing a second time.
   ----------------------------------------------------------------------- */

/**
 * @param array $in {
 *   serial, name, phone, email, model, dealer_name, invoice, pdate (Y-m-d|null),
 *   invoice_file (URL), notes (the customer's own words), source_note (for staff:
 *   which form, and where the model and shop came from)
 * }
 * @return array { code, status, reg_id, end, en, bn }
 *   code: saved | released_claimed | transfer_requested | already_yours | already_registered
 *         | already_checked | being_verified | app_yours | direct_yours | failed
 */
function slb_register( array $in ) {
    global $wpdb;
    $opts = get_option( 'slb_warranty_opts', [] );

    $serial       = (string) ( $in['serial'] ?? '' );
    $name         = (string) ( $in['name'] ?? '' );
    $phone        = (string) ( $in['phone'] ?? '' );
    $email        = (string) ( $in['email'] ?? '' );
    $model        = (string) ( $in['model'] ?? '' );
    $dealer_name  = (string) ( $in['dealer_name'] ?? '' );
    $invoice      = (string) ( $in['invoice'] ?? '' );
    $pdate        = ! empty( $in['pdate'] ) ? (string) $in['pdate'] : null;
    $invoice_file = (string) ( $in['invoice_file'] ?? '' );
    $notes        = (string) ( $in['notes'] ?? '' );
    $source_note  = (string) ( $in['source_note'] ?? '' );

    $out = function ( $code, $en, $bn, $extra = [] ) {
        return array_merge( [ 'code' => $code, 'status' => '', 'reg_id' => 0, 'end' => '', 'en' => $en, 'bn' => $bn ], $extra );
    };
    $failed = function () use ( $out ) {
        return $out( 'failed',
            'We could not register this serial just now. Please try again, or contact AUN support.',
            'এই মুহূর্তে সিরিয়ালটি রেজিস্টার করা যায়নি। আবার চেষ্টা করুন, অথবা AUN সাপোর্টে যোগাযোগ করুন।' );
    };
    if ( '' === $serial ) {
        return $failed();
    }

    $t_serials = $wpdb->prefix . 'slb_serials';
    $t_regs    = $wpdb->prefix . 'slb_registrations';
    $t_dist    = $wpdb->prefix . 'slb_distributors';
    $t_prods   = $wpdb->prefix . 'slb_products';

    // Existing-registration check.
    // Only FINAL states block a re-registration: 'approved' is genuinely
    // registered, and 'rejected' is a decision staff already made. Anything
    // still in progress (pending / not_found / mismatch) is NOT registered,
    // so we let the customer re-submit to correct their details — handled
    // as an update further down (the serial column is UNIQUE, so we update
    // the same row rather than creating a duplicate).
    $existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t_regs WHERE serial=%s", $serial ) );
    // 3.2.2: someone else's undecided claim on what the ERP now shows is a direct sale
    // must not stand between the buyer and their projector (it was saved while the ERP
    // could not be reached). Settled first, then read again.
    if ( $existing && in_array( $existing->status, [ 'pending', 'not_found', 'mismatch' ], true ) && ! slb_same_phone( $phone, $existing->phone )
        && slb_settle_direct_sales( $serial ) ) {
        $existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t_regs WHERE serial=%s", $serial ) );
    }

    // ⚠️ OWNERSHIP RULES — the same ones the app follows (AUN_App_Transfers
    // in the AUN App API plugin): the warranty belongs to the projector and
    // is never reset; a projector someone owns only moves with their consent.
    // Each branch below closes a way this form used to let one customer take
    // or reset another's warranty. When the App API plugin is not active the
    // form behaves exactly as it did before.
    $engine            = class_exists( 'AUN_App_Transfers' ) && class_exists( 'AUN_App_Phone' );
    $force_pending     = false;
    $replaced_rejected = '';

    // Taking over a released projector: the REST of the original warranty,
    // never a fresh one from today. The projector changed hands, so it is
    // confirmed by SMS as well as on screen.
    $take_over = function () use ( $serial, $phone, $name, $email, $out, $failed ) {
        $res = AUN_App_Transfers::claim_released_for_web( $serial, $phone, $name, $email );
        if ( is_wp_error( $res ) ) {
            return $failed();
        }
        slb_send_sms( $phone, sprintf( 'SmartLiving: Serial %s is now registered to you. It continues the original warranty, valid until %s.', $serial, $res['warranty_end'] ) );
        return $out( 'released_claimed',
            sprintf( 'Registered to you. Its previous owner released it, so the original warranty continues until %s.', $res['warranty_end'] ),
            sprintf( 'রেজিস্টার হয়েছে। আগের মালিক ছেড়ে দিয়েছেন, তাই মূল ওয়ারেন্টি %s পর্যন্ত চলবে।', $res['warranty_end'] ),
            [ 'status' => 'approved', 'end' => (string) $res['warranty_end'] ] );
    };

    // Released by its previous owner: whoever registers next takes over.
    if ( $existing && 'released' === $existing->status ) {
        return $engine ? $take_over() : $failed();
    }

    // Registered to SOMEONE ELSE: ask them to transfer it, instead of a dead
    // end. They get an SMS link; nothing moves unless they accept.
    if ( $engine && $existing && 'approved' === $existing->status && ! slb_same_phone( $phone, $existing->phone ) ) {
        return slb_web_transfer_request( $serial, $name, $phone, $email );
    }

    // Staff rejected someone ELSE's claim: that must not lock the real owner
    // out for ever. Their submission replaces it and always goes to a person.
    // 3.2.2: rejected because the ERP shows a direct sale to someone else -- kept as the
    // record of the attempt; the direct-sale rules below decide (the buyer: "no
    // registration needed"; anyone else: a transfer request to the buyer).
    // 3.2.3: the person whose claim it was, too. They were told "already checked" with no
    // way forward -- while any stranger could ask the buyer for a transfer -- and they are
    // the one most likely to hold it (the buyer may have sold or given it to them). That
    // rejection was automatic (the ERP buyer owns it), not a staff decision, so they get
    // the same answer as anyone else: a transfer request the buyer must accept.
    $direct_claim = false;
    if ( $engine && $existing && 'rejected' === $existing->status
        && false !== strpos( (string) $existing->notes, '[ERP DIRECT SALE]' ) ) {
        $existing     = null;
        $direct_claim = true;
    }
    if ( $existing && 'rejected' === $existing->status && ! slb_same_phone( $phone, $existing->phone ) ) {
        $replaced_rejected = 'Replaces a registration by ' . $existing->phone . ' that staff had rejected.';
        $wpdb->delete( $t_regs, ['id' => $existing->id] );
        slb_flush_manual_counts();
        $existing      = null;
        $force_pending = true;
    }

    if ( $existing && 'approved' === $existing->status ) {
        if ( slb_same_phone( $phone, $existing->phone ) ) {
            $end = slb_warranty_end( $existing->purchase_date ?: date( 'Y-m-d' ), $serial );
            return $out( 'already_yours',
                sprintf( 'This projector is already registered to you. Its warranty is valid until %s.', $end ),
                sprintf( 'প্রজেক্টরটি আগে থেকেই আপনার নামে রেজিস্টার করা। ওয়ারেন্টি %s পর্যন্ত চালু আছে।', $end ),
                [ 'status' => 'approved', 'reg_id' => (int) $existing->id, 'end' => $end ] );
        }
        return $out( 'already_registered',
            'This serial is already registered to another customer. If the projector is yours, please contact AUN support.',
            'এই সিরিয়ালটি অন্য একজন গ্রাহকের নামে রেজিস্টার করা। প্রজেক্টরটি আপনার হলে AUN সাপোর্টে যোগাযোগ করুন।' );
    }
    // 'duplicate' is a decision too: staff found this projector under another record.
    // Re-submitting it used to be treated as a correction -- re-evaluated, and
    // auto-approved -- quietly overruling them.
    if ( $existing && in_array( $existing->status, [ 'rejected', 'duplicate' ], true ) ) {
        return $out( 'already_checked',
            'We already checked this registration and could not approve it. Please contact AUN support.',
            'এই রেজিস্ট্রেশনটি আমরা আগেই যাচাই করেছি এবং অনুমোদন দেওয়া যায়নি। অনুগ্রহ করে AUN সাপোর্টে যোগাযোগ করুন।' );
    }

    // ⚠️ Still being verified, but submitted from a DIFFERENT number: never
    // overwrite it. This used to replace the pending registration outright —
    // name, phone, invoice — so a second person could put their number on
    // someone else's projector just before staff approved it. The attempt is
    // recorded for staff instead, and nothing changes.
    if ( $existing && ! slb_same_phone( $phone, $existing->phone ) ) {
        $wpdb->update( $t_regs, [ 'notes' => (string) $existing->notes . ' | Conflicting submission from ' . $phone . ' (' . $name . ') on ' . current_time( 'Y-m-d H:i' ) . ' — not applied.' ], [ 'id' => $existing->id ] );
        return $out( 'being_verified',
            'This serial already has a registration being verified. AUN support will contact you.',
            'এই সিরিয়ালের একটি রেজিস্ট্রেশন যাচাই চলছে। AUN সাপোর্ট আপনার সাথে যোগাযোগ করবে।' );
    }

    // Not registered on the website: is it an AUN DIRECT purchase, or one a
    // customer holds in the app? Those need no registration here, and must
    // never get a second owner through this form.
    if ( $engine && ! $existing ) {
        $owner = AUN_App_Transfers::owner_of( $serial );
        if ( 'released_direct' === $owner['kind'] ) {
            return $take_over();
        }
        if ( 'direct' === $owner['kind'] ) {
            if ( slb_same_phone( $phone, $owner['phone'] ) ) {
                return $out( 'app_yours',
                    'This projector is already registered to you in the AUN Care app — nothing more to do.',
                    'প্রজেক্টরটি AUN Care অ্যাপে আগে থেকেই আপনার নামে রেজিস্টার করা — আর কিছু করতে হবে না।',
                    [ 'status' => 'approved' ] );
            }
            return slb_web_transfer_request( $serial, $name, $phone, $email );
        }
        // ('registration' here = a claim rejected because the ERP shows a direct sale, 3.2.2)
        if ( 'none' === $owner['kind'] || 'registration' === $owner['kind'] ) {
            $to = AUN_App_Transfers::transferable_owner( $serial );
            if ( ! is_wp_error( $to ) && 'erp_direct' === $to['kind'] ) {
                if ( slb_same_phone( $phone, $to['phone'] ) ) {
                    $w_end = AUN_App_Transfers::warranty_end_for( $serial, (string) $to['sale']['sale_date'] );
                    return $out( 'direct_yours',
                        sprintf( 'You bought this projector directly from AUN, so no registration is needed. Your warranty is active until %s.', $w_end ),
                        sprintf( 'প্রজেক্টরটি সরাসরি AUN থেকে কেনা, তাই রেজিস্ট্রেশন লাগবে না। ওয়ারেন্টি %s পর্যন্ত চালু আছে।', $w_end ),
                        [ 'status' => 'approved', 'end' => (string) $w_end ] );
                }
                return slb_web_transfer_request( $serial, $name, $phone, $email );
            }
        }
    }

    // 3.2.3: that claim's row still holds the serial. Only the ERP's answer decides it,
    // so when the ERP could not be asked just now, never a second registration on top
    // (it failed on the unique serial anyway): try again shortly.
    if ( $direct_claim ) {
        return $failed();
    }

    slb_pull_serial_from_erp( $serial ); // step A4: not listed yet → ask the ERP now
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT s.*, d.name as distributor_name, p.name as product_name FROM $t_serials s LEFT JOIN $t_dist d ON s.distributor_id=d.id LEFT JOIN $t_prods p ON s.product_id=p.id WHERE s.serial=%s", $serial ) );

    $status      = 'pending';
    $system_note = '';
    $auto_rule   = $opts['auto_approve_rule'] ?? 'match_serial_and_distributor';

    // 3.2.0: the shop is OURS to know, never the customer's to choose (as Apple, Samsung
    // and BenQ do it: the seller comes from the sales records, or from the invoice).
    // The serial's own dealer record names it; with no record, no shop is saved and
    // staff read it from the invoice photo. Whatever a form or an older app still sends
    // is only noted for staff -- a pick from a list proved nothing, and a wrong serial
    // used to be "corrected" by trying shops until one matched.
    $claimed_shop = trim( $dealer_name );
    $dealer_name  = ( $row && ! empty( $row->distributor_id ) ) ? (string) $row->distributor_name : '';
    // A customer who NAMES a different shop than our records (an older app, the old CF7
    // form) is still a warning sign of a mistyped serial -- someone else's unit: held
    // for a person below, exactly as before. The new forms send no shop at all.
    // Only a DIFFERENT entry of the Dealers list counts; typed text is only noted.
    $shop_conflict = '' !== $claimed_shop && '' !== $dealer_name && slb_norm_match( $claimed_shop ) !== slb_norm_match( $dealer_name )
        && slb_is_known_distributor( $claimed_shop );
    if ( '' !== $claimed_shop && ! $shop_conflict && slb_norm_match( $claimed_shop ) !== slb_norm_match( $dealer_name ) ) {
        $system_note = 'Customer named the shop "' . $claimed_shop . '"'
            . ( '' !== $dealer_name ? '; our records say "' . $dealer_name . '" (records used).' : ' (not in our records — check the invoice).' );
    }

    if ( $row ) {
        if ( $auto_rule === 'off' ) {
            // Auto-approval disabled — everything waits for manual review.
            $status = 'pending';
        } else {
            // Cross-check the submitted model and shop against the ERP truth
            // carried on this serial. Wrong model or wrong shop -> held as
            // 'mismatch' for manual review instead of being auto-approved.
            // (The serial-first form takes both FROM this row, so it always
            // matches; the check still guards the old form and the app.)
            $match       = slb_registration_match_status( $model, $dealer_name, $row, $auto_rule );
            $status      = $match['status'];
            $system_note = trim( $system_note . ' ' . $match['note'] );
            if ( $shop_conflict && 'approved' === $status ) {
                $status      = 'mismatch';
                $system_note = trim( $system_note . ' SHOP MISMATCH: selected "' . $claimed_shop . '" but serial ' . $row->serial . ' was sold by "' . $dealer_name . '".' );
            }
        }
    } else {
        $status = 'not_found';
    }

    // ⚠️ Late-date guard (same as the app). The warranty counts from the date
    // typed on this form, so registering long after buying and typing a
    // recent date would buy extra months. A purchase dated more than 180
    // days after the dealer received the unit — or before it — is held for
    // a person to check against the invoice.
    if ( $row && $pdate && ! empty( $row->shipped_date ) && '0000-00-00' !== $row->shipped_date
        && in_array( $status, [ 'approved', 'mismatch' ], true ) ) {
        $gap = (int) floor( ( strtotime( $pdate ) - strtotime( $row->shipped_date ) ) / DAY_IN_SECONDS );
        if ( $gap < 0 || $gap > 180 ) {
            $status      = 'pending';
            $system_note = trim( $system_note . ' [HELD FOR REVIEW] Purchase date ' . $pdate . ' is ' . ( $gap < 0 ? 'BEFORE' : $gap . ' days after' ) . ' the dealer received this unit (' . $row->shipped_date . ') — check the invoice date.' );
        }
    }
    // ⚠️ Nothing that the checks could not actually VERIFY is auto-approved.
    // Each branch below parks the registration for a person, and every one
    // writes the literal [HELD FOR REVIEW] marker -- without it the nightly
    // reconciler would re-approve a plain 'pending' row on its own.
    $hold = function ( $why ) use ( &$status, &$system_note ) {
        // Only an APPROVAL is downgraded; mismatch / not_found keep their meaning
        // and are protected by the marker alone.
        if ( 'approved' === $status ) {
            $status = 'pending';
        }
        $system_note = trim( $system_note . ' [HELD FOR REVIEW] ' . $why );
    };

    $unmapped = slb_erp_live_unmapped( $row, $auto_rule );
    if ( '' !== $unmapped ) {
        $hold( $unmapped );
    }
    // A shop no list could have offered (old CF7 form edited, or typed into an older app).
    if ( '' !== $claimed_shop && ! slb_is_known_distributor( $claimed_shop ) ) {
        $hold( 'Shop "' . $claimed_shop . '" is not in the shop list, so the form could not have offered it. Check the invoice.' );
    }
    // A check skipped because the customer left the field empty is not a pass.
    if ( 'approved' === $status && $row ) {
        if ( 'match_serial_and_distributor' === $auto_rule && '' === $dealer_name && ! empty( $row->distributor_id ) ) {
            $hold( 'No shop was given, so the shop could not be checked against the ERP.' );
        }
        if ( '' === $model && ! empty( $row->product_name ) ) {
            $hold( 'No model was given, so the model could not be checked against the ERP.' );
        }
    }
    // A correction after a FAILED check goes to a person. Otherwise a wrong
    // serial becomes a warranty by trying shops (or models) until one matches:
    // the mismatch SMS even invites the retry. Measured on the bench -- third
    // shop, auto-approved, serial registered to the wrong person.
    if ( $existing && 'approved' === $status ) {
        $was_held = false !== strpos( (string) $existing->notes, '[HELD FOR REVIEW]' );
        if ( 'mismatch' === $existing->status || $was_held ) {
            $hold( 'Re-submitted after ' . ( 'mismatch' === $existing->status ? 'a mismatch' : 'being held' )
                . ' — was shop "' . $existing->dealer_name . '", model "' . $existing->product_model . '"'
                . '; now shop "' . $dealer_name . '", model "' . $model . '". Check the invoice before approving.' );
        }
    }

    if ( $force_pending ) {
        $status      = 'pending';
        $system_note = trim( $system_note . ' [HELD FOR REVIEW] ' . $replaced_rejected );
    }
    $dist_id_safe = ( $row && isset( $row->distributor_id ) ) ? $row->distributor_id : null;

    // Which form, then any held reason, then the customer's own words.
    $final_notes = implode( ' | ', array_filter( [
        $source_note,
        $system_note,
        '' !== $notes ? 'Customer note: ' . $notes : '',
    ], 'strlen' ) );

    $data_insert = [
        'serial'         => $serial,
        'distributor_id' => $dist_id_safe,
        'customer_name'  => $name,
        'phone'          => $phone,
        'email'          => $email,
        'product_model'  => $model,
        'invoice_no'     => $invoice,
        'purchase_date'  => $pdate,
        'dealer_name'    => $dealer_name,
        'invoice_file'   => $invoice_file,
        'product_photo'  => '',
        'status'         => $status,
        'notes'          => $final_notes,
    ];
    $formats = [ '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ];

    if ( $existing ) {
        // In-progress re-submission: update the same row (serial is UNIQUE)
        // and re-evaluate from the corrected details.
        $update_data = $data_insert;
        if ( $invoice_file === '' ) unset( $update_data['invoice_file'] ); // keep previously uploaded file
        unset( $update_data['product_photo'] );                            // not managed by this handler
        // Append, never replace. Replacing erased the earlier mismatch, any
        // staff decision and any conflicting-number warning -- a corrected
        // registration then looked like a clean first attempt.
        $update_data['notes'] = trim( (string) $existing->notes
            . ' | Re-submitted on ' . current_time( 'Y-m-d H:i' )
            . ' (was ' . $existing->status . ')'
            . ( '' !== (string) $final_notes ? ': ' . $final_notes : '' ), ' |' );
        $ok = $wpdb->update( $t_regs, $update_data, ['id' => $existing->id] );
        slb_flush_manual_counts();
        if ( $ok === false ) {
            error_log( "SLB ERROR: DB update failed for serial={$serial}. SQL error: " . $wpdb->last_error );
            return $failed();
        }
        $reg_id = (int) $existing->id;
    } else {
        $ok = $wpdb->insert( $t_regs, $data_insert, $formats );
        slb_flush_manual_counts();
        if ( $ok === false ) {
            error_log( "SLB ERROR: DB insert failed for serial={$serial}. SQL error: " . $wpdb->last_error );
            return $failed();
        }
        $reg_id = (int) $wpdb->insert_id;
    }

    // Queue image/PDF compression for AFTER the response is sent (see slb_queue_compression).
    // Done by registration ID so that if a PNG is converted to JPEG, we can update the
    // stored file link in the DB and the admin "view image" button keeps working.
    if ( $reg_id && ! empty( $invoice_file ) ) {
        slb_queue_compression( $reg_id );
    }

    // ONE message for what was saved. Approved: its dates. Anything a person
    // must check (serial not in our records, a date to check, a correction):
    // the one "received" message -- the customer cannot fix those from here,
    // so the separate not-found / mismatch messages are gone (3.0).
    $tpls_sms   = $opts['sms_templates'] ?? [];
    $tpls_email = $opts['email_templates'] ?? [];
    $vars       = [ 'serial' => $serial, 'invoice' => $invoice, 'name' => $name, 'phone' => $phone ];

    if ( $status === 'approved' ) {
        if ( $row ) $wpdb->update( $t_serials, ['registered' => 1, 'registration_id' => $reg_id], ['id' => $row->id] );
        $start = $pdate ?: date( 'Y-m-d' );
        $end   = slb_warranty_end( $start, $serial ); // the product's real warranty length, not always 12 months
        $vars += [ 'start' => $start, 'end' => $end ];
        if ( ! empty( $tpls_sms['approved'] ) )   slb_send_templated_sms( $phone, $tpls_sms['approved'], $vars );
        if ( ! empty( $tpls_email['approved'] ) ) slb_send_templated_email( $email, $tpls_email['approved'], $vars, 'approved' );
        return $out( 'saved',
            sprintf( 'Your warranty is registered. It runs from %s to %s. We have sent you an SMS.', $start, $end ),
            sprintf( 'আপনার ওয়ারেন্টি রেজিস্টার হয়েছে। মেয়াদ %s থেকে %s পর্যন্ত। আপনাকে একটি SMS পাঠানো হয়েছে।', $start, $end ),
            [ 'status' => $status, 'reg_id' => $reg_id, 'end' => $end ] );
    }

    if ( ! empty( $tpls_sms['received'] ) )   slb_send_templated_sms( $phone, $tpls_sms['received'], $vars );
    if ( ! empty( $tpls_email['received'] ) ) slb_send_templated_email( $email, $tpls_email['received'], $vars, 'received' );
    return $out( 'saved',
        'We have received your registration. We will check your invoice and confirm by SMS, usually within 24–48 hours.',
        'আপনার রেজিস্ট্রেশন আমরা পেয়েছি। ইনভয়েস যাচাই করে সাধারণত ২৪–৪৮ ঘণ্টার মধ্যে SMS-এ জানিয়ে দেব।',
        [ 'status' => $status, 'reg_id' => $reg_id ] );
}

/* -----------------------------------------------------------------------
   CF7 submission handler (the old form)
   -----------------------------------------------------------------------
   Kept so a page that still shows the CF7 form keeps working; the rules are
   slb_register()'s. It also listens for wpcf7_mail_failed: it used to run on
   wpcf7_mail_sent ONLY, so whenever the site's own mail failed the
   registration was never saved at all, with nothing logged.
   ----------------------------------------------------------------------- */
add_action( 'wpcf7_mail_sent', 'slb_cf7_process_warranty_registration_v2' );
add_action( 'wpcf7_mail_failed', 'slb_cf7_process_warranty_registration_v2' );
function slb_cf7_process_warranty_registration_v2( $contact_form ) {
    slb_cf7_outcome( '' ); // this submission's on-screen message starts as CF7's own
    try {
        if ( ! class_exists( 'WPCF7_Submission' ) ) {
            error_log( 'SLB ERROR: WPCF7_Submission class not found.' );
            return;
        }

        $opts           = get_option( 'slb_warranty_opts', [] );
        $target_form_id = intval( $opts['cf7_form_id'] ?? 0 );
        $form_id        = ( method_exists( $contact_form, 'id' ) ? (int) $contact_form->id() : 0 );
        if ( $target_form_id && $form_id !== $target_form_id ) {
            return;
        }

        $sub = WPCF7_Submission::get_instance();
        if ( ! $sub ) {
            error_log( 'SLB ERROR: WPCF7_Submission::get_instance returned null.' );
            return;
        }
        $data           = $sub->get_posted_data();
        $uploaded_files = method_exists( $sub, 'uploaded_files' ) ? $sub->uploaded_files() : [];

        $field = function ( $key, $default ) use ( $opts, $data ) {
            return $data[ $opts[ $key ] ?? $default ] ?? '';
        };
        $serial = sanitize_text_field( $field( 'field_serial', 'serial-number' ) );
        if ( ! $serial ) {
            return;
        }
        $pdate_raw = $field( 'field_date', 'purchase-date' );
        $ts        = $pdate_raw ? strtotime( $pdate_raw ) : false;

        // handle uploaded invoice/file -> move to uploads
        $invoice_file = '';
        foreach ( (array) $uploaded_files as $v ) {
            $path = is_array( $v ) ? ( $v[0] ?? '' ) : $v;
            if ( ! empty( $path ) && file_exists( $path ) ) {
                $moved = slb_move_cf7_uploaded_file_to_uploads( $path, basename( $path ) );
                if ( $moved ) { $invoice_file = $moved; break; }
            } elseif ( is_string( $path ) && strpos( $path, 'http' ) === 0 ) {
                $invoice_file = $path;
                break;
            }
        }

        $res = slb_register( [
            'serial'       => $serial,
            'name'         => sanitize_text_field( $field( 'field_name', 'full-name' ) ),
            'phone'        => sanitize_text_field( $field( 'field_phone', 'phone' ) ),
            'email'        => sanitize_email( $field( 'field_email', 'email' ) ),
            'model'        => sanitize_text_field( $field( 'field_model', 'model' ) ),
            'dealer_name'  => sanitize_text_field( $field( 'field_dealer', 'dealer-name' ) ),
            'invoice'      => sanitize_text_field( $field( 'field_invoice', 'invoice-number' ) ),
            'pdate'        => false !== $ts ? date( 'Y-m-d', $ts ) : null,
            'invoice_file' => $invoice_file,
            'notes'        => sanitize_textarea_field( $data['notes'] ?? '' ),
        ] );
        slb_cf7_outcome( $res['en'] . ' · ' . $res['bn'] );
    } catch ( Throwable $e ) {
        error_log( 'SLB CRITICAL ERROR: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() );
    }
}

/* -----------------------------------------------------------------------
   AUTO-RECONCILIATION BRAIN
   Re-checks waiting registrations and auto-approves the ones whose serial
   has since arrived in inventory — closing the gap where a customer registers
   BEFORE their serial syncs from the ERP. Triggered three ways:
     (a) instantly, when the ERP sync imports a serial   -> 'slb_serial_synced'
     (b) once a day, as a safety net                     -> WP-Cron
     (c) on demand, from the ERP Sync admin page button
   It reuses the SAME auto_approve_rule, templates and senders as a normal
   approval, so an auto-reconciled registration is indistinguishable from a
   manually-approved one. Policy (per configuration): clean matches are
   approved; dealer-name mismatches are held as 'mismatch' for manual review;
   serials that never arrive stay waiting (never auto-rejected).

   @param  string|null $serial  Reconcile just this serial, or null to sweep.
   @param  int         $limit   Max registrations to process in a sweep (batch).
   @return int                  Number of registrations auto-approved.
   ----------------------------------------------------------------------- */
/**
 * Step A4 (3.1.0): a serial that is not in the Serials list yet is looked up in the ERP
 * LIVE, at the moment someone registers it (and by the daily sweep). A dealer sale that
 * was not returned is added to the list exactly as the ERP sync would add it, and the
 * normal approval rules then run unchanged (model + shop check, late-date hold, HELD FOR
 * REVIEW). Before this, a registration waited until the next sync run (once a day).
 *
 * Nothing is ever decided from a guess: ERP down, not a dealer sale, returned, or no ERP
 * connection all leave the serial unlisted, so the registration waits as before
 * ('not_found', never rejected) and the daily sweep asks again.
 *
 * @param string $serial
 * @return string listed | added | none | down | off
 */
function slb_pull_serial_from_erp( $serial ) {
    global $wpdb;
    $serial = trim( (string) $serial );
    $t      = $wpdb->prefix . 'slb_serials';
    if ( '' === $serial ) {
        return 'none';
    }
    $listed = $wpdb->get_row( $wpdb->prepare( "SELECT id, distributor_id FROM $t WHERE serial=%s", $serial ) );
    if ( $listed ) {
        if ( empty( $listed->distributor_id ) ) {
            slb_fill_missing_dealer( $serial, (int) $listed->id );
        }
        return 'listed';
    }
    if ( ! class_exists( 'AUN_App_ERP' ) || ! AUN_App_ERP::configured() ) {
        return 'off';
    }
    $sale = AUN_App_ERP::lookup_serial( $serial );
    if ( is_wp_error( $sale ) ) {
        return 'down';
    }
    if ( ! is_array( $sale ) || ! empty( $sale['returned'] ) || ! AUN_App_ERP::is_dealer_sale( $sale ) ) {
        return 'none';
    }
    $map = function () use ( $serial, $sale ) {
        return [
            method_exists( 'AUN_App_Warranty', 'distributor_for' ) ? (int) AUN_App_Warranty::distributor_for( $serial, (int) $sale['contact_id'] ) : 0,
            method_exists( 'AUN_App_Warranty', 'wp_product_id_from_erp' ) ? (int) AUN_App_Warranty::wp_product_id_from_erp( (int) $sale['product_id'] ) : 0,
        ];
    };
    list( $dist, $pid ) = $map();
    // 3.1.1 (audit): a dealer or model the lists do not have yet (a new dealer's first
    // sale, before the daily fill). Fill the lists from the ERP now, at most every 15
    // minutes, and map again; whatever is still unknown is held for a person below.
    if ( ( ! $dist || ! $pid ) && class_exists( 'AUN_App_Directory' ) && ! get_transient( 'slb_pull_dir_refresh' ) ) {
        set_transient( 'slb_pull_dir_refresh', 1, 15 * MINUTE_IN_SECONDS );
        AUN_App_Directory::run();
        list( $dist, $pid ) = $map();
    }
    $date = substr( (string) ( $sale['sale_date'] ?? '' ), 0, 10 );
    $ok   = $wpdb->insert( $t, [
        'serial'         => $serial,
        'product_sku'    => substr( sanitize_text_field( (string) ( $sale['product_sku'] ?? '' ) ), 0, 100 ),
        'product_id'     => $pid ?: null,
        'distributor_id' => $dist ?: null,
        'shipped_date'   => slb_wr_is_date( $date ) ? $date : null,
        'source'         => 'erp_live',
    ] );
    if ( ! $ok ) {
        // Two requests at once: the other one listed it (serial is unique).
        return $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE serial=%s", $serial ) ) ? 'listed' : 'down';
    }
    if ( method_exists( 'AUN_App_Warranty', 'remember_erp_sku' ) ) {
        AUN_App_Warranty::remember_erp_sku( $serial, $sale );
    }
    return 'added';
}

/**
 * 3.2.0: a listed serial with NO dealer -- pasted by hand, or synced before its dealer was
 * in the list (the hourly sync linked new serials only; it is being retired). Customers no
 * longer name the shop, so the record has to: ask the ERP who we sold it to, and link it
 * when the Dealers list has that ERP contact (filling the list from the ERP first, at most
 * every 15 minutes, as a new serial does). Only ever fills an empty link; never changes one.
 * Asked at most once a day per serial when the ERP has no answer.
 *
 * @return int the dealer id now linked, 0 when still unknown.
 */
function slb_fill_missing_dealer( $serial, $serial_id ) {
    global $wpdb;
    $key = 'slb_dealer_try_' . md5( (string) $serial );
    if ( get_transient( $key ) || ! class_exists( 'AUN_App_ERP' ) || ! AUN_App_ERP::configured()
        || ! method_exists( 'AUN_App_Warranty', 'distributor_for' ) ) {
        return 0;
    }
    $sale = AUN_App_ERP::lookup_serial( $serial );
    if ( is_wp_error( $sale ) ) {
        set_transient( $key, 1, 15 * MINUTE_IN_SECONDS ); // ERP down: try again later
        return 0;
    }
    if ( ! is_array( $sale ) || ! empty( $sale['returned'] ) || ! AUN_App_ERP::is_dealer_sale( $sale ) || empty( $sale['contact_id'] ) ) {
        set_transient( $key, 1, DAY_IN_SECONDS );
        return 0;
    }
    $dist = (int) AUN_App_Warranty::distributor_for( $serial, (int) $sale['contact_id'] );
    if ( ! $dist && class_exists( 'AUN_App_Directory' ) && ! get_transient( 'slb_pull_dir_refresh' ) ) {
        set_transient( 'slb_pull_dir_refresh', 1, 15 * MINUTE_IN_SECONDS );
        AUN_App_Directory::run();
        $dist = (int) AUN_App_Warranty::distributor_for( $serial, (int) $sale['contact_id'] );
    }
    if ( ! $dist ) {
        set_transient( $key, 1, DAY_IN_SECONDS );
        return 0;
    }
    $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->prefix}slb_serials SET distributor_id = %d WHERE id = %d AND ( distributor_id IS NULL OR distributor_id = 0 )",
        $dist, (int) $serial_id
    ) );
    return $dist;
}

/**
 * 3.2.0 (audit): the "dealer / model not in our lists yet" hold used to wait for staff
 * for ever -- even after the daily ERP fill added the dealer the next morning. A row held
 * for THAT reason alone is re-checked: the serial's missing links are filled from the ERP,
 * and when both exist the marker is lifted, so the reconciler's normal rules (model,
 * late date, everything else) decide it in the same run. A row held for any other reason
 * as well (two markers) stays with staff.
 *
 * @param string|null $serial One serial, or null for a batch.
 */
/**
 * 3.2.2: a registration the ERP later shows to be an AUN DIRECT sale.
 *
 * Direct purchases need no registration: the ERP buyer's number owns them (app: linked
 * at once; website: "no registration needed"; anyone else: a transfer request to the
 * buyer). But when the ERP could not be reached, the website's "Register anyway" saved
 * the serial as 'not_found' -- and that row then BLOCKED the real buyer everywhere
 * ("registered to 018******77" in the app, "being verified" on the website), and the
 * nightly check never asked the ERP again. Anyone holding the box could do it.
 *
 * Settled here, once the ERP answers, for rows not yet decided (pending / not_found /
 * mismatch):
 *   - from the buyer's own number -> approved, warranty from the ERP sale date;
 *   - from another number         -> rejected with the reason, so the buyer is free
 *     (the buyer can still transfer it to them in the app); no SMS to anyone;
 *   - the sale has no number (a walk-in sale) -> left for staff, with the sale noted.
 *
 * Called by the nightly check, and by the website and the app the moment the buyer
 * tries, so they are never blocked until the next night.
 *
 * @param string|null $serial One serial, or null for the nightly batch.
 * @return int How many registrations changed.
 */
function slb_settle_direct_sales( $serial = null ) {
    global $wpdb;
    if ( ! class_exists( 'AUN_App_ERP' ) || ! AUN_App_ERP::configured() ) {
        return 0;
    }
    $t_regs    = $wpdb->prefix . 'slb_registrations';
    $t_serials = $wpdb->prefix . 'slb_serials';
    $mark      = '[ERP DIRECT SALE]';
    $open      = "r.status IN ('pending','not_found','mismatch') AND ( r.notes IS NULL OR r.notes NOT LIKE '%[ERP DIRECT SALE]%' )";
    if ( null !== $serial ) {
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.* FROM $t_regs r WHERE r.serial = %s AND $open", (string) $serial ) );
    } else {
        // Only serials missing from our dealer stock: a dealer's unit answers "dealer"
        // anyway, and this keeps the nightly ERP questions few.
        $rows = $wpdb->get_results( "SELECT r.* FROM $t_regs r LEFT JOIN $t_serials s ON s.serial = r.serial WHERE s.id IS NULL AND $open ORDER BY r.id DESC LIMIT 50" );
    }
    $changed = 0;
    foreach ( (array) $rows as $reg ) {
        $sale = AUN_App_ERP::lookup_serial( (string) $reg->serial );
        if ( ! is_array( $sale ) || ! empty( $sale['returned'] ) || AUN_App_ERP::is_dealer_sale( $sale ) ) {
            continue; // not asked, not a sale, a return, or a dealer's unit: the usual checks
        }
        $date  = substr( (string) ( $sale['sale_date'] ?? '' ), 0, 10 );
        $inv   = (string) ( $sale['invoice_no'] ?? '' );
        $buyer = (string) ( $sale['contact_mobile'] ?? '' );
        $what  = $mark . ' Sold directly by AUN on ' . $date . ( '' !== $inv ? ' (invoice ' . $inv . ')' : '' );

        if ( '' === trim( $buyer ) ) {
            $wpdb->update( $t_regs, [ 'notes' => trim( (string) $reg->notes . ' | ' . $what . ' to a walk-in customer with no phone on the sale: check the invoice against it.', ' |' ) ], [ 'id' => (int) $reg->id ] );
            $changed++;
            continue;
        }
        if ( slb_same_phone( $reg->phone, $buyer ) ) {
            $wpdb->update( $t_regs, [
                'status'         => 'approved',
                'purchase_date'  => '' !== $date ? $date : $reg->purchase_date,
                'distributor_id' => 0,
                'dealer_name'    => '',
                'notes'          => trim( $what . ' to this number: approved from the sale record (warranty from the sale date). | ' . (string) $reg->notes, ' |' ),
            ], [ 'id' => (int) $reg->id ] );
            slb_flush_manual_counts();
            $opts = get_option( 'slb_warranty_opts', [] );
            $start = '' !== $date ? $date : (string) $reg->purchase_date;
            $vars  = [ 'serial' => $reg->serial, 'start' => $start, 'end' => slb_warranty_end( $start, $reg->serial ), 'invoice' => $reg->invoice_no, 'name' => $reg->customer_name, 'phone' => $reg->phone ];
            if ( ! empty( $opts['sms_templates']['approved'] ) )   slb_send_templated_sms( $reg->phone, $opts['sms_templates']['approved'], $vars );
            if ( ! empty( $opts['email_templates']['approved'] ) ) slb_send_templated_email( $reg->email, $opts['email_templates']['approved'], $vars, 'approved' );
            $changed++;
            continue;
        }
        $masked = class_exists( 'AUN_App_Phone' ) && AUN_App_Phone::normalize( $buyer ) ? AUN_App_Phone::mask( AUN_App_Phone::normalize( $buyer ) ) : 'its buyer';
        $wpdb->update( $t_regs, [
            'status' => 'rejected',
            'notes'  => trim( $what . ' to ' . $masked . '. This registration came from another number, so it was rejected automatically and does not block the buyer. If this person really owns it now, the buyer can transfer it in the AUN Care app. | ' . (string) $reg->notes, ' |' ),
        ], [ 'id' => (int) $reg->id ] );
        slb_flush_manual_counts();
        $changed++;
    }
    return $changed;
}

function slb_release_unmapped_holds( $serial = null ) {
    global $wpdb;
    $t_regs = $wpdb->prefix . 'slb_registrations';
    $t_ser  = $wpdb->prefix . 'slb_serials';
    $mark   = '[HELD FOR REVIEW] The ERP sold this unit through a ';
    $like   = '%' . $wpdb->esc_like( $mark ) . '%';
    $regs   = null === $serial
        ? $wpdb->get_results( $wpdb->prepare( "SELECT id, serial, notes FROM $t_regs WHERE status = 'pending' AND notes LIKE %s ORDER BY created_at ASC LIMIT 50", $like ) )
        : $wpdb->get_results( $wpdb->prepare( "SELECT id, serial, notes FROM $t_regs WHERE status = 'pending' AND serial = %s AND notes LIKE %s", $serial, $like ) );
    foreach ( (array) $regs as $reg ) {
        if ( 1 !== substr_count( (string) $reg->notes, '[HELD FOR REVIEW]' ) ) {
            continue;
        }
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT s.id, s.shipped_date, s.product_id, s.distributor_id, p.name AS model FROM $t_ser s LEFT JOIN {$wpdb->prefix}slb_products p ON s.product_id = p.id WHERE s.serial = %s",
            $reg->serial
        ) );
        if ( ! $row ) {
            continue;
        }
        if ( empty( $row->distributor_id ) ) {
            $row->distributor_id = slb_fill_missing_dealer( $reg->serial, (int) $row->id );
        }
        if ( empty( $row->product_id ) ) {
            slb_wr_fill_from_erp( $reg->serial, $row );
        }
        if ( empty( $row->distributor_id ) || empty( $row->product_id ) ) {
            continue; // still unknown: stays with staff
        }
        $wpdb->update( $t_regs, [
            'notes' => str_replace( $mark, '[re-checked ' . current_time( 'Y-m-d' ) . ': now in our lists] The ERP sold this unit through a ', (string) $reg->notes ),
        ], [ 'id' => (int) $reg->id ] );
    }
}

/**
 * 3.1.1 (audit): a serial listed from the ERP (step A4) whose dealer or model the lists do
 * not have. The shop / model check is then skipped (nothing to compare with), so it must
 * not count as a pass: the registration waits for a person. Only when the rule checks the
 * shop; serials pasted by hand ('manual' / CSV) keep the old behaviour.
 *
 * @return string '' = fine, else the reason for staff.
 */
function slb_erp_live_unmapped( $srow, $auto_rule ) {
    if ( ! $srow || 'erp_live' !== (string) ( $srow->source ?? '' ) || 'match_serial_and_distributor' !== $auto_rule ) {
        return '';
    }
    $miss = [];
    if ( empty( $srow->distributor_id ) ) {
        $miss[] = 'shop';
    }
    if ( empty( $srow->product_id ) ) {
        $miss[] = 'model';
    }
    if ( ! $miss ) {
        return '';
    }
    return 'The ERP sold this unit through a ' . implode( ' / ', $miss ) . ' our lists do not have yet, so it could not be checked. Add it (AUN App → Settings → Fill the lists from the ERP now, or SLB Warranty → Distributors / Products), then decide.';
}

function slb_reconcile_pending_registrations( $serial = null, $limit = 100 ) {
    global $wpdb;
    $t_regs    = $wpdb->prefix . 'slb_registrations';
    $t_serials = $wpdb->prefix . 'slb_serials';
    $t_dist    = $wpdb->prefix . 'slb_distributors';
    $t_prods   = $wpdb->prefix . 'slb_products';

    $opts      = get_option( 'slb_warranty_opts', [] );
    $auto_rule = $opts['auto_approve_rule'] ?? 'match_serial_and_distributor';

    // If auto-approval is switched Off, the brain stays hands-off: everything
    // remains for manual review exactly as configured.
    if ( $auto_rule === 'off' ) return 0;

    // 3.2.0: a registration held ONLY because the ERP's dealer / model was not in our
    // lists yet goes back to the normal checks below once it is.
    slb_release_unmapped_holds( $serial );
    // 3.2.2: a registration the ERP now shows to be a direct sale (saved while it was down).
    slb_settle_direct_sales( $serial );

    // Gather the waiting registrations to examine. 'mismatch' is intentionally
    // excluded here — those are held for manual review by design.
    //
    // ⚠️ So is anything marked HELD FOR REVIEW. The late-date guard and the
    // "replaces someone else's rejected claim" rule both park a registration as
    // 'pending' FOR A PERSON. Without this exclusion the next sweep (daily, or
    // the moment the serial syncs) auto-approved them on model + shop alone,
    // quietly undoing both guards within a day.
    if ( $serial !== null ) {
        $regs = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM $t_regs WHERE serial=%s AND status IN ('not_found','pending') AND ( notes IS NULL OR notes NOT LIKE '%%[HELD FOR REVIEW]%%' )", $serial
        ) );
    } else {
        // Bulk sweep — lift the time limit and cap the batch so one run stays
        // bounded even when many serials need synchronous SMS/email sends.
        if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 0 ); }
        $limit = max( 1, (int) $limit );
        $regs  = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM $t_regs WHERE status IN ('not_found','pending') AND ( notes IS NULL OR notes NOT LIKE '%%[HELD FOR REVIEW]%%' ) ORDER BY created_at ASC LIMIT %d", $limit
        ) );
    }

    if ( empty( $regs ) ) return 0;

    $tpls_sms   = $opts['sms_templates'] ?? [];
    $tpls_email = $opts['email_templates'] ?? [];
    $approved   = 0;

    foreach ( $regs as $reg ) {
        // Step A4: not listed yet → ask the ERP (the sync no longer has to bring it).
        // Already listed (e.g. the sync just added it): one DB check, no ERP call.
        slb_pull_serial_from_erp( $reg->serial );
        // The serial must now exist in inventory.
        $srow = $wpdb->get_row( $wpdb->prepare(
            "SELECT s.*, d.name AS distributor_name, p.name AS product_name FROM $t_serials s LEFT JOIN $t_dist d ON s.distributor_id=d.id LEFT JOIN $t_prods p ON s.product_id=p.id WHERE s.serial=%s",
            $reg->serial
        ) );

        // Still not synced -> leave it waiting (never auto-reject).
        if ( ! $srow ) continue;

        // Already linked to a registration -> nothing to do here.
        if ( ! empty( $srow->registered ) ) continue;

        // Cross-check model + shop against the ERP truth before auto-approving.
        // Wrong model or wrong shop -> hold as 'mismatch' for manual review.
        $match = slb_registration_match_status( $reg->product_model, $reg->dealer_name, $srow, $auto_rule );
        if ( $match['status'] === 'mismatch' ) {
            if ( $reg->status !== 'mismatch' ) {
                $note = ! empty( $reg->notes ) ? $match['note'] . ' | ' . $reg->notes : $match['note'];
                $wpdb->update( $t_regs, ['status'=>'mismatch', 'notes'=>$note], ['id'=>$reg->id] );
                slb_flush_manual_counts();
                // No message (3.0). The customer was already told "we will check it",
                // and the old "register again and select the correct shop" SMS invited
                // exactly the retry-until-it-matches trick 2.9.2 had to hold.
            }
            continue;
        }

        // 3.1.1 (audit): listed from the ERP with a shop / model our lists lack → a person.
        $unmapped = slb_erp_live_unmapped( $srow, $auto_rule );
        if ( '' !== $unmapped ) {
            $wpdb->update( $t_regs, ['status'=>'pending', 'notes'=>(string) $reg->notes . ' | [HELD FOR REVIEW] ' . $unmapped], ['id'=>$reg->id] );
            slb_flush_manual_counts();
            continue;
        }

        // ⚠️ The late-date guard, here too. A registration made BEFORE its
        // serial synced had no dealer date to check against, so it was never
        // held — and would be approved right here the moment the serial
        // arrives, with whatever purchase date was typed. Same rule as at
        // registration time: more than 180 days after the dealer received the
        // unit, or before it, waits for a person.
        if ( $reg->purchase_date && ! empty( $srow->shipped_date ) && '0000-00-00' !== $srow->shipped_date ) {
            $gap = (int) floor( ( strtotime( $reg->purchase_date ) - strtotime( $srow->shipped_date ) ) / DAY_IN_SECONDS );
            if ( $gap < 0 || $gap > 180 ) {
                $held = ' | [HELD FOR REVIEW] Purchase date ' . $reg->purchase_date . ' is ' . ( $gap < 0 ? 'BEFORE' : $gap . ' days after' ) . ' the dealer received this unit (' . $srow->shipped_date . ') — check the invoice date.';
                $wpdb->update( $t_regs, ['status'=>'pending', 'notes'=>(string) $reg->notes . $held], ['id'=>$reg->id] );
                slb_flush_manual_counts();
                continue;
            }
        }

        // -- Qualifies -> auto-approve, link the serial, notify the customer --
        $wpdb->update( $t_regs,    ['status'=>'approved', 'distributor_id'=>$srow->distributor_id], ['id'=>$reg->id] );
        slb_flush_manual_counts();
        $wpdb->update( $t_serials, ['registered'=>1, 'registration_id'=>$reg->id], ['id'=>$srow->id] );

        $start = $reg->purchase_date ?: date('Y-m-d');
        $end   = slb_warranty_end( $start, $reg->serial );
        $vars  = ['serial'=>$reg->serial,'start'=>$start,'end'=>$end,'invoice'=>$reg->invoice_no,'name'=>$reg->customer_name,'phone'=>$reg->phone];

        $tpl_sms   = $tpls_sms['approved'] ?? '';
        $tpl_email = $tpls_email['approved'] ?? '';
        if ( $tpl_sms )   slb_send_templated_sms( $reg->phone, $tpl_sms, $vars );
        if ( $tpl_email ) slb_send_templated_email( $reg->email, $tpl_email, $vars, 'approved' );

        $approved++;
    }

    return $approved;
}

// (a) Instant reconciliation when the ERP sync imports a serial.
add_action( 'slb_serial_synced', 'slb_reconcile_pending_registrations', 10, 1 );

// (b) Daily safety sweep — also catches serials added via CSV / manual paste.
add_action( 'slb_warranty_daily_reconcile', function () {
    slb_reconcile_pending_registrations( null, 200 );
} );
add_action( 'init', function () {
    if ( ! wp_next_scheduled( 'slb_warranty_daily_reconcile' ) ) {
        wp_schedule_event( time() + 3600, 'daily', 'slb_warranty_daily_reconcile' );
    }
} );

/* -----------------------------------------------------------------------
   Move CF7 uploaded temp file to WP uploads and return URL
   ----------------------------------------------------------------------- */
/** Whether an invoice link already ends in a random name (3.1.2). */
function slb_invoice_name_is_private( $url ) {
    return (bool) preg_match( '/^invoice-[A-Za-z0-9]{20}(-\d+)?\.[a-z0-9]{2,5}$/', basename( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) ) );
}

/** The file on this server behind an invoice link in our uploads, or '' (3.1.2). */
function slb_invoice_local_path( $url ) {
    $up   = wp_upload_dir();
    $base = (string) wp_parse_url( trailingslashit( $up['baseurl'] ), PHP_URL_PATH );
    $path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
    if ( '' === $base || 0 !== strpos( $path, $base ) ) {
        return '';
    }
    $rel = rawurldecode( substr( $path, strlen( $base ) ) );
    if ( '' === $rel || false !== strpos( $rel, '..' ) ) {
        return '';
    }
    $file = trailingslashit( $up['basedir'] ) . ltrim( $rel, '/' );
    return is_file( $file ) ? $file : '';
}

/**
 * Registrations whose invoice file is on this server under a guessable name (3.1.2).
 * A link whose file is gone is not counted: there is nothing left to hide.
 *
 * @param int $max 0 = all.
 * @return array<int,array{url:string,path:string}>
 */
function slb_privatize_invoices_pending( $max = 0 ) {
    global $wpdb;
    $t    = $wpdb->prefix . 'slb_registrations';
    $like = $wpdb->esc_like( trailingslashit( wp_upload_dir()['baseurl'] ) ) . '%';
    $out  = [];
    $seen = [];
    foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT invoice_file FROM $t WHERE invoice_file LIKE %s ORDER BY id ASC", $like ) ) as $url ) {
        $url = (string) $url;
        if ( isset( $seen[ $url ] ) || slb_invoice_name_is_private( $url ) ) {
            continue;
        }
        $seen[ $url ] = 1;
        $path = slb_invoice_local_path( $url );
        if ( '' !== $path ) {
            $out[] = [ 'url' => $url, 'path' => $path ];
            if ( $max && count( $out ) >= $max ) {
                break;
            }
        }
    }
    return $out;
}

function slb_privatize_invoices_left() {
    return count( slb_privatize_invoices_pending() );
}

/**
 * Rename up to $limit old invoice files to a random name in the folder they are in, and
 * point every registration that links the old address at the new one (3.1.2).
 *
 * @return array{renamed:int,failed:int,left:int}
 */
function slb_privatize_invoices_batch( $limit = 40 ) {
    global $wpdb;
    $t   = $wpdb->prefix . 'slb_registrations';
    $out = [ 'renamed' => 0, 'missing' => 0, 'failed' => 0, 'left' => 0 ];
    foreach ( slb_privatize_invoices_pending( $limit ) as $f ) {
        $dir  = dirname( $f['path'] );
        $ext  = strtolower( pathinfo( $f['path'], PATHINFO_EXTENSION ) );
        $name = wp_unique_filename( $dir, 'invoice-' . wp_generate_password( 20, false, false ) . '.' . ( '' !== $ext ? $ext : 'jpg' ) );
        if ( ! @rename( $f['path'], trailingslashit( $dir ) . $name ) ) {
            $out['failed']++;
            continue;
        }
        $new = substr( $f['url'], 0, strrpos( $f['url'], '/' ) + 1 ) . $name;
        $wpdb->query( $wpdb->prepare( "UPDATE $t SET invoice_file = %s WHERE invoice_file = %s", $new, $f['url'] ) );
        $out['renamed']++;
    }
    $out['left'] = max( 0, slb_privatize_invoices_left() - $out['failed'] );
    return $out;
}

function slb_move_cf7_uploaded_file_to_uploads($tmp_path, $original_name = '') {
    if ( is_array($tmp_path) ) $tmp_path = $tmp_path[0] ?? '';
    if ( empty($tmp_path) || ! file_exists($tmp_path) ) return '';

    // Security: allowlist of safe extensions only.
    // PHP files or executables must never be stored in the public uploads directory.
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];
    $name_to_check = $original_name ?: basename($tmp_path);
    $ext = strtolower( pathinfo($name_to_check, PATHINFO_EXTENSION) );
    if ( ! in_array($ext, $allowed_extensions, true) ) {
        error_log('SLB WARRANTY: Blocked upload of disallowed file type: ' . $ext . ' (' . $name_to_check . ')');
        return '';
    }
    $upload = wp_upload_dir();
    if ( ! $upload || empty($upload['basedir']) ) return '';

    // Store warranty invoices in a dedicated, dated subfolder so they are easy to
    // find, back up, or purge — instead of cluttering the uploads root. Existing
    // records keep working because their full URL is already stored in the DB.
    $subdir       = 'warranty-invoices/' . date('Y/m');
    $dest_dir     = trailingslashit( $upload['basedir'] ) . $subdir;
    $dest_baseurl = trailingslashit( $upload['baseurl'] ) . $subdir;
    if ( ! wp_mkdir_p( $dest_dir ) ) {
        // Fall back to the uploads root if the subfolder cannot be created.
        $dest_dir     = $upload['basedir'];
        $dest_baseurl = $upload['baseurl'];
    }

    // ⚠️ 3.1.2 (audit): the file's CONTENT must be what its name says (a page or
    // script renamed .jpg was stored as it came), and the stored name is random.
    // The old form kept the phone camera's name (IMG_20261104_153012.jpg) — a
    // timestamp — in a public, dated folder, so an invoice with a customer's name,
    // number and address could be found by guessing. The new form and the app
    // already name theirs like this (slb_wr_store_invoice).
    $mimes = [ 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'pdf' => 'application/pdf' ];
    $check = wp_check_filetype_and_ext( $tmp_path, $name_to_check, $mimes );
    if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
        error_log( 'SLB WARRANTY: Blocked upload whose content does not match its type (' . $name_to_check . ')' );
        return '';
    }
    $name = 'invoice-' . wp_generate_password( 20, false, false ) . '.' . $check['ext'];
    $dest = wp_unique_filename( $dest_dir, $name );
    $dest_path = trailingslashit( $dest_dir ) . $dest;
    $dest_url  = trailingslashit( $dest_baseurl ) . $dest;

    $moved = @rename( $tmp_path, $dest_path ) || @copy( $tmp_path, $dest_path );
    if ( ! $moved ) return '';
    @chmod( $dest_path, 0644 );

    // NOTE: compression is intentionally NOT done here. The caller queues it by
    // registration ID (after the DB insert) so it can run AFTER the response is
    // flushed AND can update the stored link if a PNG gets converted to JPEG.
    return $dest_url;
}

/**
 * Queues a registration's uploaded file for compression in the most reliable way:
 *   1) PRIMARY — run on PHP 'shutdown', AFTER the HTTP response is flushed to the
 *      browser (fastcgi_finish_request / litespeed_finish_request). Namecheap runs
 *      LiteSpeed, so this fires in the same request a heartbeat after the customer
 *      gets their confirmation — with no dependence on WP-Cron (unreliable here).
 *   2) FALLBACK — also schedule a WP-Cron event in case the request dies early.
 * Keyed by registration ID so conversion (PNG→JPEG) can update the stored link.
 */
function slb_queue_compression( $reg_id ) {
    $reg_id = (int) $reg_id;
    if ( $reg_id <= 0 ) return;

    if ( ! isset( $GLOBALS['slb_compress_queue'] ) ) {
        $GLOBALS['slb_compress_queue'] = [];
        add_action( 'shutdown', 'slb_process_compression_queue', 99 );
    }
    $GLOBALS['slb_compress_queue'][ $reg_id ] = true;

    if ( ! wp_next_scheduled( 'slb_compress_upload_event', [ $reg_id ] ) ) {
        wp_schedule_single_event( time() + 1, 'slb_compress_upload_event', [ $reg_id ] );
    }
}

/**
 * Shutdown handler: flush the response to the user FIRST, then compress everything
 * queued during this request. If the server can't flush-and-continue, bail and let
 * WP-Cron handle it (running here would hold the user's connection open).
 */
function slb_process_compression_queue() {
    $flushed = false;
    if ( function_exists( 'fastcgi_finish_request' ) ) {
        @fastcgi_finish_request(); $flushed = true;
    } elseif ( function_exists( 'litespeed_finish_request' ) ) {
        @litespeed_finish_request(); $flushed = true;
    }
    if ( ! $flushed || empty( $GLOBALS['slb_compress_queue'] ) ) return;

    foreach ( array_keys( $GLOBALS['slb_compress_queue'] ) as $reg_id ) {
        try {
            slb_compress_registration_file( $reg_id );
            $ts = wp_next_scheduled( 'slb_compress_upload_event', [ $reg_id ] );
            if ( $ts ) wp_unschedule_event( $ts, 'slb_compress_upload_event', [ $reg_id ] );
        } catch ( \Throwable $e ) {
            error_log( 'SLB WARRANTY: post-response compression error: ' . $e->getMessage() );
        }
    }
}

/**
 * Background worker (WP-Cron fallback): compresses one registration's file.
 */
add_action( 'slb_compress_upload_event', 'slb_run_deferred_compression', 10, 1 );
function slb_run_deferred_compression( $reg_id ) {
    try {
        slb_compress_registration_file( $reg_id );
    } catch ( \Throwable $e ) {
        error_log( 'SLB WARRANTY: deferred compression error: ' . $e->getMessage() );
    }
}

/**
 * Compresses the invoice file attached to one registration. Images are resized and
 * re-encoded; non-JPEG images (PNG/GIF/WebP) are converted to JPEG for far smaller
 * files. If the filename changes (e.g. .png → .jpg), the registration's stored link
 * is updated so the admin view still works, and the old file is removed.
 *
 * @return int Bytes saved (0 if nothing changed).
 */
function slb_compress_registration_file( $reg_id ) {
    global $wpdb;
    $reg_id = (int) $reg_id;
    if ( $reg_id <= 0 ) return 0;

    $t_regs = $wpdb->prefix . 'slb_registrations';
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT id, invoice_file FROM $t_regs WHERE id=%d", $reg_id ) );
    if ( ! $row || empty( $row->invoice_file ) ) return 0;

    $path = slb_url_to_local_path( $row->invoice_file );
    if ( ! $path || ! is_file( $path ) ) return 0;

    $ext    = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
    $before = (int) filesize( $path );
    $final  = $path;

    if ( in_array( $ext, ['jpg','jpeg','png','gif','webp'], true ) ) {
        $result = slb_compress_image_file( $path );           // returns final path or false
        if ( is_string( $result ) && $result !== '' ) $final = $result;
    } elseif ( $ext === 'pdf' ) {
        slb_compress_pdf_file( $path );
    } else {
        return 0;
    }

    // If conversion produced a new filename, update the stored link and the original is gone.
    if ( $final !== $path ) {
        $new_url = slb_path_to_upload_url( $final );
        if ( $new_url ) {
            $wpdb->update( $t_regs, ['invoice_file' => $new_url], ['id' => $reg_id], ['%s'], ['%d'] );
        }
    }

    clearstatcache( true, $final );
    $after = is_file( $final ) ? (int) filesize( $final ) : $before;
    return max( 0, $before - $after );
}

/**
 * Inverse of slb_url_to_local_path(): maps a safe in-uploads absolute path back to
 * its public URL. Returns '' if the path is not inside the uploads directory.
 */
function slb_path_to_upload_url( $path ) {
    $upload = wp_upload_dir();
    if ( empty( $upload['basedir'] ) || empty( $upload['baseurl'] ) ) return '';
    $real_base = realpath( $upload['basedir'] );
    $real_path = realpath( $path );
    if ( ! $real_base || ! $real_path ) return '';
    if ( strpos( $real_path, $real_base . DIRECTORY_SEPARATOR ) !== 0 ) return '';
    $relative = ltrim( substr( $real_path, strlen( $real_base ) ), '/\\' );
    return trailingslashit( $upload['baseurl'] ) . str_replace( '\\', '/', $relative );
}

/**
 * Resolves a stored file URL to a safe absolute path INSIDE this site's uploads
 * directory, or '' if it is anything else. Shared by the deleter and the bulk tool.
 * Hardened against directory-traversal (e.g. "../../wp-config.php").
 */
function slb_url_to_local_path( $file_url ) {
    $file_url = trim( (string) $file_url );
    if ( $file_url === '' ) return '';

    $upload = wp_upload_dir();
    if ( ! $upload || empty($upload['basedir']) || empty($upload['baseurl']) ) return '';
    if ( strpos( $file_url, $upload['baseurl'] ) !== 0 ) return '';

    $relative = ltrim( substr( $file_url, strlen( $upload['baseurl'] ) ), '/\\' );
    $path     = trailingslashit( $upload['basedir'] ) . $relative;

    $real_base = realpath( $upload['basedir'] );
    $real_path = realpath( $path );
    if ( ! $real_base || ! $real_path ) return '';
    if ( strpos( $real_path, $real_base . DIRECTORY_SEPARATOR ) !== 0 ) return '';
    return $real_path;
}

/**
 * Safely deletes a previously-uploaded warranty file, given the URL stored in the
 * registration row. Hardened against accidental/malicious deletion: it will ONLY
 * remove a file that physically resolves to a location INSIDE this site's uploads
 * directory. Anything else (external URLs, paths that escape uploads via "..", or
 * non-files) is refused. Returns true only if a real file was deleted.
 *
 * @param string $file_url The stored file URL (e.g. https://site/wp-content/uploads/...).
 */
function slb_delete_uploaded_file( $file_url ) {
    $real_path = slb_url_to_local_path( $file_url );
    if ( ! $real_path || ! is_file( $real_path ) ) return false;
    return @unlink( $real_path );
}

/**
 * One-time backlog tool: compresses a batch of already-uploaded invoice files.
 * Processes in small batches (cursor stored in an option) so it never times out on
 * shared hosting. Re-running on already-small files is a harmless no-op (they are
 * skipped by the size guard). Returns counts for the admin UI.
 */
function slb_run_bulk_compression( $batch = 15 ) {
    global $wpdb;
    $t_regs = $wpdb->prefix . 'slb_registrations';

    $grand_total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t_regs WHERE invoice_file <> ''" );
    $offset      = max( 0, (int) get_option( 'slb_compress_cursor', 0 ) );

    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, invoice_file FROM $t_regs WHERE invoice_file <> '' ORDER BY id ASC LIMIT %d OFFSET %d",
        $batch, $offset
    ) );

    $done = 0; $shrunk = 0; $saved = 0;
    foreach ( $rows as $r ) {
        $done++;
        // Registration-aware: compresses, converts PNG→JPEG, and updates the stored link.
        try {
            $bytes = slb_compress_registration_file( $r->id );
        } catch ( \Throwable $e ) {
            error_log( 'SLB WARRANTY: bulk compression error: ' . $e->getMessage() );
            $bytes = 0;
        }
        if ( $bytes > 0 ) { $shrunk++; $saved += $bytes; }
    }

    $new_offset = $offset + count( $rows );
    $finished   = ( $new_offset >= $grand_total ) || empty( $rows );
    if ( $finished ) {
        delete_option( 'slb_compress_cursor' );
        $new_offset = $grand_total;
    } else {
        update_option( 'slb_compress_cursor', $new_offset );
    }

    return [
        'done'        => $done,
        'shrunk'      => $shrunk,
        'saved'       => $saved,
        'processed'   => $new_offset,
        'grand_total' => $grand_total,
        'finished'    => $finished,
    ];
}

/**
 * Resizes and compresses an image to shrink its size, and CONVERTS non-JPEG images
 * (PNG/GIF/WebP) to JPEG — because those lossless formats barely shrink, whereas an
 * 800px JPEG at quality 72 keeps invoice text legible while a 3–8 MB photo (or a
 * heavy PNG screenshot) drops to roughly 80–150 KB.
 *
 * @param string $path    Absolute path to the image on disk.
 * @param int    $max_dim Longest-edge cap in pixels (aspect ratio preserved).
 * @param int    $quality JPEG quality (0–100). 72 keeps text edges crisp at 800px.
 * @return string|false   The FINAL path on disk (may be a new .jpg after conversion),
 *                        or false only if the input file does not exist.
 */
function slb_compress_image_file( $path, $max_dim = 800, $quality = 72 ) {
    if ( ! file_exists( $path ) ) return false;

    $ext     = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
    $is_jpeg = in_array( $ext, ['jpg','jpeg'], true );

    // Already small? Little to gain, and avoids needless re-encoding. (Returns the
    // unchanged path so callers don't think the filename changed.)
    if ( filesize( $path ) < 80 * 1024 ) return $path; // under 80 KB

    // Memory guard: getimagesize() reads only the header (cheap). Skip anything over
    // ~40 MP so we never trigger an out-of-memory fatal in the background worker.
    $info = @getimagesize( $path );
    if ( is_array( $info ) && ! empty( $info[0] ) && ! empty( $info[1] ) ) {
        if ( ( $info[0] * $info[1] ) / 1000000 > 40 ) {
            error_log( 'SLB WARRANTY: image too large to compress safely, original kept: ' . basename($path) );
            return $path;
        }
    }

    if ( function_exists( 'wp_raise_memory_limit' ) ) {
        wp_raise_memory_limit( 'image' );
    }

    $editor = wp_get_image_editor( $path );
    if ( is_wp_error( $editor ) ) {
        error_log( 'SLB WARRANTY: image editor unavailable, leaving original: ' . $editor->get_error_message() );
        return $path;
    }

    $size = $editor->get_size();
    if ( ! empty( $size['width'] ) && ! empty( $size['height'] ) ) {
        if ( $size['width'] > $max_dim || $size['height'] > $max_dim ) {
            $editor->resize( $max_dim, $max_dim, false ); // false = fit, don't crop
        }
    }
    $editor->set_quality( (int) $quality );

    // JPEG → re-encode in place, keep the same filename.
    if ( $is_jpeg ) {
        $saved = $editor->save( $path );
        if ( is_wp_error( $saved ) ) {
            error_log( 'SLB WARRANTY: JPEG compression failed, original kept: ' . $saved->get_error_message() );
        }
        return $path;
    }

    // PNG / GIF / WebP → convert to a new .jpg, then delete the original.
    // (Transparency is flattened — perfectly fine for invoice evidence.)
    $dir      = dirname( $path );
    $base     = pathinfo( $path, PATHINFO_FILENAME );
    $jpg_name = wp_unique_filename( $dir, $base . '.jpg' );
    $jpg_path = trailingslashit( $dir ) . $jpg_name;

    $saved = $editor->save( $jpg_path, 'image/jpeg' );
    if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
        $msg = is_wp_error( $saved ) ? $saved->get_error_message() : 'unknown error';
        error_log( 'SLB WARRANTY: PNG→JPEG conversion failed, original kept: ' . $msg );
        return $path;
    }

    $final = $saved['path'];
    if ( $final !== $path && is_file( $path ) ) {
        @unlink( $path ); // remove the now-redundant original PNG/GIF/WebP
    }
    @chmod( $final, 0644 );
    return $final;
}

/**
 * Returns true only if PHP's exec() is callable AND not blocked by disable_functions.
 * Most shared hosts disable exec() for security, so this is checked before any
 * attempt to shell out to Ghostscript.
 */
function slb_exec_available(): bool {
    if ( ! function_exists('exec') ) return false;
    $disabled = array_map( 'trim', explode( ',', (string) ini_get('disable_functions') ) );
    return ! in_array( 'exec', $disabled, true );
}

/**
 * Locates a usable Ghostscript binary, or returns '' if none is available.
 * You can hard-set the path in wp-config.php: define('SLB_GS_BIN', '/usr/bin/gs');
 */
function slb_find_ghostscript(): string {
    if ( ! slb_exec_available() ) return '';
    if ( defined('SLB_GS_BIN') && SLB_GS_BIN ) return SLB_GS_BIN;

    $candidates = ['gs', '/usr/bin/gs', '/usr/local/bin/gs', '/opt/local/bin/gs', '/bin/gs'];
    foreach ( $candidates as $bin ) {
        $out = []; $code = 1;
        @exec( escapeshellarg($bin) . ' --version 2>/dev/null', $out, $code );
        if ( $code === 0 && ! empty($out) ) return $bin;
    }
    return '';
}

/**
 * Compresses a PDF IN PLACE using Ghostscript, if (and only if) it is installed
 * and exec() is permitted. Safe no-op otherwise — the original PDF is kept and a
 * note is logged. Typically shrinks invoice PDFs by 40–70%.
 *
 * Ghostscript -dPDFSETTINGS presets: /screen (smallest), /ebook (good balance),
 * /printer, /prepress (largest). 'ebook' is ideal for legible evidence.
 *
 * @param string $path    Absolute path to the PDF on disk.
 * @param string $setting One of screen|ebook|printer|prepress.
 */
function slb_compress_pdf_file( $path, $setting = 'ebook' ): bool {
    if ( ! file_exists( $path ) ) return false;
    if ( filesize( $path ) < 300 * 1024 ) return true; // under 300 KB — not worth it

    $gs = slb_find_ghostscript();
    if ( ! $gs ) {
        error_log( 'SLB WARRANTY: Ghostscript unavailable on this host; PDF left uncompressed: ' . basename($path) );
        return false;
    }

    $allowed = ['screen','ebook','printer','prepress'];
    if ( ! in_array( $setting, $allowed, true ) ) $setting = 'ebook';

    $tmp = $path . '.gs-tmp.pdf';
    $cmd = escapeshellarg( $gs )
         . ' -sDEVICE=pdfwrite -dCompatibilityLevel=1.4'
         . ' -dPDFSETTINGS=/' . $setting
         . ' -dNOPAUSE -dQUIET -dBATCH -dDetectDuplicateImages=true'
         . ' -dColorImageResolution=120 -dGrayImageResolution=120 -dMonoImageResolution=150'
         . ' -sOutputFile=' . escapeshellarg( $tmp )
         . ' ' . escapeshellarg( $path )
         . ' 2>/dev/null';

    $out = []; $code = 1;
    @exec( $cmd, $out, $code );

    // Only replace the original if Ghostscript succeeded AND actually made it smaller.
    if ( $code === 0 && file_exists($tmp) && filesize($tmp) > 1024 && filesize($tmp) < filesize($path) ) {
        @rename( $tmp, $path );
        @chmod( $path, 0644 );
        return true;
    }

    if ( file_exists($tmp) ) @unlink( $tmp ); // clean up failed/no-gain attempt
    return false;
}

/* -----------------------------------------------------------------------
   SMS helpers
   ----------------------------------------------------------------------- */
/**
 * Whether two phone numbers are the same line, however they were typed
 * (01XXXXXXXXX, 8801XXXXXXXXX, +880 1XXX-XXXXXX).
 */
function slb_same_phone( $a, $b ) {
    if ( class_exists( 'AUN_App_Phone' ) ) {
        $x = AUN_App_Phone::normalize( (string) $a );
        $y = AUN_App_Phone::normalize( (string) $b );
        return $x && $x === $y;
    }
    $d = function ( $p ) { return substr( preg_replace( '/\D/', '', (string) $p ), -10 ); };
    return '' !== $d( $a ) && $d( $a ) === $d( $b );
}

/**
 * Warranty end date for a serial. Uses the product's REAL warranty from the ERP
 * (via the App API plugin) — this used to be start + 12 months for every
 * product, so any other warranty length went out in the SMS wrong.
 */
function slb_warranty_end( $start, $serial = '' ) {
    $start = $start ? $start : date( 'Y-m-d' );
    if ( class_exists( 'AUN_App_Warranty' ) && '' !== (string) $serial ) {
        list( $wd, $wu ) = AUN_App_Warranty::erp_warranty_for_serial( (string) $serial );
        $w = AUN_App_Warranty::warranty_from( $start, $wd, $wu );
        if ( ! empty( $w['end'] ) ) {
            return $w['end'];
        }
    }
    return date( 'Y-m-d', strtotime( $start . ' +12 months' ) );
}

/**
 * The website form met a projector someone else owns: ask that owner to
 * transfer it, and tell the person on the form what happens next. On screen
 * only -- they get an SMS when the owner answers, which is the one that matters.
 *
 * @return array slb_register()'s outcome shape.
 */
function slb_web_transfer_request( $serial, $name, $phone, $email ) {
    $res = AUN_App_Transfers::request( $serial, array( 'user_id' => 0, 'phone' => $phone, 'name' => $name, 'email' => $email, 'source' => 'web' ) );
    $base = array( 'status' => '', 'reg_id' => 0, 'end' => '' );
    if ( is_wp_error( $res ) ) {
        // The engine's own sentence (English only): limits, cooldowns, an unreachable owner.
        return $base + array( 'code' => 'failed', 'en' => $res->get_error_message(), 'bn' => $res->get_error_message() );
    }
    return $base + array(
        'code' => 'transfer_requested',
        'en'   => sprintf( 'This projector is registered to another customer (%s). We have asked them to transfer it to you — you will get an SMS when they answer.', $res['owner_phone'] ),
        'bn'   => sprintf( 'প্রজেক্টরটি অন্য একজন গ্রাহকের (%s) নামে রেজিস্টার করা। আমরা তাঁকে হস্তান্তরের অনুরোধ পাঠিয়েছি — উত্তর দিলে SMS পাবেন।', $res['owner_phone'] ),
    );
}

/**
 * What the registration form should say ON SCREEN for this submission.
 *
 * ⚠️ The handler runs on wpcf7_mail_sent, after CF7 has decided the submission
 * succeeded — so without this the visitor always saw the form's normal
 * "registered" message, even when the projector turned out to be someone
 * else's, already theirs in the app, or needing no registration at all. The
 * SMS told the truth; the screen did not. Set during the handler, applied to
 * CF7's reply by the filter below; empty = CF7's own message, as before.
 */
function slb_cf7_outcome( $message = null ) {
    static $current = '';
    if ( null !== $message ) {
        $current = (string) $message;
    }
    return $current;
}
add_filter( 'wpcf7_feedback_response', function ( $response, $result = null ) {
    $m = slb_cf7_outcome();
    // mail_failed too: the registration was saved even though CF7's own email
    // failed, so the visitor must not be told to try again.
    if ( '' !== $m && is_array( $response ) && in_array( $response['status'] ?? '', array( 'mail_sent', 'mail_failed' ), true ) ) {
        $response['status']  = 'mail_sent';
        $response['message'] = $m;
    }
    return $response;
}, 10, 2 );

function slb_send_templated_sms($to, $template, $vars = []){
    if(empty($template)) return false;
    $message = $template;
    foreach($vars as $k=>$v) $message = str_replace('{'.$k.'}', $v, $message);
    if(mb_strlen($message) > 320) $message = mb_substr($message,0,320);
    return slb_send_sms($to,$message);
}

function slb_send_sms($to, $message){
    $opts = get_option('slb_warranty_opts', []);
    $api_url = rtrim( $opts['alpha_api_url'] ?? 'https://api.sms.net.bd/sendsms', '/' );
    // Constant in wp-config.php takes precedence over options — keeps key out of DB
    $api_key = defined('SLB_SMS_API_KEY') ? SLB_SMS_API_KEY : ( $opts['alpha_api_key'] ?? '' );
    $sender  = $opts['alpha_sender'] ?? 'SmartLiving';

    if ( empty($api_url) || empty($api_key) ) {
        if ( defined('WP_DEBUG') && WP_DEBUG ) error_log('SLB SMS: API URL or API key not configured.');
        return false;
    }

    $to_clean = preg_replace('/\D+/', '', (string)$to);
    // Normalise to full Bangladesh international format: 8801XXXXXXXXX (13 digits)
    if ( strlen($to_clean) === 11 && substr($to_clean, 0, 2) !== '88' ) {
        // 01XXXXXXXXX → 8801XXXXXXXXX
        $to_clean = '88' . $to_clean;
    } elseif ( strlen($to_clean) === 10 && substr($to_clean, 0, 1) === '1' ) {
        // 1XXXXXXXXX → 8801XXXXXXXXX (stripped country code)
        $to_clean = '880' . $to_clean;
    }
    if ( ! preg_match('/^88(01|02|03|04|05|06|07|08|09)\d{8,10}$/', $to_clean) ) {
        if ( defined('WP_DEBUG') && WP_DEBUG ) error_log('SLB SMS: invalid phone after normalization: ' . $to . ' -> ' . $to_clean);
        return false;
    }

    $msg = trim( wp_strip_all_tags( (string)$message ) );
    if ( mb_strlen($msg) > 640 ) $msg = mb_substr($msg, 0, 640);

    $payload = [
        'api_key'   => $api_key,
        'msg'       => $msg,
        'to'        => $to_clean,
        'sender_id' => $sender,
    ];

    $args = [
        'body'    => $payload,
        'timeout' => 20,
        'headers' => [ 'Accept' => 'application/json' ],
    ];

    $response = wp_remote_post( $api_url, $args );

    if ( is_wp_error($response) ) {
        error_log('SLB SMS: wp_remote_post error: ' . $response->get_error_message() );
        return false;
    }

    $http_code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    $json = json_decode($body, true);

    if ( $http_code === 200 && is_array($json) && isset($json['error']) ) {
        if ( intval($json['error']) === 0 ) {
            return $json; // success
        } else {
            // API returned an error code — log it and return false
            error_log('SLB SMS: API error ' . $json['error'] . ' — ' . ($json['msg'] ?? 'unknown') . ' for recipient ' . $to_clean);
            return false;
        }
    }
    return false;
}

/* -----------------------------------------------------------------------
   Email helpers (templated)
   ----------------------------------------------------------------------- */
function slb_send_templated_email($to_email, $template, $vars = [], $subject_key = '') {
    if (empty($template) || empty($to_email)) return false;
    
    // Inject current year automatically
    $vars['year'] = date('Y');

    // load subject from settings if subject_key provided (e.g. 'approved')
    $opts = get_option('slb_warranty_opts', []);
    $subject = '';
    if (!empty($subject_key)) {
        // admin stores subject in settings as email_<key>_subject (as in Settings UI)
        $subject_opt = $opts['email_templates'][$subject_key . '_subject'] ?? '';
        if ($subject_opt) {
            $subject = $subject_opt;
        }
    }
    if (!$subject) $subject = "Warranty update for {serial}";

    // replace placeholders in subject and body
    foreach($vars as $k=>$v) {
        $subject = str_replace('{'.$k.'}', $v, $subject);
    }
    $body_html = $template;
    foreach($vars as $k=>$v) {
        $body_html = str_replace('{'.$k.'}', esc_html($v), $body_html);
    }

    // Headers for HTML email
    $headers = [];
    $headers[] = 'Content-Type: text/html; charset=UTF-8';

    $sent = wp_mail($to_email, $subject, $body_html, $headers);
    if ( ! $sent ) {
        // wp_mail() returning false means WordPress could not hand the message to a
        // mail server at all. Silence here is what made "customers stopped getting
        // emails" so hard to notice, so leave a trail in the PHP error log.
        error_log( 'SLB WARRANTY: wp_mail() failed for ' . $to_email . ' (subject: ' . $subject . ') - check the SMTP plugin / mail settings.' );
    }
    return $sent;
}

/* -----------------------------------------------------------------------
   CF7 product serial validation
   ----------------------------------------------------------------------- */
add_filter( 'wpcf7_validate_text*', 'slb_validate_serial_field', 20, 2 );
function slb_validate_serial_field( $result, $tag ) {
    $opts  = get_option( 'slb_warranty_opts', [] );
    $serial_field = $opts['field_serial'] ?? 'serial-number';
    if ( $tag->name !== $serial_field ) return $result;

    $value = isset( $_POST[ $tag->name ] ) ? trim( $_POST[ $tag->name ] ) : '';
    if ( $value && ! preg_match( '/^\d{12}$/', $value ) ) {
        $result->invalidate( $tag, 'Please enter a valid 12-digit serial number (digits only, no spaces).' );
    }
    return $result;
}

/* -----------------------------------------------------------------------
   CF7 date validation & frontend JS max date
   ----------------------------------------------------------------------- */
add_filter( 'wpcf7_validate_date*', 'slb_cf7_validate_purchase_date', 20, 2 );
add_filter( 'wpcf7_validate_date',  'slb_cf7_validate_purchase_date', 20, 2 );

function slb_cf7_validate_purchase_date( $result, $tag ) {
    if ( ! class_exists('WPCF7_FormTag') ) return $result;
    $tag_obj = new WPCF7_FormTag( $tag );
    $name = $tag_obj->name;

    $opts = get_option('slb_warranty_opts', []);
    $purchase_field = $opts['field_date'] ?? 'purchase-date';
    if ( $name !== $purchase_field ) return $result;

    $submission = WPCF7_Submission::get_instance();
    if ( ! $submission ) return $result;
    $data = $submission->get_posted_data();

    $val = trim( $data[$name] ?? '' );
    if ( empty($val) ) return $result;

    $submitted = strtotime( $val );
    if ( $submitted === false ) return $result;

    $today_end = strtotime( date('Y-m-d 23:59:59') );
    if ( $submitted > $today_end ) {
        $result->invalidate( $tag_obj, "Purchase date cannot be in the future." );
    }

    return $result;
}

add_action('wp_footer', function(){
    if ( is_admin() ) return;
    // Only inject on pages that contain a CF7 form shortcode
    global $post;
    if ( ! is_a( $post, 'WP_Post' ) || (
        strpos( $post->post_content, '[contact-form-7' ) === false &&
        strpos( $post->post_content, '[slb_' ) === false
    ) ) return;
    $opts = get_option('slb_warranty_opts', []);
    $field = esc_js($opts['field_date'] ?? 'purchase-date');
    ?>
    <script data-no-optimize="1" data-no-minify="1" data-cfasync="false">
    document.addEventListener('DOMContentLoaded', function(){
      var today = new Date().toISOString().split('T')[0];
      var el = document.querySelector('input[name="<?php echo $field; ?>"]');
      if (el) el.setAttribute('max', today);
    });
    </script>
    <?php
});

/* --- Frontend CSS for Validation Highlighting --- */
add_action('wp_head', function(){
    global $post;
    if ( ! is_a( $post, 'WP_Post' ) || (
        strpos( $post->post_content, '[contact-form-7' ) === false &&
        strpos( $post->post_content, '[slb_' ) === false
    ) ) return;
    ?>
    <style data-no-optimize="1" data-no-minify="1">
    form.wpcf7-form .wpcf7-not-valid {
        border-color: #dc3232 !important;
        border-width: 1px !important;
    }
    span.wpcf7-not-valid-tip {
        color: #dc3232;
        font-size: 0.9em;
        display: block;
    }

    /* "Register Warranty" submit — same design as the AUN Repair Tracker / Live Tracking buttons */
    form.wpcf7-form .wpcf7-submit {
        width: 100%;
        margin-top: 8px;
        padding: 15px 24px;
        background: #0188fe;
        color: #fff;
        border: 1px solid #0188fe;
        border-radius: 12px;
        font-size: 16px;
        font-weight: 700;
        line-height: 1;
        cursor: pointer;
        box-sizing: border-box;
        -webkit-appearance: none;
        appearance: none;
        transition: background .2s;
    }
    form.wpcf7-form .wpcf7-submit:hover { background: #0070d6; border-color: #0070d6; }
    form.wpcf7-form .wpcf7-submit:disabled { background: #99c9fb; border-color: #99c9fb; cursor: not-allowed; }
    </style>
    <?php
});

/* =======================================================================
   3.0 — THE SERIAL-FIRST REGISTRATION FORM   [aun_warranty_form]
   =======================================================================
   The customer types the serial. The model and the shop come from the
   dealer records (the hourly ERP sync, or the ERP itself when a sale is too
   new to be synced), exactly as the AUN Care app does it, and the customer
   fills in only what we cannot know: who they are, when they bought it and
   the invoice. A serial we do not know can still be registered (the model
   and shop are then chosen from the lists) and waits for a person.

   Everything is decided again on the server at submit: the browser's copy
   of the model and shop is never trusted. Registration itself is
   slb_register(), the same rules as the old form and (in spirit) the app.
   ======================================================================= */

/** The customer messages still in use, with when each is sent. */
function slb_message_keys() {
    return [
        'received'  => 'Sent when a registration waits for a person: the serial is not in your records yet, the purchase date needs checking, or it was corrected. The AUN Care app sends it too.',
        'approved'  => 'Sent when a warranty is approved, automatically or by you.',
        'rejected'  => 'Sent when you reject a registration.',
        'duplicate' => 'Sent when you mark a registration as a duplicate.',
    ];
}

/**
 * One-time upgrade to 3.0: retire the not-found and mismatch messages. The form
 * can no longer get the model or shop wrong, and a customer cannot fix a held
 * registration themselves, so all of those now send the one "received" message
 * (the AUN Care app falls back to it too). The old texts are kept, not lost.
 */
add_action( 'init', 'slb_maybe_upgrade', 5 );
function slb_maybe_upgrade() {
    if ( version_compare( (string) get_option( 'slb_warranty_version', '0' ), '3.0.0', '>=' ) ) {
        return;
    }
    $opts = get_option( 'slb_warranty_opts', [] );
    if ( is_array( $opts ) ) {
        $retired = [];
        foreach ( [ 'not_found', 'mismatch', 'model_mismatch', 'shop_mismatch' ] as $k ) {
            foreach ( [ 'sms_templates' => [ $k ], 'email_templates' => [ $k, $k . '_subject' ] ] as $group => $keys ) {
                foreach ( $keys as $key ) {
                    if ( isset( $opts[ $group ][ $key ] ) ) {
                        $retired[ $group ][ $key ] = $opts[ $group ][ $key ];
                        unset( $opts[ $group ][ $key ] );
                    }
                }
            }
        }
        if ( $retired ) {
            add_option( 'slb_warranty_retired_templates', $retired, '', 'no' );
            update_option( 'slb_warranty_opts', $opts );
        }
    }
    update_option( 'slb_warranty_version', '3.0.0' );
}

/* --- Language: the page's own, rendered here (TranslatePress leaves it alone) --- */

function slb_wr_lang() {
    $forced = (string) apply_filters( 'slb_wr_language', '' );
    if ( in_array( $forced, [ 'en', 'bn' ], true ) ) {
        return $forced;
    }
    // admin-ajax runs outside TranslatePress's /bn/ URL, so the page says which.
    if ( wp_doing_ajax() ) {
        return 'bn' === sanitize_key( $_POST['lang'] ?? '' ) ? 'bn' : 'en';
    }
    $loc = ( ! empty( $GLOBALS['TRP_LANGUAGE'] ) && is_string( $GLOBALS['TRP_LANGUAGE'] ) ) ? $GLOBALS['TRP_LANGUAGE'] : '';
    if ( '' === $loc && function_exists( 'determine_locale' ) ) {
        $loc = (string) determine_locale();
    }
    return 0 === strpos( strtolower( $loc ), 'bn' ) ? 'bn' : 'en';
}
function slb_wr_t( $en, $bn ) {
    return 'bn' === slb_wr_lang() ? $bn : $en;
}

/* --- Input helpers --- */

/** Numbers typed on a Bangla keyboard (০১২…) as the digits every record holds. */
function slb_wr_digits( $raw ) {
    return strtr( (string) $raw, [ '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9' ] );
}
function slb_wr_serial( $raw ) {
    return preg_replace( '/[\s\-]+/', '', slb_wr_digits( trim( (string) $raw ) ) );
}
/** A Bangladeshi mobile as 01XXXXXXXXX, or '' when it is not one. */
function slb_wr_phone( $raw ) {
    $d = preg_replace( '/\D+/', '', slb_wr_digits( (string) $raw ) );
    if ( 0 === strpos( $d, '880' ) ) {
        $d = '0' . substr( $d, 3 );
    } elseif ( 0 === strpos( $d, '88' ) && 13 === strlen( $d ) ) {
        $d = substr( $d, 2 );
    }
    return preg_match( '/^01[3-9]\d{8}$/', $d ) ? $d : '';
}

/**
 * What our records say about a dealer's unit. Read-only.
 *
 * @return array|null|WP_Error { source: stock|erp, model, model_known, shop, shop_label, shop_known, shipped }
 *   null = not dealer stock as far as we know; WP_Error = the ERP could not be asked.
 */
function slb_wr_record( $serial ) {
    global $wpdb;
    $p   = $wpdb->prefix;
    $row = $wpdb->get_row( $wpdb->prepare(
        "SELECT s.id, s.product_id, s.shipped_date, d.name AS shop, d.address AS shop_address, p.name AS model
         FROM {$p}slb_serials s LEFT JOIN {$p}slb_distributors d ON s.distributor_id = d.id
         LEFT JOIN {$p}slb_products p ON s.product_id = p.id WHERE s.serial = %s",
        $serial
    ) );
    if ( $row ) {
        if ( ! slb_wr_is_date( (string) $row->shipped_date ) || '' === (string) $row->model ) {
            slb_wr_fill_from_erp( $serial, $row );
        }
        // 3.2.0: the dealer is shown, never asked -- a serial listed without one gets it now.
        if ( '' === (string) $row->shop && slb_fill_missing_dealer( $serial, (int) $row->id ) ) {
            $shop = $wpdb->get_row( $wpdb->prepare(
                "SELECT d.name, d.address FROM {$p}slb_serials s JOIN {$p}slb_distributors d ON s.distributor_id = d.id WHERE s.id = %d",
                (int) $row->id
            ) );
            if ( $shop ) {
                $row->shop         = (string) $shop->name;
                $row->shop_address = (string) $shop->address;
            }
        }
        return slb_wr_record_shape( 'stock', (string) $row->model, (string) $row->shop, (string) $row->shop_address, (string) $row->shipped_date );
    }

    // Not synced yet (the dealer sync runs hourly): ask the ERP, and name the shop
    // and model through the same mapping the sync will use.
    if ( ! class_exists( 'AUN_App_ERP' ) || ! AUN_App_ERP::configured() ) {
        return null;
    }
    $sale = AUN_App_ERP::lookup_serial( $serial );
    if ( is_wp_error( $sale ) ) {
        return $sale;
    }
    if ( ! is_array( $sale ) || ! empty( $sale['returned'] ) || ! AUN_App_ERP::is_dealer_sale( $sale ) ) {
        return null;
    }
    $shop_id  = method_exists( 'AUN_App_Warranty', 'distributor_for' ) ? (int) AUN_App_Warranty::distributor_for( $serial, (int) $sale['contact_id'] ) : 0;
    $model_id = method_exists( 'AUN_App_Warranty', 'wp_product_id_from_erp' ) ? (int) AUN_App_Warranty::wp_product_id_from_erp( (int) $sale['product_id'] ) : 0;
    $shop     = $shop_id ? $wpdb->get_row( $wpdb->prepare( "SELECT name, address FROM {$p}slb_distributors WHERE id = %d", $shop_id ) ) : null;
    $model    = $model_id ? (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$p}slb_products WHERE id = %d", $model_id ) ) : '';
    return slb_wr_record_shape( 'erp', $model, $shop ? (string) $shop->name : '', $shop ? (string) $shop->address : '', (string) $sale['sale_date'] );
}
/** A real Y-m-d date (not empty, not MySQL's 0000-00-00). */
function slb_wr_is_date( $d ) {
    return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d ) && '0000-00-00' !== $d;
}

/**
 * A serial added with "Paste serials" has no supply date and no model, one from a CSV
 * without a shipped_date column has no date, and the hourly ERP sync skipped serials
 * that already exist, so the gap never closed: the date picker then had no lower limit,
 * and the 180-day check and the app's own date limit had nothing to compare with.
 * Ask the ERP once and fill in ONLY what is missing; nothing we already have is
 * overwritten. Saved, so the next lookup (and the app) has it without asking again.
 * ERP down or not a dealer sale: nothing changes (the form still works, unlimited).
 *
 * @param string $serial
 * @param object $row    slb_serials row (id, product_id, shipped_date, model); updated in place.
 */
function slb_wr_fill_from_erp( $serial, $row ) {
    if ( ! class_exists( 'AUN_App_ERP' ) || ! AUN_App_ERP::configured() ) {
        return;
    }
    $sale = AUN_App_ERP::lookup_serial( $serial );
    if ( ! is_array( $sale ) || ! empty( $sale['returned'] ) || ! AUN_App_ERP::is_dealer_sale( $sale ) ) {
        return;
    }
    global $wpdb;
    $p   = $wpdb->prefix;
    $set = [];
    if ( ! slb_wr_is_date( (string) $row->shipped_date ) && slb_wr_is_date( (string) $sale['sale_date'] ) ) {
        $set['shipped_date'] = (string) $sale['sale_date'];
    }
    if ( empty( $row->product_id ) && method_exists( 'AUN_App_Warranty', 'wp_product_id_from_erp' ) ) {
        $pid = (int) AUN_App_Warranty::wp_product_id_from_erp( (int) $sale['product_id'] );
        if ( $pid ) {
            $set['product_id'] = $pid;
        }
    }
    if ( ! $set ) {
        return;
    }
    $wpdb->update( "{$p}slb_serials", $set, [ 'id' => (int) $row->id ] );
    if ( isset( $set['shipped_date'] ) ) {
        $row->shipped_date = $set['shipped_date'];
    }
    if ( isset( $set['product_id'] ) ) {
        $row->product_id = $set['product_id'];
        $row->model      = (string) $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$p}slb_products WHERE id = %d", $set['product_id'] ) );
    }
}

function slb_wr_record_shape( $source, $model, $shop, $address, $shipped ) {
    return [
        'source'      => $source,
        'model'       => $model,
        'model_known' => '' !== $model,
        'shop'        => $shop,
        // As the shop list shows it, so a customer recognises the branch.
        'shop_label'  => $shop . ( '' !== $address ? ' (' . $address . ')' : '' ),
        'shop_known'  => '' !== $shop,
        'shipped'     => $shipped,
    ];
}

/**
 * The earliest purchase date this unit can have: the day we supplied it to the dealer
 * (a shop cannot sell what it has not received). 2015-01-01 when we do not know.
 */
function slb_wr_min_date( $rec ) {
    $d = $rec ? (string) $rec['shipped'] : '';
    return ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && $d > '2015-01-01' ) ? $d : '2015-01-01';
}

/** 2026-05-01 as "1 May 2026", or "১ মে ২০২৬" on a Bangla page. */
function slb_wr_date_label( $ymd ) {
    $ts = strtotime( (string) $ymd . ' 12:00:00' );
    if ( ! $ts ) {
        return (string) $ymd;
    }
    if ( 'bn' !== slb_wr_lang() ) {
        return gmdate( 'j F Y', $ts );
    }
    $months = [ 'জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর' ];
    $bn     = function ( $n ) { return strtr( (string) $n, [ '0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯' ] ); };
    return $bn( gmdate( 'j', $ts ) ) . ' ' . $months[ (int) gmdate( 'n', $ts ) - 1 ] . ' ' . $bn( gmdate( 'Y', $ts ) );
}

/** "Not before we supplied it", in the page's language. */
function slb_wr_min_date_message( $min ) {
    return sprintf( slb_wr_t(
        'We supplied this projector to the dealer on %s, so it cannot have been sold before that. Please check the date on your invoice.',
        'আমরা প্রজেক্টরটি %s তারিখে ডিলারকে সরবরাহ করেছি, তাই এর আগে বিক্রি হওয়া সম্ভব নয়। ইনভয়েসের তারিখটি দেখুন।'
    ), slb_wr_date_label( $min ) );
}

/**
 * What the form should offer for a serial. Read-only: nothing is saved or sent.
 *
 * @return array { state, record (slb_wr_record or null), erp_down }
 *   state: invalid | dealer | not_found | in_review | registered | in_app | direct_sale | released
 *   dealer and not_found and in_review take the full form; the other four need only a
 *   name and number (slb_register() works out "yours" vs "ask the owner").
 */
function slb_wr_lookup( $serial ) {
    global $wpdb;
    $none = [ 'record' => null, 'erp_down' => false ];
    if ( ! preg_match( '/^\d{12}$/', (string) $serial ) ) {
        return [ 'state' => 'invalid' ] + $none;
    }
    $engine = class_exists( 'AUN_App_Transfers' ) && class_exists( 'AUN_App_Phone' );
    $reg    = $wpdb->get_row( $wpdb->prepare( "SELECT status, notes FROM {$wpdb->prefix}slb_registrations WHERE serial = %s", $serial ) );
    // 3.2.2: an undecided claim on what the ERP shows is a direct sale (saved while the
    // ERP was down) is settled before anything is shown -- and once rejected for that,
    // the serial reads as the direct sale it is, for the buyer and for everyone else.
    if ( $reg && in_array( $reg->status, [ 'pending', 'not_found', 'mismatch' ], true ) && slb_settle_direct_sales( $serial ) ) {
        $reg = $wpdb->get_row( $wpdb->prepare( "SELECT status, notes FROM {$wpdb->prefix}slb_registrations WHERE serial = %s", $serial ) );
    }
    if ( $engine && $reg && 'rejected' === $reg->status && false !== strpos( (string) $reg->notes, '[ERP DIRECT SALE]' ) ) {
        $reg = null;
    }

    $review = false;
    if ( $reg ) {
        if ( 'released' === $reg->status ) {
            return [ 'state' => $engine ? 'released' : 'registered' ] + $none;
        }
        if ( in_array( $reg->status, [ 'approved', 'duplicate' ], true ) ) {
            // A duplicate is staff's decision: only a name and number are asked, and
            // slb_register() answers "already checked" (never the full form for nothing).
            return [ 'state' => 'registered' ] + $none;
        }
        // pending / not_found / mismatch: being checked. rejected: the form may
        // register it again (someone else's turned-down claim), slb_register() decides.
        $review = in_array( $reg->status, [ 'pending', 'not_found', 'mismatch' ], true );
    } elseif ( $engine ) {
        $o = AUN_App_Transfers::owner_of( $serial );
        if ( 'released_direct' === $o['kind'] ) {
            return [ 'state' => 'released' ] + $none;
        }
        if ( 'direct' === $o['kind'] ) {
            return [ 'state' => 'in_app' ] + $none;
        }
        $to = AUN_App_Transfers::transferable_owner( $serial );
        if ( ! is_wp_error( $to ) && 'erp_direct' === ( $to['kind'] ?? '' ) ) {
            return [ 'state' => 'direct_sale' ] + $none;
        }
    }

    $rec  = slb_wr_record( $serial );
    $down = is_wp_error( $rec );
    $rec  = $down ? null : $rec;
    return [
        'state'    => $review ? 'in_review' : ( $rec ? 'dealer' : 'not_found' ),
        'record'   => $rec,
        'erp_down' => $down,
    ];
}

/* --- Confirming the mobile number: one SMS code (3.0.2) ----------------------------
   The website (and the spare-parts form) used to take any number typed in. One
   wrong digit made a stranger the owner: every warranty SMS went to them, the
   customer's own number found nothing in the app or the parts form, and moving
   the projector back needed the stranger's consent. Now the number must receive
   a code first -- a wrong number simply never gets it, so nothing is saved.
   The codes are the AUN Care app's own (AUN_App_OTP, purpose 'register'): the
   same limits, wait-before-resend and expiry as the app login, but a code for
   one job can never be used for another. Without the app's plugin the forms
   work as before.
   ------------------------------------------------------------------------------ */

function slb_phone_otp_available() {
    return class_exists( 'AUN_App_OTP' ) && class_exists( 'AUN_App_Phone' );
}

/**
 * Prove the visitor holds this mobile number. Without a code: send one. With a code:
 * check it, and hand back a token that stands for "this number, confirmed" for 30
 * minutes (a second projector in the same visit is not asked again).
 *
 * @return array { ok:bool, code: verified|off|otp_sent|otp_wrong|otp_expired|otp_locked|otp_limit|otp_failed|otp_phone,
 *                 vtoken?:string, resend_wait?:int, length?:int, dev_otp?:string (test sites only) }
 */
function slb_phone_gate( $phone, $otp = '' ) {
    if ( ! slb_phone_otp_available() ) {
        return [ 'ok' => true, 'code' => 'off', 'vtoken' => '' ];
    }
    $canon = AUN_App_Phone::normalize( (string) $phone );
    if ( ! $canon ) {
        return [ 'ok' => false, 'code' => 'otp_phone' ];
    }
    $otp = preg_replace( '/\D+/', '', slb_wr_digits( (string) $otp ) );
    if ( '' !== $otp ) {
        $v = AUN_App_OTP::verify( $canon, $otp, 'regweb' );
        if ( ! empty( $v['ok'] ) ) {
            $token = wp_generate_password( 32, false, false );
            set_transient( 'slb_pv_' . md5( $token ), $canon, 30 * MINUTE_IN_SECONDS );
            return [ 'ok' => true, 'code' => 'verified', 'vtoken' => $token ];
        }
        $map = [ 'mismatch' => 'otp_wrong', 'expired' => 'otp_expired', 'no_otp' => 'otp_expired', 'locked' => 'otp_locked' ];
        return [ 'ok' => false, 'code' => $map[ $v['code'] ] ?? 'otp_wrong' ];
    }
    $cfg = function_exists( 'aun_app_api_otp_settings' ) ? aun_app_api_otp_settings() : [ 'resend_wait' => 30, 'otp_length' => 6 ];
    $r   = slb_phone_otp_request( $canon );
    // "Wait before asking again" means a code is already on its way: still show the box.
    if ( ! empty( $r['ok'] ) || 'resend_wait' === ( $r['code'] ?? '' ) ) {
        // Always 4 digits here (3.0.5), like the repair and spare-parts tracking pages.
        $out = [ 'ok' => false, 'code' => 'otp_sent', 'resend_wait' => (int) ( $r['resend_wait'] ?? $cfg['resend_wait'] ), 'length' => ! empty( $r['dev_otp'] ) ? strlen( (string) $r['dev_otp'] ) : 4 ];
        if ( ! empty( $r['dev_otp'] ) ) {
            $out['dev_otp'] = (string) $r['dev_otp']; // AUN_APP_DEV_OTP test sites only
        }
        return $out;
    }
    return [ 'ok' => false, 'code' => 'rate_limited' === ( $r['code'] ?? '' ) ? 'otp_limit' : 'otp_failed' ];
}

/** The code SMS wording: Settings > "Code SMS text", else the built-in one. */
function slb_phone_otp_sms() {
    $opts = get_option( 'slb_warranty_opts', [] );
    $text = is_array( $opts ) ? trim( (string) ( $opts['otp_sms'] ?? '' ) ) : '';
    return false !== strpos( $text, '[otp]' ) ? $text : '[otp] is your AUN code to register your projector. Valid [min] min. Do not share it.';
}

/**
 * Ask the app plugin for a code with OUR wording (3.0.5). Until now the text was fixed
 * inside the app plugin and the length followed the site's login setting. Now: the text
 * from Settings, always 4 digits, and a last line in the format phone browsers look for
 * ("@site #code"), so Chrome on Android and Safari on iPhone can fill the code in.
 * Its own purpose ('regweb'): a code sent for this job is accepted for nothing else.
 */
function slb_phone_otp_request( $canon ) {
    $tpl = function ( $v ) {
        $v = is_array( $v ) ? $v : [];
        $v['sms_template'] = slb_phone_otp_sms() . "\n\n@" . (string) wp_parse_url( home_url(), PHP_URL_HOST ) . ' #[otp]';
        $v['otp_length']   = 4;
        return $v;
    };
    $opt = defined( 'AUN_APP_OTP_OPTION' ) ? AUN_APP_OTP_OPTION : '';
    if ( '' !== $opt ) { add_filter( 'option_' . $opt, $tpl, 99 ); add_filter( 'default_option_' . $opt, $tpl, 99 ); }
    $r = AUN_App_OTP::request( $canon, '', 'regweb' );
    if ( '' !== $opt ) { remove_filter( 'option_' . $opt, $tpl, 99 ); remove_filter( 'default_option_' . $opt, $tpl, 99 ); }
    return is_array( $r ) ? $r : [ 'ok' => false, 'code' => 'failed' ];
}

/** Whether $vtoken is a live "confirmed" token for this number (always true without the app's plugin). */
function slb_phone_verified( $phone, $vtoken ) {
    if ( ! slb_phone_otp_available() ) {
        return true;
    }
    $canon = AUN_App_Phone::normalize( (string) $phone );
    $token = (string) $vtoken;
    return $canon && '' !== $token && get_transient( 'slb_pv_' . md5( $token ) ) === $canon;
}

/** What to tell the customer for a gate answer, in the page's language. */
function slb_phone_gate_message( $code ) {
    $m = [
        'otp_sent'    => [ 'We sent a code by SMS. Enter it to confirm your number.', 'SMS-এ একটি কোড পাঠিয়েছি। নম্বর নিশ্চিত করতে কোডটি লিখুন।' ],
        'otp_wrong'   => [ 'That code is not right. Please check the SMS and try again.', 'কোডটি সঠিক নয়। SMS দেখে আবার লিখুন।' ],
        'otp_expired' => [ 'That code has expired. Tap “Send a new code”.', 'কোডের মেয়াদ শেষ। “নতুন কোড পাঠান” চাপুন।' ],
        'otp_locked'  => [ 'Too many wrong tries. Tap “Send a new code” for a new one.', 'অনেকবার ভুল হয়েছে। “নতুন কোড পাঠান” চেপে নতুন কোড নিন।' ],
        'otp_limit'   => [ 'Too many codes for this number today. Please try again tomorrow, or contact AUN support.', 'আজ এই নম্বরে অনেক কোড পাঠানো হয়েছে। আগামীকাল চেষ্টা করুন, অথবা AUN সাপোর্টে যোগাযোগ করুন।' ],
        'otp_failed'  => [ 'We could not send the SMS just now. Please try again in a minute.', 'এই মুহূর্তে SMS পাঠানো যায়নি। এক মিনিট পর আবার চেষ্টা করুন।' ],
        'otp_phone'   => [ 'Please enter a valid mobile number, e.g. 01712345678.', 'সঠিক মোবাইল নম্বর লিখুন, যেমন 01712345678।' ],
        'otp_needed'  => [ 'Please confirm your mobile number with the SMS code first.', 'আগে SMS-এর কোড দিয়ে মোবাইল নম্বরটি নিশ্চিত করুন।' ],
    ];
    $pair = $m[ $code ] ?? $m['otp_failed'];
    return slb_wr_t( $pair[0], $pair[1] );
}

/** The form's "confirm this number" endpoint: send a code, or check one. */
function slb_wr_ajax_phone() {
    slb_wr_guard( 'phone', 20 );
    $phone = slb_wr_phone( wp_unslash( $_POST['phone'] ?? '' ) );
    if ( '' === $phone ) {
        slb_wr_fail( slb_phone_gate_message( 'otp_phone' ), [ 'code' => 'fields', 'fields' => [ 'phone' => slb_phone_gate_message( 'otp_phone' ) ] ] );
    }
    $g = slb_phone_gate( $phone, wp_unslash( $_POST['otp'] ?? '' ) );
    if ( ! empty( $g['ok'] ) ) {
        wp_send_json_success( [ 'vtoken' => (string) $g['vtoken'] ] );
    }
    slb_wr_fail( slb_phone_gate_message( $g['code'] ), $g + [ 'phone' => $phone ] );
}

/* --- Endpoints --- */

foreach ( [ 'slb_wr_nonce' => 'slb_wr_ajax_nonce', 'slb_wr_lookup' => 'slb_wr_ajax_lookup', 'slb_wr_submit' => 'slb_wr_ajax_submit', 'slb_wr_phone' => 'slb_wr_ajax_phone' ] as $slb_wr_action => $slb_wr_cb ) {
    add_action( 'wp_ajax_' . $slb_wr_action, $slb_wr_cb );
    add_action( 'wp_ajax_nopriv_' . $slb_wr_action, $slb_wr_cb );
}
unset( $slb_wr_action, $slb_wr_cb );

/**
 * A fresh nonce. The page is served from WP Rocket's cache for far longer than a
 * nonce lives, so the form never prints one: it asks here first. Unguarded on
 * purpose (needing a nonce to get a nonce defeats it); the real actions stay
 * rate-limited.
 */
function slb_wr_ajax_nonce() {
    nocache_headers();
    wp_send_json_success( [ 'nonce' => wp_create_nonce( 'slb_wr' ) ] );
}

function slb_wr_fail( $message, $extra = [], $status = 200 ) {
    wp_send_json_error( array_merge( [ 'message' => $message ], $extra ), $status );
}

function slb_wr_guard( $action, $max ) {
    if ( ! check_ajax_referer( 'slb_wr', 'nonce', false ) ) {
        slb_wr_fail( slb_wr_t( 'Your session expired — please refresh the page.', 'আপনার সেশন শেষ হয়ে গেছে — পেজটি রিফ্রেশ করুন।' ), [ 'code' => 'bad_nonce' ], 403 );
    }
    // Per visitor and per 10 minutes. The Cloudflare-aware IP when the spare-parts
    // plugin provides it: behind Cloudflare REMOTE_ADDR is the same few edge
    // addresses for everyone, and one shared count would lock the whole country out.
    $ip  = function_exists( 'aun_sp_client_ip' ) ? aun_sp_client_ip() : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
    $key = 'slb_wr_rl_' . $action . '_' . md5( $ip . '|' . floor( time() / 600 ) );
    $n   = (int) get_transient( $key );
    if ( $n >= $max ) {
        slb_wr_fail( slb_wr_t( 'Too many tries. Please wait a few minutes and try again.', 'অনেকবার চেষ্টা হয়েছে। কয়েক মিনিট পর আবার চেষ্টা করুন।' ), [ 'code' => 'rate' ], 429 );
    }
    set_transient( $key, $n + 1, 660 );
    // And per day: every lookup names a serial's model, shop and supply date, so an
    // unbounded run of them would map the whole dealer network; every submit can
    // text a projector's owner (a transfer request).
    $day_max = [ 'lookup' => 150, 'submit' => 30, 'phone' => 60 ];
    if ( isset( $day_max[ $action ] ) ) {
        $dkey = 'slb_wr_rld_' . $action . '_' . md5( $ip . '|' . current_time( 'Ymd' ) );
        $dn   = (int) get_transient( $dkey );
        if ( $dn >= $day_max[ $action ] ) {
            slb_wr_fail( slb_wr_t( 'Too many tries today. Please try again tomorrow, or contact AUN support.', 'আজ অনেকবার চেষ্টা হয়েছে। আগামীকাল আবার চেষ্টা করুন, অথবা AUN সাপোর্টে যোগাযোগ করুন।' ), [ 'code' => 'rate' ], 429 );
        }
        set_transient( $dkey, $dn + 1, DAY_IN_SECONDS );
    }
}

function slb_wr_lookup_ajax_message() {
    return slb_wr_t( 'Please enter the 12-digit serial number from the box.', 'বক্সের ১২ সংখ্যার সিরিয়াল নম্বরটি লিখুন।' );
}

function slb_wr_ajax_lookup() {
    slb_wr_guard( 'lookup', 40 );
    $serial = slb_wr_serial( wp_unslash( $_POST['serial'] ?? '' ) );
    $look   = slb_wr_lookup( $serial );
    if ( 'invalid' === $look['state'] ) {
        slb_wr_fail( slb_wr_lookup_ajax_message(), [ 'code' => 'serial' ] );
    }
    $r = $look['record'];
    // Only what the form shows. The dealer's date and invoice stay here.
    wp_send_json_success( [
        'serial'      => $serial,
        'state'       => $look['state'],
        'erp_down'    => $look['erp_down'],
        'model'       => $r && $r['model_known'] ? $r['model'] : '',
        'shop'        => $r && $r['shop_known'] ? $r['shop_label'] : '',
        // The date picker's range. Sent here, not printed in the page: a cached page
        // would carry yesterday's "today" and refuse a projector bought this morning.
        'min_date'    => slb_wr_min_date( $r ),
        'min_message' => $r && '2015-01-01' !== slb_wr_min_date( $r ) ? slb_wr_min_date_message( slb_wr_min_date( $r ) ) : '',
        'today'       => current_time( 'Y-m-d' ),
    ] );
}

/** Store the invoice where the app and the old form keep theirs. */
function slb_wr_store_invoice( $file ) {
    if ( empty( $file['name'] ) ) {
        return new WP_Error( 'missing', '' );
    }
    if ( UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || empty( $file['tmp_name'] ) ) {
        return new WP_Error( 'failed', '' );
    }
    if ( (int) $file['size'] > 10 * MB_IN_BYTES ) {
        return new WP_Error( 'large', '' );
    }
    $mimes = [ 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf' ];
    $check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $mimes );
    if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
        return new WP_Error( 'type', '' );
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    // A name nobody can guess: an invoice carries the customer's name, number and
    // address, and a phone camera's name (IMG_20261104_153012.jpg) is a timestamp.
    $file['name'] = 'invoice-' . wp_generate_password( 20, false, false ) . '.' . $check['ext'];
    $sub = function ( $d ) {
        $s           = '/warranty-invoices/' . date( 'Y/m' );
        $d['path']   = $d['basedir'] . $s;
        $d['url']    = $d['baseurl'] . $s;
        $d['subdir'] = $s;
        return $d;
    };
    add_filter( 'upload_dir', $sub );
    $r = wp_handle_sideload( $file, [ 'test_form' => false, 'mimes' => $mimes ] );
    remove_filter( 'upload_dir', $sub );
    return isset( $r['error'] ) || empty( $r['url'] ) ? new WP_Error( 'failed', (string) ( $r['error'] ?? '' ) ) : $r['url'];
}

function slb_wr_ajax_submit() {
    slb_wr_guard( 'submit', 12 );

    // A second tap on the button (or a retry after a slow reply): answer what the
    // first one did, instead of submitting again and texting the customer twice.
    // Keyed on what was SENT, before anything is decided -- the first tap may
    // already have changed the serial (approved it), which changes every decision.
    $sent = [];
    foreach ( [ 'serial', 'name', 'phone', 'email', 'model', 'shop', 'pdate', 'invoice' ] as $k ) {
        $sent[] = trim( (string) wp_unslash( $_POST[ $k ] ?? '' ) );
    }
    $sent[]   = (int) ( $_FILES['invoice_file']['size'] ?? 0 );
    $sent[]   = slb_wr_lang();
    $done_key = 'slb_wr_done_' . md5( wp_json_encode( $sent ) );
    $done     = get_transient( $done_key );
    if ( is_array( $done ) ) {
        wp_send_json_success( $done );
    }

    // The server's own answer for this serial -- never the browser's.
    $serial = slb_wr_serial( wp_unslash( $_POST['serial'] ?? '' ) );
    $look   = slb_wr_lookup( $serial );
    if ( 'invalid' === $look['state'] ) {
        slb_wr_fail( slb_wr_lookup_ajax_message(), [ 'code' => 'serial' ] );
    }
    $full = in_array( $look['state'], [ 'dealer', 'not_found', 'in_review' ], true );
    $rec  = $look['record'];

    $err   = [];
    $name  = trim( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ) );
    $name  = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 80 ) : substr( $name, 0, 80 );
    $phone = slb_wr_phone( wp_unslash( $_POST['phone'] ?? '' ) );
    $raw_e = trim( (string) wp_unslash( $_POST['email'] ?? '' ) );
    $email = '' === $raw_e ? '' : sanitize_email( $raw_e );
    if ( '' === $name ) {
        $err['name'] = slb_wr_t( 'Please enter your name.', 'আপনার নাম লিখুন।' );
    }
    if ( '' === $phone ) {
        $err['phone'] = slb_wr_t( 'Please enter a valid mobile number, e.g. 01712345678.', 'সঠিক মোবাইল নম্বর লিখুন, যেমন 01712345678।' );
    }
    if ( '' !== $raw_e && ! is_email( $email ) ) {
        $err['email'] = slb_wr_t( 'Please check the email address, or leave it empty.', 'ইমেইল ঠিকানাটি দেখুন, অথবা খালি রাখুন।' );
    }

    $model = $shop = $invoice = '';
    $pdate = null;
    if ( $full ) {
        // The model from our records whenever they know, otherwise one of the list's own
        // entries. The shop (3.2.0) only ever from our records: never asked, and anything
        // a stale cached page still posts is ignored -- staff read it from the invoice.
        $model = $rec && $rec['model_known'] ? $rec['model'] : sanitize_text_field( wp_unslash( $_POST['model'] ?? '' ) );
        $shop  = $rec && $rec['shop_known'] ? $rec['shop'] : '';
        if ( ! slb_is_known_product( $model ) ) {
            $err['model'] = slb_wr_t( 'Please choose your projector model.', 'আপনার প্রজেক্টরের মডেল বেছে নিন।' );
        }
        // Between the day we supplied the dealer and today -- both ends are facts,
        // so a date outside them is a mistake to fix here, not a case for staff.
        $d   = sanitize_text_field( wp_unslash( $_POST['pdate'] ?? '' ) );
        $min = slb_wr_min_date( $rec );
        if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || $d > current_time( 'Y-m-d' ) ) {
            $err['pdate'] = slb_wr_t( 'Please enter the purchase date on your invoice (not a future date).', 'ইনভয়েসে লেখা কেনার তারিখ দিন (ভবিষ্যতের তারিখ নয়)।' );
        } elseif ( $d < $min ) {
            $err['pdate'] = '2015-01-01' === $min
                ? slb_wr_t( 'Please enter the purchase date on your invoice.', 'ইনভয়েসে লেখা কেনার তারিখ দিন।' )
                : slb_wr_min_date_message( $min );
        } else {
            $pdate = $d;
        }
        $invoice = trim( sanitize_text_field( wp_unslash( $_POST['invoice'] ?? '' ) ) );
        $invoice = substr( $invoice, 0, 60 );
        if ( '' === $invoice ) {
            $err['invoice'] = slb_wr_t( 'Please enter the invoice or memo number.', 'ইনভয়েস বা মেমো নম্বর লিখুন।' );
        }
        if ( empty( $_FILES['invoice_file']['name'] ) ) {
            $err['invoice_file'] = slb_wr_t( 'Please add a photo of the invoice.', 'ইনভয়েসের একটি ছবি দিন।' );
        }
    }
    if ( $err ) {
        slb_wr_fail( slb_wr_t( 'Please check the highlighted fields.', 'চিহ্নিত ঘরগুলো দেখুন।' ), [ 'code' => 'fields', 'fields' => $err ] );
    }
    // Only a number the visitor has just proved they hold (slb_phone_gate). The form
    // asks for the code after every other field is checked.
    if ( ! slb_phone_verified( $phone, sanitize_text_field( wp_unslash( $_POST['vtoken'] ?? '' ) ) ) ) {
        slb_wr_fail( slb_phone_gate_message( 'otp_needed' ), [ 'code' => 'otp_needed' ] );
    }

    // The invoice is stored only now that everything else is valid.
    $url = '';
    if ( $full ) {
        $url = slb_wr_store_invoice( $_FILES['invoice_file'] );
        if ( is_wp_error( $url ) ) {
            $why = [
                'large' => slb_wr_t( 'That file is too large (max 10 MB).', 'ফাইলটি অনেক বড় (সর্বোচ্চ ১০ MB)।' ),
                'type'  => slb_wr_t( 'Please use a JPG, PNG or WebP photo, or a PDF.', 'JPG, PNG বা WebP ছবি, অথবা PDF দিন।' ),
            ];
            $msg = $why[ $url->get_error_code() ] ?? slb_wr_t( 'The photo did not upload. Please try again.', 'ছবি আপলোড হয়নি। আবার চেষ্টা করুন।' );
            slb_wr_fail( $msg, [ 'code' => 'fields', 'fields' => [ 'invoice_file' => $msg ] ] );
        }
    }

    $from_records = $rec && $rec['model_known'];
    $res = slb_register( [
        'serial'       => $serial,
        'name'         => $name,
        'phone'        => $phone,
        'email'        => $email,
        'model'        => $model,
        'dealer_name'  => $shop,
        'invoice'      => $invoice,
        'pdate'        => $pdate,
        'invoice_file' => $url,
        'source_note'  => 'Website form' . ( $full
            ? ( $from_records ? ' · model from our records' : ' · ' . ( $rec ? 'model not in our records' : 'serial not in our records' ) . ', customer chose the model' )
              . ( $rec && $rec['shop_known'] ? ' · shop from our records' : ' · shop not in our records (read it from the invoice)' )
            : '' ) . ( slb_phone_otp_available() ? ' · number confirmed by SMS code' : '' ),
    ] );

    // Nothing was saved (a transfer request, "already yours"…): the invoice is not needed.
    if ( 'saved' !== $res['code'] && '' !== $url ) {
        slb_delete_uploaded_file( $url );
    }

    $reply = [
        'code'    => $res['code'],
        'status'  => $res['status'],
        'end'     => $res['end'],
        'message' => 'bn' === slb_wr_lang() ? $res['bn'] : $res['en'],
    ];
    if ( 'failed' !== $res['code'] ) {
        set_transient( $done_key, $reply, 120 );
    }
    wp_send_json_success( $reply );
}

/* --- The form --- */

add_shortcode( 'aun_warranty_form', 'slb_wr_render' );
add_shortcode( 'slb_warranty_form', 'slb_wr_render' );

/** The support page for "something here isn't right". */
function slb_wr_support_url() {
    $opts = get_option( 'slb_warranty_opts', [] );
    return ! empty( $opts['support_url'] ) ? $opts['support_url'] : home_url( '/contact-us/' );
}

function slb_wr_render( $atts = [] ) {
    global $wpdb;
    $GLOBALS['slb_wr_used'] = true;
    $p      = $wpdb->prefix;
    $models = (array) $wpdb->get_col( "SELECT name FROM {$p}slb_products ORDER BY name ASC" );
    $lang   = slb_wr_lang();
    $uid    = wp_unique_id( 'slb-wr-' );
    $t      = 'slb_wr_t';

    $msgs = [
        'checking'   => $t( 'Checking…', 'যাচাই হচ্ছে…' ),
        'sending'    => $t( 'Sending…', 'পাঠানো হচ্ছে…' ),
        'otp_sending' => $t( 'Sending the code…', 'কোড পাঠানো হচ্ছে…' ),
        'otp_enter'  => $t( 'Please enter the code from the SMS.', 'SMS-এর কোডটি লিখুন।' ),
        'otp_wait'   => $t( 'Send a new code in {s} s', '{s} সেকেন্ড পর নতুন কোড পাঠানো যাবে' ),
        'otp_resend' => $t( 'Send a new code', 'নতুন কোড পাঠান' ),
        'serial'     => slb_wr_lookup_ajax_message(),
        'net'        => $t( 'Network error — please try again.', 'নেটওয়ার্ক সমস্যা — আবার চেষ্টা করুন।' ),
        'fields'     => $t( 'Please check the highlighted fields.', 'চিহ্নিত ঘরগুলো দেখুন।' ),
        'name'       => $t( 'Please enter your name.', 'আপনার নাম লিখুন।' ),
        'phone'      => $t( 'Please enter a valid mobile number, e.g. 01712345678.', 'সঠিক মোবাইল নম্বর লিখুন, যেমন 01712345678।' ),
        'email'      => $t( 'Please check the email address, or leave it empty.', 'ইমেইল ঠিকানাটি দেখুন, অথবা খালি রাখুন।' ),
        'model'      => $t( 'Please choose your projector model.', 'আপনার প্রজেক্টরের মডেল বেছে নিন।' ),
        // 3.2.0: the shop is never asked. A dealer unit whose dealer our records do not
        // name yet says so, instead of leaving the line out.
        'shop_unknown' => $t( 'We’ll confirm it from your invoice', 'আপনার ইনভয়েস দেখে আমরা মিলিয়ে নেব' ),
        'pdate'      => $t( 'Please enter the purchase date on your invoice (not a future date).', 'ইনভয়েসে লেখা কেনার তারিখ দিন (ভবিষ্যতের তারিখ নয়)।' ),
        'invoice'    => $t( 'Please enter the invoice or memo number.', 'ইনভয়েস বা মেমো নম্বর লিখুন।' ),
        'file'       => $t( 'Please add a photo of the invoice.', 'ইনভয়েসের একটি ছবি দিন।' ),
        'large'      => $t( 'That file is too large (max 10 MB).', 'ফাইলটি অনেক বড় (সর্বোচ্চ ১০ MB)।' ),
        'photo'      => $t( 'Your photo', 'আপনার ছবি' ),
    ];
    ob_start();
    if ( empty( $GLOBALS['slb_wr_css_done'] ) ) {
        echo slb_wr_css();
    }
    ?>
    <div class="slb-wr" data-no-translation data-lang="<?php echo esc_attr( $lang ); ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-i18n="<?php echo esc_attr( wp_json_encode( $msgs ) ); ?>">
      <form class="slb-wr-form" novalidate>

        <div class="slb-wr-s1">
          <label class="slb-wr-field" for="<?php echo esc_attr( $uid ); ?>-serial">
            <span class="slb-wr-lbl"><?php echo $t( 'Serial number', 'সিরিয়াল নম্বর' ); ?></span>
          </label>
          <div class="slb-wr-row">
            <input id="<?php echo esc_attr( $uid ); ?>-serial" class="slb-wr-in" type="text" name="serial" inputmode="numeric" autocomplete="off" maxlength="20" placeholder="<?php echo esc_attr( $t( '12 digits, e.g. 523986765361', '১২ সংখ্যা, যেমন 523986765361' ) ); ?>">
            <button type="button" class="slb-wr-btn slb-wr-check"><?php echo $t( 'Continue', 'এগিয়ে যান' ); ?></button>
          </div>
          <p class="slb-wr-hint"><?php echo $t( 'The 12 digits under the barcode on the box sticker. We fill in your model and shop from our records.', 'বক্সের স্টিকারে বারকোডের নিচের ১২ সংখ্যা। মডেল ও দোকান আমরা আমাদের রেকর্ড থেকে বসিয়ে দেব।' ); ?></p>
          <button type="button" class="slb-wr-link slb-wr-where" aria-expanded="false"><?php echo $t( 'Where do I find the serial number?', 'সিরিয়াল নম্বর কোথায় পাব?' ); ?></button>
          <?php echo slb_wr_serial_help(); ?>
          <p class="slb-wr-msg slb-wr-s1-msg" role="status" aria-live="polite"></p>
        </div>

        <div class="slb-wr-s2" hidden>
          <?php /* Every answer can be wrong because of one mistyped digit: the way back is
                   always on screen (the summary card carries its own when it shows). */ ?>
          <div class="slb-wr-s2-top">
            <span><?php echo $t( 'Serial number', 'সিরিয়াল নম্বর' ); ?>: <strong data-f="serial-top"></strong></span>
            <button type="button" class="slb-wr-link slb-wr-back"><?php echo $t( 'Change', 'পরিবর্তন' ); ?></button>
          </div>
          <div class="slb-wr-card slb-wr-summary" hidden>
            <div class="slb-wr-card-h"><?php echo $t( 'Your projector', 'আপনার প্রজেক্টর' ); ?></div>
            <dl class="slb-wr-kv">
              <div><dt><?php echo $t( 'Serial number', 'সিরিয়াল নম্বর' ); ?></dt><dd data-f="serial"></dd></div>
              <div class="slb-wr-kv-model"><dt><?php echo $t( 'Model', 'মডেল' ); ?></dt><dd data-f="model"></dd></div>
              <div class="slb-wr-kv-shop"><dt><?php echo $t( 'Supplied through', 'সরবরাহকারী ডিলার' ); ?></dt><dd data-f="shop"></dd></div>
            </dl>
            <div class="slb-wr-card-links">
              <button type="button" class="slb-wr-link slb-wr-back"><?php echo $t( 'Not your model or shop? Check the serial number', 'মডেল বা দোকান মিলছে না? সিরিয়াল নম্বরটি আবার দেখুন' ); ?></button>
              <a class="slb-wr-link slb-wr-support" href="<?php echo esc_url( slb_wr_support_url() ); ?>"><?php echo $t( 'Something here isn’t right? Contact support', 'কিছু ভুল মনে হচ্ছে? সাপোর্টে যোগাযোগ করুন' ); ?></a>
            </div>
          </div>

          <?php
          $notes = [
              'not_found'   => [ $t( 'We couldn’t find this serial number in our records.', 'এই সিরিয়াল নম্বরটি আমাদের রেকর্ডে পাওয়া যায়নি।' ),
                                 $t( 'Check the 12 digits on the box sticker. If the number is right, you can still register: we will check it and confirm by SMS.', 'বক্সের স্টিকারের ১২ সংখ্যা মিলিয়ে দেখুন। নম্বর ঠিক থাকলে তবুও রেজিস্টার করতে পারেন: আমরা যাচাই করে SMS-এ জানাব।' ) ],
              'erp_down'    => [ $t( 'We couldn’t check our records just now.', 'এই মুহূর্তে আমাদের রেকর্ড দেখা যাচ্ছে না।' ),
                                 $t( 'You can still register: we will check it and confirm by SMS.', 'তবুও রেজিস্টার করতে পারেন: আমরা যাচাই করে SMS-এ জানাব।' ) ],
              'in_review'   => [ $t( 'We already have a registration for this serial and are checking it.', 'এই সিরিয়ালের একটি রেজিস্ট্রেশন আমরা পেয়েছি এবং যাচাই করছি।' ),
                                 $t( 'If you sent it, you will get an SMS. To correct it, send it again below with the same mobile number.', 'আপনি পাঠিয়ে থাকলে SMS পাবেন। সংশোধন করতে নিচে একই মোবাইল নম্বর দিয়ে আবার পাঠান।' ) ],
              'registered'  => [ $t( 'This projector is already registered.', 'প্রজেক্টরটি আগে থেকেই রেজিস্টার করা আছে।' ),
                                 $t( 'Enter your name and mobile number. If it is registered to you, we will show your warranty; if you bought it from the owner, we will ask them to transfer it to you.', 'আপনার নাম ও মোবাইল নম্বর দিন। আপনার নামে থাকলে ওয়ারেন্টি দেখাব; মালিকের কাছ থেকে কিনে থাকলে তাঁকে আপনার নামে হস্তান্তরের অনুরোধ পাঠাব।' ) ],
              'in_app'      => [ $t( 'This projector is registered in the AUN Care app.', 'প্রজেক্টরটি AUN Care অ্যাপে রেজিস্টার করা আছে।' ),
                                 $t( 'Enter your name and mobile number. If it is yours, we will tell you; if you bought it from the owner, we will ask them to transfer it to you.', 'আপনার নাম ও মোবাইল নম্বর দিন। আপনার হলে জানিয়ে দেব; মালিকের কাছ থেকে কিনে থাকলে তাঁকে আপনার নামে হস্তান্তরের অনুরোধ পাঠাব।' ) ],
              'direct_sale' => [ $t( 'This projector was bought directly from AUN, so it needs no registration — its warranty is already active.', 'প্রজেক্টরটি সরাসরি AUN থেকে কেনা, তাই রেজিস্ট্রেশন লাগবে না — ওয়ারেন্টি আগে থেকেই চালু।' ),
                                 $t( 'Enter your name and mobile number. If you bought it, we will show your warranty; if you got it from the buyer, we will ask them to transfer it to you.', 'আপনার নাম ও মোবাইল নম্বর দিন। আপনি কিনে থাকলে ওয়ারেন্টি দেখাব; ক্রেতার কাছ থেকে পেয়ে থাকলে তাঁকে আপনার নামে হস্তান্তরের অনুরোধ পাঠাব।' ) ],
              'released'    => [ $t( 'Its previous owner has released this projector.', 'আগের মালিক প্রজেক্টরটি ছেড়ে দিয়েছেন।' ),
                                 $t( 'Register it to you, and the rest of the original warranty continues.', 'আপনার নামে রেজিস্টার করুন, মূল ওয়ারেন্টির বাকি মেয়াদ চলবে।' ) ],
          ];
          foreach ( $notes as $k => $n ) : ?>
            <div class="slb-wr-note slb-wr-note-<?php echo esc_attr( $k ); ?>" data-note="<?php echo esc_attr( $k ); ?>" hidden>
              <strong><?php echo esc_html( $n[0] ); ?></strong>
              <p><?php echo esc_html( $n[1] ); ?></p>
              <?php if ( 'not_found' === $k ) : ?>
                <div class="slb-wr-note-acts">
                  <button type="button" class="slb-wr-btn slb-wr-btn-ghost slb-wr-back"><?php echo $t( 'Check the number again', 'নম্বরটি আবার দেখুন' ); ?></button>
                  <button type="button" class="slb-wr-btn slb-wr-anyway"><?php echo $t( 'Register anyway', 'তবুও রেজিস্টার করুন' ); ?></button>
                </div>
              <?php elseif ( 'erp_down' === $k ) : ?>
                <div class="slb-wr-note-acts"><button type="button" class="slb-wr-btn slb-wr-anyway"><?php echo $t( 'Register anyway', 'তবুও রেজিস্টার করুন' ); ?></button></div>
              <?php elseif ( 'in_review' === $k ) : ?>
                <div class="slb-wr-note-acts"><button type="button" class="slb-wr-btn slb-wr-btn-ghost slb-wr-anyway"><?php echo $t( 'Correct my registration', 'আমার রেজিস্ট্রেশন সংশোধন করুন' ); ?></button></div>
                <?php /* Someone else's registration: filling in the whole form would only end in
                         "being verified". The way out is a person. */ ?>
                <p><a class="slb-wr-link" href="<?php echo esc_url( slb_wr_support_url() ); ?>"><?php echo $t( 'Didn’t send it? Contact AUN support', 'আপনি পাঠাননি? AUN সাপোর্টে যোগাযোগ করুন' ); ?></a></p>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>

          <div class="slb-wr-details" hidden>
            <div class="slb-wr-sec-h"><?php echo $t( 'What we need from you', 'আপনার কাছ থেকে যা লাগবে' ); ?></div>

            <?php echo slb_wr_field( $uid, 'name', $t( 'Full name', 'পুরো নাম' ), '<input class="slb-wr-in" type="text" name="name" autocomplete="name" maxlength="80">' ); ?>
            <?php echo slb_wr_field( $uid, 'phone', $t( 'Mobile number', 'মোবাইল নম্বর' ), '<input class="slb-wr-in" type="tel" name="phone" inputmode="tel" autocomplete="tel" maxlength="17" placeholder="01712345678">', $t( 'Your warranty SMS comes to this number.', 'ওয়ারেন্টির SMS এই নম্বরে আসবে।' ) ); ?>
            <?php echo slb_wr_field( $uid, 'email', $t( 'Email (optional)', 'ইমেইল (ঐচ্ছিক)' ), '<input class="slb-wr-in" type="email" name="email" autocomplete="email" maxlength="120">' ); ?>

            <div class="slb-wr-full">
              <?php
              $model_sel = '<select class="slb-wr-in" name="model"><option value="">' . esc_html( $t( 'Choose your model', 'আপনার মডেল বেছে নিন' ) ) . '</option>';
              foreach ( $models as $m ) {
                  $model_sel .= '<option value="' . esc_attr( $m ) . '">' . esc_html( $m ) . '</option>';
              }
              $model_sel .= '</select>';
              echo slb_wr_field( $uid, 'model', $t( 'Projector model', 'প্রজেক্টরের মডেল' ), $model_sel, '', 'slb-wr-pick-model' );
              echo slb_wr_field( $uid, 'pdate', $t( 'Purchase date', 'কেনার তারিখ' ), '<input class="slb-wr-in" type="date" name="pdate" min="2015-01-01" max="' . esc_attr( current_time( 'Y-m-d' ) ) . '">', $t( 'The date on your invoice.', 'ইনভয়েসে লেখা তারিখ।' ) );
              echo slb_wr_field( $uid, 'invoice', $t( 'Invoice or memo number', 'ইনভয়েস বা মেমো নম্বর' ), '<input class="slb-wr-in" type="text" name="invoice" autocomplete="off" maxlength="60">' );
              echo slb_wr_field( $uid, 'invoice_file', $t( 'Photo of the invoice', 'ইনভয়েসের ছবি' ), '<div class="slb-wr-file"><input type="file" name="invoice_file" accept="image/*,application/pdf"><div class="slb-wr-preview" hidden></div></div>', $t( 'A clear photo of the invoice or memo with the shop’s name on it, or a PDF.', 'দোকানের নামসহ ইনভয়েস বা মেমোর পরিষ্কার ছবি, অথবা PDF।' ) );
              ?>
            </div>

            <button type="submit" class="slb-wr-btn slb-wr-submit"
              data-full="<?php echo esc_attr( $t( 'Register warranty', 'ওয়ারেন্টি রেজিস্টার করুন' ) ); ?>"
              data-short="<?php echo esc_attr( $t( 'Continue', 'এগিয়ে যান' ) ); ?>"
              data-released="<?php echo esc_attr( $t( 'Register it to me', 'আমার নামে রেজিস্টার করুন' ) ); ?>"><?php echo $t( 'Register warranty', 'ওয়ারেন্টি রেজিস্টার করুন' ); ?></button>
            <?php /* The number has to receive a code before anything is saved: a mistyped
                     number never gets it. Shown after every other field has been checked. */ ?>
            <div class="slb-wr-otp" hidden>
              <?php /* The code is as long as the site's OTP setting says (the website login
                       plugin's "OTP length", which the AUN Care app uses too): filled in by the
                       script from the server's answer, never fixed here. */ ?>
              <p class="slb-wr-otp-to"><?php echo $t( 'We sent a <span data-f="otp-len">4</span>-digit code by SMS to', 'SMS-এ <span data-f="otp-len">৪</span> সংখ্যার একটি কোড পাঠিয়েছি এই নম্বরে:' ); ?> <strong data-f="otp-phone"></strong></p>
              <button type="button" class="slb-wr-link slb-wr-otp-change"><?php echo $t( 'Wrong number? Change it', 'নম্বর ভুল? পরিবর্তন করুন' ); ?></button>
              <?php /* One box per digit, as many as the site's OTP length (the script builds
                       them from the server's answer, like the AUN Care app's login). The hidden
                       field carries the code the boxes add up to. */ ?>
              <div class="slb-wr-field slb-wr-f-otp" data-field="otp">
                <label class="slb-wr-lbl" for="<?php echo esc_attr( $uid ); ?>-otp-1"><?php echo $t( 'Code from the SMS', 'SMS-এর কোড' ); ?></label>
                <div class="slb-wr-otp-boxes" role="group" aria-label="<?php echo esc_attr( $t( 'Code from the SMS', 'SMS-এর কোড' ) ); ?>" data-id="<?php echo esc_attr( $uid ); ?>-otp" data-digit="<?php echo esc_attr( $t( 'Digit {i} of {n}', '{n}টির মধ্যে {i} নম্বর সংখ্যা' ) ); ?>"></div>
                <input type="hidden" name="otp">
                <p class="slb-wr-err" hidden></p>
              </div>
              <button type="button" class="slb-wr-btn slb-wr-otp-ok"><?php echo $t( 'Confirm and continue', 'নিশ্চিত করে এগিয়ে যান' ); ?></button>
              <button type="button" class="slb-wr-link slb-wr-otp-resend" disabled></button>
            </div>
            <p class="slb-wr-fine slb-wr-full"><?php echo $t( 'By registering, you confirm these details and the invoice are genuine.', 'রেজিস্টার করার মাধ্যমে আপনি নিশ্চিত করছেন যে এই তথ্য ও ইনভয়েস সঠিক।' ); ?></p>
            <p class="slb-wr-msg slb-wr-s2-msg" role="status" aria-live="polite"></p>
          </div>
        </div>

        <div class="slb-wr-done" hidden>
          <div class="slb-wr-done-ic" aria-hidden="true"></div>
          <div class="slb-wr-done-h"
            data-ok="<?php echo esc_attr( $t( 'Warranty registered', 'ওয়ারেন্টি রেজিস্টার হয়েছে' ) ); ?>"
            data-wait="<?php echo esc_attr( $t( 'Registration received', 'রেজিস্ট্রেশন পেয়েছি' ) ); ?>"
            data-transfer="<?php echo esc_attr( $t( 'Transfer requested', 'হস্তান্তরের অনুরোধ পাঠানো হয়েছে' ) ); ?>"
            data-yours="<?php echo esc_attr( $t( 'Already registered to you', 'আগে থেকেই আপনার নামে রেজিস্টার করা' ) ); ?>"
            data-no="<?php echo esc_attr( $t( 'We could not register it', 'রেজিস্টার করা যায়নি' ) ); ?>"></div>
          <p class="slb-wr-done-p"></p>
          <a class="slb-wr-link slb-wr-app" href="<?php echo esc_url( home_url( '/aun-care-app/' ) ); ?>"><?php echo $t( 'See your warranty any time in the AUN Care app →', 'AUN Care অ্যাপে যেকোনো সময় ওয়ারেন্টি দেখুন →' ); ?></a>
          <button type="button" class="slb-wr-link slb-wr-again"><?php echo $t( 'Register another projector', 'আরেকটি প্রজেক্টর রেজিস্টার করুন' ); ?></button>
        </div>

      </form>
    </div>
    <?php
    return ob_get_clean();
}

/** A labelled field with its hint and its error line. */
function slb_wr_field( $uid, $key, $label, $control, $hint = '', $class = '' ) {
    $id = $uid . '-' . $key;
    // The control gets the id so the <label for> taps through to it.
    $control = preg_replace( '/<(input|select)\b/', '<$1 id="' . esc_attr( $id ) . '"', $control, 1 );
    return '<div class="slb-wr-field slb-wr-f-' . esc_attr( $key ) . ( $class ? ' ' . esc_attr( $class ) : '' ) . '" data-field="' . esc_attr( $key ) . '">'
        . '<label class="slb-wr-lbl" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>'
        . $control
        . ( '' !== $hint ? '<p class="slb-wr-hint">' . esc_html( $hint ) . '</p>' : '' )
        . '<p class="slb-wr-err" hidden></p></div>';
}

/** Where the serial is: the same picture and rules as the AUN Care app. */
function slb_wr_serial_help() {
    $t = 'slb_wr_t';
    ob_start();
    ?>
    <div class="slb-wr-help" hidden>
      <p class="slb-wr-help-where"><?php echo $t( 'It is on the outside of the BOX, on the top: the side with the carry handle. Look near a corner for a small silver sticker.', 'এটি বক্সের বাইরে, উপরের দিকে — যে পাশে হাতল আছে। কোণার কাছাকাছি দেখুন: ছোট রুপালি রঙের একটি স্টিকার।' ); ?></p>
      <div class="slb-wr-help-art">
        <svg class="slb-wr-box" viewBox="46 18 112 118" role="img" aria-label="<?php echo esc_attr( $t( 'The sticker is on the top of the box, near a corner.', 'স্টিকারটি বক্সের উপরে, কোণার কাছে।' ) ); ?>">
          <path d="M56 56H134V127H56Z" fill="#fff" stroke="#9aa3b4" stroke-width="1"/>
          <path d="M134 56L148 32V103L134 127Z" fill="#e2e6ee" stroke="#9aa3b4" stroke-width="1"/>
          <path d="M56 56H134L148 32H70Z" fill="#f2f4f9" stroke="#9aa3b4" stroke-width="1"/>
          <path d="M95 56L109 32" stroke="#9aa3b4" stroke-width=".8"/>
          <path d="M89.5 56H100.5L103.5 50.7H92.6Z" fill="#3e6fb5"/>
          <path d="M88.3 47.4H111.7L116.2 39.7H92.8Z" fill="#5e6a7e"/>
          <path d="M90.7 45.9H111L113.8 41.1H93.5Z" fill="#aeb8c8"/>
          <path d="M120.6 41.6H138.5L143.3 33.4H125.3Z" fill="#fff" stroke="#c6ccd8" stroke-width=".6"/>
          <rect x="63" y="63" width="22" height="10" rx="2" fill="#3e6fb5"/>
          <rect x="74" y="88" width="42" height="22" rx="4" fill="#9ba6b8"/>
          <circle cx="86" cy="99" r="6.5" fill="#dfe4ec"/>
          <path d="M68 42.1H84.4L89.7 33H73.3Z" fill="#ced5e1" stroke="#7e8899" stroke-width=".8"/>
          <path d="M71.6 40.6L75.2 34.4M74.6 40.6L78.2 34.4M77.6 40.6L81.2 34.4M80.6 40.6L84.2 34.4" stroke="#39414f" stroke-width="1.2"/>
          <ellipse cx="79" cy="37.5" rx="19" ry="11" fill="none" stroke="#16a34a" stroke-width="2"/>
        </svg>
        <div class="slb-wr-sticker" aria-hidden="true">
          <div class="slb-wr-sticker-t">AUN Authenticity Check</div>
          <div class="slb-wr-sticker-bars"></div>
          <div class="slb-wr-sticker-num">523986765361</div>
          <div class="slb-wr-sticker-sn">SN: 0195703</div>
        </div>
      </div>
      <ul class="slb-wr-help-list">
        <li class="is-ok"><?php echo $t( 'Use the 12 digits under the barcode', 'বারকোডের নিচের ১২ সংখ্যার নম্বরটি ব্যবহার করুন' ); ?></li>
        <li class="is-no"><?php echo $t( 'Not the shorter “SN” number on the same sticker', 'একই স্টিকারের ছোট “SN” নম্বরটি নয়' ); ?></li>
        <li class="is-no"><?php echo $t( 'Not the number under the projector', 'প্রজেক্টরের নিচের নম্বরটি নয়' ); ?></li>
      </ul>
    </div>
    <?php
    return ob_get_clean();
}

/** Styles in the <head> when the page has the form, so it never flashes unstyled. */
add_action( 'wp_head', function () {
    global $post;
    if ( is_a( $post, 'WP_Post' ) && ( has_shortcode( $post->post_content, 'aun_warranty_form' ) || has_shortcode( $post->post_content, 'slb_warranty_form' ) ) ) {
        echo slb_wr_css();
    }
}, 20 );

function slb_wr_css() {
    $GLOBALS['slb_wr_css_done'] = true;
    // Flatsome gives every input and select a fixed 2.507em height; a box with
    // vertical padding then cuts its own text. Fixed height, no vertical padding.
    return '<style id="slb-wr-css" data-no-optimize="1" data-no-minify="1">
.slb-wr{--wr-blue:#0188fe;--wr-ink:#0f172a;--wr-muted:#64748b;--wr-line:#e2e8f0;--wr-bg:#f6f8fb;--wr-ok:#15803d;--wr-err:#b3261e;color:var(--wr-ink);font-size:15px;line-height:1.5;text-align:left}
.slb-wr *{box-sizing:border-box}
.slb-wr [hidden]{display:none!important}
.slb-wr .slb-wr-field{display:block;margin:0 0 16px}
.slb-wr .slb-wr-lbl{display:block;margin:0 0 6px}
.slb-wr .slb-wr-in{display:block;width:100%;max-width:100%;height:48px;margin:0;padding:0 14px;border:1px solid var(--wr-line);border-radius:10px;background:#fff;box-shadow:none;font:inherit;font-size:16px;line-height:46px;color:var(--wr-ink)}
.slb-wr select.slb-wr-in{padding-right:40px;-webkit-appearance:none;-moz-appearance:none;appearance:none;cursor:pointer;background-repeat:no-repeat;background-position:right 14px center;background-size:12px 12px;background-image:url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%2712%27 height=%2712%27 viewBox=%270 0 24 24%27 fill=%27none%27 stroke=%27%2364748b%27 stroke-width=%273%27 stroke-linecap=%27round%27 stroke-linejoin=%27round%27%3E%3Cpolyline points=%276 9 12 15 18 9%27/%3E%3C/svg%3E")}
.slb-wr .slb-wr-in:focus{outline:none;border-color:var(--wr-blue);box-shadow:0 0 0 3px rgba(1,136,254,.15)}
.slb-wr .is-bad .slb-wr-in,.slb-wr .is-bad .slb-wr-file{border-color:var(--wr-err)}
.slb-wr .slb-wr-row{display:flex;gap:8px;align-items:stretch}
.slb-wr .slb-wr-row .slb-wr-in{flex:1;min-width:0;letter-spacing:1px;font-weight:700}
.slb-wr .slb-wr-btn{display:inline-flex;align-items:center;justify-content:center;min-height:48px;margin:0;padding:0 22px;border:1px solid var(--wr-blue);border-radius:10px;background:var(--wr-blue);color:#fff;font:inherit;font-size:16px;font-weight:700;line-height:1.2;text-transform:none;letter-spacing:normal;cursor:pointer;box-shadow:none}
.slb-wr .slb-wr-btn:hover{background:#0070d6;border-color:#0070d6;color:#fff}
.slb-wr .slb-wr-btn:disabled{background:#99c9fb;border-color:#99c9fb;cursor:wait}
.slb-wr .slb-wr-btn-ghost{background:#fff;color:#0166c8;border-color:var(--wr-line)}
.slb-wr .slb-wr-btn-ghost:hover{background:rgba(1,136,254,.06);color:#0166c8;border-color:var(--wr-blue)}
.slb-wr .slb-wr-submit{width:100%;margin-top:6px}
.slb-wr .slb-wr-link{display:inline;margin:0;padding:0;border:0;background:none;box-shadow:none;color:#0166c8;font:inherit;font-size:14px;font-weight:600;text-align:left;text-decoration:underline;text-transform:none;letter-spacing:normal;line-height:1.4;cursor:pointer;min-height:0}
.slb-wr .slb-wr-hint{margin:6px 0 0;font-size:13px;color:var(--wr-muted)}
.slb-wr .slb-wr-s1 .slb-wr-hint{margin:8px 0 10px}
.slb-wr .slb-wr-err{margin:6px 0 0;font-size:13px;font-weight:600;color:var(--wr-err)}
.slb-wr .slb-wr-msg{margin:12px 0 0;font-size:14px;font-weight:600}
.slb-wr .slb-wr-msg.is-error{color:var(--wr-err)}
.slb-wr .slb-wr-s2{margin-top:18px}
.slb-wr .slb-wr-s2-top{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:0 0 12px;font-size:14px;color:var(--wr-muted)}
.slb-wr .slb-wr-s2-top strong{color:var(--wr-ink);letter-spacing:1px}
.slb-wr .slb-wr-card{border:1px solid var(--wr-line);border-radius:12px;background:var(--wr-bg);padding:14px 16px;margin:0 0 18px}
.slb-wr .slb-wr-card-h{font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--wr-muted);margin-bottom:8px}
.slb-wr .slb-wr-kv{margin:0}
.slb-wr .slb-wr-kv>div{display:flex;justify-content:space-between;gap:12px;padding:7px 0;border-top:1px solid var(--wr-line)}
.slb-wr .slb-wr-kv>div:first-child{border-top:0}
.slb-wr .slb-wr-kv dt{margin:0;color:var(--wr-muted);font-weight:500}
.slb-wr .slb-wr-kv dd{margin:0;font-weight:700;text-align:right;word-break:break-word}
.slb-wr .slb-wr-kv dd.is-unknown{font-weight:500;color:var(--wr-muted);font-style:italic}
.slb-wr .slb-wr-kv dt,.slb-wr .slb-wr-kv dd{font-size:15px;text-transform:none;letter-spacing:normal}
.slb-wr .slb-wr-card-links{display:flex;flex-direction:column;gap:6px;margin-top:10px}
.slb-wr .slb-wr-card-links .slb-wr-link{font-size:13px;color:var(--wr-muted)}
.slb-wr .slb-wr-note{border:1px solid rgba(255,188,0,.6);background:rgba(255,188,0,.08);border-radius:12px;padding:14px 16px;margin:0 0 18px}
.slb-wr .slb-wr-note p{margin:4px 0 0;font-size:14px;color:#475569}
.slb-wr .slb-wr-note-acts{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
.slb-wr .slb-wr-sec-h{font-size:16px;font-weight:800;margin:0 0 12px}
.slb-wr .slb-wr-file{border:1px dashed #cbd5e1;border-radius:10px;background:var(--wr-bg);padding:12px}
.slb-wr .slb-wr-file input[type=file]{display:block;width:100%;height:auto;margin:0;padding:0;border:0;background:none;box-shadow:none;font-size:14px}
.slb-wr .slb-wr-preview{margin-top:10px;display:flex;align-items:center;gap:10px;font-size:13px;color:var(--wr-muted)}
.slb-wr .slb-wr-preview img{width:64px;height:64px;object-fit:cover;border-radius:8px;border:1px solid var(--wr-line)}
.slb-wr .slb-wr-otp{margin-top:14px;padding:16px;border:1px solid rgba(1,136,254,.35);border-radius:12px;background:rgba(1,136,254,.05)}
.slb-wr .slb-wr-otp-to{margin:0 0 4px;font-size:14px}
.slb-wr .slb-wr-otp-to strong{font-size:16px;letter-spacing:1px}
.slb-wr .slb-wr-otp .slb-wr-field{margin-top:12px}
.slb-wr .slb-wr-otp-boxes{display:flex;gap:10px;justify-content:center;margin:6px 0 0}
.slb-wr .slb-wr-otp-box{flex:0 1 58px;width:58px;min-width:0;height:62px;margin:0;padding:0;border:1.5px solid #cbd5e1;border-radius:12px;background:#fff;box-shadow:none;font:inherit;font-size:28px;font-weight:800;line-height:60px;text-align:center;color:var(--wr-ink);caret-color:var(--wr-blue);-webkit-appearance:none;appearance:none}
.slb-wr .slb-wr-otp-box:focus{outline:none;border-color:var(--wr-blue);box-shadow:0 0 0 3px rgba(1,136,254,.18)}
.slb-wr .slb-wr-otp-box.is-filled{border-color:#64748b}
.slb-wr .is-bad .slb-wr-otp-box{border-color:var(--wr-err)}
.slb-wr .slb-wr-otp-boxes.is-shake{animation:slb-wr-shake .35s}
@keyframes slb-wr-shake{20%{transform:translateX(-6px)}40%{transform:translateX(6px)}60%{transform:translateX(-4px)}80%{transform:translateX(4px)}}
@media (prefers-reduced-motion:reduce){.slb-wr .slb-wr-otp-boxes.is-shake{animation:none}}
.slb-wr .slb-wr-otp .slb-wr-otp-ok{width:100%}
.slb-wr .slb-wr-otp-resend{display:block;margin:12px auto 0}
.slb-wr .slb-wr-otp-resend:disabled{color:var(--wr-muted);text-decoration:none;cursor:default}
.slb-wr .slb-wr-fine{margin:10px 0 0;font-size:12.5px;color:var(--wr-muted);text-align:center}
.slb-wr .slb-wr-done{text-align:center;padding:10px 0}
.slb-wr .slb-wr-done-ic{width:56px;height:56px;margin:0 auto 12px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:28px;color:#fff;background:#16a34a}
.slb-wr .slb-wr-done.is-wait .slb-wr-done-ic{background:#f59e0b}
.slb-wr .slb-wr-done.is-info .slb-wr-done-ic{background:var(--wr-blue)}
.slb-wr .slb-wr-done.is-no .slb-wr-done-ic{background:#94a3b8}
.slb-wr .slb-wr-done-h{font-size:20px;font-weight:800;margin-bottom:6px}
.slb-wr .slb-wr-done-p{margin:0 auto 14px;max-width:440px;color:#475569}
.slb-wr .slb-wr-done .slb-wr-link{display:block;margin:8px auto 0}
.slb-wr .slb-wr-help{margin:12px 0 0;padding:16px;border:1px solid var(--wr-line);border-radius:12px;background:#fff}
.slb-wr .slb-wr-help-where{margin:0 0 12px;font-size:14px;color:var(--wr-muted)}
.slb-wr .slb-wr-help-art{display:flex;gap:16px;align-items:center;justify-content:center;flex-wrap:wrap}
.slb-wr .slb-wr-box{width:150px;height:auto;flex:0 0 auto}
.slb-wr .slb-wr-sticker{flex:1 1 200px;max-width:240px;padding:12px 14px;border-radius:12px;border:2px solid #16a34a;background:linear-gradient(135deg,#e8eaf0,#f7f8fb 50%,#dde1ea);text-align:center;color:#000}
.slb-wr .slb-wr-sticker-t{font-size:11px;font-weight:700;color:rgba(0,0,0,.6);margin-bottom:6px}
.slb-wr .slb-wr-sticker-bars{height:38px;background:repeating-linear-gradient(90deg,#000 0 3px,transparent 3px 5px,#000 5px 6px,transparent 6px 8px,#000 8px 10px,transparent 10px 11px)}
.slb-wr .slb-wr-sticker-num{margin-top:4px;font-size:16px;font-weight:800;letter-spacing:2px}
.slb-wr .slb-wr-sticker-sn{margin-top:3px;font-size:11px;font-weight:600;color:rgba(0,0,0,.45);text-decoration:line-through;text-decoration-color:#dc2626;text-decoration-thickness:2px}
.slb-wr .slb-wr-help-list{list-style:none;margin:12px 0 0;padding:0;display:grid;gap:4px;font-size:13.5px;font-weight:600}
.slb-wr .slb-wr-help-list li{margin:0}
.slb-wr .slb-wr-help-list .is-ok{color:var(--wr-ok)}
.slb-wr .slb-wr-help-list .is-ok::before{content:"✓ "}
.slb-wr .slb-wr-help-list .is-no{color:var(--wr-err)}
.slb-wr .slb-wr-help-list .is-no::before{content:"✗ "}
/* In a column, flex:1 would size the box by its content (21px), not its height. */
@media (max-width:420px){.slb-wr .slb-wr-row{flex-direction:column}.slb-wr .slb-wr-row .slb-wr-in{flex:none;width:100%}.slb-wr .slb-wr-row .slb-wr-btn{width:100%}}
</style>';
}

/** The script, once, at the end of a page that rendered the form. */
add_action( 'wp_footer', function () {
    if ( empty( $GLOBALS['slb_wr_used'] ) ) {
        return;
    }
    ?>
<script data-no-optimize="1" data-no-minify="1" data-no-defer="1" data-cfasync="false">
/* slb-wr-form — the marker WP Rocket's Delay-JS exclusion matches (see rocket_delay_js_exclusions below). */
(function () {
  'use strict';
  /* WP Rocket 3.17+ parks click/key listeners until the first interaction unless they say isRocket. */
  function on(el, type, fn) { if (el) { el.addEventListener(type, fn, { isRocket: true }); } }
  function $(root, sel) { return root.querySelector(sel); }
  function $$(root, sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }
  var BN = { '০': '0', '১': '1', '২': '2', '৩': '3', '৪': '4', '৫': '5', '৬': '6', '৭': '7', '৮': '8', '৯': '9' };
  function digits(s) { return String(s || '').replace(/[০-৯]/g, function (c) { return BN[c]; }); }
  function phoneOk(s) {
    var d = digits(s).replace(/\D+/g, '');
    if (d.indexOf('880') === 0) { d = '0' + d.slice(3); } else if (d.indexOf('88') === 0 && d.length === 13) { d = d.slice(2); }
    return /^01[3-9]\d{8}$/.test(d);
  }

  function init(root) {
    if (root.getAttribute('data-ready')) { return; }
    root.setAttribute('data-ready', '1');
    var form = $(root, '.slb-wr-form');
    var ajax = root.getAttribute('data-ajax');
    var lang = root.getAttribute('data-lang') === 'bn' ? 'bn' : 'en';
    var T = {};
    try { T = JSON.parse(root.getAttribute('data-i18n') || '{}'); } catch (e) {}
    var nonce = '';
    var look = null, mode = 'full', file = null, busy = false;

    var s1 = $(root, '.slb-wr-s1'), s2 = $(root, '.slb-wr-s2'), done = $(root, '.slb-wr-done');
    var serialIn = $(root, '[name="serial"]'), checkBtn = $(root, '.slb-wr-check');
    var s1Msg = $(root, '.slb-wr-s1-msg'), s2Msg = $(root, '.slb-wr-s2-msg');
    var details = $(root, '.slb-wr-details'), submitBtn = $(root, '.slb-wr-submit');

    function msg(el, text, bad) { el.textContent = text || ''; el.classList.toggle('is-error', !!bad); }

    /* A fresh nonce at first use: the page itself may be a day old in the cache. */
    function freshNonce() {
      var fd = new FormData(); fd.append('action', 'slb_wr_nonce');
      return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (j) { nonce = (j && j.success && j.data && j.data.nonce) || ''; });
    }
    function post(action, fd, retried) {
      var go = nonce ? Promise.resolve() : freshNonce();
      return go.then(function () {
        fd.set('action', action); fd.set('nonce', nonce); fd.set('lang', lang);
        return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: fd });
      }).then(function (r) { return r.json(); }).then(function (j) {
        if (j && !j.success && j.data && j.data.code === 'bad_nonce' && !retried) {
          nonce = ''; return post(action, fd, true);
        }
        return j;
      });
    }

    function show(el, yes) { if (el) { el.hidden = !yes; } }
    function field(key) { return $(root, '[data-field="' + key + '"]'); }
    function clearErrors() {
      $$(root, '.slb-wr-field').forEach(function (f) { f.classList.remove('is-bad'); var e = $(f, '.slb-wr-err'); if (e) { e.hidden = true; e.textContent = ''; } });
      msg(s2Msg, '');
    }
    function bad(key, text) {
      var f = field(key); if (!f) { return; }
      f.classList.add('is-bad'); var e = $(f, '.slb-wr-err'); if (e) { e.textContent = text; e.hidden = false; }
    }

    function backToSerial() {
      show(s2, false); show(done, false); show(s1, true); look = null;
      serialIn.focus(); serialIn.select && serialIn.select();
    }

    function check() {
      if (busy) { return; }
      var v = digits(serialIn.value).replace(/[\s\-]+/g, '');
      if (!/^\d{12}$/.test(v)) { msg(s1Msg, T.serial, true); serialIn.focus(); return; }
      busy = true; checkBtn.disabled = true; msg(s1Msg, T.checking);
      var fd = new FormData(); fd.append('serial', v);
      post('slb_wr_lookup', fd).then(function (j) {
        busy = false; checkBtn.disabled = false;
        if (!j || !j.success) { msg(s1Msg, (j && j.data && j.data.message) || T.net, true); return; }
        msg(s1Msg, ''); render(j.data);
      }).catch(function () { busy = false; checkBtn.disabled = false; msg(s1Msg, T.net, true); });
    }

    function render(d) {
      look = d; clearErrors();
      $$(root, '.slb-wr-note').forEach(function (n) { n.hidden = true; });
      var st = d.state;
      var full = st === 'dealer' || st === 'not_found' || st === 'in_review';
      mode = full ? 'full' : (st === 'released' ? 'released' : 'short');
      var summary = $(root, '.slb-wr-summary');
      show(summary, st === 'dealer' || (st === 'in_review' && (d.model || d.shop)));
      $(root, '[data-f="serial"]').textContent = d.serial;
      $(root, '[data-f="serial-top"]').textContent = d.serial;
      show($(root, '.slb-wr-s2-top'), summary.hidden);
      $(root, '[data-f="model"]').textContent = d.model || '';
      $(root, '[data-f="shop"]').textContent = d.shop || T.shop_unknown;
      $(root, '[data-f="shop"]').classList.toggle('is-unknown', !d.shop);
      show($(root, '.slb-wr-kv-model'), !!d.model);
      show($(root, '.slb-wr-kv-shop'), !!d.shop || st === 'dealer');
      if (st === 'not_found') { show($(root, d.erp_down ? '.slb-wr-note-erp_down' : '.slb-wr-note-not_found'), true); }
      else if (st !== 'dealer') { show($(root, '.slb-wr-note-' + st), true); }
      /* The lists only for what our records could not name. */
      show(field('model'), full && !d.model);
      $$(root, '.slb-wr-full').forEach(function (el) { show(el, full); });
      submitBtn.textContent = submitBtn.getAttribute('data-' + mode) || submitBtn.textContent;
      /* The picker offers only possible dates: from the day we supplied the dealer to today. */
      var pd = $(root, '[name="pdate"]');
      if (pd) { if (d.min_date) { pd.min = d.min_date; } if (d.today) { pd.max = d.today; } if (pd.value && ((pd.min && pd.value < pd.min) || (pd.max && pd.value > pd.max))) { pd.value = ''; } }
      /* A serial we do not know (or one being checked) waits for "register anyway". */
      show(details, st === 'dealer' || !full);
      show(s1, false); show(s2, true);
      s2.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    /* Big phone photos are shrunk before they leave the phone: a 6 MB upload on
       mobile data is where "network error" comes from. A PDF goes as it is. */
    function shrink(f) {
      return new Promise(function (resolve) {
        if (!/^image\/(jpeg|png|webp)$/.test(f.type) || f.size < 1500000 || !window.URL) { resolve(f); return; }
        var url = URL.createObjectURL(f), img = new Image();
        img.onload = function () {
          var max = 1800, k = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
          var c = document.createElement('canvas');
          c.width = Math.round(img.naturalWidth * k); c.height = Math.round(img.naturalHeight * k);
          c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
          URL.revokeObjectURL(url);
          if (!c.toBlob) { resolve(f); return; }
          c.toBlob(function (b) { resolve(b && b.size < f.size ? { blob: b, name: f.name.replace(/\.[^.]+$/, '') + '.jpg' } : f); }, 'image/jpeg', 0.82);
        };
        img.onerror = function () { URL.revokeObjectURL(url); resolve(f); };
        img.src = url;
      });
    }
    var fileIn = $(root, '[name="invoice_file"]'), preview = $(root, '.slb-wr-preview');
    on(fileIn, 'change', function () {
      file = null; preview.textContent = ''; preview.hidden = true;
      var f = fileIn.files && fileIn.files[0]; if (!f) { return; }
      if (f.size > 25 * 1024 * 1024) { fileIn.value = ''; bad('invoice_file', T.large); return; }
      shrink(f).then(function (out) {
        file = out;
        var size = out.blob ? out.blob.size : out.size;
        if (size > 10 * 1024 * 1024) { file = null; fileIn.value = ''; bad('invoice_file', T.large); return; }
        if (/^image\//.test(f.type) && window.URL) {
          var img = document.createElement('img'); img.alt = T.photo; img.src = URL.createObjectURL(out.blob || out);
          preview.appendChild(img);
        }
        var cap = document.createElement('span'); cap.textContent = (out.name || f.name) + ' · ' + Math.max(1, Math.round(size / 1024)) + ' KB';
        preview.appendChild(cap); preview.hidden = false;
        var fw = field('invoice_file'); if (fw) { fw.classList.remove('is-bad'); $(fw, '.slb-wr-err').hidden = true; }
      });
    });

    function validate() {
      clearErrors();
      var ok = true, v = function (n) { var el = $(root, '[name="' + n + '"]'); return el ? el.value.trim() : ''; };
      if (!v('name')) { bad('name', T.name); ok = false; }
      if (!phoneOk(v('phone'))) { bad('phone', T.phone); ok = false; }
      if (v('email') && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v('email'))) { bad('email', T.email); ok = false; }
      if (mode === 'full') {
        if (!field('model').hidden && !v('model')) { bad('model', T.model); ok = false; }
        var pdEl = $(root, '[name="pdate"]'), dmin = pdEl.getAttribute('min') || '', dmax = pdEl.getAttribute('max') || '';
        if (!/^\d{4}-\d{2}-\d{2}$/.test(v('pdate')) || (dmax && v('pdate') > dmax)) { bad('pdate', T.pdate); ok = false; }
        else if (dmin && v('pdate') < dmin) { bad('pdate', (look && look.min_message) || T.pdate); ok = false; }
        if (!v('invoice')) { bad('invoice', T.invoice); ok = false; }
        if (!file) { bad('invoice_file', T.file); ok = false; }
      }
      if (!ok) {
        msg(s2Msg, T.fields, true);
        var first = $(root, '.is-bad'); if (first) { first.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
      }
      return ok;
    }

    function finish(d) {
      var kind = 'is-no', title = 'no', ic = '!';
      if (d.code === 'saved' || d.code === 'released_claimed') {
        if (d.status === 'approved') { kind = 'is-ok'; title = 'ok'; ic = '✓'; } else { kind = 'is-wait'; title = 'wait'; ic = '…'; }
      } else if (d.code === 'transfer_requested') { kind = 'is-info'; title = 'transfer'; ic = '⇄'; }
      else if (d.code === 'already_yours' || d.code === 'app_yours' || d.code === 'direct_yours') { kind = 'is-ok'; title = 'yours'; ic = '✓'; }
      done.className = 'slb-wr-done ' + kind;
      $(done, '.slb-wr-done-ic').textContent = ic;
      var h = $(done, '.slb-wr-done-h'); h.textContent = h.getAttribute('data-' + title) || '';
      $(done, '.slb-wr-done-p').textContent = d.message || '';
      show($(done, '.slb-wr-app'), kind === 'is-ok' || kind === 'is-wait');
      show(s1, false); show(s2, false); show(done, true);
      done.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    /* ── Confirm the number: one SMS code, after every other field is checked ── */
    var vtoken = '', vphone = '', otpBox = $(root, '.slb-wr-otp'), otpIn = $(root, '[name="otp"]');
    var resendBtn = $(root, '.slb-wr-otp-resend'), otpTimer = null, otpFor = '';
    function phoneNow() {
      var d = digits($(root, '[name="phone"]').value).replace(/\D+/g, '');
      if (d.indexOf('880') === 0) { d = '0' + d.slice(3); } else if (d.indexOf('88') === 0 && d.length === 13) { d = d.slice(2); }
      return d;
    }
    var otpAc = null;
    function showOtp(on) {
      show(otpBox, on); show(submitBtn, !on);
      /* Android Chrome: read the code straight from the SMS (3.0.5). One listener at a time. */
      /* Whatever a browser does with this, it must never get in the way of the form itself. */
      try {
        if (otpAc) { otpAc.abort(); otpAc = null; }
        if (on && 'OTPCredential' in window && navigator.credentials && window.AbortController) {
          otpAc = new AbortController();
          navigator.credentials.get({ otp: { transport: ['sms'] }, signal: otpAc.signal })
            .then(function (c) { try { if (c && c.code && !otpBox.hidden && boxes.length) { boxFill(0, c.code); } } catch (e) {} })
            .catch(function () {});
        }
      } catch (e) { otpAc = null; }
      $$(root, '.slb-wr-fine').forEach(function (el) { show(el, !on && mode === 'full'); });
      if (!on && otpTimer) { clearInterval(otpTimer); otpTimer = null; }
    }
    function startWait(sec) {
      if (otpTimer) { clearInterval(otpTimer); }
      var left = Math.max(0, parseInt(sec, 10) || 30);
      var tick = function () {
        if (left > 0) { resendBtn.disabled = true; resendBtn.textContent = T.otp_wait.replace('{s}', lang === 'bn' ? String(left).replace(/\d/g, function (c) { return '০১২৩৪৫৬৭৮৯'[c]; }) : left); left--; }
        else { resendBtn.disabled = false; resendBtn.textContent = T.otp_resend; clearInterval(otpTimer); otpTimer = null; }
      };
      tick(); otpTimer = setInterval(tick, 1000);
    }
    function otpAnswer(j, onOk) {
      busy = false; submitBtn.disabled = false; $(root, '.slb-wr-otp-ok').disabled = false;
      var data = (j && j.data) || {};
      if (j && j.success) { vtoken = data.vtoken || ''; vphone = phoneNow(); showOtp(false); onOk(); return; }
      if (data.code === 'otp_sent') {
        otpFor = data.phone || phoneNow();
        $(root, '[data-f="otp-phone"]').textContent = otpFor;
        var len = parseInt(data.length, 10) || 4;
        $(root, '[data-f="otp-len"]').textContent = lang === 'bn' ? String(len).replace(/\d/g, function (c) { return '০১২৩৪৫৬৭৮৯'[c]; }) : String(len);
        otpIn.setAttribute('data-len', len);
        showOtp(true); msg(s2Msg, ''); buildBoxes(len); if (boxes[0]) { boxes[0].focus(); } startWait(data.resend_wait);
        return;
      }
      if (data.code === 'otp_wrong' || data.code === 'otp_expired' || data.code === 'otp_locked') {
        bad('otp', data.message || T.otp_enter);
        clearBoxes(data.code === 'otp_wrong');
        if (data.code !== 'otp_wrong') { resendBtn.disabled = false; resendBtn.textContent = T.otp_resend; }
        return;
      }
      if (data.code === 'fields' && data.fields) { showOtp(false); Object.keys(data.fields).forEach(function (k) { bad(k, data.fields[k]); }); }
      msg(s2Msg, data.message || T.net, true);
    }
    function askCode() {
      busy = true; submitBtn.disabled = true; msg(s2Msg, T.otp_sending);
      var fd = new FormData(); fd.append('phone', phoneNow());
      post('slb_wr_phone', fd).then(function (j) { otpAnswer(j, send); })
        .catch(function () { busy = false; submitBtn.disabled = false; msg(s2Msg, T.net, true); });
    }
    function confirmCode(e) {
      if (e) { e.preventDefault(); e.stopPropagation(); }
      if (busy) { return; }
      var code = digits(otpIn.value).replace(/\D+/g, '');
      var f = field('otp'); if (f) { f.classList.remove('is-bad'); $(f, '.slb-wr-err').hidden = true; }
      if (code.length < (parseInt(otpIn.getAttribute('data-len'), 10) || 4)) { bad('otp', T.otp_enter); return; }
      busy = true; $(root, '.slb-wr-otp-ok').disabled = true;
      var fd = new FormData(); fd.append('phone', phoneNow()); fd.append('otp', code);
      post('slb_wr_phone', fd).then(function (j) { otpAnswer(j, send); })
        .catch(function () { busy = false; $(root, '.slb-wr-otp-ok').disabled = false; msg(s2Msg, T.net, true); });
    }
    /* The code, one box per digit. Typing moves on, Backspace goes back, a pasted or
       SMS-autofilled code fills every box, and a full code is checked at once. */
    var boxWrap = $(root, '.slb-wr-otp-boxes'), boxes = [];
    function codeDigits(s) { return digits(s).replace(/\D+/g, ''); }
    function boxSync() {
      otpIn.value = boxes.map(function (b) { return b.value; }).join('');
      boxes.forEach(function (b) { b.classList.toggle('is-filled', b.value !== ''); });
    }
    function boxesFull() { return boxes.length > 0 && otpIn.value.length === boxes.length; }
    function boxFill(from, text) {
      var d = codeDigits(text);
      for (var k = 0; k < d.length && from + k < boxes.length; k++) { boxes[from + k].value = d.charAt(k); }
      boxSync();
      boxes[Math.min(from + d.length, boxes.length - 1)].focus();
      if (boxesFull()) { confirmCode(); }
    }
    function clearBoxError() {
      var f = field('otp');
      if (f && f.classList.contains('is-bad')) { f.classList.remove('is-bad'); $(f, '.slb-wr-err').hidden = true; }
    }
    function bindBox(b, i) {
      on(b, 'input', function () {
        clearBoxError();
        var v = codeDigits(b.value);
        if (v.length > 1) { b.value = ''; boxFill(i, v); return; } // pasted, or filled in from the SMS
        b.value = v; boxSync();
        if (v && i < boxes.length - 1) { boxes[i + 1].focus(); }
        if (boxesFull()) { confirmCode(); }
      });
      on(b, 'keydown', function (e) {
        if (e.key === 'Backspace' && b.value === '' && i > 0) { e.preventDefault(); boxes[i - 1].value = ''; boxSync(); boxes[i - 1].focus(); }
        else if (e.key === 'ArrowLeft' && i > 0) { e.preventDefault(); boxes[i - 1].focus(); }
        else if (e.key === 'ArrowRight' && i < boxes.length - 1) { e.preventDefault(); boxes[i + 1].focus(); }
        else if (e.key === 'Enter') { confirmCode(e); }
      });
      on(b, 'paste', function (e) {
        var cd = e.clipboardData || window.clipboardData;
        var txt = cd ? cd.getData('text') : '';
        if (codeDigits(txt)) { e.preventDefault(); boxFill(0, txt); }
      });
      /* Select the digit so a new one replaces it -- but only while the cursor is still
         here: a late select() pulled the cursor back when typing ran ahead of it. */
      on(b, 'focus', function () { setTimeout(function () { if (document.activeElement === b && b.select) { b.select(); } }, 0); });
    }
    function buildBoxes(n) {
      boxWrap.textContent = ''; boxes = [];
      for (var i = 0; i < n; i++) {
        var b = document.createElement('input');
        b.type = 'text'; b.className = 'slb-wr-otp-box'; b.inputMode = 'numeric'; b.maxLength = n;
        b.setAttribute('autocomplete', 0 === i ? 'one-time-code' : 'off');
        if (0 === i) { b.id = boxWrap.getAttribute('data-id') + '-1'; }
        b.setAttribute('aria-label', (boxWrap.getAttribute('data-digit') || '').replace('{i}', i + 1).replace('{n}', n));
        bindBox(b, i);
        boxWrap.appendChild(b); boxes.push(b);
      }
      boxSync();
    }
    function clearBoxes(shake) {
      boxes.forEach(function (b) { b.value = ''; }); boxSync();
      if (boxes[0]) { boxes[0].focus(); }
      if (shake) { boxWrap.classList.remove('is-shake'); void boxWrap.offsetWidth; boxWrap.classList.add('is-shake'); }
    }

    on($(root, '.slb-wr-otp-ok'), 'click', confirmCode);
    on(resendBtn, 'click', function (e) { e.stopPropagation(); if (!resendBtn.disabled && !busy) { askCode(); } });
    on($(root, '.slb-wr-otp-change'), 'click', function (e) {
      e.stopPropagation(); showOtp(false); var ph = $(root, '[name="phone"]'); ph.focus(); ph.select && ph.select();
    });
    /* A different number needs its own code. Only a REAL change closes the box: WP Rocket
       replays the typing it held back while loading, and that replayed "input" (same
       number) used to shut the code box the moment it opened. */
    on($(root, '[name="phone"]'), 'input', function () {
      var now = phoneNow();
      if (now !== vphone) { vtoken = ''; }
      if (!otpBox.hidden && now !== otpFor) { showOtp(false); }
    });

    function submit(e) {
      if (e) { e.preventDefault(); e.stopPropagation(); }
      if (busy || !look) { return; }
      if (!otpBox.hidden) { confirmCode(); return; }
      if (!validate()) { return; }
      if (!vtoken || vphone !== phoneNow()) { askCode(); return; }
      send();
    }

    function send() {
      busy = true; submitBtn.disabled = true; msg(s2Msg, T.sending);
      var fd = new FormData();
      fd.append('serial', look.serial);
      ['name', 'phone', 'email', 'model', 'pdate', 'invoice'].forEach(function (n) { var el = $(root, '[name="' + n + '"]'); if (el) { fd.append(n, el.value.trim()); } });
      fd.append('vtoken', vtoken);
      if (mode === 'full' && file) {
        if (file.blob) { fd.append('invoice_file', file.blob, file.name); } else { fd.append('invoice_file', file, file.name); }
      }
      post('slb_wr_submit', fd).then(function (j) {
        busy = false; submitBtn.disabled = false;
        if (j && j.success) { finish(j.data); return; }
        var data = (j && j.data) || {};
        if (data.code === 'fields' && data.fields) {
          Object.keys(data.fields).forEach(function (k) { bad(k, data.fields[k]); });
        }
        /* The token ran out (30 min) or the number changed: ask for a code again. */
        if (data.code === 'otp_needed') { vtoken = ''; askCode(); return; }
        msg(s2Msg, data.message || T.net, true);
      }).catch(function () { busy = false; submitBtn.disabled = false; msg(s2Msg, T.net, true); });
    }

    on(checkBtn, 'click', function (e) { e.stopPropagation(); check(); });
    on(serialIn, 'keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); check(); } });
    /* The button gets its own isRocket click handler. Left to the form's submit event,
       a tap made while WP Rocket was still loading was swallowed and replayed later:
       "Register warranty" did nothing for a second or two on a slow phone. The form's
       submit event stays for Enter in a field (submit() prevents the default either way). */
    on(submitBtn, 'click', submit);
    on(form, 'submit', submit);
    $$(root, '.slb-wr-back').forEach(function (b) { on(b, 'click', function (e) { e.stopPropagation(); backToSerial(); }); });
    $$(root, '.slb-wr-anyway').forEach(function (b) { on(b, 'click', function (e) {
      e.stopPropagation(); show(details, true); $(root, '[name="name"]').focus();
    }); });
    on($(root, '.slb-wr-again'), 'click', function (e) {
      e.stopPropagation(); var keepPhone = $(root, '[name="phone"]').value; form.reset(); $(root, '[name="phone"]').value = keepPhone;
      showOtp(false); file = null; preview.hidden = true; preview.textContent = ''; serialIn.value = ''; backToSerial();
    });
    var where = $(root, '.slb-wr-where'), help = $(root, '.slb-wr-help');
    on(where, 'click', function (e) { e.stopPropagation(); help.hidden = !help.hidden; where.setAttribute('aria-expanded', help.hidden ? 'false' : 'true'); });
  }

  Array.prototype.forEach.call(document.querySelectorAll('.slb-wr'), init);
})();
</script>
    <?php
}, 30 );

/* WP Rocket: never delay the form's script (its listeners must be live on the
   first tap), and keep its stylesheet whole (its states only exist after a tap). */
add_filter( 'rocket_delay_js_exclusions', function ( $excluded ) {
    $excluded[] = 'slb-wr-form';
    return (array) $excluded;
} );
add_filter( 'rocket_excluded_inline_js_content', function ( $excluded ) {
    $excluded[] = 'slb-wr-form';
    return (array) $excluded;
} );
add_filter( 'rocket_rucss_inline_content_exclusions', function ( $excluded ) {
    $excluded[] = '.slb-wr';
    return (array) $excluded;
} );

/* -----------------------------------------------------------------------
   TOOLBAR BADGE - registrations waiting for a human
   -----------------------------------------------------------------------
   Registration is automatic, so the only thing worth interrupting the admin
   for is the exception: a serial we could not find, a dealer that did not
   match, or anything still sitting at 'pending'. Those need a decision.

   Deliberately shows NOTHING when there is nothing to do - no node, no zero
   badge, no styles - so its presence always means "something is waiting".
   ----------------------------------------------------------------------- */
add_action( 'admin_bar_menu', 'slb_admin_bar_node', 80 );
add_action( 'wp_head',    'slb_admin_bar_styles' );
add_action( 'admin_head', 'slb_admin_bar_styles' );

/**
 * How many registrations need a human, by status.
 *
 * Cached for a minute: the toolbar renders on EVERY page load (front end too,
 * for logged-in staff), so this must never become a per-request query.
 *
 * @return array{pending:int,not_found:int,mismatch:int,total:int}
 */
function slb_manual_action_counts() {
    $cached = get_transient( 'slb_manual_counts' );
    if ( is_array( $cached ) ) {
        return $cached;
    }

    global $wpdb;
    $t   = $wpdb->prefix . 'slb_registrations';
    $out = [ 'pending' => 0, 'not_found' => 0, 'mismatch' => 0, 'total' => 0 ];

    // The table does not exist until the plugin has been activated once; querying
    // it before then would throw a DB error on every single page load.
    if ( (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ) {
        $rows = $wpdb->get_results(
            "SELECT status, COUNT(*) n FROM $t WHERE status IN ('pending','not_found','mismatch') GROUP BY status"
        );
        foreach ( (array) $rows as $r ) {
            if ( isset( $out[ $r->status ] ) ) {
                $out[ $r->status ] = (int) $r->n;
                $out['total']     += (int) $r->n;
            }
        }
    }

    set_transient( 'slb_manual_counts', $out, MINUTE_IN_SECONDS );
    return $out;
}

/** Drop the cached count so a just-handled registration clears straight away. */
function slb_flush_manual_counts() {
    delete_transient( 'slb_manual_counts' );
}

function slb_admin_bar_node( $bar ) {
    if ( ! current_user_can( 'manage_options' ) || ! is_admin_bar_showing() ) {
        return;
    }
    $c = slb_manual_action_counts();
    if ( $c['total'] < 1 ) {
        return; // nothing needs a human - say nothing at all
    }

    $base  = admin_url( 'admin.php?page=slb-warranty-registrations' );
    $title = '<span class="ab-icon dashicons dashicons-shield" style="top:2px;"></span>'
           . '<span class="ab-label">Warranty</span>'
           . '<span class="slb-ab-bubble">' . (int) $c['total'] . '</span>';

    $bar->add_node( [
        'id'    => 'slb-warranty-alert',
        'title' => $title,
        'href'  => $base,
        'meta'  => [ 'title' => $c['total'] . ' registration' . ( 1 === $c['total'] ? '' : 's' ) . ' need your decision' ],
    ] );

    $subs = [
        [ 'pending',   'Waiting for review',      $c['pending'] ],
        [ 'not_found', 'Serial not found',        $c['not_found'] ],
        [ 'mismatch',  'Dealer / model mismatch', $c['mismatch'] ],
    ];
    foreach ( $subs as $sub ) {
        list( $status, $label, $n ) = $sub;
        if ( $n < 1 ) {
            continue; // only list the kinds that actually have something
        }
        $bar->add_node( [
            'parent' => 'slb-warranty-alert',
            'id'     => 'slb-warranty-alert-' . $status,
            'title'  => $label . ' <span class="slb-ab-n">' . (int) $n . '</span>',
            'href'   => add_query_arg( 'status_filter', $status, $base ),
        ] );
    }
}

/** Bubble styling. Emitted only when the node is actually there. */
function slb_admin_bar_styles() {
    if ( ! current_user_can( 'manage_options' ) || ! is_admin_bar_showing() ) {
        return;
    }
    $c = slb_manual_action_counts();
    if ( $c['total'] < 1 ) {
        return;
    }
    echo '<style id="slb-ab-css" data-no-optimize="1" data-no-minify="1" data-cfasync="false">'
       . '#wpadminbar .slb-ab-bubble{display:inline-block;min-width:16px;height:16px;margin:0 0 0 5px;padding:0 5px;border-radius:8px;background:#d63638;color:#fff;font-size:11px;line-height:16px;text-align:center;font-weight:600;vertical-align:1px;}'
       . '#wpadminbar .slb-ab-n{display:inline-block;min-width:16px;padding:0 5px;margin-left:4px;border-radius:8px;background:rgba(255,255,255,0.18);color:#fff;font-size:11px;line-height:16px;text-align:center;}'
       . '#wpadminbar #wp-admin-bar-slb-warranty-alert .ab-icon:before{color:#f0f0f1;}'
       . '</style>';
}
