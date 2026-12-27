@extends('emails.layout')

@php
    $daily = $subscriber->frequency === \App\Domains\Shared\Models\Subscriber::DAILY;
    $font = \App\Domains\Shared\Support\EmailStyle::FONT;
    $steps = [
        ['We watch the listings', 'New jobs are checked against your choices as they are published.'],
        [$daily ? 'You hear from us each morning' : 'You hear from us once a week', $daily ? 'Only on days when something new matches. No match, no email.' : 'One email with the week\'s matches. No match, no email.'],
        ['You stay in control', 'Every email has a link to change what you receive, or to stop.'],
    ];
@endphp

@section('eyebrow', 'Job alerts')
@section('pill', $updated ? 'Alert updated' : 'Welcome')
@section('heading', $updated ? 'Your job alert is updated' : 'You are on the list')
@section('intro', $updated
    ? 'From now on we will send you jobs that match the choices below.'
    : 'Thanks for subscribing. We will send you new vacancies that match the choices below, and nothing else.')

@section('content')
    <x-email.card padding="26px 28px 28px 28px">
        @include('emails.partials.label', ['text' => 'Your alert'])
        @include('emails.partials.alert-summary')

        <p style="margin:20px 0 18px 0; font-size:15px; line-height:24px; color:#1e293b;">
            @if ($matching > 0)
                <strong style="font-weight:700; color:#0a1930;">{{ $matching === 1 ? '1 open job matches' : number_format($matching).' open jobs match' }}</strong> this alert right now. You do not have to wait for the first email to see {{ $matching === 1 ? 'it' : 'them' }}.
            @else
                Nothing matches this alert right now. The moment something does, it will be in your next email.
            @endif
        </p>
        @include('emails.partials.button', ['url' => $listingUrl, 'label' => $matching > 0 ? 'See matching jobs' : 'Browse all jobs'])
    </x-email.card>

    @unless ($updated)
        <x-email.card padding="26px 28px 14px 28px">
            @include('emails.partials.label', ['text' => 'What happens next', 'gap' => 16])
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                @foreach ($steps as [$title, $text])
                    <tr>
                        <td width="30" valign="top" style="width:30px; padding:0 0 14px 0;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td width="26" height="26" align="center" valign="middle" bgcolor="#0a1930" style="width:26px; height:26px; background-color:#0a1930; border-radius:999px; font-family:{!! $font !!}; font-size:12px; line-height:26px; font-weight:700; color:#c6f24e;">{{ $loop->iteration }}</td>
                                </tr>
                            </table>
                        </td>
                        <td valign="top" style="padding:0 0 14px 12px; font-family:{!! $font !!};">
                            <p style="margin:2px 0 0 0; font-size:15px; line-height:22px; font-weight:700; color:#0a1930;">{{ $title }}</p>
                            <p style="margin:2px 0 0 0; font-size:14px; line-height:21px; color:#64748b;">{{ $text }}</p>
                        </td>
                    </tr>
                @endforeach
            </table>
        </x-email.card>
    @endunless

    @include('emails.partials.whatsapp-channel')

    <x-email.card padding="20px 28px">
        <p style="margin:0; font-size:14px; line-height:22px; color:#64748b;">
            Want different categories, another city or fewer emails?
            <a href="{{ $subscriber->manageUrl() }}" style="color:#0d7a6f; font-weight:700; text-decoration:underline;">Change your alert</a> at any time.
            If you did not ask for this, <a href="{{ $subscriber->manageUrl() }}#unsubscribe" style="color:#64748b; text-decoration:underline;">unsubscribe here</a> and you will not hear from us again.
        </p>
    </x-email.card>
@endsection

@section('footer')
    @include('emails.partials.subscriber-footer')
@endsection
