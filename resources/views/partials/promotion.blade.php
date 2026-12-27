{{--
    One partner promotion, inside an ad position (components/ad-slot). The slot
    is a size container, so the layout follows the width of the position it is
    in, not the width of the screen: a card is a row in a wide banner position
    and a stack in a sidebar.
--}}
@php
    /** @var \App\Domains\Admin\Models\Promotion $promotion */
    $image = $promotion->imageUrl();
    $narrowImage = $promotion->narrowImageUrl();
    // On a card a picture is one of three things, told apart by its shape: a
    // square is a logo tile, a long thin one is a wordmark (the partner's name
    // as a logo, shown in place of the name), anything else is a photo.
    $ratio = $promotion->width && $promotion->height ? $promotion->width / $promotion->height : null;
    $logo = $ratio !== null && $ratio < 1.3;
    $wordmark = $ratio !== null && $ratio >= 3;
    // A picture's shape, so the page keeps its space before it loads. It is
    // never printed as width="728" height="90": ad blockers (Brave's Shields
    // among them) hide any picture carrying a standard advert size in those
    // attributes, whatever it is and wherever it comes from, and the position
    // is left an empty box. So the shape goes in as a ratio in lowest terms,
    // and for an advert its width in rem, which say the same to the browser
    // and match no such rule.
    //
    // An advert ($advert) is shown at the size it was made, never wider than
    // its position. A poster is a large file, so it is held to an advert's
    // size: 520 wide for a landscape one, 336 for a square or a box.
    $shape = function (?int $width, ?int $height, bool $advert = false): string {
        if (! $width || ! $height) {
            return '';
        }

        [$a, $b] = [$width, $height];
        while ($b) {
            [$a, $b] = [$b, $a % $b];
        }
        $style = 'aspect-ratio: '.intdiv($width, $a).' / '.intdiv($height, $a);

        if ($advert) {
            $style .= '; width: '.rtrim(rtrim(number_format($width / 16, 4, '.', ''), '0'), '.').'rem';
            $most = $width / $height >= 2.5 ? null : ($width / $height >= 1.5 ? 520 : 336);

            if ($most && $width > $most) {
                $style .= '; max-width: min(100%, '.$most.'px)';
            }
        }

        return ' style="'.$style.'"';
    };
@endphp

@if ($promotion->kind === \App\Domains\Admin\Models\Promotion::KIND_WIDGET)
    @php
        $hasNarrow = filled($promotion->narrow_embed_url) && (int) $promotion->narrow_height > 0;
        $pixels = fn (?int $pixels) => $pixels ? $pixels.'px' : '100%';
        $wide = [$pixels($promotion->width), $promotion->height.'px'];
        $narrow = $hasNarrow ? [$pixels($promotion->narrow_width), $promotion->narrow_height.'px'] : $wide;
        $fallback = filled($promotion->headline) && filled($promotion->target_url);
    @endphp
    {{--
        A partner's widget is made at one size and does not bend: squeezed, it
        is cut off. So the browser fits it (resources/js/app.js): the wide
        version where the position is wide enough for it, else the narrow
        one, else the nearest scaled down whole. The height kept here is a
        first guess, so the page moves as little as possible. The frame is
        made when the box is near the viewport, on top of the advert below,
        and is only shown once the widget has really drawn itself: a frame
        can load and stay a blank panel. Until then, and for good if it
        never draws or a blocker stops it, the advert below is the advert.
    --}}
    @if (filled($promotion->headline))
        {{-- What the widget is, in our own words: a search box in a frame does not say. --}}
        <div class="mb-3 flex justify-center px-4">
            <div class="flex items-center gap-3 text-left">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand">
                    <x-icon :name="$promotion->icon ?: 'search'" class="size-5" />
                </span>
                <span class="min-w-0">
                    <span class="block font-display text-base font-semibold leading-tight tracking-tight text-foreground">{{ $promotion->headline }}</span>
                    @if ($promotion->body)
                        <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">{{ $promotion->body }}</span>
                    @endif
                </span>
            </div>
        </div>
    @endif
    <div class="partner-frame relative mx-auto h-[var(--hn)] w-full max-w-[var(--wn)] overflow-hidden rounded-lg @2xl:h-[var(--hw)] @2xl:max-w-[var(--ww)]"
         style="--ww: {{ $wide[0] }}; --hw: {{ $wide[1] }}; --wn: {{ $narrow[0] }}; --hn: {{ $narrow[1] }};"
         data-embed="{{ $promotion->embed_url }}" data-size="{{ (int) $promotion->width ?: '' }}x{{ (int) $promotion->height }}"
         data-embed-narrow="{{ $hasNarrow ? $promotion->narrow_embed_url : $promotion->embed_url }}" data-size-narrow="{{ $hasNarrow ? ((int) $promotion->narrow_width ?: '').'x'.(int) $promotion->narrow_height : ((int) $promotion->width ?: '').'x'.(int) $promotion->height }}"
         data-title="{{ $promotion->name }}">
        @if ($fallback)
            {{-- Our own advert for the same offer, drawn as a poster: side by side in a wide box, stacked in a square or tall one. --}}
            <a href="{{ $promotion->href() }}" target="_blank" rel="{{ $promotion->rel() }}" class="group absolute inset-0 isolate @container overflow-hidden bg-[linear-gradient(135deg,#0b1730_0%,#123a6b_55%,#1b74c5_100%)] text-white">
                <span class="pointer-events-none absolute -right-16 -top-24 -z-10 size-72 rounded-full bg-sky-300/30 blur-3xl"></span>
                <span class="pointer-events-none absolute -bottom-28 -left-20 -z-10 size-72 rounded-full bg-indigo-400/30 blur-3xl"></span>
                <span class="pointer-events-none absolute inset-0 -z-10 opacity-20 [background-image:radial-gradient(circle_at_1px_1px,#fff_1px,transparent_0)] [background-size:18px_18px] [mask-image:linear-gradient(115deg,transparent_30%,#000_100%)]"></span>
                <span class="relative flex h-full flex-col items-center justify-center gap-4 p-5 text-center @lg:flex-row @lg:justify-between @lg:gap-8 @lg:px-10 @lg:text-left">
                    <span class="flex min-w-0 flex-col items-center gap-3 @lg:flex-row @lg:gap-4">
                        <span class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white/15 ring-1 ring-white/25">
                            <x-icon :name="$promotion->icon ?: 'search'" class="size-6" />
                        </span>
                        {{-- The caption above already says what it is: this says whose it is. --}}
                        <span class="min-w-0">
                            <span class="block text-[11px] font-semibold uppercase tracking-[0.18em] text-white/70">{{ filled($promotion->partner) ? 'Search with' : 'Search' }}</span>
                            <span class="mt-1 block font-display text-2xl font-semibold leading-tight tracking-tight">{{ $promotion->partner ?: $promotion->headline }}</span>
                        </span>
                    </span>
                    <span class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-white px-5 py-3 text-sm font-semibold text-ink shadow-lg shadow-black/20 transition-transform group-hover:-translate-y-0.5">
                        {{ $promotion->cta ?: 'Open' }} <x-icon name="arrow-up-right" />
                    </span>
                </span>
            </a>
        @endif
    </div>
