<?php

namespace App\Domains\AutoApply\Http\Controllers;

use App\Domains\AutoApply\Models\AutoApplication;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\AutoApply\Services\AutoApply;
use App\Domains\Shared\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The page behind the "Read it and send" link in the email a job seeker gets
 * when an application is waiting. Every address here is signed and runs out
 * after a fortnight, so the link works from a phone without signing in.
 *
 * Opening a link sends nothing. Mail scanners and link previews open links on
 * their own; only the Send button (a POST) emails the employer.
 */
class ReviewController extends Controller
{
    private const DAYS = 14;

    public static function link(AutoApplication $application, string $route = 'review', array $extra = []): string
    {
        return URL::temporarySignedRoute("auto-apply.{$route}", now()->addDays(self::DAYS), ['application' => $application->id, ...$extra]);
    }

    public function show(AutoApplication $application): View
    {
        return view('auto-apply.review', [
            'application' => $application,
            'documents' => ($profile = AutoApplyProfile::query()->where('user_id', $application->user_id)->first())
                ? app(AutoApply::class)->documents($profile)
                : collect(),
            'sendUrl' => self::link($application, 'send'),
            'skipUrl' => self::link($application, 'skip'),
            'coverUrl' => self::link($application, 'pdf', ['which' => 'cover-letter']),
            'cvUrl' => self::link($application, 'pdf', ['which' => 'cv']),
        ]);
    }

    public function pdf(AutoApplication $application, string $which): StreamedResponse
    {
        $path = $which === 'cv' ? $application->cv_path : $application->cover_path;
        $disk = Storage::disk(AutoApplyProfile::DISK);

        abort_if(blank($path) || ! $disk->exists($path), 404);

        return $disk->response($path, $which === 'cv' ? 'CV.pdf' : 'Cover Letter.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function send(AutoApplication $application, AutoApply $autoApply): RedirectResponse
    {
        try {
            $autoApply->send($application);
        } catch (RuntimeException $e) {
            return redirect(self::link($application))->with('problem', $e->getMessage());
        }

        return redirect(self::link($application))->with('done', 'Sent. A copy is on its way to your inbox.');
    }

    public function skip(AutoApplication $application, AutoApply $autoApply): RedirectResponse
    {
        $autoApply->skip($application);

        return redirect(self::link($application));
    }
}
