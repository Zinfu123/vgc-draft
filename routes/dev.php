<?php

use App\Http\Controllers\Dev\DevToolsController;
use App\Http\Middleware\EnsureDevToolsEnabled;
use App\Http\Middleware\EnsureDevToolsUnlocked;
use Illuminate\Support\Facades\Route;

/*
| Dev-only testing tools. Only required from routes/web.php when
| App\Support\DevTools\DevTools::enabled(), which is never true in production.
*/

Route::prefix('dev')->name('dev-tools.')->middleware(EnsureDevToolsEnabled::class)->group(function () {
    Route::get('/', [DevToolsController::class, 'index'])->name('index');
    Route::post('/unlock', [DevToolsController::class, 'unlock'])->middleware('throttle:6,1')->name('unlock');

    Route::middleware(EnsureDevToolsUnlocked::class)->group(function () {
        Route::post('/users', [DevToolsController::class, 'createUsers'])->name('users.store');
        Route::post('/login-as/{user}', [DevToolsController::class, 'loginAs'])->whereNumber('user')->name('login-as');
        Route::get('/login-as/{user}', [DevToolsController::class, 'loginAs'])->whereNumber('user')->name('login-as.get');
        Route::post('/sign-out', [DevToolsController::class, 'signOut'])->name('sign-out');
        Route::post('/leagues/{league}/fill', [DevToolsController::class, 'fillLeague'])->whereNumber('league')->name('leagues.fill');
        Route::post('/leagues/{league}/autodraft', [DevToolsController::class, 'autoDraft'])->whereNumber('league')->name('leagues.autodraft');
    });
});
