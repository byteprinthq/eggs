<?php

// What tests/run.sh needs on a panel, and taking it away again: four games (eggs), two people and a server of its own.
// Usage, inside the panel: php fixtures.php make <run> | remove <run>. Only what this run made is removed; what was made stands in /tmp/<run>.json.
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use SwitchGame\Change;
use SwitchGame\Game;
use SwitchGame\Kept;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[, $do, $run] = $argv + [null, '', ''];
preg_match('/^eggsrun[0-9a-f]{6}$/D', $run) === 1 || exit(2);
$file = "/tmp/$run.json";

if ($do === 'make') {
    $made = ['eggs' => [], 'users' => [], 'games' => Game::query()->pluck('id')->all()];
    $keep = function () use (&$made, $file): void {
        file_put_contents($file, json_encode($made));
    };
    $keep();
    $base = Egg::query()->where('name', 'Test game')->firstOrFail();
    $admin = User::query()->where('root_admin', true)->orderBy('id')->firstOrFail();
    $eggs = [
        'Harbour Race' => "echo \"Harbour Race \$TRACK\" > /mnt/server/0-installed.txt\n",
        'Deep Forest' => "echo forest > /mnt/server/1-installed.txt\n",
        'Broken Tower' => "true\n",
        'Empty Shore' => "exit 1\n",
        'Slow Desert' => "sleep 150\necho desert > /mnt/server/2-installed.txt\n",
    ];
    foreach ($eggs as $name => $script) {
        if (Egg::query()->where('name', $name)->exists()) {
            continue;
        }
        $egg = $base->replicate(['uuid']);
        // An installer runs as root, as in real eggs; the image of the test game does not. The one of Broken Tower does not exist, so it cannot run at all.
        $image = $name === 'Broken Tower' ? 'byteprint.invalid/none:1' : 'ghcr.io/pelican-eggs/installers:alpine';
        $egg->forceFill(['uuid' => (string) Str::uuid(), 'name' => $name, 'script_install' => "#!/bin/ash\n$script", 'script_container' => $image, 'script_entry' => 'ash'])->save();
        $made['eggs'][] = $egg->id;
        $keep();
        if ($name === 'Harbour Race') {
            foreach (['ADMIN_PASSWORD' => ['change-me', 'required|string|min:6|max:64'], 'TRACK' => ['south', 'required|string|max:20'], 'QUERY_PORT' => ['27015', 'required|integer'],
                'HIDDEN' => ['1', 'required|string|max:20', false, false], 'LOCKED' => ['1', 'required|string|max:20', true, false]] as $key => $one) {
                [$default, $rules, $see, $edit] = $one + [2 => true, 3 => true];
                EggVariable::query()->create(['egg_id' => $egg->id, 'name' => $key, 'description' => '', 'env_variable' => $key, 'default_value' => $default, 'user_viewable' => $see, 'user_editable' => $edit, 'rules' => $rules]);
            }
        }
    }
    // "mira" is named by live-odd.php, the other one is anybody without a right.
    foreach (['mira', "$run-person"] as $name) {
        if (User::query()->where('username', $name)->exists()) {
            continue;
        }
        $user = app(Pterodactyl\Contracts\Users\CreatesUsers::class)->create(['username' => $name, 'email' => "$name-$run@example.invalid", 'name_first' => 'Eggs', 'name_last' => 'Run', 'password' => Str::random(40), 'root_admin' => false]);
        $made['users'][] = $user->id;
        $keep();
    }
    $port = Allocation::query()->whereNull('server_id')->orderByDesc('port')->firstOrFail();
    $server = app(CreatesServers::class)->create(['name' => $run, 'description' => '', 'owner_id' => $admin->id, 'egg_id' => $base->id, 'image' => (string) array_values($base->docker_images)[0], 'startup' => $base->startup, 'environment' => [],
        'memory' => 512, 'swap' => 0, 'disk' => 2000, 'io' => 500, 'cpu' => 100, 'oom_disabled' => false, 'database_limit' => 0, 'allocation_limit' => 5, 'backup_limit' => 5, 'allocation_id' => $port->id]);
    for ($n = 0; $n < 240 && Server::query()->whereKey($server->id)->value('status') !== null; $n++) {
        usleep(500_000);
    }
    exit(Server::query()->whereKey($server->id)->value('status') === null ? 0 : 1);
}

$made = is_file($file) ? json_decode((string) file_get_contents($file), true) : ['eggs' => [], 'users' => [], 'games' => null];
foreach (Server::query()->where('name', $run)->get() as $server) {
    Change::query()->where('server_id', $server->id)->delete();
    Kept::query()->where('server_id', $server->id)->delete();
    foreach (Pterodactyl\Models\Backup::query()->where('server_id', $server->id)->get() as $backup) {
        rescue(fn () => app(Pterodactyl\Contracts\Backups\DeletesBackups::class)->delete($backup));
    }
    app(DeletesServers::class)->withForce()->delete($server);
}
// The offers the parts made for our games, and for the games that were there before only what is new.
$games = Game::query()->whereIn('egg_id', $made['eggs'])->get();
if (is_array($made['games'])) {
    $games = $games->merge(Game::query()->whereNotIn('id', $made['games'])->whereIn('egg_id', Egg::query()->whereIn('name', ['Test game'])->select('id'))->get());
}
$games->each->delete();
Egg::query()->whereIn('id', $made['eggs'])->get()->each->delete();
User::query()->whereIn('id', $made['users'])->get()->each->delete();
@unlink($file);
