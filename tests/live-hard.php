<?php

// The node away in the middle, a suspended server, two at once, a backup, a cancelled installer and one that takes too long.
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Node;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use SwitchGame\Change;
use SwitchGame\Kept;

$forest = $offer('Deep Forest', ['memory' => 0, 'disk' => 0]);
$slow = $offer('Slow Desert', ['memory' => 0, 'disk' => 0]);
$settings = new ExtensionSettings('eggs');
$write('world.txt', 'hard to lose');
$before = $names();
$had = $ports();
$real = $server->node_id;
$at = function (string $step, int $most = 60) use ($server): void { for ($n = 0; $n < $most * 5 && Change::runningOn($server)?->step !== $step && Change::runningOn($server) !== null; $n++) { usleep(200000); } };

// A node nobody answers at, only for this server.
$node = Node::query()->find($real)->replicate();
$node->forceFill(['uuid' => (string) Illuminate\Support\Str::uuid(), 'name' => 'Nowhere', 'fqdn' => 'nowhere.invalid', 'daemon_token_id' => Illuminate\Support\Str::random(16), 'public' => false])->save();
try {
    $server->forceFill(['node_id' => $node->id])->save();
    // The panel remembers for 20 seconds how a server was.
    sleep(22);
    $got = $ask('POST', '/plan', ['game' => $forest->id]);
    $fact('a node that is away is said so', 'node', $got['stop'] ?? $got);
    $fact('the page opens anyway', 200, $ask('GET', '/')['status']);
    $server->forceFill(['node_id' => $real])->save();

    $fact('to the forest', 200, $to($forest, ['start' => false])['status']);
    $fact('a second one at the same time', 409, $to($slow)['status']);
    $at('settle');
    $server->fresh()->forceFill(['node_id' => $node->id])->save();
    sleep(25);
    $now = Change::runningOn($server);
    echo '      meanwhile: ', $now?->step ?? 'over', ', waiting for ', $now?->data['waiting'] ?? 'nothing', "\n";
    $server->fresh()->forceFill(['node_id' => $real])->save();
    $fact('it ends well once the node is back', 'done', $wait(200)->status);
    $fact('the egg', 'Deep Forest', $egg());
    $fact('back again', 200, $ask('POST', '/changes', ['kept' => $kept('Test game')->id, 'files' => 'backup', 'start' => false])['status']);
    $change = $wait(200);
    $fact('with a backup', 'done', $change->status);
    $fact('which is there', true, Backup::query()->where('server_id', $server->id)->where('is_successful', true)->where('name', $change->data['backup_name'] ?? '')->exists());
    $fact('the files', $before, $names());
} finally {
    $server->fresh()->forceFill(['node_id' => $real])->save();
    $node->delete();
}

// Suspended in the middle, before a file has moved or after it: the old game is there again.
$fact('to the forest', 200, $to($forest, ['start' => false])['status']);
$at('install');
$server->fresh()->forceFill(['status' => 'suspended'])->save();
$change = $wait(200);
$fact('suspended', ['failed', 'suspended'], [$change->status, $change->note]);
$fact('it stays suspended', 'suspended', $server->fresh()->status);
$server->fresh()->forceFill(['status' => null])->save();
$fact('the egg', 'Test game', $egg());
$fact('the files', $before, $names());

// Cancelled while the installer works: the files wait for its end.
$fact('to the slow one', 200, $to($slow)['status']);
$at('install');
sleep(20);
$fact('cancel', 200, $ask('POST', "/api/client/extensions/eggs/running/$server->uuid/cancel")['status']);
sleep(12);
$now = Change::runningOn($server);
$fact('it waits for the installer', [true, 'installer'], [(bool) $now->undoing, $now->data['waiting'] ?? null]);
$fact('not called stuck yet', false, $ask('GET', '/api/admin/extensions/eggs/changes')['changes'][0]['stuck']);
$fact('the panel closes the server', 409, $ask('GET', '/')['status']);
$fact('our own way in is open', 200, $ask('GET', "/api/client/extensions/eggs/running/$server->uuid")['status']);
// A suspension hides that the installer still works, and lifting it makes the server look ready.
foreach (['suspended', null] as $status) {
    $server->fresh()->forceFill(['status' => $status])->save();
    sleep(15);
    $fact('it waits on, '.($status ?? 'released'), 'installer', Change::runningOn($server)?->data['waiting'] ?? null);
}
$fact('cancelled', 'cancelled', $wait(400)->status);
$fact('the egg', 'Test game', $egg());
$fact('the files', $before, $names());

// The limit is changed while the queue runs: the job has to know it.
$settings->set('minutes', 1);
try {
    $fact('to the slow one again', 200, $to($slow)['status']);
    $at('install');
    for ($n = 0; $n < 100 && ! Change::runningOn($server)?->undoing; $n++) { sleep(1); }
    $fact('given up after a minute', 'slow', Change::runningOn($server)?->note);
    $change = Change::runningOn($server);
    $fact('now it is called stuck', true, $ask('GET', '/api/admin/extensions/eggs/changes')['changes'][0]['stuck']);
    $fact('released', 200, $ask('POST', "/api/admin/extensions/eggs/changes/$change->id/release")['status']);
    $change = $wait(60);
    $fact('it is over', ['failed', 'slow'], [$change->status, $change->note]);
    $fact('the egg', 'Test game', $egg());
    $fact('the old files', [], array_values(array_diff($before, $names())));
} finally {
    $settings->forget('minutes');
}
$fact('nothing is kept', 0, Kept::query()->where('server_id', $server->id)->where('state', '!=', 'current')->count());
$fact('ports as before', $had, $ports());
Backup::query()->where('server_id', $server->id)->get()->each(fn (Backup $one) => $app->make(Pterodactyl\Contracts\Backups\DeletesBackups::class)->delete($one));
