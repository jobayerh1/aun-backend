<?php
/**
 * Writes the real [slb_repair_tracker] HTML (with its style) and its footer script, for the browser check.
 * Run:  RT_LANG=bn php -c php.ini wp-cli.phar --path=site eval-file tests/dump-repair-tracker.php --skip-themes
 */
$lang = getenv('RT_LANG') === 'bn' ? 'bn' : 'en';
add_filter('slb_repair_language', function () use ($lang) { return $lang; });
$html = do_shortcode('[slb_repair_tracker]');
ob_start(); do_action('wp_footer'); $foot = ob_get_clean();
preg_match('#<script id="slb-repair-tracker-js".*?</script>#s', $foot, $m);
file_put_contents(__DIR__ . "/out/rt-form-$lang.html", $html);
file_put_contents(__DIR__ . '/out/rt-script.html', $m[0] ?? '');
echo 'form ' . strlen($html) . ' bytes, script ' . strlen($m[0] ?? '') . " bytes\n";
