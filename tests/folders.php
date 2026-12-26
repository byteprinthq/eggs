<?php

// What a switch of the game moves and deletes: never a folder of another extension. On the node of the first server; what is made is taken away again.
// docker cp . <panel>:/tmp/wire-eggs && docker exec <panel> php /tmp/wire-eggs/tests/folders.php
declare(strict_types=1);

use Pterodactyl\Models\Server;
use SwitchGame\ServerFiles;

require __DIR__.'/stand.php';

$server = isset($argv[1]) ? Server::query()->where('name', $argv[1])->firstOrFail() : Server::query()->orderBy('id')->firstOrFail();
$files = new ServerFiles($server);
$theirs = ['.appsx', '.arktools', '.cfxtools', '.files-uploads', '.saves', '.zomboidtools'];
$there = $files->in('/');
$made = array_values(array_diff([...$theirs, 'wire-game'], $there));
try {
    foreach ($made as $name) {
        $files->folder($name);
    }
    $game = $files->game();
    is('the game itself goes', true, in_array('wire-game', $game, true));
    is('what other extensions keep stays', [], array_values(array_intersect($theirs, $game)));
    is('all of them are named as staying', [], array_values(array_diff($theirs, ServerFiles::stay())));
    is('a folder a program may own goes with the game', false, in_array('.config', ServerFiles::stay(), true));
} finally {
    $made === [] || $files->remove(...$made);
}
is('nothing left behind', [], array_values(array_intersect($made, $files->in('/'))));
done();
