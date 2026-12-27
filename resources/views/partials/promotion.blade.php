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
        made when the box is near the viewport, on top of the poster below,
        and is only shown once the widget has really drawn itself: a frame
        can load and stay a blank panel. Until then, and for good if it
        never draws or a blocker stops it, the poster below is the advert:
        the partner's own artwork (its photo and logo) at the widget's size,
        with a button, so the position looks the same either way.
    --}}
    @if (filled($promotion->headline))
        {{-- What the widget is, in one line: a search box in a frame does not say. --}}
        <div class="mb-2 flex items-center justify-center gap-2 px-4 text-foreground">
            <x-icon :name="$promotion->icon ?: 'search'" class="size-4 shrink-0 text-brand" />
            <span class="min-w-0 font-display text-sm font-semibold leading-tight tracking-tight">{{ $promotion->headline }}</span>
        </div>
    @endif
    <div class="partner-frame relative mx-auto h-[var(--hn)] w-full max-w-[var(--wn)] overflow-hidden rounded-lg @2xl:h-[var(--hw)] @2xl:max-w-[var(--ww)]"
         style="--ww: {{ $wide[0] }}; --hw: {{ $wide[1] }}; --wn: {{ $narrow[0] }}; --hn: {{ $narrow[1] }};"
         data-embed="{{ $promotion->embed_url }}" data-size="{{ (int) $promotion->width ?: '' }}x{{ (int) $promotion->height }}"
         data-embed-narrow="{{ $hasNarrow ? $promotion->narrow_embed_url : $promotion->embed_url }}" data-size-narrow="{{ $hasNarrow ? ((int) $promotion->narrow_width ?: '').'x'.(int) $promotion->narrow_height : ((int) $promotion->width ?: '').'x'.(int) $promotion->height }}"
         data-title="{{ $promotion->name }}">
        @if ($fallback)
            <a href="{{ $promotion->href() }}" target="_blank" rel="{{ $promotion->rel() }}" class="group absolute inset-0 isolate @container block overflow-hidden bg-[linear-gradient(135deg,#0b1730_0%,#123a6b_55%,#1b74c5_100%)] text-white">
                @if ($image)
                    {{-- The partner's poster, the wide one or the box as the widget would be. No size in its attributes (see above). --}}
                    <img src="{{ $image }}" alt="{{ $promotion->alt_text ?: $promotion->name }}" loading="lazy" decoding="async"
                         class="absolute inset-0 -z-10 size-full object-cover object-left-top {{ $narrowImage ? 'hidden @md:block' : '' }}">
                    @if ($narrowImage)
                        <img src="{{ $narrowImage }}" alt="{{ $promotion->alt_text ?: $promotion->name }}" loading="lazy" decoding="async"
                             class="absolute inset-0 -z-10 size-full object-cover object-left-top @md:hidden">
                    @endif
                    <span class="pointer-events-none absolute inset-x-0 bottom-0 -z-10 h-1/2 bg-linear-to-t from-black/45 to-transparent"></span>
                @else
                    {{-- No poster on file: the partner's name on a background of our own. --}}
                    <span class="pointer-events-none absolute -right-16 -top-24 -z-10 size-72 rounded-full bg-sky-300/30 blur-3xl"></span>
                    <span class="pointer-events-none absolute inset-0 -z-10 opacity-20 [background-image:radial-gradient(circle_at_1px_1px,#fff_1px,transparent_0)] [background-size:18px_18px] [mask-image:linear-gradient(115deg,transparent_30%,#000_100%)]"></span>
                    <span class="absolute left-4 top-4 font-display text-xl font-semibold leading-tight tracking-tight">{{ $promotion->partner ?: $promotion->headline }}</span>
                @endif
                {{-- The one thing to do, where the widget's own search button is: across the foot of a box, at the right of a wide one. --}}
                <span class="absolute inset-x-3 bottom-3 flex justify-end @md:inset-x-4 @md:bottom-4">
                    <span class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-white px-5 py-3 text-sm font-semibold text-ink shadow-lg shadow-black/25 transition-transform group-hover:-translate-y-0.5 @md:w-auto">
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
    {{-- A card with a photo: a small picture, the headline and the button, kept short. --}}
    <a href="{{ $promotion->href() }}" target="_blank" rel="{{ $promotion->rel() }}" class="group mx-auto flex w-full max-w-[760px] flex-col gap-3 text-left @xl:flex-row @xl:items-center @xl:gap-5">
        <span class="flex min-w-0 flex-1 items-center gap-3 @xl:gap-4">
            <img src="{{ $image }}" alt="{{ $promotion->alt_text ?: '' }}"{!! $shape($promotion->width, $promotion->height) !!} loading="lazy" decoding="async"
                 class="h-14 w-auto max-w-[40%] shrink-0 rounded-lg object-cover @xl:h-16">
            <span class="min-w-0">
                @if ($promotion->partner)
                    <span class="block text-[10px] font-semibold uppercase tracking-[0.18em] text-brand">{{ $promotion->partner }}</span>
                @endif
                <span class="block font-display text-base font-semibold leading-snug tracking-tight text-foreground transition-colors group-hover:text-brand @xl:text-lg">{{ $promotion->headline }}</span>
                @if ($promotion->body)
                    <span class="mt-0.5 line-clamp-2 text-xs leading-snug text-muted-foreground @xl:line-clamp-1">{{ $promotion->body }}</span>
                @endif
            </span>
        </span>
        <span class="inline-flex shrink-0 items-center justify-center gap-1.5 self-start rounded-lg bg-ink px-3.5 py-2 text-[13px] font-semibold text-white transition-all group-hover:brightness-125 @xl:self-center">
            {{ $promotion->cta ?: 'Learn more' }} <x-icon name="arrow-up-right" />
        </span>
    </a>
@else
    {{--
        A card with no photo (a logo at most) is drawn as a slim poster: the
        logo on a white plate, the headline and a button. In a wide position
        that is one line, about as tall as a banner; in a narrow one a short
        stack. The headline is the advert: a line of text under it is
        optional and held to one line (two where the position is narrow).

        It has three looks, which take turns in a position
        (partials/promotion-box): the theme's colours across the whole strip,
        a light card with the colours behind the logo only, and a dark strip
        with the colours as a slanted block behind the button. The words
        change with the look: each turn says the next of its headlines. The colours
        are the promotion's theme, or one picked by its number so different
        advertisers look different.
    --}}
    @php
        // Background, the two lights on it, and the one colour used where the background is plain.
        $themes = [
            'crimson' => ['bg-[linear-gradient(135deg,#0b1730_0%,#5a0f2b_50%,#c8102e_100%)]', 'bg-[#fbbf24]/35', 'bg-[#34d399]/25', 'bg-[#c8102e]'],
            'midnight' => ['bg-[linear-gradient(135deg,#0a1930_0%,#14306b_55%,#1d4ed8_100%)]', 'bg-[#7dd3fc]/35', 'bg-[#c6f24e]/20', 'bg-[#1d4ed8]'],
            'emerald' => ['bg-[linear-gradient(135deg,#042f2e_0%,#0f766e_55%,#10b981_100%)]', 'bg-[#c6f24e]/35', 'bg-[#7dd3fc]/20', 'bg-[#0f766e]'],
            'sunset' => ['bg-[linear-gradient(135deg,#3b0764_0%,#9d174d_50%,#f97316_100%)]', 'bg-[#fcd34d]/35', 'bg-[#f0abfc]/20', 'bg-[#be185d]'],
            'carbon' => ['bg-[linear-gradient(135deg,#0b0d12_0%,#1c2733_50%,#2e86ab_100%)]', 'bg-[#ffd23f]/35', 'bg-[#a61c30]/40', 'bg-[#1f6f8f]'],
        ];
        $names = array_keys($themes);
        [$surface, $light, $lightTwo, $accent] = $themes[$promotion->theme] ?? $themes[$names[(int) $promotion->getKey() % count($names)]];
        // A wordmark already is the partner's name. Beside a square logo or an icon the name is printed.
        $named = filled($promotion->partner) && ! ($image && $wordmark);
        // Which of the three looks, and whether it fills the height of the position it shares.
        $look = ((int) ($layout ?? 0)) % 3;
        $tall = empty($fill) ? '' : 'h-full';
        $alt = $promotion->alt_text ?: $promotion->partner;
        $cta = $promotion->cta ?: 'Learn more';
        // Its nth time in the position: each time it says the next of its headlines.
        $headline = $promotion->headlineFor((int) ($say ?? 0));
    @endphp
    @if ($look === 1)
        {{-- Light: the colours behind the logo, the headline in ink on a plain card, the button in the theme's colour. --}}
        <a href="{{ $promotion->href() }}" target="_blank" rel="{{ $promotion->rel() }}" class="group relative mx-auto flex w-full max-w-[760px] flex-col overflow-hidden rounded-xl border border-border bg-surface text-left text-ink @xl:flex-row {{ $tall }}">
            <span class="relative isolate flex shrink-0 items-center gap-2.5 overflow-hidden px-4 py-2.5 text-white @xl:w-52 @xl:px-5 {{ $surface }}">
                <span class="pointer-events-none absolute -right-10 -top-12 -z-10 size-32 rounded-full blur-2xl {{ $light }}"></span>
                @if ($image && $wordmark)
                    <span class="inline-flex max-w-full rounded-md bg-white px-2.5 py-1.5 shadow-md shadow-black/20">
                        <img src="{{ $image }}" alt="{{ $alt }}"{!! $shape($promotion->width, $promotion->height) !!} loading="lazy" decoding="async" class="h-5 w-auto min-w-0 max-w-full object-contain">
                    </span>
                @elseif ($image)
                    <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-lg bg-white p-1 shadow-md shadow-black/20">
                        <img src="{{ $image }}" alt="{{ $alt }}"{!! $shape($promotion->width, $promotion->height) !!} loading="lazy" decoding="async" class="size-full object-contain">
                    </span>
                @else
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-white/15 ring-1 ring-white/25">
                        <x-icon :name="$promotion->icon ?: 'megaphone'" class="size-5" />
                    </span>
                @endif
                @if ($named)
                    <span class="min-w-0 font-display text-sm font-semibold leading-tight tracking-tight">{{ $promotion->partner }}</span>
                @endif
            </span>
            <span class="flex min-w-0 flex-1 flex-col justify-center gap-2.5 p-3.5 @xl:flex-row @xl:items-center @xl:justify-start @xl:gap-5 @xl:px-5 @xl:py-3">
                <span class="min-w-0 @xl:flex-1">
                    <span class="block font-display text-base font-semibold leading-snug tracking-tight transition-colors group-hover:text-brand @xl:text-lg">{{ $headline }}</span>
                    @if ($promotion->body)
                        <span class="mt-0.5 line-clamp-2 text-xs leading-snug text-muted-foreground @xl:line-clamp-1">{{ $promotion->body }}</span>
                    @endif
                </span>
                <span class="inline-flex shrink-0 items-center justify-center gap-1.5 self-start rounded-lg px-3.5 py-2 text-[13px] font-semibold text-white shadow-sm transition-all group-hover:brightness-110 @xl:self-center {{ $accent }}">
                    {{ $cta }} <x-icon name="arrow-up-right" />
                </span>
            </span>
        </a>
    @else
        {{-- 0: the colours across the whole strip. 2: a dark strip, the colours as a slanted block behind the button. --}}
        <a href="{{ $promotion->href() }}" target="_blank" rel="{{ $promotion->rel() }}" class="group relative isolate mx-auto block w-full max-w-[760px] overflow-hidden rounded-xl text-left text-white {{ $look === 2 ? 'bg-ink' : $surface }} {{ $tall }}">
            @if ($look === 2)
                <span class="pointer-events-none absolute -left-12 -top-20 -z-10 size-44 rounded-full opacity-70 blur-3xl {{ $light }}"></span>
                <span class="pointer-events-none absolute -bottom-12 -right-10 -z-10 size-36 rotate-12 rounded-[2rem] @xl:hidden {{ $surface }}"></span>
                <span class="pointer-events-none absolute inset-y-0 -right-8 -z-10 hidden w-[38%] -skew-x-[14deg] border-l border-white/20 @xl:block {{ $surface }}"></span>
            @else
                <span class="pointer-events-none absolute -right-16 -top-24 -z-10 size-56 rounded-full blur-3xl {{ $light }}"></span>
                <span class="pointer-events-none absolute -bottom-28 -left-20 -z-10 size-56 rounded-full blur-3xl {{ $lightTwo }}"></span>
                <span class="pointer-events-none absolute inset-0 -z-10 opacity-20 [background-image:radial-gradient(circle_at_1px_1px,#fff_1px,transparent_0)] [background-size:18px_18px] [mask-image:linear-gradient(115deg,transparent_30%,#000_100%)]"></span>
            @endif
            <span class="relative flex h-full flex-col justify-center gap-3 p-4 @xl:flex-row @xl:items-center @xl:justify-start @xl:gap-5 @xl:px-5 @xl:py-3.5">
                <span class="flex min-w-0 gap-3 @xl:flex-1 {{ $image && $wordmark ? 'flex-col @xl:flex-row @xl:items-center @xl:gap-4' : 'items-center' }}">
                    @if ($image && $wordmark)
                        <span class="inline-flex max-w-full shrink-0 self-start rounded-md bg-white px-2.5 py-1.5 shadow-md shadow-black/20 @xl:self-center">
                            <img src="{{ $image }}" alt="{{ $alt }}"{!! $shape($promotion->width, $promotion->height) !!} loading="lazy" decoding="async" class="h-5 w-auto min-w-0 max-w-full object-contain">
                        </span>
                    @elseif ($image)
                        {{-- A square logo is a mark, often with no name in it: the name goes with the headline. --}}
                        <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-white p-1 shadow-md shadow-black/20">
                            <img src="{{ $image }}" alt="{{ $alt }}"{!! $shape($promotion->width, $promotion->height) !!} loading="lazy" decoding="async" class="size-full object-contain">
                        </span>
                    @else
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-white/15 ring-1 ring-white/25">
                            <x-icon :name="$promotion->icon ?: 'megaphone'" class="size-5" />
                        </span>
                    @endif
                    <span class="min-w-0">
                        @if ($named)
                            <span class="block text-[10px] font-semibold uppercase tracking-[0.18em] text-white/70">{{ $promotion->partner }}</span>
                        @endif
                        <span class="block font-display text-base font-semibold leading-snug tracking-tight @xl:text-lg">{{ $headline }}</span>
                        @if ($promotion->body)
                            <span class="mt-0.5 line-clamp-2 text-xs leading-snug text-white/75 @xl:line-clamp-1">{{ $promotion->body }}</span>
                        @endif
                    </span>
                </span>
                <span class="inline-flex shrink-0 items-center justify-center gap-1.5 self-start rounded-lg bg-white px-3.5 py-2 text-[13px] font-semibold text-ink shadow-md shadow-black/20 transition-transform group-hover:-translate-y-0.5 @xl:self-center">
                    {{ $cta }} <x-icon name="arrow-up-right" />
                </span>
            </span>
        </a>
    @endif
@endif
