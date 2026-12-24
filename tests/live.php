<?php

// Real changes of a real server, with the queue and Wings: what is asked goes through the routes, what is checked is read from the node.
// It changes the server it is given, so give it one of your own. Usage, inside a panel: php live.php <server> <home, stray, round, fail, hard or odd>. It expects the eggs Test game, Harbour Race, Deep Forest, Broken Tower and Slow Desert.
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerVariable;
use Pterodactyl\Models\User;
use SwitchGame\Change;
use SwitchGame\Game;
use SwitchGame\Kept;
use SwitchGame\ServerFiles;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
config(['cache.limiter' => 'array']);
$server = Server::query()->where('name', $argv[1] ?? '')->firstOrFail();
$app->instance('request', Request::create('/'));
$admin = User::query()->where('root_admin', true)->firstOrFail();
$ask = function (string $how, string $path, array $body = [], ?User $as = null) use ($app, $kernel, $server, $admin): array {
    $r = Request::create(str_starts_with($path, '/api/') ? $path : "/api/client/servers/$server->uuid/extensions/eggs$path", $how, $how === 'GET' ? $body : [], server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $how === 'GET' ? null : json_encode((object) $body));
    $app->instance('request', $r);
    $app['auth']->forgetGuards();
    $app['auth']->guard('web')->setUser(($as ?? $admin)->fresh());
    $a = $kernel->handle($r);

    return ['status' => $a->getStatusCode()] + (json_decode((string) $a->getContent(), true) ?? []);
};
$wrong = $asked = 0;
$fact = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    $good = $want === $got;
    $wrong += (int) ! $good;
    echo $good ? "ok    $name\n" : "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n";
};
$files = fn (): ServerFiles => new ServerFiles($server->fresh());
$state = fn (): string => (string) (json_decode((string) json_encode(Daemon::server($server)->details()), true)['state'] ?? '?');
$names = function (string $folder = '/') use ($files): array { $all = array_map(fn ($one) => is_array($one) ? $one['name'] : $one, $files()->in($folder)); $all = array_values(array_filter($all, fn (string $one): bool => preg_match(SwitchGame\ServerFiles::PASSING, $one) !== 1)); sort($all); return $all; };
$write = fn (string $path, string $text) => Daemon::server($server)->files()->putContent($path, $text);
$offer = fn (string $egg, array $more = []): Game => tap(Game::query()->firstOrCreate(['egg_id' => Egg::query()->where('name', $egg)->value('id')]), fn (Game $game) => $game->refresh()->forceFill($more + ['shown' => true])->save());
/** Waits for the end and says which steps were seen. */
$wait = function (int $most = 900) use ($server): Change {
    $seen = [];
    $from = microtime(true);
    do {
        usleep(300000);
        $change = Change::query()->where('server_id', $server->id)->latest('id')->firstOrFail();
        $now = $change->undoing ? 'undoing' : $change->step;
        if (end($seen) !== $now) { $seen[] = $now; }
    } while ($change->status === 'running' && microtime(true) - $from < $most);
    printf("      %s after %.1f s, %s, note %s\n", $change->status, microtime(true) - $from, implode(' ', $seen), $change->note ?? 'none');

    return $change;
};
$to = fn (Game $game, array $more = []): array => $ask('POST', '/changes', $more + ['game' => $game->id, 'files' => 'keep', 'start' => true]);
$kept = fn (string $name): ?Kept => Kept::query()->where('server_id', $server->id)->where('state', 'kept')->where('name', $name)->first();
$value = fn (string $key): ?string => ServerVariable::query()->where('server_id', $server->id)->whereHas('variable', fn ($q) => $q->where('env_variable', $key))->value('variable_value');
$egg = fn (): string => (string) $server->fresh()->egg->name;
/** Waits until it runs, or four minutes, for a busy computer. */
$up = function () use (&$state): string { for ($n = 0; $n < 240 && ($now = $state()) !== 'running'; $n++) { sleep(1); } return $now; };
$ports = fn (): int => $server->allocations()->count();
$power = fn (string $how) => $app->make(SendsServerPower::class)->send($server, $how);

// What earlier runs did does not count towards the limit of a day.
Change::query()->where('server_id', $server->id)->where('status', '!=', 'running')->delete();
// The node may still know it as suspended from a run that was stopped halfway.
Daemon::server($server)->sync();
require __DIR__.'/live-'.basename($argv[2] ?? 'round').'.php';
echo $wrong === 0 ? "$asked checked, all as wanted\n" : "$wrong of $asked wrong\n";
exit($wrong === 0 ? 0 : 1);
