<?php

// Somebody starts the server in the middle, so files appear where none should be. The steps are done here and not by the queue, to meet the worst moments.
use Illuminate\Support\Facades\Queue;
use SwitchGame\Change;
use SwitchGame\Kept;
use SwitchGame\Steps;

Queue::fake();
$forest = $offer('Deep Forest');
$write('world.txt', 'the real one');
$write('.hidden', 'dot');
$write('plugins/one.txt', 'plugin');
$before = $names();
$drive = function (Closure $at) use ($app, $server): Change {
    $change = Change::runningOn($server);
    $seen = [];
    for ($n = 0; $n < 200 && $change->status === 'running'; $n++) {
        $now = $change->undoing ? 'undo' : $change->step;
        if (! in_array($now, $seen, true)) { $at($now, $change); $change->refresh(); $seen[] = $now; }
        $wait = $app->make(Steps::class)->run($change);
        $change->tick++;
        $change->save();
        sleep(min(3, $wait));
    }
    echo '      ', $change->status, ' ', implode(' ', $seen), ', note ', $change->note ?? 'none', "\n";

    return $change;
};
$stray = function () use ($write): void { $write('world.txt', 'a stray one'); $write('new.txt', 'stray'); $write('plugins/two.txt', 'stray'); };
$whole = function (string $what) use ($fact, $files, $names, $before, $egg): void {
    $fact("$what: the egg", 'Test game', $egg());
    $fact("$what: the files", $before, array_values(array_diff($names(), ['.games'])));
    $fact("$what: the world", 'the real one', $files()->text('world.txt'));
    $fact("$what: inside folders", ['one.txt'], array_values(array_intersect(['one.txt', 'two.txt'], $names('plugins'))));
};

$fact('there', 200, $to($forest, ['start' => false])['status']);
$fact('done', 'done', $drive(fn (string $step) => $step === 'install' ? $stray() : null)->status);
$fact('no stray file', false, in_array('new.txt', $names(), true));
$old = $kept('Test game');
$fact('the old world waits', 'the real one', $files()->text($old->folder().'/world.txt'));

$fact('back', 200, $ask('POST', '/changes', ['kept' => $old->id, 'files' => 'keep', 'start' => false])['status']);
$fact('done', 'done', $drive(fn (string $step) => $step === 'bring' ? $stray() : null)->status);
$whole('back');
$waits = $kept('Deep Forest');
$there = $names($waits->folder());
$fact('the forest waits', true, in_array('1-installed.txt', $there, true));

foreach (['change', 'bring', 'half'] as $moment) {
    $fact("to the forest, cancelled at $moment", 200, $ask('POST', '/changes', ['kept' => $waits->id, 'files' => 'empty', 'sure' => true, 'start' => false])['status']);
    $change = $drive(function (string $step, Change $change) use ($moment, $stray, $files, $waits): void {
        if ($step === ($moment === 'half' ? 'bring' : $moment)) {
            if ($moment === 'half') {
                // Half of the files are there already when it is cancelled.
                $files()->move(['1-installed.txt', 'worlds'], $waits->folder(), '/');
                $change->data = ['bringing' => true] + $change->data;
            }
            $change->cancel = true;
            $change->save();
            $stray();
        }
    });
    $fact('cancelled', 'cancelled', $change->status);
    $whole($moment);
    $fact('the forest still waits', 'kept', $waits->fresh()->state);
    $fact('with all its files', [], array_values(array_diff($there, $names($waits->folder()))));
}
$fact('deleting it', 200, $ask('DELETE', "/kept/$waits->id")['status']);
(new SwitchGame\RemoveKept($waits->id))->handle();
$fact('nothing is left', $before, $names());
