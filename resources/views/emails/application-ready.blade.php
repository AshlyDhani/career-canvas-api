{{--
    To the job seeker: an application is written and waits for their Send.

    $application  the AutoApplication
    $reviewUrl    the signed page where it is read and sent
--}}
@extends('emails.layout')

@section('eyebrow', 'Auto apply')
@section('pill', 'Waiting for you')
@section('heading', 'An application is ready to send')
@section('intro', 'Nothing has gone to the employer yet. Read it, then send it with one button.')

@section('content')
    <x-email.card padding="26px 28px 28px 28px">
        @include('emails.partials.label', ['text' => 'The job'])
        <p style="margin:0; font-size:18px; line-height:26px; font-weight:800; color:#0a1930;">{{ $application->job_title }}</p>
        @if ($application->company_name)
            <p style="margin:2px 0 0 0; font-size:15px; line-height:22px; color:#475569;">{{ $application->company_name }}</p>
        @endif
        <p style="margin:12px 0 0 0; font-size:14px; line-height:22px; color:#64748b;">It will be emailed to <strong style="color:#0a1930;">{{ $application->to_email }}</strong>, with a copy to you.</p>
        @if ($application->reason)
            <p style="margin:12px 0 0 0; font-size:14px; line-height:22px; color:#475569;">{{ $application->reason }}</p>
        @endif
        <div style="height:20px; line-height:20px; font-size:0;">&nbsp;</div>
        @include('emails.partials.button', ['url' => $reviewUrl, 'label' => 'Read it and send'])
    </x-email.card>

    @if ($application->warnings)
        <x-email.card padding="22px 28px" bg="#fff7ed" border="#fed7aa">
            @include('emails.partials.label', ['text' => 'Before you send', 'color' => '#9a3412'])
            @foreach ($application->warnings as $warning)
                <p style="margin:0 0 8px 0; font-size:14px; line-height:22px; color:#7c2d12;">&bull; {{ $warning }}</p>
            @endforeach
        </x-email.card>
    @endif

    <x-email.card padding="22px 28px">
        @include('emails.partials.label', ['text' => 'The email that will be sent'])
        <p style="margin:0 0 10px 0; font-size:14px; line-height:22px; font-weight:700; color:#0a1930;">{{ $application->subject }}</p>
        <p style="margin:0; font-size:14px; line-height:22px; color:#475569;">{!! nl2br(e($application->body)) !!}</p>
        <p style="margin:14px 0 0 0; font-size:13px; line-height:20px; color:#64748b;">The cover letter and the CV written for this job are attached to this email as PDFs.</p>
    </x-email.card>
@endsection

@section('footer')
    <p style="margin:0;">
        You get this because auto apply is switched on in your {{ config('seo.site.name') }} account. Change it or switch it off under Auto apply in your account.
    </p>
@endsection