@elseif ($promotion->kind === \App\Domains\Admin\Models\Promotion::KIND_IMAGE)
    <a href="{{ $promotion->href() }}" target="_blank" rel="{{ $promotion->rel() }}" class="block">
        @if ($narrowImage)
            {{--
                Two versions: the wide banner where the position is wide, the
                box where it is not (a phone, a sidebar). A wide banner scaled
                down to a phone is too small to read. The one not showing is
                never downloaded: a lazy image that is not displayed is skipped.
            --}}
            <img src="{{ $image }}" alt="{{ $promotion->alt_text ?: $promotion->name }}"
                 loading="lazy" decoding="async" class="mx-auto hidden h-auto max-w-full rounded-lg @2xl:block"{!! $shape($promotion->width, $promotion->height, true) !!}>
            <img src="{{ $narrowImage }}" alt="{{ $promotion->alt_text ?: $promotion->name }}"
                 loading="lazy" decoding="async" class="mx-auto block h-auto max-w-full rounded-lg @2xl:hidden"{!! $shape($promotion->narrow_width, $promotion->narrow_height, true) !!}>
        @else
            <img src="{{ $image }}" alt="{{ $promotion->alt_text ?: $promotion->name }}"
                 loading="lazy" decoding="async" class="mx-auto h-auto max-w-full rounded-lg"{!! $shape($promotion->width, $promotion->height, true) !!}>
        @endif
    </a>
@elseif ($image && ! $logo && ! $wordmark)
    {{-- A card with a photo: the photo beside the words. --}}
    <a href="{{ $promotion->href() }}" target="_blank" rel="{{ $promotion->rel() }}" class="group flex flex-col gap-4 text-left @xl:flex-row @xl:items-center @xl:gap-5">
        <img src="{{ $image }}" alt="{{ $promotion->alt_text ?: '' }}"{!! $shape($promotion->width, $promotion->height) !!} loading="lazy" decoding="async"
             class="h-auto w-full rounded-xl @xl:h-28 @xl:w-auto @xl:shrink-0">
        <span class="min-w-0 flex-1">
            @if ($promotion->partner)
                <span class="block text-[11px] font-semibold uppercase tracking-[0.18em] text-brand">{{ $promotion->partner }}</span>
            @endif
            <span class="mt-1 block font-display text-lg font-semibold leading-snug tracking-tight text-foreground transition-colors group-hover:text-brand">{{ $promotion->headline }}</span>
            @if ($promotion->body)
                <span class="mt-1 block text-sm leading-relaxed text-muted-foreground">{{ $promotion->body }}</span>
            @endif
        </span>
        <span class="inline-flex shrink-0 items-center justify-center gap-2 self-start rounded-xl bg-ink px-4 py-2.5 text-sm font-semibold text-white transition-all group-hover:brightness-125 @xl:self-center">
            {{ $promotion->cta ?: 'Learn more' }} <x-icon name="arrow-up-right" />
        </span>
    </a>
