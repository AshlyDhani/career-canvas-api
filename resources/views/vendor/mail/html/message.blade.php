{{-- Notification mails (MailMessage): the framework layout with the site's name, link and footer. --}}
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="\App\Domains\Seo\Support\SiteUrl::home()">
{{ config('seo.site.name') }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ config('seo.site.name') }}@if (config('site.contact_location')) · {{ config('site.contact_location') }}@endif. We never charge job seekers a fee to apply.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
