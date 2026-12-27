@props(['url'])
{{-- The logo. Its alt text is styled as the wordmark, so the header still reads with images blocked. --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;"><img src="{{ \App\Domains\Shared\Support\EmailStyle::logoUrl() }}" width="176" height="31" alt="ZimbabweJobs" style="display: block; width: 176px; height: auto; max-width: 176px; border: 0; color: #0a1930; font-size: 21px; font-weight: 800;"></a>
</td>
</tr>
