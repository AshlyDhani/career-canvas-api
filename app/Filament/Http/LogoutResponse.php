<?php

namespace App\Filament\Http;

use Filament\Http\Responses\Auth\Contracts\LogoutResponse as Responsable;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

/**
 * Signing out of a panel also signs the browser out of the public site: the
 * /signed-out page drops the site's stored token, then goes home.
 */
class LogoutResponse implements Responsable
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        return redirect()->to('/signed-out');
    }
}
