<?php

namespace App\League;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use RuntimeException;

/**
 * A team or a player cannot be added, changed or removed.
 * The message is shown to the delegate (in Bosnian) on the page he came from.
 */
final class RegistrationException extends RuntimeException
{
    public function render(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $this->getMessage()]);

        return back();
    }
}
