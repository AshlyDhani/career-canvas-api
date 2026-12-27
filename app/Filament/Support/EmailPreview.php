<?php

namespace App\Filament\Support;

use Illuminate\Contracts\View\View;
use Illuminate\Mail\Mailable;

/**
 * Shows an email inside a panel dialog (a table or page action's
 * modalContent), rendered exactly as it would be sent.
 */
class EmailPreview
{
    public static function content(Mailable $mail, ?string $note = null): View
    {
        // Links open in a new tab instead of loading the site inside the frame.
        $html = preg_replace('/<head>/i', '<head><base target="_blank">', (string) $mail->render(), 1);

        return view('filament.newsletter.email-preview', [
            'html' => $html,
            'subject' => $mail->envelope()->subject,
            'note' => $note,
        ]);
    }
}
