<?php

// Every route, asked as nobody, a stranger, a person with and without the right, and an administrator, and with wrong input.
// Nothing is left behind: the database is rolled back and no work is started.
// Usage, inside a panel with the extension: php ask.php <name of a server that is off> <name of an egg to switch to, with a variable people may change>
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use SwitchGame\Change;
use SwitchGame\Game;
use SwitchGame\Kept;

// Its pictures are taken away again.
register_shutdown_function(fn () => array_map(unlink(...), array_filter(glob(sys_get_temp_dir().'/eggsx*') ?: [], fn (string $one) => is_file($one) && ! str_contains(basename($one), '-'))));
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
$server = Server::query()->where('name', $argv[1] ?? '')->firstOrFail();
$egg = Egg::query()->where('name', $argv[2] ?? '')->firstOrFail();
$admin = User::query()->where('root_admin', true)->firstOrFail();
$person = User::query()->where('root_admin', false)->whereKeyNot($server->owner_id)->firstOrFail();
DB::beginTransaction();
Subuser::query()->where(['user_id' => $person->id, 'server_id' => $server->id])->delete();
Queue::fake();
Cache::setDefaultDriver('array');
config(['cache.limiter' => 'array']);

$last = null;
$ask = function (?User $user, string $how, string $path, array $body = [], array $files = []) use ($app, $kernel, $server, &$last): string {
    $full = str_starts_with($path, '/api/') ? $path : "/api/client/servers/$server->uuid/extensions/eggs$path";
    $r = $files === []
        ? Request::create($full, $how, $how === 'GET' ? $body : [], server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $how === 'GET' ? null : json_encode((object) $body))
        : Request::create($full, $how, $body, files: $files, server: ['HTTP_ACCEPT' => 'application/json']);
    $app->instance('request', $r);
    $app['auth']->forgetGuards();
    if ($user) { $app['auth']->guard('web')->setUser($user->fresh()); }
    $a = $kernel->handle($r);
    $last = json_decode((string) $a->getContent(), true);

    return $a->getStatusCode().' '.substr((string) $a->getContent(), 0, 300);
};
$wrong = $asked = 0;
$see = function (string $name, string $want, string $got) use (&$wrong, &$asked): void {
    $asked++;
    if (! str_starts_with($got, $want)) { $wrong++; echo "WRONG $name: wanted $want, got $got\n"; }
};
$fact = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n"; }
};