@else
    {{--
        A card with no photo (a logo at most) is drawn as a poster: a coloured
        background with light and pattern on it, the logo on a white plate, a
        large headline and a button. The background is the promotion's theme,
        or one picked by its number so different advertisers look different.
    --}}
    @php
        // Background, and the two lights on it.
        $themes = [
            'crimson' => ['bg-[linear-gradient(135deg,#0b1730_0%,#5a0f2b_50%,#c8102e_100%)]', 'bg-[#fbbf24]/35', 'bg-[#34d399]/25'],
            'midnight' => ['bg-[linear-gradient(135deg,#0a1930_0%,#14306b_55%,#1d4ed8_100%)]', 'bg-[#7dd3fc]/35', 'bg-[#c6f24e]/20'],
            'emerald' => ['bg-[linear-gradient(135deg,#042f2e_0%,#0f766e_55%,#10b981_100%)]', 'bg-[#c6f24e]/35', 'bg-[#7dd3fc]/20'],
            'sunset' => ['bg-[linear-gradient(135deg,#3b0764_0%,#9d174d_50%,#f97316_100%)]', 'bg-[#fcd34d]/35', 'bg-[#f0abfc]/20'],
            'carbon' => ['bg-[linear-gradient(135deg,#0b0d12_0%,#1c2733_50%,#2e86ab_100%)]', 'bg-[#ffd23f]/35', 'bg-[#a61c30]/40'],
        ];
        $names = array_keys($themes);
        [$surface, $light, $lightTwo] = $themes[$promotion->theme] ?? $themes[$names[(int) $promotion->getKey() % count($names)]];
    @endphp
    <a href="{{ $promotion->href() }}" target="_blank" rel="{{ $promotion->rel() }}" class="group relative isolate mx-auto block w-full max-w-[760px] overflow-hidden rounded-xl text-left text-white {{ $surface }}">
        <span class="pointer-events-none absolute -right-16 -top-24 -z-10 size-72 rounded-full blur-3xl {{ $light }}"></span>
        <span class="pointer-events-none absolute -bottom-28 -left-20 -z-10 size-72 rounded-full blur-3xl {{ $lightTwo }}"></span>
        <span class="pointer-events-none absolute inset-0 -z-10 opacity-20 [background-image:radial-gradient(circle_at_1px_1px,#fff_1px,transparent_0)] [background-size:18px_18px] [mask-image:linear-gradient(115deg,transparent_30%,#000_100%)]"></span>
        <span class="pointer-events-none absolute -right-12 top-1/2 -z-10 size-56 -translate-y-1/2 rounded-full border border-white/15"></span>
        <span class="pointer-events-none absolute -right-28 top-1/2 -z-10 size-88 -translate-y-1/2 rounded-full border border-white/10"></span>
        <span class="relative flex flex-col gap-5 p-6 @xl:flex-row @xl:items-center @xl:gap-8 @xl:p-8">
            <span class="min-w-0 flex-1">
                @if ($image && $wordmark)
                    <span class="inline-flex max-w-full rounded-lg bg-white px-3 py-2 shadow-lg shadow-black/20">
                        <img src="{{ $image }}" alt="{{ $promotion->alt_text ?: $promotion->partner }}"{!! $shape($promotion->width, $promotion->height) !!} loading="lazy" decoding="async"
                             class="h-6 w-auto min-w-0 max-w-full object-contain @xl:h-7">
                    </span>
                @elseif ($image)
                    {{-- A square logo is a mark, often with no name in it: the name goes beside it. --}}
                    <span class="flex items-center gap-3">
                        <span class="inline-flex size-14 shrink-0 items-center justify-center rounded-xl bg-white p-1.5 shadow-lg shadow-black/20">
                            <img src="{{ $image }}" alt="{{ $promotion->alt_text ?: $promotion->partner }}"{!! $shape($promotion->width, $promotion->height) !!} loading="lazy" decoding="async"
                                 class="size-full object-contain">
                        </span>
                        @if ($promotion->partner)
                            <span class="min-w-0 font-display text-lg font-semibold leading-tight tracking-tight">{{ $promotion->partner }}</span>
                        @endif
                    </span>
                @else
                    <span class="inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-[0.18em] ring-1 ring-white/25">
                        <x-icon :name="$promotion->icon ?: 'megaphone'" class="size-4" />
                        {{ $promotion->partner }}
                    </span>
                @endif
                <span class="mt-4 block font-display text-2xl font-semibold leading-tight tracking-tight @xl:text-[1.75rem]">{{ $promotion->headline }}</span>
                @if ($promotion->body)
                    <span class="mt-2 block max-w-xl text-sm leading-relaxed text-white/80">{{ $promotion->body }}</span>
                @endif
            </span>
            <span class="inline-flex shrink-0 items-center justify-center gap-2 self-start rounded-xl bg-white px-5 py-3 text-sm font-semibold text-ink shadow-lg shadow-black/20 transition-transform group-hover:-translate-y-0.5 @xl:self-center">
                {{ $promotion->cta ?: 'Learn more' }} <x-icon name="arrow-up-right" />
            </span>
        </span>
    </a>
@endif
