<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Delegate\TournamentController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Delegate panel. What a delegate may do is decided in TournamentPolicy.
    Route::prefix('delegat')->name('delegate.')->group(function () {
        Route::get('/', [TournamentController::class, 'index'])->name('tournaments.index');
        Route::get('turniri/{tournament}', [TournamentController::class, 'show'])->name('tournaments.show');
    });
});

require __DIR__.'/settings.php';
