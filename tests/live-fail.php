<?php

use SwitchGame\Kept;

// An installer that cannot run, and a change that is cancelled: everything has to come back.
$race = $offer('Harbour Race', ['name' => 'Harbour Race', 'ports' => [['name' => 'Query', 'variable' => 'QUERY_PORT', 'offset' => null]]]);
$tower = $offer('Broken Tower', ['ports' => [['name' => 'Voice', 'variable' => null, 'offset' => null]]]);
$power('start');
$fact('it runs', 'running', $up());
$write('world.txt', 'still mine');
$before = $names();
$had = $ports();
$was = Kept::facts($server->fresh());
foreach (['keep', 'empty'] as $way) {
    $fact("broken installer, $way", 200, $to($tower, ['files' => $way, 'sure' => true])['status']);
    $change = $wait(200);
    $fact('it failed', ['failed', 'install'], [$change->status, $change->note]);
    $fact('the egg is back', 'Test game', $egg());
    $fact('all facts are back', $was, Kept::facts($server->fresh()));
    $fact('the files are back', $before, $names());
    $fact('the world', 'still mine', $files()->text('world.txt'));
    $fact('the ports', $had, $ports());
    $fact('it runs again', 'running', $up());
    $fact('the server is not marked as broken', null, $server->fresh()->status);
    $fact('nothing is kept', 0, count($ask('GET', '/')['kept']));
}
// Wings calls an installer that broke off a success. The old game has to stay, also when it was to be deleted.
$shore = $offer('Empty Shore', ['ports' => []]);
$fact('to an installer that breaks off', 200, $to($shore, ['files' => 'empty', 'sure' => true, 'start' => false])['status']);
$change = $wait(200);
$fact('it says that nothing is there', ['done', 'empty'], [$change->status, $change->note]);
$fact('the old game is kept', 'still mine', $files()->text($kept('Test game')->folder().'/world.txt'));
$fact('and back', 200, $ask('POST', '/changes', ['kept' => $kept('Test game')->id, 'files' => 'empty', 'sure' => true, 'start' => true])['status']);
$fact('it is back', 'done', $wait(200)->status);
$fact('the files are as before', $before, $names());
$fact('it runs once more', 'running', $up());
$fact('cancel at once', 200, $to($race, ['variables' => ['ADMIN_PASSWORD' => 'first-secret']])['status']);
$fact('the wish', 200, $ask('POST', '/cancel')['status']);
$change = $wait();
$fact('it is cancelled', 'cancelled', $change->status);
$fact('the files are there', $before, $names());
$fact('the egg', 'Test game', $egg());
$fact('the ports', $had, $ports());
