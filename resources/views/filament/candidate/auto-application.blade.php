{{-- One written application, read in a dialog: the email as it goes, and what to know about it. --}}
<div class="space-y-4 text-sm leading-6">
    @if ($application->reason)
        <p class="text-gray-600 dark:text-gray-300">{{ $application->reason }}</p>
    @endif

    @if ($application->warnings)
        <div class="rounded-lg border border-warning-300 bg-warning-50 p-3 text-warning-800 dark:border-warning-700 dark:bg-warning-950 dark:text-warning-200">
            <p class="font-semibold">Before you send</p>
            <ul class="ml-4 mt-1 list-disc">
                @foreach ($application->warnings as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($application->error)
        <p class="rounded-lg border border-gray-200 bg-gray-50 p-3 text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">{{ $application->error }}</p>
    @endif

    @if (filled($application->body))
        <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
            <p><span class="font-semibold">To:</span> {{ $application->to_email }}</p>
            <p><span class="font-semibold">Subject:</span> {{ $application->subject }}</p>
            <p class="mt-3 whitespace-pre-wrap text-gray-700 dark:text-gray-200">{{ $application->body }}</p>
        </div>
        <p class="text-gray-500">The cover letter and the CV written for this job are in the row's menu, as PDFs.</p>
    @endif

    @if ($application->job_url)
        <p><a class="font-semibold text-primary-600 underline" href="{{ $application->job_url }}" target="_blank" rel="noopener">Read the advert</a></p>
    @endif
</div>
