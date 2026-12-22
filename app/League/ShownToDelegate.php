<?php

namespace App\League;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * For exceptions whose message (in Bosnian) is meant for the delegate:
 * he stays on the same page and sees the message.
 */
trait ShownToDelegate
{
    public function render(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $this->getMessage()]);

        return back();
    }
}