// The owner's side.
$offers = '/api/admin/extensions/eggs';
foreach ([['GET', '/games'], ['POST', '/games'], ['PUT', '/games/1'], ['DELETE', '/games/1'], ['POST', '/games/1/picture'], ['DELETE', '/games/1/picture'], ['GET', '/changes'], ['GET', '/kept'], ['POST', '/changes/1/release']] as [$how, $path]) {
    $see("nobody $how admin $path", '401', $ask(null, $how, $offers.$path));
    $see("person $how admin $path", '403', $ask($person, $how, $offers.$path));
}
Game::query()->where('egg_id', $egg->id)->delete();
$see('egg that is not there', '422', $ask($admin, 'POST', "$offers/games", ['eggs' => [999999]]));
$see('no egg', '422', $ask($admin, 'POST', "$offers/games", ['eggs' => []]));
$see('offer an egg', '200', $ask($admin, 'POST', "$offers/games", ['eggs' => [$egg->id]]));
$game = Game::query()->where('egg_id', $egg->id)->firstOrFail();
$fact('it starts hidden', false, (bool) $game->shown);
$ask($admin, 'POST', "$offers/games", ['eggs' => [$egg->id]]);
$fact('the same egg once', 1, Game::query()->where('egg_id', $egg->id)->count());
$form = ['shown' => true, 'name' => 'Night Race', 'text' => 'Fast cars.', 'kind' => 'Racing', 'drawing' => 'stadium', 'memory' => 0, 'disk' => 0, 'ports' => [], 'asked' => [], 'hidden' => [], 'only' => []];
$see('save a game', '200', $ask($admin, 'PUT', "$offers/games/$game->id", $form));
foreach (['memory' => -1, 'drawing' => 'nothing', 'asked' => ['NOT_THERE'], 'hidden' => ['NOT_THERE'], 'only' => [999999], 'name' => str_repeat('x', 61), 'ports' => [['name' => '', 'variable' => null, 'offset' => null]]] as $key => $value) {
    $see("a wrong $key", '422', $ask($admin, 'PUT', "$offers/games/$game->id", [$key => $value] + $form));
}
$see('two ports at one place', '422', $ask($admin, 'PUT', "$offers/games/$game->id", ['ports' => [['name' => 'a', 'variable' => null, 'offset' => 1], ['name' => 'b', 'variable' => null, 'offset' => 1]]] + $form));
$see('a game that is not there', '404', $ask($admin, 'PUT', "$offers/games/999999", $form));
$image = function (int $w, int $h): UploadedFile { $i = imagecreatetruecolor($w, $h); $p = tempnam('/tmp', 'eggsx').'.png'; imagepng($i, $p); return new UploadedFile($p, 'a.png', 'image/png', null, true); };
$see('a picture', '200', $ask($admin, 'POST', "$offers/games/$game->id/picture", [], ['picture' => $image(320, 200)]));
$picture = $last['picture'] ?? null;
$fact('it has an address', true, is_string($picture));
$see('people see it', '200', $ask($person, 'GET', "/api/client/extensions/eggs/pictures/$game->id"));
$see('nobody does not', '401', $ask(null, 'GET', "/api/client/extensions/eggs/pictures/$game->id"));
Game::query()->whereKey($game->id)->update(['shown' => false]);
$see('of a hidden game people see none', '404', $ask($person, 'GET', "/api/client/extensions/eggs/pictures/$game->id"));
$see('the owner does', '200', $ask($admin, 'GET', "/api/client/extensions/eggs/pictures/$game->id"));
Game::query()->whereKey($game->id)->update(['shown' => true]);
// 24 million pixels in a file of a few bytes: judged by its first lines, before anything is opened.
$chunk = fn (string $name, string $data): string => pack('N', strlen($data)).$name.$data.pack('N', crc32($name.$data));
file_put_contents($wide = tempnam(sys_get_temp_dir(), 'eggsx'), "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 6000, 4000, 8, 2, 0, 0, 0)).$chunk('IDAT', gzcompress(str_repeat("\0", 100))).$chunk('IEND', ''));
$see('a picture that would fill the memory', '422', $ask($admin, 'POST', "$offers/games/$game->id/picture", [], ['picture' => new UploadedFile($wide, 'a.png', 'image/png', null, true)]));
$fact('because of its size', 'picture_size', $last['stop'] ?? null);
$see('a tiny picture', '422', $ask($admin, 'POST', "$offers/games/$game->id/picture", [], ['picture' => $image(20, 20)]));
$text = tempnam('/tmp', 'eggsx'); file_put_contents($text, '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>');
$see('no picture at all', '422', $ask($admin, 'POST', "$offers/games/$game->id/picture", [], ['picture' => new UploadedFile($text, 'a.png', 'image/png', null, true)]));
$see('without a picture again', '200', $ask($admin, 'DELETE', "$offers/games/$game->id/picture"));
$see('no picture', '404', $ask($person, 'GET', "/api/client/extensions/eggs/pictures/$game->id"));

// The page of a server.
$reads = ['/', '/room', '/ports'];
$wish = ['game' => $game->id, 'files' => 'keep', 'start' => false];
$writes = [['POST', '/plan', $wish], ['POST', '/changes', $wish], ['POST', '/cancel', []], ['DELETE', '/kept/1', []], ['POST', '/ports', []], ['PUT', '/ports/1', ['notes' => 'x']], ['DELETE', '/ports/1', []], ['GET', '/ports/look', ['port' => 1]]];
foreach ($reads as $path) { $see("nobody $path", '401', $ask(null, 'GET', $path)); $see("stranger $path", '404', $ask($person, 'GET', $path)); $see("admin $path", '200', $ask($admin, 'GET', $path)); }
foreach ($writes as [$how, $path, $body]) { $see("nobody $how $path", '401', $ask(null, $how, $path, $body)); $see("stranger $how $path", '404', $ask($person, $how, $path, $body)); }
$sub = Subuser::query()->forceCreate(['user_id' => $person->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect']]);
$with = function (string ...$rights) use ($sub): void { $sub->forceFill(['permissions' => ['websocket.connect', ...$rights]])->save(); };
foreach ($reads as $path) { $see("without the right $path", '403', $ask($person, 'GET', $path)); }
$with('ext.eggs.view');
$see('may look', '200', $ask($person, 'GET', '/'));
$fact('is told that it may not switch', [false, false, false], [$last['can_switch'], $last['can_delete'], $last['can_ports']]);
$fact('sees the game', true, in_array($game->id, array_column($last['games'], 'id'), true));
$see('no ports without the right', '403', $ask($person, 'GET', '/ports'));
foreach ($writes as [$how, $path, $body]) { $see("may only look $how $path", '403', $ask($person, $how, $path, $body)); }
$with('ext.eggs.view', 'ext.eggs.switch');
$see('plan without the other rights', '200', $ask($person, 'POST', '/plan', $wish));
$fact('missing rights are named', [], array_diff(['file.update', 'startup.update', 'settings.reinstall'], $last['rights']));
$see('start without them', '403', $ask($person, 'POST', '/changes', $wish));
$with('ext.eggs.view', 'ext.eggs.switch', 'file.update', 'startup.update', 'settings.reinstall');
$see('delete files without the right', '403', $ask($person, 'POST', '/changes', ['files' => 'empty', 'sure' => true] + $wish));
$fact('nothing started', 0, Change::query()->where('server_id', $server->id)->where('status', 'running')->count());

// Wrong wishes.
$ask($admin, 'POST', '/plan', $wish);
$asks = $last['variables'];
$good = [];
foreach ($asks as $one) { if ($one['key'] === 'ADMIN_PASSWORD') { $good['ADMIN_PASSWORD'] = 'only-a-test'; } }
$wish['variables'] = $good;
$closed = $egg->variables->first(fn ($one): bool => ! $one->user_viewable);
$locked = $egg->variables->first(fn ($one): bool => $one->user_viewable && ! $one->user_editable);
$fact('hidden variables are not in the form', [], array_intersect(array_column($asks, 'key'), array_filter([$closed?->env_variable, $locked?->env_variable])));
foreach (array_filter([$closed, $locked]) as $one) { $see("setting $one->env_variable", '4', $ask($admin, 'POST', '/changes', ['variables' => $good + [$one->env_variable => 'mine']] + $wish)); }
$see('a value that breaks its rule', '422', $ask($admin, 'POST', '/changes', ['variables' => ['ADMIN_PASSWORD' => 'x']] + $wish));
$see('an unknown image', '4', $ask($admin, 'POST', '/changes', ['image' => 'evil/image:1'] + $wish));
$see('an unknown way with files', '422', $ask($admin, 'POST', '/changes', ['files' => 'burn'] + $wish));
$see('delete without saying so', '4', $ask($admin, 'POST', '/changes', ['files' => 'empty'] + $wish));
$see('no game', '422', $ask($admin, 'POST', '/plan', []));
$see('a kept game of nobody', '4', $ask($admin, 'POST', '/plan', ['kept' => 999999]));
$fact('still nothing started', 0, Change::query()->where('server_id', $server->id)->where('status', 'running')->count());
$game->refresh()->forceFill(['shown' => false])->save();
$see('a hidden game', '4', $ask($admin, 'POST', '/plan', $wish));
$see('starting a hidden game', '4', $ask($admin, 'POST', '/changes', $wish));
$game->forceFill(['shown' => true, 'only' => [999999]])->save();
$see('a game for other servers', '4', $ask($admin, 'POST', '/changes', $wish));
$game->forceFill(['only' => [], 'memory' => $server->memory + 1])->save();
$see('a game that is too large', '4', $ask($admin, 'POST', '/changes', $wish));
$game->forceFill(['memory' => 0])->save();
// A game somebody else keeps.
$other = Server::query()->whereKeyNot($server->id)->firstOrFail();
$theirs = Kept::query()->create(['server_id' => $other->id, 'egg_id' => $egg->id, 'state' => 'kept', 'folder' => '.games/theirs', 'name' => 'Theirs', 'startup' => 'x', 'image' => 'x', 'variables' => []]);
$see('going back to theirs', '4', $ask($admin, 'POST', '/changes', ['kept' => $theirs->id, 'files' => 'keep']));
$see('deleting theirs', '4', $ask($admin, 'DELETE', "/kept/$theirs->id"));
$fact('it is still kept', 'kept', $theirs->fresh()->state);

// Ports of others and of nobody.
$foreign = Allocation::query()->whereNotNull('server_id')->where('server_id', '!=', $server->id)->firstOrFail();
$see('note at a foreign port', '404', $ask($admin, 'PUT', "/ports/$foreign->id", ['notes' => 'mine']));
$see('give a foreign port', '404', $ask($admin, 'DELETE', "/ports/$foreign->id"));
$see('give the main port', '4', $ask($admin, 'DELETE', "/ports/$server->allocation_id"));
$see('wish for a foreign port', '4', $ask($admin, 'POST', '/ports', ['port' => $foreign->port]));
$fact('it still belongs to its server', $foreign->server_id, $foreign->fresh()->server_id);
$see('a port that is none', '422', $ask($admin, 'POST', '/ports', ['port' => 70000]));
$see('one more port', '200', $ask($admin, 'POST', '/ports', []));
$new = $server->allocations()->where('port', $last['port'])->firstOrFail();
$see('a note', '200', $ask($admin, 'PUT', "/ports/$new->id", ['notes' => 'Map']));
$see('a long note', '422', $ask($admin, 'PUT', "/ports/$new->id", ['notes' => str_repeat('x', 256)]));
$see('give it back', '200', $ask($admin, 'DELETE', "/ports/$new->id"));
$fact('it is free and has no note', [null, null], [$new->fresh()->server_id, $new->fresh()->notes]);
$server->forceFill(['allocation_limit' => $server->allocations()->count()])->save();
$see('above the limit', '4', $ask($admin, 'POST', '/ports', []));

// Whether the install script runs, groups that are kept apart and the waiting time.
$start = function (array $more = []) use ($ask, $admin, $wish, $server, &$last): array {
    Change::query()->where('server_id', $server->id)->delete();
    Kept::query()->where('server_id', $server->id)->delete();
    $ask($admin, 'POST', '/changes', $more + $wish);

    return Change::query()->where('server_id', $server->id)->latest('id')->first()?->steps ?? [];
};
$fact('the install script runs as before', true, in_array('install', $start(), true));
$see('a wrong choice', '422', $ask($admin, 'PUT', "$offers/games/$game->id", ['install' => 'sometimes'] + $form));
$see('never', '200', $ask($admin, 'PUT', "$offers/games/$game->id", ['install' => 'never'] + $form));
$see('a page from before the update keeps it', '200', $ask($admin, 'PUT', "$offers/games/$game->id", $form));
$fact('kept', 'never', $game->fresh()->install);
$fact('never: not run, whatever is asked', false, in_array('install', $start(['install' => true]), true));
$game->fresh()->forceFill(['install' => 'person'])->save();
$fact('the person says no', false, in_array('install', $start(['install' => false]), true));
$fact('the person says nothing: it runs', true, in_array('install', $start(), true));
$game->fresh()->forceFill(['install' => 'always'])->save();
$fact('always: the person cannot leave it out', true, in_array('install', $start(['install' => false]), true));
Change::query()->where('server_id', $server->id)->delete();
Kept::query()->where('server_id', $server->id)->delete();

$settings = new \Pterodactyl\Services\Extensions\ExtensionSettings('eggs');
$offered = function () use ($ask, $admin, $game, &$last): bool {
    $ask($admin, 'GET', '/');

    return in_array($game->id, array_column($last['games'], 'id'), true);
};
$settings->set('within', true);
$fact('a server without a group does not enter one', false, $offered());
$game->fresh()->forceFill(['kind' => null])->save();
$fact('a game without a group is there', true, $offered());
$own = Game::query()->firstOrCreate(['egg_id' => $server->egg_id]);
$own->forceFill(['kind' => ' racing'])->save();
$fact('a server with a group stays in it', false, $offered());
$game->fresh()->forceFill(['kind' => 'Racing'])->save();
$fact('the same group, however it is typed', true, $offered());
$settings->forget('within');
$own->delete();

$settings->set('wait', 60);
$done = Change::query()->create(['server_id' => $server->id, 'user_name' => 'x', 'kind' => 'switch', 'files' => 'keep', 'status' => 'done', 'moved' => true, 'steps' => [], 'step' => 'start', 'from_name' => 'a', 'to_name' => 'b', 'data' => [], 'finished_at' => now()->subMinutes(5)]);
$see('planning while it waits', '200', $ask($admin, 'POST', '/plan', $wish));
$fact('says that it waits, and until when', [true, true], [in_array('wait', $last['stops'], true), is_string($last['wait'])]);
$see('starting while it waits', '4', $ask($admin, 'POST', '/changes', $wish));
$fact('because of the waiting', 'wait', $last['stop'] ?? null);
$done->forceFill(['finished_at' => now()->subMinutes(61)])->save();
$fact('the time is over', true, Change::waits($server) === null);
$done->forceFill(['finished_at' => now(), 'status' => 'cancelled', 'moved' => false])->save();
$fact('a change that moved nothing costs no time', true, Change::waits($server) === null);
$settings->forget('wait');
Change::query()->where('server_id', $server->id)->delete();
Kept::query()->where('server_id', $server->id)->delete();

// A change that runs.
$see('start', '200', $ask($admin, 'POST', '/changes', $wish));
$change = Change::runningOn($server);
$fact('it runs', true, $change !== null);
$fact('values are not in the answer', false, str_contains(json_encode($last), 'only-a-test'));
$fact('nor readable in the database', false, str_contains((string) DB::table('eggsx_changes')->where('id', $change->id)->value('data'), 'only-a-test'));
$see('a second one', '409', $ask($admin, 'POST', '/changes', $wish));
$fact('there is one', 1, Change::query()->where('server_id', $server->id)->where('status', 'running')->count());
$see('ports meanwhile', '4', $ask($admin, 'POST', '/ports', []));

// Whatever else could disturb it is refused with a sentence, for the owner of the panel too.
$still = (string) trans('ext-eggs::settings.still');
$fact('there is a sentence', false, str_contains($still, '::'));
$base = "/api/client/servers/$server->uuid";
$backup = Backup::query()->forceCreate(['server_id' => $server->id, 'uuid' => (string) Str::uuid(), 'name' => 'older', 'ignored_files' => '[]', 'disk' => 'wings', 'is_successful' => true, 'is_locked' => false, 'completed_at' => now()]);
$schedule = Schedule::query()->forceCreate(['server_id' => $server->id, 'name' => 'nightly', 'cron_day_of_week' => '*', 'cron_month' => '*', 'cron_day_of_month' => '*', 'cron_hour' => '*', 'cron_minute' => '*', 'is_active' => true, 'is_processing' => false, 'only_when_online' => false, 'next_run_at' => now()->subMinute()]);
$schedule->tasks()->forceCreate(['schedule_id' => $schedule->id, 'sequence_id' => 1, 'action' => 'power', 'payload' => 'start', 'time_offset' => 0, 'continue_on_failure' => false]);
foreach ([
    ['POST', '/power', ['signal' => 'start']], ['POST', '/command', ['command' => 'say hi']], ['POST', '/backups', ['name' => 'by hand']], ['POST', "/backups/$backup->uuid/restore", ['truncate' => true]], ['DELETE', "/backups/$backup->uuid", []],
    ['GET', '/files/upload', []], ['POST', '/files/delete', ['root' => '/', 'files' => ['a']]], ['PUT', '/files/rename', ['root' => '/', 'files' => [['from' => 'a', 'to' => 'b']]]], ['POST', '/files/create-folder', ['root' => '/', 'name' => 'a']],
    ['PUT', '/startup/variable', ['key' => 'A', 'value' => 'b']], ['POST', '/settings/reinstall', []], ['PUT', '/settings/docker-image', ['docker_image' => 'x']], ['POST', '/network/allocations', []], ['POST', "/schedules/$schedule->id/execute", []],
] as [$how, $path, $body]) {
    $see("$how $path meanwhile", '400', $ask($admin, $how, $base.$path, $body));
    $fact("and why, $path", $still, $last['errors'][0]['detail'] ?? null);
}
$see('looking at files goes on', '200', $ask($admin, 'GET', "$base/backups"));
$fact('a stranger learns nothing', '404', substr($ask(User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => 'nobody', 'email' => 'nobody@example.test', 'name_first' => 'N', 'name_last' => 'O', 'password' => 'x', 'language' => 'en', 'root_admin' => false]), 'POST', "$base/power", ['signal' => 'start']), 0, 3));
// From the admin area, the application API, a job or another extension.
$try = function (Closure $what): ?string { try { $what(); } catch (Pterodactyl\Exceptions\DisplayException $no) { return $no->getMessage(); } catch (Throwable $other) { return $other::class.': '.$other->getMessage(); } return null; };
$sees = $server->fresh();
$fact('power', $still, $try(fn () => $app->make(Pterodactyl\Contracts\Servers\SendsServerPower::class)->send($sees, 'start')));
$fact('reinstall', $still, $try(fn () => $app->make(Pterodactyl\Contracts\Servers\ReinstallsServers::class)->reinstall($sees)));
$fact('another egg', $still, $try(fn () => $app->make(Pterodactyl\Contracts\Servers\ChangesServerEgg::class)->change($sees, $egg)));
$fact('a backup', $still, $try(fn () => $app->make(Pterodactyl\Contracts\Backups\InitiatesBackups::class)->setIgnoredFiles([])->setIsLocked(false)->initiate($sees, 'x', true)));
$fact('a restore', $still, $try(fn () => $app->make(Pterodactyl\Contracts\Backups\RestoresBackups::class)->restore($sees, $backup, $admin, true)));
$fact('a schedule by hand', $still, $try(fn () => $app->make(Pterodactyl\Contracts\Schedules\ProcessesSchedules::class)->process($schedule, true)));
$due = (string) $schedule->fresh()->next_run_at;
$fact('a schedule by the clock waits', null, $try(fn () => $app->make(Pterodactyl\Contracts\Schedules\ProcessesSchedules::class)->process($schedule->fresh())));
$fact('and stays due', [false, $due], [(bool) $schedule->fresh()->is_processing, (string) $schedule->fresh()->next_run_at]);
$fact('no job was started', 0, count(Queue::pushed(Pterodactyl\Jobs\Schedule\RunTaskJob::class)));
// It cannot be removed in the middle.
$fact('removing is refused', (string) trans('ext-eggs::settings.removing'), (function (): ?string { try { event(new Pterodactyl\Events\Extensions\ExtensionRemoving(app(Pterodactyl\Services\Extensions\ExtensionRepository::class)->discovered()->get('eggs'))); } catch (Pterodactyl\Exceptions\Extensions\InvalidExtensionException $no) { return $no->getMessage(); } return null; })());
$fact('the tables are there', true, Illuminate\Support\Facades\Schema::hasTable('eggsx_changes'));

// Which games wait where.
$see('the owner sees all kept games', '200', $ask($admin, 'GET', "$offers/kept"));
$fact('with their place', ['.games/theirs'], array_column(array_filter($last['kept'], fn (array $one): bool => $one['name'] === 'Theirs'), 'folder'));

// Released by the owner: written down.
$change->forceFill(['undoing' => true, 'step' => 'install', 'data' => ['installing' => time() - 7200] + $change->fresh()->data])->save();
DB::table('servers')->where('id', $server->id)->update(['installed_at' => null]);
$released = fn (): int => Pterodactyl\Models\ActivityLog::query()->where('event', 'server:eggs.release')->count();
$before = $released();
$see('release', '200', $ask($admin, 'POST', "$offers/changes/$change->id/release"));
$fact('it is in the log', 1, $released() - $before);
$change->forceFill(['undoing' => false, 'step' => 'stop'])->save();
DB::table('servers')->where('id', $server->id)->update(['status' => null]);
$running = "/api/client/extensions/eggs/running/$server->uuid";
$see('running, admin', '200', $ask($admin, 'GET', $running));
$see('running, nobody', '401', $ask(null, 'GET', $running));
$with('websocket.connect');
$see('running, without the right', '403', $ask($person, 'GET', $running));
$see('cancel, without the right', '403', $ask($person, 'POST', "$running/cancel"));
$sub->delete();
$see('running, stranger', '404', $ask($person, 'GET', $running));
$see('cancel', '200', $ask($admin, 'POST', '/cancel'));
$fact('the wish is written down', true, (bool) $change->fresh()->cancel);

// The notice about the licence goes by itself, once somebody said yes to it.
$old = $change->replicate();
$old->forceFill(['status' => 'done', 'note' => 'eula', 'finished_at' => now()])->save();
$files = Pterodactyl\Facades\Daemon::server($server)->files();
$note = function () use ($ask, $admin, &$last): ?string { $ask($admin, 'GET', ''); return $last['history'][0]['note']; };
$fact('the licence is still waited for', 'eula', $note());
$files->putContent('/eula.txt', "#By changing the setting below to TRUE\neula=false\n");
$fact('a no is no yes', 'eula', $note());
$files->putContent('/eula.txt', "eula=true\n");
$fact('gone once accepted', null, $note());
$fact('and for good', null, $old->fresh()->note);
$files->deleteFiles('/', ['eula.txt']);
$old->delete();
// A server that runs has had its yes too, whatever eula.txt says: the person may have answered in the console, or the game asks nothing.
$old = $change->replicate();
$old->forceFill(['status' => 'done', 'note' => 'eula', 'finished_at' => now()])->save();
$real = Pterodactyl\Facades\Daemon::getFacadeRoot();
$node = new class { public object $real; public string $state = 'offline';
    public function server(mixed $server): object {
        return new class($this->real->server($server), $this->state) {
            public function __construct(private object $inner, private string $state) {}
            public function __call(string $name, array $with): mixed { return $this->inner->$name(...$with); }
            public function details(): array { return ['state' => $this->state]; }
        };
    }
};
$node->real = $real;
Pterodactyl\Facades\Daemon::swap($node);
$fact('a server that is off still waits', 'eula', $note());
$node->state = 'running';
$fact('gone once the server runs', null, $note());
$fact('and for good too', null, $old->fresh()->note);
Pterodactyl\Facades\Daemon::swap($real);
$old->delete();

// Suspended between the look at the server and the moment the installation begins: the suspension stays.
$old = Pterodactyl\Models\Server::query()->findOrFail($server->id);
Pterodactyl\Models\Server::query()->whereKey($server->id)->toBase()->update(['status' => 'suspended']);
$steps = (new ReflectionClass(SwitchGame\Steps::class))->newInstanceWithoutConstructor();
$said = null;
try {
    (function () use ($old): void {
        $this->server = $old;
        $this->reinstall = new class implements Pterodactyl\Contracts\Servers\ReinstallsServers
        {
            public function reinstall(Pterodactyl\Models\Server $server): Pterodactyl\Models\Server
            {
                $server->fill(['status' => 'installing'])->save();

                return $server;
            }
        };
        method_exists($this, 'beginInstalling') ? $this->beginInstalling() : $this->reinstall->reinstall($this->server);
    })->call($steps);
} catch (SwitchGame\Refused $no) {
    $said = $no->getMessage();
}
$fact('a suspension of this very moment stays', ['suspended', 'suspended'], [$said, Pterodactyl\Models\Server::query()->whereKey($server->id)->value('status')]);
Pterodactyl\Models\Server::query()->whereKey($server->id)->toBase()->update(['status' => null]);

// A suspended server, and one the owner closed.
$change->forceFill(['status' => 'cancelled'])->save();
$server->forceFill(['status' => 'suspended'])->save();
$see('suspended', '4', $ask($person, 'POST', '/changes', $wish));
$fact('nothing started there', null, Change::runningOn($server));
$server->forceFill(['status' => null])->save();
(new Pterodactyl\Services\Extensions\ExtensionSettings('eggs'))->fields($server)->set('closed', true);
foreach ([['/plan', $wish], ['/changes', $wish], ['/plan', ['kept' => 999999]]] as [$path, $body]) {
    $see("a server the owner closed, $path", '409', $ask($admin, 'POST', $path, $body));
    $fact('and it is said so', 'closed', $last['stop'] ?? null);
}

DB::rollBack();
echo $wrong === 0 ? "$asked asked, all as wanted\n" : "$wrong of $asked wrong\n";
exit($wrong === 0 ? 0 : 1);
