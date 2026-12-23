<?php

namespace App\Notifications;

use App\Enums\UserRole;
use App\Filament\Resources\Tournaments\TournamentResource;
use App\Models\Tournament;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/** Under the bell in the admin panel: a delegate has sent the Karton turnira. */
final class TournamentSubmitted
{
    public static function notifyAdmins(Tournament $tournament): void
    {
        $message = Notification::make()
            ->success()
            ->title("Stigao je karton: {$tournament->name}")
            ->body("Poslao {$tournament->delegate?->name}. Pregledaj ga i odobri turnir.")
            ->actions([
                Action::make('card')
                    ->label('Otvori karton')
                    ->url(route('delegate.submission.card', $tournament), shouldOpenInNewTab: true),
                Action::make('open')
                    ->label('Otvori turnir')
                    ->url(TournamentResource::getUrl('edit', ['record' => $tournament], panel: 'admin'))
                    ->markAsRead(),
            ])
            ->toDatabase();

        // Sent at once: no queue worker is needed for the bell.
        foreach (User::query()->where('role', UserRole::Admin)->where('is_active', true)->get() as $admin) {
            $admin->notifyNow($message);
        }
    }
}
