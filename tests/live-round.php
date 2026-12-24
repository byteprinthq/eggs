<?php

use SwitchGame\Kept;

// There, on to a third, and back twice.
$race = $offer('Harbour Race', ['name' => 'Harbour Race', 'ports' => [['name' => 'Query', 'variable' => 'QUERY_PORT', 'offset' => null]]]);
$forest = $offer('Deep Forest');
// The panel remembers for 20 seconds what a server did. Somebody looked just before the start.
$app->make(Pterodactyl\Contracts\Servers\ReadsServerState::class)->read($server);
$power('start');
$fact('the old game runs', 'running', $up());
$write('world.txt', 'my old world');
$write('.hidden', 'dot');
$had = $ports();
Illuminate\Support\Facades\Cache::put("resources:$server->uuid", ['state' => 'offline', 'utilization' => ['disk_bytes' => 1]], 20);
$plan = $ask('POST', '/plan', ['game' => $race->id]);
$fact('the plan has no stops', [], $plan['stops'] ?? $plan);
$fact('it says that the server runs', true, $plan['running']);
$fact('it takes one port', [true], array_column($plan['ports']['use'], 'new'));
$answer = $to($race, ['variables' => ['ADMIN_PASSWORD' => 'first-secret', 'TRACK' => 'north']]);
$fact('it starts', 200, $answer['status']);
$change = $wait();
$fact('it is done', 'done', $change->status);
$fact('the egg', 'Harbour Race', $egg());
$fact('a value of the person', 'north', $value('TRACK'));
$fact('the port in its variable', (string) $server->allocations()->whereKeyNot($server->allocation_id)->orderByDesc('id')->value('port'), $value('QUERY_PORT'));
$fact('one port more', $had + 1, $ports());
$fact('the new files', true, in_array('0-installed.txt', $names(), true));
$fact('the old ones are not there', [], array_values(array_intersect(['world.txt', '.hidden'], $names())));
$fact('the installer knew the value', 'Harbour Race north', trim($files()->text('0-installed.txt')));
$fact('it runs', 'running', $up());
$old = $kept('Test game');
$fact('the old game is kept', true, $old !== null);
$fact('with its files', ['.hidden', 'world.txt'], array_values(array_intersect(['.hidden', 'world.txt'], $names($old->folder()))));
$fact('values are forgotten', false, str_contains(json_encode($change->data), 'first-secret'));
$list = $ask('GET', "/api/client/servers/$server->uuid/files/list", ['directory' => '/']);
$fact('the panel does not show the folder', false, in_array('.games', array_map(fn ($one) => $one['attributes']['name'], $list['data'] ?? []), true));
$fact('nor lets anybody in', true, $ask('GET', "/api/client/servers/$server->uuid/files/list", ['directory' => '/.games'])['status'] >= 400);
$fact('nor through a detour', true, $ask('GET', "/api/client/servers/$server->uuid/files/contents", ['file' => '/worlds/../.games/'.$old->id.'/world.txt'])['status'] >= 400);

$answer = $to($forest);
$fact('a third starts', 200, $answer['status']);
$fact('on to a third', 'done', $wait()->status);
$fact('its egg', 'Deep Forest', $egg());
$fact('the port is given back', $had, $ports());
$fact('two games are kept', 2, count($ask('GET', '/')['kept']));
$room = $ask('GET', '/room');
$fact('the kept ones count on the disk', true, $room['kept'] > 0 && $room['used'] >= $room['kept']);
printf("      used %d, kept %d\n", $room['used'], $room['kept']);

$begin = microtime(true);
$answer = $ask('POST', '/changes', ['kept' => $kept('Harbour Race')->id, 'files' => 'keep', 'start' => true]);
$fact('back starts', 200, $answer['status']);
$fact('back to the race', 'done', $wait()->status);
$fact('its egg', 'Harbour Race', $egg());
$fact('its value is there again', 'first-secret', $value('ADMIN_PASSWORD'));
$fact('its port too', (string) $server->allocations()->whereKeyNot($server->allocation_id)->orderByDesc('id')->value('port'), $value('QUERY_PORT'));
$fact('its files', true, in_array('0-installed.txt', $names(), true));

$answer = $ask('POST', '/changes', ['kept' => $kept('Test game')->id, 'files' => 'empty', 'sure' => true, 'start' => false]);
$fact('back to the first starts', 200, $answer['status']);
$fact('back to the first, deleting the race', 'done', $wait()->status);
$fact('its egg', 'Test game', $egg());
$fact('its world', 'my old world', $files()->text('world.txt'));
$fact('its hidden file', true, in_array('.hidden', $names(), true));
$fact('it stays off', 'offline', $state());
$fact('the race is not kept', null, $kept('Harbour Race'));
$fact('ports as at the start', $had, $ports());
$forestKept = $kept('Deep Forest');
$fact('deleting the last one', 200, $ask('DELETE', "/kept/$forestKept->id")['status']);
for ($n = 0; $n < 30 && Kept::query()->whereKey($forestKept->id)->exists(); $n++) { sleep(1); }
$fact('it is gone', false, Kept::query()->whereKey($forestKept->id)->exists());
$fact('nothing of ours is left on the disk', false, in_array('.games', $names(), true));
