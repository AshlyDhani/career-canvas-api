{{--
    What a partner promotion's position holds (components/ad-slot): the label,
    then the promotion. When the partner has more posters, up to three share
    the position and take turns (resources/js/app.js): they sit on top of one
    another in one grid cell, so the position is as tall as the tallest and
    does not jump when they change. They change by themselves: there are no
    dots or arrows.
--}}
@php
    /** @var \App\Domains\Admin\Models\Promotion $promotion */
    $turns = count($rotation ?? []) > 1 ? $rotation : [$promotion];
@endphp
<span class="text-[10px] font-semibold uppercase tracking-widest text-muted-foreground">Sponsored</span>
@if (count($turns) > 1)
    <div class="mt-3 grid" data-turns>
        @foreach ($turns as $index => $turn)
            <div class="col-start-1 row-start-1 flex min-w-0 items-center transition-opacity duration-700 {{ $index ? 'pointer-events-none opacity-0' : '' }}"
                 data-turn="{{ $turn->getKey() }}" @if ($index) aria-hidden="true" inert @endif>
                <div class="w-full min-w-0">
                    @include('partials.promotion', ['promotion' => $turn])
                </div>
            </div>
        @endforeach
    </div>
@else
    <div class="mt-3">
        @include('partials.promotion', ['promotion' => $promotion])
    </div>
@endif
