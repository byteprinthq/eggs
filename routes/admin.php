<?php

use Illuminate\Support\Facades\Route;
use SwitchGame\AdminController;

// /api/admin/extensions/eggs: administrators only, the panel sees to it.
Route::get('/games', [AdminController::class, 'games']);
Route::post('/games', [AdminController::class, 'add']);
Route::put('/games/{game}', [AdminController::class, 'save'])->whereNumber('game');
Route::delete('/games/{game}', [AdminController::class, 'remove'])->whereNumber('game');
Route::post('/games/{game}/picture', [AdminController::class, 'picture'])->whereNumber('game');
Route::delete('/games/{game}/picture', [AdminController::class, 'noPicture'])->whereNumber('game');
Route::get('/kept', [AdminController::class, 'kept']);
Route::get('/changes', [AdminController::class, 'changes']);
Route::post('/changes/{change}/release', [AdminController::class, 'release'])->whereNumber('change');
