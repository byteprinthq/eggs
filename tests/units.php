<?php

// The parts that decide, without a node. Nothing is written for good: the database is rolled back.
// Usage, inside a panel with the extension: php units.php <name of a server>
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use SwitchGame\Change;
use SwitchGame\Closed\Door;
use SwitchGame\Game;
use SwitchGame\Kept;
use SwitchGame\Offers;
use SwitchGame\Ports;
use SwitchGame\Refused;
use SwitchGame\Rules;
use SwitchGame\Variables;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$wrong = $asked = 0;
$is = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n"; }
};
$refused = function (Closure $try): ?string { try { $try(); } catch (Refused $why) { return $why->getMessage(); } catch (ValidationException) { return 'invalid'; } return null; };

// Which ports people may have.
foreach ([['', 25565, true], ['25565-25600', 25565, true], ['25565-25600', 25600, true], ['25565-25600', 25601, false], ['25565-25600, 27015', 27015, true], ['25565-25600, 27015', 27016, false]] as [$range, $port, $want]) {
    $is("port $port in '$range'", $want, Rules::inRange($port, $range));
}

// The folder of ours, however it is written.
foreach (['/.games' => 'closed', '.games/3/x' => 'closed', '//.games//3' => 'closed', '/a/../.games' => 'closed', '/./.games' => 'closed', '/.gamesx' => null, '/a/.games' => null, '/world' => null, '/' => null, '/..//.games' => 'closed'] as $path => $want) {
    $got = null;
    try { Door::check((string) $path); } catch (Throwable) { $got = 'closed'; }
    $is("path $path", $want, $got);
}

// Values.
$variable = fn (string $env, string $default, string $rules, bool $see = true, bool $edit = true): EggVariable => (new EggVariable)->forceFill(['name' => $env, 'description' => '', 'env_variable' => $env, 'default_value' => $default, 'user_viewable' => $see, 'user_editable' => $edit, 'rules' => $rules]);
$egg = (new Egg)->forceFill(['id' => 1, 'name' => 'x']);
$egg->setRelation('variables', new Illuminate\Database\Eloquent\Collection([
    $variable('NAME', 'world', 'required|string|max:10'), $variable('ADMIN_PASSWORD', 'secret-default', 'required|string'), $variable('FAST', '0', 'required|boolean'), $variable('SKY', 'sun', 'required|in:sun,rain'),
    $variable('PLAYERS', '20', 'required|integer|between:1,100'), $variable('INNER', '', 'required|string', false, false), $variable('FIXED', 'x', 'required|string', true, false), $variable('PORT', '1', 'required|integer'),
]));
$game = (new Game)->forceFill(['ports' => [['name' => 'a', 'variable' => 'PORT', 'offset' => null]], 'asked' => ['NAME'], 'hidden' => ['FAST'], 'only' => []]);
$form = array_column(Variables::form($egg, $game), null, 'key');
$is('only what may be changed', ['NAME', 'ADMIN_PASSWORD', 'SKY', 'PLAYERS'], array_keys($form));
$is('a secret stays here', ['', true, true], [$form['ADMIN_PASSWORD']['value'], $form['ADMIN_PASSWORD']['secret'], $form['ADMIN_PASSWORD']['set']]);
$is('kinds', ['text', 'choice', 'number'], [$form['NAME']['kind'], $form['SKY']['kind'], $form['PLAYERS']['kind']]);
$is('limits of a number', [1, 100], [$form['PLAYERS']['min'], $form['PLAYERS']['max']]);
$is('what is asked', [true, false], [$form['NAME']['asked'], $form['SKY']['asked']]);
$is('what is missing', ['INNER'], Variables::missing($egg, $game));
$is('only what differs', ['NAME' => 'moon'], Variables::check($egg, $game, ['NAME' => 'moon', 'SKY' => 'sun']));
foreach (['INNER', 'FIXED', 'FAST', 'PORT', 'NOT_THERE'] as $key) { $is("nobody sets $key", 'value', $refused(fn () => Variables::check($egg, $game, [$key => '1']))); }
$is('too long', 'invalid', $refused(fn () => Variables::check($egg, $game, ['NAME' => 'much-too-long'])));
$is('not a choice', 'invalid', $refused(fn () => Variables::check($egg, $game, ['SKY' => 'snow'])));

