<?php

use Illuminate\Support\Facades\Route;
use SwitchGame\GameController;
use SwitchGame\PictureController;

// /api/client/extensions/eggs: for everybody who is signed in. The two about a server check for themselves who asks.
Route::get('/pictures/{game}', PictureController::class)->whereNumber('game');
Route::get('/running/{id}', [GameController::class, 'running'])->whereUuid('id');
Route::post('/running/{id}/cancel', [GameController::class, 'cancelRunning'])->whereUuid('id');
