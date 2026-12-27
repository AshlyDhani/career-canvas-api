@props(['variant' => 'leaderboard', 'position' => null])
@php
    $sizes = [
        'sidebar' => ['min-h-[250px]', '300 × 250'],
        'native' => ['min-h-[160px]', 'In-feed · Responsive'],
        'leaderboard' => ['min-h-[90px]', '728 × 90'],
    ];
    [$height, $label] = $sizes[$variant] ?? $sizes['leaderboard'];
    // What shows here is decided in the admin (Settings, Advertising): the
    // position can be off, have its own ad unit, or use the default unit for
    // its shape. It may also go to a partner promotion (Settings, Partner
    // promotions): one of our own, an affiliate's or a client's banner,
    // poster, card or widget. Where AdSense has the position a promotion
    // stands in for it, so the position is never empty: it shows until the
    // Google ad has loaded, and stays if Google has none.
    $ads = app(\App\Domains\Admin\Services\AdPositions::class);
    $slot = app(\App\Domains\Admin\Services\Promotions::class)->fill($position, $variant);
    $promotion = $slot['promotion'];
    $rotation = $slot['rotation'];
    $unit = $slot['adsense'] ? $ads->unit($position, $variant) : null;
    // A partner's widget has a fixed width, so it gets the whole width of the position.
    $pad = $promotion?->kind === \App\Domains\Admin\Models\Promotion::KIND_WIDGET ? 'px-0 py-4' : 'p-4';
@endphp
{{--
    The names here stay clear of "ad" and "sponsor" on purpose: ad blockers
    hide elements by those words, and a partner promotion is not theirs to hide.
    An AdSense unit becomes an `adsbygoogle` one in the browser, when it is
    visible and near the viewport (resources/js/app.js).
--}}
@if ($promotion && $unit)
    {{--
        Both: the promotion shows, and the AdSense unit waits underneath with
        no height. When Google reports the unit filled, the browser swaps them
        (resources/js/app.js). Until then, and if it never fills, the
        promotion is the advert.
    --}}
    <div {{ $attributes }} data-slot-pair>
        <div class="@container rounded-2xl border border-border/70 bg-card {{ $pad }} text-center" data-partner-slot="{{ $promotion->getKey() }}" data-standin>
            @include('partials.promotion-box', ['promotion' => $promotion, 'rotation' => $rotation])
        </div>
        <div class="h-0 overflow-hidden" data-unit-box>
            <div class="rounded-2xl border border-dashed border-border bg-surface p-4 text-center">
                <span class="text-[10px] font-semibold uppercase tracking-widest text-muted-foreground">Advertisement</span>
                @include('partials.adsense-unit', ['unit' => $unit, 'reserve' => ''])
            </div>
        </div>
    </div>
@elseif ($promotion)
    <div {{ $attributes->class(['@container rounded-2xl border border-border/70 bg-card text-center', $pad]) }} data-partner-slot="{{ $promotion->getKey() }}">
        @include('partials.promotion-box', ['promotion' => $promotion, 'rotation' => $rotation])
    </div>
@elseif ($unit)
    {{-- AdSense alone: the height is reserved up front so a late-filling ad never shifts the page. --}}
    <div {{ $attributes->class(['rounded-2xl border border-dashed border-border bg-surface p-4 text-center']) }}>
        <span class="text-[10px] font-semibold uppercase tracking-widest text-muted-foreground">Advertisement</span>
        @include('partials.adsense-unit', ['unit' => $unit, 'reserve' => $height])
    </div>
@elseif (app()->environment('local') && $ads->isOn($position))
    <div {{ $attributes->class(['rounded-2xl border border-dashed border-border bg-surface p-4 text-center']) }}>
        <span class="text-[10px] font-semibold uppercase tracking-widest text-muted-foreground">Advertisement</span>
        <div class="mt-3 flex w-full {{ $height }}">
            <div class="flex flex-1 items-center justify-center rounded-lg bg-card font-mono text-[10px] text-muted-foreground/60">{{ $label }} (no ad unit id set)</div>
        </div>
    </div>
@endif
