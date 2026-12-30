An application is ready to send

Nothing has gone to the employer yet. Read it, then send it with one button:
{!! $reviewUrl !!}

Job: {!! $application->job_title !!}{!! $application->company_name ? ' ('.$application->company_name.')' : '' !!}
It will be emailed to {!! $application->to_email !!}, with a copy to you.
@if ($application->warnings)

Before you send:
@foreach ($application->warnings as $warning)
- {!! $warning !!}
@endforeach
@endif

Subject: {!! $application->subject !!}

{!! $application->body !!}

The cover letter and the CV written for this job are attached as PDFs.
