<?php

// Back to the game it came with, whatever a stopped test left; and nothing kept.
$first = SwitchGame\Kept::query()->where('server_id', $server->id)->where('state', 'kept')->where('origin', true)->first();
if ($first !== null) {
    $fact('back', 200, $ask('POST', '/changes', ['kept' => $first->id, 'files' => 'empty', 'sure' => true, 'start' => false])['status']);
    $fact('done', 'done', $wait(200)->status);
}
foreach (SwitchGame\Kept::query()->where('server_id', $server->id)->where('state', 'kept')->get() as $one) { $ask('DELETE', "/kept/$one->id"); }
sleep(6);
print_r($names());
