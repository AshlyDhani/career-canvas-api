<?php

namespace App\Domains\Web\Http\Controllers;

use App\Domains\Admin\Models\Promotion;
use App\Domains\Shared\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The two counters behind a partner promotion.
 *
 * GET /go/{promotion} is where an affiliate or client link points: it counts
 * the click and sends the visitor on. The address a visitor is sent to is
 * always the one saved on the promotion, never one from the request, so this
 * cannot be used to redirect anywhere else.
 *
 * POST /go/{promotion}/seen is called by the page when the promotion has been
 * on screen for a moment (resources/js/app.js), and counts the view.
 */
class PromotionClickController extends Controller
{
    private const BOTS = '/bot|crawl|spider|slurp|preview|scan|monitor|fetch|curl|wget|python|headless|lighthouse/i';

    public function go(Request $request, Promotion $promotion): RedirectResponse
    {
        $target = (string) $promotion->target_url;

        abort_unless(preg_match('#^https?://#i', $target) === 1, 404);

        $this->count($request, $promotion, 'clicks');

        return redirect()->away($target, 302, [
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function seen(Request $request, Promotion $promotion): Response
    {
        $this->count($request, $promotion, 'views');

        return response()->noContent();
    }

    private function count(Request $request, Promotion $promotion, string $column): void
    {
        if (preg_match(self::BOTS, (string) $request->userAgent()) === 1) {
            return;
        }

        // Straight to the table: no model events, so no page cache is flushed for a click or a view,
        // and "last changed" stays as it was (a count is not an edit).
        Promotion::query()->toBase()->where('id', $promotion->getKey())->increment($column);
    }
}