// What is a secret.
foreach (['RCON_PW' => true, 'SERVER_PASS' => true, 'STEAM_KEY' => true, 'AUTH_TOKEN' => true, 'RCON' => true, 'ADMINPASS' => true, 'GSLT' => true, 'PASSWORD' => true, 'RCON_PORT' => false, 'BYPASS_CHECK' => false, 'KEYBOARD' => false, 'MONKEYS' => false, 'NAME' => false, 'COMPASS' => false] as $key => $want) {
    $of = (new Egg)->forceFill(['id' => 1, 'name' => 'x'])->setRelation('variables', new Illuminate\Database\Eloquent\Collection([$variable($key, 'value', 'required|string')]));
    $is("secret: $key", [$want, $want ? '' : 'value'], [Variables::form($of, (new Game)->forceFill(['ports' => [], 'asked' => [], 'hidden' => []]))[0]['secret'], Variables::form($of, (new Game)->forceFill(['ports' => [], 'asked' => [], 'hidden' => []]))[0]['value']]);
}

// Ports.
$server = Server::query()->where('name', $argv[1] ?? '')->firstOrFail();
DB::beginTransaction();
$main = $server->allocation;
Allocation::query()->where('server_id', $server->id)->whereKeyNot($main->id)->update(['server_id' => null]);
// Ports far away from all others, on an address of their own.
$make = fn (int $port, ?int $of = null): Allocation => Allocation::query()->forceCreate(['node_id' => $server->node_id, 'ip' => '10.9.8.7', 'port' => $port, 'server_id' => $of]);
[$a, $b, $c, $d] = [$make(1000, $server->id), $make(1001), $make(1002), $make(1005)];
$server->forceFill(['allocation_id' => $a->id, 'allocation_limit' => 4])->save();
$main->forceFill(['server_id' => null])->save();
$server = $server->fresh();
$need = fn (?int $offset = null, string $name = 'x'): array => ['name' => $name, 'variable' => null, 'offset' => $offset];
$at = fn (array $plan): array => array_column($plan['use'], 'port');
$is('the next free one', [[1001], null], [$at($p = Ports::plan($server, [$need()])), $p['stop']]);
$is('one at a place goes first', [1002, 1001], $at(Ports::plan($server, [$need(), $need(1)])));
$is('a place that is not there', 'ports_next', Ports::plan($server, [$need(3)])['stop']);
$is('too many', 'ports_free', Ports::plan($server, [$need(), $need(), $need(), $need()])['stop']);
$is('what it had before', [1005], $at(Ports::plan($server, [$need()], [], [$d->id])));
$server->forceFill(['allocation_limit' => 1])->save();
$is('above the limit', 'ports_limit', Ports::plan($server->fresh(), [$need()])['stop']);
$server->forceFill(['allocation_limit' => 4])->save();
$server = $server->fresh();
Ports::take($server, Ports::plan($server, [$need(null, 'Map')])['use'], 'Harbour');
$is('it is taken, with a note', [$server->id, 'Harbour: Map'], [$b->fresh()->server_id, $b->fresh()->notes]);
$leaving = [['id' => $b->id, 'taken' => true]];
$is('the next game uses it again', [[1001], [], 0], [$at($p = Ports::plan($server, [$need()], $leaving)), $p['release'], $p['new']]);
$is('or gives it back', [$b->id], Ports::plan($server, [], $leaving)['release']);
$is('what the person had stays', [], Ports::plan($server, [], [['id' => $b->id, 'taken' => false]])['release']);
$foreign = Allocation::query()->whereNotNull('server_id')->where('server_id', '!=', $server->id)->firstOrFail();
$is('never one of somebody else', 'ports_free', $refused(fn () => Ports::take($server, [['id' => $foreign->id, 'name' => 'x']], 'x')));
Ports::release($server, [$foreign->id, $a->id, $b->id]);
$is('release: only an own one that is not the main one', [$foreign->server_id, $server->id, null], [$foreign->fresh()->server_id, $a->fresh()->server_id, $b->fresh()->server_id]);

