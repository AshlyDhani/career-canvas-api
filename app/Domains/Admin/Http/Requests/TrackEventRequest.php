<?php

namespace App\Domains\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A public analytics beacon. Only a curated allow-list of event types may be
 * written from the client so the stream can't be polluted with arbitrary slugs.
 */
class TrackEventRequest extends FormRequest
{
    /** Client-writable analytics event types (server-side flows use others directly). */
    public const PUBLIC_EVENTS = [
        'job_view',
        'search',
        'application',
        'cv_registration',
        'cv_download',
        'employer_registration',
        'conversion',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'event_type' => ['required', Rule::in(self::PUBLIC_EVENTS)],
            'hub' => ['nullable', Rule::in(['zimbabwe', 'cruise-ship', 'remote'])],
            'subject_type' => ['nullable', 'string', 'max:64'],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
