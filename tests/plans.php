<?php

// With Plans and without: docker cp . <panel>:/tmp/wire-eggs && docker exec <panel> php /tmp/wire-eggs/tests/plans.php
// On the first server of the panel, as its owner; everything is rolled back, no work is started. The extension has to be installed (its tables).
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Plans\Plans;
use Pterodactyl\Models\Server;
use SwitchGame\Allowed;
use SwitchGame\Change;
use SwitchGame\Game;
use SwitchGame\Rules;

require __DIR__.'/stand.php';

$server = isset($argv[1]) ? Server::query()->where('name', $argv[1])->firstOrFail() : Server::query()->orderBy('id')->firstOrFail();
$user = $server->user;
$at = "/api/client/servers/$server->uuid/extensions/eggs";

DB::beginTransaction();
Queue::fake();
try {
    Change::query()->where('server_id', $server->id)->delete();
    $set = [(int) Rules::get('per_day'), (int) Rules::get('keep')];

    Plans::$open = false;
    Plans::$limits = ['per_day' => 1, 'keep' => 0];
    installed(false);
    is('without Plans: open', true, Allowed::open($server));
    is('without Plans: the settings', $set, [Rules::perDay($server), Rules::keep($server)]);

    installed(true);
    Plans::$open = true;
    Plans::$limits = [];
    is('plan defaults change nothing', $set, [Rules::perDay($server), Rules::keep($server)]);
    Plans::$limits = ['per_day' => 1, 'keep' => 0];
    is('the lower number counts', [1, 0], [Rules::perDay($server), Rules::keep($server)]);
    Plans::$limits = ['per_day' => 100, 'keep' => 50];
    is('a plan cannot raise the setting', [$set[0] === 0 ? 100 : $set[0], $set[1]], [Rules::perDay($server), Rules::keep($server)]);

    Plans::$limits = ['per_day' => 2, 'keep' => 1];
    [$status, $page] = ask($user, 'GET', $at);
    is('the page knows', [200, 2, 2, 1], [$status, $page['per_day'] ?? null, $page['left_today'] ?? null, $page['keep'] ?? null]);
    $done = fn () => Change::query()->create(['server_id' => $server->id, 'user_id' => $user->id, 'user_name' => $user->username, 'kind' => 'switch', 'files' => 'keep', 'status' => 'done', 'steps' => ['stop'], 'step' => 'stop', 'from_name' => 'a', 'to_name' => 'b', 'data' => []]);
    $done();
    $done();
    is('none left today', 0, ask($user, 'GET', $at)[1]['left_today'] ?? null);
    $again = ask($user, 'GET', $at)[1]['again'] ?? null;
    is('and the page says when it works again: a day after the change that fills the number', true, $again !== null && abs(strtotime($again) - time() - 86400) < 120);
    Plans::$limits = ['per_day' => 1];
    is('lowered below what happened: still none, nothing taken away', [0, 2], [ask($user, 'GET', $at)[1]['left_today'] ?? null, Change::query()->where('server_id', $server->id)->count()]);

    // A change is refused before anything happens. A game of another egg, offered for the test.
    Plans::$limits = [];
    $egg = Pterodactyl\Models\Egg::query()->whereKeyNot($server->egg_id)->first();
    if ($egg !== null) {
        $game = Game::query()->firstOrCreate(['egg_id' => $egg->id]);
        $game->forceFill(['shown' => true, 'only' => []])->save();
        Plans::$open = false;
        [$status, $said] = ask($user, 'POST', "$at/changes", ['game' => $game->id, 'files' => 'keep']);
        // 403 when Plans itself is on the panel and stops the route before it gets here.
        is('closed: refused', true, $status === 403 || [$status, $said['stop'] ?? null] === [409, 'closed']);
        is('closed: nothing began', null, Change::runningOn($server));
    } else {
        echo "one egg only: a refused change was not tried\n";
    }
} finally {
    DB::rollBack();
}
done();
