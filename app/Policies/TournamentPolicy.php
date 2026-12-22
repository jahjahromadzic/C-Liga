<?php

namespace App\Policies;

use App\Enums\TournamentStatus;
use App\Models\Tournament;
use App\Models\User;

/**
 * What a user may do with a tournament in the delegate panel (/delegat).
 *
 * The method names are deliberately not "view" or "update": Filament asks the policy for
 * those in the admin panel, where access is already limited to admins (User::canAccessPanel).
 */
class TournamentPolicy
{
    /** A delegate sees only his own tournaments; an admin sees every tournament. */
    public function openDelegatePanel(User $user, Tournament $tournament): bool
    {
        return $user->is_active
            && ($user->isAdmin() || $tournament->delegate_id === $user->id);
    }

    /** Teams, players, draw and results: only until the tournament is submitted. */
    public function enterData(User $user, Tournament $tournament): bool
    {
        return $this->openDelegatePanel($user, $tournament)
            && in_array($tournament->status, [TournamentStatus::Planned, TournamentStatus::InProgress], true);
    }
}
