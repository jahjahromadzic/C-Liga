<?php

namespace App\Http\Responses;

use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where a user goes after signing in (with or without two-factor).
 *
 * It is always a full page load: an admin who first opened /admin is sent back there,
 * and Filament pages cannot be shown inside the Inertia (React) app.
 */
class SignedInResponse implements LoginResponse, TwoFactorLoginResponse
{
    public function toResponse($request): Response
    {
        return Inertia::location(redirect()->intended(Fortify::redirects('login')));
    }
}
