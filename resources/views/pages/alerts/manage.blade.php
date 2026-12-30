@extends('layouts.app')

@push('scripts')
    @vite('resources/js/pages/alerts.js')
@endpush

@php
    use App\Domains\Web\Support\FormUi;

    $hubs = $site->hubs();
    $categories = $site->categories();
    $locations = $site->locations();

    $hubIcons = ['zimbabwe' => 'flag', 'remote' => 'globe', 'cruise-ship' => 'ship'];
    $hubNotes = ['zimbabwe' => 'Jobs based in Zimbabwe', 'remote' => 'Work from home roles open to Zimbabweans', 'cruise-ship' => 'Cruise ship contracts'];

    $card = 'rounded-2xl border border-border/70 bg-card p-5 shadow-sm sm:p-6';
    $chip = 'inline-flex items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-sm font-medium transition-colors';
    $chipOn = 'border-brand bg-brand text-white';
    $chipOff = 'border-border bg-background text-foreground hover:border-brand/50 hover:text-brand';
@endphp

@section('content')
{{-- The alert's token is in the address; the script reads it and loads the alert from the API. --}}
<div class="bg-background" x-data="alertPreferences(@js($locations->pluck('slug')->all()))">
    <section class="relative overflow-hidden bg-ink text-white">
        <div class="pointer-events-none absolute inset-0">
            <div class="absolute inset-0 bg-[radial-gradient(ellipse_100%_80%_at_50%_-10%,#12305c_0%,transparent_60%)]"></div>
            <div class="absolute -right-24 top-1/2 size-[420px] -translate-y-1/2 rounded-full bg-lime/10 blur-[90px]"></div>
        </div>
        <div class="relative mx-auto max-w-3xl px-6 pb-10 pt-12">
            <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.2em] text-lime">
                <x-icon name="bell" class="size-3.5" /> Job alerts
            </span>
            <h1 class="mt-5 font-display text-3xl font-semibold leading-tight tracking-tight sm:text-4xl">Manage your job alerts</h1>
            <p class="mt-3 text-[15px] leading-relaxed text-white/65" x-show="state !== 'ready'">
                Choose what we send you and how often, or stop the alerts altogether.
            </p>
            <p class="mt-3 text-[15px] leading-relaxed text-white/65" x-show="state === 'ready'" x-cloak>
                Sent by <span x-text="channelLabel"></span> to <span class="font-semibold text-white" x-text="alert?.contact"></span>.
                Choose what we send you and how often.
            </p>
        </div>
    </section>

    <section class="mx-auto max-w-3xl px-6 py-10">
        {{-- Loading (also what a visitor without scripts sees) --}}
        <div x-show="state === 'loading'" class="{{ $card }} text-center">
            <span class="mx-auto block w-fit text-brand"><x-icon name="loader-2" class="size-8 animate-spin" /></span>
            <p class="mt-3 text-sm text-muted-foreground">Loading your alert...</p>
        </div>

        <div x-show="state === 'missing'" x-cloak class="{{ $card }} text-center">
            <span class="mx-auto block w-fit text-muted-foreground"><x-icon name="x-circle" class="size-10" /></span>
            <h2 class="mt-4 font-display text-xl font-semibold text-foreground">This link is not valid any more</h2>
            <p class="mx-auto mt-2 max-w-md text-sm text-muted-foreground">
                We could not find a job alert for this link. Use the newest link from your latest alert, or subscribe again from the box at the bottom of any page.
            </p>
            <a href="/jobs" class="{{ FormUi::SECONDARY }} mt-6">Browse jobs <x-icon name="arrow-right" /></a>
        </div>

        <div x-show="state === 'error'" x-cloak class="{{ $card }} text-center">
            <span class="mx-auto block w-fit text-amber-500"><x-icon name="alert-triangle" class="size-10" /></span>
            <h2 class="mt-4 font-display text-xl font-semibold text-foreground">We could not load your alert</h2>
            <p class="mt-2 text-sm text-muted-foreground">Check your connection and try again.</p>
            <button type="button" @click="state = 'loading'; init()" class="{{ FormUi::SECONDARY }} mt-6"><x-icon name="refresh-cw" /> Try again</button>
        </div>

        <form x-show="state === 'ready'" x-cloak @submit.prevent="save" class="space-y-5">
            {{-- Stopped --}}
            <div x-show="!active" x-cloak class="flex items-start gap-3 rounded-2xl border border-amber-300/70 bg-amber-50 p-4 text-sm text-amber-900" role="status">
                <span class="mt-0.5 shrink-0"><x-icon name="info" class="size-4" /></span>
                <p><strong class="font-semibold">You are unsubscribed.</strong> We will not send you any more job alerts. Changed your mind? Check your choices below and press "Turn alerts back on".</p>
            </div>

            {{-- Job types --}}
            <fieldset class="{{ $card }}">
                <legend class="sr-only">Job types</legend>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="font-display text-base font-semibold text-foreground">Which jobs?</h2>
                        <p class="mt-0.5 text-xs text-muted-foreground">Pick one or more. Leave them all off to get every kind.</p>
                    </div>
                </div>
                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
                    @foreach ($hubs as $hub)
                        <button type="button" role="checkbox" :aria-checked="has('hubs', '{{ $hub->slug }}')" @click="toggle('hubs', '{{ $hub->slug }}')"
                                :class="has('hubs', '{{ $hub->slug }}') ? 'border-brand bg-brand-soft ring-1 ring-brand' : 'border-border bg-background hover:border-brand/50'"
                                class="flex min-w-0 items-start gap-3 rounded-xl border p-3.5 text-left transition-colors">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-ink text-lime"><x-icon :name="$hubIcons[$hub->slug] ?? 'briefcase'" class="size-4" /></span>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-foreground">{{ $hub->name }}</span>
                                <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">{{ $hubNotes[$hub->slug] ?? '' }}</span>
                            </span>
                        </button>
                    @endforeach
                </div>
            </fieldset>

            {{-- Categories --}}
            <fieldset class="{{ $card }}">
                <legend class="sr-only">Categories</legend>
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="font-display text-base font-semibold text-foreground">Categories</h2>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            <span x-show="categories.length === 0">All categories. Pick some to narrow it down.</span>
                            <span x-show="categories.length > 0" x-cloak><span x-text="categories.length"></span> chosen.</span>
                        </p>
                    </div>
                    <button type="button" x-show="categories.length > 0" x-cloak @click="clear('categories')" class="shrink-0 text-xs font-semibold text-brand underline-offset-4 hover:underline">Clear</button>
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    @foreach ($categories as $category)
                        <button type="button" role="checkbox" :aria-checked="has('categories', '{{ $category->slug }}')" @click="toggle('categories', '{{ $category->slug }}')"
                                :class="has('categories', '{{ $category->slug }}') ? '{{ $chipOn }}' : '{{ $chipOff }}'" class="{{ $chip }}">
                            <span x-show="has('categories', '{{ $category->slug }}')" x-cloak><x-icon name="check" class="size-3.5" /></span>
                            {{ $category->name }}
                        </button>
                    @endforeach
                </div>
            </fieldset>

            {{-- Cities --}}
            <fieldset class="{{ $card }}">
                <legend class="sr-only">Cities</legend>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-display text-base font-semibold text-foreground">Cities</h2>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            <span x-show="locations.length === 0">Anywhere. Pick cities to only get local jobs there.</span>
                            <span x-show="locations.length > 0" x-cloak><span x-text="locations.length"></span> chosen. Remote and cruise ship jobs still come if you ticked them above.</span>
                        </p>
                    </div>
                    <button type="button" x-show="locations.length > 0" x-cloak @click="clear('locations')" class="shrink-0 text-xs font-semibold text-brand underline-offset-4 hover:underline">Clear</button>
                </div>
                @if ($locations->count() > 12)
                    <label class="relative mt-4 block max-w-xs">
                        <span class="sr-only">Find a city</span>
                        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground"><x-icon name="search" class="size-4" /></span>
                        <input type="search" x-model="cityFilter" placeholder="Find a city" class="{{ FormUi::INPUT }} pl-9">
                    </label>
                @endif
                <div class="mt-4 flex max-h-64 flex-wrap gap-2 overflow-y-auto pr-1">
                    <template x-for="city in extraLocations" :key="city.slug">
                        <button type="button" role="checkbox" aria-checked="true" @click="toggle('locations', city.slug)" class="{{ $chip }} {{ $chipOn }}">
                            <x-icon name="check" class="size-3.5" /> <span x-text="city.name"></span>
                        </button>
                    </template>
                    @foreach ($locations as $location)
                        <button type="button" role="checkbox" :aria-checked="has('locations', '{{ $location->slug }}')" @click="toggle('locations', '{{ $location->slug }}')"
                                x-show="cityShown(@js($location->name), '{{ $location->slug }}')"
                                :class="has('locations', '{{ $location->slug }}') ? '{{ $chipOn }}' : '{{ $chipOff }}'" class="{{ $chip }}">
                            <span x-show="has('locations', '{{ $location->slug }}')" x-cloak><x-icon name="check" class="size-3.5" /></span>
                            {{ $location->name }}
                        </button>
                    @endforeach
                </div>
                @if ($locations->isEmpty())
                    <p class="mt-2 text-sm text-muted-foreground">No cities to choose from right now.</p>
                @endif
            </fieldset>

            {{-- Frequency --}}
            <fieldset class="{{ $card }}">
                <legend class="sr-only">How often</legend>
                <h2 class="font-display text-base font-semibold text-foreground">How often?</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">We only message you when there is something new that matches.</p>
                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    @foreach ([['daily', 'Every day', 'New matches each morning', 'zap'], ['weekly', 'Once a week', 'One round-up of the week', 'calendar']] as [$value, $title, $note, $icon])
                        <label :class="frequency === '{{ $value }}' ? 'border-brand bg-brand-soft ring-1 ring-brand' : 'border-border bg-background hover:border-brand/50'"
                               class="relative flex cursor-pointer items-center gap-3 rounded-xl border p-3.5 transition-colors">
                            <input type="radio" name="frequency" value="{{ $value }}" x-model="frequency" @change="saved = false" class="sr-only">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-ink text-lime"><x-icon :name="$icon" class="size-4" /></span>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-foreground">{{ $title }}</span>
                                <span class="block text-xs text-muted-foreground">{{ $note }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            {{-- Save --}}
            <div class="{{ $card }} flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 text-sm">
                    <p x-show="saved" x-cloak class="flex items-center gap-2 font-semibold text-emerald-700" role="status">
                        <x-icon name="check-circle-2" class="size-4" /> Saved.
                        <span class="font-normal text-muted-foreground" x-show="alert?.matching > 0">
                            <span x-text="alert?.matching"></span> open <span x-text="alert?.matching === 1 ? 'job matches' : 'jobs match'"></span> right now.
                        </span>
                    </p>
                    <p x-show="!saved && !error" class="text-muted-foreground">
                        <span x-show="alert?.matching > 0"><span class="font-semibold text-foreground" x-text="alert?.matching"></span> open <span x-text="alert?.matching === 1 ? 'job matched' : 'jobs matched'"></span> your saved alert.</span>
                        <a :href="alert?.listing_url" class="font-semibold text-brand underline-offset-4 hover:underline">See matching jobs</a>
                    </p>
                    <p x-show="error" x-cloak x-text="error" role="alert" class="font-medium text-destructive"></p>
                </div>
                <button type="submit" :disabled="busy" class="{{ FormUi::PRIMARY }} shrink-0">
                    <span x-show="busy" x-cloak><x-icon name="loader-2" class="size-4 animate-spin" /></span>
                    <span x-text="busy ? 'Saving...' : (active ? 'Save preferences' : 'Turn alerts back on')">Save preferences</span>
                </button>
            </div>

            {{-- Unsubscribe --}}
            <div id="unsubscribe" x-show="active" class="rounded-2xl border border-border/70 bg-surface p-5 sm:p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-sm font-semibold text-foreground">Stop these alerts</h2>
                        <p class="mt-0.5 text-xs text-muted-foreground">You can turn them back on from this page at any time.</p>
                    </div>
                    <button type="button" x-show="!confirmStop" @click="confirmStop = true" class="{{ FormUi::SMALL }} shrink-0">Unsubscribe</button>
                </div>
                <div x-show="confirmStop" x-cloak class="mt-4 flex flex-col gap-3 rounded-xl border border-destructive/30 bg-destructive/5 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-foreground">Stop all job alerts to <span class="font-semibold" x-text="alert?.contact"></span>?</p>
                    <div class="flex shrink-0 gap-2">
                        <button type="button" @click="confirmStop = false" class="{{ FormUi::SMALL }}">Keep my alerts</button>
                        <button type="button" @click="stop()" :disabled="stopping"
                                class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-destructive px-3 py-1.5 text-xs font-semibold text-white transition hover:brightness-110 disabled:opacity-60"
                                x-text="stopping ? 'Stopping...' : 'Yes, unsubscribe'">Yes, unsubscribe</button>
                    </div>
                </div>
            </div>
        </form>
    </section>
</div>
@endsection
