<?php

namespace App\Providers\Filament\Concerns;

use App\Filament\Auth\Login;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * What the admin, employer and candidate panels have in common: the look, the
 * session middleware, and the two snippets that keep a panel sign-in and the
 * public site's sign-in in step (see PanelSessionController).
 */
trait ConfiguresPanel
{
    protected function shared(Panel $panel, string $id): Panel
    {
        return $panel
            ->login(Login::class)
            ->brandLogo(asset('logo-dark.png'))
            ->darkModeBrandLogo(asset('logo-light.png'))
            ->brandLogoHeight('2rem')
            ->favicon(asset('favicon.ico'))
            ->colors(['primary' => Color::Emerald])
            ->sidebarCollapsibleOnDesktop()
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE,
                fn (): string => view('filament.panels.enter', ['panel' => $id])->render(),
                scopes: Login::class,
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => auth()->check() && filament()->getCurrentPanel()?->getId() === $id
                    ? view('filament.panels.site-session', ['email' => auth()->user()->email])->render()
                    : '',
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ]);
    }
}
