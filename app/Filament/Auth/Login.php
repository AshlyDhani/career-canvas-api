<?php

namespace App\Filament\Auth;

use App\Filament\Support\Panels;
use App\Models\User;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Facades\Filament;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Filament\Pages\Auth\Login as BaseLogin;

/**
 * Sign-in shared by the three panels. Someone who signs in at the wrong door
 * (a candidate on the employer page, say) is not told their password is wrong:
 * they are signed in and sent to their own panel.
 */
class Login extends BaseLogin
{
    public function authenticate(): ?LoginResponse
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $data = $this->form->getState();

        if (! Filament::auth()->attempt($this->getCredentialsFromFormData($data), $data['remember'] ?? false)) {
            $this->throwFailureValidationException();
        }

        session()->regenerate();

        $user = Filament::auth()->user();

        if ($user instanceof User && ! $user->canAccessPanel(Filament::getCurrentPanel())) {
            session()->forget('url.intended');
            $this->redirect(Panels::homeFor($user));

            return null;
        }

        return app(LoginResponse::class);
    }
}
