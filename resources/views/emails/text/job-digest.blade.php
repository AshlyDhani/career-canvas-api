@php
    $settings = app(\App\Domains\Shared\Services\AlertSettings::class);
    $channelUrl = $settings->whatsappChannelUrl();
@endphp
@if ($testCopy ?? false)
[Test copy: the links to change or stop the alert do not work in a test.]

@endif
{!! $total === 1 ? '1 new job matches your alert' : $total.' new jobs match your alert' !!}
{!! $headline !!}
@if ($settings->intro())

{!! $settings->intro() !!}
@endif

@foreach ($jobs as $job)
{!! $loop->iteration !!}. {!! $job->title !!}{!! $job->company?->name ? ' at '.$job->company->name : '' !!}
{!! implode(' | ', array_filter([$job->location_label ?: ($job->is_remote ? 'Remote' : null), $job->employment_type, $job->deadline_at ? 'Deadline '.$job->deadline_at->format('j M Y') : null])) !!}
   {!! \App\Domains\Seo\Support\SiteUrl::job($job->slug) !!}

@endforeach
@if ($total > $jobs->count())
Showing the {!! $jobs->count() !!} newest of {!! $total !!}.
@endif
See all matching jobs: {!! $listingUrl !!}
@if ($settings->promoteCv())

Free CV builder: {!! \App\Domains\Seo\Support\SiteUrl::to('/cv/builder') !!}
Have a professional write your CV: {!! \App\Domains\Seo\Support\SiteUrl::to('/cv') !!}
@endif
@if ($channelUrl)

Jobs on WhatsApp too. Follow our channel: {!! $channelUrl !!}
@endif

--
You are getting this because {!! $subscriber->contact !!} is subscribed to job alerts on {!! config('seo.site.name') !!}.
Change what you receive or unsubscribe: {!! $subscriber->manageUrl() !!}
