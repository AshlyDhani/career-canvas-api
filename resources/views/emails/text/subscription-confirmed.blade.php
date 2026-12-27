@php $channelUrl = app(\App\Domains\Shared\Services\AlertSettings::class)->whatsappChannelUrl(); @endphp
{!! $updated ? 'Your job alert is updated' : 'You are on the list' !!}

{!! $updated ? 'From now on we will send you jobs that match these choices.' : 'Thanks for subscribing to job alerts on '.config('seo.site.name').'. We will send you new vacancies that match these choices, and nothing else.' !!}

Job types:  {!! $summary['hubs'] !!}
Categories: {!! $summary['categories'] !!}
Cities:     {!! $summary['locations'] !!}
How often:  {!! $summary['frequency'] !!}

@if ($matching > 0)
{!! $matching === 1 ? '1 open job matches' : $matching.' open jobs match' !!} this alert right now: {!! $listingUrl !!}
@else
Nothing matches right now. The moment something does, it will be in your next email.
@endif
@if ($channelUrl)

Jobs on WhatsApp too. Follow our channel: {!! $channelUrl !!}
@endif

Change your alert or unsubscribe at any time: {!! $subscriber->manageUrl() !!}
If you did not ask for this, use the same link to unsubscribe.
