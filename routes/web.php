<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Delegate\DrawController;
use App\Http\Controllers\Delegate\PlayerController;
use App\Http\Controllers\Delegate\TeamController;
use App\Http\Controllers\Delegate\TournamentController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// Old address of the admin login; everyone signs in at /login.
Route::redirect('admin/login', '/login');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Delegate panel. What a delegate may do is decided in TournamentPolicy.
    Route::prefix('delegat')->name('delegate.')->group(function () {
        Route::get('/', [TournamentController::class, 'index'])->name('tournaments.index');
        Route::get('turniri/{tournament}', [TournamentController::class, 'show'])->name('tournaments.show');

        Route::prefix('turniri/{tournament}/zrijeb')->group(function () {
            Route::get('/', [DrawController::class, 'show'])->name('draw.show');
            Route::post('kup', [DrawController::class, 'knockout'])->name('draw.knockout');
            Route::post('grupe', [DrawController::class, 'groupStage'])->name('draw.groups');
            Route::post('unakrsno', [DrawController::class, 'crosswise'])->name('draw.crosswise');
        });

        // {registration} must belong to {tournament}, and {player} to {registration}.
        Route::prefix('turniri/{tournament}/ekipe')->scopeBindings()->group(function () {
            Route::get('/', [TeamController::class, 'index'])->name('teams.index');
            Route::post('/', [TeamController::class, 'store'])->name('teams.store');
            Route::get('{registration}', [TeamController::class, 'show'])->name('teams.show');
            Route::delete('{registration}', [TeamController::class, 'destroy'])->name('teams.destroy');

            Route::post('{registration}/igraci', [PlayerController::class, 'store'])->name('players.store');
            Route::post('{registration}/igraci/preuzmi', [PlayerController::class, 'copy'])->name('players.copy');
            Route::patch('{registration}/igraci/{player}', [PlayerController::class, 'update'])->name('players.update');
            Route::delete('{registration}/igraci/{player}', [PlayerController::class, 'destroy'])->name('players.destroy');
        });
    });
});

require __DIR__.'/settings.php';