// Who may go where.
$offers = $app->make(Offers::class);
$named = fn (string $name): ?Egg => Egg::query()->with('tags')->where('name', $name)->first();
if (($paper = $named('Paper')) && ($vanilla = $named('Vanilla Minecraft')) && ($rust = $named('Rust'))) {
    $is('two editions of one game', [true, false, false], [Offers::same($paper, $vanilla), Offers::same($paper, $rust), Offers::same($rust, $rust)]);
}
// The licence question alone does not make two eggs the same game.
$some = fn (string $startup, string $done): Egg => (new Egg)->forceFill(['name' => 'x', 'features' => ['eula'], 'startup' => $startup, 'config_startup' => json_encode(['done' => $done])]);
[$craft, $proxy, $other] = [$some('java -Xms128M -jar {{SERVER_JARFILE}}', ')! For help, type '), $some('java -Xms128M -jar {{SERVER_JARFILE}}', 'Listening on '), $some('python /game.py', 'ready')];
$is('the same only when sure', [true, false, false, false], [Offers::same($craft, $craft), Offers::same($craft, $proxy), Offers::same($other, $other), Offers::same($craft, $other)]);
$never = Egg::query()->whereKeyNot($server->egg_id)->whereNotIn('id', Game::query()->select('egg_id'))->firstOrFail();
$kept = Kept::query()->create(['server_id' => $server->id, 'egg_id' => $never->id, 'state' => 'kept', 'origin' => false, 'name' => 'x', 'folder' => '.games/x', 'startup' => 'x', 'image' => 'x', 'variables' => []]);
$is('back to what is offered no more', false, $offers->allowsBack($server, $kept));
$kept->origin = true;
$is('back to what it came with', true, $offers->allowsBack($server, $kept));
Change::query()->where('server_id', $server->id)->delete();
$is('today', 0, Change::today($server));
$one = Change::query()->create(['server_id' => $server->id, 'user_name' => 'x', 'kind' => 'switch', 'files' => 'keep', 'status' => 'failed', 'steps' => [], 'step' => 'install', 'from_name' => 'a', 'to_name' => 'b', 'data' => []]);
$is('one that ended before anything moved does not count', 0, Change::today($server));
$one->forceFill(['moved' => true])->save();
$is('one that failed after files moved does', 1, Change::today($server));
// Other extensions of ours at work: a change of game waits for them.
foreach (['tplx_jobs' => ['kind' => 'put'], 'savex_jobs' => ['user_name' => 'x', 'kind' => 'copy', 'save' => 'x']] as $table => $own) {
    if (! Schema::hasTable($table)) { echo "$table was not tried: the extension is not installed\n"; continue; }
    DB::table($table)->where('server_id', $server->id)->delete();
    $free = SwitchGame\Plan::busy($server);
    $job = DB::table($table)->insertGetId($own + ['server_id' => $server->id, 'status' => 'running', 'step' => 'x', 'steps' => '[]', 'data' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    $at = SwitchGame\Plan::busy($server);
    DB::table($table)->where('id', $job)->update(['status' => 'done']);
    $is("waits for $table", [false, true, false], [$free, $at, SwitchGame\Plan::busy($server)]);
}
// A row that cannot be read is left out of the pages, and they still answer.
$of = fn (string $status, $data): int => DB::table('eggsx_changes')->insertGetId(['server_id' => $server->id, 'user_name' => 'x', 'kind' => 'switch', 'files' => 'keep', 'status' => $status, 'step' => 'install', 'steps' => '[]', 'from_name' => 'a', 'to_name' => 'b', 'data' => $data, 'created_at' => now(), 'updated_at' => now()]);
[$done, $broken, $stuck] = [$of('done', Crypt::encryptString('[]')), $of('done', 'no-cipher'), $of('running', 'no-cipher')];
$request = Illuminate\Http\Request::create('/');
$request->setUserResolver(fn () => Pterodactyl\Models\User::query()->where('root_admin', true)->firstOrFail());
$ask = function (Closure $what): mixed { try { return $what()->getData(true); } catch (Throwable $why) { return $why::class; } };
$ids = fn (mixed $all): mixed => is_array($all) ? array_values(array_intersect(array_column($all, 'id'), [$done, $broken, $stuck])) : $all;
$page = $ask(fn () => app(SwitchGame\GameController::class)->page($request, $server->fresh()));
$is('the page of the server leaves it out', [[$done], null], [$ids($page['history'] ?? $page), $page['running'] ?? null]);
$list = $ask(fn () => app(SwitchGame\AdminController::class)->changes());
$is('so does the list of the admin area', [$done], $ids($list['changes'] ?? $list));
$is('and the list of games that wait answers', true, is_array($ask(fn () => app(SwitchGame\AdminController::class)->kept())));
$places = array_map(fn (): string => Kept::place('Älter / ../ Spiel'), range(1, 50));
$is('a place is a folder of ours', 50, count(preg_grep('#^\.games/[a-z0-9-]+-[a-z0-9]{12}$#', $places)));
$is('and never the same', 50, count(array_unique($places)));

// Differences between what was written down and what is there.
$stock = ['folders' => ['', 'world'], 'files' => ['a.txt' => [3, 10], 'world' => [-1, 0], 'world/map' => [5, 10], '7' => [1, 1]]];
$is('a list comes back as it was', $stock, SwitchGame\Stock::unpack(SwitchGame\Stock::pack($stock)));
DB::rollBack();

echo $wrong === 0 ? "$asked asked, all as wanted\n" : "$wrong of $asked wrong\n";
exit($wrong === 0 ? 0 : 1);
