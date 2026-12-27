{{--
    One job in a mail, as a card of its own: the employer's initials tile, the
    title, employer and place, a row of tags, then the closing date beside the
    button that opens the listing.
    $detailed adds how to apply (used by the Technology forward).
--}}
@php
    use App\Domains\Seo\Support\SiteUrl;
    use App\Domains\Shared\Support\EmailStyle;
    use Illuminate\Support\Str;

    $font = EmailStyle::FONT;
    $url = SiteUrl::job($job->slug);
    $company = $job->company?->name;
    $place = $job->location_label ?: ($job->is_remote ? 'Remote' : null);
    $tile = EmailStyle::tile($job->company, (string) $job->title);
    $tags = array_values(array_filter([$job->employment_type, $job->category?->name]));
    $deadline = $job->deadline_at;
    $urgent = $deadline !== null && $deadline->isFuture() && now()->diffInDays($deadline) < 5;
    $fresh = $job->published_at !== null && $job->published_at->greaterThan(now()->subDay());
@endphp
<x-email.card padding="22px 24px 20px 24px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr>
            <td width="48" valign="top" style="width:48px;">
                <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                    <tr>
                        <td width="48" height="48" align="center" valign="middle" bgcolor="{{ $tile['bg'] }}" style="width:48px; height:48px; background-color:{{ $tile['bg'] }}; border-radius:14px; font-family:{!! $font !!}; font-size:16px; line-height:48px; font-weight:800; letter-spacing:0.3px; color:{{ $tile['fg'] }};">{{ $tile['initials'] }}</td>
                    </tr>
                </table>
            </td>
            <td valign="top" style="padding-left:14px; font-family:{!! $font !!};">
                <a href="{{ $url }}" style="font-size:17px; line-height:23px; font-weight:700; letter-spacing:-0.1px; color:#0a1930; text-decoration:none;">{{ $job->title }}</a>
                @if ($company || $place)
                    <p style="margin:3px 0 0 0; font-size:14px; line-height:21px; color:#64748b;">
                        @if ($company)<span style="color:#1e293b; font-weight:600;">{{ $company }}</span>@endif
                        @if ($company && $place)<span style="color:#c3cbd6;">&nbsp;&middot;&nbsp;</span>@endif
                        {{ $place }}
                    </p>
                @endif
            </td>
        </tr>
    </table>

    @if ($tags !== [] || $job->salary_display || $fresh)
        <p style="margin:14px 0 0 0; font-size:0; line-height:0;">
            @if ($fresh)
                <span style="display:inline-block; margin:0 6px 6px 0; padding:3px 10px; background-color:#0a1930; border-radius:999px; font-family:{!! $font !!}; font-size:12px; line-height:18px; font-weight:700; color:#c6f24e;">New today</span>
            @endif
            @foreach ($tags as $tag)
                <span style="display:inline-block; margin:0 6px 6px 0; padding:3px 10px; background-color:#f1f4f8; border-radius:999px; font-family:{!! $font !!}; font-size:12px; line-height:18px; font-weight:600; color:#475569;">{{ $tag }}</span>
            @endforeach
            @if ($job->salary_display)
                <span style="display:inline-block; margin:0 6px 6px 0; padding:3px 10px; background-color:#e9f7df; border-radius:999px; font-family:{!! $font !!}; font-size:12px; line-height:18px; font-weight:700; color:#3f7d19;">{{ $job->salary_display }}</span>
            @endif
        </p>
    @endif

    @if ($detailed ?? false)
        <p style="margin:10px 0 0 0; font-size:14px; line-height:22px; color:#1e293b;">
            <strong style="font-weight:700;">How to apply:</strong>
            @if (filled($job->application_instructions))
                {!! nl2br(e($job->application_instructions)) !!}
            @elseif (filled($job->apply_url))
                Apply at <a href="{{ $job->apply_url }}" style="color:#0d7a6f; text-decoration:underline; word-break:break-all;">{{ $job->apply_url }}</a>
            @else
                See the original posting for how to apply.
            @endif
        </p>
        @if ($job->source_url && $job->source_url !== $job->apply_url)
            <p style="margin:6px 0 0 0; font-size:13px; line-height:20px;">
                <a href="{{ $job->source_url }}" style="color:#64748b; text-decoration:underline;">Original posting{{ $job->source_name ? ' ('.Str::limit($job->source_name, 40).')' : '' }}</a>
            </p>
        @endif
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:12px;">
        <tr>
            <td valign="middle" style="padding:14px 12px 0 0; border-top:1px solid #edf0f5; font-family:{!! $font !!}; font-size:13px; line-height:19px; color:{{ $urgent ? '#b45309' : '#64748b' }};">
                @if ($deadline)
                    <strong style="font-weight:700;">{{ $urgent ? 'Closing soon:' : 'Deadline:' }}</strong> {{ $deadline->format('j M Y') }}@if ($deadline->isFuture()) <span style="white-space:nowrap;">({{ $deadline->diffForHumans() }})</span>@endif
                @else
                    No closing date stated
                @endif
            </td>
            <td align="right" valign="middle" width="1" style="padding:14px 0 0 0; border-top:1px solid #edf0f5; white-space:nowrap;">
                @include('emails.partials.button', ['url' => $url, 'label' => 'View job', 'style' => 'dark', 'size' => 'small', 'align' => 'right'])
            </td>
        </tr>
    </table>
</x-email.card>
