<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Delegate\ChargeController;
use App\Http\Controllers\Delegate\DrawController;
use App\Http\Controllers\Delegate\EntryFeeController;
use App\Http\Controllers\Delegate\FinalsController;
use App\Http\Controllers\Delegate\MatchController;
use App\Http\Controllers\Delegate\PlayerController;
use App\Http\Controllers\Delegate\ReentryController;
use App\Http\Controllers\Delegate\SubmissionController;
use App\Http\Controllers\Delegate\TeamController;
use App\Http\Controllers\Delegate\TournamentController;
use App\Http\Controllers\Guest\HomeController;
use App\Http\Controllers\Guest\LeagueController;
use App\Http\Controllers\Guest\PlayerController as GuestPlayerController;
use App\Http\Controllers\Guest\TeamController as GuestTeamController;
use App\Http\Controllers\Guest\TournamentController as GuestTournamentController;
use Illuminate\Support\Facades\Route;

// Public pages, no account needed. What guests see of a tournament is decided in TournamentPage.
Route::get('/', HomeController::class)->name('home');
Route::get('turniri', [GuestTournamentController::class, 'index'])->name('tournaments.index');
Route::get('turniri/{tournament}', [GuestTournamentController::class, 'show'])->name('tournaments.show');
Route::get('tabela', [LeagueController::class, 'table'])->name('league.table');
Route::get('strijelci', [LeagueController::class, 'scorers'])->name('league.scorers');
Route::get('ekipe', [LeagueController::class, 'teams'])->name('league.teams');
Route::get('ekipe/{team}', [GuestTeamController::class, 'show'])->name('teams.show');
Route::get('igraci/{player}', [GuestPlayerController::class, 'show'])->name('players.show');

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
            Route::post('ponisti', [DrawController::class, 'undo'])->name('draw.undo');
            Route::post('grupa/{group}/poredak', [DrawController::class, 'decideTie'])->scopeBindings()->name('draw.tie');
            Route::post('dokup/{registration}', [ReentryController::class, 'store'])->scopeBindings()->name('reentries.store');
            Route::delete('dokup/{registration}', [ReentryController::class, 'destroy'])->scopeBindings()->name('reentries.destroy');
            Route::post('finale/ekipe', [FinalsController::class, 'teams'])->name('finals.teams');
            Route::post('finale/odustaje/{registration}', [FinalsController::class, 'withdraw'])->scopeBindings()->name('finals.withdraw');
            Route::post('finale/parovi', [FinalsController::class, 'pairs'])->name('finals.pairs');
        });

        Route::prefix('turniri/{tournament}/kazne')->group(function () {
            Route::get('/', [ChargeController::class, 'index'])->name('charges.index');
            Route::post('placeno', [ChargeController::class, 'pay'])->name('charges.pay');
            Route::post('vrati', [ChargeController::class, 'takeBack'])->name('charges.take-back');
            Route::post('kotizacija/{registration}/placeno', [EntryFeeController::class, 'pay'])->scopeBindings()->name('entry-fees.pay');
            Route::post('kotizacija/{registration}/vrati', [EntryFeeController::class, 'takeBack'])->scopeBindings()->name('entry-fees.take-back');
        });

        Route::prefix('turniri/{tournament}/predaja')->group(function () {
            Route::get('/', [SubmissionController::class, 'show'])->name('submission.show');
            Route::post('nagrada', [SubmissionController::class, 'award'])->name('submission.award');
            Route::post('c-duga', [SubmissionController::class, 'charity'])->name('submission.charity');
            Route::post('podatak', [SubmissionController::class, 'detail'])->name('submission.detail');
            Route::get('karton', [SubmissionController::class, 'card'])->name('submission.card');
            Route::post('/', [SubmissionController::class, 'submit'])->name('submission.submit');
        });

        // {match} must belong to {tournament}.
        Route::prefix('turniri/{tournament}/utakmice')->scopeBindings()->group(function () {
            Route::get('/', [MatchController::class, 'index'])->name('matches.index');
            Route::get('{match}', [MatchController::class, 'show'])->name('matches.show');
            Route::post('{match}/pocni', [MatchController::class, 'start'])->name('matches.start');
            Route::post('{match}/gol', [MatchController::class, 'goal'])->name('matches.goal');
            Route::post('{match}/karton', [MatchController::class, 'card'])->name('matches.card');
            Route::post('{match}/ponisti', [MatchController::class, 'undo'])->name('matches.undo');
            Route::post('{match}/ukloni', [MatchController::class, 'remove'])->name('matches.remove');
            Route::post('{match}/zavrsi', [MatchController::class, 'finish'])->name('matches.finish');
            Route::post('{match}/prekrsaji', [MatchController::class, 'fouls'])->name('matches.fouls');
            Route::post('{match}/ne-igra-se', [MatchController::class, 'notPlayed'])->name('matches.not-played');
            Route::post('{match}/pomjeri', [MatchController::class, 'move'])->name('matches.move');
            Route::post('{match}/kazna-placena', [MatchController::class, 'payFine'])->name('matches.fine');
            Route::post('{match}/ispravi', [MatchController::class, 'reopen'])->name('matches.reopen');
        });

        // {registration} must belong to {tournament}, and {player} to {registration}.
        Route::prefix('turniri/{tournament}/ekipe')->scopeBindings()->group(function () {
            Route::get('/', [TeamController::class, 'index'])->name('teams.index');
            Route::post('/', [TeamController::class, 'store'])->name('teams.store');
            Route::get('{registration}', [TeamController::class, 'show'])->name('teams.show');
            Route::patch('{registration}', [TeamController::class, 'update'])->name('teams.update');
            Route::delete('{registration}', [TeamController::class, 'destroy'])->name('teams.destroy');

            Route::post('{registration}/igraci', [PlayerController::class, 'store'])->name('players.store');
            Route::post('{registration}/igraci/preuzmi', [PlayerController::class, 'copy'])->name('players.copy');
            Route::patch('{registration}/igraci/{player}', [PlayerController::class, 'update'])->name('players.update');
            Route::delete('{registration}/igraci/{player}', [PlayerController::class, 'destroy'])->name('players.destroy');
        });
    });
});

require __DIR__.'/settings.php';
