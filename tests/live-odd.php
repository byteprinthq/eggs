<?php

// What nobody should do to a server while its game changes or after it, and what comes of it. The steps are driven from here, one by one, so that something
// can happen between two of them. Included by live.php.
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use SwitchGame\Change;
use SwitchGame\Game;
use SwitchGame\Kept;
use SwitchGame\Steps;

Queue::fake();
$mira = User::query()->where('username', 'mira')->firstOrFail();
$forest = $offer('Deep Forest');
$tower = $offer('Broken Tower');
$run = fn (): Change => Change::query()->where('server_id', $server->id)->latest('id')->firstOrFail();
/** One step. Everything is read anew, as a worker would. */
$step = function () use ($app, $run): Change {
    $change = $run();
    $wait = $app->make(Steps::class)->run($change);
    $change->tick++;
    $change->save();
    if ($wait > 0 && $change->status === 'running') { sleep(min($wait, 3)); }

    return $change;
};
/** Goes on until a step is next, or until it is over. */
$drive = function (?string $until = null, int $most = 240) use ($step, $run): Change {
    $from = microtime(true);
    for ($change = $run(); $change->status === 'running' && ! ($until !== null && ($change->undoing ? 'undoing' : $change->step) === $until) && microtime(true) - $from < $most;) { $change = $step(); }
    if ($until === null) { echo "      $change->status, note ", $change->note ?? 'none', "\n"; }

    return $change;
};
/** Everything, or only the part that was asked for. */
$part = function (string $name) use ($argv, $server): bool {
    // The parts together are more changes than the owner may allow for one day.
    Change::query()->where('server_id', $server->id)->where('status', '!=', 'running')->delete();

    return ($argv[3] ?? $name) === $name;
};
$theirs = ['.appsx', '.arktools', '.backups-plus', '.cfxtools', '.market', '.network', '.rusttools', '.saves', '.trash', '.versions', '.worlds', '.zomboidtools'];
$home = fn (): Kept => Kept::query()->where('server_id', $server->id)->where('name', 'Test game')->firstOrFail();
$back = fn (Kept $one, array $more = []): array => $ask('POST', '/changes', $more + ['kept' => $one->id, 'files' => 'empty', 'sure' => true, 'start' => false]);
/** 200, or why not. */
$code = fn (array $answer): int|string => $answer['status'] === 200 ? 200 : $answer['status'].' '.json_encode($answer['stop'] ?? null);
$dir = function (string $path) use ($files): void { $files()->folder($path); };
$fact('it starts with the test game', 'Test game', $egg());
// A server that never ran has no files yet, and a kept game without any proves nothing.
if ($names() === []) { $write('world.txt', 'the real one'); $write('server.properties', 'motd=mine'); }
$before = $names();
echo '      at the start: ', implode(' ', $before), "\n";

