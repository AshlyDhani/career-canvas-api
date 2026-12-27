<?php

namespace App\Domains\Web\Http\Controllers;

use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Http\Resources\UserResource;
use App\Filament\Support\Panels;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * One sign-in for the public site and the panels.
 *
 * The public pages keep who is signed in as an API token in the browser
 * (localStorage), so they can be cached and stay cookie free. The panels
 * (/admin, /recruit, /account) use a normal session. These endpoints carry a
 * sign-in from one to the other, so nobody is asked for a password twice.
 */
class PanelSessionController extends Controller
{
    /**
     * POST /panel/enter: trade the site's API token for a panel session and go
     * to the panel. Posted by the panel sign-in page when the browser already
     * holds a token.
     */
    public function enter(Request $request): RedirectResponse
    {
        $this->sameOrigin($request);

        $token = PersonalAccessToken::findToken((string) $request->input('token'));
        $user = $token?->tokenable;

        if (! $user instanceof User || ($token->expires_at !== null && $token->expires_at->isPast())) {
            // A stale token: show the sign-in form the visitor came from.
            return redirect()->to($this->loginPath((string) $request->input('panel')));
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        $intended = $request->session()->pull('url.intended');

        return redirect()->to(Panels::owns($user, $intended) ? $intended : Panels::homeFor($user));
    }

    /**
     * POST /panel/site-session: the other direction. A panel page asks for an
     * API token so the public pages (CV builder, job applications) know the
     * visitor too.
     */
    public function siteSession(Request $request): JsonResponse
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return response()->json([
            'token' => $user->createToken('panel')->plainTextToken,
            'user' => (new UserResource($user))->toArray($request),
        ]);
    }

    /** POST /panel/leave: the public site signed out, so the panel session ends too. */
    public function leave(Request $request): Response
    {
        $this->sameOrigin($request);

        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    /** GET /signed-out: where a panel sign-out lands. Clears the site's token in the browser. */
    public function signedOut(): View
    {
        return view('filament.panels.signed-out');
    }

    /** These posts carry no CSRF token (the pages posting them are cached), so the origin is checked. */
    private function sameOrigin(Request $request): void
    {
        $origin = $request->headers->get('Origin');

        if (filled($origin) && $origin !== 'null') {
            abort_unless(parse_url($origin, PHP_URL_HOST) === $request->getHost(), 403);
        }
    }

    private function loginPath(string $panel): string
    {
        return '/'.(Panels::PATHS[$panel] ?? Panels::PATHS[Panels::CANDIDATE]).'/login';
    }
}
