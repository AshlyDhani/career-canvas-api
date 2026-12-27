{{-- Why the reader got this mail, and the two ways out of it. --}}
<p style="margin:0;">
    You are getting this because <span style="color:#1e293b;">{{ $subscriber->contact }}</span> is subscribed to job alerts on {{ config('seo.site.name') }}.
</p>
<p style="margin:8px 0 0 0;">
    <a href="{{ $subscriber->manageUrl() }}" style="color:#0d7a6f; font-weight:700; text-decoration:underline;">Change what I receive</a>
    <span style="color:#c3cbd6;">&nbsp;&nbsp;|&nbsp;&nbsp;</span>
    <a href="{{ $subscriber->manageUrl() }}#unsubscribe" style="color:#6b7a90; text-decoration:underline;">Unsubscribe</a>
</p>