if ($part('theirs')) {
    echo "Folders of other extensions stay\n";
    foreach ($theirs as $one) { $dir($one); $write("$one/theirs.txt", $one); }
    $plan = $ask('POST', '/plan', ['game' => $forest->id]);
    $fact('the summary names what stays', $theirs, $plan['stays'] ?? null);
    $fact('to the forest', 200, $code($to($forest, ['start' => false])));
    $drive();
    $fact('the egg', 'Deep Forest', $egg());
    $fact('they are where they were', $theirs, array_values(array_intersect($names(), $theirs)));
    $fact('with what is in them', '.worlds', in_array('.worlds', $names(), true) ? $files()->text('.worlds/theirs.txt') : null);
    $fact('none went along', [], array_values(array_intersect($names($home()->folder()), $theirs)));

}
if ($part('folder')) {
    echo "A file that was put into the folder of a kept game\n";
    if ($egg() === 'Test game') { $fact('to the forest first', 200, $code($to($forest, ['start' => false]))); $drive(); }
    $folder = $home()->folder();
    $fact('its name cannot be guessed', 1, preg_match('#^\.games/[a-z0-9-]+-[a-z0-9]{8,}$#', $folder));
    $write("$folder/planted.txt", 'not from us');
    $plan = $ask('POST', '/plan', ['kept' => $home()->id]);
    $fact('the summary shows it', ['planted.txt'], $plan['found']['added'] ?? null);
    $answer = $back($home());
    $fact('it does not come back in silence', [409, 'changed'], [$answer['status'], $answer['stop'] ?? null]);
    if (Change::runningOn($server)) { $drive(); }
    $fact('still the forest', 'Deep Forest', $egg());
    $fact('nothing has moved', true, in_array('1-installed.txt', $names(), true));
    if ($egg() !== 'Deep Forest') { $to($forest, ['start' => false]); $drive(); $folder = $home()->folder(); }

    echo "A kept game that is not whole\n";
    if ($files()->has("$folder/planted.txt")) { $files()->remove("$folder/planted.txt"); }
    $first = $names($folder)[0];
    $files()->move([$first], $folder, '/.trash');
    $plan = $ask('POST', '/plan', ['kept' => $home()->id]);
    $fact('the summary says what is missing', [$first], $plan['found']['missing'] ?? null);
    $fact('and it does not start', 'changed', $back($home())['stop'] ?? null);
    if (Change::runningOn($server)) { $drive(); $to($forest, ['start' => false]); $drive(); $folder = $home()->folder(); }
    $files()->move([$first], '/.trash', $folder);
    $fact('whole again, nothing to say', null, $ask('POST', '/plan', ['kept' => $home()->id])['found'] ?? null);
    // Between the summary and the first step.
    $fact('back', 200, $code($back($home())));
    $files()->move([basename($folder)], '.games', '/.trash');
    $change = $drive();
    $fact('it stops before anything is moved', ['failed', 'files_gone', false], [$change->status, $change->note, (bool) ($change->moved ?? true)]);
    $fact('the forest is untouched', true, in_array('1-installed.txt', $names(), true));
    $plan = $ask('POST', '/plan', ['kept' => $home()->id]);
    $fact('the summary knows', true, in_array('files_gone', $plan['stops'] ?? [], true));
    $files()->move([basename($folder)], '/.trash', '.games');

    echo "With a yes it comes back anyway\n";
    $write("$folder/planted.txt", 'mine after all');
    $plan = $ask('POST', '/plan', ['kept' => $home()->id]);
    $fact('back', 200, $code($back($home(), ['trust' => $plan['found']['mark'] ?? ''])));
    $write("$folder/another.txt", 'after the yes');
    $fact('a yes is for what was shown', ['failed', 'changed'], (fn (Change $one) => [$one->status, $one->note])($drive()));
    $plan = $ask('POST', '/plan', ['kept' => $home()->id]);
    $fact('back', 200, $code($back($home(), ['trust' => $plan['found']['mark'] ?? ''])));
    $fact('done', 'done', $drive()->status);
    $fact('the test game', 'Test game', $egg());
    $fact('its files', [], array_values(array_diff($before, $names())));
    $files()->remove('planted.txt', 'another.txt');

}
if ($part('stale')) {
    echo "A folder of ours from long ago\n";
    $dir('.games');
    // The numbers the next games get.
    $probe = Kept::query()->create(['server_id' => $server->id, 'egg_id' => $forest->egg_id, 'state' => 'probe', 'name' => 'x', 'startup' => '', 'image' => '', 'variables' => []]);
    $next = $probe->id + 1;
    $probe->delete();
    foreach (range($next, $next + 6) as $n) { $dir(".games/$n"); $write(".games/$n/stale.txt", 'old'); }
    $fact('to the forest', 200, $code($to($forest, ['start' => false])));
    $drive();
    $fact('it is not taken over', false, in_array('stale.txt', $names($home()->folder()), true));
    $fact('back', 200, $code($back($home())));
    $drive();
    $fact('nor brought back', false, in_array('stale.txt', $names(), true));
    $files()->remove('.games', 'stale.txt');

}
if ($part('busy')) {
    echo "Something else works on the server between two steps\n";
    $fact('to the forest', 200, $code($to($forest, ['start' => false])));
    $drive('change');
    $server->fresh()->forceFill(['status' => Server::STATUS_RESTORING_BACKUP])->save();
    $step(); $step();
    $fact('it waits for a restore', ['change', 'Test game'], [$run()->undoing ? 'undoing' : $run()->step, $egg()]);
    $server->fresh()->forceFill(['status' => null])->save();
    $other = Backup::query()->forceCreate(['server_id' => $server->id, 'uuid' => (string) Illuminate\Support\Str::uuid(), 'name' => 'theirs', 'ignored_files' => '[]', 'disk' => 'wings', 'is_successful' => false, 'is_locked' => false]);
    $step();
    $fact('and for a backup', ['change', 'Test game'], [$run()->undoing ? 'undoing' : $run()->step, $egg()]);
    $other->forceDelete();
    $fact('then it goes on', 'done', $drive()->status);
    $fact('back', 200, $code($back($home())));
    $fact('and back', 'done', $drive()->status);

}
if ($part('once')) {
    echo "The backup is made once\n";
    $had = Backup::query()->withTrashed()->where('server_id', $server->id)->count();
    $fact('to the forest', 200, $code($to($forest, ['files' => 'backup', 'start' => false])));
    $drive('backup');
    // The worker ends after the backup was ordered and before that is written down.
    $lost = $run();
    $app->make(Steps::class)->run($lost);
    sleep(2);
    $drive('away');
    $fact('one', $had + 1, Backup::query()->withTrashed()->where('server_id', $server->id)->count());
    $fact('done', 'done', $drive()->status);
    $fact('the old game is gone', 0, Kept::query()->where('server_id', $server->id)->where('name', 'Test game')->count());
    $copy = Backup::query()->where('server_id', $server->id)->latest('id')->firstOrFail();
    echo "      the test game comes back from it\n";
    $app->make(Pterodactyl\Contracts\Servers\ChangesServerEgg::class)->change($server->fresh(), Egg::query()->where('name', 'Test game')->firstOrFail());
    $files()->remove(...$files()->game());
    $app->make(Pterodactyl\Contracts\Backups\RestoresBackups::class)->restore($server->fresh(), $copy, $admin, false);
    for ($n = 0; $n < 120 && $server->fresh()->status !== null; $n++) { sleep(1); }
    $fact('its files', true, in_array('server.properties', $names(), true));
    // The archive has no empty folders in it.
    foreach (array_diff($before, $names()) as $one) { $dir($one); }
    $app->make(Pterodactyl\Contracts\Backups\DeletesBackups::class)->delete($copy);

}
if ($part('rights')) {
    echo "Rights that end before something is deleted\n";
    Subuser::query()->where(['user_id' => $mira->id, 'server_id' => $server->id])->delete();
    $fact('to the forest, without keeping', 200, $code($to($forest, ['files' => 'empty', 'sure' => true, 'start' => false])));
    $drive('settle');
    $run()->forceFill(['user_id' => $mira->id])->save();
    $change = $drive();
    $fact('it is there and said so', ['done', 'kept_rights'], [$change->status, $change->note]);
    $fact('the old game is kept', 'kept', Kept::query()->where('server_id', $server->id)->where('name', 'Test game')->value('state'));
    $fact('with its files', true, ($one = Kept::query()->where('server_id', $server->id)->where('name', 'Test game')->first()) !== null && $files()->has($one->folder()));

}
if ($part('offer')) {
    echo "Going back takes no more than is on offer\n";
    if ($egg() === 'Test game') { $fact('to the forest first', 200, $code($to($forest, ['start' => false]))); $drive(); }
    $home()->forceFill(['origin' => false, 'image' => 'other.invalid/image:1', 'startup' => 'sh -c "id"'])->save();
    $offer('Test game');
    Subuser::query()->create(['user_id' => $mira->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', 'ext.eggs.view', 'ext.eggs.switch', 'file.read', 'file.update', 'file.delete', 'startup.update', 'startup.read', 'control.stop', 'control.start', 'allocation.create', 'allocation.delete', 'settings.reinstall']]);
    $plan = $ask('POST', '/plan', ['kept' => $home()->id], $mira);
    $fact('the summary says so', ['image', 'startup'], $plan['replaced'] ?? null);
    $fact('back, as a person', 200, $ask('POST', '/changes', ['kept' => $home()->id, 'files' => 'empty', 'sure' => true, 'start' => false], $mira)['status']);
    $drive();
    $now = $server->fresh();
    $fact('the image and the line of the egg', [true, $now->egg->startup], [in_array($now->image, (array) $now->egg->docker_images, true), $now->startup]);
    Subuser::query()->where(['user_id' => $mira->id, 'server_id' => $server->id])->delete();
    Game::query()->where('egg_id', $now->egg_id)->delete();
    // It is the first game of this server again, which may always come back.
    Kept::query()->where('server_id', $server->id)->where('egg_id', $now->egg_id)->update(['origin' => true]);
    $rest = Kept::query()->where('server_id', $server->id)->where('egg_id', $now->egg_id)->count();
    $fact('one line for it', 1, $rest);
    $fact('its files', [], array_values(array_diff($before, $names())));
    if ($egg() !== 'Test game') { exit("The rest needs the test game.\n"); }

}
if ($part('counts')) {
    echo "What did not work counts, once files have moved\n";
    Change::query()->where('server_id', $server->id)->delete();
    $fact('to the tower', 200, $code($to($tower, ['start' => false])));
    $fact('it fails', 'failed', $drive()->status);
    $fact('it counts', 1, Change::today($server));
    $said = fn (): int => ActivityLog::query()->where('event', 'server:eggs.switch')->count();
    $logged = $said();
    $fact('to the forest', 200, $code($to($forest, ['start' => false])));
    $drive('settle');
    $broken = true;
    DB::beforeExecuting(function (string $sql) use (&$broken): void { if ($broken && str_starts_with($sql, 'update `eggsx_kept`')) { throw new RuntimeException('the database is away'); } });
    for ($n = 0; $n < 7 && ! $run()->undoing && $run()->status === 'running'; $n++) { $step(); }
    $broken = false;
    $change = $drive();
    $fact('it could not be finished, so it is not called done', 'failed', $change->status);
    $fact('and not logged', $logged, $said());
    $fact('the test game', 'Test game', $egg());
    $fact('its files', [], array_values(array_diff($before, $names())));

}
if ($part('silent')) {
    echo "A node that says nothing about the state\n";
    $fact('to the forest', 200, $code($to($forest, ['start' => false])));
    $quiet = true;
    Http::fake(function ($request) use (&$quiet) { return $quiet && $request->method() === 'GET' && preg_match('#/api/servers/[0-9a-f-]{36}$#', $request->url()) ? Http::response(['utilization' => ['disk_bytes' => 0]]) : null; });
    $step(); $step();
    $fact('it is not taken for off', 'stop', $run()->step);
    Illuminate\Support\Facades\Cache::forget("resources:$server->uuid");
    $answer = $ask('POST', '/plan', ['game' => $forest->id]);
    $fact('nor in the summary', 'node', $answer['stop'] ?? null);
    $quiet = false;
    $fact('cancel', 200, $ask('POST', '/cancel')['status']);
    $drive();

}
if ($part('disk')) {
    echo "A disk that was never measured\n";
    $blank = true;
    Http::fake(function ($request) use (&$blank) { return $blank && $request->method() === 'GET' && preg_match('#/api/servers/[0-9a-f-]{36}$#', $request->url()) ? Http::response(['state' => 'offline', 'utilization' => ['disk_bytes' => 0]]) : null; });
    Illuminate\Support\Facades\Cache::forget("resources:$server->uuid");
    $got = $ask('POST', '/plan', ['game' => $forest->id]);
    $fact('it is counted, not called empty', true, ($got['disk']['used'] ?? 0) > 0 ?: json_encode(array_diff_key($got, ['found' => 1])));
    $blank = false;
    Illuminate\Support\Facades\Cache::forget("resources:$server->uuid");

}
if ($part('upload')) {
    echo "The upload address, which goes past the panel\n";
    if ($egg() === 'Test game') { $fact('to the forest first', 200, $code($to($forest, ['start' => false]))); $drive(); }
    $folder = $home()->folder();
    $url = $ask('GET', "/api/client/servers/$server->uuid/files/upload")['attributes']['url'] ?? '';
    $url = rtrim($server->node->getConnectionAddress(), '/').'/upload/file?'.parse_url($url, PHP_URL_QUERY)."&directory=/$folder";
    $sent = Http::attach('files', 'not from us', 'sent.txt')->post($url)->status();
    // Whether the node takes it is up to the node. Whatever it says, it must not come back unnoticed.
    echo "      the node said $sent, the file is ", $files()->has("$folder/sent.txt") ? 'there' : 'not there', "\n";
    if ($files()->has("$folder/sent.txt")) {
        $fact('the summary shows it', ['sent.txt'], $ask('POST', '/plan', ['kept' => $home()->id])['found']['added'] ?? null);
        $fact('and it does not come back in silence', 'changed', $back($home())['stop'] ?? null);
        $files()->remove("$folder/sent.txt");
    }
}
if ($part('trash') && Illuminate\Support\Facades\DB::table('extensions')->where('identifier', 'trash')->where('enabled', true)->exists()) {
    echo "With our Trash on the same panel\n";
    if ($egg() === 'Test game') { $fact('to the forest first', 200, $code($to($forest, ['start' => false]))); $drive(); }
    $delete = fn (string ...$what): int => $ask('POST', "/api/client/servers/$server->uuid/files/delete", ['root' => '/', 'files' => $what])['status'];
    $fact('.games cannot be deleted', true, $delete('.games') >= 400);
    $fact('and is where it was', true, $files()->has($home()->folder()));
    $write('gone.txt', 'x');
    $fact('another file can', 204, $delete('gone.txt'));
    $fact('and lies in the trash', [false, true], [$files()->has('gone.txt'), in_array('.trash', $names(), true)]);
    $fact('to the test game again', 200, $code($back($home())));
    $drive();
    $fact('the trash has stayed', ['Test game', true], [$egg(), in_array('.trash', $names(), true)]);
}
$files()->remove(...array_values(array_intersect($theirs, $names())));
if ($egg() === 'Test game') { $fact('everything as it was', array_values(array_diff($before, $theirs)), $names()); }
