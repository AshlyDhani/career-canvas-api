{{--
    The page a job seeker opens from "Read it and send": the email as it will
    go, the two PDFs, and the Send button. Reached by a signed link only.
--}}
@extends('layouts.bare')

@section('title', 'Your application for '.$application->job_title)
@section('robots', 'noindex, nofollow')

@php
    use App\Domains\AutoApply\Enums\ApplicationState;
    $waiting = $application->isWaiting();
@endphp

@push('head')
<style>
    body { margin:0; background:#f1f4f8; font-family:-apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color:#1e293b; font-size:15px; line-height:1.6; }
    .wrap { max-width:680px; margin:0 auto; padding:24px 16px 56px; }
    .head { background:#0a1930; color:#fff; border-radius:20px; padding:26px 28px; }
    .head small { display:block; color:#c6f24e; font-weight:700; letter-spacing:.08em; text-transform:uppercase; font-size:11px; }
    .head h1 { margin:8px 0 4px; font-size:24px; line-height:1.25; }
    .head p { margin:0; color:#b9c5d8; }
    .card { background:#fff; border-radius:20px; padding:22px 28px; margin-top:12px; }
    .label { margin:0 0 10px; font-size:11px; font-weight:700; letter-spacing:.1em; text-transform:uppercase; color:#64748b; }
    .warn { background:#fff7ed; border:1px solid #fed7aa; color:#7c2d12; }
    .warn .label { color:#9a3412; }
    .note { background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; font-weight:600; }
    .bad { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; font-weight:600; }
    .body { white-space:pre-wrap; margin:0; color:#334155; }
    .files a { display:inline-block; margin:0 8px 8px 0; padding:9px 14px; border:1px solid #d5dce6; border-radius:10px; color:#0a1930; font-weight:700; text-decoration:none; font-size:14px; }
    .files span { display:inline-block; margin:0 8px 8px 0; padding:9px 14px; border:1px dashed #d5dce6; border-radius:10px; color:#475569; font-size:14px; }
    .actions { display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
    button { font:inherit; cursor:pointer; border-radius:12px; padding:13px 26px; font-weight:700; }
    .send { background:#c6f24e; border:1px solid #c6f24e; color:#0a1930; }
    .skip { background:#fff; border:1px solid #d5dce6; color:#475569; }
    ul { margin:0; padding-left:18px; }
    .muted { color:#64748b; font-size:13px; margin:10px 0 0; }
</style>
@endpush

@section('content')
<div class="wrap">
    <div class="head">
        <small>Auto apply</small>
        <h1>{{ $application->job_title }}</h1>
        <p>{{ $application->company_name ?: 'Employer not named' }}</p>
    </div>

    @if (session('done'))
        <div class="card note">{{ session('done') }}</div>
    @endif
    @if (session('problem'))
        <div class="card bad">{{ session('problem') }}</div>
    @endif

    @unless ($waiting)
        <div class="card">
            <p class="label">Where it stands</p>
            <p style="margin:0;">
                @switch($application->status)
                    @case(ApplicationState::Sent)
                        Sent to {{ $application->to_email }} on {{ $application->sent_at?->format('j M Y, H:i') }}.
                        @break
                    @case(ApplicationState::Skipped)
                        Not sent. {{ $application->error }}
                        @break
                    @case(ApplicationState::Queued)
                        Being written again. You will get a new email when it is ready.
                        @break
                    @default
                        {{ $application->status->label() }}. {{ $application->error }}
                @endswitch
            </p>
        </div>
    @endunless

    @if ($waiting && $application->warnings)
        <div class="card warn">
            <p class="label">Before you send</p>
            <ul>
                @foreach ($application->warnings as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (filled($application->body))
        <div class="card">
            <p class="label">The email</p>
            <p style="margin:0 0 4px;"><strong>To:</strong> {{ $application->to_email }}</p>
            <p style="margin:0 0 12px;"><strong>Subject:</strong> {{ $application->subject }}</p>
            <p class="body">{{ $application->body }}</p>
        </div>
    @endif

    @if ($application->hasDocuments())
        <div class="card files">
            <p class="label">Attached</p>
            <a href="{{ $coverUrl }}" target="_blank" rel="noopener">Cover letter (PDF)</a>
            <a href="{{ $cvUrl }}" target="_blank" rel="noopener">CV (PDF)</a>
            @foreach ($documents as $document)
                <span>{{ $document->original_name }}</span>
            @endforeach
        </div>
    @endif

    @if ($waiting)
        <div class="card">
            <div class="actions">
                <form method="post" action="{{ $sendUrl }}">
                    @csrf
                    <button class="send" type="submit">Send to the employer</button>
                </form>
                <form method="post" action="{{ $skipUrl }}">
                    @csrf
                    <button class="skip" type="submit">Do not send</button>
                </form>
            </div>
            <p class="muted">Sending emails {{ $application->to_email }} from your name, with a copy to you. To change the wording, open Auto apply in your account.</p>
        </div>
    @endif

    @if ($application->job_url)
        <p class="muted" style="text-align:center; margin-top:18px;"><a href="{{ $application->job_url }}" style="color:#0d7a6f; font-weight:700;">Read the advert</a></p>
    @endif
</div>
@endsection
