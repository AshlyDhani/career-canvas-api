{{--
    The dark hero of a listing or directory page: breadcrumbs, a heading and
    whatever the page puts underneath (search, tabs, facts). `trail` is
    label => url, in order; its last entry is the current page.
    Slots: `media` replaces the icon tile (a company logo, say); `aside` sits
    to the right of the heading on wide screens (figures, an action); the
    default slot is the content under the heading.
--}}
@props(['trail' => [], 'heading', 'eyebrow' => null, 'intro' => null, 'icon' => null])
<section {{ $attributes->class('relative overflow-hidden bg-ink text-white') }}>
    <div class="pointer-events-none absolute inset-0" aria-hidden="true">
        <div class="absolute inset-0 bg-[radial-gradient(ellipse_100%_80%_at_50%_-10%,#12305c_0%,transparent_60%)]"></div>
        <div class="absolute inset-0 opacity-40"
             style="background-image: linear-gradient(to right, rgba(120,170,255,0.10) 1px, transparent 1px), linear-gradient(to bottom, rgba(120,170,255,0.10) 1px, transparent 1px); background-size: 58px 58px; mask-image: radial-gradient(ellipse 85% 80% at 50% 0%, #000 30%, transparent 100%); -webkit-mask-image: radial-gradient(ellipse 85% 80% at 50% 0%, #000 30%, transparent 100%)"></div>
        <div class="absolute -right-32 top-1/2 size-[520px] -translate-y-1/2 rounded-full bg-[#2b7fff]/20 blur-[100px]"></div>
        <div class="absolute -left-40 -top-10 size-[420px] rounded-full bg-[#3b5bff]/15 blur-[110px]"></div>
        <div class="absolute -bottom-48 left-1/3 size-[420px] rounded-full bg-lime/10 blur-[120px]"></div>
    </div>

    <div class="relative mx-auto max-w-7xl px-6 pb-10 pt-7 lg:pb-12 lg:pt-9">
        @if (count($trail) > 1)
            <nav aria-label="Breadcrumb">
                <ol class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-sm text-white/50">
                    @foreach ($trail as $label => $url)
                        <li class="flex min-w-0 items-center gap-1.5">
                            @if ($loop->last)
                                <span aria-current="page" class="truncate font-medium text-white/85">{{ $label }}</span>
                            @else
                                <a href="{{ $url }}" class="whitespace-nowrap transition-colors hover:text-white">{{ $label }}</a>
                                <x-icon name="chevron-right" class="size-3.5 shrink-0 text-white/30" />
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>
        @endif

        <div class="mt-6 flex items-start justify-between gap-10">
        <div class="flex min-w-0 items-start gap-4 sm:gap-5">
            @isset($media)
                {{ $media }}
            @elseif ($icon)
                <span class="hidden size-14 shrink-0 items-center justify-center rounded-2xl border border-lime/30 bg-lime/10 text-lime sm:flex">
                    <x-icon :name="$icon" class="size-7" />
                </span>
            @endisset
            <div class="min-w-0">
                @if ($eyebrow)
                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-lime">{{ $eyebrow }}</p>
                @endif
                <h1 class="mt-1.5 font-display text-3xl font-semibold leading-[1.08] tracking-tight text-white sm:text-4xl lg:text-5xl">{{ $heading }}</h1>
                @if ($intro)
                    <p class="mt-3 max-w-2xl text-base text-white/60 sm:text-lg">{{ $intro }}</p>
                @endif
            </div>
        </div>
        @isset($aside)
            <div class="hidden shrink-0 lg:block">{{ $aside }}</div>
        @endisset
        </div>

        {{ $slot }}
    </div>
</section>
