<?php

use Illuminate\Support\Facades\Route;
use SwitchGame\GameController;
use SwitchGame\PortsController;

// /api/client/servers/{server}/extensions/eggs. The panel lets every person of a server through: each action checks its own rights.
Route::get('/', [GameController::class, 'page']);
Route::get('/room', [GameController::class, 'room']);
Route::post('/plan', [GameController::class, 'plan']);
Route::post('/changes', [GameController::class, 'start']);
Route::post('/cancel', [GameController::class, 'cancel']);
Route::delete('/kept/{kept}', [GameController::class, 'delete'])->whereNumber('kept');

Route::get('/ports', [PortsController::class, 'list']);
Route::get('/ports/look', [PortsController::class, 'look']);
Route::post('/ports', [PortsController::class, 'ask']);
Route::put('/ports/{port}', [PortsController::class, 'note'])->whereNumber('port');
Route::delete('/ports/{port}', [PortsController::class, 'give'])->whereNumber('port');
