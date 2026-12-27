{{--
    What a partner promotion's position holds (components/ad-slot): the label,
    then the promotion. When the partner has more posters, up to three share
    the position and take turns (resources/js/app.js): they sit on top of one
    another in one grid cell, so the position is as tall as the tallest and
    does not jump when they change. They change by themselves: there are no
    dots or arrows.

    A card of ours with no photo (partials/promotion draws it as a slim
    poster) has three looks, and those take turns the same way: one card is
    shown three times, once in each look, and two or three cards of a partner
    each get a different one. The words change too: each time a card comes
    round it says the next of its headlines (Promotion::headlineFor). With taking turns set to one (ADS_ROTATION)
    nothing changes by itself, and a card keeps its first look.
--}}
@php
    /** @var \App\Domains\Admin\Models\Promotion $promotion */
    $turns = count($rotation ?? []) > 1 ? array_values($rotation) : [$promotion];
    $posters = (int) config('site.ads.rotation', 3) > 1 && collect($turns)->every(fn ($turn) => $turn->isSlimPoster());

    if ($posters) {
        $turns = array_map(fn (int $turn) => $turns[$turn % count($turns)], range(0, \App\Domains\Admin\Models\Promotion::LOOKS - 1));
    }

    // Not every position opens on the same look.
    $first = $posters ? (int) $promotion->getKey() % \App\Domains\Admin\Models\Promotion::LOOKS : 0;
    // How many times each card has had a turn so far, for its next headline.
    $said = [];
@endphp
<span class="text-[10px] font-semibold uppercase tracking-widest text-muted-foreground">Sponsored</span>
@if (count($turns) > 1)
    <div class="mt-2 grid" data-turns>
        @foreach ($turns as $index => $turn)
            <div class="col-start-1 row-start-1 flex min-w-0 transition-opacity duration-700 {{ $posters ? 'items-stretch' : 'items-center' }} {{ $index ? 'pointer-events-none opacity-0' : '' }}"
                 data-turn="{{ $turn->getKey() }}" @if ($index) aria-hidden="true" inert @endif>
                <div class="w-full min-w-0">
                    @include('partials.promotion', ['promotion' => $turn, 'layout' => $first + $index, 'fill' => $posters, 'say' => $said[$turn->getKey()] ?? 0])
                    @php $said[$turn->getKey()] = ($said[$turn->getKey()] ?? 0) + 1; @endphp
                </div>
            </div>
        @endforeach
    </div>
@else
    <div class="mt-2">
        @include('partials.promotion', ['promotion' => $promotion, 'layout' => 0, 'fill' => false, 'say' => 0])
    </div>
@endif
