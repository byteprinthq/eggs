<?php

// Switch Game asks the tables of our other extensions whether they are at work on a server. A wrong name there once answered every plan
// with an error. This goes through every entry, against the tables that the published extensions really make (their database folders), in
// a database of its own in memory: the panel's database is not touched.
// Copy each published extension's database folder to <panel>:/tmp/pub/<id>/database, then
// docker cp tests/neighbours.php <panel>:/tmp/eggs-neighbours.php && docker exec <panel> php /tmp/eggs-neighbours.php
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\Server;
use SwitchGame\Plan;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$from = $argv[1] ?? '/tmp/pub';

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want), ', got ', json_encode($got), "\n";
    }
};

config(['database.connections.look' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => false], 'cache.default' => 'array', 'logging.default' => 'null']);
DB::setDefaultConnection('look');
Schema::create('servers', function (Blueprint $table): void {
    $table->increments('id');
    $table->unsignedInteger('owner_id')->nullable();
});

$others = (new ReflectionClassConstant(Plan::class, 'OTHERS'))->getValue();
$elsewhere = new ReflectionMethod(Plan::class, 'elsewhere');
$server = (new Server)->forceFill(['id' => 1, 'uuid' => '00000000-0000-4000-8000-000000000001']);
$ask = fn (): bool => $elsewhere->invoke(null, $server);

foreach ($others as $table => [$extension]) {
    $files = glob("$from/$extension/database/migrations/*.php");
    $is("$extension: its database folder is there", true, $files !== []);
    foreach ($files as $file) {
        (require $file)->up();
    }
    $is("$table: made by $extension", true, Schema::hasTable($table));
}
$is('nobody at work', false, $ask());

foreach ($others as $table => $other) {
    [$extension, $states] = $other;
    $state = $other[2] ?? 'status';
    $sign = $other[3] ?? 'updated_at';
    $by = $table === 'bakplus_runs' ? 'uuid' : 'server_id';
    if (! Schema::hasTable($table)) {
        continue;
    }
    foreach ([$by, $state, $sign] as $column) {
        $is("$table has $column", true, Schema::hasColumn($table, $column));
    }
    $row = [];
    foreach (Schema::getColumns($table) as $column) {
        if (! $column['nullable'] && $column['default'] === null && ! $column['auto_increment']) {
            $row[$column['name']] = preg_match('/int|numeric|float|double|decimal/i', $column['type_name']) ? 0 : (preg_match('/date|time/i', $column['type_name']) ? now() : '{}');
        }
    }
    $now = $sign === 'beat' ? time() : now();
    $before = $sign === 'beat' ? time() - 4 * 3600 : now()->subHours(4);
    foreach ($states as $value) {
        DB::table($table)->delete();
        DB::table($table)->insert([$by => $by === 'uuid' ? $server->uuid : 1, $state => $value, $sign => $now] + $row);
        $is("$table $value holds the change up", true, $ask());
    }
    DB::table($table)->update([$sign => $before]);
    $is("$table: one that never ended does not count for ever", false, $ask());
    DB::table($table)->update([$sign => $now, $state => 'done']);
    $is("$table: one that is done", false, $ask());
    DB::table($table)->delete();
}

// What waits or still reads is at work too, not only what runs.
foreach ([['market_changes', 'server_id', 'reading'], ['market_changes', 'server_id', 'waiting'], ['bakplus_runs', 'uuid', 'waiting']] as [$table, $by, $value]) {
    $row = [];
    foreach (Schema::getColumns($table) as $column) {
        if (! $column['nullable'] && $column['default'] === null && ! $column['auto_increment']) {
            $row[$column['name']] = preg_match('/int|numeric|float|double|decimal/i', $column['type_name']) ? 0 : (preg_match('/date|time/i', $column['type_name']) ? now() : '{}');
        }
    }
    DB::table($table)->delete();
    DB::table($table)->insert([$by => $by === 'uuid' ? $server->uuid : 1, 'status' => $value, 'updated_at' => now()] + $row);
    $is("$table: $value holds the change up", true, $ask());
    DB::table($table)->delete();
}

// A question that fails on a table that is as expected: nobody knows, so it counts as busy.
$fail = true;
DB::connection('look')->listen(function ($query) use (&$fail): void {
    if ($fail && str_starts_with($query->sql, 'select exists') && str_contains($query->sql, 'versions_changes')) {
        throw new RuntimeException('a lock');
    }
});
$is('a question that fails counts as busy', true, $ask());
$fail = false;

// Tables that are not what they were: only that one cannot be asked, and the others still hold the change up.
Schema::drop('factorio_changes');
Schema::create('factorio_changes', fn (Blueprint $table) => $table->increments('id'));
Schema::drop('worldx_jobs');
$is('a changed and a missing table are no error', false, $ask());
DB::table('versions_changes')->delete();
$row = [];
foreach (Schema::getColumns('versions_changes') as $column) {
    if (! $column['nullable'] && $column['default'] === null && ! $column['auto_increment']) {
        $row[$column['name']] = preg_match('/int/i', $column['type_name']) ? 0 : '{}';
    }
}
DB::table('versions_changes')->insert(['server_id' => 1, 'status' => 'running', 'updated_at' => now()] + $row);
$is('the others are still asked', true, $ask());

echo "$asked checked, ", $wrong ? "$wrong wrong" : 'all right', "\n";
exit($wrong ? 1 : 0);
