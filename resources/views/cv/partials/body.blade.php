{{--
    Shared CV body renderer used by every ATS template. Kept template-agnostic:
    templates supply the <style>, this partial supplies the structure. Section
    `content` is flexible JSON, so we defensively normalise the common shapes:
      - summary:        content.text (string)
      - skills/languages: content.items (list of strings)
      - everything else: content.items (list of {title, subtitle, period, location, bullets[]})
--}}
@php
    /** @var \Illuminate\Support\Collection $sections */
    $labelFor = function ($section) {
        if (! empty($section->heading)) {
            return $section->heading;
        }
        return ucwords(str_replace(['_', '-'], ' ', $section->type->value));
    };
@endphp

{{-- Free-plan line. A fixed element is repeated by dompdf at the foot of every page. --}}
@if (! empty($watermark))
    <div style="position: fixed; left: 0; right: 0; bottom: -26px; text-align: center; font-size: 7.5pt; font-style: normal; letter-spacing: 0.3px; color: #9aa3ad;">{{ $watermark }}</div>
@endif

<header class="cv-header">
    <h1 class="cv-name">{{ $identity['name'] }}</h1>
    @if(!empty($identity['headline']))
        <div class="cv-headline">{{ $identity['headline'] }}</div>
    @endif
    <div class="cv-contact">
        @php
            $bits = array_filter([
                $identity['email'] ?? null,
                $identity['phone'] ?? null,
                $identity['location'] ?? null,
            ]);
        @endphp
        {{ implode('  ·  ', $bits) }}
    </div>
</header>

@foreach($sections as $section)
    @php $content = $section->content ?? []; @endphp
    <section class="cv-section">
        <h2 class="cv-section-title">{{ $labelFor($section) }}</h2>

        @if($section->type->value === 'summary')
            <p class="cv-text">{{ $content['text'] ?? ($content[0] ?? '') }}</p>

        @elseif(in_array($section->type->value, ['skills', 'languages'], true))
            @php $items = $content['items'] ?? (array_is_list($content) ? $content : []); @endphp
            <p class="cv-inline-list">{{ implode('  ·  ', array_map(fn ($i) => is_array($i) ? ($i['name'] ?? '') : $i, $items)) }}</p>

        @else
            @php $items = $content['items'] ?? (array_is_list($content) ? $content : []); @endphp
            @foreach($items as $item)
                @php $item = (array) $item; @endphp
                <div class="cv-entry">
                    <div class="cv-entry-head">
                        <span class="cv-entry-title">{{ $item['title'] ?? $item['qualification'] ?? '' }}</span>
                        @if(!empty($item['period']) || !empty($item['start']))
                            <span class="cv-entry-period">{{ $item['period'] ?? trim(($item['start'] ?? '').' – '.($item['end'] ?? 'Present'), ' –') }}</span>
                        @endif
                    </div>
                    @php $sub = array_filter([$item['subtitle'] ?? $item['company'] ?? $item['institution'] ?? null, $item['location'] ?? null]); @endphp
                    @if($sub)
                        <div class="cv-entry-sub">{{ implode('  ·  ', $sub) }}</div>
                    @endif
                    @if(!empty($item['text']))
                        <p class="cv-text">{{ $item['text'] }}</p>
                    @endif
                    @if(!empty($item['bullets']) && is_array($item['bullets']))
                        <ul class="cv-bullets">
                            @foreach($item['bullets'] as $bullet)
                                <li>{{ $bullet }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        @endif
    </section>
@endforeach
