<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The first page after signing in: admins go to the admin panel, delegates to their tournaments.
 */
class DashboardController extends Controller
{
    public function __invoke(#[CurrentUser] User $user): Response
    {
        // The admin panel (Filament) is not an Inertia page, so it needs a full page load.
        return $user->isAdmin()
            ? Inertia::location('/admin')
            : redirect()->route('delegate.tournaments.index');
    }
}
