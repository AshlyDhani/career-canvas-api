@extends('emails.layout')

@section('eyebrow', now()->setTimezone((string) config('newsletter.timezone', 'Africa/Harare'))->format('D j M Y'))
@section('pill', 'Technology jobs')
@section('heading', $jobs->count() === 1 ? '1 new Technology job' : $jobs->count().' new Technology jobs')
@section('intro', 'Newly listed on '.config('seo.site.name').', with the closing date and how to apply for each.')

@section('content')
    @foreach ($jobs as $job)
        @include('emails.partials.job', ['job' => $job, 'detailed' => true])
    @endforeach

    <x-email.card padding="24px 28px">
        @include('emails.partials.button', ['url' => \App\Domains\Seo\Support\SiteUrl::category(\App\Domains\Seo\Support\Hubs::ZIMBABWE, \App\Domains\Jobs\Support\CategoryTaxonomy::TECHNOLOGY), 'label' => 'All Technology jobs'])
    </x-email.card>
@endsection

@section('footer')
    <p style="margin:0;">This is the automatic forward of every new Technology listing. Each job is sent once.</p>
@endsection
