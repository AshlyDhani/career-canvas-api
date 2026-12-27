@extends('emails.layout')

@php
    $settings = app(\App\Domains\Shared\Services\AlertSettings::class);
    $note = $settings->intro();
    $more = $total - $jobs->count();
@endphp

@section('eyebrow', now()->setTimezone($settings->timezone())->format('D j M Y'))
@section('pill', $subscriber->frequency === \App\Domains\Shared\Models\Subscriber::DAILY ? 'Daily job alert' : 'Weekly job alert')
@section('heading', $total === 1 ? '1 new job matches your alert' : number_format($total).' new jobs match your alert')
@section('intro', $headline)

@section('content')
    @if ($testCopy ?? false)
        <x-email.card bg="#fff7e0" padding="16px 24px">
            <p style="margin:0; font-size:14px; line-height:21px; color:#7a5200;">
                <strong style="font-weight:700;">Test copy.</strong> This is how the newsletter looks to a subscriber. The links to change or stop the alert do not work in a test.
            </p>
        </x-email.card>
    @endif

    @if ($note)
        <x-email.card padding="22px 28px">
            @include('emails.partials.label', ['text' => 'From the team', 'gap' => 6, 'color' => '#0d7a6f'])
            <p style="margin:0; font-size:15px; line-height:24px; color:#1e293b;">{!! nl2br(e($note)) !!}</p>
        </x-email.card>
    @endif

    @foreach ($jobs as $job)
        @include('emails.partials.job', ['job' => $job])
    @endforeach

    <x-email.card padding="26px 28px 28px 28px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
            <tr>
                <td class="stack" valign="middle" style="font-family:{!! \App\Domains\Shared\Support\EmailStyle::FONT !!};">
                    <p style="margin:0; font-size:17px; line-height:24px; font-weight:700; color:#0a1930;">
                        {{ $more > 0 ? 'Showing the '.$jobs->count().' newest' : 'Apply early' }}
                    </p>
                    <p style="margin:4px 0 0 0; font-size:14px; line-height:21px; color:#64748b;">
                        @if ($more > 0)
                            There {{ $more === 1 ? 'is 1 more' : 'are '.number_format($more).' more' }} on the site.
                        @else
                            Most employers shortlist as applications come in.
                        @endif
                    </p>
                </td>
                <td class="stack stack-gap" valign="middle" align="right" style="padding-left:16px;">
                    @include('emails.partials.button', ['url' => $listingUrl, 'label' => 'See all matching jobs', 'align' => 'right'])
                </td>
            </tr>
        </table>
    </x-email.card>

    <x-email.card padding="22px 28px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
            <tr>
                <td class="stack" valign="middle" style="font-family:{!! \App\Domains\Shared\Support\EmailStyle::FONT !!};">
                    @include('emails.partials.label', ['text' => 'Your alert', 'gap' => 4])
                    <p style="margin:0; font-size:15px; line-height:22px; font-weight:600; color:#0a1930;">{{ $headline }}</p>
                    <p style="margin:4px 0 0 0; font-size:14px; line-height:21px; color:#64748b;">Not quite the right jobs? Pick the categories and cities you care about and we will only send those.</p>
                </td>
                <td class="stack stack-gap" valign="middle" align="right" style="padding-left:16px; white-space:nowrap;">
                    @include('emails.partials.button', ['url' => $subscriber->manageUrl(), 'label' => 'Tune my alert', 'style' => 'quiet', 'size' => 'small', 'align' => 'right', 'arrow' => false])
                </td>
            </tr>
        </table>
    </x-email.card>

    @include('emails.partials.cv-services')
    @include('emails.partials.whatsapp-channel')
@endsection

@section('footer')
    @include('emails.partials.subscriber-footer')
@endsection
