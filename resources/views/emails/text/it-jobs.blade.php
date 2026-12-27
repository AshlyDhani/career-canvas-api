{!! $jobs->count() === 1 ? '1 new Technology job' : $jobs->count().' new Technology jobs' !!} on {!! config('seo.site.name') !!}

@foreach ($jobs as $job)
{!! $loop->iteration !!}. {!! $job->title !!}{!! $job->company?->name ? ' at '.$job->company->name : '' !!}
{!! implode(' | ', array_filter([$job->location_label, $job->employment_type])) !!}
   Deadline: {!! $job->deadline_at ? $job->deadline_at->format('j M Y') : 'No closing date stated' !!}
   How to apply: {!! filled($job->application_instructions) ? trim((string) preg_replace('/\s+/', ' ', $job->application_instructions)) : (filled($job->apply_url) ? $job->apply_url : 'See the original posting.') !!}
   {!! \App\Domains\Seo\Support\SiteUrl::job($job->slug) !!}

@endforeach
--
Automatic forward of every new Technology listing. Each job is sent once.
