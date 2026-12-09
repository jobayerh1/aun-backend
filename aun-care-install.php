<?php
/**
 * ONE-TIME: create the 3 care-reminder tables (CUSTOMIZATIONS section AA).
 *
 * /install/update cannot do it: it only runs migrations when the code version is newer than
 * the database version, and both are already 7.3 ("Update already done").
 *
 * Upload into the ERP's public/ folder, open
 *   https://portal.smartliving.com.bd/aun-care-install.php?key=tWsHkSOFVkvMix9woLrZewgnmqowc67V
 * It runs ONLY the care migration (never any other pending migration), shows the result and
 * deletes itself. If it could not delete itself, delete it in File Manager.
 */
const AUN_ONE_TIME_KEY = 'tWsHkSOFVkvMix9woLrZewgnmqowc67V';
const AUN_MIGRATION    = 'database/migrations/2026_12_10_000001_create_aun_care_tables.php';

if (! isset($_GET['key']) || ! is_string($_GET['key']) || ! hash_equals(AUN_ONE_TIME_KEY, $_GET['key'])) {
    http_response_code(403);
    exit('Forbidden');
}

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

header('Content-Type: text/plain; charset=utf-8');
$tables = ['aun_care_owners', 'aun_care_reminders', 'aun_care_events'];
$show = function () use ($tables) {
    foreach ($tables as $t) {
        echo str_pad($t, 22).(Schema::hasTable($t) ? 'EXISTS' : 'missing')."\n";
    }
};

if (! file_exists(base_path(AUN_MIGRATION))) {
    echo "The migration file is not on the server:\n  ".AUN_MIGRATION."\nUpload the ERP zip first, then open this page again.\n";
    exit;
}

echo "Before:\n";
$show();

if (Schema::hasTable('aun_care_owners') && Schema::hasTable('aun_care_reminders') && Schema::hasTable('aun_care_events')) {
    echo "\nAll 3 tables already exist. Nothing to do.\n";
} else {
    try {
        Artisan::call('migrate', ['--path' => AUN_MIGRATION, '--force' => true]);
        echo "\nMigration output:\n".Artisan::output()."\n";
    } catch (\Throwable $e) {
        echo "\nFAILED: ".$e->getMessage()."\nNothing else was changed. Send me this text.\n";
        exit;
    }
    echo "After:\n";
    $show();
}

$ok = Schema::hasTable('aun_care_owners') && Schema::hasTable('aun_care_reminders') && Schema::hasTable('aun_care_events');
echo $ok ? "\nDONE. Care reminders are now switched on in the ERP.\n" : "\nNot all tables were created. Send me this text.\n";

if ($ok) {
    echo @unlink(__FILE__) ? "This file has deleted itself.\n" : "⚠️ Could not delete this file: delete public/aun-care-install.php in File Manager now.\n";
}
