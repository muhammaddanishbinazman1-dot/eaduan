<?php

require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$tables = array_map(
    fn ($row) => array_values((array) $row)[0],
    Illuminate\Support\Facades\DB::select('SHOW TABLES')
);

print_r($tables);

foreach ($tables as $table) {
    if (stripos($table, 'notice') !== false || stripos($table, 'notif') !== false) {
        echo "\n=== {$table} ===\n";
        print_r(Illuminate\Support\Facades\Schema::getColumnListing($table));
        print_r(Illuminate\Support\Facades\DB::select("SHOW CREATE TABLE `{$table}`"));
    }
}
